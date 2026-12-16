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
 * deletes its cloud objects. Permanently deleting a site from
 * Network Admin queues background deletion of every cloud object
 * under that site's prefix (v1.20.119); soft-delete to Draft
 * keeps images so the store can be restored. Existing images are copied
 * by the resumable network backfill on the same tab (v1.20.118):
 * cron batches walk every site's image attachments, skip ones
 * already on the CDN, and keep local files untouched.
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
	const TEST_RESULT = 'esm_cloud_last_test_result';
	const BACKFILL    = 'esm_cloud_backfill';
	const BACKFILL_HOOK = 'esm_cloud_backfill_batch';
	const CLEANUP       = 'esm_cloud_site_cleanup';
	const CLEANUP_HOOK  = 'esm_cloud_site_cleanup_batch';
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
		// Existing-images backfill batches (v1.20.118).
		add_action( self::BACKFILL_HOOK, array( $this, 'run_backfill_batch' ) );
		// Permanent site deletion from Network Admin (core
		// wp_delete_site) queues removal of that site's whole
		// R2 prefix. Soft-delete to Draft does not fire this
		// hook, so its images stay for Restore Live (v1.20.119).
		add_action( 'wp_delete_site', array( $this, 'queue_site_cloud_cleanup' ) );
		add_action( self::CLEANUP_HOOK, array( $this, 'run_site_cleanup_batch' ) );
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
		$s      = array_merge(
			array(
				'enabled'          => 0,
				'account_id'       => '',
				'jurisdiction'     => '',
				'bucket'           => '',
				'access_key_id'    => '',
				'secret_encrypted' => '',
				'public_url'       => '',
				'path_prefix'      => 'images',
				'environment'      => '', // 'dev-test' when saved on dev (v1.20.160).
			),
			$stored
		);
		// Normalize on read too, so values already saved in a
		// pasted-endpoint / pasted-URL form start working after
		// update without the admin having to re-save (v1.20.115,
		// R2 test returned HTTP 403 with no usable detail).
		$parsed            = self::parse_account_id( $s['account_id'] );
		$s['account_id']   = $parsed['account_id'];
		$s['jurisdiction'] = self::normalize_jurisdiction( $s['jurisdiction'] );
		if ( '' === $s['jurisdiction'] ) {
			$s['jurisdiction'] = $parsed['jurisdiction'];
		}
		$s['bucket']        = self::normalize_bucket( $s['bucket'] );
		$s['access_key_id'] = self::normalize_credential_value( $s['access_key_id'] );
		$s['public_url']    = self::normalize_public_url( $s['public_url'] );
		$s['path_prefix']   = trim( (string) $s['path_prefix'], '/' );
		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			// Dev (v1.20.160): copied live R2 credentials read as
			// removed. Only a separate dev-test bucket saved while
			// on dev (environment marker) is honored, and never
			// the live bucket / live CDN host. Saving on dev
			// deletes the copied live credentials from the dev DB.
			$public_host = strtolower( (string) parse_url( $s['public_url'], PHP_URL_HOST ) );
			$is_dev_test = isset( $s['environment'] ) && 'dev-test' === $s['environment']
				&& 'shopeyai' !== $s['bucket']
				&& 'image.shopeyai.com' !== $public_host;
			if ( ! $is_dev_test ) {
				$s['enabled']          = 0;
				$s['account_id']       = '';
				$s['jurisdiction']     = '';
				$s['bucket']           = '';
				$s['access_key_id']    = '';
				$s['secret_encrypted'] = '';
				$s['public_url']       = '';
				$s['environment']      = '';
			} else {
				// Dev objects never share the live folder prefix.
				$base_prefix      = preg_replace( '/^(dev-)+/', '', ltrim( $s['path_prefix'], '/' ) );
				$s['path_prefix'] = 'dev-' . ( '' !== $base_prefix ? $base_prefix : 'images' );
			}
		}
		return $s;
	}

	/**
	 * Jurisdictions with their own R2 endpoint host.
	 *
	 * @return string[]
	 */
	public static function jurisdictions() {
		return array( 'eu', 'us', 'fedramp' );
	}

	/**
	 * Normalize a jurisdiction value ('' = default endpoint).
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	public static function normalize_jurisdiction( $value ) {
		$value = strtolower( trim( (string) $value ) );
		return in_array( $value, self::jurisdictions(), true ) ? $value : '';
	}

	/**
	 * Parse an Account ID field that may contain a pasted S3
	 * endpoint URL (https://<account>[.<jurisdiction>].
	 * r2.cloudflarestorage.com), a bucket-hosted endpoint
	 * (https://<bucket>.<account>.r2.cloudflarestorage.com), a
	 * dashboard URL, or the bare account ID.
	 *
	 * @param string $raw Raw field value.
	 * @return array{account_id:string,jurisdiction:string}
	 */
	public static function parse_account_id( $raw ) {
		$value = trim( (string) $raw, " \t\n\r\0\x0B\"'" );
		$value = preg_replace( '/\s+/', '', $value );
		if ( '' === $value ) {
			return array(
				'account_id'   => '',
				'jurisdiction' => '',
			);
		}
		$host = $value;
		$path = '';
		if ( preg_match( '#^https?://#i', $value ) ) {
			$parts = parse_url( $value );
			$host  = isset( $parts['host'] ) ? $parts['host'] : '';
			$path  = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
		} else {
			$slash = strpos( $value, '/' );
			if ( false !== $slash ) {
				$host = substr( $value, 0, $slash );
				$path = trim( substr( $value, $slash + 1 ), '/' );
			}
		}
		$host = strtolower( trim( preg_replace( '/:\d+$/', '', $host ), '.' ) );
		// Dashboard URL: dash.cloudflare.com/<account-id>/...
		if ( 'dash.cloudflare.com' === $host && '' !== $path ) {
			$first = explode( '/', $path )[0];
			return array(
				'account_id'   => strtolower( $first ),
				'jurisdiction' => '',
			);
		}
		$suffix = '.r2.cloudflarestorage.com';
		if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
			$labels = explode( '.', substr( $host, 0, -strlen( $suffix ) ) );
			$last   = end( $labels );
			if ( in_array( $last, self::jurisdictions(), true ) && count( $labels ) >= 2 ) {
				return array(
					'account_id'   => $labels[ count( $labels ) - 2 ],
					'jurisdiction' => $last,
				);
			}
			return array(
				'account_id'   => $last,
				'jurisdiction' => '',
			);
		}
		// Bare "<account>.<jurisdiction>" or plain account ID.
		$labels = explode( '.', $host );
		if ( 2 === count( $labels ) && in_array( $labels[1], self::jurisdictions(), true ) ) {
			return array(
				'account_id'   => $labels[0],
				'jurisdiction' => $labels[1],
			);
		}
		return array(
			'account_id'   => $labels[0],
			'jurisdiction' => '',
		);
	}

	/**
	 * Normalize a bucket field that may contain a pasted bucket
	 * URL / endpoint instead of the bare bucket name.
	 *
	 * @param string $raw Raw field value.
	 * @return string
	 */
	public static function normalize_bucket( $raw ) {
		$value = trim( (string) $raw, " \t\n\r\0\x0B\"'" );
		$value = preg_replace( '/\s+/', '', $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '#^https?://#i', $value ) || false !== strpos( $value, '.r2.cloudflarestorage.com' ) ) {
			$url   = preg_match( '#^https?://#i', $value ) ? $value : 'https://' . $value;
			$parts = parse_url( $url );
			$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
			$path  = isset( $parts['path'] ) ? trim( $parts['path'], '/' ) : '';
			$suffix = '.r2.cloudflarestorage.com';
			if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
				$labels = explode( '.', substr( $host, 0, -strlen( $suffix ) ) );
				// <bucket>.<account>[.<jurisdiction>] hosted style.
				$strip = in_array( end( $labels ), self::jurisdictions(), true ) ? 2 : 1;
				if ( count( $labels ) > $strip ) {
					return $labels[0];
				}
				// <account>.r2.../<bucket> path style.
				return '' !== $path ? strtolower( explode( '/', $path )[0] ) : '';
			}
			if ( '' !== $path ) {
				return strtolower( explode( '/', $path )[0] );
			}
			return explode( '.', $host )[0];
		}
		return strtolower( trim( explode( '/', $value )[0], '.' ) );
	}

	/**
	 * Clean a pasted credential (whitespace/quotes removed).
	 *
	 * @param string $raw Raw value.
	 * @return string
	 */
	public static function normalize_credential_value( $raw ) {
		return trim( preg_replace( '/\s+/', '', (string) $raw ), "\"'" );
	}

	/**
	 * Normalize the Access Key ID / Secret Access Key pair.
	 *
	 * R2 S3 credentials are a 32-char hex Access Key ID (the API
	 * token ID) and a 64-char hex Secret Access Key (the SHA-256
	 * hash of the API token value). Two paste mistakes caused
	 * HTTP 403 in the field and are repaired here: the pair
	 * pasted into each other's fields, and the raw Cloudflare
	 * API token value pasted as the secret (hashed to derive
	 * the real Secret Access Key, per Cloudflare's R2 auth docs).
	 *
	 * @param string $access_key_id Raw access key.
	 * @param string $secret        Raw secret.
	 * @return array{access_key_id:string,secret:string}
	 */
	public static function normalize_credentials( $access_key_id, $secret ) {
		$access = self::normalize_credential_value( $access_key_id );
		$secret = self::normalize_credential_value( $secret );
		if ( preg_match( '/^[a-f0-9]{64}$/i', $access ) && preg_match( '/^[a-f0-9]{32}$/i', $secret ) ) {
			$swap   = $access;
			$access = $secret;
			$secret = $swap;
		}
		if ( '' !== $secret && ! preg_match( '/^[a-f0-9]{64}$/i', $secret ) ) {
			$secret = hash( 'sha256', $secret );
		}
		return array(
			'access_key_id' => $access,
			'secret'        => strtolower( $secret ),
		);
	}

	/**
	 * S3 endpoint host for the account (+ jurisdiction).
	 *
	 * @param string $account_id   Account ID.
	 * @param string $jurisdiction Jurisdiction ('' = default).
	 * @return string
	 */
	public static function endpoint_host( $account_id, $jurisdiction = '' ) {
		$jurisdiction = self::normalize_jurisdiction( $jurisdiction );
		return $account_id . ( '' !== $jurisdiction ? '.' . $jurisdiction : '' ) . '.r2.cloudflarestorage.com';
	}

	/**
	 * Extract the S3 error code/message from an R2 XML body.
	 *
	 * @param string $body Response body.
	 * @return array{code:string,message:string}
	 */
	public static function parse_r2_error( $body ) {
		$code    = '';
		$message = '';
		if ( is_string( $body ) && '' !== $body ) {
			if ( preg_match( '#<Code>([^<]+)</Code>#', $body, $m ) ) {
				$code = trim( $m[1] );
			}
			if ( preg_match( '#<Message>([^<]+)</Message>#', $body, $m ) ) {
				$message = trim( html_entity_decode( $m[1], ENT_QUOTES, 'UTF-8' ) );
			}
		}
		return array(
			'code'    => substr( $code, 0, 80 ),
			'message' => substr( $message, 0, 200 ),
		);
	}

	/**
	 * Plain-language fix hint for a known R2 error code.
	 *
	 * @param string $error_code S3 error code.
	 * @return string
	 */
	public static function r2_error_hint( $error_code ) {
		switch ( $error_code ) {
			case 'SignatureDoesNotMatch':
				return __( 'The Secret Access Key does not match. Re-copy the 64-character Secret Access Key from the R2 API token (or paste the token value — it is converted automatically), and check the Account ID.', 'ecommerce-saas-manager' );
			case 'InvalidAccessKeyId':
				return __( 'The Access Key ID was not found. Re-copy the 32-character Access Key ID, or create a new R2 API token and save both keys again.', 'ecommerce-saas-manager' );
			case 'AccessDenied':
				return __( 'The API token cannot write to this bucket. In Cloudflare, the token needs Object Read & Write permission scoped to this exact bucket; also check the bucket name and jurisdiction.', 'ecommerce-saas-manager' );
			case 'NoSuchBucket':
				return __( 'Bucket not found on this account. Check the bucket name, Account ID, and jurisdiction (EU/US/FedRAMP buckets need their jurisdiction selected).', 'ecommerce-saas-manager' );
			case 'InvalidBucketName':
				return __( 'The bucket name is not valid. Enter only the bucket name, for example shopeyai-images.', 'ecommerce-saas-manager' );
			default:
				return __( 'Check Account ID, bucket name, jurisdiction, and that the token has Object Read & Write on this bucket.', 'ecommerce-saas-manager' );
		}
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
	 * Normalized S3 credential pair actually used for signing.
	 *
	 * @return array{access_key_id:string,secret:string}
	 */
	public function credentials() {
		return self::normalize_credentials( $this->stored()['access_key_id'], $this->secret() );
	}

	/**
	 * Whether account/bucket/keys are present (enough to test).
	 * The connection test must work before enabling uploads or
	 * setting the CDN URL, so it does not require either.
	 *
	 * @return bool
	 */
	public function is_configured() {
		$s           = $this->stored();
		$credentials = $this->credentials();
		return '' !== $s['account_id'] && '' !== $s['bucket']
			&& '' !== $credentials['access_key_id'] && '' !== $credentials['secret'];
	}

	/**
	 * Whether cloud upload is enabled and fully configured.
	 *
	 * @return bool
	 */
	public function is_active() {
		// Dev copy (v1.20.160): stored() blanks copied live
		// credentials, so this is only true with a separate
		// dev-test bucket saved on dev. No constant can make
		// dev write to the live bucket.
		$s = $this->stored();
		return ! empty( $s['enabled'] )
			&& $this->is_configured()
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

	/**
	 * R2 prefix holding every cloud image for one site.
	 *
	 * @param int    $blog_id Site id.
	 * @param string $prefix  Configured folder prefix.
	 * @return string Prefix with trailing slash.
	 */
	public static function site_prefix( $blog_id, $prefix ) {
		$prefix = trim( (string) $prefix, '/' );
		$parts  = array_filter( array( $prefix, 'sites', (string) (int) $blog_id ) );
		return implode( '/', $parts ) . '/';
	}

	/**
	 * Parse an S3 ListObjectsV2 XML response (pure).
	 *
	 * @param string $body XML body.
	 * @return array{keys:string[],truncated:bool}
	 */
	public static function parse_list_objects( $body ) {
		$keys = array();
		if ( preg_match_all( '#<Key>(.*?)</Key>#s', (string) $body, $matches ) ) {
			foreach ( $matches[1] as $key ) {
				$key = html_entity_decode( trim( $key ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
				if ( '' !== $key ) {
					$keys[] = $key;
				}
			}
		}
		return array(
			'keys'      => array_values( array_unique( $keys ) ),
			'truncated' => false !== stripos( (string) $body, '<IsTruncated>true</IsTruncated>' ),
		);
	}

	/* ---------------- R2 S3 SigV4 ---------------- */

	/**
	 * Signed R2 request (S3-compatible, region "auto").
	 *
	 * @param string $method       HTTP method.
	 * @param string $key          Object key ('' for bucket).
	 * @param string $body         Request body.
	 * @param string $content_type Content type.
	 * @param array  $query        Query parameters to sign/send.
	 * @param bool   $return_body  Return response body on success.
	 * @param int    $timeout      Request timeout seconds.
	 * @return true|string|\WP_Error
	 */
	private function r2_request( $method, $key, $body = '', $content_type = 'application/octet-stream', $query = array(), $return_body = false, $timeout = 60 ) {
		$s           = $this->stored();
		$credentials = $this->credentials();
		$host        = self::endpoint_host( $s['account_id'], $s['jurisdiction'] );
		$path    = '/' . $s['bucket'] . ( '' !== $key ? '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $key ) ) ) : '' );
		ksort( $query );
		$query_parts = array();
		foreach ( $query as $name => $value ) {
			$query_parts[] = rawurlencode( (string) $name ) . '=' . rawurlencode( (string) $value );
		}
		$query_string = implode( '&', $query_parts );
		$url          = 'https://' . $host . $path . ( '' !== $query_string ? '?' . $query_string : '' );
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
			// Sign every header we send (Cache-Control included)
			// so nothing on the wire differs from the signature.
			$headers['cache-control'] = 'public, max-age=31536000, immutable';
			$headers['content-type']  = $content_type;
		}
		ksort( $headers );
		$canonical_headers = '';
		foreach ( $headers as $name => $value ) {
			$canonical_headers .= $name . ':' . trim( $value ) . "\n";
		}
		$signed_headers = implode( ';', array_keys( $headers ) );
		$canonical      = implode( "\n", array( $method, $path, $query_string, $canonical_headers, $signed_headers, $hash ) );
		$scope          = $date . '/auto/s3/aws4_request';
		$string_to_sign = implode( "\n", array( 'AWS4-HMAC-SHA256', $amzdate, $scope, hash( 'sha256', $canonical ) ) );

		$k_date    = hash_hmac( 'sha256', $date, 'AWS4' . $credentials['secret'], true );
		$k_region  = hash_hmac( 'sha256', 'auto', $k_date, true );
		$k_service = hash_hmac( 'sha256', 's3', $k_region, true );
		$k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
		$signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

		$request_headers = array(
			'Authorization'        => 'AWS4-HMAC-SHA256 Credential=' . $credentials['access_key_id'] . '/' . $scope
				. ', SignedHeaders=' . $signed_headers . ', Signature=' . $signature,
			'x-amz-content-sha256' => $hash,
			'x-amz-date'           => $amzdate,
		);
		if ( 'PUT' === $method ) {
			$request_headers['Content-Type']  = $headers['content-type'];
			$request_headers['Cache-Control'] = $headers['cache-control'];
		}

		$response = wp_remote_request(
			$url,
			array(
				'method'  => $method,
				'headers' => $request_headers,
				'body'    => $body,
				'timeout' => max( 5, (int) $timeout ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			// Surface R2's own S3 error code/message — a bare
			// "HTTP 403" gave the admin nothing to act on.
			$error   = self::parse_r2_error( wp_remote_retrieve_body( $response ) );
			$detail  = '' !== $error['code'] ? $error['code'] : __( 'unknown error', 'ecommerce-saas-manager' );
			if ( '' !== $error['message'] && $error['message'] !== $error['code'] ) {
				$detail .= ': ' . $error['message'];
			}
			return new \WP_Error(
				'esm_cloud_http_' . $code,
				sprintf(
					/* translators: 1: HTTP status code, 2: R2 error code/message, 3: fix hint. */
					__( 'Cloudflare R2 returned HTTP %1$d (%2$s). %3$s', 'ecommerce-saas-manager' ),
					$code,
					$detail,
					self::r2_error_hint( $error['code'] )
				)
			);
		}
		return $return_body ? wp_remote_retrieve_body( $response ) : true;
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
		// Local fallback stays; never block the upload.
		// Force: a regenerated/edited image must refresh the CDN copy.
		$this->upload_attachment_files( $attachment_id, $metadata, true );
		return $metadata;
	}

	/**
	 * Whether an attachment is already fully on the CDN
	 * (original URL saved and every generated size copied).
	 *
	 * @param bool  $has_url        META_URL present.
	 * @param array $saved_sizes    META_SIZES map.
	 * @param array $metadata_sizes Metadata sizes map.
	 * @return bool
	 */
	public static function backfill_is_complete( $has_url, $saved_sizes, $metadata_sizes ) {
		if ( ! $has_url ) {
			return false;
		}
		if ( empty( $metadata_sizes ) || ! is_array( $metadata_sizes ) ) {
			return true;
		}
		$saved = is_array( $saved_sizes ) ? $saved_sizes : array();
		foreach ( $metadata_sizes as $size => $info ) {
			if ( ! empty( $info['file'] ) && empty( $saved[ $size ] ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Backfill progress percent (0-100).
	 *
	 * @param int $scanned Processed attachments.
	 * @param int $total   Total attachments at start.
	 * @return int
	 */
	public static function backfill_percent( $scanned, $total ) {
		if ( $total <= 0 ) {
			return 100;
		}
		return min( 100, (int) floor( ( $scanned / $total ) * 100 ) );
	}

	/**
	 * Copy one image attachment (original + sizes + unscaled
	 * original) to R2 and save the CDN meta. Shared by the
	 * auto-upload hook and the existing-images backfill; runs
	 * inside the attachment's own site context. Idempotent:
	 * re-running overwrites the same object keys. Local files
	 * are never changed or deleted.
	 *
	 * @param int   $attachment_id Attachment id (current site).
	 * @param array $metadata      Attachment metadata.
	 * @param bool  $force         Re-copy even if already on CDN.
	 * @return array{status:string,files:int,error:string}
	 *               status: uploaded|skipped|failed.
	 */
	public function upload_attachment_files( $attachment_id, $metadata, $force = false ) {
		$fail = function ( $message ) use ( $attachment_id ) {
			update_post_meta( $attachment_id, self::META_ERROR, $message );
			return array(
				'status' => 'failed',
				'files'  => 0,
				'error'  => $message,
			);
		};
		$mime = (string) get_post_mime_type( $attachment_id );
		if ( 0 !== strpos( $mime, 'image/' ) ) {
			return array(
				'status' => 'skipped',
				'files'  => 0,
				'error'  => '',
			);
		}
		if ( ! is_array( $metadata ) ) {
			$metadata = array();
		}
		if ( empty( $metadata['file'] ) ) {
			// Old attachments can lack generated metadata; the
			// attached-file path is enough for the original.
			$attached = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
			if ( '' === $attached ) {
				return $fail( __( 'No attached file path saved for this image.', 'ecommerce-saas-manager' ) );
			}
			$metadata['file'] = $attached;
		}
		$saved_sizes = get_post_meta( $attachment_id, self::META_SIZES, true );
		if ( ! $force && self::backfill_is_complete( (bool) get_post_meta( $attachment_id, self::META_URL, true ), $saved_sizes, isset( $metadata['sizes'] ) ? $metadata['sizes'] : array() ) ) {
			return array(
				'status' => 'skipped',
				'files'  => 0,
				'error'  => '',
			);
		}
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return $fail( (string) $uploads['error'] );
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
		if ( ! empty( $metadata['original_image'] ) ) {
			$files['_original'] = $dir . $metadata['original_image'];
		}

		$size_keys  = is_array( $saved_sizes ) ? $saved_sizes : array();
		$done_keys  = array();
		$copied     = 0;
		$missing    = array();
		foreach ( $files as $size => $rel ) {
			$key = self::object_key( get_current_blog_id(), $s['path_prefix'], $rel );
			if ( isset( $done_keys[ $key ] ) ) {
				// Two sizes sharing one file: upload once.
				if ( '' !== $size ) {
					$size_keys[ $size ] = $key;
				}
				continue;
			}
			$path = $base_dir . $rel;
			if ( ! file_exists( $path ) ) {
				$missing[] = $rel;
				continue;
			}
			$body = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload file.
			if ( false === $body ) {
				$missing[] = $rel;
				continue;
			}
			$type   = '' === $size || '_original' === $size ? $mime : ( isset( $metadata['sizes'][ $size ]['mime-type'] ) ? $metadata['sizes'][ $size ]['mime-type'] : $mime );
			$result = $this->r2_request( 'PUT', $key, $body, $type );
			if ( is_wp_error( $result ) ) {
				if ( $size_keys ) {
					update_post_meta( $attachment_id, self::META_SIZES, $size_keys );
				}
				return $fail( $result->get_error_message() );
			}
			$done_keys[ $key ] = true;
			++$copied;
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
		if ( in_array( $relative, $missing, true ) ) {
			return $fail(
				sprintf(
					/* translators: %s: uploads-relative file path. */
					__( 'Original image file missing on server: %s', 'ecommerce-saas-manager' ),
					$relative
				)
			);
		}
		delete_post_meta( $attachment_id, self::META_ERROR );
		return array(
			'status' => 'uploaded',
			'files'  => $copied,
			'error'  => '',
		);
	}

	/**
	 * Serve attachment URL from CDN when copied.
	 *
	 * @param string $url           Local URL.
	 * @param int    $attachment_id Attachment id.
	 * @return string
	 */
	public function filter_attachment_url( $url, $attachment_id ) {
		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() && ! $this->is_active() ) {
			// Copied attachment meta points at the live CDN;
			// dev serves its own local copies instead.
			return $url;
		}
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
		// Cleanup runs even if uploads were later disabled,
		// as long as the bucket credentials are still saved.
		if ( ! $this->is_configured() ) {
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

	/* ---------------- Deleted-site cloud cleanup ---------------- */

	/**
	 * Saved deleted-site cleanup queue + last completed job.
	 *
	 * @return array{jobs:array,last:array}
	 */
	public function cleanup_state() {
		$state = get_site_option( self::CLEANUP, array() );
		$state = is_array( $state ) ? $state : array();
		return array(
			'jobs' => isset( $state['jobs'] ) && is_array( $state['jobs'] ) ? array_values( $state['jobs'] ) : array(),
			'last' => isset( $state['last'] ) && is_array( $state['last'] ) ? $state['last'] : array(),
		);
	}

	/**
	 * Persist cleanup queue.
	 *
	 * @param array $state Queue state.
	 */
	private function save_cleanup_state( $state ) {
		update_site_option( self::CLEANUP, $state );
	}

	/**
	 * Queue cloud cleanup after a site is permanently deleted
	 * from Network Admin (wp_delete_site). Only that site's
	 * prefix (prefix/sites/<id>/) is ever listed/deleted, in
	 * background batches so a store with thousands of image
	 * files cannot time out the admin delete request.
	 * Soft-delete to Draft never reaches this hook.
	 *
	 * @param object|array|int $old_site Deleted site.
	 */
	public function queue_site_cloud_cleanup( $old_site ) {
		$blog_id = 0;
		if ( is_object( $old_site ) && isset( $old_site->id ) ) {
			$blog_id = (int) $old_site->id;
		} elseif ( is_array( $old_site ) && isset( $old_site['id'] ) ) {
			$blog_id = (int) $old_site['id'];
		} elseif ( is_numeric( $old_site ) ) {
			$blog_id = (int) $old_site;
		}
		if ( $blog_id <= 1 ) {
			return; // Main site is never cloud-purged here.
		}
		$prefix = self::site_prefix( $blog_id, $this->stored()['path_prefix'] );
		$state  = $this->cleanup_state();
		foreach ( $state['jobs'] as $job ) {
			if ( (int) $job['blog_id'] === $blog_id && (string) $job['prefix'] === $prefix ) {
				$this->schedule_site_cleanup();
				return;
			}
		}
		$state['jobs'][] = array(
			'blog_id'      => $blog_id,
			'prefix'       => $prefix,
			'queued'       => time(),
			'deleted'      => 0,
			'failed'       => 0,
			'empty_checks' => 0,
			'last_error'   => '',
			'updated'      => time(),
		);
		$this->save_cleanup_state( $state );
		$this->schedule_site_cleanup();
	}

	/**
	 * Queue the next cleanup batch and nudge WP-Cron.
	 *
	 * @param int $delay Seconds from now.
	 */
	private function schedule_site_cleanup( $delay = 5 ) {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_single_event( time() + max( 1, (int) $delay ), self::CLEANUP_HOOK );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * One cleanup batch: list the deleted site's prefix and
	 * delete objects (originals, sizes, orphans). Completion
	 * needs two empty listings five minutes apart, so an
	 * in-flight backfill/upload finishing after the delete
	 * cannot leave recreated objects behind.
	 */
	public function run_site_cleanup_batch() {
		$state = $this->cleanup_state();
		if ( empty( $state['jobs'] ) ) {
			return;
		}
		if ( get_site_transient( 'esm_cloud_cleanup_lock' ) ) {
			$this->schedule_site_cleanup( 60 );
			return;
		}
		set_site_transient( 'esm_cloud_cleanup_lock', 1, 180 );
		try {
			$job = $state['jobs'][0];
			if ( function_exists( 'get_site' ) && get_site( (int) $job['blog_id'] ) ) {
				// Site ID exists again: never purge a live site.
				array_shift( $state['jobs'] );
				$job['last_error'] = __( 'Cleanup cancelled because this site ID exists again.', 'ecommerce-saas-manager' );
				$job['finished']   = time();
				$state['last']     = $job;
				$this->save_cleanup_state( $state );
				if ( ! empty( $state['jobs'] ) ) {
					$this->schedule_site_cleanup();
				}
				return;
			}
			if ( ! $this->is_configured() ) {
				$job['last_error'] = __( 'R2 credentials are not saved, so deleted-site cloud cleanup is waiting. Save Account ID, bucket, Access Key ID and Secret Access Key above; cleanup then runs automatically.', 'ecommerce-saas-manager' );
				$job['updated']    = time();
				$state['jobs'][0]  = $job;
				$this->save_cleanup_state( $state );
				$this->schedule_site_cleanup( 3600 );
				return;
			}
			$prefix = (string) $job['prefix'];
			$body   = $this->r2_request(
				'GET',
				'',
				'',
				'application/octet-stream',
				array(
					'list-type' => '2',
					'max-keys'  => '1000',
					'prefix'    => $prefix,
				),
				true,
				30
			);
			if ( is_wp_error( $body ) ) {
				++$job['failed'];
				$job['last_error'] = $body->get_error_message();
				$job['updated']    = time();
				$state['jobs'][0]  = $job;
				$this->save_cleanup_state( $state );
				$this->schedule_site_cleanup( 300 );
				return;
			}
			$listed = self::parse_list_objects( $body );
			// Defense in depth: never delete outside the exact
			// deleted-site prefix, whatever the listing returns.
			$keys = array_values(
				array_filter(
					$listed['keys'],
					function ( $key ) use ( $prefix ) {
						return 0 === strpos( $key, $prefix );
					}
				)
			);
			if ( ! $keys ) {
				++$job['empty_checks'];
				$job['last_error'] = '';
				$job['updated']    = time();
				if ( $job['empty_checks'] >= 2 ) {
					array_shift( $state['jobs'] );
					$job['finished'] = time();
					$state['last']   = $job;
					$this->save_cleanup_state( $state );
					if ( ! empty( $state['jobs'] ) ) {
						$this->schedule_site_cleanup();
					}
					return;
				}
				$state['jobs'][0] = $job;
				$this->save_cleanup_state( $state );
				$this->schedule_site_cleanup( 300 );
				return;
			}
			$job['empty_checks'] = 0;
			$deadline            = time() + 25;
			$attempted           = 0;
			$errors              = 0;
			foreach ( $keys as $key ) {
				if ( $attempted >= 100 || time() >= $deadline ) {
					break;
				}
				++$attempted;
				$result = $this->r2_request( 'DELETE', $key, '', 'application/octet-stream', array(), false, 15 );
				if ( is_wp_error( $result ) ) {
					++$job['failed'];
					++$errors;
					$job['last_error'] = $result->get_error_message();
					if ( $errors >= 3 ) {
						break;
					}
				} else {
					++$job['deleted'];
				}
			}
			if ( 0 === $errors ) {
				$job['last_error'] = '';
			}
			$job['updated']   = time();
			$state['jobs'][0] = $job;
			$this->save_cleanup_state( $state );
			$this->schedule_site_cleanup( $errors ? 300 : 5 );
		} finally {
			delete_site_transient( 'esm_cloud_cleanup_lock' );
		}
	}

	/* ---------------- Existing-images backfill ---------------- */

	/**
	 * Saved backfill state with defaults.
	 *
	 * @return array
	 */
	public function backfill_state() {
		$state = get_site_option( self::BACKFILL, array() );
		$state = is_array( $state ) ? $state : array();
		return array_merge(
			array(
				'status'      => 'idle', // idle|running|paused|stopped|done.
				'sites'       => array(),
				'site_index'  => 0,
				'last_id'     => 0,
				'current_blog' => 0,
				'total'       => 0,
				'already'     => 0,
				'scanned'     => 0,
				'uploaded'    => 0,
				'files'       => 0,
				'skipped'     => 0,
				'failed'      => 0,
				'last_error'  => '',
				'started'     => 0,
				'finished'    => 0,
				'updated'     => 0,
			),
			$state
		);
	}

	/**
	 * Persist backfill state.
	 *
	 * @param array $state State.
	 */
	private function save_backfill_state( $state ) {
		$state['updated'] = time();
		update_site_option( self::BACKFILL, $state );
	}

	/**
	 * Image attachment counts for one site (current context).
	 *
	 * @return array{total:int,already:int}
	 */
	private function backfill_site_counts() {
		global $wpdb;
		$total = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- count only.
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'"
		);
		$already = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- count only.
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s AND m.meta_value <> '' WHERE p.post_type = 'attachment' AND p.post_mime_type LIKE 'image/%%'",
				self::META_URL
			)
		);
		return array(
			'total'   => $total,
			'already' => $already,
		);
	}

	/**
	 * Start (or resume) the backfill. A fresh run snapshots
	 * every site and counts its images; resume keeps the
	 * cursor/counters. Already-on-CDN images are skipped by
	 * the batch, so re-running is always safe.
	 *
	 * @return bool False when cloud storage is not active.
	 */
	public function start_backfill() {
		if ( ! $this->is_active() ) {
			return false;
		}
		$state = $this->backfill_state();
		if ( in_array( $state['status'], array( 'running', 'paused' ), true ) && ! empty( $state['sites'] ) ) {
			$state['status'] = 'running';
			$this->save_backfill_state( $state );
			$this->schedule_backfill();
			return true;
		}
		$site_ids = function_exists( 'get_sites' )
			? get_sites(
				array(
					'fields'   => 'ids',
					'number'   => 0,
					'archived' => 0,
					'deleted'  => 0,
					'spam'     => 0,
				)
			)
			: array( get_current_blog_id() );
		$total    = 0;
		$already  = 0;
		foreach ( $site_ids as $blog_id ) {
			if ( function_exists( 'get_site' ) && ! get_site( (int) $blog_id ) ) {
				continue;
			}
			switch_to_blog( (int) $blog_id );
			$counts   = $this->backfill_site_counts();
			$total   += $counts['total'];
			$already += $counts['already'];
			restore_current_blog();
		}
		$this->save_backfill_state(
			array(
				'status'       => 'running',
				'sites'        => array_map( 'intval', $site_ids ),
				'site_index'   => 0,
				'last_id'      => 0,
				'current_blog' => 0,
				'total'        => $total,
				'already'      => $already,
				'scanned'      => 0,
				'uploaded'     => 0,
				'files'        => 0,
				'skipped'      => 0,
				'failed'       => 0,
				'last_error'   => '',
				'started'      => time(),
				'finished'     => 0,
			)
		);
		$this->schedule_backfill();
		return true;
	}

	/**
	 * Stop the backfill (cursor kept in the saved state;
	 * starting again after a stop begins a fresh scan, which
	 * skips everything already copied).
	 */
	public function stop_backfill() {
		$state           = $this->backfill_state();
		$state['status'] = 'stopped';
		$this->save_backfill_state( $state );
		wp_clear_scheduled_hook( self::BACKFILL_HOOK );
	}

	/**
	 * Queue the next batch and nudge WP-Cron.
	 */
	private function schedule_backfill() {
		if ( ! wp_next_scheduled( self::BACKFILL_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::BACKFILL_HOOK );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
	}

	/**
	 * One backfill batch (WP-Cron or "Run next batch now"):
	 * time-boxed, walks site by site in attachment-id order,
	 * saves the cursor, and queues the next batch until done.
	 */
	public function run_backfill_batch() {
		$state = $this->backfill_state();
		if ( 'running' !== $state['status'] ) {
			return;
		}
		if ( get_site_transient( 'esm_cloud_backfill_lock' ) ) {
			$this->schedule_backfill();
			return;
		}
		set_site_transient( 'esm_cloud_backfill_lock', 1, 180 );
		try {
			if ( ! $this->is_active() ) {
				$state['status']     = 'paused';
				$state['last_error'] = __( 'Cloud storage is not active (enable it, save, and pass Test Connection), then resume the backfill.', 'ecommerce-saas-manager' );
				$this->save_backfill_state( $state );
				return;
			}
			global $wpdb;
			$deadline  = time() + 25;
			$processed = 0;
			while ( $processed < 40 && time() < $deadline ) {
				if ( $state['site_index'] >= count( $state['sites'] ) ) {
					$state['status']       = 'done';
					$state['finished']     = time();
					$state['current_blog'] = 0;
					$this->save_backfill_state( $state );
					return;
				}
				$blog_id               = (int) $state['sites'][ $state['site_index'] ];
				if ( function_exists( 'get_site' ) && ! get_site( $blog_id ) ) {
					++$state['site_index'];
					$state['last_id'] = 0;
					continue;
				}
				$state['current_blog'] = $blog_id;
				switch_to_blog( $blog_id );
				$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- cursor scan.
					$wpdb->prepare(
						"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%%' AND ID > %d ORDER BY ID ASC LIMIT 10",
						(int) $state['last_id']
					)
				);
				if ( ! $ids ) {
					restore_current_blog();
					++$state['site_index'];
					$state['last_id'] = 0;
					continue;
				}
				foreach ( $ids as $attachment_id ) {
					$attachment_id    = (int) $attachment_id;
					$state['last_id'] = $attachment_id;
					$metadata         = wp_get_attachment_metadata( $attachment_id );
					$result           = $this->upload_attachment_files( $attachment_id, is_array( $metadata ) ? $metadata : array() );
					++$state['scanned'];
					++$processed;
					if ( 'uploaded' === $result['status'] ) {
						++$state['uploaded'];
						$state['files'] += (int) $result['files'];
					} elseif ( 'skipped' === $result['status'] ) {
						++$state['skipped'];
					} else {
						++$state['failed'];
						$state['last_error'] = sprintf(
							/* translators: 1: site id, 2: attachment id, 3: error message. */
							__( 'Site %1$d, image %2$d: %3$s', 'ecommerce-saas-manager' ),
							$blog_id,
							$attachment_id,
							$result['error']
						);
					}
					if ( $processed >= 40 || time() >= $deadline ) {
						break;
					}
				}
				restore_current_blog();
				$this->save_backfill_state( $state );
			}
			$this->save_backfill_state( $state );
			if ( 'running' === $state['status'] ) {
				$this->schedule_backfill();
			}
		} finally {
			delete_site_transient( 'esm_cloud_backfill_lock' );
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
					wp_safe_redirect( add_query_arg( 'esm_r2', 'secret', $redirect ) );
					exit;
				}
			}
			$public_url   = self::normalize_public_url( isset( $in['public_url'] ) ? $in['public_url'] : '' );
			$parsed       = self::parse_account_id( isset( $in['account_id'] ) ? sanitize_text_field( $in['account_id'] ) : '' );
			$jurisdiction = self::normalize_jurisdiction( isset( $in['jurisdiction'] ) ? sanitize_key( $in['jurisdiction'] ) : '' );
			if ( '' === $jurisdiction ) {
				$jurisdiction = $parsed['jurisdiction'];
			}
			// A saved settings change makes any previous test
			// result stale; hide it until Test is run again.
			delete_site_option( self::TEST_RESULT );
			$bucket      = self::normalize_bucket( isset( $in['bucket'] ) ? sanitize_text_field( $in['bucket'] ) : '' );
			$environment = '';
			if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
				// Dev save marks a dev-test bucket; the live bucket
				// / live CDN host can never be saved on dev, which
				// also removes copied live credentials from the DB.
				$environment = 'dev-test';
				if ( 'shopeyai' === $bucket ) {
					$bucket = '';
				}
				if ( 'image.shopeyai.com' === strtolower( (string) parse_url( $public_url, PHP_URL_HOST ) ) ) {
					$public_url = '';
				}
			}
			update_site_option(
				self::OPTION,
				array(
					'enabled'          => empty( $in['enabled'] ) ? 0 : 1,
					'account_id'       => $parsed['account_id'],
					'jurisdiction'     => $jurisdiction,
					'bucket'           => $bucket,
					'access_key_id'    => self::normalize_credential_value( isset( $in['access_key_id'] ) ? sanitize_text_field( $in['access_key_id'] ) : '' ),
					'secret_encrypted' => $encrypted,
					'public_url'       => $public_url,
					'path_prefix'      => isset( $in['path_prefix'] ) ? trim( sanitize_text_field( $in['path_prefix'] ), '/' ) : 'images',
					'environment'      => $environment,
				)
			);
			wp_safe_redirect( add_query_arg( 'esm_r2', 'saved', $redirect ) );
			exit;
		}

		if ( 'test' === $action ) {
			if ( ! $this->is_configured() ) {
				$this->record_test_result( 'setup', __( 'Fill Account ID, bucket, Access Key ID and Secret Access Key, then Save before testing. (Enable and CDN URL are not needed for the test.)', 'ecommerce-saas-manager' ) );
				wp_safe_redirect( add_query_arg( 'esm_r2', 'setup', $redirect ) . '#esm-r2-test-result' );
				exit;
			}
			$result = $this->test_connection();
			if ( is_wp_error( $result ) ) {
				// Persist the exact error (not only a short-lived
				// transient) so it stays clearly visible on the
				// Cloud R2 tab until settings are saved/tested again.
				$this->record_test_result( 'failed', $result->get_error_message() );
				set_site_transient( 'esm_cloud_test_error', $result->get_error_message(), 300 );
				wp_safe_redirect( add_query_arg( 'esm_r2', 'failed', $redirect ) . '#esm-r2-test-result' );
			} else {
				$this->record_test_result( 'ok', __( 'Connection OK — test file uploaded to R2 and removed.', 'ecommerce-saas-manager' ) );
				wp_safe_redirect( add_query_arg( 'esm_r2', 'ok', $redirect ) . '#esm-r2-test-result' );
			}
			exit;
		}

		if ( 'cleanup_now' === $action ) {
			$this->run_site_cleanup_batch();
			wp_safe_redirect( add_query_arg( 'esm_r2', 'cleanup', $redirect ) . '#esm-r2-cleanup' );
			exit;
		}

		if ( in_array( $action, array( 'backfill_start', 'backfill_stop', 'backfill_now' ), true ) ) {
			if ( 'backfill_stop' === $action ) {
				$this->stop_backfill();
				wp_safe_redirect( add_query_arg( 'esm_r2', 'backfill-stopped', $redirect ) . '#esm-r2-backfill' );
				exit;
			}
			if ( ! $this->is_active() ) {
				wp_safe_redirect( add_query_arg( 'esm_r2', 'backfill-setup', $redirect ) . '#esm-r2-backfill' );
				exit;
			}
			if ( 'backfill_now' === $action ) {
				// One batch inline, in case WP-Cron is slow.
				$state = $this->backfill_state();
				if ( 'running' !== $state['status'] ) {
					$this->start_backfill();
				}
				$this->run_backfill_batch();
			} else {
				$this->start_backfill();
			}
			wp_safe_redirect( add_query_arg( 'esm_r2', 'backfill', $redirect ) . '#esm-r2-backfill' );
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
		// v1.20.116: notice codes moved to esm_r2 with neutral
		// values (ok/failed/...) — the old esm_cloud=test-error
		// redirect URL was blocked by the server WAF (LiteSpeed
		// 403), so the test result could never be displayed.
		// Old values are still mapped if they ever get through.
		$notice = isset( $_GET['esm_r2'] ) ? sanitize_key( wp_unslash( $_GET['esm_r2'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		if ( '' === $notice && isset( $_GET['esm_cloud'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
			$legacy = array(
				'saved'          => 'saved',
				'test-ok'        => 'ok',
				'test-error'     => 'failed',
				'not-configured' => 'setup',
				'encrypt-error'  => 'secret',
			);
			$old    = sanitize_key( wp_unslash( $_GET['esm_cloud'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice = isset( $legacy[ $old ] ) ? $legacy[ $old ] : '';
		}
		if ( ! $embedded ) {
			echo '<div class="wrap esm-design-page">';
			echo '<h1>' . esc_html__( 'Cloud R2', 'ecommerce-saas-manager' ) . '</h1>';
		} else {
			echo '<h2>' . esc_html__( 'Cloud R2', 'ecommerce-saas-manager' ) . '</h2>';
		}
		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Cloud settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'ok' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Connection OK — test file uploaded to R2 and removed.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'failed' === $notice ) {
			$error = get_site_transient( 'esm_cloud_test_error' );
			if ( ! $error ) {
				$last  = $this->last_test_result();
				$error = ! empty( $last['message'] ) ? $last['message'] : '';
			}
			echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'R2 connection test failed:', 'ecommerce-saas-manager' ) . '</strong> ' . esc_html( $error ? $error : __( 'Connection test failed.', 'ecommerce-saas-manager' ) ) . '</p></div>';
		} elseif ( 'setup' === $notice ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Fill Account ID, bucket, Access Key ID and Secret Access Key, then Save before testing. (Enable and CDN URL are not needed for the test.)', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'secret' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Could not encrypt the secret key. Settings were not saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'backfill' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Existing-images backfill is running in the background. Refresh this tab to see progress.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'backfill-stopped' === $notice ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Backfill stopped. Images already copied stay on the CDN; starting again skips them.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'cleanup' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Deleted-site cloud cleanup batch ran. Refresh this tab to see progress below.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'backfill-setup' === $notice ) {
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__( 'Enable cloud image storage, save, and pass Test Connection before starting the backfill.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		if ( \EcommerceSaasManager\Core\DevEnvironment::is_dev() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'DEV site:', 'ecommerce-saas-manager' ) . '</strong> ' . esc_html__( 'live Cloud R2 credentials are removed here. Save only a separate dev-test bucket with its own token; the live bucket and live CDN URL cannot be saved on dev.', 'ecommerce-saas-manager' ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Cloudflare R2 storage for images. When enabled, every image uploaded by admin or any store owner is copied to R2 automatically (original + sizes) and served from the CDN image URL below. Local files remain as fallback.', 'ecommerce-saas-manager' ) . '</p>';
		printf(
			'<p><strong>%s</strong> <span class="esm-design-badge %s">%s</span></p>',
			esc_html__( 'Status', 'ecommerce-saas-manager' ),
			$active ? 'is-on' : 'is-warn',
			esc_html( $active ? __( 'Active — images go to R2', 'ecommerce-saas-manager' ) : __( 'Not active', 'ecommerce-saas-manager' ) )
		);
		if ( '' !== $s['account_id'] && '' !== $s['bucket'] ) {
			printf(
				'<p class="description">%s <code>https://%s/%s</code></p>',
				esc_html__( 'R2 endpoint used for uploads/test:', 'ecommerce-saas-manager' ),
				esc_html( self::endpoint_host( $s['account_id'], $s['jurisdiction'] ) ),
				esc_html( $s['bucket'] )
			);
		}

		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' ) ) . '" autocomplete="off">';
		wp_nonce_field( 'esm_cloud_settings' );
		echo '<input type="hidden" name="esm_cloud_action" value="save" />';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->field_checkbox( 'enabled', __( 'Enable cloud image storage', 'ecommerce-saas-manager' ), ! empty( $s['enabled'] ), __( 'Auto-upload all new images (admin + every store) to Cloudflare R2.', 'ecommerce-saas-manager' ) );
		$this->field_text( 'account_id', __( 'Cloudflare Account ID', 'ecommerce-saas-manager' ), $s['account_id'], __( 'Cloudflare dashboard > R2 > Account ID. Pasting the full S3 endpoint URL also works — it is cleaned automatically.', 'ecommerce-saas-manager' ) );
		$this->field_select(
			'jurisdiction',
			__( 'Bucket jurisdiction', 'ecommerce-saas-manager' ),
			$s['jurisdiction'],
			array(
				''        => __( 'Default (most buckets)', 'ecommerce-saas-manager' ),
				'eu'      => __( 'European Union (EU)', 'ecommerce-saas-manager' ),
				'us'      => __( 'United States (US)', 'ecommerce-saas-manager' ),
				'fedramp' => __( 'FedRAMP', 'ecommerce-saas-manager' ),
			),
			__( 'Only change this if the bucket was created in a jurisdiction — those buckets reject the default endpoint.', 'ecommerce-saas-manager' )
		);
		$this->field_text( 'bucket', __( 'R2 Bucket name', 'ecommerce-saas-manager' ), $s['bucket'], __( 'Bucket name only, example: shopeyai-images. A pasted bucket URL is cleaned automatically.', 'ecommerce-saas-manager' ) );
		$this->field_text( 'access_key_id', __( 'R2 Access Key ID', 'ecommerce-saas-manager' ), $s['access_key_id'], __( '32 characters. R2 > Manage API Tokens > Create Account API token, permission Object Read & Write, scoped to this bucket.', 'ecommerce-saas-manager' ) );
		echo '<tr><th scope="row"><label for="esm-cloud-secret">' . esc_html__( 'R2 Secret Access Key', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input type="password" id="esm-cloud-secret" name="cloud[secret_access_key]" value="" class="regular-text" autocomplete="new-password" placeholder="' . esc_attr( '' !== $s['secret_encrypted'] ? __( 'Saved (encrypted) — leave blank to keep', 'ecommerce-saas-manager' ) : '' ) . '" />';
		echo '<p class="description">' . esc_html__( '64 characters, shown once when the token is created. Pasting the Cloudflare token value instead also works — it is converted automatically. Stored encrypted and never shown again.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
		$this->field_text( 'public_url', __( 'CDN Image URL (public)', 'ecommerce-saas-manager' ), $s['public_url'], __( 'Custom domain connected to the bucket, e.g. https://images.shopeyai.com — or the bucket r2.dev URL. Images are served from this URL.', 'ecommerce-saas-manager' ) );
		$this->field_text( 'path_prefix', __( 'Folder prefix in bucket', 'ecommerce-saas-manager' ), $s['path_prefix'], __( 'Images save under prefix/sites/<site-id>/…', 'ecommerce-saas-manager' ) );
		echo '</tbody></table>';
		submit_button( __( 'Save Cloud Settings', 'ecommerce-saas-manager' ) );
		echo '</form>';

		$this->render_last_test_result();
		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' ) ) . '">';
		wp_nonce_field( 'esm_cloud_settings' );
		echo '<input type="hidden" name="esm_cloud_action" value="test" />';
		submit_button( __( 'Test Connection', 'ecommerce-saas-manager' ), 'secondary' );
		echo '</form>';

		$this->render_backfill( $active );
		$this->render_site_cleanup();
		if ( ! $embedded ) {
			echo '</div>';
		}
	}

	/**
	 * Save the latest Test Connection result so the exact
	 * success/error stays visible on the tab (v1.20.117).
	 *
	 * @param string $status  ok|failed|setup.
	 * @param string $message Exact result message.
	 */
	private function record_test_result( $status, $message ) {
		update_site_option(
			self::TEST_RESULT,
			array(
				'status'  => sanitize_key( $status ),
				'message' => sanitize_text_field( $message ),
				'time'    => time(),
			)
		);
	}

	/**
	 * Latest saved Test Connection result.
	 *
	 * @return array{status:string,message:string,time:int}
	 */
	private function last_test_result() {
		$result = get_site_option( self::TEST_RESULT, array() );
		$result = is_array( $result ) ? $result : array();
		return array(
			'status'  => isset( $result['status'] ) ? sanitize_key( $result['status'] ) : '',
			'message' => isset( $result['message'] ) ? sanitize_text_field( $result['message'] ) : '',
			'time'    => isset( $result['time'] ) ? (int) $result['time'] : 0,
		);
	}

	/**
	 * Existing-images backfill section: progress, counts,
	 * last error, Start/Resume/Run-now/Stop (v1.20.118).
	 *
	 * @param bool $active Cloud storage active.
	 */
	private function render_backfill( $active ) {
		$state   = $this->backfill_state();
		$running = 'running' === $state['status'];
		$percent = self::backfill_percent( (int) $state['scanned'], (int) $state['total'] );
		echo '<hr style="margin:28px 0;" />';
		echo '<div id="esm-r2-backfill">';
		echo '<h3>' . esc_html__( 'Existing images → CDN (backfill)', 'ecommerce-saas-manager' ) . '</h3>';
		echo '<p>' . esc_html__( 'New uploads already go to R2 automatically. This copies every existing image (main site + all stores, original + sizes) to R2 so it is served from the CDN image URL. Local files are kept, images already on the CDN are skipped, and it is safe to stop and re-run.', 'ecommerce-saas-manager' ) . '</p>';
		if ( ! $active ) {
			echo '<p><strong>' . esc_html__( 'Enable cloud image storage above, Save, and pass Test Connection first.', 'ecommerce-saas-manager' ) . '</strong></p>';
		}
		if ( 'idle' !== $state['status'] ) {
			$labels = array(
				'running' => __( 'Running', 'ecommerce-saas-manager' ),
				'paused'  => __( 'Paused', 'ecommerce-saas-manager' ),
				'stopped' => __( 'Stopped', 'ecommerce-saas-manager' ),
				'done'    => __( 'Done', 'ecommerce-saas-manager' ),
			);
			printf(
				'<p><strong>%s</strong> %s — %s</p>',
				esc_html__( 'Backfill:', 'ecommerce-saas-manager' ),
				esc_html( isset( $labels[ $state['status'] ] ) ? $labels[ $state['status'] ] : $state['status'] ),
				esc_html(
					sprintf(
						/* translators: 1: scanned, 2: total, 3: percent, 4: uploaded, 5: files, 6: skipped, 7: failed. */
						__( '%1$d of %2$d images checked (%3$d%%) · %4$d copied to CDN (%5$d files) · %6$d already on CDN/skipped · %7$d failed', 'ecommerce-saas-manager' ),
						(int) $state['scanned'],
						(int) $state['total'],
						$percent,
						(int) $state['uploaded'],
						(int) $state['files'],
						(int) $state['skipped'],
						(int) $state['failed']
					)
				)
			);
			echo '<div style="background:#dcdcde;border-radius:6px;height:16px;max-width:980px;overflow:hidden;"><div style="background:#00a32a;height:16px;width:' . esc_attr( $percent ) . '%;"></div></div>';
			if ( $running && $state['current_blog'] ) {
				printf(
					'<p class="description">%s</p>',
					esc_html(
						sprintf(
							/* translators: 1: current site id, 2: site position, 3: site count. */
							__( 'Working on site %1$d (%2$d of %3$d sites). Refresh this tab for progress.', 'ecommerce-saas-manager' ),
							(int) $state['current_blog'],
							min( (int) $state['site_index'] + 1, count( $state['sites'] ) ),
							count( $state['sites'] )
						)
					)
				);
			}
			if ( ! empty( $state['last_error'] ) ) {
				echo '<div role="alert" style="background:#fcf0f1;border:1px solid #d63638;border-left:6px solid #d63638;color:#7a0c12;padding:12px 14px;margin:14px 0;max-width:980px;overflow-wrap:anywhere;">';
				echo '<strong>' . esc_html__( 'Last backfill error:', 'ecommerce-saas-manager' ) . '</strong> ' . esc_html( $state['last_error'] );
				echo '</div>';
			}
			if ( 'done' === $state['status'] && empty( $state['failed'] ) ) {
				echo '<p><strong>' . esc_html__( 'All existing images are now served from the CDN.', 'ecommerce-saas-manager' ) . '</strong></p>';
			}
		}
		$form = function ( $action, $label, $primary = false ) use ( $active ) {
			echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' ) ) . '" style="display:inline-block;margin-right:8px;">';
			wp_nonce_field( 'esm_cloud_settings' );
			echo '<input type="hidden" name="esm_cloud_action" value="' . esc_attr( $action ) . '" />';
			submit_button( $label, $primary ? 'primary' : 'secondary', 'submit', false, $active ? array() : array( 'disabled' => 'disabled' ) );
			echo '</form>';
		};
		if ( $running ) {
			$form( 'backfill_now', __( 'Run next batch now', 'ecommerce-saas-manager' ), true );
			$form( 'backfill_stop', __( 'Stop backfill', 'ecommerce-saas-manager' ) );
		} elseif ( 'paused' === $state['status'] ) {
			$form( 'backfill_start', __( 'Resume backfill', 'ecommerce-saas-manager' ), true );
			$form( 'backfill_stop', __( 'Stop backfill', 'ecommerce-saas-manager' ) );
		} else {
			$form(
				'backfill_start',
				'done' === $state['status'] || 'stopped' === $state['status']
					? __( 'Re-run backfill (skips copied images)', 'ecommerce-saas-manager' )
					: __( 'Start backfill — copy all existing images to CDN', 'ecommerce-saas-manager' ),
				true
			);
		}
		echo '</div>';
	}

	/**
	 * Deleted-site cloud cleanup status (v1.20.119): permanent
	 * Network Admin delete auto-queues it; Draft keeps images.
	 */
	private function render_site_cleanup() {
		$state = $this->cleanup_state();
		echo '<hr style="margin:28px 0;" />';
		echo '<div id="esm-r2-cleanup">';
		echo '<h3>' . esc_html__( 'Deleted sites → cloud images', 'ecommerce-saas-manager' ) . '</h3>';
		echo '<p>' . esc_html__( 'Permanently deleting a site from Network Admin automatically deletes all of that site’s cloud images from R2 in the background (only its own prefix/sites/<site-id>/ folder). Delete to Draft (soft delete) keeps the cloud images, so Restore Live brings the store back with its images.', 'ecommerce-saas-manager' ) . '</p>';
		if ( ! empty( $state['jobs'] ) ) {
			foreach ( $state['jobs'] as $job ) {
				printf(
					'<p><strong>%s</strong> %s</p>',
					esc_html__( 'Cleanup running:', 'ecommerce-saas-manager' ),
					esc_html(
						sprintf(
							/* translators: 1: site id, 2: deleted files, 3: failed attempts. */
							__( 'deleted site %1$d · %2$d cloud files deleted · %3$d failed attempts', 'ecommerce-saas-manager' ),
							(int) $job['blog_id'],
							(int) $job['deleted'],
							(int) $job['failed']
						)
					)
				);
				if ( ! empty( $job['last_error'] ) ) {
					echo '<div role="alert" style="background:#fcf0f1;border:1px solid #d63638;border-left:6px solid #d63638;color:#7a0c12;padding:12px 14px;margin:14px 0;max-width:980px;overflow-wrap:anywhere;">';
					echo '<strong>' . esc_html__( 'Last cleanup error:', 'ecommerce-saas-manager' ) . '</strong> ' . esc_html( $job['last_error'] );
					echo '</div>';
				}
			}
			echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=cloud-r2' ) ) . '">';
			wp_nonce_field( 'esm_cloud_settings' );
			echo '<input type="hidden" name="esm_cloud_action" value="cleanup_now" />';
			submit_button( __( 'Run cleanup batch now', 'ecommerce-saas-manager' ), 'secondary' );
			echo '</form>';
		} elseif ( ! empty( $state['last']['blog_id'] ) ) {
			printf(
				'<p><strong>%s</strong> %s</p>',
				esc_html__( 'Last cleanup done:', 'ecommerce-saas-manager' ),
				esc_html(
					sprintf(
						/* translators: 1: site id, 2: deleted files. */
						__( 'deleted site %1$d · %2$d cloud files deleted from R2.', 'ecommerce-saas-manager' ),
						(int) $state['last']['blog_id'],
						(int) $state['last']['deleted']
					)
				)
			);
		} else {
			echo '<p>' . esc_html__( 'No deleted-site cloud cleanup is waiting.', 'ecommerce-saas-manager' ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Prominent, non-dismissible last-test result directly above
	 * the Test Connection button, so an R2 error cannot be
	 * missed or disappear with a transient/notice dismissal.
	 */
	private function render_last_test_result() {
		$result = $this->last_test_result();
		if ( '' === $result['status'] || '' === $result['message'] ) {
			return;
		}
		$failed = 'ok' !== $result['status'];
		$title  = $failed
			? __( 'R2 connection test failed — error:', 'ecommerce-saas-manager' )
			: __( 'R2 connection test passed:', 'ecommerce-saas-manager' );
		$style  = $failed
			? 'background:#fcf0f1;border:1px solid #d63638;border-left:6px solid #d63638;color:#7a0c12;'
			: 'background:#edfaef;border:1px solid #00a32a;border-left:6px solid #00a32a;color:#14532d;';
		echo '<div id="esm-r2-test-result" role="' . ( $failed ? 'alert' : 'status' ) . '" style="' . esc_attr( $style ) . 'padding:14px 16px;margin:18px 0;font-size:15px;line-height:1.55;max-width:980px;overflow-wrap:anywhere;">';
		echo '<strong>' . esc_html( $title ) . '</strong> ' . esc_html( $result['message'] );
		if ( $result['time'] > 0 ) {
			printf(
				'<div style="margin-top:6px;font-size:13px;">%s %s</div>',
				esc_html__( 'Last tested:', 'ecommerce-saas-manager' ),
				esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $result['time'] ) )
			);
		}
		echo '</div>';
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
	 * Select field row.
	 *
	 * @param string $key     Field key.
	 * @param string $label   Label.
	 * @param string $value   Selected value.
	 * @param array  $options Value => label.
	 * @param string $help    Help text.
	 */
	private function field_select( $key, $label, $value, $options, $help ) {
		printf(
			'<tr><th scope="row"><label for="esm-cloud-%1$s">%2$s</label></th><td><select id="esm-cloud-%1$s" name="cloud[%1$s]">',
			esc_attr( $key ),
			esc_html( $label )
		);
		foreach ( $options as $option_value => $option_label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $option_value ),
				selected( $value, $option_value, false ),
				esc_html( $option_label )
			);
		}
		printf( '</select><p class="description">%s</p></td></tr>', esc_html( $help ) );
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
