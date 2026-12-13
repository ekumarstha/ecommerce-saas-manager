<?php
/**
 * Store-admin Products > Import page (v1.20.35).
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
 *  - Shopify / Wix / Squarespace / Magento: listed honestly as
 *    coming soon (no fake config).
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
	const LOG_LIMIT       = 50;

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
	 * @param string $message Log message (never contains secrets).
	 */
	private function log( $type, $status, $message ) {
		$log = get_option( self::OPTION_LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'time'    => time(),
				'type'    => sanitize_key( $type ),
				'status'  => sanitize_key( $status ),
				'message' => sanitize_text_field( $message ),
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
			default:
				return;
		}

		set_transient( 'esm_import_result_' . get_current_user_id(), $result, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'edit.php?post_type=product&page=' . self::PAGE_SLUG . '#bigcommerce' ) );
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
	 * Render the Import page: Bootstrap cards for each source.
	 */
	public function render() {
		if ( ! $this->can_import() ) {
			wp_die( esc_html__( 'You do not have permission to import products.', 'ecommerce-saas-manager' ) );
		}
		$settings   = $this->settings();
		$state      = $this->state();
		$configured = $this->is_configured();
		$csv_url    = admin_url( 'edit.php?post_type=product&page=product_importer' );
		$result     = get_transient( 'esm_import_result_' . get_current_user_id() );
		if ( $result ) {
			delete_transient( 'esm_import_result_' . get_current_user_id() );
		}
		$log = get_option( self::OPTION_LOG, array() );
		$log = is_array( $log ) ? $log : array();
		$percent = ! empty( $state['products_total'] ) ? min( 100, round( 100 * (int) $state['products_done'] / max( 1, (int) $state['products_total'] ) ) ) : 0;
		?>
		<div class="wrap esm-import-wrap">
			<h1><?php esc_html_e( 'Import Products', 'ecommerce-saas-manager' ); ?></h1>
			<p class="esm-import-intro"><?php esc_html_e( 'Bring your products into this store from a file or another platform. Imports run only for this store.', 'ecommerce-saas-manager' ); ?></p>

			<?php if ( is_array( $result ) && ! empty( $result[1] ) ) : ?>
				<div class="alert alert-<?php echo 'error' === $result[0] ? 'danger' : 'success'; ?>" role="alert"><?php echo esc_html( $result[1] ); ?></div>
			<?php endif; ?>

			<div class="row g-3 esm-import-cards">
				<div class="col-12 col-md-6 col-xl-4">
					<div class="card h-100 shadow-sm">
						<div class="card-body d-flex flex-column">
							<h2 class="h5 card-title"><?php esc_html_e( 'CSV File', 'ecommerce-saas-manager' ); ?> <span class="badge text-bg-success"><?php esc_html_e( 'Supported', 'ecommerce-saas-manager' ); ?></span></h2>
							<p class="card-text"><?php esc_html_e( 'Upload a CSV with the inbuilt WooCommerce product importer. Map columns, update existing products by ID/SKU, and import images from URLs.', 'ecommerce-saas-manager' ); ?></p>
							<a class="btn btn-primary mt-auto" href="<?php echo esc_url( $csv_url ); ?>"><?php esc_html_e( 'Open CSV Importer', 'ecommerce-saas-manager' ); ?></a>
						</div>
					</div>
				</div>

				<div class="col-12 col-md-6 col-xl-4">
					<div class="card h-100 shadow-sm border-primary">
						<div class="card-body d-flex flex-column">
							<h2 class="h5 card-title"><?php esc_html_e( 'BigCommerce', 'ecommerce-saas-manager' ); ?> <span class="badge text-bg-success"><?php esc_html_e( 'Supported', 'ecommerce-saas-manager' ); ?></span></h2>
							<p class="card-text"><?php esc_html_e( 'Connect with your Store Hash and API Access Token, then import categories and products (name, SKU, price, description, images, stock). Duplicate SKUs update the existing product.', 'ecommerce-saas-manager' ); ?></p>
							<?php if ( $configured ) : ?>
								<p class="mb-2"><span class="badge text-bg-<?php echo $settings['connected_at'] ? 'success' : 'warning'; ?>"><?php echo $settings['connected_at'] ? esc_html__( 'Connected', 'ecommerce-saas-manager' ) : esc_html__( 'Saved — test connection', 'ecommerce-saas-manager' ); ?></span>
								<?php if ( $settings['store_name'] ) : ?><strong><?php echo esc_html( $settings['store_name'] ); ?></strong><?php endif; ?></p>
							<?php endif; ?>
							<a class="btn btn-primary mt-auto" href="#bigcommerce"><?php echo $configured ? esc_html__( 'Manage BigCommerce Import', 'ecommerce-saas-manager' ) : esc_html__( 'Set Up BigCommerce', 'ecommerce-saas-manager' ); ?></a>
						</div>
					</div>
				</div>

				<?php
				$coming_soon = array( 'Shopify', 'Wix', 'Squarespace', 'Magento' );
				foreach ( $coming_soon as $platform ) :
					?>
					<div class="col-12 col-md-6 col-xl-4">
						<div class="card h-100 shadow-sm esm-import-soon">
							<div class="card-body d-flex flex-column">
								<h2 class="h5 card-title"><?php echo esc_html( $platform ); ?> <span class="badge text-bg-secondary"><?php esc_html_e( 'Coming soon', 'ecommerce-saas-manager' ); ?></span></h2>
								<p class="card-text"><?php esc_html_e( 'Direct API import is not available yet. For now, export a CSV from this platform and use the CSV importer above.', 'ecommerce-saas-manager' ); ?></p>
								<button type="button" class="btn btn-outline-secondary mt-auto" disabled><?php esc_html_e( 'Coming soon', 'ecommerce-saas-manager' ); ?></button>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="card shadow-sm mt-4" id="bigcommerce">
				<div class="card-body">
					<h2 class="h5"><?php esc_html_e( 'BigCommerce Setup', 'ecommerce-saas-manager' ); ?></h2>
					<p class="text-muted"><?php esc_html_e( 'In BigCommerce go to Settings → API → Store-level API accounts → Create API account. Give it Products read-only scope, then copy the Store Hash and Access Token here. The token is stored encrypted for this store only and never shown again.', 'ecommerce-saas-manager' ); ?></p>

					<form method="post" class="row g-3 esm-import-form">
						<?php wp_nonce_field( 'esm_product_import' ); ?>
						<input type="hidden" name="esm_import_action" value="save_bigcommerce">
						<div class="col-12 col-md-5">
							<label class="form-label" for="esm-bc-hash"><?php esc_html_e( 'Store Hash', 'ecommerce-saas-manager' ); ?></label>
							<input class="form-control" id="esm-bc-hash" name="bc_store_hash" value="<?php echo esc_attr( $settings['store_hash'] ); ?>" placeholder="abc123" autocomplete="off" required>
						</div>
						<div class="col-12 col-md-5">
							<label class="form-label" for="esm-bc-token"><?php esc_html_e( 'API Access Token', 'ecommerce-saas-manager' ); ?></label>
							<input class="form-control" type="password" id="esm-bc-token" name="bc_access_token" value="" placeholder="<?php echo $settings['token_encrypted'] ? esc_attr__( 'Saved (encrypted) — leave blank to keep', 'ecommerce-saas-manager' ) : esc_attr__( 'Paste access token', 'ecommerce-saas-manager' ); ?>" autocomplete="new-password">
						</div>
						<div class="col-12 col-md-2 d-flex align-items-end">
							<button type="submit" class="btn btn-primary w-100"><?php esc_html_e( 'Save', 'ecommerce-saas-manager' ); ?></button>
						</div>
					</form>

					<div class="d-flex flex-wrap gap-2 mt-3">
						<?php
						$actions = array(
							'test_bigcommerce'   => __( 'Test connection', 'ecommerce-saas-manager' ),
							'import_categories'  => __( 'Import Categories', 'ecommerce-saas-manager' ),
							'import_products'    => ! empty( $state['products_done'] ) && empty( $state['finished'] ) ? __( 'Continue Product Import', 'ecommerce-saas-manager' ) : __( 'Import Products', 'ecommerce-saas-manager' ),
						);
						foreach ( $actions as $action => $label ) :
							?>
							<form method="post" class="esm-import-action-form">
								<?php wp_nonce_field( 'esm_product_import' ); ?>
								<input type="hidden" name="esm_import_action" value="<?php echo esc_attr( $action ); ?>">
								<button type="submit" class="btn <?php echo 'import_products' === $action ? 'btn-success' : 'btn-outline-primary'; ?>" <?php disabled( ! $configured ); ?>><?php echo esc_html( $label ); ?></button>
							</form>
						<?php endforeach; ?>
						<?php if ( ! empty( $state['products_done'] ) ) : ?>
							<form method="post" class="esm-import-action-form">
								<?php wp_nonce_field( 'esm_product_import' ); ?>
								<input type="hidden" name="esm_import_action" value="reset_products">
								<button type="submit" class="btn btn-outline-secondary"><?php esc_html_e( 'Reset progress', 'ecommerce-saas-manager' ); ?></button>
							</form>
						<?php endif; ?>
						<?php if ( $configured ) : ?>
							<form method="post" class="esm-import-action-form" data-confirm="<?php esc_attr_e( 'Disconnect BigCommerce from this store? Imported products stay.', 'ecommerce-saas-manager' ); ?>">
								<?php wp_nonce_field( 'esm_product_import' ); ?>
								<input type="hidden" name="esm_import_action" value="disconnect_bigcommerce">
								<button type="submit" class="btn btn-outline-danger"><?php esc_html_e( 'Disconnect', 'ecommerce-saas-manager' ); ?></button>
							</form>
						<?php endif; ?>
					</div>

					<?php if ( ! empty( $state['products_total'] ) || ! empty( $state['products_done'] ) ) : ?>
						<div class="mt-4">
							<div class="d-flex justify-content-between">
								<strong><?php esc_html_e( 'Product import progress', 'ecommerce-saas-manager' ); ?></strong>
								<span><?php echo esc_html( sprintf( '%1$d / %2$d (%3$d%%)', (int) $state['products_done'], (int) $state['products_total'], (int) $percent ) ); ?></span>
							</div>
							<div class="progress mt-1" role="progressbar" aria-valuenow="<?php echo esc_attr( $percent ); ?>" aria-valuemin="0" aria-valuemax="100">
								<div class="progress-bar <?php echo ! empty( $state['finished'] ) ? 'bg-success' : ''; ?>" style="width: <?php echo esc_attr( $percent ); ?>%"></div>
							</div>
							<p class="text-muted mt-2 mb-0">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: created, 2: updated, 3: skipped. */
										__( 'Created %1$d · Updated by SKU %2$d · Skipped %3$d', 'ecommerce-saas-manager' ),
										(int) $state['created'],
										(int) $state['updated'],
										(int) $state['skipped']
									)
								);
								if ( ! empty( $state['finished'] ) ) {
									echo ' · ' . esc_html__( 'Finished. Import again any time to refresh prices, stock and images.', 'ecommerce-saas-manager' );
								}
								?>
							</p>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<div class="card shadow-sm mt-4">
				<div class="card-body">
					<h2 class="h5"><?php esc_html_e( 'Import Log', 'ecommerce-saas-manager' ); ?></h2>
					<?php if ( ! $log ) : ?>
						<p class="text-muted mb-0"><?php esc_html_e( 'No imports yet for this store.', 'ecommerce-saas-manager' ); ?></p>
					<?php else : ?>
						<div class="table-responsive">
							<table class="table table-sm align-middle mb-0">
								<thead><tr>
									<th><?php esc_html_e( 'Time', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Type', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Message', 'ecommerce-saas-manager' ); ?></th>
								</tr></thead>
								<tbody>
								<?php foreach ( array_slice( $log, 0, 12 ) as $entry ) : ?>
									<tr>
										<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $entry['time'] ) ); ?></td>
										<td><?php echo esc_html( ucfirst( (string) $entry['type'] ) ); ?></td>
										<td><span class="badge text-bg-<?php echo 'error' === $entry['status'] ? 'danger' : ( 'success' === $entry['status'] ? 'success' : 'secondary' ); ?>"><?php echo esc_html( ucfirst( (string) $entry['status'] ) ); ?></span></td>
										<td><?php echo esc_html( $entry['message'] ); ?></td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}
}
