<?php
/**
 * Owner dashboard: standalone app layout (v1.13.0).
 *
 * The dashboard is a complete separate layout, only for logged-in
 * owners — not a public page inside the marketing theme. On the
 * dashboard page (slug "dashboard" by default, filterable via
 * esm_owner_dashboard_slug; the page should contain the
 * [saas_owner_dashboard] shortcode) template_redirect renders a
 * standalone shell: own top bar (logo/site name, owner, log out),
 * left sidebar menu (Dashboard, My Websites, My Profile, Domains,
 * Subscription, Usage, Settings, Log out) and a right content area
 * switched by the ?section= query parameter (server-rendered,
 * bookmarkable). No marketing theme header/footer/CTA is shown.
 *
 * Logged-out visitors see only a clean login prompt card (no
 * sidebar, no data) linking to /get-started/#login.
 *
 * The [saas_owner_dashboard] shortcode still works if placed on
 * another page: it renders the same shell inline as a fallback
 * (the takeover only fires on the dashboard page itself).
 *
 * Owner scoping is strict and server-side: every query is keyed to
 * get_current_user_id() — stores via owner_id, the subscription via
 * get_current_for_owner(). Nothing identifying is read from
 * request input. Profile updates (display name, password) require
 * a nonce; password change also requires the current password and
 * the same strength rule as registration. Log out reuses the
 * existing POST /saas/v1/owner/logout endpoint (wp_rest nonce) via
 * assets/js/owner-dashboard.js, with a wp_logout_url() no-JS
 * fallback. UI is Bootstrap 5.3.3 from the jsDelivr CDN (dashboard
 * only) plus a custom stylesheet for the navy/blue brand colours.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

use EcommerceSaasManager\Modules\OwnerAuth\OwnerAuthService;
use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner dashboard (standalone layout + shortcode fallback).
 */
class OwnerDashboardShortcode {

	/**
	 * Provisioning service (store formatting + repository).
	 *
	 * @var WebsiteProvisioningService
	 */
	private $provisioning;

	/**
	 * Subscription repository.
	 *
	 * @var SubscriptionRepository
	 */
	private $subscriptions_repository;

	/**
	 * Subscription service (REST formatting).
	 *
	 * @var SubscriptionService
	 */
	private $subscriptions;

	/**
	 * Plan repository (plan rows + limits).
	 *
	 * @var PlanRepository
	 */
	private $plans;

	/**
	 * Constructor.
	 *
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 * @param SubscriptionRepository     $subscriptions_repository Subscription repository.
	 * @param SubscriptionService        $subscriptions Subscription service.
	 * @param PlanRepository             $plans Plan repository.
	 */
	public function __construct(
		WebsiteProvisioningService $provisioning,
		SubscriptionRepository $subscriptions_repository,
		SubscriptionService $subscriptions,
		PlanRepository $plans
	) {
		$this->provisioning             = $provisioning;
		$this->subscriptions_repository = $subscriptions_repository;
		$this->subscriptions            = $subscriptions;
		$this->plans                    = $plans;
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
		// Bootstrap 5.3.3 (pinned) from CDN — dashboard only.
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
	 * Enqueue dashboard assets + JS config (logged-in only for JS).
	 */
	private function enqueue_assets() {
		wp_enqueue_style( 'esm-bootstrap' );
		wp_enqueue_style( 'esm-owner-dashboard' );
		if ( is_user_logged_in() ) {
			wp_enqueue_script( 'esm-owner-dashboard' );
			wp_add_inline_script(
				'esm-owner-dashboard',
				'window.esmOwnerDashboardConfig = ' . wp_json_encode(
					array(
						'logoutUrl' => esc_url_raw( rest_url( 'saas/v1/owner/logout' ) ),
						'nonce'     => wp_create_nonce( 'wp_rest' ),
						'homeUrl'   => home_url( '/' ),
					)
				) . ';',
				'before'
			);
		}
	}

	/**
	 * Whether the current request is the dashboard page: a page
	 * whose slug matches the (filterable) dashboard slug. Slug-only
	 * detection keeps the shortcode rendering inline (not taking
	 * over) when placed on any other page.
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
	 * Standalone takeover on the dashboard page; also handles the
	 * profile form POST (from the takeover or the inline fallback)
	 * before any output.
	 */
	public function maybe_takeover() {
		$this->maybe_handle_profile_post();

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
	 * Current dashboard section from ?section= (allowlisted).
	 *
	 * @return string
	 */
	private function current_section() {
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		return isset( $this->sections()[ $section ] ) ? $section : 'overview';
	}

	/**
	 * Sidebar sections: slug => label.
	 *
	 * @return array
	 */
	private function sections() {
		return array(
			'overview'     => __( 'Dashboard', 'ecommerce-saas-manager' ),
			'websites'     => __( 'My Websites', 'ecommerce-saas-manager' ),
			'profile'      => __( 'My Profile', 'ecommerce-saas-manager' ),
			'domains'      => __( 'Domains', 'ecommerce-saas-manager' ),
			'subscription' => __( 'Subscription', 'ecommerce-saas-manager' ),
			'usage'        => __( 'Usage', 'ecommerce-saas-manager' ),
			'settings'     => __( 'Settings', 'ecommerce-saas-manager' ),
		);
	}

	/**
	 * Dashboard URL for a section (current page permalink).
	 *
	 * @param string $section Section slug.
	 * @return string
	 */
	private function section_url( $section ) {
		$base = get_permalink( get_queried_object_id() );
		if ( ! $base ) {
			$slug = apply_filters( 'esm_owner_dashboard_slug', 'dashboard' );
			$base = home_url( '/' . $slug . '/' );
		}
		return 'overview' === $section ? $base : add_query_arg( 'section', $section, $base );
	}

	/**
	 * Gather this owner's data (strictly current-user scoped).
	 *
	 * @return array
	 */
	private function owner_data() {
		$user     = wp_get_current_user();
		$owner_id = (int) $user->ID;

		$repository   = $this->provisioning->repository();
		$store_rows   = $repository->list_stores(
			array(
				'owner_id' => $owner_id,
				'limit'    => 100,
			)
		);
		$stores_total = $repository->count_stores( $owner_id );
		$storage_mb   = 0;
		foreach ( $store_rows as $row ) {
			$storage_mb += isset( $row->storage_used_mb ) ? (int) $row->storage_used_mb : 0;
		}

		$subscription_row = $this->subscriptions_repository->get_current_for_owner( $owner_id );
		$subscription     = $subscription_row ? $this->subscriptions->format_for_rest( $subscription_row ) : null;
		$limits           = $subscription_row ? $this->plans->get_plan_limits( (int) $subscription_row->plan_id ) : array();

		$websites_limit = isset( $limits['websites'] ) ? $limits['websites'] : null;

		return array(
			'user'             => $user,
			'store_rows'       => $store_rows,
			'stores_total'     => $stores_total,
			'storage_mb'       => $storage_mb,
			'subscription'     => $subscription,
			'limits'           => $limits,
			'websites_limit'   => $websites_limit,
			'storage_limit'    => isset( $limits['storage_mb'] ) ? $limits['storage_mb'] : null,
			'domains_limit'    => isset( $limits['custom_domains'] ) ? $limits['custom_domains'] : null,
			'can_add_store'    => ! $websites_limit || ! empty( $websites_limit['unlimited'] )
				|| $stores_total < (int) $websites_limit['value'],
			'get_started_url'  => home_url( '/get-started/' ),
			'login_url'        => home_url( '/get-started/#login' ),
		);
	}

	/**
	 * Render the dashboard shell (or the logged-out login prompt).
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
						<p class="esm-dash-actions d-flex flex-wrap gap-2">
							<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( home_url( '/get-started/#login' ) ); ?>"><?php esc_html_e( 'Log in', 'ecommerce-saas-manager' ); ?></a>
							<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( home_url( '/get-started/' ) ); ?>"><?php esc_html_e( 'Create your ecommerce website', 'ecommerce-saas-manager' ); ?></a>
						</p>
					</div>
				</div>
			</div>
			<?php
			return ob_get_clean();
		}

		$data    = $this->owner_data();
		$user    = $data['user'];
		$section = $this->current_section();
		$initial = strtoupper( mb_substr( trim( $user->display_name ), 0, 1 ) );

		ob_start();
		?>
		<div class="esm-dash esm-dash-app<?php echo $standalone ? ' esm-dash-standalone' : ''; ?>">
			<header class="esm-dash-topbar">
				<button type="button" class="esm-dash-menu-btn" data-esm-menu-toggle aria-label="<?php esc_attr_e( 'Open menu', 'ecommerce-saas-manager' ); ?>" aria-expanded="false">☰</button>
				<a class="esm-dash-brand" href="<?php echo esc_url( $this->section_url( 'overview' ) ); ?>"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></a>
				<div class="esm-dash-topbar-user">
					<span class="esm-dash-avatar" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
					<span class="esm-dash-topbar-name"><?php echo esc_html( $user->display_name ); ?></span>
					<?php echo $this->logout_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
				</div>
			</header>

			<div class="esm-dash-layout">
				<aside class="esm-dash-sidebar" data-esm-sidebar>
					<div class="esm-dash-profile">
						<span class="esm-dash-avatar esm-dash-avatar-lg" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
						<p class="esm-dash-profile-name"><?php echo esc_html( $user->display_name ); ?></p>
						<p class="esm-dash-profile-email"><?php echo esc_html( $user->user_email ); ?></p>
					</div>
					<nav class="esm-dash-nav" aria-label="<?php esc_attr_e( 'Dashboard menu', 'ecommerce-saas-manager' ); ?>">
						<?php foreach ( $this->sections() as $slug => $label ) : ?>
							<a class="esm-dash-nav-link<?php echo $slug === $section ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->section_url( $slug ) ); ?>"<?php echo $slug === $section ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
						<?php endforeach; ?>
						<?php echo $this->logout_button( 'esm-dash-nav-link esm-dash-nav-logout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
					</nav>
				</aside>

				<main class="esm-dash-content">
					<?php
					switch ( $section ) {
						case 'websites':
							$this->render_websites( $data );
							break;
						case 'profile':
							$this->render_profile( $data );
							break;
						case 'domains':
							$this->render_domains( $data );
							break;
						case 'subscription':
							$this->render_subscription( $data );
							break;
						case 'usage':
							$this->render_usage( $data );
							break;
						case 'settings':
							$this->render_settings( $data );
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
	 * Log out button (JS endpoint) + no-JS fallback link.
	 *
	 * @param string $class Button classes.
	 * @return string HTML.
	 */
	private function logout_button( $class = 'btn btn-outline-secondary esm-dash-btn-ghost' ) {
		ob_start();
		?>
		<button type="button" class="<?php echo esc_attr( $class ); ?>" data-esm-logout><?php esc_html_e( 'Log out', 'ecommerce-saas-manager' ); ?></button>
		<noscript><a class="<?php echo esc_attr( $class ); ?>" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'ecommerce-saas-manager' ); ?></a></noscript>
		<?php
		return ob_get_clean();
	}

	/**
	 * Overview section: welcome, summaries, quick actions.
	 *
	 * @param array $data Owner data.
	 */
	private function render_overview( $data ) {
		$subscription = $data['subscription'];
		?>
		<h2><?php esc_html_e( 'Dashboard', 'ecommerce-saas-manager' ); ?></h2>
		<p class="esm-dash-muted esm-dash-lead">
			<?php
			printf(
				/* translators: %s: owner display name. */
				esc_html__( 'Welcome back, %s', 'ecommerce-saas-manager' ),
				esc_html( $data['user']->display_name )
			);
			?>
		</p>

		<div class="row g-4 esm-dash-grid">
			<div class="col-12 col-md-4">
				<div class="card esm-dash-card h-100">
					<h3><?php esc_html_e( 'My Websites', 'ecommerce-saas-manager' ); ?></h3>
					<p class="esm-dash-stat"><?php echo esc_html( number_format_i18n( $data['stores_total'] ) ); ?></p>
					<p class="esm-dash-muted"><?php esc_html_e( 'website(s) on your account', 'ecommerce-saas-manager' ); ?></p>
					<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'websites' ) ); ?>"><?php esc_html_e( 'Manage websites', 'ecommerce-saas-manager' ); ?></a>
				</div>
			</div>
			<div class="col-12 col-md-4">
				<div class="card esm-dash-card h-100">
					<h3><?php esc_html_e( 'Subscription', 'ecommerce-saas-manager' ); ?></h3>
					<?php if ( $subscription ) : ?>
						<p class="esm-dash-plan">
							<?php echo esc_html( $subscription['plan_name'] ? $subscription['plan_name'] : __( 'Plan', 'ecommerce-saas-manager' ) ); ?>
							<span class="badge esm-dash-badge esm-dash-badge-<?php echo esc_attr( sanitize_key( $subscription['status'] ) ); ?>"><?php echo esc_html( $this->subscription_status_label( $subscription['status'] ) ); ?></span>
						</p>
					<?php else : ?>
						<p class="esm-dash-muted"><?php esc_html_e( 'No subscription yet.', 'ecommerce-saas-manager' ); ?></p>
					<?php endif; ?>
					<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'subscription' ) ); ?>"><?php esc_html_e( 'View subscription', 'ecommerce-saas-manager' ); ?></a>
				</div>
			</div>
			<div class="col-12 col-md-4">
				<div class="card esm-dash-card h-100">
					<h3><?php esc_html_e( 'Usage', 'ecommerce-saas-manager' ); ?></h3>
					<p class="esm-dash-stat"><?php echo esc_html( $this->websites_usage_label( $data ) ); ?></p>
					<p class="esm-dash-muted"><?php esc_html_e( 'websites used on your plan', 'ecommerce-saas-manager' ); ?></p>
					<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'usage' ) ); ?>"><?php esc_html_e( 'View usage', 'ecommerce-saas-manager' ); ?></a>
				</div>
			</div>
		</div>

		<div class="card esm-dash-card">
			<h3><?php esc_html_e( 'Quick actions', 'ecommerce-saas-manager' ); ?></h3>
			<p class="esm-dash-actions d-flex flex-wrap gap-2">
				<?php if ( $data['can_add_store'] ) : ?>
					<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['get_started_url'] ); ?>"><?php esc_html_e( 'Create a website', 'ecommerce-saas-manager' ); ?></a>
				<?php endif; ?>
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'domains' ) ); ?>"><?php esc_html_e( 'Domains', 'ecommerce-saas-manager' ); ?></a>
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'profile' ) ); ?>"><?php esc_html_e( 'My Profile', 'ecommerce-saas-manager' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * My Websites section (store cards).
	 *
	 * @param array $data Owner data.
	 */
	private function render_websites( $data ) {
		?>
		<div class="esm-dash-card-head d-flex flex-wrap justify-content-between align-items-center gap-2">
			<h2><?php esc_html_e( 'My Websites', 'ecommerce-saas-manager' ); ?></h2>
			<?php if ( $data['store_rows'] && $data['can_add_store'] ) : ?>
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $data['get_started_url'] ); ?>"><?php esc_html_e( 'Create another website', 'ecommerce-saas-manager' ); ?></a>
			<?php endif; ?>
		</div>

		<?php if ( ! $data['store_rows'] ) : ?>
			<div class="card esm-dash-card">
				<div class="esm-dash-empty alert alert-light border text-center">
					<p><?php esc_html_e( 'You have no website yet. Create your ecommerce website in a few minutes — design, products and checkout included.', 'ecommerce-saas-manager' ); ?></p>
					<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['get_started_url'] ); ?>"><?php esc_html_e( 'Create your ecommerce website', 'ecommerce-saas-manager' ); ?></a>
				</div>
			</div>
		<?php else : ?>
			<ul class="esm-dash-stores">
				<?php foreach ( $data['store_rows'] as $row ) : ?>
					<?php $store = $this->provisioning->format_store( $row ); ?>
					<li class="card esm-dash-card esm-dash-store d-flex flex-wrap align-items-center justify-content-between gap-3">
						<div class="esm-dash-store-main">
							<p class="esm-dash-store-name">
								<?php echo esc_html( $store['name'] ); ?>
								<span class="badge esm-dash-badge esm-dash-badge-<?php echo esc_attr( sanitize_key( $store['status'] ) ); ?>"><?php echo esc_html( $this->store_status_label( $store['status'] ) ); ?></span>
							</p>
							<p class="esm-dash-muted">
								<a href="<?php echo esc_url( $store['url'] ); ?>"><?php echo esc_html( preg_replace( '#^https?://#', '', rtrim( $store['url'], '/' ) ) ); ?></a>
								<?php if ( ! empty( $store['custom_domain'] ) ) : ?>
									· <?php echo esc_html( $store['custom_domain'] ); ?>
								<?php endif; ?>
							</p>
							<p class="esm-dash-store-meta">
								<?php
								$meta = array();
								if ( ! empty( $store['plan_name'] ) ) {
									$meta[] = sprintf(
										/* translators: %s: plan name. */
										__( 'Plan: %s', 'ecommerce-saas-manager' ),
										$store['plan_name']
									);
								}
								if ( ! empty( $store['website_type'] ) ) {
									$meta[] = $store['business_category']
										? $store['website_type'] . ' · ' . $store['business_category']
										: $store['website_type'];
								}
								$template = $this->template_label( $store['template_slug'] );
								if ( '' !== $template ) {
									$meta[] = sprintf(
										/* translators: %s: template name. */
										__( 'Template: %s', 'ecommerce-saas-manager' ),
										$template
									);
								}
								echo esc_html( implode( '  ·  ', $meta ) );
								?>
							</p>
						</div>
						<div class="esm-dash-actions d-flex flex-wrap gap-2">
							<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $store['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View website', 'ecommerce-saas-manager' ); ?></a>
							<?php if ( ! empty( $store['dashboard_url'] ) ) : ?>
								<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $store['dashboard_url'] ); ?>"><?php esc_html_e( 'Go to store admin', 'ecommerce-saas-manager' ); ?></a>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php
	}

	/**
	 * My Profile section: name/email, display-name edit, password
	 * change (nonce + current password; handled on template_redirect).
	 *
	 * @param array $data Owner data.
	 */
	private function render_profile( $data ) {
		$user   = $data['user'];
		$notice = isset( $_GET['esm_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		$notices = array(
			'profile_updated'  => array( 'success', __( 'Your profile has been updated.', 'ecommerce-saas-manager' ) ),
			'password_updated' => array( 'success', __( 'Your password has been changed.', 'ecommerce-saas-manager' ) ),
			'name_required'    => array( 'danger', __( 'Please enter your name.', 'ecommerce-saas-manager' ) ),
			'current_password' => array( 'danger', __( 'Your current password is incorrect.', 'ecommerce-saas-manager' ) ),
			'password_mismatch' => array( 'danger', __( 'The new passwords do not match.', 'ecommerce-saas-manager' ) ),
			'password_weak'    => array( 'danger', __( 'Password must be at least 8 characters, with a letter and a number.', 'ecommerce-saas-manager' ) ),
		);
		?>
		<h2><?php esc_html_e( 'My Profile', 'ecommerce-saas-manager' ); ?></h2>

		<?php if ( isset( $notices[ $notice ] ) ) : ?>
			<div class="alert alert-<?php echo esc_attr( $notices[ $notice ][0] ); ?>" role="alert"><?php echo esc_html( $notices[ $notice ][1] ); ?></div>
		<?php endif; ?>

		<div class="card esm-dash-card">
			<h3><?php esc_html_e( 'Account', 'ecommerce-saas-manager' ); ?></h3>
			<ul class="list-group list-group-flush esm-dash-facts">
				<li class="list-group-item d-flex justify-content-between gap-3 px-0">
					<span><?php esc_html_e( 'Name', 'ecommerce-saas-manager' ); ?></span>
					<strong><?php echo esc_html( $user->display_name ); ?></strong>
				</li>
				<li class="list-group-item d-flex justify-content-between gap-3 px-0">
					<span><?php esc_html_e( 'Email', 'ecommerce-saas-manager' ); ?></span>
					<strong><?php echo esc_html( $user->user_email ); ?></strong>
				</li>
			</ul>
			<form method="post" action="<?php echo esc_url( $this->section_url( 'profile' ) ); ?>">
				<?php wp_nonce_field( 'esm_dashboard_profile' ); ?>
				<input type="hidden" name="esm_dashboard_action" value="profile">
				<div class="mb-3">
					<label class="form-label" for="esm-profile-name"><?php esc_html_e( 'Display name', 'ecommerce-saas-manager' ); ?></label>
					<input class="form-control" type="text" id="esm-profile-name" name="display_name" value="<?php echo esc_attr( $user->display_name ); ?>" autocomplete="name" required>
				</div>
				<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Save profile', 'ecommerce-saas-manager' ); ?></button>
			</form>
		</div>

		<div class="card esm-dash-card">
			<h3><?php esc_html_e( 'Change password', 'ecommerce-saas-manager' ); ?></h3>
			<form method="post" action="<?php echo esc_url( $this->section_url( 'profile' ) ); ?>">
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
				<button type="submit" class="btn btn-primary esm-dash-btn-primary"><?php esc_html_e( 'Change password', 'ecommerce-saas-manager' ); ?></button>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle profile/password POSTs (nonce + current-user only),
	 * then redirect back to the profile section (PRG).
	 */
	private function maybe_handle_profile_post() {
		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' )
			|| empty( $_POST['esm_dashboard_action'] ) ) {
			return;
		}
		if ( ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['esm_dashboard_action'] ) );
		if ( ! in_array( $action, array( 'profile', 'password' ), true ) ) {
			return;
		}
		check_admin_referer( 'esm_dashboard_profile' );

		$user   = wp_get_current_user();
		$notice = '';

		if ( 'profile' === $action ) {
			$name = isset( $_POST['display_name'] ) ? sanitize_text_field( wp_unslash( $_POST['display_name'] ) ) : '';
			if ( '' === $name ) {
				$notice = 'name_required';
			} else {
				wp_update_user(
					array(
						'ID'           => (int) $user->ID,
						'display_name' => $name,
					)
				);
				$notice = 'profile_updated';
			}
		} else {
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
				// Keep the owner signed in on this device.
				wp_set_current_user( (int) $user->ID );
				wp_set_auth_cookie( (int) $user->ID, false, is_ssl() );
				$notice = 'password_updated';
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'section'    => 'profile',
					'esm_notice' => $notice,
				),
				$this->section_url( 'profile' )
			)
		);
		exit;
	}

	/**
	 * Domains section: current addresses + custom-domain placeholder
	 * (verification/SSL is a later phase — labelled, not faked).
	 *
	 * @param array $data Owner data.
	 */
	private function render_domains( $data ) {
		$limit = $data['domains_limit'];
		?>
		<h2><?php esc_html_e( 'Domains', 'ecommerce-saas-manager' ); ?></h2>

		<?php if ( ! $data['store_rows'] ) : ?>
			<div class="card esm-dash-card">
				<p class="esm-dash-muted"><?php esc_html_e( 'Create your website first — its web address will appear here.', 'ecommerce-saas-manager' ); ?></p>
				<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['get_started_url'] ); ?>"><?php esc_html_e( 'Create your ecommerce website', 'ecommerce-saas-manager' ); ?></a>
			</div>
		<?php else : ?>
			<?php foreach ( $data['store_rows'] as $row ) : ?>
				<?php $store = $this->provisioning->format_store( $row ); ?>
				<div class="card esm-dash-card">
					<h3><?php echo esc_html( $store['name'] ); ?></h3>
					<ul class="list-group list-group-flush esm-dash-facts">
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Store address', 'ecommerce-saas-manager' ); ?></span>
							<strong><a href="<?php echo esc_url( $store['url'] ); ?>"><?php echo esc_html( preg_replace( '#^https?://#', '', rtrim( $store['url'], '/' ) ) ); ?></a></strong>
						</li>
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Custom domain', 'ecommerce-saas-manager' ); ?></span>
							<strong>
								<?php if ( ! empty( $store['custom_domain'] ) ) : ?>
									<?php echo esc_html( $store['custom_domain'] ); ?>
								<?php else : ?>
									<?php esc_html_e( 'Not connected', 'ecommerce-saas-manager' ); ?>
								<?php endif; ?>
							</strong>
						</li>
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></span>
							<strong><span class="badge esm-dash-badge esm-dash-badge-<?php echo esc_attr( sanitize_key( $store['status'] ) ); ?>"><?php echo esc_html( $this->store_status_label( $store['status'] ) ); ?></span></strong>
						</li>
					</ul>
				</div>
			<?php endforeach; ?>

			<div class="alert alert-info" role="alert">
				<strong><?php esc_html_e( 'Connect your own domain — coming soon.', 'ecommerce-saas-manager' ); ?></strong>
				<?php
				if ( $limit && empty( $limit['unlimited'] ) && (int) $limit['value'] <= 0 ) {
					esc_html_e( 'Custom domains are not included in your current plan. Upgrade your plan to connect your own domain when this launches.', 'ecommerce-saas-manager' );
				} else {
					esc_html_e( 'You will be able to connect a domain you own (for example www.yourstore.com) here. Domain verification and SSL setup are being prepared — your store address above keeps working in the meantime.', 'ecommerce-saas-manager' );
				}
				?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Subscription section.
	 *
	 * @param array $data Owner data.
	 */
	private function render_subscription( $data ) {
		$subscription = $data['subscription'];
		?>
		<h2><?php esc_html_e( 'Subscription', 'ecommerce-saas-manager' ); ?></h2>
		<div class="card esm-dash-card">
			<?php if ( ! $subscription ) : ?>
				<p class="esm-dash-muted"><?php esc_html_e( 'No subscription yet. Choose a plan when you create your website.', 'ecommerce-saas-manager' ); ?></p>
				<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['get_started_url'] ); ?>"><?php esc_html_e( 'See plans', 'ecommerce-saas-manager' ); ?></a>
			<?php else : ?>
				<p class="esm-dash-plan">
					<?php echo esc_html( $subscription['plan_name'] ? $subscription['plan_name'] : __( 'Plan', 'ecommerce-saas-manager' ) ); ?>
					<span class="badge esm-dash-badge esm-dash-badge-<?php echo esc_attr( sanitize_key( $subscription['status'] ) ); ?>"><?php echo esc_html( $this->subscription_status_label( $subscription['status'] ) ); ?></span>
				</p>
				<?php if ( in_array( $subscription['status'], array( 'past_due', 'suspended', 'expired', 'cancelled' ), true ) ) : ?>
					<div class="alert alert-warning" role="alert">
						<?php esc_html_e( 'Your subscription needs attention. Please renew or choose a plan to keep your website live.', 'ecommerce-saas-manager' ); ?>
					</div>
				<?php endif; ?>
				<ul class="list-group list-group-flush esm-dash-facts">
					<li class="list-group-item d-flex justify-content-between gap-3 px-0">
						<span><?php esc_html_e( 'Price', 'ecommerce-saas-manager' ); ?></span>
						<strong>
							<?php
							echo esc_html(
								sprintf(
									'%s %s / %s',
									$subscription['currency'],
									number_format_i18n( (float) $subscription['amount'], 2 ),
									'yearly' === $subscription['billing_cycle']
										? __( 'year', 'ecommerce-saas-manager' )
										: __( 'month', 'ecommerce-saas-manager' )
								)
							);
							?>
						</strong>
					</li>
					<?php if ( 'trialing' === $subscription['status'] && $this->format_date( $subscription['trial_ends_at'] ) ) : ?>
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Free trial ends', 'ecommerce-saas-manager' ); ?></span>
							<strong><?php echo esc_html( $this->format_date( $subscription['trial_ends_at'] ) ); ?></strong>
						</li>
					<?php endif; ?>
					<?php
					$renewal = $this->format_date( $subscription['next_renewal_at'] );
					if ( '' === $renewal ) {
						$renewal = $this->format_date( $subscription['current_period_end'] );
					}
					if ( '' !== $renewal && in_array( $subscription['status'], array( 'active', 'past_due' ), true ) ) :
						?>
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Next renewal', 'ecommerce-saas-manager' ); ?></span>
							<strong><?php echo esc_html( $renewal ); ?></strong>
						</li>
					<?php endif; ?>
					<?php if ( ! empty( $subscription['cancel_at_period_end'] ) && '' !== $this->format_date( $subscription['current_period_end'] ) ) : ?>
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Cancels on', 'ecommerce-saas-manager' ); ?></span>
							<strong><?php echo esc_html( $this->format_date( $subscription['current_period_end'] ) ); ?></strong>
						</li>
					<?php endif; ?>
				</ul>
				<p class="esm-dash-muted"><?php esc_html_e( 'Want more websites, products or features? Compare plans and upgrade anytime.', 'ecommerce-saas-manager' ); ?></p>
				<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $data['get_started_url'] ); ?>"><?php esc_html_e( 'Upgrade plan', 'ecommerce-saas-manager' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Usage section (tracked values only).
	 *
	 * @param array $data Owner data.
	 */
	private function render_usage( $data ) {
		$websites_limit = $data['websites_limit'];
		$storage_limit  = $data['storage_limit'];
		?>
		<h2><?php esc_html_e( 'Usage', 'ecommerce-saas-manager' ); ?></h2>
		<div class="card esm-dash-card">
			<ul class="list-group list-group-flush esm-dash-facts">
				<li class="list-group-item d-flex justify-content-between gap-3 px-0">
					<span><?php esc_html_e( 'Websites', 'ecommerce-saas-manager' ); ?></span>
					<strong><?php echo esc_html( $this->websites_usage_label( $data ) ); ?></strong>
				</li>
				<?php if ( $data['storage_mb'] > 0 ) : ?>
					<li class="list-group-item d-flex justify-content-between gap-3 px-0">
						<span><?php esc_html_e( 'Storage used', 'ecommerce-saas-manager' ); ?></span>
						<strong>
							<?php
							if ( $storage_limit && empty( $storage_limit['unlimited'] ) ) {
								echo esc_html(
									sprintf(
										/* translators: 1: storage used in MB, 2: storage allowed in MB. */
										__( '%1$s MB of %2$s MB', 'ecommerce-saas-manager' ),
										number_format_i18n( $data['storage_mb'] ),
										number_format_i18n( (int) $storage_limit['value'] )
									)
								);
							} else {
								echo esc_html(
									sprintf(
										/* translators: %s: storage used in MB. */
										__( '%s MB', 'ecommerce-saas-manager' ),
										number_format_i18n( $data['storage_mb'] )
									)
								);
							}
							?>
						</strong>
					</li>
				<?php endif; ?>
			</ul>
			<?php if ( $websites_limit && empty( $websites_limit['unlimited'] ) && (int) $websites_limit['value'] > 0 ) : ?>
				<?php $percent = min( 100, (int) round( ( $data['stores_total'] / (int) $websites_limit['value'] ) * 100 ) ); ?>
				<div class="progress esm-dash-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $percent ); ?>" aria-label="<?php esc_attr_e( 'Websites used', 'ecommerce-saas-manager' ); ?>">
					<div class="progress-bar esm-dash-meter-fill" style="width: <?php echo esc_attr( $percent ); ?>%"></div>
				</div>
				<?php if ( ! $data['can_add_store'] ) : ?>
					<p class="esm-dash-muted"><?php esc_html_e( 'You have used all websites on your plan. Upgrade to add more.', 'ecommerce-saas-manager' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Settings section: real account facts + links only.
	 *
	 * @param array $data Owner data.
	 */
	private function render_settings( $data ) {
		$user = $data['user'];
		?>
		<h2><?php esc_html_e( 'Settings', 'ecommerce-saas-manager' ); ?></h2>
		<div class="card esm-dash-card">
			<h3><?php esc_html_e( 'Account', 'ecommerce-saas-manager' ); ?></h3>
			<ul class="list-group list-group-flush esm-dash-facts">
				<li class="list-group-item d-flex justify-content-between gap-3 px-0">
					<span><?php esc_html_e( 'Name', 'ecommerce-saas-manager' ); ?></span>
					<strong><?php echo esc_html( $user->display_name ); ?></strong>
				</li>
				<li class="list-group-item d-flex justify-content-between gap-3 px-0">
					<span><?php esc_html_e( 'Email', 'ecommerce-saas-manager' ); ?></span>
					<strong><?php echo esc_html( $user->user_email ); ?></strong>
				</li>
				<li class="list-group-item d-flex justify-content-between gap-3 px-0">
					<span><?php esc_html_e( 'Websites', 'ecommerce-saas-manager' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( $data['stores_total'] ) ); ?></strong>
				</li>
			</ul>
			<p class="esm-dash-actions d-flex flex-wrap gap-2">
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'profile' ) ); ?>"><?php esc_html_e( 'Edit profile & password', 'ecommerce-saas-manager' ); ?></a>
				<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $this->section_url( 'subscription' ) ); ?>"><?php esc_html_e( 'Subscription', 'ecommerce-saas-manager' ); ?></a>
				<?php echo $this->logout_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
			</p>
			<p class="esm-dash-muted"><?php esc_html_e( 'Store settings such as shipping, payments and tax are managed inside each store admin (My Websites → Go to store admin).', 'ecommerce-saas-manager' ); ?></p>
		</div>
		<?php
	}

	/**
	 * "X of Y" websites usage label.
	 *
	 * @param array $data Owner data.
	 * @return string
	 */
	private function websites_usage_label( $data ) {
		$limit = $data['websites_limit'];
		if ( $limit && empty( $limit['unlimited'] ) ) {
			return sprintf(
				/* translators: 1: websites used, 2: websites allowed. */
				__( '%1$s of %2$s', 'ecommerce-saas-manager' ),
				number_format_i18n( $data['stores_total'] ),
				number_format_i18n( (int) $limit['value'] )
			);
		}
		return sprintf(
			/* translators: %s: websites used. */
			__( '%s (unlimited plan)', 'ecommerce-saas-manager' ),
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
			'preview'      => __( 'Preview', 'ecommerce-saas-manager' ),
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
			'trialing'  => __( 'Free trial', 'ecommerce-saas-manager' ),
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
		return date_i18n( get_option( 'date_format' ), $timestamp );
	}

	/**
	 * Prettify a template slug ("pizza-restaurant" → "Pizza Restaurant").
	 *
	 * @param string|null $slug Template slug.
	 * @return string
	 */
	private function template_label( $slug ) {
		if ( empty( $slug ) ) {
			return '';
		}
		return ucwords( str_replace( array( '-', '_' ), ' ', (string) $slug ) );
	}
}
