<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Delivery module entry: driver portal, claiming, tracking, dispatch, customer emails.
 * Auto-included by the core loader; boots on 'mdrv_loaded'.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

define( 'MDRV_DLV_DIR', trailingslashit( __DIR__ ) );
define( 'MDRV_DLV_ROOT', dirname( __DIR__, 3 ) ); // plugin root

foreach ( array( 'route-planner', 'gps', 'privacy', 'text', 'net', 'claim', 'lang', 'units' ) as $mdrv_f ) {
	require_once MDRV_DLV_DIR . 'lib/class-mdrv-dlv-' . $mdrv_f . '.php';
}
foreach ( array( 'util', 'settings', 'schema', 'google', 'statuses', 'orders', 'routing', 'tracking', 'customer', 'dispatch', 'alerts', 'rest', 'portal', 'cron', 'emails' ) as $mdrv_f ) {
	require_once MDRV_DLV_DIR . 'class-mdrv-dlv-' . $mdrv_f . '.php';
}
unset( $mdrv_f );

// Load-time registrations (collected by core, executed later).
Mdrv_Dlv_Settings::register();
Mdrv_Dlv_Rest::routes();
Mdrv_Dlv_Cron::init();

function mdrv_delivery_boot() {
	static $done = false;
	if ( $done ) { return; }
	$done = true;
	if ( ! Mdrv_Dlv_Util::wc_ready() ) { return; } // No WooCommerce: no portal, tracking page or order hooks; the admin notice explains.
	Mdrv_Dlv_Settings::init();
	Mdrv_Dlv_Statuses::init();
	Mdrv_Dlv_Orders::init();
	Mdrv_Dlv_Customer::init();
	Mdrv_Dlv_Dispatch::init();
	Mdrv_Dlv_Alerts::init();
	Mdrv_Dlv_Portal::init();
	Mdrv_Dlv_Emails::init();
	// /me extensions (core reads these filters)
	add_filter( 'mdrv_me_out_for_delivery', function ( $v, $uid = 0 ) { $uid = $uid ? $uid : get_current_user_id(); return count( Mdrv_Dlv_Routing::stops( $uid ) ); }, 10, 2 );
	add_filter( 'mdrv_me_driver_assigned', function ( $v, $uid = 0 ) { $uid = $uid ? $uid : get_current_user_id(); return count( Mdrv_Dlv_Orders::list_for( $uid, 'assigned', 200 ) ); }, 10, 2 );
	add_filter( 'mdrv_me_last_fix_age', function ( $v, $uid = 0 ) { $f = Mdrv_Dlv_Tracking::current_fix( $uid ? $uid : get_current_user_id() ); return $f ? max( 0, time() - (int) $f['ts'] ) : null; }, 10, 2 );
	add_filter( 'mdrv_me_gps_interval', function ( $v, $uid = 0 ) { return (int) Mdrv_Dlv_Settings::get( 'gps_minutes' ) * 60; }, 10, 2 );
}
if ( did_action( 'mdrv_loaded' ) ) { mdrv_delivery_boot(); } else { add_action( 'mdrv_loaded', 'mdrv_delivery_boot' ); }

/** Tracking link for an order (other plugins use it for the out-for-delivery text). */
function mdrv_tracking_url( $order ) { return Mdrv_Dlv_Customer::tracking_url( $order ); }
/** Orders a driver currently holds (assigned + out). */
function mdrv_held_orders_count( $user_id ) { return Mdrv_Dlv_Orders::held_count( (int) $user_id ); }
