<?php
/**
 * Website type / category service: validation, CRUD, seeding and
 * REST formatting (spec sections 05-06).
 *
 * @package EcommerceSaasManager\Modules\WebsiteTypes
 */

namespace EcommerceSaasManager\Modules\WebsiteTypes;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\Provisioning\DemoSitesAdminPage;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Website type service.
 */
class WebsiteTypeService {

	const SEEDED_OPTION = 'ecommerce_saas_manager_website_types_seeded';

	/**
	 * Repository.
	 *
	 * @var WebsiteTypeRepository
	 */
	private $repository;

	/**
	 * Capabilities service.
	 *
	 * @var Capabilities
	 */
	private $capabilities;

	/**
	 * Logger service (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Constructor.
	 *
	 * @param WebsiteTypeRepository $repository Repository.
	 * @param Capabilities          $capabilities Capabilities service.
	 * @param Logger|null           $logger Logger service.
	 */
	public function __construct( WebsiteTypeRepository $repository, Capabilities $capabilities, $logger = null ) {
		$this->repository   = $repository;
		$this->capabilities = $capabilities;
		$this->logger       = $logger;
	}

	/**
	 * Repository accessor.
	 *
	 * @return WebsiteTypeRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Whether the current user may manage website types/categories.
	 *
	 * @return bool
	 */
	public function current_user_can_manage() {
		return $this->capabilities->can_manage_platform();
	}

	/**
	 * Forbidden error.
	 *
	 * @return \WP_Error
	 */
	private function forbidden() {
		return new \WP_Error(
			'esm_forbidden',
			__( 'Sorry, you are not allowed to manage website types.', 'ecommerce-saas-manager' ),
			array( 'status' => 403 )
		);
	}

	// -----------------------------------------------------------------
	// Website types CRUD.
	// -----------------------------------------------------------------

	/**
	 * Create or update a website type.
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing ID (0 = create).
	 * @return int|\WP_Error
	 */
	public function save_type( $input, $id = 0 ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$data = $this->validate_type( is_array( $input ) ? $input : array(), absint( $id ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		if ( absint( $id ) > 0 ) {
			if ( ! $this->repository->get_type( $id ) ) {
				return new \WP_Error( 'esm_type_not_found', __( 'Website type not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			return $this->repository->update_type( $id, $data ) ? absint( $id ) : new \WP_Error( 'esm_type_save_failed', __( 'The website type could not be saved.', 'ecommerce-saas-manager' ) );
		}
		$new_id = $this->repository->insert_type( $data );
		return $new_id ? $new_id : new \WP_Error( 'esm_type_save_failed', __( 'The website type could not be created.', 'ecommerce-saas-manager' ) );
	}

	/**
	 * Delete a website type with its categories/subcategories.
	 *
	 * @param int $id Type ID.
	 * @return bool|\WP_Error
	 */
	public function delete_type( $id ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		foreach ( $this->repository->list_categories( $id ) as $category ) {
			$this->delete_category( $category->id, true );
		}
		return $this->repository->delete_type( $id );
	}

	/**
	 * Validate website type input into column data.
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing ID.
	 * @return array|\WP_Error
	 */
	private function validate_type( $input, $id ) {
		$name = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'esm_type_name_required', __( 'Website type name is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$slug = isset( $input['slug'] ) && '' !== trim( (string) $input['slug'] )
			? sanitize_title( $input['slug'] )
			: sanitize_title( $name );
		$existing = $this->repository->get_type_by_slug( $slug );
		if ( $existing && (int) $existing->id !== $id ) {
			return new \WP_Error( 'esm_type_slug_taken', __( 'That website type slug is already in use.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'active';

		return array(
			'name'                      => $name,
			'slug'                      => $slug,
			'description'               => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '',
			'icon'                      => isset( $input['icon'] ) ? sanitize_text_field( $input['icon'] ) : '',
			'preview_image'             => isset( $input['preview_image'] ) ? esc_url_raw( $input['preview_image'] ) : '',
			'product_types_json'        => wp_json_encode( self::string_list( isset( $input['product_types'] ) ? $input['product_types'] : array() ) ),
			'shipping_methods_json'     => wp_json_encode( self::string_list( isset( $input['shipping_methods'] ) ? $input['shipping_methods'] : array() ) ),
			'default_homepage_pattern'  => isset( $input['default_homepage_pattern'] ) ? sanitize_text_field( $input['default_homepage_pattern'] ) : '',
			'default_template_category' => isset( $input['default_template_category'] ) ? sanitize_text_field( $input['default_template_category'] ) : '',
			'default_sample_dataset'    => isset( $input['default_sample_dataset'] ) ? sanitize_text_field( $input['default_sample_dataset'] ) : '',
			'required_plugins_json'     => wp_json_encode( self::string_list( isset( $input['required_plugins'] ) ? $input['required_plugins'] : array() ) ),
			'required_blocks_json'      => wp_json_encode( self::string_list( isset( $input['required_blocks'] ) ? $input['required_blocks'] : array() ) ),
			'allowed_plan_ids_json'     => wp_json_encode( array_values( array_filter( array_map( 'absint', self::string_list( isset( $input['allowed_plan_ids'] ) ? $input['allowed_plan_ids'] : array() ) ) ) ) ),
			'display_order'             => isset( $input['display_order'] ) ? (int) $input['display_order'] : 0,
			'status'                    => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : 'active',
		);
	}

	// -----------------------------------------------------------------
	// Categories / subcategories CRUD.
	// -----------------------------------------------------------------

	/**
	 * Create or update a business category.
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing ID (0 = create).
	 * @return int|\WP_Error
	 */
	public function save_category( $input, $id = 0 ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$input   = is_array( $input ) ? $input : array();
		$type_id = isset( $input['website_type_id'] ) ? absint( $input['website_type_id'] ) : 0;
		$type    = $type_id ? $this->repository->get_type( $type_id ) : null;
		if ( ! $type ) {
			return new \WP_Error( 'esm_category_type_required', __( 'Choose a valid website type for the category.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$name = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'esm_category_name_required', __( 'Category name is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$slug     = isset( $input['slug'] ) && '' !== trim( (string) $input['slug'] ) ? sanitize_title( $input['slug'] ) : sanitize_title( $name );
		$existing = $this->repository->get_category_by_slug( $type_id, $slug );
		if ( $existing && (int) $existing->id !== absint( $id ) ) {
			return new \WP_Error( 'esm_category_slug_taken', __( 'That category slug is already in use for this website type.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$settings = isset( $input['settings'] ) && is_array( $input['settings'] )
			? self::sanitize_settings( $input['settings'] )
			: WebsiteTypeCatalog::category_defaults( $type->slug, $slug );
		$status   = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'active';
		$data     = array(
			'website_type_id' => $type_id,
			'name'            => $name,
			'slug'            => $slug,
			'description'     => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '',
			'icon'            => isset( $input['icon'] ) ? sanitize_text_field( $input['icon'] ) : '',
			'settings_json'   => wp_json_encode( $settings ),
			'display_order'   => isset( $input['display_order'] ) ? (int) $input['display_order'] : 0,
			'status'          => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : 'active',
		);
		if ( absint( $id ) > 0 ) {
			if ( ! $this->repository->get_category( $id ) ) {
				return new \WP_Error( 'esm_category_not_found', __( 'Category not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			return $this->repository->update_category( $id, $data ) ? absint( $id ) : new \WP_Error( 'esm_category_save_failed', __( 'The category could not be saved.', 'ecommerce-saas-manager' ) );
		}
		$new_id = $this->repository->insert_category( $data );
		return $new_id ? $new_id : new \WP_Error( 'esm_category_save_failed', __( 'The category could not be created.', 'ecommerce-saas-manager' ) );
	}

	/**
	 * Delete a category with its subcategories.
	 *
	 * @param int  $id Category ID.
	 * @param bool $internal Internal cascade (capability already checked).
	 * @return bool|\WP_Error
	 */
	public function delete_category( $id, $internal = false ) {
		if ( ! $internal && ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		foreach ( $this->repository->list_subcategories( $id ) as $subcategory ) {
			$this->repository->delete_subcategory( $subcategory->id );
		}
		return $this->repository->delete_category( $id );
	}

	/**
	 * Create or update a subcategory.
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing ID (0 = create).
	 * @return int|\WP_Error
	 */
	public function save_subcategory( $input, $id = 0 ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$input       = is_array( $input ) ? $input : array();
		$category_id = isset( $input['business_category_id'] ) ? absint( $input['business_category_id'] ) : 0;
		if ( ! $category_id || ! $this->repository->get_category( $category_id ) ) {
			return new \WP_Error( 'esm_subcategory_category_required', __( 'Choose a valid business category.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$name = isset( $input['name'] ) ? sanitize_text_field( $input['name'] ) : '';
		if ( '' === $name ) {
			return new \WP_Error( 'esm_subcategory_name_required', __( 'Subcategory name is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$slug   = isset( $input['slug'] ) && '' !== trim( (string) $input['slug'] ) ? sanitize_title( $input['slug'] ) : sanitize_title( $name );
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'active';
		$data   = array(
			'business_category_id' => $category_id,
			'name'                 => $name,
			'slug'                 => $slug,
			'description'          => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '',
			'icon'                 => isset( $input['icon'] ) ? sanitize_text_field( $input['icon'] ) : '',
			'settings_json'        => wp_json_encode( isset( $input['settings'] ) && is_array( $input['settings'] ) ? self::sanitize_settings( $input['settings'] ) : array() ),
			'display_order'        => isset( $input['display_order'] ) ? (int) $input['display_order'] : 0,
			'status'               => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : 'active',
		);
		if ( absint( $id ) > 0 ) {
			if ( ! $this->repository->get_subcategory( $id ) ) {
				return new \WP_Error( 'esm_subcategory_not_found', __( 'Subcategory not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			return $this->repository->update_subcategory( $id, $data ) ? absint( $id ) : new \WP_Error( 'esm_subcategory_save_failed', __( 'The subcategory could not be saved.', 'ecommerce-saas-manager' ) );
		}
		$new_id = $this->repository->insert_subcategory( $data );
		return $new_id ? $new_id : new \WP_Error( 'esm_subcategory_save_failed', __( 'The subcategory could not be created.', 'ecommerce-saas-manager' ) );
	}

	/**
	 * Delete a subcategory.
	 *
	 * @param int $id Subcategory ID.
	 * @return bool|\WP_Error
	 */
	public function delete_subcategory( $id ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		return $this->repository->delete_subcategory( $id );
	}

	// -----------------------------------------------------------------
	// Seeding (idempotent; never overwrites admin edits).
	// -----------------------------------------------------------------

	/**
	 * Seed default website types, categories and template registry.
	 *
	 * @return bool
	 */
	public function seed_defaults() {
		// Re-run (idempotently) when the plugin version changes so new
		// seeded templates/types land on existing installs; existing
		// rows and admin edits are never overwritten.
		if ( ECOMMERCE_SAAS_MANAGER_VERSION === (string) get_site_option( self::SEEDED_OPTION ) ) {
			return true;
		}
		if ( ! $this->current_user_can_manage() && ! $this->capabilities->is_super_admin() ) {
			return false;
		}

		$this->retire_removed_catalog_rows();

		foreach ( WebsiteTypeCatalog::website_types() as $definition ) {
			if ( $this->repository->get_type_by_slug( $definition['slug'] ) ) {
				continue;
			}
			$result = $this->save_type( $definition );
			if ( is_wp_error( $result ) ) {
				$this->log_error( 'website_type.seed_failed', $definition['slug'], $result );
				return false;
			}
		}

		foreach ( WebsiteTypeCatalog::categories() as $type_slug => $names ) {
			$type = $this->repository->get_type_by_slug( $type_slug );
			if ( ! $type ) {
				return false; // Retry once the type exists.
			}
			foreach ( $names as $index => $name ) {
				$slug = sanitize_title( $name );
				if ( $this->repository->get_category_by_slug( $type->id, $slug ) ) {
					continue;
				}
				$result = $this->save_category(
					array(
						'website_type_id' => (int) $type->id,
						'name'            => $name,
						'slug'            => $slug,
						'display_order'   => ( $index + 1 ) * 10,
						'status'          => 'active',
					)
				);
				if ( is_wp_error( $result ) ) {
					$this->log_error( 'business_category.seed_failed', $slug, $result );
					return false;
				}
			}
		}

		foreach ( WebsiteTypeCatalog::templates() as $definition ) {
			// Preview columns: bundled screenshot (or hero image)
			// and the template's live demo store URL.
			$network     = function_exists( 'get_network' ) ? get_network() : null;
			$domain      = $network && ! empty( $network->domain ) ? $network->domain : 'shopeyai.com';
			$preview     = array(
				'screenshot_url' => DemoSitesAdminPage::preview_image_for( $definition['slug'] ),
				'preview_url'    => 'https://' . DemoSitesAdminPage::subdomain_for( $definition['slug'] ) . '.' . $domain . '/',
			);
			if ( $this->repository->get_template_by_slug( $definition['slug'] ) ) {
				// Point existing template rows at their website-type
				// child theme (admin name/description edits untouched)
				// and refresh the preview columns.
				$this->repository->update_template_by_slug(
					$definition['slug'],
					array_merge(
						array( 'theme_slug' => WebsiteTypeCatalog::child_theme_slug( $definition['slug'] ) ),
						$preview
					)
				);
				// Sports Modern must stay free, active and selectable
				// for every Sports subtype on existing installs too.
				if ( 'sports-modern' === $definition['slug'] ) {
					$this->repository->update_template_by_slug(
						'sports-modern',
						array(
							'name'              => $definition['name'],
							'description'       => $definition['description'],
							'website_type_slug' => 'sports-fitness',
							'categories_json'   => wp_json_encode( $definition['categories'] ),
							'theme_slug'        => 'myecommercey-sports',
							'is_premium'        => 0,
							'display_order'     => (int) $definition['display_order'],
							'status'            => 'active',
						)
					);
					$this->repository->ensure_template_allowed_for_restricted_plans( 'sports-modern' );
				}
				continue;
			}
			$this->repository->insert_template(
				array_merge(
					$preview,
					array(
						'name'              => $definition['name'],
						'slug'              => $definition['slug'],
						'description'       => $definition['description'],
						'website_type_slug' => $definition['website_type_slug'],
						'categories_json'   => wp_json_encode( $definition['categories'] ),
						'theme_slug'        => WebsiteTypeCatalog::child_theme_slug( $definition['slug'] ),
						'version'           => '1.0.0',
						'is_premium'        => (int) $definition['is_premium'],
						'manifest_json'     => wp_json_encode(
							array(
								'id'           => $definition['slug'],
								'website_type' => $definition['website_type_slug'],
								'categories'   => $definition['categories'],
								'theme'        => WebsiteTypeCatalog::child_theme_slug( $definition['slug'] ),
							)
						),
						'display_order'     => (int) $definition['display_order'],
						'status'            => 'active',
					)
				)
			);
		}

		// Free templates are selectable on every plan, including
		// plans with a restricted template allowance list (new
		// templates land here on version bump; premium templates
		// stay plan-gated).
		foreach ( WebsiteTypeCatalog::templates() as $definition ) {
			if ( empty( $definition['is_premium'] ) ) {
				$this->repository->ensure_template_allowed_for_restricted_plans( $definition['slug'] );
			}
		}

		update_site_option( self::SEEDED_OPTION, ECOMMERCE_SAAS_MANAGER_VERSION );
		return true;
	}

	/**
	 * Retire catalog rows removed from the bundled catalog
	 * (2026-12-18: the five restaurant templates and the Bakery,
	 * Restaurant, Custom Business, Service Business and Wholesale
	 * website types).
	 *
	 * Template rows and their plan allowances are deleted so the
	 * templates page, onboarding picker and plan theme lists no
	 * longer offer them. Website type rows are only deactivated,
	 * never deleted: existing stores reference their type row and
	 * must keep loading (they fall back to the general template /
	 * Storefront theme). Idempotent.
	 */
	private function retire_removed_catalog_rows() {
		foreach ( array( 'restaurant-modern', 'restaurant-traditional', 'restaurant-elegant', 'indian-restaurant', 'pizza-restaurant' ) as $slug ) {
			if ( $this->repository->get_template_by_slug( $slug ) ) {
				$this->repository->delete_template_by_slug( $slug );
			}
		}
		foreach ( array( 'bakery', 'restaurant', 'custom-business', 'service-business', 'wholesale' ) as $slug ) {
			$type = $this->repository->get_type_by_slug( $slug );
			if ( $type && 'active' === $type->status ) {
				$this->repository->update_type( (int) $type->id, array( 'status' => 'inactive' ) );
			}
		}
	}

	/**
	 * Log a seeding failure.
	 *
	 * @param string    $event Event key.
	 * @param string    $slug Slug that failed.
	 * @param \WP_Error $error Error.
	 */
	private function log_error( $event, $slug, $error ) {
		if ( $this->logger ) {
			$this->logger->error( $event, $slug . ': ' . $error->get_error_message() );
		}
	}

	// -----------------------------------------------------------------
	// REST formatting.
	// -----------------------------------------------------------------

	/**
	 * Public REST representation of a website type.
	 *
	 * @param object $type Type row.
	 * @return array
	 */
	public function format_type_for_rest( $type ) {
		return array(
			'id'                        => (int) $type->id,
			'name'                      => $type->name,
			'slug'                      => $type->slug,
			'description'               => $type->description,
			'icon'                      => $type->icon,
			'preview_image'             => $type->preview_image,
			'product_types'             => self::decode_list( $type->product_types_json ),
			'shipping_methods'          => self::decode_list( $type->shipping_methods_json ),
			'default_homepage_pattern'  => $type->default_homepage_pattern,
			'default_template_category' => $type->default_template_category,
			'default_sample_dataset'    => $type->default_sample_dataset,
			'required_plugins'          => self::decode_list( $type->required_plugins_json ),
			'required_blocks'           => self::decode_list( $type->required_blocks_json ),
			'allowed_plan_ids'          => array_map( 'intval', self::decode_list( $type->allowed_plan_ids_json ) ),
			'display_order'             => (int) $type->display_order,
			'status'                    => $type->status,
		);
	}

	/**
	 * Public REST representation of a category (+ subcategories).
	 *
	 * @param object $category Category row.
	 * @param bool   $with_subcategories Include active subcategories.
	 * @return array
	 */
	public function format_category_for_rest( $category, $with_subcategories = true ) {
		$formatted = array(
			'id'              => (int) $category->id,
			'website_type_id' => (int) $category->website_type_id,
			'name'            => $category->name,
			'slug'            => $category->slug,
			'description'     => $category->description,
			'icon'            => $category->icon,
			'settings'        => self::decode_assoc( $category->settings_json ),
			'display_order'   => (int) $category->display_order,
			'status'          => $category->status,
		);
		if ( $with_subcategories ) {
			$formatted['subcategories'] = array();
			foreach ( $this->repository->list_subcategories( $category->id, true ) as $subcategory ) {
				$formatted['subcategories'][] = array(
					'id'                   => (int) $subcategory->id,
					'business_category_id' => (int) $subcategory->business_category_id,
					'name'                 => $subcategory->name,
					'slug'                 => $subcategory->slug,
					'description'          => $subcategory->description,
					'icon'                 => $subcategory->icon,
					'settings'             => self::decode_assoc( $subcategory->settings_json ),
					'display_order'        => (int) $subcategory->display_order,
					'status'               => $subcategory->status,
				);
			}
		}
		return $formatted;
	}

	/**
	 * Public REST representation of a template registry row.
	 *
	 * @param object $template Template row.
	 * @return array
	 */
	public function format_template_for_rest( $template ) {
		// Preview fallbacks so rows seeded before the preview
		// columns were filled still carry a screenshot + demo URL:
		// bundled screenshot (or hero image) and the live demo
		// store (<slug-no-hyphens>.<network domain>).
		$screenshot = ! empty( $template->screenshot_url )
			? (string) $template->screenshot_url
			: DemoSitesAdminPage::preview_image_for( $template->slug );
		$network    = function_exists( 'get_network' ) ? get_network() : null;
		$domain     = DemoSitesAdminPage::demo_base_domain( $network && ! empty( $network->domain ) ? $network->domain : 'shopeyai.com' );
		$demo_url   = ! empty( $template->preview_url ) ? (string) $template->preview_url : '';
		$demo_host  = $demo_url ? wp_parse_url( $demo_url, PHP_URL_HOST ) : '';
		if ( '' === $demo_url || 0 === strpos( (string) $demo_host, 'demo.' ) || false !== strpos( $demo_url, 'template_preview' ) || false !== strpos( (string) $demo_host, '.dev.' ) ) {
			$demo_url = 'https://' . DemoSitesAdminPage::subdomain_for( $template->slug ) . '.' . $domain . '/';
		}
		return array(
			'id'                => (int) $template->id,
			'name'              => $template->name,
			'slug'              => $template->slug,
			'description'       => $template->description,
			'website_type_slug' => $template->website_type_slug,
			'categories'        => self::decode_list( $template->categories_json ),
			'theme'             => $template->theme_slug,
			'version'           => $template->version,
			'is_premium'        => (bool) $template->is_premium,
			'screenshot_url'    => $screenshot,
			'preview_image'     => $screenshot,
			'preview_url'       => $demo_url,
			'demo_url'          => $demo_url,
			'display_order'     => (int) $template->display_order,
			'status'            => $template->status,
		);
	}

	/**
	 * Templates filtered for onboarding (type/category/plan).
	 *
	 * Plan filtering: when the plan has template allowances recorded,
	 * only those templates are returned; no allowances = unrestricted.
	 *
	 * @param array $filters website_type_slug, category_slug, plan_id.
	 * @return array[] Formatted templates.
	 */
	public function templates_for_onboarding( $filters ) {
		$type_slug     = isset( $filters['website_type_slug'] ) ? sanitize_title( $filters['website_type_slug'] ) : '';
		$category_slug = isset( $filters['category_slug'] ) ? sanitize_title( $filters['category_slug'] ) : '';
		$plan_id       = isset( $filters['plan_id'] ) ? absint( $filters['plan_id'] ) : 0;
		$allowed       = $plan_id ? $this->repository->get_plan_templates( $plan_id ) : array();

		$templates = array();
		foreach ( $this->repository->list_templates( true ) as $template ) {
			if ( '' !== $type_slug && $template->website_type_slug !== $type_slug ) {
				continue;
			}
			if ( '' !== $category_slug ) {
				$categories = self::decode_list( $template->categories_json );
				// Category slugs like "indian-grocery" match the
				// registry's short category keys ("indian").
				$matched = false;
				foreach ( $categories as $category ) {
					if ( $category === $category_slug || 0 === strpos( $category_slug, $category . '-' ) ) {
						$matched = true;
						break;
					}
				}
				if ( ! $matched ) {
					continue;
				}
			}
			if ( ! empty( $allowed ) && ! in_array( $template->slug, $allowed, true ) ) {
				continue;
			}
			$templates[] = $this->format_template_for_rest( $template );
		}
		return $templates;
	}

	// -----------------------------------------------------------------
	// Helpers.
	// -----------------------------------------------------------------

	/**
	 * Normalize a string list from array or comma-separated input.
	 *
	 * @param mixed $value Raw value.
	 * @return string[]
	 */
	public static function string_list( $value ) {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}
		$clean = array();
		foreach ( (array) $value as $item ) {
			$item = sanitize_text_field( $item );
			if ( '' !== $item ) {
				$clean[ $item ] = $item;
			}
		}
		return array_values( $clean );
	}

	/**
	 * Decode a JSON list column.
	 *
	 * @param string|null $json JSON text.
	 * @return array
	 */
	public static function decode_list( $json ) {
		$decoded = $json ? json_decode( $json, true ) : array();
		return is_array( $decoded ) ? array_values( $decoded ) : array();
	}

	/**
	 * Decode a JSON object column.
	 *
	 * @param string|null $json JSON text.
	 * @return array
	 */
	public static function decode_assoc( $json ) {
		$decoded = $json ? json_decode( $json, true ) : array();
		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Recursively sanitize a settings array (strings/numbers/bools).
	 *
	 * @param array $settings Raw settings.
	 * @return array
	 */
	public static function sanitize_settings( $settings ) {
		$clean = array();
		foreach ( (array) $settings as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_array( $value ) ) {
				$clean[ $key ] = self::sanitize_settings( $value );
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$clean[ $key ] = $value;
			} else {
				$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $clean;
	}
}
