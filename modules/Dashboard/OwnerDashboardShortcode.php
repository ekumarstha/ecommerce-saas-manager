<?php
/**
 * Owner dashboard: standalone app layout (v1.15.0 redesign).
 *
 * Matches the owner's screenshot spec: dark navy left sidebar
 * (logo + Shopeyai, Dashboard / My Websites / Subscriptions /
 * Billing & Invoices / Settings / Help & Support, owner card + Logout at the
 * bottom), top bar (notification bell with badge, avatar + name +
 * dropdown), right content area. Red primary actions (#ef233c) + blue accents (#0866f5), navy sidebar.
 *
 * Private: only logged-in owners; logged-out visitors see a login
 * prompt card and no data. All data is real and strictly scoped
 * to get_current_user_id(): stores (owner_id), subscriptions
 * (owner_id), invoices (owner_id). Sections are server-rendered
 * via ?section= (overview|websites|subscriptions|billing|
 * settings|help; legacy profile/domains/usage/subscription slugs map
 * onto the new sections so old links keep working).
 *
 * Settings sub-panels (?sub=): Profile (name/email/phone, real),
 * Account & Security (password change, real), Notifications
 * (toggles in user meta, real). Billing Payment Methods shows the real
 * saved-method state (none until Stripe checkout is connected).
 *
 * UI: Bootstrap 5.3.3 CDN (dashboard only) + custom CSS.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

use EcommerceSaasManager\Modules\Invoices\InvoiceService;
use EcommerceSaasManager\Security\Security;
use EcommerceSaasManager\Modules\OwnerAuth\GetStartedShortcode;
use EcommerceSaasManager\Modules\OwnerAuth\OwnerAuthService;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;
use EcommerceSaasManager\Modules\Support\HelpRequests;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner dashboard (standalone layout + shortcode fallback).
 */
class OwnerDashboardShortcode {

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/** @var SubscriptionRepository */
	private $subscriptions_repository;

	/** @var SubscriptionService */
	private $subscriptions;

	/** @var PlanRepository */
	private $plans;

	/** @var InvoiceService|null */
	private $invoices;

	/** @var Security|null */
	private $security;

	/** @var GetStartedShortcode|null */
	private $get_started;

	/** @var object|null Stripe settings (renew checkout). */
	private $stripe_settings;

	/** @var object|null Stripe service (renew checkout). */
	private $stripe_service;

	/** Wire Stripe for Renew plan checkout. */
	public function set_stripe( $settings, $service ) {
		$this->stripe_settings = $settings;
		$this->stripe_service  = $service;
	}

	/**
	 * Constructor.
	 *
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 * @param SubscriptionRepository     $subscriptions_repository Subscription repository.
	 * @param SubscriptionService        $subscriptions Subscription service.
	 * @param PlanRepository             $plans Plan repository.
	 * @param InvoiceService|null        $invoices Invoice service (billing).
	 * @param Security|null              $security Credential encryption.
	 * @param GetStartedShortcode|null   $get_started Onboarding wizard (Add Website section).
	 */
	public function __construct(
		WebsiteProvisioningService $provisioning,
		SubscriptionRepository $subscriptions_repository,
		SubscriptionService $subscriptions,
		PlanRepository $plans,
		$invoices = null,
		$security = null,
		$get_started = null
	) {
		$this->provisioning             = $provisioning;
		$this->subscriptions_repository = $subscriptions_repository;
		$this->subscriptions            = $subscriptions;
		$this->plans                    = $plans;
		$this->invoices                 = $invoices;
		$this->security                 = $security;
		$this->get_started              = $get_started;
	}

	/**
	 * Register shortcode, assets and the standalone takeover.
	 */
	public function register() {
		add_shortcode( 'saas_owner_dashboard', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'template_redirect', array( $this, 'maybe_takeover' ), 5 );
	}

	/**
	 * Register (not enqueue) CSS/JS; enqueued when rendering.
	 */
	public function register_assets() {
		wp_register_style(
			'esm-bootstrap',
			'https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css',
			array(),
			'5.3.3'
		);
		wp_register_style(
			'esm-owner-dashboard',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/css/owner-dashboard.css',
			array( 'esm-bootstrap' ),
			ECOMMERCE_SAAS_MANAGER_VERSION
		);
		wp_register_script(
			'esm-owner-dashboard',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/js/owner-dashboard.js',
			array(),
			ECOMMERCE_SAAS_MANAGER_VERSION,
			true
		);
	}

	/**
	 * Enqueue dashboard assets + JS config.
	 */
	private function enqueue_assets() {
		wp_enqueue_style( 'esm-bootstrap' );
		wp_enqueue_style( 'esm-owner-dashboard' );
		if ( is_user_logged_in() ) {
			wp_enqueue_script( 'esm-owner-dashboard' );
			if ( 'add-website' === $this->current_section() ) {
				// Onboarding wizard inside the dashboard content area.
				wp_enqueue_style( 'esm-get-started' );
				wp_enqueue_script( 'esm-get-started' );
			}
		}
	}

	/**
	 * Whether the current request is the dashboard page.
	 *
	 * @return bool
	 */
	private function is_dashboard_page() {
		if ( is_admin() || ! is_page() ) {
			return false;
		}
		$post = get_queried_object();
		if ( ! $post || ! isset( $post->post_name ) ) {
			return false;
		}
		$slug = apply_filters( 'esm_owner_dashboard_slug', 'dashboard' );
		return $slug && $post->post_name === $slug;
	}

	/**
	 * Standalone takeover on the dashboard page; also handles
	 * settings form POSTs before any output.
	 */
	public function maybe_takeover() {
		$this->maybe_download_invoice();
		$this->maybe_handle_post();

		if ( ! $this->is_dashboard_page() ) {
			return;
		}

		$this->enqueue_assets();
		add_filter( 'show_admin_bar', '__return_false' );
		status_header( 200 );
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<meta name="robots" content="noindex, nofollow">
			<title><?php echo esc_html( sprintf( '%s — %s', __( 'My Dashboard', 'ecommerce-saas-manager' ), get_bloginfo( 'name' ) ) ); ?></title>
			<?php wp_head(); ?>
		</head>
		<body class="esm-dash-body">
			<?php echo $this->render_shell( true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in render methods. ?>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Download one of the owner's invoices as a printable HTML file.
	 * Owner-checked + nonce; never another owner's invoice.
	 */
	private function maybe_download_invoice() {
		if ( empty( $_GET['download'] ) || empty( $_GET['invoice'] ) || ! $this->invoices ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked below.
			return;
		}
		if ( ! is_user_logged_in() || ! $this->is_dashboard_page() ) {
			return;
		}
		$invoice_id = absint( wp_unslash( $_GET['invoice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked next.
		check_admin_referer( 'esm_invoice_download_' . $invoice_id );
		$invoice = $this->invoices->repository()->get( $invoice_id );
		if ( ! $invoice || (int) $invoice->owner_id !== get_current_user_id() ) {
			wp_die( esc_html__( 'Invoice not found.', 'ecommerce-saas-manager' ), 404 );
		}
		$user   = wp_get_current_user();
		$number = $invoice->invoice_number ? $invoice->invoice_number : '#' . (int) $invoice->id;
		$amount = (float) $invoice->total > 0 ? (float) $invoice->total : (float) $invoice->amount_due;
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="invoice-' . sanitize_file_name( $number ) . '.html"' );
		?>
		<!DOCTYPE html><html><head><meta charset="utf-8">
		<title><?php echo esc_html( sprintf( 'Invoice %s', $number ) ); ?></title>
		<style>body{font-family:Arial,sans-serif;color:#111827;max-width:720px;margin:40px auto;padding:0 20px}table{width:100%;border-collapse:collapse}td,th{border:1px solid #e5e7eb;padding:10px;text-align:left}.muted{color:#6b7280}</style>
		</head><body>
		<h1><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h1>
		<h2><?php echo esc_html( sprintf( 'Invoice %s', $number ) ); ?></h2>
		<p class="muted"><?php echo esc_html( $user->display_name . ' · ' . $user->user_email ); ?></p>
		<table>
			<tr><th>Amount</th><td><?php echo esc_html( $this->money( $amount, $invoice->currency ) ); ?></td></tr>
			<tr><th>Status</th><td><?php echo esc_html( ucfirst( (string) $invoice->status ) ); ?></td></tr>
			<tr><th>Issue date</th><td><?php echo esc_html( $this->format_date( $invoice->issued_at ) ); ?></td></tr>
			<tr><th>Due date</th><td><?php echo esc_html( $this->format_date( $invoice->due_at ) ? $this->format_date( $invoice->due_at ) : '—' ); ?></td></tr>
		</table>
		<p class="muted">Print this file to PDF from your browser if you need a PDF copy.</p>
		</body></html>
		<?php
		exit;
	}

	/**
	 * Shortcode fallback: same shell, inline in the current page.
	 *
	 * @param array|string $atts Shortcode attributes (unused).
	 * @return string HTML.
	 */
	public function render( $atts = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- shortcode signature.
		$this->enqueue_assets();
		return $this->render_shell( false );
	}

	/**
	 * Sidebar sections: slug => [label, icon].
	 *
	 * @return array
	 */
	private function sections() {
		return array(
			'overview'      => array( __( 'Dashboard', 'ecommerce-saas-manager' ), '▦' ),
			'websites'      => array( __( 'My Websites', 'ecommerce-saas-manager' ), '▤' ),
			'subscriptions' => array( __( 'Subscriptions', 'ecommerce-saas-manager' ), '▥' ),
			'plans'         => array( __( 'Plans', 'ecommerce-saas-manager' ), '▭' ),
			'billing'       => array( __( 'Billing & Invoices', 'ecommerce-saas-manager' ), '▧' ),
			'settings'      => array( __( 'Settings', 'ecommerce-saas-manager' ), '⚙' ),
			'help'          => array( __( 'Help & Support', 'ecommerce-saas-manager' ), '?' ),
		);
	}

	/**
	 * Current section (allowlisted; legacy slugs mapped).
	 *
	 * @return string
	 */
	private function current_section() {
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$legacy  = array(
			'profile'      => 'settings',
			'domains'      => 'websites',
			'usage'        => 'overview',
			'subscription' => 'subscriptions',
			'support'      => 'help',
			'help-support' => 'help',
		);
		if ( isset( $legacy[ $section ] ) ) {
			$section = $legacy[ $section ];
		}
		if ( in_array( $section, array( 'add-website', 'custom-domain' ), true ) ) {
			return $section;
		}
		return isset( $this->sections()[ $section ] ) ? $section : 'overview';
	}

	/**
	 * Dashboard URL for a section (+ extra query args).
	 *
	 * @param string $section Section slug.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	private function section_url( $section, $args = array() ) {
		$base = get_permalink( get_queried_object_id() );
		if ( ! $base ) {
			$slug = apply_filters( 'esm_owner_dashboard_slug', 'dashboard' );
			$base = home_url( '/' . $slug . '/' );
		}
		if ( 'overview' !== $section ) {
			$args = array_merge( array( 'section' => $section ), $args );
		}
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	/**
	 * Plans page URL, carrying the subscription when known
	 * (one subscription defaults to it; several open the
	 * Plans page website picker; none still opens Plans).
	 *
	 * @param array    $data            Owner data.
	 * @param int|null $subscription_id Specific subscription.
	 * @return string
	 */
	private function plans_url( $data, $subscription_id = null ) {
		if ( ! $subscription_id && ! empty( $data['subscriptions'] ) && 1 === count( $data['subscriptions'] ) ) {
			$subscription_id = (int) $data['subscriptions'][0]['id'];
		}
		return $subscription_id
			? $this->section_url( 'plans', array( 'subscription_id' => (int) $subscription_id ) )
			: $this->section_url( 'plans' );
	}

	/**
	 * Gather this owner's real data (current-user scoped only).
	 *
	 * @return array
	 */
	private function owner_data() {
		$user     = wp_get_current_user();
		$owner_id = (int) $user->ID;

		$repository = $this->provisioning->repository();
		$store_rows = $repository->list_stores(
			array(
				'owner_id' => $owner_id,
				'limit'    => 100,
			)
		);

		$subscription_rows = $this->subscriptions_repository->list_subscriptions(
			array(
				'owner_id' => $owner_id,
				'limit'    => 100,
			)
		);
		$subscriptions_by_id = array();
		foreach ( $subscription_rows as $row ) {
			$subscriptions_by_id[ (int) $row->id ] = $this->subscriptions->format_for_rest( $row );
		}

		$current_row  = $this->subscriptions_repository->get_current_for_owner( $owner_id );
		$subscription = $current_row ? $this->subscriptions->format_for_rest( $current_row ) : null;
		$limits       = $current_row ? $this->plans->get_plan_limits( (int) $current_row->plan_id ) : array();

		$invoice_rows = array();
		if ( $this->invoices ) {
			$invoice_rows = $this->invoices->repository()->list_invoices(
				array(
					'owner_id' => $owner_id,
					'limit'    => 100,
				)
			);
		}

		$stores        = array();
		$active_count  = 0;
		$expired_count = 0;
		$draft_count   = 0;
		foreach ( $store_rows as $row ) {
			// Self-heal a stuck "Building…" store on dashboard load:
			// kick/resume its job or flip it to Draft/failed.
			$row   = $this->provisioning->reconcile_store_job( $row );
			$store = $this->provisioning->format_store( $row );
			// Admin/network-deleted websites never show to the
			// user (not in the list, not in the counts). The
			// owner's own Draft delete still shows for Restore.
			if ( ! empty( $store['hidden_from_owner'] ) ) {
				continue;
			}
			$sub   = ! empty( $store['subscription_id'] ) && isset( $subscriptions_by_id[ $store['subscription_id'] ] )
				? $subscriptions_by_id[ $store['subscription_id'] ] : null;
			$store['subscription'] = $sub;
			if ( $sub && ! empty( $sub['plan_name'] ) ) {
				// My Websites Plan column derives from the
				// subscription, never the stale store plan.
				$store['plan_id']   = (int) $sub['plan_id'];
				$store['plan_name'] = $sub['plan_name'];
			}
			$store['expires_on'] = $this->store_expiry( $store, $sub );
			$store['custom_domain_state'] = CustomDomainService::state_from_store( $row );
			$store['is_expired']   = $sub
				? in_array( $sub['status'], array( 'expired', 'cancelled' ), true )
				: in_array( $store['status'], array( 'suspended', 'archived' ), true );
			if ( $store['is_expired'] ) {
				$expired_count++;
			} elseif ( in_array( $store['status'], array( 'published', 'active', 'trial' ), true ) ) {
				$active_count++;
			} else {
				$draft_count++;
			}
			$stores[] = $store;
		}

		$unpaid = 0;
		foreach ( $invoice_rows as $invoice ) {
			if ( in_array( $invoice->status, array( 'open', 'unpaid', 'overdue', 'past_due' ), true ) ) {
				$unpaid++;
			}
		}
		// Hide blank subscriptions: a subscription with no
		// visible website (its site was admin/network-deleted,
		// or it is a leftover from a plan switch) never shows
		// as a "No website linked yet" row in Subscriptions,
		// the Plans picker, or the alert count. Only a pending
		// checkout still shows, so the owner can Pay now and
		// the website is created after payment. The record
		// itself stays for Network Admin history/billing, and
		// Add Website still reuses a paid plan automatically.
		$visible_subscription_ids = array();
		foreach ( $stores as $store ) {
			if ( ! empty( $store['subscription_id'] ) ) {
				$visible_subscription_ids[ (int) $store['subscription_id'] ] = true;
			}
		}
		$visible_subscriptions = array();
		foreach ( $subscriptions_by_id as $sub_id => $sub ) {
			if ( self::subscription_visible_to_owner( $sub, isset( $visible_subscription_ids[ (int) $sub_id ] ) ) ) {
				$visible_subscriptions[ $sub_id ] = $sub;
			}
		}

		$alerts = $unpaid;
		foreach ( $visible_subscriptions as $sub ) {
			if ( in_array( $sub['status'], array( 'past_due', 'suspended', 'expired' ), true )
				|| ! empty( $sub['needs_payment'] ) ) {
				$alerts++;
			}
		}

		$websites_limit = isset( $limits['websites'] ) ? $limits['websites'] : null;

		return array(
			'user'              => $user,
			'stores'            => $stores,
			'stores_total'      => count( $stores ),
			'active_count'      => $active_count,
			'expired_count'     => $expired_count,
			'draft_count'       => $draft_count,
			'subscriptions'     => array_values( $visible_subscriptions ),
			'subscription'      => $subscription,
			'invoices'          => $invoice_rows,
			'alerts'            => $alerts,
			'limits'            => $limits,
			'websites_limit'    => $websites_limit,
			// Many websites allowed: each website has its own plan
			// (trial max 3, paid unlimited), so adding is always open.
			'can_add_store'     => true,
			'get_started_url'   => home_url( '/get-started/' ),
			'add_website_url'   => $this->section_url( 'add-website' ),
			'phone'             => (string) get_user_meta( $owner_id, 'ecommerce_saas_manager_phone', true ),
		);
	}

	/**
	 * Expiry datetime for a store (subscription first).
	 *
	 * @param array      $store Formatted store.
	 * @param array|null $sub Formatted subscription.
	 * @return string|null
	 */
	private function store_expiry( $store, $sub ) {
		if ( $sub ) {
			foreach ( array( 'expires_at', 'current_period_end', 'trial_ends_at', 'next_renewal_at' ) as $key ) {
				if ( ! empty( $sub[ $key ] ) ) {
					return $sub[ $key ];
				}
			}
		}
		return ! empty( $store['expires_at'] ) ? $store['expires_at'] : null;
	}

	/**
	 * Avatar initials from display name.
	 *
	 * @param string $name Display name.
	 * @return string
	 */
	private function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		$out   = '';
		foreach ( array_slice( $parts, 0, 2 ) as $part ) {
			$out .= strtoupper( mb_substr( $part, 0, 1 ) );
		}
		return $out ? $out : 'U';
	}

	/**
	 * Render the dashboard shell (or logged-out login prompt).
	 *
	 * @param bool $standalone True for the full-page takeover.
	 * @return string HTML.
	 */
	private function render_shell( $standalone ) {
		if ( ! is_user_logged_in() ) {
			ob_start();
			?>
			<div class="esm-dash esm-dash-app<?php echo $standalone ? ' esm-dash-standalone' : ''; ?>">
				<div class="esm-dash-login-wrap">
					<div class="card esm-dash-card esm-dash-login">
						<h2><?php esc_html_e( 'My Dashboard', 'ecommerce-saas-manager' ); ?></h2>
						<p><?php esc_html_e( 'Log in to manage your ecommerce website, plan and account.', 'ecommerce-saas-manager' ); ?></p>
						<h4 class="mt-4"><?php esc_html_e( 'Domains', 'ecommerce-saas-manager' ); ?></h4>
		<?php if ( $data['stores'] ) : ?>
			<ul class="list-group list-group-flush esm-dash-facts">
				<?php foreach ( $data['stores'] as $store ) : ?>
					<li class="list-group-item d-flex justify-content-between gap-3 px-0">
						<span><?php echo esc_html( $store['name'] ); ?><br><a href="<?php echo esc_url( $store['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( preg_replace( '#^https?://#', '', $store['url'] ) ); ?></a></span>
						<span class="esm-dash-muted"><?php echo esc_html( ! empty( $store['custom_domain'] ) ? $store['custom_domain'] : __( 'Custom domain: not connected (coming soon)', 'ecommerce-saas-manager' ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p class="esm-dash-muted"><?php esc_html_e( 'No websites yet. Your store address and custom domain will appear here.', 'ecommerce-saas-manager' ); ?></p>
		<?php endif; ?>
		<p class="esm-dash-actions d-flex flex-wrap gap-2">
							<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( home_url( '/get-started/' ) ); ?>"><?php esc_html_e( 'Continue with Google', 'ecommerce-saas-manager' ); ?></a>
							<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( home_url( '/get-started/' ) ); ?>"><?php esc_html_e( '+ Build website', 'ecommerce-saas-manager' ); ?></a>
						</p>
					</div>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		$data     = $this->owner_data();
		$user     = $data['user'];
		$section  = $this->current_section();
		$initials = $this->initials( $user->display_name );
		$logo_id  = (int) get_theme_mod( 'custom_logo' );

		ob_start();
		?>
		<div class="esm-dash esm-dash-app<?php echo $standalone ? ' esm-dash-standalone' : ''; ?>">
			<aside class="esm-dash-sidebar" id="esm-dash-sidebar" data-esm-sidebar>
				<button type="button" class="esm-dash-close-btn" data-esm-menu-close aria-label="<?php esc_attr_e( 'Close menu', 'ecommerce-saas-manager' ); ?>">✕</button>
				<a class="esm-dash-brand" href="<?php echo esc_url( $this->section_url( 'overview' ) ); ?>">
					<img class="esm-dash-logo" src="<?php echo esc_url( ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/images/favicon.png' ); ?>" alt="<?php esc_attr_e( 'Shopeyai', 'ecommerce-saas-manager' ); ?>" />
					<span><?php esc_html_e( 'Shopeyai', 'ecommerce-saas-manager' ); ?></span>
				</a>
				<nav class="esm-dash-nav" aria-label="<?php esc_attr_e( 'Dashboard menu', 'ecommerce-saas-manager' ); ?>">
					<?php foreach ( $this->sections() as $slug => $item ) : ?>
						<?php $nav_active = $slug === $section || ( in_array( $section, array( 'add-website', 'custom-domain' ), true ) && 'websites' === $slug ); ?>
						<a class="esm-dash-nav-link<?php echo $nav_active ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( $slug ) ); ?>"<?php echo $nav_active ? ' aria-current="page"' : ''; ?>>
							<span class="esm-dash-nav-icon" aria-hidden="true"><?php echo esc_html( $item[1] ); ?></span>
							<?php echo esc_html( $item[0] ); ?>
						</a>
					<?php endforeach; ?>
				</nav>
				<div class="esm-dash-side-user">
					<span class="esm-dash-avatar" aria-hidden="true"><?php echo esc_html( $initials ); ?></span>
					<span class="esm-dash-side-user-text">
						<strong><?php echo esc_html( $user->display_name ); ?></strong>
						<small><?php echo esc_html( $user->user_email ); ?></small>
					</span>
				</div>
				<?php echo $this->logout_button( 'esm-dash-nav-link esm-dash-nav-logout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
			</aside>
			<div class="esm-dash-backdrop" data-esm-backdrop aria-hidden="true"></div>

			<div class="esm-dash-main">
				<header class="esm-dash-topbar">
					<button type="button" class="esm-dash-menu-btn" data-esm-menu-toggle aria-label="<?php esc_attr_e( 'Open menu', 'ecommerce-saas-manager' ); ?>" aria-expanded="false" aria-controls="esm-dash-sidebar">☰</button>
					<div class="esm-dash-topbar-user">
						<a class="esm-dash-bell" href="<?php echo esc_url( $this->section_url( 'billing' ) ); ?>" aria-label="<?php esc_attr_e( 'Billing notifications', 'ecommerce-saas-manager' ); ?>">
							<span aria-hidden="true">🔔</span>
							<?php if ( $data['alerts'] > 0 ) : ?>
								<span class="esm-dash-bell-badge"><?php echo esc_html( number_format_i18n( $data['alerts'] ) ); ?></span>
							<?php endif; ?>
						</a>
						<details class="esm-dash-user-menu">
							<summary>
								<span class="esm-dash-avatar" aria-hidden="true"><?php echo esc_html( $initials ); ?></span>
								<span class="esm-dash-topbar-name"><?php echo esc_html( $user->display_name ); ?></span>
								<span aria-hidden="true">▾</span>
							</summary>
							<div class="esm-dash-user-dropdown">
								<a href="<?php echo esc_url( $this->section_url( 'settings', array( 'sub' => 'profile' ) ) ); ?>"><?php esc_html_e( 'My Profile', 'ecommerce-saas-manager' ); ?></a>
								<a href="<?php echo esc_url( $this->section_url( 'settings' ) ); ?>"><?php esc_html_e( 'Settings', 'ecommerce-saas-manager' ); ?></a>
								<?php echo $this->logout_button( 'esm-dash-dropdown-logout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
							</div>
						</details>
					</div>
				</header>

				<main class="esm-dash-content">
					<?php
					// Trial expired / payment due banner (v1.20.5):
					// Pay button straight to Stripe Checkout.
					foreach ( $data['subscriptions'] as $due_sub ) :
						if ( empty( $due_sub['needs_payment'] ) || 'pending' === $due_sub['status'] ) {
							continue;
						}
						?>
						<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="alert">
							<span>
								<?php
								echo esc_html(
									! empty( $due_sub['trial_expired'] ) || 'past_due' === $due_sub['status']
										? sprintf(
											/* translators: 1: plan name, 2: amount, 3: currency. */
											__( 'Your %1$s trial/plan payment is due — pay %2$s %3$s to keep your website live.', 'ecommerce-saas-manager' ),
											$due_sub['plan_name'],
											number_format_i18n( (float) $due_sub['amount'], 2 ),
											$due_sub['currency']
										)
										: sprintf(
											/* translators: 1: plan name, 2: amount, 3: currency. */
											__( 'Your %1$s plan has expired — renew for %2$s %3$s to bring your website back live.', 'ecommerce-saas-manager' ),
											$due_sub['plan_name'],
											number_format_i18n( (float) $due_sub['amount'], 2 ),
											$due_sub['currency']
										)
								);
								?>
							</span>
							<a class="btn btn-primary btn-sm esm-dash-btn-primary esm-dash-btn-small ms-auto" href="<?php echo esc_url( wp_nonce_url( home_url( '/dashboard/?esm_pay_subscription=' . (int) $due_sub['id'] ), 'esm_pay_subscription_' . (int) $due_sub['id'] ) ); ?>"><?php esc_html_e( 'Pay now', 'ecommerce-saas-manager' ); ?></a>
						</div>
						<?php
					endforeach;
					// Stripe Checkout return (v1.20.1): success waits for
					// the webhook to confirm before status flips active;
					// cancel keeps the pending plan for a retry.
					$checkout_return = isset( $_GET['checkout'] ) ? sanitize_key( wp_unslash( $_GET['checkout'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag.
					if ( 'switched' === $checkout_return ) {
						$credit_left = isset( $_GET['esm_credit'] ) ? (float) wp_unslash( $_GET['esm_credit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only amount.
						echo '<div class="alert alert-success" role="alert">' . esc_html(
							$credit_left > 0.005
								? sprintf(
									/* translators: %s: credit amount. */
									__( 'Plan switched. Your remaining money — %s credit — is saved and will be used automatically on your next renewal.', 'ecommerce-saas-manager' ),
									number_format_i18n( $credit_left, 2 )
								)
								: __( 'Plan switched successfully.', 'ecommerce-saas-manager' )
						) . '</div>';
					} elseif ( 'credit_renewed' === $checkout_return ) {
						echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Renewed using your account credit — no payment needed. Your plan is active.', 'ecommerce-saas-manager' ) . '</div>';
					} elseif ( 'success' === $checkout_return ) {
						$sub_status = ! empty( $data['subscription']['status'] ) ? $data['subscription']['status'] : '';
						if ( in_array( $sub_status, array( 'active', 'trialing' ), true ) ) {
							echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Payment confirmed — your plan is active and your website is being generated.', 'ecommerce-saas-manager' ) . '</div>';
						} else {
							echo '<div class="alert alert-info" role="alert">' . esc_html__( 'Payment received — confirming with Stripe. Your plan activates and your website generates automatically in a moment; refresh this page to check.', 'ecommerce-saas-manager' ) . '</div>';
						}
					} elseif ( 'failed' === $checkout_return ) {
						echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'We could not start Stripe Checkout. Please try Pay now again, or contact support if it keeps failing.', 'ecommerce-saas-manager' ) . '</div>';
					} elseif ( 'renew_unavailable' === $checkout_return ) {
						echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'Online payment is not available yet, so we could not start Stripe Checkout. Your current plan is unchanged.', 'ecommerce-saas-manager' ) . '</div>';
					} elseif ( 'renew_failed' === $checkout_return ) {
						echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'We could not start Stripe Checkout for that plan. Your current plan is unchanged — please try again.', 'ecommerce-saas-manager' ) . '</div>';
					} elseif ( 'trial_started' === $checkout_return ) {
						echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Your free trial has started — no payment or card required. Your website is being generated as Draft; click Publish Live in My Websites to make it public, or use Build website if it is not linked yet.', 'ecommerce-saas-manager' ) . '</div>';
					} elseif ( 'trial_unavailable' === $checkout_return ) {
						echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'A free trial is not available for that subscription (trial limit reached or trial already used). Please pay now to activate the plan.', 'ecommerce-saas-manager' ) . '</div>';
					} elseif ( 'cancelled' === $checkout_return ) {
						echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'Checkout was cancelled — no payment was taken. Your plan is saved below; pay when you are ready, or add a website with a free trial.', 'ecommerce-saas-manager' ) . '</div>';
					}
					switch ( $section ) {
						case 'websites':
							$this->render_websites( $data );
							break;
						case 'add-website':
							$this->render_add_website( $data );
							break;
						case 'custom-domain':
							$this->render_custom_domain( $data );
							break;
						case 'subscriptions':
							$this->render_subscriptions( $data );
							break;
						case 'plans':
							$this->render_plans_page( $data );
							break;
						case 'billing':
							$this->render_billing( $data );
							break;
						case 'settings':
							$this->render_settings( $data );
							break;
						case 'help':
							$this->render_help( $data );
							break;
						default:
							$this->render_overview( $data );
					}
					?>
				</main>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Log out link (wp_logout_url, nonce-protected).
	 *
	 * @param string $class Button classes.
	 * @return string HTML.
	 */
	private function logout_button( $class = 'btn btn-outline-secondary esm-dash-btn-ghost' ) {
		// Plain nonce-protected WP logout link (v1.15.4): the old
		// REST-endpoint button could fail silently (stale nonce) and
		// still redirect home with the session alive.
		ob_start();
		?>
		<a class="<?php echo esc_attr( $class ); ?>" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><span aria-hidden="true">↩</span> <?php esc_html_e( 'Logout', 'ecommerce-saas-manager' ); ?></a>
		<?php
		return ob_get_clean();
	}

	/**
	 * Page heading block (title + subtitle + optional action).
	 *
	 * @param string $title Title.
	 * @param string $subtitle Subtitle.
	 * @param string $action_html Optional action HTML.
	 */
	private function page_head( $title, $subtitle, $action_html = '' ) {
		?>
		<div class="esm-dash-page-head">
			<div>
				<h2><?php echo esc_html( $title ); ?></h2>
				<p class="esm-dash-muted"><?php echo esc_html( $subtitle ); ?></p>
			</div>
			<?php echo $action_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaped values. ?>
		</div>
		<?php
	}

	/**
	 * Overview: stat cards + websites summary + usage.
	 *
	 * @param array $data Owner data.
	 */
	private function render_overview( $data ) {
		$this->page_head(
			__( 'Dashboard', 'ecommerce-saas-manager' ),
			sprintf(
				/* translators: %s: owner display name. */
				__( 'Welcome back, %s', 'ecommerce-saas-manager' ),
				$data['user']->display_name
			),
			'<a class="btn btn-primary esm-dash-btn-primary" href="' . esc_url( $data['add_website_url'] ) . '">+ ' . esc_html__( 'Build website', 'ecommerce-saas-manager' ) . '</a>'
		);
		$this->render_stat_cards( $data );
		?>
		<div class="card esm-dash-card">
			<h3><?php esc_html_e( 'Usage', 'ecommerce-saas-manager' ); ?></h3>
			<p class="esm-dash-muted">
				<?php
				printf(
					/* translators: %s: websites used label. */
					esc_html__( 'Websites: %s', 'ecommerce-saas-manager' ),
					esc_html( $this->websites_usage_label( $data ) )
				);
				?>
			</p>
			<p class="esm-dash-actions d-flex flex-wrap gap-2">
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'websites' ) ); ?>"><?php esc_html_e( 'My Websites', 'ecommerce-saas-manager' ); ?></a>
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'subscriptions' ) ); ?>"><?php esc_html_e( 'Subscriptions', 'ecommerce-saas-manager' ); ?></a>
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'billing' ) ); ?>"><?php esc_html_e( 'Billing & Invoices', 'ecommerce-saas-manager' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Total / Active / Expired stat cards.
	 *
	 * @param array $data Owner data.
	 */
	private function render_stat_cards( $data ) {
		$cards = array(
			array( '▤', __( 'Total Websites', 'ecommerce-saas-manager' ), $data['stores_total'], 'total' ),
			array( '✓', __( 'Active', 'ecommerce-saas-manager' ), $data['active_count'], 'active' ),
			array( '✎', __( 'Draft', 'ecommerce-saas-manager' ), isset( $data['draft_count'] ) ? $data['draft_count'] : 0, 'draft' ),
			array( '◷', __( 'Expired', 'ecommerce-saas-manager' ), $data['expired_count'], 'expired' ),
		);
		?>
		<div class="row g-2 g-md-3 esm-dash-stats">
			<?php foreach ( $cards as $card ) : ?>
				<div class="col-6 col-md-3">
					<div class="card esm-dash-card esm-dash-stat-card">
						<span class="esm-dash-stat-icon esm-dash-stat-<?php echo esc_attr( $card[3] ); ?>" aria-hidden="true"><?php echo esc_html( $card[0] ); ?></span>
						<span>
							<small><?php echo esc_html( $card[1] ); ?></small>
							<strong><?php echo esc_html( number_format_i18n( $card[2] ) ); ?></strong>
						</span>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Status badge HTML.
	 *
	 * @param string $status Status slug.
	 * @param string $label Label.
	 * @return string
	 */
	private function badge( $status, $label ) {
		return '<span class="badge esm-dash-badge esm-dash-badge-' . esc_attr( sanitize_key( $status ) ) . '">' . esc_html( $label ) . '</span>';
	}

	/**
	 * Plan badge HTML.
	 *
	 * @param string|null $plan_name Plan name.
	 * @return string
	 */
	private function plan_badge( $plan_name ) {
		if ( ! $plan_name ) {
			return '<span class="esm-dash-muted">—</span>';
		}
		return '<span class="badge esm-dash-plan-badge">' . esc_html( $plan_name ) . '</span>';
	}

	/**
	 * Website cell (icon, name, domain link).
	 *
	 * @param array $store Formatted store.
	 * @return string
	 */
	private function website_cell( $store ) {
		$domain = preg_replace( '#^https?://#', '', rtrim( $store['url'], '/' ) );
		$state  = ! empty( $store['custom_domain_state'] ) && is_array( $store['custom_domain_state'] ) ? $store['custom_domain_state'] : array();
		$custom_url = $this->section_url( 'custom-domain', array( 'store_id' => (int) $store['id'] ) );
		if ( ! empty( $state['domain'] ) ) {
			$custom = '<br><small class="esm-dash-custom-domain">' . esc_html__( 'Custom Domain:', 'ecommerce-saas-manager' ) . ' <strong>' . esc_html( $state['domain'] ) . '</strong> '
				. $this->badge( isset( $state['status'] ) ? $state['status'] : 'pending_dns', ( isset( $state['status'] ) && 'active' === $state['status'] ) ? __( 'Live', 'ecommerce-saas-manager' ) : CustomDomainService::status_label( isset( $state['status'] ) ? $state['status'] : 'pending_dns' ) )
				. ' <a href="' . esc_url( $custom_url ) . '">' . esc_html__( 'Manage', 'ecommerce-saas-manager' ) . '</a></small>';
		} else {
			$custom = '<br><small class="esm-dash-custom-domain">' . esc_html__( 'Custom Domain:', 'ecommerce-saas-manager' )
				. ' <a href="' . esc_url( $custom_url ) . '">' . esc_html__( 'Add custom domain', 'ecommerce-saas-manager' ) . '</a></small>';
		}
		return '<div class="esm-dash-site-cell">'
			. '<span class="esm-dash-site-thumb" aria-hidden="true">' . esc_html( $this->initials( $store['name'] ) ) . '</span>'
			. '<span><strong>' . esc_html( $store['name'] ) . '</strong><br>'
			. '<a href="' . esc_url( $store['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $domain ) . ' ↗</a>'
			. $custom
			. '</span></div>';
	}

	/**
	 * My Websites: stats, search, table.
	 *
	 * @param array $data Owner data.
	 */
	private function render_websites( $data ) {
		$this->page_head(
			__( 'My Websites', 'ecommerce-saas-manager' ),
			__( 'Manage your websites, plans, and settings.', 'ecommerce-saas-manager' ),
			'<a class="btn btn-primary esm-dash-btn-primary" href="' . esc_url( $data['add_website_url'] ) . '">+ ' . esc_html__( 'Build website', 'ecommerce-saas-manager' ) . '</a>'
		);
		$this->render_stat_cards( $data );
		$notice = isset( $_GET['esm_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		if ( 'website_live' === $notice ) {
			echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Website is now Live and public.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_publish_failed' === $notice ) {
			echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'We could not publish that website live. Please check your plan is active or in trial, then try again.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_moved_draft' === $notice ) {
			echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Website moved to Draft. Public visitors cannot see it; log in to view it, or click Publish Live to make it public again.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_unpublish_failed' === $notice ) {
			echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'We could not move that website to Draft. Please try again.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_draft' === $notice ) {
			echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Website deleted from live view and kept as Draft. It is not permanently deleted.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_restored' === $notice ) {
			echo '<div class="alert alert-success" role="alert">' . esc_html__( 'Website restored and live again.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_restore_failed' === $notice ) {
			echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'We could not restore that website. Please try again.', 'ecommerce-saas-manager' ) . '</div>';
		} elseif ( 'website_delete_failed' === $notice ) {
			echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'We could not move that website to Draft. Please try again.', 'ecommerce-saas-manager' ) . '</div>';
		}
		?>
		<div class="card esm-dash-card">
			<?php if ( ! $data['stores'] ) : ?>
				<div class="esm-dash-empty text-center">
					<p><?php esc_html_e( 'You have no website yet. Create your ecommerce website in a few minutes — design, products and checkout included.', 'ecommerce-saas-manager' ); ?></p>
					<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['add_website_url'] ); ?>"><?php esc_html_e( '+ Build website', 'ecommerce-saas-manager' ); ?></a>
				</div>
			<?php else : ?>
				<div class="esm-dash-search">
					<input type="search" class="form-control" data-esm-website-search placeholder="<?php esc_attr_e( 'Search websites...', 'ecommerce-saas-manager' ); ?>" aria-label="<?php esc_attr_e( 'Search websites', 'ecommerce-saas-manager' ); ?>">
				</div>
				<div class="table-responsive">
					<table class="table esm-dash-table align-middle">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Website / Domain', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Plan', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Expires On', 'ecommerce-saas-manager' ); ?></th>
								<th class="text-end"><?php esc_html_e( 'Actions', 'ecommerce-saas-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['stores'] as $store ) : ?>
								<tr data-esm-website-row data-search="<?php echo esc_attr( strtolower( $store['name'] . ' ' . $store['url'] . ' ' . ( ! empty( $store['custom_domain_state']['domain'] ) ? $store['custom_domain_state']['domain'] : '' ) ) ); ?>">
									<td><?php echo $this->website_cell( $store ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></td>
									<td>
										<?php
										if ( $store['is_expired'] ) {
											echo $this->badge( 'expired', __( 'Expired', 'ecommerce-saas-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
										} elseif ( in_array( $store['status'], array( 'published', 'active', 'trial' ), true ) ) {
											echo $this->badge( 'active', __( 'Live', 'ecommerce-saas-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
										} else {
											echo $this->badge( $store['status'], $this->store_status_label( $store['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
											if ( in_array( $store['status'], array( 'preview', 'draft' ), true ) && empty( $store['is_soft_deleted'] ) ) {
												echo '<br><small class="esm-dash-muted">' . esc_html__( 'Not public — connect a custom domain to publish live', 'ecommerce-saas-manager' ) . '</small>';
											}
										}
										?>
									</td>
									<td><?php echo $this->plan_badge( $store['plan_name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></td>
									<td><?php echo esc_html( $this->format_date( $store['expires_on'] ) ? $this->format_date( $store['expires_on'] ) : '—' ); ?></td>
									<td class="text-end">
										<div class="esm-dash-site-actions">
										<?php if ( ! empty( $store['dashboard_url'] ) ) : ?>
											<a class="btn btn-primary btn-sm esm-dash-btn-primary esm-dash-btn-small" href="<?php echo esc_url( $store['dashboard_url'] ); ?>"><?php esc_html_e( 'Go to Dashboard', 'ecommerce-saas-manager' ); ?></a>
										<?php endif; ?>
										<?php $sub = ! empty( $store['subscription'] ) ? $store['subscription'] : null; ?>
										<?php if ( $sub ) : ?>
											<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small" href="<?php echo esc_url( $this->section_url( 'plans', array( 'subscription_id' => (int) $sub['id'] ) ) ); ?>"><?php esc_html_e( 'Renew', 'ecommerce-saas-manager' ); ?></a>
										<?php else : ?>
											<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small" href="<?php echo esc_url( $this->plans_url( $data ) ); ?>"><?php esc_html_e( 'Renew', 'ecommerce-saas-manager' ); ?></a>
										<?php endif; ?>
										<?php if ( ! empty( $store['is_soft_deleted'] ) ) : ?>
										<form method="post" class="esm-dash-restore-form">
											<input type="hidden" name="esm_dashboard_action" value="restore_website">
											<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
											<?php wp_nonce_field( 'esm_restore_website_' . (int) $store['id'] ); ?>
											<button type="submit" class="btn btn-success btn-sm esm-dash-btn-small"><?php esc_html_e( 'Restore Live', 'ecommerce-saas-manager' ); ?></button>
										</form>
									<?php endif; ?>
									<?php if ( in_array( $store['status'], array( 'preview', 'draft' ), true ) && empty( $store['is_soft_deleted'] ) ) : ?>
									<?php $domain_active = ! empty( $store['custom_domain_state']['domain'] ) && 'active' === ( $store['custom_domain_state']['status'] ?? '' ); ?>
									<?php if ( ! $domain_active ) : ?>
										<a class="btn btn-success btn-sm esm-dash-btn-small" href="<?php echo esc_url( $this->section_url( 'custom-domain', array( 'store_id' => (int) $store['id'], 'from' => 'publish' ) ) ); ?>"><?php esc_html_e( 'Publish Live', 'ecommerce-saas-manager' ); ?></a>
									<?php else : ?>
										<form method="post" class="esm-dash-publish-form">
											<input type="hidden" name="esm_dashboard_action" value="publish_website">
											<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
											<?php wp_nonce_field( 'esm_publish_website_' . (int) $store['id'] ); ?>
											<button type="submit" class="btn btn-success btn-sm esm-dash-btn-small"><?php esc_html_e( 'Publish Live', 'ecommerce-saas-manager' ); ?></button>
										</form>
									<?php endif; ?>
									<?php elseif ( in_array( $store['status'], array( 'published', 'active', 'trial' ), true ) && empty( $store['is_soft_deleted'] ) ) : ?>
										<form method="post" class="esm-dash-unpublish-form">
											<input type="hidden" name="esm_dashboard_action" value="unpublish_website">
											<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
											<?php wp_nonce_field( 'esm_unpublish_website_' . (int) $store['id'] ); ?>
											<button type="submit" class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small"><?php esc_html_e( 'Move to Draft', 'ecommerce-saas-manager' ); ?></button>
										</form>
									<?php endif; ?>
									<?php if ( ! in_array( $store['status'], array( 'preview', 'draft' ), true ) ) : ?>
											<form method="post" class="esm-dash-delete-form" data-esm-delete-website data-store-name="<?php echo esc_attr( $store['name'] ); ?>">
												<input type="hidden" name="esm_dashboard_action" value="delete_website">
												<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
												<?php wp_nonce_field( 'esm_delete_website_' . (int) $store['id'] ); ?>
												<button type="submit" class="btn btn-outline-danger btn-sm esm-dash-btn-small esm-dash-btn-delete"><?php esc_html_e( 'Delete', 'ecommerce-saas-manager' ); ?></button>
											</form>
										<?php endif; ?>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<p class="esm-dash-muted" data-esm-website-none hidden><?php esc_html_e( 'No websites match your search.', 'ecommerce-saas-manager' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Whether a subscription shows in the owner's dashboard.
	 *
	 * Blank subscriptions (no visible website — the site was
	 * admin/network-deleted, or the subscription is a leftover
	 * from a plan switch) are hidden. The one exception is a
	 * pending checkout that still needs payment: it stays
	 * visible with Pay now, and the website is created once
	 * Stripe confirms payment.
	 *
	 * @param array $subscription        Formatted subscription.
	 * @param bool  $has_visible_website A visible store links to it.
	 * @return bool
	 */
	public static function subscription_visible_to_owner( $subscription, $has_visible_website ) {
		if ( $has_visible_website ) {
			return true;
		}
		return isset( $subscription['status'] )
			&& 'pending' === $subscription['status']
			&& ! empty( $subscription['needs_payment'] );
	}

	/**
	 * Store linked to a subscription ID (or null).
	 *
	 * @param array $data Owner data.
	 * @param int   $subscription_id Subscription ID.
	 * @return array|null
	 */
	private function store_for_subscription( $data, $subscription_id ) {
		foreach ( $data['stores'] as $store ) {
			if ( (int) $store['subscription_id'] === (int) $subscription_id ) {
				return $store;
			}
		}
		return null;
	}

	/**
	 * Money label.
	 *
	 * @param float  $amount Amount.
	 * @param string $currency Currency code.
	 * @return string
	 */
	private function money( $amount, $currency ) {
		$symbol = 'USD' === strtoupper( (string) $currency ) ? '$' : strtoupper( (string) $currency ) . ' ';
		return $symbol . number_format_i18n( (float) $amount, 2 );
	}

	/**
	 * Add Website: onboarding wizard directly in the dashboard
	 * content area (sidebar/topbar stay), not the frontend
	 * /get-started/ page. Account step skipped, owner prefilled.
	 *
	 * @param array $data Owner data.
	 */
	private function render_add_website( $data ) {
		if ( $this->get_started ) {
			echo $this->get_started->render_add_website( $this->section_url( 'websites' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in wizard render.
		} else {
			?>
			<div class="card esm-dash-card">
				<p class="esm-dash-muted"><?php esc_html_e( 'The website builder is not available right now. Please try again later.', 'ecommerce-saas-manager' ); ?></p>
			</div>
			<?php
		}
	}


	/**
	 * Custom Domain page (single page, left info / right form).
	 *
	 * Safety: until DNS is verified AND server mapping/SSL are
	 * ready (status active), the default subdomain stays the
	 * live primary address — no redirect, store never breaks
	 * if the domain is not pointed.
	 *
	 * @param array $data Owner data.
	 */
	private function render_custom_domain( $data ) {
		$store_id = isset( $_GET['store_id'] ) ? absint( wp_unslash( $_GET['store_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing, ownership checked below.
		$store    = null;
		foreach ( $data['stores'] as $candidate ) {
			if ( (int) $candidate['id'] === $store_id ) {
				$store = $candidate;
				break;
			}
		}
		if ( ! $store && 1 === count( $data['stores'] ) ) {
			$store = $data['stores'][0];
		}
		$this->page_head(
			__( 'Custom Domain', 'ecommerce-saas-manager' ),
			__( 'Connect your own domain to your store.', 'ecommerce-saas-manager' ),
			'<a class="btn btn-outline-secondary esm-dash-btn-ghost esm-dash-head-tab" href="' . esc_url( $this->section_url( 'websites' ) ) . '">' . esc_html__( '← My Websites', 'ecommerce-saas-manager' ) . '</a>'
		);
		if ( ! $store ) {
			echo '<div class="card esm-dash-card"><p class="esm-dash-muted">' . esc_html__( 'Choose a website from My Websites first, then click Add custom domain under its subdomain.', 'ecommerce-saas-manager' ) . '</p></div>';
			return;
		}
		$service    = new CustomDomainService( $this->provisioning->repository() );
		$server_ip  = $service->server_ip();
		$store_host = preg_replace( '#^https?://#', '', rtrim( $store['url'], '/' ) );
		$state      = ! empty( $store['custom_domain_state'] ) && is_array( $store['custom_domain_state'] ) ? $store['custom_domain_state'] : array();
		$saved      = ! empty( $state['domain'] ) ? $state['domain'] : '';
		$status     = ! empty( $state['status'] ) ? $state['status'] : '';
		$check      = get_user_meta( get_current_user_id(), 'esm_custom_domain_check_' . (int) $store['id'], true );
		$check      = is_array( $check ) ? $check : array();
		$lookup     = ! empty( $state['lookup'] ) && is_array( $state['lookup'] ) ? $state['lookup'] : ( ! empty( $check['lookup'] ) ? $check['lookup'] : array() );
		$dns        = ! empty( $state['dns'] ) && is_array( $state['dns'] ) ? $state['dns'] : ( ! empty( $check['dns'] ) ? $check['dns'] : array() );
		$input      = $saved ? $saved : ( ! empty( $check['domain'] ) ? $check['domain'] : '' );
		$notice     = isset( $_GET['esm_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		$notices    = array(
			'domain_invalid'   => array( 'warning', __( 'Enter a valid domain like yourstore.com (no https://, no path).', 'ecommerce-saas-manager' ) ),
			'domain_taken'     => array( 'warning', __( 'That domain is already connected to another store.', 'ecommerce-saas-manager' ) ),
			'domain_checked'   => array( 'info', __( 'Domain checked — see the result and DNS records below.', 'ecommerce-saas-manager' ) ),
			'domain_saved'     => array( 'success', __( 'Custom domain saved as Pending DNS. Your store keeps working on its subdomain until DNS is verified and server setup is ready.', 'ecommerce-saas-manager' ) ),
			'dns_verified'     => array( 'success', __( 'DNS verified. Automatic setup is running — we create the server alias and SSL for you, then your domain becomes Connected and your website publishes Live automatically. Nothing else to do.', 'ecommerce-saas-manager' ) ),
			'dns_pending'      => array( 'warning', __( 'DNS is not pointing here yet. Add the records below at your domain provider, wait for DNS to update, then click Verify DNS again. Your store keeps working on its subdomain meanwhile.', 'ecommerce-saas-manager' ) ),
			'domain_removed'   => array( 'success', __( 'Custom domain removed. Your store continues on its subdomain.', 'ecommerce-saas-manager' ) ),
			'domain_not_found' => array( 'warning', __( 'Website not found.', 'ecommerce-saas-manager' ) ),
		);
		if ( isset( $notices[ $notice ] ) ) {
			echo '<div class="alert alert-' . esc_attr( $notices[ $notice ][0] ) . '" role="alert">' . esc_html( $notices[ $notice ][1] ) . '</div>';
		}
		$from_publish = isset( $_GET['from'] ) && 'publish' === sanitize_key( wp_unslash( $_GET['from'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only flag.
		if ( $from_publish && 'active' !== $status ) {
			echo '<div class="alert alert-warning" role="alert">' . esc_html__( 'Connect your custom domain to publish live. A custom domain is required — your website cannot go live on the subdomain. Enter your domain, add the DNS records, and verify; once the domain is connected you can publish live here.', 'ecommerce-saas-manager' ) . '</div>';
		}
		if ( 'active' === $status && in_array( $store['status'], array( 'preview', 'draft' ), true ) ) {
			?>
			<div class="card esm-dash-card">
				<p><?php esc_html_e( 'Your custom domain is connected. Publish your website live now:', 'ecommerce-saas-manager' ); ?></p>
				<form method="post">
					<input type="hidden" name="esm_dashboard_action" value="publish_website">
					<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
					<?php wp_nonce_field( 'esm_publish_website_' . (int) $store['id'] ); ?>
					<button type="submit" class="btn btn-success esm-dash-btn-primary"><?php esc_html_e( 'Publish Live', 'ecommerce-saas-manager' ); ?></button>
				</form>
			</div>
			<?php
		}
		$dns_rows = array(
			array( 'A', '@', $server_ip ),
			array( 'A', 'www', $server_ip ),
		);
		// Tabs (mobile): Info / Website Connection. Desktop keeps
		// left info / right form, both visible. Default to the
		// connection tab when arriving to publish, after a
		// check/add/verify notice, or when a domain is saved.
		$domain_tab = isset( $_GET['domain_tab'] ) ? sanitize_key( wp_unslash( $_GET['domain_tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only tab routing.
		if ( ! in_array( $domain_tab, array( 'info', 'connection' ), true ) ) {
			$domain_tab = ( $saved || $check || $notice || $from_publish ) ? 'connection' : 'info';
		}
		$tab_args = array( 'store_id' => (int) $store['id'] );
		if ( $from_publish ) {
			$tab_args['from'] = 'publish';
		}
		$status_badge = $saved
			? $this->badge( $status ? $status : 'pending_dns', '● ' . CustomDomainService::status_label( $status ? $status : 'pending_dns' ) )
			: $this->badge( 'archived', __( 'Not connected', 'ecommerce-saas-manager' ) );
		?>
		<nav class="esm-domain-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Custom domain', 'ecommerce-saas-manager' ); ?>">
			<a role="tab" data-esm-domain-tab="info" aria-selected="<?php echo 'info' === $domain_tab ? 'true' : 'false'; ?>" class="esm-domain-tab<?php echo 'info' === $domain_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'custom-domain', array_merge( $tab_args, array( 'domain_tab' => 'info' ) ) ) ); ?>"><?php esc_html_e( 'Info', 'ecommerce-saas-manager' ); ?></a>
			<a role="tab" data-esm-domain-tab="connection" aria-selected="<?php echo 'connection' === $domain_tab ? 'true' : 'false'; ?>" class="esm-domain-tab<?php echo 'connection' === $domain_tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'custom-domain', array_merge( $tab_args, array( 'domain_tab' => 'connection' ) ) ) ); ?>"><?php esc_html_e( 'Website Connection', 'ecommerce-saas-manager' ); ?><?php if ( $saved ) : ?> <?php echo $status_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?><?php endif; ?></a>
		</nav>
		<div class="esm-domain-grid">
			<div class="card esm-dash-card esm-domain-info esm-domain-panel<?php echo 'info' === $domain_tab ? ' is-active' : ''; ?>" data-esm-domain-panel="info">
				<h3><?php esc_html_e( 'How to connect your domain', 'ecommerce-saas-manager' ); ?></h3>
				<p class="esm-dash-muted">
					<?php
					printf(
						/* translators: 1: store name, 2: store subdomain. */
						esc_html__( 'Connect your own domain to %1$s. Your current live address is %2$s and it keeps working until your custom domain is fully ready.', 'ecommerce-saas-manager' ),
						esc_html( $store['name'] ),
						esc_html( $store_host )
					);
					?>
				</p>
				<ol class="esm-domain-steps">
					<li><?php esc_html_e( 'Open the Website Connection tab, enter your domain and click Check domain.', 'ecommerce-saas-manager' ); ?></li>
					<li><?php esc_html_e( 'If the domain is registered, we show your registrar/provider. Go to that provider\'s DNS settings and add the DNS records below.', 'ecommerce-saas-manager' ); ?></li>
					<li><?php esc_html_e( 'If the domain is not registered, register it at any domain registrar/provider first, then add the same DNS records in that provider\'s DNS settings.', 'ecommerce-saas-manager' ); ?></li>
					<li><?php esc_html_e( 'Click Add custom domain to save it, add the DNS records, then click Verify DNS.', 'ecommerce-saas-manager' ); ?></li>
					<li><?php esc_html_e( 'After DNS is verified, we queue server mapping + SSL. Only then does the custom domain become primary — until then there is no redirect and your subdomain store never breaks.', 'ecommerce-saas-manager' ); ?></li>
				</ol>
				<p class="esm-domain-current">
					<strong><?php esc_html_e( 'DNS records to add at your provider:', 'ecommerce-saas-manager' ); ?></strong><br>
					<code>A</code> &nbsp;<code>@</code> &nbsp;→&nbsp; <code><?php echo esc_html( $server_ip ); ?></code><br>
					<code>A</code> &nbsp;<code>www</code> &nbsp;→&nbsp; <code><?php echo esc_html( $server_ip ); ?></code>
					<span class="esm-dash-muted">(<?php esc_html_e( 'TTL Auto / 3600. Copy buttons are in the Website Connection tab.', 'ecommerce-saas-manager' ); ?>)</span>
				</p>
				<p class="esm-domain-current">
					<strong><?php esc_html_e( 'Current live address:', 'ecommerce-saas-manager' ); ?></strong>
					<a href="<?php echo esc_url( $store['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $store_host ); ?></a>
					<br><strong><?php esc_html_e( 'Custom domain:', 'ecommerce-saas-manager' ); ?></strong>
					<?php if ( $saved ) : ?>
						<?php echo esc_html( $saved ); ?>
					<?php endif; ?>
					<?php echo $status_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
				</p>
			</div>

			<div class="card esm-dash-card esm-domain-form-card esm-domain-panel<?php echo 'connection' === $domain_tab ? ' is-active' : ''; ?>" data-esm-domain-panel="connection">
				<h3><?php esc_html_e( 'Website Connection', 'ecommerce-saas-manager' ); ?></h3>
				<p class="esm-domain-status">
					<?php if ( $saved ) : ?>
						<strong><?php echo esc_html( $saved ); ?></strong>
					<?php else : ?>
						<span class="esm-dash-muted"><?php esc_html_e( 'No custom domain added yet.', 'ecommerce-saas-manager' ); ?></span>
					<?php endif; ?>
					<?php echo $status_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
				</p>
				<form method="post" action="<?php echo esc_url( $this->section_url( 'custom-domain', array( 'store_id' => (int) $store['id'] ) ) ); ?>">
					<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
					<?php wp_nonce_field( 'esm_custom_domain_' . (int) $store['id'] ); ?>
					<label class="form-label" for="esm-custom-domain"><?php esc_html_e( 'Domain name', 'ecommerce-saas-manager' ); ?></label>
					<input class="form-control" id="esm-custom-domain" name="custom_domain" type="text" inputmode="url" autocomplete="off" placeholder="yourstore.com" value="<?php echo esc_attr( $input ); ?>" required>
					<div class="esm-domain-actions">
						<button type="submit" name="esm_dashboard_action" value="custom_domain_check" class="btn btn-outline-secondary esm-dash-btn-ghost"><?php esc_html_e( 'Check domain', 'ecommerce-saas-manager' ); ?></button>
						<button type="submit" name="esm_dashboard_action" value="custom_domain_add" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Add custom domain', 'ecommerce-saas-manager' ); ?></button>
					</div>
				</form>

				<?php if ( $lookup ) : ?>
					<div class="esm-domain-result" role="status">
						<?php if ( isset( $lookup['registered'] ) && false === $lookup['registered'] ) : ?>
							<p><strong><?php echo esc_html( $input ); ?></strong> — <?php esc_html_e( 'this domain is not registered yet. Register it at any domain registrar/provider, then add the DNS records below in that provider\'s DNS settings.', 'ecommerce-saas-manager' ); ?></p>
						<?php elseif ( ! empty( $lookup['registered'] ) ) : ?>
							<p><strong><?php echo esc_html( $input ); ?></strong> — <?php esc_html_e( 'this domain is registered.', 'ecommerce-saas-manager' ); ?>
							<?php if ( ! empty( $lookup['registrar'] ) ) : ?>
								<?php
								printf(
									/* translators: %s: registrar name. */
									esc_html__( 'Registrar/provider: %s. Add this IP in your provider DNS settings using the records below.', 'ecommerce-saas-manager' ),
									'<strong>' . esc_html( $lookup['registrar'] ) . '</strong>'
								);
								?>
							<?php else : ?>
								<?php esc_html_e( 'Add this IP in your domain provider\'s DNS settings using the records below.', 'ecommerce-saas-manager' ); ?>
							<?php endif; ?>
							</p>
						<?php else : ?>
							<p><strong><?php echo esc_html( $input ); ?></strong> — <?php esc_html_e( 'we could not confirm registration right now. If you own it, add the DNS records below at your provider; if not, register it at any registrar first, then add the same records.', 'ecommerce-saas-manager' ); ?></p>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<h4><?php esc_html_e( 'Add these DNS records', 'ecommerce-saas-manager' ); ?></h4>
				<p class="esm-dash-muted">
					<?php
					printf(
						/* translators: 1: server IP, 2: store subdomain. */
						esc_html__( 'At your domain provider, add A records pointing to %1$s. (Alternative for www only: CNAME www → %2$s.)', 'ecommerce-saas-manager' ),
						esc_html( $server_ip ),
						esc_html( $store_host )
					);
					?>
				</p>
				<div class="table-responsive">
					<table class="table esm-dash-table esm-domain-dns">
						<thead><tr>
							<th><?php esc_html_e( 'Type', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Host / Name', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Value / Points to', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'TTL', 'ecommerce-saas-manager' ); ?></th>
							<th></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $dns_rows as $row ) : ?>
							<tr>
								<td><code><?php echo esc_html( $row[0] ); ?></code></td>
								<td><code><?php echo esc_html( $row[1] ); ?></code></td>
								<td><code><?php echo esc_html( $row[2] ); ?></code></td>
								<td><?php esc_html_e( 'Auto / 3600', 'ecommerce-saas-manager' ); ?></td>
								<td class="text-end"><button type="button" class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small" data-esm-copy="<?php echo esc_attr( $row[2] ); ?>"><?php esc_html_e( 'Copy', 'ecommerce-saas-manager' ); ?></button></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $dns ) : ?>
					<p class="esm-dash-muted">
						<?php
						printf(
							/* translators: 1: apex result, 2: www result. */
							esc_html__( 'Last DNS check — @ : %1$s · www : %2$s', 'ecommerce-saas-manager' ),
							esc_html( ! empty( $dns['apex_ok'] ) ? __( 'pointing here ✓', 'ecommerce-saas-manager' ) : ( ! empty( $dns['apex_found'] ) ? implode( ', ', $dns['apex_found'] ) : __( 'no A record found yet', 'ecommerce-saas-manager' ) ) ),
							esc_html( ! empty( $dns['www_ok'] ) ? __( 'pointing here ✓', 'ecommerce-saas-manager' ) : ( ! empty( $dns['www_found'] ) ? implode( ', ', $dns['www_found'] ) : __( 'no A/CNAME record found yet', 'ecommerce-saas-manager' ) ) )
						);
						?>
					</p>
				<?php endif; ?>

				<?php if ( $saved ) : ?>
					<div class="esm-domain-actions">
						<form method="post" action="<?php echo esc_url( $this->section_url( 'custom-domain', array( 'store_id' => (int) $store['id'] ) ) ); ?>">
							<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
							<input type="hidden" name="esm_dashboard_action" value="custom_domain_verify">
							<?php wp_nonce_field( 'esm_custom_domain_' . (int) $store['id'] ); ?>
							<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Verify DNS', 'ecommerce-saas-manager' ); ?></button>
						</form>
						<form method="post" data-esm-remove-domain data-domain="<?php echo esc_attr( $saved ); ?>" action="<?php echo esc_url( $this->section_url( 'custom-domain', array( 'store_id' => (int) $store['id'] ) ) ); ?>">
							<input type="hidden" name="store_id" value="<?php echo esc_attr( (int) $store['id'] ); ?>">
							<input type="hidden" name="esm_dashboard_action" value="custom_domain_remove">
							<?php wp_nonce_field( 'esm_custom_domain_' . (int) $store['id'] ); ?>
							<button type="submit" class="btn btn-outline-danger esm-dash-btn-delete"><?php esc_html_e( 'Remove custom domain', 'ecommerce-saas-manager' ); ?></button>
						</form>
					</div>
					<?php if ( 'dns_verified' === $status || 'awaiting_server' === $status ) : ?>
						<p class="alert alert-info"><?php esc_html_e( 'DNS verified — automatic setup is running (server alias + SSL). This usually takes a few minutes. When it finishes, your domain shows Connected and your website publishes Live automatically.', 'ecommerce-saas-manager' ); ?></p>
					<?php elseif ( 'active' === $status ) : ?>
						<p class="alert alert-success"><?php esc_html_e( 'Connected — DNS, server alias and SSL are ready. The custom domain is primary; your subdomain still works too.', 'ecommerce-saas-manager' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}


	/**
	 * Plans page (dashboard section, v1.20.16): Renew opens
	 * this page — no popup. Monthly/yearly toggle, current
	 * plan marked + preselected, select a plan then click
	 * "Pay by Stripe" here. Selection is re-validated
	 * server-side in maybe_handle_post().
	 *
	 * @param array $data Owner data.
	 */
	private function render_plans_page( $data ) {
		$this->page_head(
			__( 'Plans', 'ecommerce-saas-manager' ),
			__( 'Select a plan, then pay securely by Stripe to renew.', 'ecommerce-saas-manager' ),
			'<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="' . esc_url( $this->section_url( 'websites' ) ) . '">' . esc_html__( '← My Websites', 'ecommerce-saas-manager' ) . '</a>'
		);
		$plans = $this->plans->get_plans( true, true );
		if ( ! $plans ) {
			echo '<div class="card esm-dash-card"><p class="esm-dash-muted">' . esc_html__( 'No plans are available right now. Please try again later.', 'ecommerce-saas-manager' ) . '</p></div>';
			return;
		}
		// Subscription being renewed: ?subscription_id= from the
		// Renew button, validated against this owner's own
		// subscriptions only. No/invalid ID with one
		// subscription defaults to it; with several, the owner
		// picks the website first (links below).
		$wanted_id    = isset( $_GET['subscription_id'] ) ? absint( wp_unslash( $_GET['subscription_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing, ownership checked against owner data.
		$subscription = null;
		foreach ( $data['subscriptions'] as $candidate ) {
			if ( (int) $candidate['id'] === $wanted_id ) {
				$subscription = $candidate;
				break;
			}
		}
		if ( ! $subscription && 1 === count( $data['subscriptions'] ) ) {
			$subscription = $data['subscriptions'][0];
		}
		if ( ! $data['subscriptions'] ) {
			?>
			<div class="card esm-dash-card">
				<div class="esm-dash-empty text-center">
					<p><?php esc_html_e( 'No subscription yet. Choose a plan when you create your website.', 'ecommerce-saas-manager' ); ?></p>
					<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['add_website_url'] ); ?>"><?php esc_html_e( '+ Build website', 'ecommerce-saas-manager' ); ?></a>
				</div>
			</div>
			<?php
			return;
		}
		if ( ! $subscription ) {
			?>
			<div class="card esm-dash-card">
				<h3><?php esc_html_e( 'Which website do you want to renew?', 'ecommerce-saas-manager' ); ?></h3>
				<div class="esm-renew-pick">
					<?php foreach ( $data['subscriptions'] as $candidate ) : ?>
						<?php $store = $this->store_for_subscription( $data, $candidate['id'] ); ?>
						<a class="esm-renew-pick-item" href="<?php echo esc_url( $this->section_url( 'plans', array( 'subscription_id' => (int) $candidate['id'] ) ) ); ?>">
							<span><strong><?php echo esc_html( $store ? $store['name'] : $candidate['plan_name'] ); ?></strong><br>
							<small class="esm-dash-muted"><?php echo esc_html( $candidate['plan_name'] ); ?> — <?php echo esc_html( $this->money( $candidate['amount'], $candidate['currency'] ) ); ?>/<?php echo esc_html( 'yearly' === $candidate['billing_cycle'] ? __( 'year', 'ecommerce-saas-manager' ) : __( 'month', 'ecommerce-saas-manager' ) ); ?></small></span>
							<span aria-hidden="true">→</span>
						</a>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
			return;
		}
		$store        = $this->store_for_subscription( $data, $subscription['id'] );
		$raw_sub      = $this->subscriptions_repository->get( (int) $subscription['id'] );
		$credit_bal   = $raw_sub ? SubscriptionService::credit_balance( $raw_sub ) : 0.0;
		$current_plan = (int) $subscription['plan_id'];
		$cycle        = 'yearly' === $subscription['billing_cycle'] ? 'yearly' : 'monthly';
		$stripe_ready = $this->stripe_settings && method_exists( $this->stripe_settings, 'is_configured' ) && $this->stripe_settings->is_configured();
		?>
		<div class="card esm-dash-card" data-esm-plans-page>
			<p class="esm-dash-muted">
				<strong><?php echo esc_html( $store ? $store['name'] : $subscription['plan_name'] ); ?></strong>
				— <?php esc_html_e( 'current plan:', 'ecommerce-saas-manager' ); ?>
				<?php echo esc_html( $subscription['plan_name'] ); ?>
				(<?php echo esc_html( $this->money( $subscription['amount'], $subscription['currency'] ) ); ?>/<?php echo esc_html( 'yearly' === $cycle ? __( 'year', 'ecommerce-saas-manager' ) : __( 'month', 'ecommerce-saas-manager' ) ); ?>)
			</p>
			<?php if ( $credit_bal > 0.005 ) : ?>
				<p class="alert alert-success"><?php echo esc_html( sprintf(
					/* translators: 1: credit amount, 2: currency. */
					__( 'You have %1$s %2$s credit. It will be used automatically on your next renewal — you only pay the rest.', 'ecommerce-saas-manager' ),
					number_format_i18n( $credit_bal, 2 ),
					$subscription['currency']
				) ); ?></p>
			<?php endif; ?>
			<p class="esm-dash-muted"><?php esc_html_e( 'Switch anytime: downgrading saves your remaining money as credit for the next renewal; upgrading only asks the extra amount for the remaining time, paid securely by Stripe.', 'ecommerce-saas-manager' ); ?></p>
			<p class="esm-dash-muted"><?php esc_html_e( '1 month free trial for new customers — no permanent free plan. No payment required during the trial, and no automatic charge without your authorization. Upgrade or downgrade anytime. Each product or variant SKU counts as one Product SKU.', 'ecommerce-saas-manager' ); ?></p>
			<div class="esm-renew-toggle" role="tablist" aria-label="<?php esc_attr_e( 'Billing cycle', 'ecommerce-saas-manager' ); ?>">
				<button type="button" class="<?php echo 'monthly' === $cycle ? 'is-active' : ''; ?>" data-esm-cycle="monthly"><?php esc_html_e( 'Monthly', 'ecommerce-saas-manager' ); ?></button>
				<button type="button" class="<?php echo 'yearly' === $cycle ? 'is-active' : ''; ?>" data-esm-cycle="yearly"><?php esc_html_e( 'Yearly', 'ecommerce-saas-manager' ); ?></button>
			</div>
			<form method="post" data-esm-renew-form>
				<input type="hidden" name="esm_dashboard_action" value="renew_plan">
				<input type="hidden" name="subscription_id" value="<?php echo esc_attr( (int) $subscription['id'] ); ?>">
				<input type="hidden" name="billing_cycle" value="<?php echo esc_attr( $cycle ); ?>" data-esm-renew-cycle>
				<?php wp_nonce_field( 'esm_renew_plan' ); ?>
				<div class="esm-renew-grid">
				<?php foreach ( $plans as $plan ) : ?>
					<?php $prices = $this->plans->get_prices( (int) $plan->id ); ?>
					<?php $is_current = (int) $plan->id === $current_plan; ?>
					<label class="esm-renew-card<?php echo $is_current ? ' is-current is-selected' : ''; ?>" data-esm-plan-card data-plan-id="<?php echo esc_attr( (int) $plan->id ); ?>">
						<input type="radio" name="plan_id" value="<?php echo esc_attr( (int) $plan->id ); ?>" data-esm-plan-radio<?php checked( $is_current ); ?>>
						<?php if ( $is_current ) : ?><span class="esm-renew-current"><?php esc_html_e( 'Current plan', 'ecommerce-saas-manager' ); ?></span><?php endif; ?>
						<strong><?php echo esc_html( $plan->name ); ?></strong>
						<?php foreach ( array( 'monthly', 'yearly' ) as $price_cycle ) : ?>
							<?php if ( isset( $prices[ $price_cycle ] ) && ! empty( $prices[ $price_cycle ]->is_active ) ) : ?>
								<?php $row = $prices[ $price_cycle ]; $amount = null !== $row->promo_price ? (float) $row->promo_price : (float) $row->price; ?>
								<span class="esm-renew-price" data-esm-price="<?php echo esc_attr( $price_cycle ); ?>" data-amount="<?php echo esc_attr( $amount ); ?>" data-currency="<?php echo esc_attr( $row->currency ); ?>"<?php echo $price_cycle === $cycle ? '' : ' hidden'; ?>>
									<?php echo esc_html( $this->money( $amount, $row->currency ) ); ?><small>/<?php echo esc_html( 'monthly' === $price_cycle ? __( 'month', 'ecommerce-saas-manager' ) : __( 'year', 'ecommerce-saas-manager' ) ); ?></small>
									<?php if ( ! empty( $row->trial_enabled ) && (int) $row->trial_days > 0 ) : ?>
										<small class="esm-renew-trial"><?php echo esc_html( 30 === (int) $row->trial_days ? __( '1 month free trial for new plans', 'ecommerce-saas-manager' ) : sprintf( __( '%d-day free trial for new plans', 'ecommerce-saas-manager' ), (int) $row->trial_days ) ); ?></small>
									<?php endif; ?>
									<?php if ( $raw_sub ) : $taxed = ! empty( $row->tax_inclusive ) ? $amount : round( $amount + $amount * (float) $row->tax_rate / 100, 2 ); $quote = SubscriptionService::switch_quote( $raw_sub, (int) $plan->id, $price_cycle, $taxed ); ?>
									<small class="esm-renew-quote" data-esm-quote="<?php echo esc_attr( $price_cycle ); ?>" data-due="<?php echo esc_attr( $quote['due_now'] ); ?>" data-credit="<?php echo esc_attr( $quote['new_credit_balance'] ); ?>">
										<?php
										if ( $quote['immediate'] && $quote['new_credit_balance'] > 0.005 && 'renewal' !== $quote['kind'] ) {
											echo esc_html( sprintf( __( 'Switch now — %s credit saved for next renewal', 'ecommerce-saas-manager' ), $this->money( $quote['new_credit_balance'], $row->currency ) ) );
										} elseif ( $quote['immediate'] ) {
											esc_html_e( 'Switch now — no payment needed', 'ecommerce-saas-manager' );
										} elseif ( 'upgrade' === $quote['kind'] ) {
											echo esc_html( sprintf( __( 'Pay only %s extra by Stripe', 'ecommerce-saas-manager' ), $this->money( $quote['due_now'], $row->currency ) ) );
										} elseif ( $quote['credit_used'] > 0.005 ) {
											echo esc_html( sprintf( __( 'Credit applied — pay %s by Stripe', 'ecommerce-saas-manager' ), $this->money( $quote['due_now'], $row->currency ) ) );
										}
										?>
									</small>
									<?php endif; ?>
								</span>
							<?php endif; ?>
						<?php endforeach; ?>
						<?php if ( empty( $prices['monthly'] ) && empty( $prices['yearly'] ) ) : ?><span class="esm-renew-price"><?php esc_html_e( 'Custom pricing', 'ecommerce-saas-manager' ); ?><small><?php esc_html_e( 'Contact us for Enterprise pricing', 'ecommerce-saas-manager' ); ?></small></span><?php endif; ?>
						<?php if ( ! empty( $plan->short_description ) ) : ?><small class="esm-dash-muted"><?php echo esc_html( $plan->short_description ); ?></small><?php endif; ?>
					</label>
				<?php endforeach; ?>
				</div>
				<p class="esm-renew-summary" data-esm-renew-summary></p>
				<?php if ( ! $stripe_ready ) : ?>
					<p class="alert alert-warning"><?php esc_html_e( 'Online payment is not available yet. Free plan switches and credit still work; paid upgrades need Stripe.', 'ecommerce-saas-manager' ); ?></p>
				<?php endif; ?>
				<div class="esm-renew-actions">
					<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'subscriptions' ) ); ?>"><?php esc_html_e( 'Cancel', 'ecommerce-saas-manager' ); ?></a>
					<button type="submit" class="btn btn-primary esm-dash-btn-primary" data-esm-renew-pay><?php esc_html_e( 'Pay by Stripe', 'ecommerce-saas-manager' ); ?></button>
				</div>
			</form>
		</div>
		<?php
	}

	/**
	 * Subscriptions table.
	 *
	 * @param array $data Owner data.
	 */
	private function render_subscriptions( $data ) {
		$this->page_head(
			__( 'Subscriptions', 'ecommerce-saas-manager' ),
			__( 'Your site subscriptions and plan details.', 'ecommerce-saas-manager' )
		);
		?>
		<div class="card esm-dash-card">
			<?php if ( ! $data['subscriptions'] ) : ?>
				<div class="esm-dash-empty text-center">
					<p><?php esc_html_e( 'No subscription yet. Choose a plan when you create your website.', 'ecommerce-saas-manager' ); ?></p>
					<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $this->plans_url( $data ) ); ?>"><?php esc_html_e( 'See plans', 'ecommerce-saas-manager' ); ?></a>
				</div>
			<?php else : ?>
				<div class="table-responsive">
					<table class="table esm-dash-table esm-dash-subscriptions-table align-middle">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Website', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Plan', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Price', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Billing', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Start Date', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Expire Date', 'ecommerce-saas-manager' ); ?></th>
								<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
								<th class="text-end"><?php esc_html_e( 'Action', 'ecommerce-saas-manager' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $data['subscriptions'] as $sub ) : ?>
								<?php
								$store   = $this->store_for_subscription( $data, $sub['id'] );
								$expired = in_array( $sub['status'], array( 'expired', 'cancelled' ), true );
								$expire  = $sub['expires_at'] ? $sub['expires_at'] : ( $sub['current_period_end'] ? $sub['current_period_end'] : $sub['trial_ends_at'] );
								?>
								<tr>
									<td>
										<?php if ( $store ) : ?>
											<?php echo $this->website_cell( $store ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
										<?php else : ?>
											<span class="esm-dash-muted"><?php echo esc_html( ! empty( $sub['can_start_trial'] ) ? __( 'Website created after payment or trial', 'ecommerce-saas-manager' ) : __( 'Website created after payment', 'ecommerce-saas-manager' ) ); ?></span>
										<?php endif; ?>
									</td>
									<td><?php echo $this->plan_badge( $sub['plan_name'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></td>
									<td><?php echo esc_html( $this->money( $sub['amount'], $sub['currency'] ) ); ?></td>
									<td><?php echo esc_html( 'yearly' === $sub['billing_cycle'] ? __( 'Yearly', 'ecommerce-saas-manager' ) : __( 'Monthly', 'ecommerce-saas-manager' ) ); ?></td>
									<td><?php echo esc_html( $this->format_date( $sub['current_period_start'] ? $sub['current_period_start'] : $sub['created_at'] ) ); ?></td>
									<td><?php echo esc_html( $this->format_date( $expire ) ? $this->format_date( $expire ) : '—' ); ?></td>
									<td><?php echo $this->badge( ! empty( $sub['trial_expired'] ) ? 'expired' : $sub['status'], ! empty( $sub['trial_expired'] ) ? __( 'Trial expired', 'ecommerce-saas-manager' ) : $this->subscription_status_label( $sub['status'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></td>
									<td class="text-end">
										<div class="esm-dash-site-actions">
										<?php if ( ! empty( $sub['needs_payment'] ) ) : ?>
											<a class="btn btn-primary btn-sm esm-dash-btn-primary esm-dash-btn-small" href="<?php echo esc_url( wp_nonce_url( home_url( '/dashboard/?esm_pay_subscription=' . (int) $sub['id'] ), 'esm_pay_subscription_' . (int) $sub['id'] ) ); ?>"><?php esc_html_e( 'Pay now', 'ecommerce-saas-manager' ); ?></a>
										<?php endif; ?>
										<?php if ( ! empty( $sub['can_start_trial'] ) ) : ?>
											<form method="post" class="esm-dash-trial-form" data-esm-start-trial data-trial-days="<?php echo esc_attr( (int) $sub['pending_trial_days'] ); ?>">
												<input type="hidden" name="esm_dashboard_action" value="start_trial">
												<input type="hidden" name="subscription_id" value="<?php echo esc_attr( (int) $sub['id'] ); ?>">
												<?php wp_nonce_field( 'esm_start_trial_' . (int) $sub['id'] ); ?>
												<button type="submit" class="btn btn-outline-success btn-sm esm-dash-btn-small"><?php esc_html_e( 'Start trial', 'ecommerce-saas-manager' ); ?></button>
											</form>
										<?php endif; ?>
										<?php if ( ! $store && in_array( $sub['status'], array( 'active', 'trialing' ), true ) ) : ?>
											<?php // Paid/trial plan with no website yet: create it right away, the plan is reused automatically. ?>
											<a class="btn btn-primary btn-sm esm-dash-btn-primary esm-dash-btn-small" href="<?php echo esc_url( $data['add_website_url'] ); ?>"><?php esc_html_e( '+ Build website', 'ecommerce-saas-manager' ); ?></a>
										<?php endif; ?>
										<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small" href="<?php echo esc_url( $this->section_url( 'plans', array( 'subscription_id' => (int) $sub['id'] ) ) ); ?>"><?php echo esc_html( $expired ? __( 'Renew Plan', 'ecommerce-saas-manager' ) : __( 'Manage Plan', 'ecommerce-saas-manager' ) ); ?></a>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Billing & Invoices: tabs + filter + table / payment methods.
	 *
	 * @param array $data Owner data.
	 */
	private function render_billing( $data ) {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'invoices'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( ! in_array( $tab, array( 'invoices', 'payment-methods' ), true ) ) {
			$tab = 'invoices';
		}
		$website_filter = isset( $_GET['website'] ) ? absint( $_GET['website'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.

		$this->page_head(
			__( 'Billing & Invoices', 'ecommerce-saas-manager' ),
			__( 'View and manage your invoices and payments.', 'ecommerce-saas-manager' )
		);
		?>
		<div class="card esm-dash-card">
			<div class="esm-dash-billing-bar">
				<div class="esm-dash-tabs" role="tablist">
					<a class="esm-dash-tab<?php echo 'invoices' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'billing' ) ); ?>">▧ <?php esc_html_e( 'Invoices', 'ecommerce-saas-manager' ); ?></a>
					<a class="esm-dash-tab<?php echo 'payment-methods' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'billing', array( 'tab' => 'payment-methods' ) ) ); ?>">▭ <?php esc_html_e( 'Payment Methods', 'ecommerce-saas-manager' ); ?></a>
				</div>
				<?php if ( 'invoices' === $tab && $data['stores'] ) : ?>
					<form method="get" action="<?php echo esc_url( $this->section_url( 'billing' ) ); ?>" class="esm-dash-filter">
						<input type="hidden" name="section" value="billing">
						<select name="website" class="form-select" onchange="this.form.submit()" aria-label="<?php esc_attr_e( 'Filter by website', 'ecommerce-saas-manager' ); ?>">
							<option value="0"><?php esc_html_e( 'All Websites', 'ecommerce-saas-manager' ); ?></option>
							<?php foreach ( $data['stores'] as $store ) : ?>
								<option value="<?php echo esc_attr( $store['id'] ); ?>" <?php selected( $website_filter, (int) $store['id'] ); ?>><?php echo esc_html( $store['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</form>
				<?php endif; ?>
			</div>

			<?php if ( 'payment-methods' === $tab ) : ?>
				<?php $this->render_payment_methods( $data ); ?>
			<?php else : ?>
				<?php
				$invoices = $data['invoices'];
				if ( $website_filter ) {
					$store = null;
					foreach ( $data['stores'] as $candidate ) {
						if ( (int) $candidate['id'] === $website_filter ) {
							$store = $candidate;
							break;
						}
					}
					$invoices = $store && $store['subscription_id']
						? array_values(
							array_filter(
								$invoices,
								function ( $invoice ) use ( $store ) {
									return (int) $invoice->subscription_id === (int) $store['subscription_id'];
								}
							)
						)
						: array();
				}
				?>
				<?php if ( ! $invoices ) : ?>
					<p class="esm-dash-muted"><?php esc_html_e( 'No invoices yet. Invoices appear here when a plan payment is due or paid.', 'ecommerce-saas-manager' ); ?></p>
				<?php else : ?>
					<div class="table-responsive">
						<table class="table esm-dash-table align-middle">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Invoice #', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Website', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Amount', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Issue Date', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Due Date', 'ecommerce-saas-manager' ); ?></th>
									<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
									<th class="text-end"><?php esc_html_e( 'Action', 'ecommerce-saas-manager' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $invoices as $invoice ) : ?>
									<?php
									$store  = $invoice->subscription_id ? $this->store_for_subscription( $data, (int) $invoice->subscription_id ) : null;
									$paid   = 'paid' === $invoice->status;
									$amount = $paid ? (float) $invoice->total : (float) $invoice->amount_due;
									if ( $amount <= 0 ) {
										$amount = (float) $invoice->total;
									}
									?>
									<tr>
										<td><strong><?php echo esc_html( $invoice->invoice_number ? $invoice->invoice_number : '#' . (int) $invoice->id ); ?></strong></td>
										<td><?php echo esc_html( $store ? $store['name'] : '—' ); ?></td>
										<td><?php echo esc_html( $this->money( $amount, $invoice->currency ) ); ?></td>
										<td><?php echo esc_html( $this->format_date( $invoice->issued_at ) ); ?></td>
										<td><?php echo esc_html( $this->format_date( $invoice->due_at ) ? $this->format_date( $invoice->due_at ) : '—' ); ?></td>
										<td>
											<?php
											if ( $paid ) {
												echo $this->badge( 'active', __( 'Paid', 'ecommerce-saas-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
											} elseif ( in_array( $invoice->status, array( 'open', 'unpaid', 'overdue', 'past_due' ), true ) ) {
												echo $this->badge( 'expired', __( 'Unpaid', 'ecommerce-saas-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
											} else {
												echo $this->badge( $invoice->status, ucfirst( str_replace( '_', ' ', (string) $invoice->status ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper.
											}
											?>
										</td>
										<td class="text-end">
											<?php if ( $paid && ! empty( $invoice->provider_pdf_url ) ) : ?>
												<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small" href="<?php echo esc_url( $invoice->provider_pdf_url ); ?>" target="_blank" rel="noopener">⬇ <?php esc_html_e( 'PDF', 'ecommerce-saas-manager' ); ?></a>
											<?php elseif ( ! $paid && ! empty( $invoice->provider_hosted_url ) ) : ?>
												<a class="btn btn-primary btn-sm esm-dash-btn-primary esm-dash-btn-small" href="<?php echo esc_url( $invoice->provider_hosted_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Pay Now', 'ecommerce-saas-manager' ); ?></a>
											<?php elseif ( $paid ) : ?>
												<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost esm-dash-btn-small" href="<?php echo esc_url( wp_nonce_url( $this->section_url( 'billing', array( 'invoice' => (int) $invoice->id, 'download' => 1 ) ), 'esm_invoice_download_' . (int) $invoice->id ) ); ?>">⬇ <?php esc_html_e( 'Download', 'ecommerce-saas-manager' ); ?></a>
											<?php elseif ( ! $paid ) : ?>
												<a class="btn btn-primary btn-sm esm-dash-btn-primary esm-dash-btn-small" href="<?php echo esc_url( $this->plans_url( $data, $invoice->subscription_id ? (int) $invoice->subscription_id : null ) ); ?>" title="<?php esc_attr_e( 'Online payment is not connected yet — choose a plan and pay here.', 'ecommerce-saas-manager' ); ?>"><?php esc_html_e( 'Pay Now', 'ecommerce-saas-manager' ); ?></a>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Payment Methods tab: honest saved-method state.
	 *
	 * @param array $data Owner data.
	 */
	private function render_payment_methods( $data ) {
		$has_stripe = false;
		foreach ( $data['subscriptions'] as $sub ) {
			if ( ! empty( $sub['provider'] ) && 'stripe' === $sub['provider'] ) {
				$has_stripe = true;
				break;
			}
		}
		?>
		<h3><?php esc_html_e( 'Payment Methods', 'ecommerce-saas-manager' ); ?></h3>
		<?php if ( $has_stripe ) : ?>
			<p class="esm-dash-muted"><?php esc_html_e( 'Your card is saved securely with Stripe. Card details are never stored on Shopeyai.', 'ecommerce-saas-manager' ); ?></p>
		<?php else : ?>
			<p class="esm-dash-muted"><?php esc_html_e( 'No saved payment method yet. When you pay for a plan by card, it will be saved securely with our payment provider and shown here.', 'ecommerce-saas-manager' ); ?></p>
			<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $this->plans_url( $data ) ); ?>"><?php esc_html_e( 'Choose a plan', 'ecommerce-saas-manager' ); ?></a>
		<?php endif; ?>
		<?php
	}

	/**
	 * Settings sub-panels: slug => [label, icon].
	 *
	 * @return array
	 */
	private function settings_subs() {
		return array(
			'profile'       => array( __( 'Profile', 'ecommerce-saas-manager' ), '◉' ),
			'security'      => array( __( 'Account & Security', 'ecommerce-saas-manager' ), '🔒' ),
			'notifications' => array( __( 'Notifications', 'ecommerce-saas-manager' ), '🔔' ),
		);
	}

	/**
	 * Settings: sub-menu + panel.
	 *
	 * @param array $data Owner data.
	 */
	/**
	 * Help & Support: contact info + form, and the owner's own
	 * requests (same network help-requests table as store admin).
	 *
	 * @param array $data Owner data.
	 */
	private function render_help( $data ) {
		$user     = $data['user'];
		$help     = new HelpRequests();
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'contact'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		if ( ! in_array( $tab, array( 'contact', 'requests' ), true ) ) {
			$tab = 'contact';
		}
		$counts = $help->counts_for_user( (int) $user->ID );
		$this->page_head(
			__( 'Help & Support', 'ecommerce-saas-manager' ),
			__( 'Send us a message and track your support requests.', 'ecommerce-saas-manager' )
		);
		$this->render_notice();
		?>
		<nav class="esm-dash-help-tabs" aria-label="<?php esc_attr_e( 'Help & Support tabs', 'ecommerce-saas-manager' ); ?>">
			<a class="esm-dash-help-tab<?php echo 'contact' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'help', array( 'tab' => 'contact' ) ) ); ?>"><?php esc_html_e( 'Contact Form', 'ecommerce-saas-manager' ); ?></a>
			<a class="esm-dash-help-tab<?php echo 'requests' === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'help', array( 'tab' => 'requests' ) ) ); ?>"><?php esc_html_e( 'My Requests', 'ecommerce-saas-manager' ); ?> (<?php echo esc_html( number_format_i18n( $counts['all'] ) ); ?>)</a>
		</nav>
		<?php
		if ( 'requests' === $tab ) {
			$this->render_help_requests( $help, $user, $counts );
			return;
		}
		$old   = get_transient( 'esm_help_old_dashboard_' . (int) $user->ID );
		$old   = is_array( $old ) ? $old : array();
		$value = function ( $key, $fallback = '' ) use ( $old ) {
			return isset( $old[ $key ] ) ? $old[ $key ] : $fallback;
		};
		?>
		<div class="row g-3 esm-dash-help-grid">
			<div class="col-lg-4">
				<div class="card esm-dash-card esm-dash-help-info">
					<h3><?php esc_html_e( 'Contact Information', 'ecommerce-saas-manager' ); ?></h3>
					<p><?php esc_html_e( 'Need help with your website, plan or billing? Send the form and our support team will reply to your email.', 'ecommerce-saas-manager' ); ?></p>
					<p><strong><?php esc_html_e( 'Company:', 'ecommerce-saas-manager' ); ?></strong><br>eSoftTech Inc</p>
					<p><strong><?php esc_html_e( 'Website:', 'ecommerce-saas-manager' ); ?></strong><br><a href="https://shopeyai.com/" target="_blank" rel="noopener">shopeyai.com</a></p>
					<p><strong><?php esc_html_e( 'Email:', 'ecommerce-saas-manager' ); ?></strong><br><a href="mailto:info@shopeyai.com">info@shopeyai.com</a></p>
					<p><strong><?php esc_html_e( 'Phone:', 'ecommerce-saas-manager' ); ?></strong><br><a href="tel:+16266791860">(626) 679-1860</a></p>
				</div>
			</div>
			<div class="col-lg-8">
				<div class="card esm-dash-card">
					<h3><?php esc_html_e( 'Send Help Request', 'ecommerce-saas-manager' ); ?></h3>
					<form method="post" action="<?php echo esc_url( $this->section_url( 'help', array( 'tab' => 'contact' ) ) ); ?>">
						<?php wp_nonce_field( 'esm_dashboard_help' ); ?>
						<input type="hidden" name="esm_dashboard_action" value="help_support">
						<input type="text" name="help_website" value="" tabindex="-1" autocomplete="off" style="display:none!important" aria-hidden="true">
						<div class="row g-3">
							<div class="col-md-6">
								<label class="form-label" for="esm-dash-help-name"><?php esc_html_e( 'Your Name *', 'ecommerce-saas-manager' ); ?></label>
								<input class="form-control" id="esm-dash-help-name" name="help_name" type="text" required maxlength="120" value="<?php echo esc_attr( $value( 'name', $user->display_name ) ); ?>">
							</div>
							<div class="col-md-6">
								<label class="form-label" for="esm-dash-help-email"><?php esc_html_e( 'Email *', 'ecommerce-saas-manager' ); ?></label>
								<input class="form-control" id="esm-dash-help-email" name="help_email" type="email" required value="<?php echo esc_attr( $value( 'email', $user->user_email ) ); ?>">
							</div>
							<div class="col-md-6">
								<label class="form-label" for="esm-dash-help-phone"><?php esc_html_e( 'Phone', 'ecommerce-saas-manager' ); ?></label>
								<input class="form-control" id="esm-dash-help-phone" name="help_phone" type="tel" maxlength="40" value="<?php echo esc_attr( $value( 'phone', $data['phone'] ) ); ?>">
							</div>
							<div class="col-md-6">
								<label class="form-label" for="esm-dash-help-category"><?php esc_html_e( 'Category', 'ecommerce-saas-manager' ); ?></label>
								<select class="form-select" id="esm-dash-help-category" name="help_category">
									<?php foreach ( HelpRequests::categories() as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value( 'category', 'general' ), $key ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-12">
								<label class="form-label" for="esm-dash-help-store"><?php esc_html_e( 'Website', 'ecommerce-saas-manager' ); ?></label>
								<select class="form-select" id="esm-dash-help-store" name="help_store_id">
									<option value="0"><?php esc_html_e( 'General — no specific website', 'ecommerce-saas-manager' ); ?></option>
									<?php foreach ( $data['stores'] as $store ) : ?>
										<option value="<?php echo esc_attr( $store['id'] ); ?>" <?php selected( (string) $value( 'store_id', '0' ), (string) $store['id'] ); ?>><?php echo esc_html( $store['name'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="col-12">
								<label class="form-label" for="esm-dash-help-subject"><?php esc_html_e( 'Subject *', 'ecommerce-saas-manager' ); ?></label>
								<input class="form-control" id="esm-dash-help-subject" name="help_subject" type="text" required maxlength="190" value="<?php echo esc_attr( $value( 'subject' ) ); ?>" placeholder="<?php esc_attr_e( 'How can we help?', 'ecommerce-saas-manager' ); ?>">
							</div>
							<div class="col-12">
								<label class="form-label" for="esm-dash-help-message"><?php esc_html_e( 'Message *', 'ecommerce-saas-manager' ); ?></label>
								<textarea class="form-control" id="esm-dash-help-message" name="help_message" rows="7" required maxlength="5000" placeholder="<?php esc_attr_e( 'Write your question or problem in detail…', 'ecommerce-saas-manager' ); ?>"><?php echo esc_textarea( $value( 'message' ) ); ?></textarea>
							</div>
						</div>
						<div class="text-end mt-3">
							<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Send Request', 'ecommerce-saas-manager' ); ?></button>
						</div>
					</form>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Help & Support > My Requests: own requests, status tabs,
	 * search and pagination (10 per page).
	 *
	 * @param HelpRequests $help   Help requests service.
	 * @param WP_User      $user   Signed-in owner.
	 * @param array        $counts Counts per status.
	 */
	private function render_help_requests( $help, $user, $counts ) {
		$status = HelpRequests::sanitize_tab( isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$paged  = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination.
		$result = $help->requests_for_user( (int) $user->ID, $status, $search, $paged );
		$labels = array_merge( array( 'all' => __( 'All Requests', 'ecommerce-saas-manager' ) ), HelpRequests::statuses() );
		$badges = array( 'new' => 'failed', 'in-progress' => 'pending', 'resolved' => 'active' );
		$base   = array( 'tab' => 'requests' );
		?>
		<div class="card esm-dash-card">
			<nav class="esm-dash-help-tabs" aria-label="<?php esc_attr_e( 'Request status', 'ecommerce-saas-manager' ); ?>">
				<?php foreach ( $labels as $key => $label ) : ?>
					<a class="esm-dash-help-tab<?php echo $key === $status ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'help', array_merge( $base, array( 'status' => $key ) ) ) ); ?>"><?php echo esc_html( $label ); ?> (<?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?>)</a>
				<?php endforeach; ?>
			</nav>
			<form method="get" class="d-flex flex-wrap gap-2 mb-3">
				<input type="hidden" name="section" value="help">
				<input type="hidden" name="tab" value="requests">
				<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>">
				<input class="form-control" style="max-width:340px;" type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search subject, message, website…', 'ecommerce-saas-manager' ); ?>">
				<button type="submit" class="btn btn-outline-secondary esm-dash-btn-ghost"><?php esc_html_e( 'Search', 'ecommerce-saas-manager' ); ?></button>
				<?php if ( '' !== $search ) : ?>
					<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'help', array_merge( $base, array( 'status' => $status ) ) ) ); ?>"><?php esc_html_e( 'Clear', 'ecommerce-saas-manager' ); ?></a>
				<?php endif; ?>
			</form>
			<?php if ( empty( $result['rows'] ) ) : ?>
				<p class="esm-dash-muted mb-0"><?php esc_html_e( 'No help requests found. Send your first request from the Contact Form tab.', 'ecommerce-saas-manager' ); ?></p>
			<?php else : ?>
				<div class="table-responsive">
					<table class="table esm-dash-table align-middle mb-0">
						<thead><tr>
							<th><?php esc_html_e( 'Request', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Website', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Category', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
							<th><?php esc_html_e( 'Date', 'ecommerce-saas-manager' ); ?></th>
						</tr></thead>
						<tbody>
						<?php foreach ( $result['rows'] as $row ) : ?>
							<?php $row_status = HelpRequests::sanitize_status( $row->status ); ?>
							<tr>
								<td>
									<strong>#<?php echo esc_html( $row->id ); ?> <?php echo esc_html( $row->subject ); ?></strong>
									<details class="mt-1"><summary><?php esc_html_e( 'View message', 'ecommerce-saas-manager' ); ?></summary>
										<div style="white-space:pre-wrap;" class="mt-2"><?php echo esc_html( $row->message ); ?></div>
										<?php if ( ! empty( $row->admin_note ) ) : ?><p class="mt-2 mb-0"><strong><?php esc_html_e( 'Support note:', 'ecommerce-saas-manager' ); ?></strong><br><?php echo esc_html( $row->admin_note ); ?></p><?php endif; ?>
									</details>
								</td>
								<td><?php echo esc_html( $row->store_name ); ?></td>
								<td><?php echo esc_html( isset( HelpRequests::categories()[ $row->category ] ) ? HelpRequests::categories()[ $row->category ] : $row->category ); ?></td>
								<td><span class="badge esm-dash-badge esm-dash-badge-<?php echo esc_attr( $badges[ $row_status ] ); ?>"><?php echo esc_html( HelpRequests::statuses()[ $row_status ] ); ?></span></td>
								<td class="text-nowrap"><?php echo esc_html( $this->format_date( $row->created_at ) ); ?></td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
				<?php
				$from      = ( $result['page'] - 1 ) * 10 + 1;
				$to        = min( $result['total'], $result['page'] * 10 );
				$page_args = array_merge( $base, array( 'status' => $status ) );
				if ( '' !== $search ) {
					$page_args['s'] = $search;
				}
				?>
				<div class="d-flex flex-wrap align-items-center gap-2 mt-3">
					<span class="esm-dash-muted"><?php echo esc_html( sprintf( /* translators: 1: from, 2: to, 3: total. */ __( 'Showing %1$s–%2$s of %3$s requests', 'ecommerce-saas-manager' ), number_format_i18n( $from ), number_format_i18n( $to ), number_format_i18n( $result['total'] ) ) ); ?></span>
					<?php if ( $result['page'] > 1 ) : ?>
						<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost ms-auto" href="<?php echo esc_url( $this->section_url( 'help', array_merge( $page_args, array( 'paged' => $result['page'] - 1 ) ) ) ); ?>">&lsaquo; <?php esc_html_e( 'Previous', 'ecommerce-saas-manager' ); ?></a>
					<?php endif; ?>
					<?php if ( $result['page'] < $result['pages'] ) : ?>
						<a class="btn btn-outline-secondary btn-sm esm-dash-btn-ghost<?php echo $result['page'] > 1 ? '' : ' ms-auto'; ?>" href="<?php echo esc_url( $this->section_url( 'help', array_merge( $page_args, array( 'paged' => $result['page'] + 1 ) ) ) ); ?>"><?php esc_html_e( 'Next', 'ecommerce-saas-manager' ); ?> &rsaquo;</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_settings( $data ) {
		$sub = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : 'profile'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		if ( ! isset( $this->settings_subs()[ $sub ] ) ) {
			$sub = 'profile';
		}
		$this->page_head(
			__( 'Settings', 'ecommerce-saas-manager' ),
			__( 'Manage your profile, account, and preferences.', 'ecommerce-saas-manager' )
		);
		$this->render_notice();
		?>
		<div class="esm-dash-settings">
			<nav class="esm-dash-settings-menu" aria-label="<?php esc_attr_e( 'Settings menu', 'ecommerce-saas-manager' ); ?>">
				<?php foreach ( $this->settings_subs() as $slug => $item ) : ?>
					<a class="esm-dash-settings-link<?php echo $slug === $sub ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( 'settings', array( 'sub' => $slug ) ) ); ?>">
						<span aria-hidden="true"><?php echo esc_html( $item[1] ); ?></span>
						<?php echo esc_html( $item[0] ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
			<div class="card esm-dash-card esm-dash-settings-panel">
				<?php
				switch ( $sub ) {
					case 'security':
						$this->render_settings_security( $data );
						break;
					case 'notifications':
						$this->render_settings_notifications( $data );
						break;
					default:
						$this->render_settings_profile( $data );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Notice from ?esm_notice= (display-only code).
	 */
	private function render_notice() {
		$notice  = isset( $_GET['esm_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		$notices = array(
			'profile_updated'       => array( 'success', __( 'Your profile has been updated.', 'ecommerce-saas-manager' ) ),
			'password_updated'      => array( 'success', __( 'Your password has been changed.', 'ecommerce-saas-manager' ) ),
			'notifications_updated' => array( 'success', __( 'Notification preferences saved.', 'ecommerce-saas-manager' ) ),
			'name_required'         => array( 'danger', __( 'Please enter your name.', 'ecommerce-saas-manager' ) ),
			'current_password'      => array( 'danger', __( 'Your current password is incorrect.', 'ecommerce-saas-manager' ) ),
			'password_mismatch'     => array( 'danger', __( 'The new passwords do not match.', 'ecommerce-saas-manager' ) ),
			'password_weak'         => array( 'danger', __( 'Password must be at least 8 characters, with a letter and a number.', 'ecommerce-saas-manager' ) ),
			'help_sent'             => array( 'success', __( 'Thank you! Your help request was sent. We will reply to your email soon.', 'ecommerce-saas-manager' ) ),
			'help_error'            => array( 'danger', __( 'Your request could not be sent. Please check the form and try again.', 'ecommerce-saas-manager' ) ),
		);
		if ( isset( $notices[ $notice ] ) ) {
			?>
			<div class="alert alert-<?php echo esc_attr( $notices[ $notice ][0] ); ?>" role="alert"><?php echo esc_html( $notices[ $notice ][1] ); ?></div>
			<?php
		}
	}

	/**
	 * Profile settings panel (real save: name + phone).
	 *
	 * @param array $data Owner data.
	 */
	private function render_settings_profile( $data ) {
		$user = $data['user'];
		?>
		<h3><?php esc_html_e( 'Profile Settings', 'ecommerce-saas-manager' ); ?></h3>
		<p class="esm-dash-muted"><?php esc_html_e( 'Update your personal information.', 'ecommerce-saas-manager' ); ?></p>
		<p><span class="esm-dash-avatar-wrap"><span class="esm-dash-avatar esm-dash-avatar-lg" aria-hidden="true"><?php echo esc_html( $this->initials( $user->display_name ) ); ?></span><span class="esm-dash-avatar-badge" aria-hidden="true">📷</span></span></p>
		<form method="post" action="<?php echo esc_url( $this->section_url( 'settings', array( 'sub' => 'profile' ) ) ); ?>">
			<?php wp_nonce_field( 'esm_dashboard_profile' ); ?>
			<input type="hidden" name="esm_dashboard_action" value="profile">
			<div class="mb-3">
				<label class="form-label" for="esm-profile-name"><?php esc_html_e( 'Full Name', 'ecommerce-saas-manager' ); ?></label>
				<input class="form-control" type="text" id="esm-profile-name" name="display_name" value="<?php echo esc_attr( $user->display_name ); ?>" autocomplete="name" required>
			</div>
			<div class="mb-3">
				<label class="form-label" for="esm-profile-email"><?php esc_html_e( 'Email Address', 'ecommerce-saas-manager' ); ?></label>
				<input class="form-control" type="email" id="esm-profile-email" value="<?php echo esc_attr( $user->user_email ); ?>" readonly>
				<div class="form-text"><?php esc_html_e( 'This is your login email. Contact support to change it.', 'ecommerce-saas-manager' ); ?></div>
			</div>
			<div class="mb-3">
				<label class="form-label" for="esm-profile-phone"><?php esc_html_e( 'Phone Number', 'ecommerce-saas-manager' ); ?></label>
				<input class="form-control" type="tel" id="esm-profile-phone" name="phone" value="<?php echo esc_attr( $data['phone'] ); ?>" autocomplete="tel" placeholder="+1 (___) ___-____">
			</div>
			<div class="text-end">
				<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Save Changes', 'ecommerce-saas-manager' ); ?></button>
			</div>
		</form>
		<?php
	}

	/**
	 * Account & Security panel (real password change).
	 *
	 * @param array $data Owner data.
	 */
	private function render_settings_security( $data ) {
		?>
		<h3><?php esc_html_e( 'Account & Security', 'ecommerce-saas-manager' ); ?></h3>
		<p class="esm-dash-muted"><?php esc_html_e( 'Change your account password.', 'ecommerce-saas-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( $this->section_url( 'settings', array( 'sub' => 'security' ) ) ); ?>">
			<?php wp_nonce_field( 'esm_dashboard_profile' ); ?>
			<input type="hidden" name="esm_dashboard_action" value="password">
			<div class="mb-3">
				<label class="form-label" for="esm-current-password"><?php esc_html_e( 'Current password', 'ecommerce-saas-manager' ); ?></label>
				<input class="form-control" type="password" id="esm-current-password" name="current_password" autocomplete="current-password" required>
			</div>
			<div class="mb-3">
				<label class="form-label" for="esm-new-password"><?php esc_html_e( 'New password', 'ecommerce-saas-manager' ); ?></label>
				<input class="form-control" type="password" id="esm-new-password" name="new_password" autocomplete="new-password" required>
				<div class="form-text"><?php esc_html_e( 'At least 8 characters, with a letter and a number.', 'ecommerce-saas-manager' ); ?></div>
			</div>
			<div class="mb-3">
				<label class="form-label" for="esm-confirm-password"><?php esc_html_e( 'Confirm new password', 'ecommerce-saas-manager' ); ?></label>
				<input class="form-control" type="password" id="esm-confirm-password" name="confirm_password" autocomplete="new-password" required>
			</div>
			<div class="text-end">
				<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Change password', 'ecommerce-saas-manager' ); ?></button>
			</div>
		</form>
		<?php
	}

	/**
	 * Notification preference definitions: key => label.
	 *
	 * @return array
	 */
	private function notification_prefs() {
		return array(
			'billing'   => __( 'Billing emails (invoices, renewals, payment problems)', 'ecommerce-saas-manager' ),
			'orders'    => __( 'New order alerts for my stores', 'ecommerce-saas-manager' ),
			'marketing' => __( 'Product news and tips', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Notifications panel (toggles saved in user meta).
	 *
	 * @param array $data Owner data.
	 */
	private function render_settings_notifications( $data ) {
		$saved = get_user_meta( (int) $data['user']->ID, 'ecommerce_saas_manager_notifications', true );
		$saved = is_array( $saved ) ? $saved : array();
		?>
		<h3><?php esc_html_e( 'Notifications', 'ecommerce-saas-manager' ); ?></h3>
		<p class="esm-dash-muted"><?php esc_html_e( 'Choose which emails you receive. Preferences are saved now; email delivery starts when platform email (SMTP) is configured.', 'ecommerce-saas-manager' ); ?></p>
		<form method="post" action="<?php echo esc_url( $this->section_url( 'settings', array( 'sub' => 'notifications' ) ) ); ?>">
			<?php wp_nonce_field( 'esm_dashboard_profile' ); ?>
			<input type="hidden" name="esm_dashboard_action" value="notifications">
			<?php foreach ( $this->notification_prefs() as $key => $label ) : ?>
				<?php $checked = ! isset( $saved[ $key ] ) || ! empty( $saved[ $key ] ); ?>
				<div class="form-check form-switch esm-dash-switch">
					<input class="form-check-input" type="checkbox" id="esm-notify-<?php echo esc_attr( $key ); ?>" name="notify[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( $checked ); ?>>
					<label class="form-check-label" for="esm-notify-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
				</div>
			<?php endforeach; ?>
			<div class="text-end">
				<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Save Changes', 'ecommerce-saas-manager' ); ?></button>
			</div>
		</form>
		<?php
	}


	/**
	 * Handle settings POSTs (nonce + current-user only), PRG back.
	 */
	private function maybe_handle_post() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' )
			|| empty( $_POST['esm_dashboard_action'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['esm_dashboard_action'] ) );

		if ( 'start_trial' === $action ) {
			$subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( $_POST['subscription_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
			check_admin_referer( 'esm_start_trial_' . $subscription_id );
			// Owner-only: the service re-checks ownership, pending
			// status, no-card trial offer and the max-3 trial cap.
			$result = $subscription_id
				? $this->subscriptions->start_trial_from_pending( $subscription_id, get_current_user_id() )
				: new \WP_Error( 'esm_subscription_not_found' );
			wp_safe_redirect(
				$this->section_url(
					'subscriptions',
					array( 'checkout' => is_wp_error( $result ) ? 'trial_unavailable' : 'trial_started' )
				)
			);
			exit;
		}
		if ( 'renew_plan' === $action ) {
			check_admin_referer( 'esm_renew_plan' );
			$subscription_id = isset( $_POST['subscription_id'] ) ? absint( wp_unslash( $_POST['subscription_id'] ) ) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes.
			$plan_id         = isset( $_POST['plan_id'] ) ? absint( wp_unslash( $_POST['plan_id'] ) ) : 0; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes.
			$cycle           = isset( $_POST['billing_cycle'] ) ? sanitize_key( wp_unslash( $_POST['billing_cycle'] ) ) : 'monthly';
			$fallback        = $this->section_url( 'plans', array( 'subscription_id' => $subscription_id, 'checkout' => 'renew_failed' ) );
			$subscription    = $subscription_id ? $this->subscriptions_repository->get( $subscription_id ) : null;
			if ( ! in_array( $cycle, array( 'monthly', 'yearly' ), true )
				|| ! $subscription || (int) $subscription->owner_id !== get_current_user_id() ) {
				wp_safe_redirect( $fallback );
				exit;
			}
			$priced = $this->subscriptions->price_selection( $plan_id, $cycle );
			if ( is_wp_error( $priced ) || 'active' !== $priced['plan']->status || empty( $priced['plan']->is_public ) ) {
				wp_safe_redirect( $fallback );
				exit;
			}
			$taxable    = max( 0.0, $priced['subtotal'] );
			$tax        = $priced['tax_inclusive'] ? round( $taxable - ( $taxable / ( 1 + $priced['tax_rate'] / 100 ) ), 2 ) : round( $taxable * $priced['tax_rate'] / 100, 2 );
			$amount     = $priced['tax_inclusive'] ? $taxable : round( $taxable + $tax, 2 );
			// Plan switch with credit: downgrade saves remaining
			// money as credit, upgrade pays only the extra, credit
			// is used first on renewal, trial switch is free.
			$quote = SubscriptionService::switch_quote( $subscription, $plan_id, $cycle, $amount );
			if ( $quote['immediate'] ) {
				$result = $this->subscriptions->apply_switch( $subscription_id, $plan_id, $cycle, $priced, $amount, $tax, $quote );
				if ( is_wp_error( $result ) ) {
					wp_safe_redirect( $fallback );
					exit;
				}
				wp_safe_redirect( $this->section_url( 'plans', array(
					'subscription_id' => $subscription_id,
					'checkout'        => 'renewal' === $quote['kind'] ? 'credit_renewed' : 'switched',
					'esm_credit'      => $quote['new_credit_balance'],
				) ) );
				exit;
			}
			if ( ! $this->stripe_service || ! $this->stripe_settings || ! $this->stripe_settings->is_configured() ) {
				wp_safe_redirect( $this->section_url( 'plans', array( 'subscription_id' => $subscription_id, 'checkout' => 'renew_unavailable' ) ) );
				exit;
			}
			$metadata   = json_decode( (string) $subscription->metadata_json, true );
			$metadata   = is_array( $metadata ) ? $metadata : array();
			// Pay by Stripe always sends the owner to a Stripe
			// Checkout link for the exact due amount (full plan,
			// upgrade extra, or renewal remainder after credit) as
			// a one-time payment — no automatic charge later, and
			// no stale recurring Stripe price can block the link.
			$extra_only = 'upgrade' === $quote['kind'] || $quote['credit_used'] > 0.005;
			if ( empty( $quote['period_end'] ) && in_array( $quote['kind'], array( 'renewal', 'switch' ), true ) ) {
				$period_end_ts = ! empty( $subscription->current_period_end ) ? strtotime( (string) $subscription->current_period_end ) : 0;
				$quote['period_start'] = ( 'renewal' === $quote['kind'] && $period_end_ts > time() && ! empty( $subscription->last_payment_at ) ) ? $period_end_ts : time();
				$quote['period_end']   = SubscriptionService::period_end_timestamp( $cycle, $quote['period_start'] );
			}
			$invoice_id = 0;
			if ( $this->invoices ) {
				$created_invoice = $this->invoices->create_for_subscription(
					$subscription,
					array(
						array(
							'item_type'    => 'proration',
							'reference_id' => $plan_id,
							'description'  => sprintf(
								/* translators: %s: plan name. */
								$extra_only ? __( '%s plan switch — extra amount due', 'ecommerce-saas-manager' ) : __( '%s plan switch / renewal', 'ecommerce-saas-manager' ),
								$priced['plan']->name
							),
							'amount'       => $quote['due_now'],
						),
					),
					array(
						'status'   => 'unpaid',
						'provider' => 'stripe',
						'notes'    => $quote['credit_used'] > 0.005
							? sprintf(
								/* translators: 1: credit amount, 2: currency. */
								__( 'Account credit of %1$s %2$s applied; only the rest is due.', 'ecommerce-saas-manager' ),
								number_format_i18n( $quote['credit_used'], 2 ),
								$priced['currency']
							)
							: ( $extra_only ? __( 'Extra amount for upgrading plan for the remaining time.', 'ecommerce-saas-manager' ) : __( 'Plan switch / renewal paid by Stripe.', 'ecommerce-saas-manager' ) ),
						'metadata' => array( 'switch_quote' => $quote ),
					)
				);
				$invoice_id = is_wp_error( $created_invoice ) ? 0 : (int) $created_invoice;
			}
			// Pending renewal: current plan/record stays untouched
			// until Stripe confirms payment (then plan,
			// subscription, invoice + payment records update).
			$metadata['pending_renewal'] = array(
				'plan_id'        => $plan_id,
				'billing_cycle'  => $cycle,
				'amount'         => $amount,
				'subtotal'       => $priced['subtotal'],
				'tax_amount'     => $tax,
				'currency'       => $priced['currency'],
				'trial_days'     => 0,
				'due_amount'     => $quote['due_now'],
				'credit_balance' => $quote['new_credit_balance'],
				'period_start'   => $quote['period_start'],
				'period_end'     => $quote['period_end'],
				'invoice_id'     => $invoice_id,
				'switch_kind'    => $quote['kind'],
				'requested_at'   => current_time( 'mysql' ),
			);
			$this->subscriptions_repository->update( $subscription_id, array( 'metadata_json' => wp_json_encode( $metadata ) ) );
			$checkout = $this->stripe_service->create_one_time_checkout(
				$this->subscriptions_repository->get( $subscription_id ),
				$quote['due_now'],
				$priced['currency'],
				sprintf(
					/* translators: %s: plan name. */
					$extra_only ? __( '%s plan — extra amount', 'ecommerce-saas-manager' ) : __( '%s plan switch', 'ecommerce-saas-manager' ),
					$priced['plan']->name
				),
				array(
					'plan_id'       => $plan_id,
					'billing_cycle' => $cycle,
					'success_url'   => home_url( '/dashboard/?section=plans&subscription_id=' . $subscription_id . '&checkout=switched&esm_credit=' . $quote['new_credit_balance'] ),
					'cancel_url'    => home_url( '/dashboard/?section=plans&subscription_id=' . $subscription_id . '&checkout=cancelled' ),
				)
			);
			if ( is_wp_error( $checkout ) || empty( $checkout['checkout_url'] ) ) {
				if ( $invoice_id && $this->invoices ) {
					$this->invoices->repository()->update( $invoice_id, array( 'status' => 'void', 'amount_due' => 0 ) );
				}
				wp_safe_redirect( $fallback );
				exit;
			}
			wp_redirect( $checkout['checkout_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Stripe Checkout URL from API.
			exit;
		}
		if ( in_array( $action, array( 'custom_domain_check', 'custom_domain_add', 'custom_domain_verify', 'custom_domain_remove' ), true ) ) {
			$store_id = isset( $_POST['store_id'] ) ? absint( wp_unslash( $_POST['store_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
			check_admin_referer( 'esm_custom_domain_' . $store_id );
			$redirect = function ( $notice ) use ( $store_id ) {
				wp_safe_redirect( $this->section_url( 'custom-domain', array( 'store_id' => $store_id, 'esm_notice' => $notice ) ) );
				exit;
			};
			$repository = $this->provisioning->repository();
			$store      = $store_id ? $repository->get_store( $store_id ) : null;
			if ( ! $store || (int) $store->owner_id !== get_current_user_id() ) {
				$redirect( 'domain_not_found' );
			}
			$service    = new CustomDomainService( $repository );
			$store_host = ! empty( $store->blog_id ) ? preg_replace( '#^https?://#', '', rtrim( (string) get_blog_option( (int) $store->blog_id, 'siteurl' ), '/' ) ) : '';
			if ( 'custom_domain_remove' === $action ) {
				$old_state = CustomDomainService::state_from_store( $store );
				$service->save_state( $store, array() );
				if ( ! empty( $old_state['domain'] ) && in_array( $old_state['status'] ?? '', array( 'active', 'dns_verified', 'awaiting_server', 'server_failed' ), true ) ) {
					// Worker deletes the CyberPanel alias too.
					$fresh = $repository->get_store( $store_id );
					if ( $fresh ) {
						$service->queue_removal( $fresh, $old_state['domain'] );
					}
				}
				delete_user_meta( get_current_user_id(), 'esm_custom_domain_check_' . $store_id );
				$redirect( 'domain_removed' );
			}
			if ( 'custom_domain_verify' === $action ) {
				$state = CustomDomainService::state_from_store( $store );
				if ( empty( $state['domain'] ) ) {
					$redirect( 'domain_invalid' );
				}
				$dns              = $service->verify_dns( $state['domain'], $store_host );
				$state['dns']     = $dns;
				$was_active       = isset( $state['status'] ) && 'active' === $state['status'];
				$state['status']  = $was_active ? 'active' : ( ! empty( $dns['verified'] ) ? 'dns_verified' : 'pending_dns' );
				if ( ! empty( $dns['verified'] ) && ! $was_active ) {
					$state['dns_verified_at']  = gmdate( 'Y-m-d H:i:s' );
					$state['server_queue']     = 'queued'; // VPS worker: CyberPanel alias + SSL + auto Publish Live.
					$state['attempts']         = 0;
					$state['next_retry_at']    = '';
					$state['worker_claim_until'] = '';
					$state['last_error']       = '';
				}
				$service->save_state( $store, $state );
				$redirect( ! empty( $dns['verified'] ) ? 'dns_verified' : 'dns_pending' );
			}
			$raw    = isset( $_POST['custom_domain'] ) ? sanitize_text_field( wp_unslash( $_POST['custom_domain'] ) ) : '';
			$domain = CustomDomainService::normalize_domain( $raw );
			if ( '' === $domain ) {
				$redirect( 'domain_invalid' );
			}
			$lookup = $service->lookup_domain( $domain );
			$dns    = $service->verify_dns( $domain, $store_host );
			if ( 'custom_domain_check' === $action ) {
				update_user_meta(
					get_current_user_id(),
					'esm_custom_domain_check_' . $store_id,
					array(
						'domain' => $domain,
						'lookup' => $lookup,
						'dns'    => $dns,
					)
				);
				$redirect( 'domain_checked' );
			}
			// Add: save pending only. Subdomain stays primary;
			// custom_domain column untouched until server ready.
			if ( $service->domain_taken( $domain, $store_id ) ) {
				$redirect( 'domain_taken' );
			}
			$existing = CustomDomainService::state_from_store( $store );
			$state    = array(
				'domain'       => $domain,
				'status'       => ! empty( $dns['verified'] ) ? 'dns_verified' : 'pending_dns',
				'lookup'       => $lookup,
				'dns'          => $dns,
				'added_at'     => ! empty( $existing['added_at'] ) && isset( $existing['domain'] ) && $existing['domain'] === $domain ? $existing['added_at'] : gmdate( 'Y-m-d H:i:s' ),
				'server_queue' => ! empty( $dns['verified'] ) ? 'queued' : 'waiting_dns',
			);
			if ( ! empty( $dns['verified'] ) ) {
				$state['dns_verified_at'] = gmdate( 'Y-m-d H:i:s' );
			}
			if ( isset( $existing['status'] ) && 'active' === $existing['status'] && isset( $existing['domain'] ) && $existing['domain'] === $domain ) {
				$state['status']       = 'active';
				$state['server_ready'] = true;
			}
			$service->save_state( $store, $state );
			if ( ! empty( $existing['domain'] ) && $existing['domain'] !== $domain
				&& in_array( $existing['status'] ?? '', array( 'active', 'dns_verified', 'awaiting_server', 'server_failed' ), true ) ) {
				$fresh = $repository->get_store( $store_id );
				if ( $fresh ) {
					$service->queue_removal( $fresh, $existing['domain'] );
				}
			}
			delete_user_meta( get_current_user_id(), 'esm_custom_domain_check_' . $store_id );
			$redirect( ! empty( $dns['verified'] ) ? 'dns_verified' : 'domain_saved' );
		}
		if ( 'publish_website' === $action ) {
			$store_id = isset( $_POST['store_id'] ) ? absint( wp_unslash( $_POST['store_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
			check_admin_referer( 'esm_publish_website_' . $store_id );
			// Click Live = public. Ownership + entitled plan are
			// enforced inside publish_live_store().
			$result = $store_id ? $this->provisioning->publish_live_store( $store_id ) : null;
			if ( is_wp_error( $result ) && 'esm_custom_domain_required' === $result->get_error_code() ) {
				// Custom domain mandatory: ask for it on the
				// custom-domain page, no subdomain publish.
				wp_safe_redirect( $this->section_url( 'custom-domain', array( 'store_id' => $store_id, 'from' => 'publish' ) ) );
				exit;
			}
			wp_safe_redirect(
				$this->section_url(
					'websites',
					array( 'esm_notice' => ( $result && ! is_wp_error( $result ) ) ? 'website_live' : 'website_publish_failed' )
				)
			);
			exit;
		}
		if ( 'unpublish_website' === $action ) {
			$store_id = isset( $_POST['store_id'] ) ? absint( wp_unslash( $_POST['store_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
			check_admin_referer( 'esm_unpublish_website_' . $store_id );
			$result = $store_id ? $this->provisioning->unpublish_store( $store_id ) : null;
			wp_safe_redirect(
				$this->section_url(
					'websites',
					array( 'esm_notice' => ( $result && ! is_wp_error( $result ) ) ? 'website_moved_draft' : 'website_unpublish_failed' )
				)
			);
			exit;
		}
		if ( 'delete_website' === $action ) {
			$store_id = isset( $_POST['store_id'] ) ? absint( wp_unslash( $_POST['store_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
			check_admin_referer( 'esm_delete_website_' . $store_id );
			// Delete = unpublish only: site is kept as Draft
			// (preview status, coming-soon + noindex), never
			// permanently deleted. Ownership is enforced inside
			// soft_delete_store() via get_store_for_current_user().
			$result = $store_id ? $this->provisioning->soft_delete_store( $store_id ) : null;
			wp_safe_redirect(
				$this->section_url(
					'websites',
					array( 'esm_notice' => ( $result && ! is_wp_error( $result ) ) ? 'website_draft' : 'website_delete_failed' )
				)
			);
			exit;
		}
		if ( 'restore_website' === $action ) {
			$store_id = isset( $_POST['store_id'] ) ? absint( wp_unslash( $_POST['store_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked next.
			check_admin_referer( 'esm_restore_website_' . $store_id );
			$result = $store_id ? $this->provisioning->restore_store( $store_id ) : null;
			wp_safe_redirect(
				$this->section_url(
					'websites',
					array( 'esm_notice' => ( $result && ! is_wp_error( $result ) ) ? 'website_restored' : 'website_restore_failed' )
				)
			);
			exit;
		}
		if ( 'help_support' === $action ) {
			check_admin_referer( 'esm_dashboard_help' );
			$user     = wp_get_current_user();
			$old_key  = 'esm_help_old_dashboard_' . (int) $user->ID;
			$store_id = isset( $_POST['help_store_id'] ) ? absint( wp_unslash( $_POST['help_store_id'] ) ) : 0;
			$store    = null;
			if ( $store_id > 0 ) {
				$store = $this->provisioning->repository()->get_store( $store_id );
				if ( ! $store || (int) $store->owner_id !== (int) $user->ID ) {
					$store = null;
					$store_id = 0;
				}
			}
			$data = array(
				'name'     => isset( $_POST['help_name'] ) ? sanitize_text_field( wp_unslash( $_POST['help_name'] ) ) : '',
				'email'    => isset( $_POST['help_email'] ) ? sanitize_email( wp_unslash( $_POST['help_email'] ) ) : '',
				'phone'    => isset( $_POST['help_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['help_phone'] ) ) : '',
				'category' => isset( $_POST['help_category'] ) ? sanitize_key( wp_unslash( $_POST['help_category'] ) ) : 'general',
				'subject'  => isset( $_POST['help_subject'] ) ? sanitize_text_field( wp_unslash( $_POST['help_subject'] ) ) : '',
				'message'  => isset( $_POST['help_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['help_message'] ) ) : '',
			);
			$result = ! empty( $_POST['help_website'] ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- honeypot presence only.
				? new \WP_Error( 'esm_help_spam' )
				: ( new HelpRequests() )->submit_owner_request( $user, $data, $store );
			if ( is_wp_error( $result ) ) {
				set_transient( $old_key, array_merge( $data, array( 'store_id' => $store_id ) ), 5 * MINUTE_IN_SECONDS );
				wp_safe_redirect( $this->section_url( 'help', array( 'tab' => 'contact', 'esm_notice' => 'help_error' ) ) );
				exit;
			}
			delete_transient( $old_key );
			wp_safe_redirect( $this->section_url( 'help', array( 'tab' => 'requests', 'esm_notice' => 'help_sent' ) ) );
			exit;
		}
		if ( ! in_array( $action, array( 'profile', 'password', 'notifications' ), true ) ) {
			return;
		}
		check_admin_referer( 'esm_dashboard_profile' );

		$user   = wp_get_current_user();
		$notice = '';
		$sub    = 'profile';

		if ( 'profile' === $action ) {
			$name  = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
			$phone = isset( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
			if ( '' === $name ) {
				$notice = 'name_required';
			} else {
				wp_update_user(
					array(
						'ID'           => (int) $user->ID,
						'display_name' => $name,
					)
				);
				update_user_meta( (int) $user->ID, 'ecommerce_saas_manager_phone', $phone );
				$notice = 'profile_updated';
			}
		} elseif ( 'notifications' === $action ) {
			$sub    = 'notifications';
			$posted = isset( $_POST['notify'] ) && is_array( $_POST['notify'] ) ? wp_unslash( $_POST['notify'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- keys allowlisted below.
			$prefs  = array();
			foreach ( array_keys( $this->notification_prefs() ) as $key ) {
				$prefs[ $key ] = ! empty( $posted[ $key ] );
			}
			update_user_meta( (int) $user->ID, 'ecommerce_saas_manager_notifications', $prefs );
			$notice = 'notifications_updated';
		} else {
			$sub     = 'security';
			$current = isset( $_POST['current_password'] ) ? (string) wp_unslash( $_POST['current_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password, compared as-is.
			$new     = isset( $_POST['new_password'] ) ? (string) wp_unslash( $_POST['new_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password, validated by strength rule.
			$confirm = isset( $_POST['confirm_password'] ) ? (string) wp_unslash( $_POST['confirm_password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- password comparison only.
			if ( ! wp_check_password( $current, $user->user_pass, (int) $user->ID ) ) {
				$notice = 'current_password';
			} elseif ( $new !== $confirm ) {
				$notice = 'password_mismatch';
			} elseif ( '' !== OwnerAuthService::password_error( $new ) ) {
				$notice = 'password_weak';
			} else {
				wp_set_password( $new, (int) $user->ID );
				wp_set_current_user( (int) $user->ID );
				wp_set_auth_cookie( (int) $user->ID, false, is_ssl() );
				$notice = 'password_updated';
			}
		}

		wp_safe_redirect(
			$this->section_url(
				'settings',
				array(
					'sub'        => $sub,
					'esm_notice' => $notice,
				)
			)
		);
		exit;
	}

	/**
	 * "X of Y" websites usage label.
	 *
	 * @param array $data Owner data.
	 * @return string
	 */
	private function websites_usage_label( $data ) {
		return sprintf(
			/* translators: %s: websites used. */
			__( '%s website(s) — add more anytime', 'ecommerce-saas-manager' ),
			number_format_i18n( $data['stores_total'] )
		);
	}

	/**
	 * Human label for a store status.
	 *
	 * @param string $status Store status slug.
	 * @return string
	 */
	private function store_status_label( $status ) {
		$labels = array(
			'published'    => __( 'Live', 'ecommerce-saas-manager' ),
			'active'       => __( 'Live', 'ecommerce-saas-manager' ),
			'preview'      => __( 'Draft', 'ecommerce-saas-manager' ),
			'draft'        => __( 'Draft', 'ecommerce-saas-manager' ),
			'provisioning' => __( 'Building…', 'ecommerce-saas-manager' ),
			'suspended'    => __( 'Suspended', 'ecommerce-saas-manager' ),
			'archived'     => __( 'Archived', 'ecommerce-saas-manager' ),
			'failed'       => __( 'Setup failed', 'ecommerce-saas-manager' ),
		);
		$status = sanitize_key( (string) $status );
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', $status ) );
	}

	/**
	 * Human label for a subscription status.
	 *
	 * @param string $status Subscription status slug.
	 * @return string
	 */
	private function subscription_status_label( $status ) {
		$labels = array(
			'trialing'  => __( 'Active', 'ecommerce-saas-manager' ),
			'active'    => __( 'Active', 'ecommerce-saas-manager' ),
			'pending'   => __( 'Pending payment', 'ecommerce-saas-manager' ),
			'past_due'  => __( 'Past due', 'ecommerce-saas-manager' ),
			'suspended' => __( 'Suspended', 'ecommerce-saas-manager' ),
			'cancelled' => __( 'Cancelled', 'ecommerce-saas-manager' ),
			'expired'   => __( 'Expired', 'ecommerce-saas-manager' ),
		);
		$status = sanitize_key( (string) $status );
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', $status ) );
	}

	/**
	 * Format a stored UTC datetime for display, or '' when empty.
	 *
	 * @param string|null $datetime MySQL datetime (UTC) or null.
	 * @return string
	 */
	private function format_date( $datetime ) {
		if ( empty( $datetime ) ) {
			return '';
		}
		$timestamp = strtotime( (string) $datetime . ' UTC' );
		if ( false === $timestamp ) {
			return '';
		}
		return date_i18n( 'M j, Y', $timestamp );
	}
}
