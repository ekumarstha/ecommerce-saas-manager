<?php
/**
 * Sitewide (network) SMTP settings + mailer (v1.20.5).
 *
 * Settings live in System Manager > Settings > Email & SMTP:
 * host, port, encryption (none/tls/ssl), username, password
 * (encrypted at rest, never shown again), from name and from
 * email, plus a test-email button. When enabled and configured,
 * phpmailer_init points every wp_mail() call on the network
 * (main site + every store) at this SMTP server, so the WP Mail
 * SMTP plugin is not needed. Sender name/email defaults are
 * always applied (v1.20.29), even before SMTP is configured,
 * so mail never arrives from "WordPress".
 *
 * @package EcommerceSaasManager\Modules\Email
 */

namespace EcommerceSaasManager\Modules\Email;

use EcommerceSaasManager\Core\Logger;
use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Network SMTP settings, phpmailer wiring and admin actions.
 */
class SmtpService {

	/**
	 * Network option holding the settings (password encrypted).
	 */
	const OPTION = 'ecommerce_saas_manager_smtp_settings';

	/**
	 * Security service (credential encryption).
	 *
	 * @var Security
	 */
	private $security;

	/**
	 * Logger (optional).
	 *
	 * @var Logger|null
	 */
	private $logger;

	/**
	 * Last wp_mail failure message (test email reporting).
	 *
	 * @var string
	 */
	private $last_error = '';

	/**
	 * Constructor.
	 *
	 * @param Security    $security Security service.
	 * @param Logger|null $logger Logger service.
	 */
	public function __construct( Security $security, $logger = null ) {
		$this->security = $security;
		$this->logger   = $logger;
	}

	/**
	 * Register hooks: phpmailer_init (network-wide mailer) and
	 * the Settings > Email & SMTP save/test actions.
	 */
	public function register() {
		// Late priority so these settings win over any other
		// mailer plugin still active during the switch-over.
		add_action( 'phpmailer_init', array( $this, 'configure_phpmailer' ), 999 );
		add_filter( 'wp_mail_from', array( $this, 'filter_from_email' ) );
		add_filter( 'wp_mail_from_name', array( $this, 'filter_from_name' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ), 20 );
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'enabled'            => 0,
			'host'               => 'mail.shopeyai.com',
			'port'               => 587,
			'encryption'         => 'tls',
			'username'           => 'info@shopeyai.com',
			'password_encrypted' => '',
			'from_name'          => 'Shopeyai',
			'from_email'         => 'info@shopeyai.com',
		);
	}

	/**
	 * Stored settings merged over defaults (password stays
	 * encrypted in the returned array).
	 *
	 * @return array
	 */
	public function get_settings() {
		$stored = get_site_option( self::OPTION, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		$settings = array_merge( self::defaults(), $stored );
		foreach ( array( 'host', 'username', 'from_name', 'from_email' ) as $key ) {
			if ( '' === trim( (string) $settings[ $key ] ) ) {
				$defaults          = self::defaults();
				$settings[ $key ] = $defaults[ $key ];
			}
		}
		if ( ! in_array( $settings['encryption'], array( 'none', 'tls', 'ssl' ), true ) ) {
			$settings['encryption'] = 'tls';
		}
		$settings['port'] = max( 1, min( 65535, absint( $settings['port'] ) ) );
		return $settings;
	}

	/**
	 * Whether a password is saved (never reveals it).
	 *
	 * @return bool
	 */
	public function has_password() {
		$settings = $this->get_settings();
		return '' !== (string) $settings['password_encrypted'];
	}

	/**
	 * Decrypted password (internal use only).
	 *
	 * @return string
	 */
	public function password() {
		$settings = $this->get_settings();
		if ( '' === (string) $settings['password_encrypted'] ) {
			return '';
		}
		$plain = $this->security->decrypt( (string) $settings['password_encrypted'] );
		return false === $plain ? '' : (string) $plain;
	}

	/**
	 * Whether SMTP sending is on and usable: enabled + host +
	 * port, and a password whenever a username is set.
	 *
	 * @return bool
	 */
	public function is_configured() {
		$settings = $this->get_settings();
		if ( empty( $settings['enabled'] ) || '' === trim( (string) $settings['host'] ) ) {
			return false;
		}
		if ( '' !== trim( (string) $settings['username'] ) && '' === $this->password() ) {
			return false;
		}
		return true;
	}

	/**
	 * Save settings from the admin form. A blank password keeps
	 * the saved one; $clear_password removes it.
	 *
	 * @param array $input Raw form input.
	 * @return true|WP_Error
	 */
	public function save( $input ) {
		$current    = $this->get_settings();
		$encryption = isset( $input['encryption'] ) ? sanitize_key( $input['encryption'] ) : 'tls';
		if ( ! in_array( $encryption, array( 'none', 'tls', 'ssl' ), true ) ) {
			$encryption = 'tls';
		}
		$from_email = isset( $input['from_email'] ) ? sanitize_email( $input['from_email'] ) : '';
		if ( '' !== $from_email && ! is_email( $from_email ) ) {
			return new \WP_Error( 'esm_smtp_from_email_invalid', __( 'Enter a valid From email address, or leave it blank.', 'ecommerce-saas-manager' ) );
		}

		$settings = array(
			'enabled'            => empty( $input['enabled'] ) ? 0 : 1,
			'host'               => isset( $input['host'] ) ? sanitize_text_field( $input['host'] ) : '',
			'port'               => isset( $input['port'] ) ? max( 1, min( 65535, absint( $input['port'] ) ) ) : 587, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes.
			'encryption'         => $encryption,
			'username'           => isset( $input['username'] ) ? sanitize_text_field( $input['username'] ) : '',
			'password_encrypted' => (string) $current['password_encrypted'],
			'from_name'          => isset( $input['from_name'] ) ? sanitize_text_field( $input['from_name'] ) : '',
			'from_email'         => $from_email,
		);

		if ( ! empty( $input['clear_password'] ) ) {
			$settings['password_encrypted'] = '';
		} elseif ( isset( $input['password'] ) && '' !== (string) $input['password'] ) {
			$encrypted = $this->security->encrypt( (string) $input['password'] );
			if ( false === $encrypted ) {
				return new \WP_Error( 'esm_smtp_encrypt_failed', __( 'The SMTP password could not be encrypted and was not saved.', 'ecommerce-saas-manager' ) );
			}
			$settings['password_encrypted'] = $encrypted;
		}

		// Entering the mailbox password is the intent to send:
		// auto-enable so a forgotten checkbox cannot leave mail
		// on the PHP mail() fallback (reports "sent", never arrives).
		if ( isset( $input['password'] ) && '' !== (string) $input['password'] && '' !== $settings['host'] && '' !== $settings['username'] ) {
			$settings['enabled'] = 1;
		}

		if ( ! empty( $settings['enabled'] ) && '' === $settings['host'] ) {
			return new \WP_Error( 'esm_smtp_host_required', __( 'Enter the SMTP host before enabling SMTP sending.', 'ecommerce-saas-manager' ) );
		}

		update_site_option( self::OPTION, $settings );
		if ( $this->logger ) {
			$this->logger->audit(
				'smtp.settings_saved',
				'Network SMTP settings saved.',
				array(
					'enabled'    => (bool) $settings['enabled'],
					'host'       => $settings['host'],
					'port'       => $settings['port'],
					'encryption' => $settings['encryption'],
				)
			);
		}
		return true;
	}

	/**
	 * Whether current site is a tenant store (not main site).
	 *
	 * @return bool
	 */
	private function is_store_site() {
		$main_id = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 0;
		return $main_id > 0 && get_current_blog_id() !== $main_id;
	}

	/**
	 * Effective sender name: a store's configured WooCommerce
	 * sender name wins on that store; otherwise the SMTP From
	 * name setting; otherwise the platform name Shopeyai
	 * (never the WordPress default).
	 *
	 * @return string
	 */
	public function sender_name() {
		if ( $this->is_store_site() ) {
			$store_name = trim( (string) get_option( 'woocommerce_email_from_name', '' ) );
			if ( '' !== $store_name && 'wordpress' !== strtolower( $store_name ) ) {
				return $store_name;
			}
		}
		$settings  = $this->get_settings();
		$from_name = trim( (string) $settings['from_name'] );
		return ( '' !== $from_name && false === stripos( $from_name, 'myecommercey' ) ) ? $from_name : 'Shopeyai';
	}

	/**
	 * Effective sender email: a store's configured WooCommerce
	 * sender address wins on that store; otherwise the SMTP
	 * From email setting; otherwise the network admin email
	 * (info@shopeyai.com on this platform).
	 *
	 * @return string
	 */
	public function sender_email() {
		if ( $this->is_store_site() ) {
			$store_email = sanitize_email( (string) get_option( 'woocommerce_email_from_address', '' ) );
			if ( '' !== $store_email && is_email( $store_email ) && 0 !== stripos( $store_email, 'wordpress@' ) ) {
				return $store_email;
			}
		}
		$settings   = $this->get_settings();
		$from_email = sanitize_email( (string) $settings['from_email'] );
		if ( '' !== $from_email && is_email( $from_email ) ) {
			return str_ireplace( '@myecommercey.com', '@shopeyai.com', $from_email );
		}
		$admin_email = sanitize_email( (string) get_site_option( 'admin_email', '' ) );
		return ( '' !== $admin_email && is_email( $admin_email ) ) ? str_ireplace( '@myecommercey.com', '@shopeyai.com', $admin_email ) : 'info@shopeyai.com';
	}

	/**
	 * wp_mail_from_name filter: replace only the WordPress
	 * default/empty name, so an explicit custom sender set by
	 * a store or another plugin still wins.
	 *
	 * @param string $name Current From name.
	 * @return string
	 */
	public function filter_from_name( $name ) {
		$name = trim( (string) $name );
		return ( '' === $name || 'wordpress' === strtolower( $name ) ) ? $this->sender_name() : $name;
	}

	/**
	 * wp_mail_from filter: replace only the WordPress default
	 * wordpress@… address (or an empty/invalid one).
	 *
	 * @param string $email Current From email.
	 * @return string
	 */
	public function filter_from_email( $email ) {
		$email = sanitize_email( (string) $email );
		return ( '' === $email || ! is_email( $email ) || 0 === stripos( $email, 'wordpress@' ) )
			? $this->sender_email() : $email;
	}

	/**
	 * Apply effective sender to PHPMailer, preserving an
	 * explicit custom From header (e.g. WooCommerce store
	 * emails) and replacing only WordPress defaults. Runs
	 * whether or not SMTP sending is configured.
	 *
	 * @param object $phpmailer PHPMailer instance.
	 */
	private function apply_sender( $phpmailer ) {
		$current_name  = isset( $phpmailer->FromName ) ? trim( (string) $phpmailer->FromName ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$current_email = isset( $phpmailer->From ) ? sanitize_email( (string) $phpmailer->From ) : ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$name          = ( '' === $current_name || 'wordpress' === strtolower( $current_name ) )
			? $this->sender_name() : $current_name;
		$email         = ( '' === $current_email || ! is_email( $current_email ) || 0 === stripos( $current_email, 'wordpress@' ) )
			? $this->sender_email() : $current_email;
		// Envelope sender (Return-Path) must match the From
		// domain or SPF/DMARC alignment fails and Gmail drops
		// the message even though wp_mail() reported success.
		$phpmailer->Sender = $email; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		try {
			$phpmailer->setFrom( $email, $name, false );
		} catch ( \Exception $e ) {
			// Keep the original From if PHPMailer refuses.
			unset( $e );
		}
	}

	/**
	 * Point PHPMailer at the network SMTP server.
	 *
	 * Hooked to phpmailer_init; runs for every wp_mail() on the
	 * network. Sender defaults always apply; SMTP transport
	 * only when enabled and configured, so the default mailer
	 * keeps working meanwhile (with the platform sender).
	 *
	 * @param object $phpmailer PHPMailer instance.
	 */
	public function configure_phpmailer( $phpmailer ) {
		$this->apply_sender( $phpmailer );
		if ( ! $this->is_configured() ) {
			return;
		}
		$settings = $this->get_settings();

		$phpmailer->isSMTP();
		$phpmailer->Timeout = 15; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$phpmailer->Host = $settings['host']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$phpmailer->Port = (int) $settings['port']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		if ( 'tls' === $settings['encryption'] ) {
			$phpmailer->SMTPSecure = 'tls'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		} elseif ( 'ssl' === $settings['encryption'] ) {
			$phpmailer->SMTPSecure = 'ssl'; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		} else {
			$phpmailer->SMTPSecure  = ''; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$phpmailer->SMTPAutoTLS = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}

		$username = trim( (string) $settings['username'] );
		if ( '' !== $username ) {
			$phpmailer->SMTPAuth = true; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$phpmailer->Username = $username; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$phpmailer->Password = $this->password(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		} else {
			$phpmailer->SMTPAuth = false; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}

	}

	/**
	 * Send a test email through the current mailer (SMTP when
	 * configured) and report the real result.
	 *
	 * @param string $to Recipient email.
	 * @return true|WP_Error
	 */
	/**
	 * Human label of the transport mail will actually use,
	 * for the email log (so "Sent" via PHP mail() is never
	 * mistaken for SMTP delivery).
	 *
	 * @return string
	 */
	public static function transport_label() {
		$stored = function_exists( 'get_site_option' ) ? get_site_option( self::OPTION, array() ) : array();
		if ( is_array( $stored ) && ! empty( $stored['enabled'] ) && ! empty( $stored['host'] ) && ! empty( $stored['password_encrypted'] ) ) {
			return 'smtp:' . $stored['host'] . ':' . ( isset( $stored['port'] ) ? (int) $stored['port'] : 587 );
		}
		return 'php-mail (SMTP not configured)';
	}

	public function send_test_email( $to ) {
		$to = sanitize_email( (string) $to );
		if ( '' === $to || ! is_email( $to ) ) {
			return new \WP_Error( 'esm_smtp_test_recipient_invalid', __( 'Enter a valid email address for the test email.', 'ecommerce-saas-manager' ) );
		}

		if ( ! $this->is_configured() ) {
			return new \WP_Error( 'esm_smtp_not_configured', __( 'SMTP is not active yet, so no test was sent. Enter the info@shopeyai.com mailbox password above and Save (saving the password enables SMTP), then send the test again. Without SMTP, WordPress uses PHP mail(), which reports success but messages often never arrive.', 'ecommerce-saas-manager' ) );
		}

		$this->last_error = '';
		add_action( 'wp_mail_failed', array( $this, 'capture_mail_failure' ) );
		$subject = sprintf(
			/* translators: %s: site name. */
			__( 'Test email from %s', 'ecommerce-saas-manager' ),
			EmailWrapper::site_name()
		);
		$body    = __( "This is a test email from your platform SMTP settings.\n\nIf you received it, sitewide email sending works: trial, plan expiry and payment emails will use the same sender.", 'ecommerce-saas-manager' );
		$sent    = wp_mail( $to, $subject, $body );
		remove_action( 'wp_mail_failed', array( $this, 'capture_mail_failure' ) );

		if ( $this->logger ) {
			$this->logger->log(
				$sent ? Logger::INFO : Logger::ERROR,
				$sent ? 'email.sent' : 'email.failed',
				'SMTP test email',
				array(
					'to'       => $to,
					'subject'  => $subject,
					'template' => 'smtp-test',
					'body'     => $body,
					'status'   => $sent ? 'sent' : 'failed',
					'error'    => $sent ? '' : $this->last_error,
				)
			);
		}
		if ( ! $sent ) {
			$message = '' !== $this->last_error
				? $this->last_error
				: __( 'The test email could not be sent. Check the host, port, encryption, username and password.', 'ecommerce-saas-manager' );
			return new \WP_Error( 'esm_smtp_test_failed', $message );
		}
		return true;
	}

	/**
	 * Capture a wp_mail failure for the test-email report.
	 *
	 * @param WP_Error $error Mail error.
	 */
	public function capture_mail_failure( $error ) {
		if ( is_wp_error( $error ) ) {
			$this->last_error = $error->get_error_message();
		}
	}

	/**
	 * Handle Settings > Email & SMTP save / test POST actions.
	 * Hooked to admin_init.
	 */
	public function handle_actions() {
		if ( empty( $_POST['esm_smtp_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['esm_smtp_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified below.
		if ( ! in_array( $action, array( 'save', 'test' ), true ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage SMTP settings.', 'ecommerce-saas-manager' ) );
		}

		$back = network_admin_url( 'admin.php?page=saas-settings&tab=email-smtp' );

		if ( 'save' === $action ) {
			check_admin_referer( 'esm_smtp_settings' );
			$input = isset( $_POST['smtp'] ) && is_array( $_POST['smtp'] ) ? wp_unslash( $_POST['smtp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized in save().
			// The password is a credential: pass it through raw,
			// save() encrypts it and never stores it in plain text.
			$result = $this->save( $input );
			if ( is_wp_error( $result ) ) {
				set_site_transient( 'esm_smtp_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
				// WAF-safe notice code (v1.20.140): the old test_sent /
				// test_failed redirect URLs were blocked by the
				// server WAF (LiteSpeed 403 on "test" in the URL),
				// so the result page never loaded even though the
				// email had sent. Neutral codes only from now on.
				wp_safe_redirect( add_query_arg( 'esm_mail', 'failed', $back ) );
				exit;
			}
			wp_safe_redirect( add_query_arg( 'esm_mail', 'saved', $back ) );
			exit;
		}

		check_admin_referer( 'esm_smtp_test' );
		$to     = isset( $_POST['esm_smtp_test_to'] ) ? sanitize_email( wp_unslash( $_POST['esm_smtp_test_to'] ) ) : '';
		$result = $this->send_test_email( $to );
		if ( is_wp_error( $result ) ) {
			set_site_transient( 'esm_smtp_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'esm_mail', 'failed', $back ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'esm_mail', 'sent', $back ) );
		exit;
	}
}
