<?php
/**
 * Network admin menu: "System Manager".
 *
 * Full submenu structure per spec section 06. The Dashboard renders
 * real statistics from the network tables (zeros are fine on a fresh
 * install), Plans is a real management page (Phase 2), and
 * Subscriptions/Payments/Invoices/Coupons are real billing pages
 * (Phase 3), Website Types / Onboarding Wizard are real
 * builder pages (v1.3.0), Customers is a real per-site customer
 * page (v1.4.0), and Websites is the real provisioning page
 * (v1.5.0). Websites and Business Owners duplicate the native
 * Network Admin Sites/Users screens, and Customers is filtered
 * by site user on the native Sites list instead, so their
 * submenu entries are hidden (v1.18.1/v1.18.2), and Add
 * Website Type is a popup on the Website Types page (v1.18.3)
 * so its submenu entry is hidden too. Business Categories /
 * Subcategories duplicate the website type (the type is the
 * category, v1.18.14), so their submenu entries are hidden
 * too, and Add Question is a popup on the Onboarding
 * Questions page (v1.18.15) so its submenu entry is hidden
 * as well, and Question Groups is managed from the + Group
 * popup on that page (v1.18.18) so its submenu entry is
 * hidden too, and Conditional Questions is a tab on the
 * Onboarding Questions page (v1.18.19) so its submenu
 * entry is hidden as well, and Default Answers is a
 * section on the Wizard Settings page (v1.19.2) so its
 * submenu entry is hidden too, and Themes / Plugins
 * duplicate the native Network Admin Themes/Plugins
 * screens so their submenu entries are hidden too and
 * their old URLs redirect to the native screens
 * (v1.19.4), and Website Templates / Add-ons submenu
 * entries are hidden too (use the inbuilt theme; old
 * URLs redirect to native themes.php / Website Types,
 * v1.19.5), and Domains / Login & Signup submenu
 * entries are hidden too (use the inbuilt Sites/Users;
 * old URLs redirect to native sites.php / users.php,
 * v1.19.6), and Notifications / Notification Templates
 * are merged into the Email Templates page as its
 * Notification tab (Email | Notification) so their
 * submenu entries are hidden and their old URLs redirect
 * there (v1.19.7), and Backup & Restore submenu
 * entry is hidden too (server-level backups; old URL
 * redirects to the SaaS Dashboard, v1.19.8), and
 * Reports submenu entry is hidden too (old URL
 * redirects to the SaaS Dashboard, v1.19.9), and
 * Email & SMTP / API Settings are tabs on the
 * Settings page (General | Email & SMTP | API) so
 * their submenu entries are hidden and their old
 * URLs redirect to the matching Settings tab
 * (v1.19.10), and Support / Security submenu entries
 * are hidden too (old URLs redirect to the SaaS
 * Dashboard / Settings, v1.19.11), and System Status /
 * System Logs / Scheduled Jobs submenu entries are
 * hidden too (old URLs redirect to Settings / the SaaS
 * Dashboard, v1.19.12), and Authentication is a tab
 * on the Settings page (General | Email & SMTP | API |
 * Authentication) so its submenu entry is hidden and
 * its old URL redirects to the Settings tab, while
 * Email Templates is back in the left menu as its own
 * page (v1.19.19; the old Settings Email Templates tab
 * URL redirects there), and Coupons submenu entry
 * is hidden too (old URL redirects to the SaaS
 * Dashboard, v1.19.15), and there is no Dashboard
 * submenu (the top System Manager menu opens the
 * Dashboard), and Website Type Mapping / WooCommerce
 * Field Mapping are buttons/tabs on the Wizard Settings
 * page so their submenu entries are hidden and their
 * old URLs redirect to the matching Wizard Settings
 * section (v1.19.16), and Webhooks submenu entry is
 * hidden too (old URL redirects to the Settings API
 * tab, v1.19.17), and the duplicate System Manager
 * submenu WordPress auto-adds is removed (v1.19.18), while
 * the other hidden pages stay
 * reachable by URL
 * for links elsewhere. Remaining submenu pages render designed real-data /
 * grouped-card pages via PlatformAdminPages (v1.19.0) until
 * their phase is built.
 *
 * @package EcommerceSaasManager\Core
 */

namespace EcommerceSaasManager\Core;

use EcommerceSaasManager\Modules\Coupons\CouponsAdminPage;
use EcommerceSaasManager\Modules\Customers\CustomersAdminPage;
use EcommerceSaasManager\Modules\EmailTemplates\EmailTemplatesAdminPage;
use EcommerceSaasManager\Modules\Invoices\InvoicesAdminPage;
use EcommerceSaasManager\Modules\Logs\LogsAdminPage;
use EcommerceSaasManager\Modules\Payments\PaymentsAdminPage;
use EcommerceSaasManager\Modules\Plans\PlansAdminPage;
use EcommerceSaasManager\Modules\Provisioning\DemoSitesAdminPage;
use EcommerceSaasManager\Modules\Provisioning\WebsitesAdminPage;
use EcommerceSaasManager\Modules\Newsletter\NewsletterService;
use EcommerceSaasManager\Modules\Onboarding\OnboardingAdminPage;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionsAdminPage;
use EcommerceSaasManager\Modules\Cloud\CloudStorage;
use EcommerceSaasManager\Modules\Support\HelpRequests;
use EcommerceSaasManager\Modules\WebsiteTypes\WebsiteTypesAdminPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin menu service.
 */
class AdminMenu {

	/**
	 * Parent menu slug.
	 */
	const PARENT_SLUG = 'ecommerce-saas-manager';

	/**
	 * Plugin instance (for service access).
	 *
	 * @var Plugin
	 */
	private $plugin;

	/**
	 * Submenu definitions: slug => title (spec section 06 order).
	 *
	 * @var array
	 */
	private $pages = array(
		'saas-websites'              => 'Websites',
		'saas-owners'                => 'Business Owners',
		'saas-customers'             => 'Customers',
		'saas-website-types'         => 'Website Types',
		'saas-demo-sites'            => 'Template Demo Sites',
		'saas-website-type-add'      => 'Add Website Type',
		'saas-business-categories'   => 'Business Categories',
		'saas-business-subcategories' => 'Business Subcategories',
		'saas-onboarding-questions'  => 'Onboarding Questions',
		'saas-onboarding-question-add' => 'Add Question',
		'saas-onboarding-groups'     => 'Question Groups',
		'saas-onboarding-rules'      => 'Conditional Questions',
		'saas-onboarding-type-mapping' => 'Website Type Mapping',
		'saas-onboarding-woo-mapping' => 'WooCommerce Field Mapping',
		'saas-onboarding-defaults'   => 'Default Answers',
		'saas-onboarding-settings'   => 'Wizard Settings',
		'saas-plans'                 => 'Plans',
		'saas-subscriptions'         => 'Subscriptions',
		'saas-payments'              => 'Payments',
		'saas-invoices'              => 'Invoices',
		'saas-coupons'               => 'Coupons',
		'saas-themes'                => 'Themes',
		'saas-plugins'               => 'Plugins',
		'saas-templates'             => 'Website Templates',
		'saas-addons'                => 'Add-ons',
		'saas-domains'               => 'Domains',
		'saas-login-signup'          => 'Login & Signup',
		'saas-authentication'        => 'Authentication',
		'saas-email-smtp'            => 'Email & SMTP',
		'saas-email-templates'       => 'Email Templates',
		'saas-newsletter'            => 'Newsletter',
		'saas-help-requests'         => 'Help Requests',
		'saas-cloud-settings'        => 'Cloud Settings',
		'saas-notifications'         => 'Notifications',
		'saas-notification-templates' => 'Notification Templates',
		'saas-api'                   => 'API Settings',
		'saas-webhooks'              => 'Webhooks',
		'saas-reports'               => 'Reports',
		'saas-support'               => 'Support',
		'saas-security'              => 'Security',
		'saas-backup'                => 'Backup & Restore',
		'saas-logs'                  => 'Logs',
		'saas-jobs'                  => 'Scheduled Jobs',
		'saas-settings'              => 'Settings',
		'saas-status'                => 'System Status',
	);

	/**
	 * Page slugs registered without a submenu entry.
	 *
	 * Websites/Business Owners duplicate the native Network Admin
	 * Sites/Users menus (which stay), and Customers is covered by
	 * filtering the native Sites list by owner/user. Their pages
	 * remain registered
	 * and reachable by direct URL (admin.php?page=...) for links
	 * elsewhere, e.g. the SaaS Dashboard "Manage websites" button.
	 *
	 * @var string[]
	 */
	private $hidden_pages = array( 'saas-websites', 'saas-owners', 'saas-customers', 'saas-website-type-add', 'saas-business-categories', 'saas-business-subcategories', 'saas-onboarding-question-add', 'saas-onboarding-groups', 'saas-onboarding-rules', 'saas-onboarding-defaults', 'saas-themes', 'saas-plugins', 'saas-templates', 'saas-addons', 'saas-domains', 'saas-login-signup', 'saas-notifications', 'saas-notification-templates', 'saas-backup', 'saas-reports', 'saas-email-smtp', 'saas-api', 'saas-support', 'saas-security', 'saas-status', 'saas-jobs', 'saas-authentication', 'saas-coupons', 'saas-onboarding-type-mapping', 'saas-onboarding-woo-mapping', 'saas-webhooks', 'saas-cloud-settings', 'saas-payments', 'saas-invoices', 'saas-plans' );

	/**
	 * Plans admin page (Phase 2).
	 *
	 * @var PlansAdminPage|null
	 */
	private $plans_admin;

	/**
	 * Billing admin pages by key (Phase 3).
	 *
	 * @var object[]
	 */
	private $billing_admin_pages;

	/**
	 * Builder admin pages by key (v1.3.0).
	 *
	 * @var object[]
	 */
	private $builder_admin_pages;

	/**
	 * Customers admin page (v1.4.0).
	 *
	 * @var CustomersAdminPage|null
	 */
	private $customers_admin;

	/**
	 * Websites admin page (v1.5.0).
	 *
	 * @var WebsitesAdminPage|null
	 */
	private $websites_admin;

	/**
	 * Email Templates admin page (v1.19.7).
	 *
	 * @var EmailTemplatesAdminPage|null
	 */
	private $email_templates_admin;

	/**
	 * Activity / email Logs admin page (v1.20.5).
	 *
	 * @var LogsAdminPage|null
	 */
	private $logs_admin;

	/**
	 * Template demo sites admin page.
	 *
	 * @var DemoSitesAdminPage|null
	 */
	private $demo_sites_admin;

	/**
	 * Newsletter service (platform page, v1.20.85).
	 *
	 * @var NewsletterService|null
	 */
	private $newsletter;

	/**
	 * Help requests service (platform page, v1.20.97).
	 *
	 * @var HelpRequests|null
	 */
	private $help_requests;

	/**
	 * Cloud storage service (platform page, v1.20.100).
	 *
	 * @var CloudStorage|null
	 */
	private $cloud_storage;

	/**
	 * Constructor.
	 *
	 * @param Plugin             $plugin      Plugin instance.
	 * @param PlansAdminPage|null $plans_admin Plans admin page.
	 * @param object[]           $billing_admin_pages Billing pages by key.
	 * @param object[]           $builder_admin_pages Builder pages by key.
	 * @param CustomersAdminPage|null $customers_admin Customers admin page.
	 * @param WebsitesAdminPage|null  $websites_admin Websites admin page.
	 */
	public function __construct( Plugin $plugin, $plans_admin = null, $billing_admin_pages = array(), $builder_admin_pages = array(), $customers_admin = null, $websites_admin = null, $email_templates_admin = null, $logs_admin = null, $demo_sites_admin = null, $newsletter = null, $help_requests = null, $cloud_storage = null ) {
		$this->plugin              = $plugin;
		$this->plans_admin         = $plans_admin;
		$this->billing_admin_pages = $billing_admin_pages;
		$this->builder_admin_pages = $builder_admin_pages;
		$this->customers_admin     = $customers_admin;
		$this->websites_admin      = $websites_admin;
		$this->email_templates_admin = $email_templates_admin;
		$this->logs_admin            = $logs_admin;
		$this->demo_sites_admin      = $demo_sites_admin;
		$this->newsletter            = $newsletter;
		$this->help_requests         = $help_requests;
		$this->cloud_storage         = $cloud_storage;
	}

	/**
	 * Register the network admin menu and submenus.
	 */
	public function register() {
		add_menu_page(
			__( 'System Manager', 'ecommerce-saas-manager' ),
			__( 'System Manager', 'ecommerce-saas-manager' ),
			'manage_network',
			self::PARENT_SLUG,
			array( $this, 'render_dashboard' ),
			'dashicons-store',
			25
		);

		// No Dashboard submenu: the top System Manager menu itself
		// opens the Dashboard (same slug/callback above).

		$billing_slugs = array(
			SubscriptionsAdminPage::PAGE_SLUG => 'subscriptions',
			PaymentsAdminPage::PAGE_SLUG      => 'payments',
			InvoicesAdminPage::PAGE_SLUG      => 'invoices',
			CouponsAdminPage::PAGE_SLUG       => 'coupons',
		);

		$builder_slugs = array(
			WebsiteTypesAdminPage::PAGE_SLUG          => 'website_types',
			WebsiteTypesAdminPage::ADD_PAGE_SLUG      => 'website_types',
			WebsiteTypesAdminPage::CATEGORIES_SLUG    => 'website_types',
			WebsiteTypesAdminPage::SUBCATEGORIES_SLUG => 'website_types',
		);
		foreach ( OnboardingAdminPage::slugs() as $onboarding_slug ) {
			$builder_slugs[ $onboarding_slug ] = 'onboarding';
		}

		foreach ( $this->pages as $slug => $title ) {
			$callback = array( $this, 'render_placeholder_page' );
			if ( WebsitesAdminPage::PAGE_SLUG === $slug && $this->websites_admin ) {
				$callback = array( $this->websites_admin, 'render' );
			} elseif ( CustomersAdminPage::PAGE_SLUG === $slug && $this->customers_admin ) {
				$callback = array( $this->customers_admin, 'render' );
			} elseif ( isset( $builder_slugs[ $slug ] ) && isset( $this->builder_admin_pages[ $builder_slugs[ $slug ] ] ) ) {
				$callback = array( $this->builder_admin_pages[ $builder_slugs[ $slug ] ], 'render' );
			} elseif ( PlansAdminPage::PAGE_SLUG === $slug && $this->plans_admin ) {
				$callback = array( $this->plans_admin, 'render' );
			} elseif ( isset( $billing_slugs[ $slug ] ) && isset( $this->billing_admin_pages[ $billing_slugs[ $slug ] ] ) ) {
				$callback = array( $this->billing_admin_pages[ $billing_slugs[ $slug ] ], 'render' );
			} elseif ( EmailTemplatesAdminPage::PAGE_SLUG === $slug && $this->email_templates_admin ) {
				$callback = array( $this->email_templates_admin, 'render' );
			} elseif ( LogsAdminPage::PAGE_SLUG === $slug && $this->logs_admin ) {
				$callback = array( $this->logs_admin, 'render' );
			} elseif ( DemoSitesAdminPage::PAGE_SLUG === $slug && $this->demo_sites_admin ) {
				$callback = array( $this->demo_sites_admin, 'render' );
			} elseif ( NewsletterService::PAGE_SLUG === $slug && $this->newsletter ) {
				$callback = array( $this->newsletter, 'render_platform_page' );
			} elseif ( HelpRequests::PAGE_SLUG === $slug && $this->help_requests ) {
				$callback = array( $this->help_requests, 'render_network_page' );
			} elseif ( CloudStorage::PAGE_SLUG === $slug && $this->cloud_storage ) {
				$callback = array( $this->cloud_storage, 'render_network_page' );
			}

			// Hidden pages get a null parent: no sidebar entry, but the
			// page hook stays registered so direct URLs keep working.
			add_submenu_page(
				in_array( $slug, $this->hidden_pages, true ) ? null : self::PARENT_SLUG,
				$title,
				$title,
				'manage_network',
				$slug,
				$callback
			);
		}

		// WordPress auto-adds a duplicate "System Manager" submenu
		// entry (same slug as the parent) when no submenu matches
		// the parent slug; remove it so only the top menu opens
		// the Dashboard (v1.19.18). The page hook stays registered.
		remove_submenu_page( self::PARENT_SLUG, self::PARENT_SLUG );

		// Keep settings in one place: native Network Settings is
		// linked inside System Manager (after the platform Settings
		// submenu above), and the duplicate top-level WordPress
		// Settings menu is hidden (v1.20.38). The native
		// settings.php screen itself stays fully reachable.
		add_submenu_page(
			self::PARENT_SLUG,
			__( 'Network Settings', 'ecommerce-saas-manager' ),
			__( 'Network Settings', 'ecommerce-saas-manager' ),
			'manage_network',
			'settings.php'
		);
		remove_menu_page( 'settings.php' );
	}

	/**
	 * Redirect removed SaaS pages to inbuilt screens.
	 *
	 * Hooked on admin_init so old bookmarks/links to
	 * admin.php?page=saas-themes|saas-plugins|saas-templates
	 * land on the native themes.php / plugins.php, and
	 * saas-addons lands on Website Types, and
	 * saas-domains|saas-login-signup land on the native
	 * sites.php / users.php instead, and
	 * saas-notifications|saas-notification-templates land
	 * on the Email Templates Notification tab, and
	 * saas-backup|saas-reports land on the SaaS Dashboard,
	 * and saas-email-smtp|saas-api land on their Settings tab,
	 * and saas-support lands on the SaaS Dashboard and
	 * saas-security lands on Settings, and saas-status
	 * lands on Settings and saas-logs|saas-jobs land on
	 * the SaaS Dashboard, and saas-authentication lands
	 * on its Settings tab, and the old Settings Email
	 * Templates tab URL lands on the Email Templates
	 * page (channel kept), and saas-coupons lands on
	 * the SaaS Dashboard, and saas-onboarding-type-mapping /
	 * saas-onboarding-woo-mapping land on their Wizard
	 * Settings section, and saas-webhooks lands on the
	 * Settings API tab.
	 */
	public function maybe_redirect_native_pages() {
		if ( ! is_network_admin() || ! current_user_can( 'manage_network' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// Email Templates is its own left-menu page again
		// (v1.19.19): the old Settings tab URL lands there.
		if ( 'saas-settings' === $page && empty( $_POST['esm_template_action'] ) && isset( $_GET['tab'] ) && 'email-templates' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- read-only redirect; template POST nonce verified in EmailTemplatesAdminPage::handle_actions().
			$channel = isset( $_GET['channel'] ) ? sanitize_key( wp_unslash( $_GET['channel'] ) ) : 'email';
			if ( ! in_array( $channel, array( 'email', 'notification' ), true ) ) {
				$channel = 'email';
			}
			wp_safe_redirect( network_admin_url( 'admin.php?page=saas-email-templates&channel=' . $channel ) );
			exit;
		}
		$native = array(
			'saas-themes'    => 'themes.php',
			'saas-plugins'   => 'plugins.php',
			'saas-templates' => 'themes.php',
			'saas-addons'    => 'admin.php?page=saas-website-types',
			'saas-domains'   => 'sites.php',
			'saas-login-signup' => 'users.php',
			'saas-notifications' => 'admin.php?page=saas-email-templates&channel=notification',
			'saas-notification-templates' => 'admin.php?page=saas-email-templates&channel=notification',
			'saas-backup'    => 'admin.php?page=ecommerce-saas-manager',
			'saas-reports'   => 'admin.php?page=ecommerce-saas-manager',
			'saas-email-smtp' => 'admin.php?page=saas-settings&tab=email-smtp',
			'saas-api'       => 'admin.php?page=saas-settings&tab=api',
			'saas-support'   => 'admin.php?page=saas-help-requests',
			'saas-security'  => 'admin.php?page=saas-settings',
			'saas-status'    => 'admin.php?page=saas-settings',
			'saas-jobs'      => 'admin.php?page=ecommerce-saas-manager',
			'saas-authentication' => 'admin.php?page=saas-settings&tab=authentication',
			'saas-coupons'   => 'admin.php?page=ecommerce-saas-manager',
			'saas-onboarding-type-mapping' => 'admin.php?page=saas-onboarding-settings&section=type-mapping',
			'saas-onboarding-woo-mapping' => 'admin.php?page=saas-onboarding-settings&section=woo-mapping',
			'saas-webhooks'  => 'admin.php?page=saas-settings&tab=api',
			'saas-cloud-settings' => 'admin.php?page=saas-settings&tab=cloud-r2',
			'saas-payments' => 'admin.php?page=saas-subscriptions&tab=payments',
			'saas-invoices' => 'admin.php?page=saas-subscriptions&tab=invoices',
			'saas-plans' => 'admin.php?page=saas-subscriptions&tab=plans',
		);
		// Payments/Invoices/Plans POSTs to their old page URL
		// (stale tab/form) must reach handle_actions() at
		// priority 20, not be bounced by this redirect
		// (v1.20.108/v1.20.112).
		if ( in_array( $page, array( 'saas-payments', 'saas-invoices' ), true ) && ( ! empty( $_POST['esm_payment_action'] ) || ! empty( $_POST['esm_invoice_action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; nonce verified in the billing page handlers.
			return;
		}
		if ( 'saas-plans' === $page && ! empty( $_POST['esm_plan_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- routing only; nonce verified in PlansAdminPage::handle_actions().
			return;
		}
		if ( isset( $native[ $page ] ) ) {
			$target = $native[ $page ];
			// Keep filters/detail/notice across the move from the
			// old Payments/Invoices/Plans URLs to their
			// Subscriptions tabs (v1.20.108/v1.20.112).
			if ( in_array( $page, array( 'saas-payments', 'saas-invoices', 'saas-plans' ), true ) ) {
				foreach ( array( 'invoice_id', 'subscription_id', 'status', 'provider', 'action', 'plan_id', 'esm_notice', 'esm_message' ) as $keep ) {
					if ( isset( $_GET[ $keep ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only redirect passthrough.
						$target = add_query_arg( $keep, sanitize_text_field( wp_unslash( $_GET[ $keep ] ) ), $target ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					}
				}
			}
			// Keep the Cloud R2 save/test notice across the move
			// from the old page URL to the Settings tab.
			if ( 'saas-cloud-settings' === $page && isset( $_GET['esm_cloud'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
				$target = add_query_arg( 'esm_cloud', sanitize_key( wp_unslash( $_GET['esm_cloud'] ) ), $target );
			}
			wp_safe_redirect( network_admin_url( $target ) );
			exit;
		}
	}

	/**
	 * Enqueue admin CSS/JS on our own network admin pages, plus
	 * the admin CSS (only) on the inbuilt Network Themes/Plugins
	 * list pages so their description text can be hidden while
	 * name, version and actions stay visible, and on the inbuilt
	 * Network Sites list so its status filter tabs become a
	 * select dropdown inline with search (v1.20.21).
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook_suffix ) {
		$native_list = is_network_admin() && in_array( $hook_suffix, array( 'themes.php', 'plugins.php', 'sites.php' ), true );
		if ( ! $native_list && false === strpos( $hook_suffix, 'ecommerce-saas-manager' ) && false === strpos( $hook_suffix, 'saas-' ) ) {
			return;
		}

		wp_enqueue_style(
			'ecommerce-saas-manager-admin',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			ECOMMERCE_SAAS_MANAGER_VERSION
		);

		if ( $native_list && 'sites.php' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'ecommerce-saas-manager-admin',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/js/admin.js',
			array(),
			ECOMMERCE_SAAS_MANAGER_VERSION,
			true
		);
	}

	/**
	 * Render the Dashboard page with real statistics.
	 */
	public function render_dashboard() {
		$stats = $this->get_dashboard_stats();

		include ECOMMERCE_SAAS_MANAGER_PLUGIN_DIR . 'templates/admin/dashboard.php';
	}

	/**
	 * Render a placeholder page for modules not built yet.
	 */
	public function render_placeholder_page() {
		$slug  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$title = isset( $this->pages[ $slug ] ) ? $this->pages[ $slug ] : __( 'System Manager', 'ecommerce-saas-manager' );

		PlatformAdminPages::render( $slug, $title );
	}

	/**
	 * Collect Dashboard statistics from the network tables.
	 *
	 * @return array Stat key => value.
	 */
	private function get_dashboard_stats() {
		global $wpdb;

		$base = $wpdb->base_prefix;

		$stores_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$base}saas_stores" );

		$stores_by_status = array();
		foreach ( array( 'active', 'trial', 'suspended', 'expired', 'archived', 'provisioning', 'preview', 'published', 'failed' ) as $status ) {
			$stores_by_status[ $status ] = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$base}saas_stores WHERE status = %s",
					$status
				)
			);
		}

		$subscriptions_active = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$base}saas_subscriptions WHERE status = %s",
				'active'
			)
		);

		$subscriptions_trialing = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$base}saas_subscriptions WHERE status = %s",
				'trialing'
			)
		);

		$subscriptions_cancelled = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$base}saas_subscriptions WHERE status = %s",
				'cancelled'
			)
		);

		$total_revenue = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(amount), 0) FROM {$base}saas_payments WHERE status = %s",
				'completed'
			)
		);

		$owners_total = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT owner_id) FROM {$base}saas_stores" );
		$plans_total  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$base}saas_plans" );

		return array(
			'stores_total'            => $stores_total,
			'stores_active'           => $stores_by_status['active'],
			'stores_trial'            => $stores_by_status['trial'],
			'stores_suspended'        => $stores_by_status['suspended'],
			'stores_expired'          => $stores_by_status['expired'],
			'stores_archived'         => $stores_by_status['archived'],
			'stores_provisioning'     => $stores_by_status['provisioning'],
			'stores_preview'          => $stores_by_status['preview'],
			'stores_published'        => $stores_by_status['published'],
			'stores_failed'           => $stores_by_status['failed'],
			'subscriptions_active'    => $subscriptions_active,
			'subscriptions_trialing'  => $subscriptions_trialing,
			'subscriptions_cancelled' => $subscriptions_cancelled,
			'total_revenue'           => $total_revenue,
			'owners_total'            => $owners_total,
			'plans_total'             => $plans_total,
		);
	}
}
