<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
defined( 'ABSPATH' ) || exit;

/** Client IP: CF-Connecting-IP is trusted only when REMOTE_ADDR is a published Cloudflare range. */
class Mdrv_Dlv_Net {
	public static $cf = array(
		'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
		'190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
		'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
		'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
	);

	public static function in_cidr( $ip, $cidr ) {
		list( $net, $bits ) = explode( '/', $cidr ); $bits = (int) $bits;
		$a = @inet_pton( $ip ); $b = @inet_pton( $net );
		if ( false === $a || false === $b || strlen( $a ) !== strlen( $b ) ) { return false; }
		$bytes = intdiv( $bits, 8 ); $rem = $bits % 8;
		if ( $bytes && 0 !== strncmp( $a, $b, $bytes ) ) { return false; }
		if ( $rem ) { $mask = ( 0xFF << ( 8 - $rem ) ) & 0xFF; if ( ( ord( $a[ $bytes ] ) & $mask ) !== ( ord( $b[ $bytes ] ) & $mask ) ) { return false; } }
		return true;
	}

	public static function is_cloudflare( $ip ) {
		foreach ( self::$cf as $c ) { if ( self::in_cidr( $ip, $c ) ) { return true; } }
		return false;
	}

	/** $server = $_SERVER-like array. */
	public static function client_ip( array $server ) {
		$remote = isset( $server['REMOTE_ADDR'] ) ? (string) $server['REMOTE_ADDR'] : '';
		if ( isset( $server['HTTP_CF_CONNECTING_IP'] ) && self::is_cloudflare( $remote ) ) {
			$cf = trim( (string) $server['HTTP_CF_CONNECTING_IP'] );
			if ( false !== filter_var( $cf, FILTER_VALIDATE_IP ) ) { return $cf; }
		}
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}
}
