<?php
/**
 * Shared helpers for the Phase 3 billing admin pages.
 *
 * @package EcommerceSaasManager\Modules\Payments
 */

namespace EcommerceSaasManager\Modules\Payments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice/redirect/formatting helpers.
 */
trait BillingAdminTrait {

	/**
	 * Notice from redirect query args.
	 *
	 * @return array|null {type, message}
	 */
	private function notice_from_query() {
		if ( empty( $_GET['esm_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, escaped.
			return null;
		}
		return array(
			'type'    => 'error' === sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) ? 'error' : 'success', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'message' => isset( $_GET['esm_message'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_message'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);
	}

	/**
	 * Render the notice, if any.
	 */
	private function render_notice() {
		$notice = $this->notice_from_query();
		if ( $notice && '' !== $notice['message'] ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
		}
	}

	/**
	 * Redirect with a notice, then exit.
	 *
	 * @param string $url Base URL.
	 * @param bool   $is_error Error notice.
	 * @param string $message Message.
	 */
	private function redirect_with_notice( $url, $is_error, $message ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'esm_notice'  => $is_error ? 'error' : 'success',
					'esm_message' => $message,
				),
				$url
			)
		);
		exit;
	}

	/**
	 * Format money for display.
	 *
	 * @param float  $amount Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	private function money( $amount, $currency ) {
		return esc_html( $currency . ' ' . number_format_i18n( (float) $amount, 2 ) );
	}

	/**
	 * Owner label: bold name, small truncated email below.
	 *
	 * @param int $owner_id User ID.
	 * @return string Escaped label.
	 */
	private function owner_label( $owner_id ) {
		$user = get_userdata( absint( $owner_id ) );
		if ( ! $user ) {
			return esc_html( sprintf( '#%d', (int) $owner_id ) );
		}
		return '<span class="esm-owner-cell"><strong class="esm-owner-name">' . esc_html( $user->display_name ) . '</strong><span class="esm-owner-email" title="' . esc_attr( $user->user_email ) . '">' . esc_html( $user->user_email ) . '</span></span>';
	}

	/**
	 * Human status label.
	 *
	 * @param string $status Status key.
	 * @return string Escaped label.
	 */
	private function status_label( $status ) {
		return esc_html( ucwords( str_replace( '_', ' ', (string) $status ) ) );
	}

	/**
	 * Date or em dash.
	 *
	 * @param string|null $datetime MySQL datetime.
	 * @return string Escaped.
	 */
	private function date_label( $datetime ) {
		return $datetime ? esc_html( $datetime ) : '—';
	}
}
