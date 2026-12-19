<?php
/**
 * Remaining SaaS Manager admin pages in the shared design layout
 * (v1.19.0): navy hero, small + Add button top right, simple table
 * with proper columns, search + pagination (admin.js), grouped
 * setting cards, mobile one-row sideways scroll.
 *
 * List pages show real data where it exists (installed themes /
 * plugins, bundled website templates, store domains, webhook
 * events, system/audit logs, provisioning jobs, saved settings).
 * Settings-type pages show grouped cards with current values and
 * honest status — no fake save forms for modules not built yet.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

use EcommerceSaasManager\Modules\Authentication\Google\GoogleSettings;
use EcommerceSaasManager\Modules\Email\SmtpService;
use EcommerceSaasManager\Modules\Payments\Stripe\StripeSettings;
use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Designed placeholder/platform pages renderer.
 */
class PlatformAdminPages {

	/**
	 * Render one page by slug.
	 *
	 * @param string $slug  Page slug.
	 * @param string $title Page title.
	 */
	public static function render( $slug, $title ) {
		// Settings page tabs: General | Payments | Email & SMTP |
		// API | Authentication | Cloud R2 | Google Merchant | QuickBooks
		// (v1.19.10/v1.19.15/v1.20.1/v1.20.103). Those pages
		// live here as tabs; their old menu URLs redirect to
		// the matching tab. Email Templates is its own
		// left-menu page again (v1.19.19), not a Settings tab.
		$settings_tab = '';
		if ( 'saas-settings' === $slug ) {
			$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
			$settings_tab = in_array( $requested, array( 'general', 'payments', 'email-smtp', 'api', 'authentication', 'cloud-r2', 'google-merchant', 'quickbooks', 'apps', 'ai-integrations', 'security-flags', 'custom-domains' ), true ) ? $requested : 'general';
			if ( 'payments' === $settings_tab ) {
				$slug = 'saas-payments-settings';
			} elseif ( 'email-smtp' === $settings_tab ) {
				$slug = 'saas-email-smtp';
			} elseif ( 'api' === $settings_tab ) {
				$slug = 'saas-api';
			} elseif ( 'authentication' === $settings_tab ) {
				$slug = 'saas-authentication';
			} elseif ( 'cloud-r2' === $settings_tab ) {
				$slug = 'saas-cloud-settings';
			} elseif ( 'google-merchant' === $settings_tab ) {
				$slug = 'saas-google-merchant';
			} elseif ( 'quickbooks' === $settings_tab ) {
				$slug = 'saas-quickbooks';
			} elseif ( 'apps' === $settings_tab ) {
				$slug = 'saas-apps-settings';
			} elseif ( 'ai-integrations' === $settings_tab ) {
				$slug = 'saas-ai-integrations';
			} elseif ( 'security-flags' === $settings_tab ) {
				$slug = 'saas-security-flags';
			} elseif ( 'custom-domains' === $settings_tab ) {
				$slug = 'saas-custom-domains';
			}
		}

		$page = self::definition( $slug, $title );

		echo '<div class="wrap esm-design-page" data-esm-noun="' . esc_attr( $page['noun'] ) . '">';
		echo '<h1>' . esc_html( $title ) . '</h1>';

		if ( '' !== $settings_tab ) {
			$tabs = array(
				'general'         => 'General',
				'payments'        => 'Payments',
				'email-smtp'      => 'Email & SMTP',
				'api'             => 'API',
				'authentication'  => 'Authentication',
				'cloud-r2'        => 'Cloud R2',
				'google-merchant' => 'Google Merchant',
				'quickbooks'      => 'QuickBooks',
				'apps'            => 'Apps',
				'ai-integrations' => 'AI Integrations',
				'security-flags'  => 'Security Flags',
				'custom-domains'  => 'Custom Domains',
			);
			echo '<nav class="esm-onboarding-tabs" aria-label="' . esc_attr__( 'Settings tabs', 'ecommerce-saas-manager' ) . '">';
			foreach ( $tabs as $tab_key => $tab_label ) {
				printf(
					'<a class="esm-onboarding-tab%s" href="%s"%s>%s</a>',
					$tab_key === $settings_tab ? ' is-active' : '',
					esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=' . $tab_key ) ),
					$tab_key === $settings_tab ? ' aria-current="page"' : '',
					esc_html( $tab_label )
				);
			}
			echo '</nav>';
		}

		if ( 'saas-payments-settings' === $slug ) {
			self::render_payments_settings();
			echo '</div>';
			return;
		}
		if ( 'saas-authentication' === $slug ) {
			self::render_authentication();
			echo '</div>';
			return;
		}
		if ( 'saas-email-smtp' === $slug ) {
			self::render_smtp_settings();
			echo '</div>';
			return;
		}
		if ( 'saas-cloud-settings' === $slug ) {
			// Cloud R2 tab (v1.20.103): rendered by CloudStorage
			// via hook so its form/handlers stay in one module.
			if ( has_action( 'esm_settings_cloud_r2_tab' ) ) {
				do_action( 'esm_settings_cloud_r2_tab' );
			} else {
				echo '<p>' . esc_html__( 'Cloud R2 settings are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}
		if ( 'saas-google-merchant' === $slug ) {
			// Google Merchant tab (v1.20.103): rendered by the
			// separate Shopeyai Google Merchant plugin via hook;
			// its API settings no longer sit in the left menu.
			if ( has_action( 'esm_settings_google_merchant_tab' ) ) {
				do_action( 'esm_settings_google_merchant_tab' );
			} else {
				echo '<p>' . esc_html__( 'Activate the Shopeyai Google Merchant plugin to manage Google Merchant API settings here.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( 'saas-quickbooks' === $slug ) {
			// QuickBooks tab: platform Intuit app keys rendered by
			// the separate Shopeyai QuickBooks Sync plugin via hook.
			// Platform keys here; each store owner connects their
			// own QuickBooks company from their store.
			if ( has_action( 'esm_settings_quickbooks_tab' ) ) {
				do_action( 'esm_settings_quickbooks_tab' );
			} else {
				echo '<p>' . esc_html__( 'Activate the Shopeyai QuickBooks Sync plugin to manage platform QuickBooks keys here.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( 'saas-apps-settings' === $slug ) {
			// Apps tab (v1.20.172): allow/hide each store app
			// and set free or monthly price; rendered by the
			// StoreApps module via hook.
			if ( has_action( 'esm_settings_apps_tab' ) ) {
				do_action( 'esm_settings_apps_tab' );
			} else {
				echo '<p>' . esc_html__( 'Apps settings are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( 'saas-ai-integrations' === $slug ) {
			// AI Integrations tab (v1.20.196): DeepSeek / Gemini /
			// Claude / OpenAI provider list + per-provider pages,
			// rendered by the Integrations module via hook.
			if ( has_action( 'esm_settings_ai_integrations_tab' ) ) {
				do_action( 'esm_settings_ai_integrations_tab' );
			} else {
				echo '<p>' . esc_html__( 'AI Integrations settings are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( 'saas-security-flags' === $slug ) {
			if ( has_action( 'esm_settings_security_flags_tab' ) ) {
				do_action( 'esm_settings_security_flags_tab' );
			} else {
				echo '<p>' . esc_html__( 'Security Flags settings are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( 'saas-custom-domains' === $slug ) {
			// Custom Domains tab (v1.20.227): automatic CyberPanel
			// alias + SSL worker status/secret, rendered by the
			// Dashboard module via hook.
			if ( has_action( 'esm_settings_custom_domains_tab' ) ) {
				do_action( 'esm_settings_custom_domains_tab' );
			} else {
				echo '<p>' . esc_html__( 'Custom Domains settings are unavailable.', 'ecommerce-saas-manager' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		if ( ! empty( $page['add'] ) ) {
			printf(
				'<a data-esm-design-add-link href="%s">%s</a>',
				esc_url( $page['add'][1] ),
				esc_html( $page['add'][0] )
			);
		}
		if ( ! empty( $page['popup'] ) ) {
			printf(
				'<a data-esm-design-popup="esm-design-popup-content" data-esm-design-title="%s" href="#">%s</a>',
				esc_attr( $page['popup'][1] ),
				esc_html( $page['popup'][0] )
			);
			echo '<div id="esm-design-popup-content" hidden>';
			echo '<section class="esm-design-form-card"><h2>' . esc_html( $page['popup'][1] ) . '</h2>';
			echo '<p>' . esc_html( $page['popup'][2] ) . '</p>';
			if ( ! empty( $page['popup'][3] ) ) {
				printf(
					'<p><a class="button button-primary" href="%s">%s</a></p>',
					esc_url( $page['popup'][3][1] ),
					esc_html( $page['popup'][3][0] )
				);
			}
			echo '</section></div>';
		}

		if ( isset( $page['table'] ) ) {
			self::render_table( $page['table'][0], $page['table'][1], $page['noun'] );
		}
		if ( ! empty( $page['cards'] ) ) {
			echo '<div class="esm-design-cards">';
			foreach ( $page['cards'] as $card ) {
				echo '<section class="esm-design-card"><h2>' . esc_html( $card[0] ) . '</h2>';
				if ( ! empty( $card[1] ) ) {
					echo '<p>' . esc_html( $card[1] ) . '</p>';
				}
				if ( ! empty( $card[2] ) ) {
					echo '<dl>';
					foreach ( $card[2] as $label => $value ) {
						echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
					}
					echo '</dl>';
				}
				if ( ! empty( $card[3] ) ) {
					printf(
						'<p><a class="button" href="%s">%s</a></p>',
						esc_url( $card[3][1] ),
						esc_html( $card[3][0] )
					);
				}
				echo '</section>';
			}
			echo '</div>';
		}
		echo '</div>';
	}


	/**
	 * Left info/status card for a settings split page
	 * (v1.20.22): title + status badge, intro, status rows.
	 *
	 * @param string $title  Card title.
	 * @param string $status Status label (badge), '' for none.
	 * @param string $intro  Intro text, '' for none.
	 * @param array  $rows   Label => value status rows.
	 */
	private static function render_info_card( $title, $status, $intro, $rows ) {
		echo '<aside class="esm-design-card esm-settings-info">';
		printf( '<h2>%s', esc_html( $title ) );
		if ( '' !== $status ) {
			printf(
				' <span class="esm-design-badge %s">%s</span>',
				0 === strpos( $status, 'Active' ) ? 'is-on' : 'is-warn',
				esc_html( $status )
			);
		}
		echo '</h2>';
		if ( '' !== $intro ) {
			echo '<p>' . esc_html( $intro ) . '</p>';
		}
		if ( ! empty( $rows ) ) {
			echo '<dl>';
			foreach ( $rows as $label => $value ) {
				echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
			}
			echo '</dl>';
		}
		echo '</aside>';
	}

	/**
	 * Methods list table (Authentication / Payments settings,
	 * v1.20.22): clicking a method opens its own page.
	 *
	 * @param string $base     Base URL (method arg added).
	 * @param array  $methods  Key => array(label, description, status).
	 * @param string $col2     Second column heading.
	 */
	private static function render_method_list( $base, $methods, $col2 ) {
		echo '<table class="widefat striped esm-design-table"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Method', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th scope="col">' . esc_html( $col2 ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Settings', 'ecommerce-saas-manager' ) . '</span></th>';
		echo '</tr></thead><tbody>';
		foreach ( $methods as $key => $row ) {
			$url = add_query_arg( 'method', $key, $base );
			echo '<tr><td><strong><a href="' . esc_url( $url ) . '">' . esc_html( $row[0] ) . '</a></strong></td>';
			echo '<td>' . esc_html( $row[1] ) . '</td>';
			echo '<td><span class="esm-design-badge ' . ( 0 === strpos( $row[2], 'Active' ) ? 'is-on' : 'is-warn' ) . '">' . esc_html( $row[2] ) . '</span></td>';
			echo '<td><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ecommerce-saas-manager' ) . ' <span aria-hidden="true">&rsaquo;</span></a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Back link to a methods list.
	 *
	 * @param string $base  List URL.
	 * @param string $label Link label.
	 */
	private static function render_back_link( $base, $label ) {
		printf( '<p><a href="%s">&larr; %s</a></p>', esc_url( $base ), esc_html( $label ) );
	}

	/**
	 * Settings > Payments tab (v1.20.1): dedicated Stripe Payment
	 * Settings. Test keys and Live keys are separate sections
	 * (publishable / secret / webhook secret each), one active
	 * mode toggle, encrypted secrets (masked, never shown),
	 * webhook URL + live status. Same storage as the Payments
	 * page form, so both stay in sync.
	 */
	private static function render_payments_settings() {
		$stripe   = new StripeSettings( new Security() );
		$settings = $stripe->get_masked_settings();
		$mode     = 'live' === $settings['mode'] ? 'live' : 'test';
		$saved    = isset( $_GET['esm_stripe_saved'] ) ? sanitize_key( wp_unslash( $_GET['esm_stripe_saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		if ( '1' === $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Stripe settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'error' === $saved ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Stripe settings could not be saved. Please try again.', 'ecommerce-saas-manager' ) . '</p></div>';
		}

		$status = ! empty( $settings['is_configured'] )
			? sprintf(
				/* translators: %s: test or live. */
				__( 'Active (%s mode)', 'ecommerce-saas-manager' ),
				$mode
			)
			: ( ! empty( $settings['enabled'] ) ? __( 'Enabled — add the secret key for the active mode', 'ecommerce-saas-manager' ) : __( 'Not configured', 'ecommerce-saas-manager' ) );

		$base   = network_admin_url( 'admin.php?page=saas-settings&tab=payments' );
		$method = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( $_GET['method'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page switch.

		if ( 'manual' === $method ) {
			self::render_back_link( $base, __( 'Payment methods', 'ecommerce-saas-manager' ) );
			echo '<div class="esm-settings-split">';
			self::render_info_card(
				__( 'Manual payments', 'ecommerce-saas-manager' ),
				'Active',
				__( 'Record payments taken outside Stripe (cash, bank transfer, card terminal) against a subscription.', 'ecommerce-saas-manager' ),
				array()
			);
			echo '<div class="esm-settings-main"><section class="esm-design-form-card">';
			echo '<h2>' . esc_html__( 'Record a manual payment', 'ecommerce-saas-manager' ) . '</h2>';
			echo '<p>' . esc_html__( 'Nothing to configure: manual payments are recorded from the Payments page, and the subscription, invoice and payment records update the same way as a Stripe payment.', 'ecommerce-saas-manager' ) . '</p>';
			printf(
				'<p><a class="button button-primary" href="%s">%s</a></p>',
				esc_url( network_admin_url( 'admin.php?page=saas-subscriptions&tab=payments' ) ),
				esc_html__( 'Open Payments', 'ecommerce-saas-manager' )
			);
			echo '</section></div></div>';
			return;
		}

		if ( 'stripe' !== $method ) {
			self::render_method_list(
				$base,
				array(
					'stripe' => array( 'Stripe', __( 'Card payments via Stripe Checkout (trial or pay now, renewals)', 'ecommerce-saas-manager' ), $status ),
					'manual' => array( __( 'Manual payments', 'ecommerce-saas-manager' ), __( 'Cash, bank transfer or terminal payments recorded by admin', 'ecommerce-saas-manager' ), 'Active' ),
				),
				__( 'What it does', 'ecommerce-saas-manager' )
			);
			return;
		}

		self::render_back_link( $base, __( 'Payment methods', 'ecommerce-saas-manager' ) );
		echo '<div class="esm-settings-split">';
		self::render_info_card(
			'Stripe',
			$status,
			__( 'Owners choose Start free trial (no card) or Pay now in onboarding. Pay now opens Stripe Checkout with the active mode keys; the webhook confirms payment and activates the subscription.', 'ecommerce-saas-manager' ),
			array(
				__( 'Active mode', 'ecommerce-saas-manager' )          => ucfirst( $mode ),
				__( 'Test publishable key', 'ecommerce-saas-manager' ) => '' !== $settings['publishable_key_test'] ? $settings['publishable_key_test'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Test secret key', 'ecommerce-saas-manager' )      => '' !== $settings['secret_key_test_masked'] ? $settings['secret_key_test_masked'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Test webhook secret', 'ecommerce-saas-manager' )  => '' !== $settings['webhook_secret_test_masked'] ? $settings['webhook_secret_test_masked'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Live publishable key', 'ecommerce-saas-manager' ) => '' !== $settings['publishable_key_live'] ? $settings['publishable_key_live'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Live secret key', 'ecommerce-saas-manager' )      => '' !== $settings['secret_key_live_masked'] ? $settings['secret_key_live_masked'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Live webhook secret', 'ecommerce-saas-manager' )  => '' !== $settings['webhook_secret_live_masked'] ? $settings['webhook_secret_live_masked'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Webhook URL', 'ecommerce-saas-manager' )          => $settings['webhook_endpoint'],
			)
		);
		echo '<div class="esm-settings-main">';

		echo '<form method="post" action="' . esc_url( add_query_arg( 'method', 'stripe', network_admin_url( 'admin.php?page=saas-settings&tab=payments' ) ) ) . '" autocomplete="off">';
		wp_nonce_field( 'esm_stripe_settings' );
		echo '<input type="hidden" name="esm_payment_action" value="stripe_settings">';
		echo '<input type="hidden" name="esm_stripe_return" value="settings">';

		echo '<section class="esm-design-form-card">';
		echo '<h2>' . esc_html__( 'Stripe Payment Settings', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Enable Stripe', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<label class="esm-switch"><input type="checkbox" name="stripe[enabled]" value="1"' . checked( ! empty( $settings['enabled'] ), true, false ) . '>';
		echo '<span class="esm-switch-track" aria-hidden="true"><span class="esm-switch-knob"></span></span>';
		echo '<span class="esm-switch-label">' . esc_html__( 'Accept Stripe payments', 'ecommerce-saas-manager' ) . '</span></label></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Active mode', 'ecommerce-saas-manager' ) . '</th><td>';
		foreach ( array( 'test' => __( 'Test', 'ecommerce-saas-manager' ), 'live' => __( 'Live', 'ecommerce-saas-manager' ) ) as $value => $label ) {
			printf(
				'<label style="margin-right:16px"><input type="radio" name="stripe[mode]" value="%s"%s> %s</label>',
				esc_attr( $value ),
				checked( $mode, $value, false ),
				esc_html( $label )
			);
		}
		echo '<p class="description">' . esc_html__( 'Checkout, prices and webhooks use the active mode keys.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="esm-stripe-currency">' . esc_html__( 'Default currency', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="small-text" type="text" id="esm-stripe-currency" name="stripe[currency]" maxlength="3" value="' . esc_attr( $settings['currency'] ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="esm-stripe-webhook-url">' . esc_html__( 'Webhook URL', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="regular-text" type="text" id="esm-stripe-webhook-url" readonly onclick="this.select()" value="' . esc_attr( $settings['webhook_endpoint'] ) . '">';
		echo '<p class="description">' . esc_html__( 'Add this shopeyai.com endpoint in Stripe Dashboard (test mode and live mode separately), then paste each signing secret in its section below. The legacy myecommercey.com endpoint and the alias https://shopeyai.com/?saas_stripe_webhook=1 reach the same handler during the domain move. Checkout payments are also verified on the success return, so recording works even before the webhook secret is set.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
		echo '</tbody></table></section>';

		foreach ( array( 'test' => __( 'Test keys', 'ecommerce-saas-manager' ), 'live' => __( 'Live keys', 'ecommerce-saas-manager' ) ) as $key_mode => $section_title ) {
			echo '<section class="esm-design-form-card">';
			echo '<h2>' . esc_html( $section_title ) . ( $mode === $key_mode ? ' <span class="esm-design-badge">' . esc_html__( 'Active', 'ecommerce-saas-manager' ) . '</span>' : '' ) . '</h2>';
			echo '<table class="form-table" role="presentation"><tbody>';

			printf(
				'<tr><th scope="row"><label for="esm-stripe-pk-%1$s">%2$s</label></th><td><input class="regular-text" type="text" id="esm-stripe-pk-%1$s" name="stripe[publishable_key_%1$s]" autocomplete="off" spellcheck="false" placeholder="pk_%1$s_…" value="%3$s"></td></tr>',
				esc_attr( $key_mode ),
				esc_html__( 'Publishable key', 'ecommerce-saas-manager' ),
				esc_attr( $settings[ 'publishable_key_' . $key_mode ] )
			);
			self::stripe_secret_row( 'secret_key_' . $key_mode, __( 'Secret key', 'ecommerce-saas-manager' ), $settings[ 'secret_key_' . $key_mode . '_masked' ], 'sk_' . $key_mode . '_…' );
			self::stripe_secret_row( 'webhook_secret_' . $key_mode, __( 'Webhook signing secret', 'ecommerce-saas-manager' ), $settings[ 'webhook_secret_' . $key_mode . '_masked' ], 'whsec_…' );

			echo '</tbody></table></section>';
		}

		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save Stripe Settings', 'ecommerce-saas-manager' ) . '</button></p>';
		echo '</form></div></div>';
	}

	/**
	 * Secret row for the Stripe settings form: blank password
	 * input, masked placeholder, clear checkbox. The saved
	 * secret is never rendered; stored encrypted.
	 *
	 * @param string $field       Field key.
	 * @param string $label       Label.
	 * @param string $masked      Masked saved value.
	 * @param string $placeholder Placeholder when not set.
	 */
	private static function stripe_secret_row( $field, $label, $masked, $placeholder ) {
		printf(
			'<tr><th scope="row"><label for="esm-stripe-%1$s">%2$s</label></th><td><input class="regular-text" type="password" id="esm-stripe-%1$s" name="stripe[%1$s]" value="" autocomplete="new-password" spellcheck="false" placeholder="%3$s">',
			esc_attr( $field ),
			esc_html( $label ),
			esc_attr( '' !== $masked ? $masked : $placeholder )
		);
		if ( '' !== $masked ) {
			printf(
				' <label><input type="checkbox" name="stripe[clear_%1$s]" value="1"> %2$s</label>',
				esc_attr( $field ),
				esc_html__( 'Remove saved value', 'ecommerce-saas-manager' )
			);
		}
		echo '<p class="description">' . esc_html__( 'Leave blank to keep the saved value. Stored encrypted; never shown in full.', 'ecommerce-saas-manager' ) . '</p></td></tr>';
	}


	/**
	 * Settings > Email & SMTP tab (v1.20.5): sitewide SMTP form
	 * (host/port/encryption/username/password/from) + test email.
	 * When enabled, every wp_mail() on the network uses this
	 * server, so the WP Mail SMTP plugin is not needed.
	 */
	private static function render_smtp_settings() {
		$smtp     = new SmtpService( new Security() );
		$settings = $smtp->get_settings();
		// WAF-safe notice codes (v1.20.140): esm_mail=saved|sent|failed.
		// The old test_sent notice URL 403'd at the server WAF.
		$saved    = isset( $_GET['esm_mail'] ) ? sanitize_key( wp_unslash( $_GET['esm_mail'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		if ( '' === $saved && isset( $_GET['esm_smtp_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- legacy notice flag.
			$legacy = array( '1' => 'saved', 'test_sent' => 'sent', 'error' => 'failed', 'test_failed' => 'failed' );
			$old    = sanitize_key( wp_unslash( $_GET['esm_smtp_saved'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$saved  = isset( $legacy[ $old ] ) ? $legacy[ $old ] : '';
		}
		if ( 'saved' === $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'SMTP settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'sent' === $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Test email sent — check the inbox (and spam folder).', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'failed' === $saved ) {
			$message = get_site_transient( 'esm_smtp_error_' . get_current_user_id() );
			delete_site_transient( 'esm_smtp_error_' . get_current_user_id() );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ? $message : __( 'SMTP settings could not be saved. Please try again.', 'ecommerce-saas-manager' ) ) . '</p></div>';
		}

		$status = $smtp->is_configured()
			? __( 'Active — all network email sends through this SMTP server', 'ecommerce-saas-manager' )
			: ( ! empty( $settings['enabled'] )
				? __( 'Enabled — add host (and password for the username) to activate', 'ecommerce-saas-manager' )
				: __( 'Off — WordPress default mailer is used', 'ecommerce-saas-manager' ) );

		if ( ! $smtp->is_configured() ) {
			echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'SMTP is not active — email may not arrive.', 'ecommerce-saas-manager' ) . '</strong> '
				. esc_html__( 'Logs can show "Sent" while nothing is delivered, because WordPress falls back to PHP mail(). Host, port and username below are prefilled for this platform (mail.shopeyai.com, 587 TLS, info@shopeyai.com): enter the info@shopeyai.com mailbox password and Save — saving the password enables SMTP automatically — then use Send test email below.', 'ecommerce-saas-manager' )
				. '</p></div>';
		}

		echo '<div class="esm-settings-split">';
		self::render_info_card(
			__( 'Email & SMTP', 'ecommerce-saas-manager' ),
			$smtp->is_configured() ? 'Active' : ( ! empty( $settings['enabled'] ) ? 'Pending' : 'Off' ),
			$status,
			array(
				__( 'Host', 'ecommerce-saas-manager' )             => '' !== $settings['host'] ? $settings['host'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Port / encryption', 'ecommerce-saas-manager' ) => $settings['port'] . ' / ' . strtoupper( $settings['encryption'] ),
				__( 'Username', 'ecommerce-saas-manager' )         => '' !== $settings['username'] ? $settings['username'] : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'Password', 'ecommerce-saas-manager' )         => $smtp->has_password() ? __( 'Saved (encrypted)', 'ecommerce-saas-manager' ) : __( 'Not set', 'ecommerce-saas-manager' ),
				__( 'From', 'ecommerce-saas-manager' )             => $smtp->sender_name() . ' <' . $smtp->sender_email() . '>',
			)
		);
		echo '<div class="esm-settings-main">';

		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=email-smtp' ) ) . '" autocomplete="off">';
		wp_nonce_field( 'esm_smtp_settings' );
		echo '<input type="hidden" name="esm_smtp_action" value="save">';
		echo '<section class="esm-design-form-card">';
		echo '<h2>' . esc_html__( 'SMTP Settings (sitewide)', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'One SMTP server for the whole network: account, website, trial, invoice and payment emails from the main site and every store. No separate SMTP plugin needed. Use your mail provider host, port (587 TLS / 465 SSL), username and password, and a From address on your domain (SPF/DKIM/DMARC set at your DNS).', 'ecommerce-saas-manager' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Enable SMTP', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<label class="esm-switch"><input type="checkbox" name="smtp[enabled]" value="1"' . checked( ! empty( $settings['enabled'] ), true, false ) . '>';
		echo '<span class="esm-switch-track" aria-hidden="true"><span class="esm-switch-knob"></span></span>';
		echo '<span class="esm-switch-label">' . esc_html__( 'Send all email through this SMTP server', 'ecommerce-saas-manager' ) . '</span></label></td></tr>';

		printf(
			'<tr><th scope="row"><label for="esm-smtp-host">%s</label></th><td><input class="regular-text" type="text" id="esm-smtp-host" name="smtp[host]" autocomplete="off" spellcheck="false" placeholder="smtp.example.com" value="%s"></td></tr>',
			esc_html__( 'SMTP host', 'ecommerce-saas-manager' ),
			esc_attr( $settings['host'] )
		);
		printf(
			'<tr><th scope="row"><label for="esm-smtp-port">%s</label></th><td><input class="small-text" type="number" id="esm-smtp-port" name="smtp[port]" min="1" max="65535" value="%s"> <span class="description">%s</span></td></tr>',
			esc_html__( 'Port', 'ecommerce-saas-manager' ),
			esc_attr( $settings['port'] ),
			esc_html__( '587 for TLS, 465 for SSL, 25 for none.', 'ecommerce-saas-manager' )
		);

		echo '<tr><th scope="row"><label for="esm-smtp-encryption">' . esc_html__( 'Encryption', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<select id="esm-smtp-encryption" name="smtp[encryption]">';
		foreach ( array( 'tls' => 'TLS', 'ssl' => 'SSL', 'none' => __( 'None', 'ecommerce-saas-manager' ) ) as $value => $label ) {
			printf( '<option value="%s"%s>%s</option>', esc_attr( $value ), selected( $settings['encryption'], $value, false ), esc_html( $label ) );
		}
		echo '</select></td></tr>';

		printf(
			'<tr><th scope="row"><label for="esm-smtp-username">%s</label></th><td><input class="regular-text" type="text" id="esm-smtp-username" name="smtp[username]" autocomplete="off" spellcheck="false" placeholder="you@yourdomain.com" value="%s"></td></tr>',
			esc_html__( 'Username', 'ecommerce-saas-manager' ),
			esc_attr( $settings['username'] )
		);

		echo '<tr><th scope="row"><label for="esm-smtp-password">' . esc_html__( 'Password', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="regular-text" type="password" id="esm-smtp-password" name="smtp[password]" value="" autocomplete="new-password" spellcheck="false" placeholder="'
			. esc_attr( $smtp->has_password() ? __( 'Saved — leave blank to keep', 'ecommerce-saas-manager' ) : '' ) . '">';
		if ( $smtp->has_password() ) {
			echo ' <label><input type="checkbox" name="smtp[clear_password]" value="1"> ' . esc_html__( 'Remove saved password', 'ecommerce-saas-manager' ) . '</label>';
		}
		echo '<p class="description">' . esc_html__( 'Stored encrypted and never shown again.', 'ecommerce-saas-manager' ) . '</p></td></tr>';

		printf(
			'<tr><th scope="row"><label for="esm-smtp-from-name">%s</label></th><td><input class="regular-text" type="text" id="esm-smtp-from-name" name="smtp[from_name]" value="%s" placeholder="%s"></td></tr>',
			esc_html__( 'From name', 'ecommerce-saas-manager' ),
			esc_attr( $settings['from_name'] ),
			esc_attr( 'Shopeyai' )
		);
		printf(
			'<tr><th scope="row"><label for="esm-smtp-from-email">%s</label></th><td><input class="regular-text" type="email" id="esm-smtp-from-email" name="smtp[from_email]" value="%s" placeholder="info@shopeyai.com"></td></tr>',
			esc_html__( 'From email', 'ecommerce-saas-manager' ),
			esc_attr( $settings['from_email'] )
		);

		echo '</tbody></table>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save SMTP Settings', 'ecommerce-saas-manager' ) . '</button></p>';
		echo '</section></form>';

		// Test email.
		$current_user = wp_get_current_user();
		echo '<section class="esm-design-form-card">';
		echo '<h2>' . esc_html__( 'Send test email', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Save the settings first, then send a test email to confirm delivery. The result is also recorded in System Manager > Logs.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=email-smtp' ) ) . '">';
		wp_nonce_field( 'esm_smtp_test' );
		echo '<input type="hidden" name="esm_smtp_action" value="test">';
		printf(
			'<input class="regular-text" type="email" name="esm_smtp_test_to" value="%s" placeholder="you@example.com"> ',
			esc_attr( $current_user ? $current_user->user_email : '' )
		);
		echo '<button type="submit" class="button">' . esc_html__( 'Send test email', 'ecommerce-saas-manager' ) . '</button>';
		echo '</form></section></div></div>';
	}

	/**
	 * Settings > Authentication tab (v1.20.0, separate method
	 * pages v1.20.22): methods list; clicking a method opens
	 * its own clean settings page (back link on top), instead
	 * of expanding a form under the list.
	 */
	private static function render_authentication() {
		$settings   = new GoogleSettings( new Security() );
		$configured = $settings->is_configured();
		$saved      = isset( $_GET['esm_google_saved'] ) ? sanitize_key( wp_unslash( $_GET['esm_google_saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
		if ( '1' === $saved ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Google sign-in settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'error' === $saved ) {
			$message = get_site_transient( 'esm_google_settings_error_' . get_current_user_id() );
			delete_site_transient( 'esm_google_settings_error_' . get_current_user_id() );
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $message ? $message : __( 'Google sign-in settings could not be saved.', 'ecommerce-saas-manager' ) ) . '</p></div>';
		}

		$methods = array(
			'google-only'    => array( __( 'Google sign-in only', 'ecommerce-saas-manager' ), __( 'Business owners', 'ecommerce-saas-manager' ), 'Active' ),
			'email-password' => array( __( 'Email + password', 'ecommerce-saas-manager' ), __( 'Store customers (per store)', 'ecommerce-saas-manager' ), 'Active' ),
			'google'         => array( __( 'Google sign-in', 'ecommerce-saas-manager' ), __( 'Owners / customers', 'ecommerce-saas-manager' ), $configured ? 'Active' : 'Pending' ),
			'apple'          => array( __( 'Apple sign-in', 'ecommerce-saas-manager' ), __( 'Owners / customers', 'ecommerce-saas-manager' ), 'Pending' ),
			'otp'            => array( __( 'OTP / phone', 'ecommerce-saas-manager' ), __( 'Store customers', 'ecommerce-saas-manager' ), 'Pending' ),
		);
		$base   = network_admin_url( 'admin.php?page=saas-settings&tab=authentication' );
		$method = isset( $_GET['method'] ) ? sanitize_key( wp_unslash( $_GET['method'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page switch.

		if ( isset( $methods[ $method ] ) ) {
			list( $label, $who, $status ) = $methods[ $method ];
			self::render_back_link( $base, __( 'Authentication methods', 'ecommerce-saas-manager' ) );
			echo '<div class="esm-settings-split">';
			self::render_info_card( $label, $status, $who, array() );
			echo '<div class="esm-settings-main">';

			if ( 'google' === $method || 'google-only' === $method ) {
				self::render_google_settings( $settings, $method );
			} elseif ( 'email-password' === $method ) {
				echo '<section class="esm-design-form-card">';
				echo '<h2>' . esc_html__( 'How it works', 'ecommerce-saas-manager' ) . '</h2>';
				echo '<p>' . esc_html__( 'Every store has its own customers: they register and sign in on that store only (username + email + password), and an account from another store cannot be used there. Business owners do not use email + password — Get Started is Google sign-in only, so there is no public owner password form to attract spam.', 'ecommerce-saas-manager' ) . '</p>';
				echo '<p>' . esc_html__( 'Nothing to configure here: this method is always on for store customers.', 'ecommerce-saas-manager' ) . '</p>';
				echo '</section>';
			} else {
				echo '<section class="esm-design-form-card">';
				echo '<h2>' . esc_html__( 'Coming soon', 'ecommerce-saas-manager' ) . '</h2>';
				echo '<p>' . esc_html__( 'This sign-in method is not available yet, so there are no settings to configure. It will appear here when it is built.', 'ecommerce-saas-manager' ) . '</p>';
				echo '</section>';
			}
			echo '</div></div>';
			return;
		}

		self::render_method_list( $base, $methods, __( 'Who', 'ecommerce-saas-manager' ) );
	}


	/**
	 * Google sign-in settings page (form + setup steps), shown
	 * on its own page from the Authentication methods list.
	 *
	 * @param GoogleSettings $settings Google settings.
	 * @param string         $method   Method key (google|google-only).
	 */
	private static function render_google_settings( $settings, $method ) {
		echo '<section class="esm-design-form-card">';
		echo '<h2>' . esc_html__( 'Google (Gmail) sign-in', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Owners get "Continue with Google" on Get Started and land in their dashboard (new owners go straight to Add Site onboarding). Store customers get it on My Account and sign in to that store only.', 'ecommerce-saas-manager' ) . '</p>';
		if ( $settings->from_constants() ) {
			echo '<p><strong>' . esc_html__( 'Client ID and secret are set in wp-config.php constants and cannot be changed here.', 'ecommerce-saas-manager' ) . '</strong></p>';
		}
		echo '<form method="post" action="' . esc_url( add_query_arg( 'method', $method, network_admin_url( 'admin.php?page=saas-settings&tab=authentication' ) ) ) . '">';
		wp_nonce_field( 'esm_google_settings' );
		echo '<input type="hidden" name="esm_google_settings_action" value="1">';
		echo '<input type="hidden" name="esm_google_return_method" value="' . esc_attr( $method ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';

		echo '<tr><th scope="row">' . esc_html__( 'Enable Google sign-in', 'ecommerce-saas-manager' ) . '</th><td>';
		echo '<label class="esm-switch"><input type="checkbox" name="esm_google_enabled" value="1"' . checked( $settings->is_enabled(), true, false ) . '>';
		echo '<span class="esm-switch-track" aria-hidden="true"><span class="esm-switch-knob"></span></span>';
		echo '<span class="esm-switch-label">' . esc_html__( 'Show "Continue with Google"', 'ecommerce-saas-manager' ) . '</span></label>';
		echo '<p class="description">' . esc_html__( 'Buttons appear only when this is on and the Client ID + Secret below are saved.', 'ecommerce-saas-manager' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="esm-google-client-id">' . esc_html__( 'Google Client ID', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="regular-text" type="text" id="esm-google-client-id" name="esm_google_client_id" autocomplete="off" spellcheck="false" placeholder="1234567890-abc.apps.googleusercontent.com" value="' . esc_attr( $settings->from_constants() ? '' : $settings->client_id() ) . '"' . ( $settings->from_constants() ? ' disabled' : '' ) . '>';
		echo '</td></tr>';

		echo '<tr><th scope="row"><label for="esm-google-client-secret">' . esc_html__( 'Google Client Secret', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="regular-text" type="password" id="esm-google-client-secret" name="esm_google_client_secret" autocomplete="new-password" spellcheck="false" placeholder="' . esc_attr( $settings->has_secret() ? __( 'Saved — leave blank to keep', 'ecommerce-saas-manager' ) : 'GOCSPX-…' ) . '"' . ( $settings->from_constants() ? ' disabled' : '' ) . '>';
		echo '<p class="description">' . esc_html__( 'Stored encrypted and never shown again.', 'ecommerce-saas-manager' );
		if ( $settings->has_secret() && ! $settings->from_constants() ) {
			echo ' <label><input type="checkbox" name="esm_google_clear_secret" value="1"> ' . esc_html__( 'Remove saved secret', 'ecommerce-saas-manager' ) . '</label>';
		}
		echo '</p></td></tr>';

		echo '<tr><th scope="row"><label for="esm-google-callback">' . esc_html__( 'Authorized redirect URI', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="regular-text" type="text" id="esm-google-callback" readonly onclick="this.select()" value="' . esc_attr( $settings->callback_url() ) . '">';
		echo '<p class="description">' . esc_html__( 'Paste this exact URL in Google Cloud. Authorized domain: shopeyai.com. One callback works for owners and every store. Legacy https://myecommercey.com/?esm_google_callback=1 still reaches the same handler during the domain move.', 'ecommerce-saas-manager' ) . '</p></td></tr>';

		echo '<tr><th scope="row"><label for="esm-google-origin">' . esc_html__( 'Authorized JavaScript origin', 'ecommerce-saas-manager' ) . '</label></th><td>';
		echo '<input class="regular-text" type="text" id="esm-google-origin" readonly onclick="this.select()" value="' . esc_attr( $settings->javascript_origin() ) . '">';
		echo '</td></tr>';

		echo '</tbody></table>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Save Google settings', 'ecommerce-saas-manager' ) . '</button></p>';
		echo '</form></section>';

		echo '<section class="esm-design-form-card">';
		echo '<h2>' . esc_html__( 'Setup steps (Google Cloud Console)', 'ecommerce-saas-manager' ) . '</h2><ol>';
		$steps = array(
			__( 'Open Google Cloud Console and create or select a project for this platform.', 'ecommerce-saas-manager' ),
			__( 'APIs & Services > OAuth consent screen: choose External, add the app name, support email and developer email, and keep the default scopes (email, profile, openid).', 'ecommerce-saas-manager' ),
			__( 'While the consent screen is in Testing, add your Gmail under Test users. Publish the app (In production) before real owners/customers use it, so any Gmail can sign in.', 'ecommerce-saas-manager' ),
			__( 'APIs & Services > Credentials > Create credentials > OAuth client ID > Web application.', 'ecommerce-saas-manager' ),
			__( 'Add authorized domain shopeyai.com, the Authorized JavaScript origin https://shopeyai.com and the exact Authorized redirect URI shown above, then create the client.', 'ecommerce-saas-manager' ),
			__( 'Copy the Client ID and Client Secret into the form above, turn on "Show Continue with Google", and save.', 'ecommerce-saas-manager' ),
			__( 'Test: open Get Started in a private window and use Continue with Google; a new owner lands on Add Site onboarding, an existing owner on the dashboard. Then test a store My Account page the same way.', 'ecommerce-saas-manager' ),
		);
		foreach ( $steps as $step ) {
			echo '<li>' . esc_html( $step ) . '</li>';
		}
		echo '</ol><p>';
		echo '<a class="button" target="_blank" rel="noopener noreferrer" href="https://console.cloud.google.com/apis/credentials">' . esc_html__( 'Open Google Cloud Credentials', 'ecommerce-saas-manager' ) . '</a> ';
		echo '<a class="button" target="_blank" rel="noopener noreferrer" href="https://console.cloud.google.com/apis/credentials/consent">' . esc_html__( 'Open OAuth consent screen', 'ecommerce-saas-manager' ) . '</a>';
		echo '</p></section>';
	}

	/**
	 * Render a designed list table (search/pagination via admin.js).
	 *
	 * @param string[] $headings Column headings.
	 * @param array[]  $rows     Rows of cell strings (already plain text).
	 * @param string   $noun     Item noun for empty state.
	 */
	private static function render_table( $headings, $rows, $noun ) {
		echo '<table class="widefat striped esm-design-table"><thead><tr>';
		foreach ( $headings as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $rows ) ) {
			printf(
				'<tr><td colspan="%d">%s</td></tr>',
				count( $headings ),
				esc_html( sprintf( 'No %s yet.', $noun ) )
			);
		}
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $index => $cell ) {
				if ( 0 === $index ) {
					echo '<td><strong>' . esc_html( $cell ) . '</strong></td>';
				} elseif ( in_array( $cell, array( 'Active', 'Enabled', 'Network enabled', 'Network active', 'Published', 'Completed', 'Yes' ), true ) ) {
					echo '<td><span class="esm-design-badge is-on">' . esc_html( $cell ) . '</span></td>';
				} elseif ( in_array( $cell, array( 'Inactive', 'Disabled', 'Failed', 'No' ), true ) ) {
					echo '<td><span class="esm-design-badge is-off">' . esc_html( $cell ) . '</span></td>';
				} elseif ( in_array( $cell, array( 'Premium', 'Pending', 'Queued', 'Processing', 'Trialing' ), true ) ) {
					echo '<td><span class="esm-design-badge is-warn">' . esc_html( $cell ) . '</span></td>';
				} else {
					echo '<td>' . esc_html( $cell ) . '</td>';
				}
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Query rows from a network table when it exists.
	 *
	 * @param string $table  Table name without prefix.
	 * @param string $select Columns.
	 * @param string $order  ORDER BY clause.
	 * @return object[]
	 */
	private static function rows( $table, $select, $order = 'id DESC' ) {
		global $wpdb;
		$name = $wpdb->base_prefix . $table;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table/column names only.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
		if ( ! $exists ) {
			return array();
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table/column names only.
		$rows = $wpdb->get_results( "SELECT {$select} FROM {$name} ORDER BY {$order} LIMIT 200" );
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count rows in a network table when it exists.
	 *
	 * @param string $table Table name without prefix.
	 * @return int
	 */
	private static function count_rows( $table ) {
		global $wpdb;
		$name = $wpdb->base_prefix . $table;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name only.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
		if ( ! $exists ) {
			return 0;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name only.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$name}" );
	}

	/**
	 * Page definition: description, noun, add/popup, table, cards.
	 *
	 * @param string $slug  Page slug.
	 * @param string $title Page title.
	 * @return array
	 */
	private static function definition( $slug, $title ) {
		switch ( $slug ) {
			case 'saas-themes':
				$enabled = (array) get_site_option( 'allowedthemes', array() );
				$rows    = array();
				foreach ( wp_get_themes() as $stylesheet => $theme ) {
					$rows[] = array(
						$theme->get( 'Name' ),
						$stylesheet,
						$theme->get( 'Version' ),
						isset( $enabled[ $stylesheet ] ) ? 'Network enabled' : 'Disabled',
					);
				}
				return array(
					'description' => 'Themes available to stores. Network-enable a theme here in WordPress, then allow it per plan on the Plans page.',
					'noun'        => 'themes',
					'add'         => array( '+ Theme', network_admin_url( 'theme-install.php' ) ),
					'table'       => array( array( 'Theme', 'Slug', 'Version', 'Status' ), $rows ),
				);

			case 'saas-plugins':
				if ( ! function_exists( 'get_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$network = (array) get_site_option( 'active_sitewide_plugins', array() );
				$rows    = array();
				foreach ( get_plugins() as $file => $plugin ) {
					$rows[] = array(
						$plugin['Name'],
						dirname( $file ),
						$plugin['Version'],
						isset( $network[ $file ] ) ? 'Network active' : ( is_plugin_active( $file ) ? 'Active' : 'Inactive' ),
					);
				}
				return array(
					'description' => 'Plugins installed on the network. Store owners cannot upload plugins; allow plugins per plan on the Plans page.',
					'noun'        => 'plugins',
					'add'         => array( '+ Plugin', network_admin_url( 'plugin-install.php' ) ),
					'table'       => array( array( 'Plugin', 'Slug', 'Version', 'Status' ), $rows ),
				);

			case 'saas-templates':
				$rows     = array();
				$registry = ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'templates/registry.json';
				$data     = file_exists( $registry ) ? json_decode( (string) file_get_contents( $registry ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- bundled registry file.
				foreach ( isset( $data['templates'] ) && is_array( $data['templates'] ) ? $data['templates'] : array() as $template ) {
					$rows[] = array(
						isset( $template['name'] ) ? $template['name'] : $template['id'],
						isset( $template['website_type'] ) ? $template['website_type'] : '',
						isset( $template['version'] ) ? $template['version'] : '',
						! empty( $template['plan']['premium'] ) ? 'Premium' : 'Free',
						isset( $template['status'] ) ? ucfirst( $template['status'] ) : 'Active',
					);
				}
				return array(
					'description' => 'Bundled website templates auto-applied by website type during onboarding. Add a website type to map a new template.',
					'noun'        => 'templates',
					'add'         => array( '+ Type', network_admin_url( 'admin.php?page=saas-website-types' ) ),
					'table'       => array( array( 'Template', 'Website Type', 'Version', 'Plan', 'Status' ), $rows ),
				);

			case 'saas-addons':
				$rows = array();
				foreach ( self::rows( 'saas_features', 'name, feature_key, category, description', 'category ASC, name ASC' ) as $feature ) {
					$rows[] = array( $feature->name, $feature->category, $feature->feature_key, $feature->description );
				}
				return array(
					'description' => 'Platform add-on features owners can unlock by plan. Toggle each feature per plan on the Plans page.',
					'noun'        => 'add-ons',
					'add'         => array( '+ Plan', network_admin_url( 'admin.php?page=saas-subscriptions&tab=plans&action=new' ) ),
					'table'       => array( array( 'Add-on', 'Category', 'Key', 'Description' ), $rows ),
				);

			case 'saas-domains':
				$rows = array();
				foreach ( self::rows( 'saas_stores', 'name, subdomain, custom_domain, status, metadata_json', 'id DESC' ) as $store ) {
					$meta  = json_decode( (string) $store->metadata_json, true );
					$state = is_array( $meta ) && ! empty( $meta['custom_domain_state'] ) && is_array( $meta['custom_domain_state'] ) ? $meta['custom_domain_state'] : array();
					$custom = ! empty( $state['domain'] )
						? $state['domain'] . ' (' . str_replace( '_', ' ', isset( $state['status'] ) ? $state['status'] : 'pending_dns' ) . ( ! empty( $state['server_queue'] ) ? ', server: ' . $state['server_queue'] : '' ) . ')'
						: ( $store->custom_domain ? $store->custom_domain . ' (active)' : '—' );
					$rows[] = array(
						$store->name,
						$store->subdomain ? $store->subdomain . '.' . self::platform_domain() : '—',
						$custom,
						ucfirst( str_replace( '_', ' ', $store->status ) ),
					);
				}
				return array(
					'description' => 'Store subdomains and custom domains. Owners add domains from My Websites; pending domains stay on the subdomain (no redirect) until DNS is verified and server mapping + SSL are ready, then mark server-ready to make the custom domain primary.',
					'noun'        => 'domains',
					'popup'       => array(
						'+ Domain',
						'Connect Custom Domain',
						'Owners connect custom domains from their dashboard (My Websites → Add custom domain). DNS-verified domains queue here for server mapping + SSL; the subdomain stays primary until that setup is ready.',
						array( 'View Websites', network_admin_url( 'admin.php?page=saas-websites' ) ),
					),
					'table'       => array( array( 'Website', 'Subdomain', 'Custom Domain', 'Status' ), $rows ),
				);

			case 'saas-webhooks':
				$rows = array();
				foreach ( self::rows( 'saas_webhook_events', 'provider, event_type, status, attempts, received_at' ) as $event ) {
					$rows[] = array( $event->provider, $event->event_type, ucfirst( $event->status ), (string) $event->attempts, $event->received_at );
				}
				return array(
					'description' => 'Incoming webhook events. Stripe endpoint: https://shopeyai.com/wp-json/saas/v1/webhooks/stripe (legacy myecommercey.com endpoint still reaches the same handler)',
					'noun'        => 'webhook events',
					'table'       => array( array( 'Provider', 'Event', 'Status', 'Attempts', 'Received' ), $rows ),
				);

			case 'saas-logs':
				$rows = array();
				foreach ( self::rows( 'saas_system_logs', 'event_type, severity, message, created_at' ) as $log ) {
					$rows[] = array( $log->event_type, ucfirst( $log->severity ), $log->message, $log->created_at );
				}
				foreach ( self::rows( 'saas_audit_logs', 'event_type, severity, message, created_at' ) as $log ) {
					$rows[] = array( $log->event_type, ucfirst( $log->severity ), $log->message, $log->created_at );
				}
				return array(
					'description' => 'System and audit logs from the SaaS platform (secrets are redacted before logging).',
					'noun'        => 'log entries',
					'table'       => array( array( 'Event', 'Severity', 'Message', 'Date' ), $rows ),
				);

			case 'saas-jobs':
				$rows = array();
				foreach ( self::rows( 'saas_provisioning_jobs', 'id, store_id, status, current_step, progress_percent, attempts, created_at' ) as $job ) {
					$rows[] = array(
						'Job #' . $job->id,
						'Store #' . $job->store_id,
						ucfirst( $job->status ),
						$job->current_step ? $job->current_step : '—',
						$job->progress_percent . '%',
						(string) $job->attempts,
						$job->created_at,
					);
				}
				return array(
					'description' => 'Background provisioning jobs that generate new stores step by step.',
					'noun'        => 'jobs',
					'table'       => array( array( 'Job', 'Store', 'Status', 'Step', 'Progress', 'Attempts', 'Created' ), $rows ),
				);

			case 'saas-payments-settings':
				return array( 'description' => 'Payment methods.', 'noun' => 'methods' );

			case 'saas-settings':
				// General tab (v1.20.1): clean platform info only.
				// No empty settings search/table and no shortcut
				// cards — Payments and Wizard Settings have their
				// own left-menu pages.
				return array(
					'description' => 'General platform information. Email, API and sign-in options are in the tabs above.',
					'noun'        => 'settings',
					'cards'       => array(
						array(
							'Platform',
							'',
							array(
								'Name'          => get_site_option( 'site_name', '' ),
								'Main site'     => home_url( '/' ),
								'Admin email'   => get_site_option( 'admin_email', '' ),
								'System Manager' => 'Version ' . ECOMMERCE_SAAS_MANAGER_VERSION,
							),
						),
						array(
							'Owner access',
							'Owners sign up on Get Started and manage their websites from the dashboard.',
							array(
								'Get Started'     => home_url( '/get-started/' ),
																'Owner dashboard' => home_url( '/dashboard/' ),
							),
							array( 'Open Get Started', home_url( '/get-started/' ) ),
						),
						array(
							'Network',
							'',
							array(
								'Sites' => (string) get_blog_count(),
								'Users' => (string) get_user_count(),
								'Plans' => (string) self::count_rows( 'saas_plans' ),
							),
							array( 'Open Sites', network_admin_url( 'sites.php' ) ),
						),
					),
				);

			case 'saas-reports':
				return array(
					'description' => 'Platform totals from the live network tables.',
					'noun'        => 'reports',
					'cards'       => array(
						array( 'Websites', '', array( 'Total' => (string) self::count_rows( 'saas_stores' ) ), array( 'View Websites', network_admin_url( 'admin.php?page=saas-websites' ) ) ),
						array( 'Subscriptions', '', array( 'Total' => (string) self::count_rows( 'saas_subscriptions' ) ), array( 'View Subscriptions', network_admin_url( 'admin.php?page=saas-subscriptions' ) ) ),
						array( 'Payments', '', array( 'Total' => (string) self::count_rows( 'saas_payments' ) ), array( 'View Payments', network_admin_url( 'admin.php?page=saas-subscriptions&tab=payments' ) ) ),
						array( 'Invoices', '', array( 'Total' => (string) self::count_rows( 'saas_invoices' ) ), array( 'View Invoices', network_admin_url( 'admin.php?page=saas-subscriptions&tab=invoices' ) ) ),
					),
				);

			case 'saas-status':
				global $wp_version, $wpdb;
				return array(
					'description' => 'Live platform health checks.',
					'noun'        => 'checks',
					'cards'       => array(
						array( 'WordPress', '', array( 'Version' => $wp_version, 'Multisite' => is_multisite() ? 'Yes' : 'No', 'Sites' => (string) get_blog_count(), 'Users' => (string) get_user_count() ) ),
						array( 'Server', '', array( 'PHP' => PHP_VERSION, 'Database' => $wpdb->db_version(), 'Memory limit' => (string) ini_get( 'memory_limit' ) ) ),
						array( 'Shopeyai Manager', '', array( 'Version' => ECOMMERCE_SAAS_MANAGER_VERSION, 'Plans' => (string) self::count_rows( 'saas_plans' ), 'Website types' => (string) self::count_rows( 'saas_website_types' ), 'Questions' => (string) self::count_rows( 'saas_onboarding_questions' ) ) ),
						array( 'WooCommerce', '', array( 'Installed' => class_exists( 'WooCommerce' ) ? 'Yes' : 'No (per-store)', 'HPOS' => 'Enabled per store at provisioning' ) ),
					),
				);

			case 'saas-login-signup':
				return array(
					'description' => 'Owner login and sign-up (Get Started) settings.',
					'noun'        => 'settings',
					'cards'       => array(
						array( 'Get Started page', 'Left info panel, right form. Register is the onboarding wizard; login redirects to the owner store admin.', array( 'URL' => home_url( '/get-started/' ), 'Login URL' => home_url( '/get-started/#login' ) ), array( 'Open Get Started', home_url( '/get-started/' ) ) ),
						array( 'Owner dashboard', 'Logged-in owners manage websites, subscriptions, billing and settings.', array( 'URL' => home_url( '/dashboard/' ) ), array( 'Open Dashboard', home_url( '/dashboard/' ) ) ),
						array( 'Store customers', 'Per-store customer accounts are independent — the same email can register on many stores.', array( 'Accounts' => 'Per-store tables, never wp_users' ) ),
					),
				);

			case 'saas-authentication':
				return array(
					'description' => 'Authentication methods for owners and store customers.',
					'noun'        => 'methods',
					'table'       => array(
						array( 'Method', 'Who', 'Status' ),
						array(
							array( 'Google sign-in only', 'Business owners', 'Active' ),
							array( 'Email + password', 'Store customers (per store)', 'Active' ),
							array( 'Google sign-in', 'Owners / customers', ( new GoogleSettings( new Security() ) )->is_configured() ? 'Active' : 'Pending' ),
							array( 'Apple sign-in', 'Owners / customers', 'Pending' ),
							array( 'OTP / phone', 'Store customers', 'Pending' ),
						),
					),
				);

			case 'saas-email-smtp':
				return array( 'description' => 'Sitewide SMTP settings.', 'noun' => 'settings' );

			case 'saas-api':
				$rows = array(
					array( 'GET /wp-json/saas/v1/plans', 'Public plans', 'Active' ),
					array( 'POST /wp-json/saas/v1/owner/register', 'Owner password sign-up (disabled, Google only)', 'Disabled' ),
					array( 'POST /wp-json/saas/v1/owner/login', 'Owner password login (disabled, Google only)', 'Disabled' ),
					array( 'POST /wp-json/saas/v1/owner/websites', 'Add website (logged in)', 'Active' ),
					array( 'POST /wp-json/saas/v1/webhooks/stripe', 'Stripe webhook', 'Active' ),
					array( 'API keys', 'Per-owner keys for Professional+', 'Pending' ),
				);
				return array(
					'description' => 'Platform REST API. API key management arrives in a later phase.',
					'noun'        => 'endpoints',
					'table'       => array( array( 'Endpoint', 'Purpose', 'Status' ), $rows ),
				);

			case 'saas-support':
				return array(
					'description' => 'Support tools for helping business owners.',
					'noun'        => 'tools',
					'cards'       => array(
						array( 'Find a website', 'Filter the native Sites list by owner, or open the SaaS websites list.', array(), array( 'Open Sites', network_admin_url( 'sites.php' ) ) ),
						array( 'Find an owner', 'Native Users list shows each owner plan and websites.', array(), array( 'Open Users', network_admin_url( 'users.php' ) ) ),
						array( 'System logs', 'Check errors before escalating.', array(), array( 'Open Logs', network_admin_url( 'admin.php?page=saas-logs' ) ) ),
					),
				);

			case 'saas-security':
				return array(
					'description' => 'Platform security posture.',
					'noun'        => 'checks',
					'table'       => array(
						array( 'Check', 'Detail', 'Status' ),
						array(
							array( 'Tenant isolation', 'Other-store users are guests on a storefront', 'Active' ),
							array( 'Customer accounts', 'Per-store tables, hashed session tokens', 'Active' ),
							array( 'Secrets', 'Encrypted at rest, redacted in logs', 'Active' ),
							array( 'Nonce + capability checks', 'All admin actions', 'Active' ),
							array( 'Signup hardening', 'Review wp-signup.php exposure', 'Pending' ),
						),
					),
				);

			case 'saas-backup':
				return array(
					'description' => 'Backup and restore for the platform.',
					'noun'        => 'backups',
					'cards'       => array(
						array( 'Server backups', 'Use the hosting/VPS backup schedule for full-site backups before major changes.', array( 'Status' => 'Managed at server level' ) ),
						array( 'Plugin data', 'Deactivation deletes nothing; permanent deletion needs explicit confirmation.', array( 'Tables' => 'saas_* network tables' ) ),
					),
				);

			default:
				return array(
					'description' => sprintf( 'The %s module is part of a later phase and is not built yet.', $title ),
					'noun'        => 'items',
					'cards'       => array(
						array( $title, 'This page already uses the shared admin design layout and will fill in when the module is built.' ),
					),
				);
		}
	}

	/**
	 * Platform domain for store subdomains.
	 *
	 * @return string
	 */
	private static function platform_domain() {
		$host = wp_parse_url( network_home_url(), PHP_URL_HOST );
		return $host ? $host : 'shopeyai.com';
	}
}
