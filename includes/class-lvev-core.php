<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, verification logic, cache, logging.
 */
class LVEV_Core {

	const OPT = 'lvev_settings';

	public static function defaults() {
		return array(
			'api_key'         => '',
			'block_risky'     => 0,
			'block_unknown'   => 0,
			'block_disposable'=> 1,
			'block_role'      => 0,
			'block_free'      => 0,
			'timeout'         => 6,
			'cache_days'      => 30,
			'rate_limit'      => 20,
			'skip_logged_in'  => 1,
			'allow_domains'   => '',
			'msg_invalid'     => 'Please enter a valid email address.',
			'msg_blocked'     => 'Please use a different email address.',
			'integrations'    => array( 'registration', 'comments', 'woocommerce', 'cf7', 'wpforms' ),
			'log_enabled'     => 1,
		);
	}

	public static function get( $key = null ) {
		$opts = wp_parse_args( (array) get_option( self::OPT, array() ), self::defaults() );
		return null === $key ? $opts : ( isset( $opts[ $key ] ) ? $opts[ $key ] : null );
	}

	/* ---------- install ---------- */

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'lvev_log';
	}

	public static function activate() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created datetime NOT NULL,
			email_mask varchar(190) NOT NULL DEFAULT '',
			email_hash char(64) NOT NULL DEFAULT '',
			source varchar(40) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT '',
			outcome varchar(30) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY created (created)
		) $charset;" );
		if ( ! wp_next_scheduled( 'lvev_purge_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'lvev_purge_logs' );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( 'lvev_purge_logs' );
	}

	public static function purge_logs() {
		global $wpdb;
		$cut = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$table = esc_sql( self::table() );
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$table}` WHERE created < %s", $cut ) ); // phpcs:ignore WordPress.DB
	}

	/* ---------- helpers ---------- */

	public static function hash( $email ) {
		return hash_hmac( 'sha256', strtolower( $email ), wp_salt( 'auth' ) );
	}

	public static function mask( $email ) {
		$parts = explode( '@', $email, 2 );
		if ( 2 !== count( $parts ) ) {
			return '***';
		}
		return substr( $parts[0], 0, 1 ) . '***@' . $parts[1];
	}

	public static function domain_of( $email ) {
		$p = explode( '@', strtolower( $email ), 2 );
		return isset( $p[1] ) ? $p[1] : '';
	}

	public static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	private static function log( $email, $source, $status, $outcome ) {
		if ( ! self::get( 'log_enabled' ) ) {
			return;
		}
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::table(),
			array(
				'created'    => gmdate( 'Y-m-d H:i:s' ),
				'email_mask' => self::mask( $email ),
				'email_hash' => self::hash( $email ),
				'source'     => substr( $source, 0, 40 ),
				'status'     => substr( $status, 0, 20 ),
				'outcome'    => substr( $outcome, 0, 30 ),
			)
		);
	}

	/* ---------- API ---------- */

	/**
	 * Call the API. Returns array( 'ok' => bool, 'code' => int, 'data' => array ).
	 */
	public static function api( $method, $path, $body = null, $timeout = 6 ) {
		$args = array(
			'method'  => $method,
			'timeout' => $timeout,
			'headers' => array(
				'X-API-Key'    => self::get( 'api_key' ),
				'Content-Type' => 'application/json',
				'User-Agent'   => 'ListVetted-WP/' . LVEV_VERSION,
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( LVEV_API_BASE . $path, $args );
		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'code' => 0, 'data' => array() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		return array( 'ok' => $code >= 200 && $code < 300, 'code' => $code, 'data' => is_array( $data ) ? $data : array() );
	}

	/* ---------- verification ---------- */

	/**
	 * Decide whether to accept an address.
	 *
	 * @return array{allow:bool,message:string,status:string}
	 */
	public static function verify( $email, $source = 'form' ) {
		$email = strtolower( trim( (string) $email ) );
		$ok    = array( 'allow' => true, 'message' => '', 'status' => '' );
		$s     = self::get();

		if ( '' === $email || ! is_email( $email ) || empty( $s['api_key'] ) ) {
			return $ok;
		}
		if ( $s['skip_logged_in'] && is_user_logged_in() ) {
			return $ok;
		}
		$allow = array_filter( array_map( 'trim', preg_split( '/[\s,;]+/', strtolower( (string) $s['allow_domains'] ) ) ) );
		$domain = self::domain_of( $email );
		if ( in_array( $domain, $allow, true ) || in_array( $email, $allow, true ) ) {
			self::log( $email, $source, '', 'allowlisted' );
			return $ok;
		}
		if ( apply_filters( 'lvev_skip_verification', false, $email, $source ) ) {
			return $ok;
		}

		$ckey = 'lvev_' . substr( self::hash( $email ), 0, 40 );
		$res  = get_transient( $ckey );
		$from_cache = is_array( $res );

		if ( ! $from_cache ) {
			// Stop bots from draining credits: cap lookups per visitor.
			$rkey  = 'lvev_rl_' . md5( self::client_ip() );
			$count = (int) get_transient( $rkey );
			if ( $count >= max( 1, (int) $s['rate_limit'] ) ) {
				self::log( $email, $source, '', 'rate_limited' );
				return $ok;
			}
			set_transient( $rkey, $count + 1, 10 * MINUTE_IN_SECONDS );

			$r = self::api( 'POST', '/v1/check', array( 'email' => $email ), max( 2, min( 20, (int) $s['timeout'] ) ) );
			if ( ! $r['ok'] || empty( $r['data']['status'] ) ) {
				// Fail open: a slow or unavailable service must never block a real visitor.
				if ( 402 === $r['code'] ) {
					set_transient( 'lvev_no_credits', 1, HOUR_IN_SECONDS );
				}
				if ( 401 === $r['code'] ) {
					set_transient( 'lvev_bad_key', 1, HOUR_IN_SECONDS );
				}
				self::log( $email, $source, '', 0 === $r['code'] ? 'timeout' : 'api_' . $r['code'] );
				return $ok;
			}
			// Cache only the verdict fields. The email address itself is never stored in the cache.
			$res = array(
				'status'          => sanitize_key( $r['data']['status'] ),
				'typo_suggestion' => isset( $r['data']['typo_suggestion'] ) ? sanitize_text_field( (string) $r['data']['typo_suggestion'] ) : '',
				'disposable'      => ! empty( $r['data']['disposable'] ),
				'role'            => ! empty( $r['data']['role'] ),
				'free'            => ! empty( $r['data']['free'] ),
			);
			$ttl = ( 'unknown' === $res['status'] ) ? DAY_IN_SECONDS : max( 1, (int) $s['cache_days'] ) * DAY_IN_SECONDS;
			set_transient( $ckey, $res, $ttl );
		}
		// Used in memory only, to build the "Did you mean" suggestion.
		$res['email'] = $email;

		$decision = self::decide( $res, $s );
		self::log( $email, $source, (string) $res['status'], ( $from_cache ? 'cached_' : '' ) . ( $decision['allow'] ? 'allowed' : 'blocked' ) );
		return $decision;
	}

	/**
	 * Apply the site's rules to an API result. Pure function: easy to test.
	 */
	public static function decide( $res, $s ) {
		$status = isset( $res['status'] ) ? $res['status'] : '';
		$flag   = function ( $k ) use ( $res ) {
			return ! empty( $res[ $k ] );
		};
		$out = array( 'allow' => true, 'message' => '', 'status' => $status );

		if ( 'invalid' === $status ) {
			$msg = $s['msg_invalid'];
			if ( ! empty( $res['typo_suggestion'] ) && ! empty( $res['email'] ) && false !== strpos( $res['email'], '@' ) ) {
				$local = explode( '@', $res['email'], 2 )[0];
				/* translators: %s: suggested email address */
				$msg .= ' ' . sprintf( __( 'Did you mean %s?', 'listvetted-email-verification' ), $local . '@' . $res['typo_suggestion'] );
			}
			$out['allow']   = false;
			$out['message'] = $msg;
		} elseif ( 'risky' === $status && $s['block_risky'] ) {
			$out['allow'] = false;
		} elseif ( 'unknown' === $status && $s['block_unknown'] ) {
			$out['allow'] = false;
		} elseif ( $s['block_disposable'] && $flag( 'disposable' ) ) {
			$out['allow'] = false;
		} elseif ( $s['block_role'] && $flag( 'role' ) && 'invalid' !== $status ) {
			$out['allow'] = false;
		} elseif ( $s['block_free'] && $flag( 'free' ) ) {
			$out['allow'] = false;
		}
		if ( ! $out['allow'] && '' === $out['message'] ) {
			$out['message'] = $s['msg_blocked'];
		}
		return $out;
	}
}
