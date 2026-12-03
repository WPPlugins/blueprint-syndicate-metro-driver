<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Table registry + dbDelta installer with automatic version bump.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Schema {

	private static $tables = array();

	/**
	 * Register a table. $name has no prefix ('tracking' becomes {$wpdb->prefix}mdrv_tracking).
	 * $sql_body is the inside of CREATE TABLE: columns and keys, written for dbDelta
	 * (two spaces after PRIMARY KEY, one definition per line, KEY not INDEX). Additive only.
	 */
	public static function add_table( $name, $sql_body ) {
		self::$tables[ $name ] = $sql_body;
	}

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'mdrv_' . $name;
	}

	public static function names() {
		return array_keys( self::$tables );
	}

	/** Fingerprint of every registered table; a new table or column changes it and triggers dbDelta. */
	public static function fingerprint() {
		ksort( self::$tables );
		return MDRV_DB_VERSION . '-' . md5( wp_json_encode( self::$tables ) );
	}

	public static function sql() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$out     = array();
		foreach ( self::$tables as $name => $body ) {
			$out[] = 'CREATE TABLE ' . self::table( $name ) . " (\n" . trim( $body ) . "\n) $charset;";
		}
		return $out;
	}

	public static function install() {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( self::sql() as $sql ) {
			dbDelta( $sql );
		}
		update_option( Mdrv_Keys::OPT_DB_VERSION, self::fingerprint(), false );
	}

	/** Cheap check on every request (one option read). */
	public static function maybe_upgrade() {
		if ( get_option( Mdrv_Keys::OPT_DB_VERSION ) !== self::fingerprint() ) {
			self::install();
		}
	}

	public static function register_core_tables() {
		self::add_table( 'tracking', "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
driver_id bigint(20) unsigned NOT NULL,
lat decimal(10,7) NOT NULL,
lng decimal(10,7) NOT NULL,
device_time datetime NOT NULL,
received_at datetime NOT NULL,
accuracy_m float DEFAULT NULL,
speed_ms float DEFAULT NULL,
heading_deg float DEFAULT NULL,
battery_pct tinyint(3) unsigned DEFAULT NULL,
charging tinyint(1) DEFAULT NULL,
source varchar(10) NOT NULL DEFAULT 'app',
flag varchar(20) NOT NULL DEFAULT '',
legacy_id bigint(20) unsigned DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY legacy_id (legacy_id),
KEY driver_time (driver_id,device_time),
KEY received_at (received_at)" );
		self::add_table( 'tracking_flagged', "id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
driver_id bigint(20) unsigned NOT NULL,
lat decimal(10,7) DEFAULT NULL,
lng decimal(10,7) DEFAULT NULL,
device_time datetime DEFAULT NULL,
received_at datetime NOT NULL,
accuracy_m float DEFAULT NULL,
reason varchar(40) NOT NULL DEFAULT '',
legacy_id bigint(20) unsigned DEFAULT NULL,
PRIMARY KEY  (id),
UNIQUE KEY legacy_id (legacy_id),
KEY driver_time (driver_id,received_at)" );
		self::add_table( 'order_index', "order_id bigint(20) unsigned NOT NULL,
driver_id bigint(20) unsigned NOT NULL DEFAULT 0,
status varchar(40) NOT NULL DEFAULT '',
sort int(11) NOT NULL DEFAULT 0,
total decimal(14,2) NOT NULL DEFAULT 0,
refund decimal(14,2) NOT NULL DEFAULT 0,
payment_method varchar(60) NOT NULL DEFAULT '',
city varchar(100) NOT NULL DEFAULT '',
delivered_at datetime DEFAULT NULL,
failed_at datetime DEFAULT NULL,
PRIMARY KEY  (order_id),
KEY driver_status (driver_id,status),
KEY delivered_at (delivered_at)" );
		self::add_table( 'migration', "step varchar(30) NOT NULL,
mode varchar(8) NOT NULL DEFAULT 'commit',
cursor_pos varchar(100) NOT NULL DEFAULT '',
done tinyint(1) NOT NULL DEFAULT 0,
found int(11) NOT NULL DEFAULT 0,
copied int(11) NOT NULL DEFAULT 0,
skipped int(11) NOT NULL DEFAULT 0,
errors int(11) NOT NULL DEFAULT 0,
error_ids text,
notes text,
started_at datetime DEFAULT NULL,
finished_at datetime DEFAULT NULL,
PRIMARY KEY  (step,mode)" );
	}
}
