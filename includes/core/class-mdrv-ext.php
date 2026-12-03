<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Add-on API: an add-on plugin can add static methods to a Metro Driver class. After
 * Mdrv_Ext::extend( 'Mdrv_Dlv_Routing', 'My_Addon_Routing' ), a call to Mdrv_Dlv_Routing::foo() that the class itself
 * does not have runs My_Addon_Routing::foo(). Metro Driver itself never calls a method it does not ship.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Ext {

	/** @var array core class => list of add-on classes, first registered first asked. */
	private static $map = array();

	public static function extend( $core, $addon ) {
		if ( ! in_array( $addon, isset( self::$map[ $core ] ) ? self::$map[ $core ] : array(), true ) ) {
			self::$map[ $core ][] = $addon;
		}
	}

	/** The add-on class that answers $core::$method(), or ''. */
	public static function owner( $core, $method ) {
		foreach ( isset( self::$map[ $core ] ) ? self::$map[ $core ] : array() as $c ) {
			if ( method_exists( $c, $method ) ) {
				return $c;
			}
		}
		return '';
	}

	public static function has( $core, $method ) {
		return '' !== self::owner( $core, $method );
	}

	public static function call( $core, $method, array $args ) {
		$c = self::owner( $core, $method );
		if ( '' === $c ) {
			throw new BadMethodCallException( esc_html( 'Call to undefined method ' . $core . '::' . $method . '()' ) );
		}
		return call_user_func_array( array( $c, $method ), $args );
	}
}
