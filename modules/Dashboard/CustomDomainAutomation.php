<?php
/**
 * Automatic custom-domain server setup (v1.20.227).
 *
 * Flow: owner adds domain + points DNS + Verify (or the hourly
 * re-check sees DNS) -> state dns_verified/queued -> the VPS
 * worker (root cron, server/custom-domain-worker.py) polls the
 * signed queue below, creates the domain as a CyberPanel alias
 * of the platform website (apex + www, visible in CyberPanel
 * Domain Alias list), issues Let's Encrypt SSL through
 * CyberPanel, verifies HTTPS reaches the right store, and posts
 * the signed result. Manager then marks the domain
 * Connected/active and auto-publishes the store Live. Owner and
 * admin do nothing after DNS.
 *
 * Security: HMAC-SHA256 over timestamp.method.route.body-hash
 * with a shared secret (wp-config constant
 * ESM_CUSTOM_DOMAIN_WORKER_SECRET, else encrypted site option
 * generated in Network Admin > Settings > Custom Domains).
 * Timestamp window 5 minutes, constant-time compare, secret
 * never logged or sent to the frontend. Jobs are claimed with a
 * lease so two workers cannot run the same domain; failures
 * retry with backoff and stay visible in the owner UI.
 *
 * WordPress routing for the custom host is done by
 * server/sunrise.php (installed to wp-content/sunrise.php by
 * server/install-custom-domain-worker.sh) plus the URL host
 * swap filters below, so the subdomain keeps working too.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

use EcommerceSaasManager\Modules\Provisioning\WebsiteProvisioningService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed worker queue/result API + auto-publish + admin tab.
 */
class CustomDomainAutomation {

	const SECRET_OPTION    = 'esm_custom_domain_worker_secret_enc';
	const HEARTBEAT_OPTION = 'esm_custom_domain_worker_heartbeat';
	const CRON_HOOK        = 'esm_custom_domain_recheck';
	const MAX_ATTEMPTS     = 40;
	const CLAIM_MINUTES    = 20;

	/** @var WebsiteProvisioningService */
	private $provisioning;

	/** @var object Security service (encrypt/decrypt). */
	private $security;

	/** @var object|null Logger. */
	private $logger;

	/** @var array Static host-swap cache. */
	private static $swap_cache = array();

	/**
	 * @param WebsiteProvisioningService $provisioning Provisioning service.
	 * @param object                     $security     Security service.
	 * @param object|null                $logger       Logger.
	 */
	public function __construct( $provisioning, $security, $logger = null ) {
		$this->provisioning = $provisioning;
		$this->security     = $security;
		$this->logger       = $logger;
	}

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'esm_settings_custom_domains_tab', array( $this, 'render_settings_tab' ) );
		add_action( 'admin_init', array( $this, 'handle_admin_actions' ), 20 );
		add_action( self::CRON_HOOK, array( $this, 'recheck_pending' ) );
		add_action( 'init', array( $this, 'ensure_cron' ), 20 );
		// Custom-host URL swap: generated URLs use the custom
		// domain when the request arrived on it, so WordPress
		// never canonical-redirects back to the subdomain.
		add_filter( 'site_url', array( $this, 'swap_url_host' ), 20 );
		add_filter( 'home_url', array( $this, 'swap_url_host' ), 20 );
		add_filter( 'option_siteurl', array( $this, 'swap_url_host' ), 20 );
		add_filter( 'option_home', array( $this, 'swap_url_host' ), 20 );
	}

	// -----------------------------------------------------------------
	// Pure helpers (unit-tested).
	// -----------------------------------------------------------------

	/**
	 * HMAC signature for a worker request.
	 *
	 * @param string $secret    Shared secret.
	 * @param int    $timestamp Unix timestamp.
	 * @param string $method    HTTP method.
	 * @param string $route     REST route, e.g. /saas/v1/custom-domain-worker/queue.
	 * @param string $body      Raw request body.
	 * @return string Hex signature.
	 */
	public static function sign( $secret, $timestamp, $method, $route, $body ) {
		return hash_hmac(
			'sha256',
			(int) $timestamp . '.' . strtoupper( (string) $method ) . '.' . (string) $route . '.' . hash( 'sha256', (string) $body ),
			(string) $secret
		);
	}

	/**
	 * Verify a worker signature + timestamp window.
	 *
	 * @param string $secret    Shared secret.
	 * @param int    $timestamp Request timestamp.
	 * @param string $method    HTTP method.
	 * @param string $route     REST route.
	 * @param string $body      Raw request body.
	 * @param string $signature Provided signature.
	 * @param int    $now       Current unix time.
	 * @return bool
	 */
	public static function verify_signature( $secret, $timestamp, $method, $route, $body, $signature, $now ) {
		if ( '' === (string) $secret || '' === (string) $signature ) {
			return false;
		}
		if ( abs( (int) $now - (int) $timestamp ) > 300 ) {
			return false;
		}
		return hash_equals( self::sign( $secret, $timestamp, $method, $route, $body ), strtolower( trim( (string) $signature ) ) );
	}

	/**
	 * Retry delay in seconds for attempt N (backoff, capped).
	 *
	 * @param int $attempts Attempts so far.
	 * @return int
	 */
	public static function retry_delay( $attempts ) {
		$delays = array( 120, 300, 600, 900, 1800, 3600, 7200, 14400, 21600 );
		$index  = max( 0, min( count( $delays ) - 1, (int) $attempts - 1 ) );
		return $delays[ $index ];
	}

	/**
	 * Whether a connect job may be claimed now.
	 *
	 * @param array $state Custom-domain state.
	 * @param int   $now   Current unix time.
	 * @return bool
	 */
	public static function job_eligible( $state, $now ) {
		if ( empty( $state['domain'] ) ) {
			return false;
		}
		$status = isset( $state['status'] ) ? (string) $state['status'] : '';
		if ( ! in_array( $status, array( 'dns_verified', 'awaiting_server', 'server_failed' ), true ) ) {
			return false;
		}
		if ( (int) ( $state['attempts'] ?? 0 ) >= self::MAX_ATTEMPTS ) {
			return false;
		}
		if ( ! empty( $state['next_retry_at'] ) && strtotime( (string) $state['next_retry_at'] . ' UTC' ) > (int) $now ) {
			return false;
		}
		if ( ! empty( $state['worker_claim_until'] ) && strtotime( (string) $state['worker_claim_until'] . ' UTC' ) > (int) $now ) {
			return false;
		}
		return true;
	}

	/**
	 * Replace the host in a URL (pure helper).
	 *
	 * @param string $url  URL.
	 * @param string $from Current host.
	 * @param string $to   Replacement host.
	 * @return string
	 */
	public static function swap_host( $url, $from, $to ) {
		$url = (string) $url;
		if ( '' === $from || '' === $to || $from === $to ) {
			return $url;
		}
		return preg_replace( '#^(https?://)' . preg_quote( $from, '#' ) . '(?=/|$|:\d)#i', '$1' . $to, $url, 1 );
	}

	// -----------------------------------------------------------------
	// Secret.
	// -----------------------------------------------------------------

	/**
	 * Shared worker secret ('' when not configured).
	 *
	 * @return string
	 */
	public function secret() {
		if ( defined( 'ESM_CUSTOM_DOMAIN_WORKER_SECRET' ) && '' !== ESM_CUSTOM_DOMAIN_WORKER_SECRET ) {
			return (string) ESM_CUSTOM_DOMAIN_WORKER_SECRET;
		}
		$enc = get_site_option( self::SECRET_OPTION, '' );
		if ( is_string( $enc ) && '' !== $enc && $this->security ) {
			$plain = $this->security->decrypt( $enc );
			return is_string( $plain ) ? $plain : '';
		}
		return '';
	}

	/**
	 * Whether the secret comes from wp-config.
	 *
	 * @return bool
	 */
	private function secret_from_constant() {
		return defined( 'ESM_CUSTOM_DOMAIN_WORKER_SECRET' ) && '' !== ESM_CUSTOM_DOMAIN_WORKER_SECRET;
	}

	// -----------------------------------------------------------------
	// REST queue / result.
	// -----------------------------------------------------------------

	/**
	 * Register worker REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			'saas/v1',
			'/custom-domain-worker/queue',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'rest_queue' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
		register_rest_route(
			'saas/v1',
			'/custom-domain-worker/result',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'rest_result' ),
				'permission_callback' => array( $this, 'rest_permission' ),
			)
		);
	}

	/**
	 * HMAC permission check for worker routes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function rest_permission( $request ) {
		$secret = $this->secret();
		if ( '' === $secret ) {
			return new \WP_Error( 'esm_worker_not_configured', __( 'Custom domain worker is not configured yet.', 'ecommerce-saas-manager' ), array( 'status' => 503 ) );
		}
		$timestamp = (int) $request->get_header( 'x-esm-timestamp' );
		$signature = (string) $request->get_header( 'x-esm-signature' );
		$ok        = self::verify_signature(
			$secret,
			$timestamp,
			$request->get_method(),
			$request->get_route(),
			(string) $request->get_body(),
			$signature,
			time()
		);
		if ( ! $ok ) {
			return new \WP_Error( 'esm_worker_bad_signature', __( 'Invalid worker signature.', 'ecommerce-saas-manager' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET queue: claim eligible connect/remove jobs.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_queue() {
		update_site_option( self::HEARTBEAT_OPTION, gmdate( 'Y-m-d H:i:s' ) );
		$repository = $this->provisioning->repository();
		$service    = new CustomDomainService( $repository );
		$now        = time();
		$jobs       = array();
		$stores     = $repository->list_stores( array( 'limit' => 500 ) );
		foreach ( (array) $stores as $store ) {
			$metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
			$metadata = is_array( $metadata ) ? $metadata : array();
			// Removal tombstone (owner removed/replaced domain).
			$removal = isset( $metadata['custom_domain_removal'] ) && is_array( $metadata['custom_domain_removal'] )
				? $metadata['custom_domain_removal'] : array();
			if ( ! empty( $removal['domain'] ) && self::job_eligible( array_merge( $removal, array( 'status' => 'awaiting_server' ) ), $now ) ) {
				$removal['attempts']           = (int) ( $removal['attempts'] ?? 0 ) + 1;
				$removal['worker_claim_until'] = gmdate( 'Y-m-d H:i:s', $now + self::CLAIM_MINUTES * 60 );
				$metadata['custom_domain_removal'] = $removal;
				$repository->update_store( (int) $store->id, array( 'metadata_json' => wp_json_encode( $metadata ) ) );
				$jobs[] = array(
					'action'   => 'remove',
					'store_id' => (int) $store->id,
					'blog_id'  => (int) $store->blog_id,
					'domain'   => (string) $removal['domain'],
					'attempt'  => $removal['attempts'],
				);
				continue;
			}
			$state = CustomDomainService::state_from_store( $store );
			if ( ! self::job_eligible( $state, $now ) ) {
				continue;
			}
			$state['status']             = 'awaiting_server';
			$state['server_queue']       = 'processing';
			$state['attempts']           = (int) ( $state['attempts'] ?? 0 ) + 1;
			$state['worker_claim_until'] = gmdate( 'Y-m-d H:i:s', $now + self::CLAIM_MINUTES * 60 );
			$state['worker_started_at']  = gmdate( 'Y-m-d H:i:s', $now );
			$service->save_state( $store, $state );
			$store_host = ! empty( $store->blog_id )
				? preg_replace( '#^https?://#', '', rtrim( (string) get_blog_option( (int) $store->blog_id, 'siteurl' ), '/' ) )
				: '';
			$jobs[] = array(
				'action'         => 'connect',
				'store_id'       => (int) $store->id,
				'blog_id'        => (int) $store->blog_id,
				'store_name'     => (string) $store->name,
				'domain'         => (string) $state['domain'],
				'www_domain'     => 'www.' . $state['domain'],
				'subdomain_host' => $store_host,
				'server_ip'      => $service->server_ip(),
				'attempt'        => $state['attempts'],
			);
			if ( count( $jobs ) >= 10 ) {
				break;
			}
		}
		return new \WP_REST_Response(
			array(
				'jobs'       => $jobs,
				'server_ip'  => $service->server_ip(),
				'checked_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			200
		);
	}

	/**
	 * POST result: active -> Connected + auto Publish Live;
	 * failed -> retry with backoff; removed -> clear tombstone.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_result( $request ) {
		update_site_option( self::HEARTBEAT_OPTION, gmdate( 'Y-m-d H:i:s' ) );
		$params   = $request->get_json_params();
		$params   = is_array( $params ) ? $params : array();
		$store_id = isset( $params['store_id'] ) ? absint( $params['store_id'] ) : 0;
		$domain   = isset( $params['domain'] ) ? CustomDomainService::normalize_domain( (string) $params['domain'] ) : '';
		$action   = isset( $params['action'] ) ? sanitize_key( (string) $params['action'] ) : 'connect';
		$status   = isset( $params['status'] ) ? sanitize_key( (string) $params['status'] ) : '';
		$detail   = isset( $params['detail'] ) ? sanitize_text_field( (string) $params['detail'] ) : '';
		$repository = $this->provisioning->repository();
		$store      = $store_id ? $repository->get_store( $store_id ) : null;
		if ( ! $store || '' === $domain ) {
			return new \WP_Error( 'esm_worker_bad_job', __( 'Unknown store or domain.', 'ecommerce-saas-manager' ), array( 'status' => 404 ) );
		}
		$service = new CustomDomainService( $repository );

		if ( 'remove' === $action ) {
			$metadata = json_decode( (string) ( $store->metadata_json ?? '' ), true );
			$metadata = is_array( $metadata ) ? $metadata : array();
			$removal  = isset( $metadata['custom_domain_removal'] ) && is_array( $metadata['custom_domain_removal'] )
				? $metadata['custom_domain_removal'] : array();
			if ( empty( $removal['domain'] ) || $removal['domain'] !== $domain ) {
				return new \WP_REST_Response( array( 'ok' => true, 'note' => 'nothing to remove' ), 200 );
			}
			if ( 'removed' === $status ) {
				unset( $metadata['custom_domain_removal'] );
			} else {
				$removal['last_error']         = $detail;
				$removal['worker_claim_until'] = '';
				$removal['next_retry_at']      = gmdate( 'Y-m-d H:i:s', time() + self::retry_delay( (int) ( $removal['attempts'] ?? 1 ) ) );
				$metadata['custom_domain_removal'] = $removal;
			}
			$repository->update_store( (int) $store->id, array( 'metadata_json' => wp_json_encode( $metadata ) ) );
			return new \WP_REST_Response( array( 'ok' => true ), 200 );
		}

		$state = CustomDomainService::state_from_store( $store );
		if ( empty( $state['domain'] ) || $state['domain'] !== $domain ) {
			return new \WP_Error( 'esm_worker_domain_mismatch', __( 'Domain no longer matches this store.', 'ecommerce-saas-manager' ), array( 'status' => 409 ) );
		}
		if ( 'active' === $status && 'active' === ( $state['status'] ?? '' ) ) {
			return new \WP_REST_Response( array( 'ok' => true, 'note' => 'already active' ), 200 );
		}

		if ( 'active' !== $status ) {
			$attempts                    = (int) ( $state['attempts'] ?? 1 );
			$state['status']             = $attempts >= self::MAX_ATTEMPTS ? 'server_failed' : 'awaiting_server';
			$state['server_queue']       = $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'retry';
			$state['last_error']         = $detail;
			$state['worker_claim_until'] = '';
			$state['next_retry_at']      = gmdate( 'Y-m-d H:i:s', time() + self::retry_delay( $attempts ) );
			$service->save_state( $store, $state );
			if ( $this->logger ) {
				$this->logger->audit( 'custom_domain.setup_retry', 'Custom domain setup will retry: ' . $detail, array( 'store_id' => (int) $store->id, 'domain' => $domain ), (int) $store->blog_id );
			}
			return new \WP_REST_Response( array( 'ok' => true, 'retry_at' => $state['next_retry_at'] ), 200 );
		}

		// Worker verified CyberPanel alias + SSL + HTTPS.
		$state['status']             = 'awaiting_server';
		$state['server_queue']       = 'done';
		$state['cyberpanel_alias']   = isset( $params['alias'] ) ? sanitize_text_field( (string) $params['alias'] ) : $domain;
		$state['ssl_status']         = isset( $params['ssl'] ) ? sanitize_text_field( (string) $params['ssl'] ) : 'issued';
		$state['https_verified_at']  = gmdate( 'Y-m-d H:i:s' );
		$state['worker_claim_until'] = '';
		$state['next_retry_at']      = '';
		$state['last_error']         = '';
		$service->save_state( $store, $state );
		if ( ! $service->mark_server_ready( (int) $store->id ) ) {
			return new \WP_Error( 'esm_worker_mark_failed', __( 'Could not mark domain connected.', 'ecommerce-saas-manager' ), array( 'status' => 500 ) );
		}

		// Auto Publish Live — owner/admin do nothing.
		$publish        = $this->provisioning->publish_live_store_system( (int) $store->id );
		$fresh          = $repository->get_store( (int) $store->id );
		$fresh_state    = CustomDomainService::state_from_store( $fresh );
		if ( is_wp_error( $publish ) ) {
			$fresh_state['publish_status'] = 'blocked';
			$fresh_state['publish_error']  = $publish->get_error_message();
		} else {
			$fresh_state['publish_status'] = 'live';
			$fresh_state['published_at']   = gmdate( 'Y-m-d H:i:s' );
			$fresh_state['publish_error']  = '';
		}
		$service->save_state( $fresh, $fresh_state );
		if ( $this->logger ) {
			$this->logger->audit(
				'custom_domain.connected',
				'Custom domain connected automatically via CyberPanel alias + SSL' . ( is_wp_error( $publish ) ? '; publish blocked: ' . $publish->get_error_message() : '; store auto-published Live.' ),
				array( 'store_id' => (int) $store->id, 'domain' => $domain ),
				(int) $store->blog_id
			);
		}
		do_action(
			'ecommerce_saas_manager_notification',
			'custom_domain_connected',
			array(
				'store_id'    => (int) $store->id,
				'owner_id'    => (int) $store->owner_id,
				'domain'      => $domain,
				'website_url' => 'https://' . $domain . '/',
				'published'   => ! is_wp_error( $publish ),
			)
		);
		return new \WP_REST_Response(
			array(
				'ok'        => true,
				'connected' => true,
				'published' => ! is_wp_error( $publish ),
			),
			200
		);
	}

	// -----------------------------------------------------------------
	// Hourly DNS re-check (Verify click becomes optional).
	// -----------------------------------------------------------------

	/**
	 * Schedule the hourly re-check on the main site.
	 */
	public function ensure_cron() {
		if ( function_exists( 'is_main_site' ) && ! is_main_site() ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON_HOOK );
		}
	}

	/**
	 * Re-verify Pending DNS stores; queue when DNS arrives.
	 * Also release expired worker claims.
	 */
	public function recheck_pending() {
		$repository = $this->provisioning->repository();
		$service    = new CustomDomainService( $repository );
		foreach ( (array) $repository->list_stores( array( 'limit' => 500 ) ) as $store ) {
			$state = CustomDomainService::state_from_store( $store );
			if ( empty( $state['domain'] ) ) {
				continue;
			}
			$status = isset( $state['status'] ) ? (string) $state['status'] : '';
			if ( 'pending_dns' === $status ) {
				$host = ! empty( $store->blog_id )
					? preg_replace( '#^https?://#', '', rtrim( (string) get_blog_option( (int) $store->blog_id, 'siteurl' ), '/' ) )
					: '';
				$dns           = $service->verify_dns( $state['domain'], $host );
				$state['dns']  = $dns;
				if ( ! empty( $dns['verified'] ) ) {
					$state['status']          = 'dns_verified';
					$state['server_queue']    = 'queued';
					$state['dns_verified_at'] = gmdate( 'Y-m-d H:i:s' );
					$state['attempts']        = 0;
					$state['next_retry_at']   = '';
				}
				$service->save_state( $store, $state );
			} elseif ( 'awaiting_server' === $status && ! empty( $state['worker_claim_until'] )
				&& strtotime( (string) $state['worker_claim_until'] . ' UTC' ) < time() ) {
				$state['worker_claim_until'] = '';
				$state['server_queue']       = 'queued';
				$service->save_state( $store, $state );
			}
		}
	}

	// -----------------------------------------------------------------
	// URL host swap on the custom domain.
	// -----------------------------------------------------------------

	/**
	 * Swap subdomain host -> custom host for generated URLs
	 * when this request arrived on the store's custom domain.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function swap_url_host( $url ) {
		if ( ! is_string( $url ) || '' === $url || empty( $_SERVER['HTTP_HOST'] ) ) {
			return $url;
		}
		$host = strtolower( preg_replace( '#:\d+$#', '', sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized above.
		$blog_id = get_current_blog_id();
		if ( $blog_id <= 1 ) {
			return $url;
		}
		if ( ! isset( self::$swap_cache[ $blog_id ] ) ) {
			self::$swap_cache[ $blog_id ] = '';
			$store = $this->provisioning->repository()->get_store_by_blog_id( $blog_id );
			$custom = $store ? WebsiteProvisioningService::live_custom_domain( $store ) : '';
			if ( '' !== $custom && ( $host === $custom || $host === 'www.' . $custom ) ) {
				$siteurl = (string) get_blog_option( $blog_id, 'siteurl' );
				$from    = strtolower( (string) wp_parse_url( $siteurl, PHP_URL_HOST ) );
				if ( '' !== $from && $from !== $host ) {
					self::$swap_cache[ $blog_id ] = array( $from, $host );
				}
			}
		}
		$swap = self::$swap_cache[ $blog_id ];
		return is_array( $swap ) ? self::swap_host( $url, $swap[0], $swap[1] ) : $url;
	}

	// -----------------------------------------------------------------
	// Network Admin > Settings > Custom Domains tab.
	// -----------------------------------------------------------------

	/**
	 * Handle secret generate/rotate (super admin, nonce).
	 */
	public function handle_admin_actions() {
		if ( empty( $_POST['esm_custom_domain_worker_action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked below.
			return;
		}
		if ( ! current_user_can( 'manage_network' ) ) {
			return;
		}
		check_admin_referer( 'esm_custom_domain_worker' );
		if ( $this->secret_from_constant() ) {
			return;
		}
		$secret = bin2hex( random_bytes( 32 ) );
		$enc    = $this->security ? $this->security->encrypt( $secret ) : false;
		if ( false !== $enc ) {
			update_site_option( self::SECRET_OPTION, $enc );
			// Shown once to this admin so it can go into the VPS
			// worker config; never stored in plaintext.
			set_transient( 'esm_custom_domain_worker_secret_once_' . get_current_user_id(), $secret, 600 );
		}
		wp_safe_redirect( network_admin_url( 'admin.php?page=saas-settings&tab=custom-domains&esm_notice=secret_saved' ) );
		exit;
	}

	/**
	 * Render the Custom Domains settings tab.
	 */
	public function render_settings_tab() {
		$repository = $this->provisioning->repository();
		$service    = new CustomDomainService( $repository );
		$queued     = 0;
		$connected  = 0;
		$rows       = array();
		foreach ( (array) $repository->list_stores( array( 'limit' => 500 ) ) as $store ) {
			$state = CustomDomainService::state_from_store( $store );
			if ( empty( $state['domain'] ) ) {
				continue;
			}
			if ( 'active' === ( $state['status'] ?? '' ) ) {
				$connected++;
			} elseif ( in_array( $state['status'] ?? '', array( 'dns_verified', 'awaiting_server', 'server_failed' ), true ) ) {
				$queued++;
			}
			$rows[] = array( $store, $state );
		}
		$heartbeat = get_site_option( self::HEARTBEAT_OPTION, '' );
		$once_key  = 'esm_custom_domain_worker_secret_once_' . get_current_user_id();
		$once      = get_transient( $once_key );
		if ( $once ) {
			delete_transient( $once_key );
		}
		?>
		<section class="esm-design-card">
			<h2><?php esc_html_e( 'Automatic custom domain setup (CyberPanel alias + SSL)', 'ecommerce-saas-manager' ); ?></h2>
			<p><?php esc_html_e( 'When an owner adds a domain, points DNS here and clicks Verify DNS, the VPS worker automatically creates the domain as a CyberPanel alias (apex + www, visible in CyberPanel under the platform website → Domain Alias), issues Let\'s Encrypt SSL, verifies HTTPS, marks the domain Connected and publishes the store Live. No manual server work.', 'ecommerce-saas-manager' ); ?></p>
			<dl>
				<dt><?php esc_html_e( 'Server IP (DNS A records)', 'ecommerce-saas-manager' ); ?></dt>
				<dd><code><?php echo esc_html( $service->server_ip() ); ?></code></dd>
				<dt><?php esc_html_e( 'Worker secret', 'ecommerce-saas-manager' ); ?></dt>
				<dd>
					<?php if ( $this->secret_from_constant() ) : ?>
						<?php esc_html_e( 'Set in wp-config (ESM_CUSTOM_DOMAIN_WORKER_SECRET).', 'ecommerce-saas-manager' ); ?>
					<?php elseif ( '' !== $this->secret() ) : ?>
						<?php esc_html_e( 'Saved (encrypted). Generate a new one only if you also update the VPS worker config.', 'ecommerce-saas-manager' ); ?>
					<?php else : ?>
						<strong><?php esc_html_e( 'Not set yet — generate one, then put it in the VPS worker config.', 'ecommerce-saas-manager' ); ?></strong>
					<?php endif; ?>
				</dd>
				<dt><?php esc_html_e( 'Worker last seen (UTC)', 'ecommerce-saas-manager' ); ?></dt>
				<dd><?php echo $heartbeat ? esc_html( $heartbeat ) : esc_html__( 'Never — worker not installed/running yet.', 'ecommerce-saas-manager' ); ?></dd>
				<dt><?php esc_html_e( 'Queue', 'ecommerce-saas-manager' ); ?></dt>
				<dd>
					<?php
					printf(
						/* translators: 1: queued count, 2: connected count. */
						esc_html__( '%1$d waiting for server setup · %2$d connected', 'ecommerce-saas-manager' ),
						(int) $queued,
						(int) $connected
					);
					?>
				</dd>
				<dt><?php esc_html_e( 'Worker API', 'ecommerce-saas-manager' ); ?></dt>
				<dd><code><?php echo esc_html( rest_url( 'saas/v1/custom-domain-worker/queue' ) ); ?></code></dd>
			</dl>
			<?php if ( $once ) : ?>
				<p class="notice notice-warning" style="padding:12px">
					<strong><?php esc_html_e( 'Copy this worker secret now (shown once) into the VPS worker config:', 'ecommerce-saas-manager' ); ?></strong><br>
					<code><?php echo esc_html( $once ); ?></code>
				</p>
			<?php endif; ?>
			<?php if ( ! $this->secret_from_constant() ) : ?>
				<form method="post">
					<?php wp_nonce_field( 'esm_custom_domain_worker' ); ?>
					<button type="submit" name="esm_custom_domain_worker_action" value="generate" class="button button-primary">
						<?php echo '' !== $this->secret() ? esc_html__( 'Generate new worker secret', 'ecommerce-saas-manager' ) : esc_html__( 'Generate worker secret', 'ecommerce-saas-manager' ); ?>
					</button>
				</form>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Install on the VPS (root, once per environment): run server/install-custom-domain-worker.sh from this plugin with the master CyberPanel website, admin email and this secret. See docs/custom-domain-automation.md in the plugin.', 'ecommerce-saas-manager' ); ?></p>
		</section>
		<section class="esm-design-card">
			<h2><?php esc_html_e( 'Custom domains', 'ecommerce-saas-manager' ); ?></h2>
			<?php if ( ! $rows ) : ?>
				<p><?php esc_html_e( 'No custom domains yet.', 'ecommerce-saas-manager' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead><tr>
						<th><?php esc_html_e( 'Store', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Domain', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Status', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Attempts', 'ecommerce-saas-manager' ); ?></th>
						<th><?php esc_html_e( 'Last error', 'ecommerce-saas-manager' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( array_slice( $rows, 0, 50 ) as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row[0]->name ); ?></td>
							<td><code><?php echo esc_html( $row[1]['domain'] ); ?></code></td>
							<td><?php echo esc_html( CustomDomainService::status_label( $row[1]['status'] ?? '' ) ); ?></td>
							<td><?php echo esc_html( (string) (int) ( $row[1]['attempts'] ?? 0 ) ); ?></td>
							<td><?php echo esc_html( (string) ( $row[1]['last_error'] ?? '' ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</section>
		<?php
	}
}
