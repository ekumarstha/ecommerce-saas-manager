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
 * SMTP plugin is not needed. When disabled or incomplete,
 * WordPress keeps its default mailer and nothing changes.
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
			'host'               => '',
			'port'               => 587,
			'encryption'         => 'tls',
			'username'           => '',
			'password_encrypted' => '',
			'from_name'          => '',
			'from_email'         => '',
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
	 * Point PHPMailer at the network SMTP server.
	 *
	 * Hooked to phpmailer_init; runs for every wp_mail() on the
	 * network. No-op until SMTP is enabled and configured, so
	 * the default WordPress mailer keeps working meanwhile.
	 *
	 * @param object $phpmailer PHPMailer instance.
	 */
	public function configure_phpmailer( $phpmailer ) {
		if ( ! $this->is_configured() ) {
			return;
		}
		$settings = $this->get_settings();

		$phpmailer->isSMTP();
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

		$from_email = sanitize_email( (string) $settings['from_email'] );
		if ( '' !== $from_email && is_email( $from_email ) ) {
			$from_name = trim( (string) $settings['from_name'] );
			try {
				$phpmailer->setFrom( $from_email, '' !== $from_name ? $from_name : $from_email, false );
			} catch ( \Exception $e ) {
				// Keep the original From if PHPMailer refuses.
				unset( $e );
			}
		} elseif ( '' !== trim( (string) $settings['from_name'] ) ) {
			$phpmailer->FromName = trim( (string) $settings['from_name'] ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}
	}

	/**
	 * Send a test email through the current mailer (SMTP when
	 * configured) and report the real result.
	 *
	 * @param string $to Recipient email.
	 * @return true|WP_Error
	 */
	public function send_test_email( $to ) {
		$to = sanitize_email( (string) $to );
		if ( '' === $to || ! is_email( $to ) ) {
			return new \WP_Error( 'esm_smtp_test_recipient_invalid', __( 'Enter a valid email address for the test email.', 'ecommerce-saas-manager' ) );
		}

		$this->last_error = '';
		add_action( 'wp_mail_failed', array( $this, 'capture_mail_failure' ) );
		$sent = wp_mail(
			$to,
			sprintf(
				/* translators: %s: site name. */
				__( 'Test email from %s', 'ecommerce-saas-manager' ),
				get_site_option( 'site_name', 'MyEcommercey' )
			),
			__( "This is a test email from your platform SMTP settings.\n\nIf you received it, sitewide email sending works: trial, plan expiry and payment emails will use the same sender.", 'ecommerce-saas-manager' )
		);
		remove_action( 'wp_mail_failed', array( $this, 'capture_mail_failure' ) );

		if ( $this->logger ) {
			$this->logger->log(
				$sent ? Logger::INFO : Logger::ERROR,
				$sent ? 'email.sent' : 'email.failed',
				'SMTP test email',
				array(
					'to'       => $to,
					'subject'  => 'SMTP test email',
					'template' => 'smtp-test',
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
				wp_safe_redirect( add_query_arg( 'esm_smtp_saved', 'error', $back ) );
				exit;
			}
			wp_safe_redirect( add_query_arg( 'esm_smtp_saved', '1', $back ) );
			exit;
		}

		check_admin_referer( 'esm_smtp_test' );
		$to     = isset( $_POST['esm_smtp_test_to'] ) ? sanitize_email( wp_unslash( $_POST['esm_smtp_test_to'] ) ) : '';
		$result = $this->send_test_email( $to );
		if ( is_wp_error( $result ) ) {
			set_site_transient( 'esm_smtp_error_' . get_current_user_id(), $result->get_error_message(), 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( 'esm_smtp_saved', 'test_failed', $back ) );
			exit;
		}
		wp_safe_redirect( add_query_arg( 'esm_smtp_saved', 'test_sent', $back ) );
		exit;
	}
}
