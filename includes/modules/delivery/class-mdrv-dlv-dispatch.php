<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Dispatch: Live map data, Routes panel, assign / unassign UI. Exact positions and return times are dispatch-only. */
class Mdrv_Dlv_Dispatch {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }
	public static function init() {
		if ( Mdrv_Migrator::legacy_plugin_active() ) { return; } // parallel run: dispatch assigns in the legacy plugin only (no column, metabox, save or Live map here)
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'metabox' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save' ), 50, 1 ); // classic and HPOS; the metabox sits inside WooCommerce's own order form
		foreach ( array( 'manage_edit-shop_order_columns', 'manage_woocommerce_page_wc-orders_columns' ) as $f ) { add_filter( $f, array( __CLASS__, 'columns' ) ); }
		foreach ( array( 'woocommerce_page_wc-orders', 'edit-shop_order' ) as $sc ) {
			add_filter( 'bulk_actions-' . $sc, array( __CLASS__, 'bulk_actions' ) );
			add_filter( 'handle_bulk_actions-' . $sc, array( __CLASS__, 'handle_bulk' ), 10, 3 );
		}
		add_action( 'admin_notices', array( __CLASS__, 'bulk_notice' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column' ), 10, 2 );
	}

	public static function active_drivers() {
		$out = array();
		foreach ( get_users( array( 'role' => 'mdrv_driver', 'number' => 500, 'orderby' => 'display_name' ) ) as $u ) { if ( Mdrv_Dlv_Util::is_active_driver( $u->ID ) ) { $out[] = $u; } }
		return $out;
	}

	/** People on the road: no GPS or clock watch on a shared dispatch login (a desktop). */
	public static function tracked_drivers() {
		$shared = Mdrv_Caps::shared_logins();
		return array_values( array_filter( self::active_drivers(), function ( $u ) use ( $shared ) { return ! in_array( (int) $u->ID, $shared, true ); } ) );
	}

	public static function picker() {
		$out = array();
		foreach ( self::active_drivers() as $u ) {
			$out[] = array( 'id' => (int) $u->ID, 'name' => $u->display_name, 'available' => '0' !== (string) get_user_meta( $u->ID, Mdrv_Keys::U_AVAILABILITY, true ), 'clocked_in' => Mdrv_Dlv_Util::clocked_in( $u->ID ), 'held' => Mdrv_Dlv_Orders::held_count( $u->ID ) );
		}
		return $out;
	}

	private static function color( $age, $interval, $off ) {
		if ( $off ) { return 'grey'; }
		if ( null === $age ) { return 'red'; }
		if ( $age <= $interval + 60 ) { return 'green'; }
		return $age < 600 ? 'amber' : 'red';
	}

	public static function at_office( $lat, $lng ) {
		return (bool) apply_filters( 'mdrv_at_office', false, $lat, $lng ); // An add-on that knows an office location.
	}

	/** A point at the office IS the office: removed from the fix and trail, nulled on stops. Every other point is untouched. */
	public static function mask_row( array $row, $near ) {
		if ( ! empty( $row['fix'] ) && call_user_func( $near, $row['fix']['lat'], $row['fix']['lng'] ) ) {
			$row['fix'] = null;
		}
		if ( ! empty( $row['trail'] ) ) {
			$row['trail'] = array_values( array_filter( $row['trail'], function ( $p ) use ( $near ) {
				return ! call_user_func( $near, $p[0], $p[1] );
			} ) );
		}
		$stop = function ( $s ) use ( $near ) {
			if ( is_array( $s ) && isset( $s['lat'], $s['lng'] ) && call_user_func( $near, $s['lat'], $s['lng'] ) ) {
				$s['lat'] = null;
				$s['lng'] = null;
			}
			return $s;
		};
		foreach ( array( 'next', 'current' ) as $k ) {
			if ( ! empty( $row[ $k ] ) ) {
				$row[ $k ] = $stop( $row[ $k ] );
			}
		}
		foreach ( array( 'orders', 'stops_left', 'done' ) as $k ) {
			if ( ! empty( $row[ $k ] ) ) {
				$row[ $k ] = array_map( $stop, $row[ $k ] );
			}
		}
		return $row;
	}

	public static function live() {
		$c = get_transient( 'mdrv_dlv_live' );
		if ( is_array( $c ) ) { return $c; }
		$now = time(); $interval = max( 1, (int) Mdrv_Dlv_Settings::get( 'gps_minutes' ) ) * 60; $rows = array();
		foreach ( self::tracked_drivers() as $u ) {
			$uid = (int) $u->ID; $fix = Mdrv_Dlv_Tracking::current_fix( $uid ); $stops = Mdrv_Dlv_Routing::stops( $uid ); $held = Mdrv_Dlv_Orders::held_count( $uid );
			$clock = Mdrv_Dlv_Util::clocked_in( $uid ); $age = $fix ? max( 0, $now - (int) $fix['ts'] ) : null;
			$off = ( false === $clock && ! $held ) || ( null === $clock && ! $held && ( null === $age || $age > 600 ) );
			$alerts = array();
			if ( $held && ( null === $age || $age >= 600 ) && ( ! class_exists( 'Mdrv_Auth' ) || Mdrv_Auth::tracks_gps( $uid ) ) ) { $alerts[] = 'Tracking off with orders'; }
			if ( $fix && null !== $fix['accuracy'] && $fix['accuracy'] > 50 ) { $alerts[] = 'Low accuracy'; }
			if ( $fix && null !== $fix['battery'] && $fix['battery'] < 15 && empty( $fix['charging'] ) ) { $alerts[] = 'Battery under 15%'; }
			$list = array();
			foreach ( $stops as $i => $o ) { $g = Mdrv_Dlv_Orders::geo( $o ); $list[] = array( 'id' => $o->get_id(), 'number' => $o->get_order_number(), 'seq' => $i + 1, 'eta' => ( $e = (int) $o->get_meta( 'mdrv_eta_ts' ) ) ? Mdrv_Dlv_Util::iso( $e ) : null, 'city' => $o->get_shipping_city(), 'lat' => $g ? $g['lat'] : null, 'lng' => $g ? $g['lng'] : null, 'final' => (bool) $o->get_meta( 'mdrv_eta_final' ) ); }
			$rows[] = array(
				'id' => $uid, 'name' => $u->display_name, 'initial' => strtoupper( substr( $u->display_name, 0, 1 ) ), 'vehicle' => Mdrv_Dlv_Text::clean_plate( get_user_meta( $uid, 'mdrv_vehicle', true ) ), 'plate' => Mdrv_Dlv_Text::clean_plate( get_user_meta( $uid, 'mdrv_plate', true ) ),
				'clocked_in' => $clock, 'held' => $held, 'off_shift' => $off, 'color' => self::color( $age, $interval, $off ), 'alerts' => $alerts,
				'fix' => $fix ? array( 'lat' => $fix['lat'], 'lng' => $fix['lng'], 'age_s' => $age, 'accuracy' => $fix['accuracy'], 'heading' => $fix['heading'], 'speed' => $fix['speed'], 'battery' => $fix['battery'], 'charging' => ! empty( $fix['charging'] ), 'flag' => $fix['flag'], 'source' => $fix['source'] ) : null,
				'orders' => $list, 'next' => $list ? $list[0] : null, 'trail' => $fix ? Mdrv_Dlv_Tracking::trail( $uid, 720 ) : array(),
				'final_approach' => $list && $list[0]['final'] ? 'Final approach to #' . $list[0]['number'] : '',
			);
		}
		$c = array( 'server_time' => Mdrv_Dlv_Util::iso( $now ), 'drivers' => $rows );
		set_transient( 'mdrv_dlv_live', $c, 8 );
		return $c;
	}


	/** Dispatch Routes panel: planned stops in order (with points), done stops, last ping age, and the way back. Stored data only, no Google. Never reaches drivers. */
	/** Road path of the route. One Google call per route: kept while the driver works through it, a failed call waits 5 minutes. */
	private static function road_line( $uid, array $left, $fix, $vehicle ) {
		return (string) apply_filters( 'mdrv_route_road_line', '', $uid, $left, $fix, $vehicle ); // An add-on that draws road paths.
	}

	/** What dispatch sees for one order when a driver is picked on the Live map. */
	private static function stop_detail( $o ) {
		$items = array();
		foreach ( $o->get_items() as $it ) { $items[] = array( 'name' => $it->get_name(), 'qty' => (int) $it->get_quantity() ); }
		return array(
			'id' => $o->get_id(), 'customer' => trim( ( $o->get_shipping_first_name() ?: $o->get_billing_first_name() ) . ' ' . ( $o->get_shipping_last_name() ?: $o->get_billing_last_name() ) ),
			'address' => Mdrv_Dlv_Orders::address_line( $o ), 'phone' => (string) $o->get_billing_phone(), 'items' => $items,
			'total' => wp_strip_all_tags( html_entity_decode( (string) $o->get_formatted_order_total() ) ), 'pay' => (string) $o->get_payment_method_title(), 'note' => (string) $o->get_customer_note(), 'edit' => $o->get_edit_order_url(),
		);
	}

	public static function routes( $now = null ) {
		$now = null === $now ? time() : (int) $now; $rows = array();
		foreach ( self::active_drivers() as $u ) {
			$uid = (int) $u->ID; $stops = Mdrv_Dlv_Routing::stops( $uid ); $done = get_user_meta( $uid, 'mdrv_route_done', true ); $st = get_user_meta( $uid, 'mdrv_route_state', true );
			$assigned = array();
			foreach ( Mdrv_Dlv_Orders::list_for( $uid, 'assigned', 50 ) as $a ) { $assigned[] = array( 'number' => $a->get_order_number() ) + self::stop_detail( $a ); }
			if ( ! $stops && ! $assigned && ( ! is_array( $done ) || $now - (int) $done['at'] >= 3 * HOUR_IN_SECONDS ) ) { continue; }
			$fix = Mdrv_Dlv_Tracking::current_fix( $uid ); $pr = Mdrv_Dlv_Routing::prefs( $uid ); $left = array(); $finish = 0; $have = array();
			foreach ( $stops as $i => $o ) {
				$e = (int) $o->get_meta( 'mdrv_eta_ts' ); $finish = max( $finish, $e ); $g = Mdrv_Dlv_Orders::geo( $o ); $have[] = $o->get_id();
				$left[] = array( 'seq' => $i + 1, 'number' => $o->get_order_number(), 'eta' => $e ? Mdrv_Dlv_Util::iso( $e ) : null, 'lat' => $g ? $g['lat'] : null, 'lng' => $g ? $g['lng'] : null ) + self::stop_detail( $o );
			}
			$gone = array();
			if ( is_array( $st ) && ! empty( $st['route_ids'] ) ) {
				foreach ( array_slice( array_diff( $st['route_ids'], $have ), 0, 60 ) as $id ) {
					$o = wc_get_order( $id ); $k = $o ? Mdrv_Dlv_Orders::kind( $o ) : ''; if ( ! in_array( $k, array( 'delivered', 'failed' ), true ) ) { continue; }
					$g = Mdrv_Dlv_Orders::geo( $o ); $gone[] = array( 'number' => $o->get_order_number(), 'status' => $k, 'lat' => $g ? $g['lat'] : null, 'lng' => $g ? $g['lng'] : null ) + self::stop_detail( $o );
				}
			}
			$row = array(
				'id' => $uid, 'name' => $u->display_name, 'clocked_in' => Mdrv_Dlv_Util::clocked_in( $uid ), 'last_fix_age_s' => $fix ? $now - (int) $fix['ts'] : null,
				'area' => $stops ? (string) $stops[0]->get_shipping_city() : '', 'mode' => Mdrv_Dlv_Route_Planner::vehicle( $pr['vehicle'] )['label'],
				'current' => $left ? $left[0] : null, 'stops_left' => $left, 'road_line' => self::road_line( $uid, $left, $fix, $pr['vehicle'] ), 'assigned_orders' => $assigned, 'done' => $gone, 'finish' => $finish ? Mdrv_Dlv_Util::iso( $finish ) : null,
				'route_min' => is_array( $st ) && isset( $st['cur_total'] ) && $stops ? (int) round( $st['cur_total'] / 60 ) : null,
				'flags' => is_array( get_user_meta( $uid, 'mdrv_flags_active', true ) ) ? array_keys( get_user_meta( $uid, 'mdrv_flags_active', true ) ) : array(),
				'reordered' => ( is_array( $st ) && ! empty( $st['reordered'] ) && $st['delta_s'] > 0 ) ? sprintf( 'reordered by driver (+%d min)', max( 1, (int) round( $st['delta_s'] / 60 ) ) ) : '',
				'finished_banner' => '', 'back' => null, 'return_min' => null,
			);
			if ( ! $stops && is_array( $done ) ) {
				$bm = ( isset( $done['back_s'] ) && null !== $done['back_s'] ) ? max( 1, (int) round( $done['back_s'] / 60 ) ) : null;
				$row['return_min'] = $bm;
				$row['back'] = apply_filters( 'mdrv_route_back_info', null, $uid, $done, $now );
				$row['finished_banner'] = null !== $bm ? sprintf( '%s finished the route at %s, about %d min back to the office.', $u->display_name, wp_date( 'g:ia', (int) $done['at'] ), $bm ) : sprintf( '%s finished the route at %s.', $u->display_name, wp_date( 'g:ia', (int) $done['at'] ) );
			}
			$rows[] = $row; // Dispatch works at the office and sees real positions; AI output is masked in its own tool.
		}
		return array( 'server_time' => Mdrv_Dlv_Util::iso( $now ), 'server_ts' => $now, 'tz' => (string) wp_timezone_string(), 'routes' => $rows );
	}

	// ---- admin ---------------------------------------------------------------------------------------------------------

	public static function menu() {
		add_menu_page( 'Delivery Drivers', 'Delivery Drivers', Mdrv_Caps::DISPATCH, 'mdrv-live', array( __CLASS__, 'page' ), 'dashicons-car', 56 );
		add_submenu_page( 'mdrv-live', 'Live map', 'Live map', Mdrv_Caps::DISPATCH, 'mdrv-live', array( __CLASS__, 'page' ) );
		add_filter( 'mdrv_admin_parent_slug', function () { return 'mdrv-live'; } ); // Plugin settings sit here (Mdrv_Admin::menu runs later).
	}

	public static function default_center() {
		$lat = Mdrv_Dlv_Settings::get( 'map_start_lat' ); $lng = Mdrv_Dlv_Settings::get( 'map_start_lng' );
		if ( '' !== $lat && '' !== $lng ) { return array( (float) $lat, (float) $lng ); }
		$c = apply_filters( 'mdrv_default_map_center', array( 39.8283, -98.5795 ) ); // geographic centre of the contiguous US
		$o = Mdrv_Dlv_Routing::office();
		if ( $o && Mdrv_Dlv_Route_Planner::distance_m( $o[0], $o[1], $c[0], $c[1] ) < 1000 ) { $c = array( $c[0] + 0.5, $c[1] ); }
		return $c;
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'mdrv-live' ) || ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return; }
		wp_enqueue_style( 'mdrv-live', Mdrv_Dlv_Util::asset( 'css/mdrv-live.css' ), array(), Mdrv_Dlv_Util::asset_ver( 'css/mdrv-live.css' ) );
		$key = Mdrv_Dlv_Google::key( 'maps_js' );
		if ( $key ) { wp_enqueue_script( 'mdrv-gmaps', add_query_arg( array( 'key' => $key, 'v' => 'weekly' ), 'https://maps.googleapis.com/maps/api/js' ), array(), null, true ); } // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Google's own loader; a version query would be ignored
		wp_enqueue_script( 'mdrv-live-core', Mdrv_Dlv_Util::asset( 'js/mdrv-live-core.js' ), array(), Mdrv_Dlv_Util::asset_ver( 'js/mdrv-live-core.js' ), true );
		wp_enqueue_script( 'mdrv-live', Mdrv_Dlv_Util::asset( 'js/mdrv-live.js' ), array( 'mdrv-live-core' ), Mdrv_Dlv_Util::asset_ver( 'js/mdrv-live.js' ), true );
		wp_localize_script( 'mdrv-live', 'MdrvLive', array(
			'root' => esc_url_raw( rest_url( 'metro-driver/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'ajax' => admin_url( 'admin-ajax.php' ), 'tz' => (string) wp_timezone_string(), 'units' => Mdrv_Dlv_Units::unit(), 'refresh' => 12, 'center' => self::default_center(), 'hasMap' => (bool) $key,
		) );
	}

	public static function page() {
		if ( ! current_user_can( Mdrv_Caps::DISPATCH ) ) { wp_die( 'Not allowed', 403 ); }
		echo '<div class="wrap mdrv-live"><h1>Live map</h1><div class="mdrv-live-bar"><label><input type="checkbox" id="mdrv-show-off"> Show off-shift drivers</label> <span id="mdrv-live-age"></span></div>';
		echo '<div class="mdrv-live-grid"><div id="mdrv-map" role="application" aria-label="Live map"></div><aside id="mdrv-panel" aria-live="polite"></aside></div></div>';
	}

	public static function columns( $c ) {
		$out = array();
		foreach ( $c as $k => $v ) { $out[ $k ] = $v; if ( 'order_status' === $k ) { $out['mdrv_driver'] = 'Driver'; } } // beside the status: further right it is off screen on a laptop
		if ( ! isset( $out['mdrv_driver'] ) ) { $out['mdrv_driver'] = 'Driver'; }
		return $out;
	}

	public static function column( $col, $order ) {
		if ( 'mdrv_driver' !== $col ) { return; }
		$o = is_object( $order ) ? $order : wc_get_order( $order );
		$d = $o ? (int) $o->get_meta( 'mdrv_driver_id' ) : 0;
		echo $d ? esc_html( Mdrv_Dlv_Orders::name( $d ) ) : '&mdash;';
	}

	/** The orders list Bulk actions dropdown, with a group holding one option per driver. */
	public static function bulk_items( array $actions, array $drivers ) {
		$group = array();
		foreach ( $drivers as $d ) { $group[ 'mdrv_assign_' . (int) $d['id'] ] = 'Assign to ' . $d['name']; } // The order list can show the options without their group label.
		$group['mdrv_unassign'] = 'Unassign driver';
		$actions['Assign driver'] = $group;
		return $actions;
	}

	public static function bulk_driver_id( $action ) {
		return preg_match( '/^mdrv_assign_\K\d+$/', (string) $action, $m ) ? (int) $m[0] : 0;
	}

	public static function bulk_actions( $actions ) {
		return current_user_can( Mdrv_Caps::DISPATCH ) ? self::bulk_items( $actions, self::picker() ) : $actions;
	}

	public static function handle_bulk( $redirect, $action, $ids ) {
		$driver = self::bulk_driver_id( $action );
		if ( ( ! $driver && 'mdrv_unassign' !== $action ) || ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return $redirect; }
		$ok = 0; $bad = 0; $uid = get_current_user_id();
		foreach ( array_slice( array_map( 'intval', (array) $ids ), 0, 50 ) as $id ) {
			$r = $driver ? Mdrv_Dlv_Orders::assign( $id, $driver, $uid ) : Mdrv_Dlv_Orders::unassign( $id, $uid );
			if ( is_wp_error( $r ) ) { $bad++; } else { $ok++; }
		}
		delete_transient( 'mdrv_dlv_live' );
		return add_query_arg( array( 'mdrv_assigned' => $ok, 'mdrv_assign_failed' => $bad ) , $redirect );
	}

	public static function bulk_notice() {
		if ( ! isset( $_GET['mdrv_assigned'] ) || ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken
		$ok = absint( $_GET['mdrv_assigned'] ); $bad = isset( $_GET['mdrv_assign_failed'] ) ? absint( $_GET['mdrv_assign_failed'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken
		printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', $bad ? 'warning' : 'success', esc_html( $ok . ' order(s) updated.' . ( $bad ? ' ' . $bad . ' could not be changed.' : '' ) ) );
	}

	public static function metabox() {
		if ( ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return; }
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'mdrv_driver', 'Driver', array( __CLASS__, 'metabox_html' ), $screen, 'side', 'high' );
	}

	public static function metabox_html( $post_or_order ) {
		$o = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $o ) { return; }
		$cur = (int) $o->get_meta( 'mdrv_driver_id' );
		// No inner <form>: a nested form overrides the order form's action/editpost/_wpnonce and breaks saving the order.
		wp_nonce_field( 'mdrv_dlv_assign_' . $o->get_id(), 'mdrv_assign_nonce' );
		echo '<select name="mdrv_driver_id" style="width:100%"><option value="0">Unassigned</option>';
		foreach ( self::picker() as $d ) {
			printf( '<option value="%d"%s>%s</option>', (int) $d['id'], selected( $cur, $d['id'], false ), esc_html( $d['name'] . ( true === $d['clocked_in'] ? ' (clocked in)' : '' ) . ( $d['available'] ? '' : ' (off duty)' ) . ' - ' . $d['held'] . ' held' ) );
		}
		echo '</select>';
		class_exists( 'Mdrv_Features' ) && Mdrv_Features::pro_hint( __( 'With Pro: route order, delivery times for the customer and a text when the driver is close.', 'blueprint-syndicate-metro-driver' ) );
	}

	/** Runs inside the order save (woocommerce_process_shop_order_meta). Quiet when our field is not on the form. */
	public static function save( $order_id ) {
		$order_id = (int) $order_id;
		if ( ! isset( $_POST['mdrv_assign_nonce'] ) || ! current_user_can( Mdrv_Caps::DISPATCH ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['mdrv_assign_nonce'] ) ), 'mdrv_dlv_assign_' . $order_id ) ) { return; }
		$o = wc_get_order( $order_id );
		if ( ! $o ) { return; }
		$d = isset( $_POST['mdrv_driver_id'] ) ? absint( wp_unslash( $_POST['mdrv_driver_id'] ) ) : 0;
		if ( $d === (int) $o->get_meta( 'mdrv_driver_id' ) ) { return; }
		$r = $d ? Mdrv_Dlv_Orders::assign( $order_id, $d, get_current_user_id() ) : Mdrv_Dlv_Orders::unassign( $order_id, get_current_user_id() );
		if ( is_wp_error( $r ) && class_exists( 'WC_Admin_Meta_Boxes' ) ) { WC_Admin_Meta_Boxes::add_error( $r->get_error_message() ); }
	}
}
