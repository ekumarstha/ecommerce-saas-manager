<?php
/**
 * Website type / category / template registry data access.
 *
 * Prepared SQL only. JSON columns are decoded by the service layer.
 *
 * @package EcommerceSaasManager\Modules\WebsiteTypes
 */

namespace EcommerceSaasManager\Modules\WebsiteTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repository for website types, categories, subcategories, the
 * template registry and plan template/block allowances.
 */
class WebsiteTypeRepository {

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
	// Website types.
	// -----------------------------------------------------------------

	/**
	 * All website types.
	 *
	 * @param bool $active_only Only active types.
	 * @return object[]
	 */
	public function list_types( $active_only = false ) {
		global $wpdb;
		if ( $active_only ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table( 'website_types' )} WHERE status = %s ORDER BY display_order ASC, name ASC",
					'active'
				)
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT * FROM {$this->table( 'website_types' )} ORDER BY display_order ASC, name ASC"
			);
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One website type by ID.
	 *
	 * @param int $id Type ID.
	 * @return object|null
	 */
	public function get_type( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'website_types' )} WHERE id = %d", absint( $id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * One website type by slug.
	 *
	 * @param string $slug Type slug.
	 * @return object|null
	 */
	public function get_type_by_slug( $slug ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'website_types' )} WHERE slug = %s", sanitize_title( $slug ) )
		);
		return $row ? $row : null;
	}

	/**
	 * Insert a website type. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_type( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'website_types' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update a website type.
	 *
	 * @param int   $id Type ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_type( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'website_types' ), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a website type (categories are removed by the service).
	 *
	 * @param int $id Type ID.
	 * @return bool
	 */
	public function delete_type( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( $this->table( 'website_types' ), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	// -----------------------------------------------------------------
	// Business categories / subcategories.
	// -----------------------------------------------------------------

	/**
	 * Categories, optionally for one website type.
	 *
	 * @param int  $type_id Website type ID (0 = all).
	 * @param bool $active_only Only active categories.
	 * @return object[]
	 */
	public function list_categories( $type_id = 0, $active_only = false ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( absint( $type_id ) > 0 ) {
			$where[]  = 'website_type_id = %d';
			$params[] = absint( $type_id );
		}
		if ( $active_only ) {
			$where[]  = 'status = %s';
			$params[] = 'active';
		}
		$sql = "SELECT * FROM {$this->table( 'business_categories' )} WHERE " . implode( ' AND ', $where ) . ' ORDER BY display_order ASC, name ASC';
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when params exist.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One category by ID.
	 *
	 * @param int $id Category ID.
	 * @return object|null
	 */
	public function get_category( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'business_categories' )} WHERE id = %d", absint( $id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * One category by type + slug.
	 *
	 * @param int    $type_id Website type ID.
	 * @param string $slug Category slug.
	 * @return object|null
	 */
	public function get_category_by_slug( $type_id, $slug ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table( 'business_categories' )} WHERE website_type_id = %d AND slug = %s",
				absint( $type_id ),
				sanitize_title( $slug )
			)
		);
		return $row ? $row : null;
	}

	/**
	 * Insert a category. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_category( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'business_categories' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update a category.
	 *
	 * @param int   $id Category ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_category( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'business_categories' ), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a category.
	 *
	 * @param int $id Category ID.
	 * @return bool
	 */
	public function delete_category( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( $this->table( 'business_categories' ), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	/**
	 * Subcategories, optionally for one category.
	 *
	 * @param int  $category_id Category ID (0 = all).
	 * @param bool $active_only Only active subcategories.
	 * @return object[]
	 */
	public function list_subcategories( $category_id = 0, $active_only = false ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( absint( $category_id ) > 0 ) {
			$where[]  = 'business_category_id = %d';
			$params[] = absint( $category_id );
		}
		if ( $active_only ) {
			$where[]  = 'status = %s';
			$params[] = 'active';
		}
		$sql  = "SELECT * FROM {$this->table( 'business_subcategories' )} WHERE " . implode( ' AND ', $where ) . ' ORDER BY display_order ASC, name ASC';
		$rows = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- prepared above when params exist.
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One subcategory by ID.
	 *
	 * @param int $id Subcategory ID.
	 * @return object|null
	 */
	public function get_subcategory( $id ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'business_subcategories' )} WHERE id = %d", absint( $id ) )
		);
		return $row ? $row : null;
	}

	/**
	 * Insert a subcategory. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_subcategory( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'business_subcategories' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update a subcategory.
	 *
	 * @param int   $id Subcategory ID.
	 * @param array $data Column data.
	 * @return bool
	 */
	public function update_subcategory( $id, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'business_subcategories' ), $data, array( 'id' => absint( $id ) ) );
	}

	/**
	 * Delete a subcategory.
	 *
	 * @param int $id Subcategory ID.
	 * @return bool
	 */
	public function delete_subcategory( $id ) {
		global $wpdb;
		return false !== $wpdb->delete( $this->table( 'business_subcategories' ), array( 'id' => absint( $id ) ), array( '%d' ) );
	}

	// -----------------------------------------------------------------
	// Template registry + plan template/block allowances.
	// -----------------------------------------------------------------

	/**
	 * Template registry rows.
	 *
	 * @param bool $active_only Only active templates.
	 * @return object[]
	 */
	public function list_templates( $active_only = false ) {
		global $wpdb;
		if ( $active_only ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->table( 'templates' )} WHERE status = %s ORDER BY display_order ASC, name ASC",
					'active'
				)
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT * FROM {$this->table( 'templates' )} ORDER BY display_order ASC, name ASC"
			);
		}
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * One template by slug.
	 *
	 * @param string $slug Template slug.
	 * @return object|null
	 */
	public function get_template_by_slug( $slug ) {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table( 'templates' )} WHERE slug = %s", sanitize_title( $slug ) )
		);
		return $row ? $row : null;
	}

	/**
	 * Insert a template registry row. Returns ID or 0.
	 *
	 * @param array $data Column data.
	 * @return int
	 */
	public function insert_template( $data ) {
		global $wpdb;
		$data['created_at'] = $this->now();
		$data['updated_at'] = $this->now();
		return false === $wpdb->insert( $this->table( 'templates' ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Update one template registry row by slug.
	 *
	 * @param string $slug Template slug.
	 * @param array  $data Column data.
	 * @return bool
	 */
	public function update_template_by_slug( $slug, $data ) {
		global $wpdb;
		$data['updated_at'] = $this->now();
		return false !== $wpdb->update( $this->table( 'templates' ), $data, array( 'slug' => sanitize_title( $slug ) ) );
	}

	/**
	 * Delete one template registry row by slug, with its plan
	 * allowance rows (retired templates, e.g. the restaurant
	 * templates removed 2026-12-18).
	 *
	 * @param string $slug Template slug.
	 * @return bool
	 */
	public function delete_template_by_slug( $slug ) {
		global $wpdb;
		$slug = sanitize_title( $slug );
		$wpdb->delete( $this->table( 'plan_templates' ), array( 'template_slug' => $slug ), array( '%s' ) );
		return false !== $wpdb->delete( $this->table( 'templates' ), array( 'slug' => $slug ), array( '%s' ) );
	}

	/**
	 * Add a free template to every plan that has a restricted
	 * template allowance list (unrestricted plans need no row).
	 *
	 * @param string $slug Template slug.
	 * @return bool
	 */
	public function ensure_template_allowed_for_restricted_plans( $slug ) {
		global $wpdb;
		$table   = $this->table( 'plan_templates' );
		$slug    = sanitize_title( $slug );
		$plan_ids = $wpdb->get_col( "SELECT DISTINCT plan_id FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed internal table name.
		foreach ( (array) $plan_ids as $plan_id ) {
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE plan_id = %d AND template_slug = %s",
					absint( $plan_id ),
					$slug
				)
			);
			if ( $exists ) {
				$wpdb->update( $table, array( 'is_allowed' => 1, 'updated_at' => $this->now() ), array( 'id' => absint( $exists ) ) );
				continue;
			}
			$ok = $wpdb->insert(
				$table,
				array(
					'plan_id'       => absint( $plan_id ),
					'template_slug' => $slug,
					'is_allowed'    => 1,
					'created_at'    => $this->now(),
					'updated_at'    => $this->now(),
				)
			);
			if ( false === $ok ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Allowed template slugs for a plan (empty = unrestricted).
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_plan_templates( $plan_id ) {
		return $this->get_plan_allowances( 'plan_templates', 'template_slug', $plan_id );
	}

	/**
	 * Allowed block names for a plan (empty = unrestricted).
	 *
	 * @param int $plan_id Plan ID.
	 * @return string[]
	 */
	public function get_plan_blocks( $plan_id ) {
		return $this->get_plan_allowances( 'plan_blocks', 'block_name', $plan_id );
	}

	/**
	 * Replace a plan's allowed template slugs.
	 *
	 * @param int      $plan_id Plan ID.
	 * @param string[] $slugs Template slugs.
	 * @return bool
	 */
	public function set_plan_templates( $plan_id, $slugs ) {
		return $this->set_plan_allowances( 'plan_templates', 'template_slug', $plan_id, $slugs );
	}

	/**
	 * Replace a plan's allowed block names.
	 *
	 * @param int      $plan_id Plan ID.
	 * @param string[] $names Block names.
	 * @return bool
	 */
	public function set_plan_blocks( $plan_id, $names ) {
		return $this->set_plan_allowances( 'plan_blocks', 'block_name', $plan_id, $names );
	}

	/**
	 * Shared allowance reader.
	 *
	 * @param string $suffix Table suffix (fixed internal value).
	 * @param string $column Value column (fixed internal value).
	 * @param int    $plan_id Plan ID.
	 * @return string[]
	 */
	private function get_plan_allowances( $suffix, $column, $plan_id ) {
		global $wpdb;
		$values = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT {$column} FROM {$this->table( $suffix )} WHERE plan_id = %d AND is_allowed = %d ORDER BY {$column} ASC",
				absint( $plan_id ),
				1
			)
		);
		return is_array( $values ) ? $values : array();
	}

	/**
	 * Shared allowance writer.
	 *
	 * @param string   $suffix Table suffix (fixed internal value).
	 * @param string   $column Value column (fixed internal value).
	 * @param int      $plan_id Plan ID.
	 * @param string[] $values Allowed values.
	 * @return bool
	 */
	private function set_plan_allowances( $suffix, $column, $plan_id, $values ) {
		global $wpdb;
		$plan_id = absint( $plan_id );
		$table   = $this->table( $suffix );

		$clean = array();
		foreach ( (array) $values as $value ) {
			$value = sanitize_text_field( $value );
			if ( '' !== $value ) {
				$clean[ $value ] = $value;
			}
		}

		$wpdb->delete( $table, array( 'plan_id' => $plan_id ), array( '%d' ) );
		foreach ( $clean as $value ) {
			$ok = $wpdb->insert(
				$table,
				array(
					'plan_id'    => $plan_id,
					$column      => $value,
					'is_allowed' => 1,
					'created_at' => $this->now(),
					'updated_at' => $this->now(),
				)
			);
			if ( false === $ok ) {
				return false;
			}
		}
		return true;
	}
}
