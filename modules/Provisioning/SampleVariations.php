<?php
/**
 * Sample variable products: real WooCommerce attributes + variations
 * (color/size) for demo datasets, so the storefront color-swatch /
 * Size & Quantity pattern has real stock, prices and images to show.
 * Idempotent by variation SKU; owner products are never touched by
 * callers (sample-marked products only).
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SampleVariations {

	/**
	 * Whether a dataset item declares variations.
	 *
	 * @param array $item Dataset product.
	 * @return bool
	 */
	public static function is_variable_item( $item ) {
		return is_array( $item )
			&& isset( $item['type'] ) && 'variable' === $item['type']
			&& ! empty( $item['attributes'] ) && is_array( $item['attributes'] )
			&& ! empty( $item['variations'] ) && is_array( $item['variations'] );
	}

	/**
	 * Set local attributes + defaults on a variable product (pre-save).
	 *
	 * @param \WC_Product_Variable $product Product.
	 * @param array                $item    Dataset product.
	 */
	public static function apply_attributes( $product, $item ) {
		$attributes = array();
		$defaults   = array();
		$position   = 0;
		foreach ( (array) $item['attributes'] as $attribute ) {
			$name    = isset( $attribute['name'] ) ? sanitize_text_field( (string) $attribute['name'] ) : '';
			$options = isset( $attribute['options'] ) && is_array( $attribute['options'] )
				? array_values( array_filter( array_map( 'sanitize_text_field', $attribute['options'] ) ) )
				: array();
			if ( '' === $name || ! $options ) {
				continue;
			}
			$attr = new \WC_Product_Attribute();
			$attr->set_name( $name );
			$attr->set_options( $options );
			$attr->set_position( $position++ );
			$attr->set_visible( true );
			$attr->set_variation( true );
			$attributes[] = $attr;
			// Default: explicit default_attributes, else first option —
			// color/size arrive preselected like the reference pattern.
			$default = isset( $item['default_attributes'][ $name ] )
				? sanitize_text_field( (string) $item['default_attributes'][ $name ] )
				: $options[0];
			if ( in_array( $default, $options, true ) ) {
				$defaults[ sanitize_title( $name ) ] = $default;
			}
		}
		if ( $attributes ) {
			$product->set_attributes( $attributes );
		}
		if ( $defaults ) {
			$product->set_default_attributes( $defaults );
		}
	}

	/**
	 * Create any missing variations for a saved variable product.
	 * Variation image: the color image (item color_images map) when
	 * provided, else the parent image. Stock/price per variation.
	 *
	 * @param int   $product_id Parent product ID.
	 * @param array $item       Dataset product.
	 * @param int   $image_id   Parent featured image ID (fallback).
	 * @return int Variations created.
	 */
	public static function ensure_variations( $product_id, $item, $image_id = 0 ) {
		if ( ! $product_id || ! class_exists( 'WC_Product_Variation' ) ) {
			return 0;
		}
		$parent_sku   = isset( $item['sku'] ) ? sanitize_text_field( (string) $item['sku'] ) : '';
		$color_images = isset( $item['color_images'] ) && is_array( $item['color_images'] ) ? $item['color_images'] : array();
		$image_cache  = array();
		$created      = 0;

		foreach ( (array) $item['variations'] as $variation_data ) {
			if ( ! is_array( $variation_data ) || empty( $variation_data['attributes'] ) ) {
				continue;
			}
			$suffix = isset( $variation_data['sku_suffix'] ) ? sanitize_text_field( (string) $variation_data['sku_suffix'] ) : '';
			$sku    = $parent_sku && $suffix ? $parent_sku . '-' . $suffix : '';
			if ( $sku && function_exists( 'wc_get_product_id_by_sku' ) && wc_get_product_id_by_sku( $sku ) ) {
				continue;
			}
			$attributes = array();
			foreach ( (array) $variation_data['attributes'] as $name => $value ) {
				$attributes[ sanitize_title( (string) $name ) ] = sanitize_text_field( (string) $value );
			}
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( (int) $product_id );
			$variation->set_attributes( $attributes );
			if ( $sku ) {
				$variation->set_sku( $sku );
			}
			$price = isset( $variation_data['regular_price'] ) && is_numeric( $variation_data['regular_price'] )
				? (string) max( 0, (float) $variation_data['regular_price'] )
				: ( isset( $item['regular_price'] ) && is_numeric( $item['regular_price'] ) ? (string) max( 0, (float) $item['regular_price'] ) : '' );
			if ( '' !== $price ) {
				$variation->set_regular_price( $price );
			}
			if ( isset( $variation_data['sale_price'] ) && is_numeric( $variation_data['sale_price'] ) ) {
				$variation->set_sale_price( (string) max( 0, (float) $variation_data['sale_price'] ) );
			}
			$stock = isset( $variation_data['stock_quantity'] ) && is_numeric( $variation_data['stock_quantity'] )
				? max( 0, (int) $variation_data['stock_quantity'] )
				: null;
			if ( null !== $stock ) {
				$variation->set_manage_stock( true );
				$variation->set_stock_quantity( $stock );
				$variation->set_stock_status( $stock > 0 ? 'instock' : 'outofstock' );
			} else {
				$variation->set_manage_stock( false );
				$variation->set_stock_status( isset( $variation_data['stock_status'] ) && 'outofstock' === $variation_data['stock_status'] ? 'outofstock' : 'instock' );
			}
			// Color image wins so the swatch + gallery change per color.
			$color = '';
			foreach ( $attributes as $key => $value ) {
				if ( false !== strpos( $key, 'color' ) || false !== strpos( $key, 'colour' ) ) {
					$color = $value;
				}
			}
			$variation_image = (int) $image_id;
			if ( '' !== $color && ! empty( $color_images[ $color ] ) ) {
				if ( ! isset( $image_cache[ $color ] ) ) {
					$image_cache[ $color ] = self::sideload_image( $color_images[ $color ], $item['name'] . ' - ' . $color );
				}
				if ( $image_cache[ $color ] ) {
					$variation_image = (int) $image_cache[ $color ];
				}
			}
			if ( $variation_image ) {
				$variation->set_image_id( $variation_image );
			}
			$variation->set_status( 'publish' );
			if ( $variation->save() ) {
				$created++;
			}
		}

		if ( $created && class_exists( 'WC_Product_Variable' ) ) {
			\WC_Product_Variable::sync( (int) $product_id );
		}
		return $created;
	}

	/**
	 * Convert/repair an existing sample product into a variable
	 * product with variations (existing-store upgrade path).
	 *
	 * @param int   $product_id Product ID.
	 * @param array $item       Dataset product.
	 * @return bool Whether anything changed.
	 */
	public static function ensure_variable_product( $product_id, $item ) {
		if ( ! $product_id || ! self::is_variable_item( $item ) || ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}
		$changed = false;
		if ( ! $product->is_type( 'variable' ) ) {
			wp_set_object_terms( (int) $product_id, 'variable', 'product_type' );
			delete_transient( 'wc_product_children_' . (int) $product_id );
			$product = wc_get_product( $product_id );
			if ( ! $product || ! $product->is_type( 'variable' ) ) {
				return false;
			}
			$changed = true;
		}
		if ( ! $product->get_attributes() ) {
			self::apply_attributes( $product, $item );
			$product->save();
			$changed = true;
		}
		$image_id = (int) $product->get_image_id();
		if ( self::ensure_variations( (int) $product_id, $item, $image_id ) > 0 ) {
			$changed = true;
		}
		if ( $changed ) {
			update_post_meta( (int) $product_id, '_saas_variable_sample', 'yes' );
		}
		return $changed;
	}

	/**
	 * Sideload a remote demo image (extension-less Unsplash URLs get
	 * a .jpg name). Returns attachment ID or 0, never fatal.
	 *
	 * @param string $url   Image URL.
	 * @param string $title Attachment title.
	 * @return int
	 */
	public static function sideload_image( $url, $title ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || 0 !== strpos( $url, 'http' ) ) {
			return 0;
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$response = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}
		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return 0;
		}
		$tmp = wp_tempnam( 'saas-demo' );
		if ( ! $tmp || false === file_put_contents( $tmp, $body ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Temp file for sideload.
			return 0;
		}
		$name          = sanitize_title( (string) $title );
		$attachment_id = media_handle_sideload(
			array(
				'name'     => ( '' !== $name ? $name : 'demo-image' ) . '.jpg',
				'tmp_name' => $tmp,
			),
			0,
			sanitize_text_field( (string) $title )
		);
		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup.
			return 0;
		}
		return (int) $attachment_id;
	}
}
