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
		// Settings page tabs: General | Email & SMTP | API |
		// Authentication (v1.19.10/v1.19.15). Those pages
		// live here as tabs; their old menu URLs redirect to
		// the matching tab. Email Templates is its own
		// left-menu page again (v1.19.19), not a Settings tab.
		$settings_tab = '';
		if ( 'saas-settings' === $slug ) {
			$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
			$settings_tab = in_array( $requested, array( 'general', 'email-smtp', 'api', 'authentication' ), true ) ? $requested : 'general';
			if ( 'email-smtp' === $settings_tab ) {
				$slug = 'saas-email-smtp';
			} elseif ( 'api' === $settings_tab ) {
				$slug = 'saas-api';
			} elseif ( 'authentication' === $settings_tab ) {
				$slug = 'saas-authentication';
			}
		}

		$page = self::definition( $slug, $title );

		echo '<div class="wrap esm-design-page" data-esm-noun="' . esc_attr( $page['noun'] ) . '">';
		echo '<h1>' . esc_html( $title ) . '</h1>';

		if ( '' !== $settings_tab ) {
			$tabs = array(
				'general'         => 'General',
				'email-smtp'      => 'Email & SMTP',
				'api'             => 'API',
				'authentication'  => 'Authentication',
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

		if ( 'saas-authentication' === $slug ) {
			self::render_authentication();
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
	 * Settings > Authentication tab (v1.20.0): methods table with
	 * live Google status, Google client settings form (secret
	 * encrypted, never shown), exact callback URL + setup steps.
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

		self::render_table(
			array( 'Method', 'Who', 'Status' ),
			array(
				array( 'Email + password', 'Business owners', 'Active' ),
				array( 'Email + password', 'Store customers (per store)', 'Active' ),
				array( 'Google sign-in', 'Owners / customers', $configured ? 'Active' : 'Pending' ),
				array( 'Apple sign-in', 'Owners / customers', 'Pending' ),
				array( 'OTP / phone', 'Store customers', 'Pending' ),
			),
			'methods'
		);

		echo '<section class="esm-design-form-card">';
		echo '<h2>' . esc_html__( 'Google (Gmail) sign-in', 'ecommerce-saas-manager' ) . '</h2>';
		echo '<p>' . esc_html__( 'Owners get "Continue with Google" on Get Started and land in their dashboard (new owners go straight to Add Site onboarding). Store customers get it on My Account and sign in to that store only.', 'ecommerce-saas-manager' ) . '</p>';
		if ( $settings->from_constants() ) {
			echo '<p><strong>' . esc_html__( 'Client ID and secret are set in wp-config.php constants and cannot be changed here.', 'ecommerce-saas-manager' ) . '</strong></p>';
		}
		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=authentication' ) ) . '">';
		wp_nonce_field( 'esm_google_settings' );
		echo '<input type="hidden" name="esm_google_settings_action" value="1">';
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
		echo '<p class="description">' . esc_html__( 'Paste this exact URL in Google Cloud. One callback works for owners and every store.', 'ecommerce-saas-manager' ) . '</p></td></tr>';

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
			__( 'Add the Authorized JavaScript origin and the exact Authorized redirect URI shown above, then create the client.', 'ecommerce-saas-manager' ),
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
					'add'         => array( '+ Plan', network_admin_url( 'admin.php?page=saas-plans&action=new' ) ),
					'table'       => array( array( 'Add-on', 'Category', 'Key', 'Description' ), $rows ),
				);

			case 'saas-domains':
				$rows = array();
				foreach ( self::rows( 'saas_stores', 'name, subdomain, custom_domain, status', 'id DESC' ) as $store ) {
					$rows[] = array(
						$store->name,
						$store->subdomain ? $store->subdomain . '.' . self::platform_domain() : '—',
						$store->custom_domain ? $store->custom_domain : '—',
						ucfirst( str_replace( '_', ' ', $store->status ) ),
					);
				}
				return array(
					'description' => 'Store subdomains and custom domains. Custom domain connection (DNS + SSL) arrives in a later phase; subdomains are live now.',
					'noun'        => 'domains',
					'popup'       => array(
						'+ Domain',
						'Connect Custom Domain',
						'Custom domains are not connected yet. Stores run on their platform subdomain until the custom-domain phase (DNS verification + SSL) is built.',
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
					'description' => 'Incoming webhook events. Stripe endpoint: ' . home_url( '/wp-json/saas/v1/webhooks/stripe' ),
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

			case 'saas-settings':
				$rows = array();
				foreach ( self::rows( 'saas_settings', 'setting_key, autoload, updated_at', 'setting_key ASC' ) as $setting ) {
					$rows[] = array( $setting->setting_key, $setting->autoload, $setting->updated_at ? $setting->updated_at : '—' );
				}
				return array(
					'description' => 'Saved platform settings (values are never shown here — keys only, so secrets stay hidden). Email & SMTP and API are tabs on this page; edit other settings on their own pages: Payments (Stripe), Wizard Settings (including Default Answers).',
					'noun'        => 'settings',
					'table'       => array( array( 'Setting', 'Autoload', 'Updated' ), $rows ),
					'cards'       => array(
						array( 'Payments & Stripe', 'Stripe keys, mode and billing behavior.', array(), array( 'Open Payments', network_admin_url( 'admin.php?page=saas-payments' ) ) ),
						array( 'Wizard Settings', 'Onboarding wizard steps, resume, session expiry and default answers.', array(), array( 'Open Wizard Settings', network_admin_url( 'admin.php?page=saas-onboarding-settings' ) ) ),
					),
				);

			case 'saas-reports':
				return array(
					'description' => 'Platform totals from the live network tables.',
					'noun'        => 'reports',
					'cards'       => array(
						array( 'Websites', '', array( 'Total' => (string) self::count_rows( 'saas_stores' ) ), array( 'View Websites', network_admin_url( 'admin.php?page=saas-websites' ) ) ),
						array( 'Subscriptions', '', array( 'Total' => (string) self::count_rows( 'saas_subscriptions' ) ), array( 'View Subscriptions', network_admin_url( 'admin.php?page=saas-subscriptions' ) ) ),
						array( 'Payments', '', array( 'Total' => (string) self::count_rows( 'saas_payments' ) ), array( 'View Payments', network_admin_url( 'admin.php?page=saas-payments' ) ) ),
						array( 'Invoices', '', array( 'Total' => (string) self::count_rows( 'saas_invoices' ) ), array( 'View Invoices', network_admin_url( 'admin.php?page=saas-invoices' ) ) ),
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
						array( 'SaaS Manager', '', array( 'Version' => ECOMMERCE_SAAS_MANAGER_VERSION, 'Plans' => (string) self::count_rows( 'saas_plans' ), 'Website types' => (string) self::count_rows( 'saas_website_types' ), 'Questions' => (string) self::count_rows( 'saas_onboarding_questions' ) ) ),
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
							array( 'Email + password', 'Business owners', 'Active' ),
							array( 'Email + password', 'Store customers (per store)', 'Active' ),
							array( 'Google sign-in', 'Owners / customers', ( new GoogleSettings( new Security() ) )->is_configured() ? 'Active' : 'Pending' ),
							array( 'Apple sign-in', 'Owners / customers', 'Pending' ),
							array( 'OTP / phone', 'Store customers', 'Pending' ),
						),
					),
				);

			case 'saas-email-smtp':
				return array(
					'description' => 'Transactional email sending for the platform.',
					'noun'        => 'settings',
					'cards'       => array(
						array( 'Current mailer', 'WordPress default mailer. Configure an SMTP provider before production launch so owner/customer emails deliver reliably (SPF/DKIM/DMARC).', array( 'From name' => get_site_option( 'site_name', '' ), 'Admin email' => get_site_option( 'admin_email', '' ), 'SMTP' => 'Not configured yet' ) ),
						array( 'Stripe email', 'Payment receipts are handled by Stripe when billing is connected.', array(), array( 'Open Payments', network_admin_url( 'admin.php?page=saas-payments' ) ) ),
					),
				);

			case 'saas-api':
				$rows = array(
					array( 'GET /wp-json/saas/v1/plans', 'Public plans', 'Active' ),
					array( 'POST /wp-json/saas/v1/owner/register', 'Owner sign-up + store creation', 'Active' ),
					array( 'POST /wp-json/saas/v1/owner/login', 'Owner login', 'Active' ),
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
		return $host ? $host : 'myecommercey.com';
	}
}
