<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Roles (created once) and runtime capabilities (resolved through user_has_cap, never stored).
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Caps {
	const PORTAL         = 'mdrv_portal';
	const DISPATCH       = 'mdrv_dispatch';
	const SETTINGS       = 'mdrv_settings';
	const TRACKING_EDITOR = 'mdrv_tracking_editor';
	const ROLE_DRIVER    = 'mdrv_driver';
	const ROLE_DISPATCH  = 'mdrv_dispatch';

	/** @var array cap => callable( int $user_id, WP_User $user ): bool */
	private static $resolvers = array();

	/** Modules (staff) register their own runtime caps here. */
	public static function register_resolver( $cap, $callable ) {
		self::$resolvers[ $cap ] = $callable;
	}

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'filter_caps' ), 10, 4 );
	}

	public static function create_roles() {
		if ( ! get_role( self::ROLE_DRIVER ) ) {
			add_role( self::ROLE_DRIVER, __( 'Driver (Metro Driver)', 'blueprint-syndicate-metro-driver' ), array( 'read' => true ) );
		}
		if ( ! get_role( self::ROLE_DISPATCH ) ) {
			add_role( self::ROLE_DISPATCH, __( 'Dispatch (Metro Driver)', 'blueprint-syndicate-metro-driver' ), array( 'read' => true ) );
		}
	}

	public static function filter_caps( $allcaps, $caps, $args, $user ) {
		$uid = $user instanceof WP_User ? (int) $user->ID : 0;
		if ( ! $uid ) {
			return $allcaps;
		}
		unset( $allcaps[ self::DISPATCH ] ); // WordPress adds role slugs as caps and this one shares its slug with the role; resolve() decides.
		foreach ( $caps as $cap ) {
			if ( 0 !== strpos( $cap, 'mdrv_' ) || ! empty( $allcaps[ $cap ] ) ) {
				continue;
			}
			if ( self::resolve( $cap, $uid, $user ) ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	public static function resolve( $cap, $uid, $user = null ) {
		$user = $user ? $user : get_userdata( $uid );
		if ( ! $user ) {
			return false;
		}
		switch ( $cap ) {
			case self::PORTAL:
				return self::is_active_driver( $uid, $user );
			case self::DISPATCH:
				return ! empty( $user->allcaps['manage_woocommerce'] ) || in_array( self::ROLE_DISPATCH, (array) $user->roles, true ) // Dispatchers can assign orders from the app too.
					|| (bool) apply_filters( 'mdrv_user_is_dispatch', false, $uid );
			case self::SETTINGS:
				return ! empty( $user->allcaps['manage_options'] ) || (bool) apply_filters( 'mdrv_user_is_owner', false, $uid );
			case self::TRACKING_EDITOR:
				$editors = array_filter( array_map( 'intval', (array) Mdrv_Settings::get( 'tracking_editors', array() ) ) );
				return $editors ? in_array( $uid, $editors, true ) : self::resolve( self::SETTINGS, $uid, $user ); // Empty list (new store): whoever runs the settings edits.
		}
		if ( isset( self::$resolvers[ $cap ] ) ) {
			return (bool) call_user_func( self::$resolvers[ $cap ], $uid, $user );
		}
		return false;
	}

	public static function shared_logins() {
		return array_map( 'intval', (array) Mdrv_Settings::get( 'shared_logins', array() ) );
	}

	/** Active driver = role mdrv_driver, account flag on, not blocked. A shared dispatch login with role and flag counts (dispatch does pickups on it, on the web): is_privileged keeps it out of the app. */
	public static function is_active_driver( $uid, $user = null ) {
		$uid = (int) $uid;
		if ( $uid < 1 ) {
			return false;
		}
		$user = $user ? $user : get_userdata( $uid );
		if ( ! $user || ! in_array( self::ROLE_DRIVER, (array) $user->roles, true ) ) {
			return false;
		}
		if ( '1' !== (string) get_user_meta( $uid, Mdrv_Keys::U_ACCOUNT, true ) ) {
			return false;
		}
		if ( get_user_meta( $uid, Mdrv_Keys::U_BLOCKED, true ) || apply_filters( 'mdrv_user_blocked', false, $uid ) ) {
			return false;
		}
		return true;
	}

	/** Staff = active driver, or anyone the staff module says (filter mdrv_is_staff). Shared logins never. */
	public static function is_staff( $uid ) {
		$uid = (int) $uid;
		if ( $uid < 1 || in_array( $uid, self::shared_logins(), true ) ) {
			return false;
		}
		return self::is_active_driver( $uid ) || (bool) apply_filters( 'mdrv_is_staff', false, $uid );
	}
}
