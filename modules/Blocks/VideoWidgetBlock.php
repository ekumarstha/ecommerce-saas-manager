<?php
/**
 * Shopeyai Video Widget Gutenberg block (v1.20.250).
 *
 * Generic, network-wide dynamic block: paste a YouTube link
 * (watch / youtu.be / shorts / embed / live), Vimeo link or
 * MP4/WebM URL in the editor and the video shows automatically
 * with a lazy thumbnail facade. No API key needed. Layouts:
 * grid / slider / list. Server-rendered; URLs are parsed and
 * whitelisted here, never trusted from block attributes.
 *
 * @package EcommerceSaasManager\Modules\Blocks
 */

namespace EcommerceSaasManager\Modules\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class VideoWidgetBlock {

	const BLOCK_NAME = 'shopeyai/video-widget';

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
				'icon'  => 'video-alt3',
			)
		);
		return $categories;
	}

	private function asset_url( $rel ) {
		$base = defined( 'ECOMMERCE_SAAS_MANAGER_PLUGIN_URL' ) ? ECOMMERCE_SAAS_MANAGER_PLUGIN_URL : '';
		return $base . $rel;
	}

	private function version() {
		return defined( 'ECOMMERCE_SAAS_MANAGER_VERSION' ) ? ECOMMERCE_SAAS_MANAGER_VERSION : '1.20.250';
	}

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'esm-video-widget-editor',
			$this->asset_url( 'assets/js/video-widget-block.js' ),
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n' ),
			$this->version(),
			true
		);
		wp_register_style(
			'esm-video-widget',
			$this->asset_url( 'assets/css/video-widget.css' ),
			array(),
			$this->version()
		);
		wp_register_script(
			'esm-video-widget',
			$this->asset_url( 'assets/js/video-widget.js' ),
			array(),
			$this->version(),
			true
		);

		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Shopeyai Video Widget', 'ecommerce-saas-manager' ),
				'description'     => __( 'Paste a YouTube link and the video shows. Grid, slider or list.', 'ecommerce-saas-manager' ),
				'category'        => 'shopeyai',
				'icon'            => 'video-alt3',
				'keywords'        => array( 'video', 'youtube', 'vimeo', 'slider', 'shopeyai' ),
				'editor_script'   => 'esm-video-widget-editor',
				'editor_style'    => 'esm-video-widget',
				'style'           => 'esm-video-widget',
				'script'          => 'esm-video-widget',
				'render_callback' => array( $this, 'render' ),
				'supports'        => array(
					'align' => array( 'wide', 'full' ),
					'html'  => false,
				),
				'attributes'      => array(
					'heading'  => array( 'type' => 'string', 'default' => 'Videos' ),
					'layout'   => array( 'type' => 'string', 'default' => 'grid', 'enum' => array( 'grid', 'slider', 'list' ) ),
					'columns'  => array( 'type' => 'number', 'default' => 3 ),
					'autoplay' => array( 'type' => 'boolean', 'default' => false ),
					'center'   => array( 'type' => 'boolean', 'default' => true ),
					'ctaText'  => array( 'type' => 'string', 'default' => '' ),
					'ctaUrl'   => array( 'type' => 'string', 'default' => '' ),
					'videos'   => array(
						'type'    => 'array',
						'default' => array(),
						'items'   => array(
							'type'       => 'object',
							'properties' => array(
								'url'   => array( 'type' => 'string' ),
								'title' => array( 'type' => 'string' ),
							),
						),
					),
				),
			)
		);
	}

	/**
	 * Parse + whitelist a pasted video URL.
	 *
	 * @param string $url Raw pasted link.
	 * @return array|null {type,id,embed,thumb} or null when rejected.
	 */
	public static function parse_video_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return null;
		}
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			// Allow bare youtu.be/ID or youtube.com/... pastes.
			if ( preg_match( '#^(www\.|m\.)?(youtube\.com|youtu\.be|vimeo\.com)/#i', $url ) ) {
				$url = 'https://' . $url;
			} else {
				return null;
			}
		}
		$parts = parse_url( $url );
		if ( ! $parts || empty( $parts['host'] ) ) {
			return null;
		}
		$host = strtolower( $parts['host'] );
		$path = isset( $parts['path'] ) ? $parts['path'] : '/';
		parse_str( isset( $parts['query'] ) ? $parts['query'] : '', $query );

		$youtube_hosts = array( 'youtube.com', 'www.youtube.com', 'm.youtube.com', 'music.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com', 'youtu.be', 'www.youtu.be' );
		if ( in_array( $host, $youtube_hosts, true ) ) {
			$id = '';
			if ( 'youtu.be' === $host || 'www.youtu.be' === $host ) {
				$id = trim( $path, '/' );
			} elseif ( ! empty( $query['v'] ) ) {
				$id = (string) $query['v'];
			} elseif ( preg_match( '#^/(?:shorts|embed|live|v)/([^/?&]+)#', $path, $m ) ) {
				$id = $m[1];
			}
			$id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $id );
			if ( ! preg_match( '/^[A-Za-z0-9_-]{6,20}$/', $id ) ) {
				return null;
			}
			return array(
				'type'  => 'youtube',
				'id'    => $id,
				'embed' => 'https://www.youtube-nocookie.com/embed/' . $id . '?rel=0',
				'thumb' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg',
			);
		}

		if ( in_array( $host, array( 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com' ), true ) ) {
			if ( ! preg_match( '#/(?:video/)?(\d{5,15})(?:/([A-Za-z0-9]+))?#', $path, $m ) ) {
				return null;
			}
			$hash  = ! empty( $query['h'] ) ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $query['h'] ) : ( isset( $m[2] ) ? $m[2] : '' );
			$embed = 'https://player.vimeo.com/video/' . $m[1] . ( $hash ? '?h=' . $hash : '' );
			return array(
				'type'  => 'vimeo',
				'id'    => $m[1],
				'embed' => $embed,
				'thumb' => '',
			);
		}

		// Direct file: MP4/WebM only, http(s) only.
		if ( preg_match( '/\.(mp4|webm)$/i', $path ) ) {
			return array(
				'type'  => 'file',
				'id'    => '',
				'embed' => $url,
				'thumb' => '',
			);
		}

		return null;
	}

	/** CTA link: http(s), root-relative or fragment only. */
	public static function sanitize_cta_url( $url ) {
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
		$heading    = isset( $attributes['heading'] ) ? trim( (string) $attributes['heading'] ) : 'Videos';
		$layout     = isset( $attributes['layout'] ) && in_array( $attributes['layout'], array( 'grid', 'slider', 'list' ), true ) ? $attributes['layout'] : 'grid';
		$columns    = isset( $attributes['columns'] ) ? max( 1, min( 3, (int) $attributes['columns'] ) ) : 3;
		$autoplay   = ! empty( $attributes['autoplay'] ) && 'slider' === $layout;
		$center     = ! isset( $attributes['center'] ) || ! empty( $attributes['center'] );
		$cta_text   = isset( $attributes['ctaText'] ) ? trim( (string) $attributes['ctaText'] ) : '';
		$cta_url    = self::sanitize_cta_url( isset( $attributes['ctaUrl'] ) ? $attributes['ctaUrl'] : '' );

		$videos = array();
		foreach ( isset( $attributes['videos'] ) && is_array( $attributes['videos'] ) ? $attributes['videos'] : array() as $item ) {
			if ( ! is_array( $item ) || empty( $item['url'] ) ) {
				continue;
			}
			$parsed = self::parse_video_url( $item['url'] );
			if ( ! $parsed ) {
				continue;
			}
			$parsed['title'] = isset( $item['title'] ) ? trim( (string) $item['title'] ) : '';
			$videos[]        = $parsed;
		}
		if ( ! $videos ) {
			return '';
		}

		if ( function_exists( 'wp_enqueue_style' ) ) {
			wp_enqueue_style( 'esm-video-widget' );
			wp_enqueue_script( 'esm-video-widget' );
		}

		$classes = 'esm-video-widget esm-video-widget--' . $layout . ' esm-video-widget--cols-' . $columns . ( $center ? ' is-centered' : '' );
		$wrapper = function_exists( 'get_block_wrapper_attributes' )
			? get_block_wrapper_attributes( array( 'class' => $classes ) )
			: 'class="' . self::ea( $classes ) . '"';

		ob_start();
		?>
		<section <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-generated wrapper attributes. ?> data-esm-video-widget data-layout="<?php echo self::ea( $layout ); ?>" data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>">
			<?php if ( '' !== $heading ) : ?>
				<h2 class="esm-video-widget__heading"><?php echo self::e( $heading ); ?></h2>
			<?php endif; ?>
			<div class="esm-video-widget__viewport">
				<div class="esm-video-widget__track">
					<?php foreach ( $videos as $video ) : ?>
						<article class="esm-video-widget__card">
							<button type="button" class="esm-video-widget__facade" data-esm-video-play data-type="<?php echo self::ea( $video['type'] ); ?>" data-embed="<?php echo self::eu( $video['embed'] ); ?>" aria-label="<?php echo self::ea( $video['title'] ? 'Play video: ' . $video['title'] : 'Play video' ); ?>">
								<?php if ( $video['thumb'] ) : ?>
									<img src="<?php echo self::eu( $video['thumb'] ); ?>" alt="<?php echo self::ea( $video['title'] ); ?>" loading="lazy" decoding="async" width="480" height="360">
								<?php endif; ?>
								<span class="esm-video-widget__play" aria-hidden="true"></span>
							</button>
							<?php if ( '' !== $video['title'] ) : ?>
								<h3 class="esm-video-widget__title"><?php echo self::e( $video['title'] ); ?></h3>
							<?php endif; ?>
						</article>
					<?php endforeach; ?>
				</div>
				<?php if ( 'slider' === $layout && count( $videos ) > 1 ) : ?>
					<button type="button" class="esm-video-widget__arrow is-prev" data-esm-video-prev aria-label="Previous videos">&#8249;</button>
					<button type="button" class="esm-video-widget__arrow is-next" data-esm-video-next aria-label="Next videos">&#8250;</button>
					<div class="esm-video-widget__dots" data-esm-video-dots></div>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $cta_text && '' !== $cta_url ) : ?>
				<p class="esm-video-widget__cta"><a class="esm-video-widget__cta-button" href="<?php echo self::eu( $cta_url ); ?>"><?php echo self::e( $cta_text ); ?></a></p>
			<?php endif; ?>
		</section>
		<?php
		return ob_get_clean();
	}
}
