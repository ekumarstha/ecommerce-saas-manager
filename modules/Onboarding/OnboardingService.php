<?php
/**
 * Onboarding question engine service (spec sections 04, 07, 08).
 *
 * Question CRUD, conditional show/hide evaluation, answer validation
 * and owner-scoped onboarding sessions with saved progress. Payment
 * secrets are never accepted or stored as answers.
 *
 * @package EcommerceSaasManager\Modules\Onboarding
 */

namespace EcommerceSaasManager\Modules\Onboarding;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeRepository;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypeService;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding service.
 */
class OnboardingService {

	const SEEDED_OPTION          = 'ecommerce_saas_manager_onboarding_seeded';
	const SETTINGS_OPTION        = 'ecommerce_saas_manager_onboarding_settings';
	const GROUPS_OPTION          = 'ecommerce_saas_manager_onboarding_groups';
	const DEFAULT_ANSWERS_OPTION = 'ecommerce_saas_manager_onboarding_default_answers';

	/**
	 * Repository.
	 *
	 * @var OnboardingRepository
	 */
	private $repository;

	/**
	 * Website type repository (scope resolution).
	 *
	 * @var WebsiteTypeRepository
	 */
	private $website_types;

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
	 * @param OnboardingRepository  $repository Repository.
	 * @param WebsiteTypeRepository $website_types Website type repository.
	 * @param Capabilities          $capabilities Capabilities service.
	 * @param Logger|null           $logger Logger service.
	 */
	public function __construct( OnboardingRepository $repository, WebsiteTypeRepository $website_types, Capabilities $capabilities, $logger = null ) {
		$this->repository    = $repository;
		$this->website_types = $website_types;
		$this->capabilities  = $capabilities;
		$this->logger        = $logger;
	}

	/**
	 * Repository accessor.
	 *
	 * @return OnboardingRepository
	 */
	public function repository() {
		return $this->repository;
	}

	/**
	 * Whether the current user may manage onboarding configuration.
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
			__( 'Sorry, you are not allowed to manage onboarding.', 'ecommerce-saas-manager' ),
			array( 'status' => 403 )
		);
	}

	// -----------------------------------------------------------------
	// Question CRUD.
	// -----------------------------------------------------------------

	/**
	 * Create or update a question (with its conditional rules).
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing ID (0 = create).
	 * @return int|\WP_Error
	 */
	public function save_question( $input, $id = 0 ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$validated = $this->validate_question( is_array( $input ) ? $input : array(), absint( $id ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		$data  = $validated['data'];
		$rules = $validated['rules'];

		if ( absint( $id ) > 0 ) {
			if ( ! $this->repository->get_question( $id ) ) {
				return new \WP_Error( 'esm_question_not_found', __( 'Question not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			if ( ! $this->repository->update_question( $id, $data ) ) {
				return new \WP_Error( 'esm_question_save_failed', __( 'The question could not be saved.', 'ecommerce-saas-manager' ) );
			}
			$question_id = absint( $id );
		} else {
			$question_id = $this->repository->insert_question( $data );
			if ( ! $question_id ) {
				return new \WP_Error( 'esm_question_save_failed', __( 'The question could not be created.', 'ecommerce-saas-manager' ) );
			}
		}
		$this->repository->replace_rules( $question_id, $rules );
		return $question_id;
	}

	/**
	 * Delete a question.
	 *
	 * @param int $id Question ID.
	 * @return bool|\WP_Error
	 */
	public function delete_question( $id ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		return $this->repository->delete_question( $id );
	}

	/**
	 * Add one conditional rule (admin Conditional Questions page).
	 *
	 * @param array $input Raw input.
	 * @return int|\WP_Error
	 */
	public function add_rule( $input ) {
		return $this->save_rule( $input, 0 );
	}

	/**
	 * Add or edit one conditional rule.
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing rule ID (0 = add).
	 * @return int|\WP_Error
	 */
	public function save_rule( $input, $id = 0 ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$input       = is_array( $input ) ? $input : array();
		$question_id = isset( $input['question_id'] ) ? absint( $input['question_id'] ) : 0;
		if ( ! $question_id || ! $this->repository->get_question( $question_id ) ) {
			return new \WP_Error( 'esm_rule_question_required', __( 'Choose a valid question.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$rules = self::normalize_rules( array( $input ) );
		if ( empty( $rules ) ) {
			return new \WP_Error( 'esm_rule_invalid', __( 'The rule needs a source field.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$rule = $rules[0];
		$data = array(
			'question_id'      => $question_id,
			'rule_type'        => $rule['rule_type'],
			'source_field'     => $rule['source_field'],
			'operator'         => $rule['operator'],
			'comparison_value' => $rule['comparison_value'],
			'logic'            => $rule['logic'],
			'status'           => 'active',
		);
		$id = absint( $id );
		if ( $id ) {
			if ( ! $this->repository->get_rule( $id ) ) {
				return new \WP_Error( 'esm_rule_not_found', __( 'Conditional rule not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
			}
			return $this->repository->update_rule( $id, $data )
				? $id
				: new \WP_Error( 'esm_rule_save_failed', __( 'The rule could not be saved.', 'ecommerce-saas-manager' ) );
		}
		$data['display_order'] = 0;
		$new_id = $this->repository->insert_rule( $data );
		return $new_id ? $new_id : new \WP_Error( 'esm_rule_save_failed', __( 'The rule could not be saved.', 'ecommerce-saas-manager' ) );
	}

	/**
	 * Delete one conditional rule.
	 *
	 * @param int $id Rule ID.
	 * @return bool|\WP_Error
	 */
	public function delete_rule( $id ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		return $this->repository->delete_rule( $id );
	}

	/**
	 * Validate question input into column data + normalized rules.
	 *
	 * @param array $input Raw input.
	 * @param int   $id Existing ID.
	 * @return array|\WP_Error {data, rules}
	 */
	private function validate_question( $input, $id ) {
		$title = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		if ( '' === $title ) {
			return new \WP_Error( 'esm_question_title_required', __( 'Question title is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$field_name = isset( $input['field_name'] ) && '' !== trim( (string) $input['field_name'] )
			? sanitize_key( $input['field_name'] )
			: sanitize_key( str_replace( '-', '_', sanitize_title( $title ) ) );
		if ( '' === $field_name ) {
			return new \WP_Error( 'esm_question_field_required', __( 'Question field name is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$field_type = isset( $input['field_type'] ) ? sanitize_key( $input['field_type'] ) : 'text';
		if ( ! isset( OnboardingCatalog::field_types()[ $field_type ] ) ) {
			return new \WP_Error( 'esm_question_type_invalid', __( 'Unknown question field type.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$type_id        = isset( $input['website_type_id'] ) ? absint( $input['website_type_id'] ) : 0;
		$category_id    = isset( $input['business_category_id'] ) ? absint( $input['business_category_id'] ) : 0;
		$subcategory_id = isset( $input['business_subcategory_id'] ) ? absint( $input['business_subcategory_id'] ) : 0;
		$scope_key      = self::scope_key( $type_id, $category_id, $subcategory_id, $field_name );
		$existing       = $this->repository->get_question_by_scope_key( $scope_key );
		if ( $existing && (int) $existing->id !== $id ) {
			return new \WP_Error( 'esm_question_field_taken', __( 'A question with that field name already exists for this scope.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}

		$rules  = self::normalize_rules( isset( $input['conditional_rules'] ) ? $input['conditional_rules'] : array() );
		$status = isset( $input['status'] ) ? sanitize_key( $input['status'] ) : 'active';

		return array(
			'rules' => $rules,
			'data'  => array(
				'group_key'               => isset( $input['group_key'] ) ? sanitize_key( $input['group_key'] ) : 'business_information',
				'title'                   => $title,
				'description'             => isset( $input['description'] ) ? sanitize_textarea_field( $input['description'] ) : '',
				'field_name'              => $field_name,
				'field_type'              => $field_type,
				'placeholder'             => isset( $input['placeholder'] ) ? sanitize_text_field( $input['placeholder'] ) : '',
				'help_text'               => isset( $input['help_text'] ) ? sanitize_textarea_field( $input['help_text'] ) : '',
				'default_value'           => isset( $input['default_value'] ) && is_scalar( $input['default_value'] ) ? (string) $input['default_value'] : '',
				'is_required'             => ! empty( $input['is_required'] ) ? 1 : 0,
				'options_json'            => wp_json_encode( self::normalize_options( isset( $input['options'] ) ? $input['options'] : array() ) ),
				'min_value'               => isset( $input['min_value'] ) && '' !== $input['min_value'] && is_numeric( $input['min_value'] ) ? (float) $input['min_value'] : null,
				'max_value'               => isset( $input['max_value'] ) && '' !== $input['max_value'] && is_numeric( $input['max_value'] ) ? (float) $input['max_value'] : null,
				'validation_json'         => wp_json_encode( isset( $input['validation'] ) && is_array( $input['validation'] ) ? WebsiteTypeService::sanitize_settings( $input['validation'] ) : array() ),
				'website_type_id'         => $type_id > 0 ? $type_id : null,
				'business_category_id'    => $category_id > 0 ? $category_id : null,
				'business_subcategory_id' => $subcategory_id > 0 ? $subcategory_id : null,
				'conditional_rules_json'  => wp_json_encode( $rules ),
				'woocommerce_mapping'     => isset( $input['woocommerce_mapping'] ) ? sanitize_text_field( $input['woocommerce_mapping'] ) : '',
				'wordpress_mapping'       => isset( $input['wordpress_mapping'] ) ? sanitize_text_field( $input['wordpress_mapping'] ) : '',
				'custom_mapping'          => isset( $input['custom_mapping'] ) ? sanitize_text_field( $input['custom_mapping'] ) : '',
				'scope_key'               => $scope_key,
				'display_order'           => isset( $input['display_order'] ) ? (int) $input['display_order'] : 0,
				'status'                  => in_array( $status, array( 'active', 'inactive' ), true ) ? $status : 'active',
			),
		);
	}

	/**
	 * Unique scope key for a question.
	 *
	 * @param int    $type_id Website type ID.
	 * @param int    $category_id Category ID.
	 * @param int    $subcategory_id Subcategory ID.
	 * @param string $field_name Field name.
	 * @return string
	 */
	public static function scope_key( $type_id, $category_id, $subcategory_id, $field_name ) {
		return absint( $type_id ) . ':' . absint( $category_id ) . ':' . absint( $subcategory_id ) . ':' . sanitize_key( $field_name );
	}

	/**
	 * Normalize options to a list of {value, label}.
	 *
	 * Accepts assoc value=>label, a plain list, or "value|label" lines.
	 *
	 * @param mixed $options Raw options.
	 * @return array[]
	 */
	public static function normalize_options( $options ) {
		if ( is_string( $options ) ) {
			$lines   = preg_split( '/\r\n|\r|\n/', $options );
			$options = array();
			foreach ( $lines as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				if ( false !== strpos( $line, '|' ) ) {
					list( $value, $label ) = array_map( 'trim', explode( '|', $line, 2 ) );
					$options[ $value ] = $label;
				} else {
					$options[ $line ] = $line;
				}
			}
		}
		$clean = array();
		foreach ( (array) $options as $key => $value ) {
			if ( is_array( $value ) && isset( $value['value'] ) ) {
				$clean[] = array(
					'value' => sanitize_text_field( $value['value'] ),
					'label' => sanitize_text_field( isset( $value['label'] ) ? $value['label'] : $value['value'] ),
				);
			} elseif ( is_int( $key ) ) {
				$clean[] = array(
					'value' => sanitize_text_field( $value ),
					'label' => sanitize_text_field( $value ),
				);
			} else {
				$clean[] = array(
					'value' => sanitize_text_field( $key ),
					'label' => sanitize_text_field( $value ),
				);
			}
		}
		return $clean;
	}

	/**
	 * Normalize conditional rules.
	 *
	 * @param mixed $rules Raw rules (array or JSON string).
	 * @return array[]
	 */
	public static function normalize_rules( $rules ) {
		if ( is_string( $rules ) && '' !== trim( $rules ) ) {
			$decoded = json_decode( $rules, true );
			$rules   = is_array( $decoded ) ? $decoded : array();
		}
		$clean = array();
		foreach ( (array) $rules as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['source_field'] ) ) {
				continue;
			}
			$operator = isset( $rule['operator'] ) ? sanitize_key( $rule['operator'] ) : 'equals';
			$clean[]  = array(
				'rule_type'        => isset( $rule['rule_type'] ) && 'hide' === sanitize_key( $rule['rule_type'] ) ? 'hide' : 'show',
				'source_field'     => sanitize_key( $rule['source_field'] ),
				'operator'         => in_array( $operator, OnboardingCatalog::operators(), true ) ? $operator : 'equals',
				'comparison_value' => isset( $rule['comparison_value'] ) && is_scalar( $rule['comparison_value'] ) ? (string) $rule['comparison_value'] : '',
				'logic'            => isset( $rule['logic'] ) && 'or' === sanitize_key( $rule['logic'] ) ? 'or' : 'and',
			);
		}
		return $clean;
	}

	// -----------------------------------------------------------------
	// Conditional evaluation + question delivery.
	// -----------------------------------------------------------------

	/**
	 * Whether one rule matches the answers.
	 *
	 * @param array $rule Normalized rule.
	 * @param array $answers Answers by field name.
	 * @return bool
	 */
	public static function rule_matches( $rule, $answers ) {
		$source   = $rule['source_field'];
		$actual   = isset( $answers[ $source ] ) ? $answers[ $source ] : null;
		$expected = isset( $rule['comparison_value'] ) ? (string) $rule['comparison_value'] : '';

		switch ( $rule['operator'] ) {
			case 'is_empty':
				return null === $actual || '' === $actual || array() === $actual;
			case 'is_not_empty':
				return null !== $actual && '' !== $actual && array() !== $actual;
			case 'contains':
				return is_array( $actual )
					? in_array( $expected, array_map( 'strval', $actual ), true )
					: false !== strpos( (string) $actual, $expected );
			case 'not_contains':
				return ! self::rule_matches( array_merge( $rule, array( 'operator' => 'contains' ) ), $answers );
			case 'in':
				$values = array_map( 'trim', explode( ',', $expected ) );
				return in_array( (string) $actual, $values, true );
			case 'not_in':
				return ! self::rule_matches( array_merge( $rule, array( 'operator' => 'in' ) ), $answers );
			case 'greater_than':
				return is_numeric( $actual ) && (float) $actual > (float) $expected;
			case 'less_than':
				return is_numeric( $actual ) && (float) $actual < (float) $expected;
			case 'not_equals':
				return (string) $actual !== $expected;
			case 'equals':
			default:
				// Toggle answers arrive as 1/'1'/true.
				if ( is_bool( $actual ) ) {
					$actual = $actual ? '1' : '0';
				}
				return (string) $actual === $expected;
		}
	}

	/**
	 * Whether a question is visible for the answers.
	 *
	 * Show rules: visible only when they match (all, or any when a
	 * rule uses OR logic). Hide rules: hidden when they match.
	 *
	 * @param array[] $rules Normalized rules.
	 * @param array   $answers Answers by field name.
	 * @return bool
	 */
	public static function is_visible( $rules, $answers ) {
		$show = array();
		$hide = array();
		foreach ( (array) $rules as $rule ) {
			if ( 'hide' === $rule['rule_type'] ) {
				$hide[] = $rule;
			} else {
				$show[] = $rule;
			}
		}
		if ( ! empty( $show ) && ! self::rules_match( $show, $answers ) ) {
			return false;
		}
		if ( ! empty( $hide ) && self::rules_match( $hide, $answers ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Combine rule results (OR when any rule asks for it, else AND).
	 *
	 * @param array[] $rules Rules.
	 * @param array   $answers Answers.
	 * @return bool
	 */
	private static function rules_match( $rules, $answers ) {
		$use_or = false;
		foreach ( $rules as $rule ) {
			if ( 'or' === $rule['logic'] ) {
				$use_or = true;
				break;
			}
		}
		foreach ( $rules as $rule ) {
			$matches = self::rule_matches( $rule, $answers );
			if ( $use_or && $matches ) {
				return true;
			}
			if ( ! $use_or && ! $matches ) {
				return false;
			}
		}
		return ! $use_or;
	}

	/**
	 * Visible questions for a scope + answers, REST-formatted.
	 *
	 * @param array $filters website_type_id, business_category_id,
	 *                       business_subcategory_id, group_key.
	 * @param array $answers Current answers (conditional evaluation).
	 * @return array[]
	 */
	public function questions_for( $filters, $answers = array() ) {
		$filters['active_only'] = true;
		$questions              = $this->repository->list_questions( $filters );
		$rules_by_question      = $this->repository->rules_for_questions(
			array_map(
				function ( $question ) {
					return (int) $question->id;
				},
				$questions
			)
		);
		$default_answers        = $this->get_default_answers();

		$visible = array();
		foreach ( $questions as $question ) {
			$rules = isset( $rules_by_question[ (int) $question->id ] )
				? array_map( array( $this, 'rule_row_to_array' ), $rules_by_question[ (int) $question->id ] )
				: self::normalize_rules( $question->conditional_rules_json );
			if ( ! self::is_visible( $rules, $answers ) ) {
				continue;
			}
			$formatted = $this->format_question_for_rest( $question, $rules );
			if ( isset( $default_answers[ $question->field_name ] ) ) {
				$formatted['default_value'] = $default_answers[ $question->field_name ];
			}
			$visible[] = $formatted;
		}
		return $visible;
	}

	/**
	 * Rule DB row to normalized array.
	 *
	 * @param object $row Rule row.
	 * @return array
	 */
	private function rule_row_to_array( $row ) {
		return array(
			'rule_type'        => $row->rule_type,
			'source_field'     => $row->source_field,
			'operator'         => $row->operator,
			'comparison_value' => null === $row->comparison_value ? '' : (string) $row->comparison_value,
			'logic'            => $row->logic,
		);
	}

	/**
	 * Public REST representation of a question.
	 *
	 * @param object  $question Question row.
	 * @param array[] $rules Normalized rules.
	 * @return array
	 */
	public function format_question_for_rest( $question, $rules = array() ) {
		return array(
			'id'                      => (int) $question->id,
			'group_key'               => $question->group_key,
			'title'                   => $question->title,
			'description'             => $question->description,
			'field_name'              => $question->field_name,
			'field_type'              => $question->field_type,
			'placeholder'             => $question->placeholder,
			'help_text'               => $question->help_text,
			'default_value'           => $question->default_value,
			'is_required'             => (bool) $question->is_required,
			'options'                 => WebsiteTypeService::decode_list( $question->options_json ),
			'min_value'               => null === $question->min_value ? null : (float) $question->min_value,
			'max_value'               => null === $question->max_value ? null : (float) $question->max_value,
			'validation'              => WebsiteTypeService::decode_assoc( $question->validation_json ),
			'website_type_id'         => null === $question->website_type_id ? null : (int) $question->website_type_id,
			'business_category_id'    => null === $question->business_category_id ? null : (int) $question->business_category_id,
			'business_subcategory_id' => null === $question->business_subcategory_id ? null : (int) $question->business_subcategory_id,
			'conditional_rules'       => array_values( $rules ),
			'woocommerce_mapping'     => $question->woocommerce_mapping,
			'wordpress_mapping'       => $question->wordpress_mapping,
			'custom_mapping'          => $question->custom_mapping,
			'display_order'           => (int) $question->display_order,
			'status'                  => $question->status,
		);
	}

	// -----------------------------------------------------------------
	// Answer validation.
	// -----------------------------------------------------------------

	/**
	 * Whether an answer key looks like a secret that must never be
	 * stored in onboarding answers (spec section 07).
	 *
	 * @param string $field_name Field name.
	 * @return bool
	 */
	public static function is_secret_field( $field_name ) {
		$field = strtolower( (string) $field_name );
		foreach ( array( 'secret', 'api_key', 'apikey', 'private_key', 'access_token', 'refresh_token', 'card_number', 'cvv', 'cvc', 'password' ) as $needle ) {
			if ( false !== strpos( $field, $needle ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Validate answers against the visible questions for a scope.
	 *
	 * @param array $filters Scope filters (see questions_for()).
	 * @param array $answers Answers by field name.
	 * @param bool  $require_all Enforce required visible questions.
	 * @return array {valid: bool, errors: field=>message, answers: cleaned}
	 */
	public function validate_answers( $filters, $answers, $require_all = false ) {
		$answers   = is_array( $answers ) ? $answers : array();
		$questions = $this->questions_for( $filters, $answers );
		$errors    = array();
		$clean     = array();
		$known     = array();

		foreach ( $questions as $question ) {
			$field          = $question['field_name'];
			$known[ $field ] = true;
			$present        = array_key_exists( $field, $answers );
			$value          = $present ? $answers[ $field ] : null;

			if ( self::is_secret_field( $field ) || 'password' === $question['field_type'] ) {
				if ( $present && '' !== $value && null !== $value ) {
					$errors[ $field ] = __( 'Secrets and passwords are never stored in onboarding answers.', 'ecommerce-saas-manager' );
				}
				continue;
			}

			$empty = ! $present || null === $value || '' === $value || array() === $value;
			if ( $empty ) {
				if ( $require_all && $question['is_required'] ) {
					$errors[ $field ] = sprintf(
						/* translators: %s: question title. */
						__( '%s is required.', 'ecommerce-saas-manager' ),
						$question['title']
					);
				}
				continue;
			}

			$result = $this->validate_value( $question, $value );
			if ( is_wp_error( $result ) ) {
				$errors[ $field ] = $result->get_error_message();
			} else {
				$clean[ $field ] = $result;
			}
		}

		// Reject secret-looking keys even when no question defines them.
		foreach ( $answers as $field => $value ) {
			if ( ! isset( $known[ $field ] ) && self::is_secret_field( $field ) ) {
				$errors[ $field ] = __( 'Secrets and passwords are never stored in onboarding answers.', 'ecommerce-saas-manager' );
			}
		}

		return array(
			'valid'   => empty( $errors ),
			'errors'  => $errors,
			'answers' => $clean,
		);
	}

	/**
	 * Validate + normalize one answer value.
	 *
	 * @param array $question Formatted question.
	 * @param mixed $value Raw value.
	 * @return mixed|\WP_Error Cleaned value or error.
	 */
	private function validate_value( $question, $value ) {
		$type       = $question['field_type'];
		$validation = isset( $question['validation'] ) && is_array( $question['validation'] ) ? $question['validation'] : array();
		$fail       = function ( $message ) {
			return new \WP_Error( 'esm_answer_invalid', $message, array( 'status' => 400 ) );
		};

		switch ( $type ) {
			case 'toggle':
			case 'checkbox':
				return filter_var( $value, FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';
			case 'number':
			case 'currency':
				if ( ! is_numeric( $value ) ) {
					return $fail( __( 'Enter a number.', 'ecommerce-saas-manager' ) );
				}
				$number = (float) $value;
				if ( null !== $question['min_value'] && $number < $question['min_value'] ) {
					return $fail( sprintf( /* translators: %s: minimum. */ __( 'Value must be at least %s.', 'ecommerce-saas-manager' ), $question['min_value'] ) );
				}
				if ( null !== $question['max_value'] && $number > $question['max_value'] ) {
					return $fail( sprintf( /* translators: %s: maximum. */ __( 'Value must be at most %s.', 'ecommerce-saas-manager' ), $question['max_value'] ) );
				}
				return $number;
			case 'email':
				$email = sanitize_email( (string) $value );
				return is_email( $email ) ? $email : $fail( __( 'Enter a valid email address.', 'ecommerce-saas-manager' ) );
			case 'color':
				$color = sanitize_hex_color( (string) $value );
				return $color ? $color : $fail( __( 'Enter a valid hex color.', 'ecommerce-saas-manager' ) );
			case 'select':
			case 'radio':
			case 'country':
			case 'state':
			case 'template_selector':
				$value   = sanitize_text_field( (string) $value );
				$allowed = array();
				foreach ( $question['options'] as $option ) {
					$allowed[] = is_array( $option ) ? (string) $option['value'] : (string) $option;
				}
				if ( ! empty( $allowed ) && ! in_array( $value, $allowed, true ) ) {
					return $fail( __( 'Choose one of the available options.', 'ecommerce-saas-manager' ) );
				}
				return $value;
			case 'multi_select':
			case 'payment_method_selector':
				$values  = WebsiteTypeService::string_list( is_array( $value ) ? $value : array( $value ) );
				$allowed = array();
				foreach ( $question['options'] as $option ) {
					$allowed[] = is_array( $option ) ? (string) $option['value'] : (string) $option;
				}
				if ( ! empty( $allowed ) ) {
					foreach ( $values as $item ) {
						if ( ! in_array( $item, $allowed, true ) ) {
							return $fail( __( 'Choose only from the available options.', 'ecommerce-saas-manager' ) );
						}
					}
				}
				return $values;
			case 'date':
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $value )
					? (string) $value
					: $fail( __( 'Enter a date as YYYY-MM-DD.', 'ecommerce-saas-manager' ) );
			case 'time':
				return preg_match( '/^\d{2}:\d{2}(:\d{2})?$/', (string) $value )
					? (string) $value
					: $fail( __( 'Enter a time as HH:MM.', 'ecommerce-saas-manager' ) );
			case 'business_hours':
			case 'shipping_zone_repeater':
			case 'tax_rate_repeater':
			case 'address':
				return is_array( $value )
					? WebsiteTypeService::sanitize_settings( $value )
					: sanitize_textarea_field( (string) $value );
			case 'textarea':
				$value = sanitize_textarea_field( (string) $value );
				break;
			default:
				$value = sanitize_text_field( (string) $value );
				break;
		}

		if ( isset( $validation['format'] ) && 'url' === $validation['format'] && '' !== $value ) {
			$url = esc_url_raw( $value );
			if ( '' === $url ) {
				return $fail( __( 'Enter a valid URL.', 'ecommerce-saas-manager' ) );
			}
			$value = $url;
		}
		if ( isset( $validation['max_length'] ) && strlen( (string) $value ) > (int) $validation['max_length'] ) {
			return $fail( __( 'Value is too long.', 'ecommerce-saas-manager' ) );
		}
		if ( isset( $validation['pattern'] ) && '' !== $value ) {
			$pattern = '/' . str_replace( '/', '\/', (string) $validation['pattern'] ) . '/';
			if ( 1 !== preg_match( $pattern, (string) $value ) ) {
				return $fail( __( 'Value format is invalid.', 'ecommerce-saas-manager' ) );
			}
		}
		return $value;
	}

	// -----------------------------------------------------------------
	// Sessions (save progress / resume / complete).
	// -----------------------------------------------------------------

	/**
	 * Whether the current user may access a session.
	 *
	 * @param object $session Session row.
	 * @return bool
	 */
	public function current_user_can_access_session( $session ) {
		return $session && ( (int) $session->owner_id === get_current_user_id() || $this->current_user_can_manage() );
	}

	/**
	 * Create an onboarding session for an owner.
	 *
	 * @param int   $owner_id Owner user ID.
	 * @param array $input website_type_id/slug, business_category_id,
	 *                     business_subcategory_id, plan_id,
	 *                     template_slug, answers, current_step.
	 * @return array|\WP_Error Formatted session.
	 */
	public function create_session( $owner_id, $input ) {
		$owner_id = absint( $owner_id );
		if ( $owner_id <= 0 ) {
			return new \WP_Error( 'esm_session_owner_required', __( 'An owner account is required.', 'ecommerce-saas-manager' ), array( 'status' => 400 ) );
		}
		$input    = is_array( $input ) ? $input : array();
		$settings = $this->get_wizard_settings();
		$expiry   = isset( $settings['session_expiry_days'] ) ? (int) $settings['session_expiry_days'] : 30;

		$session_id = $this->repository->insert_session(
			array(
				'session_uuid'            => wp_generate_uuid4(),
				'owner_id'                => $owner_id,
				'website_type_id'         => $this->resolve_type_id( $input ),
				'business_category_id'    => isset( $input['business_category_id'] ) ? absint( $input['business_category_id'] ) : null,
				'business_subcategory_id' => isset( $input['business_subcategory_id'] ) ? absint( $input['business_subcategory_id'] ) : null,
				'plan_id'                 => isset( $input['plan_id'] ) ? absint( $input['plan_id'] ) : null,
				'template_slug'           => isset( $input['template_slug'] ) ? sanitize_title( $input['template_slug'] ) : null,
				'current_step'            => isset( $input['current_step'] ) ? sanitize_key( $input['current_step'] ) : 'website_type',
				'status'                  => 'in_progress',
				'progress_percent'        => 0,
				'started_at'              => gmdate( 'Y-m-d H:i:s' ),
				'last_saved_at'           => gmdate( 'Y-m-d H:i:s' ),
				'expires_at'              => $expiry > 0 ? gmdate( 'Y-m-d H:i:s', time() + $expiry * DAY_IN_SECONDS ) : null,
			)
		);
		if ( ! $session_id ) {
			return new \WP_Error( 'esm_session_create_failed', __( 'The onboarding session could not be created.', 'ecommerce-saas-manager' ) );
		}

		if ( ! empty( $input['answers'] ) && is_array( $input['answers'] ) ) {
			$result = $this->save_session_answers( $session_id, $input['answers'], false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		return $this->format_session( $this->repository->get_session( $session_id ) );
	}

	/**
	 * Update a session (progress, scope, answers). Owner-scoped.
	 *
	 * @param int   $session_id Session ID.
	 * @param array $input Partial session input + answers.
	 * @return array|\WP_Error Formatted session.
	 */
	public function update_session( $session_id, $input ) {
		$session = $this->repository->get_session( $session_id );
		if ( ! $session || ! $this->current_user_can_access_session( $session ) ) {
			return new \WP_Error( 'esm_session_not_found', __( 'Onboarding session not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( 'completed' === $session->status ) {
			return new \WP_Error( 'esm_session_completed', __( 'This onboarding session is already completed.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		$input = is_array( $input ) ? $input : array();
		$data  = array( 'last_saved_at' => gmdate( 'Y-m-d H:i:s' ) );

		if ( isset( $input['website_type_id'] ) || isset( $input['website_type_slug'] ) || isset( $input['website_type'] ) ) {
			$data['website_type_id'] = $this->resolve_type_id( $input );
		}
		foreach ( array( 'business_category_id', 'business_subcategory_id', 'plan_id' ) as $column ) {
			if ( isset( $input[ $column ] ) ) {
				$data[ $column ] = absint( $input[ $column ] ) > 0 ? absint( $input[ $column ] ) : null;
			}
		}
		if ( isset( $input['template_slug'] ) ) {
			$data['template_slug'] = sanitize_title( $input['template_slug'] );
		}
		if ( isset( $input['current_step'] ) ) {
			$step = sanitize_key( $input['current_step'] );
			if ( isset( OnboardingCatalog::wizard_steps()[ $step ] ) ) {
				$data['current_step'] = $step;
			}
		}
		$this->repository->update_session( $session_id, $data );

		if ( isset( $input['answers'] ) && is_array( $input['answers'] ) ) {
			$result = $this->save_session_answers( $session_id, $input['answers'], false );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		$this->refresh_progress( $session_id );
		return $this->format_session( $this->repository->get_session( $session_id ) );
	}

	/**
	 * Complete a session: required visible answers must validate.
	 *
	 * @param int   $session_id Session ID.
	 * @param array $input Optional final answers/scope updates.
	 * @return array|\WP_Error Formatted session.
	 */
	public function complete_session( $session_id, $input = array() ) {
		$session = $this->repository->get_session( $session_id );
		if ( ! $session || ! $this->current_user_can_access_session( $session ) ) {
			return new \WP_Error( 'esm_session_not_found', __( 'Onboarding session not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		if ( ! empty( $input ) ) {
			$updated = $this->update_session( $session_id, $input );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
			$session = $this->repository->get_session( $session_id );
		}

		$answers    = $this->session_answers_with_context( $session );
		$validation = $this->validate_answers( $this->session_filters( $session ), $answers, true );
		if ( ! $validation['valid'] ) {
			$error = new \WP_Error(
				'esm_onboarding_incomplete',
				__( 'Some required onboarding answers are missing or invalid.', 'ecommerce-saas-manager' ),
				array(
					'status' => 422,
					'errors' => $validation['errors'],
				)
			);
			return $error;
		}

		$this->repository->update_session(
			$session_id,
			array(
				'status'           => 'completed',
				'current_step'     => 'review',
				'progress_percent' => 100,
				'completed_at'     => gmdate( 'Y-m-d H:i:s' ),
				'last_saved_at'    => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return $this->format_session( $this->repository->get_session( $session_id ) );
	}

	/**
	 * Get one session (owner-scoped) formatted with answers.
	 *
	 * @param int $session_id Session ID.
	 * @return array|\WP_Error
	 */
	public function get_session( $session_id ) {
		$session = $this->repository->get_session( $session_id );
		if ( ! $session || ! $this->current_user_can_access_session( $session ) ) {
			return new \WP_Error( 'esm_session_not_found', __( 'Onboarding session not found.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		return $this->format_session( $session );
	}

	/**
	 * Validate + persist answers for a session.
	 *
	 * @param int   $session_id Session ID.
	 * @param array $answers Raw answers.
	 * @param bool  $require_all Enforce required questions.
	 * @return bool|\WP_Error
	 */
	private function save_session_answers( $session_id, $answers, $require_all ) {
		$session    = $this->repository->get_session( $session_id );
		$merged     = array_merge( $this->session_answers_with_context( $session ), $answers );
		$validation = $this->validate_answers( $this->session_filters( $session ), $merged, $require_all );
		if ( ! $validation['valid'] ) {
			return new \WP_Error(
				'esm_answers_invalid',
				__( 'Some onboarding answers are invalid.', 'ecommerce-saas-manager' ),
				array(
					'status' => 422,
					'errors' => $validation['errors'],
				)
			);
		}
		$question_ids = array();
		foreach ( $this->questions_for( $this->session_filters( $session ), $merged ) as $question ) {
			$question_ids[ $question['field_name'] ] = $question['id'];
		}
		foreach ( $validation['answers'] as $field => $value ) {
			if ( ! array_key_exists( $field, $answers ) ) {
				continue; // Only persist what this request submitted.
			}
			$this->repository->save_answer(
				$session_id,
				isset( $question_ids[ $field ] ) ? $question_ids[ $field ] : 0,
				$field,
				$value
			);
			// Keep template choice on the session row too.
			if ( 'template_slug' === $field ) {
				$this->repository->update_session( $session_id, array( 'template_slug' => sanitize_title( (string) $value ) ) );
			}
		}
		return true;
	}

	/**
	 * Scope filters for a session.
	 *
	 * @param object $session Session row.
	 * @return array
	 */
	private function session_filters( $session ) {
		return array(
			'website_type_id'         => $session->website_type_id ? (int) $session->website_type_id : null,
			'business_category_id'    => $session->business_category_id ? (int) $session->business_category_id : null,
			'business_subcategory_id' => $session->business_subcategory_id ? (int) $session->business_subcategory_id : null,
		);
	}

	/**
	 * Stored answers plus conditional-evaluation context (type/category
	 * slugs), so rules like website_type = digital-products work.
	 *
	 * @param object $session Session row.
	 * @return array
	 */
	private function session_answers_with_context( $session ) {
		$answers = $this->repository->get_answers( $session->id );
		if ( $session->website_type_id ) {
			$type = $this->website_types->get_type( $session->website_type_id );
			if ( $type ) {
				$answers['website_type'] = $type->slug;
			}
		}
		if ( $session->business_category_id ) {
			$category = $this->website_types->get_category( $session->business_category_id );
			if ( $category ) {
				$answers['business_category'] = $category->slug;
			}
		}
		return $answers;
	}

	/**
	 * Recompute progress from answered required visible questions.
	 *
	 * @param int $session_id Session ID.
	 */
	private function refresh_progress( $session_id ) {
		$session   = $this->repository->get_session( $session_id );
		if ( ! $session || 'completed' === $session->status ) {
			return;
		}
		$answers   = $this->session_answers_with_context( $session );
		$questions = $this->questions_for( $this->session_filters( $session ), $answers );
		$total     = 0;
		$answered  = 0;
		foreach ( $questions as $question ) {
			if ( ! $question['is_required'] ) {
				continue;
			}
			$total++;
			$value = isset( $answers[ $question['field_name'] ] ) ? $answers[ $question['field_name'] ] : null;
			if ( null !== $value && '' !== $value && array() !== $value ) {
				$answered++;
			}
		}
		$percent = $total > 0 ? (int) floor( ( $answered / $total ) * 100 ) : 0;
		$this->repository->update_session( $session_id, array( 'progress_percent' => min( 99, $percent ) ) );
	}

	/**
	 * Resolve a website type ID from id/slug input.
	 *
	 * @param array $input Input.
	 * @return int|null
	 */
	private function resolve_type_id( $input ) {
		if ( ! empty( $input['website_type_id'] ) ) {
			return absint( $input['website_type_id'] );
		}
		$slug = '';
		if ( ! empty( $input['website_type_slug'] ) ) {
			$slug = sanitize_title( $input['website_type_slug'] );
		} elseif ( ! empty( $input['website_type'] ) && is_string( $input['website_type'] ) ) {
			$slug = sanitize_title( $input['website_type'] );
		}
		if ( '' !== $slug ) {
			$type = $this->website_types->get_type_by_slug( $slug );
			return $type ? (int) $type->id : null;
		}
		return null;
	}

	/**
	 * REST representation of a session with its answers.
	 *
	 * @param object $session Session row.
	 * @return array
	 */
	public function format_session( $session ) {
		return array(
			'id'                      => (int) $session->id,
			'session_uuid'            => $session->session_uuid,
			'owner_id'                => (int) $session->owner_id,
			'website_type_id'         => null === $session->website_type_id ? null : (int) $session->website_type_id,
			'business_category_id'    => null === $session->business_category_id ? null : (int) $session->business_category_id,
			'business_subcategory_id' => null === $session->business_subcategory_id ? null : (int) $session->business_subcategory_id,
			'plan_id'                 => null === $session->plan_id ? null : (int) $session->plan_id,
			'template_slug'           => $session->template_slug,
			'current_step'            => $session->current_step,
			'status'                  => $session->status,
			'progress_percent'        => (int) $session->progress_percent,
			'answers'                 => $this->repository->get_answers( $session->id ),
			'started_at'              => $session->started_at,
			'last_saved_at'           => $session->last_saved_at,
			'completed_at'            => $session->completed_at,
			'expires_at'              => $session->expires_at,
		);
	}

	// -----------------------------------------------------------------
	// Groups, default answers, wizard settings.
	// -----------------------------------------------------------------

	/**
	 * Question groups (defaults merged with admin overrides).
	 *
	 * @return array<string,array>
	 */
	public function get_question_groups() {
		$saved  = get_site_option( self::GROUPS_OPTION, array() );
		$groups = OnboardingCatalog::groups();
		if ( is_array( $saved ) ) {
			foreach ( $saved as $key => $group ) {
				if ( is_array( $group ) && isset( $group['label'] ) ) {
					$groups[ sanitize_key( $key ) ] = array(
						'label'         => sanitize_text_field( $group['label'] ),
						'display_order' => isset( $group['display_order'] ) ? (int) $group['display_order'] : 0,
					);
				}
			}
		}
		uasort(
			$groups,
			function ( $a, $b ) {
				return $a['display_order'] <=> $b['display_order'];
			}
		);
		return $groups;
	}

	/**
	 * Save question groups.
	 *
	 * @param array $groups Raw groups key => {label, display_order}.
	 * @return bool|\WP_Error
	 */
	public function save_question_groups( $groups ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$clean = array();
		foreach ( (array) $groups as $key => $group ) {
			$key = sanitize_key( $key );
			if ( '' === $key || ! is_array( $group ) || empty( $group['label'] ) ) {
				continue;
			}
			$clean[ $key ] = array(
				'label'         => sanitize_text_field( $group['label'] ),
				'display_order' => isset( $group['display_order'] ) ? (int) $group['display_order'] : 0,
			);
		}
		return update_site_option( self::GROUPS_OPTION, $clean );
	}

	/**
	 * Save one question group (add or edit), preserving the rest.
	 *
	 * @param string $key Group key (empty = derive from label).
	 * @param string $label Group label.
	 * @param int    $display_order Display order.
	 * @return string|\WP_Error Saved group key.
	 */
	public function save_question_group( $key, $label, $display_order = 0 ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$label = sanitize_text_field( (string) $label );
		if ( '' === $label ) {
			return new \WP_Error( 'esm_group_label_required', __( 'Group label is required.', 'ecommerce-saas-manager' ) );
		}
		$key = sanitize_key( (string) $key );
		if ( '' === $key ) {
			$key = sanitize_key( sanitize_title( $label ) );
		}
		if ( '' === $key ) {
			return new \WP_Error( 'esm_group_key_invalid', __( 'Group key could not be generated from the label.', 'ecommerce-saas-manager' ) );
		}
		$groups         = $this->get_question_groups();
		$groups[ $key ] = array(
			'label'         => $label,
			'display_order' => (int) $display_order,
		);
		$saved = $this->save_question_groups( $groups );
		// update_site_option() returns false when nothing changed; still saved.
		return is_wp_error( $saved ) ? $saved : $key;
	}

	/**
	 * Default answers (field_name => value).
	 *
	 * @return array
	 */
	public function get_default_answers() {
		$saved = get_site_option( self::DEFAULT_ANSWERS_OPTION, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Save default answers. Secrets are refused.
	 *
	 * @param array $answers Raw answers.
	 * @return bool|\WP_Error
	 */
	public function save_default_answers( $answers ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$clean = array();
		foreach ( (array) $answers as $field => $value ) {
			$field = sanitize_key( $field );
			if ( '' === $field || self::is_secret_field( $field ) ) {
				continue;
			}
			$clean[ $field ] = is_array( $value )
				? WebsiteTypeService::string_list( $value )
				: sanitize_text_field( (string) $value );
		}
		return update_site_option( self::DEFAULT_ANSWERS_OPTION, $clean );
	}

	/**
	 * Wizard settings.
	 *
	 * @return array
	 */
	public function get_wizard_settings() {
		$saved = get_site_option( self::SETTINGS_OPTION, array() );
		return array_merge( OnboardingCatalog::default_wizard_settings(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Save wizard settings.
	 *
	 * @param array $input Raw settings.
	 * @return bool|\WP_Error
	 */
	public function save_wizard_settings( $input ) {
		if ( ! $this->current_user_can_manage() ) {
			return $this->forbidden();
		}
		$input = is_array( $input ) ? $input : array();
		$steps = array();
		foreach ( (array) ( isset( $input['steps'] ) ? $input['steps'] : array() ) as $step ) {
			$step = sanitize_key( $step );
			if ( isset( OnboardingCatalog::wizard_steps()[ $step ] ) ) {
				$steps[] = $step;
			}
		}
		$settings = array(
			'enabled'              => ! empty( $input['enabled'] ) ? 1 : 0,
			'save_progress'        => ! empty( $input['save_progress'] ) ? 1 : 0,
			'allow_resume'         => ! empty( $input['allow_resume'] ) ? 1 : 0,
			'session_expiry_days'  => isset( $input['session_expiry_days'] ) ? max( 0, (int) $input['session_expiry_days'] ) : 30,
			'require_subscription' => ! empty( $input['require_subscription'] ) ? 1 : 0,
			'steps'                => $steps ? $steps : array_keys( OnboardingCatalog::wizard_steps() ),
		);
		return update_site_option( self::SETTINGS_OPTION, $settings );
	}

	// -----------------------------------------------------------------
	// Seeding.
	// -----------------------------------------------------------------

	/**
	 * Seed the default question set once (idempotent by scope key;
	 * admin edits are never overwritten).
	 *
	 * @return bool
	 */
	public function seed_defaults() {
		if ( get_site_option( self::SEEDED_OPTION ) ) {
			return true;
		}
		if ( ! $this->current_user_can_manage() && ! $this->capabilities->is_super_admin() ) {
			return false;
		}
		foreach ( OnboardingCatalog::default_questions() as $definition ) {
			$type_id = 0;
			if ( ! empty( $definition['website_type_slug'] ) ) {
				$type    = $this->website_types->get_type_by_slug( $definition['website_type_slug'] );
				$type_id = $type ? (int) $type->id : 0;
				if ( ! $type_id ) {
					return false; // Type not seeded yet; retry next request.
				}
			}
			$scope_key = self::scope_key( $type_id, 0, 0, $definition['field_name'] );
			if ( $this->repository->get_question_by_scope_key( $scope_key ) ) {
				continue;
			}
			$definition['website_type_id'] = $type_id;
			$result                       = $this->save_question( $definition );
			if ( is_wp_error( $result ) ) {
				if ( $this->logger ) {
					$this->logger->error( 'onboarding.seed_failed', $definition['field_name'] . ': ' . $result->get_error_message() );
				}
				return false;
			}
		}
		update_site_option( self::SEEDED_OPTION, ECOMMERCE_SAAS_MANAGER_VERSION );
		return true;
	}
}
