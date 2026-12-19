<?php
/**
 * Content provisioning steps: categories, sample products, homepage,
 * default pages, navigation, template parts, page assignment, owner
 * permissions, plan restrictions, SEO/preview state and health
 * checks (builder spec sections 36-42, 58).
 *
 * Every step is idempotent — categories match by slug, products by
 * SKU, pages/navigation/parts by slug — so a resumed job never
 * duplicates content and never overwrites owner edits on generated
 * pages after first creation.
 *
 * @package EcommerceSaasManager\Modules\Provisioning
 */

namespace EcommerceSaasManager\Modules\Provisioning;

use EcommerceSaasManager\Modules\Customers\CustomerTables;
use EcommerceSaasManager\Modules\Dashboard\StoreOwnerPermissions;
use EcommerceSaasManager\Permissions\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content generation steps.
 */
trait ContentSetupTrait {

	/**
	 * Sample dataset for this store (package data or bundled dataset).
	 *
	 * @param array $ctx Provisioning context.
	 * @return array {categories: array, products: array, dataset: string}
	 */
	private function sample_dataset( $ctx ) {
		$slug     = $ctx['store']->template_slug;
		$manifest = isset( $ctx['manifest'] ) && is_array( $ctx['manifest'] ) ? $ctx['manifest'] : array();

		$categories = TemplatePackage::package_json( $slug, isset( $manifest['sample_categories'] ) ? $manifest['sample_categories'] : 'data/categories.json' );
		$products   = TemplatePackage::package_json( $slug, isset( $manifest['sample_products'] ) ? $manifest['sample_products'] : 'data/products.json' );

		$dataset_id = isset( $manifest['sample_dataset'] ) ? $manifest['sample_dataset'] : '';
		if ( ( ! $categories || ! $products ) && $dataset_id ) {
			$dataset    = TemplatePackage::dataset( $dataset_id );
			$categories = $categories ? $categories : $dataset;
			$products   = $products ? $products : $dataset;
		}

		return array(
			'dataset'    => $dataset_id ? $dataset_id : $slug,
			'categories' => isset( $categories['categories'] ) && is_array( $categories['categories'] ) ? $categories['categories'] : array(),
			'products'   => isset( $products['products'] ) && is_array( $products['products'] ) ? $products['products'] : array(),
		);
	}


	/**
	 * Sideload a remote demo/sample image into the store media
	 * library. Returns attachment ID or 0 (never fatal: a failed
	 * download just leaves the block-level demo fallback).
	 *
	 * @param string $url Remote image URL.
	 * @param string $title Attachment title.
	 * @return int
	 */
	private function sideload_demo_image( $url, $title ) {
		$url = esc_url_raw( (string) $url );
		if ( '' === $url || 0 !== strpos( $url, 'http' ) ) {
			return 0;
		}
		if ( ! function_exists( 'media_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		// Unsplash demo URLs have NO file extension
		// (images.unsplash.com/photo-123?w=800), so
		// media_sideload_image() rejected every one as an invalid
		// file type — sample products/categories/blog posts got no
		// images. Download the bytes and sideload with a .jpg name.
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
		$file_array    = array(
			'name'     => ( '' !== $name ? $name : 'demo-image' ) . '.jpg',
			'tmp_name' => $tmp,
		);
		$attachment_id = media_handle_sideload( $file_array, 0, sanitize_text_field( (string) $title ) );
		if ( is_wp_error( $attachment_id ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Temp cleanup.
			return 0;
		}
		return (int) $attachment_id;
	}

	/**
	 * Create 3 sample blog posts with demo featured images so the
	 * homepage blog section shows real cards (idempotent by slug).
	 */
	private function create_sample_blog_posts() {
		$posts = array(
			array( 'new-season-styles-you-will-love', __( 'New Season Styles You Will Love', 'ecommerce-saas-manager' ), __( 'Fresh arrivals, easy outfits and the pieces our customers reach for every day. Browse the new collection and find your next favorite.', 'ecommerce-saas-manager' ), 'https://images.unsplash.com/photo-1445205170230-053b83016050?w=800&q=80&auto=format&fit=crop' ),
			array( 'how-to-choose-the-perfect-gift', __( 'How to Choose the Perfect Gift', 'ecommerce-saas-manager' ), __( 'Simple gift ideas for every budget and occasion, with fast shipping and easy returns on every order.', 'ecommerce-saas-manager' ), 'https://images.unsplash.com/photo-1490481651871-ab68de25d43d?w=800&q=80&auto=format&fit=crop' ),
			array( 'behind-the-store-quality-first', __( 'Behind the Store: Quality First', 'ecommerce-saas-manager' ), __( 'How we pick every product, check every detail and pack every order with care before it ships to you.', 'ecommerce-saas-manager' ), 'https://images.unsplash.com/photo-1523381210434-271e8be1f52b?w=800&q=80&auto=format&fit=crop' ),
		);
		foreach ( $posts as $item ) {
			if ( get_page_by_path( $item[0], OBJECT, 'post' ) ) {
				continue;
			}
			$post_id = wp_insert_post(
				array(
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_name'    => $item[0],
					'post_title'   => $item[1],
					'post_excerpt' => $item[2],
					'post_content' => '<!-- wp:paragraph --><p>' . esc_html( $item[2] ) . '</p><!-- /wp:paragraph -->',
				)
			);
			if ( $post_id && ! is_wp_error( $post_id ) ) {
				update_post_meta( (int) $post_id, '_saas_sample_post', 'yes' );
				$image_id = $this->sideload_demo_image( $item[3], $item[1] );
				if ( $image_id ) {
					set_post_thumbnail( (int) $post_id, $image_id );
				} else {
					// Remote fallback: blocks plugin renders this URL
					// as the card thumbnail when no featured image.
					update_post_meta( (int) $post_id, '_saas_demo_image_url', esc_url_raw( $item[3] ) );
				}
			}
		}
	}

	/**
	 * Step: create product categories from the template dataset.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_create_categories( &$ctx ) {
		$dataset    = $this->sample_dataset( $ctx );
		$ctx['category_ids'] = array();
		$created    = 0;

		// Owner-named categories from sign-up are created for them.
		$owner_categories = $this->list_answer( $ctx, 'product_categories' );
		$products_mode    = sanitize_key( (string) $this->answer( $ctx, 'products_mode', 'sample' ) );
		foreach ( $owner_categories as $owner_name ) {
			$name = sanitize_text_field( (string) $owner_name );
			if ( '' === $name ) {
				continue;
			}
			$slug = sanitize_title( $name );
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( ! $term ) {
				$result = wp_insert_term( $name, 'product_cat', array( 'slug' => $slug ) );
				if ( is_wp_error( $result ) ) {
					continue;
				}
				$term_id = (int) $result['term_id'];
				$created++;
			} else {
				$term_id = (int) $term->term_id;
			}
			$ctx['category_ids'][ $slug ] = $term_id;
			if ( ! isset( $ctx['owner_category_id'] ) ) {
				$ctx['owner_category_id'] = $term_id;
			}
		}

		// Template dataset categories: with sample products, or as a
		// starting structure when the owner named none.
		if ( 'sample' !== $products_mode && $owner_categories ) {
			return array( 'categories' => count( $ctx['category_ids'] ), 'created' => $created );
		}

		foreach ( $dataset['categories'] as $category ) {
			if ( empty( $category['name'] ) ) {
				continue;
			}
			$name = sanitize_text_field( (string) $category['name'] );
			$slug = isset( $category['slug'] ) ? sanitize_title( (string) $category['slug'] ) : sanitize_title( $name );
			$term = get_term_by( 'slug', $slug, 'product_cat' );
			if ( ! $term ) {
				$result = wp_insert_term(
					$name,
					'product_cat',
					array(
						'slug'        => $slug,
						'description' => isset( $category['description'] ) ? sanitize_textarea_field( (string) $category['description'] ) : '',
					)
				);
				if ( is_wp_error( $result ) ) {
					continue;
				}
				$term_id = (int) $result['term_id'];
				$created++;
				update_term_meta( $term_id, '_saas_sample_category', 'yes' );
				update_term_meta( $term_id, '_saas_sample_dataset', $dataset['dataset'] );
			} else {
				$term_id = (int) $term->term_id;
			}
			$ctx['category_ids'][ $slug ] = $term_id;
			if ( ! empty( $category['image'] ) && ! get_term_meta( $term_id, 'thumbnail_id', true ) ) {
				$image_id = $this->sideload_demo_image( $category['image'], $name );
				if ( $image_id ) {
					update_term_meta( $term_id, 'thumbnail_id', $image_id );
				}
			}
		}

		return array( 'categories' => count( $ctx['category_ids'] ), 'created' => $created );
	}

	/**
	 * Create all owner-entered product rows from sign-up answers
	 * (v1.20.211): image, name, SKU, category, description, price.
	 * Legacy first-product answers are treated as one row.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function create_first_product( &$ctx ) {
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			return array( 'skipped' => 'WooCommerce product API unavailable' );
		}
		$items = isset( $ctx['answers']['own_products'] ) && is_array( $ctx['answers']['own_products'] )
			? $ctx['answers']['own_products'] : array();
		if ( ! $items ) {
			$name = sanitize_text_field( (string) $this->answer( $ctx, 'first_product_name', '' ) );
			if ( '' !== $name ) {
				$items[] = array(
					'name' => $name, 'sku' => '', 'category' => '', 'description' => '',
					'price' => $this->answer( $ctx, 'first_product_price', '' ),
					'image_data' => '', 'image_name' => '',
				);
			}
		}
		if ( ! $items ) {
			return array( 'skipped' => 'no own products given' );
		}

		$limit    = $this->plan_limit_value( $ctx['store'], 'products' );
		$imported = 0;
		$skipped  = 0;
		$ids      = array();
		foreach ( array_slice( $items, 0, 50 ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) ) {
				$skipped++;
				continue;
			}
			if ( null !== $limit && $imported >= $limit ) {
				$skipped++;
				continue;
			}
			$name = sanitize_text_field( (string) $item['name'] );
			$sku  = isset( $item['sku'] ) ? sanitize_text_field( (string) $item['sku'] ) : '';
			if ( $sku && function_exists( 'wc_get_product_id_by_sku' ) && wc_get_product_id_by_sku( $sku ) ) {
				$ids[] = (int) wc_get_product_id_by_sku( $sku );
				$skipped++;
				continue;
			}
			if ( ! $sku ) {
				$existing = get_posts(
					array(
						'post_type'      => 'product',
						'post_status'    => array( 'publish', 'draft' ),
						'title'          => $name,
						'posts_per_page' => 1,
						'fields'         => 'ids',
					)
				);
				if ( $existing ) {
					$ids[] = (int) $existing[0];
					$skipped++;
					continue;
				}
			}

			$product = new \WC_Product_Simple();
			$product->set_name( $name );
			if ( $sku ) {
				try {
					$product->set_sku( $sku );
				} catch ( \Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Duplicate/invalid SKU: create without it.
				}
			}
			$product->set_status( 'publish' );
			$product->set_catalog_visibility( 'visible' );
			if ( isset( $item['price'] ) && is_numeric( $item['price'] ) ) {
				$product->set_regular_price( (string) max( 0, (float) $item['price'] ) );
			}
			if ( ! empty( $item['description'] ) ) {
				$product->set_description( sanitize_textarea_field( (string) $item['description'] ) );
			}
			$category_name = isset( $item['category'] ) ? sanitize_text_field( (string) $item['category'] ) : '';
			$category_id   = 0;
			if ( '' !== $category_name ) {
				$slug = sanitize_title( $category_name );
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( ! $term ) {
					$result      = wp_insert_term( $category_name, 'product_cat', array( 'slug' => $slug ) );
					$category_id = is_wp_error( $result ) ? 0 : (int) $result['term_id'];
				} else {
					$category_id = (int) $term->term_id;
				}
				if ( $category_id ) {
					$ctx['category_ids'][ $slug ] = $category_id;
				}
			} elseif ( ! empty( $ctx['owner_category_id'] ) ) {
				$category_id = (int) $ctx['owner_category_id'];
			}
			if ( $category_id ) {
				$product->set_category_ids( array( $category_id ) );
			}
			$product_id = $product->save();
			if ( ! $product_id ) {
				$skipped++;
				continue;
			}
			$image_id = $this->import_own_product_image( $item, (int) $product_id, $name );
			if ( $image_id ) {
				$product->set_image_id( $image_id );
				$product->save();
			}
			$ids[] = (int) $product_id;
			$imported++;
		}
		return array(
			'imported'         => $imported,
			'skipped_count'    => $skipped,
			'first_product_id' => $ids ? (int) $ids[0] : 0,
			'product_ids'      => $ids,
		);
	}

	/**
	 * Import one onboarding product image (data URL) into the
	 * store media library. Returns attachment ID or 0.
	 *
	 * @param array  $item       Product row.
	 * @param int    $product_id Product post ID.
	 * @param string $name       Product name.
	 * @return int
	 */
	private function import_own_product_image( $item, $product_id, $name ) {
		$data = isset( $item['image_data'] ) ? trim( (string) $item['image_data'] ) : '';
		if ( '' === $data || ! preg_match( '#^data:image/(png|jpeg|webp|gif);base64,(.+)$#s', $data, $match ) ) {
			return 0;
		}
		$bytes = base64_decode( $match[2], true );
		$info  = false !== $bytes ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid uploads skipped.
		if ( false === $bytes || strlen( $bytes ) > 2 * 1024 * 1024 || ! $info || 'image/' . $match[1] !== $info['mime'] ) {
			return 0;
		}
		$ext       = 'jpeg' === $match[1] ? 'jpg' : $match[1];
		$file_name = sanitize_file_name( isset( $item['image_name'] ) ? (string) $item['image_name'] : '' );
		if ( '' === $file_name || false === strpos( $file_name, '.' ) ) {
			$file_name = sanitize_title( $name ) . '.' . $ext;
		}
		$upload = wp_upload_bits( $file_name, null, $bytes );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $info['mime'],
				'post_title'     => sanitize_text_field( $name ),
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$product_id
		);
		if ( ! $attachment_id || is_wp_error( $attachment_id ) ) {
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		return (int) $attachment_id;
	}

	/**
	 * Import the owner's uploaded products from sign-up (CSV mapped
	 * to name/category/price minimum). Categories auto-created.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function import_owner_products( &$ctx ) {
		$items = isset( $ctx['answers']['import_products'] ) && is_array( $ctx['answers']['import_products'] )
			? $ctx['answers']['import_products'] : array();
		if ( ! $items || ! class_exists( 'WC_Product_Simple' ) ) {
			return array( 'skipped' => 'owner will import products later' );
		}
		$limit    = $this->plan_limit_value( $ctx['store'], 'products' );
		$imported = 0;
		$skipped  = 0;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['name'] ) ) {
				$skipped++;
				continue;
			}
			if ( null !== $limit && $imported >= $limit ) {
				$skipped++;
				continue;
			}
			$name = sanitize_text_field( (string) $item['name'] );
			$sku  = isset( $item['sku'] ) ? sanitize_text_field( (string) $item['sku'] ) : '';
			if ( $sku && function_exists( 'wc_get_product_id_by_sku' ) && wc_get_product_id_by_sku( $sku ) ) {
				$skipped++;
				continue;
			}
			$product = new \WC_Product_Simple();
			$product->set_name( $name );
			if ( $sku ) {
				$product->set_sku( $sku );
			}
			$product->set_status( 'publish' );
			$product->set_catalog_visibility( 'visible' );
			if ( isset( $item['price'] ) && is_numeric( $item['price'] ) ) {
				$product->set_regular_price( (string) max( 0, (float) $item['price'] ) );
			}
			if ( ! empty( $item['description'] ) ) {
				$product->set_description( sanitize_textarea_field( (string) $item['description'] ) );
			}
			if ( isset( $item['stock'] ) && is_numeric( $item['stock'] ) ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( max( 0, (int) $item['stock'] ) );
			}
			$category_name = isset( $item['category'] ) ? sanitize_text_field( (string) $item['category'] ) : '';
			if ( '' !== $category_name ) {
				$slug = sanitize_title( $category_name );
				$term = get_term_by( 'slug', $slug, 'product_cat' );
				if ( ! $term ) {
					$result  = wp_insert_term( $category_name, 'product_cat', array( 'slug' => $slug ) );
					$term_id = is_wp_error( $result ) ? 0 : (int) $result['term_id'];
				} else {
					$term_id = (int) $term->term_id;
				}
				if ( $term_id ) {
					$product->set_category_ids( array( $term_id ) );
				}
			}
			if ( $product->save() ) {
				$imported++;
			} else {
				$skipped++;
			}
		}
		return array( 'imported' => $imported, 'skipped_count' => $skipped );
	}

	/**
	 * Step: import sample products via WooCommerce CRUD (section 39).
	 *
	 * Products are PUBLISHED + visible (demo store must look alive
	 * logged-out: grids, shop archive, categories) and marked with
	 * sample meta so remove-samples still works,
	 * matched by SKU on re-runs, and capped by the plan product limit.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_import_sample_products( &$ctx ) {
		$products_mode = sanitize_key( (string) $this->answer( $ctx, 'products_mode', 'sample' ) );
		update_option( 'ecommerce_saas_manager_products_mode', $products_mode );
		if ( 'create' === $products_mode ) {
			return $this->create_first_product( $ctx );
		}
		if ( 'import' === $products_mode ) {
			return $this->import_owner_products( $ctx );
		}
		if ( ! $this->bool_answer( $ctx, 'generate_sample_content', true ) ) {
			return array( 'skipped' => 'sample content disabled' );
		}
		if ( ! function_exists( 'wc_get_product_id_by_sku' ) ) {
			return array( 'skipped' => 'WooCommerce product API unavailable' );
		}

		$dataset = $this->sample_dataset( $ctx );
		$limit   = $this->plan_limit_value( $ctx['store'], 'products' );

		$existing_count = 0;
		$counts         = wp_count_posts( 'product' );
		if ( $counts ) {
			foreach ( array( 'publish', 'draft', 'private', 'pending' ) as $status ) {
				$existing_count += isset( $counts->$status ) ? (int) $counts->$status : 0;
			}
		}

		$imported = 0;
		$skipped  = 0;
		foreach ( $dataset['products'] as $item ) {
			if ( empty( $item['name'] ) || empty( $item['sku'] ) ) {
				$skipped++;
				continue;
			}
			$sku = sanitize_text_field( (string) $item['sku'] );
			$existing_id = wc_get_product_id_by_sku( $sku );
			if ( $existing_id ) {
				// Repair sample variable products provisioned before
				// variations existed (attributes/stock/images).
				if ( SampleVariations::is_variable_item( $item ) && 'yes' === get_post_meta( $existing_id, '_saas_sample_product', true ) ) {
					SampleVariations::ensure_variable_product( (int) $existing_id, $item );
				}
				$skipped++;
				continue;
			}
			if ( null !== $limit && ( $existing_count + $imported ) >= $limit ) {
				$skipped++;
				continue;
			}

			$type    = isset( $item['type'] ) ? sanitize_key( (string) $item['type'] ) : 'simple';
			$product = 'variable' === $type && class_exists( 'WC_Product_Variable' )
				? new \WC_Product_Variable()
				: new \WC_Product_Simple();

			$product->set_name( sanitize_text_field( (string) $item['name'] ) );
			$product->set_sku( $sku );
			// Published demo products: homepage grids, shop archive
			// and category counts must be alive for logged-out
			// visitors. Still _saas_sample_product marked below, so
			// the owner can remove all samples in one action.
			$product->set_status( 'publish' );
			$product->set_catalog_visibility( 'visible' );
			if ( isset( $item['regular_price'] ) && is_numeric( $item['regular_price'] ) ) {
				$product->set_regular_price( (string) max( 0, (float) $item['regular_price'] ) );
			}
			if ( isset( $item['sale_price'] ) && is_numeric( $item['sale_price'] ) ) {
				$product->set_sale_price( (string) max( 0, (float) $item['sale_price'] ) );
			} elseif ( isset( $item['regular_price'] ) && is_numeric( $item['regular_price'] ) && (float) $item['regular_price'] > 0 && 0 === ( $imported % 3 ) ) {
				// Every 3rd sample on sale so -x% badges show in demo.
				$product->set_sale_price( (string) round( (float) $item['regular_price'] * 0.8, 2 ) );
			}
			if ( ! empty( $item['description'] ) ) {
				$product->set_description( sanitize_textarea_field( (string) $item['description'] ) );
			}
			if ( ! empty( $item['short_description'] ) ) {
				$product->set_short_description( sanitize_textarea_field( (string) $item['short_description'] ) );
			}
			$product->set_featured( ! empty( $item['featured'] ) );
			$product->set_manage_stock( ! empty( $item['manage_stock'] ) );
			if ( isset( $item['stock_quantity'] ) && is_numeric( $item['stock_quantity'] ) ) {
				$product->set_stock_quantity( max( 0, (int) $item['stock_quantity'] ) );
			}
			$product->set_stock_status( isset( $item['stock_status'] ) && 'outofstock' === $item['stock_status'] ? 'outofstock' : 'instock' );
			if ( ! empty( $item['virtual'] ) ) {
				$product->set_virtual( true );
			}
			if ( ! empty( $item['downloadable'] ) ) {
				$product->set_downloadable( true );
			}

			$category_slug = isset( $item['category'] ) ? sanitize_title( (string) $item['category'] ) : '';
			if ( $category_slug ) {
				// Resolve by slug too: on a resumed job the categories
				// step may have completed in an earlier run.
				$category_id = isset( $ctx['category_ids'][ $category_slug ] )
					? (int) $ctx['category_ids'][ $category_slug ]
					: 0;
				if ( ! $category_id ) {
					$term        = get_term_by( 'slug', $category_slug, 'product_cat' );
					$category_id = $term ? (int) $term->term_id : 0;
				}
				if ( $category_id ) {
					$product->set_category_ids( array( $category_id ) );
				}
			}

			if ( 'variable' === $type && SampleVariations::is_variable_item( $item ) ) {
				SampleVariations::apply_attributes( $product, $item );
			}
			$product_id = $product->save();
			if ( ! $product_id ) {
				$skipped++;
				continue;
			}
			$image_id = 0;
			if ( ! empty( $item['image'] ) ) {
				$image_id = $this->sideload_demo_image( $item['image'], $item['name'] );
				if ( $image_id ) {
					set_post_thumbnail( $product_id, $image_id );
				} else {
					update_post_meta( $product_id, '_saas_demo_image_url', esc_url_raw( (string) $item['image'] ) );
				}
			}
			if ( 'variable' === $type && SampleVariations::is_variable_item( $item ) ) {
				SampleVariations::ensure_variations( (int) $product_id, $item, (int) $image_id );
				update_post_meta( $product_id, '_saas_variable_sample', 'yes' );
			}
			update_post_meta( $product_id, '_saas_sample_product', 'yes' );
			update_post_meta( $product_id, '_saas_sample_dataset', $dataset['dataset'] );
			update_post_meta( $product_id, '_saas_generation_job', (int) $ctx['job']->id );
			$imported++;
		}

		$this->create_sample_blog_posts();
		return array(
			'imported'      => $imported,
			'skipped_count' => $skipped,
			'plan_limit'   => $limit,
			'dataset'      => $dataset['dataset'],
		);
	}

	/**
	 * The 20 default store pages (spec section 40).
	 *
	 * @return array[] Each: title, slug, status, legal flag.
	 */
	private function default_pages() {
		return array(
			array( 'Home', 'home', 'publish', false ),
			array( 'Shop', 'shop', 'publish', false ),
			array( 'Product Categories', 'product-categories', 'publish', false ),
			array( 'Shopping Cart', 'cart', 'publish', false ),
			array( 'Checkout', 'checkout', 'publish', false ),
			array( 'Customer Login', 'customer-login', 'publish', false ),
			array( 'Customer Registration', 'customer-registration', 'publish', false ),
			array( 'Forgot Password', 'forgot-password', 'publish', false ),
			array( 'Reset Password', 'reset-password', 'publish', false ),
			array( 'My Account', 'my-account', 'publish', false ),
			array( 'My Orders', 'my-orders', 'publish', false ),
			array( 'Wishlist', 'wishlist', 'publish', false ),
			array( 'Contact Us', 'contact', 'publish', false ),
			array( 'About Us', 'about', 'publish', false ),
			array( 'FAQ', 'faq', 'publish', false ),
			array( 'Privacy Policy', 'privacy-policy', 'publish', true ),
			array( 'Terms and Conditions', 'terms-and-conditions', 'publish', true ),
			array( 'Shipping Policy', 'shipping-policy', 'publish', true ),
			array( 'Return Policy', 'return-policy', 'publish', true ),
			array( 'Refund Policy', 'refund-policy', 'publish', true ),
		);
	}

	/**
	 * Default block content for a generated page slug.
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $slug Page slug.
	 * @param string $title Page title.
	 * @return string Serialized block markup.
	 */
	private function default_page_content( $ctx, $slug, $title ) {
		$business = $this->business_values( $ctx );
		$manifest = isset( $ctx['manifest'] ) && is_array( $ctx['manifest'] ) ? $ctx['manifest'] : array();
		$patterns = array(
			'shop'               => isset( $manifest['shop'] ) ? $manifest['shop'] : 'patterns/shop.html',
			'product-categories' => isset( $manifest['category'] ) ? $manifest['category'] : 'patterns/category.html',
			'contact'            => isset( $manifest['contact'] ) ? $manifest['contact'] : 'patterns/contact.html',
			'about'              => isset( $manifest['about'] ) ? $manifest['about'] : 'patterns/about.html',
		);
		if ( isset( $patterns[ $slug ] ) ) {
			$content = TemplatePackage::package_text( $ctx['store']->template_slug, $patterns[ $slug ] );
			if ( null !== $content && '' !== trim( $content ) ) {
				$content = TemplatePackage::substitute( $content, $business );
				// The page template already prints the page title as the
				// one heading; strip a leading content heading that
				// repeats it (older packages) so titles never stack.
				$content = preg_replace(
					'/^\s*<!-- wp:heading[^>]*-->\s*<h[12][^>]*>\s*' . preg_quote( $title, '/' ) . '\s*<\/h[12]>\s*<!-- \/wp:heading -->\s*/i',
					'',
					$content,
					1
				);
				// Categories page: the title is the heading; a second
				// "Browse Categories" grid heading only duplicates it.
				if ( 'contact' === $slug && false === strpos( $content, 'saas/contact-form' ) ) {
					// Real contact form on the right (info/hours left via
					// storefront contact grid); some packages shipped
					// only a newsletter block on the contact page.
					$form = "<!-- wp:saas/contact-form {\"heading\":\"Send Us a Message\"} /-->\n\n";
					$pos  = strpos( $content, '<!-- wp:saas/newsletter' );
					$content = false !== $pos
						? substr( $content, 0, $pos ) . $form . substr( $content, $pos )
						: $content . "\n" . $form;
				}
				if ( 'product-categories' === $slug ) {
					$content = str_replace( '"heading":"Browse Categories"', '"heading":""', $content );
				}
				return $content;
			}
		}

		if ( PolicyPages::is_policy_slug( $slug ) ) {
			return PolicyPages::content( $slug, $business );
		}

		switch ( $slug ) {
			case 'cart':
				return "<!-- wp:woocommerce/cart /-->\n";
			case 'checkout':
				return "<!-- wp:woocommerce/checkout /-->\n";
			case 'my-account':
			case 'customer-login':
			case 'customer-registration':
			case 'forgot-password':
			case 'reset-password':
			case 'my-orders':
				return "<!-- wp:shortcode -->\n[woocommerce_my_account]\n<!-- /wp:shortcode -->\n";
			case 'wishlist':
				return "<!-- wp:paragraph -->\n<p>" . esc_html__( 'Products you save to your wishlist will appear here.', 'ecommerce-saas-manager' ) . "</p>\n<!-- /wp:paragraph -->\n";
			case 'faq':
				// Ready-to-go FAQ per website type (template slug).
				$tpl = isset( $ctx['store']->template_slug ) ? (string) $ctx['store']->template_slug : '';
				if ( false !== strpos( $tpl, 'restaurant' ) || false !== strpos( $tpl, 'pizza' ) || false !== strpos( $tpl, 'indian' ) ) {
					$items = array(
						array( 'question' => __( 'Do you offer pickup and delivery?', 'ecommerce-saas-manager' ), 'answer' => __( 'Pickup is available during business hours. Local delivery is offered on qualifying orders — see checkout for your area.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'Can you handle dietary requirements?', 'ecommerce-saas-manager' ), 'answer' => __( 'Tell us about allergies or dietary needs in your order notes and we will do our best to accommodate.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'Do you cater private events?', 'ecommerce-saas-manager' ), 'answer' => __( 'Yes, we cater celebrations of all sizes. Use our Contact Us page for a quote.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What payment methods do you accept?', 'ecommerce-saas-manager' ), 'answer' => __( 'We accept the payment methods shown at checkout, including cash on delivery where available.', 'ecommerce-saas-manager' ) ),
					);
				} elseif ( false !== strpos( $tpl, 'grocery' ) ) {
					$items = array(
						array( 'question' => __( 'How fast is delivery?', 'ecommerce-saas-manager' ), 'answer' => __( 'Local delivery windows are shown at checkout. Order early for same-day slots where available.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'Is there a minimum order?', 'ecommerce-saas-manager' ), 'answer' => __( 'Minimums and free-delivery thresholds are shown in your cart and at checkout.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What if an item is out of stock?', 'ecommerce-saas-manager' ), 'answer' => __( 'We will contact you about a substitution, or refund the item — your choice.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'How fresh are your products?', 'ecommerce-saas-manager' ), 'answer' => __( 'Produce and perishables are checked daily and packed carefully so they arrive fresh.', 'ecommerce-saas-manager' ) ),
					);
				} elseif ( false !== strpos( $tpl, 'digital' ) ) {
					$items = array(
						array( 'question' => __( 'How do I receive my download?', 'ecommerce-saas-manager' ), 'answer' => __( 'Download links appear right after checkout and are also emailed to you.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'Do I get future updates?', 'ecommerce-saas-manager' ), 'answer' => __( 'Yes — updates to products you own are free and available from your account.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What license do I get?', 'ecommerce-saas-manager' ), 'answer' => __( 'Each product page states its license. Contact us if you need an extended license.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What is your refund policy?', 'ecommerce-saas-manager' ), 'answer' => __( 'Please see our Refund Policy page for full details.', 'ecommerce-saas-manager' ) ),
					);
				} elseif ( false !== strpos( $tpl, 'sports' ) ) {
					$items = array(
						array( 'question' => __( 'Do you offer team orders?', 'ecommerce-saas-manager' ), 'answer' => __( 'Yes — team uniforms and custom gear with names, numbers and logos. Contact us for team pricing.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'How long does delivery take?', 'ecommerce-saas-manager' ), 'answer' => __( 'In-stock gear ships within 1–3 business days. Custom team orders take a little longer; we confirm timing before production.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'Can I return or exchange sizes?', 'ecommerce-saas-manager' ), 'answer' => __( 'Eligible non-custom items can be returned within 30 days under our Return Policy.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'How do I choose sizes?', 'ecommerce-saas-manager' ), 'answer' => __( 'Check the size options on each product page, or contact us and we will help with team sizing.', 'ecommerce-saas-manager' ) ),
					);
				} elseif ( false !== strpos( $tpl, 'fashion' ) ) {
					$items = array(
						array( 'question' => __( 'How do I find my size?', 'ecommerce-saas-manager' ), 'answer' => __( 'Each product page lists sizes and measurements. Between sizes? Contact us and we will help you choose.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'Can I exchange a size?', 'ecommerce-saas-manager' ), 'answer' => __( 'Yes — eligible items can be returned or exchanged within 30 days under our Return Policy.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'How long does delivery take?', 'ecommerce-saas-manager' ), 'answer' => __( 'Orders are processed within 1–3 business days; delivery options are shown at checkout.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What payment methods do you accept?', 'ecommerce-saas-manager' ), 'answer' => __( 'We accept the payment methods shown at checkout, including cash on delivery where available.', 'ecommerce-saas-manager' ) ),
					);
				} else {
					$items = array(
						array( 'question' => __( 'How long does delivery take?', 'ecommerce-saas-manager' ), 'answer' => __( 'Orders are processed within 1–3 business days. Delivery time and shipping cost are shown at checkout before you pay.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What is your return policy?', 'ecommerce-saas-manager' ), 'answer' => __( 'Eligible items can be returned within 30 days. See our Return Policy page for full details.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'What payment methods do you accept?', 'ecommerce-saas-manager' ), 'answer' => __( 'We accept the payment methods shown at checkout, including cash on delivery where available.', 'ecommerce-saas-manager' ) ),
						array( 'question' => __( 'How can I contact you?', 'ecommerce-saas-manager' ), 'answer' => __( 'Use our Contact Us page or the contact details in the footer and we will reply as soon as we can.', 'ecommerce-saas-manager' ) ),
					);
				}
				return '<!-- wp:saas/faq ' . wp_json_encode( array( 'heading' => __( 'Frequently Asked Questions', 'ecommerce-saas-manager' ), 'items' => $items ) ) . " /-->\n";
			default:
				// Legal drafts and any other page: owner-review starter.
				// Page title is the heading; no repeated content heading.
				return "<!-- wp:paragraph -->\n<p>"
					. esc_html(
						sprintf(
							/* translators: %s: business name. */
							__( 'This page was generated for %s and must be reviewed by the business owner before publishing.', 'ecommerce-saas-manager' ),
							$business['business_name']
						)
					)
					. "</p>\n<!-- /wp:paragraph -->\n";
		}
	}

	/**
	 * Find or create one generated page by slug. Existing pages are
	 * never overwritten (owner edits survive re-runs).
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $title Page title.
	 * @param string $slug Page slug.
	 * @param string $status Publish status for new pages.
	 * @param string $content Block content for new pages.
	 * @return int Page ID (0 on failure).
	 */
	private function ensure_page( $ctx, $title, $slug, $status, $content ) {
		$existing = get_page_by_path( $slug, OBJECT, 'page' );
		if ( $existing ) {
			return (int) $existing->ID;
		}
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => $status,
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => wp_slash( $content ),
				'post_author'  => (int) $ctx['store']->owner_id,
			),
			true
		);
		if ( is_wp_error( $page_id ) || ! $page_id ) {
			return 0;
		}
		update_post_meta( (int) $page_id, '_saas_generated_page', 'yes' );
		update_post_meta( (int) $page_id, '_saas_generation_job', (int) $ctx['job']->id );
		return (int) $page_id;
	}

	/**
	 * Step: generate the homepage from the template pattern (§36-37).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When the homepage cannot be created.
	 */
	private function step_generate_homepage( &$ctx ) {
		$manifest = isset( $ctx['manifest'] ) && is_array( $ctx['manifest'] ) ? $ctx['manifest'] : array();
		$relative = isset( $manifest['homepage'] ) ? $manifest['homepage'] : 'patterns/homepage.html';
		$content  = TemplatePackage::package_text( $ctx['store']->template_slug, $relative );
		if ( null === $content || '' === trim( $content ) ) {
			$content = "<!-- wp:saas/hero-banner {\"heading\":\"Welcome to Our Store\",\"buttonText\":\"Shop Now\",\"buttonUrl\":\"/shop/\"} /-->\n\n"
				. "<!-- wp:saas/category-grid {\"heading\":\"Shop by Category\",\"desktopColumns\":4,\"mobileColumns\":2} /-->\n\n"
				. "<!-- wp:saas/product-grid {\"heading\":\"Featured Products\",\"source\":\"featured\",\"productCount\":8,\"desktopColumns\":4,\"mobileColumns\":2} /-->\n\n"
				. "<!-- wp:saas/newsletter {\"heading\":\"Stay Updated\"} /-->\n";
		}
		$content = TemplatePackage::substitute( $content, $this->business_values( $ctx ) );

		$page_id = $this->ensure_page( $ctx, __( 'Home', 'ecommerce-saas-manager' ), 'home', 'publish', $content );
		if ( ! $page_id ) {
			throw new \RuntimeException( __( 'The homepage could not be created.', 'ecommerce-saas-manager' ) );
		}
		$ctx['page_ids']['home'] = $page_id;

		return array( 'homepage_id' => $page_id );
	}

	/**
	 * Step: generate the 20 default pages (legal pages as drafts).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_generate_pages( &$ctx ) {
		$created = 0;
		foreach ( $this->default_pages() as $page ) {
			list( $title, $slug, $status ) = $page;
			if ( 'home' === $slug && ! empty( $ctx['page_ids']['home'] ) ) {
				continue;
			}
			$before  = get_page_by_path( $slug, OBJECT, 'page' );
			$content = $this->default_page_content( $ctx, $slug, $title );
			$page_id = $this->ensure_page( $ctx, $title, $slug, $status, $content );
			if ( $page_id ) {
				$ctx['page_ids'][ $slug ] = $page_id;
				if ( ! $before ) {
					$created++;
				}
			}
		}
		if ( ! empty( $ctx['page_ids']['privacy-policy'] ) ) {
			update_option( 'wp_page_for_privacy_policy', (int) $ctx['page_ids']['privacy-policy'] );
		}
		if ( ! empty( $ctx['page_ids']['terms-and-conditions'] ) ) {
			update_option( 'woocommerce_terms_page_id', (int) $ctx['page_ids']['terms-and-conditions'] );
		}
		update_option( 'ecommerce_saas_manager_policy_pages_v1', 1 );
		return array( 'pages' => count( $ctx['page_ids'] ), 'created' => $created );
	}

	/**
	 * Navigation link block markup for one menu item.
	 *
	 * @param string $title Link title.
	 * @param string $url Link URL.
	 * @return string
	 */
	private function navigation_link_block( $title, $url, $class_name = '' ) {
		$data = array(
			'label' => $title,
			'url'   => $url,
			'kind'  => 'custom',
			'type'  => 'custom',
		);
		// Sale links are styled red by the storefront/enforcement CSS.
		if ( '' === $class_name && 'sale' === strtolower( trim( (string) $title ) ) ) {
			$class_name = 'saas-menu-sale';
		}
		if ( '' !== $class_name ) {
			$data['className'] = sanitize_html_class( $class_name );
		}
		return '<!-- wp:navigation-link ' . wp_json_encode( $data ) . ' /-->';
	}

	/**
	 * Find or create a wp_navigation entity by slug.
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $slug Navigation slug.
	 * @param string $title Navigation title.
	 * @param array  $items Items: each {title, url}.
	 * @return int Navigation post ID (0 on failure).
	 */
	private function ensure_navigation( $ctx, $slug, $title, $items ) {
		$existing = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'name'           => $slug,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			return (int) $existing[0];
		}

		$blocks = array();
		foreach ( $items as $item ) {
			if ( empty( $item['title'] ) ) {
				continue;
			}
			$blocks[] = $this->navigation_link_block(
				sanitize_text_field( (string) $item['title'] ),
				isset( $item['url'] ) ? esc_url_raw( (string) $item['url'] ) : '/',
				isset( $item['className'] ) ? sanitize_text_field( (string) $item['className'] ) : ''
			);
		}

		$nav_id = wp_insert_post(
			array(
				'post_type'    => 'wp_navigation',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => wp_slash( implode( "\n", $blocks ) ),
				'post_author'  => (int) $ctx['store']->owner_id,
			),
			true
		);
		if ( is_wp_error( $nav_id ) || ! $nav_id ) {
			return 0;
		}
		update_post_meta( (int) $nav_id, '_saas_generated_navigation', 'yes' );
		return (int) $nav_id;
	}

	/**
	 * Step: generate primary/footer/mobile navigation (§41).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_generate_navigation( &$ctx ) {
		$manifest   = isset( $ctx['manifest'] ) && is_array( $ctx['manifest'] ) ? $ctx['manifest'] : array();
		$navigation = TemplatePackage::package_json(
			$ctx['store']->template_slug,
			isset( $manifest['navigation'] ) ? $manifest['navigation'] : 'data/navigation.json'
		);
		if ( ! is_array( $navigation ) ) {
			$navigation = array();
		}

		$defaults = array(
			'primary' => array(
				array( 'title' => 'Home', 'url' => '/' ),
				array( 'title' => 'Shop', 'url' => '/shop/' ),
				array( 'title' => 'Categories', 'url' => '/product-categories/' ),
				array( 'title' => 'About', 'url' => '/about/' ),
				array( 'title' => 'Contact', 'url' => '/contact/' ),
			),
			'footer'  => array(
				array( 'title' => 'About Us', 'url' => '/about/' ),
				array( 'title' => 'Contact Us', 'url' => '/contact/' ),
				array( 'title' => 'FAQ', 'url' => '/faq/' ),
				array( 'title' => 'Shipping Policy', 'url' => '/shipping-policy/' ),
				array( 'title' => 'Return Policy', 'url' => '/return-policy/' ),
				array( 'title' => 'Refund Policy', 'url' => '/refund-policy/' ),
				array( 'title' => 'Terms and Conditions', 'url' => '/terms-and-conditions/' ),
				array( 'title' => 'Privacy Policy', 'url' => '/privacy-policy/' ),
			),
		);

		$ctx['navigation_ids'] = array();
		foreach ( array( 'primary', 'footer', 'mobile' ) as $menu ) {
			$items = isset( $navigation[ $menu ] ) && is_array( $navigation[ $menu ] )
				? $navigation[ $menu ]
				: ( isset( $defaults[ $menu ] ) ? $defaults[ $menu ] : $defaults['primary'] );
			$nav_id = $this->ensure_navigation(
				$ctx,
				'saas-' . $menu . '-navigation',
				ucfirst( $menu ) . ' Navigation',
				$items
			);
			if ( $nav_id ) {
				$ctx['navigation_ids'][ $menu ] = $nav_id;
			}
		}

		return array( 'navigation' => $ctx['navigation_ids'] );
	}

	/**
	 * Find or create a header/footer template part for this theme.
	 *
	 * @param array  $ctx Provisioning context.
	 * @param string $slug Part slug (header/footer).
	 * @param string $title Part title.
	 * @param string $content Block markup.
	 * @return int Part post ID (0 on failure).
	 */
	private function ensure_template_part( $ctx, $slug, $title, $content ) {
		$existing = get_posts(
			array(
				'post_type'      => 'wp_template_part',
				'post_status'    => 'publish',
				'name'           => $slug,
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		if ( $existing ) {
			// Keep the part applicable after a theme switch (e.g. demo
			// refresh moving Storefront -> website-type child theme):
			// link it to the current stylesheet too.
			wp_set_object_terms( (int) $existing[0], get_stylesheet(), 'wp_theme', true );
			return (int) $existing[0];
		}

		$part_id = wp_insert_post(
			array(
				'post_type'    => 'wp_template_part',
				'post_status'  => 'publish',
				'post_title'   => $title,
				'post_name'    => $slug,
				'post_content' => wp_slash( $content ),
				'post_author'  => (int) $ctx['store']->owner_id,
			),
			true
		);
		if ( is_wp_error( $part_id ) || ! $part_id ) {
			return 0;
		}
		wp_set_object_terms( (int) $part_id, get_stylesheet(), 'wp_theme' );
		wp_set_object_terms( (int) $part_id, 'header' === $slug ? 'header' : 'footer', 'wp_template_part_area' );
		update_post_meta( (int) $part_id, '_saas_generated_template_part', 'yes' );
		return (int) $part_id;
	}

	/**
	 * Step: header/footer template parts from the package.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_generate_template_parts( &$ctx ) {
		$manifest = isset( $ctx['manifest'] ) && is_array( $ctx['manifest'] ) ? $ctx['manifest'] : array();
		$business = $this->business_values( $ctx );
		$parts    = array();
		// Assigned header design (manifest, else assignment map):
		// injected into the copied header part below, since the
		// package part carries no is-style-header-* class and the
		// DB part would otherwise render the default header.
		$header_style = DemoSitesAdminPage::header_style_for( $manifest, $ctx['store']->template_slug );

		foreach ( array( 'header', 'footer' ) as $slug ) {
			$relative = isset( $manifest[ $slug ] ) ? $manifest[ $slug ] : 'parts/' . $slug . '.html';
			$content  = TemplatePackage::package_text( $ctx['store']->template_slug, $relative );
			if ( null === $content || '' === trim( $content ) ) {
				$content = 'header' === $slug
					? "<!-- wp:group {\"align\":\"full\",\"layout\":{\"type\":\"flex\",\"justifyContent\":\"space-between\"}} -->\n<div class=\"wp-block-group alignfull\"><!-- wp:site-logo {\"width\":140} /-->\n\n<!-- wp:site-title /-->\n\n<!-- wp:navigation /--></div>\n<!-- /wp:group -->\n"
					: "<!-- wp:group {\"align\":\"full\",\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group alignfull\"><!-- wp:site-title /-->\n\n<!-- wp:saas/contact-info /-->\n\n<!-- wp:paragraph -->\n<p><a href=\"/shipping-policy/\">Shipping Policy</a> · <a href=\"/return-policy/\">Return Policy</a> · <a href=\"/refund-policy/\">Refund Policy</a> · <a href=\"/terms-and-conditions/\">Terms and Conditions</a> · <a href=\"/privacy-policy/\">Privacy Policy</a></p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>© Your Business Name. All rights reserved.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->\n";
			}
			$content = TemplatePackage::substitute( $content, $business );
			if ( 'header' === $slug && '' !== $header_style ) {
				$content = DemoSitesAdminPage::with_header_style_class( $content, $header_style );
			}

			// Point the header navigation block at the generated menu
			// (resolve by slug on resumed jobs too).
			if ( 'header' === $slug && empty( $ctx['navigation_ids']['primary'] ) ) {
				$existing_nav = get_posts(
					array(
						'post_type'      => 'wp_navigation',
						'post_status'    => 'publish',
						'name'           => 'saas-primary-navigation',
						'posts_per_page' => 1,
						'fields'         => 'ids',
					)
				);
				if ( $existing_nav ) {
					$ctx['navigation_ids']['primary'] = (int) $existing_nav[0];
				}
			}
			if ( 'header' === $slug && ! empty( $ctx['navigation_ids']['primary'] ) ) {
				// Replace the whole navigation block including any
				// inner fallback links (the old self-closing-only
				// regex never matched, so stores showed only the
				// fallback "Sale" link instead of the full menu).
				$content = preg_replace(
					'/<!-- wp:navigation(\s+\{.*?\})?\s*(?:\/-->|-->.*?<!-- \/wp:navigation -->)/s',
					'<!-- wp:navigation {"ref":' . (int) $ctx['navigation_ids']['primary'] . ',"overlayMenu":"mobile","layout":{"type":"flex","flexWrap":"nowrap","justifyContent":"center","verticalAlignment":"center"}} /-->',
					$content,
					1
				);
			}

			$part_id = $this->ensure_template_part( $ctx, $slug, ucfirst( $slug ), $content );
			if ( $part_id ) {
				$parts[ $slug ] = $part_id;
				if ( 'header' === $slug && '' !== $header_style ) {
					// Resumed/re-run provisioning: an existing DB
					// header part keeps its content, only its
					// header design class is aligned (idempotent).
					$existing_part = get_post( $part_id );
					if ( $existing_part ) {
						$aligned = DemoSitesAdminPage::with_header_style_class(
							(string) $existing_part->post_content,
							$header_style
						);
						if ( $aligned !== (string) $existing_part->post_content ) {
							wp_update_post(
								array(
									'ID'           => (int) $part_id,
									'post_content' => wp_slash( $aligned ),
								)
							);
						}
					}
				}
			}
		}

		return array( 'parts' => $parts );
	}

	/**
	 * Step: assign front page + WooCommerce page IDs (§40).
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_assign_woocommerce_pages( &$ctx ) {
		$pages = isset( $ctx['page_ids'] ) && is_array( $ctx['page_ids'] ) ? $ctx['page_ids'] : array();

		// Resolve any page the earlier steps did not record.
		foreach ( array( 'home', 'shop', 'cart', 'checkout', 'my-account' ) as $slug ) {
			if ( empty( $pages[ $slug ] ) ) {
				$page = get_page_by_path( $slug, OBJECT, 'page' );
				if ( $page ) {
					$pages[ $slug ] = (int) $page->ID;
				}
			}
		}

		if ( ! empty( $pages['home'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $pages['home'] );
		}
		$map = array(
			'shop'       => 'woocommerce_shop_page_id',
			'cart'       => 'woocommerce_cart_page_id',
			'checkout'   => 'woocommerce_checkout_page_id',
			'my-account' => 'woocommerce_myaccount_page_id',
		);
		foreach ( $map as $slug => $option ) {
			if ( ! empty( $pages[ $slug ] ) ) {
				update_option( $option, (int) $pages[ $slug ] );
			}
		}
		$ctx['page_ids'] = $pages;

		return array( 'page_ids' => $pages );
	}

	/**
	 * Step: assign the owner as site administrator.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 * @throws \RuntimeException When the owner cannot be added.
	 */
	private function step_assign_owner_permissions( &$ctx ) {
		$owner_id = (int) $ctx['store']->owner_id;
		if ( ! is_user_member_of_blog( $owner_id, (int) $ctx['blog_id'] ) ) {
			$result = add_user_to_blog( (int) $ctx['blog_id'], $owner_id, 'administrator' );
			if ( is_wp_error( $result ) ) {
				throw new \RuntimeException( $result->get_error_message() );
			}
		} else {
			$user = new \WP_User( $owner_id );
			if ( ! in_array( 'administrator', (array) $user->roles, true ) && ! is_super_admin( $owner_id ) ) {
				$user->set_role( 'administrator' );
			}
		}

		$user = new \WP_User( $owner_id );
		$user->add_cap( Capabilities::MANAGE_OWN_STORES );

		// Full WooCommerce caps on roles + owner user up front
		// (v1.20.56): without manage_woocommerce the owner gets
		// "not allowed" in Google Merchant / Woo settings while
		// the super admin (capability bypass) sees it working.
		try {
			( new StoreOwnerPermissions() )->repair_store( (int) $ctx['blog_id'], $owner_id );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- init repair retries on first owner visit.
		}

		return array( 'owner_id' => $owner_id, 'role' => 'administrator' );
	}

	/**
	 * Step: record plan restrictions on the store.
	 *
	 * Entitlements are always re-resolved server-side by the
	 * FeatureLimitEngine; this snapshot is for display/audit.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_apply_plan_restrictions( &$ctx ) {
		$entitlements = $this->entitlements->get_entitlements_for_blog( (int) $ctx['blog_id'] );
		update_option(
			'ecommerce_saas_manager_plan_restrictions',
			array(
				'plan_id'             => $entitlements['plan_id'],
				'subscription_status' => $entitlements['subscription_status'],
				'features'            => $entitlements['features'],
				'limits'              => $entitlements['limits'],
				'recorded_at'         => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return array(
			'plan_id'             => $entitlements['plan_id'],
			'subscription_active' => $entitlements['subscription_active'],
		);
	}

	/**
	 * Step: SEO basics. A new customer website comes as
	 * Draft by default (preview + noindex) until the owner
	 * clicks Publish Live; template demos stay live/indexable.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_configure_seo_preview( &$ctx ) {
		$status = $this->built_status_for_store( $ctx['store'] );
		update_option( 'blog_public', 'published' === $status ? 1 : 0 );
		update_option( 'ecommerce_saas_manager_store_status', $status );
		update_option( 'woocommerce_coming_soon', 'published' === $status ? 'no' : 'yes' );
		update_option( 'woocommerce_store_pages_only', 'no' );
		// Share with password default: on, with a random
		// generated password (owner can change it in Shop
		// Settings > Site visibility). Demos stay public.
		if ( ! self::is_demo_store( $ctx['store'] ) ) {
			add_option( 'esm_preview_password_enabled', 'yes' );
			$this->ensure_preview_password();
		}
		update_option( 'permalink_structure', '/%postname%/' );
		return array( 'blog_public' => 'published' === $status ? 1 : 0, 'status' => $status );
	}

	/**
	 * Health checks for a store site. Runs in the store context.
	 *
	 * @param object $store Store row.
	 * @return array {healthy: bool, checks: array<string,array>}
	 */
	private function run_health_checks( $store ) {
		$checks = array();

		$checks['site_exists'] = array(
			'passed' => (bool) get_site( (int) $store->blog_id ),
			'label'  => __( 'Website exists', 'ecommerce-saas-manager' ),
		);
		$checks['theme'] = array(
			// Parent template check: Storefront itself or any of its
			// website-type child themes passes.
			'passed' => 'saas-storefront' === get_template(),
			'label'  => __( 'Universal storefront theme active', 'ecommerce-saas-manager' ),
		);
		$checks['woocommerce'] = array(
			'passed' => class_exists( 'WooCommerce' ),
			'label'  => __( 'Shop active', 'ecommerce-saas-manager' ),
		);
		$checks['blocks_plugin'] = array(
			'passed' => function_exists( 'is_plugin_active' )
				&& ( is_plugin_active( 'saas-ecommerce-blocks/saas-ecommerce-blocks.php' )
					|| is_plugin_active_for_network( 'saas-ecommerce-blocks/saas-ecommerce-blocks.php' ) ),
			'label'  => __( 'Shared blocks plugin active', 'ecommerce-saas-manager' ),
		);
		$checks['customer_tables'] = array(
			'passed' => CustomerTables::is_installed( (int) $store->blog_id ),
			'label'  => __( 'Independent customer tables installed', 'ecommerce-saas-manager' ),
		);
		$checks['homepage'] = array(
			'passed' => (int) get_option( 'page_on_front' ) > 0,
			'label'  => __( 'Homepage assigned', 'ecommerce-saas-manager' ),
		);
		$checks['woocommerce_pages'] = array(
			'passed' => (int) get_option( 'woocommerce_shop_page_id' ) > 0
				&& (int) get_option( 'woocommerce_cart_page_id' ) > 0
				&& (int) get_option( 'woocommerce_checkout_page_id' ) > 0
				&& (int) get_option( 'woocommerce_myaccount_page_id' ) > 0,
			'label'  => __( 'Shop/cart/checkout/account pages assigned', 'ecommerce-saas-manager' ),
		);
		$checks['owner_access'] = array(
			'passed' => is_user_member_of_blog( (int) $store->owner_id, (int) $store->blog_id ) || is_super_admin( (int) $store->owner_id ),
			'label'  => __( 'Owner can access the website', 'ecommerce-saas-manager' ),
		);
		$subscription = ! empty( $store->subscription_id )
			? $this->subscriptions->get( (int) $store->subscription_id )
			: null;
		$checks['subscription'] = array(
			'passed' => $subscription && $this->entitlements->subscription_is_entitled( $subscription ),
			'label'  => __( 'Subscription active or eligible trial', 'ecommerce-saas-manager' ),
		);

		$healthy = true;
		foreach ( $checks as $check ) {
			if ( empty( $check['passed'] ) ) {
				$healthy = false;
				break;
			}
		}

		return array(
			'healthy' => $healthy,
			'checks'  => $checks,
		);
	}

	/**
	 * Step: run website health checks.
	 *
	 * @param array $ctx Provisioning context (by reference).
	 * @return array Step context.
	 */
	private function step_health_checks( &$ctx ) {
		$store  = $this->repository->get_store( (int) $ctx['store']->id );
		$health = $this->run_health_checks( $store );
		$ctx['health'] = $health;
		update_option( 'ecommerce_saas_manager_last_health_check', array_merge( $health, array( 'checked_at' => gmdate( 'Y-m-d H:i:s' ) ) ) );
		return array( 'healthy' => $health['healthy'] );
	}

	/**
	 * Remove only generated sample products from a store.
	 * Runs in the store context; real products are never touched.
	 *
	 * @return int Number removed.
	 */
	private function remove_sample_products_in_context() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded to one store.
					array(
						'key'   => '_saas_sample_product',
						'value' => 'yes',
					),
				),
			)
		);
		$removed = 0;
		foreach ( (array) $ids as $product_id ) {
			$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			if ( $product ) {
				if ( $product->delete( true ) ) {
					$removed++;
				}
			} elseif ( wp_delete_post( (int) $product_id, true ) ) {
				$removed++;
			}
		}
		return $removed;
	}

	/**
	 * Count sample products in the current store context.
	 *
	 * @return int
	 */
	private function count_sample_products_in_context() {
		$query = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded to one store.
					array(
						'key'   => '_saas_sample_product',
						'value' => 'yes',
					),
				),
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Gather publishing-checklist facts. Runs in the store context.
	 *
	 * @param object $store Store row.
	 * @param array  $confirmations Owner confirmations from the request.
	 * @return array Facts for checklist_evaluate().
	 */
	private function publishing_facts( $store, $confirmations ) {
		$business = get_option( 'ecommerce_saas_manager_business_info', array() );
		$business = is_array( $business ) ? $business : array();

		$page_exists = function ( $slug ) {
			return (bool) get_page_by_path( $slug, OBJECT, 'page' );
		};
		$legal_published = true;
		foreach ( array( 'privacy-policy', 'terms-and-conditions', 'shipping-policy', 'return-policy', 'refund-policy' ) as $slug ) {
			$page = get_page_by_path( $slug, OBJECT, 'page' );
			if ( ! $page || 'publish' !== $page->post_status ) {
				$legal_published = false;
				break;
			}
		}

		$real_products = new \WP_Query(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- bounded to one store.
					'relation' => 'OR',
					array(
						'key'     => '_saas_sample_product',
						'compare' => 'NOT EXISTS',
					),
					array(
						'key'     => '_saas_sample_product',
						'value'   => 'yes',
						'compare' => '!=',
					),
				),
			)
		);

		$payment_enabled = false;
		foreach ( array( 'woocommerce_cod_settings', 'woocommerce_bacs_settings', 'woocommerce_stripe_settings', 'woocommerce_paypal_settings', 'woocommerce_square_settings' ) as $option ) {
			$settings = get_option( $option, array() );
			if ( is_array( $settings ) && isset( $settings['enabled'] ) && 'yes' === $settings['enabled'] ) {
				$payment_enabled = true;
				break;
			}
		}

		$health       = $this->run_health_checks( $store );
		$subscription = ! empty( $store->subscription_id )
			? $this->subscriptions->get( (int) $store->subscription_id )
			: null;

		return array(
			'business_name'         => ! empty( $business['business_name'] ) || '' !== (string) get_option( 'blogname' ),
			'contact_information'   => ! empty( $business['business_email'] ) || ! empty( $business['business_phone'] ),
			'domain_valid'          => ! empty( $store->subdomain ) || ! empty( $store->custom_domain ),
			'ssl_configured'        => 0 === strpos( (string) get_site_url( (int) $store->blog_id ), 'https://' ),
			'homepage'              => (int) get_option( 'page_on_front' ) > 0,
			'shop_page'             => $page_exists( 'shop' ),
			'cart_page'             => $page_exists( 'cart' ),
			'checkout_page'         => $page_exists( 'checkout' ),
			'account_page'          => $page_exists( 'my-account' ),
			'real_product'          => (int) $real_products->found_posts > 0,
			'prices_confirmed'      => ! empty( $confirmations['prices_confirmed'] ) || 'yes' === get_option( 'ecommerce_saas_manager_prices_confirmed' ),
			'stock_confirmed'       => ! empty( $confirmations['stock_confirmed'] ) || 'yes' === get_option( 'ecommerce_saas_manager_stock_confirmed' ),
			'sample_reviewed'       => 0 === $this->count_sample_products_in_context()
				|| ! empty( $confirmations['sample_products_reviewed'] )
				|| 'yes' === get_option( 'ecommerce_saas_manager_sample_reviewed' ),
			'shipping_configured'   => class_exists( 'WC_Shipping_Zones' ) && count( \WC_Shipping_Zones::get_zones() ) > 0,
			'tax_confirmed'         => ! empty( $confirmations['tax_confirmed'] ) || 'yes' === get_option( 'ecommerce_saas_manager_tax_confirmed' ),
			'payment_method'        => $payment_enabled,
			'legal_reviewed'        => $legal_published || ! empty( $confirmations['legal_reviewed'] ),
			'subscription_active'   => $subscription && $this->entitlements->subscription_is_entitled( $subscription ),
			'required_plugins'      => $health['checks']['woocommerce']['passed'] && $health['checks']['blocks_plugin']['passed'],
			'required_blocks'       => class_exists( 'WP_Block_Type_Registry' )
				&& null !== \WP_Block_Type_Registry::get_instance()->get_registered( 'saas/product-grid' ),
			'health_check'          => $health['healthy'],
			'catalog_only'          => ! empty( $confirmations['catalog_only'] ),
		);
	}
}
