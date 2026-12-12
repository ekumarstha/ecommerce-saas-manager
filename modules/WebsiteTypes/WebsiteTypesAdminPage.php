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

		$active_count = 0;
		$template_categories = array();
		foreach ( $types as $type ) {
			if ( 'active' === $type->status ) {
				$active_count++;
			}
			if ( '' !== trim( (string) $type->default_template_category ) ) {
				$template_categories[ $type->default_template_category ] = $type->default_template_category;
			}
		}
		ksort( $template_categories );

		echo '<div class="esm-types-hero">';
		echo '<div><h1>' . esc_html__( 'Website Types', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<p>' . esc_html__( 'Website types drive onboarding questions, templates, sample content and defaults for generated stores.', 'ecommerce-saas-manager' ) . '</p></div>';
		echo '<div class="esm-types-hero-stats"><span><strong>' . esc_html( number_format_i18n( count( $types ) ) ) . '</strong>' . esc_html__( 'Types', 'ecommerce-saas-manager' ) . '</span><span><strong>' . esc_html( number_format_i18n( $active_count ) ) . '</strong>' . esc_html__( 'Active', 'ecommerce-saas-manager' ) . '</span></div>';
		if ( ! $add_only ) {
			echo '<a class="button button-primary esm-types-add" href="#esm-type-form" data-esm-type-add data-nonce="' . esc_attr( wp_create_nonce( 'esm_builder_save_type_0' ) ) . '">' . esc_html__( '+ Add Website Type', 'ecommerce-saas-manager' ) . '</a>';
		}
		echo '</div>';

		if ( ! $add_only ) {
			echo '<div class="esm-types-toolbar" role="search">';
			echo '<label class="esm-types-search"><span class="screen-reader-text">' . esc_html__( 'Search website types', 'ecommerce-saas-manager' ) . '</span><input type="search" id="esm-types-search" placeholder="' . esc_attr__( 'Search name, slug, template or dataset…', 'ecommerce-saas-manager' ) . '" autocomplete="off"></label>';
			echo '<label><span class="screen-reader-text">' . esc_html__( 'Filter by status', 'ecommerce-saas-manager' ) . '</span><select id="esm-types-status"><option value="">' . esc_html__( 'All statuses', 'ecommerce-saas-manager' ) . '</option><option value="active">' . esc_html__( 'Active', 'ecommerce-saas-manager' ) . '</option><option value="inactive">' . esc_html__( 'Inactive', 'ecommerce-saas-manager' ) . '</option></select></label>';
			echo '<label><span class="screen-reader-text">' . esc_html__( 'Filter by template category', 'ecommerce-saas-manager' ) . '</span><select id="esm-types-category"><option value="">' . esc_html__( 'All template categories', 'ecommerce-saas-manager' ) . '</option>';
			foreach ( $template_categories as $category ) {
				echo '<option value="' . esc_attr( $category ) . '">' . esc_html( $category ) . '</option>';
			}
			echo '</select></label>';
			echo '<span class="esm-types-count" id="esm-types-count" aria-live="polite"></span>';
			echo '</div>';

			if ( empty( $types ) ) {
				echo '<div class="esm-types-empty"><strong>' . esc_html__( 'No website types yet.', 'ecommerce-saas-manager' ) . '</strong><span>' . esc_html__( 'Add your first website type with the Add button above.', 'ecommerce-saas-manager' ) . '</span></div>';
			} else {
				echo '<div class="esm-types-grid" id="esm-types-grid">';
				foreach ( $types as $type ) {
					$status = sanitize_key( $type->status );
					$search = strtolower( implode( ' ', array( $type->name, $type->slug, $type->description, $type->default_template_category, $type->default_sample_dataset, $status ) ) );
					$edit_url = self::url( self::PAGE_SLUG, array( 'type_id' => (int) $type->id ) );
					$edit_data = array(
						'id'                        => (int) $type->id,
						'nonce'                     => wp_create_nonce( 'esm_builder_save_type_' . (int) $type->id ),
						'name'                      => (string) $type->name,
						'slug'                      => (string) $type->slug,
						'description'               => (string) $type->description,
						'icon'                      => (string) $type->icon,
						'preview_image'             => (string) $type->preview_image,
						'product_types'             => implode( ', ', WebsiteTypeService::decode_list( $type->product_types_json ) ),
						'shipping_methods'          => implode( ', ', WebsiteTypeService::decode_list( $type->shipping_methods_json ) ),
						'default_homepage_pattern'  => (string) $type->default_homepage_pattern,
						'default_template_category' => (string) $type->default_template_category,
						'default_sample_dataset'    => (string) $type->default_sample_dataset,
						'required_plugins'          => implode( ', ', WebsiteTypeService::decode_list( $type->required_plugins_json ) ),
						'required_blocks'           => implode( ', ', WebsiteTypeService::decode_list( $type->required_blocks_json ) ),
						'allowed_plan_ids'          => implode( ', ', WebsiteTypeService::decode_list( $type->allowed_plan_ids_json ) ),
						'display_order'             => (int) $type->display_order,
						'status'                    => $status,
					);
					echo '<article class="esm-type-card' . ( $editing && (int) $editing->id === (int) $type->id ? ' is-editing' : '' ) . '" data-search="' . esc_attr( $search ) . '" data-status="' . esc_attr( $status ) . '" data-category="' . esc_attr( $type->default_template_category ) . '">';
					if ( '' !== trim( (string) $type->preview_image ) ) {
						echo '<div class="esm-type-thumb"><img src="' . esc_url( $type->preview_image ) . '" alt="" loading="lazy"></div>';
					} else {
						echo '<div class="esm-type-thumb is-placeholder" aria-hidden="true"><span>' . esc_html( '' !== trim( (string) $type->icon ) ? $type->icon : '🛍️' ) . '</span></div>';
					}
					echo '<div class="esm-type-card-top"><span class="esm-type-icon" aria-hidden="true">' . esc_html( '' !== trim( (string) $type->icon ) ? $type->icon : '🛍️' ) . '</span>';
					echo '<span class="esm-type-status is-' . esc_attr( sanitize_html_class( $status ) ) . '">' . esc_html( ucfirst( $status ) ) . '</span></div>';
					echo '<h2><a href="' . esc_url( $edit_url ) . '" data-esm-type-edit="' . esc_attr( wp_json_encode( $edit_data ) ) . '">' . esc_html( $type->name ) . '</a></h2>';
					echo '<code class="esm-type-slug">' . esc_html( $type->slug ) . '</code>';
					if ( '' !== trim( (string) $type->description ) ) {
						echo '<p class="esm-type-description">' . esc_html( $type->description ) . '</p>';
					}
					echo '<dl class="esm-type-meta">';
					echo '<div><dt>' . esc_html__( 'Template Category', 'ecommerce-saas-manager' ) . '</dt><dd>' . esc_html( '' !== trim( (string) $type->default_template_category ) ? $type->default_template_category : '—' ) . '</dd></div>';
					echo '<div><dt>' . esc_html__( 'Sample Dataset', 'ecommerce-saas-manager' ) . '</dt><dd>' . esc_html( '' !== trim( (string) $type->default_sample_dataset ) ? $type->default_sample_dataset : '—' ) . '</dd></div>';
					echo '<div><dt>' . esc_html__( 'Order', 'ecommerce-saas-manager' ) . '</dt><dd>' . esc_html( number_format_i18n( (int) $type->display_order ) ) . '</dd></div>';
					echo '</dl>';
					echo '<div class="esm-type-actions"><a class="button button-primary" href="' . esc_url( $edit_url ) . '#esm-type-form" data-esm-type-edit="' . esc_attr( wp_json_encode( $edit_data ) ) . '">' . esc_html__( 'Edit', 'ecommerce-saas-manager' ) . '</a>';
					echo $this->delete_form( 'delete_type', (int) $type->id, '', $type->name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
					echo '</div></article>';
				}
				echo '</div>';
				echo '<div class="esm-types-empty" id="esm-types-no-results" hidden><strong>' . esc_html__( 'No matching website types.', 'ecommerce-saas-manager' ) . '</strong><span>' . esc_html__( 'Try a different search or filter.', 'ecommerce-saas-manager' ) . '</span></div>';
				echo '<nav class="esm-types-pagination" id="esm-types-pagination" aria-label="' . esc_attr__( 'Website types pages', 'ecommerce-saas-manager' ) . '" hidden></nav>';
				echo '<div class="esm-type-delete-backdrop" id="esm-type-delete-backdrop" hidden>';
				echo '<section class="esm-type-delete-modal" role="alertdialog" aria-modal="true" aria-labelledby="esm-type-delete-title" aria-describedby="esm-type-delete-text">';
				echo '<div class="esm-type-delete-icon" aria-hidden="true">!</div>';
				echo '<h2 id="esm-type-delete-title">' . esc_html__( 'Delete website type?', 'ecommerce-saas-manager' ) . '</h2>';
				echo '<p id="esm-type-delete-text"></p>';
				echo '<div class="esm-type-delete-actions"><button type="button" class="button" data-esm-type-delete-cancel>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button><button type="button" class="button esm-type-delete-confirm" data-esm-type-delete-confirm>' . esc_html__( 'Delete', 'ecommerce-saas-manager' ) . '</button></div>';
				echo '</section></div>';
			}
		}

		$id = $editing ? (int) $editing->id : 0;
		if ( ! $add_only ) {
			echo '<div class="esm-type-modal-backdrop" id="esm-type-modal-backdrop" hidden>';
		}
		echo '<section class="esm-type-form-card' . ( $add_only ? '' : ' esm-type-modal' ) . '" id="esm-type-form"' . ( $add_only ? '' : ' role="dialog" aria-modal="true" aria-labelledby="esm-type-form-title" hidden' ) . ( $editing && ! $add_only ? ' data-auto-open="1"' : '' ) . '>';
		echo '<div class="esm-type-form-head"><h2 id="esm-type-form-title">' . ( $editing ? esc_html__( 'Edit Website Type', 'ecommerce-saas-manager' ) : esc_html__( 'Add Website Type', 'ecommerce-saas-manager' ) ) . '</h2>';
		if ( ! $add_only ) {
			echo '<button type="button" class="esm-type-modal-close" data-esm-type-close aria-label="' . esc_attr__( 'Close', 'ecommerce-saas-manager' ) . '">&times;</button>';
		}
		echo '</div>';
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
		echo '<div class="esm-type-form-actions">';
		submit_button( $editing ? __( 'Save Website Type', 'ecommerce-saas-manager' ) : __( 'Add Website Type', 'ecommerce-saas-manager' ), 'primary', 'submit', false );
		if ( ! $add_only ) {
			echo '<button type="button" class="button" data-esm-type-close>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button>';
		}
		echo '</div>';
		echo '</form></section>';
		if ( ! $add_only ) {
			echo '</div>';
		}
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
	 * @param string $confirm Native confirm text (empty for modal deletes).
	 * @param string $modal_name Record name for the in-page delete modal.
	 * @return string HTML.
	 */
	private function delete_form( $action, $id, $confirm = '', $modal_name = '' ) {
		ob_start();
		echo '<form method="post" class="esm-inline-form">';
		wp_nonce_field( 'esm_builder_' . $action . '_' . $id );
		echo '<input type="hidden" name="esm_builder_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		if ( '' !== $modal_name ) {
			echo '<button type="submit" class="button button-secondary button-small" data-esm-type-delete data-name="' . esc_attr( $modal_name ) . '">' . esc_html__( 'Delete', 'ecommerce-saas-manager' ) . '</button>';
		} else {
			submit_button( __( 'Delete', 'ecommerce-saas-manager' ), 'secondary small', 'submit', false, '' !== $confirm ? array( 'data-confirm' => $confirm ) : array() );
		}
		echo '</form>';
		return ob_get_clean();
	}
}
