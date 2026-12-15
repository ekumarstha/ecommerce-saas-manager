<?php
/**
 * All Plans list template.
 *
 * Variables in scope: $plans (array of plan aggregates with
 * usage counts), $notice, $in_tab (true inside the
 * Subscriptions > Plans tab, v1.20.112: the tab page already
 * printed the wrap, heading and notice, so the title action
 * and table render as its direct children for admin.js).
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format a price row for display, or an em dash.
 *
 * @param object|null $row Price row.
 * @return string
 */
$esm_format_price = function ( $row ) {
	if ( ! $row ) {
		return '—';
	}
	$price = null !== $row->promo_price ? (float) $row->promo_price : (float) $row->price;
	return $row->currency . ' ' . number_format_i18n( $price, 2 );
};

/**
 * Format a limit for display.
 *
 * @param array|null $limit Limit entry from the aggregate.
 * @return string
 */
$esm_format_limit = function ( $limit ) {
	if ( ! $limit || ! empty( $limit['unlimited'] ) ) {
		return __( 'Unlimited', 'ecommerce-saas-manager' );
	}
	return number_format_i18n( (int) $limit['value'] );
};

/**
 * Format a storage limit (MB) for display.
 *
 * @param array|null $limit Limit entry from the aggregate.
 * @return string
 */
$esm_format_storage = function ( $limit ) use ( $esm_format_limit ) {
	if ( ! $limit || ! empty( $limit['unlimited'] ) ) {
		return __( 'Unlimited', 'ecommerce-saas-manager' );
	}
	$mb = (int) $limit['value'];
	if ( $mb >= 1024 ) {
		return number_format_i18n( $mb / 1024, $mb % 1024 ? 1 : 0 ) . ' GB';
	}
	return $esm_format_limit( $limit ) . ' MB';
};
$esm_in_tab = ! empty( $in_tab );
?>
<?php if ( ! $esm_in_tab ) : ?>
<div class="wrap esm-plans" data-esm-noun="plans" data-esm-add-label="+ Plan">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Plans', 'ecommerce-saas-manager' ); ?></h1>
<?php endif; ?>
	<a href="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url( array( 'action' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Create Plan', 'ecommerce-saas-manager' ); ?></a>
<?php if ( ! $esm_in_tab ) : ?>
	<hr class="wp-header-end">
<?php endif; ?>

	<?php if ( ! $esm_in_tab && $notice && '' !== $notice['message'] ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Name', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Monthly', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Yearly', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Trial', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Websites', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Products', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Storage', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Order', 'ecommerce-saas-manager' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'ecommerce-saas-manager' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $plans ) ) : ?>
				<tr>
					<td colspan="10"><?php esc_html_e( 'No plans yet. Create the first plan.', 'ecommerce-saas-manager' ); ?></td>
				</tr>
			<?php endif; ?>
			<?php foreach ( $plans as $aggregate ) : ?>
				<?php
				$plan    = $aggregate['plan'];
				$monthly = isset( $aggregate['prices']['monthly'] ) ? $aggregate['prices']['monthly'] : null;
				$yearly  = isset( $aggregate['prices']['yearly'] ) ? $aggregate['prices']['yearly'] : null;
				$trial   = null;
				foreach ( array( $monthly, $yearly ) as $price_row ) {
					if ( $price_row && 1 === (int) $price_row->trial_enabled && (int) $price_row->trial_days > 0 ) {
						$trial = (int) $price_row->trial_days;
						break;
					}
				}
				?>
				<tr>
					<td>
						<strong>
							<a data-esm-no-popup href="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url( array( 'action' => 'edit', 'plan_id' => (int) $plan->id ) ) ); ?>">
								<?php echo esc_html( $plan->name ); ?>
							</a>
						</strong>
						<br><code><?php echo esc_html( $plan->slug ); ?></code>
						<?php if ( ! empty( $plan->badge ) ) : ?>
							<span class="esm-plan-badge"><?php echo esc_html( $plan->badge ); ?></span>
						<?php endif; ?>
						<?php if ( empty( $plan->is_public ) ) : ?>
							<span class="description"><?php esc_html_e( '(private)', 'ecommerce-saas-manager' ); ?></span>
						<?php endif; ?>
						<?php $usage = isset( $aggregate['usage'] ) ? $aggregate['usage'] : array( 'subscriptions' => 0, 'stores' => 0, 'in_use' => false ); ?>
						<br><span class="description">
						<?php
						if ( $usage['in_use'] ) {
							echo esc_html(
								sprintf(
									/* translators: 1: subscription count, 2: website count. */
									__( 'In use: %1$d subscription(s) · %2$d website(s)', 'ecommerce-saas-manager' ),
									$usage['subscriptions'],
									$usage['stores']
								)
							);
						} else {
							esc_html_e( 'Not in use', 'ecommerce-saas-manager' );
						}
						?>
						</span>
					</td>
					<td><?php echo esc_html( $esm_format_price( $monthly ) ); ?></td>
					<td><?php echo esc_html( $esm_format_price( $yearly ) ); ?></td>
					<td>
						<?php
						echo $trial
							? esc_html(
								sprintf(
									/* translators: %d: number of trial days. */
									_n( '%d day', '%d days', $trial, 'ecommerce-saas-manager' ),
									$trial
								)
							)
							: '—';
						?>
					</td>
					<td><?php echo esc_html( $esm_format_limit( isset( $aggregate['limits']['websites'] ) ? $aggregate['limits']['websites'] : null ) ); ?></td>
					<td><?php echo esc_html( $esm_format_limit( isset( $aggregate['limits']['products'] ) ? $aggregate['limits']['products'] : null ) ); ?></td>
					<td><?php echo esc_html( $esm_format_storage( isset( $aggregate['limits']['storage_mb'] ) ? $aggregate['limits']['storage_mb'] : null ) ); ?></td>
					<td><?php echo esc_html( ucfirst( $plan->status ) ); ?></td>
					<td><?php echo esc_html( number_format_i18n( (int) $plan->display_order ) ); ?></td>
					<td>
						<a class="button button-small" data-esm-no-popup href="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url( array( 'action' => 'edit', 'plan_id' => (int) $plan->id ) ) ); ?>">
							<?php esc_html_e( 'Edit', 'ecommerce-saas-manager' ); ?>
						</a>
						<?php if ( $usage['in_use'] ) : ?>
							<button type="button" class="button button-small" disabled aria-disabled="true"
								title="<?php esc_attr_e( 'This plan is already in use and cannot be deleted. Set it inactive instead.', 'ecommerce-saas-manager' ); ?>">
								<?php esc_html_e( 'Delete', 'ecommerce-saas-manager' ); ?>
							</button>
							<br><span class="description"><?php esc_html_e( 'In use — cannot delete', 'ecommerce-saas-manager' ); ?></span>
						<?php else : ?>
							<form method="post" action="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url() ); ?>" class="esm-inline-form">
								<?php wp_nonce_field( 'esm_delete_plan_' . (int) $plan->id ); ?>
								<input type="hidden" name="esm_plan_action" value="delete">
								<input type="hidden" name="plan_id" value="<?php echo esc_attr( (int) $plan->id ); ?>">
								<button type="submit" class="button button-small button-link-delete"
									data-confirm="<?php echo esc_attr__( 'Delete this plan? This cannot be undone.', 'ecommerce-saas-manager' ); ?>">
									<?php esc_html_e( 'Delete', 'ecommerce-saas-manager' ); ?>
								</button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php if ( ! $esm_in_tab ) : ?>
</div>
<?php endif; ?>
