<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Settings framework: one option (mdrv_settings), sections registered by core and modules.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Settings {

	/** @var array id => array(label, fields, cap, render) */
	private static $sections = array();
	private static $cache    = null;
	/** @var array section id => fields an add-on added (kept until the section is registered). */
	private static $extra = array();

	/**
	 * Register a settings section (one tab).
	 *
	 * @param string $id     Section id.
	 * @param string $label  Tab label.
	 * @param array  $fields key => array(label, type text|number|checkbox|select|textarea|secret|list, default, options, help, min, max).
	 * @param array  $args   Optional: cap (save capability, default mdrv_settings), render (callable for a custom page body), order,
	 *                       feature (Pro feature name: the tab shows only when Mdrv_Features::on() says so). A field may carry 'feature' too.
	 */
	public static function register_section( $id, $label, array $fields = array(), array $args = array() ) {
		self::$sections[ $id ] = array(
			'label'  => $label,
			'fields' => $fields,
			'cap'    => isset( $args['cap'] ) ? $args['cap'] : Mdrv_Caps::SETTINGS,
			'render' => isset( $args['render'] ) ? $args['render'] : null,
			'order'  => isset( $args['order'] ) ? (int) $args['order'] : 50,
			'feature' => isset( $args['feature'] ) ? (string) $args['feature'] : '',
		);
		if ( isset( self::$extra[ $id ] ) ) {
			self::$sections[ $id ]['fields'] += self::$extra[ $id ];
		}
	}

	/** Add-on API: add fields to a section (now, or when the section is registered). Existing keys are not replaced. */
	public static function add_fields( $id, array $fields ) {
		self::$extra[ $id ] = ( isset( self::$extra[ $id ] ) ? self::$extra[ $id ] : array() ) + $fields;
		if ( isset( self::$sections[ $id ] ) ) {
			self::$sections[ $id ]['fields'] += $fields;
		}
	}

	/** Shown: no Pro feature named, or that feature is on. Hidden settings keep their saved values and defaults. */
	public static function shown( array $x ) {
		return empty( $x['feature'] ) || Mdrv_Features::on( $x['feature'] );
	}

	/** Tabs to show in wp-admin (Pro-only tabs are left out while the feature is off). */
	public static function visible_sections() {
		return array_filter( self::sections(), array( __CLASS__, 'shown' ) );
	}

	const KM_PER_MI = 1.609344;

	/** A distance field kept in km ('km' => true) that this store edits in miles (distance unit setting). */
	public static function in_miles( array $f ) {
		return ! empty( $f['km'] ) && class_exists( 'Mdrv_Dlv_Units' ) && 'mi' === Mdrv_Dlv_Units::unit();
	}

	public static function visible_fields( array $fields ) {
		return array_filter( $fields, array( __CLASS__, 'shown' ) );
	}

	public static function sections() {
		uasort( self::$sections, function ( $a, $b ) {
			return $a['order'] <=> $b['order'];
		} );
		return self::$sections;
	}

	public static function all() {
		if ( null === self::$cache ) {
			$v           = get_option( Mdrv_Keys::OPT_SETTINGS, array() );
			self::$cache = is_array( $v ) ? $v : array();
		}
		return self::$cache;
	}

	public static function reset_cache() {
		self::$cache = null;
	}

	/** Registered default for a key, or null when none. */
	public static function default_for( $key ) {
		foreach ( self::$sections as $s ) {
			if ( isset( $s['fields'][ $key ] ) && array_key_exists( 'default', $s['fields'][ $key ] ) ) {
				return $s['fields'][ $key ]['default'];
			}
		}
		return null;
	}

	/** Value: wp-config constant MDRV_<KEY> wins, then the saved value, then the registered default, then $default. */
	public static function get( $key, $default = null ) {
		$const = 'MDRV_' . strtoupper( $key );
		if ( defined( $const ) ) {
			return constant( $const );
		}
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		$d = self::default_for( $key );
		return null !== $d ? $d : $default;
	}

	public static function get_bool( $key, $default = false ) {
		return (bool) (int) self::get( $key, $default ? 1 : 0 );
	}

	public static function get_int( $key, $default = 0 ) {
		return (int) self::get( $key, $default );
	}

	public static function set( $key, $value ) {
		$all         = self::all();
		$all[ $key ] = $value;
		self::$cache = $all;
		update_option( Mdrv_Keys::OPT_SETTINGS, $all, false );
	}

	public static function delete( $key ) {
		$all = self::all();
		unset( $all[ $key ] );
		self::$cache = $all;
		update_option( Mdrv_Keys::OPT_SETTINGS, $all, false );
	}

	/** Validate a text value against a named format. Returns '' when it does not fit (the caller falls back to the default). */
	public static function format_value( $format, $v ) {
		$v = trim( (string) $v );
		switch ( $format ) {
			case 'slug': // Page slug / URL prefix: lowercase letters, digits and hyphens.
				return trim( preg_replace( '/[^a-z0-9-]+/', '-', strtolower( $v ) ), '-' );
			case 'color':
				return preg_match( '/^#[0-9a-fA-F]{3,8}$/', $v ) ? $v : '';
			case 'date':
				return ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) ? $v : '';
			case 'phone':
				return preg_match( '/^[0-9+().\- ]{0,25}$/', $v ) ? $v : '';
			case 'latlng':
				return preg_match( '/^-?\d{1,3}(?:\.\d{1,7})?\s*,\s*-?\d{1,3}(?:\.\d{1,7})?$/', $v ) ? $v : '';
		}
		return (string) apply_filters( 'mdrv_settings_format', $v, (string) $format ); // Formats an add-on registers.
	}

	/** Sanitise one posted value by field type. Text is length capped (field 'max', default 500) and checked against its 'format'. */
	public static function sanitize_value( array $f, $raw ) {
		$type = isset( $f['type'] ) ? $f['type'] : 'text';
		switch ( $type ) {
			case 'checkbox':
				return $raw ? 1 : 0;
			case 'number':
				$n = is_numeric( $raw ) ? $raw + 0 : ( isset( $f['default'] ) ? $f['default'] : 0 );
				if ( isset( $f['min'] ) && $n < $f['min'] ) {
					$n = $f['min'];
				}
				if ( isset( $f['max'] ) && $n > $f['max'] ) {
					$n = $f['max'];
				}
				return $n;
			case 'select':
				$raw = is_scalar( $raw ) ? (string) $raw : '';
				return isset( $f['options'][ $raw ] ) ? $raw : ( isset( $f['default'] ) ? $f['default'] : '' );
			case 'textarea':
				return mb_substr( sanitize_textarea_field( is_scalar( $raw ) ? (string) $raw : '' ), 0, isset( $f['max'] ) ? (int) $f['max'] : 5000 );
			case 'list': // One value per line, at most 100 lines of 200 characters.
				$lines = preg_split( '/\r\n|\r|\n/', is_scalar( $raw ) ? (string) $raw : '' );
				$lines = array_map( function ( $l ) {
					return mb_substr( sanitize_text_field( $l ), 0, 200 );
				}, array_slice( $lines, 0, 100 ) );
				return array_values( array_filter( $lines, 'strlen' ) );
			default:
				$v = mb_substr( sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' ), 0, isset( $f['max'] ) ? (int) $f['max'] : 500 );
				if ( ! empty( $f['format'] ) ) {
					$v = self::format_value( $f['format'], $v );
					if ( '' === $v && isset( $f['default'] ) && 'slug' === $f['format'] ) {
						$v = (string) $f['default'];
					}
				}
				return $v;
		}
	}

	/** Save posted data for one section. Returns the number of keys written. Unknown keys are dropped. */
	public static function save_section( $id, array $post ) {
		if ( ! isset( self::$sections[ $id ] ) ) {
			return 0;
		}
		$n = 0;
		foreach ( self::visible_fields( self::$sections[ $id ]['fields'] ) as $key => $f ) { // A hidden checkbox is not posted: never save it as off.
			$type = isset( $f['type'] ) ? $f['type'] : 'text';
			if ( 'secret' === $type ) {
				if ( isset( $post[ $key ] ) && '' !== trim( (string) $post[ $key ] ) ) {
					self::set( $key, mb_substr( sanitize_text_field( is_scalar( $post[ $key ] ) ? (string) $post[ $key ] : '' ), 0, 500 ) ); // Empty box keeps the saved key.
					$n++;
				}
				continue;
			}
			if ( 'checkbox' !== $type && ! isset( $post[ $key ] ) ) {
				continue;
			}
			$raw = isset( $post[ $key ] ) ? wp_unslash( $post[ $key ] ) : 0;
			if ( self::in_miles( $f ) && is_numeric( $raw ) ) {
				$raw = round( (float) $raw * self::KM_PER_MI, 3 );
			}
			$v = self::sanitize_value( $f, $raw );
			if ( 'list' === $type && isset( $f['value_type'] ) && 'int' === $f['value_type'] ) {
				$v = array_values( array_filter( array_map( 'intval', $v ) ) );
			}
			self::set( $key, $v );
			$n++;
		}
		return $n;
	}
}
