<?php
/**
 * Create / Edit plan form template.
 *
 * Variables in scope: $aggregate (plan aggregate or null for new),
 * $plan_usage, $plan_themes, $plan_plugins (installed lists for
 * the separate Themes / Plugins tabs, v1.20.178),
 * $feature_catalog, $limit_catalog, $billing_cycles,
 * $notice, $in_tab (true inside the Subscriptions > Plans tab,
 * v1.20.112: heading drops to h2 and the tab page's notice is
 * the only one; the wrap stays for the plan-settings tabs JS).
 * Edit opens this plan's own settings page (v1.20.104);
 * each settings section is its own tab (v1.20.105) and each
 * pricing billing cycle is its own subtab (v1.20.106).
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$plan    = $aggregate ? $aggregate['plan'] : null;
$plan_id = $plan ? (int) $plan->id : 0;
$prices  = $aggregate ? $aggregate['prices'] : array();
$limits  = $aggregate ? $aggregate['limits'] : array();
$enabled = $aggregate ? $aggregate['features'] : array();

/**
 * Current value of a plan field, or a default for a new plan.
 *
 * @param string $field   Plan column.
 * @param mixed  $default Default when creating.
 * @return mixed
 */
$esm_plan_value = function ( $field, $default = '' ) use ( $plan ) {
	if ( $plan && isset( $plan->$field ) && null !== $plan->$field ) {
		return $plan->$field;
	}
	return $default;
};

$esm_plan_tabs = array(
	'general'  => __( 'General', 'ecommerce-saas-manager' ),
	'pricing'  => __( 'Pricing', 'ecommerce-saas-manager' ),
	'limits'   => __( 'Resource Limits', 'ecommerce-saas-manager' ),
	'features' => __( 'Features', 'ecommerce-saas-manager' ),
	'themes'   => __( 'Themes', 'ecommerce-saas-manager' ),
	'plugins'  => __( 'Plugins', 'ecommerce-saas-manager' ),
);
if ( $plan_id && $plan ) {
	$esm_plan_tabs['delete'] = __( 'Delete', 'ecommerce-saas-manager' );
}
$esm_in_tab    = ! empty( $in_tab );
$esm_heading   = $esm_in_tab ? 'h2' : 'h1';
?>
<div class="wrap esm-plan-form" data-esm-noun="plans">
	<<?php echo esc_html( $esm_heading ); ?>>
		<?php
		if ( $plan_id && $plan ) {
			printf(
				/* translators: %s: plan name. */
				esc_html__( '%s Plan Settings', 'ecommerce-saas-manager' ),
				esc_html( $plan->name )
			);
		} else {
			esc_html_e( 'Create Plan', 'ecommerce-saas-manager' );
		}
		?>
	</<?php echo esc_html( $esm_heading ); ?>>
	<?php if ( $plan_id && $plan ) : ?>
		<p class="esm-plan-settings-meta">
			<?php
			printf(
				/* translators: 1: plan slug, 2: subscription count, 3: website count. */
				esc_html__( 'Settings for this plan only (slug: %1$s). In use by %2$d subscription(s) and %3$d website(s).', 'ecommerce-saas-manager' ),
				esc_html( $plan->slug ),
				(int) $plan_usage['subscriptions'],
				(int) $plan_usage['stores']
			);
			?>
			<a href="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url() ); ?>"><?php esc_html_e( '← Back to all plans', 'ecommerce-saas-manager' ); ?></a>
		</p>
	<?php endif; ?>

	<?php if ( ! $esm_in_tab && $notice && '' !== $notice['message'] ) : ?>
		<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<nav class="esm-onboarding-tabs esm-plan-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Plan settings sections', 'ecommerce-saas-manager' ); ?>">
		<?php foreach ( $esm_plan_tabs as $esm_tab_key => $esm_tab_label ) : ?>
			<button type="button" role="tab" id="esm-plan-tab-<?php echo esc_attr( $esm_tab_key ); ?>"
				class="esm-onboarding-tab esm-plan-tab<?php echo 'general' === $esm_tab_key ? ' is-active' : ''; ?>"
				data-esm-plan-tab="<?php echo esc_attr( $esm_tab_key ); ?>"
				aria-controls="esm-plan-panel-<?php echo esc_attr( $esm_tab_key ); ?>"
				aria-selected="<?php echo 'general' === $esm_tab_key ? 'true' : 'false'; ?>"
				tabindex="<?php echo 'general' === $esm_tab_key ? '0' : '-1'; ?>"><?php echo esc_html( $esm_tab_label ); ?></button>
		<?php endforeach; ?>
	</nav>

	<form method="post" action="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url() ); ?>">
		<?php wp_nonce_field( 'esm_save_plan' ); ?>
		<input type="hidden" name="esm_plan_action" value="save">
		<input type="hidden" name="plan_id" value="<?php echo esc_attr( $plan_id ); ?>">

		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-general" role="tabpanel" data-esm-plan-panel="general" aria-labelledby="esm-plan-tab-general">
		<h2><?php esc_html_e( 'General settings', 'ecommerce-saas-manager' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="esm-plan-name"><?php esc_html_e( 'Plan name', 'ecommerce-saas-manager' ); ?></label></th>
				<td><input name="plan[name]" id="esm-plan-name" type="text" class="regular-text" required
					value="<?php echo esc_attr( $esm_plan_value( 'name' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-slug"><?php esc_html_e( 'Slug', 'ecommerce-saas-manager' ); ?></label></th>
				<td>
					<input name="plan[slug]" id="esm-plan-slug" type="text" class="regular-text"
						value="<?php echo esc_attr( $esm_plan_value( 'slug' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Leave empty to generate from the name. Must be unique.', 'ecommerce-saas-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-short"><?php esc_html_e( 'Short description', 'ecommerce-saas-manager' ); ?></label></th>
				<td><input name="plan[short_description]" id="esm-plan-short" type="text" class="large-text"
					value="<?php echo esc_attr( $esm_plan_value( 'short_description' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-description"><?php esc_html_e( 'Full description', 'ecommerce-saas-manager' ); ?></label></th>
				<td><textarea name="plan[description]" id="esm-plan-description" class="large-text" rows="4"><?php echo esc_textarea( $esm_plan_value( 'description' ) ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-icon"><?php esc_html_e( 'Icon', 'ecommerce-saas-manager' ); ?></label></th>
				<td>
					<input name="plan[icon]" id="esm-plan-icon" type="text" class="regular-text"
						value="<?php echo esc_attr( $esm_plan_value( 'icon' ) ); ?>">
					<p class="description"><?php esc_html_e( 'Dashicon class or emoji shown with the plan.', 'ecommerce-saas-manager' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-color"><?php esc_html_e( 'Color', 'ecommerce-saas-manager' ); ?></label></th>
				<td><input name="plan[color]" id="esm-plan-color" type="text" class="regular-text" placeholder="#0866f5"
					value="<?php echo esc_attr( $esm_plan_value( 'color' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-badge"><?php esc_html_e( 'Badge', 'ecommerce-saas-manager' ); ?></label></th>
				<td><input name="plan[badge]" id="esm-plan-badge" type="text" class="regular-text"
					value="<?php echo esc_attr( $esm_plan_value( 'badge' ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-status"><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></label></th>
				<td>
					<select name="plan[status]" id="esm-plan-status">
						<option value="active" <?php selected( $esm_plan_value( 'status', 'active' ), 'active' ); ?>><?php esc_html_e( 'Active', 'ecommerce-saas-manager' ); ?></option>
						<option value="inactive" <?php selected( $esm_plan_value( 'status', 'active' ), 'inactive' ); ?>><?php esc_html_e( 'Inactive', 'ecommerce-saas-manager' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="esm-plan-order"><?php esc_html_e( 'Display order', 'ecommerce-saas-manager' ); ?></label></th>
				<td><input name="plan[display_order]" id="esm-plan-order" type="number" class="small-text"
					value="<?php echo esc_attr( $esm_plan_value( 'display_order', 0 ) ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Visibility', 'ecommerce-saas-manager' ); ?></th>
				<td>
					<label><input name="plan[is_public]" type="checkbox" value="1" <?php checked( (int) $esm_plan_value( 'is_public', 1 ), 1 ); ?>>
						<?php esc_html_e( 'Public plan (shown on pricing pages and the API)', 'ecommerce-saas-manager' ); ?></label><br>
					<label><input name="plan[is_featured]" type="checkbox" value="1" <?php checked( (int) $esm_plan_value( 'is_featured', 0 ), 1 ); ?>>
						<?php esc_html_e( 'Featured plan', 'ecommerce-saas-manager' ); ?></label><br>
					<label><input name="plan[is_recommended]" type="checkbox" value="1" <?php checked( (int) $esm_plan_value( 'is_recommended', 0 ), 1 ); ?>>
						<?php esc_html_e( 'Recommended plan', 'ecommerce-saas-manager' ); ?></label>
				</td>
			</tr>
		</table>

		</section>

		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-pricing" role="tabpanel" data-esm-plan-panel="pricing" aria-labelledby="esm-plan-tab-pricing">
		<h2><?php esc_html_e( 'Pricing', 'ecommerce-saas-manager' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Each billing cycle has its own subtab. Enable each cycle this plan offers. Prices are in the plan currency; tax and trial settings apply per cycle.', 'ecommerce-saas-manager' ); ?></p>

		<?php
		// Open the first enabled cycle's subtab; Monthly for a new plan.
		$esm_default_cycle = isset( $billing_cycles['monthly'] ) ? 'monthly' : key( $billing_cycles );
		foreach ( $billing_cycles as $esm_cycle_key => $esm_cycle_name ) {
			if ( isset( $prices[ $esm_cycle_key ] ) ) {
				$esm_default_cycle = $esm_cycle_key;
				break;
			}
		}
		?>
		<nav class="esm-price-subtabs" role="tablist" aria-label="<?php esc_attr_e( 'Billing cycles', 'ecommerce-saas-manager' ); ?>"
			data-esm-on-label="<?php esc_attr_e( 'On', 'ecommerce-saas-manager' ); ?>"
			data-esm-off-label="<?php esc_attr_e( 'Off', 'ecommerce-saas-manager' ); ?>">
			<?php foreach ( $billing_cycles as $cycle => $cycle_label ) : ?>
				<?php $esm_cycle_on = isset( $prices[ $cycle ] ); ?>
				<button type="button" role="tab" id="esm-price-subtab-<?php echo esc_attr( $cycle ); ?>"
					class="esm-price-subtab<?php echo $cycle === $esm_default_cycle ? ' is-active' : ''; ?><?php echo $esm_cycle_on ? ' is-enabled' : ''; ?>"
					data-esm-price-subtab="<?php echo esc_attr( $cycle ); ?>"
					aria-controls="esm-price-panel-<?php echo esc_attr( $cycle ); ?>"
					aria-selected="<?php echo $cycle === $esm_default_cycle ? 'true' : 'false'; ?>"
					tabindex="<?php echo $cycle === $esm_default_cycle ? '0' : '-1'; ?>">
					<span class="esm-price-subtab-label"><?php echo esc_html( $cycle_label ); ?></span>
					<span class="esm-price-subtab-state"><?php echo $esm_cycle_on ? esc_html__( 'On', 'ecommerce-saas-manager' ) : esc_html__( 'Off', 'ecommerce-saas-manager' ); ?></span>
				</button>
			<?php endforeach; ?>
		</nav>

		<?php foreach ( $billing_cycles as $cycle => $cycle_label ) : ?>
			<?php $row = isset( $prices[ $cycle ] ) ? $prices[ $cycle ] : null; ?>
			<fieldset class="esm-price-cycle esm-price-panel" id="esm-price-panel-<?php echo esc_attr( $cycle ); ?>"
				role="tabpanel" data-esm-price-panel="<?php echo esc_attr( $cycle ); ?>"
				aria-labelledby="esm-price-subtab-<?php echo esc_attr( $cycle ); ?>">
				<legend>
					<label>
						<input name="prices[<?php echo esc_attr( $cycle ); ?>][enabled]" type="checkbox" value="1"
							data-esm-price-enabled="<?php echo esc_attr( $cycle ); ?>" <?php checked( null !== $row ); ?>>
						<strong><?php echo esc_html( $cycle_label ); ?></strong>
					</label>
				</legend>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Price', 'ecommerce-saas-manager' ); ?></th>
						<td>
							<input name="prices[<?php echo esc_attr( $cycle ); ?>][price]" type="number" step="0.01" min="0" class="regular-text"
								value="<?php echo esc_attr( $row ? $row->price : '' ); ?>">
							<input name="prices[<?php echo esc_attr( $cycle ); ?>][currency]" type="text" class="small-text" maxlength="3"
								value="<?php echo esc_attr( $row ? $row->currency : 'USD' ); ?>"
								aria-label="<?php esc_attr_e( 'Currency code', 'ecommerce-saas-manager' ); ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Promotional price', 'ecommerce-saas-manager' ); ?></th>
						<td><input name="prices[<?php echo esc_attr( $cycle ); ?>][promo_price]" type="number" step="0.01" min="0" class="regular-text"
							value="<?php echo esc_attr( $row && null !== $row->promo_price ? $row->promo_price : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Setup fee', 'ecommerce-saas-manager' ); ?></th>
						<td><input name="prices[<?php echo esc_attr( $cycle ); ?>][setup_fee]" type="number" step="0.01" min="0" class="regular-text"
							value="<?php echo esc_attr( $row ? $row->setup_fee : '0' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Discount %', 'ecommerce-saas-manager' ); ?></th>
						<td><input name="prices[<?php echo esc_attr( $cycle ); ?>][discount_percent]" type="number" step="0.01" min="0" max="100" class="small-text"
							value="<?php echo esc_attr( $row && null !== $row->discount_percent ? $row->discount_percent : '' ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Tax', 'ecommerce-saas-manager' ); ?></th>
						<td>
							<input name="prices[<?php echo esc_attr( $cycle ); ?>][tax_rate]" type="number" step="0.01" min="0" max="100" class="small-text"
								value="<?php echo esc_attr( $row ? $row->tax_rate : '0' ); ?>"
								aria-label="<?php esc_attr_e( 'Tax rate percent', 'ecommerce-saas-manager' ); ?>"> %
							<input type="hidden" name="prices[<?php echo esc_attr( $cycle ); ?>][tax_inclusive]" value="0">
							<label><input name="prices[<?php echo esc_attr( $cycle ); ?>][tax_inclusive]" type="checkbox" value="1" <?php checked( $row && 1 === (int) $row->tax_inclusive ); ?>>
								<?php esc_html_e( 'Price includes tax', 'ecommerce-saas-manager' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Free trial', 'ecommerce-saas-manager' ); ?></th>
						<td>
							<input type="hidden" name="prices[<?php echo esc_attr( $cycle ); ?>][trial_enabled]" value="0">
							<label><input name="prices[<?php echo esc_attr( $cycle ); ?>][trial_enabled]" type="checkbox" value="1" <?php checked( $row && 1 === (int) $row->trial_enabled ); ?>>
								<?php esc_html_e( 'Trial enabled', 'ecommerce-saas-manager' ); ?></label>
							<input name="prices[<?php echo esc_attr( $cycle ); ?>][trial_days]" type="number" min="0" max="365" class="small-text"
								value="<?php echo esc_attr( $row ? $row->trial_days : '0' ); ?>"
								aria-label="<?php esc_attr_e( 'Trial days', 'ecommerce-saas-manager' ); ?>">
							<?php esc_html_e( 'days', 'ecommerce-saas-manager' ); ?>
							<input type="hidden" name="prices[<?php echo esc_attr( $cycle ); ?>][trial_card_required]" value="0">
							<label><input name="prices[<?php echo esc_attr( $cycle ); ?>][trial_card_required]" type="checkbox" value="1" <?php checked( $row && 1 === (int) $row->trial_card_required ); ?>>
								<?php esc_html_e( 'Credit card required for trial', 'ecommerce-saas-manager' ); ?></label>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Renewal', 'ecommerce-saas-manager' ); ?></th>
						<td>
							<input type="hidden" name="prices[<?php echo esc_attr( $cycle ); ?>][auto_renew]" value="0">
							<label><input name="prices[<?php echo esc_attr( $cycle ); ?>][auto_renew]" type="checkbox" value="1" <?php checked( ! $row || 1 === (int) $row->auto_renew ); ?>>
								<?php esc_html_e( 'Automatic renewal', 'ecommerce-saas-manager' ); ?></label>
						</td>
					</tr>
				</table>
			</fieldset>
		<?php endforeach; ?>

		</section>

		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-limits" role="tabpanel" data-esm-plan-panel="limits" aria-labelledby="esm-plan-tab-limits">
		<h2><?php esc_html_e( 'Resource limits', 'ecommerce-saas-manager' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Every limit is a number or unlimited. Storage and file size are in MB (1024 MB = 1 GB).', 'ecommerce-saas-manager' ); ?></p>
		<table class="form-table" role="presentation">
			<?php foreach ( $limit_catalog as $key => $definition ) : ?>
				<?php $limit = isset( $limits[ $key ] ) ? $limits[ $key ] : array( 'value' => null, 'unlimited' => true ); ?>
				<tr>
					<th scope="row"><label for="esm-limit-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $definition['label'] ); ?></label></th>
					<td>
						<input name="limits[<?php echo esc_attr( $key ); ?>]" id="esm-limit-<?php echo esc_attr( $key ); ?>"
							type="number" min="0" class="regular-text"
							value="<?php echo esc_attr( $limit['unlimited'] ? '' : $limit['value'] ); ?>">
						<label><input name="limits_unlimited[<?php echo esc_attr( $key ); ?>]" type="checkbox" value="1" <?php checked( ! empty( $limit['unlimited'] ) ); ?>>
							<?php esc_html_e( 'Unlimited', 'ecommerce-saas-manager' ); ?></label>
						<span class="description"><?php echo esc_html( $definition['unit'] ); ?></span>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		</section>

		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-features" role="tabpanel" data-esm-plan-panel="features" aria-labelledby="esm-plan-tab-features">
		<h2><?php esc_html_e( 'Features', 'ecommerce-saas-manager' ); ?></h2>
		<div class="esm-feature-grid">
			<?php foreach ( $feature_catalog as $feature ) : ?>
				<label class="esm-feature-toggle">
					<input name="features[]" type="checkbox" value="<?php echo esc_attr( $feature->feature_key ); ?>"
						<?php checked( in_array( $feature->feature_key, $enabled, true ) ); ?>>
					<?php echo esc_html( $feature->name ); ?>
					<span class="description">(<?php echo esc_html( $feature->category ); ?>)</span>
				</label>
			<?php endforeach; ?>
		</div>
		<?php if ( empty( $feature_catalog ) ) : ?>
			<p class="description"><?php esc_html_e( 'The feature catalog is seeded automatically; reload this page if it is empty.', 'ecommerce-saas-manager' ); ?></p>
		<?php endif; ?>

		</section>

		<?php
		/**
		 * Themes / Plugins allowed-list picker (v1.20.178):
		 * installed list with checkbox select/remove, search,
		 * selected-only filter and pagination (admin.js, 10 per
		 * page). Without JS every row stays visible and usable.
		 * Nothing selected = no explicit list for this plan.
		 */
		$esm_allow_picker = function ( $key, $items, $noun ) {
			$selected_count = 0;
			foreach ( $items as $item ) {
				if ( ! empty( $item['selected'] ) ) {
					$selected_count++;
				}
			}
			?>
			<div class="esm-allow-picker" data-esm-allow-picker="<?php echo esc_attr( $key ); ?>" data-esm-per-page="10">
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>_present" value="1">
				<div class="esm-allow-toolbar">
					<input type="search" class="regular-text esm-allow-search" data-esm-allow-search
						placeholder="<?php echo esc_attr( sprintf( /* translators: %s: themes or plugins. */ __( 'Search %s…', 'ecommerce-saas-manager' ), $noun ) ); ?>"
						aria-label="<?php echo esc_attr( sprintf( /* translators: %s: themes or plugins. */ __( 'Search %s', 'ecommerce-saas-manager' ), $noun ) ); ?>">
					<label class="esm-allow-selected-only"><input type="checkbox" data-esm-allow-selected-only>
						<?php esc_html_e( 'Selected only', 'ecommerce-saas-manager' ); ?></label>
					<button type="button" class="button" data-esm-allow-select-page><?php esc_html_e( 'Select page', 'ecommerce-saas-manager' ); ?></button>
					<button type="button" class="button" data-esm-allow-clear><?php esc_html_e( 'Clear all', 'ecommerce-saas-manager' ); ?></button>
					<span class="esm-allow-count" data-esm-allow-count aria-live="polite">
						<?php
						printf(
							/* translators: 1: selected count, 2: total count, 3: themes or plugins. */
							esc_html__( '%1$d of %2$d %3$s selected', 'ecommerce-saas-manager' ),
							(int) $selected_count,
							count( $items ),
							esc_html( $noun )
						);
						?>
					</span>
				</div>
				<div class="esm-allow-list" data-esm-allow-list>
					<?php foreach ( $items as $item ) : ?>
						<label class="esm-allow-row<?php echo ! empty( $item['selected'] ) ? ' is-selected' : ''; ?>" data-esm-allow-row
							data-esm-search="<?php echo esc_attr( strtolower( $item['name'] . ' ' . $item['slug'] . ' ' . $item['status'] ) ); ?>">
							<input type="checkbox" name="<?php echo esc_attr( $key ); ?>[]" value="<?php echo esc_attr( $item['slug'] ); ?>"
								<?php checked( ! empty( $item['selected'] ) ); ?>>
							<span class="esm-allow-name"><?php echo esc_html( $item['name'] ); ?></span>
							<code class="esm-allow-slug"><?php echo esc_html( $item['slug'] ); ?></code>
							<?php if ( '' !== $item['version'] ) : ?>
								<span class="esm-allow-version">v<?php echo esc_html( $item['version'] ); ?></span>
							<?php endif; ?>
							<span class="esm-allow-status"><?php echo esc_html( $item['status'] ); ?></span>
						</label>
					<?php endforeach; ?>
					<p class="esm-allow-empty description" data-esm-allow-empty hidden>
						<?php esc_html_e( 'No matches. Clear the search to see the full list.', 'ecommerce-saas-manager' ); ?>
					</p>
					<?php if ( empty( $items ) ) : ?>
						<p class="description"><?php esc_html_e( 'Nothing installed yet.', 'ecommerce-saas-manager' ); ?></p>
					<?php endif; ?>
				</div>
				<nav class="esm-allow-pagination" data-esm-allow-pagination aria-label="<?php echo esc_attr( sprintf( /* translators: %s: themes or plugins. */ __( '%s pages', 'ecommerce-saas-manager' ), ucfirst( $noun ) ) ); ?>"></nav>
				<p class="description">
					<?php
					printf(
						/* translators: %s: themes or plugins. */
						esc_html__( 'Tick the %s this plan allows; untick to remove. Nothing selected means no explicit list for this plan.', 'ecommerce-saas-manager' ),
						esc_html( $noun )
					);
					?>
				</p>
			</div>
			<?php
		};
		?>

		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-themes" role="tabpanel" data-esm-plan-panel="themes" aria-labelledby="esm-plan-tab-themes">
		<h2><?php esc_html_e( 'Allowed themes', 'ecommerce-saas-manager' ); ?></h2>
		<?php $esm_allow_picker( 'themes', isset( $plan_themes ) ? $plan_themes : array(), __( 'themes', 'ecommerce-saas-manager' ) ); ?>
		</section>

		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-plugins" role="tabpanel" data-esm-plan-panel="plugins" aria-labelledby="esm-plan-tab-plugins">
		<h2><?php esc_html_e( 'Allowed plugins', 'ecommerce-saas-manager' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Network-active plugins are included automatically for all plans and unused plugins are removed, so neither is shown here. Select only extra plugins for this plan.', 'ecommerce-saas-manager' ); ?></p>
		<?php $esm_allow_picker( 'plugins', isset( $plan_plugins ) ? $plan_plugins : array(), __( 'plugins', 'ecommerce-saas-manager' ) ); ?>
		</section>

		<?php submit_button( $plan_id ? __( 'Save Plan Settings', 'ecommerce-saas-manager' ) : __( 'Create Plan', 'ecommerce-saas-manager' ) ); ?>
		<p><a href="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url() ); ?>"><?php esc_html_e( '← Back to all plans', 'ecommerce-saas-manager' ); ?></a></p>
	</form>

	<?php if ( $plan_id && $plan ) : ?>
		<section class="esm-design-form-card esm-plan-panel" id="esm-plan-panel-delete" role="tabpanel" data-esm-plan-panel="delete" aria-labelledby="esm-plan-tab-delete">
		<h2><?php esc_html_e( 'Delete this plan', 'ecommerce-saas-manager' ); ?></h2>
		<?php if ( $plan_usage['in_use'] ) : ?>
			<p>
				<?php
				printf(
					/* translators: 1: subscription count, 2: website count. */
					esc_html__( 'This plan is already in use (%1$d subscription(s), %2$d website(s)), so it cannot be deleted. Set Status to Inactive above if you no longer want to offer it.', 'ecommerce-saas-manager' ),
					(int) $plan_usage['subscriptions'],
					(int) $plan_usage['stores']
				);
				?>
			</p>
			<button type="button" class="button" disabled aria-disabled="true"><?php esc_html_e( 'Delete Plan', 'ecommerce-saas-manager' ); ?></button>
		<?php else : ?>
			<p><?php esc_html_e( 'This plan is not in use. Deleting it removes its prices, limits and features permanently.', 'ecommerce-saas-manager' ); ?></p>
			<form method="post" action="<?php echo esc_url( \EcommerceSaasManager\Modules\Plans\PlansAdminPage::url() ); ?>">
				<?php wp_nonce_field( 'esm_delete_plan_' . $plan_id ); ?>
				<input type="hidden" name="esm_plan_action" value="delete">
				<input type="hidden" name="plan_id" value="<?php echo esc_attr( $plan_id ); ?>">
				<button type="submit" class="button button-link-delete"
					data-confirm="<?php echo esc_attr__( 'Delete this plan? This cannot be undone.', 'ecommerce-saas-manager' ); ?>">
					<?php esc_html_e( 'Delete Plan', 'ecommerce-saas-manager' ); ?>
				</button>
			</form>
		<?php endif; ?>
		</section>
	<?php endif; ?>
</div>
