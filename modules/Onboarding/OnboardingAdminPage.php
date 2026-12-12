<?php
/**
 * Onboarding Wizard admin pages (spec sections 03, 07).
 *
 * Questions, question groups, conditional rules, website-type and
 * WooCommerce field mapping, default answers and wizard settings.
 *
 * @package EcommerceSaasManager\Modules\Onboarding
 */

namespace EcommerceSaasManager\Modules\Onboarding;

use EcommerceSaasManager\Modules\WebsiteTypes\BuilderAdminTrait;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding admin.
 */
class OnboardingAdminPage {

	use BuilderAdminTrait;

	const PAGE_SLUG       = 'saas-onboarding-questions';
	const ADD_PAGE_SLUG   = 'saas-onboarding-question-add';
	const GROUPS_SLUG     = 'saas-onboarding-groups';
	const RULES_SLUG      = 'saas-onboarding-rules';
	const TYPE_MAP_SLUG   = 'saas-onboarding-type-mapping';
	const WOO_MAP_SLUG    = 'saas-onboarding-woo-mapping';
	const DEFAULTS_SLUG   = 'saas-onboarding-defaults';
	const SETTINGS_SLUG   = 'saas-onboarding-settings';

	/**
	 * Onboarding service.
	 *
	 * @var OnboardingService
	 */
	private $service;

	/**
	 * Website type service (scope selects).
	 *
	 * @var WebsiteTypeService
	 */
	private $website_types;

	/**
	 * Constructor.
	 *
	 * @param OnboardingService  $service Onboarding service.
	 * @param WebsiteTypeService $website_types Website type service.
	 */
	public function __construct( OnboardingService $service, WebsiteTypeService $website_types ) {
		$this->service       = $service;
		$this->website_types = $website_types;
	}

	/**
	 * All page slugs.
	 *
	 * @return string[]
	 */
	public static function slugs() {
		return array(
			self::PAGE_SLUG,
			self::ADD_PAGE_SLUG,
			self::GROUPS_SLUG,
			self::RULES_SLUG,
			self::TYPE_MAP_SLUG,
			self::WOO_MAP_SLUG,
			self::DEFAULTS_SLUG,
			self::SETTINGS_SLUG,
		);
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
		if ( ! in_array( $page, self::slugs(), true ) || empty( $_POST['esm_onboarding_action'] ) ) {
			return;
		}
		$this->require_platform_manager();
		$action = sanitize_key( wp_unslash( $_POST['esm_onboarding_action'] ) );
		$id     = isset( $_POST['record_id'] ) ? absint( $_POST['record_id'] ) : 0;
		check_admin_referer( 'esm_onboarding_' . $action . '_' . $id );

		$redirect = self::url( $page );
		if ( 'save_question' === $action ) {
			$input = $this->posted( 'question' );
			if ( isset( $input['validation_json'] ) ) {
				$decoded           = json_decode( (string) $input['validation_json'], true );
				$input['validation'] = is_array( $decoded ) ? $decoded : array();
			}
			$result  = $this->service->save_question( $input, $id );
			$message = __( 'Question saved.', 'ecommerce-saas-manager' );
			$redirect = self::url( self::PAGE_SLUG );
		} elseif ( 'delete_question' === $action ) {
			$result  = $this->service->delete_question( $id );
			$message = __( 'Question deleted.', 'ecommerce-saas-manager' );
		} elseif ( 'add_rule' === $action || 'save_rule' === $action ) {
			$result   = $this->service->save_rule( $this->posted( 'rule' ), 'save_rule' === $action ? $id : 0 );
			$message  = __( 'Conditional rule saved.', 'ecommerce-saas-manager' );
			$redirect = self::url( self::PAGE_SLUG, array( 'tab' => 'conditional' ) );
		} elseif ( 'delete_rule' === $action ) {
			$result   = $this->service->delete_rule( $id );
			$message  = __( 'Conditional rule deleted.', 'ecommerce-saas-manager' );
			$redirect = self::url( self::PAGE_SLUG, array( 'tab' => 'conditional' ) );
		} elseif ( 'save_group' === $action ) {
			$group    = $this->posted( 'group' );
			$result   = $this->service->save_question_group(
				isset( $group['key'] ) ? $group['key'] : '',
				isset( $group['label'] ) ? $group['label'] : '',
				isset( $group['display_order'] ) ? (int) $group['display_order'] : 0
			);
			$message  = __( 'Question group saved.', 'ecommerce-saas-manager' );
			$redirect = self::url( self::PAGE_SLUG );
		} elseif ( 'save_groups' === $action ) {
			$result  = $this->service->save_question_groups( $this->posted( 'groups' ) );
			$message = __( 'Question groups saved.', 'ecommerce-saas-manager' );
		} elseif ( 'save_defaults' === $action ) {
			$raw     = isset( $_POST['default_answers_json'] ) ? wp_unslash( $_POST['default_answers_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded + sanitized in service.
			$decoded = json_decode( (string) $raw, true );
			$result  = is_array( $decoded )
				? $this->service->save_default_answers( $decoded )
				: new \WP_Error( 'esm_defaults_invalid', __( 'Default answers must be a JSON object of field_name => value.', 'ecommerce-saas-manager' ) );
			$message  = __( 'Default answers saved.', 'ecommerce-saas-manager' );
			$redirect = self::url( self::SETTINGS_SLUG );
		} elseif ( 'save_settings' === $action ) {
			$result  = $this->service->save_wizard_settings( $this->posted( 'settings' ) );
			$message = __( 'Wizard settings saved.', 'ecommerce-saas-manager' );
		} else {
			return;
		}

		$this->redirect_with_notice(
			$redirect,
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

		echo '<div class="wrap esm-onboarding" data-esm-noun="questions">';
		$this->render_notice();
		switch ( $page ) {
			case self::GROUPS_SLUG:
				$this->render_groups();
				break;
			case self::RULES_SLUG:
				$this->render_questions( false, 'conditional' );
				break;
			case self::TYPE_MAP_SLUG:
				// Mapping pages moved into Wizard Settings (v1.19.16);
				// AdminMenu redirects the old URL to that section.
				$this->render_settings( 'type-mapping' );
				break;
			case self::WOO_MAP_SLUG:
				$this->render_settings( 'woo-mapping' );
				break;
			case self::DEFAULTS_SLUG:
				// Default Answers moved into Wizard Settings (v1.19.2);
				// the old URL lands on that page's Default Answers section.
				$this->render_settings();
				break;
			case self::SETTINGS_SLUG:
				$this->render_settings();
				break;
			default:
				$this->render_questions( self::ADD_PAGE_SLUG === $page );
				break;
		}
		echo '</div>';
	}

	/**
	 * Questions list + create/edit form.
	 *
	 * Simple table list like Website Types: Question | Type | Group |
	 * Actions, search + group filter + pagination, Add/Edit popup,
	 * Delete confirm modal. Field name, required flag, display order
	 * and status stay editable in the popup (no clutter columns).
	 *
	 * @param bool $add_only Add page (inline form, direct URL only).
	 */
	private function render_questions( $add_only, $tab = '' ) {
		if ( '' === $tab ) {
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$tab = 'conditional' === $tab ? 'conditional' : 'general';
		$questions   = $this->service->repository()->list_questions();
		$edit_id     = isset( $_GET['question_id'] ) ? absint( $_GET['question_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing     = $edit_id ? $this->service->repository()->get_question( $edit_id ) : null;
		$groups      = $this->service->get_question_groups();
		$field_types = OnboardingCatalog::field_types();

		echo '<div class="esm-types-hero">';
		echo '<div><h1>' . esc_html__( 'Onboarding Questions', 'ecommerce-saas-manager' ) . '</h1>';
		echo '</div>';
		if ( ! $add_only ) {
			echo '<div class="esm-hero-actions">';
			echo '<a class="button button-small esm-group-add" href="#esm-group-form" data-esm-group-add title="' . esc_attr__( 'Add / manage question groups', 'ecommerce-saas-manager' ) . '" aria-label="' . esc_attr__( 'Add / manage question groups', 'ecommerce-saas-manager' ) . '">' . esc_html__( '+ Group', 'ecommerce-saas-manager' ) . '</a>';
			if ( 'conditional' === $tab ) {
				echo '<a class="button button-primary button-small esm-types-add" href="#esm-rule-form" data-esm-rule-add title="' . esc_attr__( 'Add Conditional Rule', 'ecommerce-saas-manager' ) . '" aria-label="' . esc_attr__( 'Add Conditional Rule', 'ecommerce-saas-manager' ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'esm_onboarding_save_rule_0' ) ) . '">' . esc_html__( '+ Rule', 'ecommerce-saas-manager' ) . '</a>';
			} else {
				echo '<a class="button button-primary button-small esm-types-add" href="#esm-question-form" data-esm-question-add title="' . esc_attr__( 'Add Question', 'ecommerce-saas-manager' ) . '" aria-label="' . esc_attr__( 'Add Question', 'ecommerce-saas-manager' ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'esm_onboarding_save_question_0' ) ) . '">' . esc_html__( '+ Qn', 'ecommerce-saas-manager' ) . '</a>';
			}
			echo '</div>';
		}
		echo '</div>';

		if ( ! $add_only ) {
			echo '<nav class="esm-onboarding-tabs" aria-label="' . esc_attr__( 'Onboarding questions tabs', 'ecommerce-saas-manager' ) . '">';
			echo '<a class="esm-onboarding-tab' . ( 'general' === $tab ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::PAGE_SLUG ) ) . '"' . ( 'general' === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'General', 'ecommerce-saas-manager' ) . '</a>';
			echo '<a class="esm-onboarding-tab' . ( 'conditional' === $tab ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::PAGE_SLUG, array( 'tab' => 'conditional' ) ) ) . '"' . ( 'conditional' === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Conditional', 'ecommerce-saas-manager' ) . '</a>';
			echo '</nav>';
			if ( 'conditional' === $tab ) {
				$this->render_conditional( $questions );
				$this->render_group_popup( $groups, $questions );
				return;
			}
			echo '<div class="esm-types-toolbar" role="search">';
			echo '<label class="esm-types-search"><span class="screen-reader-text">' . esc_html__( 'Search onboarding questions', 'ecommerce-saas-manager' ) . '</span><input type="search" id="esm-questions-search" placeholder="' . esc_attr__( 'Search question, field, type or group…', 'ecommerce-saas-manager' ) . '" autocomplete="off"></label>';
			echo '<label><span class="screen-reader-text">' . esc_html__( 'Filter by question group', 'ecommerce-saas-manager' ) . '</span><select id="esm-questions-group"><option value="">' . esc_html__( 'All groups', 'ecommerce-saas-manager' ) . '</option>';
			foreach ( $groups as $key => $group ) {
				echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $group['label'] ) . '</option>';
			}
			echo '</select></label>';
			echo '<span class="esm-types-count" id="esm-questions-count" aria-live="polite"></span>';
			echo '</div>';

			if ( empty( $questions ) ) {
				echo '<div class="esm-types-empty"><strong>' . esc_html__( 'No questions yet.', 'ecommerce-saas-manager' ) . '</strong><span>' . esc_html__( 'Add your first question with the + Qn button above.', 'ecommerce-saas-manager' ) . '</span></div>';
			} else {
				echo '<div class="esm-types-table-wrap"><table class="widefat striped esm-types-table esm-questions-table" id="esm-questions-table">';
				echo '<thead><tr>';
				foreach ( array( 'Question', 'Type', 'Group', 'Actions' ) as $heading ) {
					echo '<th scope="col">' . esc_html( $heading ) . '</th>';
				}
				echo '</tr></thead><tbody>';
				foreach ( $questions as $question ) {
					$group_label = isset( $groups[ $question->group_key ] ) ? $groups[ $question->group_key ]['label'] : $question->group_key;
					$type_label  = isset( $field_types[ $question->field_type ] ) ? $field_types[ $question->field_type ] : $question->field_type;
					$search      = strtolower( implode( ' ', array( $question->title, $question->field_name, $question->field_type, $type_label, $question->group_key, $group_label, $question->status ) ) );
					$edit_url    = self::url( self::PAGE_SLUG, array( 'question_id' => (int) $question->id ) );
					$options_text = '';
					foreach ( WebsiteTypeService::decode_list( $question->options_json ) as $option ) {
						$options_text .= ( is_array( $option ) ? $option['value'] . '|' . $option['label'] : $option ) . "\n";
					}
					$edit_data = array(
						'id'                    => (int) $question->id,
						'nonce'                 => wp_create_nonce( 'esm_onboarding_save_question_' . (int) $question->id ),
						'title'                 => (string) $question->title,
						'field_name'            => (string) $question->field_name,
						'field_type'            => (string) $question->field_type,
						'group_key'             => (string) $question->group_key,
						'description'           => (string) $question->description,
						'placeholder'           => (string) $question->placeholder,
						'help_text'             => (string) $question->help_text,
						'default_value'         => (string) $question->default_value,
						'is_required'           => $question->is_required ? 1 : 0,
						'options'               => trim( $options_text ),
						'min_value'             => null === $question->min_value ? '' : (string) $question->min_value,
						'max_value'             => null === $question->max_value ? '' : (string) $question->max_value,
						'validation_json'       => (string) $question->validation_json,
						'website_type_id'       => $question->website_type_id ? (string) (int) $question->website_type_id : '',
						'business_category_id'  => $question->business_category_id ? (string) (int) $question->business_category_id : '',
						'conditional_rules'     => (string) $question->conditional_rules_json,
						'woocommerce_mapping'   => (string) $question->woocommerce_mapping,
						'wordpress_mapping'     => (string) $question->wordpress_mapping,
						'custom_mapping'        => (string) $question->custom_mapping,
						'display_order'         => (int) $question->display_order,
						'status'                => sanitize_key( $question->status ),
					);
					echo '<tr class="esm-type-row esm-question-row' . ( $editing && (int) $editing->id === (int) $question->id ? ' is-editing' : '' ) . '" data-search="' . esc_attr( $search ) . '" data-group="' . esc_attr( $question->group_key ) . '">';
					echo '<td class="esm-type-name esm-question-name"><strong><a href="' . esc_url( $edit_url ) . '" data-esm-question-edit="' . esc_attr( wp_json_encode( $edit_data ) ) . '">' . esc_html( $question->title ) . '</a></strong>';
					if ( $question->is_required ) {
						echo ' <span class="esm-question-required">' . esc_html__( 'Required', 'ecommerce-saas-manager' ) . '</span>';
					}
					echo '</td>';
					echo '<td>' . esc_html( $type_label ) . '</td>';
					echo '<td><span class="esm-group-badge">' . esc_html( $group_label ) . '</span></td>';
					echo '<td><div class="esm-type-actions"><a class="button button-primary button-small" href="' . esc_url( $edit_url ) . '#esm-question-form" data-esm-question-edit="' . esc_attr( wp_json_encode( $edit_data ) ) . '">' . esc_html__( 'Edit', 'ecommerce-saas-manager' ) . '</a>';
					echo $this->delete_form( 'delete_question', (int) $question->id, $question->title ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
					echo '</div></td></tr>';
				}
				echo '</tbody></table></div>';
				echo '<div class="esm-types-empty" id="esm-questions-no-results" hidden><strong>' . esc_html__( 'No matching questions.', 'ecommerce-saas-manager' ) . '</strong><span>' . esc_html__( 'Try a different search or filter.', 'ecommerce-saas-manager' ) . '</span></div>';
				echo '<nav class="esm-types-pagination" id="esm-questions-pagination" aria-label="' . esc_attr__( 'Onboarding questions pages', 'ecommerce-saas-manager' ) . '" hidden></nav>';
				echo '<div class="esm-type-delete-backdrop" id="esm-question-delete-backdrop" hidden>';
				echo '<section class="esm-type-delete-modal" role="alertdialog" aria-modal="true" aria-labelledby="esm-question-delete-title" aria-describedby="esm-question-delete-text">';
				echo '<div class="esm-type-delete-icon" aria-hidden="true">!</div>';
				echo '<h2 id="esm-question-delete-title">' . esc_html__( 'Delete question?', 'ecommerce-saas-manager' ) . '</h2>';
				echo '<p id="esm-question-delete-text"></p>';
				echo '<div class="esm-type-delete-actions"><button type="button" class="button" data-esm-question-delete-cancel>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button><button type="button" class="button esm-type-delete-confirm" data-esm-question-delete-confirm>' . esc_html__( 'Delete', 'ecommerce-saas-manager' ) . '</button></div>';
				echo '</section></div>';
			}
		}

		$type_options     = array( '' => __( 'All website types', 'ecommerce-saas-manager' ) );
		foreach ( $this->website_types->repository()->list_types() as $type ) {
			$type_options[ (int) $type->id ] = $type->name;
		}
		$category_options = array( '' => __( 'All categories', 'ecommerce-saas-manager' ) );
		foreach ( $this->website_types->repository()->list_categories() as $category ) {
			$category_options[ (int) $category->id ] = $category->name;
		}
		$group_options = array();
		foreach ( $groups as $key => $group ) {
			$group_options[ $key ] = $group['label'];
		}
		$options_text = '';
		if ( $editing ) {
			foreach ( WebsiteTypeService::decode_list( $editing->options_json ) as $option ) {
				$options_text .= ( is_array( $option ) ? $option['value'] . '|' . $option['label'] : $option ) . "\n";
			}
		}

		$id = $editing ? (int) $editing->id : 0;
		if ( ! $add_only ) {
			echo '<div class="esm-type-modal-backdrop" id="esm-question-modal-backdrop" hidden>';
		}
		echo '<section class="esm-type-form-card esm-question-form-card' . ( $add_only ? '' : ' esm-type-modal esm-question-modal' ) . '" id="esm-question-form"' . ( $add_only ? '' : ' role="dialog" aria-modal="true" aria-labelledby="esm-question-form-title" hidden' ) . ( $editing && ! $add_only ? ' data-auto-open="1"' : '' ) . '>';
		echo '<div class="esm-type-form-head esm-question-form-head"><span class="esm-question-form-icon" aria-hidden="true">?</span><div class="esm-question-form-heading"><h2 id="esm-question-form-title">' . ( $editing ? esc_html__( 'Edit Question', 'ecommerce-saas-manager' ) : esc_html__( 'Add Question', 'ecommerce-saas-manager' ) ) . '</h2><p>' . esc_html__( 'Wizard question settings — grouped, clean and easy to scan.', 'ecommerce-saas-manager' ) . '</p></div>';
		if ( ! $add_only ) {
			echo '<button type="button" class="esm-type-modal-close" data-esm-question-close aria-label="' . esc_attr__( 'Close', 'ecommerce-saas-manager' ) . '">&times;</button>';
		}
		echo '</div>';
		echo '<form class="esm-question-form" method="post" action="' . esc_url( self::url( self::PAGE_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_question_' . $id );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_question">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		echo '<div class="esm-question-form-body">';
		$this->question_group_open( __( 'Question basics', 'ecommerce-saas-manager' ), __( 'Title, field name, type and group.', 'ecommerce-saas-manager' ) );
		$this->text_row( 'question[title]', __( 'Question title', 'ecommerce-saas-manager' ), $editing ? $editing->title : '', true );
		$this->text_row( 'question[field_name]', __( 'Field name', 'ecommerce-saas-manager' ), $editing ? $editing->field_name : '', false, __( 'Unique within its scope. Leave empty to generate from the title.', 'ecommerce-saas-manager' ) );
		$this->select_row( 'question[field_type]', __( 'Field type', 'ecommerce-saas-manager' ), $field_types, $editing ? $editing->field_type : 'text' );
		$this->select_row( 'question[group_key]', __( 'Question group', 'ecommerce-saas-manager' ), $group_options, $editing ? $editing->group_key : 'business_information' );
		$this->question_group_close();
		$this->question_group_open( __( 'Display & help', 'ecommerce-saas-manager' ), __( 'How the question looks and helps the owner.', 'ecommerce-saas-manager' ) );
		$this->textarea_row( 'question[description]', __( 'Description', 'ecommerce-saas-manager' ), $editing ? $editing->description : '' );
		$this->text_row( 'question[placeholder]', __( 'Placeholder', 'ecommerce-saas-manager' ), $editing ? $editing->placeholder : '' );
		$this->textarea_row( 'question[help_text]', __( 'Help text', 'ecommerce-saas-manager' ), $editing ? $editing->help_text : '' );
		$this->text_row( 'question[default_value]', __( 'Default value', 'ecommerce-saas-manager' ), $editing ? $editing->default_value : '' );
		echo '<tr class="esm-q-required-row"><th scope="row">' . esc_html__( 'Required', 'ecommerce-saas-manager' ) . '</th><td><label class="esm-switch"><input id="esm-question-is-required" name="question[is_required]" type="checkbox" value="1"' . checked( $editing ? (bool) $editing->is_required : false, true, false ) . '><span class="esm-switch-track" aria-hidden="true"><span class="esm-switch-knob"></span></span><span class="esm-switch-label">' . esc_html__( 'Required answer', 'ecommerce-saas-manager' ) . '</span></label><p class="description">' . esc_html__( 'Owner must answer before continuing.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
		$this->question_group_close();
		$this->question_group_open( __( 'Options & validation', 'ecommerce-saas-manager' ), __( 'Choices, limits and validation rules.', 'ecommerce-saas-manager' ) );
		$this->textarea_row( 'question[options]', __( 'Options (one per line, value|label)', 'ecommerce-saas-manager' ), trim( $options_text ), 5 );
		$this->number_row( 'question[min_value]', __( 'Minimum value', 'ecommerce-saas-manager' ), $editing ? $editing->min_value : '', 'any' );
		$this->number_row( 'question[max_value]', __( 'Maximum value', 'ecommerce-saas-manager' ), $editing ? $editing->max_value : '', 'any' );
		$this->textarea_row( 'question[validation_json]', __( 'Validation rules (JSON)', 'ecommerce-saas-manager' ), $editing ? $editing->validation_json : '', 3, __( 'Example: {"max_length":191} or {"format":"url"} or {"pattern":"^[a-z0-9-]+$"}', 'ecommerce-saas-manager' ) );
		$this->question_group_close();
		$this->question_group_open( __( 'Scope & rules', 'ecommerce-saas-manager' ), __( 'Where this question shows, and when.', 'ecommerce-saas-manager' ) );
		$this->select_row( 'question[website_type_id]', __( 'Website type scope', 'ecommerce-saas-manager' ), $type_options, $editing && $editing->website_type_id ? $editing->website_type_id : '' );
		$this->select_row( 'question[business_category_id]', __( 'Business category scope', 'ecommerce-saas-manager' ), $category_options, $editing && $editing->business_category_id ? $editing->business_category_id : '' );
		$this->textarea_row( 'question[conditional_rules]', __( 'Conditional rules (JSON)', 'ecommerce-saas-manager' ), $editing ? $editing->conditional_rules_json : '', 4, __( 'Example: [{"rule_type":"show","source_field":"shipping_methods","operator":"contains","comparison_value":"flat_rate","logic":"and"}]', 'ecommerce-saas-manager' ) );
		$this->question_group_close();
		$this->question_group_open( __( 'Mapping & order', 'ecommerce-saas-manager' ), __( 'Where the answer is saved, plus order and status.', 'ecommerce-saas-manager' ) );
		$this->text_row( 'question[woocommerce_mapping]', __( 'WooCommerce mapping', 'ecommerce-saas-manager' ), $editing ? $editing->woocommerce_mapping : '', false, __( 'WooCommerce option name, e.g. woocommerce_currency.', 'ecommerce-saas-manager' ) );
		$this->text_row( 'question[wordpress_mapping]', __( 'WordPress mapping', 'ecommerce-saas-manager' ), $editing ? $editing->wordpress_mapping : '' );
		$this->text_row( 'question[custom_mapping]', __( 'Custom settings mapping', 'ecommerce-saas-manager' ), $editing ? $editing->custom_mapping : '' );
		$this->number_row( 'question[display_order]', __( 'Display order', 'ecommerce-saas-manager' ), $editing ? $editing->display_order : 0 );
		$this->select_row( 'question[status]', __( 'Status', 'ecommerce-saas-manager' ), array( 'active' => 'Active', 'inactive' => 'Inactive' ), $editing ? $editing->status : 'active' );
		$this->question_group_close();
		echo '</div>';
		echo '<div class="esm-type-form-actions esm-question-form-actions">';
		if ( ! $add_only ) {
			echo '<button type="button" class="button esm-question-cancel" data-esm-question-close>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button>';
		}
		submit_button( $editing ? __( 'Save Question', 'ecommerce-saas-manager' ) : __( 'Add Question', 'ecommerce-saas-manager' ), 'primary esm-question-save', 'submit', false );
		echo '</div>';
		echo '</form></section>';
		if ( ! $add_only ) {
			echo '</div>';
			$this->render_group_popup( $groups, $questions );
		}
	}

	/**
	 * Conditional tab: rules table + add/edit popup.
	 *
	 * Same style as the General question list: Question | Rule |
	 * Condition | Logic | Actions, search + rule filter +
	 * pagination, Add/Edit popup, Delete confirm modal.
	 *
	 * @param array $questions Question rows (popup select).
	 */
	private function render_conditional( $questions ) {
		$rules     = $this->service->repository()->list_rules();
		$options   = array();
		foreach ( $questions as $question ) {
			$options[ (int) $question->id ] = $question->title . ' (' . $question->field_name . ')';
		}
		$operators = array();
		foreach ( OnboardingCatalog::operators() as $operator ) {
			$operators[ $operator ] = $operator;
		}

		echo '<div class="esm-types-toolbar" role="search">';
		echo '<label class="esm-types-search"><span class="screen-reader-text">' . esc_html__( 'Search conditional rules', 'ecommerce-saas-manager' ) . '</span><input type="search" id="esm-rules-search" placeholder="' . esc_attr__( 'Search question, field or value…', 'ecommerce-saas-manager' ) . '" autocomplete="off"></label>';
		echo '<label><span class="screen-reader-text">' . esc_html__( 'Filter by rule type', 'ecommerce-saas-manager' ) . '</span><select id="esm-rules-type"><option value="">' . esc_html__( 'All rules', 'ecommerce-saas-manager' ) . '</option><option value="show">' . esc_html__( 'Show when', 'ecommerce-saas-manager' ) . '</option><option value="hide">' . esc_html__( 'Hide when', 'ecommerce-saas-manager' ) . '</option></select></label>';
		echo '<span class="esm-types-count" id="esm-rules-count" aria-live="polite"></span>';
		echo '</div>';

		if ( empty( $rules ) ) {
			echo '<div class="esm-types-empty"><strong>' . esc_html__( 'No conditional rules yet.', 'ecommerce-saas-manager' ) . '</strong><span>' . esc_html__( 'Add your first rule with the + Rule button above.', 'ecommerce-saas-manager' ) . '</span></div>';
		} else {
			echo '<div class="esm-types-table-wrap"><table class="widefat striped esm-types-table esm-rules-table" id="esm-rules-table">';
			echo '<thead><tr>';
			foreach ( array( 'Question', 'Rule', 'Condition', 'Logic', 'Actions' ) as $heading ) {
				echo '<th scope="col">' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			foreach ( $rules as $rule ) {
				$title     = $rule->question_title ? $rule->question_title : '#' . (int) $rule->question_id;
				$condition = $rule->source_field . ' ' . $rule->operator . ( '' !== (string) $rule->comparison_value ? ' ' . $rule->comparison_value : '' );
				$search    = strtolower( implode( ' ', array( $title, $rule->question_field, $rule->rule_type, $rule->source_field, $rule->operator, $rule->comparison_value, $rule->logic ) ) );
				$edit_data = array(
					'id'               => (int) $rule->id,
					'nonce'            => wp_create_nonce( 'esm_onboarding_save_rule_' . (int) $rule->id ),
					'question_id'      => (string) (int) $rule->question_id,
					'rule_type'        => (string) $rule->rule_type,
					'source_field'     => (string) $rule->source_field,
					'operator'         => (string) $rule->operator,
					'comparison_value' => (string) $rule->comparison_value,
					'logic'            => (string) $rule->logic,
				);
				echo '<tr class="esm-type-row esm-rule-row" data-search="' . esc_attr( $search ) . '" data-rule-type="' . esc_attr( $rule->rule_type ) . '">';
				echo '<td class="esm-type-name esm-question-name"><strong><a href="#esm-rule-form" data-esm-rule-edit="' . esc_attr( wp_json_encode( $edit_data ) ) . '">' . esc_html( $title ) . '</a></strong></td>';
				echo '<td><span class="esm-group-badge">' . esc_html( 'hide' === $rule->rule_type ? __( 'Hide when', 'ecommerce-saas-manager' ) : __( 'Show when', 'ecommerce-saas-manager' ) ) . '</span></td>';
				echo '<td><code>' . esc_html( $condition ) . '</code></td>';
				echo '<td>' . esc_html( strtoupper( $rule->logic ) ) . '</td>';
				echo '<td><div class="esm-type-actions"><a class="button button-primary button-small" href="#esm-rule-form" data-esm-rule-edit="' . esc_attr( wp_json_encode( $edit_data ) ) . '">' . esc_html__( 'Edit', 'ecommerce-saas-manager' ) . '</a>';
				echo $this->delete_form( 'delete_rule', (int) $rule->id, $title, 'data-esm-rule-delete' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
				echo '</div></td></tr>';
			}
			echo '</tbody></table></div>';
			echo '<div class="esm-types-empty" id="esm-rules-no-results" hidden><strong>' . esc_html__( 'No matching rules.', 'ecommerce-saas-manager' ) . '</strong><span>' . esc_html__( 'Try a different search or filter.', 'ecommerce-saas-manager' ) . '</span></div>';
			echo '<nav class="esm-types-pagination" id="esm-rules-pagination" aria-label="' . esc_attr__( 'Conditional rules pages', 'ecommerce-saas-manager' ) . '" hidden></nav>';
			echo '<div class="esm-type-delete-backdrop" id="esm-rule-delete-backdrop" hidden>';
			echo '<section class="esm-type-delete-modal" role="alertdialog" aria-modal="true" aria-labelledby="esm-rule-delete-title" aria-describedby="esm-rule-delete-text">';
			echo '<div class="esm-type-delete-icon" aria-hidden="true">!</div>';
			echo '<h2 id="esm-rule-delete-title">' . esc_html__( 'Delete conditional rule?', 'ecommerce-saas-manager' ) . '</h2>';
			echo '<p id="esm-rule-delete-text"></p>';
			echo '<div class="esm-type-delete-actions"><button type="button" class="button" data-esm-rule-delete-cancel>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button><button type="button" class="button esm-type-delete-confirm" data-esm-rule-delete-confirm>' . esc_html__( 'Delete', 'ecommerce-saas-manager' ) . '</button></div>';
			echo '</section></div>';
		}

		echo '<div class="esm-type-modal-backdrop" id="esm-rule-modal-backdrop" hidden>';
		echo '<section class="esm-type-form-card esm-type-modal esm-rule-modal" id="esm-rule-form" role="dialog" aria-modal="true" aria-labelledby="esm-rule-form-title" hidden>';
		echo '<div class="esm-type-form-head esm-question-form-head"><span class="esm-question-form-icon" aria-hidden="true">&#8646;</span><div class="esm-question-form-heading"><h2 id="esm-rule-form-title">' . esc_html__( 'Add Conditional Rule', 'ecommerce-saas-manager' ) . '</h2><p>' . esc_html__( 'Show or hide a question based on an earlier answer.', 'ecommerce-saas-manager' ) . '</p></div>';
		echo '<button type="button" class="esm-type-modal-close" data-esm-rule-close aria-label="' . esc_attr__( 'Close', 'ecommerce-saas-manager' ) . '">&times;</button></div>';
		echo '<form class="esm-rule-form" method="post" action="' . esc_url( self::url( self::PAGE_SLUG, array( 'tab' => 'conditional' ) ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_rule_0' );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_rule">';
		echo '<input type="hidden" name="record_id" value="0">';
		echo '<div class="esm-group-modal-body"><div class="esm-group-form esm-rule-fields-card"><div class="esm-group-fields esm-rule-fields">';
		echo '<label><span>' . esc_html__( 'Question', 'ecommerce-saas-manager' ) . ' *</span><select name="rule[question_id]" required>';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label><span>' . esc_html__( 'Rule', 'ecommerce-saas-manager' ) . '</span><select name="rule[rule_type]"><option value="show">' . esc_html__( 'Show when', 'ecommerce-saas-manager' ) . '</option><option value="hide">' . esc_html__( 'Hide when', 'ecommerce-saas-manager' ) . '</option></select></label>';
		echo '<label><span>' . esc_html__( 'Source field', 'ecommerce-saas-manager' ) . ' *</span><input type="text" name="rule[source_field]" required placeholder="' . esc_attr__( 'e.g. shipping_methods', 'ecommerce-saas-manager' ) . '"></label>';
		echo '<label><span>' . esc_html__( 'Operator', 'ecommerce-saas-manager' ) . '</span><select name="rule[operator]">';
		foreach ( $operators as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		echo '<label><span>' . esc_html__( 'Comparison value', 'ecommerce-saas-manager' ) . '</span><input type="text" name="rule[comparison_value]"></label>';
		echo '<label><span>' . esc_html__( 'Logic', 'ecommerce-saas-manager' ) . '</span><select name="rule[logic]"><option value="and">AND</option><option value="or">OR</option></select></label>';
		echo '</div></div></div>';
		echo '<div class="esm-type-form-actions esm-question-form-actions">';
		echo '<button type="button" class="button esm-question-cancel" data-esm-rule-close>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button>';
		submit_button( __( 'Add Rule', 'ecommerce-saas-manager' ), 'primary esm-question-save', 'submit', false );
		echo '</div></form></section></div>';
	}

	/**
	 * Question groups popup: group list + add/edit form.
	 *
	 * Opened by the + Group button beside + Qn; replaces the
	 * Question Groups submenu (hidden, direct URL still works).
	 *
	 * @param array $groups Groups key => {label, display_order}.
	 * @param array $questions Question rows (for per-group counts).
	 */
	private function render_group_popup( $groups, $questions ) {
		$counts = array();
		foreach ( $questions as $question ) {
			$counts[ $question->group_key ] = isset( $counts[ $question->group_key ] ) ? $counts[ $question->group_key ] + 1 : 1;
		}
		echo '<div class="esm-type-modal-backdrop" id="esm-group-modal-backdrop" hidden>';
		echo '<section class="esm-type-form-card esm-type-modal esm-group-modal" id="esm-group-form" role="dialog" aria-modal="true" aria-labelledby="esm-group-form-title" hidden>';
		echo '<div class="esm-type-form-head esm-question-form-head"><span class="esm-question-form-icon" aria-hidden="true">&#128450;</span><div class="esm-question-form-heading"><h2 id="esm-group-form-title">' . esc_html__( 'Question Groups', 'ecommerce-saas-manager' ) . '</h2><p>' . esc_html__( 'Groups shown in the question list and group filter. Add a group or edit an existing one.', 'ecommerce-saas-manager' ) . '</p></div>';
		echo '<button type="button" class="esm-type-modal-close" data-esm-group-close aria-label="' . esc_attr__( 'Close', 'ecommerce-saas-manager' ) . '">&times;</button></div>';
		echo '<div class="esm-group-modal-body">';
		echo '<ul class="esm-group-list">';
		foreach ( $groups as $key => $group ) {
			$count = isset( $counts[ $key ] ) ? (int) $counts[ $key ] : 0;
			$data  = array(
				'key'           => (string) $key,
				'label'         => (string) $group['label'],
				'display_order' => (int) $group['display_order'],
			);
			echo '<li class="esm-group-row"><span class="esm-group-badge">' . esc_html( $group['label'] ) . '</span><code>' . esc_html( $key ) . '</code><span class="esm-group-count">' . esc_html( sprintf( /* translators: %d: question count. */ _n( '%d question', '%d questions', $count, 'ecommerce-saas-manager' ), $count ) ) . '</span>';
			echo '<button type="button" class="button button-small" data-esm-group-edit="' . esc_attr( wp_json_encode( $data ) ) . '">' . esc_html__( 'Edit', 'ecommerce-saas-manager' ) . '</button></li>';
		}
		echo '</ul>';
		echo '<form class="esm-group-form" method="post" action="' . esc_url( self::url( self::PAGE_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_group_0' );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_group">';
		echo '<input type="hidden" name="record_id" value="0">';
		echo '<h3 id="esm-group-form-heading">' . esc_html__( 'Add Group', 'ecommerce-saas-manager' ) . '</h3>';
		echo '<div class="esm-group-fields">';
		echo '<label><span>' . esc_html__( 'Group label', 'ecommerce-saas-manager' ) . ' *</span><input type="text" name="group[label]" required placeholder="' . esc_attr__( 'e.g. Shipping', 'ecommerce-saas-manager' ) . '"></label>';
		echo '<label><span>' . esc_html__( 'Group key', 'ecommerce-saas-manager' ) . '</span><input type="text" name="group[key]" placeholder="' . esc_attr__( 'auto from label', 'ecommerce-saas-manager' ) . '"><small>' . esc_html__( 'Used in question data; locked when editing.', 'ecommerce-saas-manager' ) . '</small></label>';
		echo '<label><span>' . esc_html__( 'Order', 'ecommerce-saas-manager' ) . '</span><input type="number" name="group[display_order]" value="200"></label>';
		echo '</div>';
		echo '<div class="esm-type-form-actions esm-question-form-actions esm-group-form-actions">';
		echo '<button type="button" class="button esm-question-cancel" data-esm-group-close>' . esc_html__( 'Cancel', 'ecommerce-saas-manager' ) . '</button>';
		submit_button( __( 'Add Group', 'ecommerce-saas-manager' ), 'primary esm-question-save', 'submit', false );
		echo '</div></form>';
		echo '</div></section></div>';
	}
	/**
	 * Open a grouped fieldset in the question form popup.
	 *
	 * @param string $title Group title.
	 * @param string $description Group description.
	 */
	private function question_group_open( $title, $description ) {
		echo '<fieldset class="esm-question-group"><legend><span class="esm-question-group-title">' . esc_html( $title ) . '</span><span class="esm-question-group-desc">' . esc_html( $description ) . '</span></legend>';
		echo '<table class="form-table"><tbody>';
	}

	/**
	 * Close a grouped fieldset in the question form popup.
	 */
	private function question_group_close() {
		echo '</tbody></table></fieldset>';
	}

	/**
	 * Question groups form.
	 */
	private function render_groups() {
		$groups = $this->service->get_question_groups();
		echo '<h1>' . esc_html__( 'Question Groups', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<form method="post" action="' . esc_url( self::url( self::GROUPS_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_groups_0' );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_groups">';
		echo '<input type="hidden" name="record_id" value="0">';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Group key', 'ecommerce-saas-manager' ) . '</th><th scope="col">' . esc_html__( 'Label', 'ecommerce-saas-manager' ) . '</th><th scope="col">' . esc_html__( 'Order', 'ecommerce-saas-manager' ) . '</th></tr></thead><tbody>';
		foreach ( $groups as $key => $group ) {
			echo '<tr><td><code>' . esc_html( $key ) . '</code></td>';
			echo '<td><input name="groups[' . esc_attr( $key ) . '][label]" type="text" value="' . esc_attr( $group['label'] ) . '" class="regular-text"></td>';
			echo '<td><input name="groups[' . esc_attr( $key ) . '][display_order]" type="number" value="' . esc_attr( $group['display_order'] ) . '"></td></tr>';
		}
		echo '<tr><td><input name="groups[new_group][label]" type="text" placeholder="' . esc_attr__( 'New group label (key: new_group — rename after saving)', 'ecommerce-saas-manager' ) . '" class="regular-text"></td><td></td><td><input name="groups[new_group][display_order]" type="number" value="200"></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save Groups', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Conditional rules list + add form.
	 */
	private function render_rules() {
		$rules     = $this->service->repository()->list_rules();
		$questions = $this->service->repository()->list_questions();
		$options   = array();
		foreach ( $questions as $question ) {
			$options[ (int) $question->id ] = $question->title . ' (' . $question->field_name . ')';
		}
		$operators = array();
		foreach ( OnboardingCatalog::operators() as $operator ) {
			$operators[ $operator ] = $operator;
		}

		echo '<h1>' . esc_html__( 'Conditional Questions', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Question', 'Rule', 'Source Field', 'Operator', 'Value', 'Logic', 'Actions' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rules ) ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No conditional rules yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $rules as $rule ) {
			echo '<tr>';
			printf( '<td><a href="%s">%s</a></td>', esc_url( self::url( self::PAGE_SLUG, array( 'question_id' => (int) $rule->question_id ) ) ), esc_html( $rule->question_title ? $rule->question_title : '#' . (int) $rule->question_id ) );
			echo '<td>' . esc_html( ucfirst( $rule->rule_type ) ) . '</td>';
			echo '<td><code>' . esc_html( $rule->source_field ) . '</code></td>';
			echo '<td>' . esc_html( $rule->operator ) . '</td>';
			echo '<td>' . esc_html( $rule->comparison_value ) . '</td>';
			echo '<td>' . esc_html( strtoupper( $rule->logic ) ) . '</td>';
			echo '<td>' . $this->delete_form( 'delete_rule', (int) $rule->id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
			echo '</tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Add Conditional Rule', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url( self::RULES_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_add_rule_0' );
		echo '<input type="hidden" name="esm_onboarding_action" value="add_rule">';
		echo '<input type="hidden" name="record_id" value="0">';
		echo '<table class="form-table"><tbody>';
		$this->select_row( 'rule[question_id]', __( 'Question', 'ecommerce-saas-manager' ), $options, '' );
		$this->select_row( 'rule[rule_type]', __( 'Rule', 'ecommerce-saas-manager' ), array( 'show' => 'Show when', 'hide' => 'Hide when' ), 'show' );
		$this->text_row( 'rule[source_field]', __( 'Source field', 'ecommerce-saas-manager' ), '', true );
		$this->select_row( 'rule[operator]', __( 'Operator', 'ecommerce-saas-manager' ), $operators, 'equals' );
		$this->text_row( 'rule[comparison_value]', __( 'Comparison value', 'ecommerce-saas-manager' ), '' );
		$this->select_row( 'rule[logic]', __( 'Logic', 'ecommerce-saas-manager' ), array( 'and' => 'AND', 'or' => 'OR' ), 'and' );
		echo '</tbody></table>';
		submit_button( __( 'Add Rule', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Mapping overview (website type scope or WooCommerce mapping).
	 *
	 * @param string $kind type|woocommerce.
	 */
	private function render_mapping( $kind, $embedded = false ) {
		$questions  = $this->service->repository()->list_questions();
		$type_names = array();
		foreach ( $this->website_types->repository()->list_types() as $type ) {
			$type_names[ (int) $type->id ] = $type->name;
		}
		$is_woo = 'woocommerce' === $kind;
		echo $embedded ? '<h2>' . esc_html( $is_woo ? __( 'WooCommerce Field Mapping', 'ecommerce-saas-manager' ) : __( 'Website Type Mapping', 'ecommerce-saas-manager' ) ) . '</h2>' : '<h1>' . esc_html( $is_woo ? __( 'WooCommerce Field Mapping', 'ecommerce-saas-manager' ) : __( 'Website Type Mapping', 'ecommerce-saas-manager' ) ) . '</h1>';
		echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
		foreach ( array( 'Question', 'Field', $is_woo ? 'WooCommerce Option' : 'Website Type Scope', 'WordPress Mapping', 'Custom Mapping' ) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $questions as $question ) {
			echo '<tr>';
			printf( '<td><a href="%s">%s</a></td>', esc_url( self::url( self::PAGE_SLUG, array( 'question_id' => (int) $question->id ) ) ), esc_html( $question->title ) );
			echo '<td><code>' . esc_html( $question->field_name ) . '</code></td>';
			if ( $is_woo ) {
				echo '<td>' . ( $question->woocommerce_mapping ? '<code>' . esc_html( $question->woocommerce_mapping ) . '</code>' : '—' ) . '</td>';
			} else {
				echo '<td>' . esc_html( $question->website_type_id && isset( $type_names[ (int) $question->website_type_id ] ) ? $type_names[ (int) $question->website_type_id ] : __( 'All website types', 'ecommerce-saas-manager' ) ) . '</td>';
			}
			echo '<td>' . esc_html( $question->wordpress_mapping ) . '</td>';
			echo '<td>' . esc_html( $question->custom_mapping ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Default answers form, as a section on the Wizard Settings page.
	 *
	 * Prefills wizard fields (field_name => value) when the wizard
	 * loads questions, so owners see sensible starting values instead
	 * of blank fields. Same action/nonce as the old standalone page.
	 */
	private function render_defaults_section() {
		echo '<h2 id="esm-default-answers">' . esc_html__( 'Default Answers', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Prefill wizard fields: JSON object of field_name => default value, applied when the wizard loads questions. Secrets are refused.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( self::url( self::SETTINGS_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_defaults_0' );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_defaults">';
		echo '<input type="hidden" name="record_id" value="0">';
		echo '<textarea name="default_answers_json" rows="12" class="large-text code">' . esc_textarea( wp_json_encode( $this->service->get_default_answers(), JSON_PRETTY_PRINT ) ) . '</textarea>';
		submit_button( __( 'Save Default Answers', 'ecommerce-saas-manager' ) );
		echo '</form>';
	}

	/**
	 * Wizard settings form.
	 */
	private function render_settings( $section = '' ) {
		if ( '' === $section ) {
			$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		}
		if ( ! in_array( $section, array( 'type-mapping', 'woo-mapping' ), true ) ) {
			$section = '';
		}
		echo '<h1>' . esc_html__( 'Wizard Settings', 'ecommerce-saas-manager' ) . '</h1>';
		// Mapping buttons at the top (v1.19.16): Website Type /
		// WooCommerce Field Mapping live here, not in the menu.
		echo '<nav class="esm-onboarding-tabs" aria-label="' . esc_attr__( 'Wizard settings sections', 'ecommerce-saas-manager' ) . '">';
		echo '<a class="esm-onboarding-tab' . ( '' === $section ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::SETTINGS_SLUG ) ) . '"' . ( '' === $section ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Wizard Settings', 'ecommerce-saas-manager' ) . '</a>';
		echo '<a class="esm-onboarding-tab' . ( 'type-mapping' === $section ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::SETTINGS_SLUG, array( 'section' => 'type-mapping' ) ) ) . '"' . ( 'type-mapping' === $section ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'Website Type Mapping', 'ecommerce-saas-manager' ) . '</a>';
		echo '<a class="esm-onboarding-tab' . ( 'woo-mapping' === $section ? ' is-active' : '' ) . '" href="' . esc_url( self::url( self::SETTINGS_SLUG, array( 'section' => 'woo-mapping' ) ) ) . '"' . ( 'woo-mapping' === $section ? ' aria-current="page"' : '' ) . '>' . esc_html__( 'WooCommerce Field Mapping', 'ecommerce-saas-manager' ) . '</a>';
		echo '</nav>';
		if ( 'type-mapping' === $section ) {
			$this->render_mapping( 'type', true );
			return;
		}
		if ( 'woo-mapping' === $section ) {
			$this->render_mapping( 'woocommerce', true );
			return;
		}
		$settings = $this->service->get_wizard_settings();
		echo '<form method="post" action="' . esc_url( self::url( self::SETTINGS_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_settings_0' );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_settings">';
		echo '<input type="hidden" name="record_id" value="0">';
		echo '<table class="form-table"><tbody>';
		$this->checkbox_row( 'settings[enabled]', __( 'Wizard enabled', 'ecommerce-saas-manager' ), ! empty( $settings['enabled'] ) );
		$this->checkbox_row( 'settings[save_progress]', __( 'Save progress automatically', 'ecommerce-saas-manager' ), ! empty( $settings['save_progress'] ) );
		$this->checkbox_row( 'settings[allow_resume]', __( 'Allow resuming incomplete onboarding', 'ecommerce-saas-manager' ), ! empty( $settings['allow_resume'] ) );
		$this->checkbox_row( 'settings[require_subscription]', __( 'Require verified subscription before generation', 'ecommerce-saas-manager' ), ! empty( $settings['require_subscription'] ) );
		$this->number_row( 'settings[session_expiry_days]', __( 'Session expiry (days, 0 = never)', 'ecommerce-saas-manager' ), isset( $settings['session_expiry_days'] ) ? $settings['session_expiry_days'] : 30 );
		echo '<tr><th scope="row">' . esc_html__( 'Wizard steps', 'ecommerce-saas-manager' ) . '</th><td>';
		$enabled_steps = isset( $settings['steps'] ) && is_array( $settings['steps'] ) ? $settings['steps'] : array();
		foreach ( OnboardingCatalog::wizard_steps() as $step => $label ) {
			printf(
				'<label style="display:block"><input name="settings[steps][]" type="checkbox" value="%s"%s> %s</label>',
				esc_attr( $step ),
				checked( in_array( $step, $enabled_steps, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save Wizard Settings', 'ecommerce-saas-manager' ) );
		echo '</form>';
		$this->render_defaults_section();
	}

	/**
	 * Inline delete form.
	 *
	 * @param string $action Action key.
	 * @param int    $id Record ID.
	 * @param string $modal_name Record name for the in-page delete modal.
	 * @return string HTML.
	 */
	private function delete_form( $action, $id, $modal_name = '', $modal_attr = 'data-esm-question-delete' ) {
		ob_start();
		echo '<form method="post" class="esm-inline-form">';
		wp_nonce_field( 'esm_onboarding_' . $action . '_' . $id );
		echo '<input type="hidden" name="esm_onboarding_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		if ( '' !== $modal_name ) {
			echo '<button type="submit" class="button button-secondary button-small" ' . esc_attr( $modal_attr ) . ' data-name="' . esc_attr( $modal_name ) . '">' . esc_html__( 'Delete', 'ecommerce-saas-manager' ) . '</button>';
		} else {
			submit_button( __( 'Delete', 'ecommerce-saas-manager' ), 'secondary small', 'submit', false );
		}
		echo '</form>';
		return ob_get_clean();
	}
}
