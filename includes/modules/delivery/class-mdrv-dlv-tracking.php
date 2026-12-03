<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** GPS ingest, storage and retention. */
class Mdrv_Dlv_Tracking {
	public static function current_fix( $uid ) {
		$f = get_user_meta( (int) $uid, 'mdrv_current_fix', true );
		return ( is_array( $f ) && isset( $f['lat'], $f['lng'], $f['ts'] ) ) ? $f : null;
	}

	/**
	 * Ingest points. @param array $body decoded JSON (one point, a list, or {points:[...]})
	 * @param string $source 'app' or 'web'
	 * @return array|WP_Error
	 */
	public static function ingest( $uid, $body, $source ) {
		$uid = (int) $uid;
		if ( class_exists( 'Mdrv_Auth' ) && Mdrv_Dlv_Util::is_active_driver( $uid ) && ! Mdrv_Auth::tracks_gps( $uid ) ) { // On a dispatch or bagger punch: nothing is stored.
			return array( 'accepted' => 0, 'rejected' => array( array( 'index' => 0, 'reason' => 'not_tracked' ) ), 'stop_tracking' => true, 'clocked_in' => false, 'out_for_delivery' => false, 'next_interval_s' => max( 1, (int) Mdrv_Dlv_Settings::get( 'gps_minutes' ) ) * 60, 'server_time' => Mdrv_Dlv_Util::iso( time() ) );
		}
		$points = ( is_array( $body ) && isset( $body['points'] ) && is_array( $body['points'] ) ) ? $body['points'] : ( ( is_array( $body ) && isset( $body['lat'] ) ) ? array( $body ) : ( is_array( $body ) ? $body : array() ) );
		$points = array_values( $points );
		if ( count( $points ) > Mdrv_Dlv_Gps::MAX_BATCH ) { return new WP_Error( 'mdrv_batch_too_large', 'Send at most 50 points.', array( 'status' => 413 ) ); }
		$now = time(); $cur = self::current_fix( $uid ); $accepted = 0; $rejected = array(); $flagged_n = 0;
		$in_app = Mdrv_Dlv_Util::in_app();
		if ( 'web' === $source && $in_app ) { // browser GPS inside the app is ignored and counted
			update_option( 'mdrv_dlv_web_ignored', (int) get_option( 'mdrv_dlv_web_ignored', 0 ) + 1, false );
			return self::reply( $uid, 0, array( array( 'index' => 0, 'reason' => 'web_gps_ignored' ) ) );
		}
		if ( 'web' === $source ) {
			$gap = (int) Mdrv_Dlv_Settings::get( 'portal_gps_s' ) - 5;
			if ( $cur && 'web' === ( isset( $cur['source'] ) ? $cur['source'] : '' ) && $now - (int) $cur['ts'] < $gap ) { return self::reply( $uid, 0, array( array( 'index' => 0, 'reason' => 'too_soon' ) ) ); }
		}
		global $wpdb;
		$tbl = $wpdb->prefix . 'mdrv_tracking'; $ftbl = $wpdb->prefix . 'mdrv_tracking_flagged';
		$latest = $cur ? (int) $cur['ts'] : null;
		$cad = max( 1, (int) Mdrv_Dlv_Settings::get( 'gps_minutes' ) ) * 60;
		foreach ( $points as $i => $p ) {
			$v = Mdrv_Dlv_Gps::validate( $p, $now, $latest );
			if ( ! $v['ok'] ) { $rejected[] = array( 'index' => $i, 'reason' => $v['reason'] ); continue; }
			$pt = $v['point']; $cls = Mdrv_Dlv_Gps::classify( $pt, $cur );
			if ( 'jump' === $cls ) {
				$aside = get_user_meta( $uid, 'mdrv_jump_aside', true ); $aside = is_array( $aside ) ? $aside : array();
				if ( Mdrv_Dlv_Gps::jump_confirmed( $pt, $aside ) ) { $cls = 'ok'; delete_user_meta( $uid, 'mdrv_jump_aside' ); }
				else {
					$aside[] = array( 'lat' => $pt['lat'], 'lng' => $pt['lng'], 'ts' => $pt['ts'] ); update_user_meta( $uid, 'mdrv_jump_aside', array_slice( $aside, -5 ) );
					if ( $flagged_n++ < 10 ) { $wpdb->insert( $ftbl, array( 'driver_id' => $uid, 'lat' => $pt['lat'], 'lng' => $pt['lng'], 'device_time' => Mdrv_Dlv_Schema::utc( $pt['ts'] ), 'received_at' => Mdrv_Dlv_Schema::utc( $now ), 'accuracy_m' => $pt['accuracy'], 'reason' => 'jump' ) ); }
					$latest = $pt['ts']; $rejected[] = array( 'index' => $i, 'reason' => 'jump' ); continue;
				}
			}
			if ( 'out_of_order' === $cls ) {
				if ( $flagged_n++ < 10 ) { $wpdb->insert( $ftbl, array( 'driver_id' => $uid, 'lat' => $pt['lat'], 'lng' => $pt['lng'], 'device_time' => Mdrv_Dlv_Schema::utc( $pt['ts'] ), 'received_at' => Mdrv_Dlv_Schema::utc( $now ), 'accuracy_m' => $pt['accuracy'], 'reason' => 'out_of_order' ) ); }
				$rejected[] = array( 'index' => $i, 'reason' => 'out_of_order' ); continue;
			}
			$flag = 'low_accuracy' === $cls ? 'low_accuracy' : '';
			$wpdb->insert( $tbl, array(
				'driver_id' => $uid, 'lat' => $pt['lat'], 'lng' => $pt['lng'], 'device_time' => Mdrv_Dlv_Schema::utc( $pt['ts'] ), 'received_at' => Mdrv_Dlv_Schema::utc( $now ),
				'accuracy_m' => $pt['accuracy'], 'speed_ms' => $pt['speed'], 'heading_deg' => $pt['heading'], 'battery_pct' => $pt['battery'], 'charging' => $pt['charging'],
				'source' => 'web' === $source ? 'web' : 'app', 'flag' => $flag,
			) );
			$accepted++; $latest = $pt['ts'];
			if ( Mdrv_Dlv_Gps::replaces_current( $pt, $cur, $cad ) ) {
				$cur = array( 'lat' => $pt['lat'], 'lng' => $pt['lng'], 'ts' => $pt['ts'], 'accuracy' => $pt['accuracy'], 'speed' => $pt['speed'], 'heading' => $pt['heading'], 'battery' => $pt['battery'], 'charging' => $pt['charging'], 'source' => 'web' === $source ? 'web' : 'app', 'flag' => $flag );
				update_user_meta( $uid, 'mdrv_current_fix', $cur );
			}
		}
		if ( $accepted ) {
			update_user_meta( $uid, 'mdrv_last_received', $now );
			do_action( 'mdrv_fix_accepted', $uid ); // Add-ons refresh delivery times from the new fix.
		}
		return self::reply( $uid, $accepted, $rejected );
	}

	/** Reply the app reads: cadence decided by the server. */
	public static function reply( $uid, $accepted, array $rejected ) {
		$s = Mdrv_Dlv_Settings::all(); $stops = Mdrv_Dlv_Routing::stops( $uid ); $clock = Mdrv_Dlv_Util::clocked_in( $uid );
		$dist = null;
		if ( $stops && ( $g = Mdrv_Dlv_Orders::geo( $stops[0] ) ) && ( $f = self::current_fix( $uid ) ) ) { $dist = Mdrv_Dlv_Route_Planner::distance_m( $f['lat'], $f['lng'], $g['lat'], $g['lng'] ); }
		$tog = '0' !== (string) get_user_meta( $uid, Mdrv_Keys::U_TRACKING, true );
		return array(
			'accepted' => (int) $accepted, 'rejected' => $rejected,
			'stop_tracking' => Mdrv_Dlv_Gps::stop_tracking( count( $stops ), $clock, $tog ),
			'clocked_in' => $clock, 'out_for_delivery' => count( $stops ) > 0,
			'next_interval_s' => Mdrv_Dlv_Gps::next_interval( $s, $dist ), 'server_time' => Mdrv_Dlv_Util::iso( time() ),
		);
	}

	/** Daily retention in 5,000-row batches; continues with a one-off event if a run exceeds 20 s. */
	public static function retention() {
		global $wpdb;
		$days = max( 1, (int) Mdrv_Dlv_Settings::get( 'retention_days' ) ); $cut = Mdrv_Dlv_Schema::utc( time() - $days * DAY_IN_SECONDS );
		$t0 = microtime( true ); $more = false;
		foreach ( array( 'mdrv_tracking', 'mdrv_tracking_flagged' ) as $t ) {
			do {
				$n = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}$t WHERE received_at < %s LIMIT 5000", $cut ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own two table names
				if ( 5000 === $n && microtime( true ) - $t0 > 20 ) { $more = true; break 2; }
			} while ( 5000 === $n );
		}
		if ( $more && ! wp_next_scheduled( 'mdrv_gps_retention_continue' ) ) { wp_schedule_single_event( time() + 60, 'mdrv_gps_retention_continue' ); }
	}

	public static function trail( $uid, $minutes = 30 ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT lat,lng,device_time FROM {$wpdb->prefix}mdrv_tracking WHERE driver_id = %d AND device_time >= %s ORDER BY device_time DESC LIMIT 500", $uid, Mdrv_Dlv_Schema::utc( time() - $minutes * 60 ) ) );
		return array_map( function ( $r ) { return array( (float) $r->lat, (float) $r->lng ); }, array_reverse( (array) $rows ) );
	}
}
