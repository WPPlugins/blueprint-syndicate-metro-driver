<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Shared helpers: client IP, rate limiter, time, app detection.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Util {

	/** Published Cloudflare ranges. */
	public static $cf_ranges = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
		'108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
		'162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
		'2a06:98c0::/29', '2c0f:f248::/32',
	);

	/** True when $ip is inside $cidr (v4 or v6). */
	public static function ip_in_cidr( $ip, $cidr ) {
		if ( false === strpos( $cidr, '/' ) ) {
			return false;
		}
		list( $net, $bits ) = explode( '/', $cidr, 2 );
		$a = @inet_pton( $ip );
		$b = @inet_pton( $net );
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) {
			return false;
		}
		$bits  = (int) $bits;
		$bytes = intdiv( $bits, 8 );
		if ( $bytes && substr( $a, 0, $bytes ) !== substr( $b, 0, $bytes ) ) {
			return false;
		}
		$rem = $bits % 8;
		if ( $rem ) {
			$mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF;
			if ( ( ord( $a[ $bytes ] ) & $mask ) !== ( ord( $b[ $bytes ] ) & $mask ) ) {
				return false;
			}
		}
		return true;
	}

	public static function is_cloudflare_ip( $ip ) {
		foreach ( self::$cf_ranges as $range ) {
			if ( self::ip_in_cidr( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/** The one client-IP helper. CF-Connecting-IP counts only when REMOTE_ADDR is a Cloudflare range. */
	public static function client_ip( $server = null ) {
		$server = null === $server ? $_SERVER : $server;
		$remote = isset( $server['REMOTE_ADDR'] ) ? (string) $server['REMOTE_ADDR'] : '';
		if ( '' !== $remote && ! empty( $server['HTTP_CF_CONNECTING_IP'] ) && self::is_cloudflare_ip( $remote ) ) {
			$cf = trim( (string) $server['HTTP_CF_CONNECTING_IP'] );
			if ( false !== filter_var( $cf, FILTER_VALIDATE_IP ) ) {
				return $cf;
			}
		}
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}

	/**
	 * Count one hit against a limit. Returns true when the hit is allowed.
	 * Object cache when present, transient fallback. If storage cannot count, it denies (never fails open).
	 */
	public static function rate_hit( $key, $limit, $window ) {
		$key = 'mdrv_rl_' . md5( $key );
		// The window lives in the value. An object cache may drop the expiry on increment, which locked drivers out for good (2026-11-08).
		$row = get_transient( $key );
		$now = time();
		if ( ! is_array( $row ) || $row[1] <= $now ) {
			$row = array( 0, $now + $window );
		}
		$row[0]++;
		set_transient( $key, $row, max( 1, $row[1] - $now ) );
		$check = get_transient( $key );
		if ( ! is_array( $check ) ) {
			return false; // Could not store the counter.
		}
		return $row[0] <= $limit;
	}

	/** Read the count without counting (for failure counters). */
	public static function rate_count( $key ) {
		$key = 'mdrv_rl_' . md5( $key );
		$row = get_transient( $key );
		return ( is_array( $row ) && $row[1] > time() ) ? (int) $row[0] : 0;
	}

	public static function now_utc() {
		return gmdate( 'Y-m-d H:i:s' );
	}

	/** Site-local 'Y-m-d H:i:s' to UTC 'Y-m-d H:i:s' ('' when unparsable). */
	public static function local_to_utc( $local ) {
		$local = trim( (string) $local );
		if ( '' === $local || false === strtotime( $local ) ) {
			return '';
		}
		return function_exists( 'get_gmt_from_date' ) ? get_gmt_from_date( $local ) : $local;
	}

	/** True when the request comes from the Metro Driver app (or the old app while compat is on). */
	public static function is_app_request( $ua = null ) {
		$ua = null === $ua ? ( isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '' ) : $ua;
		if ( false !== strpos( $ua, 'MetroDriverApp/' ) ) {
			return true;
		}
		return (bool) apply_filters( 'mdrv_is_app_ua', false, $ua ); // An add-on may accept another app.
	}

	/** Query args that tell the app its web session ended. The approved store app reads only the old flag name. */
	public static function app_flags( $flag ) {
		$a = array( 'mdrv_app' => $flag );
		return (array) apply_filters( 'mdrv_app_flags', $a, $flag );
	}

	/** True if a plugin file path (dir/file.php) is in the fresh active list (site or network). */
	public static function active_plugins() {
		$list = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$list = array_merge( $list, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return $list;
	}

	public static function is_plugin_active_fresh( $file ) {
		return in_array( plugin_basename( $file ), self::active_plugins(), true );
	}

	/** Plain-text clean for anything shown to others. */
	public static function clean_text( $s, $max = 200 ) {
		$s = wp_strip_all_tags( (string) $s );
		$s = preg_replace( '#https?://\S+#i', '', $s );
		return mb_substr( trim( preg_replace( '/\s+/', ' ', $s ) ), 0, $max );
	}

	/** Meta that should be an array: '' (absent) becomes array(). */
	public static function arr( $v ) {
		return is_array( $v ) ? $v : array();
	}

	public static function sha256( $s ) {
		return hash( 'sha256', (string) $s );
	}

	public static function random( $bytes = 32 ) {
		return bin2hex( random_bytes( $bytes ) );
	}
}
