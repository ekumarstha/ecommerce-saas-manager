<?php
/**
 * Customer authentication service (Option A: per-site custom tables).
 *
 * Register, login, logout, sessions, email verification, password
 * reset, profile, addresses, account deletion and social-account
 * linking rules. Every method is scoped to one site (blog ID); a
 * session or token from one store can never authenticate another.
 *
 * Security properties:
 * - Passwords hashed with wp_hash_password(), verified with
 *   wp_check_password(); unknown emails verify against a dummy hash
 *   so failure timing does not enumerate accounts.
 * - Session/reset/verification tokens are 256-bit random values;
 *   only their SHA-256 hashes are stored. Plain SHA-256 is safe here
 *   because the tokens themselves are high-entropy, unlike passwords.
 * - Sessions use a host-only, HttpOnly, SameSite=Lax cookie whose
 *   name includes the blog ID (defense in depth on shared domains).
 * - Repeated login failures lock the account temporarily; credential
 *   failures always return the same generic error.
 * - Social accounts are never linked or created from an unverified
 *   provider email.
 *
 * Email sending itself arrives with the communication phase; this
 * service fires actions carrying the plain token for that phase:
 *   ecommerce_saas_manager_customer_verification_token
 *   ecommerce_saas_manager_customer_password_reset_token
 *
 * @package EcommerceSaasManager\Modules\Customers
 */

namespace EcommerceSaasManager\Modules\Customers;

use EcommerceSaasManager\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Customer auth service.
 */
class CustomerAuthService {

	/** Token purpose: email verification. */
	const PURPOSE_VERIFY_EMAIL = 'verify_email';

	/** Token purpose: password reset. */
	const PURPOSE_RESET_PASSWORD = 'reset_password';

	/** Verification token lifetime (seconds): 48 hours. */
	const VERIFY_TOKEN_LIFETIME = 172800;

	/** Password reset token lifetime (seconds): 1 hour. */
	const RESET_TOKEN_LIFETIME = 3600;

	/** Session lifetime without "remember me" (seconds): 2 days. */
	const SHORT_SESSION_LIFETIME = 172800;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Repositories by blog ID.
	 *
	 * @var CustomerRepository[]
	 */
	private $repositories = array();

	/**
	 * Constructor.
	 *
	 * @param Logger|null $logger Logger service.
	 */
	public function __construct( $logger = null ) {
		$this->logger = $logger;
	}

	// -----------------------------------------------------------------
	// Pure helpers (unit-testable, no WordPress dependency)
	// -----------------------------------------------------------------

	/**
	 * Normalize an email for storage/lookup.
	 *
	 * @param string $email Raw email.
	 * @return string Lowercase trimmed email.
	 */
	public static function normalize_email( $email ) {
		return strtolower( trim( (string) $email ) );
	}

	/**
	 * Password policy errors (empty array = acceptable).
	 *
	 * @param string $password Candidate password.
	 * @param int    $min_length Minimum length.
	 * @return string[] Error codes: too_short, needs_letter, needs_number.
	 */
	public static function password_errors( $password, $min_length = 8 ) {
		$password = (string) $password;
		$errors   = array();
		$length   = function_exists( 'mb_strlen' ) ? mb_strlen( $password ) : strlen( $password );

		if ( $length < max( 1, (int) $min_length ) ) {
			$errors[] = 'too_short';
		}
		if ( ! preg_match( '/[A-Za-z]/', $password ) ) {
			$errors[] = 'needs_letter';
		}
		if ( ! preg_match( '/[0-9]/', $password ) ) {
			$errors[] = 'needs_number';
		}

		return $errors;
	}

	/**
	 * Generate a 256-bit random token (hex).
	 *
	 * @return string 64 hex characters.
	 */
	public static function generate_token() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Hash a token for storage/comparison.
	 *
	 * @param string $token Plain token.
	 * @return string SHA-256 hex digest.
	 */
	public static function hash_token_value( $token ) {
		return hash( 'sha256', (string) $token );
	}

	/**
	 * Whether a token string has the expected shape.
	 *
	 * @param string $token Candidate token.
	 * @return bool
	 */
	public static function token_shape_is_valid( $token ) {
		return is_string( $token ) && 64 === strlen( $token ) && ctype_xdigit( $token );
	}

	/**
	 * Session cookie name for a site.
	 *
	 * @param int $blog_id Site ID.
	 * @return string
	 */
	public static function cookie_name( $blog_id ) {
		return 'esm_customer_' . max( 0, (int) $blog_id );
	}

	/**
	 * Whether an account is locked at a point in time.
	 *
	 * @param int|null $locked_until_ts Lock expiry timestamp.
	 * @param int      $now_ts Current timestamp.
	 * @return bool
	 */
	public static function is_locked_at( $locked_until_ts, $now_ts ) {
		return ! empty( $locked_until_ts ) && (int) $locked_until_ts > (int) $now_ts;
	}

	/**
	 * Lockout state after one more failed login.
	 *
	 * Reaching the attempt limit locks the account and resets the
	 * counter, so the customer gets fresh attempts after the lock.
	 *
	 * @param int $current_attempts Failures so far.
	 * @param int $max_attempts Limit before lockout.
	 * @param int $now_ts Current timestamp.
	 * @param int $lockout_minutes Lock duration.
	 * @return array {failed_attempts:int, locked:bool, locked_until_ts:int|null}
	 */
	public static function login_failure_state( $current_attempts, $max_attempts, $now_ts, $lockout_minutes ) {
		$attempts = max( 0, (int) $current_attempts ) + 1;

		if ( (int) $max_attempts > 0 && $attempts >= (int) $max_attempts ) {
			return array(
				'failed_attempts' => 0,
				'locked'          => true,
				'locked_until_ts' => (int) $now_ts + max( 1, (int) $lockout_minutes ) * 60,
			);
		}

		return array(
			'failed_attempts' => $attempts,
			'locked'          => false,
			'locked_until_ts' => null,
		);
	}

	/**
	 * Whether a single-use token is still valid.
	 *
	 * @param int      $expires_ts Expiry timestamp.
	 * @param int|null $used_at_ts Used timestamp (null = unused).
	 * @param int      $now_ts Current timestamp.
	 * @return bool
	 */
	public static function token_is_valid_at( $expires_ts, $used_at_ts, $now_ts ) {
		if ( ! empty( $used_at_ts ) ) {
			return false;
		}
		return (int) $expires_ts > (int) $now_ts;
	}

	/**
	 * Whether a session is still valid.
	 *
	 * @param int $expires_ts Expiry timestamp.
	 * @param int $now_ts Current timestamp.
	 * @return bool
	 */
	public static function session_is_valid_at( $expires_ts, $now_ts ) {
		return (int) $expires_ts > (int) $now_ts;
	}

	/**
	 * Fixed-window rate-limit decision.
	 *
	 * @param array|null $state Previous {count, window_start} or null.
	 * @param int        $now_ts Current timestamp.
	 * @param int        $limit Max events per window.
	 * @param int        $window_seconds Window length.
	 * @return array {allowed:bool, count:int, window_start:int, retry_after:int}
	 */
	public static function rate_limit_state( $state, $now_ts, $limit, $window_seconds ) {
		$now_ts         = (int) $now_ts;
		$limit          = max( 1, (int) $limit );
		$window_seconds = max( 1, (int) $window_seconds );

		if ( ! is_array( $state )
			|| empty( $state['window_start'] )
			|| ( $now_ts - (int) $state['window_start'] ) >= $window_seconds
		) {
			return array(
				'allowed'      => true,
				'count'        => 1,
				'window_start' => $now_ts,
				'retry_after'  => 0,
			);
		}

		$count = (int) $state['count'] + 1;
		if ( $count > $limit ) {
			return array(
				'allowed'      => false,
				'count'        => (int) $state['count'],
				'window_start' => (int) $state['window_start'],
				'retry_after'  => max( 1, $window_seconds - ( $now_ts - (int) $state['window_start'] ) ),
			);
		}

		return array(
			'allowed'      => true,
			'count'        => $count,
			'window_start' => (int) $state['window_start'],
			'retry_after'  => 0,
		);
	}

	// -----------------------------------------------------------------
	// Repository access
	// -----------------------------------------------------------------

	/**
	 * Repository bound to a site.
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return CustomerRepository
	 */
	public function repository( $blog_id = 0 ) {
		$blog_id = absint( $blog_id );
		if ( $blog_id <= 0 ) {
			$blog_id = get_current_blog_id();
		}
		if ( ! isset( $this->repositories[ $blog_id ] ) ) {
			$this->repositories[ $blog_id ] = new CustomerRepository( $blog_id );
		}
		return $this->repositories[ $blog_id ];
	}

	// -----------------------------------------------------------------
	// Registration / login / logout
	// -----------------------------------------------------------------

	/**
	 * Register a customer on a site.
	 *
	 * @param int   $blog_id Site ID (0 = current site).
	 * @param array $data {email, password, first_name, last_name, phone}
	 * @return array|\WP_Error {customer, verification_required, session_token, expires_at}
	 */
	public function register( $blog_id, $data ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		CustomerTables::maybe_install( $blog_id );

		$settings = CustomerSettings::get( $blog_id );
		if ( empty( $settings['allow_registration'] ) ) {
			return new \WP_Error(
				'esm_customer_registration_closed',
				__( 'Registration is currently closed for this store.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		$email = self::normalize_email( isset( $data['email'] ) ? $data['email'] : '' );
		if ( ! is_email( $email ) ) {
			return new \WP_Error(
				'esm_customer_invalid_email',
				__( 'Please enter a valid email address.', 'ecommerce-saas-manager' ),
				array( 'status' => 422 )
			);
		}

		$password = isset( $data['password'] ) ? (string) $data['password'] : '';
		$errors   = self::password_errors( $password, $settings['password_min_length'] );
		if ( $errors ) {
			return $this->password_policy_error( $errors, $settings['password_min_length'] );
		}

		$repository = $this->repository( $blog_id );
		if ( $repository->get_customer_by_email( $email ) ) {
			// Distinct code for internal handling; the REST layer maps
			// this to an enumeration-safe generic response.
			return new \WP_Error(
				'esm_customer_email_exists',
				__( 'Unable to register with these details.', 'ecommerce-saas-manager' ),
				array( 'status' => 422 )
			);
		}

		$first_name = isset( $data['first_name'] ) ? sanitize_text_field( (string) $data['first_name'] ) : '';
		$last_name  = isset( $data['last_name'] ) ? sanitize_text_field( (string) $data['last_name'] ) : '';

		$customer_id = $repository->insert_customer(
			array(
				'email'         => $email,
				'password_hash' => wp_hash_password( $password ),
				'first_name'    => $first_name,
				'last_name'     => $last_name,
				'display_name'  => trim( $first_name . ' ' . $last_name ),
				'phone'         => isset( $data['phone'] ) ? sanitize_text_field( (string) $data['phone'] ) : '',
				'status'        => 'active',
			)
		);
		if ( ! $customer_id ) {
			// Unique-email race: another request registered first.
			if ( $repository->get_customer_by_email( $email ) ) {
				return new \WP_Error(
					'esm_customer_email_exists',
					__( 'Unable to register with these details.', 'ecommerce-saas-manager' ),
					array( 'status' => 422 )
				);
			}
			return new \WP_Error(
				'esm_customer_registration_failed',
				__( 'Registration failed. Please try again.', 'ecommerce-saas-manager' ),
				array( 'status' => 500 )
			);
		}

		$customer = $repository->get_customer( $customer_id );
		$this->log_event( 'customer.registered', $blog_id, $customer_id );
		do_action( 'ecommerce_saas_manager_customer_registered', $blog_id, $customer );

		$verification_required = ! empty( $settings['require_email_verification'] );
		if ( $verification_required ) {
			$this->issue_token( $blog_id, $customer, self::PURPOSE_VERIFY_EMAIL, self::VERIFY_TOKEN_LIFETIME );
			return array(
				'customer'              => $customer,
				'verification_required' => true,
				'session_token'         => null,
				'expires_at'            => null,
			);
		}

		$session = $this->start_session( $blog_id, $customer, false );

		return array(
			'customer'              => $customer,
			'verification_required' => false,
			'session_token'         => $session['session_token'],
			'expires_at'            => $session['expires_at'],
		);
	}

	/**
	 * Log a customer in on a site.
	 *
	 * All credential failures return the same generic error; unknown
	 * emails verify against a dummy hash for timing parity.
	 *
	 * @param int    $blog_id Site ID (0 = current site).
	 * @param string $email Email address.
	 * @param string $password Plain password.
	 * @param bool   $remember Longer session when true.
	 * @param string $device Device label for the session record.
	 * @return array|\WP_Error {customer, session_token, expires_at}
	 */
	public function login( $blog_id, $email, $password, $remember = false, $device = '' ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		CustomerTables::maybe_install( $blog_id );

		$settings   = CustomerSettings::get( $blog_id );
		$repository = $this->repository( $blog_id );
		$customer   = $repository->get_customer_by_email( $email );
		$password   = (string) $password;

		if ( ! $customer ) {
			// Timing parity: one real verification, then generic fail.
			wp_check_password( $password, $this->dummy_password_hash() );
			$this->log_event( 'customer.login_failed', $blog_id, 0 );
			return $this->invalid_credentials_error();
		}

		$password_ok = wp_check_password( $password, $customer->password_hash );
		$now_ts      = $this->now_ts();
		$locked      = self::is_locked_at(
			$customer->locked_until ? strtotime( $customer->locked_until ) : null,
			$now_ts
		);

		if ( $locked ) {
			// Never extend a lock from further attempts (DoS guard).
			$this->log_event( 'customer.login_locked', $blog_id, (int) $customer->id );
			return $this->invalid_credentials_error();
		}

		if ( ! $password_ok ) {
			$state = self::login_failure_state(
				(int) $customer->failed_login_attempts,
				(int) $settings['max_login_attempts'],
				$now_ts,
				(int) $settings['lockout_minutes']
			);
			$repository->update_customer(
				$customer->id,
				array(
					'failed_login_attempts' => $state['failed_attempts'],
					'locked_until'          => $state['locked_until_ts'] ? $this->mysql_from_ts( $state['locked_until_ts'] ) : null,
				)
			);
			$this->log_event( 'customer.login_failed', $blog_id, (int) $customer->id );
			return $this->invalid_credentials_error();
		}

		if ( 'active' !== $customer->status ) {
			$this->log_event( 'customer.login_inactive', $blog_id, (int) $customer->id );
			return $this->invalid_credentials_error();
		}

		if ( ! empty( $settings['require_email_verification'] ) && empty( $customer->email_verified_at ) ) {
			// Credentials are proven, so this specific message is safe.
			return new \WP_Error(
				'esm_customer_email_not_verified',
				__( 'Please verify your email address before signing in.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		$update = array(
			'failed_login_attempts' => 0,
			'locked_until'          => null,
			'last_login_at'         => current_time( 'mysql' ),
		);
		if ( function_exists( 'wp_password_needs_rehash' ) && wp_password_needs_rehash( $customer->password_hash ) ) {
			$update['password_hash'] = wp_hash_password( $password );
		}
		$repository->update_customer( $customer->id, $update );
		$customer = $repository->get_customer( $customer->id );

		$session = $this->start_session( $blog_id, $customer, (bool) $remember, $device );
		$this->log_event( 'customer.login', $blog_id, (int) $customer->id );

		return array(
			'customer'      => $customer,
			'session_token' => $session['session_token'],
			'expires_at'    => $session['expires_at'],
		);
	}

	/**
	 * Log out: delete the session and clear the cookie.
	 *
	 * @param int         $blog_id Site ID (0 = current site).
	 * @param string|null $token Plain session token (null = cookie).
	 * @return bool
	 */
	public function logout( $blog_id = 0, $token = null ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		if ( null === $token ) {
			$token = $this->session_token_from_cookie( $blog_id );
		}

		if ( self::token_shape_is_valid( $token ) && CustomerTables::is_installed( $blog_id ) ) {
			$this->repository( $blog_id )->delete_session_by_token_hash( self::hash_token_value( $token ) );
		}

		$this->clear_session_cookie( $blog_id );

		return true;
	}

	/**
	 * Create a session for a customer and set the cookie.
	 *
	 * Used by login, registration auto-login and (later) social login.
	 *
	 * @param int    $blog_id Site ID.
	 * @param object $customer Customer row.
	 * @param bool   $remember Longer session when true.
	 * @param string $device Device label.
	 * @return array {session_token, expires_at, expires_ts}
	 */
	public function start_session( $blog_id, $customer, $remember = false, $device = '' ) {
		$blog_id  = $this->resolve_blog_id( $blog_id );
		$settings = CustomerSettings::get( $blog_id );

		$lifetime   = $remember
			? max( 1, (int) $settings['session_lifetime_days'] ) * DAY_IN_SECONDS
			: self::SHORT_SESSION_LIFETIME;
		$expires_ts = $this->now_ts() + $lifetime;
		$token      = self::generate_token();

		$this->repository( $blog_id )->insert_session(
			array(
				'customer_id' => (int) $customer->id,
				'token_hash'  => self::hash_token_value( $token ),
				'device'      => sanitize_text_field( (string) $device ),
				'ip_address'  => $this->client_ip(),
				'user_agent'  => isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 ) : '',
				'expires_at'  => $this->mysql_from_ts( $expires_ts ),
			)
		);

		// Cookie expiry is a real unix timestamp; the DB expiry above
		// is site-local wall time. Keep the two clocks separate.
		$this->set_session_cookie( $blog_id, $token, time() + $lifetime );

		return array(
			'session_token' => $token,
			'expires_at'    => $this->mysql_from_ts( $expires_ts ),
			'expires_ts'    => $expires_ts,
		);
	}

	/**
	 * Validate a plain session token on a site.
	 *
	 * @param int    $blog_id Site ID (0 = current site).
	 * @param string $token Plain session token.
	 * @return object|null Customer row, or null when invalid/expired.
	 */
	public function validate_session( $blog_id, $token ) {
		$blog_id = $this->resolve_blog_id( $blog_id );

		if ( ! self::token_shape_is_valid( $token ) || ! CustomerTables::is_installed( $blog_id ) ) {
			return null;
		}

		$repository = $this->repository( $blog_id );
		$session    = $repository->get_session_by_token_hash( self::hash_token_value( $token ) );
		if ( ! $session ) {
			return null;
		}

		if ( ! self::session_is_valid_at( strtotime( $session->expires_at ), $this->now_ts() ) ) {
			$repository->delete_session_by_token_hash( $session->token_hash );
			return null;
		}

		$customer = $repository->get_customer( $session->customer_id );
		if ( ! $customer || 'active' !== $customer->status ) {
			return null;
		}

		// Touch last-active at most every five minutes.
		$last_active_ts = $session->last_active_at ? strtotime( $session->last_active_at ) : 0;
		if ( $this->now_ts() - $last_active_ts > 300 ) {
			$repository->touch_session( $session->id );
		}

		return $customer;
	}

	/**
	 * Currently signed-in customer for a site (from the cookie).
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return object|null
	 */
	public function current_customer( $blog_id = 0 ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		$token   = $this->session_token_from_cookie( $blog_id );

		return '' !== $token ? $this->validate_session( $blog_id, $token ) : null;
	}

	/**
	 * Whether a customer has a linked social (Google) account.
	 * A linked social account means the provider verified the
	 * email at link/sign-in time, even when older rows never
	 * recorded email_verified_at.
	 *
	 * @param int $blog_id Site ID.
	 * @param int $customer_id Customer ID.
	 * @return bool
	 */
	public function customer_has_social_account( $blog_id, $customer_id ) {
		try {
			$accounts = $this->repository( $blog_id )->list_social_accounts( (int) $customer_id );
			return ! empty( $accounts );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Record email verification for a customer (provider-verified).
	 *
	 * @param int $blog_id Site ID.
	 * @param int $customer_id Customer ID.
	 */
	public function mark_customer_email_verified( $blog_id, $customer_id ) {
		try {
			$this->repository( $blog_id )->update_customer(
				(int) $customer_id,
				array( 'email_verified_at' => current_time( 'mysql' ) )
			);
		} catch ( \Throwable $e ) {
			return;
		}
	}

	// -----------------------------------------------------------------
	// Email verification / password reset
	// -----------------------------------------------------------------

	/**
	 * Request an email-verification token. Always succeeds outwardly
	 * (no account enumeration); the token is delivered through the
	 * ecommerce_saas_manager_customer_verification_token action.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $email Email address.
	 * @return bool Always true.
	 */
	public function request_email_verification( $blog_id, $email ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		CustomerTables::maybe_install( $blog_id );

		$customer = $this->repository( $blog_id )->get_customer_by_email( $email );
		if ( $customer && 'active' === $customer->status && empty( $customer->email_verified_at ) ) {
			$this->issue_token( $blog_id, $customer, self::PURPOSE_VERIFY_EMAIL, self::VERIFY_TOKEN_LIFETIME );
		}

		return true;
	}

	/**
	 * Verify an email with a single-use token.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $token Plain token.
	 * @return object|\WP_Error Customer row on success.
	 */
	public function verify_email( $blog_id, $token ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		$row     = $this->consume_token( $blog_id, $token, self::PURPOSE_VERIFY_EMAIL );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$repository = $this->repository( $blog_id );
		$repository->update_customer(
			$row->customer_id,
			array( 'email_verified_at' => current_time( 'mysql' ) )
		);
		$customer = $repository->get_customer( $row->customer_id );

		$this->log_event( 'customer.email_verified', $blog_id, (int) $row->customer_id );
		do_action( 'ecommerce_saas_manager_customer_email_verified', $blog_id, $customer );

		return $customer;
	}

	/**
	 * Request a password-reset token. Always succeeds outwardly; the
	 * token is delivered through the
	 * ecommerce_saas_manager_customer_password_reset_token action.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $email Email address.
	 * @return bool Always true.
	 */
	public function request_password_reset( $blog_id, $email ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		CustomerTables::maybe_install( $blog_id );

		$customer = $this->repository( $blog_id )->get_customer_by_email( $email );
		if ( $customer && 'active' === $customer->status ) {
			$this->issue_token( $blog_id, $customer, self::PURPOSE_RESET_PASSWORD, self::RESET_TOKEN_LIFETIME );
		}

		return true;
	}

	/**
	 * Reset a password with a single-use token. All sessions are
	 * revoked and any lockout is cleared.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $token Plain token.
	 * @param string $new_password New password.
	 * @return true|\WP_Error
	 */
	public function reset_password( $blog_id, $token, $new_password ) {
		$blog_id  = $this->resolve_blog_id( $blog_id );
		$settings = CustomerSettings::get( $blog_id );

		$errors = self::password_errors( (string) $new_password, $settings['password_min_length'] );
		if ( $errors ) {
			return $this->password_policy_error( $errors, $settings['password_min_length'] );
		}

		$row = $this->consume_token( $blog_id, $token, self::PURPOSE_RESET_PASSWORD );
		if ( is_wp_error( $row ) ) {
			return $row;
		}

		$repository = $this->repository( $blog_id );
		$repository->update_customer(
			$row->customer_id,
			array(
				'password_hash'         => wp_hash_password( (string) $new_password ),
				'failed_login_attempts' => 0,
				'locked_until'          => null,
			)
		);
		$repository->delete_customer_sessions( $row->customer_id );

		$customer = $repository->get_customer( $row->customer_id );
		$this->log_event( 'customer.password_reset', $blog_id, (int) $row->customer_id );
		do_action( 'ecommerce_saas_manager_customer_password_reset', $blog_id, $customer );

		return true;
	}

	/**
	 * Change password for a signed-in customer. Other sessions are
	 * revoked; the current one can be kept.
	 *
	 * @param int    $blog_id Site ID.
	 * @param int    $customer_id Customer ID.
	 * @param string $current_password Current password.
	 * @param string $new_password New password.
	 * @param string $keep_token Plain session token to keep ('' = none).
	 * @return true|\WP_Error
	 */
	public function change_password( $blog_id, $customer_id, $current_password, $new_password, $keep_token = '' ) {
		$blog_id    = $this->resolve_blog_id( $blog_id );
		$repository = $this->repository( $blog_id );
		$customer   = $repository->get_customer( $customer_id );
		if ( ! $customer ) {
			return $this->invalid_credentials_error();
		}

		if ( ! wp_check_password( (string) $current_password, $customer->password_hash ) ) {
			return $this->invalid_credentials_error();
		}

		$settings = CustomerSettings::get( $blog_id );
		$errors   = self::password_errors( (string) $new_password, $settings['password_min_length'] );
		if ( $errors ) {
			return $this->password_policy_error( $errors, $settings['password_min_length'] );
		}

		$repository->update_customer(
			$customer_id,
			array( 'password_hash' => wp_hash_password( (string) $new_password ) )
		);
		$repository->delete_customer_sessions(
			$customer_id,
			self::token_shape_is_valid( $keep_token ) ? self::hash_token_value( $keep_token ) : ''
		);

		$this->log_event( 'customer.password_changed', $blog_id, (int) $customer_id );

		return true;
	}

	// -----------------------------------------------------------------
	// Profile / addresses / deletion / status
	// -----------------------------------------------------------------

	/**
	 * Update profile fields. Email changes are intentionally not
	 * supported here (they need re-verification; later phase).
	 *
	 * @param int   $blog_id Site ID.
	 * @param int   $customer_id Customer ID.
	 * @param array $data {first_name, last_name, display_name, phone}
	 * @return object|\WP_Error Updated customer row.
	 */
	public function update_profile( $blog_id, $customer_id, $data ) {
		$blog_id    = $this->resolve_blog_id( $blog_id );
		$repository = $this->repository( $blog_id );
		$customer   = $repository->get_customer( $customer_id );
		if ( ! $customer ) {
			return new \WP_Error(
				'esm_customer_not_found',
				__( 'Customer not found.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}

		$update = array();
		foreach ( array( 'first_name', 'last_name', 'display_name', 'phone' ) as $field ) {
			if ( array_key_exists( $field, (array) $data ) ) {
				$update[ $field ] = sanitize_text_field( (string) $data[ $field ] );
			}
		}
		if ( isset( $update['display_name'] ) && '' === $update['display_name'] ) {
			$first = isset( $update['first_name'] ) ? $update['first_name'] : $customer->first_name;
			$last  = isset( $update['last_name'] ) ? $update['last_name'] : $customer->last_name;
			$update['display_name'] = trim( $first . ' ' . $last );
		}

		if ( $update ) {
			$repository->update_customer( $customer_id, $update );
		}

		return $repository->get_customer( $customer_id );
	}

	/**
	 * Create or update a saved address.
	 *
	 * @param int   $blog_id Site ID.
	 * @param int   $customer_id Customer ID.
	 * @param array $data Address fields.
	 * @param int   $address_id Existing address ID (0 = create).
	 * @return object|\WP_Error Saved address row.
	 */
	public function save_address( $blog_id, $customer_id, $data, $address_id = 0 ) {
		$blog_id    = $this->resolve_blog_id( $blog_id );
		$repository = $this->repository( $blog_id );

		if ( ! CustomerSettings::is_enabled( 'saved_addresses', $blog_id ) ) {
			return new \WP_Error(
				'esm_customer_addresses_disabled',
				__( 'Saved addresses are not enabled for this store.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		$type = isset( $data['type'] ) ? sanitize_key( (string) $data['type'] ) : 'billing';
		if ( ! in_array( $type, array( 'billing', 'shipping' ), true ) ) {
			$type = 'billing';
		}

		$clean = array(
			'customer_id' => absint( $customer_id ),
			'type'        => $type,
			'first_name'  => isset( $data['first_name'] ) ? sanitize_text_field( (string) $data['first_name'] ) : '',
			'last_name'   => isset( $data['last_name'] ) ? sanitize_text_field( (string) $data['last_name'] ) : '',
			'company'     => isset( $data['company'] ) ? sanitize_text_field( (string) $data['company'] ) : '',
			'address_1'   => isset( $data['address_1'] ) ? sanitize_text_field( (string) $data['address_1'] ) : '',
			'address_2'   => isset( $data['address_2'] ) ? sanitize_text_field( (string) $data['address_2'] ) : '',
			'city'        => isset( $data['city'] ) ? sanitize_text_field( (string) $data['city'] ) : '',
			'state'       => isset( $data['state'] ) ? sanitize_text_field( (string) $data['state'] ) : '',
			'postcode'    => isset( $data['postcode'] ) ? sanitize_text_field( (string) $data['postcode'] ) : '',
			'country'     => isset( $data['country'] ) ? strtoupper( substr( sanitize_text_field( (string) $data['country'] ), 0, 2 ) ) : '',
			'phone'       => isset( $data['phone'] ) ? sanitize_text_field( (string) $data['phone'] ) : '',
			'email'       => isset( $data['email'] ) ? sanitize_email( (string) $data['email'] ) : '',
			'is_default'  => ! empty( $data['is_default'] ) ? 1 : 0,
		);

		foreach ( array( 'first_name', 'address_1', 'city', 'postcode', 'country' ) as $required ) {
			if ( '' === $clean[ $required ] ) {
				return new \WP_Error(
					'esm_customer_address_incomplete',
					__( 'Please complete the required address fields.', 'ecommerce-saas-manager' ),
					array( 'status' => 422 )
				);
			}
		}

		if ( absint( $address_id ) > 0 ) {
			if ( ! $repository->update_address( $customer_id, $address_id, $clean ) ) {
				return new \WP_Error(
					'esm_customer_address_not_found',
					__( 'Address not found.', 'ecommerce-saas-manager' ),
					array( 'status' => 404 )
				);
			}
			return $repository->get_address( $customer_id, $address_id );
		}

		$new_id = $repository->insert_address( $clean );
		if ( ! $new_id ) {
			return new \WP_Error(
				'esm_customer_address_failed',
				__( 'The address could not be saved. Please try again.', 'ecommerce-saas-manager' ),
				array( 'status' => 500 )
			);
		}

		return $repository->get_address( $customer_id, $new_id );
	}

	/**
	 * Delete a saved address.
	 *
	 * @param int $blog_id Site ID.
	 * @param int $customer_id Customer ID.
	 * @param int $address_id Address ID.
	 * @return true|\WP_Error
	 */
	public function delete_address( $blog_id, $customer_id, $address_id ) {
		$blog_id = $this->resolve_blog_id( $blog_id );

		if ( ! $this->repository( $blog_id )->delete_address( $customer_id, $address_id ) ) {
			return new \WP_Error(
				'esm_customer_address_not_found',
				__( 'Address not found.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}

		return true;
	}

	/**
	 * Delete the customer's account (privacy). Requires the password
	 * and the store's account_deletion setting. Orders remain as
	 * guest orders; the order map is removed.
	 *
	 * @param int    $blog_id Site ID.
	 * @param int    $customer_id Customer ID.
	 * @param string $password Current password.
	 * @return true|\WP_Error
	 */
	public function delete_account( $blog_id, $customer_id, $password ) {
		$blog_id    = $this->resolve_blog_id( $blog_id );
		$repository = $this->repository( $blog_id );
		$customer   = $repository->get_customer( $customer_id );
		if ( ! $customer ) {
			return $this->invalid_credentials_error();
		}

		if ( ! CustomerSettings::is_enabled( 'account_deletion', $blog_id ) ) {
			return new \WP_Error(
				'esm_customer_deletion_disabled',
				__( 'Account deletion is not enabled for this store. Please contact the store.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		if ( ! wp_check_password( (string) $password, $customer->password_hash ) ) {
			return $this->invalid_credentials_error();
		}

		$order_ids = $repository->list_customer_order_ids( $customer_id, 200, 0 );
		// Collect every mapped order ID for the bridge cleanup action.
		$total = $repository->count_customer_orders( $customer_id );
		for ( $offset = 200; $offset < $total; $offset += 200 ) {
			$order_ids = array_merge( $order_ids, $repository->list_customer_order_ids( $customer_id, 200, $offset ) );
		}

		$repository->delete_customer( $customer_id );
		$this->clear_session_cookie( $blog_id );

		$this->log_event( 'customer.deleted', $blog_id, (int) $customer_id );
		do_action( 'ecommerce_saas_manager_customer_deleted', $blog_id, (int) $customer_id, $order_ids );

		return true;
	}

	/**
	 * Activate/deactivate a customer (admin action). Deactivation
	 * revokes all sessions immediately.
	 *
	 * @param int    $blog_id Site ID.
	 * @param int    $customer_id Customer ID.
	 * @param string $status active|inactive.
	 * @return true|\WP_Error
	 */
	public function set_customer_status( $blog_id, $customer_id, $status ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		$status  = sanitize_key( (string) $status );
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			return new \WP_Error(
				'esm_customer_invalid_status',
				__( 'Invalid customer status.', 'ecommerce-saas-manager' ),
				array( 'status' => 422 )
			);
		}

		$repository = $this->repository( $blog_id );
		if ( ! $repository->get_customer( $customer_id ) ) {
			return new \WP_Error(
				'esm_customer_not_found',
				__( 'Customer not found.', 'ecommerce-saas-manager' ),
				array( 'status' => 404 )
			);
		}

		$repository->update_customer( $customer_id, array( 'status' => $status ) );
		if ( 'inactive' === $status ) {
			$repository->delete_customer_sessions( $customer_id );
		}

		$customer = $repository->get_customer( $customer_id );
		$this->log_event( 'customer.status_changed', $blog_id, (int) $customer_id );
		do_action( 'ecommerce_saas_manager_customer_status_changed', $blog_id, $customer, $status );

		return true;
	}

	// -----------------------------------------------------------------
	// Social account linking (storage + rules; OAuth flows later)
	// -----------------------------------------------------------------

	/**
	 * Providers that may be linked.
	 *
	 * @return string[]
	 */
	public static function social_providers() {
		return array( 'google', 'apple', 'facebook', 'microsoft' );
	}

	/**
	 * Link a provider account to a signed-in customer.
	 *
	 * @param int    $blog_id Site ID.
	 * @param int    $customer_id Customer ID.
	 * @param string $provider Provider key.
	 * @param string $provider_user_id Provider-side user ID.
	 * @param string $email Provider email (may be empty).
	 * @return object|\WP_Error Social account row.
	 */
	public function link_social_account( $blog_id, $customer_id, $provider, $provider_user_id, $email = '' ) {
		$blog_id  = $this->resolve_blog_id( $blog_id );
		$provider = sanitize_key( (string) $provider );

		if ( ! in_array( $provider, self::social_providers(), true ) || '' === trim( (string) $provider_user_id ) ) {
			return new \WP_Error(
				'esm_customer_social_invalid',
				__( 'This sign-in provider is not supported.', 'ecommerce-saas-manager' ),
				array( 'status' => 422 )
			);
		}

		$repository = $this->repository( $blog_id );
		$existing   = $repository->get_social_account( $provider, $provider_user_id );
		if ( $existing ) {
			if ( (int) $existing->customer_id === absint( $customer_id ) ) {
				return $existing;
			}
			return new \WP_Error(
				'esm_customer_social_in_use',
				__( 'This sign-in account is already linked to another customer.', 'ecommerce-saas-manager' ),
				array( 'status' => 409 )
			);
		}

		$id = $repository->insert_social_account(
			array(
				'customer_id'      => absint( $customer_id ),
				'provider'         => $provider,
				'provider_user_id' => sanitize_text_field( (string) $provider_user_id ),
				'email'            => sanitize_email( (string) $email ),
			)
		);
		if ( ! $id ) {
			return new \WP_Error(
				'esm_customer_social_failed',
				__( 'The account could not be linked. Please try again.', 'ecommerce-saas-manager' ),
				array( 'status' => 500 )
			);
		}

		return $repository->get_social_account( $provider, $provider_user_id );
	}

	/**
	 * Resolve a provider sign-in to a customer (for the future OAuth
	 * phase). Rules:
	 * - Known provider account → its customer.
	 * - Verified provider email matching a customer → link + return.
	 * - Verified provider email, no customer → create + link (when
	 *   registration is open).
	 * - Unverified provider email → never link or create.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $provider Provider key.
	 * @param string $provider_user_id Provider-side user ID.
	 * @param string $email Provider email.
	 * @param bool   $email_verified Provider verified the email.
	 * @param array  $profile {first_name, last_name} for new accounts.
	 * @return object|\WP_Error Customer row.
	 */
	public function resolve_social_customer( $blog_id, $provider, $provider_user_id, $email, $email_verified, $profile = array() ) {
		$blog_id    = $this->resolve_blog_id( $blog_id );
		$provider   = sanitize_key( (string) $provider );
		$repository = $this->repository( $blog_id );
		CustomerTables::maybe_install( $blog_id );

		if ( ! in_array( $provider, self::social_providers(), true ) || '' === trim( (string) $provider_user_id ) ) {
			return new \WP_Error(
				'esm_customer_social_invalid',
				__( 'This sign-in provider is not supported.', 'ecommerce-saas-manager' ),
				array( 'status' => 422 )
			);
		}

		$existing = $repository->get_social_account( $provider, $provider_user_id );
		if ( $existing ) {
			$customer = $repository->get_customer( $existing->customer_id );
			if ( $customer && 'active' === $customer->status ) {
				// ROOT CAUSE (2026-12-15): customers linked to Google
				// before v1.20.73 kept email_verified_at = NULL, so the
				// WP/Woo session bridge self-heal skipped them forever:
				// header showed the SaaS avatar, My Account showed the
				// login form. The provider verified this email in the
				// callback; backfill the flag on every social sign-in.
				if ( $email_verified && empty( $customer->email_verified_at ) ) {
					$repository->update_customer( $customer->id, array( 'email_verified_at' => current_time( 'mysql' ) ) );
					$customer = $repository->get_customer( $customer->id );
				}
				return $customer;
			}
			return $this->invalid_credentials_error();
		}

		$email = self::normalize_email( $email );
		if ( ! $email_verified || ! is_email( $email ) ) {
			// Never link or create an account from an unverified email.
			return new \WP_Error(
				'esm_customer_social_unverified_email',
				__( 'We could not verify your email with this provider. Please sign in with your email and password.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		$customer = $repository->get_customer_by_email( $email );
		if ( $customer ) {
			if ( 'active' !== $customer->status ) {
				return $this->invalid_credentials_error();
			}
			$linked = $this->link_social_account( $blog_id, $customer->id, $provider, $provider_user_id, $email );
			if ( ! is_wp_error( $linked ) && empty( $customer->email_verified_at ) ) {
				// Provider verified this email; record it so the
				// WP/Woo session bridge may claim the identity.
				$repository->update_customer( $customer->id, array( 'email_verified_at' => current_time( 'mysql' ) ) );
				$customer = $repository->get_customer( $customer->id );
			}
			return is_wp_error( $linked ) ? $linked : $customer;
		}

		if ( ! CustomerSettings::is_enabled( 'allow_registration', $blog_id ) ) {
			return new \WP_Error(
				'esm_customer_registration_closed',
				__( 'Registration is currently closed for this store.', 'ecommerce-saas-manager' ),
				array( 'status' => 403 )
			);
		}

		$first_name  = isset( $profile['first_name'] ) ? sanitize_text_field( (string) $profile['first_name'] ) : '';
		$last_name   = isset( $profile['last_name'] ) ? sanitize_text_field( (string) $profile['last_name'] ) : '';
		$customer_id = $repository->insert_customer(
			array(
				'email'             => $email,
				// Random unusable password; reset flow can set a real one.
				'password_hash'     => wp_hash_password( self::generate_token() ),
				'first_name'        => $first_name,
				'last_name'         => $last_name,
				'display_name'      => trim( $first_name . ' ' . $last_name ),
				'status'            => 'active',
				'email_verified_at' => current_time( 'mysql' ),
			)
		);
		if ( ! $customer_id ) {
			return new \WP_Error(
				'esm_customer_registration_failed',
				__( 'Registration failed. Please try again.', 'ecommerce-saas-manager' ),
				array( 'status' => 500 )
			);
		}

		$customer = $repository->get_customer( $customer_id );
		$this->link_social_account( $blog_id, $customer_id, $provider, $provider_user_id, $email );
		$this->log_event( 'customer.registered_social', $blog_id, (int) $customer_id );
		do_action( 'ecommerce_saas_manager_customer_registered', $blog_id, $customer );

		return $customer;
	}

	// -----------------------------------------------------------------
	// Formatting
	// -----------------------------------------------------------------

	/**
	 * Public customer shape (never includes the password hash).
	 *
	 * @param object $customer Customer row.
	 * @return array
	 */
	public function format_customer( $customer ) {
		return array(
			'id'             => (int) $customer->id,
			'email'          => $customer->email,
			'first_name'     => $customer->first_name,
			'last_name'      => $customer->last_name,
			'display_name'   => $customer->display_name,
			'phone'          => $customer->phone,
			'status'         => $customer->status,
			'email_verified' => ! empty( $customer->email_verified_at ),
			'created_at'     => $customer->created_at,
			'last_login_at'  => $customer->last_login_at,
		);
	}

	/**
	 * Public address shape.
	 *
	 * @param object $address Address row.
	 * @return array
	 */
	public function format_address( $address ) {
		return array(
			'id'         => (int) $address->id,
			'type'       => $address->type,
			'first_name' => $address->first_name,
			'last_name'  => $address->last_name,
			'company'    => $address->company,
			'address_1'  => $address->address_1,
			'address_2'  => $address->address_2,
			'city'       => $address->city,
			'state'      => $address->state,
			'postcode'   => $address->postcode,
			'country'    => $address->country,
			'phone'      => $address->phone,
			'email'      => $address->email,
			'is_default' => (bool) $address->is_default,
		);
	}

	// -----------------------------------------------------------------
	// Cookies / rate limiting / misc
	// -----------------------------------------------------------------

	/**
	 * Set the host-only session cookie for a site.
	 *
	 * No Domain attribute is set, so the cookie is bound to the exact
	 * store host and never sent to other stores or the main site.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $token Plain session token.
	 * @param int    $expires_ts Cookie expiry timestamp.
	 * @return bool
	 */
	public function set_session_cookie( $blog_id, $token, $expires_ts ) {
		if ( headers_sent() ) {
			return false;
		}

		$path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';

		return setcookie(
			self::cookie_name( $blog_id ),
			$token,
			array(
				'expires'  => (int) $expires_ts,
				'path'     => $path,
				'domain'   => '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Clear the session cookie for a site.
	 *
	 * @param int $blog_id Site ID.
	 * @return bool
	 */
	public function clear_session_cookie( $blog_id ) {
		if ( isset( $_COOKIE[ self::cookie_name( $blog_id ) ] ) ) {
			unset( $_COOKIE[ self::cookie_name( $blog_id ) ] );
		}
		if ( headers_sent() ) {
			return false;
		}

		$path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';

		return setcookie(
			self::cookie_name( $blog_id ),
			'',
			array(
				'expires'  => time() - DAY_IN_SECONDS,
				'path'     => $path,
				'domain'   => '',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Plain session token from the request cookie ('' when absent).
	 *
	 * @param int $blog_id Site ID (0 = current site).
	 * @return string
	 */
	public function session_token_from_cookie( $blog_id = 0 ) {
		$blog_id = $this->resolve_blog_id( $blog_id );
		$name    = self::cookie_name( $blog_id );

		return isset( $_COOKIE[ $name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $name ] ) ) : '';
	}

	/**
	 * Fixed-window rate limit backed by a site transient.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $action Action key (login, register, ...).
	 * @param string $identifier Usually client IP, optionally + email.
	 * @param int    $limit Max events per window.
	 * @param int    $window_seconds Window length.
	 * @return array {allowed:bool, retry_after:int}
	 */
	public function rate_limit( $blog_id, $action, $identifier, $limit, $window_seconds ) {
		$key   = 'esm_cust_rl_' . md5( absint( $blog_id ) . '|' . sanitize_key( $action ) . '|' . (string) $identifier );
		$state = get_transient( $key );
		$next  = self::rate_limit_state( is_array( $state ) ? $state : null, time(), $limit, $window_seconds );

		set_transient(
			$key,
			array(
				'count'        => $next['count'],
				'window_start' => $next['window_start'],
			),
			max( 1, (int) $window_seconds )
		);

		return array(
			'allowed'     => $next['allowed'],
			'retry_after' => $next['retry_after'],
		);
	}

	/**
	 * Client IP for sessions/rate limits.
	 *
	 * Uses REMOTE_ADDR only; forwarded headers are spoofable unless a
	 * trusted proxy is configured (filterable for such setups).
	 *
	 * @return string
	 */
	public function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filter the client IP used for customer sessions/rate limits.
		 *
		 * @param string $ip Detected IP.
		 */
		return (string) apply_filters( 'ecommerce_saas_manager_customer_client_ip', $ip );
	}

	// -----------------------------------------------------------------
	// Internals
	// -----------------------------------------------------------------

	/**
	 * Resolve a blog ID argument (0 = current site).
	 *
	 * @param int $blog_id Site ID.
	 * @return int
	 */
	private function resolve_blog_id( $blog_id ) {
		$blog_id = absint( $blog_id );
		return $blog_id > 0 ? $blog_id : get_current_blog_id();
	}

	/**
	 * Current site-local timestamp (matches current_time('mysql')).
	 *
	 * @return int
	 */
	private function now_ts() {
		return current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- paired with mysql strings below.
	}

	/**
	 * MySQL datetime string for a site-local timestamp.
	 *
	 * @param int $timestamp Site-local timestamp.
	 * @return string
	 */
	private function mysql_from_ts( $timestamp ) {
		return gmdate( 'Y-m-d H:i:s', (int) $timestamp );
	}

	/**
	 * Issue a single-use token, invalidating older ones of the same
	 * purpose, and fire the delivery action with the plain token.
	 *
	 * @param int    $blog_id Site ID.
	 * @param object $customer Customer row.
	 * @param string $purpose Token purpose.
	 * @param int    $lifetime_seconds Token lifetime.
	 * @return string Plain token.
	 */
	private function issue_token( $blog_id, $customer, $purpose, $lifetime_seconds ) {
		$repository = $this->repository( $blog_id );
		$repository->delete_tokens_for( $customer->id, $purpose );

		$token = self::generate_token();
		$repository->insert_token(
			array(
				'customer_id' => (int) $customer->id,
				'purpose'     => $purpose,
				'token_hash'  => self::hash_token_value( $token ),
				'expires_at'  => $this->mysql_from_ts( $this->now_ts() + (int) $lifetime_seconds ),
			)
		);

		$hook = self::PURPOSE_VERIFY_EMAIL === $purpose
			? 'ecommerce_saas_manager_customer_verification_token'
			: 'ecommerce_saas_manager_customer_password_reset_token';

		/**
		 * Deliver a customer token (email phase hooks in here).
		 *
		 * @param int    $blog_id Site ID.
		 * @param object $customer Customer row.
		 * @param string $token Plain token (never stored or logged).
		 */
		do_action( $hook, $blog_id, $customer, $token );

		return $token;
	}

	/**
	 * Validate + consume a single-use token.
	 *
	 * @param int    $blog_id Site ID.
	 * @param string $token Plain token.
	 * @param string $purpose Token purpose.
	 * @return object|\WP_Error Token row on success.
	 */
	private function consume_token( $blog_id, $token, $purpose ) {
		$invalid = new \WP_Error(
			'esm_customer_token_invalid',
			__( 'This link is invalid or has expired. Please request a new one.', 'ecommerce-saas-manager' ),
			array( 'status' => 400 )
		);

		if ( ! self::token_shape_is_valid( $token ) || ! CustomerTables::is_installed( $blog_id ) ) {
			return $invalid;
		}

		$repository = $this->repository( $blog_id );
		$row        = $repository->get_token_by_hash( self::hash_token_value( $token ), $purpose );
		if ( ! $row ) {
			return $invalid;
		}

		$valid = self::token_is_valid_at(
			strtotime( $row->expires_at ),
			$row->used_at ? strtotime( $row->used_at ) : null,
			$this->now_ts()
		);
		if ( ! $valid ) {
			return $invalid;
		}

		$repository->mark_token_used( $row->id );

		return $row;
	}

	/**
	 * Dummy password hash for timing parity on unknown emails.
	 *
	 * Generated once and stored in a network option so verification
	 * cost matches a real account check.
	 *
	 * @return string
	 */
	private function dummy_password_hash() {
		$hash = get_site_option( 'ecommerce_saas_manager_dummy_password_hash', '' );
		if ( ! is_string( $hash ) || '' === $hash ) {
			$hash = wp_hash_password( self::generate_token() );
			update_site_option( 'ecommerce_saas_manager_dummy_password_hash', $hash );
		}
		return $hash;
	}

	/**
	 * Generic credential failure (no enumeration).
	 *
	 * @return \WP_Error
	 */
	private function invalid_credentials_error() {
		return new \WP_Error(
			'esm_customer_invalid_credentials',
			__( 'Invalid email or password.', 'ecommerce-saas-manager' ),
			array( 'status' => 401 )
		);
	}

	/**
	 * Password policy error with a helpful message.
	 *
	 * @param string[] $errors Error codes from password_errors().
	 * @param int      $min_length Minimum length.
	 * @return \WP_Error
	 */
	private function password_policy_error( $errors, $min_length ) {
		$messages = array();
		if ( in_array( 'too_short', $errors, true ) ) {
			/* translators: %d: minimum password length. */
			$messages[] = sprintf( __( 'Password must be at least %d characters long.', 'ecommerce-saas-manager' ), (int) $min_length );
		}
		if ( in_array( 'needs_letter', $errors, true ) ) {
			$messages[] = __( 'Password must contain at least one letter.', 'ecommerce-saas-manager' );
		}
		if ( in_array( 'needs_number', $errors, true ) ) {
			$messages[] = __( 'Password must contain at least one number.', 'ecommerce-saas-manager' );
		}

		return new \WP_Error(
			'esm_customer_weak_password',
			implode( ' ', $messages ),
			array( 'status' => 422 )
		);
	}

	/**
	 * Log a customer auth event (IDs only — never emails, passwords
	 * or tokens).
	 *
	 * @param string $event_type Event type.
	 * @param int    $blog_id Site ID.
	 * @param int    $customer_id Customer ID (0 = unknown).
	 */
	private function log_event( $event_type, $blog_id, $customer_id ) {
		if ( $this->logger ) {
			$this->logger->info(
				$event_type,
				'Customer auth event: ' . $event_type,
				array( 'customer_id' => (int) $customer_id ),
				absint( $blog_id )
			);
		}
	}
}
