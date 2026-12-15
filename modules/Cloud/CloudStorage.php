<?php
/**
 * Cloud image storage: Cloudflare R2 + CDN public URL.
 *
 * Network Admin > System Manager > Cloud Settings holds the R2
 * account/bucket/keys and the public CDN base URL (custom domain
 * or r2.dev). When enabled, every image uploaded by any user on
 * any site (main + stores) is copied to R2 automatically —
 * original + generated sizes — and attachment URLs/srcset are
 * served from the CDN URL. Local files stay as fallback; a failed
 * cloud copy never blocks the upload. Deleting an attachment
 * deletes its cloud objects.
 *
 * @package EcommerceSaasManager\Modules\Cloud
 */

namespace EcommerceSaasManager\Modules\Cloud;

use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cloudflare R2 image storage service + network settings page.
 */
class CloudStorage {

	const PAGE_SLUG   = 'saas-cloud-settings';
	const OPTION      = 'esm_cloud_settings';
	const META_KEY    = '_esm_cloud_key';
	const META_URL    = '_esm_cloud_url';
	const META_SIZES  = '_esm_cloud_sizes';
	const META_ERROR  = '_esm_cloud_error';

	/**
	 * Security service (secret encryption).
	 *
	 * @var Security
	 */
	private $security;

	/**
	 * Constructor.
	 *
	 * @param Security|null $security Encryption service.
	 */
	public function __construct( $security = null ) {
		$this->security = $security ? $security : new Security();
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'handle_actions' ), 20 );
		// Settings > Cloud R2 tab (v1.20.103): no left-menu page.
		add_action( 'esm_settings_cloud_r2_tab', array( $this, 'render_settings_tab' ) );
		// Copy to R2 after sizes are generated (covers Media Library,
		// block editor, WooCommerce product images, logos, imports
		// that create attachments with metadata).
		add_filter( 'wp_generate_attachment_metadata', array( $this, 'maybe_upload_attachment' ), 20, 2 );
		// Serve from CDN.
		add_filter( 'wp_get_attachment_url', array( $this, 'filter_attachment_url' ), 20, 2 );
		add_filter( 'wp_calculate_image_srcset', array( $this, 'filter_srcset' ), 20, 5 );
		// Clean cloud objects on delete.
		add_action( 'delete_attachment', array( $this, 'delete_cloud_objects' ) );
	}

	/* ---------------- Settings ---------------- */

	/**
	 * Raw stored settings.
	 *
	 * @return array
	 */
	public function stored() {
		$stored = get_site_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array_merge(
			array(
				'enabled'          => 0,
				'account_id'       => '',
				'bucket'           => '',
				'access_key_id'    => '',
				'secret_encrypted' => '',
				'public_url'       => '',
				'path_prefix'      => 'images',
			),
			$stored
		);
	}

	/**
	 * Decrypted secret ('' when unset/undecryptable).
	 *
	 * @return string
	 */
	public function secret() {
		$encrypted = $this->stored()['secret_encrypted'];
		if ( '' === $encrypted ) {
			return '';
		}
		$decrypted = $this->security->decrypt( $encrypted );
		return false === $decrypted ? '' : trim( $decrypted );
	}

	/**
	 * Whether cloud upload is enabled and fully configured.
	 *
	 * @return bool
	 */
	public function is_active() {
		$s = $this->stored();
		return ! empty( $s['enabled'] )
			&& '' !== $s['account_id'] && '' !== $s['bucket']
			&& '' !== $s['access_key_id'] && '' !== $this->secret()
			&& '' !== $s['public_url'];
	}

	/**
	 * Normalize/validate a public CDN base URL (https, no path
	 * traversal, trailing slash stripped).
	 *
	 * @param string $url Raw URL.
	 * @return string '' when invalid.
	 */
	public static function normalize_public_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( 0 !== strpos( $url, 'http://' ) && 0 !== strpos( $url, 'https://' ) ) {
			$url = 'https://' . $url;
		}
		$parts = parse_url( $url );
		if ( empty( $parts['host'] ) || ! in_array( $parts['scheme'], array( 'http', 'https' ), true ) ) {
			return '';
		}
		$clean = $parts['scheme'] . '://' . $parts['host'];
		if ( ! empty( $parts['port'] ) ) {
			$clean .= ':' . (int) $parts['port'];
		}
		if ( ! empty( $parts['path'] ) ) {
			$clean .= '/' . trim( $parts['path'], '/' );
		}
		return rtrim( $clean, '/' );
	}

	/**
	 * Object key for an attachment file.
	 *
	 * @param int    $blog_id  Site id.
	 * @param string $prefix   Path prefix.
	 * @param string $relative Uploads-relative path (2026/12/img.jpg).
	 * @return string
	 */
	public static function object_key( $blog_id, $prefix, $relative ) {
		$prefix   = trim( (string) $prefix, '/' );
		$relative = ltrim( str_replace( '\\', '/', (string) $relative ), '/' );
		$parts    = array_filter( array( $prefix, 'sites', (string) (int) $blog_id, $relative ) );
		return implode( '/', $parts );
	}

	/**
	 * Public CDN URL for an object key.
	 *
	 * @param string $public_url CDN base.
	 * @param string $key        Object key.
	 * @return string
	 */
	public static function public_url_for( $public_url, $key ) {
		$encoded = implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) );
		return rtrim( $public_url, '/' ) . '/' . $encoded;
	}

	/* ---------------- R2 S3 SigV4 ---------------- */

	/**
	 * Signed R2 request (S3-compatible, region "auto").
	 *
	 * @param string $method       HTTP method.
	 * @param string $key          Object key ('' for bucket).
	 * @param string $body         Request body.
	 * @param string $content_type Content type.
	 * @return true|\WP_Error
	 */
	private function r2_request( $method, $key, $body = '', $content_type = 'application/octet-stream' ) {
		$s       = $this->stored();
		$host    = $s['account_id'] . '.r2.cloudflarestorage.com';
		$path    = '/' . $s['bucket'] . ( '' !== $key ? '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) ) : '' );
		$url     = 'https://' . $host . $path;
		$now     = time();
		$amzdate = gmdate( 'Ymd\THis\Z', $now );
		$date    = gmdate( 'Ymd', $now );
		$hash    = hash( 'sha256', $body );

		$headers = array(
			'host'                 => $host,
			'x-amz-content-sha256' => $hash,
			'x-amz-date'           => $amzdate,
		);
		if ( 'PUT' === $method ) {
			$headers['content-type'] = $content_type;
		}
		ksort( $headers );
		$canonical_headers = '';
		foreach ( $headers as $name => $value ) {
			$canonical_headers .= $name . ':' . trim( $value ) . "\n";
		}
		$signed_headers = implode( ';', array_keys( $headers ) );
		$canonical      = implode( "\n", array( $method, $path, '', $canonical_headers, $signed_headers, $hash ) );
		$scope          = $date . '/auto/s3/aws4_request';
		$string_to_sign = implode( "\n", array( 'AWS4-HMAC-SHA256', $amzdate, $scope, hash( 'sha256', $canonical ) ) );

		$k_date    = hash_hmac( 'sha256', $date, 'AWS4' . $this->secret(), true );
		$k_region  = hash_hmac( 'sha256', 'auto', $k_date, true );
		$k_service = hash_hmac( 'sha256', 's3', $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		$request_headers = array(
			'Authorization'        => 'AWS4-HMAC-SHA256 Credential=' . $s['access_key_id'] . '/' . $scope
				. ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature,
			'x-amz-content-sha256' => $hash,
			'x-amz-date'           => $amzdate,
		);
		if ( 'PUT' === $method ) {
			$request_headers['Content-Type']  = $content_type;
			$request_headers['Cache-Control'] = 'public, max-age=31536000, immutable';
		}

		$response = wp_remote_request(
			$url,
			array(
				'method'  => $method,
				'headers' => $request_headers,
				'body'    => $body,
				'timeout' => 60,
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error(
				'esm_cloud_http_' . $code,
				sprintf(
					/* translators: %d: HTTP status code. */
					__( 'Cloudflare R2 returned HTTP %d. Check account ID, bucket and keys.', 'ecommerce-saas-manager' ),
					$code
				)
			);
		}
		return true;
	}

	/**
	 * Test connection: PUT a tiny test object, then DELETE it.
	 *
	 * @return true|\WP_Error
	 */
	public function test_connection() {
		$key    = trim( $this->stored()['path_prefix'], '/' ) . '/.shopeyai-connection-test.txt';
		$result = $this->r2_request( 'PUT', $key, 'Shopeyai cloud test ' . gmdate( 'c' ), 'text/plain' );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$this->r2_request( 'DELETE', $key );
		return true;
	}

	/* ---------------- Auto upload ---------------- */

	/**
	 * Copy an image attachment (original + sizes) to R2.
	 *
	 * @param array $metadata      Attachment metadata.
	 * @param int   $attachment_id Attachment id.
	 * @return array Unchanged metadata.
	 */
	public function maybe_upload_attachment( $metadata, $attachment_id ) {
		if ( ! $this->is_active() || ! is_array( $metadata ) || empty( $metadata['file'] ) ) {
			return $metadata;
		}
		$mime = (string) get_post_mime_type( $attachment_id );
		if ( 0 !== strpos( $mime, 'image/' ) ) {
			return $metadata;
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return $metadata;
		}
		$base_dir = trailingslashit( $uploads['basedir'] );
		$relative = ltrim( str_replace( '\\', '/', $metadata['file'] ), '/' );
		$dir      = dirname( $relative );
		$dir      = '.' === $dir ? '' : $dir . '/';
		$s        = $this->stored();

		$files = array( '' => $relative );
		if ( ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $size => $info ) {
				if ( ! empty( $info['file'] ) ) {
					$files[ $size ] = $dir . $info['file'];
				}
			}
		}

		$size_keys = array();
		foreach ( $files as $size => $rel ) {
			$path = $base_dir . $rel;
			if ( ! file_exists( $path ) ) {
				continue;
			}
			$body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload file.
			if ( false === $body ) {
				continue;
			}
			$key    = self::object_key( get_current_blog_id(), $s['path_prefix'], $rel );
			$type   = '' === $size ? $mime : ( isset( $metadata['sizes'][ $size ]['mime-type'] ) ? $metadata['sizes'][ $size ]['mime-type'] : $mime );
			$result = $this->r2_request( 'PUT', $key, $body, $type );
			if ( is_wp_error( $result ) ) {
				update_post_meta( $attachment_id, self::META_ERROR, $result->get_error_message() );
				return $metadata; // Local fallback stays; never block upload.
			}
			if ( '' === $size ) {
				update_post_meta( $attachment_id, self::META_KEY, $key );
				update_post_meta( $attachment_id, self::META_URL, self::public_url_for( $s['public_url'], $key ) );
			} else {
				$size_keys[ $size ] = $key;
			}
		}
		if ( $size_keys ) {
			update_post_meta( $attachment_id, self::META_SIZES, $size_keys );
		}
		delete_post_meta( $attachment_id, self::META_ERROR );
		return $metadata;
	}

	/**
	 * Serve attachment URL from CDN when copied.
	 *
	 * @param string $url           Local URL.
	 * @param int    $attachment_id Attachment id.
	 * @return string
	 */
	public function filter_attachment_url( $url, $attachment_id ) {
		$cloud = get_post_meta( $attachment_id, self::META_URL, true );
		return $cloud ? $cloud : $url;
	}

	/**
	 * Serve srcset sizes from CDN when copied.
	 *
	 * @param array $sources       Srcset sources.
	 * @param array $size_array    Requested size.
	 * @param string $image_src    Image src.
	 * @param array $image_meta    Image metadata.
	 * @param int   $attachment_id Attachment id.
	 * @return array
	 */
	public function filter_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
		$size_keys = get_post_meta( $attachment_id, self::META_SIZES, true );
		$main_url  = get_post_meta( $attachment_id, self::META_URL, true );
		if ( ! $main_url || ! is_array( $sources ) ) {
			return $sources;
		}
		$public = $this->stored()['public_url'];
		if ( '' === $public ) {
			return $sources;
		}
		$by_file = array();
		if ( is_array( $size_keys ) ) {
			foreach ( $size_keys as $key ) {
				$by_file[ basename( $key ) ] = self::public_url_for( $public, $key );
			}
		}
		$by_file[ basename( wp_parse_url( $main_url, PHP_URL_PATH ) ) ] = $main_url;
		foreach ( $sources as $width => $source ) {
			$file = basename( wp_parse_url( $source['url'], PHP_URL_PATH ) );
			if ( isset( $by_file[ $file ] ) ) {
				$sources[ $width ]['url'] = $by_file[ $file ];
			}
		}
		return $sources;
	}

	/**
	 * Delete cloud objects when attachment is deleted.
	 *
	 * @param int $attachment_id Attachment id.
	 */
	public function delete_cloud_objects( $attachment_id ) {
		if ( ! $this->is_active() ) {
			return;
		}
		$keys   = array();
		$main   = get_post_meta( $attachment_id, self::META_KEY, true );
		$sizes  = get_post_meta( $attachment_id, self::META_SIZES, true );
		if ( $main ) {
			$keys[] = $main;
		}
		if ( is_array( $sizes ) ) {
			$keys = array_merge( $keys, array_values( $sizes ) );
		}
		foreach ( array_unique( $keys ) as $key ) {
			$this->r2_request( 'DELETE', $key );
		}
	}

	/* ---------------- Network settings page ---------------- */

	/**
	 * Handle save/test POSTs.
	 */
	public function handle_actions() {
		if ( ! is_network_admin() || empty( $_POST['esm_cloud_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_cloud_settings' );
		$action   = sanitize_key( wp_unslash( $_POST['esm_cloud_action'] ) );
		$redirect = network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' );

		if ( 'save' === $action ) {
			$in      = isset( $_POST['cloud'] ) && is_array( $_POST['cloud'] ) ? wp_unslash( $_POST['cloud'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
			$current = $this->stored();
			$secret  = isset( $in['secret_access_key'] ) ? trim( (string) $in['secret_access_key'] ) : '';
			$encrypted = $current['secret_encrypted'];
			if ( '' !== $secret ) {
				$encrypted = $this->security->encrypt( $secret );
				if ( false === $encrypted ) {
					wp_safe_redirect( add_query_arg( 'esm_cloud', 'encrypt-error', $redirect ) );
					exit;
				}
			}
			$public_url = self::normalize_public_url( isset( $in['public_url'] ) ? $in['public_url'] : '' );
			update_site_option(
				self::OPTION,
				array(
					'enabled'          => empty( $in['enabled'] ) ? 0 : 1,
					'account_id'       => isset( $in['account_id'] ) ? sanitize_text_field( $in['account_id'] ) : '',
					'bucket'           => isset( $in['bucket'] ) ? sanitize_text_field( $in['bucket'] ) : '',
					'access_key_id'    => isset( $in['access_key_id'] ) ? sanitize_text_field( $in['access_key_id'] ) : '',
					'secret_encrypted' => $encrypted,
					'public_url'       => $public_url,
					'path_prefix'      => isset( $in['path_prefix'] ) ? trim( sanitize_text_field( $in['path_prefix'] ), '/' ) : 'images',
				)
			);
			wp_safe_redirect( add_query_arg( 'esm_cloud', 'saved', $redirect ) );
			exit;
		}

		if ( 'test' === $action ) {
			if ( ! $this->is_active() ) {
				wp_safe_redirect( add_query_arg( 'esm_cloud', 'not-configured', $redirect ) );
				exit;
			}
			$result = $this->test_connection();
			if ( is_wp_error( $result ) ) {
				set_site_transient( 'esm_cloud_test_error', $result->get_error_message(), 300 );
				wp_safe_redirect( add_query_arg( 'esm_cloud', 'test-error', $redirect ) );
			} else {
				wp_safe_redirect( add_query_arg( 'esm_cloud', 'test-ok', $redirect ) );
			}
			exit;
		}
	}

	/**
	 * Render inside Settings > Cloud R2 tab (v1.20.103).
	 */
	public function render_settings_tab() {
		$this->render_network_page( true );
	}

	/**
	 * Render Cloud R2 settings (Settings tab; old page URL
	 * redirects to the tab).
	 *
	 * @param bool $embedded True inside the Settings tab shell.
	 */
	public function render_network_page( $embedded = false ) {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'ecommerce-saas-manager' ) );
		}
		$s      = $this->stored();
		$active = $this->is_active();
		$notice = isset( $_GET['esm_cloud'] ) ? sanitize_key( wp_unslash( $_GET['esm_cloud'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		if ( ! $embedded ) {
			echo '<div class="wrap esm-design-page">';
			echo '<h1>' . esc_html__( 'Cloud R2', 'ecommerce-saas-manager' ) . '</h1>';
		} else {
			echo '<h2>' . esc_html__( 'Cloud R2', 'ecommerce-saas-manager' ) . '</h2>';
		}
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cloud settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'test-ok' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Connection OK — test file uploaded to R2 and removed.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'test-error' === $notice ) {
			$error = get_site_transient( 'esm_cloud_test_error' );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $error ? $error : __( 'Connection test failed.', 'ecommerce-saas-manager' ) ) . '</p></div>';
		} elseif ( 'not-configured' === $notice ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Enable cloud storage and fill every field, then save before testing.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'encrypt-error' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Could not encrypt the secret key. Settings were not saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Cloudflare R2 storage for images. When enabled, every image uploaded by admin or any store owner is copied to R2 automatically (original + sizes) and served from the CDN image URL below. Local files remain as fallback.', 'ecommerce-saas-manager' ) . '</p>';
		printf(
			'<p><strong>%s</strong> <span class="esm-design-badge %s">%s</span></p>',
			esc_html__( 'Status', 'ecommerce-saas-manager' ),
			$active ? 'is-on' : 'is-warn',
			esc_html( $active ? __( 'Active — images go to R2', 'ecommerce-saas-manager' ) : __( 'Not active', 'ecommerce-saas-manager' ) )
		);

		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' ) ) . '" autocomplete="off">';
		wp_nonce_field( 'esm_cloud_settings' );
		echo '<input type="hidden" name="esm_cloud_action" value="save" />';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->field_checkbox( 'enabled', __( 'Enable cloud image storage', 'ecommerce-saas-manager' ), ! empty( $s['enabled'] ), __( 'Auto-upload all new images (admin + every store) to Cloudflare R2.', 'ecommerce-saas-manager' ) );
		$this->field_text( 'account_id', __( 'Cloudflare Account ID', 'ecommerce-saas-manager' ), $s['account_id'], __( 'Cloudflare dashboard > R2 > Account ID (also in the S3 API endpoint).', 'ecommerce-saas-manager' ) );
		$this->field_text( 'bucket', __( 'R2 Bucket name', 'ecommerce-saas-manager' ), $s['bucket'], __( 'Example: shopeyai-images', 'ecommerce-saas-manager' ) );
		$this->field_text( 'access_key_id', __( 'R2 Access Key ID', 'ecommerce-saas-manager' ), $s['access_key_id'], __( 'R2 > Manage API Tokens > Create token (Object Read & Write).', 'ecommerce-saas-manager' ) );
		echo '<tr><th scope="row"><label for="esm-cloud-secret">' . esc_html__( 'R2 Secret Access Key', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input type="password" id="esm-cloud-secret" name="cloud[secret_access_key]" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( '' !== $s['secret_encrypted'] ? __( 'Saved (encrypted) — leave blank to keep', 'ecommerce-saas-manager' ) : '' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Stored encrypted and never shown again.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
		$this->field_text( 'public_url', __( 'CDN Image URL (public)', 'ecommerce-saas-manager' ), $s['public_url'], __( 'Custom domain connected to the bucket, e.g. https://images.shopeyai.com — or the bucket r2.dev URL. Images are served from this URL.', 'ecommerce-saas-manager' ) );
		$this->field_text( 'path_prefix', __( 'Folder prefix in bucket', 'ecommerce-saas-manager' ), $s['path_prefix'], __( 'Images save under prefix/sites/<site-id>/…', 'ecommerce-saas-manager' ) );
		echo '</tbody></table>';
		submit_button( __( 'Save Cloud Settings', 'ecommerce-saas-manager' ) );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' ) ) . '">';
		wp_nonce_field( 'esm_cloud_settings' );
		echo '<input type="hidden" name="esm_cloud_action" value="test" />';
		submit_button( __( 'Test Connection', 'ecommerce-saas-manager' ), 'secondary' );
		echo '</form>';
		if ( ! $embedded ) {
			echo '</div>';
		}
	}

	/**
	 * Text field row.
	 *
	 * @param string $key   Field key.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $help  Help text.
	 */
	private function field_text( $key, $label, $value, $help ) {
		printf(
			'<tr><th scope="row"><label for="esm-cloud-%1$s">%2$s</label></th><td><input type="text" id="esm-cloud-%1$s" name="cloud[%1$s]" value="%3$s" class="regular-text" /><p class="description">%4$s</p></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $value ),
			esc_html( $help )
		);
	}

	/**
	 * Checkbox field row.
	 *
	 * @param string $key     Field key.
	 * @param string $label   Label.
	 * @param bool   $checked Checked.
	 * @param string $help    Help text.
	 */
	private function field_checkbox( $key, $label, $checked, $help ) {
		printf(
			'<tr><th scope="row">%2$s</th><td><label><input type="checkbox" name="cloud[%1$s]" value="1"%3$s /> %4$s</label></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			checked( $checked, true, false ),
			esc_html( $help )
		);
	}
}
