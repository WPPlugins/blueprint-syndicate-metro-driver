<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
defined( 'ABSPATH' ) || exit;

/** Pure routing helpers: vehicle profiles, distances, navigation links. No WordPress calls. Stop order and ETAs are a Pro feature, worked out on the licence server. */
class Mdrv_Dlv_Route_Planner {
	/** Is $now still the stops of the route $cached was drawn for, in the same order? Finished stops may be gone; anything else needs a new line. */
	public static function same_route( array $cached, array $now ) {
		if ( ! $now ) { return false; }
		$i = 0; $n = count( $cached );
		foreach ( $now as $id ) {
			while ( $i < $n && (int) $cached[ $i ] !== (int) $id ) { $i++; }
			if ( $i >= $n ) { return false; }
			$i++;
		}
		return true;
	}


	/** Vehicle profile. Motorcycle uses DRIVE (two-wheeler mode returns no route in dense cities). */
	public static function vehicle( $v ) {
		$v = strtolower( (string) $v );
		$p = array(
			'car'        => array( 'key' => 'car', 'label' => 'Car', 'mode' => 'DRIVE', 'nav' => 'driving', 'factor' => 1.0, 'traffic' => true ),
			'motorcycle' => array( 'key' => 'motorcycle', 'label' => 'Motorcycle', 'mode' => 'DRIVE', 'nav' => 'driving', 'factor' => 1.0, 'traffic' => true ),
			'bicycle'    => array( 'key' => 'bicycle', 'label' => 'Bicycle', 'mode' => 'BICYCLE', 'nav' => 'bicycling', 'factor' => 1.0, 'traffic' => false ),
			'ebike'      => array( 'key' => 'ebike', 'label' => 'E-bike', 'mode' => 'BICYCLE', 'nav' => 'bicycling', 'factor' => 0.7, 'traffic' => false ),
		);
		$v = ( 'e-bike' === $v ) ? 'ebike' : $v;
		return isset( $p[ $v ] ) ? $p[ $v ] : $p['car'];
	}

	/** Apply the vehicle time factor (e-bike x0.7) to a Google time in seconds. */
	public static function scale( $seconds, $vehicle ) {
		$p = self::vehicle( $vehicle );
		return (int) round( $seconds * $p['factor'] );
	}

	/** Haversine metres. */
	public static function distance_m( $lat1, $lng1, $lat2, $lng2 ) {
		$r = 6371000.0; $p1 = deg2rad( $lat1 ); $p2 = deg2rad( $lat2 );
		$a = pow( sin( ( $p2 - $p1 ) / 2 ), 2 ) + cos( $p1 ) * cos( $p2 ) * pow( sin( deg2rad( $lng2 - $lng1 ) / 2 ), 2 );
		return 2 * $r * asin( min( 1, sqrt( $a ) ) );
	}

	/** Straight-line matrix (seconds) used when Google is unavailable: metres x1.35 at $kmh. Points: [[lat,lng],...], index 0 = start. */
	public static function fallback_matrix( array $pts, $kmh = 18 ) {
		$m = array(); $ms = max( 1.0, $kmh / 3.6 );
		foreach ( $pts as $i => $a ) {
			foreach ( $pts as $j => $b ) {
				$m[ $i ][ $j ] = ( $i === $j ) ? 0 : (int) round( self::distance_m( $a[0], $a[1], $b[0], $b[1] ) * 1.35 / $ms );
			}
		}
		return $m;
	}

	/**
	 * Navigation links for one street address (never coordinates). No origin is given, so Google Maps and Waze start from the
	 * driver's current location. Bicycle and e-bike always use Google Maps. No toll parameters.
	 * @return array{web:string,ios:string,android:string,waze:string,app:string,note:string}
	 */
	public static function nav_links( $address, $vehicle, $nav_app ) {
		$p = self::vehicle( $vehicle ); $q = rawurlencode( $address );
		$web = 'https://www.google.com/maps/dir/?api=1&destination=' . $q . '&travelmode=' . $p['nav'] . '&dir_action=navigate';
		$ios = 'comgooglemaps://?daddr=' . $q . '&directionsmode=' . $p['nav'];
		$and = 'google.navigation:q=' . $q . '&mode=' . ( 'bicycling' === $p['nav'] ? 'b' : 'd' );
		$waze = 'https://waze.com/ul?q=' . $q . '&navigate=yes';
		$app = ( 'waze' === $nav_app && 'driving' === $p['nav'] ) ? 'waze' : 'google';
		$note = ( 'waze' === $nav_app && 'driving' !== $p['nav'] ) ? 'Waze has no bike routing, so Google Maps is used.' : '';
		return array( 'web' => $web, 'ios' => $ios, 'android' => $and, 'waze' => $waze, 'app' => $app, 'note' => $note );
	}
}
