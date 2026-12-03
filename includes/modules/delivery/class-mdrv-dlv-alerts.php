<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * "Route finished" popup for dispatch, from the stored finish (mdrv_route_done): stored data only, no Google.
 * Alert key = "<driver id>-<finish unix time>" (integers only). Every key, posted or generated, goes through norm() before it is
 * compared or stored, so a padded or zero-padded key closes the same alert. The X is saved per staff member in user meta.
 */
class Mdrv_Dlv_Alerts {
	const TTL = 10800;
	const META = 'mdrv_finish_closed_k'; // one user meta row per closed key: closes never overwrite each other

	public static function init() {
		if ( Mdrv_Migrator::legacy_plugin_active() ) { return; } // Parallel run: dispatch works in the vendor screens; no polling, no popups there.
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** One normaliser for both sides. '' = not a key. */
	public static function norm( $k ) {
		return ( is_scalar( $k ) && preg_match( '/^\s*0*(\d{1,10})-0*(\d{9,11})\s*$/', (string) $k, $m ) ) ? ( (int) $m[1] ) . '-' . ( (int) $m[2] ) : '';
	}

	private static function ts( $key ) { $p = explode( '-', $key ); return isset( $p[1] ) ? (int) $p[1] : 0; }

	/** Every live alert (not yet 3 hours old), whoever closed it. */
	private static function all( $now ) {
		$out = array();
		foreach ( Mdrv_Dlv_Dispatch::active_drivers() as $u ) {
			$uid = (int) $u->ID; $d = get_user_meta( $uid, 'mdrv_route_done', true );
			if ( ! is_array( $d ) || empty( $d['at'] ) || $now - (int) $d['at'] >= self::TTL || Mdrv_Dlv_Routing::stops( $uid ) ) { continue; }
			$at = (int) $d['at']; $name = '' !== $u->display_name ? $u->display_name : 'A driver';
			$text = sprintf( '%s finished the route at %s.', $name, wp_date( 'g:ia', $at ) );
			if ( isset( $d['back_s'] ) && null !== $d['back_s'] ) { $text = sprintf( '%s finished the route at %s. About %d min back to the office, should arrive around %s.', $name, wp_date( 'g:ia', $at ), max( 1, (int) round( $d['back_s'] / 60 ) ), wp_date( 'g:ia', $at + (int) $d['back_s'] ) ); }
			$out[ self::norm( $uid . '-' . $at ) ] = array( 'key' => self::norm( $uid . '-' . $at ), 'text' => $text, 'finished_ts' => $at );
		}
		return $out;
	}

	/** Keys this staff member closed. Rows that are not keys, or are 3 hours old, are deleted one by one (no read-modify-write of a list). */
	private static function closed( $staff, $now ) {
		$keep = array();
		foreach ( (array) get_user_meta( (int) $staff, self::META, false ) as $row ) {
			$k = self::norm( $row );
			if ( '' !== $k && $now - self::ts( $k ) < self::TTL ) { $keep[ $k ] = $k; } else { delete_user_meta( (int) $staff, self::META, $row ); }
		}
		return array_values( $keep );
	}

	/** Alerts this staff member has not closed. */
	public static function feed( $staff, $now = null ) {
		$now = null === $now ? time() : (int) $now; $closed = self::closed( $staff, $now );
		return array_values( array_filter( self::all( $now ), function ( $a ) use ( $closed ) { return ! in_array( $a['key'], $closed, true ); } ) );
	}

	/** Close one alert for this staff member only. False (and nothing stored) when the key is not a live alert. */
	public static function close( $staff, $raw, $now = null ) {
		$now = null === $now ? time() : (int) $now; $k = self::norm( $raw ); $all = self::all( $now );
		if ( '' === $k || ! isset( $all[ $k ] ) ) { return false; }
		if ( ! in_array( $k, self::closed( $staff, $now ), true ) ) { add_user_meta( (int) $staff, self::META, $k ); }
		return true;
	}

	/** Not inside the "View details" popup of the Plugins screen (a small frame of its own). */
	public static function show_on( $hook, $tab ) {
		return ! ( 'plugin-install.php' === $hook && 'plugin-information' === $tab );
	}

	/** The popup script on every wp-admin page, for dispatch users only. */
	public static function assets( $hook = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check
		if ( ! current_user_can( Mdrv_Caps::DISPATCH ) || ! self::show_on( $hook, isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '' ) ) { return; }
		wp_enqueue_style( 'mdrv-alerts', Mdrv_Dlv_Util::asset( 'css/mdrv-alerts.css' ), array(), Mdrv_Dlv_Util::asset_ver( 'css/mdrv-alerts.css' ) );
		wp_enqueue_script( 'mdrv-live-core', Mdrv_Dlv_Util::asset( 'js/mdrv-live-core.js' ), array(), Mdrv_Dlv_Util::asset_ver( 'js/mdrv-live-core.js' ), true );
		wp_enqueue_script( 'mdrv-alerts', Mdrv_Dlv_Util::asset( 'js/mdrv-alerts.js' ), array( 'mdrv-live-core' ), Mdrv_Dlv_Util::asset_ver( 'js/mdrv-alerts.js' ), true );
		wp_localize_script( 'mdrv-alerts', 'MdrvAlerts', array( 'root' => esc_url_raw( rest_url( 'metro-driver/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'ajax' => admin_url( 'admin-ajax.php' ), 'poll' => 20 ) );
	}
}
