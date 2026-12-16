<?php
/**
 * Newsletter system (v1.20.86).
 *
 * Platform setting (Network Admin > System Manager > Newsletter):
 * master on/off, security math question on/off, thank-you email
 * on/off, and the default motivational thank-you template applied
 * to every store. Each store gets its own Newsletter menu in the
 * store wp-admin: settings (on/off, heading, description, button,
 * thank-you subject/body override, owner notification) plus the
 * saved subscriber email list (search, delete, CSV export).
 *
 * Join flow: the footer newsletter form shows a security math
 * question (e.g. "3 + 4 = ?"). The answer is validated server-side
 * against a signed, expiring token; only a correct answer saves
 * the email (per-store table) and sends the thank-you email.
 *
 * @package EcommerceSaasManager\Modules\Newsletter
 */

namespace EcommerceSaasManager\Modules\Newsletter;

use EcommerceSaasManager\Modules\Email\EmailWrapper;
use EcommerceSaasManager\Modules\Provisioning\DemoSite;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Newsletter service: settings, subscribers, math check, emails.
 */
class NewsletterService {

	const PLATFORM_OPTION = 'esm_newsletter_platform';
	const STORE_OPTION    = 'esm_newsletter_store';
	const PAGE_SLUG       = 'saas-newsletter';
	const STORE_SLUG      = 'esm-newsletter';
	const TABLE_SUFFIX    = 'esm_newsletter_subscribers';

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ), 5 );
		add_action( 'admin_menu', array( $this, 'register_store_menu' ), 60 );
		add_action( 'admin_init', array( $this, 'handle_store_actions' ), 20 );
		add_action( 'admin_init', array( $this, 'handle_platform_actions' ), 20 );
		add_action( 'admin_post_esm_newsletter_export', array( $this, 'export_csv' ) );
		add_action( 'template_redirect', array( $this, 'maybe_unsubscribe' ), 5 );
		// Blocks render asks for the math challenge through this filter.
		add_filter( 'saas_newsletter_math_challenge', array( $this, 'math_challenge_filter' ) );
		add_filter( 'saas_newsletter_form_settings', array( $this, 'form_settings_filter' ) );
		// Main-site footer newsletter (theme form) delegates here:
		// math validation + platform subscriber save + thank-you.
		add_filter( 'esm_newsletter_subscribe_email', array( $this, 'subscribe_email_filter' ), 10, 5 );
		// Contact forms (all templates + main site) math captcha:
		// challenge supply + server-side verification.
		add_filter( 'saas_contact_math_challenge', array( $this, 'contact_challenge_filter' ) );
		add_filter( 'saas_contact_math_verify', array( $this, 'contact_verify_filter' ), 10, 3 );
		// Valid contact submissions email the store owner.
		add_action( 'saas_blocks_contact_submission', array( $this, 'handle_contact_submission' ), 10, 2 );
	}

	/* ---------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------- */

	/**
	 * Default motivational thank-you template (platform-wide).
	 *
	 * @return array
	 */
	public static function default_platform_settings() {
		return array(
			'enabled'         => 1,
			'math_enabled'    => 1,
			'thankyou_enabled' => 1,
			'subject'         => 'Thank you for joining the {store_name} newsletter!',
			'body'            => "Welcome aboard — you just took a great step!\n\nThank you for joining the {store_name} newsletter. From now on you will be the first to hear about new arrivals, special offers and helpful tips made just for you.\n\n\"The best time to start was yesterday. The next best time is now.\" Every small step you take today brings you closer to what you want tomorrow — and we are happy to be part of your journey.\n\nStay inspired, keep growing, and watch your inbox for something special soon.\n\nWith gratitude,\nThe {store_name} Team\n{store_url}",
		);
	}

	/**
	 * Platform settings merged over defaults.
	 *
	 * @return array
	 */
	public static function platform_settings() {
		$saved = get_site_option( self::PLATFORM_OPTION, array() );
		return array_merge( self::default_platform_settings(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Default per-store settings (blank = inherit platform).
	 *
	 * @return array
	 */
	public static function default_store_settings() {
		return array(
			'enabled'       => 1,
			'heading'       => '',
			'description'   => '',
			'button_text'   => '',
			'subject'       => '',
			'body'          => '',
			'notify_owner'  => 0,
			'notify_email'  => '',
		);
	}

	/**
	 * Current store settings merged over defaults.
	 *
	 * @return array
	 */
	public static function store_settings() {
		$saved = get_option( self::STORE_OPTION, array() );
		return array_merge( self::default_store_settings(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Is the newsletter active on the current site?
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$platform = self::platform_settings();
		if ( empty( $platform['enabled'] ) ) {
			return false;
		}
		// Store Apps: owner deactivated the Newsletter app
		// (or admin hid / priced it) for this store.
		if ( ! apply_filters( 'esm_newsletter_app_enabled', true ) ) {
			return false;
		}
		$store = self::store_settings();
		return ! empty( $store['enabled'] );
	}

	/**
	 * Form settings for the Blocks newsletter render.
	 *
	 * @param array $settings Incoming settings.
	 * @return array
	 */
	public function form_settings_filter( $settings ) {
		$store = self::store_settings();
		// Template demo sites show the form (template showcase) but
		// submissions are disabled; live stores are unaffected.
		$demo = DemoSite::is_demo_blog( get_current_blog_id() );
		return array_merge(
			is_array( $settings ) ? $settings : array(),
			array(
				'enabled'       => self::is_enabled(),
				'demo_disabled' => $demo,
				'demo_message'  => $demo ? self::demo_message() : '',
				'heading'       => $store['heading'],
				'description'   => $store['description'],
				'button_text'   => $store['button_text'],
				'math_enabled'  => ! empty( self::platform_settings()['math_enabled'] ),
			)
		);
	}

	/**
	 * Submission refused message for template demo sites.
	 *
	 * @return string
	 */
	public static function demo_message() {
		return __( 'This is a demo site. Newsletter signup and contact messages are disabled.', 'ecommerce-saas-manager' );
	}

	/* ---------------------------------------------------------------
	 * Security math question (signed token, no session needed)
	 * ------------------------------------------------------------- */

	/**
	 * Build a signed math challenge.
	 *
	 * @param int    $a      First number.
	 * @param int    $b      Second number.
	 * @param int    $blog_id Site ID the challenge is for.
	 * @param int    $expires Expiry timestamp.
	 * @param string $secret  Signing secret.
	 * @return array{question:string,token:string}
	 */
	public static function make_challenge( $a, $b, $blog_id, $expires, $secret ) {
		$payload = $a . '|' . $b . '|' . $blog_id . '|' . $expires;
		$token   = base64_encode( $payload ) . '.' . hash_hmac( 'sha256', $payload, $secret ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- signed token transport.
		return array(
			'question' => $a . ' + ' . $b,
			'token'    => $token,
		);
	}

	/**
	 * Verify a math answer against its signed token.
	 *
	 * @param string $token   Submitted token.
	 * @param mixed  $answer  Submitted answer.
	 * @param int    $blog_id Current site ID.
	 * @param int    $now     Current timestamp.
	 * @param string $secret  Signing secret.
	 * @return bool
	 */
	public static function verify_challenge( $token, $answer, $blog_id, $now, $secret ) {
		$parts = explode( '.', (string) $token, 2 );
		if ( 2 !== count( $parts ) ) {
			return false;
		}
		$payload = base64_decode( $parts[0], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- signed token transport.
		if ( false === $payload || ! hash_equals( hash_hmac( 'sha256', $payload, $secret ), $parts[1] ) ) {
			return false;
		}
		$fields = explode( '|', $payload );
		if ( 4 !== count( $fields ) ) {
			return false;
		}
		list( $a, $b, $token_blog, $expires ) = array_map( 'intval', $fields );
		if ( $token_blog !== (int) $blog_id || $expires < (int) $now ) {
			return false;
		}
		return is_numeric( $answer ) && (int) $answer === $a + $b;
	}

	/**
	 * Signing secret (WordPress salts via wp_hash).
	 *
	 * @return string
	 */
	private static function secret() {
		return function_exists( 'wp_hash' ) ? wp_hash( 'esm-newsletter-math' ) : 'esm-newsletter-math';
	}

	/**
	 * Fresh challenge for the current site.
	 *
	 * @return array{question:string,token:string}
	 */
	public static function fresh_challenge() {
		return self::make_challenge(
			random_int( 2, 9 ),
			random_int( 1, 9 ),
			get_current_blog_id(),
			time() + 30 * MINUTE_IN_SECONDS,
			self::secret()
		);
	}

	/**
	 * Blocks filter: supply the math challenge (or empty when off).
	 *
	 * @param mixed $challenge Incoming value.
	 * @return array
	 */
	public function math_challenge_filter( $challenge ) {
		if ( ! self::is_enabled() || empty( self::platform_settings()['math_enabled'] ) ) {
			return array();
		}
		return self::fresh_challenge();
	}

	/**
	 * Contact-form math challenge (empty array = captcha off).
	 *
	 * @param mixed $challenge Incoming value (null = no provider yet).
	 * @return array
	 */
	public function contact_challenge_filter( $challenge ) {
		if ( empty( self::platform_settings()['math_enabled'] ) ) {
			return array();
		}
		return self::fresh_challenge();
	}

	/**
	 * Register captcha verification: always required on live user
	 * stores, independent of the newsletter/contact math setting.
	 *
	 * @param string $token  Submitted token.
	 * @param mixed  $answer Submitted answer.
	 * @return bool
	 */
	public static function verify_register_challenge( $token, $answer ) {
		return self::verify_challenge( (string) $token, $answer, get_current_blog_id(), time(), self::secret() );
	}

	/**
	 * Contact-form math verification.
	 *
	 * @param mixed  $result Incoming value (null = no provider yet).
	 * @param string $token  Submitted token.
	 * @param mixed  $answer Submitted answer.
	 * @return bool
	 */
	public function contact_verify_filter( $result, $token, $answer ) {
		if ( empty( self::platform_settings()['math_enabled'] ) ) {
			return true;
		}
		return self::verify_challenge( (string) $token, $answer, get_current_blog_id(), time(), self::secret() );
	}

	/**
	 * Email a valid contact-form submission to the store owner.
	 *
	 * @param array $submission Sanitized name/email/phone/message.
	 * @param int   $blog_id    Site ID.
	 */
	public function handle_contact_submission( $submission, $blog_id ) {
		if ( DemoSite::is_demo_blog( (int) $blog_id ) ) {
			return; // Demo sites: contact submissions disabled, no email.
		}
		$to = sanitize_email( (string) get_option( 'saas_business_email', '' ) );
		if ( ! is_email( $to ) ) {
			$to = get_option( 'admin_email' );
		}
		if ( ! is_email( $to ) ) {
			return;
		}
		$name    = sanitize_text_field( $submission['name'] ?? '' );
		$email   = sanitize_email( $submission['email'] ?? '' );
		$phone   = sanitize_text_field( $submission['phone'] ?? '' );
		$message = sanitize_textarea_field( $submission['message'] ?? '' );
		$body    = sprintf(
			"Name: %s\nEmail: %s\nPhone: %s\nWebsite: %s\n\n%s",
			$name,
			$email,
			$phone,
			home_url( '/' ),
			$message
		);
		$headers = is_email( $email ) ? array( 'Reply-To: ' . $name . ' <' . $email . '>' ) : array();
		wp_mail(
			$to,
			sprintf( /* translators: %s: sender name */ __( '[%1$s] New contact message from %2$s', 'ecommerce-saas-manager' ), get_bloginfo( 'name' ), $name ),
			$body,
			$headers
		);
	}

	/**
	 * Main-site footer newsletter subscribe (theme delegates here).
	 *
	 * Validates the security math answer, saves the email as a
	 * platform subscriber (main site list) and sends the thank-you
	 * motivational email. Returns array{success:bool,message:string}.
	 *
	 * @param mixed  $result Incoming value (null = not handled yet).
	 * @param string $email  Subscriber email.
	 * @param string $token  Math token.
	 * @param mixed  $answer Math answer.
	 * @param string $source Join source.
	 * @return array
	 */
	public function subscribe_email_filter( $result, $email, $token, $answer, $source = 'main-footer' ) {
		$outcome = $this->subscribe_email( sanitize_email( (string) $email ), (string) $token, $answer, sanitize_key( (string) $source ) );
		if ( is_wp_error( $outcome ) ) {
			return array( 'success' => false, 'message' => $outcome->get_error_message() );
		}
		return $outcome;
	}

	/**
	 * Shared subscribe core: math check, save, thank-you, notify.
	 *
	 * @param string $email  Subscriber email.
	 * @param string $token  Math token.
	 * @param mixed  $answer Math answer.
	 * @param string $source Join source.
	 * @return array|WP_Error
	 */
	public function subscribe_email( $email, $token, $answer, $source = 'footer' ) {
		if ( DemoSite::is_demo_blog( get_current_blog_id() ) ) {
			return new \WP_Error( 'esm_demo_form_disabled', self::demo_message(), array( 'status' => 403 ) );
		}
		$ip0 = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key0 = 'esm_nl_try_' . md5( $ip0 . '|' . get_current_blog_id() );
		$hits0 = (int) get_transient( $key0 );
		if ( $hits0 >= 30 ) {
			return new \WP_Error( 'esm_rate_limited', __( 'Too many attempts. Please try again later.', 'ecommerce-saas-manager' ), array( 'status' => 429 ) );
		}
		set_transient( $key0, $hits0 + 1, HOUR_IN_SECONDS );
		if ( ! self::is_enabled() ) {
			return new \WP_Error( 'esm_newsletter_off', __( 'Newsletter signup is not available right now.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		if ( ! is_email( $email ) ) {
			return $this->error_with_challenge( 'esm_invalid_email', __( 'Please enter a valid email address.', 'ecommerce-saas-manager' ) );
		}
		// Spam/disposable email block (v1.20.87): same guard as register.
		if ( \EcommerceSaasManager\Modules\Security\RegisterGuard::is_spam_identity( '', $email ) ) {
			return $this->error_with_challenge( 'esm_spam_email', __( 'This email looks like spam. Please try again with your real email address.', 'ecommerce-saas-manager' ) );
		}
		if ( ! empty( self::platform_settings()['math_enabled'] )
			&& ! self::verify_challenge( (string) $token, $answer, get_current_blog_id(), time(), self::secret() ) ) {
			return $this->error_with_challenge( 'esm_math_wrong', __( 'Security answer is not correct. Please try the new question.', 'ecommerce-saas-manager' ) );
		}
		$ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized above.
		$key  = 'esm_nl_' . md5( $ip . '|' . get_current_blog_id() );
		$hits = (int) get_transient( $key );
		if ( $hits >= 20 ) {
			return new \WP_Error( 'esm_rate_limited', __( 'Too many attempts. Please try again later.', 'ecommerce-saas-manager' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $hits + 1, HOUR_IN_SECONDS );
		$saved = self::save_subscriber( $email, $source );
		if ( 'existing' !== $saved ) {
			$this->send_thankyou( $email );
			$this->maybe_notify_owner( $email );
		}
		do_action( 'saas_blocks_newsletter_subscribe', $email, get_current_blog_id() );
		return array(
			'success' => true,
			'message' => 'existing' === $saved
				? __( 'You are already subscribed — thank you!', 'ecommerce-saas-manager' )
				: __( 'Thank you for joining our newsletter! Please check your email.', 'ecommerce-saas-manager' ),
		);
	}

	/* ---------------------------------------------------------------
	 * Subscriber storage (per-store table)
	 * ------------------------------------------------------------- */

	/**
	 * Subscriber table name for the current site.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SUFFIX;
	}

	/**
	 * Create the subscriber table when missing.
	 */
	public static function ensure_table() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				email varchar(190) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'subscribed',
				source varchar(50) NOT NULL DEFAULT 'footer',
				created_at datetime NOT NULL,
				updated_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY email (email)
			) {$charset};"
		);
	}

	/**
	 * Save a subscriber. Returns 'new', 'reactivated' or 'existing'.
	 *
	 * @param string $email  Subscriber email.
	 * @param string $source Where they joined.
	 * @return string
	 */
	public static function save_subscriber( $email, $source = 'footer' ) {
		global $wpdb;
		self::ensure_table();
		$table = self::table_name();
		$now   = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, status FROM {$table} WHERE email = %s", $email ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
		if ( $row ) {
			if ( 'subscribed' === $row->status ) {
				return 'existing';
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->update( $table, array( 'status' => 'subscribed', 'source' => $source, 'updated_at' => $now ), array( 'id' => $row->id ) );
			return 'reactivated';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		$wpdb->insert(
			$table,
			array(
				'email'      => $email,
				'status'     => 'subscribed',
				'source'     => $source,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return 'new';
	}

	/**
	 * Subscriber count for the current site (0 when no table yet).
	 *
	 * @return int
	 */
	public static function subscriber_count() {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE status = 'subscribed'" );
	}

	/* ---------------------------------------------------------------
	 * REST: join newsletter
	 * ------------------------------------------------------------- */

	/**
	 * Register subscribe + challenge routes (before the Blocks stub).
	 */
	public function register_routes() {
		register_rest_route(
			'saas/v1',
			'/newsletter/subscribe',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_subscribe' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'email'       => array( 'required' => true, 'type' => 'string' ),
					'math_token'  => array( 'required' => false, 'type' => 'string' ),
					'math_answer' => array( 'required' => false, 'type' => 'string' ),
					'website'     => array( 'required' => false, 'type' => 'string' ),
				),
			)
		);
		register_rest_route(
			'saas/v1',
			'/newsletter/challenge',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_challenge' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Fresh math challenge endpoint (form refresh after an error).
	 *
	 * @return WP_REST_Response
	 */
	public function rest_challenge() {
		$response = rest_ensure_response( self::fresh_challenge() );
		// Never cache: a cached question/token pair expires and then
		// rejects correct answers.
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		return $response;
	}

	/**
	 * Join newsletter: validate email + math, save, thank-you email.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_subscribe( $request ) {
		// Honeypot: bots fill the hidden field; pretend success.
		if ( '' !== trim( (string) $request->get_param( 'website' ) ) ) {
			return rest_ensure_response( array( 'success' => true, 'message' => __( 'Thank you for joining our newsletter!', 'ecommerce-saas-manager' ) ) );
		}
		$outcome = $this->subscribe_email(
			sanitize_email( (string) $request->get_param( 'email' ) ),
			(string) $request->get_param( 'math_token' ),
			$request->get_param( 'math_answer' ),
			'footer'
		);
		return is_wp_error( $outcome ) ? $outcome : rest_ensure_response( $outcome );
	}

	/**
	 * Error response carrying a fresh math challenge for retry.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private function error_with_challenge( $code, $message ) {
		$error = new \WP_Error( $code, $message, array( 'status' => 400 ) );
		$error->add_data( array( 'status' => 400, 'challenge' => self::fresh_challenge() ), $code );
		return $error;
	}

	/* ---------------------------------------------------------------
	 * Thank-you motivational email
	 * ------------------------------------------------------------- */

	/**
	 * Fill {store_name} {store_url} {email} placeholders.
	 *
	 * @param string $text  Template text.
	 * @param string $email Subscriber email.
	 * @return string
	 */
	public static function fill_placeholders( $text, $email ) {
		return strtr(
			(string) $text,
			array(
				'{store_name}' => get_bloginfo( 'name' ),
				'{store_url}'  => home_url( '/' ),
				'{email}'      => $email,
			)
		);
	}

	/**
	 * Send the thank-you email (store override or platform template).
	 *
	 * @param string $email Subscriber email.
	 */
	private function send_thankyou( $email ) {
		$platform = self::platform_settings();
		if ( empty( $platform['thankyou_enabled'] ) ) {
			return;
		}
		$store   = self::store_settings();
		$subject = '' !== trim( $store['subject'] ) ? $store['subject'] : $platform['subject'];
		$body    = '' !== trim( $store['body'] ) ? $store['body'] : $platform['body'];
		$subject = self::fill_placeholders( $subject, $email );
		$body    = self::fill_placeholders( $body, $email );

		$unsubscribe = add_query_arg(
			array(
				'esm_newsletter_unsubscribe' => $this->unsubscribe_token( $email ),
				'email'                      => rawurlencode( $email ),
			),
			home_url( '/' )
		);
		$html_body = wpautop( esc_html( $body ) )
			. '<p style="font-size:12px;color:#64748b;">' . esc_html__( 'You received this email because you joined our newsletter.', 'ecommerce-saas-manager' )
			. ' <a href="' . esc_url( $unsubscribe ) . '">' . esc_html__( 'Unsubscribe', 'ecommerce-saas-manager' ) . '</a></p>';

		$html = EmailWrapper::wrap( $subject, $html_body, __( 'Visit our store', 'ecommerce-saas-manager' ), home_url( '/' ), get_bloginfo( 'name' ) );
		wp_mail( $email, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Optional owner notification on a new subscriber.
	 *
	 * @param string $email Subscriber email.
	 */
	private function maybe_notify_owner( $email ) {
		$store = self::store_settings();
		if ( empty( $store['notify_owner'] ) ) {
			return;
		}
		$to = is_email( $store['notify_email'] ) ? $store['notify_email'] : get_option( 'admin_email' );
		if ( ! is_email( $to ) ) {
			return;
		}
		wp_mail(
			$to,
			sprintf( /* translators: %s: store name */ __( 'New newsletter subscriber — %s', 'ecommerce-saas-manager' ), get_bloginfo( 'name' ) ),
			sprintf( /* translators: 1: email 2: store name */ __( '%1$s just joined the %2$s newsletter.', 'ecommerce-saas-manager' ), $email, get_bloginfo( 'name' ) )
		);
	}

	/**
	 * Unsubscribe token for an email on this site.
	 *
	 * @param string $email Subscriber email.
	 * @return string
	 */
	private function unsubscribe_token( $email ) {
		return hash_hmac( 'sha256', strtolower( $email ) . '|' . get_current_blog_id(), self::secret() );
	}

	/**
	 * Handle unsubscribe link clicks.
	 */
	public function maybe_unsubscribe() {
		if ( ! isset( $_GET['esm_newsletter_unsubscribe'], $_GET['email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed token link.
			return;
		}
		$email = sanitize_email( wp_unslash( $_GET['email'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed token link.
		$token = sanitize_text_field( wp_unslash( $_GET['esm_newsletter_unsubscribe'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- signed token link.
		if ( is_email( $email ) && hash_equals( $this->unsubscribe_token( $email ), $token ) ) {
			global $wpdb;
			self::ensure_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->update( self::table_name(), array( 'status' => 'unsubscribed', 'updated_at' => current_time( 'mysql' ) ), array( 'email' => $email ) );
			wp_die(
				esc_html__( 'You have been unsubscribed from our newsletter. Thank you!', 'ecommerce-saas-manager' ),
				esc_html__( 'Unsubscribed', 'ecommerce-saas-manager' ),
				array( 'response' => 200 )
			);
		}
	}

	/* ---------------------------------------------------------------
	 * Store admin: Newsletter menu (settings + saved emails)
	 * ------------------------------------------------------------- */

	/**
	 * Register the store Newsletter menu (stores only, not main site
	 * network admin; main site keeps it too for its own list).
	 */
	public function register_store_menu() {
		if ( is_network_admin() ) {
			return;
		}
		add_menu_page(
			__( 'Newsletter', 'ecommerce-saas-manager' ),
			__( 'Newsletter', 'ecommerce-saas-manager' ),
			'manage_woocommerce',
			self::STORE_SLUG,
			array( $this, 'render_store_page' ),
			'dashicons-email-alt',
			58
		);
	}

	/**
	 * Handle store settings save + subscriber delete.
	 */
	public function handle_store_actions() {
		if ( empty( $_POST['esm_newsletter_store_action'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		check_admin_referer( 'esm_newsletter_store' );
		$action = sanitize_key( wp_unslash( $_POST['esm_newsletter_store_action'] ) );
		if ( 'save' === $action ) {
			update_option(
				self::STORE_OPTION,
				array(
					'enabled'      => empty( $_POST['enabled'] ) ? 0 : 1,
					'heading'      => isset( $_POST['heading'] ) ? sanitize_text_field( wp_unslash( $_POST['heading'] ) ) : '',
					'description'  => isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '',
					'button_text'  => isset( $_POST['button_text'] ) ? sanitize_text_field( wp_unslash( $_POST['button_text'] ) ) : '',
					'subject'      => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
					'body'         => isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '',
					'notify_owner' => empty( $_POST['notify_owner'] ) ? 0 : 1,
					'notify_email' => isset( $_POST['notify_email'] ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '',
				)
			);
			add_settings_error( 'esm_newsletter', 'saved', __( 'Newsletter settings saved.', 'ecommerce-saas-manager' ), 'success' );
		} elseif ( 'delete' === $action && ! empty( $_POST['subscriber_id'] ) ) {
			global $wpdb;
			self::ensure_table();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom table.
			$wpdb->delete( self::table_name(), array( 'id' => (int) $_POST['subscriber_id'] ) );
			add_settings_error( 'esm_newsletter', 'deleted', __( 'Subscriber deleted.', 'ecommerce-saas-manager' ), 'success' );
		}
	}

	/**
	 * CSV export of saved subscriber emails.
	 */
	public function export_csv() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		check_admin_referer( 'esm_newsletter_export' );
		global $wpdb;
		self::ensure_table();
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name.
		$rows = $wpdb->get_results( "SELECT email, status, source, created_at FROM {$table} ORDER BY created_at DESC" );
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename=newsletter-subscribers.csv' );
		$out = fopen( 'php://output', 'w' );
		fputcsv( $out, array( 'email', 'status', 'source', 'joined' ) );
		foreach ( (array) $rows as $row ) {
			fputcsv( $out, array( $row->email, $row->status, $row->source, $row->created_at ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- CSV stream.
		exit;
	}

	/**
	 * Render the store Newsletter page: settings + subscriber list.
	 */
	public function render_store_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		global $wpdb;
		self::ensure_table();
		$store    = self::store_settings();
		$platform = self::platform_settings();
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		if ( '' !== $search ) {
			$tab = 'subscribers';
		}
		if ( ! in_array( $tab, array( 'settings', 'subscribers' ), true ) ) {
			$tab = 'settings';
		}
		$base_url  = admin_url( 'admin.php?page=' . self::STORE_SLUG );
		$table     = self::table_name();
		$per_page  = 20;
		$paged     = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$where     = '';
		$like      = '';
		if ( '' !== $search ) {
			$where = ' WHERE email LIKE %s';
			$like  = '%' . $wpdb->esc_like( $search ) . '%';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name.
		$total = '' !== $search ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table}{$where}", $like ) ) : (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		$paged = min( $paged, $pages );
		$offset = ( $paged - 1 ) * $per_page;
		if ( '' !== $search ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table}{$where} ORDER BY created_at DESC LIMIT %d OFFSET %d", $like, $per_page, $offset ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table, internal name.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d", $per_page, $offset ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Newsletter', 'ecommerce-saas-manager' ); ?></h1>
			<?php settings_errors( 'esm_newsletter' ); ?>
			<p><?php esc_html_e( 'Visitors join from the newsletter form in your store footer. A security math question stops bots, the email is saved here, and a thank-you email is sent automatically.', 'ecommerce-saas-manager' ); ?></p>

			<nav class="nav-tab-wrapper" style="margin:16px 0;">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>" class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'General Settings', 'ecommerce-saas-manager' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'subscribers', $base_url ) ); ?>" class="nav-tab <?php echo 'subscribers' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Subscribers', 'ecommerce-saas-manager' ); ?> (<?php echo esc_html( number_format_i18n( self::subscriber_count() ) ); ?>)</a>
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=esm_newsletter_export' ), 'esm_newsletter_export' ) ); ?>" class="nav-tab"><?php esc_html_e( 'Export CSV', 'ecommerce-saas-manager' ); ?></a>
			</nav>

			<?php if ( 'settings' === $tab ) : ?>
			<form method="post" action="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>">
				<?php wp_nonce_field( 'esm_newsletter_store' ); ?>
				<input type="hidden" name="esm_newsletter_store_action" value="save">
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Newsletter', 'ecommerce-saas-manager' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $store['enabled'] ); ?>> <?php esc_html_e( 'Show join form and accept subscribers', 'ecommerce-saas-manager' ); ?></label>
						<?php if ( empty( $platform['enabled'] ) ) : ?><p class="description"><?php esc_html_e( 'Note: newsletter is currently turned off platform-wide by the platform admin.', 'ecommerce-saas-manager' ); ?></p><?php endif; ?></td></tr>
					<tr><th scope="row"><label for="esm-nl-heading"><?php esc_html_e( 'Heading', 'ecommerce-saas-manager' ); ?></label></th>
						<td><input id="esm-nl-heading" name="heading" type="text" class="regular-text" value="<?php echo esc_attr( $store['heading'] ); ?>" placeholder="<?php esc_attr_e( 'Subscribe to Our Newsletter', 'ecommerce-saas-manager' ); ?>"></td></tr>
					<tr><th scope="row"><label for="esm-nl-desc"><?php esc_html_e( 'Description', 'ecommerce-saas-manager' ); ?></label></th>
						<td><input id="esm-nl-desc" name="description" type="text" class="large-text" value="<?php echo esc_attr( $store['description'] ); ?>" placeholder="<?php esc_attr_e( 'Get updates, offers and news in your inbox.', 'ecommerce-saas-manager' ); ?>"></td></tr>
					<tr><th scope="row"><label for="esm-nl-btn"><?php esc_html_e( 'Button text', 'ecommerce-saas-manager' ); ?></label></th>
						<td><input id="esm-nl-btn" name="button_text" type="text" class="regular-text" value="<?php echo esc_attr( $store['button_text'] ); ?>" placeholder="<?php esc_attr_e( 'Join Newsletter', 'ecommerce-saas-manager' ); ?>"></td></tr>
					<tr><th scope="row"><label for="esm-nl-subject"><?php esc_html_e( 'Thank-you email subject', 'ecommerce-saas-manager' ); ?></label></th>
						<td><input id="esm-nl-subject" name="subject" type="text" class="large-text" value="<?php echo esc_attr( $store['subject'] ); ?>" placeholder="<?php echo esc_attr( $platform['subject'] ); ?>">
						<p class="description"><?php esc_html_e( 'Leave blank to use the platform template. Placeholders: {store_name} {store_url} {email}', 'ecommerce-saas-manager' ); ?></p></td></tr>
					<tr><th scope="row"><label for="esm-nl-body"><?php esc_html_e( 'Thank-you email message', 'ecommerce-saas-manager' ); ?></label></th>
						<td><textarea id="esm-nl-body" name="body" rows="8" class="large-text" placeholder="<?php echo esc_attr( $platform['body'] ); ?>"><?php echo esc_textarea( $store['body'] ); ?></textarea></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Notify me', 'ecommerce-saas-manager' ); ?></th>
						<td><label><input type="checkbox" name="notify_owner" value="1" <?php checked( $store['notify_owner'] ); ?>> <?php esc_html_e( 'Email me when someone joins', 'ecommerce-saas-manager' ); ?></label>
						<input name="notify_email" type="email" class="regular-text" value="<?php echo esc_attr( $store['notify_email'] ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>"></td></tr>
				</table>
				<?php submit_button( __( 'Save Newsletter Settings', 'ecommerce-saas-manager' ) ); ?>
			</form>
			<?php else : ?>

			<h2><?php esc_html_e( 'Saved Subscriber Emails', 'ecommerce-saas-manager' ); ?> (<?php echo esc_html( number_format_i18n( self::subscriber_count() ) ); ?>)</h2>
			<form method="get" style="margin:12px 0;">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::STORE_SLUG ); ?>">
				<input type="hidden" name="tab" value="subscribers">
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search email…', 'ecommerce-saas-manager' ); ?>">
				<?php submit_button( __( 'Search', 'ecommerce-saas-manager' ), 'secondary', '', false ); ?>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=esm_newsletter_export' ), 'esm_newsletter_export' ) ); ?>"><?php esc_html_e( 'Export CSV', 'ecommerce-saas-manager' ); ?></a>
			</form>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Email', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Source', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Joined', 'ecommerce-saas-manager' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'No subscribers yet. New join emails will be saved here.', 'ecommerce-saas-manager' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( (array) $rows as $row ) : ?>
					<tr>
						<td><?php echo esc_html( $row->email ); ?></td>
						<td><?php echo esc_html( $row->status ); ?></td>
						<td><?php echo esc_html( $row->source ); ?></td>
						<td><?php echo esc_html( $row->created_at ); ?></td>
						<td><form method="post" action="<?php echo esc_url( add_query_arg( 'tab', 'subscribers', $base_url ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this subscriber?', 'ecommerce-saas-manager' ) ); ?>');">
							<?php wp_nonce_field( 'esm_newsletter_store' ); ?>
							<input type="hidden" name="esm_newsletter_store_action" value="delete">
							<input type="hidden" name="subscriber_id" value="<?php echo esc_attr( $row->id ); ?>">
							<button class="button button-small"><?php esc_html_e( 'Delete', 'ecommerce-saas-manager' ); ?></button>
						</form></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php if ( $pages > 1 ) : ?>
			<div class="tablenav bottom"><div class="tablenav-pages">
				<span class="displaying-num"><?php echo esc_html( sprintf( /* translators: %s: subscriber count. */ __( '%s subscribers', 'ecommerce-saas-manager' ), number_format_i18n( $total ) ) ); ?></span>
				<?php
				$page_args = array( 'tab' => 'subscribers' );
				if ( '' !== $search ) {
					$page_args['s'] = $search;
				}
				if ( $paged > 1 ) :
					?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $page_args, array( 'paged' => $paged - 1 ) ), $base_url ) ); ?>">&lsaquo; <?php esc_html_e( 'Previous', 'ecommerce-saas-manager' ); ?></a>
				<?php endif; ?>
				<span class="paging-input"><?php echo esc_html( $paged ); ?> <?php esc_html_e( 'of', 'ecommerce-saas-manager' ); ?> <?php echo esc_html( $pages ); ?></span>
				<?php if ( $paged < $pages ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $page_args, array( 'paged' => $paged + 1 ) ), $base_url ) ); ?>"><?php esc_html_e( 'Next', 'ecommerce-saas-manager' ); ?> &rsaquo;</a>
				<?php endif; ?>
			</div></div>
			<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------
	 * Platform admin: System Manager > Newsletter
	 * ------------------------------------------------------------- */

	/**
	 * Handle platform settings save.
	 */
	public function handle_platform_actions() {
		if ( empty( $_POST['esm_newsletter_platform_action'] ) || ! is_network_admin() ) {
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_newsletter_platform' );
		update_site_option(
			self::PLATFORM_OPTION,
			array(
				'enabled'          => empty( $_POST['enabled'] ) ? 0 : 1,
				'math_enabled'     => empty( $_POST['math_enabled'] ) ? 0 : 1,
				'thankyou_enabled' => empty( $_POST['thankyou_enabled'] ) ? 0 : 1,
				'subject'          => isset( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '',
				'body'             => isset( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '',
			)
		);
		add_settings_error( 'esm_newsletter_platform', 'saved', __( 'Newsletter platform settings saved. The thank-you template now applies to every store (stores may override it in their own Newsletter menu).', 'ecommerce-saas-manager' ), 'success' );
	}

	/**
	 * Render platform Newsletter page (settings + per-store counts).
	 */
	public function render_platform_page() {
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'ecommerce-saas-manager' ) );
		}
		$platform = self::platform_settings();
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		if ( ! in_array( $tab, array( 'settings', 'subscribers' ), true ) ) {
			$tab = 'settings';
		}
		$base_url = network_admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Newsletter', 'ecommerce-saas-manager' ); ?></h1>
			<?php settings_errors( 'esm_newsletter_platform' ); ?>
			<p><?php esc_html_e( 'Platform newsletter setting for every store. Each store also has its own Newsletter menu (settings + saved subscriber emails). Joining requires the security math question; a valid join saves the email and sends the thank-you email below.', 'ecommerce-saas-manager' ); ?></p>
			<nav class="nav-tab-wrapper" style="margin:16px 0;">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>" class="nav-tab <?php echo 'settings' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'General Settings', 'ecommerce-saas-manager' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'subscribers', $base_url ) ); ?>" class="nav-tab <?php echo 'subscribers' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Subscribers by Store', 'ecommerce-saas-manager' ); ?></a>
			</nav>
			<?php if ( 'settings' === $tab ) : ?>
			<form method="post" action="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>">
				<?php wp_nonce_field( 'esm_newsletter_platform' ); ?>
				<input type="hidden" name="esm_newsletter_platform_action" value="save">
				<table class="form-table" role="presentation">
					<tr><th scope="row"><?php esc_html_e( 'Newsletter', 'ecommerce-saas-manager' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( $platform['enabled'] ); ?>> <?php esc_html_e( 'Enabled on all stores', 'ecommerce-saas-manager' ); ?></label></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Security math question', 'ecommerce-saas-manager' ); ?></th>
						<td><label><input type="checkbox" name="math_enabled" value="1" <?php checked( $platform['math_enabled'] ); ?>> <?php esc_html_e( 'Require answering a math question (e.g. 3 + 4 = ?) to join', 'ecommerce-saas-manager' ); ?></label></td></tr>
					<tr><th scope="row"><?php esc_html_e( 'Thank-you email', 'ecommerce-saas-manager' ); ?></th>
						<td><label><input type="checkbox" name="thankyou_enabled" value="1" <?php checked( $platform['thankyou_enabled'] ); ?>> <?php esc_html_e( 'Send thank-you email after a valid join', 'ecommerce-saas-manager' ); ?></label></td></tr>
					<tr><th scope="row"><label for="esm-nl-p-subject"><?php esc_html_e( 'Thank-you subject', 'ecommerce-saas-manager' ); ?></label></th>
						<td><input id="esm-nl-p-subject" name="subject" type="text" class="large-text" value="<?php echo esc_attr( $platform['subject'] ); ?>">
						<p class="description"><?php esc_html_e( 'Placeholders: {store_name} {store_url} {email}', 'ecommerce-saas-manager' ); ?></p></td></tr>
					<tr><th scope="row"><label for="esm-nl-p-body"><?php esc_html_e( 'Thank-you message (motivational template)', 'ecommerce-saas-manager' ); ?></label></th>
						<td><textarea id="esm-nl-p-body" name="body" rows="12" class="large-text"><?php echo esc_textarea( $platform['body'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'Applied to every store. A store can override subject/message in its own Newsletter menu; blank there means this template is used.', 'ecommerce-saas-manager' ); ?></p></td></tr>
				</table>
				<?php submit_button( __( 'Save Newsletter Settings', 'ecommerce-saas-manager' ) ); ?>
			</form>
			<?php else : ?>

			<h2><?php esc_html_e( 'Subscribers by Store', 'ecommerce-saas-manager' ); ?></h2>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Store', 'ecommerce-saas-manager' ); ?></th><th><?php esc_html_e( 'Subscribers', 'ecommerce-saas-manager' ); ?></th><th></th></tr></thead>
				<tbody>
				<?php
				$sites = function_exists( 'get_sites' ) ? get_sites( array( 'number' => 500 ) ) : array();
				foreach ( $sites as $site ) :
					switch_to_blog( (int) $site->blog_id );
					$count = self::subscriber_count();
					$name  = get_bloginfo( 'name' );
					$url   = admin_url( 'admin.php?page=' . self::STORE_SLUG . '&tab=subscribers' );
					restore_current_blog();
					?>
					<tr><td><?php echo esc_html( $name ); ?> <span style="color:#64748b;"><?php echo esc_html( $site->domain . $site->path ); ?></span></td>
					<td><?php echo esc_html( number_format_i18n( $count ) ); ?></td>
					<td><a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Open Newsletter', 'ecommerce-saas-manager' ); ?></a></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
