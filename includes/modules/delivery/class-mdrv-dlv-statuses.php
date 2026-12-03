<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Order statuses: registers the generic defaults only if no other plugin already registered the slug. */
class Mdrv_Dlv_Statuses {
	private static $mine = array();

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 99 );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_to_list' ), 20 );
	}

	/** The "wc-" statuses this plugin registered in this request. */
	public static function mine() { return self::$mine; }

	/** Tests only. */
	public static function set_mine_for_test( array $m ) { self::$mine = $m; }

	public static function defaults() {
		return array( 'driver-assigned' => 'Driver assigned', 'out-for-delivery' => 'Out for delivery', 'failed-delivery' => 'Failed delivery' );
	}

	/** Slug for a kind: ready|assigned|out|delivered|failed (no "wc-" prefix). */
	public static function slug( $kind ) { return (string) Mdrv_Dlv_Settings::get( 'status_' . $kind ); }

	public static function register() {
		$want = array(
			Mdrv_Dlv_Settings::get( 'status_assigned' ) => 'Driver assigned',
			Mdrv_Dlv_Settings::get( 'status_out' )      => 'Out for delivery',
			Mdrv_Dlv_Settings::get( 'status_failed' )   => 'Failed delivery',
		);
		foreach ( $want as $slug => $label ) {
			if ( ! isset( self::defaults()[ $slug ] ) || get_post_status_object( 'wc-' . $slug ) ) { continue; } // only our own defaults, only when free
			$label = apply_filters( 'mdrv_status_label', $label, $slug );
			register_post_status( 'wc-' . $slug, array(
				'label' => $label, 'public' => true, 'exclude_from_search' => false, 'show_in_admin_all_list' => true,
				'show_in_admin_status_list' => true,
				'label_count' => self::label_count( $label ),
			) );
			self::$mine[ 'wc-' . $slug ] = $label;
		}
	}

	/** The label is the store's own (filterable), so the count text is not a translatable string: the shape _n_noop() returns. */
	private static function label_count( $label ) {
		$t = $label . ' <span class="count">(%s)</span>';
		return array( 0 => $t, 1 => $t, 'singular' => $t, 'plural' => $t, 'context' => null, 'domain' => null );
	}

	/** Not tied to register(): YITH SMS reads this list before init 99 and hooks only the statuses it finds (the vendor used to register Failed delivery earlier). */
	public static function add_to_list( $s ) {
		foreach ( self::$mine as $k => $l ) { if ( ! isset( $s[ $k ] ) ) { $s[ $k ] = $l; } }
		foreach ( self::defaults() as $slug => $label ) {
			if ( ! isset( $s[ 'wc-' . $slug ] ) && in_array( $slug, array( self::slug( 'assigned' ), self::slug( 'out' ), self::slug( 'failed' ) ), true ) ) { $s[ 'wc-' . $slug ] = apply_filters( 'mdrv_status_label', $label, $slug ); }
		}
		return $s;
	}
}
