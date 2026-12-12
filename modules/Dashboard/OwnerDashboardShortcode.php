<?php
/**
 * [saas_owner_dashboard] shortcode: owner dashboard (v1.11.0).
 *
 * Server-rendered account home for a logged-in store owner:
 * My Websites (status, plan, template/type, view + store admin
 * links), current subscription, usage vs plan limits where the
 * platform already tracks it, and account basics with log out.
 *
 * Owner scoping is strict and server-side: every query is keyed to
 * get_current_user_id() — stores via owner_id, the subscription via
 * get_current_for_owner(). Nothing is read from request input, so an
 * owner can never see another owner's stores or subscription, and
 * platform admins see only their own stores here (Network Admin
 * remains the place to see all stores).
 *
 * Page setup: create a page (e.g. /dashboard/) containing
 * [saas_owner_dashboard]. Assets load only when the shortcode is
 * present. UI is Bootstrap 5.3.3 from the jsDelivr CDN (dashboard
 * page only, never site-wide or wp-admin; no Bootstrap JS bundle —
 * no JS components are used) plus a small custom stylesheet loaded
 * after it for the navy/blue brand colours. Log out reuses the existing POST /saas/v1/owner/logout
 * endpoint (wp_rest nonce) via assets/js/owner-dashboard.js, with a
 * plain wp_logout_url() link as the no-JS fallback.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

use EcommerceSaasManager\Modules\Plans\PlanRepository;
use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionRepository;
use EcommerceSaasManager\Modules\Subscriptions\SubscriptionService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owner dashboard shortcode.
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
	 * Register shortcode + assets.
	 */
	public function register() {
		add_shortcode( 'saas_owner_dashboard', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register (not enqueue) CSS/JS; enqueued by render().
	 */
	public function register_assets() {
		// Bootstrap 5.3.3 (pinned) from CDN — enqueued only by
		// render(), so it loads on the dashboard page only.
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

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes (unused).
	 * @return string HTML.
	 */
	public function render( $atts = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- shortcode signature.
		wp_enqueue_style( 'esm-bootstrap' );
		wp_enqueue_style( 'esm-owner-dashboard' );

		$get_started_url = home_url( '/get-started/' );
		$login_url       = home_url( '/get-started/#login' );

		ob_start();

		if ( ! is_user_logged_in() ) {
			?>
			<section class="esm-dash container">
				<div class="card esm-dash-card esm-dash-login">
					<h2><?php esc_html_e( 'My Dashboard', 'ecommerce-saas-manager' ); ?></h2>
					<p><?php esc_html_e( 'Log in to manage your ecommerce website, plan and account.', 'ecommerce-saas-manager' ); ?></p>
					<p class="esm-dash-actions d-flex flex-wrap gap-2">
						<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $login_url ); ?>"><?php esc_html_e( 'Log in', 'ecommerce-saas-manager' ); ?></a>
						<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $get_started_url ); ?>"><?php esc_html_e( 'Create your ecommerce website', 'ecommerce-saas-manager' ); ?></a>
					</p>
				</div>
			</section>
			<?php
			return ob_get_clean();
		}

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

		$user     = wp_get_current_user();
		$owner_id = (int) $user->ID;

		// Strictly this owner's stores — never request input, and no
		// platform-admin widening on the owner dashboard.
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
		$storage_limit  = isset( $limits['storage_mb'] ) ? $limits['storage_mb'] : null;
		$can_add_store  = ! $websites_limit || ! empty( $websites_limit['unlimited'] )
			|| $stores_total < (int) $websites_limit['value'];
		?>
		<section class="esm-dash container">
			<header class="esm-dash-head d-flex flex-wrap justify-content-between align-items-start gap-3">
				<div>
					<h2><?php esc_html_e( 'My Dashboard', 'ecommerce-saas-manager' ); ?></h2>
					<p class="esm-dash-muted">
						<?php
						printf(
							/* translators: %s: owner display name. */
							esc_html__( 'Welcome back, %s', 'ecommerce-saas-manager' ),
							esc_html( $user->display_name )
						);
						?>
					</p>
				</div>
				<div class="esm-dash-account card d-flex flex-row flex-wrap align-items-center gap-2">
					<span class="esm-dash-account-name"><?php echo esc_html( $user->display_name ); ?></span>
					<span class="esm-dash-muted"><?php echo esc_html( $user->user_email ); ?></span>
					<button type="button" class="btn btn-outline-secondary esm-dash-btn-ghost" data-esm-logout><?php esc_html_e( 'Log out', 'ecommerce-saas-manager' ); ?></button>
					<noscript><a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Log out', 'ecommerce-saas-manager' ); ?></a></noscript>
				</div>
			</header>

			<div class="card esm-dash-card">
				<div class="esm-dash-card-head d-flex flex-wrap justify-content-between align-items-center gap-2">
					<h3><?php esc_html_e( 'My Websites', 'ecommerce-saas-manager' ); ?></h3>
					<?php if ( $store_rows && $can_add_store ) : ?>
						<a class="btn btn-outline-secondary esm-dash-btn-ghost" href="<?php echo esc_url( $get_started_url ); ?>"><?php esc_html_e( 'Create another website', 'ecommerce-saas-manager' ); ?></a>
					<?php endif; ?>
				</div>

				<?php if ( ! $store_rows ) : ?>
					<div class="esm-dash-empty alert alert-light border text-center">
						<p><?php esc_html_e( 'You have no website yet. Create your ecommerce website in a few minutes — design, products and checkout included.', 'ecommerce-saas-manager' ); ?></p>
						<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $get_started_url ); ?>"><?php esc_html_e( 'Create your ecommerce website', 'ecommerce-saas-manager' ); ?></a>
					</div>
				<?php else : ?>
					<ul class="esm-dash-stores">
						<?php foreach ( $store_rows as $row ) : ?>
							<?php $store = $this->provisioning->format_store( $row ); ?>
							<li class="esm-dash-store d-flex flex-wrap align-items-center justify-content-between gap-3">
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
			</div>

			<div class="row g-4 esm-dash-grid">
				<div class="col-12 col-lg-6">
				<div class="card esm-dash-card h-100">
					<h3><?php esc_html_e( 'Subscription', 'ecommerce-saas-manager' ); ?></h3>
					<?php if ( ! $subscription ) : ?>
						<p class="esm-dash-muted"><?php esc_html_e( 'No subscription yet. Choose a plan when you create your website.', 'ecommerce-saas-manager' ); ?></p>
						<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $get_started_url ); ?>"><?php esc_html_e( 'See plans', 'ecommerce-saas-manager' ); ?></a>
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
						<a class="btn btn-primary esm-dash-btn-primary" href="<?php echo esc_url( $get_started_url ); ?>"><?php esc_html_e( 'Upgrade plan', 'ecommerce-saas-manager' ); ?></a>
					<?php endif; ?>
				</div>

				</div>
				<div class="col-12 col-lg-6">
				<div class="card esm-dash-card h-100">
					<h3><?php esc_html_e( 'Usage', 'ecommerce-saas-manager' ); ?></h3>
					<ul class="list-group list-group-flush esm-dash-facts">
						<li class="list-group-item d-flex justify-content-between gap-3 px-0">
							<span><?php esc_html_e( 'Websites', 'ecommerce-saas-manager' ); ?></span>
							<strong>
								<?php
								if ( $websites_limit && empty( $websites_limit['unlimited'] ) ) {
									echo esc_html(
										sprintf(
											/* translators: 1: websites used, 2: websites allowed. */
											__( '%1$s of %2$s', 'ecommerce-saas-manager' ),
											number_format_i18n( $stores_total ),
											number_format_i18n( (int) $websites_limit['value'] )
										)
									);
								} else {
									echo esc_html(
										sprintf(
											/* translators: %s: websites used. */
											__( '%s (unlimited plan)', 'ecommerce-saas-manager' ),
											number_format_i18n( $stores_total )
										)
									);
								}
								?>
							</strong>
						</li>
						<?php if ( $storage_mb > 0 ) : ?>
							<li class="list-group-item d-flex justify-content-between gap-3 px-0">
								<span><?php esc_html_e( 'Storage used', 'ecommerce-saas-manager' ); ?></span>
								<strong>
									<?php
									if ( $storage_limit && empty( $storage_limit['unlimited'] ) ) {
										echo esc_html(
											sprintf(
												/* translators: 1: storage used in MB, 2: storage allowed in MB. */
												__( '%1$s MB of %2$s MB', 'ecommerce-saas-manager' ),
												number_format_i18n( $storage_mb ),
												number_format_i18n( (int) $storage_limit['value'] )
											)
										);
									} else {
										echo esc_html(
											sprintf(
												/* translators: %s: storage used in MB. */
												__( '%s MB', 'ecommerce-saas-manager' ),
												number_format_i18n( $storage_mb )
											)
										);
									}
									?>
								</strong>
							</li>
						<?php endif; ?>
					</ul>
					<?php if ( $websites_limit && empty( $websites_limit['unlimited'] ) && (int) $websites_limit['value'] > 0 ) : ?>
						<?php $percent = min( 100, (int) round( ( $stores_total / (int) $websites_limit['value'] ) * 100 ) ); ?>
						<div class="progress esm-dash-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( $percent ); ?>" aria-label="<?php esc_attr_e( 'Websites used', 'ecommerce-saas-manager' ); ?>">
							<div class="progress-bar esm-dash-meter-fill" style="width: <?php echo esc_attr( $percent ); ?>%"></div>
						</div>
						<?php if ( ! $can_add_store ) : ?>
							<p class="esm-dash-muted"><?php esc_html_e( 'You have used all websites on your plan. Upgrade to add more.', 'ecommerce-saas-manager' ); ?></p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}
}
