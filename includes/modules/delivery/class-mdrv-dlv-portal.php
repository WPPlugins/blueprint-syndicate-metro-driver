<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Driver portal page: sign-in, forgot / reset password, portal shell. */
class Mdrv_Dlv_Portal {
	const GENERIC_FAIL = 'The email or password you entered is invalid.';
	const LOCKED = 'Too many failed attempts. Please wait 15 minutes or contact dispatch.';
	private static $portal_reset = false;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 0 );
		add_filter( 'retrieve_password_message', array( __CLASS__, 'reset_message' ), 20, 4 );
	}

	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }

	/** Portal reset links point at the portal instead of wp-login.php for requests started from the portal. */
	public static function reset_message( $message, $key, $login, $data ) {
		if ( ! self::$portal_reset ) { return $message; }
		$to = Mdrv_Dlv_Util::portal_url( array( 'mdrv_reset' => 1, 'key' => $key, 'login' => rawurlencode( $login ) ) );
		return Mdrv_Dlv_Text::swap_reset_link( $message, network_site_url( 'wp-login.php', 'login' ), $to );
	}

	public static function route() {
		if ( ! Mdrv_Connect::serves( 'portal', Mdrv_Dlv_Util::request_path() ) ) { return; }
		self::serve();
	}

	/** Drivers work in the app (GPS, clock-in, claims need it). Dispatch logins, managers and the parallel run keep the website. Setting: app_only. */
	public static function browser_blocked( $uid, $app ) {
		$u = get_userdata( $uid );
		return ! $app && ! self::web_clock() && ! Mdrv_Dlv_Orders::no_clock( $uid ) && ! ( $u && $u->has_cap( 'manage_woocommerce' ) );
	}

	/** The store lets drivers work from the browser (no app to require, or "Drivers must use the app" off): the portal clocks in too. */
	public static function web_clock() {
		return (bool) apply_filters( 'mdrv_portal_web_clock', true ); // Without an app add-on, drivers always work in the browser.
	}

	public static function serve() {
		Mdrv_Dlv_Util::no_cache();
		header( 'Referrer-Policy: no-referrer' );
		header( 'Content-Type: text/html; charset=utf-8' );
		$app = Mdrv_Dlv_Util::in_app();
		$g = function ( $k ) { return isset( $_GET[ $k ] ) ? sanitize_text_field( wp_unslash( $_GET[ $k ] ) ) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken

		do_action( 'mdrv_portal_serve', $g, $app ); // Add-on pages (app return, app connect) answer here and exit.
		if ( $g( 'mdrv_logout' ) ) {
			if ( wp_verify_nonce( $g( '_wpnonce' ), 'mdrv_logout' ) ) { wp_logout(); }
			wp_safe_redirect( $app ? Mdrv_Dlv_Util::portal_url( Mdrv_Util::app_flags( 'logged_out' ) ) : Mdrv_Dlv_Util::portal_url() ); exit;
		}
		$uid = get_current_user_id();
		if ( $uid && Mdrv_Dlv_Util::is_active_driver( $uid ) ) {
			do_action( 'mdrv_portal_driver', $uid, $app ); // An add-on may send a driver to its app instead (and exit).
			self::shell( $uid );
		}
		if ( $app ) { wp_safe_redirect( Mdrv_Dlv_Util::portal_url( Mdrv_Util::app_flags( 'session_lost' ) ) ); exit; } // the sign-in form is never shown in the app
		if ( $uid ) { self::page( 'login', array( 'mode' => 'not_driver', 'logout' => wp_nonce_url( Mdrv_Dlv_Util::portal_url( array( 'mdrv_logout' => 1 ) ), 'mdrv_logout' ) ) ); }
		$msg = ''; $mode = 'login';
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] ) { list( $mode, $msg ) = self::post(); }
		elseif ( $g( 'mdrv_reset' ) ) { $mode = self::check_key( $g( 'login' ), $g( 'key' ) ) ? 'reset' : 'login'; if ( 'login' === $mode ) { $msg = 'That reset link is not valid. Request a new one.'; } }
		self::page( 'login', array( 'mode' => $mode, 'msg' => $msg, 'reset_key' => $g( 'key' ), 'reset_login' => $g( 'login' ) ) );
	}

	private static function check_key( $login, $key ) {
		if ( '' === $login || '' === $key ) { return false; }
		return ! is_wp_error( check_password_reset_key( $key, $login ) );
	}

	/** @return array [mode, message] */
	private static function post() {
		$p = wp_unslash( $_POST );
		$ip = Mdrv_Dlv_Util::ip();
		$act = isset( $p['mdrv_act'] ) ? sanitize_key( $p['mdrv_act'] ) : '';
		if ( 'login' === $act ) {
			if ( ! isset( $p['_mdrv'] ) || ! wp_verify_nonce( sanitize_text_field( $p['_mdrv'] ), 'mdrv_login' ) ) { return array( 'login', self::GENERIC_FAIL ); }
			$email = isset( $p['email'] ) ? sanitize_text_field( $p['email'] ) : '';
			$k1 = 'lf:ip:' . $ip; $k2 = 'lf:em:' . strtolower( $email ) . '|' . $ip;
			if ( Mdrv_Dlv_Limiter::current( $k1 ) >= 15 || Mdrv_Dlv_Limiter::current( $k2 ) >= 5 ) { return array( 'login', self::LOCKED ); }
			$user = wp_authenticate( $email, isset( $p['password'] ) ? (string) $p['password'] : '' ); // Wordfence / Turnstile filters apply
			if ( is_wp_error( $user ) || ! Mdrv_Dlv_Util::is_active_driver( $user->ID ) ) {
				Mdrv_Dlv_Limiter::count( $k1, 900 ); Mdrv_Dlv_Limiter::count( $k2, 900 ); // right password on a non-driver is still a failure, no session
				return array( 'login', self::GENERIC_FAIL );
			}
			Mdrv_Dlv_Limiter::reset( $k2 );
			wp_set_current_user( $user->ID ); wp_set_auth_cookie( $user->ID, true );
			do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the core sign-in action, so security plugins see portal sign-ins
			wp_safe_redirect( Mdrv_Dlv_Util::portal_url() ); exit;
		}
		if ( 'forgot' === $act ) {
			$ok = isset( $p['_mdrv'] ) && wp_verify_nonce( sanitize_text_field( $p['_mdrv'] ), 'mdrv_forgot' );
			$lim = Mdrv_Dlv_Limiter::hit( 'forgot:' . $ip, 5, 3600 );
			if ( $ok && $lim['ok'] && ! empty( $p['email'] ) ) { self::$portal_reset = true; retrieve_password( sanitize_text_field( $p['email'] ) ); }
			return array( 'forgot_done', 'If that email has a driver account, a reset link is on its way.' ); // same answer for every email
		}
		if ( 'reset' === $act ) {
			$lim = Mdrv_Dlv_Limiter::hit( 'forgot:' . $ip, 5, 3600 );
			$login = isset( $p['login'] ) ? sanitize_text_field( $p['login'] ) : ''; $key = isset( $p['key'] ) ? sanitize_text_field( $p['key'] ) : '';
			$pw = isset( $p['password'] ) ? (string) $p['password'] : '';
			$u = ( $lim['ok'] && isset( $p['_mdrv'] ) && wp_verify_nonce( sanitize_text_field( $p['_mdrv'] ), 'mdrv_reset' ) ) ? check_password_reset_key( $key, $login ) : null;
			if ( ! $u || is_wp_error( $u ) ) { return array( 'login', 'That reset link is not valid. Request a new one.' ); }
			$why = self::reset_problem( $u, $pw );
			if ( '' !== $why ) { return array( 'reset', $why ); }
			reset_password( $u, $pw );
			return array( 'login', 'Password updated. Sign in.' );
		}
		return array( 'login', '' );
	}

	/** Same rules as the wp-login reset form: at least 8 characters, the dispatch password rules, and every validate_password_reset check. '' = OK. */
	public static function reset_problem( $user, $pw ) {
		if ( strlen( (string) $pw ) < 8 ) { return 'Use at least 8 characters.'; }
		$why = Mdrv_Auth::new_password_problem( $user, (string) $pw );
		if ( '' !== $why ) { return $why; }
		$errors = new WP_Error();
		do_action( 'validate_password_reset', $errors, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the core reset action, so other password rules apply here too
		if ( $errors->has_errors() ) { return wp_strip_all_tags( implode( ' ', $errors->get_error_messages() ) ); }
		return '';
	}

	private static function page( $tpl, array $v ) {
		$v['brand'] = self::brand();
		extract( $v, EXTR_SKIP );
		include MDRV_DLV_ROOT . '/public/templates/' . $tpl . '.php';
		exit;
	}

	public static function brand() {
		$s = Mdrv_Dlv_Settings::all();
		return array( 'title' => '' !== $s['brand_title'] ? $s['brand_title'] : get_bloginfo( 'name' ), 'subtitle' => $s['brand_subtitle'], 'logo' => $s['brand_logo'], 'color' => $s['brand_color'], 'theme' => $s['portal_theme'] );
	}

	/** Screen to open first (?mdrv_screen=, or the old app's claim link while the compatibility layer is on). */
	private static function initial_screen() {
		if ( isset( $_GET['mdrv_screen'] ) ) { return sanitize_key( wp_unslash( $_GET['mdrv_screen'] ) ); } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken
		return (string) apply_filters( 'mdrv_portal_initial_screen', '' );
	}

	private static function shell( $uid ) {
		$s = Mdrv_Dlv_Settings::all(); $u = get_userdata( $uid );
		$cfg = array(
			'version' => 1, 'lang' => Mdrv_Dlv_Lang::of( $uid ), 'i18n' => Mdrv_Dlv_Lang::strings( Mdrv_Dlv_Lang::of( $uid ) ), 'root' => esc_url_raw( rest_url( 'metro-driver/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ), 'inApp' => Mdrv_Dlv_Util::in_app(),
			'portal' => Mdrv_Dlv_Util::portal_url(), 'lost' => Mdrv_Dlv_Util::portal_url( Mdrv_Util::app_flags( 'session_lost' ) ), 'noClock' => Mdrv_Dlv_Orders::no_clock( $uid ), 'logout' => wp_nonce_url( Mdrv_Dlv_Util::portal_url( array( 'mdrv_logout' => 1 ) ), 'mdrv_logout' ),
			'user' => array( 'name' => $u->display_name, 'phone' => (string) get_user_meta( $uid, 'mdrv_phone', true ), 'vehicle' => (string) get_user_meta( $uid, 'mdrv_vehicle', true ), 'plate' => (string) get_user_meta( $uid, 'mdrv_plate', true ), 'available' => '0' !== (string) get_user_meta( $uid, Mdrv_Keys::U_AVAILABILITY, true ) ),
			'perm' => array( 'contact' => (bool) $s['show_contact'], 'products' => (bool) $s['show_products'], 'prices' => (bool) $s['show_prices'], 'selfClaim' => Mdrv_Dlv_Orders::claim_open( $uid ), 'claimMap' => (bool) $s['claim_map'], 'routing' => Mdrv_Dlv_Routing::enabled(), 'reorder' => ! empty( $s['reorder'] ) ),
			'reasons' => Mdrv_Dlv_Text::reasons( $s['failed_reasons'] ), 'dispatchPhone' => $s['dispatch_phone'], 'gpsMinutes' => (int) $s['portal_gps_min'],
			'mapKey' => ( $s['claim_map'] || true ) ? Mdrv_Dlv_Google::key( 'maps_js' ) : '', 'initial' => self::initial_screen(),
			'currency' => Mdrv_Dlv_Units::currency(), 'clockWeb' => self::web_clock(),
			'clockState' => ( null === ( $c = Mdrv_Dlv_Util::clocked_in( $uid ) ) ) ? 'none' : ( $c ? 'in' : 'out' ),
		);
		self::page( 'portal', array( 'cfg' => $cfg ) );
	}
}
