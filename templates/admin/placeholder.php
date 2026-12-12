<?php
/**
 * Placeholder template for modules built in later phases.
 *
 * Variables in scope: $title (page title).
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap">
	<h1><?php echo esc_html( $title ); ?></h1>
	<div class="notice notice-info">
		<p>
			<?php
			printf(
				/* translators: %s: module name. */
				esc_html__( 'The %s module is part of a later phase and is not built yet. The menu entry is registered now so the platform structure is complete.', 'ecommerce-saas-manager' ),
				esc_html( $title )
			);
			?>
		</p>
	</div>
</div>
