<?php
/**
 * [saas_get_started] shortcode: public Get Started page section.
 *
 * Left info panel + right form card. Login tab for existing owners;
 * Register tab is a 4-step onboarding wizard (Account, Website,
 * Plan, Create) that posts to /saas/v1/owner/register and polls the
 * provisioning job for progress. Assets load only when the shortcode
 * is present on the page.
 *
 * Page setup: create a page (e.g. /get-started/) containing
 * [saas_get_started]. Supports ?plan=<slug> preselection and the
 * #login hash to open the login tab.
 *
 * @package EcommerceSaasManager\Modules\OwnerAuth
 */

namespace EcommerceSaasManager\Modules\OwnerAuth;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get Started shortcode.
 */
class GetStartedShortcode {

	/**
	 * Instance counter for unique element IDs.
	 *
	 * @var int
	 */
	private static $instances = 0;

	/**
	 * Register shortcode + assets.
	 */
	public function register() {
		add_shortcode( 'saas_get_started', array( $this, 'render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	/**
	 * Register (not enqueue) CSS/JS; enqueued by render().
	 */
	public function register_assets() {
		wp_register_style(
			'esm-get-started',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/css/get-started.css',
			array(),
			ECOMMERCE_SAAS_MANAGER_VERSION
		);
		wp_register_script(
			'esm-get-started',
			ECOMMERCE_SAAS_MANAGER_PLUGIN_URL . 'assets/js/get-started.js',
			array(),
			ECOMMERCE_SAAS_MANAGER_VERSION,
			true
		);
	}

	/**
	 * Country options (code => name), US first.
	 *
	 * @return array
	 */
	private function countries() {
		return array(
			'US' => 'United States',
			'CA' => 'Canada',
			'GB' => 'United Kingdom',
			'AU' => 'Australia',
			'NP' => 'Nepal',
			'IN' => 'India',
			'PK' => 'Pakistan',
			'BD' => 'Bangladesh',
			'AE' => 'United Arab Emirates',
			'SA' => 'Saudi Arabia',
			'QA' => 'Qatar',
			'KW' => 'Kuwait',
			'MY' => 'Malaysia',
			'SG' => 'Singapore',
			'JP' => 'Japan',
			'KR' => 'South Korea',
			'DE' => 'Germany',
			'FR' => 'France',
			'ES' => 'Spain',
			'IT' => 'Italy',
			'NL' => 'Netherlands',
			'IE' => 'Ireland',
			'NZ' => 'New Zealand',
			'ZA' => 'South Africa',
			'NG' => 'Nigeria',
			'KE' => 'Kenya',
			'BR' => 'Brazil',
			'MX' => 'Mexico',
			'PH' => 'Philippines',
			'ID' => 'Indonesia',
		);
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes (unused).
	 * @return string HTML.
	 */
	public function render( $atts = array() ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- shortcode signature.
		self::$instances++;
		$uid = 'esm-gs-' . self::$instances;

		wp_enqueue_style( 'esm-get-started' );
		wp_enqueue_script( 'esm-get-started' );

		$network = function_exists( 'get_network' ) ? get_network() : null;
		$config  = array(
			'restBase'        => esc_url_raw( rest_url( 'saas/v1' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'loggedIn'        => is_user_logged_in(),
			'subdomainSuffix' => $network ? '.' . $network->domain : '',
			'siteName'        => get_bloginfo( 'name' ),
			'forgotUrl'       => wp_lostpassword_url(),
			'homeUrl'         => home_url( '/' ),
		);
		wp_add_inline_script(
			'esm-get-started',
			'window.esmGetStartedConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);

		$site_name = get_bloginfo( 'name' );

		ob_start();
		?>
		<section class="esm-gs" id="<?php echo esc_attr( $uid ); ?>" data-esm-get-started>
			<div class="esm-gs-grid">
				<aside class="esm-gs-info">
					<p class="esm-gs-brand"><?php echo esc_html( $site_name ); ?></p>
					<h2 class="esm-gs-headline"><?php esc_html_e( 'Your online store, ready in minutes.', 'ecommerce-saas-manager' ); ?></h2>
					<p class="esm-gs-sub"><?php esc_html_e( 'Tell us about your business and we build your store for you — design, products, checkout and all.', 'ecommerce-saas-manager' ); ?></p>
					<ul class="esm-gs-benefits">
						<li><?php esc_html_e( 'Ready-made design for your business category', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'Sample products included — just replace with yours', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'No coding, no plugins to install, no hosting to manage', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( '7-day free trial on Starter, Business and Professional', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'Edit everything yourself with the visual builder', 'ecommerce-saas-manager' ); ?></li>
					</ul>
					<div class="esm-gs-mini-plans" data-gs-mini-plans aria-label="<?php esc_attr_e( 'Plan prices', 'ecommerce-saas-manager' ); ?>"></div>
					<p class="esm-gs-trust"><?php esc_html_e( 'No credit card needed to start your trial. Cancel anytime.', 'ecommerce-saas-manager' ); ?></p>
				</aside>

				<div class="esm-gs-card">

					<div class="esm-gs-alert" data-gs-alert role="alert" hidden></div>

					<!-- Login -->
					<form class="esm-gs-panel" data-gs-panel="login" novalidate hidden>
						<h3 class="esm-gs-form-title"><?php esc_html_e( 'Welcome back', 'ecommerce-saas-manager' ); ?></h3>
						<p class="esm-gs-form-sub"><?php esc_html_e( 'Log in to manage your store.', 'ecommerce-saas-manager' ); ?></p>
						<div class="esm-gs-field">
							<label for="<?php echo esc_attr( $uid ); ?>-login-email"><?php esc_html_e( 'Email', 'ecommerce-saas-manager' ); ?></label>
							<input type="email" id="<?php echo esc_attr( $uid ); ?>-login-email" name="login" autocomplete="email" required>
							<p class="esm-gs-error" data-error-for="login" hidden></p>
						</div>
						<div class="esm-gs-field">
							<label for="<?php echo esc_attr( $uid ); ?>-login-password"><?php esc_html_e( 'Password', 'ecommerce-saas-manager' ); ?></label>
							<div class="esm-gs-password">
								<input type="password" id="<?php echo esc_attr( $uid ); ?>-login-password" name="password" autocomplete="current-password" required>
								<button type="button" class="esm-gs-show" data-gs-show-password><?php esc_html_e( 'Show', 'ecommerce-saas-manager' ); ?></button>
							</div>
							<p class="esm-gs-error" data-error-for="password" hidden></p>
						</div>
						<label class="esm-gs-check">
							<input type="checkbox" name="remember" value="1">
							<span><?php esc_html_e( 'Remember me', 'ecommerce-saas-manager' ); ?></span>
						</label>
						<button type="submit" class="esm-gs-btn esm-gs-btn-primary esm-gs-btn-block" data-gs-login-submit><?php esc_html_e( 'Log in to my store', 'ecommerce-saas-manager' ); ?></button>
						<p class="esm-gs-muted">
							<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot your password?', 'ecommerce-saas-manager' ); ?></a>
						</p>
						<p class="esm-gs-switch">
							<?php esc_html_e( 'New to MyEcommercey?', 'ecommerce-saas-manager' ); ?>
							<button type="button" class="esm-gs-switch-btn" data-gs-tab="register"><?php esc_html_e( 'Create account', 'ecommerce-saas-manager' ); ?></button>
						</p>
					</form>

					<!-- Register wizard -->
					<form class="esm-gs-panel" data-gs-panel="register" novalidate>
						<h3 class="esm-gs-form-title"><?php esc_html_e( 'Create your store', 'ecommerce-saas-manager' ); ?></h3>
						<p class="esm-gs-form-sub"><?php esc_html_e( 'Free 7-day trial. No credit card needed.', 'ecommerce-saas-manager' ); ?></p>
						<ol class="esm-gs-steps" data-gs-steps>
							<li class="is-active" data-step-indicator="1"><span>1</span><?php esc_html_e( 'Account', 'ecommerce-saas-manager' ); ?></li>
							<li data-step-indicator="2"><span>2</span><?php esc_html_e( 'Website', 'ecommerce-saas-manager' ); ?></li>
							<li data-step-indicator="3"><span>3</span><?php esc_html_e( 'Plan', 'ecommerce-saas-manager' ); ?></li>
							<li data-step-indicator="4"><span>4</span><?php esc_html_e( 'Create', 'ecommerce-saas-manager' ); ?></li>
						</ol>

						<!-- Step 1: Account -->
						<fieldset class="esm-gs-step" data-gs-step="1">
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Your name', 'ecommerce-saas-manager' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $uid ); ?>-name" name="name" autocomplete="name" required>
								<p class="esm-gs-error" data-error-for="name" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-email"><?php esc_html_e( 'Email', 'ecommerce-saas-manager' ); ?></label>
								<input type="email" id="<?php echo esc_attr( $uid ); ?>-email" name="email" autocomplete="email" required>
								<p class="esm-gs-error" data-error-for="email" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-password"><?php esc_html_e( 'Create password', 'ecommerce-saas-manager' ); ?></label>
								<div class="esm-gs-password">
									<input type="password" id="<?php echo esc_attr( $uid ); ?>-password" name="password" autocomplete="new-password" required>
									<button type="button" class="esm-gs-show" data-gs-show-password><?php esc_html_e( 'Show', 'ecommerce-saas-manager' ); ?></button>
								</div>
								<p class="esm-gs-hint"><?php esc_html_e( 'At least 8 characters, with a letter and a number.', 'ecommerce-saas-manager' ); ?></p>
								<p class="esm-gs-error" data-error-for="password" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-password2"><?php esc_html_e( 'Confirm password', 'ecommerce-saas-manager' ); ?></label>
								<input type="password" id="<?php echo esc_attr( $uid ); ?>-password2" name="password_confirm" autocomplete="new-password" required>
								<p class="esm-gs-error" data-error-for="password_confirm" hidden></p>
							</div>
						</fieldset>

						<!-- Step 2: Website -->
						<fieldset class="esm-gs-step" data-gs-step="2" hidden>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-business"><?php esc_html_e( 'Business name', 'ecommerce-saas-manager' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $uid ); ?>-business" name="business_name" autocomplete="organization" required>
								<p class="esm-gs-error" data-error-for="business_name" hidden></p>
							</div>
							<div class="esm-gs-row">
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-type"><?php esc_html_e( 'Website type', 'ecommerce-saas-manager' ); ?></label>
									<select id="<?php echo esc_attr( $uid ); ?>-type" name="website_type_id" data-gs-type required>
										<option value=""><?php esc_html_e( 'Loading…', 'ecommerce-saas-manager' ); ?></option>
									</select>
									<p class="esm-gs-error" data-error-for="website_type" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-category"><?php esc_html_e( 'Business category', 'ecommerce-saas-manager' ); ?></label>
									<select id="<?php echo esc_attr( $uid ); ?>-category" name="business_category_id" data-gs-category required>
										<option value=""><?php esc_html_e( 'Choose type first', 'ecommerce-saas-manager' ); ?></option>
									</select>
									<p class="esm-gs-error" data-error-for="business_category" hidden></p>
								</div>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-template"><?php esc_html_e( 'Design template', 'ecommerce-saas-manager' ); ?></label>
								<select id="<?php echo esc_attr( $uid ); ?>-template" name="template_slug" data-gs-template>
									<option value=""><?php esc_html_e( 'Auto — best design for my category', 'ecommerce-saas-manager' ); ?></option>
								</select>
								<p class="esm-gs-error" data-error-for="template_slug" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-subdomain"><?php esc_html_e( 'Store web address', 'ecommerce-saas-manager' ); ?></label>
								<div class="esm-gs-subdomain">
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-subdomain" name="subdomain" data-gs-subdomain autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="mystore" required>
									<span class="esm-gs-suffix" data-gs-suffix><?php echo esc_html( $network ? '.' . $network->domain : '' ); ?></span>
								</div>
								<p class="esm-gs-hint" data-gs-subdomain-status aria-live="polite"></p>
								<p class="esm-gs-error" data-error-for="subdomain" hidden></p>
							</div>
							<div class="esm-gs-row">
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-country"><?php esc_html_e( 'Country', 'ecommerce-saas-manager' ); ?></label>
									<select id="<?php echo esc_attr( $uid ); ?>-country" name="country">
										<?php foreach ( $this->countries() as $code => $label ) : ?>
											<option value="<?php echo esc_attr( $code ); ?>" <?php selected( 'US', $code ); ?>><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="esm-gs-error" data-error-for="country" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-city"><?php esc_html_e( 'City', 'ecommerce-saas-manager' ); ?></label>
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-city" name="city" autocomplete="address-level2">
								</div>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-phone"><?php esc_html_e( 'Phone (optional)', 'ecommerce-saas-manager' ); ?></label>
								<input type="tel" id="<?php echo esc_attr( $uid ); ?>-phone" name="phone" autocomplete="tel">
							</div>
						</fieldset>

						<!-- Step 3: Plan -->
						<fieldset class="esm-gs-step" data-gs-step="3" hidden>
							<div class="esm-gs-cycle" role="group" aria-label="<?php esc_attr_e( 'Billing cycle', 'ecommerce-saas-manager' ); ?>">
								<button type="button" class="is-active" data-gs-cycle="monthly"><?php esc_html_e( 'Monthly', 'ecommerce-saas-manager' ); ?></button>
								<button type="button" data-gs-cycle="yearly"><?php esc_html_e( 'Yearly', 'ecommerce-saas-manager' ); ?></button>
							</div>
							<div class="esm-gs-plans" data-gs-plans></div>
							<p class="esm-gs-error" data-error-for="plan_slug" hidden></p>
						</fieldset>

						<!-- Step 4: Review + create -->
						<fieldset class="esm-gs-step" data-gs-step="4" hidden>
							<div class="esm-gs-review" data-gs-review></div>
							<p class="esm-gs-muted"><?php esc_html_e( 'We will create your account, start your trial and generate your store with sample products. You can change everything later.', 'ecommerce-saas-manager' ); ?></p>
						</fieldset>

						<div class="esm-gs-nav">
							<button type="button" class="esm-gs-btn esm-gs-btn-ghost" data-gs-back hidden><?php esc_html_e( 'Back', 'ecommerce-saas-manager' ); ?></button>
							<button type="button" class="esm-gs-btn esm-gs-btn-primary" data-gs-next><?php esc_html_e( 'Continue', 'ecommerce-saas-manager' ); ?></button>
							<button type="submit" class="esm-gs-btn esm-gs-btn-primary" data-gs-create hidden><?php esc_html_e( 'Create my store', 'ecommerce-saas-manager' ); ?></button>
						</div>
						<p class="esm-gs-switch">
							<?php esc_html_e( 'Already have an account?', 'ecommerce-saas-manager' ); ?>
							<button type="button" class="esm-gs-switch-btn" data-gs-tab="login"><?php esc_html_e( 'Log in', 'ecommerce-saas-manager' ); ?></button>
						</p>
					</form>

					<!-- Progress / result -->
					<div class="esm-gs-panel" data-gs-panel="progress" hidden>
						<h3 data-gs-progress-title><?php esc_html_e( 'Building your store…', 'ecommerce-saas-manager' ); ?></h3>
						<div class="esm-gs-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" data-gs-progressbar>
							<div class="esm-gs-progress-bar" data-gs-progress-fill></div>
						</div>
						<p class="esm-gs-progress-label" data-gs-progress-label aria-live="polite"><?php esc_html_e( 'Starting…', 'ecommerce-saas-manager' ); ?></p>
						<div data-gs-result></div>
					</div>

					<noscript>
						<p class="esm-gs-muted"><?php esc_html_e( 'Please enable JavaScript to create your store, or contact support for help.', 'ecommerce-saas-manager' ); ?></p>
					</noscript>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}
}
