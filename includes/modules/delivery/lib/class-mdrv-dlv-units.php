<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Distance units for text people read (setting distance_unit: mi or km; empty = from the store country),
 * and the store currency symbol for money people read.
 * Pure PHP; reads the setting and the WooCommerce store country only when WordPress is there.
 */
defined( 'ABSPATH' ) || exit;

final class Mdrv_Dlv_Units {
	const MILE_COUNTRIES = array( 'US', 'GB', 'LR', 'MM' );
	const M_PER_MI       = 1609.344;
	const FT_PER_M       = 3.28084;

	/** 'mi' or 'km' for a WooCommerce country value ("US:NY" or "DE"). */
	public static function default_for_country( $cc ) {
		$cc = strtoupper( (string) strtok( (string) $cc, ':' ) );
		return in_array( $cc, self::MILE_COUNTRIES, true ) ? 'mi' : 'km';
	}

	/** The store's unit: the setting, else the store country, else km. */
	public static function unit() {
		$u = class_exists( 'Mdrv_Settings' ) ? (string) Mdrv_Settings::get( 'distance_unit', '' ) : '';
		if ( 'mi' === $u || 'km' === $u ) {
			return $u;
		}
		return self::default_for_country( function_exists( 'get_option' ) ? get_option( 'woocommerce_default_country', '' ) : '' );
	}

	private static function one_decimal( $v ) {
		return rtrim( rtrim( number_format( $v, 1, '.', '' ), '0' ), '.' );
	}

	/** "850 m" / "1.2 km", or "328 ft" / "2.3 mi". '' for no value. */
	public static function fmt( $m, $unit = null ) {
		if ( null === $m || '' === $m ) {
			return '';
		}
		$m = (int) $m;
		if ( 'mi' === ( $unit ? $unit : self::unit() ) ) {
			return $m < self::M_PER_MI / 10 ? self::short( $m, 'mi' ) : self::one_decimal( $m / self::M_PER_MI ) . ' mi';
		}
		return $m < 1000 ? $m . ' m' : self::one_decimal( $m / 1000 ) . ' km';
	}

	/** Small distances (GPS accuracy): "240 m" or "787 ft". */
	public static function short( $m, $unit = null ) {
		return 'mi' === ( $unit ? $unit : self::unit() ) ? (int) round( (float) $m * self::FT_PER_M ) . ' ft' : (int) round( (float) $m ) . ' m';
	}

	/** Coarse distance for the customer page. */
	public static function band( $m, $unit = null ) {
		if ( null === $m ) { return ''; }
		if ( $m < 300 ) { return 'Very close'; }
		if ( 'mi' === ( $unit ? $unit : self::unit() ) ) {
			if ( $m < self::M_PER_MI / 2 ) { return 'Under half a mile'; }
			if ( $m < self::M_PER_MI ) { return 'Half a mile to 1 mile'; }
			if ( $m < 3 * self::M_PER_MI ) { return '1 to 3 miles'; }
			return 'Over 3 miles';
		}
		if ( $m < 800 ) { return 'Under 1 km'; }
		if ( $m < 2000 ) { return '1 to 2 km'; }
		if ( $m < 5000 ) { return '2 to 5 km'; }
		return 'Over 5 km';
	}

	/** The WooCommerce currency symbol as plain text; "$" without WooCommerce. */
	public static function currency() {
		return function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
	}

	/** "$18.00" ("$-2.50" for a negative, as staff pay always showed it). Plain text: escape it where it is printed. */
	public static function money( $v, $sym = null ) {
		return ( null === $sym ? self::currency() : $sym ) . number_format( (float) $v, 2 );
	}
}
