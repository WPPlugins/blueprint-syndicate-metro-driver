<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Sign-in rules for staff logins (dispatch password rules, who is privileged) and GET /me for the driver web page.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Auth {
	const MAX_TOKENS = 5;

	/** @var array|null Auth context of the current request: user_id, token_id, scope. */
	public static $current = null;

	public static function __callStatic( $m, $a ) {
		return Mdrv_Ext::call( __CLASS__, $m, $a );
	}

	/** Dispatch logins (role or shared desktop login) must set a decent password. Returns '' or the problem. */
	public static function password_problem( $pass, $email = '', $login = '' ) {
		$p = (string) $pass;
		if ( strlen( $p ) < 12 ) { return 'Dispatch passwords need at least 12 characters.'; }
		if ( ! preg_match( '/[a-zA-Z]/', $p ) || ! preg_match( '/[0-9]/', $p ) || ! preg_match( '/[^a-zA-Z0-9]/', $p ) ) { return 'Dispatch passwords need a letter, a number and a symbol.'; }
		$low = strtolower( $p );
		$store = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) get_bloginfo( 'name' ) ) ); // The store's own name is an easy guess too.
		foreach ( array_filter( array( 'password', 'dispatch', '123456', 'qwerty', strlen( $store ) >= 4 ? $store : '' ) ) as $bad ) {
			if ( false !== strpos( $low, $bad ) ) { return 'That password is too easy to guess.'; }
		}
		$local = strtolower( (string) strtok( (string) $email, '@' ) );
		foreach ( array( $local, strtolower( (string) $login ) ) as $bad ) {
			if ( strlen( $bad ) >= 4 && false !== strpos( $low, $bad ) ) { return 'Your password cannot contain your email or username.'; }
		}
		return '';
	}

	private static function is_dispatch_login( $user ) {
		return $user && ! empty( $user->ID ) && ( in_array( Mdrv_Caps::ROLE_DISPATCH, (array) $user->roles, true ) || in_array( (int) $user->ID, Mdrv_Caps::shared_logins(), true ) );
	}

	/** The dispatch rule for a new password on this account: '' when the account is not a dispatch login or the password is fine. */
	public static function new_password_problem( $user, $pass ) {
		return self::is_dispatch_login( $user ) ? self::password_problem( $pass, $user->user_email, $user->user_login ) : '';
	}

	private static function check_new_password( $errors, $user, $pass ) {
		if ( '' === (string) $pass || ! self::is_dispatch_login( $user ) ) { return; }
		$why = self::password_problem( $pass, $user->user_email, $user->user_login );
		if ( '' !== $why ) { $errors->add( 'mdrv_weak_password', esc_html( $why ) ); }
	}

	public static function register_password_rules() {
		add_action( 'user_profile_update_errors', function ( $errors, $update, $data ) {
			if ( $update && ! empty( $data->ID ) && isset( $data->user_pass ) ) { self::check_new_password( $errors, get_userdata( $data->ID ), $data->user_pass ); }
		}, 10, 3 );
		add_action( 'validate_password_reset', function ( $errors, $user ) { // wp-login and WooCommerce reset forms.
			if ( ! ( $user instanceof WP_User ) ) { return; }
			$p = isset( $_POST['pass1'] ) ? $_POST['pass1'] : ( isset( $_POST['password_1'] ) ? $_POST['password_1'] : '' ); // phpcs:ignore
			self::check_new_password( $errors, $user, wp_unslash( (string) $p ) );
		}, 10, 2 );
		add_action( 'woocommerce_save_account_details_errors', function ( $errors, $data ) {
			if ( ! empty( $data->ID ) && isset( $data->user_pass ) ) { self::check_new_password( $errors, get_userdata( $data->ID ), $data->user_pass ); }
		}, 10, 2 );
	}

	public static function register_routes() {
		Mdrv_Rest::route( '/me', array( 'methods' => 'GET', 'auth' => 'staff', 'callback' => array( __CLASS__, 'rest_me' ) ) );
	}

	const ADMIN_MSG = 'Use the website to sign in as an admin';

	/** Site admins and shop managers sign in on the website, never with an app token or a session ticket. */
	public static function is_privileged( $uid ) {
		$u = get_userdata( (int) $uid );
		if ( ! $u ) {
			return false;
		}
		if ( in_array( (int) $uid, Mdrv_Caps::shared_logins(), true ) ) { // A shared login is a dispatch desktop, whatever its caps.
			return true;
		}
		foreach ( array( 'manage_options', 'manage_woocommerce', 'edit_users', 'promote_users' ) as $cap ) {
			if ( $u->has_cap( $cap ) ) {
				return true;
			}
		}
		return false;
	}

	/** Background GPS is for active drivers only, never for a shared dispatch login. */
	public static function tracks_gps_rule( $active_driver, $shared_login ) {
		return $active_driver && ! $shared_login;
	}

	public static function tracks_gps( $uid ) {
		return (bool) apply_filters( 'mdrv_tracks_gps', self::tracks_gps_rule( Mdrv_Caps::is_active_driver( $uid ), in_array( (int) $uid, Mdrv_Caps::shared_logins(), true ) ), (int) $uid );
	}

	private static function app_clocked_in( $clocked_in, $uid ) {
		return null === $clocked_in ? null : ( $clocked_in && self::tracks_gps( $uid ) );
	}

	public static function tokens( $uid ) {
		$t = get_user_meta( (int) $uid, Mdrv_Keys::U_TOKENS, true );
		return is_array( $t ) ? array_values( $t ) : array();
	}

	/** Returns auth array, null when no token was presented, or WP_Error (bad token / locked out). */
	public static function from_request( $request ) {
		return apply_filters( 'mdrv_token_auth', null, $request ); // Without an add-on that signs in apps, the website session is the only way in.
	}

	public static function revoke_all( $uid ) {
		delete_user_meta( (int) $uid, Mdrv_Keys::U_TOKENS );
		delete_user_meta( (int) $uid, Mdrv_Keys::U_DEVICES );
		self::end_web_sessions( $uid );
	}

	public static function end_web_sessions( $uid ) {
		if ( class_exists( 'WP_Session_Tokens' ) ) {
			WP_Session_Tokens::get_instance( (int) $uid )->destroy_all();
		}
	}

	public static function rest_me( $request ) {
		$uid  = get_current_user_id();
		$user = get_userdata( $uid );
		$data = array(
			'id'                => $uid,
			'driver_id'         => $uid,
			'name'              => $user->display_name,
			'roles'             => array_values( (array) $user->roles ),
			'is_driver'         => Mdrv_Caps::is_active_driver( $uid ),
			'clocked_in'        => self::app_clocked_in( apply_filters( 'mdrv_me_clocked_in', null, $uid ), $uid ), // null = no time clock.
			'out_for_delivery'  => self::tracks_gps( $uid ) ? (int) apply_filters( 'mdrv_me_out_for_delivery', 0, $uid ) : 0, // Off a driver punch: no GPS at all, so the office never reaches a customer.
			'driver_assigned'   => (int) apply_filters( 'mdrv_me_driver_assigned', 0, $uid ),
			'tracking_status'   => (int) get_user_meta( $uid, Mdrv_Keys::U_TRACKING, true ),
			'availability'      => '0' !== (string) get_user_meta( $uid, Mdrv_Keys::U_AVAILABILITY, true ),
			'last_fix_age_s'    => apply_filters( 'mdrv_me_last_fix_age', null, $uid ),
			'gps_interval_s'    => apply_filters( 'mdrv_me_gps_interval', null, $uid ),
			'portal_url'        => Mdrv_Connect::portal_url(),
			'server_time'       => gmdate( 'c' ),
		);
		return apply_filters( 'mdrv_me', $data, $uid );
	}
}
