<?php
/**
 * Shared helpers for the website-builder admin pages.
 *
 * @package EcommerceSaasManager\Modules\WebsiteTypes
 */

namespace EcommerceSaasManager\Modules\WebsiteTypes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notice/redirect/form helpers.
 */
trait BuilderAdminTrait {

	/**
	 * Require platform management access.
	 */
	private function require_platform_manager() {
		if ( ! current_user_can( 'manage_network' ) && ! current_user_can( 'manage_saas_platform' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage the website builder.', 'ecommerce-saas-manager' ) );
		}
	}

	/**
	 * Render redirect notice, if any.
	 */
	private function render_notice() {
		if ( empty( $_GET['esm_notice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only, escaped.
			return;
		}
		$type    = 'error' === sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) ? 'error' : 'success'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$message = isset( $_GET['esm_message'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $message ) {
			printf(
				'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
				esc_attr( $type ),
				esc_html( $message )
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
	 * Text input row.
	 *
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param bool   $required Required attribute.
	 * @param string $help Help text.
	 */
	private function text_row( $name, $label, $value, $required = false, $help = '' ) {
		$id = 'esm-' . sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		printf(
			'<tr><th scope="row"><label for="%s">%s</label></th><td><input id="%s" name="%s" type="text" value="%s" class="regular-text"%s>%s</td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( (string) $value ),
			$required ? ' required' : '',
			'' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Textarea row.
	 *
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param int    $rows Rows.
	 * @param string $help Help text.
	 */
	private function textarea_row( $name, $label, $value, $rows = 3, $help = '' ) {
		$id = 'esm-' . sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		printf(
			'<tr><th scope="row"><label for="%s">%s</label></th><td><textarea id="%s" name="%s" rows="%d" class="large-text">%s</textarea>%s</td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $id ),
			esc_attr( $name ),
			(int) $rows,
			esc_textarea( (string) $value ),
			'' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	/**
	 * Select row.
	 *
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param array  $options Value => label.
	 * @param string $selected Selected value.
	 */
	private function select_row( $name, $label, $options, $selected ) {
		$id = 'esm-' . sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		printf(
			'<tr><th scope="row"><label for="%s">%s</label></th><td><select id="%s" name="%s">',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $id ),
			esc_attr( $name )
		);
		foreach ( $options as $value => $option_label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $value ),
				selected( (string) $selected, (string) $value, false ),
				esc_html( $option_label )
			);
		}
		echo '</select></td></tr>';
	}

	/**
	 * Checkbox row.
	 *
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param bool   $checked Checked.
	 */
	private function checkbox_row( $name, $label, $checked ) {
		printf(
			'<tr><th scope="row">%s</th><td><label><input name="%s" type="checkbox" value="1"%s> %s</label></td></tr>',
			esc_html( $label ),
			esc_attr( $name ),
			checked( (bool) $checked, true, false ),
			esc_html__( 'Yes', 'ecommerce-saas-manager' )
		);
	}

	/**
	 * Number input row.
	 *
	 * @param string $name Input name.
	 * @param string $label Label.
	 * @param mixed  $value Value.
	 * @param string $step Step attribute.
	 */
	private function number_row( $name, $label, $value, $step = '1' ) {
		$id = 'esm-' . sanitize_key( str_replace( array( '[', ']' ), '-', $name ) );
		printf(
			'<tr><th scope="row"><label for="%s">%s</label></th><td><input id="%s" name="%s" type="number" step="%s" value="%s" class="regular-text"></td></tr>',
			esc_attr( $id ),
			esc_html( $label ),
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( $step ),
			esc_attr( null === $value ? '' : (string) $value )
		);
	}
}
