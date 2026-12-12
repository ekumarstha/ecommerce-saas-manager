<?php
/**
 * Website Types admin pages (spec sections 03, 05, 06).
 *
 * @package EcommerceSaasManager\Modules\WebsiteTypes
 */

namespace EcommerceSaasManager\Modules\WebsiteTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Website types / categories / subcategories admin.
 */
class WebsiteTypesAdminPage {

	use BuilderAdminTrait;

	const PAGE_SLUG          = 'saas-website-types';
	const ADD_PAGE_SLUG      = 'saas-website-type-add';
	const CATEGORIES_SLUG    = 'saas-business-categories';
	const SUBCATEGORIES_SLUG = 'saas-business-subcategories';

	/**
	 * Service.
	 *
	 * @var WebsiteTypeService
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param WebsiteTypeService $service Service.
	 */
	public function __construct( WebsiteTypeService $service ) {
		$this->service = $service;
	}

	/**
	 * Admin URL.
	 *
	 * @param string $slug Page slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $slug = self::PAGE_SLUG, $args = array() ) {
		return add_query_arg(
			array_merge( array( 'page' => $slug ), $args ),
			network_admin_url( 'admin.php' )
		);
	}

	/**
	 * Handle POST actions on admin_init.
	 */
	public function handle_actions() {
		$page = isset( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( $_REQUEST['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( ! in_array( $page, array( self::PAGE_SLUG, self::ADD_PAGE_SLUG, self::CATEGORIES_SLUG, self::SUBCATEGORIES_SLUG ), true ) ) {
			return;
		}
		if ( empty( $_POST['esm_builder_action'] ) ) {
			return;
		}
		$this->require_platform_manager();
		$action = sanitize_key( wp_unslash( $_POST['esm_builder_action'] ) );
		$id     = isset( $_POST['record_id'] ) ? absint( $_POST['record_id'] ) : 0;

		$map = array(
			'save_type'         => array( 'type', self::PAGE_SLUG ),
			'delete_type'       => array( null, self::PAGE_SLUG ),
			'save_category'     => array( 'category', self::CATEGORIES_SLUG ),
			'delete_category'   => array( null, self::CATEGORIES_SLUG ),
			'save_subcategory'  => array( 'subcategory', self::SUBCATEGORIES_SLUG ),
			'delete_subcategory' => array( null, self::SUBCATEGORIES_SLUG ),
		);
		if ( ! isset( $map[ $action ] ) ) {
			return;
		}
		check_admin_referer( 'esm_builder_' . $action . '_' . $id );

		if ( 'save_type' === $action ) {
			$result = $this->service->save_type( $this->posted( 'type' ), $id );
			$message = __( 'Website type saved.', 'ecommerce-saas-manager' );
		} elseif ( 'delete_type' === $action ) {
			$result = $this->service->delete_type( $id );
			$message = __( 'Website type deleted.', 'ecommerce-saas-manager' );
		} elseif ( 'save_category' === $action ) {
			$input = $this->posted( 'category' );
			if ( ! empty( $input['settings_json'] ) ) {
				$decoded = json_decode( (string) $input['settings_json'], true );
				$input['settings'] = is_array( $decoded ) ? $decoded : array();
			}
			$result = $this->service->save_category( $input, $id );
			$message = __( 'Business category saved.', 'ecommerce-saas-manager' );
		} elseif ( 'delete_category' === $action ) {
			$result = $this->service->delete_category( $id );
			$message = __( 'Business category deleted.', 'ecommerce-saas-manager' );
		} elseif ( 'save_subcategory' === $action ) {
			$result = $this->service->save_subcategory( $this->posted( 'subcategory' ), $id );
			$message = __( 'Subcategory saved.', 'ecommerce-saas-manager' );
		} else {
			$result = $this->service->delete_subcategory( $id );
			$message = __( 'Subcategory deleted.', 'ecommerce-saas-manager' );
		}

		$this->redirect_with_notice(
			self::url( $map[ $action ][1] ),
			is_wp_error( $result ) || false === $result,
			is_wp_error( $result ) ? $result->get_error_message() : $message
		);
	}

	/**
	 * Posted input array (validated in the service).
	 *
	 * @param string $key POST key.
	 * @return array
	 */
	private function posted( $key ) {
		return isset( $_POST[ $key ] ) && is_array( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated in service.
	}

	/**
	 * Render the current page.
	 */
	public function render() {
		$this->require_platform_manager();
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::PAGE_SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.

		echo '<div class="wrap esm-website-types">';
		$this->render_notice();
		if ( self::CATEGORIES_SLUG === $page ) {
			$this->render_categories();
		} elseif ( self::SUBCATEGORIES_SLUG === $page ) {
			$this->render_subcategories();
		} else {
			$this->render_types( self::ADD_PAGE_SLUG === $page );
		}
		echo '</div>';
	}

	/**
	 * Website types list + form.
	 *
	 * @param bool $add_only Add page (form first).
	 */
	private function render_types( $add_only ) {
		$types   = $this->service->repository()->list_types();
		$edit_id = isset( $_GET['type_id'] ) ? absint( $_GET['type_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing = $edit_id ? $this->service->repository()->get_type( $edit_id ) : null;

		echo '<h1>' . esc_html__( 'Website Types', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Website types drive onboarding questions, templates, sample content and defaults for generated stores.', 'ecommerce-saas-manager' ) . '</p>';

		if ( ! $add_only ) {
			echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
			foreach ( array( 'Name', 'Slug', 'Template Category', 'Sample Dataset', 'Order', 'Status', 'Actions' ) as $heading ) {
				echo '<th scope="col">' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			if ( empty( $types ) ) {
				echo '<tr><td colspan="7">' . esc_html__( 'No website types yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
			}
			foreach ( $types as $type ) {
				echo '<tr>';
				printf( '<td><strong><a href="%s">%s %s</a></strong></td>', esc_url( self::url( self::PAGE_SLUG, array( 'type_id' => (int) $type->id ) ) ), esc_html( $type->icon ), esc_html( $type->name ) );
				echo '<td><code>' . esc_html( $type->slug ) . '</code></td>';
				echo '<td>' . esc_html( $type->default_template_category ) . '</td>';
				echo '<td>' . esc_html( $type->default_sample_dataset ) . '</td>';
				echo '<td>' . esc_html( number_format_i18n( (int) $type->display_order ) ) . '</td>';
				echo '<td>' . esc_html( ucfirst( $type->status ) ) . '</td>';
				echo '<td>' . $this->delete_form( 'delete_type', (int) $type->id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
				echo '</tr>';
			}
			echo '</tbody></table>';
		}

		$id = $editing ? (int) $editing->id : 0;
		echo '<h2>' . ( $editing ? esc_html__( 'Edit Website Type', 'ecommerce-saas-manager' ) : esc_html__( 'Add Website Type', 'ecommerce-saas-manager' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url( self::PAGE_SLUG ) ) . '">';
		wp_nonce_field( 'esm_builder_save_type_' . $id );
		echo '<input type="hidden" name="esm_builder_action" value="save_type">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->text_row( 'type[name]', __( 'Name', 'ecommerce-saas-manager' ), $editing ? $editing->name : '', true );
		$this->text_row( 'type[slug]', __( 'Slug', 'ecommerce-saas-manager' ), $editing ? $editing->slug : '' );
		$this->textarea_row( 'type[description]', __( 'Description', 'ecommerce-saas-manager' ), $editing ? $editing->description : '' );
		$this->text_row( 'type[icon]', __( 'Icon', 'ecommerce-saas-manager' ), $editing ? $editing->icon : '' );
		$this->text_row( 'type[preview_image]', __( 'Preview image URL', 'ecommerce-saas-manager' ), $editing ? $editing->preview_image : '' );
		$this->text_row( 'type[product_types]', __( 'Supported product types (comma separated)', 'ecommerce-saas-manager' ), $editing ? implode( ', ', WebsiteTypeService::decode_list( $editing->product_types_json ) ) : '' );
		$this->text_row( 'type[shipping_methods]', __( 'Supported shipping methods (comma separated)', 'ecommerce-saas-manager' ), $editing ? implode( ', ', WebsiteTypeService::decode_list( $editing->shipping_methods_json ) ) : '' );
		$this->text_row( 'type[default_homepage_pattern]', __( 'Default homepage pattern', 'ecommerce-saas-manager' ), $editing ? $editing->default_homepage_pattern : '' );
		$this->text_row( 'type[default_template_category]', __( 'Default template category', 'ecommerce-saas-manager' ), $editing ? $editing->default_template_category : '' );
		$this->text_row( 'type[default_sample_dataset]', __( 'Default sample dataset', 'ecommerce-saas-manager' ), $editing ? $editing->default_sample_dataset : '' );
		$this->text_row( 'type[required_plugins]', __( 'Required plugins (comma separated)', 'ecommerce-saas-manager' ), $editing ? implode( ', ', WebsiteTypeService::decode_list( $editing->required_plugins_json ) ) : '' );
		$this->text_row( 'type[required_blocks]', __( 'Required blocks (comma separated)', 'ecommerce-saas-manager' ), $editing ? implode( ', ', WebsiteTypeService::decode_list( $editing->required_blocks_json ) ) : '' );
		$this->text_row( 'type[allowed_plan_ids]', __( 'Allowed plan IDs (comma separated, empty = all)', 'ecommerce-saas-manager' ), $editing ? implode( ', ', WebsiteTypeService::decode_list( $editing->allowed_plan_ids_json ) ) : '' );
		$this->number_row( 'type[display_order]', __( 'Display order', 'ecommerce-saas-manager' ), $editing ? $editing->display_order : 0 );
		$this->select_row( 'type[status]', __( 'Status', 'ecommerce-saas-manager' ), array( 'active' => 'Active', 'inactive' => 'Inactive' ), $editing ? $editing->status : 'active' );
		echo '</tbody></table>';
		submit_button( $editing ? __( 'Save Website Type', 'ecommerce-saas-manager' ) : __( 'Add Website Type', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Business categories list + form.
	 */
	private function render_categories() {
		$types      = $this->service->repository()->list_types();
		$type_names = array();
		foreach ( $types as $type ) {
			$type_names[ (int) $type->id ] = $type->name;
		}
		$categories = $this->service->repository()->list_categories();
		$edit_id    = isset( $_GET['category_id'] ) ? absint( $_GET['category_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing    = $edit_id ? $this->service->repository()->get_category( $edit_id ) : null;

		echo '<h1>' . esc_html__( 'Business Categories', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Name', 'Website Type', 'Slug', 'Order', 'Status', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $categories ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No business categories yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $categories as $category ) {
			echo '<tr>';
			printf( '<td><strong><a href="%s">%s</a></strong></td>', esc_url( self::url( self::CATEGORIES_SLUG, array( 'category_id' => (int) $category->id ) ) ), esc_html( $category->name ) );
			echo '<td>' . esc_html( isset( $type_names[ (int) $category->website_type_id ] ) ? $type_names[ (int) $category->website_type_id ] : '#' . (int) $category->website_type_id ) . '</td>';
			echo '<td><code>' . esc_html( $category->slug ) . '</code></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $category->display_order ) ) . '</td>';
			echo '<td>' . esc_html( ucfirst( $category->status ) ) . '</td>';
			echo '<td>' . $this->delete_form( 'delete_category', (int) $category->id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '</tr>';
		}
		echo '</tbody></table>';

		$id = $editing ? (int) $editing->id : 0;
		echo '<h2>' . ( $editing ? esc_html__( 'Edit Business Category', 'ecommerce-saas-manager' ) : esc_html__( 'Add Business Category', 'ecommerce-saas-manager' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url( self::CATEGORIES_SLUG ) ) . '">';
		wp_nonce_field( 'esm_builder_save_category_' . $id );
		echo '<input type="hidden" name="esm_builder_action" value="save_category">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->select_row( 'category[website_type_id]', __( 'Website type', 'ecommerce-saas-manager' ), $type_names, $editing ? $editing->website_type_id : '' );
		$this->text_row( 'category[name]', __( 'Name', 'ecommerce-saas-manager' ), $editing ? $editing->name : '', true );
		$this->text_row( 'category[slug]', __( 'Slug', 'ecommerce-saas-manager' ), $editing ? $editing->slug : '' );
		$this->textarea_row( 'category[description]', __( 'Description', 'ecommerce-saas-manager' ), $editing ? $editing->description : '' );
		$this->text_row( 'category[icon]', __( 'Icon', 'ecommerce-saas-manager' ), $editing ? $editing->icon : '' );
		$this->textarea_row(
			'category[settings_json]',
			__( 'Determination defaults (JSON)', 'ecommerce-saas-manager' ),
			$editing ? $editing->settings_json : '',
			6,
			__( 'Template category, sample dataset, homepage sections, navigation, colors, product card style, recommended plugins/payments/shipping. Leave empty for defaults.', 'ecommerce-saas-manager' )
		);
		$this->number_row( 'category[display_order]', __( 'Display order', 'ecommerce-saas-manager' ), $editing ? $editing->display_order : 0 );
		$this->select_row( 'category[status]', __( 'Status', 'ecommerce-saas-manager' ), array( 'active' => 'Active', 'inactive' => 'Inactive' ), $editing ? $editing->status : 'active' );
		echo '</tbody></table>';
		submit_button( $editing ? __( 'Save Category', 'ecommerce-saas-manager' ) : __( 'Add Category', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Subcategories list + form.
	 */
	private function render_subcategories() {
		$categories     = $this->service->repository()->list_categories();
		$category_names = array();
		foreach ( $categories as $category ) {
			$category_names[ (int) $category->id ] = $category->name;
		}
		$subcategories = $this->service->repository()->list_subcategories();
		$edit_id       = isset( $_GET['subcategory_id'] ) ? absint( $_GET['subcategory_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing       = $edit_id ? $this->service->repository()->get_subcategory( $edit_id ) : null;

		echo '<h1>' . esc_html__( 'Business Subcategories', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Name', 'Category', 'Slug', 'Order', 'Status', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $subcategories ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No subcategories yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $subcategories as $subcategory ) {
			echo '<tr>';
			printf( '<td><strong><a href="%s">%s</a></strong></td>', esc_url( self::url( self::SUBCATEGORIES_SLUG, array( 'subcategory_id' => (int) $subcategory->id ) ) ), esc_html( $subcategory->name ) );
			echo '<td>' . esc_html( isset( $category_names[ (int) $subcategory->business_category_id ] ) ? $category_names[ (int) $subcategory->business_category_id ] : '#' . (int) $subcategory->business_category_id ) . '</td>';
			echo '<td><code>' . esc_html( $subcategory->slug ) . '</code></td>';
			echo '<td>' . esc_html( number_format_i18n( (int) $subcategory->display_order ) ) . '</td>';
			echo '<td>' . esc_html( ucfirst( $subcategory->status ) ) . '</td>';
			echo '<td>' . $this->delete_form( 'delete_subcategory', (int) $subcategory->id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '</tr>';
		}
		echo '</tbody></table>';

		$id = $editing ? (int) $editing->id : 0;
		echo '<h2>' . ( $editing ? esc_html__( 'Edit Subcategory', 'ecommerce-saas-manager' ) : esc_html__( 'Add Subcategory', 'ecommerce-saas-manager' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url( self::SUBCATEGORIES_SLUG ) ) . '">';
		wp_nonce_field( 'esm_builder_save_subcategory_' . $id );
		echo '<input type="hidden" name="esm_builder_action" value="save_subcategory">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->select_row( 'subcategory[business_category_id]', __( 'Business category', 'ecommerce-saas-manager' ), $category_names, $editing ? $editing->business_category_id : '' );
		$this->text_row( 'subcategory[name]', __( 'Name', 'ecommerce-saas-manager' ), $editing ? $editing->name : '', true );
		$this->text_row( 'subcategory[slug]', __( 'Slug', 'ecommerce-saas-manager' ), $editing ? $editing->slug : '' );
		$this->textarea_row( 'subcategory[description]', __( 'Description', 'ecommerce-saas-manager' ), $editing ? $editing->description : '' );
		$this->text_row( 'subcategory[icon]', __( 'Icon', 'ecommerce-saas-manager' ), $editing ? $editing->icon : '' );
		$this->number_row( 'subcategory[display_order]', __( 'Display order', 'ecommerce-saas-manager' ), $editing ? $editing->display_order : 0 );
		$this->select_row( 'subcategory[status]', __( 'Status', 'ecommerce-saas-manager' ), array( 'active' => 'Active', 'inactive' => 'Inactive' ), $editing ? $editing->status : 'active' );
		echo '</tbody></table>';
		submit_button( $editing ? __( 'Save Subcategory', 'ecommerce-saas-manager' ) : __( 'Add Subcategory', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Inline delete form.
	 *
	 * @param string $action Action key.
	 * @param int    $id Record ID.
	 * @return string HTML.
	 */
	private function delete_form( $action, $id ) {
		ob_start();
		echo '<form method="post" class="esm-inline-form">';
		wp_nonce_field( 'esm_builder_' . $action . '_' . $id );
		echo '<input type="hidden" name="esm_builder_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		submit_button( __( 'Delete', 'ecommerce-saas-manager' ), 'secondary small', 'submit', false );
		echo '</form>';
		return ob_get_clean();
	}
}
