<?php
/**
 * Invite a Shop Manager by email from store Users page (v1.20.102).
 *
 * Store owners see an "Invite Shop Manager" button beside
 * "Add Existing User". Entering an email adds that person to
 * THIS store only with the shop_manager role and emails them
 * a sign-in / set-password link. Existing network users keep
 * their account (an existing store administrator is never
 * demoted); new emails get a new account with a random
 * password they replace from the emailed link.
 *
 * @package EcommerceSaasManager\Modules\Users
 */

namespace EcommerceSaasManager\Modules\Users;

use EcommerceSaasManager\Modules\Email\EmailWrapper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shop-manager email invite on the store Users screen.
 */
class ShopManagerInvite {

	const ROLE = 'shop_manager';

	/**
	 * Hook everything.
	 */
	public function register() {
		add_action( 'admin_footer-users.php', array( $this, 'render_invite_ui' ) );
		add_action( 'admin_post_esm_invite_shop_manager', array( $this, 'handle_invite' ) );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
	}

	/**
	 * Only on a store subsite, only for someone who may manage
	 * this store's users (owner administrator / super admin).
	 *
	 * @return bool
	 */
	public static function applies() {
		if ( ! is_multisite() || is_main_site() || get_current_blog_id() <= 1 ) {
			return false;
		}
		return current_user_can( 'promote_users' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Disposable / fake domains never receive an invite.
	 *
	 * @param string $email Email address.
	 * @return bool
	 */
	public static function is_spam_email( $email ) {
		$domain = strtolower( (string) substr( strrchr( (string) $email, '@' ), 1 ) );
		$blocked = array( 'mailinator.com', 'tempmail.com', 'temp-mail.org', 'guerrillamail.com', 'yopmail.com', '10minutemail.com', 'throwaway.email', 'example.com', 'example.org', 'test.com' );
		return in_array( $domain, $blocked, true );
	}

	/**
	 * Unique username from the email local part.
	 *
	 * @param string $email Email address.
	 * @return string
	 */
	public static function username_from_email( $email ) {
		$base = sanitize_user( strtolower( (string) strstr( (string) $email, '@', true ) ), true );
		if ( '' === $base ) {
			$base = 'shopmanager';
		}
		$username = $base;
		$i        = 1;
		while ( username_exists( $username ) ) {
			$i++;
			$username = $base . $i;
		}
		return $username;
	}

	/**
	 * Invite button + email form beside "Add Existing User".
	 */
	public function render_invite_ui() {
		if ( ! self::applies() ) {
			return;
		}
		$store = get_bloginfo( 'name' );
		?>
		<div id="esm-invite-shop-manager" style="display:none;background:#fff;border:1px solid #dcdcde;border-left:4px solid #0866f5;border-radius:6px;padding:16px 18px;margin:14px 0;max-width:760px;">
			<h2 style="margin:0 0 6px;font-size:16px;"><?php esc_html_e( 'Invite a Shop Manager', 'ecommerce-saas-manager' ); ?></h2>
			<p style="margin:0 0 12px;color:#50575e;"><?php echo esc_html( sprintf( __( 'Enter their email. They will be added to %s as a Shop Manager and emailed a link to sign in and set their password.', 'ecommerce-saas-manager' ), $store ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end;">
				<input type="hidden" name="action" value="esm_invite_shop_manager">
				<?php wp_nonce_field( 'esm_invite_shop_manager' ); ?>
				<label style="flex:1 1 220px;"><?php esc_html_e( 'Name (optional)', 'ecommerce-saas-manager' ); ?><br>
					<input type="text" name="esm_invite_name" maxlength="100" style="width:100%;" autocomplete="name"></label>
				<label style="flex:2 1 260px;"><?php esc_html_e( 'Email address', 'ecommerce-saas-manager' ); ?> *<br>
					<input type="email" name="esm_invite_email" required maxlength="190" style="width:100%;" autocomplete="email" placeholder="manager@example.com"></label>
				<label style="flex:0 1 180px;"><?php esc_html_e( 'Role', 'ecommerce-saas-manager' ); ?><br>
					<input type="text" value="<?php esc_attr_e( 'Shop Manager', 'ecommerce-saas-manager' ); ?>" readonly style="width:100%;background:#f6f7f7;"></label>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Invite', 'ecommerce-saas-manager' ); ?></button>
			</form>
		</div>
		<script>
		(function(){
			var panel=document.getElementById('esm-invite-shop-manager');
			var heading=document.querySelector('.wrap h1');
			if(!panel||!heading){return;}
			var btn=document.createElement('button');
			btn.type='button';btn.className='page-title-action';
			btn.textContent='<?php echo esc_js( __( 'Invite Shop Manager', 'ecommerce-saas-manager' ) ); ?>';
			btn.addEventListener('click',function(){
				var open=panel.style.display!=='none';
				panel.style.display=open?'none':'block';
				if(!open){var e=panel.querySelector('input[type=email]');if(e){e.focus();}}
			});
			heading.appendChild(btn);
			heading.parentNode.insertBefore(panel,heading.nextSibling);
		})();
		</script>
		<?php
	}

	/**
	 * Success / error notice after the invite redirect.
	 */
	public function render_notice() {
		if ( ! self::applies() || empty( $_GET['esm_invite'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$code = sanitize_key( wp_unslash( $_GET['esm_invite'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$messages = array(
			'sent'       => array( 'success', __( 'Invite sent. The Shop Manager was added to this store and emailed a sign-in link.', 'ecommerce-saas-manager' ) ),
			'already'    => array( 'warning', __( 'That person is already a Shop Manager (or administrator) on this store. No change made.', 'ecommerce-saas-manager' ) ),
			'invalid'    => array( 'error', __( 'Please enter a real email address and try again.', 'ecommerce-saas-manager' ) ),
			'rate'       => array( 'error', __( 'Too many invites sent recently. Please wait a little and try again.', 'ecommerce-saas-manager' ) ),
			'mailfailed' => array( 'warning', __( 'The Shop Manager was added, but the invite email could not be sent. Ask them to use “Lost your password?” on the store login page with that email.', 'ecommerce-saas-manager' ) ),
			'failed'     => array( 'error', __( 'The invite could not be completed. Please try again.', 'ecommerce-saas-manager' ) ),
		);
		if ( isset( $messages[ $code ] ) ) {
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $code ][0] ), esc_html( $messages[ $code ][1] ) );
		}
	}

	/**
	 * Redirect back to Users with a notice code.
	 *
	 * @param string $code Notice code.
	 */
	private function back( $code ) {
		wp_safe_redirect( add_query_arg( 'esm_invite', $code, admin_url( 'users.php' ) ) );
		exit;
	}

	/**
	 * Process the invite form.
	 */
	public function handle_invite() {
		if ( ! self::applies() ) {
			wp_die( esc_html__( 'You are not allowed to invite users to this store.', 'ecommerce-saas-manager' ) );
		}
		check_admin_referer( 'esm_invite_shop_manager' );

		$email = isset( $_POST['esm_invite_email'] ) ? sanitize_email( wp_unslash( $_POST['esm_invite_email'] ) ) : '';
		$name  = isset( $_POST['esm_invite_name'] ) ? sanitize_text_field( wp_unslash( $_POST['esm_invite_name'] ) ) : '';
		if ( ! is_email( $email ) || self::is_spam_email( $email ) ) {
			$this->back( 'invalid' );
		}

		// Rate limit: 20 invites per owner per store per hour.
		$rate_key = 'esm_invite_' . get_current_blog_id() . '_' . get_current_user_id();
		$count    = (int) get_transient( $rate_key );
		if ( $count >= 20 ) {
			$this->back( 'rate' );
		}
		set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );

		$blog_id = get_current_blog_id();
		$user    = get_user_by( 'email', $email );
		$is_new  = false;

		if ( $user ) {
			if ( is_user_member_of_blog( $user->ID, $blog_id ) ) {
				$member = new \WP_User( $user->ID, '', $blog_id );
				$roles  = (array) $member->roles;
				if ( in_array( 'administrator', $roles, true ) || in_array( self::ROLE, $roles, true ) ) {
					$this->back( 'already' );
				}
				// Customer/subscriber on this store becomes Shop Manager.
				$member->set_role( self::ROLE );
			} else {
				$added = add_user_to_blog( $blog_id, $user->ID, self::ROLE );
				if ( is_wp_error( $added ) ) {
					$this->back( 'failed' );
				}
			}
		} else {
			$is_new  = true;
			$user_id = wp_insert_user(
				array(
					'user_login'   => self::username_from_email( $email ),
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 32, true, true ),
					'display_name' => '' !== $name ? $name : ucfirst( (string) strstr( $email, '@', true ) ),
					'first_name'   => $name,
					'role'         => self::ROLE,
				)
			);
			if ( is_wp_error( $user_id ) || ! $user_id ) {
				$this->back( 'failed' );
			}
			$user = get_user_by( 'id', $user_id );
			if ( ! is_user_member_of_blog( $user->ID, $blog_id ) ) {
				add_user_to_blog( $blog_id, $user->ID, self::ROLE );
			}
		}

		update_user_meta( $user->ID, 'esm_shop_manager_invited_' . $blog_id, array( 'by' => get_current_user_id(), 'at' => time() ) );

		$sent = $this->send_invite_email( $user, $is_new );
		$this->back( $sent ? 'sent' : 'mailfailed' );
	}

	/**
	 * Email the invitee a set-password / sign-in link.
	 *
	 * @param \WP_User $user   Invitee.
	 * @param bool     $is_new Newly created account.
	 * @return bool
	 */
	private function send_invite_email( $user, $is_new ) {
		$store   = get_bloginfo( 'name' );
		$inviter = wp_get_current_user();
		$key     = get_password_reset_key( $user );
		$login   = site_url( 'wp-login.php' );
		$cta_url = $login;
		$cta     = __( 'Sign in to the store', 'ecommerce-saas-manager' );
		if ( ! is_wp_error( $key ) && $key ) {
			$cta_url = add_query_arg(
				array(
					'action' => 'rp',
					'key'    => $key,
					'login'  => rawurlencode( $user->user_login ),
				),
				$login
			);
			$cta = $is_new ? __( 'Set your password & sign in', 'ecommerce-saas-manager' ) : __( 'Sign in / reset password', 'ecommerce-saas-manager' );
		}

		$subject = sprintf( __( 'You are invited as Shop Manager of %s', 'ecommerce-saas-manager' ), $store );
		$body    = sprintf(
			/* translators: 1: invitee name, 2: inviter name, 3: store name, 4: store URL, 5: action, 6: username, 7: email */
			__( "Hello %1\$s,\n\n%2\$s invited you to help manage %3\$s (%4\$s) as a Shop Manager.\n\nUse the button below to %5\$s. Your username is %6\$s and your email is %7\$s. If this email is a Google account, you can also use the Google sign-in button on the store login page.\n\nIf you were not expecting this invite, you can ignore this email.", 'ecommerce-saas-manager' ),
			$user->display_name ? $user->display_name : $user->user_login,
			$inviter->display_name ? $inviter->display_name : $inviter->user_login,
			$store,
			home_url( '/' ),
			$is_new ? __( 'set your password and sign in', 'ecommerce-saas-manager' ) : __( 'sign in (or reset your password)', 'ecommerce-saas-manager' ),
			$user->user_login,
			$user->user_email
		);

		$html = EmailWrapper::wrap( $subject, $body, $cta, $cta_url, $store );
		return (bool) wp_mail( $user->user_email, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}
}
