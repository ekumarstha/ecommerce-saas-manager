<?php
/**
 * AI Integrations (v1.20.196): Network Admin > Settings >
 * AI Integrations. Provider list (DeepSeek, Gemini, Muse,
 * OpenAI); each provider opens its own page — left form
 * (masked API key + show toggle, model, enable, Save, Test),
 * right info panel (about, where to get a key, Shopeyai use).
 *
 * Keys are stored encrypted with the shared Security helper
 * (AES-256-CBC, same as Stripe/Cloud R2 secrets), never in
 * plaintext, never logged, never sent to the frontend; the
 * admin only ever sees the last 4 characters.
 *
 * Other plugins use shopeyai_ai_provider_config() server-side
 * to get the active provider/model/key. DeepSeek is the
 * default provider when enabled. AI is optional everywhere:
 * chat onboarding is structured/keyword-driven and only calls
 * the AI when a provider is enabled with a key saved; any
 * error/timeout falls back to keyword matching and never
 * blocks onboarding.
 *
 * @package EcommerceSaasManager\Modules\Integrations
 */

namespace EcommerceSaasManager\Modules\Integrations;

use EcommerceSaasManager\Security\Security;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * AI provider settings, test calls and onboarding assist.
 */
class AiIntegrations {

	const OPTION = 'esm_ai_integrations';

	/**
	 * Security service (secret encryption).
	 *
	 * @var Security
	 */
	private $security;

	/**
	 * Constructor.
	 *
	 * @param Security|null $security Encryption service.
	 */
	public function __construct( $security = null ) {
		$this->security = $security ? $security : new Security();
	}

	/**
	 * Provider catalog. Order matters: DeepSeek first =
	 * default provider when enabled.
	 *
	 * @return array<string,array>
	 */
	public static function providers() {
		return array(
			'deepseek' => array(
				'name'          => 'DeepSeek',
				'default_model' => 'deepseek-chat',
				'key_url'       => 'https://platform.deepseek.com/api_keys',
				'key_hint'      => 'DeepSeek Platform > API keys > Create new API key.',
				'about'         => 'DeepSeek chat models (OpenAI-compatible API). Fast and low cost; the default Shopeyai AI provider.',
				'use'           => 'Chat onboarding replies and website-type suggestions, product/blog text help.',
			),
			'gemini'   => array(
				'name'          => 'Gemini',
				'default_model' => 'gemini-2.5-flash',
				'key_url'       => 'https://aistudio.google.com/apikey',
				'key_hint'      => 'Google AI Studio > Get API key > Create API key.',
				'about'         => 'Google Gemini models via the Generative Language API.',
				'use'           => 'Alternative provider for onboarding replies and content generation.',
			),
			'claude'   => array(
				'name'          => 'Muse (Anthropic)',
				'default_model' => 'claude-sonnet-4-5',
				'key_url'       => 'https://console.anthropic.com/settings/keys',
				'key_hint'      => 'Anthropic Console > Settings > API keys > Create Key.',
				'about'         => 'Anthropic Muse models via the Messages API.',
				'use'           => 'Alternative provider for onboarding replies and content generation.',
			),
			'openai'   => array(
				'name'          => 'OpenAI',
				'default_model' => 'gpt-4o-mini',
				'key_url'       => 'https://platform.openai.com/api-keys',
				'key_hint'      => 'OpenAI Platform > API keys > Create new secret key.',
				'about'         => 'OpenAI GPT models via the Chat Completions API.',
				'use'           => 'Alternative provider for onboarding replies and content generation.',
			),
		);
	}

	/**
	 * Wire hooks.
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'handle_actions' ), 20 );
		// Settings > AI Integrations tab (rendered by
		// PlatformAdminPages through this hook, like Cloud R2).
		add_action( 'esm_settings_ai_integrations_tab', array( $this, 'render_settings_tab' ) );
		// Optional chat-onboarding assist. Logged-in only;
		// structured/keyword flow stays primary.
		add_action( 'wp_ajax_esm_ai_onboarding_suggest', array( $this, 'ajax_onboarding_suggest' ) );
	}

	/* ---------------- Settings storage ---------------- */

	/**
	 * Raw stored settings merged with defaults.
	 *
	 * @return array<string,array>
	 */
	public function stored() {
		$stored = get_site_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$out    = array();
		foreach ( self::providers() as $slug => $provider ) {
			$row         = isset( $stored[ $slug ] ) && is_array( $stored[ $slug ] ) ? $stored[ $slug ] : array();
			$out[ $slug ] = array(
				'enabled'       => empty( $row['enabled'] ) ? 0 : 1,
				'model'         => isset( $row['model'] ) && '' !== trim( (string) $row['model'] ) ? trim( (string) $row['model'] ) : $provider['default_model'],
				'key_encrypted' => isset( $row['key_encrypted'] ) ? (string) $row['key_encrypted'] : '',
				'last_test'     => isset( $row['last_test'] ) && is_array( $row['last_test'] ) ? $row['last_test'] : array(),
			);
		}
		return $out;
	}

	/**
	 * Decrypted API key for a provider ('' when none saved).
	 * Server-side only; never output this value.
	 *
	 * @param string $slug Provider slug.
	 * @return string
	 */
	public function api_key( $slug ) {
		$all = $this->stored();
		if ( empty( $all[ $slug ]['key_encrypted'] ) ) {
			return '';
		}
		$key = $this->security->decrypt( $all[ $slug ]['key_encrypted'] );
		return is_string( $key ) ? $key : '';
	}

	/**
	 * Masked key label for admin display (last 4 only).
	 *
	 * @param string $slug Provider slug.
	 * @return string
	 */
	public function masked_key( $slug ) {
		$key = $this->api_key( $slug );
		if ( '' === $key ) {
			return '';
		}
		return '••••••••' . substr( $key, -4 );
	}

	/**
	 * Active provider config for other plugins (server-side).
	 *
	 * With no argument: DeepSeek first when enabled with a
	 * key, otherwise the first other enabled provider with a
	 * key, otherwise null. With a slug: that provider only,
	 * and only when enabled with a key saved.
	 *
	 * @param string|null $slug Provider slug or null for default.
	 * @return array|null {provider, name, model, api_key}
	 */
	public function provider_config( $slug = null ) {
		$all       = $this->stored();
		$providers = self::providers();
		$order     = null !== $slug ? array( sanitize_key( $slug ) ) : array_keys( $providers );
		foreach ( $order as $candidate ) {
			if ( ! isset( $providers[ $candidate ], $all[ $candidate ] ) ) {
				continue;
			}
			if ( empty( $all[ $candidate ]['enabled'] ) ) {
				continue;
			}
			$key = $this->api_key( $candidate );
			if ( '' === $key ) {
				continue;
			}
			return array(
				'provider' => $candidate,
				'name'     => $providers[ $candidate ]['name'],
				'model'    => $all[ $candidate ]['model'],
				'api_key'  => $key,
			);
		}
		return null;
	}

	/**
	 * True when any provider is enabled with a key (AI is
	 * optional; onboarding works fully without it).
	 *
	 * @return bool
	 */
	public function is_ai_enabled() {
		return null !== $this->provider_config();
	}

	/* ---------------- Admin actions ---------------- */

	/**
	 * Save / Test handler (Network Admin only).
	 */
	public function handle_actions() {
		if ( ! is_network_admin() || empty( $_POST['esm_ai_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_ai_integrations' );

		$action    = sanitize_key( wp_unslash( $_POST['esm_ai_action'] ) );
		$slug      = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
		$providers = self::providers();
		if ( ! isset( $providers[ $slug ] ) ) {
			return;
		}
		$redirect = network_admin_url( 'admin.php?page=saas-settings&tab=ai-integrations&provider=' . $slug );

		// Save first (Test also saves, so a just-typed key is
		// the one tested; empty key field keeps the saved key).
		$all     = $this->stored();
		$in      = isset( $_POST['ai'] ) && is_array( $_POST['ai'] ) ? wp_unslash( $_POST['ai'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitized below.
		$new_key = isset( $in['api_key'] ) ? trim( sanitize_text_field( $in['api_key'] ) ) : '';
		if ( ! empty( $in['remove_key'] ) ) {
			$all[ $slug ]['key_encrypted'] = '';
		} elseif ( '' !== $new_key ) {
			$encrypted = $this->security->encrypt( $new_key );
			if ( false === $encrypted ) {
				wp_safe_redirect( add_query_arg( 'esm_ai', 'secret', $redirect ) );
				exit;
			}
			$all[ $slug ]['key_encrypted'] = $encrypted;
		}
		$model = isset( $in['model'] ) ? trim( sanitize_text_field( $in['model'] ) ) : '';
		$all[ $slug ]['model']   = '' !== $model ? $model : $providers[ $slug ]['default_model'];
		$all[ $slug ]['enabled'] = empty( $in['enabled'] ) ? 0 : 1;
		if ( 'save' === $action ) {
			// A settings change makes any previous test stale.
			$all[ $slug ]['last_test'] = array();
		}
		update_site_option( self::OPTION, $all );

		if ( 'test' !== $action ) {
			wp_safe_redirect( add_query_arg( 'esm_ai', 'saved', $redirect ) );
			exit;
		}

		$result = $this->test_provider( $slug );
		$all    = $this->stored();
		if ( is_wp_error( $result ) ) {
			$all[ $slug ]['last_test'] = array(
				'status'  => 'failed',
				'message' => $result->get_error_message(),
				'time'    => time(),
			);
			update_site_option( self::OPTION, $all );
			wp_safe_redirect( add_query_arg( 'esm_ai', 'test-failed', $redirect ) . '#esm-ai-test-result' );
		} else {
			$all[ $slug ]['last_test'] = array(
				'status'  => 'ok',
				'message' => $result,
				'time'    => time(),
			);
			update_site_option( self::OPTION, $all );
			wp_safe_redirect( add_query_arg( 'esm_ai', 'test-ok', $redirect ) . '#esm-ai-test-result' );
		}
		exit;
	}

	/* ---------------- Provider API calls ---------------- */

	/**
	 * Minimal real API call to verify key + model.
	 *
	 * @param string $slug Provider slug.
	 * @return string|\WP_Error Success message or error.
	 */
	public function test_provider( $slug ) {
		$key = $this->api_key( $slug );
		if ( '' === $key ) {
			return new \WP_Error( 'esm_ai_no_key', __( 'Save an API key first, then Test.', 'ecommerce-saas-manager' ) );
		}
		$all   = $this->stored();
		$reply = $this->chat(
			array(
				array(
					'role'    => 'user',
					'content' => 'Reply with the single word: OK',
				),
			),
			array(
				'provider'   => $slug,
				'timeout'    => 15,
				'max_tokens' => 16,
			)
		);
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		return sprintf(
			/* translators: 1: provider name, 2: model name. */
			__( 'Connection OK — %1$s replied using model %2$s.', 'ecommerce-saas-manager' ),
			self::providers()[ $slug ]['name'],
			$all[ $slug ]['model']
		);
	}

	/**
	 * One chat completion against a provider (server-side).
	 *
	 * @param array $messages List of {role, content}.
	 * @param array $args     provider (slug, default = active
	 *                        provider, DeepSeek first),
	 *                        timeout seconds, max_tokens.
	 * @return string|\WP_Error Assistant text or error.
	 *                         Error messages never contain the key.
	 */
	public function chat( $messages, $args = array() ) {
		$config = isset( $args['provider'] )
			? $this->config_for_call( sanitize_key( $args['provider'] ) )
			: $this->provider_config();
		if ( ! $config ) {
			return new \WP_Error( 'esm_ai_not_configured', __( 'No AI provider is enabled with a saved API key.', 'ecommerce-saas-manager' ) );
		}
		$timeout    = isset( $args['timeout'] ) ? max( 2, min( 30, (int) $args['timeout'] ) ) : 15;
		$max_tokens = isset( $args['max_tokens'] ) ? max( 1, (int) $args['max_tokens'] ) : 512;
		$slug       = $config['provider'];
		$model      = $config['model'];
		$key        = $config['api_key'];

		$system = '';
		$turns  = array();
		foreach ( (array) $messages as $message ) {
			$role    = isset( $message['role'] ) ? sanitize_key( $message['role'] ) : 'user';
			$content = isset( $message['content'] ) ? (string) $message['content'] : '';
			if ( '' === $content ) {
				continue;
			}
			if ( 'system' === $role ) {
				$system .= ( '' !== $system ? "\n" : '' ) . $content;
				continue;
			}
			$turns[] = array(
				'role'    => 'assistant' === $role ? 'assistant' : 'user',
				'content' => $content,
			);
		}
		if ( ! $turns ) {
			return new \WP_Error( 'esm_ai_empty', __( 'Nothing to send to the AI provider.', 'ecommerce-saas-manager' ) );
		}

		if ( 'claude' === $slug ) {
			$url     = 'https://api.anthropic.com/v1/messages';
			$headers = array(
				'Content-Type'      => 'application/json',
				'x-api-key'         => $key,
				'anthropic-version' => '2023-06-01',
			);
			$body    = array(
				'model'      => $model,
				'max_tokens' => $max_tokens,
				'messages'   => $turns,
			);
			if ( '' !== $system ) {
				$body['system'] = $system;
			}
		} elseif ( 'gemini' === $slug ) {
			$url      = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent';
			$headers  = array(
				'Content-Type'   => 'application/json',
				'x-goog-api-key' => $key,
			);
			$contents = array();
			foreach ( $turns as $turn ) {
				$contents[] = array(
					'role'  => 'assistant' === $turn['role'] ? 'model' : 'user',
					'parts' => array( array( 'text' => $turn['content'] ) ),
				);
			}
			$body = array(
				'contents'         => $contents,
				'generationConfig' => array( 'maxOutputTokens' => $max_tokens ),
			);
			if ( '' !== $system ) {
				$body['systemInstruction'] = array( 'parts' => array( array( 'text' => $system ) ) );
			}
		} else {
			// DeepSeek + OpenAI: OpenAI-compatible chat completions.
			$url     = 'deepseek' === $slug
				? 'https://api.deepseek.com/chat/completions'
				: 'https://api.openai.com/v1/chat/completions';
			$headers = array(
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $key,
			);
			$all     = $turns;
			if ( '' !== $system ) {
				array_unshift(
					$all,
					array(
						'role'    => 'system',
						'content' => $system,
					)
				);
			}
			$body = array(
				'model'      => $model,
				'messages'   => $all,
				'max_tokens' => $max_tokens,
			);
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'headers' => $headers,
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'esm_ai_http',
				sprintf(
					/* translators: %s: transport error message. */
					__( 'Could not reach the AI provider: %s', 'ecommerce-saas-manager' ),
					$this->clean_error( $response->get_error_message(), $key )
				)
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$data = is_array( $data ) ? $data : array();

		if ( $code < 200 || $code >= 300 ) {
			$detail = '';
			if ( isset( $data['error']['message'] ) ) {
				$detail = (string) $data['error']['message'];
			} elseif ( isset( $data['message'] ) ) {
				$detail = (string) $data['message'];
			}
			return new \WP_Error(
				'esm_ai_http_' . $code,
				sprintf(
					/* translators: 1: HTTP status code, 2: provider error detail. */
					__( 'AI provider returned HTTP %1$d. %2$s', 'ecommerce-saas-manager' ),
					$code,
					$this->clean_error( $detail, $key )
				)
			);
		}

		$text = '';
		if ( 'claude' === $slug ) {
			foreach ( isset( $data['content'] ) && is_array( $data['content'] ) ? $data['content'] : array() as $part ) {
				if ( isset( $part['type'], $part['text'] ) && 'text' === $part['type'] ) {
					$text .= (string) $part['text'];
				}
			}
		} elseif ( 'gemini' === $slug ) {
			$parts = isset( $data['candidates'][0]['content']['parts'] ) && is_array( $data['candidates'][0]['content']['parts'] )
				? $data['candidates'][0]['content']['parts'] : array();
			foreach ( $parts as $part ) {
				if ( isset( $part['text'] ) ) {
					$text .= (string) $part['text'];
				}
			}
		} elseif ( isset( $data['choices'][0]['message']['content'] ) ) {
			$text = (string) $data['choices'][0]['message']['content'];
		}

		$text = trim( $text );
		if ( '' === $text ) {
			return new \WP_Error( 'esm_ai_empty_reply', __( 'AI provider replied with no text. Check the model name and try again.', 'ecommerce-saas-manager' ) );
		}
		return $text;
	}

	/**
	 * Config for a direct call to one provider. Test must work
	 * before Enable is ticked, so this ignores the enabled
	 * flag but still requires a saved key.
	 *
	 * @param string $slug Provider slug.
	 * @return array|null
	 */
	private function config_for_call( $slug ) {
		$providers = self::providers();
		if ( ! isset( $providers[ $slug ] ) ) {
			return null;
		}
		$key = $this->api_key( $slug );
		if ( '' === $key ) {
			return null;
		}
		$all = $this->stored();
		return array(
			'provider' => $slug,
			'name'     => $providers[ $slug ]['name'],
			'model'    => $all[ $slug ]['model'],
			'api_key'  => $key,
		);
	}

	/**
	 * Sanitize a provider error for display: strip tags, cut
	 * length, and remove the key if it ever appears.
	 *
	 * @param string $message Raw error text.
	 * @param string $key     API key to scrub.
	 * @return string
	 */
	private function clean_error( $message, $key ) {
		$message = trim( wp_strip_all_tags( (string) $message ) );
		if ( '' !== $key ) {
			$message = str_replace( $key, '••••', $message );
		}
		if ( strlen( $message ) > 300 ) {
			$message = substr( $message, 0, 300 ) . '…';
		}
		return $message;
	}

	/* ---------------- Chat onboarding assist (optional) ---------------- */

	/**
	 * AJAX: conversational reply + website-type extraction for
	 * the chat onboarding free-text answer. Only runs when a
	 * provider is enabled with a key (DeepSeek default); the
	 * JS falls back to structured keyword matching on any
	 * failure, so onboarding never depends on AI.
	 */
	public function ajax_onboarding_suggest() {
		check_ajax_referer( 'esm_ai_onboarding', 'nonce' );
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => 'login' ), 403 );
		}
		$config = $this->provider_config();
		if ( ! $config ) {
			wp_send_json_error( array( 'message' => 'not-configured' ) );
		}

		// Light rate limit: 30 AI assists per user per hour.
		$rate_key = 'esm_ai_onb_' . get_current_user_id();
		$count    = (int) get_transient( $rate_key );
		if ( $count >= 30 ) {
			wp_send_json_error( array( 'message' => 'rate-limited' ) );
		}
		set_transient( $rate_key, $count + 1, HOUR_IN_SECONDS );

		$message = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$message = substr( trim( $message ), 0, 500 );
		if ( '' === $message ) {
			wp_send_json_error( array( 'message' => 'empty' ) );
		}
		$context = isset( $_POST['context'] ) ? sanitize_text_field( wp_unslash( $_POST['context'] ) ) : '';
		$context = substr( $context, 0, 200 );

		$types = array(
			'general-ecommerce' => 'General eCommerce Store',
			'grocery'           => 'Grocery Store',
			'fashion'           => 'Fashion Store',
			'electronics'       => 'Electronics Store',
			'beauty'            => 'Beauty Store',
			'jewelry'           => 'Jewelry Store',
			'furniture'         => 'Furniture Store',
			'digital-products'  => 'Digital Product Store',
			'pet-supplies'      => 'Pet Supplies Store',
			'health-wellness'   => 'Health and Wellness Store',
			'sports-fitness'    => 'Sports and Fitness Store',
			'gift'              => 'Gift Store',
			'home-garden'       => 'Home and Garden Store',
			'book'              => 'Book Store',
			'auto-parts'        => 'Auto Parts Store',
		);
		$list = array();
		foreach ( $types as $slug => $name ) {
			$list[] = $slug . ' = ' . $name;
		}

		$system = 'You are the friendly Shopeyai AI Website Builder assistant helping a user start a product eCommerce store. '
			. 'Shopeyai only builds product eCommerce websites. Website types (slug = name): ' . implode( '; ', $list ) . '. '
			. 'Reply with ONLY a JSON object, no markdown: {"reply":"one or two friendly sentences","type_slug":"best matching slug or empty string","business_name":"business name if the user mentioned one, else empty string","template_style":"modern, classic, bold, or empty string"}. '
			. 'If a type matches, confirm it in the reply and ask for the business name next. Never invent a type outside the list.';

		$user = $message;
		if ( '' !== $context ) {
			$user .= "\n(Context: " . $context . ')';
		}

		$reply = $this->chat(
			array(
				array(
					'role'    => 'system',
					'content' => $system,
				),
				array(
					'role'    => 'user',
					'content' => $user,
				),
			),
			array(
				'timeout'    => 8,
				'max_tokens' => 220,
			)
		);
		if ( is_wp_error( $reply ) ) {
			// JS keyword fallback takes over; never block.
			wp_send_json_error( array( 'message' => 'ai-error' ) );
		}

		$json_text = trim( preg_replace( '/^```(?:json)?|```$/m', '', $reply ) );
		$parsed    = json_decode( $json_text, true );
		if ( ! is_array( $parsed ) && preg_match( '/\{.*\}/s', $json_text, $m ) ) {
			$parsed = json_decode( $m[0], true );
		}
		if ( ! is_array( $parsed ) ) {
			$parsed = array( 'reply' => $reply );
		}

		$type_slug = isset( $parsed['type_slug'] ) ? sanitize_key( $parsed['type_slug'] ) : '';
		if ( ! isset( $types[ $type_slug ] ) ) {
			$type_slug = '';
		}
		$style = isset( $parsed['template_style'] ) ? sanitize_key( $parsed['template_style'] ) : '';
		if ( ! in_array( $style, array( 'modern', 'classic', 'bold' ), true ) ) {
			$style = '';
		}

		wp_send_json_success(
			array(
				'reply'          => substr( sanitize_text_field( isset( $parsed['reply'] ) ? $parsed['reply'] : '' ), 0, 300 ),
				'type_slug'      => $type_slug,
				'type_name'      => '' !== $type_slug ? $types[ $type_slug ] : '',
				'business_name'  => substr( sanitize_text_field( isset( $parsed['business_name'] ) ? $parsed['business_name'] : '' ), 0, 80 ),
				'template_style' => $style,
				'provider'       => $config['provider'],
			)
		);
	}

	/* ---------------- Admin rendering ---------------- */

	/**
	 * Render inside Settings > AI Integrations tab.
	 */
	public function render_settings_tab() {
		if ( ! current_user_can( 'manage_network' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to manage AI integrations.', 'ecommerce-saas-manager' ) . '</p>';
			return;
		}
		$providers = self::providers();
		$slug      = isset( $_GET['provider'] ) ? sanitize_key( wp_unslash( $_GET['provider'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only page switch.
		if ( isset( $providers[ $slug ] ) ) {
			$this->render_provider_page( $slug );
		} else {
			$this->render_list_page();
		}
	}

	/**
	 * Provider list: status, masked key, model, last test.
	 */
	private function render_list_page() {
		$all = $this->stored();
		echo '<p>' . esc_html__( 'Connect an AI provider for Shopeyai AI features. DeepSeek is the default provider when enabled. AI is optional — chat onboarding works fully without it; when a provider is enabled, onboarding replies can use it and always fall back to the built-in flow on any error.', 'ecommerce-saas-manager' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'Provider', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'API key', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'Model', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th>' . esc_html__( 'Last test', 'ecommerce-saas-manager' ) . '</th>';
		echo '<th></th></tr></thead><tbody>';
		foreach ( self::providers() as $slug => $provider ) {
			$row    = $all[ $slug ];
			$masked = $this->masked_key( $slug );
			$url    = network_admin_url( 'admin.php?page=saas-settings&tab=ai-integrations&provider=' . $slug );
			echo '<tr>';
			echo '<td><strong><a href="' . esc_url( $url ) . '">' . esc_html( $provider['name'] ) . '</a></strong>';
			if ( 'deepseek' === $slug ) {
				echo ' <span class="description">(' . esc_html__( 'default', 'ecommerce-saas-manager' ) . ')</span>';
			}
			echo '<br><span class="description">' . esc_html( $provider['about'] ) . '</span></td>';
			echo '<td>' . ( $row['enabled'] && '' !== $masked
				? '<span style="color:#16a34a;font-weight:600;">' . esc_html__( 'Enabled', 'ecommerce-saas-manager' ) . '</span>'
				: esc_html__( 'Off', 'ecommerce-saas-manager' ) ) . '</td>';
			echo '<td>' . ( '' !== $masked ? esc_html( $masked ) : '<span class="description">' . esc_html__( 'Not saved', 'ecommerce-saas-manager' ) . '</span>' ) . '</td>';
			echo '<td>' . esc_html( $row['model'] ) . '</td>';
			echo '<td>' . esc_html( $this->last_test_label( $row ) ) . '</td>';
			echo '<td><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Open', 'ecommerce-saas-manager' ) . '</a></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * One provider page: left form, right info.
	 *
	 * @param string $slug Provider slug.
	 */
	private function render_provider_page( $slug ) {
		$provider = self::providers()[ $slug ];
		$row      = $this->stored()[ $slug ];
		$masked   = $this->masked_key( $slug );
		$back     = network_admin_url( 'admin.php?page=saas-settings&tab=ai-integrations' );
		$notice   = isset( $_GET['esm_ai'] ) ? sanitize_key( wp_unslash( $_GET['esm_ai'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice code.

		echo '<p><a href="' . esc_url( $back ) . '">&larr; ' . esc_html__( 'All AI providers', 'ecommerce-saas-manager' ) . '</a></p>';
		echo '<h2>' . esc_html( $provider['name'] ) . '</h2>';

		if ( 'saved' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'secret' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Could not encrypt the API key (OpenSSL unavailable). Nothing was saved.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'test-ok' === $notice ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Test passed.', 'ecommerce-saas-manager' ) . '</p></div>';
		} elseif ( 'test-failed' === $notice ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Test failed — see the result below.', 'ecommerce-saas-manager' ) . '</p></div>';
		}

		echo '<style>.esm-ai-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:20px;align-items:start;max-width:1100px}'
			. '.esm-ai-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px}'
			. '.esm-ai-card label{display:block;font-weight:600;margin:14px 0 6px}'
			. '.esm-ai-card label:first-child{margin-top:0}'
			. '.esm-ai-key-row{display:flex;gap:8px}.esm-ai-key-row input{flex:1}'
			. '@media(max-width:900px){.esm-ai-grid{grid-template-columns:1fr}}</style>';

		echo '<div class="esm-ai-grid">';

		// Left: form.
		echo '<section class="esm-ai-card">';
		echo '<form method="post" action="' . esc_url( network_admin_url( 'admin.php?page=saas-settings&tab=ai-integrations&provider=' . $slug ) ) . '" autocomplete="off">';
		wp_nonce_field( 'esm_ai_integrations' );
		echo '<input type="hidden" name="provider" value="' . esc_attr( $slug ) . '">';

		echo '<label for="esm-ai-key">' . esc_html__( 'API key', 'ecommerce-saas-manager' ) . '</label>';
		echo '<div class="esm-ai-key-row">';
		echo '<input type="password" id="esm-ai-key" name="ai[api_key]" class="regular-text" autocomplete="new-password" placeholder="'
			. esc_attr( '' !== $masked ? $masked . ' — ' . __( 'leave blank to keep saved key', 'ecommerce-saas-manager' ) : __( 'Paste API key', 'ecommerce-saas-manager' ) ) . '">';
		echo '<button type="button" class="button" id="esm-ai-key-toggle" aria-controls="esm-ai-key">' . esc_html__( 'Show', 'ecommerce-saas-manager' ) . '</button>';
		echo '</div>';
		if ( '' !== $masked ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %s: masked API key, last 4 characters only. */
					__( 'Saved key: %s (stored encrypted; only the last 4 characters are shown).', 'ecommerce-saas-manager' ),
					$masked
				)
			) . '</p>';
			echo '<label style="font-weight:400;"><input type="checkbox" name="ai[remove_key]" value="1"> '
				. esc_html__( 'Remove saved key', 'ecommerce-saas-manager' ) . '</label>';
		}

		echo '<label for="esm-ai-model">' . esc_html__( 'Model', 'ecommerce-saas-manager' ) . '</label>';
		echo '<input type="text" id="esm-ai-model" name="ai[model]" class="regular-text" value="' . esc_attr( $row['model'] ) . '">';
		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %s: default model name. */
				__( 'Default: %s', 'ecommerce-saas-manager' ),
				$provider['default_model']
			)
		) . '</p>';

		echo '<label style="font-weight:400;"><input type="checkbox" name="ai[enabled]" value="1"' . checked( $row['enabled'], 1, false ) . '> '
			. esc_html__( 'Enable this provider', 'ecommerce-saas-manager' ) . '</label>';
		if ( 'deepseek' === $slug ) {
			echo '<p class="description">' . esc_html__( 'DeepSeek is the default provider: when enabled with a key, Shopeyai AI features use DeepSeek first.', 'ecommerce-saas-manager' ) . '</p>';
		}

		echo '<p style="margin-top:18px;">';
		echo '<button type="submit" name="esm_ai_action" value="save" class="button button-primary">' . esc_html__( 'Save', 'ecommerce-saas-manager' ) . '</button> ';
		echo '<button type="submit" name="esm_ai_action" value="test" class="button">' . esc_html__( 'Test connection', 'ecommerce-saas-manager' ) . '</button>';
		echo '</p>';
		echo '<p class="description">' . esc_html__( 'Test saves these settings first, then makes one small real API call ("Reply with OK") to verify the key and model. The key is never shown or logged.', 'ecommerce-saas-manager' ) . '</p>';
		echo '</form>';

		if ( ! empty( $row['last_test']['message'] ) ) {
			$ok = isset( $row['last_test']['status'] ) && 'ok' === $row['last_test']['status'];
			echo '<div id="esm-ai-test-result" class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . '" style="margin:16px 0 0;"><p>'
				. esc_html( $row['last_test']['message'] );
			if ( ! empty( $row['last_test']['time'] ) ) {
				echo ' <span class="description">(' . esc_html( human_time_diff( (int) $row['last_test']['time'] ) ) . ' ' . esc_html__( 'ago', 'ecommerce-saas-manager' ) . ')</span>';
			}
			echo '</p></div>';
		}
		echo '</section>';

		// Right: info.
		echo '<aside class="esm-ai-card">';
		echo '<h3 style="margin-top:0;">' . esc_html__( 'About', 'ecommerce-saas-manager' ) . '</h3>';
		echo '<p>' . esc_html( $provider['about'] ) . '</p>';
		echo '<h3>' . esc_html__( 'Where to get an API key', 'ecommerce-saas-manager' ) . '</h3>';
		echo '<p>' . esc_html( $provider['key_hint'] ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( $provider['key_url'] ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html(
				sprintf(
					/* translators: %s: provider name. */
					__( 'Get %s API key', 'ecommerce-saas-manager' ),
					$provider['name']
				)
			) . ' &nearr;</a></p>';
		echo '<h3>' . esc_html__( 'Used for in Shopeyai', 'ecommerce-saas-manager' ) . '</h3>';
		echo '<p>' . esc_html( $provider['use'] ) . '</p>';
		echo '<p class="description">' . esc_html__( 'AI is optional. Chat onboarding is structured and works fully without AI; an enabled provider only improves free-text replies, with automatic fallback on any error or timeout. Keys stay on the server and are never sent to store owners or visitors.', 'ecommerce-saas-manager' ) . '</p>';
		echo '</aside>';

		echo '</div>';

		echo '<script>(function(){var i=document.getElementById("esm-ai-key"),b=document.getElementById("esm-ai-key-toggle");'
			. 'if(!i||!b){return;}b.addEventListener("click",function(){var show=i.type==="password";i.type=show?"text":"password";b.textContent=show?"'
			. esc_js( __( 'Hide', 'ecommerce-saas-manager' ) ) . '":"' . esc_js( __( 'Show', 'ecommerce-saas-manager' ) ) . '";});})();</script>';
	}

	/**
	 * Short last-test label for the list page.
	 *
	 * @param array $row Stored provider row.
	 * @return string
	 */
	private function last_test_label( $row ) {
		if ( empty( $row['last_test']['status'] ) ) {
			return __( 'Not tested', 'ecommerce-saas-manager' );
		}
		$label = 'ok' === $row['last_test']['status']
			? __( 'OK', 'ecommerce-saas-manager' )
			: __( 'Failed', 'ecommerce-saas-manager' );
		if ( ! empty( $row['last_test']['time'] ) ) {
			$label .= ' · ' . human_time_diff( (int) $row['last_test']['time'] ) . ' ' . __( 'ago', 'ecommerce-saas-manager' );
		}
		return $label;
	}
}

