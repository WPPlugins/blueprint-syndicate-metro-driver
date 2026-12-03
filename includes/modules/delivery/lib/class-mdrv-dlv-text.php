<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
defined( 'ABSPATH' ) || exit;

/** Pure text helpers for customer messages and sanitising. */
class Mdrv_Dlv_Text {
	/** Address forms to try, most exact first: whole, without the unit, then the ZIP area as a last resort. */
	public static function geocode_candidates( $line1, $line2, $city, $state, $zip ) {
		$join = function ( array $p ) { return implode( ', ', array_filter( array_map( 'trim', $p ), 'strlen' ) ); };
		$street = preg_replace( '/\s*(,|\s)\s*(apt\.?|apartment|unit|suite|ste\.?|floor|fl\.?|bsmt|basement|#)\s*[\w\/-]*.*$/i', '', trim( (string) $line1 ) );
		$out = array( $join( array( $line1, $line2, $city, $state, $zip ) ), $join( array( $line1, $city, $state, $zip ) ), $join( array( $street, $city, $state, $zip ) ), $join( array( $city, $state, $zip ) ) );
		return array_values( array_unique( array_filter( $out, 'strlen' ) ) );
	}

	const NOTE_MAX = 280; // About 2 to 3 sentences.

	public static function limit_note( $s ) {
		return mb_substr( trim( (string) $s ), 0, self::NOTE_MAX, 'UTF-8' );
	}

	/** Replaces the wp-login.php reset link in an email with $to. Matches on action=rp, since WordPress changed the query order. */
	public static function swap_reset_link( $message, $wp_login_url, $to ) {
		return preg_replace_callback(
			'~' . preg_quote( $wp_login_url, '~' ) . '\?[^\s<>]*\baction=rp\b[^\s<>]*~',
			function () use ( $to ) { return $to; },
			$message
		);
	}

	/** US number as +1XXXXXXXXXX, or null. */
	public static function us_phone( $raw ) {
		$d = preg_replace( '/\D+/', '', (string) $raw );
		if ( 11 === strlen( $d ) && '1' === $d[0] ) { $d = substr( $d, 1 ); }
		if ( 10 !== strlen( $d ) || $d[0] < '2' || $d[3] < '2' ) { return null; }
		return '+1' . $d;
	}

	/** Driver name: letters (and spaces) only, 20 max. */
	public static function clean_name( $s ) {
		$s = preg_replace( '/[^\p{L} ]+/u', '', (string) $s );
		$s = trim( preg_replace( '/\s+/', ' ', $s ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $s, 0, 20 ) : substr( $s, 0, 20 );
	}

	/** Vehicle and plate: [A-Za-z0-9 -], 20 max. */
	public static function clean_plate( $s ) { return trim( substr( preg_replace( '/[^A-Za-z0-9 \-]+/', '', (string) $s ), 0, 20 ) ); }

	/** Strip links from user supplied text. */
	public static function strip_links( $s ) {
		$s = preg_replace( '#(?:https?://|www\.)\S+#i', '', (string) $s );
		return trim( preg_replace( '/\s+/', ' ', $s ) );
	}

	/** Replace {placeholders}; values are cleaned of links first. Unknown placeholders are removed. */
	public static function render( $tpl, array $vars, array $raw_keys = array( 'tracking_url' ) ) {
		return trim( preg_replace( '/\s+/', ' ', preg_replace_callback( '/\{([a-z_]+)\}/', function ( $m ) use ( $vars, $raw_keys ) {
			if ( ! isset( $vars[ $m[1] ] ) ) { return ''; }
			return in_array( $m[1], $raw_keys, true ) ? (string) $vars[ $m[1] ] : self::strip_links( $vars[ $m[1] ] );
		}, (string) $tpl ) ) );
	}

	/**
	 * Pickup line for drivers: the store address (WooCommerce address 1, address 2, city, postcode), or "Store pickup".
	 * $office = the secret office address (staff module): a store address on the same street number is never shown.
	 */
	public static function pickup_label( array $store, $office ) {
		$line1 = trim( (string) $store[0] );
		if ( '' === $line1 ) { return 'Store pickup'; }
		$off = strtolower( trim( (string) strtok( (string) $office, ',' ) ) );
		if ( '' !== $off ) {
			preg_match_all( '/\d+/', $line1, $a ); preg_match_all( '/\d+/', $off, $b );
			$same = $a[0] ? ! array_diff( $a[0], $b[0] ) : preg_replace( '/[^a-z0-9]/', '', strtolower( $line1 ) ) === preg_replace( '/[^a-z0-9]/', '', $off );
			if ( $same ) { return 'Store pickup'; } // shortcut: matches on the numbers only, so it may hide a different address; never shows the office.
		}
		$place = trim( trim( (string) $store[2] ) . ' ' . trim( (string) $store[3] ) );
		return implode( ', ', array_filter( array( $line1, trim( (string) $store[1] ), $place ) ) );
	}

	/** Failed-reason lines: up to 5 non-empty trimmed lines. */
	public static function reasons( $raw ) {
		$lines = is_array( $raw ) ? $raw : preg_split( '/\r\n|\r|\n/', (string) $raw );
		$out = array();
		foreach ( $lines as $l ) { $l = trim( $l ); if ( '' !== $l ) { $out[] = substr( $l, 0, 80 ); } }
		return array_slice( array_values( array_unique( $out ) ), 0, 5 );
	}
}

/** Pure pay chip: "Collect $X" / "Paid" / "Due $X". */
class Mdrv_Dlv_Pay {
	/** @return array{kind:string,label:string} */
	public static function chip( $method, $paid_like, $date_paid, $amount ) {
		$amt = Mdrv_Dlv_Units::money( max( 0, (float) $amount ) );
		if ( 'cod' === $method && ! $paid_like && ! $date_paid ) { return array( 'kind' => 'collect', 'label' => 'Collect ' . $amt ); }
		if ( $paid_like || $date_paid ) { return array( 'kind' => 'paid', 'label' => 'Paid' ); }
		return array( 'kind' => 'due', 'label' => 'Due ' . $amt );
	}
}
