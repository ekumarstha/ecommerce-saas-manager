<?php
/**
 * Product compliance security flags (v1.20.224).
 *
 * Detects illegal / restricted / regulated products (weapons,
 * drugs, tobacco & vape, alcohol, gambling, adult, counterfeit,
 * prescription medicine and other regulated goods) when a store
 * product is published or imported. A matched product is moved
 * back to Draft automatically, a flag record is created with the
 * rule/reason/store/product, the store owner gets an email plus
 * a dashboard notice, and the owner can appeal with an
 * explanation / documents note from store admin > Security
 * Flags. Platform admin manages the policy (enable, per-group
 * rules, keywords, categories, action) and reviews flags
 * (approve = restore publish, reject = keep draft) in Network
 * Admin > Settings > Security Flags, with an audit log.
 * Update-safe: hooks/filters only, no WooCommerce core patch.
 *
 * @package EcommerceSaasManager\Modules\Security
 */

namespace EcommerceSaasManager\Modules\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product compliance detection, flags, appeals and policy.
 */
class ProductCompliance {

	const OPTION      = 'esm_security_flag_policy';
	const FLAGS_TABLE = 'esm_product_flags';
	const AUDIT_TABLE = 'esm_product_flag_audit';
	const PER_PAGE    = 10;

	/** @var bool Recursion guard while drafting a flagged product. */
	private $drafting = false;

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'esm_settings_security_flags_tab', array( $this, 'render_settings_tab' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate_legacy_times' ), 5 );
		add_action( 'admin_menu', array( $this, 'register_store_menu' ), 61 );
		add_action( 'admin_notices', array( $this, 'store_notice' ) );
		add_filter( 'the_content', array( $this, 'append_legal_clauses' ), 20 );
		// Detection: publish transition, product save, CSV/BigCommerce import.
		add_action( 'transition_post_status', array( $this, 'on_transition' ), 20, 3 );
		add_action( 'woocommerce_new_product', array( $this, 'on_product_saved' ), 20 );
		add_action( 'woocommerce_update_product', array( $this, 'on_product_saved' ), 20 );
		add_action( 'woocommerce_product_import_inserted_product_object', array( $this, 'on_imported' ), 20 );
	}

	/**
	 * Platform legal clauses (Terms/Privacy): compliance
	 * flag/suspend/terminate + non-payment grace period.
	 *
	 * @return string HTML.
	 */
	public static function legal_clauses_html() {
		return '<h2>' . esc_html__( 'Restricted products, suspension and termination', 'ecommerce-saas-manager' ) . '</h2>'
			. '<p>' . esc_html__( 'You must not sell illegal, restricted or regulated products or services through Shopeyai (operated by eSoftTech Inc), including weapons and firearms, illegal drugs, tobacco and vape products, alcohol, gambling, adult products, counterfeit or replica goods, prescription medicine, or any product whose sale is prohibited or requires a license you do not hold. Our automated system may flag such products, move them to Draft, and notify you; you may appeal with an explanation and supporting documents. We may suspend or terminate your store and account, with or without notice, for selling or attempting to sell illegal, restricted or regulated products, or for any other violation of these Terms or our policies.', 'ecommerce-saas-manager' ) . '</p>'
			. '<h2>' . esc_html__( 'Non-payment', 'ecommerce-saas-manager' ) . '</h2>'
			. '<p>' . esc_html__( 'If a subscription or other fee is not paid when due, we will give you a 30-day grace period to pay. If payment is still not received after the 30-day grace period, we may suspend your website and, if the balance remains unpaid, terminate your store and account and remove your website and its data.', 'ecommerce-saas-manager' ) . '</p>';
	}

	/**
	 * Append the legal clauses to the main-site Terms/Privacy
	 * pages when the stored page content does not already
	 * contain them (live DB pages need no manual edit).
	 *
	 * @param string $content Page content.
	 * @return string
	 */
	public function append_legal_clauses( $content ) {
		if ( get_current_blog_id() > 1 || is_admin() || is_feed() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || 'page' !== $post->post_type || ! in_array( $post->post_name, array( 'terms-of-service', 'privacy-policy' ), true ) ) {
			return $content;
		}
		if ( false !== strpos( $content, 'Restricted products, suspension and termination' ) ) {
			return $content;
		}
		return $content . self::legal_clauses_html();
	}

	/* ---------------------------------------------------------------
	 * Policy (pure helpers, unit-tested)
	 * ------------------------------------------------------------- */

	/**
	 * Default rule groups: key => label, keywords, category words.
	 *
	 * @return array<string,array{label:string,keywords:string,categories:string}>
	 */
	public static function default_rules() {
		return array(
			'weapons'      => array(
				'label'      => 'Weapons & firearms',
				'keywords'   => 'gun, firearm, rifle, pistol, handgun, shotgun, ammunition, ammo, silencer, suppressor, switchblade, brass knuckles, taser, stun gun, pepper spray, grenade, explosive, bomb making',
				'categories' => 'weapons, firearms, guns, ammunition',
			),
			'drugs'        => array(
				'label'      => 'Illegal drugs',
				'keywords'   => 'cocaine, heroin, methamphetamine, crystal meth, fentanyl, mdma, ecstasy pills, lsd, crack cocaine, opium, ketamine, marijuana, cannabis, thc, kratom, magic mushrooms, psilocybin',
				'categories' => 'drugs, cannabis, marijuana, dispensary',
			),
			'tobacco_vape' => array(
				'label'      => 'Tobacco & vape (regulated)',
				'keywords'   => 'cigarette, cigarettes, tobacco, vape, vaping, e-cigarette, e-liquid, nicotine, cigar, cigars, hookah tobacco, chewing tobacco, snus, juul',
				'categories' => 'tobacco, vape, vaping, cigarettes, cigars',
			),
			'alcohol'      => array(
				'label'      => 'Alcohol (regulated)',
				'keywords'   => 'vodka, whiskey, whisky, tequila, liquor, gin bottle, rum bottle, red wine, white wine, champagne, beer case, craft beer, bourbon, cognac',
				'categories' => 'alcohol, wine, beer, liquor, spirits',
			),
			'gambling'     => array(
				'label'      => 'Gambling',
				'keywords'   => 'casino chips, slot machine, sports betting, betting odds, lottery tickets, poker chips for cash, roulette wheel gambling, online casino',
				'categories' => 'gambling, casino, betting, lottery',
			),
			'adult'        => array(
				'label'      => 'Adult products',
				'keywords'   => 'pornographic, porn dvd, sex toy, sex toys, adult toy, erotic dvd, xxx video',
				'categories' => 'adult, pornography, sex toys',
			),
			'counterfeit'  => array(
				'label'      => 'Counterfeit / replica',
				'keywords'   => 'counterfeit, replica watch, replica bag, replica shoes, knockoff, fake designer, imitation branded, clone watch, superclone, 1:1 replica',
				'categories' => 'replica, counterfeit, knockoff',
			),
			'prescription' => array(
				'label'      => 'Prescription medicine',
				'keywords'   => 'prescription medicine, prescription drug, viagra, cialis, oxycodone, adderall, xanax, tramadol, codeine, buy antibiotics online, pharmacy pills',
				'categories' => 'prescription, pharmacy, medicine',
			),
			'regulated'    => array(
				'label'      => 'Other regulated goods',
				'keywords'   => 'fireworks, firecrackers, cbd oil, cbd gummies, delta-8, delta 8, unlicensed supplement, weight loss pills, human organs, endangered species, ivory product',
				'categories' => 'fireworks, cbd, regulated',
			),
		);
	}

	/**
	 * Default policy.
	 *
	 * @return array
	 */
	public static function default_policy() {
		$rules = array();
		foreach ( self::default_rules() as $key => $rule ) {
			$rules[ $key ] = array(
				'enabled'    => 1,
				'keywords'   => $rule['keywords'],
				'categories' => $rule['categories'],
			);
		}
		return array(
			'enabled'       => 1,
			'action'        => 'draft', // draft | flag-only
			'notify_owner'  => 1,
			'notify_admin'  => 1,
			'allowlist'     => 'toy gun, water gun, nerf gun, wine glass, wine glasses, beer mug, shot glass, alcohol-free, non-alcoholic, nicotine-free, tobacco-free, vape-free, gunmetal, wine rack, beer pong cup, cigar box empty, replica-free',
			'rules'         => $rules,
		);
	}

	/**
	 * Current policy merged over defaults.
	 *
	 * @return array
	 */
	public static function policy() {
		$saved   = function_exists( 'get_site_option' ) ? get_site_option( self::OPTION, array() ) : array();
		$policy  = self::default_policy();
		if ( is_array( $saved ) ) {
			foreach ( array( 'enabled', 'notify_owner', 'notify_admin' ) as $flag ) {
				if ( isset( $saved[ $flag ] ) ) {
					$policy[ $flag ] = $saved[ $flag ] ? 1 : 0;
				}
			}
			if ( isset( $saved['action'] ) && in_array( $saved['action'], array( 'draft', 'flag-only' ), true ) ) {
				$policy['action'] = $saved['action'];
			}
			if ( isset( $saved['allowlist'] ) ) {
				$policy['allowlist'] = (string) $saved['allowlist'];
			}
			if ( ! empty( $saved['rules'] ) && is_array( $saved['rules'] ) ) {
				foreach ( $saved['rules'] as $key => $rule ) {
					if ( isset( $policy['rules'][ $key ] ) && is_array( $rule ) ) {
						$policy['rules'][ $key ] = array(
							'enabled'    => ! empty( $rule['enabled'] ) ? 1 : 0,
							'keywords'   => isset( $rule['keywords'] ) ? (string) $rule['keywords'] : '',
							'categories' => isset( $rule['categories'] ) ? (string) $rule['categories'] : '',
						);
					}
				}
			}
		}
		return $policy;
	}

	/**
	 * Split a comma/newline list into trimmed lower-case terms.
	 *
	 * @param string $list Raw list.
	 * @return string[]
	 */
	public static function terms( $list ) {
		$out = array();
		foreach ( preg_split( '/[,\r\n]+/', strtolower( (string) $list ) ) as $term ) {
			$term = trim( $term );
			if ( '' !== $term ) {
				$out[] = $term;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Scan product text + category names against the policy (pure).
	 * Allowlisted phrases are removed before matching so e.g.
	 * "wine glass" / "toy gun" do not flag.
	 *
	 * @param string   $text       Title + description + SKU + tags.
	 * @param string[] $categories Category names.
	 * @param array    $policy     Policy array.
	 * @return array|null {rule,label,matched,field} or null when clean.
	 */
	public static function scan( $text, $categories, $policy ) {
		if ( empty( $policy['enabled'] ) ) {
			return null;
		}
		$haystack = ' ' . strtolower( preg_replace( '/\s+/', ' ', (string) $text ) ) . ' ';
		foreach ( self::terms( isset( $policy['allowlist'] ) ? $policy['allowlist'] : '' ) as $allowed ) {
			$haystack = str_replace( $allowed, ' ', $haystack );
		}
		$cat_text = ' ' . strtolower( implode( ' | ', (array) $categories ) ) . ' ';
		$labels   = self::default_rules();
		foreach ( (array) $policy['rules'] as $key => $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			foreach ( self::terms( $rule['keywords'] ) as $keyword ) {
				if ( preg_match( '/(?<![a-z0-9])' . preg_quote( $keyword, '/' ) . '(?![a-z0-9])/', $haystack ) ) {
					return array(
						'rule'    => $key,
						'label'   => isset( $labels[ $key ] ) ? $labels[ $key ]['label'] : $key,
						'matched' => $keyword,
						'field'   => 'product text',
					);
				}
			}
			foreach ( self::terms( $rule['categories'] ) as $keyword ) {
				if ( preg_match( '/(?<![a-z0-9])' . preg_quote( $keyword, '/' ) . '(?![a-z0-9])/', $cat_text ) ) {
					return array(
						'rule'    => $key,
						'label'   => isset( $labels[ $key ] ) ? $labels[ $key ]['label'] : $key,
						'matched' => $keyword,
						'field'   => 'category',
					);
				}
			}
		}
		return null;
	}

	/**
	 * Flag statuses.
	 *
	 * @return array<string,string>
	 */
	public static function statuses() {
		return array(
			'flagged'  => 'Flagged',
			'appealed' => 'Appeal submitted',
			'approved' => 'Approved',
			'rejected' => 'Rejected',
		);
	}

	/* ---------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------- */

	/**
	 * @param string $suffix Table suffix.
	 * @return string
	 */
	private static function table( $suffix ) {
		global $wpdb;
		return $wpdb->base_prefix . $suffix;
	}

	/**
	 * Create tables when missing (idempotent).
	 */
	public static function ensure_tables() {
		global $wpdb;
		static $done = false;
		if ( $done ) {
			return;
		}
		$done  = true;
		$flags = self::table( self::FLAGS_TABLE );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $flags ) ) === $flags ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$audit   = self::table( self::AUDIT_TABLE );
		dbDelta(
			"CREATE TABLE {$flags} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
				store_name varchar(190) NOT NULL DEFAULT '',
				store_url varchar(255) NOT NULL DEFAULT '',
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				product_name varchar(255) NOT NULL DEFAULT '',
				rule_key varchar(60) NOT NULL DEFAULT '',
				rule_label varchar(120) NOT NULL DEFAULT '',
				matched varchar(190) NOT NULL DEFAULT '',
				reason text NOT NULL,
				previous_status varchar(20) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'flagged',
				appeal_text text NULL,
				appeal_docs text NULL,
				appeal_at datetime NULL,
				review_note text NULL,
				reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
				reviewed_at datetime NULL,
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY blog_id (blog_id),
				KEY status (status),
				KEY product_id (product_id),
				KEY created_at (created_at)
			) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$audit} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				flag_id bigint(20) unsigned NOT NULL DEFAULT 0,
				blog_id bigint(20) unsigned NOT NULL DEFAULT 0,
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				action varchar(60) NOT NULL DEFAULT '',
				detail text NOT NULL,
				actor_id bigint(20) unsigned NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				KEY flag_id (flag_id),
				KEY created_at (created_at)
			) {$charset};"
		);
	}

	/**
	 * Write an audit row.
	 *
	 * @param int    $flag_id    Flag id.
	 * @param int    $blog_id    Store id.
	 * @param int    $product_id Product id.
	 * @param string $action     Action key.
	 * @param string $detail     Detail text.
	 */
	private function audit( $flag_id, $blog_id, $product_id, $action, $detail ) {
		global $wpdb;
		self::ensure_tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$wpdb->insert(
			self::table( self::AUDIT_TABLE ),
			array(
				'flag_id'    => (int) $flag_id,
				'blog_id'    => (int) $blog_id,
				'product_id' => (int) $product_id,
				'action'     => sanitize_key( $action ),
				'detail'     => (string) $detail,
				'actor_id'   => get_current_user_id(),
				'created_at' => self::now_utc(),
			)
		);
	}

	/**
	 * Current time in UTC for storage. Timestamps must not depend on
	 * the current blog's timezone: a flag created on a store blog
	 * (often UTC) and reviewed in Network Admin (site timezone)
	 * otherwise shows two different wall-clock times for one event.
	 */
	private static function now_utc() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Format a stored UTC datetime in the site timezone.
	 *
	 * @param string $utc Stored UTC datetime (Y-m-d H:i:s).
	 * @return string Site-timezone formatted datetime.
	 */
	public static function format_site_time( $utc ) {
		$ts = strtotime( (string) $utc . ' UTC' );
		if ( ! $ts ) {
			return (string) $utc;
		}
		$format = trim( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ) );
		return wp_date( $format, $ts, wp_timezone() );
	}


	/**
	 * Convert a legacy site-timezone wall clock to UTC, but only
	 * when chronology proves it was never converted: the stored
	 * value sits before a reference event that must precede it
	 * (the flag appeal / previous audit row, already in UTC) and
	 * converting it lands at/after that reference. An already
	 * converted value is at/after the reference, so re-running
	 * is a no-op (idempotent, no double conversion).
	 *
	 * @param string        $stored    Stored Y-m-d H:i:s.
	 * @param string        $reference Reference UTC Y-m-d H:i:s.
	 * @param \DateTimeZone $tz        Legacy site timezone.
	 * @return string|null Converted UTC value, or null to leave as-is.
	 */
	public static function legacy_time_correction( $stored, $reference, $tz ) {
		$stored    = (string) $stored;
		$reference = (string) $reference;
		if ( '' === $stored || '' === $reference || $stored >= $reference ) {
			return null;
		}
		$dt = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $stored, $tz );
		if ( ! $dt ) {
			return null;
		}
		$converted = $dt->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		// Allow small clock skew against the reference event.
		return $converted >= gmdate( 'Y-m-d H:i:s', strtotime( $reference . ' UTC' ) - 300 ) ? $converted : null;
	}

	/**
	 * Try several chronology references: live appeal_at may
	 * itself be a legacy wall clock while the previous audit
	 * row is UTC (or vice versa), so any reference that proves
	 * the stored value unconverted is enough.
	 *
	 * @param string        $stored     Stored Y-m-d H:i:s.
	 * @param array         $references Reference Y-m-d H:i:s values.
	 * @param \DateTimeZone $tz         Legacy site timezone.
	 * @return string|null Converted UTC value, or null.
	 */
	public static function legacy_time_correction_any( $stored, $references, $tz ) {
		foreach ( (array) $references as $reference ) {
			$converted = self::legacy_time_correction( $stored, $reference, $tz );
			if ( null !== $converted ) {
				return $converted;
			}
		}
		return null;
	}

	/**
	 * Normalize pre-1.20.232 network-admin timestamps to UTC.
	 *
	 * v1 (1.20.234) ran on ANY blog's admin_init and used that
	 * blog's wp_timezone(): on a UTC store blog the conversion
	 * was an identity no-op, yet the done-marker was still set,
	 * so the historical rejected row stayed in site time
	 * (displayed Dec 18 4:32pm beside Dec 19 12:31am rows). v2
	 * (1.20.235) queried actions 'appeal_rejected' /
	 * 'appeal_approved', but review audit rows are actually
	 * written as 'rejected' / 'approved' (the decision value),
	 * so the row never matched and the v2 marker was still
	 * set. v3 therefore uses a fresh marker, the real action
	 * names, several chronology references, runs only in
	 * Network Admin / on Security Flags tab load (before any
	 * flags/audit query in render_settings_tab), resolves the
	 * timezone from the main site, and sets its marker only
	 * after the tables were read and updated without error.
	 */
	public static function maybe_migrate_legacy_times() {
		if ( get_site_option( 'esm_security_times_utc_v3' ) ) {
			return;
		}
		if ( ! is_network_admin() && ! current_user_can( 'manage_network' ) ) {
			return;
		}
		global $wpdb;
		self::ensure_tables();
		$audit = self::table( self::AUDIT_TABLE );
		$flags = self::table( self::FLAGS_TABLE );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $audit ) ) !== $audit
			|| $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $flags ) ) !== $flags ) {
			return; // No marker: retry once tables exist.
		}
		// Legacy rows were written in the main (Network Admin)
		// site timezone, never the current store blog's.
		$switched = false;
		if ( function_exists( 'switch_to_blog' ) && get_current_blog_id() !== 1 ) {
			switch_to_blog( 1 );
			$switched = true;
		}
		$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'America/Los_Angeles' );
		if ( $switched ) {
			restore_current_blog();
		}
		if ( 'UTC' === $tz->getName() ) {
			$tz = new \DateTimeZone( 'America/Los_Angeles' );
		}
		$cutoff = '2026-12-19 08:35:00';
		// Audit rows: reference = flag appeal time, else the
		// previous audit row (insertion order is chronological).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT a.id, a.created_at, f.appeal_at, f.created_at AS flag_created_at, (SELECT p.created_at FROM {$audit} p WHERE p.id < a.id ORDER BY p.id DESC LIMIT 1) AS prev_at FROM {$audit} a LEFT JOIN {$flags} f ON f.id = a.flag_id WHERE a.action IN ('rejected','approved','policy_saved') AND a.created_at < %s", $cutoff ) );
		if ( $wpdb->last_error ) {
			return;
		}
		foreach ( (array) $rows as $row ) {
			$converted = self::legacy_time_correction_any( $row->created_at, array( $row->appeal_at, $row->prev_at, $row->flag_created_at ), $tz );
			if ( null !== $converted ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
				$wpdb->update( $audit, array( 'created_at' => $converted ), array( 'id' => (int) $row->id ) );
				if ( $wpdb->last_error ) {
					return; // No marker: retry.
				}
			}
		}
		// Flags reviewed_at: must be at/after the appeal/flag.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, created_at, appeal_at, reviewed_at, updated_at FROM {$flags} WHERE reviewed_at IS NOT NULL AND reviewed_at < %s", $cutoff ) );
		if ( $wpdb->last_error ) {
			return;
		}
		foreach ( (array) $rows as $row ) {
			$converted = self::legacy_time_correction_any( $row->reviewed_at, array( $row->appeal_at, $row->created_at ), $tz );
			if ( null === $converted ) {
				continue;
			}
			$data = array( 'reviewed_at' => $converted );
			if ( $row->updated_at === $row->reviewed_at ) {
				$data['updated_at'] = $converted;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one-time migration.
			$wpdb->update( $flags, $data, array( 'id' => (int) $row->id ) );
			if ( $wpdb->last_error ) {
				return; // No marker: retry.
			}
		}
		update_site_option( 'esm_security_times_utc_v3', gmdate( 'Y-m-d H:i:s' ) );
	}

	/* ---------------------------------------------------------------
	 * Detection
	 * ------------------------------------------------------------- */

	/**
	 * Product published (transition into publish).
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public function on_transition( $new_status, $old_status, $post ) {
		if ( 'publish' === $new_status && 'product' === $post->post_type ) {
			$this->check_product( (int) $post->ID );
		}
	}

	/**
	 * WooCommerce product created/updated.
	 *
	 * @param int $product_id Product id.
	 */
	public function on_product_saved( $product_id ) {
		if ( 'publish' === get_post_status( $product_id ) ) {
			$this->check_product( (int) $product_id );
		}
	}

	/**
	 * Imported product object.
	 *
	 * @param mixed $product WC_Product.
	 */
	public function on_imported( $product ) {
		if ( is_object( $product ) && method_exists( $product, 'get_id' ) && 'publish' === $product->get_status() ) {
			$this->check_product( (int) $product->get_id() );
		}
	}

	/**
	 * Scan one published product; draft + flag + notify on match.
	 *
	 * @param int $product_id Product id on the current store.
	 */
	public function check_product( $product_id ) {
		if ( $this->drafting || get_current_blog_id() <= 1 ) {
			return;
		}
		// Template demo stores carry sample catalogs; never flag them.
		if ( '' !== (string) get_option( 'saas_demo_template', '' ) ) {
			return;
		}
		$policy = self::policy();
		if ( empty( $policy['enabled'] ) ) {
			return;
		}
		$post = get_post( $product_id );
		if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
			return;
		}
		$sku  = (string) get_post_meta( $product_id, '_sku', true );
		$tags = wp_get_post_terms( $product_id, 'product_tag', array( 'fields' => 'names' ) );
		$cats = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'names' ) );
		$text = $post->post_title . ' ' . $post->post_content . ' ' . $post->post_excerpt . ' ' . $sku . ' ' . implode( ' ', is_array( $tags ) ? $tags : array() );
		// An approved product stays approved until its content changes.
		$hash = md5( strtolower( $text ) . '|' . implode( ',', is_array( $cats ) ? $cats : array() ) );
		if ( $hash === (string) get_post_meta( $product_id, '_esm_compliance_approved', true ) ) {
			return;
		}
		$hit = self::scan( $text, is_array( $cats ) ? $cats : array(), $policy );
		if ( ! $hit ) {
			return;
		}
		global $wpdb;
		self::ensure_tables();
		$blog_id = get_current_blog_id();
		// One open flag per product: refresh it instead of duplicating.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$open = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM ' . self::table( self::FLAGS_TABLE ) . " WHERE blog_id = %d AND product_id = %d AND status IN ('flagged','appealed') ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
				$blog_id,
				$product_id
			)
		);
		$reason = sprintf(
			/* translators: 1: rule label 2: matched term 3: field */
			__( 'Detected restricted/regulated product: %1$s (matched "%2$s" in %3$s). Selling this category may be illegal or regulated and is not allowed on Shopeyai without approval.', 'ecommerce-saas-manager' ),
			$hit['label'],
			$hit['matched'],
			$hit['field']
		);
		$now = self::now_utc();
		if ( $open ) {
			$flag_id = (int) $open->id;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->update(
				self::table( self::FLAGS_TABLE ),
				array(
					'product_name' => $post->post_title,
					'rule_key'     => $hit['rule'],
					'rule_label'   => $hit['label'],
					'matched'      => $hit['matched'],
					'reason'       => $reason,
					'updated_at'   => $now,
				),
				array( 'id' => $flag_id )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->insert(
				self::table( self::FLAGS_TABLE ),
				array(
					'blog_id'         => $blog_id,
					'store_name'      => get_bloginfo( 'name' ),
					'store_url'       => home_url( '/' ),
					'product_id'      => $product_id,
					'product_name'    => $post->post_title,
					'rule_key'        => $hit['rule'],
					'rule_label'      => $hit['label'],
					'matched'         => $hit['matched'],
					'reason'          => $reason,
					'previous_status' => 'publish',
					'status'          => 'flagged',
					'created_at'      => $now,
					'updated_at'      => $now,
				)
			);
			$flag_id = (int) $wpdb->insert_id;
		}
		update_post_meta( $product_id, '_esm_compliance_flag_id', $flag_id );
		$this->audit( $flag_id, $blog_id, $product_id, 'flagged', $reason );

		if ( 'draft' === $policy['action'] ) {
			$this->drafting = true;
			wp_update_post(
				array(
					'ID'          => $product_id,
					'post_status' => 'draft',
				)
			);
			$this->drafting = false;
			$this->audit( $flag_id, $blog_id, $product_id, 'auto_draft', 'Product moved to Draft automatically.' );
		}
		$this->notify( $flag_id, $post, $reason, $policy );
	}

	/**
	 * Email owner + platform admin about a flag.
	 *
	 * @param int      $flag_id Flag id.
	 * @param \WP_Post $post    Product post.
	 * @param string   $reason  Reason text.
	 * @param array    $policy  Policy.
	 */
	private function notify( $flag_id, $post, $reason, $policy ) {
		$appeal_url = admin_url( 'admin.php?page=esm-security-flags' );
		$subject    = sprintf(
			/* translators: %s: product name */
			__( 'Security flag: "%s" moved to Draft', 'ecommerce-saas-manager' ),
			$post->post_title
		);
		$body = sprintf(
			/* translators: 1: product 2: store 3: reason 4: appeal URL */
			__( "Hello,\n\nOur system detected a restricted/regulated product on your store and moved it to Draft:\n\nProduct: %1\$s\nStore: %2\$s\nReason: %3\$s\n\nIf this product is legal for you to sell (for example you hold the required license), please send an appeal with your explanation and any documents note here:\n%4\$s\n\nOur team will review the appeal. Approved products are published again; rejected products stay in Draft.\n\nShopeyai Security", 'ecommerce-saas-manager' ),
			$post->post_title,
			get_bloginfo( 'name' ) . ' (' . home_url( '/' ) . ')',
			$reason,
			$appeal_url
		);
		if ( ! empty( $policy['notify_owner'] ) ) {
			$owner_email = (string) get_option( 'admin_email' );
			if ( is_email( $owner_email ) ) {
				wp_mail( $owner_email, $subject, $body );
			}
		}
		if ( ! empty( $policy['notify_admin'] ) ) {
			$admin_email = (string) get_site_option( 'admin_email' );
			if ( is_email( $admin_email ) ) {
				wp_mail(
					$admin_email,
					'[Shopeyai] ' . $subject,
					$body . "\n\nReview: " . network_admin_url( 'admin.php?page=saas-settings&tab=security-flags' )
				);
			}
		}
		$this->audit( $flag_id, get_current_blog_id(), (int) $post->ID, 'notified', 'Owner/admin notification sent.' );
	}

	/* ---------------------------------------------------------------
	 * Store owner: menu, notice, appeal
	 * ------------------------------------------------------------- */

	/**
	 * Store admin Security Flags menu (stores only).
	 */
	public function register_store_menu() {
		if ( get_current_blog_id() <= 1 || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		add_menu_page(
			__( 'Security Flags', 'ecommerce-saas-manager' ),
			__( 'Security Flags', 'ecommerce-saas-manager' ),
			'edit_products',
			'esm-security-flags',
			array( $this, 'render_store_page' ),
			'dashicons-shield',
			58
		);
	}

	/**
	 * Dashboard notice when the store has open flags.
	 */
	public function store_notice() {
		if ( get_current_blog_id() <= 1 || ! current_user_can( 'edit_products' ) ) {
			return;
		}
		global $wpdb;
		self::ensure_tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . self::table( self::FLAGS_TABLE ) . " WHERE blog_id = %d AND status IN ('flagged','appealed')", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
				get_current_blog_id()
			)
		);
		if ( $count > 0 ) {
			printf(
				'<div class="notice notice-error"><p><strong>%s</strong> %s <a href="%s">%s</a></p></div>',
				esc_html__( 'Security flag:', 'ecommerce-saas-manager' ),
				esc_html(
					sprintf(
						/* translators: %d: count */
						_n( '%d product was moved to Draft as restricted/regulated.', '%d products were moved to Draft as restricted/regulated.', $count, 'ecommerce-saas-manager' ),
						$count
					)
				),
				esc_url( admin_url( 'admin.php?page=esm-security-flags' ) ),
				esc_html__( 'Review and appeal', 'ecommerce-saas-manager' )
			);
		}
	}

	/**
	 * Owner flags list + appeal form.
	 */
	public function render_store_page() {
		if ( ! current_user_can( 'edit_products' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'ecommerce-saas-manager' ) );
		}
		global $wpdb;
		self::ensure_tables();
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$result = $this->query_flags( '', $search, $paged, get_current_blog_id() );
		echo '<div class="wrap"><h1>' . esc_html__( 'Security Flags', 'ecommerce-saas-manager' ) . '</h1>';
		echo '<p>' . esc_html__( 'Products below were detected as illegal, restricted or regulated and moved to Draft. Send an appeal with your explanation and documents note if you are licensed/allowed to sell the product.', 'ecommerce-saas-manager' ) . '</p>';
		$this->render_search_form( admin_url( 'admin.php' ), array( 'page' => 'esm-security-flags' ), $search );
		$this->render_flags_table( $result, false );
		$this->render_pagination( $result, admin_url( 'admin.php?page=esm-security-flags' ), $search );
		echo '</div>';
	}

	/* ---------------------------------------------------------------
	 * Platform admin: Settings > Security Flags
	 * ------------------------------------------------------------- */

	/**
	 * Policy settings + flags review + audit log.
	 */
	public function render_settings_tab() {
		if ( ! current_user_can( 'manage_network' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to manage security flags.', 'ecommerce-saas-manager' ) . '</p>';
			return;
		}
		self::maybe_migrate_legacy_times();
		$policy = self::policy();
		$labels = self::default_rules();
		?>
		<h2><?php esc_html_e( 'Security Flag Policy', 'ecommerce-saas-manager' ); ?></h2>
		<p><?php esc_html_e( 'When a store publishes or imports a product matching a rule below, the product is flagged and (per action) moved to Draft, the owner is emailed and can appeal. Approve restores the product to Published; reject keeps it in Draft.', 'ecommerce-saas-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=security-flags' ) ); ?>">
			<?php wp_nonce_field( 'esm_security_flag_policy' ); ?>
			<input type="hidden" name="esm_security_action" value="save_policy">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Detection', 'ecommerce-saas-manager' ); ?></th>
					<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $policy['enabled'] ); ?>> <?php esc_html_e( 'Enable product compliance detection', 'ecommerce-saas-manager' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Action on match', 'ecommerce-saas-manager' ); ?></th>
					<td>
						<select name="action">
							<option value="draft" <?php selected( $policy['action'], 'draft' ); ?>><?php esc_html_e( 'Move product to Draft + flag', 'ecommerce-saas-manager' ); ?></option>
							<option value="flag-only" <?php selected( $policy['action'], 'flag-only' ); ?>><?php esc_html_e( 'Flag only (keep published)', 'ecommerce-saas-manager' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Notifications', 'ecommerce-saas-manager' ); ?></th>
					<td>
						<label><input type="checkbox" name="notify_owner" value="1" <?php checked( $policy['notify_owner'] ); ?>> <?php esc_html_e( 'Email store owner', 'ecommerce-saas-manager' ); ?></label><br>
						<label><input type="checkbox" name="notify_admin" value="1" <?php checked( $policy['notify_admin'] ); ?>> <?php esc_html_e( 'Email platform admin', 'ecommerce-saas-manager' ); ?></label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="esm-allowlist"><?php esc_html_e( 'Allowlist phrases', 'ecommerce-saas-manager' ); ?></label></th>
					<td>
						<textarea id="esm-allowlist" name="allowlist" rows="3" class="large-text"><?php echo esc_textarea( $policy['allowlist'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Comma separated. These phrases are ignored before matching (e.g. toy gun, wine glass).', 'ecommerce-saas-manager' ); ?></p>
					</td>
				</tr>
			</table>
			<h3><?php esc_html_e( 'Rules', 'ecommerce-saas-manager' ); ?></h3>
			<table class="widefat striped">
				<thead><tr>
					<th><?php esc_html_e( 'Rule', 'ecommerce-saas-manager' ); ?></th>
					<th><?php esc_html_e( 'Keywords (title/description/SKU/tags)', 'ecommerce-saas-manager' ); ?></th>
					<th><?php esc_html_e( 'Category words', 'ecommerce-saas-manager' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $labels as $key => $rule ) : ?>
					<tr>
						<td>
							<label><input type="checkbox" name="rules[<?php echo esc_attr( $key ); ?>][enabled]" value="1" <?php checked( $policy['rules'][ $key ]['enabled'] ); ?>>
							<strong><?php echo esc_html( $rule['label'] ); ?></strong></label>
						</td>
						<td><textarea name="rules[<?php echo esc_attr( $key ); ?>][keywords]" rows="3" class="large-text"><?php echo esc_textarea( $policy['rules'][ $key ]['keywords'] ); ?></textarea></td>
						<td><textarea name="rules[<?php echo esc_attr( $key ); ?>][categories]" rows="3" class="large-text"><?php echo esc_textarea( $policy['rules'][ $key ]['categories'] ); ?></textarea></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php submit_button( __( 'Save policy', 'ecommerce-saas-manager' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'Product Flags', 'ecommerce-saas-manager' ); ?></h2>
		<?php
		$status = isset( $_GET['flag_status'] ) ? sanitize_key( wp_unslash( $_GET['flag_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		echo '<p>';
		foreach ( array_merge( array( '' => __( 'All', 'ecommerce-saas-manager' ) ), self::statuses() ) as $key => $label ) {
			printf(
				'<a href="%s"%s>%s</a> &nbsp; ',
				esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=security-flags' . ( '' !== $key ? '&flag_status=' . $key : '' ) ) ),
				$key === $status ? ' aria-current="page"><strong>' : '>',
				esc_html( $label ) . ( $key === $status ? '</strong>' : '' )
			);
		}
		echo '</p>';
		$this->render_search_form(
			network_admin_url( 'admin.php' ),
			array(
				'page'        => 'saas-settings',
				'tab'         => 'security-flags',
				'flag_status' => $status,
			),
			$search
		);
		$result = $this->query_flags( $status, $search, $paged, 0 );
		$this->render_flags_table( $result, true );
		$this->render_pagination( $result, network_admin_url( 'admin.php?page=saas-settings&tab=security-flags' . ( '' !== $status ? '&flag_status=' . $status : '' ) ), $search );
		$this->render_audit_log();
	}

	/**
	 * Audit log (latest 10).
	 */
	private function render_audit_log() {
		global $wpdb;
		self::ensure_tables();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table( self::AUDIT_TABLE ) . ' ORDER BY id DESC LIMIT 10' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
		echo '<h2>' . esc_html__( 'Audit Log', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Flag', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Store', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Product', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Action', 'ecommerce-saas-manager' ) . '</th><th>' . esc_html__( 'Detail', 'ecommerce-saas-manager' ) . '</th></tr></thead><tbody>';
		if ( empty( $rows ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No audit entries yet.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( (array) $rows as $row ) {
			printf(
				'<tr><td>%s</td><td>#%d</td><td>%d</td><td>%d</td><td>%s</td><td>%s</td></tr>',
				esc_html( self::format_site_time( $row->created_at ) ),
				(int) $row->flag_id,
				(int) $row->blog_id,
				(int) $row->product_id,
				esc_html( $row->action ),
				esc_html( $row->detail )
			);
		}
		echo '</tbody></table>';
	}

	/* ---------------------------------------------------------------
	 * Shared list rendering
	 * ------------------------------------------------------------- */

	/**
	 * Query flags with status/search/blog filters, 10 per page.
	 *
	 * @param string $status  Status filter or ''.
	 * @param string $search  Search text.
	 * @param int    $page    Page.
	 * @param int    $blog_id Store filter (0 = all).
	 * @return array{rows:array,total:int,page:int,pages:int}
	 */
	private function query_flags( $status, $search, $page, $blog_id ) {
		global $wpdb;
		self::ensure_tables();
		$table = self::table( self::FLAGS_TABLE );
		$where = array( '1=1' );
		$args  = array();
		if ( isset( self::statuses()[ $status ] ) ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		if ( $blog_id > 0 ) {
			$where[] = 'blog_id = %d';
			$args[]  = $blog_id;
		}
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '(product_name LIKE %s OR store_name LIKE %s OR rule_label LIKE %s OR matched LIKE %s OR reason LIKE %s)';
			$args    = array_merge( $args, array( $like, $like, $like, $like, $like ) );
		}
		$where_sql = implode( ' AND ', $where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal where.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}", $args ) );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$page  = min( $pages, max( 1, (int) $page ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal where.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( self::PER_PAGE, ( $page - 1 ) * self::PER_PAGE ) ) ) );
		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
			'page'  => $page,
			'pages' => $pages,
		);
	}

	/**
	 * Search form.
	 *
	 * @param string $action Base action URL.
	 * @param array  $hidden Hidden fields.
	 * @param string $search Current search.
	 */
	private function render_search_form( $action, $hidden, $search ) {
		echo '<form method="get" action="' . esc_url( $action ) . '" style="margin:12px 0">';
		foreach ( $hidden as $name => $value ) {
			if ( '' !== (string) $value ) {
				printf( '<input type="hidden" name="%s" value="%s">', esc_attr( $name ), esc_attr( $value ) );
			}
		}
		printf(
			'<input type="search" name="s" value="%s" placeholder="%s"> <button class="button">%s</button>',
			esc_attr( $search ),
			esc_attr__( 'Search product, store, rule…', 'ecommerce-saas-manager' ),
			esc_html__( 'Search', 'ecommerce-saas-manager' )
		);
		echo '</form>';
	}

	/**
	 * Pagination links.
	 *
	 * @param array  $result Query result.
	 * @param string $base   Base URL.
	 * @param string $search Search text.
	 */
	private function render_pagination( $result, $base, $search ) {
		if ( $result['total'] > 0 ) {
			$from = ( $result['page'] - 1 ) * self::PER_PAGE + 1;
			$to   = min( $result['total'], $result['page'] * self::PER_PAGE );
			printf(
				'<p>%s</p>',
				esc_html(
					sprintf(
						/* translators: 1: from 2: to 3: total */
						__( 'Showing %1$d–%2$d of %3$d flags', 'ecommerce-saas-manager' ),
						$from,
						$to,
						$result['total']
					)
				)
			);
		}
		if ( $result['pages'] > 1 ) {
			echo '<p>';
			for ( $i = 1; $i <= $result['pages']; $i++ ) {
				$url = add_query_arg(
					array_filter(
						array(
							'paged' => $i,
							's'     => $search,
						)
					),
					$base
				);
				printf(
					'<a class="button%s" href="%s">%d</a> ',
					$i === $result['page'] ? ' button-primary' : '',
					esc_url( $url ),
					$i
				);
			}
			echo '</p>';
		}
	}

	/**
	 * Flags table; admin view gets review actions, owner view the
	 * appeal form.
	 *
	 * @param array $result Query result.
	 * @param bool  $admin  Platform admin view.
	 */
	private function render_flags_table( $result, $admin ) {
		$statuses = self::statuses();
		echo '<table class="widefat striped"><thead><tr>';
		foreach ( array( __( 'Product', 'ecommerce-saas-manager' ), __( 'Store', 'ecommerce-saas-manager' ), __( 'Rule / reason', 'ecommerce-saas-manager' ), __( 'Status', 'ecommerce-saas-manager' ), __( 'Appeal', 'ecommerce-saas-manager' ), __( 'Action', 'ecommerce-saas-manager' ) ) as $heading ) {
			echo '<th>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $result['rows'] ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No product flags found.', 'ecommerce-saas-manager' ) . '</td></tr>';
		}
		foreach ( $result['rows'] as $row ) {
			echo '<tr>';
			printf( '<td><strong>%s</strong><br><small>#%d · %s</small></td>', esc_html( $row->product_name ), (int) $row->product_id, esc_html( self::format_site_time( $row->created_at ) ) );
			printf( '<td>%s<br><small>%s</small></td>', esc_html( $row->store_name ), esc_html( $row->store_url ) );
			printf( '<td><strong>%s</strong> (%s)<br><small>%s</small></td>', esc_html( $row->rule_label ), esc_html( $row->matched ), esc_html( $row->reason ) );
			printf( '<td>%s</td>', esc_html( isset( $statuses[ $row->status ] ) ? $statuses[ $row->status ] : $row->status ) );
			echo '<td>';
			if ( ! empty( $row->appeal_text ) ) {
				echo esc_html( $row->appeal_text );
				if ( ! empty( $row->appeal_docs ) ) {
					echo '<br><small>' . esc_html__( 'Documents:', 'ecommerce-saas-manager' ) . ' ' . esc_html( $row->appeal_docs ) . '</small>';
				}
			} else {
				echo '—';
			}
			if ( ! empty( $row->review_note ) ) {
				echo '<br><small>' . esc_html__( 'Review:', 'ecommerce-saas-manager' ) . ' ' . esc_html( $row->review_note ) . '</small>';
			}
			echo '</td><td>';
			if ( $admin && in_array( $row->status, array( 'flagged', 'appealed' ), true ) ) {
				?>
				<form method="post" action="<?php echo esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=security-flags' ) ); ?>">
					<?php wp_nonce_field( 'esm_security_flag_review' ); ?>
					<input type="hidden" name="esm_security_action" value="review">
					<input type="hidden" name="flag_id" value="<?php echo (int) $row->id; ?>">
					<input type="text" name="review_note" placeholder="<?php esc_attr_e( 'Review note (optional)', 'ecommerce-saas-manager' ); ?>" style="width:100%;margin-bottom:6px">
					<button class="button button-primary" name="decision" value="approved"><?php esc_html_e( 'Approve & publish', 'ecommerce-saas-manager' ); ?></button>
					<button class="button" name="decision" value="rejected"><?php esc_html_e( 'Reject (keep draft)', 'ecommerce-saas-manager' ); ?></button>
				</form>
				<?php
			} elseif ( ! $admin && in_array( $row->status, array( 'flagged', 'rejected' ), true ) ) {
				?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin.php?page=esm-security-flags' ) ); ?>">
					<?php wp_nonce_field( 'esm_security_flag_appeal' ); ?>
					<input type="hidden" name="esm_security_action" value="appeal">
					<input type="hidden" name="flag_id" value="<?php echo (int) $row->id; ?>">
					<textarea name="appeal_text" rows="3" required placeholder="<?php esc_attr_e( 'Why is this product legal for you to sell?', 'ecommerce-saas-manager' ); ?>" style="width:100%"></textarea>
					<input type="text" name="appeal_docs" placeholder="<?php esc_attr_e( 'Documents note / license number / link', 'ecommerce-saas-manager' ); ?>" style="width:100%;margin:6px 0">
					<button class="button button-primary"><?php esc_html_e( 'Send appeal', 'ecommerce-saas-manager' ); ?></button>
				</form>
				<?php
			} else {
				echo '—';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/* ---------------------------------------------------------------
	 * Actions: policy save, appeal, review
	 * ------------------------------------------------------------- */

	/**
	 * Handle POST actions (policy / appeal / review).
	 */
	public function handle_admin_actions() {
		if ( empty( $_POST['esm_security_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified per action below.
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['esm_security_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified per action below.
		global $wpdb;
		self::ensure_tables();

		if ( 'save_policy' === $action ) {
			if ( ! current_user_can( 'manage_network' ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'esm_security_flag_policy' ) ) {
				return;
			}
			$policy = self::default_policy();
			$policy['enabled']      = empty( $_POST['enabled'] ) ? 0 : 1;
			$policy['notify_owner'] = empty( $_POST['notify_owner'] ) ? 0 : 1;
			$policy['notify_admin'] = empty( $_POST['notify_admin'] ) ? 0 : 1;
			$policy['action']       = isset( $_POST['action'] ) && 'flag-only' === sanitize_key( wp_unslash( $_POST['action'] ) ) ? 'flag-only' : 'draft';
			$policy['allowlist']    = isset( $_POST['allowlist'] ) ? sanitize_textarea_field( wp_unslash( $_POST['allowlist'] ) ) : '';
			$posted_rules           = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitized per field below.
			foreach ( $policy['rules'] as $key => $rule ) {
				$posted = isset( $posted_rules[ $key ] ) && is_array( $posted_rules[ $key ] ) ? $posted_rules[ $key ] : array();
				$policy['rules'][ $key ] = array(
					'enabled'    => empty( $posted['enabled'] ) ? 0 : 1,
					'keywords'   => isset( $posted['keywords'] ) ? sanitize_textarea_field( $posted['keywords'] ) : '',
					'categories' => isset( $posted['categories'] ) ? sanitize_textarea_field( $posted['categories'] ) : '',
				);
			}
			update_site_option( self::OPTION, $policy );
			$this->audit( 0, 0, 0, 'policy_saved', 'Security flag policy updated.' );
			wp_safe_redirect( network_admin_url( 'admin.php?page=saas-settings&tab=security-flags&updated=1' ) );
			exit;
		}

		if ( 'appeal' === $action ) {
			if ( get_current_blog_id() <= 1 || ! current_user_can( 'edit_products' ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'esm_security_flag_appeal' ) ) {
				return;
			}
			$flag_id = isset( $_POST['flag_id'] ) ? (int) $_POST['flag_id'] : 0;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$flag = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( self::FLAGS_TABLE ) . ' WHERE id = %d AND blog_id = %d', $flag_id, get_current_blog_id() ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
			if ( ! $flag ) {
				return;
			}
			$appeal = isset( $_POST['appeal_text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['appeal_text'] ) ) : '';
			$docs   = isset( $_POST['appeal_docs'] ) ? sanitize_text_field( wp_unslash( $_POST['appeal_docs'] ) ) : '';
			if ( '' === $appeal ) {
				return;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->update(
				self::table( self::FLAGS_TABLE ),
				array(
					'status'      => 'appealed',
					'appeal_text' => $appeal,
					'appeal_docs' => $docs,
					'appeal_at'   => self::now_utc(),
					'updated_at'  => self::now_utc(),
				),
				array( 'id' => $flag_id )
			);
			$this->audit( $flag_id, (int) $flag->blog_id, (int) $flag->product_id, 'appeal', $appeal );
			$admin_email = (string) get_site_option( 'admin_email' );
			if ( is_email( $admin_email ) ) {
				wp_mail(
					$admin_email,
					sprintf( '[Shopeyai] Appeal: "%s" (%s)', $flag->product_name, $flag->store_name ),
					$appeal . ( '' !== $docs ? "\n\nDocuments: " . $docs : '' ) . "\n\nReview: " . network_admin_url( 'admin.php?page=saas-settings&tab=security-flags&flag_status=appealed' )
				);
			}
			wp_safe_redirect( admin_url( 'admin.php?page=esm-security-flags&appealed=1' ) );
			exit;
		}

		if ( 'review' === $action ) {
			if ( ! current_user_can( 'manage_network' ) || ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'esm_security_flag_review' ) ) {
				return;
			}
			$flag_id  = isset( $_POST['flag_id'] ) ? (int) $_POST['flag_id'] : 0;
			$decision = isset( $_POST['decision'] ) && 'approved' === sanitize_key( wp_unslash( $_POST['decision'] ) ) ? 'approved' : 'rejected';
			$note     = isset( $_POST['review_note'] ) ? sanitize_text_field( wp_unslash( $_POST['review_note'] ) ) : '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$flag = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( self::FLAGS_TABLE ) . ' WHERE id = %d', $flag_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- internal table name.
			if ( ! $flag ) {
				return;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->update(
				self::table( self::FLAGS_TABLE ),
				array(
					'status'      => $decision,
					'review_note' => $note,
					'reviewed_by' => get_current_user_id(),
					'reviewed_at' => self::now_utc(),
					'updated_at'  => self::now_utc(),
				),
				array( 'id' => $flag_id )
			);
			if ( 'approved' === $decision && (int) $flag->blog_id > 1 ) {
				switch_to_blog( (int) $flag->blog_id );
				$post = get_post( (int) $flag->product_id );
				if ( $post ) {
					$sku  = (string) get_post_meta( $post->ID, '_sku', true );
					$tags = wp_get_post_terms( $post->ID, 'product_tag', array( 'fields' => 'names' ) );
					$cats = wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) );
					$text = $post->post_title . ' ' . $post->post_content . ' ' . $post->post_excerpt . ' ' . $sku . ' ' . implode( ' ', is_array( $tags ) ? $tags : array() );
					update_post_meta( $post->ID, '_esm_compliance_approved', md5( strtolower( $text ) . '|' . implode( ',', is_array( $cats ) ? $cats : array() ) ) );
					$this->drafting = true;
					wp_update_post(
						array(
							'ID'          => $post->ID,
							'post_status' => 'publish',
						)
					);
					$this->drafting = false;
				}
				$owner_email = (string) get_option( 'admin_email' );
				restore_current_blog();
				if ( is_email( $owner_email ) ) {
					wp_mail(
						$owner_email,
						sprintf( __( 'Appeal approved: "%s" is published again', 'ecommerce-saas-manager' ), $flag->product_name ),
						sprintf(
							/* translators: 1: product 2: note */
							__( "Hello,\n\nYour product \"%1\$s\" was approved and published again.%2\$s\n\nShopeyai Security", 'ecommerce-saas-manager' ),
							$flag->product_name,
							'' !== $note ? "\n\nNote: " . $note : ''
						)
					);
				}
			} elseif ( 'rejected' === $decision && (int) $flag->blog_id > 1 ) {
				switch_to_blog( (int) $flag->blog_id );
				delete_post_meta( (int) $flag->product_id, '_esm_compliance_approved' );
				$owner_email = (string) get_option( 'admin_email' );
				restore_current_blog();
				if ( is_email( $owner_email ) ) {
					wp_mail(
						$owner_email,
						sprintf( __( 'Appeal rejected: "%s" stays in Draft', 'ecommerce-saas-manager' ), $flag->product_name ),
						sprintf(
							/* translators: 1: product 2: reason 3: note */
							__( "Hello,\n\nYour product \"%1\$s\" was not approved and stays in Draft.\nReason: %2\$s%3\$s\n\nPlease remove the product or send a new appeal with license/documents.\n\nShopeyai Security", 'ecommerce-saas-manager' ),
							$flag->product_name,
							$flag->reason,
							'' !== $note ? "\nNote: " . $note : ''
						)
					);
				}
			}
			$this->audit( $flag_id, (int) $flag->blog_id, (int) $flag->product_id, $decision, '' !== $note ? $note : $decision );
			wp_safe_redirect( network_admin_url( 'admin.php?page=saas-settings&tab=security-flags&reviewed=1' ) );
			exit;
		}
	}
}
