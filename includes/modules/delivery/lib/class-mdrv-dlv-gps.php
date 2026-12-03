<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
defined( 'ABSPATH' ) || exit;

/** Pure GPS point validation, quality filter and cadence. */
class Mdrv_Dlv_Gps {
	const MAX_BATCH = 50;

	/** Unix seconds from seconds, milliseconds or ISO 8601. Null when unusable. */
	public static function parse_ts( $v ) {
		if ( is_numeric( $v ) ) { $n = (float) $v; return (int) ( $n > 1e11 ? floor( $n / 1000 ) : floor( $n ) ); }
		if ( is_string( $v ) && '' !== $v ) { $t = strtotime( $v ); return false === $t ? null : (int) $t; }
		return null;
	}

	/**
	 * Validate one point. $latest_ts = timestamp of the driver's newest stored (or earlier in this batch) fix.
	 * @return array{ok:bool,reason:string,point:array|null}
	 */
	public static function validate( $p, $now, $latest_ts ) {
		$bad = function ( $r ) { return array( 'ok' => false, 'reason' => $r, 'point' => null ); };
		if ( ! is_array( $p ) || ! isset( $p['lat'], $p['lng'] ) || ! is_numeric( $p['lat'] ) || ! is_numeric( $p['lng'] ) ) { return $bad( 'bad_coordinates' ); }
		$lat = (float) $p['lat']; $lng = (float) $p['lng'];
		if ( $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180 || ( 0.0 === $lat && 0.0 === $lng ) ) { return $bad( 'bad_coordinates' ); }
		$ts = isset( $p['timestamp'] ) ? self::parse_ts( $p['timestamp'] ) : null;
		if ( null === $ts || $ts <= 0 ) { return $bad( 'missing_timestamp' ); }
		if ( $ts > $now + 120 ) { return $bad( 'future' ); }
		if ( $ts < $now - 6 * 3600 ) { return $bad( 'too_old' ); }
		$acc = ( isset( $p['accuracy'] ) && is_numeric( $p['accuracy'] ) ) ? max( 0.0, (float) $p['accuracy'] ) : null;
		if ( null !== $acc && $acc > 500 ) { return $bad( 'accuracy_too_low' ); }
		if ( null !== $latest_ts ) {
			if ( $ts <= $latest_ts ) { return $bad( 'not_newer' ); }
			if ( $ts - $latest_ts < 3 ) { return $bad( 'too_soon' ); }
		}
		$bat = null;
		if ( isset( $p['battery'] ) && is_numeric( $p['battery'] ) ) { $b = (float) $p['battery']; $bat = (int) round( min( 100, max( 0, $b <= 1 ? $b * 100 : $b ) ) ); }
		return array( 'ok' => true, 'reason' => '', 'point' => array(
			'lat' => $lat, 'lng' => $lng, 'ts' => $ts, 'accuracy' => $acc,
			'speed' => ( isset( $p['speed'] ) && is_numeric( $p['speed'] ) ) ? (float) $p['speed'] : null,
			'heading' => ( isset( $p['heading'] ) && is_numeric( $p['heading'] ) ) ? (float) $p['heading'] : null,
			'battery' => $bat, 'charging' => ! empty( $p['charging'] ) ? 1 : 0,
		) );
	}

	/**
	 * Quality class against the current fix (array lat,lng,ts,accuracy) or null.
	 * 'ok' | 'low_accuracy' (kept, may not replace) | 'jump' (kept aside) | 'out_of_order'.
	 */
	public static function classify( array $pt, $cur ) {
		if ( $cur ) {
			if ( $pt['ts'] < $cur['ts'] ) { return 'out_of_order'; }
			$dt = max( 1, $pt['ts'] - $cur['ts'] );
			$v = Mdrv_Dlv_Route_Planner::distance_m( $cur['lat'], $cur['lng'], $pt['lat'], $pt['lng'] ) / $dt * 3.6;
			if ( $v > 130 ) { return 'jump'; }
		}
		if ( null !== $pt['accuracy'] && $pt['accuracy'] > 50 ) { return 'low_accuracy'; }
		return 'ok';
	}

	/** A low-accuracy fix does not replace a precise one younger than 2x cadence. */
	public static function replaces_current( array $pt, $cur, $cadence_s ) {
		if ( ! $cur ) { return true; }
		$cur_precise = ( null === $cur['accuracy'] || $cur['accuracy'] <= 50 );
		if ( null !== $pt['accuracy'] && $pt['accuracy'] > 50 && $cur_precise && ( $pt['ts'] - $cur['ts'] ) < 2 * $cadence_s ) { return false; }
		return true;
	}

	/** A jump is confirmed when at least two earlier set-aside jump points sit within 300 m of the new point. */
	public static function jump_confirmed( array $pt, array $aside ) {
		$n = 0;
		foreach ( $aside as $a ) { if ( Mdrv_Dlv_Route_Planner::distance_m( $a['lat'], $a['lng'], $pt['lat'], $pt['lng'] ) <= 300 ) { $n++; } }
		return $n >= 2;
	}

	/** Seconds until the next routine fix. Final approach: next stop within D metres -> S seconds. */
	public static function next_interval( array $s, $dist_to_next_m ) {
		$routine = max( 1, min( 10, (int) $s['gps_minutes'] ) ) * 60;
		if ( ! empty( $s['final_on'] ) && null !== $dist_to_next_m && $dist_to_next_m <= max( 300, min( 3000, (int) $s['final_distance'] ) ) ) {
			return max( 30, min( 180, (int) $s['final_interval'] ) );
		}
		return $routine;
	}

	/** stop_tracking is true only when no order is out AND the driver is clocked out (no time clock: tracking toggle off). */
	public static function stop_tracking( $out_count, $clocked_in, $toggle_on ) {
		if ( $out_count > 0 ) { return false; }
		if ( null === $clocked_in ) { return ! $toggle_on; }
		return ! $clocked_in;
	}
}
