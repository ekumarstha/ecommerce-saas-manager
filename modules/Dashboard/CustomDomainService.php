<?php
/**
 * Owner custom-domain connection (dashboard).
 *
 * Safety rule: a pending/unverified custom domain is stored only
 * in the store metadata. The store keeps working on its default
 * Shopeyai subdomain — no siteurl change, no redirect, nothing
 * breaks if DNS is never pointed. The custom_domain column (and
 * "primary" status) is only set by mark_server_ready(), which
 * platform/server automation calls after DNS is verified AND
 * the server vhost mapping + SSL certificate are ready.
 *
 * @package EcommerceSaasManager\Modules\Dashboard
 */

namespace EcommerceSaasManager\Modules\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom domain check / DNS verify / state storage.
 */
class CustomDomainService {

	/** Server IP owners point A records to. */
	const SERVER_IP = '179.236.86.215';

	/** Metadata key inside saas_stores.metadata_json. */
	const META_KEY = 'custom_domain_state';

	/** @var object Provisioning repository. */
	private $repository;

	/**
	 * @param object $repository ProvisioningRepository.
	 */
	public function __construct( $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Server IP (filterable for server moves).
	 *
	 * @return string
	 */
	public function server_ip() {
		$ip = self::SERVER_IP;
		if ( function_exists( 'apply_filters' ) ) {
			$ip = (string) apply_filters( 'esm_custom_domain_server_ip', $ip );
		}
		return filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? $ip : self::SERVER_IP;
	}

	/**
	 * Normalize user input to an apex domain (www. stripped,
	 * scheme/path/port removed) or '' when invalid.
	 *
	 * @param string $input Raw input.
	 * @return string
	 */
	public static function normalize_domain( $input ) {
		$domain = strtolower( trim( (string) $input ) );
		$domain = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $domain );
		$domain = preg_replace( '~[/?#].*$~', '', $domain );
		$domain = preg_replace( '#:\d+$#', '', $domain );
		$domain = trim( $domain, " \t\n\r\0\x0B." );
		if ( 0 === strpos( $domain, 'www.' ) ) {
			$domain = substr( $domain, 4 );
		}
		if ( '' === $domain || strlen( $domain ) > 253 ) {
			return '';
		}
		if ( filter_var( $domain, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		$labels = explode( '.', $domain );
		if ( count( $labels ) < 2 ) {
			return '';
		}
		foreach ( $labels as $label ) {
			if ( '' === $label || strlen( $label ) > 63
				|| ! preg_match( '/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label ) ) {
				return '';
			}
		}
		$tld = end( $labels );
		if ( ! preg_match( '/^(?:[a-z]{2,}|xn--[a-z0-9-]+)$/', $tld ) ) {
			return '';
		}
		// Platform / reserved domains can never be claimed.
		foreach ( array( 'shopeyai.com', 'myecommercey.com', 'localhost', 'example.com', 'example.net', 'example.org' ) as $blocked ) {
			if ( $domain === $blocked || substr( $domain, -strlen( '.' . $blocked ) ) === '.' . $blocked ) {
				return '';
			}
		}
		return $domain;
	}

	/**
	 * Saved state for a store row (array, possibly empty).
	 *
	 * @param object|array $store Store row or formatted store.
	 * @return array
	 */
	public static function state_from_store( $store ) {
		$metadata = array();
		if ( is_object( $store ) && ! empty( $store->metadata_json ) ) {
			$decoded  = json_decode( (string) $store->metadata_json, true );
			$metadata = is_array( $decoded ) ? $decoded : array();
		} elseif ( is_array( $store ) && ! empty( $store['metadata'] ) && is_array( $store['metadata'] ) ) {
			$metadata = $store['metadata'];
		}
		$state = isset( $metadata[ self::META_KEY ] ) && is_array( $metadata[ self::META_KEY ] )
			? $metadata[ self::META_KEY ] : array();
		// Legacy column-only domain (onboarding) counts as active
		// only when no pending state exists.
		$column = is_object( $store ) ? ( isset( $store->custom_domain ) ? $store->custom_domain : '' )
			: ( isset( $store['custom_domain'] ) ? $store['custom_domain'] : '' );
		if ( empty( $state['domain'] ) && $column ) {
			$state = array(
				'domain' => strtolower( (string) $column ),
				'status' => 'active',
			);
		}
		return $state;
	}

	/**
	 * Human status label.
	 *
	 * @param string $status Status slug.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'pending_dns'     => 'Pending DNS',
			'dns_verified'    => 'DNS verified — automatic setup running',
			'awaiting_server' => 'DNS verified — automatic setup running',
			'server_failed'   => 'Setup needs attention — retrying automatically',
			'active'          => 'Connected',
			'available'       => 'Not registered yet',
			'registered'      => 'Registered',
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : ucfirst( str_replace( '_', ' ', (string) $status ) );
	}

	/**
	 * RDAP lookup: registered? registrar name?
	 *
	 * Fixed RDAP bootstrap host + validated domain only (no
	 * user-controlled URL), short timeout. 404 = not registered
	 * (available to register); 200 = registered; anything else
	 * falls back to DNS presence and reports "unknown" rather
	 * than guessing availability.
	 *
	 * @param string $domain Apex domain.
	 * @return array{domain:string,registered:?bool,registrar:string,nameservers:array,checked_at:string}
	 */
	public function lookup_domain( $domain ) {
		$result = array(
			'domain'      => $domain,
			'registered'  => null,
			'registrar'   => '',
			'nameservers' => array(),
			'checked_at'  => gmdate( 'Y-m-d H:i:s' ),
		);
		$response = wp_remote_get(
			'https://rdap.org/domain/' . rawurlencode( $domain ),
			array(
				'timeout'     => 6,
				'redirection' => 3,
				'headers'     => array( 'Accept' => 'application/rdap+json, application/json' ),
			)
		);
		if ( ! is_wp_error( $response ) ) {
			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( 404 === $code ) {
				$result['registered'] = false;
				return $result;
			}
			if ( 200 === $code ) {
				$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
				if ( is_array( $body ) ) {
					$result['registered']  = true;
					$result['registrar']   = self::registrar_from_rdap( $body );
					$result['nameservers'] = self::nameservers_from_rdap( $body );
					return $result;
				}
			}
		}
		// RDAP unavailable/inconclusive: DNS presence means the
		// domain exists; absence proves nothing (could be
		// registered with no DNS), so stay "unknown".
		if ( function_exists( 'dns_get_record' ) ) {
			$ns = @dns_get_record( $domain, DNS_NS ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS lookup failure is a normal result.
			if ( is_array( $ns ) && $ns ) {
				$result['registered']  = true;
				$result['nameservers'] = array_values(
					array_filter(
						array_map(
							static function ( $row ) {
								return isset( $row['target'] ) ? strtolower( rtrim( (string) $row['target'], '.' ) ) : '';
							},
							$ns
						)
					)
				);
			}
		}
		return $result;
	}

	/**
	 * Registrar display name from an RDAP response body.
	 *
	 * @param array $body Decoded RDAP JSON.
	 * @return string
	 */
	public static function registrar_from_rdap( $body ) {
		if ( empty( $body['entities'] ) || ! is_array( $body['entities'] ) ) {
			return '';
		}
		foreach ( $body['entities'] as $entity ) {
			$roles = isset( $entity['roles'] ) && is_array( $entity['roles'] ) ? $entity['roles'] : array();
			if ( ! in_array( 'registrar', $roles, true ) ) {
				continue;
			}
			$name = self::vcard_fn( $entity );
			if ( '' !== $name ) {
				return $name;
			}
			if ( ! empty( $entity['entities'] ) && is_array( $entity['entities'] ) ) {
				foreach ( $entity['entities'] as $child ) {
					$name = self::vcard_fn( $child );
					if ( '' !== $name ) {
						return $name;
					}
				}
			}
			if ( ! empty( $entity['handle'] ) ) {
				return (string) $entity['handle'];
			}
		}
		return '';
	}

	/**
	 * fn (formatted name) from an RDAP entity vcardArray.
	 *
	 * @param array $entity RDAP entity.
	 * @return string
	 */
	private static function vcard_fn( $entity ) {
		if ( empty( $entity['vcardArray'][1] ) || ! is_array( $entity['vcardArray'][1] ) ) {
			return '';
		}
		foreach ( $entity['vcardArray'][1] as $field ) {
			if ( is_array( $field ) && isset( $field[0], $field[3] ) && 'fn' === $field[0] ) {
				return trim( (string) $field[3] );
			}
		}
		return '';
	}

	/**
	 * Nameserver hostnames from an RDAP response body.
	 *
	 * @param array $body Decoded RDAP JSON.
	 * @return string[]
	 */
	public static function nameservers_from_rdap( $body ) {
		$out = array();
		if ( ! empty( $body['nameservers'] ) && is_array( $body['nameservers'] ) ) {
			foreach ( $body['nameservers'] as $ns ) {
				if ( ! empty( $ns['ldhName'] ) ) {
					$out[] = strtolower( rtrim( (string) $ns['ldhName'], '.' ) );
				}
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Evaluate DNS records against the expected pointing.
	 * Pure helper (unit-tested): apex must have A = server IP;
	 * www must have A = server IP or CNAME to the store host.
	 *
	 * @param array  $apex_records dns_get_record() rows for apex.
	 * @param array  $www_records  dns_get_record() rows for www.
	 * @param string $server_ip    Expected A value.
	 * @param string $store_host   Store subdomain host (CNAME target).
	 * @return array{apex_ok:bool,www_ok:bool,verified:bool,apex_found:array,www_found:array}
	 */
	public static function evaluate_dns( $apex_records, $www_records, $server_ip, $store_host ) {
		$collect = static function ( $records ) {
			$found = array();
			foreach ( (array) $records as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( ! empty( $row['ip'] ) ) {
					$found[] = 'A ' . $row['ip'];
				}
				if ( ! empty( $row['target'] ) && isset( $row['type'] ) && 'CNAME' === strtoupper( (string) $row['type'] ) ) {
					$found[] = 'CNAME ' . strtolower( rtrim( (string) $row['target'], '.' ) );
				}
			}
			return array_values( array_unique( $found ) );
		};
		$apex_found = $collect( $apex_records );
		$www_found  = $collect( $www_records );
		$apex_ok    = in_array( 'A ' . $server_ip, $apex_found, true );
		$www_ok     = in_array( 'A ' . $server_ip, $www_found, true )
			|| ( $store_host && in_array( 'CNAME ' . strtolower( rtrim( $store_host, '.' ) ), $www_found, true ) );
		return array(
			'apex_ok'    => $apex_ok,
			'www_ok'     => $www_ok,
			'verified'   => $apex_ok && $www_ok,
			'apex_found' => $apex_found,
			'www_found'  => $www_found,
		);
	}

	/**
	 * Live DNS verification for a domain.
	 *
	 * @param string $domain     Apex domain.
	 * @param string $store_host Store subdomain host.
	 * @return array evaluate_dns() result + checked_at.
	 */
	public function verify_dns( $domain, $store_host ) {
		$apex = array();
		$www  = array();
		if ( function_exists( 'dns_get_record' ) ) {
			$apex = @dns_get_record( $domain, DNS_A + DNS_CNAME ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS failure is a normal result.
			$www  = @dns_get_record( 'www.' . $domain, DNS_A + DNS_CNAME ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS failure is a normal result.
		}
		$result               = self::evaluate_dns( is_array( $apex ) ? $apex : array(), is_array( $www ) ? $www : array(), $this->server_ip(), $store_host );
		$result['checked_at'] = gmdate( 'Y-m-d H:i:s' );
		return $result;
	}

	/**
	 * Whether another store already claimed this domain.
	 *
	 * @param string $domain   Apex domain.
	 * @param int    $store_id Current store ID (excluded).
	 * @return bool
	 */
	public function domain_taken( $domain, $store_id ) {
		$rows = $this->repository->list_stores(
			array(
				'search' => $domain,
				'limit'  => 50,
			)
		);
		foreach ( (array) $rows as $row ) {
			if ( (int) $row->id === (int) $store_id ) {
				continue;
			}
			if ( ! empty( $row->custom_domain ) && strtolower( (string) $row->custom_domain ) === $domain ) {
				return true;
			}
			$state = self::state_from_store( $row );
			if ( ! empty( $state['domain'] ) && $state['domain'] === $domain ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Persist state into store metadata. The custom_domain
	 * column is only written for status=active (server ready);
	 * pending/verified states never touch it, so the default
	 * subdomain stays primary and nothing redirects.
	 *
	 * @param object $store Store row.
	 * @param array  $state New state (empty array clears).
	 * @return bool
	 */
	public function save_state( $store, $state ) {
		$metadata = json_decode( (string) $store->metadata_json, true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		if ( $state ) {
			$metadata[ self::META_KEY ] = $state;
		} else {
			unset( $metadata[ self::META_KEY ] );
		}
		$data = array( 'metadata_json' => wp_json_encode( $metadata ) );
		if ( $state && 'active' === ( isset( $state['status'] ) ? $state['status'] : '' ) ) {
			$data['custom_domain'] = $state['domain'];
		} elseif ( ! empty( $store->custom_domain )
			&& ( ! $state || strtolower( (string) $store->custom_domain ) !== strtolower( (string) ( $state['domain'] ?? '' ) ) ) ) {
			// Removing/replacing the domain also clears the
			// active column, so sunrise mapping for the old
			// domain stops immediately.
			$data['custom_domain'] = null;
		}
		return $this->repository->update_store( (int) $store->id, $data );
	}

	/**
	 * Queue CyberPanel alias removal for a domain the owner
	 * removed/replaced. The VPS worker polls this tombstone and
	 * deletes the alias (apex + www) in CyberPanel.
	 *
	 * @param object $store  Store row (fresh).
	 * @param string $domain Apex domain to remove.
	 * @return bool
	 */
	public function queue_removal( $store, $domain ) {
		$domain = self::normalize_domain( $domain );
		if ( '' === $domain ) {
			return false;
		}
		$metadata = json_decode( (string) $store->metadata_json, true );
		$metadata = is_array( $metadata ) ? $metadata : array();
		$metadata['custom_domain_removal'] = array(
			'domain'    => $domain,
			'queued_at' => gmdate( 'Y-m-d H:i:s' ),
			'attempts'  => 0,
		);
		return $this->repository->update_store( (int) $store->id, array( 'metadata_json' => wp_json_encode( $metadata ) ) );
	}

	/**
	 * Mark server mapping + SSL ready (platform/server
	 * automation only, after DNS verified). This is the ONLY
	 * path that makes the custom domain primary/active.
	 *
	 * @param int $store_id Store ID.
	 * @return bool
	 */
	public function mark_server_ready( $store_id ) {
		$store = $this->repository->get_store( (int) $store_id );
		if ( ! $store ) {
			return false;
		}
		$state = self::state_from_store( $store );
		if ( empty( $state['domain'] ) || ! in_array( isset( $state['status'] ) ? $state['status'] : '', array( 'dns_verified', 'awaiting_server', 'server_failed' ), true ) ) {
			return false;
		}
		$state['status']        = 'active';
		$state['server_queue']  = 'done';
		$state['activated_at']  = gmdate( 'Y-m-d H:i:s' );
		$state['server_ready']  = true;
		return $this->save_state( $store, $state );
	}
}
