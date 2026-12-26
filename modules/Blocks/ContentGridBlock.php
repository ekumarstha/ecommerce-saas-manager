<?php
/**
 * Shopeyai Content Grid Gutenberg block (v1.20.251).
 *
 * Generic, network-wide dynamic block: owner can add / modify
 * grid items easily in the editor (image, title, text, link,
 * icon). Nice card grid by default; slider also available.
 * Server-rendered; attributes sanitized/escaped here.
 *
 * @package EcommerceSaasManager\Modules\Blocks
 */

namespace EcommerceSaasManager\Modules\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ContentGridBlock {

	const BLOCK_NAME = 'shopeyai/content-grid';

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
				'icon'  => 'grid-view',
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
			'esm-content-grid-editor',
			$this->asset_url( 'assets/js/content-grid-block.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			$this->version(),
			true
		);
		wp_register_style(
			'esm-content-grid',
			$this->asset_url( 'assets/css/content-grid.css' ),
			array(),
			$this->version()
		);
		wp_register_script(
			'esm-content-grid',
			$this->asset_url( 'assets/js/content-grid.js' ),
			array(),
			$this->version(),
			true
		);

		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Shopeyai Content Grid', 'ecommerce-saas-manager' ),
				'description'     => __( 'Add and modify content cards in a nice grid or slider.', 'ecommerce-saas-manager' ),
				'category'        => 'shopeyai',
				'icon'            => 'grid-view',
				'keywords'        => array( 'content', 'grid', 'cards', 'projects', 'shopeyai' ),
				'editor_script'   => 'esm-content-grid-editor',
				'editor_style'    => 'esm-content-grid',
				'style'           => 'esm-content-grid',
				'script'          => 'esm-content-grid',
				'render_callback' => array( $this, 'render' ),
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'attributes'      => array(
					'heading'      => array( 'type' => 'string', 'default' => '' ),
					'layout'       => array( 'type' => 'string', 'default' => 'grid', 'enum' => array( 'grid', 'slider' ) ),
					'styleVariant' => array( 'type' => 'string', 'default' => 'cards', 'enum' => array( 'cards', 'minimal', 'dark' ) ),
					'columns'      => array( 'type' => 'number', 'default' => 3 ),
					'autoplay'     => array( 'type' => 'boolean', 'default' => false ),
					'center'       => array( 'type' => 'boolean', 'default' => true ),
					'items'        => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'image'    => array( 'type' => 'string' ),
								'icon'     => array( 'type' => 'string' ),
								'title'    => array( 'type' => 'string' ),
								'text'     => array( 'type' => 'string' ),
								'linkText' => array( 'type' => 'string' ),
								'linkUrl'  => array( 'type' => 'string' ),
							),
						),
					),
				),
			)
		);
	}

	/** Image/link URL: http(s), root-relative or fragment only. */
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
		$heading    = isset( $attributes['heading'] ) ? trim( (string) $attributes['heading'] ) : '';
		$layout     = isset( $attributes['layout'] ) && in_array( $attributes['layout'], array( 'grid', 'slider' ), true ) ? $attributes['layout'] : 'grid';
		$variant    = isset( $attributes['styleVariant'] ) && in_array( $attributes['styleVariant'], array( 'cards', 'minimal', 'dark' ), true ) ? $attributes['styleVariant'] : 'cards';
		$columns    = isset( $attributes['columns'] ) ? max( 2, min( 4, (int) $attributes['columns'] ) ) : 3;
		$autoplay   = ! empty( $attributes['autoplay'] ) && 'slider' === $layout;
		$center     = ! isset( $attributes['center'] ) || ! empty( $attributes['center'] );

		$items = array();
		foreach ( isset( $attributes['items'] ) && is_array( $attributes['items'] ) ? $attributes['items'] : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title = isset( $item['title'] ) ? trim( (string) $item['title'] ) : '';
			$text  = isset( $item['text'] ) ? trim( (string) $item['text'] ) : '';
			if ( '' === $title && '' === $text ) {
				continue;
			}
			$items[] = array(
				'image'    => self::sanitize_url( isset( $item['image'] ) ? $item['image'] : '' ),
				'icon'     => isset( $item['icon'] ) ? trim( (string) $item['icon'] ) : '',
				'title'    => $title,
				'text'     => $text,
				'linkText' => isset( $item['linkText'] ) ? trim( (string) $item['linkText'] ) : '',
				'linkUrl'  => self::sanitize_url( isset( $item['linkUrl'] ) ? $item['linkUrl'] : '' ),
			);
		}
		if ( ! $items ) {
			return '';
		}

		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'esm-content-grid' );
			wp_enqueue_script( 'esm-content-grid' );
		}

		$classes = 'esm-content-grid esm-content-grid--' . $layout
			. ' esm-content-grid--style-' . $variant
			. ' esm-content-grid--cols-' . $columns
			. ( $center ? ' is-centered' : '' );
		$wrapper = function_exists( 'get_block_wrapper_attributes' )
			? get_block_wrapper_attributes( array( 'class' => $classes ) )
			: 'class="' . self::ea( $classes ) . '"';

		ob_start();
		?>
		<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated wrapper attributes. ?> data-esm-content-grid data-layout="<?php echo self::ea( $layout ); ?>" data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="esm-content-grid__heading"><?php echo self::e( $heading ); ?></h2>
			<?php endif; ?>
			<div class="esm-content-grid__viewport">
				<div class="esm-content-grid__track">
					<?php foreach ( $items as $item ) : ?>
						<article class="esm-content-grid__card">
							<?php if ( '' !== $item['image'] ) : ?>
								<img class="esm-content-grid__image" src="<?php echo self::eu( $item['image'] ); ?>" alt="<?php echo self::ea( $item['title'] ); ?>" loading="lazy" decoding="async">
							<?php elseif ( '' !== $item['icon'] ) : ?>
								<span class="esm-content-grid__icon" aria-hidden="true"><?php echo self::e( $item['icon'] ); ?></span>
							<?php endif; ?>
							<div class="esm-content-grid__body">
								<?php if ( '' !== $item['icon'] && '' !== $item['image'] ) : ?>
									<span class="esm-content-grid__icon esm-content-grid__icon--small" aria-hidden="true"><?php echo self::e( $item['icon'] ); ?></span>
								<?php endif; ?>
								<?php if ( '' !== $item['title'] ) : ?>
									<h3 class="esm-content-grid__title"><?php echo self::e( $item['title'] ); ?></h3>
								<?php endif; ?>
								<?php if ( '' !== $item['text'] ) : ?>
									<p class="esm-content-grid__text"><?php echo self::e( $item['text'] ); ?></p>
								<?php endif; ?>
								<?php if ( '' !== $item['linkUrl'] ) : ?>
									<a class="esm-content-grid__link" href="<?php echo self::eu( $item['linkUrl'] ); ?>"><?php echo self::e( '' !== $item['linkText'] ? $item['linkText'] : 'Learn more' ); ?> <span aria-hidden="true">&rarr;</span></a>
								<?php endif; ?>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
				<?php if ( 'slider' === $layout && count( $items ) > 1 ) : ?>
					<button type="button" class="esm-content-grid__arrow is-prev" data-esm-content-prev aria-label="Previous items">&#8249;</button>
					<button type="button" class="esm-content-grid__arrow is-next" data-esm-content-next aria-label="Next items">&#8250;</button>
					<div class="esm-content-grid__dots" data-esm-content-dots></div>
				<?php endif; ?>
			</div>
		</section>
		<?php
		return ob_get_clean();
	}
}
