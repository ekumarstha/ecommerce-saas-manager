<?php
/**
 * Tools > Delete Site replacement (v1.20.99).
 *
 * User directive (2026-12-15): "if click delete dont delete in
 * backend keep soft delete as draft so user can live later".
 * WordPress core ms-delete-site.php permanently deletes the
 * site (tables dropped). On Shopeyai store subsites that page
 * must never run: it is intercepted and replaced with a soft
 * delete form that keeps the backend site/data, moves the
 * store to Draft (preview, coming-soon + noindex), and offers
 * Restore Live afterwards. Main site is untouched.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Soft-delete replacement for core Delete Site on stores.
 */
class SoftDeleteSitePage {

	const PAGE_SLUG = 'esm-delete-site';

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/**
	 * Constructor.
	 *
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 */
	public function __construct( WebsiteProvisioningService $provisioning ) {
		$this->provisioning = $provisioning;
	}

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		// Intercept the core page before it can render/delete.
		add_action( 'admin_init', array( $this, 'intercept_core_delete_site' ), 0 );
		add_action( 'admin_init', array( $this, 'handle_actions' ), 5 );
		add_action( 'admin_menu', array( $this, 'replace_tools_menu' ), 999 );
	}

	/**
	 * Store subsite only (never main site / Network Admin).
	 *
	 * @return bool
	 */
	private function applies() {
		return is_multisite() && ! is_network_admin() && get_current_blog_id() > 1;
	}

	/**
	 * Current user may soft-delete/restore this store: store
	 * administrator (manage_options), store owner, or super admin.
	 *
	 * @param object|null $store Store row.
	 * @return bool
	 */
	private function current_user_can_manage( $store ) {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		if ( is_super_admin() || current_user_can( 'manage_options' ) ) {
			return true;
		}
		return $store && (int) $store->owner_id === get_current_user_id();
	}

	/**
	 * Core ms-delete-site.php on a store redirects to our soft
	 * delete page — the permanent core flow never runs.
	 */
	public function intercept_core_delete_site() {
		if ( ! $this->applies() ) {
			return;
		}
		global $pagenow;
		if ( 'ms-delete-site.php' === $pagenow ) {
			wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) );
			exit;
		}
	}

	/**
	 * Tools submenu: core "Delete Site" becomes our soft page.
	 */
	public function replace_tools_menu() {
		if ( ! $this->applies() ) {
			return;
		}
		remove_submenu_page( 'tools.php', 'ms-delete-site.php' );
		add_submenu_page(
			'tools.php',
			__( 'Delete Site', 'ecommerce-saas-manager' ),
			__( 'Delete Site', 'ecommerce-saas-manager' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Handle soft-delete / restore POSTs (nonce + cap checked).
	 */
	public function handle_actions() {
		if ( ! $this->applies() || empty( $_POST['esm_soft_delete_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
			return;
		}
		$action = sanitize_key( wp_unslash( $_POST['esm_soft_delete_action'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
		if ( ! in_array( $action, array( 'soft_delete', 'restore' ), true ) ) {
			return;
		}
		check_admin_referer( 'esm_soft_delete_site_' . get_current_blog_id() );
		$store = $this->provisioning->store_for_blog( get_current_blog_id() );
		if ( ! $store || ! $this->current_user_can_manage( $store ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to delete this site.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
		if ( 'soft_delete' === $action && empty( $_POST['confirm_soft_delete'] ) ) {
			wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG . '&esm_notice=confirm' ) );
			exit;
		}
		$result = 'restore' === $action
			? $this->provisioning->restore_store( (int) $store->id )
			: $this->provisioning->soft_delete_store( (int) $store->id );
		$notice = is_wp_error( $result )
			? 'error'
			: ( 'restore' === $action ? 'restored' : 'draft' );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE_SLUG . '&esm_notice=' . $notice ) );
		exit;
	}

	/**
	 * Render the soft-delete / restore page.
	 */
	public function render() {
		if ( ! $this->applies() ) {
			wp_die( esc_html__( 'Not available here.', 'ecommerce-saas-manager' ) );
		}
		$store = $this->provisioning->store_for_blog( get_current_blog_id() );
		if ( ! $this->current_user_can_manage( $store ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to delete this site.', 'ecommerce-saas-manager' ),
				esc_html__( 'Access denied', 'ecommerce-saas-manager' ),
				array( 'response' => 403 )
			);
		}
		$formatted = $store ? $this->provisioning->format_store( $store ) : null;
		$is_draft  = $formatted && ! empty( $formatted['is_soft_deleted'] );
		$notice    = isset( $_GET['esm_notice'] ) ? sanitize_key( wp_unslash( $_GET['esm_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice code.
		$host      = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Delete Site', 'ecommerce-saas-manager' ); ?></h1>
			<?php if ( 'draft' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Site moved to Draft. Backend site and data are kept — restore it live any time below or from My Websites.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php elseif ( 'restored' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Site restored and live again.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php elseif ( 'confirm' === $notice ) : ?>
				<div class="notice notice-warning is-dismissible"><p><?php esc_html_e( 'Tick the confirmation box first.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php elseif ( 'error' === $notice ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Something went wrong. Please try again.', 'ecommerce-saas-manager' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $store ) : ?>
				<p><?php esc_html_e( 'This site is not a Shopeyai store, so it cannot be deleted here. Nothing was changed.', 'ecommerce-saas-manager' ); ?></p>
			<?php elseif ( $is_draft ) : ?>
				<p>
					<?php
					printf(
						/* translators: %s: site host. */
						esc_html__( '%s is in Draft (soft-deleted). Its site, products, orders and customers are kept in the backend.', 'ecommerce-saas-manager' ),
						esc_html( $host )
					);
					?>
				</p>
				<p><?php esc_html_e( 'Restore it to make the website live again with everything as it was.', 'ecommerce-saas-manager' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ); ?>">
					<?php wp_nonce_field( 'esm_soft_delete_site_' . get_current_blog_id() ); ?>
					<input type="hidden" name="esm_soft_delete_action" value="restore" />
					<?php submit_button( __( 'Restore Live', 'ecommerce-saas-manager' ), 'primary' ); ?>
				</form>
			<?php else : ?>
				<p>
					<?php
					printf(
						/* translators: %s: site host. */
						esc_html__( 'If you do not want to use %s any more, you can delete it using the form below.', 'ecommerce-saas-manager' ),
						esc_html( $host )
					);
					?>
				</p>
				<p><strong><?php esc_html_e( 'Delete here is a soft delete:', 'ecommerce-saas-manager' ); ?></strong>
				<?php esc_html_e( 'the backend site and all data (products, orders, customers and cloud images) are kept, the website is moved to Draft and taken offline, and you can restore it live later from here or My Websites. Nothing is permanently deleted. Only a permanent delete from Network Admin removes the site and its cloud images.', 'ecommerce-saas-manager' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'tools.php?page=' . self::PAGE_SLUG ) ); ?>">
					<?php wp_nonce_field( 'esm_soft_delete_site_' . get_current_blog_id() ); ?>
					<input type="hidden" name="esm_soft_delete_action" value="soft_delete" />
					<p><label><input type="checkbox" name="confirm_soft_delete" value="1" />
					<?php
					printf(
						/* translators: %s: site host. */
						esc_html__( "I'm sure I want to delete my site and move %s to Draft. I understand I can restore it live later.", 'ecommerce-saas-manager' ),
						esc_html( $host )
					);
					?>
					</label></p>
					<?php submit_button( __( 'Delete My Site (Move to Draft)', 'ecommerce-saas-manager' ), 'delete' ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
