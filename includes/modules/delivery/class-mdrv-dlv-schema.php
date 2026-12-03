<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Tables owned by the delivery module (dbDelta is idempotent, so a core schema with the same names is harmless). */
class Mdrv_Dlv_Schema {
	public static function init() {} // tables are created by the core schema (tracking, tracking_flagged, order_index)

	public static function utc( $ts ) { return gmdate( 'Y-m-d H:i:s', (int) $ts ); }
	public static function ts( $utc ) { return $utc ? (int) strtotime( $utc . ' UTC' ) : 0; }
	/** Timestamp from a meta value stored as UTC 'Y-m-d H:i:s' (or a legacy int). */
	public static function meta_ts( $v ) { return is_numeric( $v ) ? (int) $v : self::ts( (string) $v ); }

	/** A deleted or trashed order must not stay in the index (it would still count for its driver). */
	public static function unindex_order( $id ) {
		global $wpdb;
		$wpdb->delete( $wpdb->prefix . 'mdrv_order_index', array( 'order_id' => (int) $id ) );
	}

	public static function index_order( $order, $kind ) {
		global $wpdb;
		$o = is_numeric( $order ) ? wc_get_order( $order ) : $order;
		if ( ! $o ) { return; }
		$wpdb->replace( $wpdb->prefix . 'mdrv_order_index', array(
			'order_id' => $o->get_id(), 'driver_id' => (int) $o->get_meta( 'mdrv_driver_id' ), 'status' => $kind,
			'sort' => (int) $o->get_meta( 'mdrv_route_sort' ), 'total' => (float) $o->get_total(), 'refund' => (float) $o->get_total_refunded(),
			'payment_method' => substr( (string) $o->get_payment_method(), 0, 40 ), 'city' => substr( (string) $o->get_shipping_city(), 0, 80 ),
			'delivered_at' => ( $t = self::meta_ts( $o->get_meta( 'mdrv_delivered_at' ) ) ) ? self::utc( $t ) : null,
			'failed_at' => ( $t = self::meta_ts( $o->get_meta( 'mdrv_failed_at' ) ) ) ? self::utc( $t ) : null,
		) );
	}
}
