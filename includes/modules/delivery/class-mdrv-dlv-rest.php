<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** REST routes of the delivery module (namespace metro-driver/v1), used by the driver portal (cookie + nonce). */
class Mdrv_Dlv_Rest {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }
	const NS = 'metro-driver/v1';
	const MAX_BODY = 65536;

	public static function init() {}

	public static function out( $data, $status = 200, array $headers = array() ) {
		$r = new WP_REST_Response( apply_filters( 'mdrv_scrub_output', $data ), $status );
		foreach ( $headers as $k => $v ) { $r->header( $k, $v ); }
		return $r;
	}

	public static function result( $r ) {
		if ( is_wp_error( $r ) ) {
			$d = $r->get_error_data(); $st = is_array( $d ) && isset( $d['status'] ) ? (int) $d['status'] : 400;
			return self::out( array( 'code' => $r->get_error_code(), 'message' => Mdrv_Dlv_Lang::t( $r->get_error_message(), Mdrv_Dlv_Lang::of( self::uid() ) ), 'data' => array( 'status' => $st ) ), $st );
		}
		return self::out( $r );
	}

	/** Size-limited JSON body as array. */
	public static function body( WP_REST_Request $req ) {
		$raw = $req->get_body();
		if ( strlen( $raw ) > self::MAX_BODY ) { return new WP_Error( 'mdrv_too_large', 'Request too large.', array( 'status' => 413 ) ); }
		$j = '' === $raw ? array() : json_decode( $raw, true );
		return is_array( $j ) ? $j : ( is_array( $req->get_params() ) ? $req->get_params() : array() );
	}

	/** Register through the core REST wrapper (auth + rate limits). Called at module load. */
	/** Paths of the routes below (regex form), refused by need_wc() while WooCommerce is not active. */
	private static $paths = array();

	/** rest_pre_dispatch: a delivery route answers 503 "needs WooCommerce" instead of calling a WooCommerce function that is not there. */
	public static function need_wc( $result, $server, $request ) {
		if ( null !== $result || Mdrv_Dlv_Util::wc_ready() || ! is_object( $request ) ) { return $result; }
		$route = (string) $request->get_route();
		$ns    = implode( '|', array_map( function ( $n ) { return preg_quote( trim( (string) $n, '/' ), '@' ); }, (array) apply_filters( 'mdrv_rest_namespaces', array( self::NS ) ) ) );
		foreach ( array_keys( self::$paths ) as $p ) {
			if ( preg_match( '@^/(?:' . $ns . ')' . $p . '$@', $route ) ) {
				return new WP_Error( 'mdrv_woocommerce_missing', __( 'Metro Driver needs WooCommerce. Activate WooCommerce to use deliveries.', 'blueprint-syndicate-metro-driver' ), array( 'status' => 503 ) );
			}
		}
		return $result;
	}

	public static function routes() {
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'need_wc' ), 5, 3 );
		$r = function ( $path, $methods, $cb, $auth = 'driver', $rate = null ) {
			self::$paths[ $path ] = true;
			$a = array( 'methods' => $methods, 'callback' => array( __CLASS__, $cb ), 'auth' => $auth );
			if ( $rate ) { $a['rate'] = $rate; }
			Mdrv_Rest::route( $path, $a );
		};
		// Rate limits are per signed-in user (window in seconds). Google-touching and write routes are tight; a real driver never nears them.
		$r( '/orders', 'GET', 'orders' );
		$r( '/orders/counts', 'GET', 'counts' );
		$r( '/orders/claim', 'POST', 'claim', 'driver', array( 20, 60, 'user' ) );
		$r( '/orders/out', 'POST', 'out_for_delivery', 'driver', array( 20, 600, 'user' ) ); // plans the route: the only POST here that can reach Google besides geocoding
		foreach ( array( 'start', 'delivered', 'failed' ) as $a ) { $r( '/orders/(?P<id>\d+)/' . $a, 'POST', 'act_' . $a, 'driver', array( 60, 60, 'user' ) ); }
		$r( '/orders/(?P<id>\d+)/redeliver', 'POST', 'act_redeliver', 'driver', array( 10, 600, 'user' ) );
		$r( '/orders/(?P<id>\d+)', 'GET', 'order' );
		$r( '/location', 'POST', 'location', 'driver', array( 30, 60, 'user' ) );
		$r( '/tracking-status', 'POST', 'tracking_status', 'driver', array( 20, 60, 'user' ) );
		$r( '/route/prefs', 'GET', 'prefs_get' );
		$r( '/route/prefs', 'POST', 'prefs_set', 'driver', array( 10, 600, 'user' ) );
		$r( '/availability', 'POST', 'availability', 'driver', array( 20, 60, 'user' ) );
		$r( '/driver/profile', 'POST', 'profile', 'driver', array( 20, 600, 'user' ) );
		$r( '/track', 'GET', 'track', 'public', array( 120, 60, 'ip' ) );
		$r( '/dispatch/live', 'GET', 'dispatch_live', 'dispatch' );
		$r( '/route/dispatch', 'GET', 'dispatch_routes', 'dispatch' );
		$r( '/dispatch/drivers', 'GET', 'dispatch_drivers', 'dispatch' );
		$r( '/dispatch/orders', 'GET', 'dispatch_orders', 'dispatch' );
		$r( '/dispatch/alerts', 'GET', 'alerts', 'dispatch', array( 60, 60, 'user' ) ); // polled every 20 s, possibly from several tabs
		$r( '/dispatch/alerts/close', 'POST', 'alerts_close', 'dispatch', array( 30, 60, 'user' ) );
		$r( '/dispatch/assign', 'POST', 'dispatch_assign', 'dispatch', array( 60, 60, 'user' ) );
		$r( '/dispatch/unassign', 'POST', 'dispatch_unassign', 'dispatch', array( 60, 60, 'user' ) );
	}

	public static function uid() { return get_current_user_id(); }

	/** Parallel run: dispatch assigns in the legacy plugin, Metro Driver follows (Mdrv_Follow); never assign here only. */
	private static function legacy_active() {
		return new WP_Error( 'mdrv_legacy_active', 'The old delivery plugin is still active: assign and unassign drivers there. Metro Driver follows those assignments.', array( 'status' => 409 ) );
	}

	// ---- orders ----------------------------------------------------------------------------------------------------------

	public static function orders( WP_REST_Request $q ) {
		$l = (string) $q->get_param( 'list' );
		if ( ! in_array( $l, array( 'claim', 'assigned', 'out', 'delivered', 'failed' ), true ) ) { return self::result( new WP_Error( 'mdrv_bad_list', 'Unknown list.', array( 'status' => 400 ) ) ); }
		$rows = array(); $uid = self::uid();
		foreach ( Mdrv_Dlv_Orders::list_for( $uid, $l, 100 ) as $o ) { $rows[] = Mdrv_Dlv_Orders::payload( $o, false, $uid ); }
		return self::out( array( 'list' => $l, 'orders' => $rows, 'counts' => Mdrv_Dlv_Orders::counts( $uid ), 'clocked_in' => Mdrv_Dlv_Util::clocked_in( $uid ), 'can_claim' => Mdrv_Dlv_Orders::claim_open( $uid ) && Mdrv_Dlv_Orders::clock_ok( $uid ), 'server_time' => Mdrv_Dlv_Util::iso( time() ) ) );
	}

	public static function order( WP_REST_Request $q ) {
		$o = wc_get_order( (int) $q['id'] ); $uid = self::uid();
		if ( ! $o || ! Mdrv_Dlv_Claim::can_view( Mdrv_Dlv_Orders::kind( $o ), Mdrv_Dlv_Orders::driver_of( $o ), $uid, Mdrv_Dlv_Orders::done_ts( $o ), time() ) ) { return self::result( new WP_Error( 'mdrv_forbidden', 'This order is not assigned to you.', array( 'status' => 403 ) ) ); }
		return self::out( array( 'order' => Mdrv_Dlv_Orders::payload( $o, true, $uid ) ) );
	}

	public static function counts() { return self::out( array( 'counts' => Mdrv_Dlv_Orders::counts( self::uid() ) ) ); }

	private static function ids( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return $b; }
		return isset( $b['ids'] ) && is_array( $b['ids'] ) ? array_map( 'intval', $b['ids'] ) : null;
	}

	public static function claim( WP_REST_Request $q ) {
		$ids = self::ids( $q ); if ( is_wp_error( $ids ) ) { return self::result( $ids ); }
		$r = Mdrv_Dlv_Orders::claim( self::uid(), (array) $ids );
		if ( is_array( $r ) && isset( $r['results'] ) ) {
			$lang = Mdrv_Dlv_Lang::of( self::uid() );
			foreach ( $r['results'] as $id => $x ) { if ( empty( $x['ok'] ) && isset( $x['message'] ) ) { $r['results'][ $id ]['message'] = Mdrv_Dlv_Lang::t( $x['message'], $lang ); } }
		}
		return self::result( $r );
	}

	public static function out_for_delivery( WP_REST_Request $q ) {
		$ids = self::ids( $q ); if ( is_wp_error( $ids ) ) { return self::result( $ids ); }
		return self::result( Mdrv_Dlv_Orders::out( self::uid(), $ids ) );
	}

	public static function act_start( WP_REST_Request $q ) { return self::result( Mdrv_Dlv_Orders::start( self::uid(), (int) $q['id'] ) ); }
	public static function act_redeliver( WP_REST_Request $q ) { return self::result( Mdrv_Dlv_Orders::redeliver( self::uid(), (int) $q['id'] ) ); }
	public static function act_delivered( WP_REST_Request $q ) { return self::result( Mdrv_Dlv_Orders::delivered( self::uid(), (int) $q['id'] ) ); }

	public static function act_failed( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		return self::result( Mdrv_Dlv_Orders::failed( self::uid(), (int) $q['id'], isset( $b['reason'] ) ? sanitize_text_field( (string) $b['reason'] ) : '', isset( $b['note'] ) ? (string) $b['note'] : '' ) );
	}

	// ---- tracking / push / routing --------------------------------------------------------------------------------------

	public static function location( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		$src = ( is_array( $b ) && isset( $b['source'] ) && 'web' === $b['source'] ) ? 'web' : 'app';
		return self::result( Mdrv_Dlv_Tracking::ingest( self::uid(), $b, $src ) );
	}

	public static function tracking_status( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		$on = ! empty( $b['status'] ) ? 1 : 0; update_user_meta( self::uid(), Mdrv_Keys::U_TRACKING, (string) $on );
		return self::out( array( 'status' => $on ) );
	}

	public static function prefs_get() { return self::out( Mdrv_Dlv_Routing::prefs( self::uid() ) ); }

	public static function prefs_set( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		return self::out( Mdrv_Dlv_Routing::set_prefs( self::uid(), array_intersect_key( $b, array_flip( array( 'vehicle', 'nav' ) ) ) ) );
	}

	public static function availability( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		$on = ! empty( $b['on'] ) ? 1 : 0; update_user_meta( self::uid(), Mdrv_Keys::U_AVAILABILITY, (string) $on );
		return self::out( array( 'available' => (bool) $on ) );
	}

	public static function profile( WP_REST_Request $q ) {
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		$uid = self::uid();
		if ( isset( $b['name'] ) ) { $n = Mdrv_Dlv_Text::clean_name( $b['name'] ); if ( '' !== $n ) { wp_update_user( array( 'ID' => $uid, 'display_name' => $n, 'first_name' => $n ) ); } }
		if ( isset( $b['phone'] ) ) { update_user_meta( $uid, 'mdrv_phone', substr( preg_replace( '/[^0-9+() \-]/', '', (string) $b['phone'] ), 0, 20 ) ); }
		if ( isset( $b['vehicle'] ) ) { update_user_meta( $uid, 'mdrv_vehicle', Mdrv_Dlv_Text::clean_plate( $b['vehicle'] ) ); }
		if ( isset( $b['plate'] ) ) { update_user_meta( $uid, 'mdrv_plate', Mdrv_Dlv_Text::clean_plate( $b['plate'] ) ); }
		Mdrv_Dlv_Routing::set_prefs( $uid, array_intersect_key( $b, array_flip( array( 'vehicle_type', 'nav' ) ) ) + ( isset( $b['vehicle_type'] ) ? array( 'vehicle' => $b['vehicle_type'] ) : array() ) );
		return self::out( array( 'ok' => true ) );
	}

	// ---- customer + dispatch ----------------------------------------------------------------------------------------------

	public static function track( WP_REST_Request $q ) {
		$d = Mdrv_Dlv_Customer::track_data( (string) $q->get_param( 'k' ) );
		if ( ! $d ) { return self::result( new WP_Error( 'mdrv_not_found', "We couldn't find this order", array( 'status' => 404 ) ) ); }
		return self::out( $d );
	}

	public static function dispatch_live() { return self::out( Mdrv_Dlv_Dispatch::live() ); }
	public static function dispatch_routes() { return self::out( Mdrv_Dlv_Dispatch::routes() ); }
	public static function dispatch_drivers() { return self::out( array( 'drivers' => Mdrv_Dlv_Dispatch::picker() ) ); }

	/** Packed orders with no driver yet, for the app's assign list. */
	public static function dispatch_orders() {
		$rows = array(); $uid = self::uid();
		foreach ( wc_get_orders( array( 'status' => array( Mdrv_Dlv_Statuses::slug( 'ready' ) ), 'limit' => 100, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' ) ) as $o ) {
			if ( ! Mdrv_Dlv_Orders::driver_of( $o ) ) { $rows[] = Mdrv_Dlv_Orders::payload( $o, false, $uid ); }
		}
		return self::out( array( 'orders' => $rows ) );
	}

	public static function alerts() {
		if ( ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return self::result( new WP_Error( 'mdrv_forbidden', 'Not allowed.', array( 'status' => 403 ) ) ); }
		return self::out( array( 'alerts' => Mdrv_Dlv_Alerts::feed( self::uid() ), 'server_time' => Mdrv_Dlv_Util::iso( time() ) ) );
	}

	public static function alerts_close( WP_REST_Request $q ) {
		if ( ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return self::result( new WP_Error( 'mdrv_forbidden', 'Not allowed.', array( 'status' => 403 ) ) ); }
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		return self::out( array( 'closed' => Mdrv_Dlv_Alerts::close( self::uid(), isset( $b['key'] ) ? $b['key'] : '' ) ) );
	}

	public static function dispatch_assign( WP_REST_Request $q ) {
		if ( Mdrv_Cron::held() ) { return self::result( self::legacy_active() ); }
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		$res = array(); $drv = isset( $b['driver_id'] ) ? (int) $b['driver_id'] : 0;
		foreach ( array_slice( array_map( 'intval', isset( $b['order_ids'] ) ? (array) $b['order_ids'] : array() ), 0, 50 ) as $id ) {
			$r = Mdrv_Dlv_Orders::assign( $id, $drv, self::uid() );
			$res[ $id ] = is_wp_error( $r ) ? array( 'ok' => false, 'code' => $r->get_error_code(), 'message' => $r->get_error_message() ) : $r;
		}
		delete_transient( 'mdrv_dlv_live' );
		return self::out( array( 'results' => $res ) );
	}

	public static function dispatch_unassign( WP_REST_Request $q ) {
		if ( Mdrv_Cron::held() ) { return self::result( self::legacy_active() ); }
		$b = self::body( $q ); if ( is_wp_error( $b ) ) { return self::result( $b ); }
		$res = array();
		foreach ( array_slice( array_map( 'intval', isset( $b['order_ids'] ) ? (array) $b['order_ids'] : array() ), 0, 50 ) as $id ) {
			$r = Mdrv_Dlv_Orders::unassign( $id, self::uid() );
			$res[ $id ] = is_wp_error( $r ) ? array( 'ok' => false, 'code' => $r->get_error_code(), 'message' => $r->get_error_message() ) : $r;
		}
		delete_transient( 'mdrv_dlv_live' );
		return self::out( array( 'results' => $res ) );
	}
}
