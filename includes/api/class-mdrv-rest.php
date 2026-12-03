<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * REST wrapper for namespace metro-driver/v1 with permission helpers and rate limits.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Rest {
	const NS = 'metro-driver/v1';

	/** @var array path => list of register_rest_route arg sets (with wrapped permission callback). */
	private static $registry = array();
	private static $pending  = array();
	/** @var array path => list of array(methods, auth, rate) as registered (rate = array(limit, window, scope) or null). */
	private static $meta = array();

	public static function init() {
		Mdrv_Auth::register_password_rules();
		add_action( 'rest_api_init', array( __CLASS__, 'register_all' ), 5 );
		add_action( 'rest_api_init', function () {
			Mdrv_Auth::register_routes();
		}, 4 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache_private' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'log_refused' ), 20, 3 );
	}

	/**
	 * Register a route under metro-driver/v1.
	 *
	 * $args: methods, callback, args (WP arg schema), and
	 *   auth  : 'public' | 'token' (any signed-in user) | 'driver' (default) | 'staff' | 'dispatch' | 'key' (callable key_check)
	 *   cap   : optional extra capability the user must hold
	 *   rate  : optional array(limit, window_seconds, scope 'ip'|'user') counted per route
	 * Token (Authorization: Bearer / X-MDRV-Token) or cookie + X-WP-Nonce both work.
	 */
	public static function route( $path, array $args ) {
		$args = wp_parse_args( $args, array( 'methods' => 'GET', 'auth' => 'driver' ) );
		$set  = array(
			'methods'             => $args['methods'],
			'callback'            => $args['callback'],
			'permission_callback' => self::permission( $path, $args ),
			'args'                => isset( $args['args'] ) ? $args['args'] : array(),
		);
		self::$registry[ $path ][] = $set;
		self::$meta[ $path ][]     = array( 'methods' => $args['methods'], 'auth' => $args['auth'], 'rate' => ! empty( $args['rate'] ) ? $args['rate'] : null );
		if ( did_action( 'rest_api_init' ) ) {
			register_rest_route( self::NS, $path, $set );
		} else {
			self::$pending[] = array( $path, $set );
		}
	}

	public static function register_all() {
		foreach ( self::$pending as $p ) {
			register_rest_route( self::NS, $p[0], $p[1] );
		}
		self::$pending = array();
	}

	public static function route_meta() {
		return self::$meta;
	}

	public static function registry() {
		return self::$registry;
	}

	public static function permission( $path, array $args ) {
		return function ( $request ) use ( $path, $args ) {
			$mode = $args['auth'];
			if ( 'key' === $mode ) { // Owner API keys and OAuth tokens: their own check, with its own per-credential rate limit.
				return call_user_func( $args['key_check'], $request );
			}
			if ( ! empty( $args['rate'] ) ) {
				$scope = isset( $args['rate'][2] ) ? $args['rate'][2] : 'ip';
				$who   = 'user' === $scope ? 'u' . get_current_user_id() : Mdrv_Util::client_ip();
				if ( 'user' === $scope && 'public' !== $mode ) {
					$pre = Mdrv_Auth::from_request( $request );
					$who = is_array( $pre ) ? 'u' . $pre['user_id'] : $who;
				}
				// WordPress calls a permission callback a second time to build the Allow header: count each request once.
				static $seen = array();
				$once = spl_object_id( $request ) . $path;
				if ( ! isset( $seen[ $once ] ) ) {
					$seen[ $once ] = Mdrv_Util::rate_hit( $path . '|' . $who, $args['rate'][0], $args['rate'][1] );
				}
				if ( ! $seen[ $once ] ) {
					return self::error( 'rate_limited', __( 'Too many requests. Please wait and try again.', 'blueprint-syndicate-metro-driver' ), 429 );
				}
			}
			if ( 'public' === $mode ) {
				return true;
			}
			$auth = Mdrv_Auth::from_request( $request );
			if ( is_wp_error( $auth ) ) {
				return $auth;
			}
			if ( is_array( $auth ) ) {
				wp_set_current_user( $auth['user_id'] );
				Mdrv_Auth::$current = $auth;
			} elseif ( ! is_user_logged_in() ) {
				return self::error( 'unauthorized', __( 'Sign in required.', 'blueprint-syndicate-metro-driver' ), 401 );
			}
			$uid = get_current_user_id();
			$ok  = true;
			switch ( $mode ) {
				case 'driver':
					$ok = Mdrv_Caps::is_active_driver( $uid );
					break;
				case 'staff':
					$ok = Mdrv_Caps::is_staff( $uid );
					break;
				case 'dispatch':
					$ok = current_user_can( Mdrv_Caps::DISPATCH );
					break;
				case 'token': // Any signed-in user.
					break;
				default: // A mode this wrapper does not know fails closed.
					$ok = false;
			}
			if ( $ok && ! empty( $args['cap'] ) ) {
				$ok = current_user_can( $args['cap'] );
			}
			return $ok ? true : self::error( 'forbidden', __( 'Not allowed.', 'blueprint-syndicate-metro-driver' ), 403 );
		};
	}

	/** One line in WooCommerce > Status > Logs (source metro-driver) for every Metro Driver API call answered 400 or worse. Never bodies, tokens or passwords. */
	public static function log_refused( $response, $server, $request ) {
		$route = (string) $request->get_route();
		$ours  = false;
		foreach ( (array) apply_filters( 'mdrv_rest_namespaces', array( self::NS ) ) as $ns ) { // An add-on may log its own namespace too.
			$ours = $ours || 0 === strpos( $route, '/' . $ns . '/' );
		}
		if ( ! $ours || ! function_exists( 'wc_get_logger' ) || ! is_object( $response ) || $response->get_status() < 400 ) {
			return $response;
		}
		$status = (int) $response->get_status();
		$data   = $response->get_data();
		$code   = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '';
		$who = (array) apply_filters( 'mdrv_rest_log_who', array( 'user' => get_current_user_id(), 'reason' => '' ), $request ); // An add-on that signs apps in knows who tried.
		wc_get_logger()->log( $status >= 500 ? 'error' : 'warning', self::error_line( $request->get_method(), $route, $status, $code, (int) ( isset( $who['user'] ) ? $who['user'] : 0 ), Mdrv_Util::client_ip(), isset( $who['reason'] ) ? (string) $who['reason'] : '' ), array( 'source' => 'metro-driver' ) );
		return $response;
	}

	public static function error_line( $method, $route, $status, $code, $uid, $ip, $reason = '' ) {
		$route = preg_replace( '/[A-Za-z0-9_-]{32,}/', '<hidden>', (string) $route );
		return sprintf( '%s %s %d %s user=%d ip=%s%s', $method, $route, $status, $code, $uid, $ip, '' !== (string) $reason ? ' reason=' . $reason : '' );
	}

	public static function error( $reason, $message, $status = 400 ) {
		return new WP_Error( 'mdrv_' . $reason, $message, array( 'status' => $status ) );
	}

	/** Anything authenticated or private is never cached. */
	public static function no_cache_private( $response, $server, $request ) {
		if ( 0 === strpos( $request->get_route(), '/' . self::NS ) && '/' . self::NS . '/connect' !== $request->get_route() ) {
			$response->header( 'Cache-Control', 'no-store' );
		}
		return $response;
	}
}
