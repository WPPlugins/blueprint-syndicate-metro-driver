<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Cron: self-healing schedules (only while the plugin is active), watchdog, route watch, GPS retention. */
class Mdrv_Dlv_Cron {
	public static function __callStatic( $m, $a ) { return Mdrv_Ext::call( __CLASS__, $m, $a ); }
	/** Register with the core scheduler (self-heals only while active; cleared on deactivation). Called at module load. */
	public static function init() {
		Mdrv_Cron::register( 'mdrv_gps_retention', 'daily', array( 'Mdrv_Dlv_Tracking', 'retention' ) );
		Mdrv_Cron::on( 'mdrv_gps_retention_continue', array( 'Mdrv_Dlv_Tracking', 'retention' ) );
		do_action( 'mdrv_dlv_cron_init' ); // Add-ons register their delivery jobs here.
	}

}
