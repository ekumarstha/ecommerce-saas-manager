<?php
/**
 * General branded email wrapper (v1.20.23).
 *
 * One nice template for every outgoing platform email:
 * platform logo header, subject heading, body, optional CTA
 * button and a footer with dashboard/support links.
 *
 * BillingNotifier template emails use wrap() directly. The
 * wp_mail filter applies the same wrapper to every other
 * outgoing email on the network (SMTP test, WordPress core
 * password reset / new user, store plain-text emails, ...)
 * that is not already a full HTML document — WooCommerce
 * order emails keep their own store template. Already
 * wrapped mail (marker comment) is never wrapped twice.
 *
 * @package EcommerceSaasManager\Modules\Email
 */

namespace EcommerceSaasManager\Modules\Email;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Branded HTML email wrapper.
 */
class EmailWrapper {

	/**
	 * Marker so wrapped mail is never wrapped again.
	 */
	const MARKER = '<!-- esm-email-wrapper -->';

	/**
	 * Hook the wrapper into every outgoing wp_mail().
	 */
	public static function register() {
		add_filter( 'wp_mail', array( __CLASS__, 'filter_wp_mail' ), 20 );
	}

	/**
	 * Platform (main site) name.
	 *
	 * @return string
	 */
	public static function site_name() {
		$name = trim( (string) get_site_option( 'site_name', '' ) );
		// Rebrand: a stored legacy platform name displays as Shopeyai
		// without rewriting the network option.
		if ( '' === $name || in_array( strtolower( $name ), array( 'myecommercey', 'myecommercey.com' ), true ) ) {
			return 'Shopeyai';
		}
		return $name;
	}

	/**
	 * Platform logo URL: main site custom logo, else the
	 * main theme's bundled logo file (assets/images/logo.png,
	 * the same image the platform header shows), else this
	 * plugin's bundled copy of the platform logo, else the
	 * main site icon. The actual logo image is always used;
	 * text is only a last resort if every file is missing.
	 *
	 * @return string
	 */
	public static function logo_url() {
		// Rebrand: bundled Shopeyai logo wins over any legacy
		// Customizer logo still stored on the main site.
		if ( defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ) {
			return str_ireplace( 'myecommercey.com', 'shopeyai.com', ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/images/logo.png' );
		}
		$url      = '';
		$main_id  = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 0;
		$switched = false;
		if ( $main_id > 0 && function_exists( 'switch_to_blog' ) && get_current_blog_id() !== $main_id ) {
			switch_to_blog( $main_id );
			$switched = true;
		}
		$logo_id = (int) get_theme_mod( 'custom_logo' );
		if ( $logo_id > 0 ) {
			$src = wp_get_attachment_image_src( $logo_id, 'full' );
			if ( is_array( $src ) && ! empty( $src[0] ) ) {
				$url = (string) $src[0];
			}
		}
		if ( '' === $url ) {
			// Main theme logo file (platform header image).
			foreach ( array( get_stylesheet_directory(), get_template_directory() ) as $theme_dir ) {
				if ( $theme_dir && file_exists( $theme_dir . '/assets/images/logo.png' ) ) {
					$theme_uri = ( get_stylesheet_directory() === $theme_dir )
						? get_stylesheet_directory_uri()
						: get_template_directory_uri();
					$url = $theme_uri . '/assets/images/logo.png';
					break;
				}
			}
		}
		if ( $switched ) {
			restore_current_blog();
		}
		if ( '' === $url && defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ) {
			// Bundled copy of the platform logo shipped with
			// this plugin, so the header image never depends
			// on theme/customizer state.
			$url = ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/images/logo.png';
		}
		return $url;
	}

	/**
	 * Body text/fragment to safe email HTML. Plain text is
	 * escaped, paragraphed and bare URLs linkified; bodies
	 * that already contain HTML are used as-is (kses).
	 *
	 * @param string $body Raw body.
	 * @return string
	 */
	public static function content_html( $body ) {
		$body = trim( (string) $body );
		if ( '' === $body ) {
			return '';
		}
		if ( preg_match( '/<\s*(p|div|table|br|a|strong|ul|ol|h[1-6])\b/i', $body ) ) {
			return wp_kses_post( $body );
		}
		$content = '';
		foreach ( (array) preg_split( "/\n\s*\n/", $body ) as $paragraph ) {
			$paragraph = trim( (string) $paragraph );
			if ( '' === $paragraph ) {
				continue;
			}
			$content .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.65;color:#24304d;">'
				. nl2br( esc_html( $paragraph ) ) . '</p>';
		}
		return (string) preg_replace(
			'#(https?://[^\s<]+)#',
			'<a href="$1" style="color:#0866f5;text-decoration:underline;word-break:break-all;">$1</a>',
			$content
		);
	}

	/**
	 * Wrap a subject + body in the general email template:
	 * logo header, heading, body, CTA button, footer.
	 *
	 * @param string $subject   Subject (also the heading).
	 * @param string $body      Plain text or HTML fragment.
	 * @param string $cta_label Optional button label.
	 * @param string $cta_url   Optional button URL.
	 * @param string $site_name Platform name (default main site).
	 * @return string Full HTML email.
	 */
	public static function wrap( $subject, $body, $cta_label = '', $cta_url = '', $site_name = '' ) {
		$site_name = '' !== trim( (string) $site_name ) ? (string) $site_name : self::site_name();
		if ( in_array( strtolower( trim( $site_name ) ), array( 'myecommercey', 'myecommercey.com' ), true ) ) { $site_name = 'Shopeyai'; }
		$subject = str_ireplace( array( 'myecommercey.com', 'MyEcommercey', 'MyeCommercey' ), array( 'shopeyai.com', 'Shopeyai', 'Shopeyai' ), (string) $subject );
		$body = str_ireplace( array( 'myecommercey.com', 'MyEcommercey', 'MyeCommercey' ), array( 'shopeyai.com', 'Shopeyai', 'Shopeyai' ), (string) $body );
		$heading   = trim( preg_replace( '/^\[[^\]]+\]\s*/', '', (string) $subject ) );
		if ( '' === $heading ) {
			$heading = $site_name;
		}
		$home_url      = 'https://shopeyai.com/';
		$dashboard_url = 'https://shopeyai.com/dashboard/';
		$support_email = str_ireplace( '@myecommercey.com', '@shopeyai.com', (string) get_site_option( 'admin_email', 'info@shopeyai.com' ) );
		$logo_url      = self::logo_url();

		if ( '' !== $logo_url ) {
			$header = '<a href="' . esc_url( $home_url ) . '" style="text-decoration:none;">'
				. '<img src="' . esc_url( $logo_url ) . '" alt="' . esc_attr( $site_name ) . '" '
				. 'style="display:block;max-width:220px;max-height:64px;width:auto;height:auto;border:0;"></a>';
		} else {
			$header = '<a href="' . esc_url( $home_url ) . '" style="text-decoration:none;font-size:24px;font-weight:800;color:#09285d;">'
				. esc_html( $site_name ) . '</a>';
		}

		$button = '';
		if ( '' !== trim( (string) $cta_label ) && '' !== trim( (string) $cta_url ) ) {
			$button = '<p style="margin:26px 0 10px;text-align:center;">'
				. '<a href="' . esc_url( $cta_url ) . '" style="display:inline-block;background:#0866f5;color:#ffffff;'
				. 'font-size:15px;font-weight:700;text-decoration:none;padding:14px 32px;border-radius:10px;">'
				. esc_html( $cta_label ) . '</a></p>';
		}

		$footer_links = '<a href="' . esc_url( $dashboard_url ) . '" style="color:#0866f5;text-decoration:none;font-weight:600;">'
			. esc_html__( 'Open your dashboard', 'ecommerce-saas-manager' ) . '</a>';
		if ( '' !== $support_email && is_email( $support_email ) ) {
			$footer_links .= ' &nbsp;·&nbsp; <a href="mailto:' . esc_attr( $support_email ) . '" style="color:#0866f5;text-decoration:none;font-weight:600;">'
				. esc_html( $support_email ) . '</a>';
		}

		return '<!DOCTYPE html><html><head><meta charset="UTF-8">'
			. '<meta name="viewport" content="width=device-width,initial-scale=1">'
			. '<title>' . esc_html( $heading ) . '</title></head>'
			. '<body style="margin:0;padding:0;background:#eef2f8;font-family:-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;">'
			. self::MARKER
			. '<div style="display:none;max-height:0;overflow:hidden;">' . esc_html( $heading ) . '</div>'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f8;padding:28px 12px;">'
			. '<tr><td align="center">'
			. '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 2px 12px rgba(16,35,68,.10);">'
			// Header: platform logo on white + brand accent bar.
			. '<tr><td style="padding:24px 32px 18px;background:#ffffff;">' . $header
			. '<span style="display:block;font-size:11px;font-weight:700;color:#7a879e;margin-top:8px;letter-spacing:1.2px;">'
			. esc_html__( 'SMART ECOMMERCE WEBSITE BUILDER', 'ecommerce-saas-manager' ) . '</span></td></tr>'
			. '<tr><td style="height:4px;line-height:4px;font-size:0;background:#0866f5;">&nbsp;</td></tr>'
			// Body.
			. '<tr><td style="padding:30px 32px 14px;">'
			. '<h1 data-esm-preview-subject style="margin:0 0 18px;font-size:21px;line-height:1.35;color:#102344;">'
			. esc_html( $heading ) . '</h1>'
			. '<div data-esm-preview-body>' . self::content_html( $body ) . '</div>'
			. $button
			. '</td></tr>'
			// Footer.
			. '<tr><td style="padding:20px 32px 26px;border-top:1px solid #e5ebf5;background:#f8fafd;">'
			. '<p style="margin:0 0 8px;font-size:13px;line-height:1.6;">' . $footer_links . '</p>'
			. '<p style="margin:0;font-size:12px;line-height:1.6;color:#7a879e;">'
			. esc_html(
				sprintf(
					/* translators: %s: site name. */
					__( 'You received this email because you have an account at %s.', 'ecommerce-saas-manager' ),
					$site_name
				)
			)
			. '<br>&copy; ' . esc_html( gmdate( 'Y' ) ) . ' ' . esc_html( $site_name ) . '. '
			. esc_html__( 'All rights reserved.', 'ecommerce-saas-manager' )
			. '</p></td></tr>'
			. '</table></td></tr></table></body></html>';
	}

	/**
	 * wp_mail filter: wrap every outgoing email that is not
	 * already wrapped and not already a full HTML document
	 * (WooCommerce/store templates keep their own design).
	 *
	 * @param array $args wp_mail args (to/subject/message/headers/attachments).
	 * @return array
	 */
	public static function filter_wp_mail( $args ) {
		if ( ! is_array( $args ) || empty( $args['message'] ) || ! is_string( $args['message'] ) ) {
			return $args;
		}
		$message = $args['message'];
		if ( false !== strpos( $message, self::MARKER )
			|| preg_match( '/<!DOCTYPE|<html[\s>]/i', $message ) ) {
			return $args;
		}
		$args['message'] = self::wrap(
			isset( $args['subject'] ) ? (string) $args['subject'] : '',
			$message
		);
		$args['headers'] = self::html_headers( isset( $args['headers'] ) ? $args['headers'] : array() );
		return $args;
	}

	/**
	 * Force a text/html Content-Type header, keeping others.
	 *
	 * @param string|array $headers Existing headers.
	 * @return array
	 */
	private static function html_headers( $headers ) {
		if ( is_string( $headers ) ) {
			$headers = array_filter( array_map( 'trim', preg_split( "/\r\n|\n|\r/", $headers ) ) );
		}
		$kept = array();
		foreach ( (array) $headers as $header ) {
			if ( is_string( $header ) && 0 === stripos( $header, 'content-type:' ) ) {
				continue;
			}
			$kept[] = $header;
		}
		$kept[] = 'Content-Type: text/html; charset=UTF-8';
		return $kept;
	}
}
