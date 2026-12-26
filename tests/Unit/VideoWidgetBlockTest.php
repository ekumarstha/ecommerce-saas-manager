<?php
/**
 * Shopeyai Video Widget block (v1.20.250): paste YouTube
 * link -> video shows, no API key. URL whitelist parsing,
 * render sanitization, generic defaults.
 *
 * @package EcommerceSaasManager\Tests
 */

namespace EcommerceSaasManager\Tests\Unit;

use EcommerceSaasManager\Modules\Blocks\VideoWidgetBlock;
use PHPUnit\Framework\TestCase;

class VideoWidgetBlockTest extends TestCase {

	public function test_youtube_link_forms() {
		$forms = array(
			'https://www.youtube.com/watch?v=5JMqDY0O44Y',
			'https://www.youtube.com/watch?v=5JMqDY0O44Y&t=42s',
			'https://youtu.be/5JMqDY0O44Y',
			'https://www.youtube.com/shorts/5JMqDY0O44Y',
			'https://www.youtube.com/embed/5JMqDY0O44Y',
			'https://www.youtube.com/live/5JMqDY0O44Y',
			'https://m.youtube.com/watch?v=5JMqDY0O44Y',
			'youtu.be/5JMqDY0O44Y',
		);
		foreach ( $forms as $url ) {
			$parsed = VideoWidgetBlock::parse_video_url( $url );
			$this->assertNotNull( $parsed, $url );
			$this->assertSame( 'youtube', $parsed['type'] );
			$this->assertSame( '5JMqDY0O44Y', $parsed['id'] );
			$this->assertStringContainsString( 'youtube-nocookie.com/embed/5JMqDY0O44Y', $parsed['embed'] );
			$this->assertSame( 'https://i.ytimg.com/vi/5JMqDY0O44Y/hqdefault.jpg', $parsed['thumb'] );
		}
	}

	public function test_vimeo_and_file() {
		$vimeo = VideoWidgetBlock::parse_video_url( 'https://vimeo.com/123456789' );
		$this->assertSame( 'vimeo', $vimeo['type'] );
		$this->assertStringContainsString( 'player.vimeo.com/video/123456789', $vimeo['embed'] );

		$file = VideoWidgetBlock::parse_video_url( 'https://example.com/media/clip.mp4' );
		$this->assertSame( 'file', $file['type'] );
	}

	public function test_rejects_unsafe_or_unknown() {
		$bad = array(
			'',
			'javascript:alert(1)',
			'data:text/html;base64,PHNjcmlwdD4=',
			'https://evil-youtube.com/watch?v=5JMqDY0O44Y',
			'https://youtube.com.evil.com/watch?v=5JMqDY0O44Y',
			'https://example.com/page.html',
			'https://example.com/clip.exe',
			'not a url',
		);
		foreach ( $bad as $url ) {
			$this->assertNull( VideoWidgetBlock::parse_video_url( $url ), $url );
		}
	}

	public function test_cta_url_sanitization() {
		$this->assertSame( 'https://example.com/shop', VideoWidgetBlock::sanitize_cta_url( 'https://example.com/shop' ) );
		$this->assertSame( '/tripitaka/', VideoWidgetBlock::sanitize_cta_url( '/tripitaka/' ) );
		$this->assertSame( '#donate', VideoWidgetBlock::sanitize_cta_url( '#donate' ) );
		$this->assertSame( '', VideoWidgetBlock::sanitize_cta_url( 'javascript:alert(1)' ) );
	}

	public function test_render_escapes_and_skips_bad_videos() {
		$block = new VideoWidgetBlock();
		$html  = $block->render(
			array(
				'heading' => '<script>alert(1)</script>Videos',
				'layout'  => 'slider',
				'columns' => 3,
				'videos'  => array(
					array( 'url' => 'https://youtu.be/5JMqDY0O44Y', 'title' => '<b>Talk</b>' ),
					array( 'url' => 'javascript:alert(1)', 'title' => 'Bad' ),
				),
				'ctaText' => 'Watch more',
				'ctaUrl'  => 'javascript:alert(1)',
			)
		);
		$this->assertStringContainsString( 'esm-video-widget--slider', $html );
		$this->assertStringContainsString( 'youtube-nocookie.com/embed/5JMqDY0O44Y', $html );
		$this->assertStringContainsString( 'i.ytimg.com/vi/5JMqDY0O44Y/hqdefault.jpg', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( '<b>Talk</b>', $html );
		$this->assertSame( '', $block->render( array( 'videos' => array() ) ) );
	}

	public function test_editor_paste_ux_and_generic_defaults() {
		$root = dirname( __DIR__, 2 );
		$js   = file_get_contents( $root . '/assets/js/video-widget-block.js' );
		$this->assertStringContainsString( 'shopeyai/video-widget', $js );
		$this->assertStringContainsString( 'Paste YouTube link', $js );
		$this->assertStringContainsString( 'Add Video', $js );
		$this->assertStringContainsString( 'No API key needed', $js );
		$php = file_get_contents( $root . '/modules/Blocks/VideoWidgetBlock.php' );
		$this->assertStringNotContainsString( 'kalyanmitra', strtolower( $php . $js ) );
	}
}
