<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Adapter between the delivery code (short internal names) and the core settings store (Mdrv_Settings, catalog keys).
 * Registers the Routing, Customer tracking and Google API keys sections.
 */
class Mdrv_Dlv_Settings {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }
	/** internal name => array( core key, type, default ). Types: bool int float str arr */
	public static function map() {
		return (array) apply_filters( 'mdrv_dlv_settings_map', array(
			'status_ready' => array( 'status_ready', 'str', 'processing' ), 'status_assigned' => array( 'status_assigned', 'str', 'driver-assigned' ),
			'status_out' => array( 'status_out', 'str', 'out-for-delivery' ), 'status_delivered' => array( 'status_delivered', 'str', 'completed' ),
			'status_failed' => array( 'status_failed', 'str', 'failed-delivery' ),
			'portal_slug' => array( 'portal_slug', 'str', 'driver' ), 'tracking_slug' => array( 'tracking_slug', 'str', 'tracking' ), 'short_prefix' => array( 'link_prefix', 'str', 't' ),
			'dispatch_phone' => array( 'dispatch_phone', 'str', '' ), 'brand_title' => array( 'brand_title', 'str', '' ), 'brand_subtitle' => array( 'brand_subtitle', 'str', '' ),
			'brand_color' => array( 'brand_button_bg', 'str', '' ), 'portal_theme' => array( 'portal_theme', 'str', 'dark' ),
			'paid_statuses' => array( 'paid_statuses', 'arr', array( 'processing', 'completed' ) ), 'store_phone' => array( 'store_phone', 'str', '' ),
			'self_claim' => array( 'self_claim', 'bool', 1 ), 'show_waiting' => array( 'show_waiting_orders', 'bool', 1 ), 'claim_limit' => array( 'claim_limit', 'int', 0 ), 'claim_map' => array( 'claim_map', 'bool', 0 ),
			'show_contact' => array( 'show_customer', 'bool', 1 ), 'show_products' => array( 'show_products', 'bool', 1 ), 'show_prices' => array( 'show_prices', 'bool', 0 ), 'show_billing' => array( 'show_billing', 'bool', 0 ),
			'failed_reasons' => array( 'failed_reasons', 'arr', array( 'No answer', 'Wrong address', 'Customer refused' ) ), 'default_nav' => array( 'nav_app', 'str', 'google_maps' ),
			'gps_minutes' => array( 'gps_cadence_min', 'int', 3 ), 'final_on' => array( 'gps_final_boost', 'bool', 1 ), 'final_interval' => array( 'gps_final_interval_s', 'int', 60 ),
			'final_distance' => array( 'gps_final_distance_m', 'int', 1000 ), 'pin_m' => array( 'approx_cell_m', 'int', 50 ), 'map_start' => array( 'public_map_center', 'str', '' ),
			'show_name' => array( 'show_driver_name', 'bool', 1 ), 'show_photo' => array( 'show_driver_photo', 'bool', 1 ), 'show_phone' => array( 'show_driver_phone', 'bool', 0 ),
			'portal_gps_s' => array( 'browser_gps_interval_s', 'int', 120 ), 'retention_days' => array( 'gps_retention_days', 'int', 30 ), 'tracking_toggle' => array( 'tracking_toggle', 'bool', 1 ),
		) ); // Add-ons add their own settings here.
	}

	/** A list setting as trimmed non-empty scalar strings (migrated stores hold arrays, new ones a comma string; nested arrays are flattened). */
	public static function to_list( $v ) {
		if ( ! is_array( $v ) ) { $v = '' === (string) $v ? array() : explode( ',', (string) $v ); }
		$out = array();
		array_walk_recursive( $v, function ( $x ) use ( &$out ) { if ( is_scalar( $x ) && '' !== ( $x = trim( (string) $x ) ) ) { $out[] = $x; } } );
		return $out;
	}

	/** Status slugs as WooCommerce reports them (no wc- prefix) from a stored list or comma string. */
	public static function slugs( $v ) {
		return array_map( function ( $x ) { return 0 === strpos( $x, 'wc-' ) ? substr( $x, 3 ) : $x; }, self::to_list( $v ) );
	}

	public static function get( $k ) {
		$m = self::map();
		if ( 'portal_gps_min' === $k ) { return max( 1, (int) round( self::get( 'portal_gps_s' ) / 60 ) ); }
		if ( 'brand_logo' === $k ) { $id = (int) Mdrv_Settings::get( 'brand_logo_id', 0 ); return $id ? (string) wp_get_attachment_image_url( $id, 'medium' ) : ''; }
		if ( 'map_start_lat' === $k || 'map_start_lng' === $k ) { $p = self::map_start(); return $p ? $p['map_start_lat' === $k ? 0 : 1] : ''; }
		if ( ! isset( $m[ $k ] ) ) { return apply_filters( 'mdrv_dlv_setting', null, $k ); } // Derived values an add-on answers.
		list( $ck, $t, $def ) = $m[ $k ];
		$v = Mdrv_Settings::get( $ck, $def );
		switch ( $t ) {
			case 'bool': return (int) (bool) $v;
			case 'int': return (int) $v;
			case 'float': return (float) $v;
			case 'arr': return self::to_list( $v );
		}
		if ( 'default_nav' === $k ) { return 'waze' === $v ? 'waze' : 'google'; }
		if ( 'brand_color' === $k && '' === (string) $v ) { return '#2563eb'; }
		return (string) $v;
	}

	/** Map start point (lat,lng rounded to 3 decimals); refused when within 1 km of the office. */
	private static function map_start() {
		$raw = trim( (string) Mdrv_Settings::get( 'public_map_center', '' ) );
		if ( ! preg_match( '/^(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)$/', $raw, $m ) ) { return null; }
		$p = array( round( (float) $m[1], 3 ), round( (float) $m[2], 3 ) );
		$o = Mdrv_Dlv_Routing::office();
		return ( $o && Mdrv_Dlv_Route_Planner::distance_m( $o[0], $o[1], $p[0], $p[1] ) < 1000 ) ? null : $p;
	}

	/** All values by internal name. */
	public static function all() {
		$out = array();
		foreach ( array_keys( self::map() ) as $k ) { $out[ $k ] = self::get( $k ); }
		foreach ( (array) apply_filters( 'mdrv_dlv_derived_keys', array( 'brand_logo', 'portal_gps_min', 'map_start_lat', 'map_start_lng' ) ) as $k ) { $out[ $k ] = self::get( $k ); }
		return $out;
	}

	/** Register Routing, Customer tracking and Google sections with the core settings API (load time). */
	public static function register() {
		if ( ! class_exists( 'Mdrv_Settings' ) ) { return; }
		$cb = function ( $l, $d ) { return array( 'label' => $l, 'type' => 'checkbox', 'default' => $d ); };
		$nu = function ( $l, $d, $min, $max ) { return array( 'label' => $l, 'type' => 'number', 'default' => $d, 'min' => $min, 'max' => $max ); };
		$tx = function ( $l, $d = '', $fmt = '' ) { return array( 'label' => $l, 'type' => 'text', 'default' => $d ) + ( $fmt ? array( 'format' => $fmt ) : array() ); };
		$m = self::map();
		Mdrv_Settings::register_section( 'tracking', 'Customer tracking', array(
			'gps_cadence_min' => $nu( 'Routine GPS interval (minutes)', 3, 1, 10 ), 'gps_final_boost' => $cb( 'Faster GPS in the final approach', 1 ),
			'gps_final_interval_s' => $nu( 'Final approach interval (seconds)', 60, 30, 180 ), 'gps_final_distance_m' => $nu( 'Final approach distance (metres)', 1000, 300, 3000 ),
			'approx_cell_m' => $nu( 'Customer map pin size (metres)', 50, 30, 150 ), 'public_map_center' => $tx( 'Live map default location "lat,lng" with 3 decimals, e.g. 12.345,-67.890 (never the office)', '', 'latlng' ),
			'show_driver_name' => $cb( 'Show driver name to customers', 1 ), 'show_driver_photo' => $cb( 'Show driver photo / initial', 1 ), 'show_driver_phone' => $cb( 'Show "Call driver" while on the way', 0 ),
			'store_phone' => $tx( 'Store phone (Call <store>)', '', 'phone' ),
			'browser_gps_interval_s' => $nu( 'Browser GPS interval (seconds, normal browser only)', 120, 60, 600 ), 'gps_retention_days' => $nu( 'Keep GPS fixes (days)', 30, 1, 365 ),
			'tracking_toggle' => $cb( 'Driver tracking on', 1 ),
		), array( 'order' => 40, 'cap' => Mdrv_Caps::TRACKING_EDITOR ) );
		$f = array( 'google_browser_key' => array( 'label' => 'Browser key (printed into pages, restrict by referrer)', 'type' => 'secret', 'default' => '' ), 'google_server_key' => array( 'label' => 'Server key (never printed, restrict by IP)', 'type' => 'secret', 'default' => '' ) );
		$f['google_cap_geocode'] = $nu( 'Daily cap: geocoding requests (order addresses)', 500, 10, 10000 );
		$f['google_cap_geocode_area'] = $nu( 'Daily cap: area-name lookups (customer tracking map)', 100, 10, 10000 );
		foreach ( Mdrv_Dlv_Google::services() as $s => $meta ) {
			$opts = 'browser' === $meta[0] ? array( 'browser' => 'Same as Browser', 'own' => 'Its own key' ) : array( 'server' => 'Same as Server', 'browser' => 'Same as Browser', 'own' => 'Its own key' );
			$f[ 'google_mode_' . $s ] = array( 'label' => $meta[1] . ': key', 'type' => 'select', 'options' => $opts, 'default' => $meta[0] );
			$f[ 'google_own_' . $s ] = array( 'label' => $meta[1] . ': own key', 'type' => 'secret', 'default' => '' );
		}
		Mdrv_Settings::register_section( 'google', 'Google API keys', $f, array( 'order' => 35, 'cap' => Mdrv_Caps::SETTINGS, 'render' => array( 'Mdrv_Dlv_Google', 'render_test_buttons' ) ) );
	}


	public static function init() { add_action( 'wp_ajax_mdrv_dlv_test_key', array( 'Mdrv_Dlv_Google', 'ajax_test' ) ); }
	public static function can_settings() { return current_user_can( Mdrv_Caps::SETTINGS ); }
}
