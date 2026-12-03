<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Cron registry. Events self-heal on init, only while the plugin is active.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Cron {

	private static $events = array();

	/** Recurrence: 'hourly', 'twicedaily', 'daily', 'mdrv_5min', 'mdrv_15min'. */
	public static function register( $hook, $recurrence, $callback ) {
		self::$events[ $hook ] = $recurrence;
		self::on( $hook, $callback );
	}

	/** True while a legacy delivery plugin is active: the parallel run lets one system send, so ours stays quiet. */
	public static function held() {
		return Mdrv_Migrator::legacy_plugin_active();
	}

	/** add_action whose callback does nothing while held(). */
	public static function on( $hook, $callback, $args = 1 ) {
		add_action( $hook, function () use ( $callback ) {
			if ( Mdrv_Cron::held() ) {
				return null;
			}
			return call_user_func_array( $callback, func_get_args() );
		}, 10, $args );
	}

	public static function hooks() {
		return array_keys( self::$events );
	}

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( 'init', array( __CLASS__, 'heal' ), 20 );
	}

	public static function schedules( $s ) {
		$s['mdrv_5min']  = array( 'interval' => 300, 'display' => 'Every 5 minutes (Metro Driver)' );
		$s['mdrv_15min'] = array( 'interval' => 900, 'display' => 'Every 15 minutes (Metro Driver)' );
		return $s;
	}

	public static function heal() {
		if ( ! Mdrv_Util::is_plugin_active_fresh( MDRV_FILE ) || self::held() ) {
			return;
		}
		foreach ( self::$events as $hook => $rec ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + 60, $rec, $hook );
			}
		}
		self::drop_unregistered();
	}

	/** Free build: a store that ran Pro keeps Pro's repeating events (route watch, staff mail); this build has no code for them. */
	public static function drop_unregistered() {
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( (array) $hooks as $h => $runs ) {
				$repeating = (bool) array_filter( (array) $runs, function ( $r ) { return ! empty( $r['schedule'] ); } );
				if ( 0 === strpos( (string) $h, 'mdrv_' ) && $repeating && ! isset( self::$events[ $h ] ) ) {
					wp_unschedule_hook( $h );
				}
			}
		}
	}

	/** Deactivation: every mdrv_ event and the Action Scheduler group. */
	public static function clear_all() {
		$cron = _get_cron_array();
		if ( is_array( $cron ) ) {
			foreach ( $cron as $hooks ) {
				foreach ( array_keys( $hooks ) as $h ) {
					if ( 0 === strpos( $h, 'mdrv_' ) ) {
						wp_unschedule_hook( $h );
					}
				}
			}
		}
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'metro-driver' );
		}
	}
}
