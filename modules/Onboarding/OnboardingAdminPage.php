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
		} elseif ( 'add_rule' === $action ) {
			$result  = $this->service->add_rule( $this->posted( 'rule' ) );
			$message = __( 'Conditional rule added.', 'ecommerce-saas-manager' );
		} elseif ( 'delete_rule' === $action ) {
			$result  = $this->service->delete_rule( $id );
			$message = __( 'Conditional rule deleted.', 'ecommerce-saas-manager' );
		} elseif ( 'save_groups' === $action ) {
			$result  = $this->service->save_question_groups( $this->posted( 'groups' ) );
			$message = __( 'Question groups saved.', 'ecommerce-saas-manager' );
		} elseif ( 'save_defaults' === $action ) {
			$raw     = isset( $_POST['default_answers_json'] ) ? wp_unslash( $_POST['default_answers_json'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded + sanitized in service.
			$decoded = json_decode( (string) $raw, true );
			$result  = is_array( $decoded )
				? $this->service->save_default_answers( $decoded )
				: new \WP_Error( 'esm_defaults_invalid', __( 'Default answers must be a JSON object of field_name => value.', 'ecommerce-saas-manager' ) );
			$message = __( 'Default answers saved.', 'ecommerce-saas-manager' );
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

		echo '<div class="wrap esm-onboarding">';
		$this->render_notice();
		switch ( $page ) {
			case self::GROUPS_SLUG:
				$this->render_groups();
				break;
			case self::RULES_SLUG:
				$this->render_rules();
				break;
			case self::TYPE_MAP_SLUG:
				$this->render_mapping( 'type' );
				break;
			case self::WOO_MAP_SLUG:
				$this->render_mapping( 'woocommerce' );
				break;
			case self::DEFAULTS_SLUG:
				$this->render_defaults();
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
	 * @param bool $add_only Add page.
	 */
	private function render_questions( $add_only ) {
		$questions = $this->service->repository()->list_questions();
		$edit_id   = isset( $_GET['question_id'] ) ? absint( $_GET['question_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing   = $edit_id ? $this->service->repository()->get_question( $edit_id ) : null;
		$groups    = $this->service->get_question_groups();

		echo '<h1>' . esc_html__( 'Onboarding Questions', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'Dynamic wizard questions. Scope a question to a website type/category, add conditional show/hide rules, and map answers to WooCommerce/WordPress settings. Payment secrets are never collected.', 'ecommerce-saas-manager' ) . '</p>';

		if ( ! $add_only ) {
			echo '<table class="wp-list-table widefat fixed striped"><thead><tr>';
			foreach ( array( 'Title', 'Field', 'Type', 'Group', 'Required', 'Order', 'Status', 'Actions' ) as $heading ) {
				echo '<th scope="col">' . esc_html( $heading ) . '</th>';
			}
			echo '</tr></thead><tbody>';
			if ( empty( $questions ) ) {
				echo '<tr><td colspan="8">' . esc_html__( 'No questions yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
			}
			foreach ( $questions as $question ) {
				echo '<tr>';
				printf( '<td><strong><a href="%s">%s</a></strong></td>', esc_url( self::url( self::PAGE_SLUG, array( 'question_id' => (int) $question->id ) ) ), esc_html( $question->title ) );
				echo '<td><code>' . esc_html( $question->field_name ) . '</code></td>';
				echo '<td>' . esc_html( $question->field_type ) . '</td>';
				echo '<td>' . esc_html( isset( $groups[ $question->group_key ] ) ? $groups[ $question->group_key ]['label'] : $question->group_key ) . '</td>';
				echo '<td>' . ( $question->is_required ? esc_html__( 'Yes', 'ecommerce-saas-manager' ) : esc_html__( 'No', 'ecommerce-saas-manager' ) ) . '</td>';
				echo '<td>' . esc_html( number_format_i18n( (int) $question->display_order ) ) . '</td>';
				echo '<td>' . esc_html( ucfirst( $question->status ) ) . '</td>';
				echo '<td>' . $this->delete_form( 'delete_question', (int) $question->id ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
				echo '</tr>';
			}
			echo '</tbody></table>';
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
		echo '<h2>' . ( $editing ? esc_html__( 'Edit Question', 'ecommerce-saas-manager' ) : esc_html__( 'Add Question', 'ecommerce-saas-manager' ) ) . '</h2>';
		echo '<form method="post" action="' . esc_url( self::url( self::PAGE_SLUG ) ) . '">';
		wp_nonce_field( 'esm_onboarding_save_question_' . $id );
		echo '<input type="hidden" name="esm_onboarding_action" value="save_question">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		echo '<table class="form-table"><tbody>';
		$this->text_row( 'question[title]', __( 'Question title', 'ecommerce-saas-manager' ), $editing ? $editing->title : '', true );
		$this->text_row( 'question[field_name]', __( 'Field name', 'ecommerce-saas-manager' ), $editing ? $editing->field_name : '', false, __( 'Unique within its scope. Leave empty to generate from the title.', 'ecommerce-saas-manager' ) );
		$this->select_row( 'question[field_type]', __( 'Field type', 'ecommerce-saas-manager' ), OnboardingCatalog::field_types(), $editing ? $editing->field_type : 'text' );
		$this->select_row( 'question[group_key]', __( 'Question group', 'ecommerce-saas-manager' ), $group_options, $editing ? $editing->group_key : 'business_information' );
		$this->textarea_row( 'question[description]', __( 'Description', 'ecommerce-saas-manager' ), $editing ? $editing->description : '' );
		$this->text_row( 'question[placeholder]', __( 'Placeholder', 'ecommerce-saas-manager' ), $editing ? $editing->placeholder : '' );
		$this->textarea_row( 'question[help_text]', __( 'Help text', 'ecommerce-saas-manager' ), $editing ? $editing->help_text : '' );
		$this->text_row( 'question[default_value]', __( 'Default value', 'ecommerce-saas-manager' ), $editing ? $editing->default_value : '' );
		$this->checkbox_row( 'question[is_required]', __( 'Required', 'ecommerce-saas-manager' ), $editing ? (bool) $editing->is_required : false );
		$this->textarea_row( 'question[options]', __( 'Options (one per line, value|label)', 'ecommerce-saas-manager' ), trim( $options_text ), 5 );
		$this->number_row( 'question[min_value]', __( 'Minimum value', 'ecommerce-saas-manager' ), $editing ? $editing->min_value : '', 'any' );
		$this->number_row( 'question[max_value]', __( 'Maximum value', 'ecommerce-saas-manager' ), $editing ? $editing->max_value : '', 'any' );
		$this->textarea_row( 'question[validation_json]', __( 'Validation rules (JSON)', 'ecommerce-saas-manager' ), $editing ? $editing->validation_json : '', 3, __( 'Example: {"max_length":191} or {"format":"url"} or {"pattern":"^[a-z0-9-]+$"}', 'ecommerce-saas-manager' ) );
		$this->select_row( 'question[website_type_id]', __( 'Website type scope', 'ecommerce-saas-manager' ), $type_options, $editing && $editing->website_type_id ? $editing->website_type_id : '' );
		$this->select_row( 'question[business_category_id]', __( 'Business category scope', 'ecommerce-saas-manager' ), $category_options, $editing && $editing->business_category_id ? $editing->business_category_id : '' );
		$this->textarea_row( 'question[conditional_rules]', __( 'Conditional rules (JSON)', 'ecommerce-saas-manager' ), $editing ? $editing->conditional_rules_json : '', 4, __( 'Example: [{"rule_type":"show","source_field":"shipping_methods","operator":"contains","comparison_value":"flat_rate","logic":"and"}]', 'ecommerce-saas-manager' ) );
		$this->text_row( 'question[woocommerce_mapping]', __( 'WooCommerce mapping', 'ecommerce-saas-manager' ), $editing ? $editing->woocommerce_mapping : '', false, __( 'WooCommerce option name, e.g. woocommerce_currency.', 'ecommerce-saas-manager' ) );
		$this->text_row( 'question[wordpress_mapping]', __( 'WordPress mapping', 'ecommerce-saas-manager' ), $editing ? $editing->wordpress_mapping : '' );
		$this->text_row( 'question[custom_mapping]', __( 'Custom settings mapping', 'ecommerce-saas-manager' ), $editing ? $editing->custom_mapping : '' );
		$this->number_row( 'question[display_order]', __( 'Display order', 'ecommerce-saas-manager' ), $editing ? $editing->display_order : 0 );
		$this->select_row( 'question[status]', __( 'Status', 'ecommerce-saas-manager' ), array( 'active' => 'Active', 'inactive' => 'Inactive' ), $editing ? $editing->status : 'active' );
		echo '</tbody></table>';
		submit_button( $editing ? __( 'Save Question', 'ecommerce-saas-manager' ) : __( 'Add Question', 'ecommerce-saas-manager' ) );
		echo '</form>';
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
		echo '<p class="description">' . esc_html__( 'Show/hide rules evaluated against earlier answers, e.g. show the flat-rate cost only when shipping_methods contains flat_rate.', 'ecommerce-saas-manager' ) . '</p>';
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
	private function render_mapping( $kind ) {
		$questions  = $this->service->repository()->list_questions();
		$type_names = array();
		foreach ( $this->website_types->repository()->list_types() as $type ) {
			$type_names[ (int) $type->id ] = $type->name;
		}
		$is_woo = 'woocommerce' === $kind;
		echo '<h1>' . esc_html( $is_woo ? __( 'WooCommerce Field Mapping', 'ecommerce-saas-manager' ) : __( 'Website Type Mapping', 'ecommerce-saas-manager' ) ) . '</h1>';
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
	 * Default answers form.
	 */
	private function render_defaults() {
		echo '<h1>' . esc_html__( 'Default Answers', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'JSON object of field_name => default value, applied when the wizard loads questions. Secrets are refused.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( self::url( self::DEFAULTS_SLUG ) ) . '">';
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
	private function render_settings() {
		$settings = $this->service->get_wizard_settings();
		echo '<h1>' . esc_html__( 'Wizard Settings', 'ecommerce-saas-manager' ) . '</h1>';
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
		wp_nonce_field( 'esm_onboarding_' . $action . '_' . $id );
		echo '<input type="hidden" name="esm_onboarding_action" value="' . esc_attr( $action ) . '">';
		echo '<input type="hidden" name="record_id" value="' . esc_attr( $id ) . '">';
		submit_button( __( 'Delete', 'ecommerce-saas-manager' ), 'secondary small', 'submit', false );
		echo '</form>';
		return ob_get_clean();
	}
}
