<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * WordPress privacy tools (Tools > Export / Erase Personal Data) for the drivers' GPS trail.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Privacy {
	const PAGE = 200;

	public static function __callStatic( $m, $a ) {
		return Mdrv_Ext::call( __CLASS__, $m, $a );
	}

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function exporters( $list ) {
		$list['metro-driver-gps']          = array( 'exporter_friendly_name' => 'Metro Driver GPS trail', 'callback' => array( __CLASS__, 'export_gps' ) );
		return (array) apply_filters( 'mdrv_privacy_exporters', $list ); // Add-ons add the data they keep.
	}

	public static function erasers( $list ) {
		$list['metro-driver-gps']     = array( 'eraser_friendly_name' => 'Metro Driver GPS trail', 'callback' => array( __CLASS__, 'erase_gps' ) );
		return (array) apply_filters( 'mdrv_privacy_erasers', $list );
	}

	public static function uid( $email ) {
		$u = get_user_by( 'email', (string) $email );
		return $u ? (int) $u->ID : 0;
	}

	public static function has( $name ) {
		return in_array( $name, Mdrv_Schema::names(), true );
	}

	/** One page of rows for a user. */
	public static function rows( $table, $col, $uid, $page ) {
		global $wpdb;
		$t = Mdrv_Schema::table( $table );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $col = %d ORDER BY id ASC LIMIT %d OFFSET %d", $uid, self::PAGE, max( 0, (int) $page - 1 ) * self::PAGE ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- our own table and column names from fixed lists
	}

	public static function item( $group, $label, $id, array $row, array $skip = array() ) {
		$data = array();
		foreach ( $row as $k => $v ) {
			if ( in_array( $k, $skip, true ) || null === $v || '' === $v ) {
				continue;
			}
			$data[] = array( 'name' => (string) $k, 'value' => is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) );
		}
		return array( 'group_id' => $group, 'group_label' => $label, 'item_id' => $group . '-' . $id, 'data' => $data );
	}

	public static function export_gps( $email, $page = 1 ) {
		$uid = self::uid( $email );
		$out = array();
		foreach ( array( 'tracking' => 'Metro Driver GPS trail', 'tracking_flagged' => 'Metro Driver GPS fixes flagged' ) as $tbl => $label ) {
			if ( $uid && self::has( $tbl ) ) {
				foreach ( self::rows( $tbl, 'driver_id', $uid, $page ) as $r ) {
					$out[] = self::item( 'mdrv-' . $tbl, $label, $r['id'], $r, array( 'id', 'driver_id', 'legacy_id' ) );
				}
			}
		}
		return array( 'data' => $out, 'done' => count( $out ) < self::PAGE );
	}


	public static function erase_gps( $email, $page = 1 ) {
		global $wpdb;
		$uid = self::uid( $email );
		$n   = 0;
		foreach ( array( 'tracking', 'tracking_flagged' ) as $tbl ) {
			if ( $uid && self::has( $tbl ) ) {
				$n += (int) $wpdb->delete( Mdrv_Schema::table( $tbl ), array( 'driver_id' => $uid ) );
			}
		}
		return array( 'items_removed' => $n > 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}

}
