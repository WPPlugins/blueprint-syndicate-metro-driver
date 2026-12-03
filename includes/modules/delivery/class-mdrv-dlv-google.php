<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Google keys per service and the server-side Google calls (Routes, Geocoding). Keys are never logged. */
class Mdrv_Dlv_Google {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }
	const OPT = 'mdrv_dlv_google';

	public static function services() {
		return array(
			'maps_js'      => array( 'browser', 'Maps JavaScript (portal and Live map)' ),
			'geocoder_js'  => array( 'browser', 'Geocoder (browser)' ),
			'geocoding'    => array( 'server', 'Geocoding (server)' ),
		) + (array) apply_filters( 'mdrv_google_services', array() ); // Services an add-on calls.
	}

	public static function base_key( $which ) {
		return (string) Mdrv_Settings::get( 'google_' . $which . '_key', '' ); // MDRV_GOOGLE_SERVER_KEY constant wins inside get()
	}

	/** Key for a service. A browser service can never resolve to the server key. */
	public static function key( $service ) {
		$svc = self::services();
		if ( ! isset( $svc[ $service ] ) ) { return ''; }
		$kind = $svc[ $service ][0];
		$legacy = Mdrv_Settings::get( 'google_key_modes', array() ); // migrated modes
		$mode = Mdrv_Settings::get( 'google_mode_' . $service, '' );
		if ( '' === $mode || ( $mode === $kind && is_array( $legacy ) && isset( $legacy[ $service ] ) ) ) { $mode = ( is_array( $legacy ) && isset( $legacy[ $service ] ) ) ? (string) $legacy[ $service ] : $kind; }
		if ( 'browser' === $kind && 'server' === $mode ) { return ''; }
		if ( 'own' === $mode ) { $key = (string) Mdrv_Settings::get( 'google_own_' . $service, '' ); }
		else { $key = self::base_key( 'server' === $mode ? 'server' : 'browser' ); }
		if ( 'browser' === $kind && '' !== $key && $key === self::base_key( 'server' ) && self::base_key( 'server' ) !== self::base_key( 'browser' ) ) { return ''; }
		return $key;
	}

	// ---- spend guard: every billable call goes through allow() ---------------------------------------------------------

	const USAGE = 'mdrv_google_usage';

	public static function caps() {
		return array(
			'geocode' => (int) Mdrv_Settings::get( 'google_cap_geocode', 500 ), 'geocode_area' => (int) Mdrv_Settings::get( 'google_cap_geocode_area', 100 ),
		) + (array) apply_filters( 'mdrv_google_caps', array() ); // Caps of the services an add-on calls.
	}

	/** Usage rows keep only today (site timezone): { 'Y-m-d': { matrix_elements, routes, geocode, alerted: { sku: 1 } } }. */
	public static function usage() {
		$d = wp_date( 'Y-m-d' ); $u = get_option( self::USAGE, array() );
		$row = ( is_array( $u ) && isset( $u[ $d ] ) && is_array( $u[ $d ] ) ) ? $u[ $d ] : array();
		return array( $d, $row + array( 'matrix_elements' => 0, 'routes' => 0, 'geocode' => 0, 'geocode_area' => 0, 'alerted' => array() ) );
	}

	public static function used( $sku ) { $r = self::usage(); return (int) $r[1][ $sku ]; }

	/**
	 * Gate for one billable request of $units. False = do not call Google (kill switch or daily cap); the caller falls back.
	 * The spend is counted here, before the HTTP call. shortcut: read-modify-write of one option, a race can overshoot a cap by a request or two; upgrade to an atomic counter if caps ever need to be exact.
	 */
	public static function allow( $sku, $units ) {
		if ( defined( 'MDRV_GOOGLE_OFF' ) && MDRV_GOOGLE_OFF ) { return false; }
		list( $day, $row ) = self::usage(); $cap = self::caps();
		if ( $row[ $sku ] + $units > $cap[ $sku ] ) {
			if ( empty( $row['alerted'][ $sku ] ) ) {
				$row['alerted'][ $sku ] = 1; update_option( self::USAGE, array( $day => $row ), false );
				do_action( 'mdrv_staff_alert', 'google_cap', 0, sprintf( 'Google daily limit reached for %s (%d of %d). Google calls stop for today and routes use straight-line estimates until midnight.', str_replace( '_', ' ', $sku ), $row[ $sku ], $cap[ $sku ] ), array() );
			}
			return false;
		}
		$row[ $sku ] += $units; update_option( self::USAGE, array( $day => $row ), false );
		return true;
	}

	/** One line for the settings page: today's usage against the caps. */
	public static function usage_line() {
		list( , $row ) = self::usage(); $c = self::caps();
		return (string) apply_filters( 'mdrv_google_usage_line', sprintf( 'Google usage today: geocoding %d / %d, area names %d / %d. Calls stop at the cap until midnight (site time).', $row['geocode'], $c['geocode'], $row['geocode_area'], $c['geocode_area'] ), $row, $c );
	}

	public static function render_test_buttons() {
		$n = wp_create_nonce( 'mdrv_dlv_test_key' );
		echo '<p><strong>' . esc_html( self::usage_line() ) . '</strong></p>';
		echo '<p>Test a saved key: <button type="button" class="button mdrv-test-key" data-which="browser">Test browser key</button> <button type="button" class="button mdrv-test-key" data-which="server">Test server key</button> <span class="mdrv-test-out"></span></p>';
		wp_enqueue_script( 'mdrv-test-key', Mdrv_Dlv_Util::asset( 'js/mdrv-test-key.js' ), array(), Mdrv_Dlv_Util::asset_ver( 'js/mdrv-test-key.js' ), true );
		wp_localize_script( 'mdrv-test-key', 'MdrvTestKey', array( 'nonce' => $n ) );
	}

	public static function ajax_test() {
		check_ajax_referer( 'mdrv_dlv_test_key' );
		if ( ! current_user_can( Mdrv_Caps::SETTINGS ) ) { wp_send_json_error( array( 'message' => 'Not allowed' ), 403 ); }
		$which = isset( $_POST['which'] ) && 'browser' === sanitize_key( wp_unslash( $_POST['which'] ) ) ? 'browser' : 'server';
		$k = self::base_key( $which );
		if ( '' === $k ) { wp_send_json_success( array( 'message' => 'No key saved.' ) ); }
		if ( 'browser' === $which ) { wp_send_json_success( array( 'message' => 'Saved. A referrer-restricted browser key is verified when a map loads.' ) ); }
		if ( ! self::allow( 'geocode', 1 ) ) { wp_send_json_success( array( 'message' => 'Google calls are switched off or at today\'s limit.' ) ); }
		$r = self::get_json( 'https://maps.googleapis.com/maps/api/geocode/json', array( 'address' => self::test_address(), 'key' => $k ) );
		$ok = $r && isset( $r['status'] ) && in_array( $r['status'], array( 'OK', 'ZERO_RESULTS' ), true ); // ZERO_RESULTS: the key was accepted.
		wp_send_json_success( array( 'message' => $ok ? 'Key works (Geocoding).' : 'Google refused the key' . ( isset( $r['status'] ) ? ' (' . preg_replace( '/[^A-Z_]/', '', (string) $r['status'] ) . ')' : '' ) . '.' ) );
	}

	/** Address for the key test: the WooCommerce store address, else its city and country (WooCommerce > Settings > General). */
	public static function test_address() {
		$cc    = explode( ':', (string) get_option( 'woocommerce_default_country', '' ), 2 ); // "US:TX" or "GB".
		$parts = array( get_option( 'woocommerce_store_address', '' ), get_option( 'woocommerce_store_city', '' ), get_option( 'woocommerce_store_postcode', '' ), isset( $cc[1] ) ? $cc[1] : '', $cc[0] );
		$parts = array_values( array_filter( array_map( 'trim', array_map( 'strval', $parts ) ), 'strlen' ) );
		return $parts ? implode( ', ', $parts ) : 'Main Street'; // Any address proves the key; this one exists almost everywhere.
	}

	/** GET JSON; the URL (which holds the key) is never logged. */
	private static function get_json( $url, array $q ) {
		$res = wp_remote_get( add_query_arg( $q, $url ), array( 'timeout' => 8, 'sslverify' => true ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) { return null; }
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		return is_array( $j ) ? $j : null;
	}

	public static function post_json( $url, $key, $mask, array $body ) {
		$res = wp_remote_post( $url, array( 'timeout' => 10, 'sslverify' => true, 'headers' => array( 'Content-Type' => 'application/json', 'X-Goog-Api-Key' => $key, 'X-Goog-FieldMask' => $mask ), 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) { return null; }
		$j = json_decode( wp_remote_retrieve_body( $res ), true );
		return is_array( $j ) ? $j : null;
	}

	/** Geocode a street address. @return array|null [lat,lng,formatted,location type] */
	public static function geocode( $address ) {
		$k = self::key( 'geocoding' );
		if ( '' === $k || '' === trim( $address ) || ! self::allow( 'geocode', 1 ) ) { return null; }
		$j = self::get_json( 'https://maps.googleapis.com/maps/api/geocode/json', array( 'address' => $address, 'key' => $k ) );
		if ( ! $j || 'OK' !== ( isset( $j['status'] ) ? $j['status'] : '' ) || empty( $j['results'][0]['geometry']['location'] ) ) { return null; }
		$l = $j['results'][0]['geometry']['location'];
		return array( (float) $l['lat'], (float) $l['lng'], isset( $j['results'][0]['formatted_address'] ) ? (string) $j['results'][0]['formatted_address'] : '', isset( $j['results'][0]['geometry']['location_type'] ) ? (string) $j['results'][0]['geometry']['location_type'] : '' );
	}

	/** Neighbourhood name for a grid cell centre; cached by the caller. */
	public static function neighbourhood( $lat, $lng ) {
		$k = self::key( 'geocoding' );
		if ( '' === $k || ! self::allow( 'geocode_area', 1 ) ) { return ''; } // its own SKU: public tracking can never use up the order-address cap
		$j = self::get_json( 'https://maps.googleapis.com/maps/api/geocode/json', array( 'latlng' => $lat . ',' . $lng, 'result_type' => 'neighborhood|sublocality', 'key' => $k ) );
		if ( ! $j || empty( $j['results'][0]['address_components'][0]['long_name'] ) ) { return ''; }
		return sanitize_text_field( $j['results'][0]['address_components'][0]['long_name'] );
	}

}
