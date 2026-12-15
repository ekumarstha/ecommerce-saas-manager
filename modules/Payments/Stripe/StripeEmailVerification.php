<?php
/**
 * Stripe setup email verification for store owners (v1.20.101).
 *
 * Saving/changing the store Stripe gateway setup
 * (Shop Settings > Payments > Stripe > Complete setup / settings),
 * REST API keys, or Webhooks (Shop Settings > Advanced) first
 * asks for a 6-digit code emailed to the signed-in owner.
 * A popup collects the code; only a verified, one-time token lets
 * that one save through. The owner can change the setup again at
 * any time — every change asks for a fresh email code, so a
 * hijacked admin session alone cannot silently repoint Stripe.
 *
 * Implemented with hooks only: WooCommerce and the Stripe plugin
 * files are never patched, so their updates cannot break this.
 * Super admins (platform support) and the main site are untouched.
 *
 * @package EcommerceSaasManager\Modules\Payments\Stripe
 */

namespace EcommerceSaasManager\Modules\Payments\Stripe;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Email-code gate on store Stripe gateway settings saves.
 */
class StripeEmailVerification {

	const CODE_TTL    = 600; // 10 minutes.
	const TOKEN_TTL   = 300; // 5 minutes to complete the save.
	const MAX_ATTEMPTS = 5;
	const MAX_SENDS    = 5;
	const RESEND_WAIT  = 60;

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_popup' ) );
		add_action( 'admin_notices', array( $this, 'maybe_saved_notice' ) );
		// Before WooCommerce processes the settings save.
		add_action( 'admin_init', array( $this, 'guard_stripe_save' ), 0 );
		add_action( 'wp_ajax_esm_stripe_email_code', array( $this, 'ajax_send_code' ) );
		add_action( 'wp_ajax_esm_stripe_email_verify', array( $this, 'ajax_verify_code' ) );
	}

	/* ---------------- Scope helpers ---------------- */

	/**
	 * Whether a settings section is a Stripe gateway section.
	 *
	 * @param string $section Section slug.
	 * @return bool
	 */
	public static function is_stripe_section( $section ) {
		$section = strtolower( trim( (string) $section ) );
		return 'stripe' === $section
			|| 0 === strpos( $section, 'stripe_' )
			|| 0 === strpos( $section, 'stripe-' );
	}

	/**
	 * Mask an email for display: a***@example.com.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public static function mask_email( $email ) {
		$email = trim( (string) $email );
		$at    = strrpos( $email, '@' );
		if ( false === $at || 0 === $at ) {
			return $email;
		}
		return substr( $email, 0, 1 ) . '***' . substr( $email, $at );
	}

	/**
	 * Whether the gate applies to the current user/store.
	 *
	 * @return bool
	 */
	private function applies() {
		return is_admin()
			&& ! is_network_admin()
			&& function_exists( 'is_main_site' ) && ! is_main_site()
			&& is_user_logged_in()
			&& ! is_super_admin()
			&& ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) );
	}

	/**
	 * Whether the current request is the Stripe settings screen.
	 *
	 * @return bool
	 */
	/**
	 * Sensitive settings context for this request:
	 * stripe|api_keys|webhooks, or '' when not sensitive.
	 *
	 * @return string
	 */
	private function sensitive_context() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'wc-settings' !== $page ) {
			return '';
		}
		if ( 'checkout' === $tab && self::is_stripe_section( $section ) ) {
			return 'stripe';
		}
		if ( 'advanced' === $tab && 'keys' === $section ) {
			return 'api_keys';
		}
		if ( 'advanced' === $tab && 'webhooks' === $section ) {
			return 'webhooks';
		}
		return '';
	}

	/**
	 * Human label for a sensitive context.
	 *
	 * @param string $context Context slug.
	 * @return string
	 */
	public static function context_label( $context ) {
		$labels = array(
			'stripe'   => 'Stripe setup',
			'api_keys' => 'REST API keys',
			'webhooks' => 'Webhooks',
		);
		return isset( $labels[ $context ] ) ? $labels[ $context ] : 'shop settings';
	}

	private function code_key() {
		return 'esm_stripe_email_code_' . get_current_blog_id() . '_' . get_current_user_id();
	}

	private function token_key() {
		return 'esm_stripe_email_token_' . get_current_blog_id() . '_' . get_current_user_id();
	}

	private function notice_key() {
		return 'esm_stripe_email_saved_' . get_current_blog_id() . '_' . get_current_user_id();
	}

	/* ---------------- Popup assets ---------------- */

	/**
	 * Load the verification popup on the Stripe settings screen.
	 */
	public function enqueue_popup() {
		if ( ! $this->applies() || '' === $this->sensitive_context() ) {
			return;
		}
		$user = wp_get_current_user();
		wp_register_script( 'esm-stripe-email-verify', '', array(), ECOMMERCE_SAAS_MANAGER_VERSION, true );
		wp_enqueue_script( 'esm-stripe-email-verify' );
		wp_localize_script(
			'esm-stripe-email-verify',
			'esmStripeVerify',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'esm_stripe_email_verify' ),
				'maskedEmail' => self::mask_email( $user->user_email ),
				'context'     => $this->sensitive_context(),
				'contextLabel' => self::context_label( $this->sensitive_context() ),
			)
		);
		wp_add_inline_script( 'esm-stripe-email-verify', $this->popup_js() );
		wp_register_style( 'esm-stripe-email-verify', '', array(), ECOMMERCE_SAAS_MANAGER_VERSION );
		wp_enqueue_style( 'esm-stripe-email-verify' );
		wp_add_inline_style( 'esm-stripe-email-verify', $this->popup_css() );
	}

	private function popup_css() {
		return '.esm-stripe-verify-overlay{position:fixed;inset:0;background:rgba(9,40,93,.55);z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px}'
			. '.esm-stripe-verify-box{background:#fff;border-radius:12px;max-width:420px;width:100%;padding:24px;box-shadow:0 18px 50px rgba(0,0,0,.3);text-align:center}'
			. '.esm-stripe-verify-box h2{margin:0 0 8px;font-size:20px;color:#09285d}'
			. '.esm-stripe-verify-box p{color:#3c434a;margin:0 0 14px}'
			. '.esm-stripe-verify-code{font-size:24px;letter-spacing:8px;text-align:center;width:220px;max-width:100%;padding:8px;border:1px solid #c3c4c7;border-radius:8px}'
			. '.esm-stripe-verify-error{color:#b32d2e;min-height:20px;margin:10px 0 0}'
			. '.esm-stripe-verify-actions{display:flex;gap:10px;justify-content:center;flex-wrap:wrap;margin-top:16px}'
			. '.esm-stripe-verify-actions .button{min-height:40px;padding:0 18px}'
			. '.esm-stripe-verify-resend{background:none;border:0;color:#0866f5;cursor:pointer;text-decoration:underline;margin-top:12px}';
	}

	private function popup_js() {
		return <<<'JS'
(function(){
  var cfg = window.esmStripeVerify || {};
  var verified = false;
  function form(){ return document.getElementById('mainform') || document.querySelector('form[action*="wc-settings"]'); }
  function post(action, data){
    var body = new FormData();
    body.append('action', action);
    body.append('_wpnonce', cfg.nonce || '');
    Object.keys(data || {}).forEach(function(k){ body.append(k, data[k]); });
    return fetch(cfg.ajaxUrl, {method:'POST', credentials:'same-origin', body:body})
      .then(function(r){ return r.json(); });
  }
  var pendingUrl = null;
  function openPopup(){
    if (document.querySelector('.esm-stripe-verify-overlay')) return;
    var overlay = document.createElement('div');
    overlay.className = 'esm-stripe-verify-overlay';
    overlay.innerHTML =
      '<div class="esm-stripe-verify-box" role="dialog" aria-modal="true" aria-labelledby="esm-stripe-verify-title">' +
      '<h2 id="esm-stripe-verify-title">Verify your email</h2>' +
      '<p>To save ' + (cfg.contextLabel || 'shop settings') + ' changes, enter the 6-digit code sent to <strong></strong>. ' +
      'After verification your changes will save. You can change ' + (cfg.contextLabel || 'shop settings') + ' again anytime; each change asks for a new email code.</p>' +
      '<input class="esm-stripe-verify-code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="------" aria-label="Email verification code">' +
      '<p class="esm-stripe-verify-error" role="alert"></p>' +
      '<div class="esm-stripe-verify-actions">' +
      '<button type="button" class="button esm-stripe-verify-cancel">Cancel</button>' +
      '<button type="button" class="button button-primary esm-stripe-verify-submit">Verify &amp; Save</button>' +
      '</div>' +
      '<button type="button" class="esm-stripe-verify-resend">Resend code</button>' +
      '</div>';
    overlay.querySelector('strong').textContent = cfg.maskedEmail || 'your email';
    document.body.appendChild(overlay);
    var input = overlay.querySelector('.esm-stripe-verify-code');
    var error = overlay.querySelector('.esm-stripe-verify-error');
    var submit = overlay.querySelector('.esm-stripe-verify-submit');
    function close(){ overlay.remove(); }
    function send(){
      error.textContent = 'Sending code…';
      post('esm_stripe_email_code', {context: cfg.context || ''}).then(function(res){
        error.textContent = (res && res.success) ? '' : ((res && res.data && res.data.message) || 'Could not send the code. Please try again.');
        if (res && res.success) input.focus();
      }).catch(function(){ error.textContent = 'Could not send the code. Please try again.'; });
    }
    overlay.querySelector('.esm-stripe-verify-cancel').addEventListener('click', close);
    overlay.querySelector('.esm-stripe-verify-resend').addEventListener('click', send);
    function verify(){
      var code = input.value.replace(/\D/g, '');
      if (code.length !== 6) { error.textContent = 'Enter the 6-digit code from your email.'; input.focus(); return; }
      submit.disabled = true;
      error.textContent = 'Verifying…';
      post('esm_stripe_email_verify', {code: code, context: cfg.context || ''}).then(function(res){
        if (res && res.success && res.data && res.data.token) {
          verified = true;
          if (pendingUrl) {
            var url = new URL(pendingUrl, window.location.href);
            url.searchParams.set('esm_stripe_email_token', res.data.token);
            close();
            window.location.href = url.toString();
            return;
          }
          var f = form();
          var hidden = document.createElement('input');
          hidden.type = 'hidden'; hidden.name = 'esm_stripe_email_token'; hidden.value = res.data.token;
          f.appendChild(hidden);
          close();
          if (f.requestSubmit) { f.requestSubmit(); } else { f.submit(); }
        } else {
          submit.disabled = false;
          error.textContent = (res && res.data && res.data.message) || 'That code did not match. Please try again.';
          input.select();
        }
      }).catch(function(){ submit.disabled = false; error.textContent = 'Verification failed. Please try again.'; });
    }
    submit.addEventListener('click', verify);
    input.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); verify(); } });
    send();
  }
  document.addEventListener('click', function(e){
    var link = e.target.closest ? e.target.closest('a') : null;
    if (!link || verified) return;
    var href = link.getAttribute('href') || '';
    var label = (link.textContent || '').toLowerCase();
    if ((/delete|revoke|remove/.test(href.toLowerCase()) || /delete|revoke|remove/.test(label)) &&
        href.indexOf('wc-settings') !== -1) {
      e.preventDefault();
      pendingUrl = href;
      openPopup();
    }
  }, true);
  document.addEventListener('submit', function(e){
    var f = form();
    if (!f || e.target !== f || verified) return;
    e.preventDefault();
    openPopup();
  }, true);
})();
JS;
	}

	/* ---------------- Code send / verify ---------------- */

	private function check_ajax() {
		if ( ! $this->applies() || ! check_ajax_referer( 'esm_stripe_email_verify', '_wpnonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Please reload the page and try again.', 'ecommerce-saas-manager' ) ), 403 );
		}
	}

	/**
	 * AJAX: email a fresh 6-digit code to the signed-in owner.
	 */
	public function ajax_send_code() {
		$this->check_ajax();
		$user  = wp_get_current_user();
		$email = $user->user_email;
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Your account email is not valid. Update your profile email first.', 'ecommerce-saas-manager' ) ), 400 );
		}
		$existing = get_transient( $this->code_key() );
		$sends    = is_array( $existing ) && isset( $existing['sends'] ) ? (int) $existing['sends'] : 0;
		if ( is_array( $existing ) && isset( $existing['last_sent'] ) && time() - (int) $existing['last_sent'] < self::RESEND_WAIT ) {
			wp_send_json_error( array( 'message' => __( 'Code already sent. Please wait a minute before resending.', 'ecommerce-saas-manager' ) ), 429 );
		}
		if ( $sends >= self::MAX_SENDS ) {
			wp_send_json_error( array( 'message' => __( 'Too many codes requested. Please try again in 10 minutes.', 'ecommerce-saas-manager' ) ), 429 );
		}
		$code = str_pad( (string) wp_rand( 0, 999999 ), 6, '0', STR_PAD_LEFT );
		set_transient(
			$this->code_key(),
			array(
				'hash'      => wp_hash( $code . '|' . get_current_blog_id() . '|' . get_current_user_id() . '|' . $email ),
				'attempts'  => 0,
				'sends'     => $sends + 1,
				'last_sent' => time(),
				'expires'   => time() + self::CODE_TTL,
			),
			self::CODE_TTL
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in check_ajax().
		$context = isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'stripe';
		$label   = self::context_label( $context );
		$store   = get_bloginfo( 'name' );
		$subject = sprintf(
			/* translators: 1: settings name, 2: store name. */
			__( 'Your %1$s verification code for %2$s', 'ecommerce-saas-manager' ),
			$label,
			$store
		);
		$message = sprintf(
			/* translators: 1: verification code, 2: settings name, 3: store name. */
			__( "Your verification code is: %1\$s\n\nEnter this code in the popup to save %2\$s changes for %3\$s. The code expires in 10 minutes.\n\nIf you did not request this, do not share the code and check your store admin access.", 'ecommerce-saas-manager' ),
			$code,
			$label,
			$store
		);
		if ( ! wp_mail( $email, $subject, $message ) ) {
			delete_transient( $this->code_key() );
			wp_send_json_error( array( 'message' => __( 'The verification email could not be sent. Please try again.', 'ecommerce-saas-manager' ) ), 500 );
		}
		wp_send_json_success( array( 'masked_email' => self::mask_email( $email ) ) );
	}

	/**
	 * AJAX: verify the code, issue a one-time save token.
	 */
	public function ajax_verify_code() {
		$this->check_ajax();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in check_ajax().
		$code   = isset( $_POST['code'] ) ? preg_replace( '/\D/', '', sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : '';
		$stored = get_transient( $this->code_key() );
		if ( ! is_array( $stored ) || empty( $stored['hash'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Code expired. Please resend a new code.', 'ecommerce-saas-manager' ) ), 400 );
		}
		if ( (int) $stored['attempts'] >= self::MAX_ATTEMPTS ) {
			delete_transient( $this->code_key() );
			wp_send_json_error( array( 'message' => __( 'Too many wrong codes. Please resend a new code.', 'ecommerce-saas-manager' ) ), 429 );
		}
		$user     = wp_get_current_user();
		$expected = wp_hash( $code . '|' . get_current_blog_id() . '|' . get_current_user_id() . '|' . $user->user_email );
		if ( 6 !== strlen( $code ) || ! hash_equals( (string) $stored['hash'], $expected ) ) {
			$stored['attempts'] = (int) $stored['attempts'] + 1;
			$ttl = isset( $stored['expires'] ) ? max( 1, (int) $stored['expires'] - time() ) : self::CODE_TTL;
			set_transient( $this->code_key(), $stored, $ttl );
			wp_send_json_error( array( 'message' => __( 'That code did not match. Please check your email and try again.', 'ecommerce-saas-manager' ) ), 400 );
		}
		delete_transient( $this->code_key() );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in check_ajax().
		$context = isset( $_POST['context'] ) ? sanitize_key( wp_unslash( $_POST['context'] ) ) : 'stripe';
		if ( ! in_array( $context, array( 'stripe', 'api_keys', 'webhooks' ), true ) ) {
			$context = 'stripe';
		}
		$token = wp_generate_password( 32, false );
		set_transient(
			$this->token_key(),
			array( 'hash' => wp_hash( $token ), 'context' => $context ),
			self::TOKEN_TTL
		);
		wp_send_json_success( array( 'token' => $token ) );
	}

	/* ---------------- Save guard ---------------- */

	/**
	 * Block sensitive settings changes without a verified one-time
	 * token: Stripe gateway saves, REST API key create/edit/delete,
	 * and Webhook create/edit/delete. A valid token is consumed, so
	 * the next change asks for a fresh email code again.
	 */
	public function guard_stripe_save() {
		$context = $this->sensitive_context();
		if ( ! $this->applies() || '' === $context ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		$is_change = false;
		$token = '';
		if ( 'POST' === $method ) {
			if ( 'stripe' === $context ) {
				foreach ( array_keys( $_POST ) as $key ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; WooCommerce verifies its nonce before saving.
					if ( 0 === strpos( (string) $key, 'woocommerce_stripe' ) ) {
						$is_change = true;
						break;
					}
				}
			} else {
				// Any create/edit/bulk save on the keys/webhooks screens.
				$is_change = ! empty( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- presence check only; WooCommerce verifies its nonce before saving.
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- token is the verification; WooCommerce verifies its own nonce before saving.
			$token = isset( $_POST['esm_stripe_email_token'] ) ? sanitize_text_field( wp_unslash( $_POST['esm_stripe_email_token'] ) ) : '';
		} elseif ( 'stripe' !== $context ) {
			// Delete/revoke/remove links on keys/webhooks screens.
			foreach ( array_keys( $_GET ) as $key ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence check only; WooCommerce verifies its nonce before deleting.
				if ( preg_match( '/delete|revoke|remove/i', (string) $key ) ) {
					$is_change = true;
					break;
				}
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- token is the verification; WooCommerce verifies its own nonce before deleting.
			$token = isset( $_GET['esm_stripe_email_token'] ) ? sanitize_text_field( wp_unslash( $_GET['esm_stripe_email_token'] ) ) : '';
		}
		if ( ! $is_change ) {
			return;
		}
		$stored = get_transient( $this->token_key() );
		$valid  = '' !== $token && is_array( $stored )
			&& isset( $stored['hash'], $stored['context'] )
			&& $context === $stored['context']
			&& hash_equals( (string) $stored['hash'], wp_hash( $token ) );
		if ( ! $valid ) {
			wp_die(
				sprintf(
					/* translators: %s: settings name. */
					esc_html__( 'Email verification is required to change %s. Please go back, save again, and enter the code sent to your email.', 'ecommerce-saas-manager' ),
					esc_html( self::context_label( $context ) )
				),
				esc_html__( 'Verify your email', 'ecommerce-saas-manager' ),
				array( 'back_link' => true, 'response' => 403 )
			);
		}
		// One-time: consume it so changing again re-verifies.
		delete_transient( $this->token_key() );
		set_transient( $this->notice_key(), $context, 2 * MINUTE_IN_SECONDS );
	}

	/**
	 * After a verified change, confirm the owner can change again.
	 */
	public function maybe_saved_notice() {
		$context = get_transient( $this->notice_key() );
		if ( ! $this->applies() || '' === $this->sensitive_context() || ! $context ) {
			return;
		}
		delete_transient( $this->notice_key() );
		echo '<div class="notice notice-success is-dismissible"><p>'
			. sprintf(
				/* translators: %s: settings name. */
				esc_html__( 'Email verified. You can change %s again anytime — each change will ask for a new email verification code.', 'ecommerce-saas-manager' ),
				esc_html( self::context_label( is_string( $context ) ? $context : 'stripe' ) )
			)
			. '</p></div>';
	}
}
