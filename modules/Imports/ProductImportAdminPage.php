<?php
/**
 * Store-admin Products > Import pages (v1.20.36).
 *
 * Supported imports, per store:
 *  - CSV: links to the inbuilt WooCommerce product importer.
 *  - BigCommerce: owner saves Store Hash + API Access Token
 *    (token encrypted at rest, per store), tests the connection,
 *    then manually imports Categories and Products (name, SKU,
 *    price/sale price, description, images, categories, stock).
 *    Products are matched by SKU: a duplicate SKU updates the
 *    existing WooCommerce product instead of creating a copy.
 *    Product import runs in batches with saved progress, a
 *    result summary and a per-store import log.
 *  - Shopify / Wix / Squarespace / Magento: own coming-soon
 *    pages with CSV export instructions (no fake config).
 * Each platform has its own clean page with Connect/Config,
 * Import/Sync and Logs tabs. Logs support search, pagination
 * and auto-delete retention (default 30 days).
 *
 * @package EcommerceSaasManager\Modules\Imports
 */

namespace EcommerceSaasManager\Modules\Imports;

use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Products > Import admin page + BigCommerce importer.
 */
class ProductImportAdminPage {

	const PAGE_SLUG       = 'esm-product-import';
	const OPTION_SETTINGS = 'esm_bigcommerce_import_settings';
	const OPTION_STATE    = 'esm_bigcommerce_import_state';
	const OPTION_LOG      = 'esm_bigcommerce_import_log';
	const OPTION_CAT_MAP  = 'esm_bigcommerce_category_map';
	const BATCH_SIZE      = 25;
	const MAX_IMAGES      = 5;
	const LOG_LIMIT       = 500;
	const LOG_PAGE_SIZE   = 12;
	const OPTION_LOG_DAYS = 'esm_import_log_retention_days';

	/**
	 * Security service (credential encryption).
	 *
	 * @var Security
	 */
	private $security;

	/**
	 * Constructor.
	 *
	 * @param Security $security Security service.
	 */
	public function __construct( Security $security ) {
		$this->security = $security;
	}

	/**
	 * Register hooks. Store sites only (main site has no store
	 * Products menu to attach to).
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'handle_actions' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'esm_import_prune_logs', array( $this, 'prune_logs' ) );
		add_action( 'admin_init', array( $this, 'ensure_log_cron' ), 30 );
	}


	/**
	 * Import platforms shown as cards / own pages.
	 *
	 * @return array
	 */
	private function platforms() {
		return array(
			'csv'         => array(
				'name'        => __( 'CSV File', 'ecommerce-saas-manager' ),
				'badge'       => __( 'Supported', 'ecommerce-saas-manager' ),
				'badge_class' => 'text-bg-success',
				'description' => __( 'Upload a CSV with the inbuilt WooCommerce product importer. Map columns, update existing products by ID/SKU, and import images from URLs.', 'ecommerce-saas-manager' ),
			),
			'bigcommerce' => array(
				'name'        => __( 'BigCommerce', 'ecommerce-saas-manager' ),
				'badge'       => __( 'Supported', 'ecommerce-saas-manager' ),
				'badge_class' => 'text-bg-success',
				'description' => __( 'Connect with your Store Hash and API Access Token, then import categories and products (name, SKU, price, description, images, stock). Duplicate SKUs update the existing product.', 'ecommerce-saas-manager' ),
			),
			'shopify'     => array(
				'name'        => __( 'Shopify', 'ecommerce-saas-manager' ),
				'badge'       => __( 'Coming soon', 'ecommerce-saas-manager' ),
				'badge_class' => 'text-bg-secondary',
				'description' => __( 'Direct Shopify API import is coming soon. For now export products to CSV in Shopify and import the file here.', 'ecommerce-saas-manager' ),
				'export'      => __( 'In Shopify go to Products, click Export, choose All products and CSV for Excel, Numbers, or other spreadsheet programs, then download the file.', 'ecommerce-saas-manager' ),
			),
			'wix'         => array(
				'name'        => __( 'Wix', 'ecommerce-saas-manager' ),
				'badge'       => __( 'Coming soon', 'ecommerce-saas-manager' ),
				'badge_class' => 'text-bg-secondary',
				'description' => __( 'Direct Wix API import is coming soon. For now export your Wix store products to CSV and import the file here.', 'ecommerce-saas-manager' ),
				'export'      => __( 'In Wix go to Store Products, click More Actions, then Export, and download the product CSV file.', 'ecommerce-saas-manager' ),
			),
			'squarespace' => array(
				'name'        => __( 'Squarespace', 'ecommerce-saas-manager' ),
				'badge'       => __( 'Coming soon', 'ecommerce-saas-manager' ),
				'badge_class' => 'text-bg-secondary',
				'description' => __( 'Direct Squarespace API import is coming soon. For now export products to CSV in Squarespace and import the file here.', 'ecommerce-saas-manager' ),
				'export'      => __( 'In Squarespace go to Commerce, then Inventory, click Export, and download the product CSV file.', 'ecommerce-saas-manager' ),
			),
			'magento'     => array(
				'name'        => __( 'Magento', 'ecommerce-saas-manager' ),
				'badge'       => __( 'Coming soon', 'ecommerce-saas-manager' ),
				'badge_class' => 'text-bg-secondary',
				'description' => __( 'Direct Magento API import is coming soon. For now export products to CSV in Magento and import the file here.', 'ecommerce-saas-manager' ),
				'export'      => __( 'In Magento go to System, then Data Transfer, then Export, choose Products and CSV, then download the export file.', 'ecommerce-saas-manager' ),
			),
		);
	}

	/**
	 * URL for the import landing page or one platform/tab page.
	 *
	 * @param string $platform Platform key or empty for landing.
	 * @param string $tab      connect|sync|logs.
	 * @return string
	 */
	private function page_url( $platform = '', $tab = 'connect' ) {
		$url = admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG );
		if ( '' !== $platform ) {
			$url = add_query_arg(
				array(
					'platform'   => $platform,
					'import_tab' => in_array( $tab, array( 'connect', 'sync', 'logs' ), true ) ? $tab : 'connect',
				),
				$url
			);
		}
		return $url;
	}

	/**
	 * Daily log pruning cron for this store.
	 */
	public function ensure_log_cron() {
		if ( ! is_main_site() && ! wp_next_scheduled( 'esm_import_prune_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'esm_import_prune_logs' );
		}
	}

	/**
	 * Auto-delete retention in days (0 = never).
	 *
	 * @return int
	 */
	private function retention_days() {
		$days = get_option( self::OPTION_LOG_DAYS, 30 );
		return max( 0, min( 3650, (int) $days ) );
	}

	/**
	 * Delete log entries older than the retention setting.
	 */
	public function prune_logs() {
		$days = $this->retention_days();
		if ( $days <= 0 ) {
			return;
		}
		$log = get_option( self::OPTION_LOG, array() );
		if ( ! is_array( $log ) || ! $log ) {
			return;
		}
		$cutoff = time() - ( $days * DAY_IN_SECONDS );
		$kept   = array_values(
			array_filter(
				$log,
				function ( $entry ) use ( $cutoff ) {
					return ! isset( $entry['time'] ) || (int) $entry['time'] >= $cutoff;
				}
			)
		);
		if ( count( $kept ) !== count( $log ) ) {
			update_option( self::OPTION_LOG, $kept, false );
		}
	}

	/**
	 * Whether the current user may use the importer (store
	 * owner/admin). Super admins pass via manage_woocommerce.
	 *
	 * @return bool
	 */
	private function can_import() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_products' );
	}

	/**
	 * Add Products > Import submenu.
	 */
	public function register_menu() {
		if ( is_main_site() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		add_submenu_page(
			'edit.php?post_type=product',
			__( 'Import Products', 'ecommerce-saas-manager' ),
			__( 'Import', 'ecommerce-saas-manager' ),
			'edit_products',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Bootstrap CDN + scoped assets, this page only.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function enqueue_assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE_SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'esm-bootstrap', 'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css', array(), '5.3.3' );
		wp_enqueue_style( 'esm-product-import', ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/css/product-import.css', array( 'esm-bootstrap' ), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_script( 'esm-product-import', ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/js/product-import.js', array(), ECOMMERCE_SAAS_MANAGER_VERSION, true );
	}

	/**
	 * Saved BigCommerce settings for this store.
	 *
	 * @return array {store_hash:string, token_encrypted:string, connected_at:int, store_name:string}
	 */
	private function settings() {
		$stored = get_option( self::OPTION_SETTINGS, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'store_hash'      => isset( $stored['store_hash'] ) ? (string) $stored['store_hash'] : '',
			'token_encrypted' => isset( $stored['token_encrypted'] ) ? (string) $stored['token_encrypted'] : '',
			'connected_at'    => isset( $stored['connected_at'] ) ? (int) $stored['connected_at'] : 0,
			'store_name'      => isset( $stored['store_name'] ) ? (string) $stored['store_name'] : '',
		);
	}

	/**
	 * Decrypted API token ('' when not saved).
	 *
	 * @return string
	 */
	private function token() {
		$encrypted = $this->settings()['token_encrypted'];
		if ( '' === $encrypted ) {
			return '';
		}
		$decrypted = $this->security->decrypt( $encrypted );
		return false === $decrypted ? '' : trim( $decrypted );
	}

	/**
	 * Whether BigCommerce is configured for this store.
	 *
	 * @return bool
	 */
	private function is_configured() {
		return '' !== $this->settings()['store_hash'] && '' !== $this->token();
	}

	/**
	 * Import progress state for this store.
	 *
	 * @return array
	 */
	private function state() {
		$state = get_option( self::OPTION_STATE, array() );
		$state = is_array( $state ) ? $state : array();
		return array_merge(
			array(
				'products_page'  => 1,
				'products_total' => 0,
				'products_done'  => 0,
				'created'        => 0,
				'updated'        => 0,
				'skipped'        => 0,
				'finished'       => false,
				'last_run'       => 0,
			),
			$state
		);
	}

	/**
	 * Append a line to the per-store import log (newest first).
	 *
	 * @param string $type    categories|products|connection|config.
	 * @param string $status  success|error|info.
	 * @param string $message  Log message (never contains secrets).
	 * @param string $platform Platform key.
	 */
	private function log( $type, $status, $message, $platform = 'bigcommerce' ) {
		$log = get_option( self::OPTION_LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'type'    => sanitize_key( $type ),
				'status'  => sanitize_key( $status ),
				'message' => sanitize_text_field( $message ),
				'platform' => sanitize_key( $platform ),
			)
		);
		update_option( self::OPTION_LOG, array_slice( $log, 0, self::LOG_LIMIT ), false );
	}

	/**
	 * Handle form actions (save config / test / import / reset).
	 */
	public function handle_actions() {
		if ( empty( $_POST['esm_import_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
			return;
		}
		if ( ! $this->can_import() || is_main_site() ) {
			return;
		}
		check_admin_referer( 'esm_product_import' );
		$action = sanitize_key( wp_unslash( $_POST['esm_import_action'] ) );

		switch ( $action ) {
			case 'save_bigcommerce':
				$result = $this->save_config();
				break;
			case 'test_bigcommerce':
				$result = $this->test_connection();
				break;
			case 'disconnect_bigcommerce':
				delete_option( self::OPTION_SETTINGS );
				delete_option( self::OPTION_STATE );
				$this->log( 'config', 'info', __( 'BigCommerce disconnected for this store.', 'ecommerce-saas-manager' ) );
				$result = array( 'success', __( 'BigCommerce disconnected. Imported products and categories were kept.', 'ecommerce-saas-manager' ) );
				break;
			case 'import_categories':
				$result = $this->import_categories();
				break;
			case 'import_products':
				$result = $this->import_products_batch();
				break;
			case 'reset_products':
				delete_option( self::OPTION_STATE );
				$result = array( 'success', __( 'Product import progress reset. Run Import Products to start again from the first batch.', 'ecommerce-saas-manager' ) );
				break;
			case 'save_log_retention':
				$days = isset( $_POST['log_retention_days'] ) ? max( 0, min( 3650, (int) $_POST['log_retention_days'] ) ) : 30;
				update_option( self::OPTION_LOG_DAYS, $days, false );
				$this->prune_logs();
				$result = array( 'success', $days > 0 ? sprintf( __( 'Import logs will auto-delete after %d days. Old logs were cleaned now.', 'ecommerce-saas-manager' ), $days ) : __( 'Import log auto-delete is off.', 'ecommerce-saas-manager' ) );
				break;
			case 'clear_logs':
				$platform = isset( $_POST['import_platform'] ) ? sanitize_key( wp_unslash( $_POST['import_platform'] ) ) : 'bigcommerce';
				$log      = get_option( self::OPTION_LOG, array() );
				$log      = is_array( $log ) ? array_values( array_filter( $log, function ( $entry ) use ( $platform ) { return ( isset( $entry['platform'] ) ? $entry['platform'] : 'bigcommerce' ) !== $platform; } ) ) : array();
				update_option( self::OPTION_LOG, $log, false );
				$result = array( 'success', __( 'Import logs cleared for this platform.', 'ecommerce-saas-manager' ) );
				break;
			default:
				return;
		}

		$redirect_platform = isset( $_POST['import_platform'] ) ? sanitize_key( wp_unslash( $_POST['import_platform'] ) ) : 'bigcommerce';
		if ( ! isset( $this->platforms()[ $redirect_platform ] ) ) {
			$redirect_platform = 'bigcommerce';
		}
		$redirect_tab = in_array( $action, array( 'import_categories', 'import_products', 'reset_products' ), true ) ? 'sync' : ( in_array( $action, array( 'save_log_retention', 'clear_logs' ), true ) ? 'logs' : 'connect' );
		set_transient( 'esm_import_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS );
		wp_safe_redirect( $this->page_url( $redirect_platform, $redirect_tab ) );
		exit;
	}

	/**
	 * Save Store Hash + token (encrypted). Blank token keeps saved.
	 *
	 * @return array {0:string status, 1:string message}
	 */
	private function save_config() {
		$store_hash = isset( $_POST['bc_store_hash'] ) ? sanitize_text_field( wp_unslash( $_POST['bc_store_hash'] ) ) : '';
		// Accept a pasted API URL too: .../stores/{hash}/...
		if ( preg_match( '#stores/([A-Za-z0-9_-]+)#', $store_hash, $m ) ) {
			$store_hash = $m[1];
		}
		$store_hash = preg_replace( '/[^A-Za-z0-9_-]/', '', $store_hash );
		$token      = isset( $_POST['bc_access_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['bc_access_token'] ) ) ) : '';

		$current = $this->settings();
		if ( '' === $store_hash ) {
			return array( 'error', __( 'Enter your BigCommerce Store Hash.', 'ecommerce-saas-manager' ) );
		}
		if ( '' === $token && '' === $current['token_encrypted'] ) {
			return array( 'error', __( 'Enter your BigCommerce API Access Token.', 'ecommerce-saas-manager' ) );
		}

		$encrypted = $current['token_encrypted'];
		if ( '' !== $token ) {
			$encrypted = $this->security->encrypt( $token );
			if ( false === $encrypted ) {
				return array( 'error', __( 'Could not encrypt the access token. Settings were not saved.', 'ecommerce-saas-manager' ) );
			}
		}

		update_option(
			self::OPTION_SETTINGS,
			array(
				'store_hash'      => $store_hash,
				'token_encrypted' => $encrypted,
				'connected_at'    => $current['connected_at'],
				'store_name'      => $current['store_name'],
			),
			false
		);
		$this->log( 'config', 'success', __( 'BigCommerce settings saved.', 'ecommerce-saas-manager' ) );
		return array( 'success', __( 'BigCommerce settings saved. Now click Test connection.', 'ecommerce-saas-manager' ) );
	}

	/**
	 * BigCommerce API GET.
	 *
	 * @param string $path API path after /stores/{hash}/ (e.g. v3/catalog/products).
	 * @param array  $args Query args.
	 * @return array|WP_Error Decoded body or error.
	 */
	private function api_get( $path, $args = array() ) {
		$settings = $this->settings();
		$url      = 'https://api.bigcommerce.com/stores/' . rawurlencode( $settings['store_hash'] ) . '/' . ltrim( $path, '/' );
		if ( $args ) {
			$url = add_query_arg( $args, $url );
		}
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 30,
				'headers' => array(
					'X-Auth-Token' => $this->token(),
					'Accept'       => 'application/json',
					'Content-Type' => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 ) {
			$message = is_array( $body ) && ! empty( $body['title'] ) ? (string) $body['title'] : sprintf(
				/* translators: %d: HTTP status code. */
				__( 'BigCommerce API returned HTTP %d. Check the Store Hash and Access Token (token needs Products read scope).', 'ecommerce-saas-manager' ),
				$code
			);
			return new \WP_Error( 'esm_bc_http_' . $code, $message );
		}
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Test connection: read store info, remember store name.
	 *
	 * @return array {0:string,1:string}
	 */
	private function test_connection() {
		if ( ! $this->is_configured() ) {
			return array( 'error', __( 'Save the Store Hash and Access Token first.', 'ecommerce-saas-manager' ) );
		}
		$store = $this->api_get( 'v2/store' );
		if ( is_wp_error( $store ) ) {
			$this->log( 'connection', 'error', $store->get_error_message() );
			return array( 'error', $store->get_error_message() );
		}
		$name     = isset( $store['name'] ) ? sanitize_text_field( (string) $store['name'] ) : '';
		$settings = $this->settings();
		$settings['connected_at'] = time();
		$settings['store_name']   = $name;
		update_option( self::OPTION_SETTINGS, $settings, false );
		$message = $name
			? sprintf(
				/* translators: %s: BigCommerce store name. */
				__( 'Connected to BigCommerce store "%s". You can import categories and products now.', 'ecommerce-saas-manager' ),
				$name
			)
			: __( 'Connected to BigCommerce. You can import categories and products now.', 'ecommerce-saas-manager' );
		$this->log( 'connection', 'success', $message );
		return array( 'success', $message );
	}

	/**
	 * Fetch all BigCommerce categories (paged, 250/page).
	 *
	 * @return array|WP_Error List of category rows.
	 */
	private function fetch_categories() {
		$all  = array();
		$page = 1;
		do {
			$body = $this->api_get(
				'v3/catalog/categories',
				array(
					'limit' => 250,
					'page'  => $page,
				)
			);
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			$rows = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
			$all  = array_merge( $all, $rows );
			$page++;
			$total_pages = isset( $body['meta']['pagination']['total_pages'] ) ? (int) $body['meta']['pagination']['total_pages'] : 1;
		} while ( $page <= $total_pages && $page <= 20 );
		return $all;
	}

	/**
	 * Import categories, keeping parent structure. Existing
	 * categories (same slug) are reused, never duplicated.
	 *
	 * @return array {0:string,1:string}
	 */
	private function import_categories() {
		if ( ! $this->is_configured() ) {
			return array( 'error', __( 'Connect BigCommerce first (save settings, then Test connection).', 'ecommerce-saas-manager' ) );
		}
		$categories = $this->fetch_categories();
		if ( is_wp_error( $categories ) ) {
			$this->log( 'categories', 'error', $categories->get_error_message() );
			return array( 'error', $categories->get_error_message() );
		}

		$map     = get_option( self::OPTION_CAT_MAP, array() );
		$map     = is_array( $map ) ? $map : array();
		$created = 0;
		$reused  = 0;

		// Pass 1: create/reuse every category.
		foreach ( $categories as $category ) {
			$bc_id = isset( $category['id'] ) ? (int) $category['id'] : 0;
			$name  = isset( $category['name'] ) ? sanitize_text_field( (string) $category['name'] ) : '';
			if ( ! $bc_id || '' === $name ) {
				continue;
			}
			if ( ! empty( $map[ $bc_id ] ) && get_term( (int) $map[ $bc_id ], 'product_cat' ) ) {
				$reused++;
				continue;
			}
			$slug = sanitize_title( $name );
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( $term ) {
				$map[ $bc_id ] = (int) $term->term_id;
				$reused++;
				continue;
			}
			$result = wp_insert_term(
				$name,
				'product_cat',
				array(
					'slug'        => $slug,
					'description' => isset( $category['description'] ) ? sanitize_textarea_field( wp_strip_all_tags( (string) $category['description'] ) ) : '',
				)
			);
			if ( is_wp_error( $result ) ) {
				continue;
			}
			$map[ $bc_id ] = (int) $result['term_id'];
			$created++;
		}

		// Pass 2: parents.
		foreach ( $categories as $category ) {
			$bc_id     = isset( $category['id'] ) ? (int) $category['id'] : 0;
			$parent_id = isset( $category['parent_id'] ) ? (int) $category['parent_id'] : 0;
			if ( $bc_id && $parent_id && ! empty( $map[ $bc_id ] ) && ! empty( $map[ $parent_id ] ) ) {
				wp_update_term( (int) $map[ $bc_id ], 'product_cat', array( 'parent' => (int) $map[ $parent_id ] ) );
			}
		}

		update_option( self::OPTION_CAT_MAP, $map, false );
		$message = sprintf(
			/* translators: 1: created count, 2: reused count, 3: total count. */
			__( 'Categories imported: %1$d created, %2$d already existed (%3$d total in BigCommerce).', 'ecommerce-saas-manager' ),
			$created,
			$reused,
			count( $categories )
		);
		$this->log( 'categories', 'success', $message );
		return array( 'success', $message );
	}

	/**
	 * Ensure category map exists before product import; imports
	 * categories automatically when the map is empty.
	 *
	 * @return array|WP_Error Category map bc_id => term_id.
	 */
	private function ensure_category_map() {
		$map = get_option( self::OPTION_CAT_MAP, array() );
		if ( is_array( $map ) && $map ) {
			return $map;
		}
		$result = $this->import_categories();
		if ( 'error' === $result[0] ) {
			return new \WP_Error( 'esm_bc_categories', $result[1] );
		}
		$map = get_option( self::OPTION_CAT_MAP, array() );
		return is_array( $map ) ? $map : array();
	}

	/**
	 * Import one batch of products; progress saved so the owner
	 * clicks again for the next batch until finished.
	 *
	 * @return array {0:string,1:string}
	 */
	private function import_products_batch() {
		if ( ! $this->is_configured() ) {
			return array( 'error', __( 'Connect BigCommerce first (save settings, then Test connection).', 'ecommerce-saas-manager' ) );
		}
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			return array( 'error', __( 'WooCommerce is not active on this store.', 'ecommerce-saas-manager' ) );
		}
		$map = $this->ensure_category_map();
		if ( is_wp_error( $map ) ) {
			return array( 'error', $map->get_error_message() );
		}

		$state = $this->state();
		if ( ! empty( $state['finished'] ) ) {
			$state = array_merge( $state, array( 'products_page' => 1, 'products_done' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'finished' => false ) );
		}

		$body = $this->api_get(
			'v3/catalog/products',
			array(
				'limit'   => self::BATCH_SIZE,
				'page'    => max( 1, (int) $state['products_page'] ),
				'include' => 'images',
			)
		);
		if ( is_wp_error( $body ) ) {
			$this->log( 'products', 'error', $body->get_error_message() );
			return array( 'error', $body->get_error_message() );
		}

		$rows        = isset( $body['data'] ) && is_array( $body['data'] ) ? $body['data'] : array();
		$total       = isset( $body['meta']['pagination']['total'] ) ? (int) $body['meta']['pagination']['total'] : count( $rows );
		$total_pages = isset( $body['meta']['pagination']['total_pages'] ) ? (int) $body['meta']['pagination']['total_pages'] : 1;

		foreach ( $rows as $row ) {
			$outcome = $this->import_product( is_array( $row ) ? $row : array(), $map );
			if ( isset( $state[ $outcome ] ) ) {
				$state[ $outcome ]++;
			}
			$state['products_done']++;
		}

		$state['products_total'] = $total;
		$state['last_run']       = time();
		$state['finished']       = (int) $state['products_page'] >= $total_pages || ! $rows;
		if ( ! $state['finished'] ) {
			$state['products_page']++;
		}
		update_option( self::OPTION_STATE, $state, false );

		$message = $state['finished']
			? sprintf(
				/* translators: 1: created, 2: updated, 3: skipped, 4: total. */
				__( 'Product import finished: %1$d created, %2$d updated by SKU, %3$d skipped (%4$d products in BigCommerce).', 'ecommerce-saas-manager' ),
				(int) $state['created'],
				(int) $state['updated'],
				(int) $state['skipped'],
				$total
			)
			: sprintf(
				/* translators: 1: done, 2: total, 3: created, 4: updated. */
				__( 'Imported %1$d of %2$d products (%3$d created, %4$d updated). Click Continue import for the next batch.', 'ecommerce-saas-manager' ),
				(int) $state['products_done'],
				$total,
				(int) $state['created'],
				(int) $state['updated']
			);
		$this->log( 'products', 'success', $message );
		return array( 'success', $message );
	}

	/**
	 * Create or update (by SKU) one WooCommerce product.
	 *
	 * @param array $row BigCommerce product row.
	 * @param array $map Category map bc_id => term_id.
	 * @return string created|updated|skipped
	 */
	private function import_product( $row, $map ) {
		$name = isset( $row['name'] ) ? sanitize_text_field( (string) $row['name'] ) : '';
		$sku  = isset( $row['sku'] ) ? sanitize_text_field( (string) $row['sku'] ) : '';
		if ( '' === $name ) {
			return 'skipped';
		}

		$existing_id = 0;
		if ( '' !== $sku && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$existing_id = (int) wc_get_product_id_by_sku( $sku );
		}
		if ( ! $existing_id && ! empty( $row['id'] ) ) {
			$found = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_esm_bigcommerce_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- import lookup.
					'meta_value'     => (int) $row['id'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- import lookup.
				)
			);
			$existing_id = $found ? (int) $found[0] : 0;
		}

		$product = $existing_id ? wc_get_product( $existing_id ) : new \WC_Product_Simple();
		if ( ! $product ) {
			return 'skipped';
		}
		// Only simple products are written; a variable product
		// matched by SKU keeps its type and gets core fields.
		$product->set_name( $name );
		if ( '' !== $sku ) {
			try {
				$product->set_sku( $sku );
			} catch ( \Exception $e ) {
				// SKU clash with another product: keep importing
				// the rest of the fields without changing SKU.
				unset( $e );
			}
		}
		$product->set_status( ! empty( $row['is_visible'] ) ? 'publish' : 'draft' );
		$product->set_catalog_visibility( 'visible' );
		if ( isset( $row['price'] ) && is_numeric( $row['price'] ) ) {
			$product->set_regular_price( (string) max( 0, (float) $row['price'] ) );
		}
		if ( isset( $row['sale_price'] ) && is_numeric( $row['sale_price'] ) && (float) $row['sale_price'] > 0 ) {
			$product->set_sale_price( (string) (float) $row['sale_price'] );
		} else {
			$product->set_sale_price( '' );
		}
		if ( ! empty( $row['description'] ) ) {
			$product->set_description( wp_kses_post( (string) $row['description'] ) );
		}
		if ( isset( $row['inventory_level'] ) && is_numeric( $row['inventory_level'] ) && 'none' !== ( isset( $row['inventory_tracking'] ) ? (string) $row['inventory_tracking'] : '' ) ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( max( 0, (int) $row['inventory_level'] ) );
			$product->set_stock_status( (int) $row['inventory_level'] > 0 ? 'instock' : 'outofstock' );
		}
		if ( isset( $row['weight'] ) && is_numeric( $row['weight'] ) && (float) $row['weight'] > 0 ) {
			$product->set_weight( (string) (float) $row['weight'] );
		}

		$category_ids = array();
		if ( ! empty( $row['categories'] ) && is_array( $row['categories'] ) ) {
			foreach ( $row['categories'] as $bc_category_id ) {
				if ( ! empty( $map[ (int) $bc_category_id ] ) ) {
					$category_ids[] = (int) $map[ (int) $bc_category_id ];
				}
			}
		}
		if ( $category_ids ) {
			$product->set_category_ids( array_values( array_unique( $category_ids ) ) );
		}

		$product_id = $product->save();
		if ( ! $product_id ) {
			return 'skipped';
		}
		if ( ! empty( $row['id'] ) ) {
			update_post_meta( $product_id, '_esm_bigcommerce_id', (int) $row['id'] );
		}

		$this->import_product_images( $product_id, isset( $row['images'] ) && is_array( $row['images'] ) ? $row['images'] : array(), $name );

		return $existing_id ? 'updated' : 'created';
	}

	/**
	 * Sideload product images (thumbnail first), deduped by
	 * source URL so re-imports do not duplicate media.
	 *
	 * @param int    $product_id Product ID.
	 * @param array  $images     BigCommerce image rows.
	 * @param string $name       Product name (alt/title).
	 */
	private function import_product_images( $product_id, $images, $name ) {
		if ( ! $images ) {
			return;
		}
		usort(
			$images,
			function ( $a, $b ) {
				return ( empty( $b['is_thumbnail'] ) ? 0 : 1 ) - ( empty( $a['is_thumbnail'] ) ? 0 : 1 );
			}
		);
		$attachment_ids = array();
		foreach ( array_slice( $images, 0, self::MAX_IMAGES ) as $image ) {
			$url = '';
			foreach ( array( 'url_standard', 'url_zoom', 'url_thumbnail' ) as $key ) {
				if ( ! empty( $image[ $key ] ) ) {
					$url = esc_url_raw( (string) $image[ $key ] );
					break;
				}
			}
			if ( '' === $url ) {
				continue;
			}
			$attachment_id = $this->sideload_image( $url, $name, $product_id );
			if ( $attachment_id ) {
				$attachment_ids[] = $attachment_id;
			}
		}
		if ( $attachment_ids ) {
			set_post_thumbnail( $product_id, $attachment_ids[0] );
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$product->set_gallery_image_ids( array_slice( $attachment_ids, 1 ) );
				$product->save();
			}
		}
	}

	/**
	 * Sideload one image, reusing a previous import of same URL.
	 *
	 * @param string $url        Image URL.
	 * @param string $name       Product name.
	 * @param int    $product_id Parent product.
	 * @return int Attachment ID or 0.
	 */
	private function sideload_image( $url, $name, $product_id ) {
		$existing = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_esm_import_source_url', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- import dedupe.
				'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- import dedupe.
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}
		$filename = sanitize_file_name( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( '' === $filename || false === strpos( $filename, '.' ) ) {
			$filename = sanitize_title( $name ) . '.jpg';
		}
		$file          = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);
		$attachment_id = media_handle_sideload( $file, $product_id, $name );
		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- temp cleanup.
			return 0;
		}
		update_post_meta( $attachment_id, '_esm_import_source_url', $url );
		return (int) $attachment_id;
	}

	/**
	 * Render landing cards or one platform page with tabs.
	 */
	public function render() {
		if ( ! $this->can_import() ) {
			wp_die( esc_html__( 'You do not have permission to import products.', 'ecommerce-saas-manager' ) );
		}
		$this->prune_logs();
		$result = get_transient( 'esm_import_result_' . get_current_user_id() );
		if ( $result ) {
			delete_transient( 'esm_import_result_' . get_current_user_id() );
		}
		$platform = isset( $_GET['platform'] ) ? sanitize_key( wp_unslash( $_GET['platform'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		if ( '' === $platform || ! isset( $this->platforms()[ $platform ] ) ) {
			$this->render_landing( $result );
			return;
		}
		$tab = isset( $_GET['import_tab'] ) ? sanitize_key( wp_unslash( $_GET['import_tab'] ) ) : 'connect'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page routing.
		if ( ! in_array( $tab, array( 'connect', 'sync', 'logs' ), true ) ) {
			$tab = 'connect';
		}
		$this->render_platform( $platform, $tab, $result );
	}

	/**
	 * Result alert.
	 *
	 * @param mixed $result Transient result.
	 */
	private function render_result( $result ) {
		if ( is_array( $result ) && ! empty( $result[1] ) ) {
			?>
			<div class="alert alert-<?php echo 'error' === $result[0] ? 'danger' : 'success'; ?>" role="alert"><?php echo esc_html( $result[1] ); ?></div>
			<?php
		}
	}

	/**
	 * Landing page: click a platform to open its own page.
	 *
	 * @param mixed $result Transient result.
	 */
	private function render_landing( $result ) {
		$settings   = $this->settings();
		$configured = $this->is_configured();
		?>
		<div class="wrap esm-import-wrap">
			<h1><?php esc_html_e( 'Import Products', 'ecommerce-saas-manager' ); ?></h1>
			<p class="esm-import-intro"><?php esc_html_e( 'Choose where your products are coming from. Each platform opens its own page with Connect/Config, Import/Sync and Logs tabs. Imports run only for this store.', 'ecommerce-saas-manager' ); ?></p>
			<?php $this->render_result( $result ); ?>
			<div class="row g-3 esm-import-cards">
				<?php foreach ( $this->platforms() as $key => $platform ) : ?>
					<div class="col-12 col-md-6 col-xl-4">
						<div class="card h-100 shadow-sm<?php echo 'bigcommerce' === $key ? ' border-primary' : ''; ?>">
							<div class="card-body d-flex flex-column">
								<h2 class="h5 card-title"><?php echo esc_html( $platform['name'] ); ?> <span class="badge <?php echo esc_attr( $platform['badge_class'] ); ?>"><?php echo esc_html( $platform['badge'] ); ?></span></h2>
								<p class="card-text"><?php echo esc_html( $platform['description'] ); ?></p>
								<?php if ( 'bigcommerce' === $key && $configured ) : ?>
									<p class="mb-2"><span class="badge text-bg-<?php echo $settings['connected_at'] ? 'success' : 'warning'; ?>"><?php echo $settings['connected_at'] ? esc_html__( 'Connected', 'ecommerce-saas-manager' ) : esc_html__( 'Saved — test connection', 'ecommerce-saas-manager' ); ?></span>
									<?php if ( $settings['store_name'] ) : ?><strong><?php echo esc_html( $settings['store_name'] ); ?></strong><?php endif; ?></p>
								<?php endif; ?>
								<a class="btn btn-primary mt-auto" href="<?php echo esc_url( $this->page_url( $key ) ); ?>"><?php echo esc_html( sprintf( __( 'Open %s Import', 'ecommerce-saas-manager' ), $platform['name'] ) ); ?></a>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * One platform page with QuickBooks-style tabs.
	 *
	 * @param string $platform Platform key.
	 * @param string $tab      Active tab.
	 * @param mixed  $result   Transient result.
	 */
	private function render_platform( $platform, $tab, $result ) {
		$info = $this->platforms()[ $platform ];
		$tabs = array(
			'connect' => __( 'Connect / Config', 'ecommerce-saas-manager' ),
			'sync'    => __( 'Import / Sync', 'ecommerce-saas-manager' ),
			'logs'    => __( 'Logs', 'ecommerce-saas-manager' ),
		);
		?>
		<div class="wrap esm-import-wrap">
			<p class="mb-2"><a href="<?php echo esc_url( $this->page_url() ); ?>">&larr; <?php esc_html_e( 'All import platforms', 'ecommerce-saas-manager' ); ?></a></p>
			<h1><?php echo esc_html( sprintf( __( '%s Import', 'ecommerce-saas-manager' ), $info['name'] ) ); ?> <span class="badge <?php echo esc_attr( $info['badge_class'] ); ?> align-middle"><?php echo esc_html( $info['badge'] ); ?></span></h1>
			<p class="esm-import-intro"><?php echo esc_html( $info['description'] ); ?></p>
			<?php $this->render_result( $result ); ?>
			<ul class="nav nav-tabs esm-import-tabs mb-3">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<li class="nav-item"><a class="nav-link<?php echo $tab === $key ? ' active' : ''; ?>" href="<?php echo esc_url( $this->page_url( $platform, $key ) ); ?>"><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ul>
			<?php
			if ( 'logs' === $tab ) {
				$this->render_logs( $platform );
			} elseif ( 'bigcommerce' === $platform ) {
				if ( 'connect' === $tab ) {
					$this->render_bigcommerce_connect();
				} else {
					$this->render_bigcommerce_sync();
				}
			} elseif ( 'csv' === $platform ) {
				if ( 'connect' === $tab ) {
					$this->render_csv_config();
				} else {
					$this->render_csv_sync();
				}
			} else {
				if ( 'connect' === $tab ) {
					$this->render_coming_soon_connect( $platform, $info );
				} else {
					$this->render_coming_soon_sync( $platform, $info );
				}
			}
			?>
		</div>
		<?php
	}

	/**
	 * CSV config instructions.
	 */
	private function render_csv_config() {
		?>
		<div class="card shadow-sm"><div class="card-body">
			<h2 class="h5"><?php esc_html_e( 'CSV file setup', 'ecommerce-saas-manager' ); ?></h2>
			<p class="text-muted"><?php esc_html_e( 'No API connection is needed. Prepare a UTF-8 CSV file, then use the inbuilt WooCommerce importer on the Import / Sync tab to map your columns.', 'ecommerce-saas-manager' ); ?></p>
			<div class="table-responsive"><table class="table table-sm align-middle mb-0">
				<thead><tr><th><?php esc_html_e( 'Column', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Use', 'ecommerce-saas-manager' ); ?></th></tr></thead>
				<tbody>
					<tr><td><code>SKU</code></td><td><?php esc_html_e( 'Recommended. Matching SKUs update the existing product instead of creating a duplicate.', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><td><code>Name</code></td><td><?php esc_html_e( 'Product name (required).', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><td><code>Regular price</code> / <code>Sale price</code></td><td><?php esc_html_e( 'Numbers only, without currency symbols.', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><td><code>Categories</code></td><td><?php esc_html_e( 'Category names separated by commas; use > for parent > child.', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><td><code>Images</code></td><td><?php esc_html_e( 'Public image URLs separated by commas. The first image becomes the product image.', 'ecommerce-saas-manager' ); ?></td></tr>
					<tr><td><code>Stock</code></td><td><?php esc_html_e( 'Stock quantity when stock management is enabled.', 'ecommerce-saas-manager' ); ?></td></tr>
				</tbody>
			</table></div>
		</div></div>
		<?php
	}

	/**
	 * CSV import action.
	 */
	private function render_csv_sync() {
		$csv_url = admin_url( 'edit.php?post_type=product&page=product_importer' );
		?>
		<div class="card shadow-sm"><div class="card-body">
			<h2 class="h5"><?php esc_html_e( 'Import from CSV', 'ecommerce-saas-manager' ); ?></h2>
			<ol class="text-muted">
				<li><?php esc_html_e( 'Open the inbuilt WooCommerce importer.', 'ecommerce-saas-manager' ); ?></li>
				<li><?php esc_html_e( 'Upload your CSV file and map each column.', 'ecommerce-saas-manager' ); ?></li>
				<li><?php esc_html_e( 'Choose update existing products if your SKUs already exist, then run the import.', 'ecommerce-saas-manager' ); ?></li>
			</ol>
			<a class="btn btn-success" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Open CSV Importer', 'ecommerce-saas-manager' ); ?></a>
		</div></div>
		<?php
	}

	/**
	 * BigCommerce Connect / Config tab.
	 */
	private function render_bigcommerce_connect() {
		$settings   = $this->settings();
		$configured = $this->is_configured();
		?>
		<div class="card shadow-sm"><div class="card-body">
			<h2 class="h5"><?php esc_html_e( 'BigCommerce connection', 'ecommerce-saas-manager' ); ?>
				<?php if ( $configured ) : ?><span class="badge text-bg-<?php echo $settings['connected_at'] ? 'success' : 'warning'; ?>"><?php echo $settings['connected_at'] ? esc_html__( 'Connected', 'ecommerce-saas-manager' ) : esc_html__( 'Saved — test connection', 'ecommerce-saas-manager' ); ?></span><?php endif; ?>
			</h2>
			<?php if ( $settings['store_name'] ) : ?><p><strong><?php echo esc_html( $settings['store_name'] ); ?></strong></p><?php endif; ?>
			<p class="text-muted"><?php esc_html_e( 'In BigCommerce go to Settings → API → Store-level API accounts → Create API account. Give it Products read-only scope, then copy the Store Hash and Access Token here. The token is stored encrypted for this store only and never shown again.', 'ecommerce-saas-manager' ); ?></p>
			<form method="post" class="row g-3 esm-import-form">
				<?php wp_nonce_field( 'esm_product_import' ); ?>
				<input type="hidden" name="esm_import_action" value="save_bigcommerce">
				<input type="hidden" name="import_platform" value="bigcommerce">
				<div class="col-12 col-md-5">
					<label class="form-label" for="esm-bc-hash"><?php esc_html_e( 'Store Hash', 'ecommerce-saas-manager' ); ?></label>
					<input class="form-control" id="esm-bc-hash" name="bc_store_hash" value="<?php echo esc_attr( $settings['store_hash'] ); ?>" placeholder="abc123" autocomplete="off" required>
				</div>
				<div class="col-12 col-md-5">
					<label class="form-label" for="esm-bc-token"><?php esc_html_e( 'API Access Token', 'ecommerce-saas-manager' ); ?></label>
					<input class="form-control" type="password" id="esm-bc-token" name="bc_access_token" value="" placeholder="<?php echo $settings['token_encrypted'] ? esc_attr__( 'Saved (encrypted) — leave blank to keep', 'ecommerce-saas-manager' ) : esc_attr__( 'Paste access token', 'ecommerce-saas-manager' ); ?>" autocomplete="new-password">
				</div>
				<div class="col-12 col-md-2 d-flex align-items-end"><button type="submit" class="btn btn-primary w-100"><?php esc_html_e( 'Save', 'ecommerce-saas-manager' ); ?></button></div>
			</form>
			<div class="d-flex flex-wrap gap-2 mt-3">
				<form method="post" class="esm-import-action-form">
					<?php wp_nonce_field( 'esm_product_import' ); ?>
					<input type="hidden" name="esm_import_action" value="test_bigcommerce">
					<input type="hidden" name="import_platform" value="bigcommerce">
					<button type="submit" class="btn btn-outline-primary" <?php disabled( ! $configured ); ?>><?php esc_html_e( 'Test connection', 'ecommerce-saas-manager' ); ?></button>
				</form>
				<?php if ( $configured ) : ?>
					<form method="post" class="esm-import-action-form" data-confirm="<?php esc_attr_e( 'Disconnect BigCommerce from this store? Imported products stay.', 'ecommerce-saas-manager' ); ?>">
						<?php wp_nonce_field( 'esm_product_import' ); ?>
						<input type="hidden" name="esm_import_action" value="disconnect_bigcommerce">
						<input type="hidden" name="import_platform" value="bigcommerce">
						<button type="submit" class="btn btn-outline-danger"><?php esc_html_e( 'Disconnect', 'ecommerce-saas-manager' ); ?></button>
					</form>
					<a class="btn btn-success" href="<?php echo esc_url( $this->page_url( 'bigcommerce', 'sync' ) ); ?>"><?php esc_html_e( 'Go to Import / Sync', 'ecommerce-saas-manager' ); ?></a>
				<?php endif; ?>
			</div>
		</div></div>
		<?php
	}

	/**
	 * BigCommerce Import / Sync tab.
	 */
	private function render_bigcommerce_sync() {
		$state      = $this->state();
		$configured = $this->is_configured();
		$percent    = ! empty( $state['products_total'] ) ? min( 100, round( 100 * (int) $state['products_done'] / max( 1, (int) $state['products_total'] ) ) ) : 0;
		?>
		<div class="card shadow-sm"><div class="card-body">
			<h2 class="h5"><?php esc_html_e( 'Import categories and products', 'ecommerce-saas-manager' ); ?></h2>
			<?php if ( ! $configured ) : ?>
				<div class="alert alert-warning"><?php esc_html_e( 'Connect BigCommerce first on the Connect / Config tab.', 'ecommerce-saas-manager' ); ?></div>
			<?php endif; ?>
			<p class="text-muted"><?php esc_html_e( 'Import categories first, then products in batches. Duplicate SKUs update the existing WooCommerce product. Re-run any time to refresh prices, stock and images.', 'ecommerce-saas-manager' ); ?></p>
			<div class="d-flex flex-wrap gap-2">
				<?php
				$actions = array(
					'import_categories' => __( 'Import Categories', 'ecommerce-saas-manager' ),
					'import_products'   => ! empty( $state['products_done'] ) && empty( $state['finished'] ) ? __( 'Continue Product Import', 'ecommerce-saas-manager' ) : __( 'Import Products', 'ecommerce-saas-manager' ),
				);
				foreach ( $actions as $action => $label ) :
					?>
					<form method="post" class="esm-import-action-form">
						<?php wp_nonce_field( 'esm_product_import' ); ?>
						<input type="hidden" name="esm_import_action" value="<?php echo esc_attr( $action ); ?>">
						<input type="hidden" name="import_platform" value="bigcommerce">
						<button type="submit" class="btn <?php echo 'import_products' === $action ? 'btn-success' : 'btn-outline-primary'; ?>" <?php disabled( ! $configured ); ?>><?php echo esc_html( $label ); ?></button>
					</form>
				<?php endforeach; ?>
				<?php if ( ! empty( $state['products_done'] ) ) : ?>
					<form method="post" class="esm-import-action-form">
						<?php wp_nonce_field( 'esm_product_import' ); ?>
						<input type="hidden" name="esm_import_action" value="reset_products">
						<input type="hidden" name="import_platform" value="bigcommerce">
						<button type="submit" class="btn btn-outline-secondary"><?php esc_html_e( 'Reset progress', 'ecommerce-saas-manager' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
			<?php if ( ! empty( $state['products_total'] ) || ! empty( $state['products_done'] ) ) : ?>
				<div class="mt-4">
					<div class="d-flex justify-content-between"><strong><?php esc_html_e( 'Product import progress', 'ecommerce-saas-manager' ); ?></strong><span><?php echo esc_html( sprintf( '%1$d / %2$d (%3$d%%)', (int) $state['products_done'], (int) $state['products_total'], (int) $percent ) ); ?></span></div>
					<div class="progress mt-1" role="progressbar" aria-valuenow="<?php echo esc_attr( $percent ); ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar <?php echo ! empty( $state['finished'] ) ? 'bg-success' : ''; ?>" style="width: <?php echo esc_attr( $percent ); ?>%"></div></div>
					<p class="text-muted mt-2 mb-0"><?php echo esc_html( sprintf( __( 'Created %1$d · Updated by SKU %2$d · Skipped %3$d', 'ecommerce-saas-manager' ), (int) $state['created'], (int) $state['updated'], (int) $state['skipped'] ) ); ?><?php if ( ! empty( $state['finished'] ) ) : ?> · <?php esc_html_e( 'Finished.', 'ecommerce-saas-manager' ); ?><?php endif; ?></p>
				</div>
			<?php endif; ?>
		</div></div>
		<?php
	}

	/**
	 * Coming-soon platform Connect / Config tab.
	 *
	 * @param string $platform Platform key.
	 * @param array  $info     Platform info.
	 */
	private function render_coming_soon_connect( $platform, $info ) {
		?>
		<div class="card shadow-sm"><div class="card-body">
			<h2 class="h5"><?php echo esc_html( sprintf( __( '%s connection coming soon', 'ecommerce-saas-manager' ), $info['name'] ) ); ?></h2>
			<p class="text-muted"><?php esc_html_e( 'Direct API connection is not available yet, so there are no API keys to enter here. Use the CSV route below today; your products, categories, prices, SKUs and image URLs can still be imported.', 'ecommerce-saas-manager' ); ?></p>
			<h3 class="h6"><?php esc_html_e( 'Export your products to CSV', 'ecommerce-saas-manager' ); ?></h3>
			<p><?php echo esc_html( $info['export'] ); ?></p>
			<a class="btn btn-primary" href="<?php echo esc_url( $this->page_url( $platform, 'sync' ) ); ?>"><?php esc_html_e( 'Continue to Import / Sync', 'ecommerce-saas-manager' ); ?></a>
		</div></div>
		<?php
	}

	/**
	 * Coming-soon platform Import / Sync tab (CSV route).
	 *
	 * @param string $platform Platform key.
	 * @param array  $info     Platform info.
	 */
	private function render_coming_soon_sync( $platform, $info ) {
		$csv_url = admin_url( 'edit.php?post_type=product&page=product_importer' );
		?>
		<div class="card shadow-sm"><div class="card-body">
			<h2 class="h5"><?php echo esc_html( sprintf( __( 'Import %s products by CSV', 'ecommerce-saas-manager' ), $info['name'] ) ); ?></h2>
			<ol class="text-muted">
				<li><?php echo esc_html( $info['export'] ); ?></li>
				<li><?php esc_html_e( 'Open the CSV importer and upload the exported file.', 'ecommerce-saas-manager' ); ?></li>
				<li><?php esc_html_e( 'Map Name, SKU, price, categories, stock and image columns, then run the import.', 'ecommerce-saas-manager' ); ?></li>
			</ol>
			<div class="d-flex flex-wrap gap-2">
				<a class="btn btn-success" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Open CSV Importer', 'ecommerce-saas-manager' ); ?></a>
				<a class="btn btn-outline-primary" href="<?php echo esc_url( $this->page_url( 'csv', 'connect' ) ); ?>"><?php esc_html_e( 'CSV setup guide', 'ecommerce-saas-manager' ); ?></a>
			</div>
		</div></div>
		<?php
	}

	/**
	 * Logs tab: search, type filter, pagination, auto-delete.
	 * Search/pagination use POST so terms never appear in the
	 * URL (host WAF safe, same pattern as QuickBooks logs).
	 *
	 * @param string $platform Platform key.
	 */
	private function render_logs( $platform ) {
		$search = '';
		$type   = '';
		$page   = 1;
		if ( isset( $_POST['imp_q'] ) && isset( $_POST['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'esm_import_logs' ) ) {
			$search = sanitize_text_field( wp_unslash( $_POST['imp_q'] ) );
			$type   = isset( $_POST['imp_t'] ) ? sanitize_key( wp_unslash( $_POST['imp_t'] ) ) : '';
			$page   = isset( $_POST['imp_p'] ) ? max( 1, (int) $_POST['imp_p'] ) : 1;
		}
		$log = get_option( self::OPTION_LOG, array() );
		$log = is_array( $log ) ? $log : array();
		$entries = array_values(
			array_filter(
				$log,
				function ( $entry ) use ( $platform, $search, $type ) {
					$entry_platform = isset( $entry['platform'] ) ? $entry['platform'] : 'bigcommerce';
					if ( $entry_platform !== $platform ) {
						return false;
					}
					if ( '' !== $type && ( ! isset( $entry['type'] ) || $entry['type'] !== $type ) ) {
						return false;
					}
					if ( '' !== $search ) {
						$haystack = strtolower( ( isset( $entry['message'] ) ? $entry['message'] : '' ) . ' ' . ( isset( $entry['type'] ) ? $entry['type'] : '' ) . ' ' . ( isset( $entry['status'] ) ? $entry['status'] : '' ) );
						if ( false === strpos( $haystack, strtolower( $search ) ) ) {
							return false;
						}
					}
					return true;
				}
			)
		);
		$total       = count( $entries );
		$total_pages = max( 1, (int) ceil( $total / self::LOG_PAGE_SIZE ) );
		$page        = min( $page, $total_pages );
		$rows        = array_slice( $entries, ( $page - 1 ) * self::LOG_PAGE_SIZE, self::LOG_PAGE_SIZE );
		$types       = array(
			''           => __( 'All types', 'ecommerce-saas-manager' ),
			'config'     => __( 'Config', 'ecommerce-saas-manager' ),
			'connection' => __( 'Connection', 'ecommerce-saas-manager' ),
			'categories' => __( 'Categories', 'ecommerce-saas-manager' ),
			'products'   => __( 'Products', 'ecommerce-saas-manager' ),
		);
		?>
		<div class="card shadow-sm"><div class="card-body">
			<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
				<h2 class="h5 mb-0"><?php esc_html_e( 'Import Logs', 'ecommerce-saas-manager' ); ?></h2>
				<form method="post" class="esm-import-action-form" data-confirm="<?php esc_attr_e( 'Clear all logs for this platform?', 'ecommerce-saas-manager' ); ?>">
					<?php wp_nonce_field( 'esm_product_import' ); ?>
					<input type="hidden" name="esm_import_action" value="clear_logs">
					<input type="hidden" name="import_platform" value="<?php echo esc_attr( $platform ); ?>">
					<button type="submit" class="btn btn-outline-danger btn-sm"><?php esc_html_e( 'Clear logs', 'ecommerce-saas-manager' ); ?></button>
				</form>
			</div>
			<form method="post" class="row g-2 align-items-end mb-3">
				<?php wp_nonce_field( 'esm_import_logs' ); ?>
				<div class="col-12 col-md-5">
					<label class="form-label" for="esm-imp-q"><?php esc_html_e( 'Search logs', 'ecommerce-saas-manager' ); ?></label>
					<input class="form-control" id="esm-imp-q" name="imp_q" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search message, type or status', 'ecommerce-saas-manager' ); ?>">
				</div>
				<div class="col-8 col-md-3">
					<label class="form-label" for="esm-imp-t"><?php esc_html_e( 'Type', 'ecommerce-saas-manager' ); ?></label>
					<select class="form-select" id="esm-imp-t" name="imp_t">
						<?php foreach ( $types as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $type, $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="col-4 col-md-2"><button type="submit" class="btn btn-primary w-100"><?php esc_html_e( 'Search', 'ecommerce-saas-manager' ); ?></button></div>
				<div class="col-12 col-md-2"><a class="btn btn-outline-secondary w-100" href="<?php echo esc_url( $this->page_url( $platform, 'logs' ) ); ?>"><?php esc_html_e( 'Reset', 'ecommerce-saas-manager' ); ?></a></div>
			</form>
			<form method="post" class="row g-2 align-items-end mb-3">
				<?php wp_nonce_field( 'esm_product_import' ); ?>
				<input type="hidden" name="esm_import_action" value="save_log_retention">
				<input type="hidden" name="import_platform" value="<?php echo esc_attr( $platform ); ?>">
				<div class="col-8 col-md-4">
					<label class="form-label" for="esm-imp-days"><?php esc_html_e( 'Auto-delete after (days, 0 = never)', 'ecommerce-saas-manager' ); ?></label>
					<input class="form-control" type="number" min="0" max="3650" id="esm-imp-days" name="log_retention_days" value="<?php echo esc_attr( $this->retention_days() ); ?>">
				</div>
				<div class="col-4 col-md-2"><button type="submit" class="btn btn-outline-primary w-100"><?php esc_html_e( 'Save', 'ecommerce-saas-manager' ); ?></button></div>
			</form>
			<?php if ( ! $rows ) : ?>
				<p class="text-muted mb-0"><?php echo '' !== $search || '' !== $type ? esc_html__( 'No logs match your search.', 'ecommerce-saas-manager' ) : esc_html__( 'No log entries yet.', 'ecommerce-saas-manager' ); ?></p>
			<?php else : ?>
				<div class="table-responsive"><table class="table table-sm align-middle mb-0">
					<thead><tr><th><?php esc_html_e( 'Time', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Type', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Message', 'ecommerce-saas-manager' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $rows as $entry ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $entry['time'] ) ); ?></td>
							<td><?php echo esc_html( ucfirst( (string) $entry['type'] ) ); ?></td>
							<td><span class="badge text-bg-<?php echo 'error' === $entry['status'] ? 'danger' : ( 'success' === $entry['status'] ? 'success' : 'secondary' ); ?>"><?php echo esc_html( ucfirst( (string) $entry['status'] ) ); ?></span></td>
							<td><?php echo esc_html( $entry['message'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
			<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
				<span class="text-muted"><?php echo esc_html( sprintf( __( '%1$d log(s) · Page %2$d of %3$d', 'ecommerce-saas-manager' ), $total, $page, $total_pages ) ); ?></span>
				<?php if ( $total_pages > 1 ) : ?>
					<form method="post" class="d-flex gap-1 esm-import-pagination">
						<?php wp_nonce_field( 'esm_import_logs' ); ?>
						<input type="hidden" name="imp_q" value="<?php echo esc_attr( $search ); ?>">
						<input type="hidden" name="imp_t" value="<?php echo esc_attr( $type ); ?>">
						<button type="submit" name="imp_p" value="<?php echo esc_attr( max( 1, $page - 1 ) ); ?>" class="btn btn-sm btn-outline-secondary" <?php disabled( $page <= 1 ); ?>><?php esc_html_e( 'Previous', 'ecommerce-saas-manager' ); ?></button>
						<?php for ( $i = 1; $i <= $total_pages; $i++ ) : ?>
							<button type="submit" name="imp_p" value="<?php echo esc_attr( $i ); ?>" class="btn btn-sm <?php echo $i === $page ? 'btn-primary' : 'btn-outline-secondary'; ?>"><?php echo esc_html( $i ); ?></button>
						<?php endfor; ?>
						<button type="submit" name="imp_p" value="<?php echo esc_attr( min( $total_pages, $page + 1 ) ); ?>" class="btn btn-sm btn-outline-secondary" <?php disabled( $page >= $total_pages ); ?>><?php esc_html_e( 'Next', 'ecommerce-saas-manager' ); ?></button>
					</form>
				<?php endif; ?>
			</div>
		</div></div>
		<?php
	}

}
