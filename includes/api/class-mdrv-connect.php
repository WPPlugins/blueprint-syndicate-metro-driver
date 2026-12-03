<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Which page Metro Driver serves for the driver portal and the tracking page, and their URLs.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Connect {

	public static function __callStatic( $m, $a ) {
		return Mdrv_Ext::call( __CLASS__, $m, $a );
	}

	/** The front end (portal, tracking page, short links) is Metro Driver's only when no legacy delivery plugin is active. */
	public static function front_end_enabled() {
		return ! Mdrv_Migrator::legacy_plugin_active();
	}

	/** Path (relative to home, no slashes) of the page Metro Driver owns for $kind: 'portal' or 'tracking'. Slug when the page is gone or permalinks are plain. */
	public static function page_path( $kind ) {
		$id = (int) Mdrv_Settings::get( $kind . '_page_id', 0 );
		if ( $id && 'publish' === get_post_status( $id ) ) {
			$link = (string) get_permalink( $id );
			if ( '' !== $link && false === strpos( $link, '?' ) ) {
				$p    = trim( (string) wp_parse_url( $link, PHP_URL_PATH ), '/' );
				$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
				if ( '' !== $home && 0 === strpos( $p, $home ) ) {
					$p = trim( substr( $p, strlen( $home ) ), '/' );
				}
				if ( '' !== $p ) {
					return rawurldecode( $p );
				}
			}
		}
		return trim( (string) Mdrv_Settings::get( $kind . '_slug', 'portal' === $kind ? 'driver' : 'tracking' ), '/' );
	}

	/** True when Metro Driver answers this request path for $kind. */
	public static function serves( $kind, $path ) {
		return self::front_end_enabled() && (string) $path === self::page_path( $kind );
	}

	public static function portal_url() {
		$u = apply_filters( 'mdrv_portal_url_override', null ); // An add-on serving the portal at another path for this request.
		if ( is_string( $u ) && '' !== $u ) {
			return $u;
		}
		if ( ! self::front_end_enabled() ) { // The legacy portal is the one being served.
			$id = Mdrv_Migrator::legacy_portal_page_id();
			if ( $id && 'publish' === get_post_status( $id ) ) {
				return trailingslashit( get_permalink( $id ) );
			}
			return home_url( '/driver/' );
		}
		return home_url( '/' . self::page_path( 'portal' ) . '/' );
	}
}
