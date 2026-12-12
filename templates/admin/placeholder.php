<?php
/**
 * Placeholder template — delegates to the designed platform pages
 * renderer (v1.19.0). Variables in scope: $slug, $title.
 *
 * @package EcommerceSaasManager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

\EcommerceSaasManager\Core\PlatformAdminPages::render( isset( $slug ) ? $slug : '', $title );
