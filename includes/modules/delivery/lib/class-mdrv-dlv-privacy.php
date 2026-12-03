<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
defined( 'ABSPATH' ) || exit;

/** Pure customer-facing logic: grid pin, distance band, stage, short links. */
class Mdrv_Dlv_Privacy {
	/** Centre of the fixed grid cell holding the point. $cell_m is clamped to 30..300. */
	public static function grid_cell( $lat, $lng, $cell_m ) {
		$cell_m = max( 30, min( 300, (int) $cell_m ) );
		$dlat = $cell_m / 111320.0;
		$row = floor( $lat / $dlat );
		$clat = ( $row + 0.5 ) * $dlat;
		$dlng = $cell_m / ( 111320.0 * max( 0.01, cos( deg2rad( $clat ) ) ) );
		$col = floor( $lng / $dlng );
		return array( 'lat' => round( $clat, 6 ), 'lng' => round( ( $col + 0.5 ) * $dlng, 6 ), 'id' => $cell_m . ':' . (int) $row . ':' . (int) $col );
	}

	/** Within $radius_m of a [lat,lng] that must stay hidden from customers. */
	public static function near_hidden_point( $lat, $lng, $point, $radius_m = 500 ) {
		if ( ! is_array( $point ) || ! isset( $point[0], $point[1] ) ) { return false; }
		$dy = ( (float) $lat - (float) $point[0] ) * 111320.0;
		$dx = ( (float) $lng - (float) $point[1] ) * 111320.0 * cos( deg2rad( (float) $lat ) );
		return sqrt( $dx * $dx + $dy * $dy ) <= $radius_m;
	}

	public static function pin_size( $setting, $near_other_stop ) {
		return $near_other_stop ? 300 : max( 30, min( 150, (int) $setting ) );
	}

	/** Coarse distance in the store's unit (Mdrv_Dlv_Units). */
	public static function distance_band( $m ) {
		return Mdrv_Dlv_Units::band( $m );
	}

	/**
	 * Customer stage. Input keys: state (received|ready|assigned|out|delivered|failed|cancelled), stops_before,
	 * distance_m, eta_s, near_fixes (consecutive fixes within 120 m).
	 * @return array{code:string,label:string}
	 */
	public static function stage( array $o ) {
		$st = isset( $o['state'] ) ? $o['state'] : 'received';
		switch ( $st ) {
			case 'cancelled': return array( 'code' => 'cancelled', 'label' => 'Cancelled' );
			case 'delivered': return array( 'code' => 'delivered', 'label' => 'Delivered' );
			case 'failed':    return array( 'code' => 'failed', 'label' => 'We missed you' );
			case 'ready':     return array( 'code' => 'ready', 'label' => 'Packed and ready' );
			case 'assigned':  return array( 'code' => 'assigned', 'label' => 'Driver assigned' );
			case 'out':
				// GPS only: drivers tap Start as they leave the stop before.
				if ( isset( $o['near_fixes'] ) && $o['near_fixes'] >= 2 ) { return array( 'code' => 'outside', 'label' => 'Your driver is outside' ); }
				$sb = isset( $o['stops_before'] ) ? (int) $o['stops_before'] : 0;
				if ( $sb > 0 ) { return array( 'code' => 'on_the_way', 'label' => 'On the way' ); }
				$d = isset( $o['distance_m'] ) ? $o['distance_m'] : null; $e = isset( $o['eta_s'] ) ? $o['eta_s'] : null;
				if ( ( null !== $d && $d < 500 ) || ( null !== $e && $e < 180 ) ) { return array( 'code' => 'almost', 'label' => 'Almost there' ); }
				return array( 'code' => 'next', 'label' => "You're next" );
		}
		return array( 'code' => 'received', 'label' => 'Order received' );
	}

	/** "N stops before you" with correct plural. */
	public static function stops_before_text( $n ) { return $n . ( 1 === (int) $n ? ' stop' : ' stops' ) . ' before you'; }

	/** Short link code: base36(order id) + '-' + 8 hex chars of HMAC. */
	public static function short_code( $order_id, $secret ) {
		return base_convert( (string) (int) $order_id, 10, 36 ) . '-' . substr( hash_hmac( 'sha256', 'o' . (int) $order_id, $secret ), 0, 8 );
	}

	/** Order id for a valid code, else null (tampered). */
	public static function short_decode( $code, $secret ) {
		if ( ! is_string( $code ) || ! preg_match( '/^([0-9a-z]{1,12})-([0-9a-f]{8})$/', $code, $m ) ) { return null; }
		$id = (int) base_convert( $m[1], 36, 10 );
		if ( $id <= 0 ) { return null; }
		return hash_equals( self::short_code( $id, $secret ), $code ) ? $id : null;
	}
}
