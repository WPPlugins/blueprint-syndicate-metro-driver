<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Per-person language for what a driver reads: English default, others from the registered list (user meta mdrv_language).
 * One dictionary per language in lang/<code>.php, English text as key, so a missing string simply shows in English. Portal JS gets the map through the
 * per-user page config (MDRV_CFG.i18n), never through the shared cached script.
 */
defined( 'ABSPATH' ) || exit;

class Mdrv_Dlv_Lang {
	const META = 'mdrv_language';

	const BUILT_IN = array( 'en' => 'English', 'es' => 'Español', 'zh' => '简体中文', 'hi' => 'हिन्दी', 'ar' => 'العربية', 'ru' => 'Русский' );

	/** Filters run only under WordPress; the pure delivery tests have none. */
	private static function filter( $hook, $v, $arg = null ) { return function_exists( 'apply_filters' ) ? apply_filters( $hook, $v, $arg ) : $v; } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- callers pass only mdrv_ hook names

	/** code => native name. Filter mdrv_languages adds more; English cannot be removed. */
	public static function languages() { return array( 'en' => 'English' ) + (array) self::filter( 'mdrv_languages', self::BUILT_IN ); }

	/** A registered code; anything else counts as English. */
	public static function norm( $v ) { return is_string( $v ) && isset( self::languages()[ $v ] ) ? $v : 'en'; }

	public static function of( $uid ) { return $uid ? self::norm( get_user_meta( (int) $uid, self::META, true ) ) : 'en'; }

	/** 'rtl' or 'ltr'. Filter mdrv_rtl_languages adds right-to-left codes. */
	public static function dir( $lang ) { return in_array( self::norm( $lang ), (array) self::filter( 'mdrv_rtl_languages', array( 'ar' ) ), true ) ? 'rtl' : 'ltr'; }

	/** What the portal page config carries: nothing for English. Filter mdrv_language_strings ($dict, $lang) supplies a store's own. */
	public static function strings( $lang ) {
		static $files = array();
		$lang = self::norm( $lang );
		if ( 'en' === $lang ) { return array(); }
		if ( ! isset( $files[ $lang ] ) ) { $files[ $lang ] = isset( self::BUILT_IN[ $lang ] ) ? require __DIR__ . '/lang/' . $lang . '.php' : array(); } // the path only ever comes from the built-in list
		return (array) self::filter( 'mdrv_language_strings', $files[ $lang ], $lang );
	}

	public static function t( $s, $lang ) { $d = self::strings( $lang ); return isset( $d[ $s ] ) ? $d[ $s ] : $s; }

	/** sprintf over t(): the format is the key. */
	public static function f( $lang, $s, ...$args ) { return vsprintf( self::t( $s, $lang ), $args ); }
}
