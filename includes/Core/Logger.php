<?php
/**
 * Centralized logging with severity levels.
 *
 * Logs go to the network tables `saas_system_logs` (operational events)
 * and `saas_audit_logs` (administrative / security-relevant events).
 * Passwords, secrets, tokens and card data are NEVER logged: context
 * values are passed through redact_context() first.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logger service.
 */
class Logger {

	const DEBUG    = 'debug';
	const INFO     = 'info';
	const NOTICE   = 'notice';
	const WARNING  = 'warning';
	const ERROR    = 'error';
	const CRITICAL = 'critical';

	/**
	 * Context key fragments whose values must never be logged.
	 *
	 * @var string[]
	 */
	private static $sensitive_fragments = array(
		'password',
		'passwd',
		'secret',
		'token',
		'card',
		'cvv',
		'private_key',
		'client_secret',
		'access_token',
		'api_key',
		'api_secret',
		'encryption_key',
		'auth',
		'ssn',
	);

	/**
	 * Log an operational event to the system log table.
	 *
	 * @param string $level      One of the Logger::* severity constants.
	 * @param string $event_type Short machine-readable event type, e.g. 'provisioning.failed'.
	 * @param string $message    Human-readable message.
	 * @param array  $context    Extra data (redacted automatically).
	 * @param int    $blog_id    Site ID the event belongs to (0 = network).
	 * @return bool True on successful insert.
	 */
	public function log( $level, $event_type, $message, $context = array(), $blog_id = 0 ) {
		global $wpdb;

		$levels = array( self::DEBUG, self::INFO, self::NOTICE, self::WARNING, self::ERROR, self::CRITICAL );
		if ( ! in_array( $level, $levels, true ) ) {
			$level = self::INFO;
		}

		$result = $wpdb->insert(
			$wpdb->base_prefix . 'saas_system_logs',
			array(
				'blog_id'      => absint( $blog_id ),
				'event_type'   => self::sanitize_event_type( $event_type ),
				'severity'     => $level,
				'message'      => sanitize_text_field( $message ),
				'context_json' => wp_json_encode( self::redact_context( (array) $context ) ),
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Log an administrative / security-relevant event to the audit log.
	 *
	 * @param string $event_type Short machine-readable event type.
	 * @param string $message    Human-readable message.
	 * @param array  $context    Extra data (redacted automatically).
	 * @param int    $blog_id    Site ID the event belongs to (0 = network).
	 * @return bool True on successful insert.
	 */
	public function audit( $event_type, $message, $context = array(), $blog_id = 0 ) {
		global $wpdb;

		$result = $wpdb->insert(
			$wpdb->base_prefix . 'saas_audit_logs',
			array(
				'user_id'      => get_current_user_id(),
				'blog_id'      => absint( $blog_id ),
				'event_type'   => self::sanitize_event_type( $event_type ),
				'severity'     => self::INFO,
				'message'      => sanitize_text_field( $message ),
				'context_json' => wp_json_encode( self::redact_context( (array) $context ) ),
				'ip_address'   => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $result;
	}

	/**
	 * Convenience wrapper: debug level.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param array  $context    Context data.
	 * @param int    $blog_id    Site ID.
	 * @return bool
	 */
	public function debug( $event_type, $message, $context = array(), $blog_id = 0 ) {
		return $this->log( self::DEBUG, $event_type, $message, $context, $blog_id );
	}

	/**
	 * Convenience wrapper: info level.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param array  $context    Context data.
	 * @param int    $blog_id    Site ID.
	 * @return bool
	 */
	public function info( $event_type, $message, $context = array(), $blog_id = 0 ) {
		return $this->log( self::INFO, $event_type, $message, $context, $blog_id );
	}

	/**
	 * Convenience wrapper: warning level.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param array  $context    Context data.
	 * @param int    $blog_id    Site ID.
	 * @return bool
	 */
	public function warning( $event_type, $message, $context = array(), $blog_id = 0 ) {
		return $this->log( self::WARNING, $event_type, $message, $context, $blog_id );
	}

	/**
	 * Convenience wrapper: error level.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param array  $context    Context data.
	 * @param int    $blog_id    Site ID.
	 * @return bool
	 */
	public function error( $event_type, $message, $context = array(), $blog_id = 0 ) {
		return $this->log( self::ERROR, $event_type, $message, $context, $blog_id );
	}

	/**
	 * Convenience wrapper: critical level.
	 *
	 * @param string $event_type Event type.
	 * @param string $message    Message.
	 * @param array  $context    Context data.
	 * @param int    $blog_id    Site ID.
	 * @return bool
	 */
	public function critical( $event_type, $message, $context = array(), $blog_id = 0 ) {
		return $this->log( self::CRITICAL, $event_type, $message, $context, $blog_id );
	}

	/**
	 * Sanitize an event type, keeping dots/underscores so
	 * 'email.sent' stays 'email.sent' (sanitize_key() would
	 * strip the dot to 'emailsent' and break log filters).
	 *
	 * @param string $event_type Raw event type.
	 * @return string
	 */
	public static function sanitize_event_type( $event_type ) {
		$clean = preg_replace( '/[^a-z0-9._-]/', '', strtolower( (string) $event_type ) );
		return '' !== $clean ? $clean : 'event';
	}

	/**
	 * Redact sensitive values from a context array (pure function, no
	 * WordPress dependency, so it is unit-testable).
	 *
	 * Any value whose key contains a sensitive fragment is replaced with
	 * '[redacted]'. Long digit sequences (13-19 digits, card-shaped) in
	 * string values are redacted too. Nested arrays are handled
	 * recursively.
	 *
	 * @param array $context Raw context data.
	 * @return array Redacted context data.
	 */
	public static function redact_context( $context ) {
		$redacted = array();

		foreach ( (array) $context as $key => $value ) {
			$key_lower = strtolower( (string) $key );

			foreach ( self::$sensitive_fragments as $fragment ) {
				if ( false !== strpos( $key_lower, $fragment ) ) {
					$redacted[ $key ] = '[redacted]';
					continue 2;
				}
			}

			if ( is_array( $value ) ) {
				$redacted[ $key ] = self::redact_context( $value );
			} elseif ( is_string( $value ) ) {
				$redacted[ $key ] = preg_replace( '/\b\d{13,19}\b/', '[redacted-card]', $value );
			} else {
				$redacted[ $key ] = $value;
			}
		}

		return $redacted;
	}
}
