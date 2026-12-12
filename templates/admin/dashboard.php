<?php
/**
 * Network admin Dashboard template.
 *
 * Variables in scope: $stats (array from AdminMenu::get_dashboard_stats()).
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap esm-dashboard" data-esm-noun="stats">
	<h1><?php esc_html_e( 'eCommerce SaaS Manager', 'ecommerce-saas-manager' ); ?></h1>
	<p class="description">
		<?php esc_html_e( 'Platform overview. All figures come from the live network tables.', 'ecommerce-saas-manager' ); ?>
	</p>

	<div class="esm-stat-grid">
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['stores_total'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Total websites', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['stores_active'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Active websites', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['stores_trial'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Trial websites', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['stores_suspended'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Suspended websites', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['stores_expired'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Expired websites', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['stores_archived'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Archived websites', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['owners_total'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Business owners', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['plans_total'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Plans', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['subscriptions_active'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Active subscriptions', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['subscriptions_trialing'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Trial subscriptions', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( number_format_i18n( $stats['subscriptions_cancelled'] ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Cancelled subscriptions', 'ecommerce-saas-manager' ); ?></span>
		</div>
		<div class="esm-stat-card">
			<span class="esm-stat-number"><?php echo esc_html( '$' . number_format( $stats['total_revenue'], 2 ) ); ?></span>
			<span class="esm-stat-label"><?php esc_html_e( 'Total subscription revenue', 'ecommerce-saas-manager' ); ?></span>
		</div>
	</div>

	<h2><?php esc_html_e( 'Quick actions', 'ecommerce-saas-manager' ); ?></h2>
	<p>
		<a class="button button-primary" href="<?php echo esc_url( network_admin_url( 'admin.php?page=saas-websites' ) ); ?>"><?php esc_html_e( 'Manage websites', 'ecommerce-saas-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( network_admin_url( 'admin.php?page=saas-plans' ) ); ?>"><?php esc_html_e( 'Manage plans', 'ecommerce-saas-manager' ); ?></a>
		<a class="button" href="<?php echo esc_url( network_admin_url( 'admin.php?page=saas-status' ) ); ?>"><?php esc_html_e( 'System status', 'ecommerce-saas-manager' ); ?></a>
	</p>
</div>
