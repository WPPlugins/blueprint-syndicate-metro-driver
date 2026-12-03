<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * A driver's out-for-delivery stops, the navigation app choice, and the "route finished" record dispatch sees.
 */
class Mdrv_Dlv_Routing {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }

	/** @return array|null [lat,lng] server side only. */
	public static function office() {
		$o = apply_filters( 'mdrv_office_location', null );
		return ( is_array( $o ) && isset( $o[0], $o[1] ) && is_numeric( $o[0] ) && is_numeric( $o[1] ) ) ? array( (float) $o[0], (float) $o[1] ) : null;
	}

	public static function enabled() { return (bool) Mdrv_Dlv_Settings::get( 'routing' ) && Mdrv_Features::on( 'routing' ); } // Pro: route planning

	public static function prefs( $uid ) {
		$p = get_user_meta( (int) $uid, Mdrv_Keys::U_ROUTE_PREFS, true );
		$p = is_array( $p ) ? $p : array();
		$veh = isset( $p['vehicle'] ) ? Mdrv_Dlv_Route_Planner::vehicle( $p['vehicle'] )['key'] : 'car';
		return array(
			'vehicle' => $veh,
			'nav' => ( isset( $p['nav'] ) && in_array( $p['nav'], array( 'google', 'waze' ), true ) ) ? $p['nav'] : (string) Mdrv_Dlv_Settings::get( 'default_nav' ),
		);
	}

	/** Vehicle and nav app only. Old clients may still send avoid_tolls: it is ignored. A running route is never re-planned by a prefs change. */
	public static function set_prefs( $uid, array $in ) {
		$cur = self::prefs( $uid );
		if ( isset( $in['vehicle'] ) ) { $cur['vehicle'] = Mdrv_Dlv_Route_Planner::vehicle( $in['vehicle'] )['key']; }
		if ( isset( $in['nav'] ) && in_array( $in['nav'], array( 'google', 'waze' ), true ) ) { $cur['nav'] = $in['nav']; }
		update_user_meta( (int) $uid, Mdrv_Keys::U_ROUTE_PREFS, array( 'vehicle' => $cur['vehicle'], 'nav' => $cur['nav'] ) );
		return $cur;
	}

	/** Out orders in route order. */
	public static function stops( $uid ) { return Mdrv_Dlv_Orders::list_for( $uid, 'out', 100 ); }

	public static function fix( $uid ) {
		$f = get_user_meta( (int) $uid, 'mdrv_current_fix', true );
		return ( is_array( $f ) && isset( $f['lat'], $f['lng'], $f['ts'] ) ) ? $f : null;
	}

	/**
	 * Called whenever the driver's out-order set changes. $done_id = the stop the driver just delivered or failed (0 otherwise);
	 * $from_office = the out-for-delivery action (the only place that may geocode).
	 * The route is planned once; only an order added mid-route plans again. Everything else works from the stored plan.
	 */
	public static function on_stops_changed( $uid, $from_office = false, $done_id = 0 ) {
		$stops = self::stops( $uid );
		if ( ! $stops ) { self::finish( $uid, (int) $done_id ); return; }
		delete_user_meta( (int) $uid, 'mdrv_route_done' );
		$raw = self::raw( $uid );
		if ( $raw && ! empty( $raw['finished_at'] ) ) { delete_user_meta( (int) $uid, 'mdrv_route_state' ); } // a finished route is no plan for the next trip
		if ( $from_office ) { foreach ( $stops as $o ) { self::coords( $o, true ); } } // geocode here only (cached per address), never from a GPS post or a removal
		do_action( 'mdrv_route_plan', $uid, $stops, (bool) $from_office, (int) $done_id ); // A route planning add-on plans here.
		self::touch( $uid, $stops );
		do_action( 'mdrv_route_touched', $uid ); // ...and refreshes delivery times here.
	}

	/** Stored coordinates of an order; only the out-for-delivery build may geocode. */
	public static function coords( $order, $geocode = false ) {
		$g = $geocode ? Mdrv_Dlv_Orders::ensure_geo( $order ) : Mdrv_Dlv_Orders::geo( $order );
		return $g ? array( (float) $g['lat'], (float) $g['lng'] ) : null;
	}

	/** Any stored route state (also the minimal one written when there is no matrix). */
	public static function raw( $uid ) {
		$st = get_user_meta( (int) $uid, 'mdrv_route_state', true );
		return ( is_array( $st ) && isset( $st['route_ids'] ) ) ? $st : null;
	}

	/** The plan proper: needs the matrix. */
	public static function state( $uid ) {
		$st = self::raw( $uid );
		return ( $st && ! empty( $st['ids'] ) && isset( $st['m'], $st['anchor'] ) ) ? $st : null;
	}

	/** Keep route_ids (every stop of this route) current, and write a minimal state when there is none (routing off, no coordinates). No Google. */
	public static function touch( $uid, array $stops ) {
		$ids = array_map( function ( $o ) { return $o->get_id(); }, $stops ); $st = self::raw( $uid );
		if ( ! $st ) {
			update_user_meta( (int) $uid, 'mdrv_route_state', array( 'route_ids' => $ids, 'ids' => array(), 'skipped' => array(), 'm' => array(), 'best' => array(), 'planned_at' => time(), 'vehicle' => self::prefs( $uid )['vehicle'], 'anchor' => array( 'ts' => time(), 'node' => null ) ) );
		} elseif ( array_diff( $ids, $st['route_ids'] ) ) { $st['route_ids'] = array_values( array_unique( array_merge( $st['route_ids'], $ids ) ) ); update_user_meta( (int) $uid, 'mdrv_route_state', $st ); }
	}

	private static $tokens = array();

	/**
	 * Atomic lock: INSERT IGNORE of one options row (exactly one row affected = ours), valued "<time>:<random token>".
	 * A lock older than 30 s is stale and is taken over by a conditional UPDATE on the exact old value, so two takers cannot both win.
	 */
	public static function lock( $name ) {
		global $wpdb; $k = 'mdrv_lock_' . $name; $val = time() . ':' . bin2hex( random_bytes( 8 ) );
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $k, $val ) ) ) { self::$tokens[ $name ] = $val; return true; }
		$old = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $k ) );
		if ( '' !== $old && time() - (int) $old > 30 && 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $val, $k, $old ) ) ) { self::$tokens[ $name ] = $val; return true; }
		return false;
	}
	/** Deletes only the lock this request took (a lock someone else took over stays). */
	public static function unlock( $name ) {
		global $wpdb;
		if ( isset( self::$tokens[ $name ] ) ) { $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", 'mdrv_lock_' . $name, self::$tokens[ $name ] ) ); unset( self::$tokens[ $name ] ); }
	}
	/** The driver's finish / redelivery lock: a redelivery and a "route finished" decision never interleave. */
	public static function lock_driver( $uid ) { return self::lock( 'fin_' . (int) $uid ); }
	public static function unlock_driver( $uid ) { self::unlock( 'fin_' . (int) $uid ); }

	/** The last stop left: mark the route finished (the plan stays for a redelivery) and, for a real finish, make the return time. */
	public static function finish( $uid, $done_id ) {
		for ( $i = 0; $i < 3 && ! ( $got = self::lock_driver( $uid ) ); $i++ ) { usleep( 50000 ); }
		if ( empty( $got ) ) { update_user_meta( (int) $uid, 'mdrv_finish_pending', (int) $done_id ); return; } // settle() or the cron records it
		try {
			if ( self::stops( $uid ) ) { return; } // read again under the lock: a redelivery put a stop out, so this is not a finish
			$st = self::raw( $uid );
			if ( $st ) {
				$n = ( $done_id && ! empty( $st['ids'] ) ) ? array_search( $done_id, $st['ids'], true ) : false;
				if ( false !== $n ) { $st['anchor'] = array( 'ts' => time(), 'node' => $n + 1 ); } elseif ( $done_id ) { $st['anchor'] = array( 'ts' => time(), 'node' => null ); }
				$st['finished_at'] = time(); if ( empty( $st['first_finished_at'] ) ) { $st['first_finished_at'] = time(); }
				update_user_meta( (int) $uid, 'mdrv_route_state', $st );
			}
			delete_user_meta( (int) $uid, 'mdrv_finish_pending' );
			if ( $done_id ) { self::on_route_finished( $uid ); }
		} finally { self::unlock_driver( $uid ); }
	}

	/** A finish that lost the lock is recorded here: no out stops, no finish recorded yet. Called after every redelivery attempt and by the cron. */
	public static function settle( $uid ) {
		$st = self::raw( $uid );
		if ( $st && empty( $st['finished_at'] ) && ! self::stops( $uid ) ) { self::finish( $uid, (int) get_user_meta( (int) $uid, 'mdrv_finish_pending', true ) ); }
	}

	const REDELIVER_S = 10800; // a failed stop can come back for 3 hours after the route finished

	/** Why a failed stop cannot be delivered again, as array(code, message), or null when it can. Only the route's own ids and the 3 hour limit count: nothing about where the office is. */
	public static function redeliver_refusal( $uid, $id ) {
		$st = self::raw( $uid );
		if ( ! $st || ! in_array( (int) $id, $st['route_ids'], true ) ) { return array( 'mdrv_not_in_route', 'This order is not part of your current route.' ); }
		if ( ! empty( $st['first_finished_at'] ) && time() - (int) $st['first_finished_at'] >= self::REDELIVER_S ) { return array( 'mdrv_route_over', 'Your route ended more than 3 hours ago. Ask dispatch to send this order out again.' ); }
		return null;
	}

	/** The order is out again: queue it last (sort beyond every stop) and, on a finished route, re-open it. The first leg is priced from the GPS fix, no Google. */
	public static function reopen( $uid, $order ) {
		$order->update_meta_data( 'mdrv_route_sort', 100000 ); $order->save_meta_data();
		do_action( 'mdrv_order_meta_written', $order->get_id(), Mdrv_Keys::O_SORT, 100000 );
		$st = self::raw( $uid );
		if ( $st && ! empty( $st['finished_at'] ) ) { unset( $st['finished_at'] ); $st['anchor'] = array( 'ts' => time(), 'node' => null ); update_user_meta( (int) $uid, 'mdrv_route_state', $st ); }
		self::on_stops_changed( $uid );
	}

	/**
	 * The driver finished the last stop: recorded for dispatch (the "route finished" popup and the Live map).
	 */
	public static function on_route_finished( $uid ) {
		if ( is_array( get_user_meta( (int) $uid, 'mdrv_route_done', true ) ) ) { return; }
		// The finish is always recorded (popup, Live map, staff alert); only the return time needs an office and a position.
		$st = self::raw( $uid ); $n = $st ? (int) ( isset( $st['finishes'] ) ? $st['finishes'] : 0 ) : 0;
		$at = max( time(), ( $st && isset( $st['last_finish_at'] ) ? (int) $st['last_finish_at'] : 0 ) + 1 ); // every finish has its own second: the popup key is driver + this time
		if ( $st ) { $st['finishes'] = $n + 1; $st['last_finish_at'] = $at; update_user_meta( (int) $uid, 'mdrv_route_state', $st ); }
		update_user_meta( (int) $uid, 'mdrv_route_done', array( 'at' => $at, 'back_s' => null ) );
		do_action( 'mdrv_staff_alert', 'route_done', (int) $uid, sprintf( '%s finished the route at %s.', Mdrv_Dlv_Orders::name( $uid ), wp_date( 'g:ia', $at ) ), array() );
		do_action( 'mdrv_route_finished', (int) $uid, $at, $n ); // An add-on that knows the office adds the time back.
	}

	/** Remember where the last stop was (used for the return time). Hook: called by the delivered/failed actions via on_stops_changed. */
	public static function remember_last_stop( $uid, $order ) {
		$g = Mdrv_Dlv_Orders::geo( $order );
		if ( $g ) { update_user_meta( (int) $uid, 'mdrv_last_stop', array( 'lat' => $g['lat'], 'lng' => $g['lng'], 'at' => time() ) ); }
	}

}
