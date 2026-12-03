<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Customer tracking page, short links, tracking data and customer messages. */
class Mdrv_Dlv_Customer {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
	}

	public static function secret() {
		return (string) get_option( Mdrv_Keys::OPT_LINK_SALT, '' );
	}

	public static function tracking_url( $order ) {
		$o = is_numeric( $order ) ? wc_get_order( $order ) : $order;
		if ( ! $o ) { return ''; }
		if ( ! Mdrv_Connect::front_end_enabled() ) { return home_url( '/tracking/?k=' . rawurlencode( preg_replace( '/^wc_order_/', '', $o->get_order_key() ) ) ); } // short links are off in the parallel run
		$code = Mdrv_Dlv_Privacy::short_code( $o->get_id(), self::secret() );
		return home_url( '/' . trim( Mdrv_Dlv_Settings::get( 'short_prefix' ), '/' ) . '/' . $code );
	}

	/** Page and short link handling on request parsing; no rewrite rules, no .htaccess. */
	public static function route() {
		$path = Mdrv_Dlv_Util::request_path();
		if ( ! Mdrv_Connect::front_end_enabled() ) { return; } // parallel run: the legacy plugin owns /tracking/ and its short links
		$slug = Mdrv_Connect::page_path( 'tracking' ); $pre = trim( (string) Mdrv_Dlv_Settings::get( 'short_prefix' ), '/' );
		if ( $path === $slug ) { self::render_page(); }
		if ( '' !== $pre && 0 === strpos( $path, $pre . '/' ) && substr_count( $path, '/' ) === 1 ) {
			$id = Mdrv_Dlv_Privacy::short_decode( substr( $path, strlen( $pre ) + 1 ), self::secret() );
			$o = $id ? wc_get_order( $id ) : null;
			Mdrv_Dlv_Util::no_cache();
			if ( ! $o ) { self::not_found(); }
			header( 'Referrer-Policy: no-referrer' );
			wp_safe_redirect( add_query_arg( 'k', $o->get_order_key(), home_url( '/' . $slug . '/' ) ), 302 );
			exit;
		}
	}

	/** Order of a tracking key, full or without the wc_order_ prefix (the vendor's link form). @return WC_Order|null */
	public static function track_key_order( $key ) {
		$key = is_string( $key ) ? substr( preg_replace( '/[^A-Za-z0-9_]/', '', $key ), 0, 60 ) : '';
		if ( '' === $key || ! Mdrv_Dlv_Util::wc_ready() || ! function_exists( 'wc_get_order_id_by_order_key' ) ) { return null; }
		$id = (int) wc_get_order_id_by_order_key( $key );
		if ( ! $id ) { $id = (int) wc_get_order_id_by_order_key( 'wc_order_' . $key ); }
		$o = $id ? wc_get_order( $id ) : null;
		return $o ? $o : null;
	}


	private static function not_found() {
		status_header( 404 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Order not found</title><body style="font-family:system-ui;text-align:center;padding:3rem 1rem"><h1 style="font-size:1.3rem">We couldn\'t find this order</h1>';
		exit;
	}

	public static function render_page() {
		Mdrv_Dlv_Util::no_cache();
		header( 'Referrer-Policy: no-referrer' );
		header( 'Content-Type: text/html; charset=utf-8' );
		$cfg = array( 'api' => esc_url_raw( rest_url( 'metro-driver/v1/track' ) ), 'poll' => 30, 'brand' => Mdrv_Dlv_Settings::get( 'brand_color' ), 'theme' => Mdrv_Dlv_Settings::get( 'portal_theme' ), 'store' => get_bloginfo( 'name' ) );
		include MDRV_DLV_ROOT . '/public/templates/tracking.php';
		exit;
	}

	public static function state_of( $order ) {
		$k = Mdrv_Dlv_Orders::kind( $order ); $st = $order->get_status();
		if ( in_array( $st, array( 'cancelled', 'refunded' ), true ) ) { return 'cancelled'; }
		if ( 'ready' === $k ) { return 'ready'; }
		if ( $k ) { return $k; }
		return 'received';
	}

	/** Public tracking data. Never exact position, never office, never a trail. */
	public static function track_data( $key ) {
		$o = self::track_key_order( $key );
		if ( ! $o ) { return null; }
		$state = self::state_of( $o ); $now = time();
		$done = max( Mdrv_Dlv_Schema::meta_ts( $o->get_meta( 'mdrv_delivered_at' ) ), Mdrv_Dlv_Schema::meta_ts( $o->get_meta( 'mdrv_failed_at' ) ) );
		if ( in_array( $state, array( 'delivered', 'failed' ), true ) && $done && $now - $done > DAY_IN_SECONDS ) { $state_only = true; } else { $state_only = false; }
		$driver = (int) $o->get_meta( 'mdrv_driver_id' );
		$stops_before = 0; $eta = 0; $dist = null; $stops = array();
		if ( 'out' === $state && $driver ) {
			$stops = Mdrv_Dlv_Routing::stops( $driver );
			foreach ( $stops as $i => $s ) { if ( $s->get_id() === $o->get_id() ) { $stops_before = $i; } }
			$eta = (int) $o->get_meta( 'mdrv_eta_ts' ); $dist = $o->get_meta( 'mdrv_eta_dist' );
			$dist = '' === $dist ? null : (int) $dist;
		}
		$stage = Mdrv_Dlv_Privacy::stage( array( 'state' => $state, 'stops_before' => $stops_before, 'distance_m' => $dist, 'eta_s' => $eta ? $eta - $now : null, 'near_fixes' => (int) $o->get_meta( 'mdrv_near_fixes' ) ) );
		$out = array( 'order' => $o->get_order_number(), 'stage' => $stage['code'], 'label' => $stage['label'], 'store' => get_bloginfo( 'name' ) );
		if ( $state_only ) { return $out; }
		$dispatch_phone = (string) Mdrv_Dlv_Settings::get( 'dispatch_phone' );
		$out['store_phone'] = (string) ( Mdrv_Dlv_Settings::get( 'store_phone' ) ?: $dispatch_phone );
		if ( 'out' === $state && $driver ) {
			$out['stops_before_text'] = $stops_before > 0 ? Mdrv_Dlv_Privacy::stops_before_text( $stops_before ) : '';
			$out = (array) apply_filters( 'mdrv_track_out', $out, $o, $stops_before, $eta, $now ); // An add-on with delivery times adds the time window.
			$out['pin'] = self::pin( $driver, $o, $stops );
		}
		if ( in_array( $stage['code'], array( 'assigned', 'on_the_way', 'next', 'almost', 'outside' ), true ) && $driver ) {
			$out['driver'] = self::driver_block( $driver, $stage['code'] );
			if ( empty( $out['driver']['phone'] ) && '' !== $dispatch_phone ) { $out['store_phone'] = $dispatch_phone; } // Drivers may have no number; the customer then calls dispatch.
		}
		return apply_filters( 'mdrv_track_data', $out, $o );
	}

	private static function pin( $driver, $order, array $stops ) {
		$fix = Mdrv_Dlv_Tracking::current_fix( $driver );
		if ( ! $fix || time() - (int) $fix['ts'] > 900 ) { return null; }
		if ( Mdrv_Dlv_Privacy::near_hidden_point( $fix['lat'], $fix['lng'], Mdrv_Dlv_Routing::office() ) ) { return null; } // A driver still at the store never puts a pin on it.
		$near_other = false;
		foreach ( $stops as $s ) {
			if ( $s->get_id() === $order->get_id() ) { continue; }
			$g = Mdrv_Dlv_Orders::geo( $s );
			if ( $g && Mdrv_Dlv_Route_Planner::distance_m( $fix['lat'], $fix['lng'], $g['lat'], $g['lng'] ) <= 150 ) { $near_other = true; break; }
		}
		if ( ! $near_other ) {
			foreach ( wc_get_orders( array( 'status' => array( Mdrv_Dlv_Statuses::slug( 'delivered' ) ), 'limit' => 20, 'date_modified' => '>' . ( time() - 1200 ), 'meta_key' => 'mdrv_driver_id', 'meta_value' => (int) $driver ) ) as $d ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- one driver's orders, by the indexed order meta key
				$g = Mdrv_Dlv_Orders::geo( $d );
				if ( $d->get_id() !== $order->get_id() && $g && Mdrv_Dlv_Schema::meta_ts( $d->get_meta( 'mdrv_delivered_at' ) ) > time() - 1200 && Mdrv_Dlv_Route_Planner::distance_m( $fix['lat'], $fix['lng'], $g['lat'], $g['lng'] ) <= 150 ) { $near_other = true; break; }
			}
		}
		$cell = Mdrv_Dlv_Privacy::grid_cell( $fix['lat'], $fix['lng'], Mdrv_Dlv_Privacy::pin_size( Mdrv_Dlv_Settings::get( 'pin_m' ), $near_other ) );
		// Area name: a coarse grid (about 1 km) separate from the pin cell, cached 30 days, its own daily cap. Empty text when capped or Google is off.
		$ar = floor( $fix['lat'] / 0.01 ); $ac = floor( $fix['lng'] / 0.01 );
		$ck = 'mdrv_area_' . md5( $ar . ':' . $ac ); $name = get_transient( $ck );
		if ( false === $name ) { $name = Mdrv_Dlv_Google::neighbourhood( ( $ar + 0.5 ) * 0.01, ( $ac + 0.5 ) * 0.01 ); set_transient( $ck, '' === $name ? '-' : $name, '' === $name ? HOUR_IN_SECONDS : 30 * DAY_IN_SECONDS ); }
		$g = Mdrv_Dlv_Orders::geo( $order );
		$d = $g ? Mdrv_Dlv_Route_Planner::distance_m( $fix['lat'], $fix['lng'], $g['lat'], $g['lng'] ) : null;
		return array( 'lat' => $cell['lat'], 'lng' => $cell['lng'], 'area' => '-' === $name ? '' : (string) $name, 'band' => Mdrv_Dlv_Privacy::distance_band( $d ), 'browser_key' => Mdrv_Dlv_Google::key( 'maps_js' ) );
	}

	public static function driver_block( $uid, $stage ) {
		$s = Mdrv_Dlv_Settings::all(); $u = get_userdata( $uid );
		$first = $u ? Mdrv_Dlv_Text::clean_name( strtok( $u->first_name ?: $u->display_name, ' ' ) ) : '';
		$b = array( 'name' => ( $s['show_name'] && '' !== $first ) ? $first . ' (Driver)' : 'Your driver', 'initial' => strtoupper( substr( $first ?: 'D', 0, 1 ) ), 'vehicle' => Mdrv_Dlv_Text::clean_plate( get_user_meta( $uid, 'mdrv_vehicle', true ) ) );
		if ( 'outside' === $stage ) { $b['plate'] = Mdrv_Dlv_Text::clean_plate( get_user_meta( $uid, 'mdrv_plate', true ) ); }
		if ( $s['show_photo'] && ( $pid = (int) get_user_meta( $uid, 'mdrv_photo_id', true ) ) ) { $b['photo'] = (string) wp_get_attachment_image_url( $pid, 'thumbnail' ); }
		if ( $s['show_phone'] ) { $ph = Mdrv_Dlv_Text::us_phone( get_user_meta( $uid, 'mdrv_phone', true ) ); if ( ! $ph ) { $ph = Mdrv_Dlv_Text::us_phone( get_user_meta( $uid, 'billing_phone', true ) ); } if ( $ph ) { $b['phone'] = $ph; $b['call_label'] = 'Call ' . ( $first ?: 'driver' ) . ' (Driver)'; } }
		return $b;
	}

}
