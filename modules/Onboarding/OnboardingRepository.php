<?php
/**
 * Onboarding data access: questions, rules, sessions, answers.
 *
 * Prepared SQL only.
 *
 * @package EcommerceSaasManager\Modules\Onboarding
 */

namespace EcommerceSaasManager\Modules\Onboarding;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding repository.
 */
class OnboardingRepository {

	/**
	 * Network table name.
	 *
	 * @param string $suffix Table suffix.
	 * @return string
	 */
	private function table( $suffix ) {
		global $wpdb;
		return $wpdb->base_prefix . 'saas_' . $suffix;
	}

	/**
	 * Current MySQL datetime (UTC).
	 *
	 * @return string
	 */
	private function now() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	// -----------------------------------------------------------------
	// Questions.
	// -----------------------------------------------------------------

	/**
	 * Questions, optionally filtered.
	 *
	 * Scope filter semantics: a question matches when each scope
	 * column is either NULL (applies to all) or equal to the filter.
	 *
	 * @param array $filters website_type_id, business_category_id,
	 *                       business_subcategory_id, group_key,
	 *                       active_only (bool).
	 * @return object[]
	 */
	public function list_questions( $filters = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();

		if ( ! empty( $filters['active_only'] ) ) {
			$where[]  = 'status = %s';
			$params[] = 'active';
		}
		if ( ! empty( $filters['group_key'] ) ) {
			$where[]  = 'group_key = %s';
			$params[] = sanitize_key( $filters['group_key'] );
		}
		foreach ( array( 'website_type_id', 'business_category_id', 'business_subcategory_id' ) as $column ) {
			if ( isset( $filters[ $column ] ) && null !== $filters[ $column ] ) {
				$where[]  = "( {$column} IS NULL OR {$column} = %d )";
				$params[] = absint( $filters[ $column ] );
			}
		}

		$sql  = "SELECT * FROM {$this->table( 'onboarding_questions' )} WHERE " . implode( ' AND ', $where ) . ' ORDER BY display_order ASC, id ASC';
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when params exist.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One question by ID.
	 *
	 * @param int $id Question ID.
	 * @return object|null
	 */
	public function get_question( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'onboarding_questions' )} WHERE id = %d", absint( $id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * One question by scope key (uniqueness check).
	 *
	 * @param string $scope_key Scope key.
	 * @return object|null
	 */
	public function get_question_by_scope_key( $scope_key ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'onboarding_questions' )} WHERE scope_key = %s", $scope_key )
		);
		return $row ? $row : null;
	}

	/**
	 * Insert a question. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_question( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'onboarding_questions' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update a question.
	 *
	 * @param int   $id Question ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_question( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'onboarding_questions' ), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a question and its rules.
	 *
	 * @param int $id Question ID.
	 * @return bool
	 */
	public function delete_question( $id ) {
		global $wpdb;
		$wpdb->delete( $this->table( 'onboarding_rules' ), array( 'question_id' => absint( $id ) ), array( '%d' ) );
		return false !== $wpdb->delete( $this->table( 'onboarding_questions' ), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	// -----------------------------------------------------------------
	// Conditional rules.
	// -----------------------------------------------------------------

	/**
	 * Rules for a set of questions, grouped by question ID.
	 *
	 * @param int[] $question_ids Question IDs.
	 * @return array<int,object[]>
	 */
	public function rules_for_questions( $question_ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'absint', (array) $question_ids ) ) );
		if ( empty( $ids ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'onboarding_rules' )} WHERE status = %s AND question_id IN ({$placeholders}) ORDER BY display_order ASC, id ASC",
				array_merge( array( 'active' ), $ids )
			)
		);
		$grouped = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$grouped[ (int) $row->question_id ][] = $row;
		}
		return $grouped;
	}

	/**
	 * All rules (admin list), newest scope first by question order.
	 *
	 * @return object[]
	 */
	public function list_rules() {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT r.*, q.title AS question_title, q.field_name AS question_field
			 FROM {$this->table( 'onboarding_rules' )} r
			 LEFT JOIN {$this->table( 'onboarding_questions' )} q ON q.id = r.question_id
			 ORDER BY r.question_id ASC, r.display_order ASC, r.id ASC"
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Replace a question's rules.
	 *
	 * @param int     $question_id Question ID.
	 * @param array[] $rules Normalized rules.
	 * @return bool
	 */
	public function replace_rules( $question_id, $rules ) {
		global $wpdb;
		$question_id = absint( $question_id );
		$wpdb->delete( $this->table( 'onboarding_rules' ), array( 'question_id' => $question_id ), array( '%d' ) );
		foreach ( (array) $rules as $index => $rule ) {
			$ok = $wpdb->insert(
				$this->table( 'onboarding_rules' ),
				array(
					'question_id'      => $question_id,
					'rule_type'        => $rule['rule_type'],
					'source_field'     => $rule['source_field'],
					'operator'         => $rule['operator'],
					'comparison_value' => $rule['comparison_value'],
					'logic'            => $rule['logic'],
					'display_order'    => ( $index + 1 ) * 10,
					'status'           => 'active',
					'created_at'       => $this->now(),
					'updated_at'       => $this->now(),
				)
			);
			if ( false === $ok ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Insert one rule. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_rule( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'onboarding_rules' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * One rule by ID.
	 *
	 * @param int $id Rule ID.
	 * @return object|null
	 */
	public function get_rule( $id ) {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table( 'onboarding_rules' )} WHERE id = %d", absint( $id ) ) );
		return $row ? $row : null;
	}

	/**
	 * Update one rule.
	 *
	 * @param int   $id Rule ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_rule( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'onboarding_rules' ), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete one rule.
	 *
	 * @param int $id Rule ID.
	 * @return bool
	 */
	public function delete_rule( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( $this->table( 'onboarding_rules' ), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	// -----------------------------------------------------------------
	// Sessions and answers.
	// -----------------------------------------------------------------

	/**
	 * Insert a session. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_session( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'onboarding_sessions' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * One session by ID.
	 *
	 * @param int $id Session ID.
	 * @return object|null
	 */
	public function get_session( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'onboarding_sessions' )} WHERE id = %d", absint( $id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * Update a session.
	 *
	 * @param int   $id Session ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_session( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'onboarding_sessions' ), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Answers for a session as field_name => decoded value.
	 *
	 * @param int $session_id Session ID.
	 * @return array
	 */
	public function get_answers( $session_id ) {
		global $wpdb;
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'onboarding_answers' )} WHERE session_id = %d ORDER BY id ASC",
				absint( $session_id )
			)
		);
		$answers = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( null !== $row->answer_json && '' !== $row->answer_json ) {
				$decoded = json_decode( $row->answer_json, true );
				$answers[ $row->field_name ] = is_array( $decoded ) ? $decoded : $row->answer_value;
			} else {
				$answers[ $row->field_name ] = $row->answer_value;
			}
		}
		return $answers;
	}

	/**
	 * Upsert one answer.
	 *
	 * @param int    $session_id Session ID.
	 * @param int    $question_id Question ID (0 = none).
	 * @param string $field_name Field name.
	 * @param mixed  $value Answer value.
	 * @return bool
	 */
	public function save_answer( $session_id, $question_id, $field_name, $value ) {
		global $wpdb;
		$table = $this->table( 'onboarding_answers' );
		$data  = array(
			'session_id'   => absint( $session_id ),
			'question_id'  => absint( $question_id ) > 0 ? absint( $question_id ) : null,
			'field_name'   => sanitize_key( $field_name ),
			'answer_value' => is_scalar( $value ) ? (string) $value : null,
			'answer_json'  => is_scalar( $value ) ? null : wp_json_encode( $value ),
			'updated_at'   => $this->now(),
		);

		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE session_id = %d AND field_name = %s",
				absint( $session_id ),
				$data['field_name']
			)
		);
		if ( $existing ) {
			return false !== $wpdb->update( $table, $data, array( 'id' => (int) $existing ) );
		}
		$data['created_at'] = $this->now();
		return false !== $wpdb->insert( $table, $data );
	}
}
