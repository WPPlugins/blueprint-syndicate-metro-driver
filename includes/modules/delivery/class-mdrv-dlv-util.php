<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Shared helpers: capabilities, driver identity, rate limiter, URLs, assets. */
class Mdrv_Dlv_Util {
	const APP_UA = 'MetroDriverApp/';

	public static function can( $cap ) { return current_user_can( $cap ); }

	public static function is_active_driver( $uid ) { return (int) $uid > 0 && Mdrv_Caps::is_active_driver( (int) $uid ); }

	public static function in_app() { return Mdrv_Util::is_app_request(); }

	/** WooCommerce is active. The delivery module works on WooCommerce orders: without it nothing of the module runs. */
	public static function wc_ready() { return (bool) apply_filters( 'mdrv_wc_ready', class_exists( 'WooCommerce' ) && function_exists( 'wc_get_order' ) ); }

	public static function ip() { return Mdrv_Util::client_ip(); }

	public static function now() { return time(); }

	/** null = no time clock module; true/false = clocked in/out (filter implemented by the staff module). */
	public static function clocked_in( $uid ) {
		$v = apply_filters( 'mdrv_driver_clocked_in', null, (int) $uid );
		return null === $v ? null : (bool) $v;
	}

	public static function portal_url( $args = array() ) {
		$u = class_exists( 'Mdrv_Connect' ) ? Mdrv_Connect::portal_url() : home_url( '/' . trim( Mdrv_Dlv_Settings::get( 'portal_slug' ), '/' ) . '/' );
		return $args ? add_query_arg( $args, $u ) : $u;
	}

	public static function asset( $rel ) {
		return plugins_url( 'public/' . $rel, MDRV_DLV_ROOT . '/x' );
	}

	/**
	 * Standalone pages (no theme, no wp_head): register our own file and print only that handle, so no other plugin's
	 * scripts or trackers come along. $type 'style' or 'script'; $inline: CSS after the sheet, or JS before the script.
	 */
	public static function print_asset( $type, $handle, $rel, $inline = '' ) {
		if ( 'style' === $type ) {
			wp_register_style( $handle, self::asset( $rel ), array(), self::asset_ver( $rel ) );
			if ( '' !== $inline ) { wp_add_inline_style( $handle, $inline ); }
			wp_styles()->do_items( array( $handle ) );
			return;
		}
		wp_register_script( $handle, self::asset( $rel ), array(), self::asset_ver( $rel ), false );
		if ( '' !== $inline ) { wp_add_inline_script( $handle, $inline, 'before' ); }
		wp_scripts()->do_items( array( $handle ) );
	}

	public static function asset_ver( $rel ) {
		$f = MDRV_DLV_ROOT . '/public/' . $rel;
		return defined( 'MDRV_VERSION' ) ? MDRV_VERSION . '.' . ( file_exists( $f ) ? filemtime( $f ) : 0 ) : ( file_exists( $f ) ? (string) filemtime( $f ) : '1' );
	}

	/** Current request path relative to the site home, no slashes at the ends. */
	public static function request_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // Only its path is read, compared with our own slugs.
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$path = trim( $path, '/' );
		if ( '' !== $home && 0 === strpos( $path, $home ) ) { $path = trim( substr( $path, strlen( $home ) ), '/' ); }
		return rawurldecode( $path );
	}

	public static function no_cache() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the shared constant page caches read
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
	}

	public static function iso( $ts ) { return $ts ? wp_date( 'c', (int) $ts ) : null; }
}

/** Rate limiter: persistent object cache when present, transient fallback. Never fails open. */
class Mdrv_Dlv_Limiter {
	/** @return array{ok:bool,retry:int} */
	public static function hit( $key, $limit, $window ) {
		$k = 'mdrv_rl_' . md5( $key );
		$now = time();
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $k, 0, 'mdrv', $window );
			$n = wp_cache_incr( $k, 1, 'mdrv' );
			if ( false === $n ) { return array( 'ok' => false, 'retry' => $window ); }
		} else {
			$d = get_transient( $k );
			if ( ! is_array( $d ) || $d['exp'] <= $now ) { $d = array( 'n' => 0, 'exp' => $now + $window ); }
			$d['n']++;
			if ( ! set_transient( $k, $d, $window ) && false === get_transient( $k ) ) { return array( 'ok' => false, 'retry' => $window ); }
			$n = $d['n'];
			return array( 'ok' => $n <= $limit, 'retry' => max( 1, $d['exp'] - $now ) );
		}
		return array( 'ok' => $n <= $limit, 'retry' => $window );
	}

	/** Count without blocking (for failure counters). Returns current count after increment. */
	public static function count( $key, $window ) {
		$k = 'mdrv_rc_' . md5( $key );
		$n = (int) get_transient( $k ) + 1;
		set_transient( $k, $n, $window );
		return $n;
	}

	public static function current( $key ) { return (int) get_transient( 'mdrv_rc_' . md5( $key ) ); }
	public static function reset( $key ) { delete_transient( 'mdrv_rc_' . md5( $key ) ); }
}
