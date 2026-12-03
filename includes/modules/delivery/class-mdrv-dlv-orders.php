<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Order lifecycle: claim, assign, out, start, delivered, failed, unassign. Server-enforced and idempotent. */
class Mdrv_Dlv_Orders {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }

	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 20, 4 );
		add_filter( 'mdrv_index_row', array( __CLASS__, 'index_row_kind' ) );
		foreach ( array( 'woocommerce_delete_order', 'woocommerce_trash_order', 'deleted_post' ) as $h ) { // deleted_post: stores on the old posts order storage
			add_action( $h, array( 'Mdrv_Dlv_Schema', 'unindex_order' ) );
		}
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'limit_note_field' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'limit_posted_note' ) );
	}

	/** The box stops at the limit; the server trims anything longer. An order is never refused for its note. */
	public static function limit_note_field( $fields ) {
		if ( isset( $fields['order']['order_comments'] ) ) { $fields['order']['order_comments']['maxlength'] = Mdrv_Dlv_Text::NOTE_MAX; }
		return $fields;
	}

	public static function limit_posted_note( $data ) {
		if ( isset( $data['order_comments'] ) ) { $data['order_comments'] = Mdrv_Dlv_Text::limit_note( $data['order_comments'] ); }
		return $data;
	}

	/** Index rows built by the migrator (commit, catch-up, parallel follow) carry the kind, like index_order() writes. */
	public static function index_row_kind( $row ) {
		$k = isset( $row['status'] ) ? self::kind_of_status( $row['status'] ) : '';
		if ( $k ) { $row['status'] = $k; }
		return $row;
	}

	/** Keep the index row in step when staff change a status by hand. A move back to the ready status also frees the order. */
	public static function on_status_changed( $id, $from, $to, $order = null ) {
		$k = self::kind_of_status( $to );
		if ( 'ready' === $k && ! Mdrv_Cron::held() ) { self::clear_on_ready( $order ? $order : wc_get_order( $id ), $from ); }
		if ( $k ) { Mdrv_Dlv_Schema::index_order( $order ? $order : $id, $k ); }
		if ( 'out' === $k || 'failed' === $k ) { $o = $order ? $order : wc_get_order( $id ); if ( $o ) { Mdrv_Dlv_Emails::on_status( $k, $o ); } }
		if ( $k ) { do_action( 'mdrv_order_kind_changed', $k, (int) $id, $order ); } // Add-ons (customer texts) follow the delivery step.
	}

	/** Ready with a driver on it shows in no list at all: nobody can claim it and the driver no longer sees it. */
	private static function clear_on_ready( $o, $from ) {
		$drv = $o ? self::driver_of( $o ) : 0;
		if ( ! $drv ) { return; }
		self::drop_driver_meta( $o );
		$o->save_meta_data();
		self::mirror_cleared( $o );
		self::note( $o, 'Driver removed: the order moved back to the ready status (' . self::name( $drv ) . ').' );
		if ( 'out' === self::kind_of_status( $from ) ) { Mdrv_Dlv_Routing::on_stops_changed( $drv ); }
	}

	private static function drop_driver_meta( $o ) {
		foreach ( array( 'mdrv_driver_id', 'mdrv_assigned_at', 'mdrv_out_at', 'mdrv_started_at', 'mdrv_route_sort', 'mdrv_eta_ts' ) as $m ) { $o->delete_meta_data( $m ); }
	}

	private static function mirror_cleared( $o ) {
		do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_DRIVER, 0 );
		do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_STARTED_AT, '' );
	}


	public static function kind_of_status( $slug ) {
		$slug = str_replace( 'wc-', '', (string) $slug );
		foreach ( array( 'ready', 'assigned', 'out', 'delivered', 'failed' ) as $k ) { if ( Mdrv_Dlv_Statuses::slug( $k ) === $slug ) { return $k; } }
		return '';
	}

	public static function kind( $order ) { return self::kind_of_status( $order->get_status() ); }
	public static function driver_of( $order ) { return (int) $order->get_meta( 'mdrv_driver_id' ); }

	private static function lock( $id ) {
		global $wpdb;
		$k = 'mdrv_dlv_lock_' . (int) $id;
		$ins = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $k, (string) time() ) );
		if ( $ins ) { return true; }
		$t = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $k ) );
		if ( $t && time() - $t > 30 ) { $wpdb->delete( $wpdb->options, array( 'option_name' => $k ) ); return (bool) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $k, (string) time() ) ); }
		return false;
	}

	private static function unlock( $id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->options, array( 'option_name' => 'mdrv_dlv_lock_' . (int) $id ) );
	}

	private static function fresh( $id ) {
		$o = wc_get_order( (int) $id );
		if ( $o && method_exists( $o, 'get_data_store' ) ) { wp_cache_delete( 'order-' . $id, 'orders' ); $o = wc_get_order( (int) $id ); }
		return $o;
	}

	private static function err( $code, $msg, $status = 409 ) { return new WP_Error( $code, $msg, array( 'status' => $status ) ); }

	// ---- queries -------------------------------------------------------------------------------------------------

	public static function list_for( $uid, $kind, $limit = 100 ) {
		$args = array( 'status' => array( Mdrv_Dlv_Statuses::slug( $kind ) ), 'limit' => $limit, 'orderby' => 'date', 'order' => 'DESC', 'return' => 'objects' );
		if ( 'claim' === $kind ) {
			if ( ! self::claim_open( $uid ) ) { return array(); } // no list, and so no count (counts() reads this)
			$args['status'] = array( Mdrv_Dlv_Statuses::slug( 'ready' ) );
			$out = array();
			foreach ( wc_get_orders( $args ) as $o ) { if ( ! self::driver_of( $o ) ) { $out[] = $o; } }
			return $out;
		}
		if ( in_array( $kind, array( 'delivered', 'failed' ), true ) ) {
			$args['date_modified'] = '>' . ( time() - 3 * DAY_IN_SECONDS );
		}
		$args['meta_key'] = 'mdrv_driver_id'; $args['meta_value'] = (int) $uid; // phpcs:ignore WordPress.DB.SlowDBQuery -- meta_key, not meta_query: the posts (non-HPOS) order store ignores meta_query.
		$list = wc_get_orders( $args );
		if ( 'out' === $kind ) { usort( $list, function ( $a, $b ) { return (int) $a->get_meta( 'mdrv_route_sort' ) - (int) $b->get_meta( 'mdrv_route_sort' ); } ); }
		return $list;
	}

	public static function held_count( $uid ) {
		$n = 0;
		foreach ( array( 'assigned', 'out' ) as $k ) {
			$n += count( wc_get_orders( array( 'status' => array( Mdrv_Dlv_Statuses::slug( $k ) ), 'limit' => 200, 'return' => 'ids', 'meta_key' => 'mdrv_driver_id', 'meta_value' => (int) $uid ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- one driver's orders, by the indexed order meta key
		}
		return $n;
	}

	public static function counts( $uid ) {
		global $wpdb;
		$c = array( 'claim' => count( self::list_for( $uid, 'claim', 200 ) ), 'assigned' => 0, 'out' => 0, 'delivered' => 0, 'failed' => 0 );
		foreach ( array( 'assigned', 'out' ) as $k ) { $c[ $k ] = count( wc_get_orders( array( 'status' => array( Mdrv_Dlv_Statuses::slug( $k ) ), 'limit' => 200, 'return' => 'ids', 'meta_key' => 'mdrv_driver_id', 'meta_value' => (int) $uid ) ) ); } // phpcs:ignore WordPress.DB.SlowDBQuery -- one driver's orders, by the indexed order meta key
		$start = Mdrv_Dlv_Schema::utc( ( new DateTime( 'today', wp_timezone() ) )->getTimestamp() );
		$t = $wpdb->prefix . 'mdrv_order_index';
		$c['delivered'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE driver_id = %d AND status = 'delivered' AND delivered_at >= %s", $uid, $start ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own index table name
		$c['failed']    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE driver_id = %d AND status = 'failed' AND failed_at >= %s", $uid, $start ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- our own index table name
		return $c;
	}

	// ---- presentation --------------------------------------------------------------------------------------------

	public static function paid_like( $order ) {
		return in_array( $order->get_status(), Mdrv_Dlv_Settings::slugs( Mdrv_Dlv_Settings::get( 'paid_statuses' ) ), true );
	}

	public static function pay_chip( $order ) {
		$amount = (float) $order->get_total() - (float) $order->get_total_refunded();
		$method = $order->get_payment_method();
		if ( 'cod' === $method ) {
			// Cash is in hand only once delivered: WooCommerce's paid date and the paid statuses say nothing about COD (paid date on 20 of 20 COD orders out for delivery, staging clone 2026-11-06).
			$got = self::kind( $order ) === 'delivered' || in_array( $order->get_status(), Mdrv_Keys::only_existing( Mdrv_Keys::PAID_STATUSES ), true );
			return Mdrv_Dlv_Pay::chip( $method, $got, false, $amount );
		}
		return Mdrv_Dlv_Pay::chip( $method, self::paid_like( $order ) || self::kind( $order ) === 'delivered', (bool) $order->get_date_paid(), $amount );
	}

	public static function address_line( $order ) {
		$parts = array( $order->get_shipping_address_1(), $order->get_shipping_address_2(), $order->get_shipping_city(), $order->get_shipping_state(), $order->get_shipping_postcode() );
		if ( ! array_filter( $parts ) ) { $parts = array( $order->get_billing_address_1(), $order->get_billing_address_2(), $order->get_billing_city(), $order->get_billing_state(), $order->get_billing_postcode() ); }
		return implode( ', ', array_filter( array_map( 'trim', $parts ) ) );
	}

	/** Order payload for the driver. Honors the permission settings. Never contains the office. */
	public static function payload( $order, $full = false, $uid = 0 ) {
		$s = Mdrv_Dlv_Settings::all();
		$items = 0;
		foreach ( $order->get_items() as $it ) { $items += (int) $it->get_quantity(); }
		$kind = self::kind( $order );
		$d = array(
			'id' => $order->get_id(), 'number' => $order->get_order_number(), 'status' => $kind, 'items' => $items,
			'city' => $order->get_shipping_city() ?: $order->get_billing_city(), 'pay' => self::pay_chip( $order ),
			'sort' => (int) $order->get_meta( 'mdrv_route_sort' ),
			'started' => (bool) $order->get_meta( 'mdrv_started_at' ),
			'eta' => ( $e = (int) $order->get_meta( 'mdrv_eta_ts' ) ) ? Mdrv_Dlv_Util::iso( $e ) : null,
			'created' => Mdrv_Dlv_Util::iso( $order->get_date_created() ? $order->get_date_created()->getTimestamp() : 0 ),
		);
		if ( ! $full && in_array( $kind, array( 'ready', 'assigned', 'out' ), true ) ) { $d['address'] = self::address_line( $order ); }
		if ( $full ) {
			$d['address'] = self::address_line( $order );
			$d['first_name'] = $order->get_shipping_first_name() ?: $order->get_billing_first_name();
			$d['note'] = (string) ( $order->get_meta( 'mdrv_note_to_driver' ) ?: $order->get_customer_note() );
			if ( $s['show_contact'] ) { $d['phone'] = (string) $order->get_billing_phone(); }
			if ( $s['show_products'] ) {
				$d['products'] = array();
				foreach ( $order->get_items() as $it ) { $d['products'][] = array( 'name' => $it->get_name(), 'qty' => (int) $it->get_quantity() ); }
			}
			if ( $s['show_prices'] ) { $d['total'] = (float) $order->get_total(); }
			if ( $s['show_billing'] ) { $d['billing'] = implode( ', ', array_filter( array( $order->get_billing_address_1(), $order->get_billing_city(), $order->get_billing_postcode() ) ) ); }
			$g = self::geo( $order );
			$d['dest'] = $g ? array( 'lat' => $g['lat'], 'lng' => $g['lng'] ) : null;
			$pr = Mdrv_Dlv_Routing::prefs( $uid ?: self::driver_of( $order ) );
			$d['nav'] = Mdrv_Dlv_Route_Planner::nav_links( $d['address'], $pr['vehicle'], $pr['nav'] );
			$d['pickup'] = self::pickup();
		}
		return apply_filters( 'mdrv_order_row', $d, $order, $full );
	}

	/** Where the driver picks orders up: the WooCommerce store address or "Store pickup", never the secret office. */
	public static function pickup() {
		$store = array();
		foreach ( array( 'address', 'address_2', 'city', 'postcode' ) as $k ) { $store[] = (string) get_option( 'woocommerce_store_' . $k, '' ); }
		$office = apply_filters( 'mdrv_office_address', null ); // An add-on that knows the office: array( 'address' => ... ).
		return Mdrv_Dlv_Text::pickup_label( $store, is_array( $office ) && isset( $office['address'] ) ? $office['address'] : '' );
	}

	public static function geo( $order ) {
		$g = $order->get_meta( 'mdrv_address_geocode' );
		if ( is_array( $g ) && isset( $g['lat'], $g['lng'] ) ) { return $g; }
		return null;
	}

	/** Lowercased, single-spaced address: the key of the shared geocode cache. */
	public static function address_key( $addr ) { return 'mdrv_geo_' . md5( preg_replace( '/\s+/', ' ', strtolower( trim( (string) $addr ) ) ) ); }

	/**
	 * Geocode (and cache) an order address; used by routing, assign and claim, not by list screens or GPS posts.
	 * A repeat address costs nothing for 90 days (cache by normalized address). A failed geocode is remembered on the order
	 * and not retried for an hour.
	 */
	public static function ensure_geo( $order ) {
		$g = self::geo( $order );
		if ( $g ) { return $g; }
		$failed = (int) $order->get_meta( 'mdrv_geocode_failed' );
		if ( $failed && time() - $failed < HOUR_IN_SECONDS ) { return null; }
		$addr = self::address_line( $order ); $key = self::address_key( $addr );
		$r = get_transient( $key );
		if ( ! is_array( $r ) || ! isset( $r[1] ) ) {
			$ship = '' !== trim( $order->get_shipping_address_1() );
			foreach ( array_values( array_unique( array_merge( array( $addr ), Mdrv_Dlv_Text::geocode_candidates( $ship ? $order->get_shipping_address_1() : $order->get_billing_address_1(), $ship ? $order->get_shipping_address_2() : $order->get_billing_address_2(), $ship ? $order->get_shipping_city() : $order->get_billing_city(), $ship ? $order->get_shipping_state() : $order->get_billing_state(), $ship ? $order->get_shipping_postcode() : $order->get_billing_postcode() ) ) ) ) as $i => $try ) {
				$r = Mdrv_Dlv_Google::geocode( $try );
				if ( $r ) { if ( $i ) { $r[3] = 'APPROXIMATE'; } break; } // A simplified address is never treated as an exact rooftop.
			}
			if ( $r ) { set_transient( $key, $r, 90 * DAY_IN_SECONDS ); }
		}
		if ( ! $r ) { $order->update_meta_data( 'mdrv_geocode_failed', time() ); $order->save_meta_data(); return null; }
		$g = array( 'lat' => $r[0], 'lng' => $r[1], 'formatted' => $r[2], 'source' => 'google', 'at' => time() );
		if ( ! empty( $r[3] ) ) { $g['type'] = $r[3]; } // Order Watch rewrites line 1 of a ROOFTOP result only
		$order->update_meta_data( 'mdrv_address_geocode', $g );
		$order->delete_meta_data( 'mdrv_geocode_failed' );
		$order->save_meta_data();
		do_action( 'mdrv_order_meta_written', $order->get_id(), Mdrv_Keys::O_GEOCODE, $g );
		return $g;
	}

	// ---- actions -------------------------------------------------------------------------------------------------

	private static function note( $order, $text ) { $order->add_order_note( $text, 0, false ); }

	/**
	 * Store toggles and the per-driver flag: may this driver see and claim waiting orders? Flag 1 = yes, 0 = no. Flag missing:
	 * no on a store that moved over from Local Delivery Drivers (the migrator copied every flag; the old plugin behaves the same),
	 * yes on any other store, where nothing sets the flag (Drivers list, a role given under Users).
	 */
	public static function claim_open( $uid ) {
		if ( ! Mdrv_Settings::get_bool( 'self_claim', true ) || ! Mdrv_Settings::get_bool( 'show_waiting_orders', true ) ) { return false; }
		$flag = (string) get_user_meta( (int) $uid, Mdrv_Keys::U_CLAIM, true );
		return '' === $flag ? ! Mdrv_Migrator::migrated_from_legacy() : '1' === $flag;
	}

	/** No clock rule: in the parallel run nobody clocks in yet, and a shared dispatch login cannot clock in at all. */
	public static function no_clock( $uid ) {
		return Mdrv_Cron::held() || in_array( (int) $uid, Mdrv_Caps::shared_logins(), true );
	}

	public static function clock_ok( $uid ) {
		return self::no_clock( $uid ) || (bool) apply_filters( 'mdrv_driver_can_claim', true, (int) $uid );
	}

	/** Driver claims orders. @return array|WP_Error {results:{id:{ok,code,message}}} */
	public static function claim( $uid, array $ids ) {
		$ids = array_slice( array_unique( array_filter( array_map( 'intval', $ids ) ) ), 0, 50 );
		$ref = Mdrv_Dlv_Claim::refusal( array(
			'active' => Mdrv_Dlv_Util::is_active_driver( $uid ), 'self_claim' => self::claim_open( $uid ), 'can_claim' => self::clock_ok( $uid ),
		) );
		if ( $ref ) { return self::err( $ref['code'], $ref['message'], 'mdrv_clock_in_required' === $ref['code'] ? 409 : 403 ); }
		$res = array(); $limit = (int) Mdrv_Dlv_Settings::get( 'claim_limit' ); $held = $limit ? self::held_count( $uid ) : 0;
		foreach ( $ids as $id ) {
			if ( ! self::lock( $id ) ) { $res[ $id ] = array( 'ok' => false, 'code' => 'mdrv_already_taken', 'message' => 'Already taken.' ); continue; }
			try {
				$o = self::fresh( $id );
				if ( ! $o ) { $res[ $id ] = array( 'ok' => false, 'code' => 'mdrv_not_found', 'message' => 'Order not found.' ); continue; }
				if ( 'assigned' === self::kind( $o ) && self::driver_of( $o ) === (int) $uid ) { $res[ $id ] = array( 'ok' => true, 'message' => 'Already claimed' ); continue; }
				$r = Mdrv_Dlv_Claim::order_refusal( 'ready' === self::kind( $o ), self::driver_of( $o ), $held, $limit );
				if ( $r ) { $res[ $id ] = array( 'ok' => false ) + $r; continue; }
				// Parallel run: the vendor's assign reaches mdrv_driver_id at the end of its request. shortcut: a claim inside that request can still pass; the vendor has no lock to share.
				if ( Mdrv_Cron::held() && (int) $o->get_meta( 'lddfw_driverid' ) ) { $res[ $id ] = array( 'ok' => false, 'code' => 'mdrv_already_taken', 'message' => 'Already taken.' ); continue; }
				self::set_assigned( $o, $uid, 'self' );
				$held++;
				$res[ $id ] = array( 'ok' => true, 'message' => 'Claimed' );
			} finally { self::unlock( $id ); }
			if ( ! empty( $res[ $id ]['ok'] ) ) { self::geocode_quiet( $id ); }
		}
		return array( 'results' => $res );
	}

	/** Sets the driver. Only a ready order changes status (Driver Assigned, with its status hooks); any other status stays as it is. */
	private static function set_assigned( $o, $uid, $actor ) {
		$k = self::kind( $o );
		$o->update_meta_data( 'mdrv_driver_id', (int) $uid );
		$o->update_meta_data( 'mdrv_assigned_at', time() );
		foreach ( array( 'mdrv_started_at', 'mdrv_route_sort', 'mdrv_eta_ts' ) as $m ) { $o->delete_meta_data( $m ); }
		// The mirror first: a parallel run in a concurrent request must never see our driver with the old legacy value (status hooks can take seconds).
		do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_DRIVER, (int) $uid );
		do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_STARTED_AT, '' );
		do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_SORT, '' );
		$note = sprintf( 'Driver assigned: %s (%s).', self::name( $uid ), 'self' === $actor ? 'claimed' : 'dispatch' );
		if ( 'ready' === $k ) {
			$o->delete_meta_data( 'mdrv_out_at' );
			$o->update_status( Mdrv_Dlv_Statuses::slug( 'assigned' ), $note );
			Mdrv_Dlv_Schema::index_order( $o, 'assigned' );
		} else {
			if ( 'assigned' === $k ) { $o->delete_meta_data( 'mdrv_out_at' ); }
			self::note( $o, $note );
			$o->save();
			Mdrv_Dlv_Schema::index_order( $o, $k ? $k : $o->get_status() );
		}
		do_action( 'mdrv_order_assigned', $o->get_id(), (int) $uid, $actor );
	}

	/** Everything not finished is still open for dispatch (failed delivery included). */
	private static function is_final( $o ) {
		return 'delivered' === self::kind( $o ) || in_array( $o->get_status(), Mdrv_Keys::final_statuses(), true );
	}

	/** Risk flags and Order Watch read the geocode: a new address is looked up on assign and claim. ensure_geo() is cached per address and capped; nothing here may fail the caller. */
	private static function geocode_quiet( $id ) {
		try {
			$o = wc_get_order( (int) $id );
			if ( $o ) { self::ensure_geo( $o ); }
		} catch ( \Throwable $e ) { return; }
	}

	/** Seconds-since-epoch the order was finished (delivered or failed), 0 when not. */
	public static function done_ts( $o ) { return max( Mdrv_Dlv_Schema::meta_ts( $o->get_meta( 'mdrv_delivered_at' ) ), Mdrv_Dlv_Schema::meta_ts( $o->get_meta( 'mdrv_failed_at' ) ) ); }

	public static function name( $uid ) { $u = get_userdata( (int) $uid ); return $u ? $u->display_name : ''; }

	/** Dispatch assigns (or reassigns) any open order; see set_assigned for the status. Sends the assignment push (async). */
	public static function assign( $order_id, $driver_id, $actor_id ) {
		if ( ! Mdrv_Dlv_Util::is_active_driver( $driver_id ) ) { return self::err( 'mdrv_not_driver', 'That user is not an active driver.', 400 ); }
		if ( ! self::lock( $order_id ) ) { return self::err( 'mdrv_busy', 'Order is being changed. Try again.' ); }
		try {
			$o = self::fresh( $order_id );
			if ( ! $o ) { return self::err( 'mdrv_not_found', 'Order not found.', 404 ); }
			if ( self::is_final( $o ) ) { return self::err( 'mdrv_bad_state', 'This order is finished and cannot be assigned.' ); }
			$k = self::kind( $o ); $prev = self::driver_of( $o );
			if ( 'ready' !== $k && $prev === (int) $driver_id ) { return array( 'ok' => true, 'message' => 'Already assigned' ); }
			self::set_assigned( $o, $driver_id, $actor_id );
			if ( 'out' === $k ) {
				if ( $prev ) { Mdrv_Dlv_Routing::on_stops_changed( $prev ); }
				Mdrv_Dlv_Routing::on_stops_changed( (int) $driver_id );
			}
		} finally { self::unlock( $order_id ); }
		self::geocode_quiet( $order_id );
		return array( 'ok' => true, 'message' => 'Assigned' );
	}

	/** Takes the driver off and keeps the status (as the old plugin did), so the customer gets no status text. */
	public static function unassign( $order_id, $actor_id ) {
		if ( ! self::lock( $order_id ) ) { return self::err( 'mdrv_busy', 'Order is being changed. Try again.' ); }
		try {
			$o = self::fresh( $order_id );
			if ( ! $o ) { return self::err( 'mdrv_not_found', 'Order not found.', 404 ); }
			$k = self::kind( $o ); $drv = self::driver_of( $o );
			if ( ! $drv ) { return array( 'ok' => true, 'message' => 'Already unassigned' ); }
			if ( self::is_final( $o ) ) { return self::err( 'mdrv_bad_state', 'This order is finished and cannot be unassigned.' ); }
			self::drop_driver_meta( $o );
			self::mirror_cleared( $o );
			self::note( $o, 'Driver unassigned by dispatch.' );
			$o->save();
			Mdrv_Dlv_Schema::index_order( $o, $k ? $k : $o->get_status() );
			do_action( 'mdrv_order_unassigned', $o->get_id(), $drv, $actor_id );
			Mdrv_Dlv_Routing::on_stops_changed( $drv );
			return array( 'ok' => true, 'message' => 'Unassigned' );
		} finally { self::unlock( $order_id ); }
	}

	/** Driver moves assigned orders (ids, or all) to Out for delivery. */
	public static function out( $uid, $ids = null ) {
		if ( ! Mdrv_Dlv_Util::is_active_driver( $uid ) ) { return self::err( 'mdrv_not_driver', 'Your driver account is not active.', 403 ); }
		$assigned = self::list_for( $uid, 'assigned', 200 );
		$want = null === $ids ? null : array_map( 'intval', (array) $ids );
		$moved = array(); $already = 0;
		foreach ( $assigned as $o ) {
			if ( null !== $want && ! in_array( $o->get_id(), $want, true ) ) { continue; }
			$oid = $o->get_id();
			if ( ! self::lock( $oid ) ) { continue; }
			try {
				$o = self::fresh( $oid );
				if ( ! $o || 'assigned' !== self::kind( $o ) || self::driver_of( $o ) !== (int) $uid ) { continue; }
				$o->update_meta_data( 'mdrv_out_at', time() );
				$o->update_status( Mdrv_Dlv_Statuses::slug( 'out' ), 'Out for delivery.' );
				Mdrv_Dlv_Schema::index_order( $o, 'out' );
				do_action( 'mdrv_order_out', $o->get_id(), (int) $uid, (int) $uid );
				$moved[] = $o->get_id();
			} finally { self::unlock( $oid ); }
		}
		if ( null !== $want ) { foreach ( $want as $id ) { if ( ! in_array( $id, $moved, true ) ) { $o = wc_get_order( $id ); if ( $o && 'out' === self::kind( $o ) && self::driver_of( $o ) === (int) $uid ) { $already++; } } } }
		if ( ! $moved && ! $already ) { return self::err( 'mdrv_nothing_to_send', 'No assigned orders to send out.' ); }
		if ( $moved ) { Mdrv_Dlv_Routing::on_stops_changed( $uid, true ); }
		return array( 'moved' => $moved, 'message' => $moved ? 'Out for delivery' : 'Already out for delivery' );
	}

	private static function own_order( $uid, $id ) {
		$o = wc_get_order( (int) $id );
		if ( ! $o || self::driver_of( $o ) !== (int) $uid ) { return self::err( 'mdrv_forbidden', 'This order is not assigned to you.', 403 ); }
		return $o;
	}

	public static function start( $uid, $id ) {
		$o = self::own_order( $uid, $id );
		if ( is_wp_error( $o ) ) { return $o; }
		if ( 'out' !== self::kind( $o ) ) { return self::err( 'mdrv_bad_state', 'Order is not out for delivery.' ); }
		if ( ! $o->get_meta( 'mdrv_started_at' ) ) { $now = time(); $o->update_meta_data( 'mdrv_started_at', $now ); $o->save_meta_data(); do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_STARTED_AT, $now ); Mdrv_Dlv_Emails::on_started( $o ); }
		return array( 'ok' => true, 'message' => 'Started' );
	}

	public static function delivered( $uid, $id ) {
		$o = self::own_order( $uid, $id );
		if ( is_wp_error( $o ) ) { return $o; }
		if ( 'delivered' === self::kind( $o ) ) { return array( 'ok' => true, 'message' => 'Already delivered', 'counts' => self::counts( $uid ) ); }
		if ( 'out' !== self::kind( $o ) ) { return self::err( 'mdrv_bad_state', 'Order is not out for delivery.' ); }
		if ( ! self::lock( $id ) ) { return self::err( 'mdrv_busy', 'Try again.' ); }
		try {
			$o = self::fresh( $id );
			if ( ! $o || ! Mdrv_Dlv_Claim::still_mine( self::driver_of( $o ), $uid ) ) { return self::err( 'mdrv_forbidden', 'This order is not assigned to you.', 403 ); } // reassigned while we waited for the lock
			if ( 'out' !== self::kind( $o ) ) { return array( 'ok' => true, 'message' => 'Already ' . ( 'delivered' === self::kind( $o ) ? 'delivered' : 'updated' ), 'counts' => self::counts( $uid ) ); }
			$o->update_meta_data( 'mdrv_delivered_at', Mdrv_Dlv_Schema::utc( time() ) );
			$o->delete_meta_data( 'mdrv_route_sort' );
			$o->update_status( Mdrv_Dlv_Statuses::slug( 'delivered' ), 'Delivered by ' . self::name( $uid ) . '.' );
			Mdrv_Dlv_Schema::index_order( $o, 'delivered' );
			do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_DELIVERED, $o->get_meta( Mdrv_Keys::O_DELIVERED ) );
			do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_SORT, '' );
			do_action( 'mdrv_order_delivered', $o->get_id(), (int) $uid, (int) $uid );
		} finally { self::unlock( $id ); }
		Mdrv_Dlv_Routing::remember_last_stop( $uid, $o );
		Mdrv_Dlv_Routing::on_stops_changed( $uid, false, $o->get_id() );
		return array( 'ok' => true, 'message' => 'Delivered', 'counts' => self::counts( $uid ) );
	}

	/** Driver takes a FAILED stop of this route back out (customer asked again): same driver, last stop, no Google. */
	public static function redeliver( $uid, $id ) {
		$r = self::redeliver_try( $uid, $id );
		Mdrv_Dlv_Routing::settle( $uid ); // the lock is free now: record a finish that was waiting for it, whatever this attempt did
		return $r;
	}

	private static function redeliver_try( $uid, $id ) {
		$o = self::own_order( $uid, $id );
		if ( is_wp_error( $o ) ) { return $o; }
		if ( 'failed' !== self::kind( $o ) ) { return self::err( 'mdrv_bad_state', 'Only an order marked not delivered can be delivered again.' ); }
		$ref = Mdrv_Dlv_Routing::redeliver_refusal( $uid, $id );
		if ( $ref ) { return self::err( $ref[0], $ref[1] ); }
		if ( ! self::lock( $id ) ) { return self::err( 'mdrv_busy', 'Try again.' ); }
		if ( ! Mdrv_Dlv_Routing::lock_driver( $uid ) ) { self::unlock( $id ); return self::err( 'mdrv_busy', 'Try again.' ); } // never interleaves with a "route finished" decision
		try {
			$o = self::fresh( $id );
			if ( ! $o || ! Mdrv_Dlv_Claim::still_mine( self::driver_of( $o ), $uid ) ) { return self::err( 'mdrv_forbidden', 'This order is not assigned to you.', 403 ); }
			if ( 'failed' !== self::kind( $o ) ) { return self::err( 'mdrv_bad_state', 'Only an order marked not delivered can be delivered again.' ); }
			foreach ( array( 'mdrv_failed_at', 'mdrv_failed_reason', 'mdrv_failed_note', 'mdrv_started_at' ) as $m ) { $o->delete_meta_data( $m ); }
			foreach ( array( Mdrv_Keys::O_STARTED_AT, Mdrv_Keys::O_FAILED, Mdrv_Keys::O_FAILED_RSN, Mdrv_Keys::O_FAILED_NOTE ) as $m ) { do_action( 'mdrv_order_meta_written', $o->get_id(), $m, '' ); }
			$o->update_meta_data( 'mdrv_out_at', time() );
			// The customer asked for this redelivery and already had the "Out for Delivery" SMS and email: YITH SMS and our email would send them again.
			$quiet = static function ( $allow, $oid = 0 ) use ( $id ) { return (int) $oid === (int) $id ? false : $allow; };
			add_filter( 'ywsn_allow_sms_sending', $quiet, 10, 2 );
			add_filter( 'mdrv_order_email_allowed', $quiet, 10, 2 );
			add_filter( 'woocommerce_email_enabled_customer_out_for_delivery_order', '__return_false' ); // the vendor's out email, parallel run
			try {
				$o->update_status( Mdrv_Dlv_Statuses::slug( 'out' ), 'Out for delivery again (' . self::name( $uid ) . ' delivers again).' );
			} finally { remove_filter( 'ywsn_allow_sms_sending', $quiet, 10 ); remove_filter( 'mdrv_order_email_allowed', $quiet, 10 ); remove_filter( 'woocommerce_email_enabled_customer_out_for_delivery_order', '__return_false' ); }
			Mdrv_Dlv_Schema::index_order( $o, 'out' );
			do_action( 'mdrv_order_out', $o->get_id(), (int) $uid, (int) $uid );
		} finally { Mdrv_Dlv_Routing::unlock_driver( $uid ); self::unlock( $id ); }
		Mdrv_Dlv_Routing::reopen( $uid, $o );
		return array( 'ok' => true, 'message' => 'Out for delivery again', 'counts' => self::counts( $uid ) );
	}

	public static function failed( $uid, $id, $reason, $note ) {
		$o = self::own_order( $uid, $id );
		if ( is_wp_error( $o ) ) { return $o; }
		$reasons = Mdrv_Dlv_Text::reasons( Mdrv_Dlv_Settings::get( 'failed_reasons' ) );
		if ( 'failed' === self::kind( $o ) ) { return array( 'ok' => true, 'message' => 'Already marked not delivered', 'counts' => self::counts( $uid ) ); }
		if ( ! in_array( $reason, $reasons, true ) ) { return self::err( 'mdrv_bad_reason', 'Choose a reason.', 400 ); }
		if ( 'out' !== self::kind( $o ) ) { return self::err( 'mdrv_bad_state', 'Order is not out for delivery.' ); }
		$note = function_exists( 'mb_substr' ) ? mb_substr( sanitize_textarea_field( (string) $note ), 0, 500 ) : substr( sanitize_textarea_field( (string) $note ), 0, 500 );
		if ( ! self::lock( $id ) ) { return self::err( 'mdrv_busy', 'Try again.' ); }
		try {
			$o = self::fresh( $id );
			if ( ! $o || ! Mdrv_Dlv_Claim::still_mine( self::driver_of( $o ), $uid ) ) { return self::err( 'mdrv_forbidden', 'This order is not assigned to you.', 403 ); }
			if ( 'out' !== self::kind( $o ) ) { return array( 'ok' => true, 'message' => 'Already updated', 'counts' => self::counts( $uid ) ); }
			$o->update_meta_data( 'mdrv_failed_at', Mdrv_Dlv_Schema::utc( time() ) );
			$o->update_meta_data( 'mdrv_failed_reason', $reason );
			$o->update_meta_data( 'mdrv_failed_note', $note );
			$o->delete_meta_data( 'mdrv_route_sort' );
			// The old fields first: the status change sends the vendor's failed email, which reads them.
			do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_FAILED, $o->get_meta( Mdrv_Keys::O_FAILED ) );
			do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_FAILED_RSN, $reason );
			do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_FAILED_NOTE, $reason . ( '' !== $note ? '. ' . $note : '' ) );
			do_action( 'mdrv_order_meta_written', $o->get_id(), Mdrv_Keys::O_SORT, '' );
			$o->update_status( Mdrv_Dlv_Statuses::slug( 'failed' ), 'Not delivered: ' . $reason . ( '' !== $note ? '. ' . $note : '' ) );
			Mdrv_Dlv_Schema::index_order( $o, 'failed' );
			do_action( 'mdrv_order_failed', $o->get_id(), (int) $uid, (int) $uid );
		} finally { self::unlock( $id ); }
		Mdrv_Dlv_Routing::remember_last_stop( $uid, $o );
		Mdrv_Dlv_Routing::on_stops_changed( $uid, false, $o->get_id() );
		return array( 'ok' => true, 'message' => 'Marked not delivered', 'counts' => self::counts( $uid ) );
	}
}
