<?php
/**
 * [saas_get_started] shortcode: public Get Started page section.
 *
 * Public page: left info panel + right card with ONLY the big
 * "Continue with Google" button (no username/password login or
 * register form — anti-spam). After Google sign-in the owner lands
 * on the dashboard, or Add Website onboarding when they have no
 * store yet. The onboarding wizard below is used only embedded in
 * the signed-in owner dashboard (Add Website).
 *
 * Page setup: create a page (e.g. /get-started/) containing
 * [saas_get_started].
 *
 * @package EcommerceSaasManager\Modules\OwnerAuth
 */

namespace EcommerceSaasManager\Modules\OwnerAuth;

use EcommerceSaasManager\Modules\Authentication\Google\GoogleAuthService;
use EcommerceSaasManager\Modules\Design\ColorPatterns;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get Started shortcode.
 */
class GetStartedShortcode {

	/** @var OwnerAuthService|null */
	private $owner_auth;

	/** @var GoogleAuthService|null */
	private $google_auth;

	/** @var bool Embedded dashboard Add Website mode. */
	private $add_mode = false;

	/** @var string Back link (My Websites) in add mode. */
	private $back_url = '';

	/**
	 * Constructor.
	 *
	 * @param OwnerAuthService|null  $owner_auth Owner auth service (add-website context).
	 * @param GoogleAuthService|null $google_auth Google sign-in (button + errors).
	 */
	public function __construct( $owner_auth = null, $google_auth = null ) {
		$this->owner_auth  = $owner_auth;
		$this->google_auth = $google_auth;
	}

	/**
	 * "Continue with Google" button + divider ('' when Google
	 * sign-in is not configured in Settings > Authentication).
	 *
	 * @return string HTML.
	 */
	private function google_button() {
		if ( $this->add_mode || ! $this->google_auth ) {
			return '';
		}
		return $this->google_auth->button_html( 'owner' );
	}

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
		add_action( 'template_redirect', array( $this, 'hide_page_heading' ) );
		// Onboarding draft autosave (v1.20.208): resume where left.
		add_action( 'wp_ajax_esm_onboarding_draft_save', array( $this, 'ajax_draft_save' ) );
		add_action( 'wp_ajax_esm_onboarding_draft_clear', array( $this, 'ajax_draft_clear' ) );
	}

	/** User-meta key for the saved onboarding draft. */
	const DRAFT_META_KEY = 'esm_onboarding_draft';

	/** Saved draft for the current user (array) or null. */
	private function saved_draft() {
		if ( ! is_user_logged_in() ) { return null; }
		$raw = get_user_meta( get_current_user_id(), self::DRAFT_META_KEY, true );
		$draft = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		return is_array( $draft ) && ! empty( $draft['fields'] ) ? $draft : null;
	}

	/** AJAX: save onboarding draft to user meta (logged-in only). */
	public function ajax_draft_save() {
		check_ajax_referer( 'esm_onboarding_draft', 'nonce' );
		if ( ! is_user_logged_in() ) { wp_send_json_error( array(), 401 ); }
		$raw = isset( $_POST['draft'] ) ? wp_unslash( $_POST['draft'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- JSON validated below.
		if ( ! is_string( $raw ) || strlen( $raw ) > 65536 ) { wp_send_json_error( array(), 400 ); }
		$draft = json_decode( $raw, true );
		if ( ! is_array( $draft ) || empty( $draft['fields'] ) || ! is_array( $draft['fields'] ) ) { wp_send_json_error( array(), 400 ); }
		// Never store secrets or the logo data URL server-side.
		unset( $draft['fields']['password'], $draft['fields']['password_confirm'], $draft['fields']['business_logo_data'] );
		if ( ! empty( $draft['ownProducts'] ) && is_array( $draft['ownProducts'] ) ) {
			foreach ( $draft['ownProducts'] as &$own_product ) {
				if ( is_array( $own_product ) ) { unset( $own_product['image_data'] ); }
			}
			unset( $own_product );
		}
		update_user_meta( get_current_user_id(), self::DRAFT_META_KEY, wp_json_encode( $draft ) );
		wp_send_json_success();
	}

	/** AJAX: clear the saved onboarding draft (store created / start over). */
	public function ajax_draft_clear() {
		check_ajax_referer( 'esm_onboarding_draft', 'nonce' );
		if ( is_user_logged_in() ) {
			delete_user_meta( get_current_user_id(), self::DRAFT_META_KEY );
		}
		wp_send_json_success();
	}

	/**
	 * The Get Started panel carries its own heading, so the theme
	 * page title ("Get Started") above it is removed (v1.20.120),
	 * and the panel is full width with no top/bottom padding (v1.20.121).
	 * Belt-and-suspenders with the theme, which also skips it.
	 */
	public function hide_page_heading() {
		if ( ! is_page( 'get-started' ) ) {
			return;
		}
		add_filter( 'body_class', static function ( $classes ) {
			$classes[] = 'esm-get-started-page';
			return $classes;
		} );
		add_action( 'wp_head', static function () {
			// No page title, inside content wrapper, margin above/below, footer not touched (v1.20.123).
			echo '<style>.esm-get-started-page .page-header{display:none!important}.esm-get-started-page .page-wrap{padding:36px 0!important}.esm-get-started-page .entry-content>p{margin:0!important}</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static CSS.
		} );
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
	 * Public Get Started: left info + right ONLY Google sign-in.
	 * No username/password form, no sign-up/log-in links (anti-spam).
	 * When Google sign-in is disabled/unconfigured, show an honest
	 * unavailable notice — never a password fallback.
	 *
	 * @param string $uid Unique element ID.
	 * @return string HTML.
	 */
	private function render_public_google( $uid ) {
		wp_enqueue_style( 'esm-get-started' );
		wp_enqueue_script( 'esm-get-started' );
		$site_name = get_bloginfo( 'name' );
		if ( in_array( strtolower( trim( (string) $site_name ) ), array( 'myecommercey', 'myecommercey.com', '' ), true ) ) { $site_name = 'Shopeyai'; }
		$button    = $this->google_auth ? $this->google_auth->button_html( 'owner' ) : '';
		if ( '' !== $button ) {
			// Google button on top, agreement checkbox below it (user
			// 2026-12-15); the checkbox must be ticked before Google
			// connect is enabled (get-started.js toggles it).
			$button = str_replace(
				'class="esm-google-btn"',
				'class="esm-google-btn is-disabled" data-gs-google-connect aria-disabled="true" tabindex="-1"',
				$button
			);
		}
		$error     = isset( $_GET['esm_google_error'] ) ? sanitize_key( wp_unslash( $_GET['esm_google_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice code.

		ob_start();
		?>
		<section class="esm-gs esm-gs-google-only" id="<?php echo esc_attr( $uid ); ?>">
			<div class="esm-gs-grid">
				<aside class="esm-gs-info">
					<p class="esm-gs-brand"><?php echo esc_html( $site_name ); ?></p>
					<h2 class="esm-gs-headline"><?php esc_html_e( 'Your ecommerce website, ready in minutes.', 'ecommerce-saas-manager' ); ?></h2>
					<p class="esm-gs-sub"><?php esc_html_e( 'Sign in with Google and we build your store for you — design, products, checkout and all.', 'ecommerce-saas-manager' ); ?></p>
					<ul class="esm-gs-benefits">
						<li><?php esc_html_e( 'Ready-made design for your business category', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'Sample products included — just replace with yours', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'No coding, no plugins to install, no hosting to manage', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( '1 month free trial on Starter, Professional and Business — no permanent free plan', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'Edit everything yourself with the visual builder', 'ecommerce-saas-manager' ); ?></li>
					</ul>
					<p class="esm-gs-trust"><?php esc_html_e( 'No payment or credit card needed during your 1 month free trial. No automatic charge without your authorization. Upgrade or downgrade anytime.', 'ecommerce-saas-manager' ); ?></p>
				</aside>

				<div class="esm-gs-card esm-gs-google-card">
					<h3 class="esm-gs-form-title"><?php esc_html_e( 'Sign in to get started', 'ecommerce-saas-manager' ); ?></h3>
					<p class="esm-gs-form-sub"><?php esc_html_e( 'New here or already have a store — one Google sign-in takes you straight in. No username or password to create.', 'ecommerce-saas-manager' ); ?></p>
					<?php if ( '' !== $error ) : ?>
						<div class="esm-gs-alert is-error" role="alert"><?php echo esc_html( GoogleAuthService::error_message( $error ) ); ?></div>
					<?php endif; ?>
					<?php if ( '' !== $button ) : ?>
						<div data-gs-google-agreement>
							<?php echo $button; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html escapes its URL/text. ?>
							<label class="esm-gs-agreement" for="<?php echo esc_attr( $uid ); ?>-agreement">
								<input type="checkbox" id="<?php echo esc_attr( $uid ); ?>-agreement" data-gs-agreement required aria-describedby="<?php echo esc_attr( $uid ); ?>-agreement-error">
								<span>
									<?php esc_html_e( 'I agree to the', 'ecommerce-saas-manager' ); ?>
									<a href="<?php echo esc_url( home_url( '/terms-of-service/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms of Service', 'ecommerce-saas-manager' ); ?></a>,
									<a href="<?php echo esc_url( home_url( '/privacy-policy/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy Policy', 'ecommerce-saas-manager' ); ?></a>
									<?php esc_html_e( 'and', 'ecommerce-saas-manager' ); ?>
									<a href="<?php echo esc_url( home_url( '/disclaimer/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Disclaimer', 'ecommerce-saas-manager' ); ?></a>.
								</span>
							</label>
							<p class="esm-gs-agreement-error" id="<?php echo esc_attr( $uid ); ?>-agreement-error" data-gs-agreement-error role="alert" hidden><?php esc_html_e( 'Please agree to the Terms of Service, Privacy Policy and Disclaimer before continuing with Google.', 'ecommerce-saas-manager' ); ?></p>
						</div>
						<p class="esm-gs-google-note"><?php esc_html_e( 'After sign-in you go to your dashboard. If you do not have a website yet, Add Website onboarding opens automatically.', 'ecommerce-saas-manager' ); ?></p>
					<?php else : ?>
						<div class="esm-gs-alert is-error" role="alert"><?php esc_html_e( 'Google sign-in is not available right now. Please try again later or contact support.', 'ecommerce-saas-manager' ); ?></div>
					<?php endif; ?>
				</div>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render the onboarding wizard embedded in the owner dashboard
	 * (Add Website): Website -> Store Setup -> Plan -> Create, no
	 * Account step, owner prefilled. Sidebar/topbar stay (dashboard
	 * shell renders around this).
	 *
	 * @param string $back_url My Websites URL for the back link.
	 * @return string HTML.
	 */
	public function render_add_website( $back_url ) {
		$this->add_mode = true;
		$this->back_url = (string) $back_url;
		$html           = $this->render();
		$this->add_mode = false;
		$this->back_url = '';
		return $html;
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

		if ( ! $this->add_mode ) {
			return $this->render_public_google( $uid );
		}

		wp_enqueue_style( 'esm-get-started' );
		wp_enqueue_script( 'esm-get-started' );

		$network = function_exists( 'get_network' ) ? get_network() : null;
		$context = $this->add_mode && $this->owner_auth ? $this->owner_auth->add_website_context() : null;
		// Personalized chat greeting: signed-in user's first name
		// (first_name meta, else first word of display name).
		$first_name = '';
		if ( is_user_logged_in() ) {
			$current_user = wp_get_current_user();
			$first_name   = trim( (string) $current_user->first_name );
			if ( '' === $first_name ) {
				$display_parts = preg_split( '/\s+/', trim( (string) $current_user->display_name ) );
				$first_name    = $display_parts ? (string) $display_parts[0] : '';
			}
		}
		$config  = array(
			'restBase'        => esc_url_raw( rest_url( 'saas/v1' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'loggedIn'        => is_user_logged_in(),
			'firstName'       => $first_name,
			'subdomainSuffix' => $network ? '.' . $network->domain : '',
			'siteName'        => ( in_array( strtolower( trim( (string) get_bloginfo( 'name' ) ) ), array( 'myecommercey', 'myecommercey.com', '' ), true ) ? 'Shopeyai' : get_bloginfo( 'name' ) ),
			'forgotUrl'       => wp_lostpassword_url(),
			'homeUrl'         => home_url( '/' ),
			'mode'            => $this->add_mode ? 'add-website' : 'register',
			'owner'           => $context ? $context['owner'] : null,
			'addContext'      => $context,
			'websitesUrl'     => $this->add_mode ? $this->back_url : '',
			// Optional AI chat assist (v1.20.196): only a boolean
			// + nonce reach the browser, never a key. Structured
			// keyword flow stays primary; AI runs only when a
			// provider is enabled with a key in Settings >
			// AI Integrations (DeepSeek default).
			'aiEnabled'       => class_exists( 'EcommerceSaasManager\\Modules\\Integrations\\AiIntegrations' )
				&& ( new \EcommerceSaasManager\Modules\Integrations\AiIntegrations() )->is_ai_enabled(),
			'aiAjaxUrl'       => admin_url( 'admin-ajax.php' ),
			'aiNonce'         => wp_create_nonce( 'esm_ai_onboarding' ),
			// Onboarding draft autosave/resume (v1.20.208).
			'draft'           => $this->saved_draft(),
			'draftNonce'      => wp_create_nonce( 'esm_onboarding_draft' ),
		);
		wp_add_inline_script(
			'esm-get-started',
			'window.esmGetStartedConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);

		$site_name = get_bloginfo( 'name' );
		if ( in_array( strtolower( trim( (string) $site_name ) ), array( 'myecommercey', 'myecommercey.com', '' ), true ) ) { $site_name = 'Shopeyai'; }

		ob_start();
		?>
		<section class="esm-gs<?php echo $this->add_mode ? ' esm-gs-embedded' : ''; ?>" id="<?php echo esc_attr( $uid ); ?>" data-esm-get-started>
			<div class="esm-gs-grid">
				<?php if ( ! $this->add_mode ) : ?>
				<aside class="esm-gs-info">
					<p class="esm-gs-brand"><?php echo esc_html( $site_name ); ?></p>
					<h2 class="esm-gs-headline"><?php esc_html_e( 'Your ecommerce website, ready in minutes.', 'ecommerce-saas-manager' ); ?></h2>
					<p class="esm-gs-sub"><?php esc_html_e( 'Tell us about your business and we build your store for you — design, products, checkout and all.', 'ecommerce-saas-manager' ); ?></p>
					<ul class="esm-gs-benefits">
						<li><?php esc_html_e( 'Ready-made design for your business category', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'Sample products included — just replace with yours', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'No coding, no plugins to install, no hosting to manage', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( '1 month free trial on Starter, Professional and Business — no permanent free plan', 'ecommerce-saas-manager' ); ?></li>
						<li><?php esc_html_e( 'Edit everything yourself with the visual builder', 'ecommerce-saas-manager' ); ?></li>
					</ul>
					<div class="esm-gs-mini-plans" data-gs-mini-plans aria-label="<?php esc_attr_e( 'Plan prices', 'ecommerce-saas-manager' ); ?>"></div>
					<p class="esm-gs-trust"><?php esc_html_e( 'No payment or credit card needed during your 1 month free trial. No automatic charge without your authorization. Upgrade or downgrade anytime.', 'ecommerce-saas-manager' ); ?></p>
				</aside>
				<?php endif; ?>

				<div class="esm-gs-card">

					<div class="esm-gs-alert" data-gs-alert role="alert" hidden></div>
					<?php
					$esm_google_error = isset( $_GET['esm_google_error'] ) ? sanitize_key( wp_unslash( $_GET['esm_google_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice code.
					if ( '' !== $esm_google_error && ! $this->add_mode ) :
						?>
						<div class="esm-gs-alert is-error" role="alert"><?php echo esc_html( GoogleAuthService::error_message( $esm_google_error ) ); ?></div>
					<?php endif; ?>

					<?php if ( ! $this->add_mode ) : ?>
					<!-- Login -->
					<form class="esm-gs-panel" data-gs-panel="login" novalidate hidden>
						<h3 class="esm-gs-form-title"><?php esc_html_e( 'Welcome back', 'ecommerce-saas-manager' ); ?></h3>
						<p class="esm-gs-form-sub"><?php esc_html_e( 'Log in to manage your ecommerce website.', 'ecommerce-saas-manager' ); ?></p>
						<?php echo $this->google_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html escapes its URL/text. ?>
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
						<label class="esm-gs-method">
							<input type="checkbox" name="remember" value="1">
							<span><?php esc_html_e( 'Remember me', 'ecommerce-saas-manager' ); ?></span>
						</label>
						<button type="submit" class="esm-gs-btn esm-gs-btn-primary esm-gs-btn-block" data-gs-login-submit><?php esc_html_e( 'Log in to my store', 'ecommerce-saas-manager' ); ?></button>
						<p class="esm-gs-switch">
							<button type="button" class="esm-gs-switch-btn" data-gs-tab="register"><?php esc_html_e( 'Sign up', 'ecommerce-saas-manager' ); ?></button>
							<span aria-hidden="true">·</span>
							<a href="<?php echo esc_url( wp_lostpassword_url() ); ?>"><?php esc_html_e( 'Forgot password?', 'ecommerce-saas-manager' ); ?></a>
						</p>
					</form>
					<?php endif; ?>

					<!-- Register wizard -->
					<form class="esm-gs-panel" data-gs-panel="register" novalidate>
						<?php if ( ! $this->add_mode ) : ?>
						<h3 class="esm-gs-form-title"><?php esc_html_e( 'Create your ecommerce website', 'ecommerce-saas-manager' ); ?></h3>
						<p class="esm-gs-form-sub"><?php esc_html_e( '1 month free trial. No payment or credit card needed.', 'ecommerce-saas-manager' ); ?></p>
						<?php endif; ?>

						<?php if ( ! $this->add_mode ) : ?>
						<!-- Step 1: Account -->
						<fieldset class="esm-gs-step esm-gs-panel-current" data-gs-step="1">
							<?php echo $this->google_button(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- button_html escapes its URL/text. ?>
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
						<?php endif; ?>

						<!-- Step 2: Website -->
						<fieldset class="esm-gs-step<?php echo $this->add_mode ? ' esm-gs-panel-current' : ' esm-gs-panel-hidden'; ?>" data-gs-step="2"<?php echo $this->add_mode ? '' : ' hidden style="display:none!important"'; ?>>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-business"><?php esc_html_e( 'Business name', 'ecommerce-saas-manager' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $uid ); ?>-business" name="business_name" autocomplete="organization" required>
								<p class="esm-gs-error" data-error-for="business_name" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-logo"><?php esc_html_e( 'Business logo (optional)', 'ecommerce-saas-manager' ); ?></label>
								<input type="file" id="<?php echo esc_attr( $uid ); ?>-logo" name="business_logo_file" accept="image/png,image/jpeg,image/webp,image/gif" data-gs-logo-file>
								<input type="hidden" name="business_logo_data" data-gs-logo-data>
								<input type="hidden" name="business_logo_name" data-gs-logo-name>
								<p data-gs-logo-preview-wrap hidden><img data-gs-logo-preview alt="" style="max-width:220px;max-height:80px;width:auto;height:auto"></p>
								<button type="button" class="esm-gs-btn esm-gs-btn-ghost" data-gs-logo-remove hidden><?php esc_html_e( 'Remove logo', 'ecommerce-saas-manager' ); ?></button>
								<p class="esm-gs-hint"><?php esc_html_e( 'PNG, JPG, WebP or GIF up to 2 MB. No logo? We use your business name as a text logo in the header.', 'ecommerce-saas-manager' ); ?></p>
								<p class="esm-gs-error" data-error-for="business_logo" hidden></p>
							</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-type"><?php esc_html_e( 'Website type', 'ecommerce-saas-manager' ); ?></label>
									<select id="<?php echo esc_attr( $uid ); ?>-type" name="website_type_id" data-gs-type required>
										<option value=""><?php esc_html_e( 'Loading…', 'ecommerce-saas-manager' ); ?></option>
									</select>
									<p class="esm-gs-error" data-error-for="website_type" hidden></p>
								</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-subtype"><?php esc_html_e( 'Website subtype', 'ecommerce-saas-manager' ); ?></label>
								<select id="<?php echo esc_attr( $uid ); ?>-subtype" name="website_subtype_id" data-gs-subtype required disabled>
									<option value=""><?php esc_html_e( 'Select website type first', 'ecommerce-saas-manager' ); ?></option>
								</select>
								<p class="esm-gs-hint" data-gs-subtype-hint><?php esc_html_e( 'Designs, sample products and categories adjust to your subtype.', 'ecommerce-saas-manager' ); ?></p>
								<p class="esm-gs-error" data-error-for="website_subtype" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-template"><?php esc_html_e( 'Design template', 'ecommerce-saas-manager' ); ?></label>
								<select id="<?php echo esc_attr( $uid ); ?>-template" name="template_slug" data-gs-template>
									<option value=""><?php esc_html_e( 'Select design template', 'ecommerce-saas-manager' ); ?></option>
								</select>
								<div class="esm-gs-template-cards" data-gs-template-cards role="radiogroup" aria-label="<?php esc_attr_e( 'Design template previews', 'ecommerce-saas-manager' ); ?>"></div>
								<div class="esm-gs-template-notice" data-gs-template-notice hidden></div>
								<p class="esm-gs-error" data-error-for="template_slug" hidden></p>
							</div>
							<p class="esm-gs-group-label"><?php esc_html_e( 'Color pattern', 'ecommerce-saas-manager' ); ?></p>
							<p class="esm-gs-hint"><?php esc_html_e( 'Pick your store colors. We apply them to your header, hero banner, buttons and sections.', 'ecommerce-saas-manager' ); ?></p>
							<p class="esm-gs-error" data-error-for="color_pattern" hidden></p>
							<div class="esm-gs-patterns" role="radiogroup" aria-label="<?php esc_attr_e( 'Color pattern', 'ecommerce-saas-manager' ); ?>">
								<?php foreach ( ColorPatterns::all() as $pattern_slug => $pattern ) : ?>
									<label class="esm-gs-pattern">
										<input type="radio" name="color_pattern" value="<?php echo esc_attr( $pattern_slug ); ?>" data-gs-pattern-name="<?php echo esc_attr( $pattern['name'] ); ?>">
										<span class="esm-gs-pattern-swatches" aria-hidden="true">
											<?php foreach ( array( 'primary', 'secondary', 'accent', 'background' ) as $swatch ) : ?>
												<span class="esm-gs-pattern-swatch" style="background:<?php echo esc_attr( $pattern['palette'][ $swatch ] ); ?>"></span>
											<?php endforeach; ?>
										</span>
										<span class="esm-gs-pattern-name"><?php echo esc_html( $pattern['name'] ); ?></span>
									</label>
								<?php endforeach; ?>
								<label class="esm-gs-pattern esm-gs-pattern-custom">
									<input type="radio" name="color_pattern" value="custom" data-gs-pattern-name="<?php esc_attr_e( 'Custom colors', 'ecommerce-saas-manager' ); ?>">
									<span class="esm-gs-pattern-swatches" aria-hidden="true"><span class="esm-gs-pattern-swatch" data-gs-custom-swatch="primary" style="background:#ffffff"></span><span class="esm-gs-pattern-swatch" data-gs-custom-swatch="secondary" style="background:#ffffff"></span></span>
									<span class="esm-gs-pattern-name"><?php esc_html_e( 'Custom colors', 'ecommerce-saas-manager' ); ?></span>
								</label>
							</div>
							<div class="esm-gs-custom-colors" data-gs-custom-colors hidden>
								<p class="esm-gs-hint"><?php esc_html_e( 'What are your colors? Fill your Primary color and Secondary color — we apply these exact colors when your website is generated.', 'ecommerce-saas-manager' ); ?></p>
								<div class="esm-gs-custom-color-row">
									<label for="<?php echo esc_attr( $uid ); ?>-primary-color"><?php esc_html_e( 'Primary color', 'ecommerce-saas-manager' ); ?></label>
									<input type="color" data-gs-color-picker="primary_color" value="#0866f5" aria-label="<?php esc_attr_e( 'Primary color picker', 'ecommerce-saas-manager' ); ?>">
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-primary-color" name="primary_color" data-gs-color-hex="primary_color" placeholder="#0866F5" maxlength="7" autocomplete="off" spellcheck="false">
								</div>
								<div class="esm-gs-custom-color-row">
									<label for="<?php echo esc_attr( $uid ); ?>-secondary-color"><?php esc_html_e( 'Secondary color', 'ecommerce-saas-manager' ); ?></label>
									<input type="color" data-gs-color-picker="secondary_color" value="#09285d" aria-label="<?php esc_attr_e( 'Secondary color picker', 'ecommerce-saas-manager' ); ?>">
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-secondary-color" name="secondary_color" data-gs-color-hex="secondary_color" placeholder="#09285D" maxlength="7" autocomplete="off" spellcheck="false">
								</div>
								<p class="esm-gs-error" data-error-for="custom_colors" hidden></p>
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
							<div class="esm-gs-subcard"><p class="esm-gs-group-label"><?php esc_html_e( 'Business address', 'ecommerce-saas-manager' ); ?></p>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-address"><?php esc_html_e( 'Street address', 'ecommerce-saas-manager' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $uid ); ?>-address" name="address" autocomplete="street-address" placeholder="<?php esc_attr_e( '123 Main Street', 'ecommerce-saas-manager' ); ?>" required>
								<p class="esm-gs-error" data-error-for="address" hidden></p>
							</div>
							<div class="esm-gs-row">
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-city"><?php esc_html_e( 'City', 'ecommerce-saas-manager' ); ?></label>
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-city" name="city" autocomplete="address-level2" required>
									<p class="esm-gs-error" data-error-for="city" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-state"><?php esc_html_e( 'State / Province', 'ecommerce-saas-manager' ); ?></label>
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-state" name="state" autocomplete="address-level1" placeholder="<?php esc_attr_e( 'CA', 'ecommerce-saas-manager' ); ?>" required>
									<p class="esm-gs-error" data-error-for="state" hidden></p>
								</div>
							</div>
							<div class="esm-gs-row">
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-postcode"><?php esc_html_e( 'ZIP / Postal code', 'ecommerce-saas-manager' ); ?></label>
									<input type="text" id="<?php echo esc_attr( $uid ); ?>-postcode" name="postcode" autocomplete="postal-code" required>
									<p class="esm-gs-error" data-error-for="postcode" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-country"><?php esc_html_e( 'Country', 'ecommerce-saas-manager' ); ?></label>
									<select id="<?php echo esc_attr( $uid ); ?>-country" name="country" autocomplete="country" required>
											<option value=""><?php esc_html_e( 'Select country', 'ecommerce-saas-manager' ); ?></option>
										<?php foreach ( $this->countries() as $code => $label ) : ?>
											<option value="<?php echo esc_attr( $code ); ?>"><?php echo esc_html( $label ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="esm-gs-error" data-error-for="country" hidden></p>
								</div>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-phone"><?php esc_html_e( 'Phone', 'ecommerce-saas-manager' ); ?></label>
								<input type="tel" id="<?php echo esc_attr( $uid ); ?>-phone" name="phone" autocomplete="tel" inputmode="tel" maxlength="24" placeholder="<?php esc_attr_e( '(626) 555-0100', 'ecommerce-saas-manager' ); ?>" value="<?php echo esc_attr( $context ? $context['phone'] : '' ); ?>" required>
								<p class="esm-gs-hint" data-gs-phone-hint><?php echo esc_html( PhoneNumber::hint( 'US' ) ); ?></p>
								<p class="esm-gs-error" data-error-for="phone" hidden></p>
							</div>
							</div>
							<div class="esm-gs-subcard"><p class="esm-gs-group-label"><?php esc_html_e( 'Social media links (optional)', 'ecommerce-saas-manager' ); ?></p>
							<p class="esm-gs-hint"><?php esc_html_e( 'Shown as icons in your store header and footer. Leave blank to skip.', 'ecommerce-saas-manager' ); ?></p>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-facebook">Facebook (optional)</label>
									<input type="url" id="<?php echo esc_attr( $uid ); ?>-facebook" name="facebook_url" inputmode="url" placeholder="https://facebook.com/yourpage">
									<p class="esm-gs-error" data-error-for="facebook_url" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-instagram">Instagram (optional)</label>
									<input type="url" id="<?php echo esc_attr( $uid ); ?>-instagram" name="instagram_url" inputmode="url" placeholder="https://instagram.com/yourpage">
									<p class="esm-gs-error" data-error-for="instagram_url" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-x">X (optional)</label>
									<input type="url" id="<?php echo esc_attr( $uid ); ?>-x" name="x_url" inputmode="url" placeholder="https://x.com/yourpage">
									<p class="esm-gs-error" data-error-for="x_url" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-tiktok">TikTok (optional)</label>
									<input type="url" id="<?php echo esc_attr( $uid ); ?>-tiktok" name="tiktok_url" inputmode="url" placeholder="https://tiktok.com/@yourpage">
									<p class="esm-gs-error" data-error-for="tiktok_url" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-youtube">YouTube (optional)</label>
									<input type="url" id="<?php echo esc_attr( $uid ); ?>-youtube" name="youtube_url" inputmode="url" placeholder="https://youtube.com/@yourchannel">
									<p class="esm-gs-error" data-error-for="youtube_url" hidden></p>
								</div>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-linkedin">LinkedIn (optional)</label>
									<input type="url" id="<?php echo esc_attr( $uid ); ?>-linkedin" name="linkedin_url" inputmode="url" placeholder="https://linkedin.com/company/yourpage">
									<p class="esm-gs-error" data-error-for="linkedin_url" hidden></p>
								</div>
							</div>
						</fieldset>

						<!-- Step 3: Store setup -->
						<fieldset class="esm-gs-step esm-gs-panel-hidden" data-gs-step="3" hidden style="display:none!important">
							<p class="esm-gs-group-label"><?php esc_html_e( 'Your products', 'ecommerce-saas-manager' ); ?></p>
							<p class="esm-gs-error" data-error-for="products_mode" hidden></p>
							<label class="esm-gs-method">
								<input type="radio" name="products_mode" value="sample">
								<span><strong><?php esc_html_e( 'Start with sample products', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'We add demo products for your category. Replace them with yours later.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<label class="esm-gs-method">
								<input type="radio" name="products_mode" value="import">
								<span><strong><?php esc_html_e( 'Import my products (CSV)', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Upload your product list now, or import later from your store admin.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<div class="esm-gs-subfield" data-gs-import hidden>
								<p class="esm-gs-muted">
									<?php esc_html_e( 'Required columns: Name, Category, Price. Optional: Description, SKU, Stock.', 'ecommerce-saas-manager' ); ?>
									<button type="button" class="esm-gs-switch-btn" data-gs-csv-template><?php esc_html_e( 'Download CSV format', 'ecommerce-saas-manager' ); ?></button>
								</p>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-csv"><?php esc_html_e( 'Upload products CSV', 'ecommerce-saas-manager' ); ?></label>
									<input type="file" id="<?php echo esc_attr( $uid ); ?>-csv" accept=".csv,text/csv" data-gs-csv-file>
									<p class="esm-gs-hint" data-gs-csv-status aria-live="polite"></p>
									<p class="esm-gs-error" data-error-for="import_products" hidden></p>
								</div>
								<div data-gs-csv-mapping hidden>
									<p class="esm-gs-group-label"><?php esc_html_e( 'Match your columns', 'ecommerce-saas-manager' ); ?></p>
									<div class="esm-gs-row">
										<div class="esm-gs-field">
											<label><?php esc_html_e( 'Name *', 'ecommerce-saas-manager' ); ?></label>
											<select data-gs-map="name"></select>
										</div>
										<div class="esm-gs-field">
											<label><?php esc_html_e( 'Category *', 'ecommerce-saas-manager' ); ?></label>
											<select data-gs-map="category"></select>
										</div>
										<div class="esm-gs-field">
											<label><?php esc_html_e( 'Price *', 'ecommerce-saas-manager' ); ?></label>
											<select data-gs-map="price"></select>
										</div>
									</div>
									<div class="esm-gs-row">
										<div class="esm-gs-field">
											<label><?php esc_html_e( 'Description', 'ecommerce-saas-manager' ); ?></label>
											<select data-gs-map="description"></select>
										</div>
										<div class="esm-gs-field">
											<label><?php esc_html_e( 'SKU', 'ecommerce-saas-manager' ); ?></label>
											<select data-gs-map="sku"></select>
										</div>
										<div class="esm-gs-field">
											<label><?php esc_html_e( 'Stock', 'ecommerce-saas-manager' ); ?></label>
											<select data-gs-map="stock"></select>
										</div>
									</div>
									<div class="esm-gs-csv-preview" data-gs-csv-preview></div>
								</div>
							</div>
							<label class="esm-gs-method">
								<input type="radio" name="products_mode" value="create" data-gs-products-create>
								<span><strong><?php esc_html_e( 'Create my products now', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Add your own products now — add as many rows as you like.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<div class="esm-gs-subfield esm-gs-own-products" data-gs-first-product hidden>
								<div data-gs-own-product-rows></div>
								<datalist id="<?php echo esc_attr( $uid ); ?>-product-category-list" data-gs-product-category-list></datalist>
								<template data-gs-own-product-template>
									<article class="esm-gs-product-row" data-gs-own-product-row>
										<div class="esm-gs-product-row-head">
											<strong data-gs-own-product-title><?php esc_html_e( 'Product', 'ecommerce-saas-manager' ); ?></strong>
											<button type="button" class="esm-gs-product-remove" data-gs-own-product-remove><?php esc_html_e( 'Remove', 'ecommerce-saas-manager' ); ?></button>
										</div>
										<div class="esm-gs-product-grid">
											<div class="esm-gs-field esm-gs-product-image">
												<label><?php esc_html_e( 'Image', 'ecommerce-saas-manager' ); ?></label>
												<img data-gs-own-product-preview alt="" hidden>
												<input type="file" accept="image/png,image/jpeg,image/webp,image/gif" data-gs-own-product-file aria-label="<?php esc_attr_e( 'Product image', 'ecommerce-saas-manager' ); ?>">
												<input type="hidden" data-gs-own-product-field="image_data">
												<input type="hidden" data-gs-own-product-field="image_name">
												<button type="button" class="esm-gs-switch-btn" data-gs-own-product-image-remove hidden><?php esc_html_e( 'Remove image', 'ecommerce-saas-manager' ); ?></button>
											</div>
											<div class="esm-gs-field"><label><?php esc_html_e( 'Name *', 'ecommerce-saas-manager' ); ?></label><input type="text" data-gs-own-product-field="name" placeholder="<?php esc_attr_e( 'e.g. Chicken Burger', 'ecommerce-saas-manager' ); ?>"></div>
											<div class="esm-gs-field"><label><?php esc_html_e( 'SKU', 'ecommerce-saas-manager' ); ?></label><input type="text" data-gs-own-product-field="sku" placeholder="<?php esc_attr_e( 'e.g. BRG-001', 'ecommerce-saas-manager' ); ?>"></div>
											<div class="esm-gs-field"><label><?php esc_html_e( 'Category', 'ecommerce-saas-manager' ); ?></label><input type="text" data-gs-own-product-field="category" list="<?php echo esc_attr( $uid ); ?>-product-category-list" placeholder="<?php esc_attr_e( 'e.g. Burgers', 'ecommerce-saas-manager' ); ?>"></div>
											<div class="esm-gs-field esm-gs-product-description"><label><?php esc_html_e( 'Description', 'ecommerce-saas-manager' ); ?></label><textarea rows="3" data-gs-own-product-field="description" placeholder="<?php esc_attr_e( 'Tell customers about this product', 'ecommerce-saas-manager' ); ?>"></textarea></div>
											<div class="esm-gs-field"><label><?php esc_html_e( 'Price', 'ecommerce-saas-manager' ); ?></label><input type="number" min="0" step="0.01" data-gs-own-product-field="price" placeholder="9.99"></div>
										</div>
									</article>
								</template>
								<button type="button" class="esm-gs-btn esm-gs-btn-ghost esm-gs-product-add" data-gs-own-product-add><?php esc_html_e( '+ Add another product', 'ecommerce-saas-manager' ); ?></button>
								<p class="esm-gs-hint"><?php esc_html_e( 'Categories you type are saved and suggested on the next product row.', 'ecommerce-saas-manager' ); ?></p>
								<p class="esm-gs-error" data-error-for="own_products" hidden></p>
								<p class="esm-gs-error" data-error-for="first_product_name" hidden></p>
							</div>
							<div class="esm-gs-field">
								<label for="<?php echo esc_attr( $uid ); ?>-categories"><?php esc_html_e( 'Your product categories (optional)', 'ecommerce-saas-manager' ); ?></label>
								<input type="text" id="<?php echo esc_attr( $uid ); ?>-categories" name="product_categories" placeholder="<?php esc_attr_e( 'e.g. Pizza, Burgers, Drinks', 'ecommerce-saas-manager' ); ?>">
								<p class="esm-gs-hint"><?php esc_html_e( 'Separate with commas. We create these categories in your store automatically.', 'ecommerce-saas-manager' ); ?></p>
							</div>

							<p class="esm-gs-group-label"><?php esc_html_e( 'Shipping methods', 'ecommerce-saas-manager' ); ?></p>
							<label class="esm-gs-method">
								<input type="checkbox" name="shipping_methods" value="free_shipping">
								<span><strong><?php esc_html_e( 'Free shipping', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Customers pay no shipping charge.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<div class="esm-gs-field esm-gs-subfield" data-gs-free-minimum-wrap>
								<label for="<?php echo esc_attr( $uid ); ?>-free-minimum"><?php esc_html_e( 'Free shipping minimum order (optional)', 'ecommerce-saas-manager' ); ?></label>
								<input type="number" min="0" step="0.01" id="<?php echo esc_attr( $uid ); ?>-free-minimum" name="free_shipping_minimum" placeholder="0">
							</div>
							<label class="esm-gs-method">
								<input type="checkbox" name="shipping_methods" value="flat_rate" data-gs-flat-rate>
								<span><strong><?php esc_html_e( 'Flat rate', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'One fixed shipping charge per order.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<div class="esm-gs-field esm-gs-subfield" data-gs-flat-cost-wrap hidden>
								<label for="<?php echo esc_attr( $uid ); ?>-flat-cost"><?php esc_html_e( 'Flat rate cost', 'ecommerce-saas-manager' ); ?></label>
								<input type="number" min="0" step="0.01" id="<?php echo esc_attr( $uid ); ?>-flat-cost" name="flat_rate_cost" placeholder="5.00">
							</div>
							<label class="esm-gs-method">
								<input type="checkbox" name="shipping_methods" value="local_pickup">
								<span><strong><?php esc_html_e( 'Local pickup', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Customers pick up from your location.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<p class="esm-gs-error" data-error-for="shipping_methods" hidden></p>

							<p class="esm-gs-group-label"><?php esc_html_e( 'Payment methods', 'ecommerce-saas-manager' ); ?></p>
							<label class="esm-gs-method">
								<input type="checkbox" name="payment_methods" value="cash_on_delivery">
								<span><strong><?php esc_html_e( 'Cash on delivery', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Customers pay cash when the order arrives.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<label class="esm-gs-method">
								<input type="checkbox" name="payment_methods" value="bank_transfer">
								<span><strong><?php esc_html_e( 'Bank transfer', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Customers pay directly into your bank account.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<label class="esm-gs-method">
								<input type="checkbox" name="payment_methods" value="stripe">
								<span><strong><?php esc_html_e( 'Card payments (Stripe)', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Connect your Stripe account after setup.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<label class="esm-gs-method">
								<input type="checkbox" name="payment_methods" value="paypal">
								<span><strong><?php esc_html_e( 'PayPal', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Connect your PayPal account after setup.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<p class="esm-gs-error" data-error-for="payment_methods" hidden></p>

							<p class="esm-gs-group-label"><?php esc_html_e( 'Where will you sell?', 'ecommerce-saas-manager' ); ?></p>
							<p class="esm-gs-error" data-error-for="selling_locations" hidden></p>
							<p class="esm-gs-error" data-error-for="selling_countries" hidden></p>
							<label class="esm-gs-method">
								<input type="radio" name="selling_locations" value="country">
								<span><strong><?php esc_html_e( 'Only my country', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Sell only in the country you chose above (for example, only USA).', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<label class="esm-gs-method">
								<input type="radio" name="selling_locations" value="countries" data-gs-selling-specific>
								<span><strong><?php esc_html_e( 'Specific countries', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Choose the countries you sell to.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<div class="esm-gs-subfield" data-gs-selling-countries hidden>
								<?php
								$selling_options = array(
									'US' => __( 'United States', 'ecommerce-saas-manager' ),
									'CA' => __( 'Canada', 'ecommerce-saas-manager' ),
									'GB' => __( 'United Kingdom', 'ecommerce-saas-manager' ),
									'AU' => __( 'Australia', 'ecommerce-saas-manager' ),
									'IN' => __( 'India', 'ecommerce-saas-manager' ),
									'NP' => __( 'Nepal', 'ecommerce-saas-manager' ),
								);
								foreach ( $selling_options as $code => $label ) :
									?>
									<label class="esm-gs-check">
										<input type="checkbox" name="selling_countries" value="<?php echo esc_attr( $code ); ?>">
										<?php echo esc_html( $label ); ?>
									</label>
								<?php endforeach; ?>
							</div>
							<label class="esm-gs-method">
								<input type="radio" name="selling_locations" value="worldwide">
								<span><strong><?php esc_html_e( 'Worldwide', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Sell to all countries.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>

							<p class="esm-gs-group-label"><?php esc_html_e( 'Tax', 'ecommerce-saas-manager' ); ?></p>
							<p class="esm-gs-error" data-error-for="tax_mode" hidden></p>
							<label class="esm-gs-method">
								<input type="radio" name="tax_mode" value="later">
								<span><strong><?php esc_html_e( 'Set up tax later', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'No tax charged until you configure it.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<label class="esm-gs-method">
								<input type="radio" name="tax_mode" value="manual" data-gs-tax-manual>
								<span><strong><?php esc_html_e( 'Charge tax', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Enter your tax rate for your country.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<div class="esm-gs-subfield" data-gs-tax-fields hidden>
								<div class="esm-gs-field">
									<label for="<?php echo esc_attr( $uid ); ?>-tax-rate"><?php esc_html_e( 'Tax rate (%)', 'ecommerce-saas-manager' ); ?></label>
									<input type="number" min="0" max="100" step="0.01" id="<?php echo esc_attr( $uid ); ?>-tax-rate" name="tax_rate" placeholder="8.25">
								</div>
								<label class="esm-gs-check">
									<input type="checkbox" name="prices_include_tax" value="1">
									<?php esc_html_e( 'My prices already include tax', 'ecommerce-saas-manager' ); ?>
								</label>
							</div>
							<label class="esm-gs-method">
								<input type="radio" name="tax_mode" value="exempt">
								<span><strong><?php esc_html_e( 'Tax exempt', 'ecommerce-saas-manager' ); ?></strong>
								<small><?php esc_html_e( 'Do not charge tax.', 'ecommerce-saas-manager' ); ?></small></span>
							</label>
							<p class="esm-gs-muted"><?php esc_html_e( 'Shipping, payment, selling countries and tax are saved in your Shop Settings. You can change them anytime in your store admin.', 'ecommerce-saas-manager' ); ?></p>
						</fieldset>

						<!-- Step 4: Plan -->
						<fieldset class="esm-gs-step esm-gs-panel-hidden" data-gs-step="4" hidden style="display:none!important">
							<div class="esm-gs-plan-context" data-gs-plan-context hidden></div>
							<div class="esm-gs-template-notice" data-gs-plan-template-notice hidden></div>
							<div class="esm-gs-cycle" role="group" aria-label="<?php esc_attr_e( 'Billing cycle', 'ecommerce-saas-manager' ); ?>">
								<button type="button" data-gs-cycle="monthly"><?php esc_html_e( 'Monthly', 'ecommerce-saas-manager' ); ?></button>
								<button type="button" data-gs-cycle="yearly"><?php esc_html_e( 'Yearly', 'ecommerce-saas-manager' ); ?></button>
							</div>
							<p class="esm-gs-error" data-error-for="billing_cycle" hidden></p>
							<div class="esm-gs-plans" data-gs-plans></div>
							<p class="esm-gs-error" data-error-for="plan_slug" hidden></p>
							<div class="esm-gs-start-choice" data-gs-start-choice></div>
							<p class="esm-gs-error" data-error-for="start_mode" hidden></p>
						</fieldset>

						<!-- Step 5: Review + create -->
						<fieldset class="esm-gs-step esm-gs-panel-hidden" data-gs-step="5" hidden style="display:none!important">
							<div class="esm-gs-review" data-gs-review></div>
							<p class="esm-gs-muted"><?php echo esc_html( $this->add_mode ? __( 'We will generate your new website as Draft and add it to My Websites. Click Publish Live there to make it public. You can change everything later.', 'ecommerce-saas-manager' ) : __( 'We will create your account, start your trial and generate your store as Draft with sample products. Click Publish Live in My Websites to make it public.', 'ecommerce-saas-manager' ) ); ?></p>
						</fieldset>

						<div class="esm-gs-nav">
							<button type="button" class="esm-gs-btn esm-gs-btn-ghost" data-gs-back hidden><?php esc_html_e( 'Back', 'ecommerce-saas-manager' ); ?></button>
							<button type="button" class="esm-gs-btn esm-gs-btn-primary" data-gs-next><?php esc_html_e( 'Continue', 'ecommerce-saas-manager' ); ?></button>
							<button type="submit" class="esm-gs-btn esm-gs-btn-primary" data-gs-create hidden><?php echo esc_html( $this->add_mode ? __( 'Create website', 'ecommerce-saas-manager' ) : __( 'Create my ecommerce website', 'ecommerce-saas-manager' ) ); ?></button>
						</div>
						<?php if ( ! $this->add_mode ) : ?>
						<p class="esm-gs-switch">
								<?php esc_html_e( 'Already have an account?', 'ecommerce-saas-manager' ); ?>
								<button type="button" class="esm-gs-switch-btn" data-gs-tab="login"><?php esc_html_e( 'Log in', 'ecommerce-saas-manager' ); ?></button>
						</p>
						<?php endif; ?>
					</form>

					<!-- Progress / result -->
					<div class="esm-gs-panel" data-gs-panel="progress" hidden>
						<div class="esm-gs-success-icon" data-gs-success-icon hidden aria-hidden="true">✓</div>
						<h3 data-gs-progress-title><?php esc_html_e( 'Building your ecommerce website…', 'ecommerce-saas-manager' ); ?></h3>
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
