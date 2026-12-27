<?php
/**
 * Shopeyai Testimonial Widget Gutenberg block (v1.20.251).
 *
 * Generic, network-wide dynamic block: add testimonials
 * (quote, name, role/location, 1-5 stars, optional photo)
 * in the editor. Default layout is a nice card GRID
 * (3 columns desktop, 1 mobile); slider/list also available.
 * Server-rendered; all attributes sanitized/escaped here.
 *
 * @package EcommerceSaasManager\Modules\Blocks
 */

namespace EcommerceSaasManager\Modules\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TestimonialWidgetBlock {

	const BLOCK_NAME = 'shopeyai/testimonial-widget';

	public function register() {
		add_action( 'init', array( $this, 'register_block' ) );
		add_filter( 'block_categories_all', array( $this, 'block_category' ) );
	}

	public function block_category( $categories ) {
		foreach ( (array) $categories as $category ) {
			if ( isset( $category['slug'] ) && 'shopeyai' === $category['slug'] ) {
				return $categories;
			}
		}
		array_unshift(
			$categories,
			array(
				'slug'  => 'shopeyai',
				'title' => function_exists( '__' ) ? __( 'Shopeyai', 'ecommerce-saas-manager' ) : 'Shopeyai',
				'icon'  => 'format-quote',
			)
		);
		return $categories;
	}

	private function asset_url( $rel ) {
		$base = defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ? ECOMMERCE_SAAS_MANAGER_PLUGIN_URL : '';
		return $base . $rel;
	}

	private function version() {
		return defined( 'ECOMMERCE_SAAS_MANAGER_VERSION' ) ? ECOMMERCE_SAAS_MANAGER_VERSION : '1.20.251';
	}

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'esm-testimonial-widget-editor',
			$this->asset_url( 'assets/js/testimonial-widget-block.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			$this->version(),
			true
		);
		wp_register_style(
			'esm-testimonial-widget',
			$this->asset_url( 'assets/css/testimonial-widget.css' ),
			array(),
			$this->version()
		);
		wp_register_script(
			'esm-testimonial-widget',
			$this->asset_url( 'assets/js/testimonial-widget.js' ),
			array(),
			$this->version(),
			true
		);

		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Shopeyai Testimonial Widget', 'ecommerce-saas-manager' ),
				'description'     => __( 'Show customer testimonials in a nice card grid, slider or list.', 'ecommerce-saas-manager' ),
				'category'        => 'shopeyai',
				'icon'            => 'format-quote',
				'keywords'        => array( 'testimonial', 'reviews', 'stars', 'grid', 'shopeyai' ),
				'editor_script'   => 'esm-testimonial-widget-editor',
				'editor_style'    => 'esm-testimonial-widget',
				'style'           => 'esm-testimonial-widget',
				'script'          => 'esm-testimonial-widget',
				'render_callback' => array( $this, 'render' ),
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'attributes'      => array(
					'heading'      => array( 'type' => 'string', 'default' => 'Testimonials' ),
					'layout'       => array( 'type' => 'string', 'default' => 'grid', 'enum' => array( 'grid', 'slider', 'list' ) ),
					'styleVariant' => array( 'type' => 'string', 'default' => 'cards', 'enum' => array( 'cards', 'minimal', 'dark' ) ),
					'columns'      => array( 'type' => 'number', 'default' => 3 ),
					'autoplay'     => array( 'type' => 'boolean', 'default' => false ),
					'center'       => array( 'type' => 'boolean', 'default' => true ),
					'ctaText'      => array( 'type' => 'string', 'default' => '' ),
					'ctaUrl'       => array( 'type' => 'string', 'default' => '' ),
					'testimonials' => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'quote'  => array( 'type' => 'string' ),
								'name'   => array( 'type' => 'string' ),
								'role'   => array( 'type' => 'string' ),
								'rating' => array( 'type' => 'number' ),
								'photo'  => array( 'type' => 'string' ),
							),
						),
					),
				),
			)
		);
	}

	/** Photo/CTA link: http(s), root-relative or fragment only. */
	public static function sanitize_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		if ( '#' === $url[0] || '/' === $url[0] ) {
			return $url;
		}
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}
		return '';
	}

	public static function sanitize_rating( $rating ) {
		return max( 1, min( 5, (int) round( (float) $rating ) ) );
	}

	/** Initials for avatar fallback, e.g. "Jane Doe" -> "JD". */
	public static function initials( $name ) {
		$parts = preg_split( '/\s+/u', trim( (string) $name ) );
		$out   = '';
		foreach ( (array) $parts as $part ) {
			if ( '' === $part ) {
				continue;
			}
			$out .= function_exists( 'mb_substr' ) ? mb_substr( $part, 0, 1 ) : substr( $part, 0, 1 );
			if ( strlen( $out ) >= 2 ) {
				break;
			}
		}
		return '' !== $out ? strtoupper( $out ) : '?';
	}

	private static function e( $text ) {
		return function_exists( 'esc_html' ) ? esc_html( $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	private static function ea( $text ) {
		return function_exists( 'esc_attr' ) ? esc_attr( $text ) : htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	private static function eu( $url ) {
		return function_exists( 'esc_url' ) ? esc_url( $url ) : htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
	}

	public function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$heading    = isset( $attributes['heading'] ) ? trim( (string) $attributes['heading'] ) : 'Testimonials';
		$layout     = isset( $attributes['layout'] ) && in_array( $attributes['layout'], array( 'grid', 'slider', 'list' ), true ) ? $attributes['layout'] : 'grid';
		$variant    = isset( $attributes['styleVariant'] ) && in_array( $attributes['styleVariant'], array( 'cards', 'minimal', 'dark' ), true ) ? $attributes['styleVariant'] : 'cards';
		$columns    = isset( $attributes['columns'] ) ? max( 1, min( 3, (int) $attributes['columns'] ) ) : 3;
		$autoplay   = ! empty( $attributes['autoplay'] ) && 'slider' === $layout;
		$center     = ! isset( $attributes['center'] ) || ! empty( $attributes['center'] );
		$cta_text   = isset( $attributes['ctaText'] ) ? trim( (string) $attributes['ctaText'] ) : '';
		$cta_url    = self::sanitize_url( isset( $attributes['ctaUrl'] ) ? $attributes['ctaUrl'] : '' );

		$items = array();
		foreach ( isset( $attributes['testimonials'] ) && is_array( $attributes['testimonials'] ) ? $attributes['testimonials'] : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$quote = isset( $item['quote'] ) ? trim( (string) $item['quote'] ) : '';
			$name  = isset( $item['name'] ) ? trim( (string) $item['name'] ) : '';
			if ( '' === $quote && '' === $name ) {
				continue;
			}
			$items[] = array(
				'quote'  => $quote,
				'name'   => $name,
				'role'   => isset( $item['role'] ) ? trim( (string) $item['role'] ) : '',
				'rating' => self::sanitize_rating( isset( $item['rating'] ) ? $item['rating'] : 5 ),
				'photo'  => self::sanitize_url( isset( $item['photo'] ) ? $item['photo'] : '' ),
			);
		}
		if ( ! $items ) {
			return '';
		}

		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'esm-testimonial-widget' );
			wp_enqueue_script( 'esm-testimonial-widget' );
		}

		$classes = 'esm-testimonial-widget esm-testimonial-widget--' . $layout
			. ' esm-testimonial-widget--style-' . $variant
			. ' esm-testimonial-widget--cols-' . $columns
			. ( $center ? ' is-centered' : '' );
		$wrapper = function_exists( 'get_block_wrapper_attributes' )
			? get_block_wrapper_attributes( array( 'class' => $classes ) )
			: 'class="' . self::ea( $classes ) . '"';

		ob_start();
		?>
		<style>.esm-testimonial-widget__card>*{flex:0 0 auto!important;height:auto!important;min-height:0!important}.esm-testimonial-widget__quote{flex:none!important}.esm-testimonial-widget__avatar{width:56px!important;height:56px!important;aspect-ratio:1!important;border-radius:50%!important}.esm-testimonial-widget__person{display:flex!important;align-items:center!important}</style>
		<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated wrapper attributes. ?> data-esm-testimonial-widget data-layout="<?php echo self::ea( $layout ); ?>" data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="esm-testimonial-widget__heading"><?php echo self::e( $heading ); ?></h2>
			<?php endif; ?>
			<div class="esm-testimonial-widget__viewport">
				<div class="esm-testimonial-widget__track">
					<?php foreach ( $items as $item ) : ?>
						<figure class="esm-testimonial-widget__card">
							<span class="esm-testimonial-widget__quote-mark" aria-hidden="true">&ldquo;</span>
							<span class="esm-testimonial-widget__stars" role="img" aria-label="<?php echo self::ea( $item['rating'] . ' out of 5 stars' ); ?>"><?php echo str_repeat( '&#9733;', $item['rating'] ) . str_repeat( '&#9734;', 5 - $item['rating'] ); ?></span>
							<?php if ( '' !== $item['quote'] ) : ?>
								<blockquote class="esm-testimonial-widget__quote"><?php echo self::e( $item['quote'] ); ?></blockquote>
							<?php endif; ?>
							<figcaption class="esm-testimonial-widget__person">
								<?php if ( '' !== $item['photo'] ) : ?>
									<img class="esm-testimonial-widget__avatar" src="<?php echo self::eu( $item['photo'] ); ?>" alt="<?php echo self::ea( $item['name'] ); ?>" loading="lazy" decoding="async" width="56" height="56">
								<?php else : ?>
									<span class="esm-testimonial-widget__avatar esm-testimonial-widget__avatar--initials" aria-hidden="true"><?php echo self::e( self::initials( $item['name'] ) ); ?></span>
								<?php endif; ?>
								<span class="esm-testimonial-widget__meta">
									<?php if ( '' !== $item['name'] ) : ?>
										<strong class="esm-testimonial-widget__name"><?php echo self::e( $item['name'] ); ?></strong>
									<?php endif; ?>
									<?php if ( '' !== $item['role'] ) : ?>
										<span class="esm-testimonial-widget__role"><?php echo self::e( $item['role'] ); ?></span>
									<?php endif; ?>
								</span>
							</figcaption>
						</figure>
					<?php endforeach; ?>
				</div>
				<?php if ( 'slider' === $layout && count( $items ) > 1 ) : ?>
					<button type="button" class="esm-testimonial-widget__arrow is-prev" data-esm-testimonial-prev aria-label="Previous testimonials">&#8249;</button>
					<button type="button" class="esm-testimonial-widget__arrow is-next" data-esm-testimonial-next aria-label="Next testimonials">&#8250;</button>
					<div class="esm-testimonial-widget__dots" data-esm-testimonial-dots></div>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $cta_text && '' !== $cta_url ) : ?>
				<p class="esm-testimonial-widget__cta"><a class="esm-testimonial-widget__cta-button" href="<?php echo self::eu( $cta_url ); ?>"><?php echo self::e( $cta_text ); ?></a></p>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}
}
