<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * The migrator (SPEC_MIGRATION). Legacy data is only ever read. Idempotent, resumable, dry run by default.
 * Legacy names appear here as data facts from LEGACY_DATA_MAP.md (migration source only).
 */

defined( 'ABSPATH' ) || exit;

class Mdrv_Migrator {

	const SRC_KEY = 'mdrv_mig_src'; // Fingerprint of the legacy order fields as last copied (cutover catch-up compares it).
	const STEPS = array( 'settings', 'pages', 'roles', 'tokens', 'orders', 'index', 'gps', 'staff', 'crons' );
	const BATCH_ORDERS = 500;
	const BATCH_GPS    = 5000;
	const BATCH_USERS  = 200;

	/** Legacy option => array( setting key, type ). Types: status int bool raw sec2min ms2s ids secret. */
	public static $option_map = array(
		'lddfw_processing_status'          => array( 'status_ready', 'status' ),
		'lddfw_driver_assigned_status'     => array( 'status_assigned', 'status' ),
		'lddfw_out_for_delivery_status'    => array( 'status_out', 'status' ),
		'lddfw_delivered_status'           => array( 'status_delivered', 'status' ),
		'lddfw_failed_attempt_status'      => array( 'status_failed', 'status' ),
		'lddfw_dispatch_phone_number'      => array( 'dispatch_phone', 'raw' ),
		'lddfw_google_api_key'             => array( 'google_browser_key', 'secret' ),
		'lddfw_google_api_key_server'      => array( 'google_server_key', 'secret' ),
		'lddfw_branding_title'             => array( 'brand_title', 'raw' ),
		'lddfw_branding_subtitle'          => array( 'brand_subtitle', 'raw' ),
		'lddfw_branding_logo'              => array( 'brand_logo_id', 'int' ),
		'lddfw_branding_background'        => array( 'brand_background', 'raw' ),
		'lddfw_branding_text_color'        => array( 'brand_text_color', 'raw' ),
		'lddfw_branding_button_background' => array( 'brand_button_bg', 'raw' ),
		'lddfw_branding_button_color'      => array( 'brand_button_color', 'raw' ),
		'lddfw_app_mode'                   => array( 'portal_theme', 'raw' ),
		'lddfw_self_assign_delivery_drivers' => array( 'self_claim', 'bool' ),
		'lddfw_self_assign_limitation'     => array( 'claim_limit', 'int' ),
		'lddfw_self_assign_show_map'       => array( 'claim_map', 'bool' ),
		'lddfw_driver_customer_permission' => array( 'show_customer', 'bool' ),
		'lddfw_driver_products_permission' => array( 'show_products', 'bool' ),
		'lddfw_driver_prices_permission'   => array( 'show_prices', 'bool' ),
		'lddfw_driver_billing_permission'  => array( 'show_billing', 'bool' ),
		'lddfw_navigation_app'             => array( 'nav_app', 'raw' ),
		'lddfw_add_time_to_eta'            => array( 'eta_add_min', 'sec2min' ),
		'lddfw_drivers_tracking_timing'    => array( 'browser_gps', 'bool' ),
		'lddfw_drivers_tracking_interval'  => array( 'browser_gps_interval_s', 'ms2s' ),
		'lddfw_driver_name_permission'     => array( 'show_driver_name', 'bool' ),
		'lddfw_driver_phone_permission'    => array( 'show_driver_phone', 'bool' ),
		'lddfw_driver_photo_permission'    => array( 'show_driver_photo', 'bool' ),
		'lddfw_enable_driver_reviews'      => array( 'reviews_on', 'bool' ),
		'lddfw_review_page_expiry'         => array( 'review_expiry', 'int' ),
		'lddfw_review_edit_window'         => array( 'review_edit_window', 'int' ),
		'lddfw_show_review_column'         => array( 'review_column', 'bool' ),
		'lddfw_sms_provider'               => array( 'sms_provider', 'raw' ),
		'lddfw_sms_api_sid'                => array( 'twilio_sid', 'secret' ),
		'lddfw_sms_api_auth_token'         => array( 'twilio_token', 'secret' ),
		'lddfw_sms_api_phone'              => array( 'twilio_from', 'raw' ),
		'lddfw_sms_assign_to_driver_template'   => array( 'sms_tpl_assign', 'raw' ),
		'lddfw_sms_start_delivery_template'     => array( 'sms_tpl_start', 'raw' ),
		'lddfw_sms_out_for_delivery_template'   => array( 'sms_tpl_out', 'raw' ),
		'lddfw_sms_delivered_template'          => array( 'sms_tpl_delivered', 'raw' ),
		'lddfw_sms_not_delivered_template'      => array( 'sms_tpl_failed', 'raw' ),
		'mbd_gps_cadence_minutes'          => array( 'gps_cadence_min', 'int' ),
		'mbd_gps_final_boost'              => array( 'gps_final_boost', 'bool' ),
		'mbd_gps_final_interval_s'         => array( 'gps_final_interval_s', 'int' ),
		'mbd_gps_final_distance_m'         => array( 'gps_final_distance_m', 'int' ),
		'mbd_gps_flag_accuracy_m'          => array( 'gps_flag_accuracy_m', 'int' ),
		'mbd_gps_max_speed_kmh'            => array( 'gps_max_speed_kmh', 'int' ),
		'mbd_gps_max_accuracy_m'           => array( 'gps_max_accuracy_m', 'int' ),
		'mbd_gps_max_age_seconds'          => array( 'gps_max_age_s', 'int' ),
		'mbd_gps_max_future_seconds'       => array( 'gps_max_future_s', 'int' ),
		'mbd_gps_rate_per_minute'          => array( 'gps_rate_per_min', 'int' ),
		'mbd_gps_min_interval_seconds'     => array( 'gps_min_interval_s', 'int' ),
		'mbd_gps_max_batch'                => array( 'gps_max_batch', 'int' ),
		'mbd_gps_retention_days'           => array( 'gps_retention_days', 'int' ),
		'mbd_approx_cell_m'                => array( 'approx_cell_m', 'int' ),
		'mbd_public_map_center'            => array( 'public_map_center', 'raw' ),
		'mbd_eta_city_speed_kmh'           => array( 'eta_city_speed_kmh', 'int' ),
		'mbd_eta_approach_extra_min'       => array( 'eta_approach_extra_min', 'int' ),
		'mbd_tracking_v2'                  => array( 'tracking_v2', 'bool' ),
		'mbd_customer_notify'              => array( 'customer_notify', 'raw' ),
		'mbd_customer_notify_types'        => array( 'customer_notify_types', 'raw' ),
		'mbd_tracking_editors'             => array( 'tracking_editors', 'ids' ),
		'mbd_google_keys'                  => array( 'google_key_modes', 'secret' ),
		'mbd_push_enabled'                 => array( 'push_enabled', 'bool' ),
	);

	/** Legacy option => new option name (copied whole when the target is missing). */
	public static $option_copy = array(
		'mbs_settings'            => 'mdrv_staff_settings',
		'woocommerce_customer_out_for_delivery_order_settings' => 'woocommerce_mdrv_out_for_delivery_settings',
		'woocommerce_customer_start_delivery_order_settings'   => 'woocommerce_mdrv_start_delivery_settings',
		'mbs_office_secret'       => 'mdrv_office_secret',
		'mbs_office_meta'         => 'mdrv_office_meta',
		'mbs_homebase_map'        => 'mdrv_homebase_map',
		'mbs_mail_log'            => 'mdrv_mail_log',
		'mbs_slack_log'           => 'mdrv_slack_log',
		'mbs_report_sent'         => 'mdrv_report_sent',
		'mbs_late_alerted'        => 'mdrv_late_alerted',
		'mbs_forgot_alerted'      => 'mdrv_forgot_alerted',
		'mbs_tracking_off_state'  => 'mdrv_tracking_off_state',
	);

	/** Options known and deliberately not copied (not an "unused" finding). */
	public static $option_skip = array(
		'lddfw_status_section', 'lddfw_tracking_table', 'lddfw_sync_table', 'afdd_app_token', 'afdd_app_account_id',
		'lddfw_store_address_latitude', 'lddfw_store_address_longitude', 'lddfw_delivery_drivers_page', 'lddfw_tracking_page',
		'lddfw_assign_show_map', 'mbd_db_version', 'mbs_db_version', 'mbd_track_salt', 'mbd_routing',
	);

	/** User meta: legacy => array( new key, type ). */
	public static $user_map = array(
		'lddfw_driver_account'      => array( Mdrv_Keys::U_ACCOUNT, 'str' ),
		'lddfw_driver_availability' => array( Mdrv_Keys::U_AVAILABILITY, 'str' ),
		'lddfw_driver_claim'        => array( Mdrv_Keys::U_CLAIM, 'str' ),
		'lddfw_tracking_status'     => array( Mdrv_Keys::U_TRACKING, 'str' ),
		'lddfw_driver_vehicle'      => array( Mdrv_Keys::U_VEHICLE, 'str' ),
		'lddfw_driver_licence_plate' => array( Mdrv_Keys::U_PLATE, 'str' ),
		'lddfw_driver_image'        => array( Mdrv_Keys::U_PHOTO, 'str' ),
		'lddfw_driver_navigation_app' => array( Mdrv_Keys::U_NAV_APP, 'str' ),
		'lddfw_driver_avg_rating'   => array( Mdrv_Keys::U_RATING_AVG, 'str' ),
		'lddfw_driver_rating_count' => array( Mdrv_Keys::U_RATING_COUNT, 'str' ),
	);

	/** Order meta: legacy => array( new key, type ). Types: int, utc (site-local date to UTC), str, geo, proof. */
	public static $order_map = array(
		'lddfw_driverid'                 => array( Mdrv_Keys::O_DRIVER, 'int' ),
		'lddfw_delivered_date'           => array( Mdrv_Keys::O_DELIVERED, 'utc' ),
		'lddfw_failed_attempt_date'      => array( Mdrv_Keys::O_FAILED, 'utc' ),
		'lddfw_failed_delivery_reason'   => array( Mdrv_Keys::O_FAILED_RSN, 'str' ),
		'lddfw_driver_note'              => array( Mdrv_Keys::O_FAILED_NOTE, 'str' ),
		'_lddfw_delivery_note_to_driver' => array( Mdrv_Keys::O_NOTE_DRIVER, 'str' ),
		'_lddfw_order_delivery_start'    => array( Mdrv_Keys::O_STARTED_AT, 'utc' ),
		'lddfw_order_sort'               => array( Mdrv_Keys::O_SORT, 'int' ),
		'_lddfw_address_geocode'         => array( Mdrv_Keys::O_GEOCODE, 'geo' ),
		'lddfw_order_signature'          => array( 'mdrv_proof_signature', 'str' ),
		'lddfw_order_delivery_image'     => array( 'mdrv_proof_image', 'str' ),
	);

	public static $legacy_crons = array(
		'lddfw_daily_event', 'mbd_tracking_watchdog', 'mbd_route_watch', 'mbd_gps_retention_continue', 'mbd_push_assigned_async',
		'mbd_vendor_push_async', 'mbs_mail_tick', 'mbs_forgot_check', 'mbs_sendhome_check', 'mbs_applink_verify',
	);

	public static $staff_tables = array(
		'shifts', 'punches', 'breaks', 'audit', 'requests', 'availability', 'pay_rates', 'pay_adjustments', 'pay_notes',
		'pay_reviews', 'problem_reports', 'alerts',
	);

	/** @var Mdrv_Mig_Data */
	public $data;
	public $commit    = false;
	public $overwrite = false;
	public $mode      = 'dry';
	public $batch     = 0;
	public $deadline  = 0;
	/** Cutover catch-up: legacy is the master, so values legacy removed are removed here too. */
	public $mirror    = false;
	private $held     = false;
	/** @var callable|null clock for tests */
	public $clock;

	public function __construct( ?Mdrv_Mig_Data $data = null ) {
		$this->data = $data ? $data : new Mdrv_Mig_Wpdb();
	}

	/** Take the migration lock for a whole sequence (cutover: before the legacy plugin is deactivated). False when someone else holds it. */
	public function hold_lock() {
		if ( $this->held ) {
			return true;
		}
		$this->held = (bool) $this->data->lock_acquire();
		return $this->held;
	}

	public function release_lock() {
		if ( $this->held ) {
			$this->held = false;
			$this->data->lock_release();
		}
	}

	/** Lock for one call: true when taken here (release it), 'held' when the caller already holds it, false when busy. */
	private function take() {
		return $this->held ? 'held' : $this->data->lock_acquire();
	}

	private function give( $how ) {
		if ( true === $how ) {
			$this->data->lock_release();
		}
	}

	/* ------------------------------------------------------------ detection */

	public static function detect_sources( ?Mdrv_Mig_Data $data = null ) {
		$data = $data ? $data : new Mdrv_Mig_Wpdb();
		$out  = array();
		$has  = function ( $o ) {
			return null !== get_option( $o, null );
		};
		if ( $has( 'lddfw_processing_status' ) || $has( 'lddfw_delivery_drivers_page' ) || $has( 'lddfw_driver_assigned_status' ) || $data->table_exists( 'lddfw_tracking' ) ) {
			$out[] = 'lddfw';
		}
		if ( $has( 'afdd_app_token' ) || $has( 'afdd_app_account_id' ) ) {
			$out[] = 'afdd';
		}
		if ( $has( 'mbs_db_version' ) || $data->tables_like( 'mbs_' ) ) {
			$out[] = 'mbs';
		}
		if ( $has( 'mbd_db_version' ) || $data->tables_like( 'mbd_' ) ) {
			$out[] = 'mbd';
		}
		return $out;
	}

	/** Parallel run: a legacy delivery plugin is active AND the store chose to run both. Metro Driver then stays quiet. */
	public static function legacy_plugin_active() {
		return self::legacy_plugin_installed_active() && (bool) get_option( Mdrv_Keys::OPT_PARALLEL, 0 );
	}

	/** The store moved its data over from Local Delivery Drivers or its app: the old "driver" role keeps meaning a driver. */
	public static function migrated_from_legacy() {
		return (bool) array_intersect( (array) get_option( Mdrv_Keys::OPT_SOURCES, array() ), array( 'lddfw', 'afdd' ) ) && (bool) get_option( 'mdrv_migration_report_commit' );
	}

	/** A legacy delivery plugin is in the active list (matched by folder name only), whatever the store chose. */
	public static function legacy_plugin_installed_active() {
		return (bool) self::legacy_plugin_files();
	}

	/** Page id of the legacy driver portal (takeover record, else the legacy option), 0 when unknown. */
	public static function legacy_portal_page_id() {
		$st = (array) get_option( Mdrv_Keys::OPT_TAKEOVER, array() );
		if ( ! empty( $st['portal_legacy'] ) ) { return (int) $st['portal_legacy']; }
		if ( ! empty( $st['portal_foreign'] ) ) { return (int) $st['portal_foreign']; }
		return (int) get_option( 'lddfw_delivery_drivers_page', 0 );
	}

	public static function legacy_plugin_files() {
		$out = array();
		$dirs = (array) apply_filters( 'mdrv_legacy_plugin_dirs', array( 'local-delivery-drivers', 'app-for-delivery-drivers', 'lddfw' ) );
		foreach ( Mdrv_Util::active_plugins() as $f ) {
			if ( preg_match( '#^(' . implode( '|', array_map( 'preg_quote', $dirs ) ) . ')[^/]*/#', (string) $f ) ) {
				$out[] = $f;
			}
		}
		return $out;
	}

	/* --------------------------------------------------------------- running */

	public static function cron_continue( $mode = 'commit' ) {
		$m = new self();
		$m->run( 'dry' === $mode ? 'dry' : 'commit' );
		if ( 'dry' === $mode ) {
			update_option( 'mdrv_dry_run_done', 1, false );
		}
	}

	private function now() {
		return $this->clock ? call_user_func( $this->clock ) : microtime( true );
	}

	public function over_budget() {
		return $this->deadline && $this->now() >= $this->deadline;
	}

	/**
	 * Run (or continue) the migration.
	 *
	 * @param string $mode 'dry' | 'commit'.
	 * @param array  $opts step (run only that step number 1-9), batch, budget (seconds, default 20), overwrite, restart.
	 * @return array Report: complete (bool), steps, locked (bool).
	 */
	public function run( $mode = 'dry', array $opts = array() ) {
		$this->mode      = 'commit' === $mode ? 'commit' : 'dry';
		$this->commit    = 'commit' === $this->mode;
		$this->overwrite = ! empty( $opts['overwrite'] );
		$this->batch     = isset( $opts['batch'] ) ? max( 1, (int) $opts['batch'] ) : 0;
		$budget          = isset( $opts['budget'] ) ? (float) $opts['budget'] : 20;
		$this->deadline  = $this->now() + $budget;
		$lock = $this->take();
		if ( ! $lock ) {
			return array( 'locked' => true, 'complete' => false, 'steps' => array() );
		}
		try {
			if ( ! empty( $opts['restart'] ) ) {
				$this->data->state_clear( $this->mode );
			}
			$only = isset( $opts['step'] ) ? (int) $opts['step'] : 0;
			foreach ( self::STEPS as $i => $step ) {
				if ( $only && $only !== $i + 1 ) {
					continue;
				}
				$st = $this->data->state_get( $step, $this->mode );
				if ( ! $st ) {
					$st = array( 'cursor' => '', 'done' => 0, 'found' => 0, 'copied' => 0, 'skipped' => 0, 'errors' => 0, 'error_ids' => array(), 'notes' => array(), 'started' => gmdate( 'Y-m-d H:i:s' ), 'finished' => null );
				}
				if ( $st['done'] && ! $only ) {
					continue;
				}
				if ( $st['done'] ) { // A single named step can be re-run.
					$st = array( 'cursor' => '', 'done' => 0, 'found' => 0, 'copied' => 0, 'skipped' => 0, 'errors' => 0, 'error_ids' => array(), 'notes' => array(), 'started' => gmdate( 'Y-m-d H:i:s' ), 'finished' => null );
				}
				$done = $this->{'step_' . $step}( $st );
				$st['done'] = $done ? 1 : 0;
				if ( $done ) {
					$st['finished'] = gmdate( 'Y-m-d H:i:s' );
				}
				$this->data->state_put( $step, $this->mode, $st );
				if ( ! $done ) {
					break; // Out of time: resume later from the saved cursor.
				}
			}
		} finally {
			$this->give( $lock );
		}
		return $this->report();
	}

	public function report() {
		$steps    = array();
		$complete = true;
		foreach ( self::STEPS as $i => $step ) {
			$st = $this->data->state_get( $step, $this->mode );
			if ( ! $st || ! $st['done'] ) {
				$complete = false;
			}
			$steps[ $step ] = $st ? $st : array( 'done' => 0, 'found' => 0, 'copied' => 0, 'skipped' => 0, 'errors' => 0, 'error_ids' => array(), 'notes' => array() );
		}
		$unused = $this->unused_settings();
		$rep    = array( 'mode' => $this->mode, 'complete' => $complete, 'steps' => $steps, 'unused_settings' => $unused, 'shared_login_orders' => $this->shared_login_orders(), 'generated' => gmdate( 'c' ) );
		update_option( 'mdrv_migration_report_' . $this->mode, $rep, false );
		return $rep;
	}

	/** Open orders held by a shared dispatch login, for information: dispatch does pickups on it, nothing here moves them. @return array uid => order ids */
	public function shared_login_orders() {
		$legacy = get_option( 'mbs_settings', array() );
		$ids    = array_merge( Mdrv_Caps::shared_logins(), ( is_array( $legacy ) && ! empty( $legacy['shared_logins'] ) ) ? array_map( 'intval', (array) $legacy['shared_logins'] ) : array() );
		$out    = array();
		foreach ( array_unique( $ids ) as $uid ) {
			$orders = $this->data->open_orders_of_driver( $uid );
			if ( $orders ) {
				$out[ $uid ] = $orders;
			}
		}
		return $out;
	}

	/** Legacy option NAMES that nothing maps (values are never listed). */
	public function unused_settings() {
		$known = array_merge( array_keys( self::$option_map ), array_keys( self::$option_copy ), self::$option_skip );
		$names = $this->data->option_names_like( array( 'lddfw_', 'afdd_', 'mbd_', 'mbs_' ) );
		return array_values( array_filter( $names, function ( $n ) use ( $known ) {
			return ! in_array( $n, $known, true ) && 0 !== strpos( $n, 'mbs_report' ) && ! preg_match( '/(_log|_last|_counter)$/', $n )
				&& ! preg_match( '/^lddfw_failed_delivery_reason_[1-5]$/', $n );
		} ) );
	}

	/* ----------------------------------------------------------- conversions */

	public static function convert( $type, $v ) {
		switch ( $type ) {
			case 'status':
				$v = preg_replace( '/^wc-/', '', trim( (string) $v ) );
				return '' === $v ? null : $v;
			case 'int':
				return '' === $v || null === $v ? null : (int) $v;
			case 'bool':
				return '' === $v || null === $v ? null : ( in_array( $v, array( '1', 1, true, 'yes', 'on', 'true' ), true ) ? 1 : 0 );
			case 'sec2min':
				return is_numeric( $v ) ? round( $v / 60, 2 ) : null;
			case 'ms2s':
				return is_numeric( $v ) ? (int) round( $v / 1000 ) : null;
			case 'ids':
				$a = is_array( $v ) ? $v : preg_split( '/[\s,]+/', (string) $v );
				return array_values( array_filter( array_map( 'intval', $a ) ) );
			default:
				return ( '' === $v || null === $v ) ? null : $v;
		}
	}

	/** Value written to the new option for a legacy one (staff settings get role slugs renamed). */
	public static function option_value( $old, $v ) {
		if ( 'mbs_settings' === $old && is_array( $v ) ) {
			$map = array( 'driver' => Mdrv_Caps::ROLE_DRIVER, 'dispatch' => Mdrv_Caps::ROLE_DISPATCH );
			if ( isset( $v['staff_roles'] ) && is_array( $v['staff_roles'] ) ) {
				$v['staff_roles'] = array_values( array_unique( array_map( function ( $r ) use ( $map ) {
					return isset( $map[ $r ] ) ? $map[ $r ] : $r;
				}, $v['staff_roles'] ) ) );
			}
		}
		return $v;
	}

	/** What the settings step would write: key => value, plus names of secret keys. */
	public function derive_settings() {
		$out = array();
		foreach ( self::$option_map as $legacy => $m ) {
			$raw = get_option( $legacy, null );
			if ( null === $raw ) {
				continue;
			}
			$v = self::convert( $m[1], $raw );
			if ( null !== $v ) {
				$out[ $m[0] ] = $v;
			}
		}
		if ( ! isset( $out['claim_map'] ) ) {
			$raw = get_option( 'lddfw_assign_show_map', null );
			$v   = null === $raw ? null : self::convert( 'bool', $raw );
			if ( null !== $v ) {
				$out['claim_map'] = $v;
			}
		}
		$reasons = array();
		for ( $i = 1; $i <= 5; $i++ ) {
			$r = trim( (string) get_option( 'lddfw_failed_delivery_reason_' . $i, '' ) );
			if ( '' !== $r ) {
				$reasons[] = $r;
			}
		}
		if ( $reasons ) {
			$out['failed_reasons'] = $reasons;
		}
		$routing = get_option( 'mbd_routing', null );
		if ( is_array( $routing ) ) {
			// Shape seen on a real store (staging 2026-10-29): enabled, driver_reorder, idle_min, offroute_m (metres), nav_app, slack_webhook.
			// The short names are kept for a store that stored the older shape.
			$map = array( 'enabled' => 'routing_on', 'on' => 'routing_on', 'driver_reorder' => 'reorder_allowed', 'reorder' => 'reorder_allowed', 'idle_min' => 'idle_min', 'idle' => 'idle_min', 'offroute_km' => 'offroute_km', 'off_route' => 'offroute_km', 'slack_webhook' => 'route_slack', 'slack' => 'route_slack', 'nav_app' => 'nav_app' );
			foreach ( $map as $k => $new ) {
				if ( isset( $routing[ $k ] ) && '' !== $routing[ $k ] && ! isset( $out[ $new ] ) ) {
					$out[ $new ] = $routing[ $k ];
				}
			}
			if ( ! isset( $out['offroute_km'] ) && isset( $routing['offroute_m'] ) && is_numeric( $routing['offroute_m'] ) ) {
				$out['offroute_km'] = round( (float) $routing['offroute_m'] / 1000, 2 );
			}
		}
		return $out;
	}

	public function secret_keys() {
		$s = array();
		foreach ( self::$option_map as $m ) {
			if ( 'secret' === $m[1] ) {
				$s[] = $m[0];
			}
		}
		return $s;
	}

	/** Order values the order step would write: new meta key => value. */
	public function derive_order( array $meta ) {
		$out = array();
		foreach ( self::$order_map as $legacy => $m ) {
			if ( ! isset( $meta[ $legacy ] ) || '' === $meta[ $legacy ] || array() === $meta[ $legacy ] ) {
				continue;
			}
			$v = $meta[ $legacy ];
			switch ( $m[1] ) {
				case 'int':
					$v = (int) $v;
					break;
				case 'utc':
					$v = is_numeric( $v ) ? gmdate( 'Y-m-d H:i:s', (int) $v ) : Mdrv_Util::local_to_utc( $v );
					break;
				case 'geo':
					$v = self::normalize_geo( $v );
					break;
				default:
					$v = (string) $v;
			}
			if ( '' === $v || null === $v ) {
				continue;
			}
			$out[ $m[0] ] = $v;
		}
		$notified = array();
		foreach ( $meta as $k => $v ) {
			if ( 0 === strpos( $k, '_mbd_ntf_' ) && $v ) {
				$notified[ substr( $k, 9 ) ] = is_numeric( $v ) ? (int) $v : (int) strtotime( (string) $v );
			}
		}
		if ( $notified ) {
			$out[ Mdrv_Keys::O_NOTIFIED ] = $notified;
		}
		return $out;
	}

	public static function normalize_geo( $v ) {
		if ( is_string( $v ) ) {
			$j = json_decode( $v, true );
			if ( is_array( $j ) ) {
				$v = $j;
			} elseif ( false !== strpos( $v, ',' ) ) {
				$v = array_map( 'trim', explode( ',', $v ) );
			} else {
				$u = @unserialize( $v, array( 'allowed_classes' => false ) ); // phpcs:ignore -- old plugins stored arrays; never build an object from meta
				$v = is_array( $u ) ? $u : array();
			}
		}
		if ( ! is_array( $v ) ) {
			return null;
		}
		$lat = isset( $v['lat'] ) ? $v['lat'] : ( isset( $v['latitude'] ) ? $v['latitude'] : null );
		$lng = isset( $v['lng'] ) ? $v['lng'] : ( isset( $v['longitude'] ) ? $v['longitude'] : null );
		if ( null === $lat && isset( $v[4], $v[5] ) && is_numeric( $v[4] ) && is_numeric( $v[5] ) ) { // Older plugins' shape: [0 'OK', 1 'lat,lng', 2 formatted, 3 ..., 4 lat, 5 lng]
			$lat = $v[4];
			$lng = $v[5];
		} elseif ( null === $lat && isset( $v[1] ) && is_string( $v[1] ) && 1 === substr_count( $v[1], ',' ) ) {
			list( $lat, $lng ) = array_map( 'trim', explode( ',', $v[1] ) );
		} elseif ( null === $lat && isset( $v[0], $v[1] ) && is_numeric( $v[0] ) && is_numeric( $v[1] ) ) { // plain [lat, lng]
			$lat = $v[0];
			$lng = $v[1];
		}
		if ( ! is_numeric( $lat ) || ! is_numeric( $lng ) || abs( $lat ) > 90 || abs( $lng ) > 180 || ( 0.0 === (float) $lat && 0.0 === (float) $lng ) ) {
			return null;
		}
		return array( 'lat' => (float) $lat, 'lng' => (float) $lng, 'formatted' => '', 'source' => 'migrated', 'at' => '' );
	}

	private function err( array &$st, $id ) {
		$st['errors']++;
		if ( count( $st['error_ids'] ) < 50 ) {
			$st['error_ids'][] = $id;
		}
	}

	private function limit( $default ) {
		return $this->batch ? min( $this->batch, $default ) : $default;
	}

	/* ------------------------------------------------------------------ steps */

	/** 1. Settings (+ whole-option copies for staff, + the link salt). */
	protected function step_settings( array &$st ) {
		$all = Mdrv_Settings::all();
		foreach ( $this->derive_settings() as $key => $v ) {
			$st['found']++;
			if ( array_key_exists( $key, $all ) && ! $this->overwrite ) {
				$st['skipped']++;
				continue;
			}
			$st['copied']++;
			if ( $this->commit ) {
				self::remember( 'settings', $key, array_key_exists( $key, $all ), array_key_exists( $key, $all ) ? $all[ $key ] : null );
				Mdrv_Settings::set( $key, $v );
			}
		}
		foreach ( self::$option_copy as $old => $new ) {
			$v = get_option( $old, null );
			if ( null === $v ) {
				continue;
			}
			$st['found']++;
			if ( null !== get_option( $new, null ) && ! $this->overwrite ) {
				$st['skipped']++;
				continue;
			}
			$st['copied']++;
			if ( $this->commit ) {
				$had = get_option( $new, null );
				self::remember( 'options', $new, null !== $had, $had );
				update_option( $new, self::option_value( $old, $v ), false );
				if ( 'mbs_settings' === $old && ! empty( $v['shared_logins'] ) && ! array_key_exists( 'shared_logins', $all ) ) {
					self::remember( 'settings', 'shared_logins', false, null );
					Mdrv_Settings::set( 'shared_logins', array_values( array_filter( array_map( 'intval', (array) $v['shared_logins'] ) ) ) );
				}
			}
		}
		$salt = get_option( 'mbd_track_salt', null );
		if ( is_string( $salt ) && '' !== $salt ) {
			$st['found']++;
			$auto = (bool) get_option( 'mdrv_link_salt_auto', false );
			if ( $auto || $this->overwrite ) {
				$st['copied']++;
				if ( $this->commit ) {
					update_option( Mdrv_Keys::OPT_LINK_SALT, $salt, false );
					delete_option( 'mdrv_link_salt_auto' );
				}
			} else {
				$st['skipped']++;
			}
		}
		if ( null !== get_option( 'lddfw_store_address_latitude', null ) ) {
			$st['notes'][] = 'Legacy store point found: not copied (office location is set by office editors only).';
		}
		$st['notes'][] = 'Secrets copied as-is (not shown): ' . count( array_intersect( array_keys( $this->derive_settings() ), $this->secret_keys() ) );
		return true;
	}

	/** 2. Pages: record the legacy page ids as takeover candidates. */
	protected function step_pages( array &$st ) {
		$cand = array();
		foreach ( array( 'portal' => 'lddfw_delivery_drivers_page', 'tracking' => 'lddfw_tracking_page' ) as $kind => $opt ) {
			$id = (int) get_option( $opt, 0 );
			if ( $id ) {
				$cand[ $kind . '_legacy' ] = $id;
				$st['found']++;
			}
		}
		if ( $cand ) {
			$cur = (array) get_option( Mdrv_Keys::OPT_TAKEOVER, array() );
			$new = array_merge( $cur, $cand );
			if ( $new !== $cur ) {
				$st['copied'] += count( array_diff_assoc( $cand, $cur ) );
				$st['skipped'] += count( $cand ) - count( array_diff_assoc( $cand, $cur ) );
				if ( $this->commit ) {
					update_option( Mdrv_Keys::OPT_TAKEOVER, $new, false );
				}
			} else {
				$st['skipped'] += count( $cand );
			}
		}
		return true;
	}

	/** 3. Roles and driver meta. Cursor "role:userid". */
	protected function step_roles( array &$st ) {
		list( $role, $after ) = $this->cursor2( $st['cursor'], 'driver' );
		$started = false;
		foreach ( array( 'driver' => Mdrv_Caps::ROLE_DRIVER, 'dispatch' => Mdrv_Caps::ROLE_DISPATCH ) as $legacy => $new ) {
			if ( ! $started ) {
				if ( $legacy !== $role ) {
					continue;
				}
				$started = true;
			} else {
				$after = 0;
			}
			while ( true ) {
				if ( $this->over_budget() ) {
					$st['cursor'] = $legacy . ':' . $after;
					return false;
				}
				$ids = $this->data->users_by_role( $legacy, $after, $this->limit( self::BATCH_USERS ) );
				if ( ! $ids ) {
					break;
				}
				foreach ( $ids as $uid ) {
					$after = $uid;
					$st['found']++;
					$u = get_userdata( $uid );
					if ( ! $u ) {
						continue;
					}
					$changed = false;
					if ( ! in_array( $new, (array) $u->roles, true ) ) {
						$changed = true;
						if ( $this->commit ) {
							$u->add_role( $new );
						}
					}
					if ( 'driver' === $legacy ) {
						$derived = $this->derive_user( $uid );
						foreach ( $derived as $k => $v ) {
							if ( ! metadata_exists( 'user', $uid, $k ) || ( $this->overwrite && get_user_meta( $uid, $k, true ) != $v ) ) { // phpcs:ignore
								$changed = true;
								if ( $this->commit ) {
									update_user_meta( $uid, $k, $v );
								}
							}
						}
						if ( $this->mirror && $this->commit ) { // a field legacy cleared since the commit copy
							foreach ( self::$user_map as $m ) {
								if ( ! isset( $derived[ $m[0] ] ) && metadata_exists( 'user', $uid, $m[0] ) ) {
									delete_user_meta( $uid, $m[0] );
									$changed = true;
								}
							}
							if ( ! isset( $derived[ Mdrv_Keys::U_ROUTE_PREFS ] ) && metadata_exists( 'user', $uid, Mdrv_Keys::U_ROUTE_PREFS ) ) {
								delete_user_meta( $uid, Mdrv_Keys::U_ROUTE_PREFS );
								$changed = true;
							}
						}
					}
					$changed ? $st['copied']++ : $st['skipped']++;
				}
			}
		}
		return true;
	}

	/** Driver meta values the roles step would write. */
	public function derive_user( $uid ) {
		$out = array();
		foreach ( self::$user_map as $legacy => $m ) {
			if ( metadata_exists( 'user', $uid, $legacy ) ) {
				$v = get_user_meta( $uid, $legacy, true );
				if ( '' !== $v && null !== $v ) {
					$out[ $m[0] ] = is_array( $v ) ? $v : (string) $v;
				}
			}
		}
		$prefs = get_user_meta( $uid, '_mbd_route_mode', true );
		if ( $prefs ) {
			$out[ Mdrv_Keys::U_ROUTE_PREFS ] = is_array( $prefs ) ? $prefs : array( 'vehicle' => (string) $prefs );
		}
		return $out;
	}

	/** 4. Tokens, devices, staff token hashes. Cursor user id. */
	protected function step_tokens( array &$st ) {
		$after = (int) $st['cursor'];
		while ( true ) {
			if ( $this->over_budget() ) {
				$st['cursor'] = (string) $after;
				return false;
			}
			// Cutover (mirror): also the users who only hold a copy now (legacy deleted its side).
			$ids = $this->data->user_ids_with_meta( $this->mirror ? array( '_mbd_api_tokens', '_mbd_push_devices', 'mbs_token_hash', Mdrv_Keys::U_TOKENS, Mdrv_Keys::U_STAFF_TOKEN ) : array( '_mbd_api_tokens', '_mbd_push_devices', 'mbs_token_hash' ), $after, $this->limit( self::BATCH_USERS ) );
			if ( ! $ids ) {
				return true;
			}
			foreach ( $ids as $uid ) {
				$after = $uid;
				$st['found']++;
				$wrote = false;
				$old   = get_user_meta( $uid, '_mbd_api_tokens', true );
				if ( $this->mirror ) { // a token revoked in legacy since the commit copy stops working here
					$list = Mdrv_Auth::tokens( $uid );
					$ids_now = is_array( $old ) ? array_map( 'strval', array_column( $old, 'id' ) ) : array();
					$keep = array_values( array_filter( $list, function ( $t ) use ( $ids_now ) {
						return empty( $t['migrated'] ) || in_array( (string) $t['id'], $ids_now, true );
					} ) );
					if ( count( $keep ) !== count( $list ) ) {
						$wrote = true;
						if ( $this->commit ) {
							$keep ? update_user_meta( $uid, Mdrv_Keys::U_TOKENS, $keep ) : delete_user_meta( $uid, Mdrv_Keys::U_TOKENS );
						}
					}
				}
				if ( is_array( $old ) && $old ) {
					$list = Mdrv_Auth::tokens( $uid );
					$have = array_column( $list, 'id' );
					foreach ( $old as $t ) {
						if ( empty( $t['id'] ) || empty( $t['hash'] ) || in_array( (string) $t['id'], $have, true ) ) {
							continue;
						}
						$list[] = array(
							'id'        => (string) $t['id'],
							'hash'      => (string) $t['hash'],
							'label'     => isset( $t['label'] ) ? (string) $t['label'] : '',
							'created'   => self::to_unix( isset( $t['created'] ) ? $t['created'] : 0 ),
							'last_used' => self::to_unix( isset( $t['last_used'] ) ? $t['last_used'] : 0 ),
							'scope'     => 'driver',
							'prefix'    => 'mbd1',
							'migrated'  => true,
						);
						$wrote = true;
					}
					if ( $wrote && $this->commit ) {
						update_user_meta( $uid, Mdrv_Keys::U_TOKENS, $list );
					}
				}
				$dev = get_user_meta( $uid, '_mbd_push_devices', true );
				if ( is_array( $dev ) && $dev ) {
					$cur = Mdrv_Util::arr( get_user_meta( $uid, Mdrv_Keys::U_DEVICES, true ) );
					$add = array_diff_key( $dev, $cur );
					if ( $add ) {
						$wrote = true;
						if ( $this->commit ) {
							update_user_meta( $uid, Mdrv_Keys::U_DEVICES, $cur + $add );
						}
					}
				}
				$staff = array( 'mbs_token_hash' => Mdrv_Keys::U_STAFF_TOKEN, 'mbs_token_created' => 'mdrv_staff_token_created', 'mbs_token_last_used' => 'mdrv_staff_token_last_used' );
				// Cutover: the legacy staff token is the master. Rotated (hash differs) = copy it over and restart its first-use clock; gone = gone.
				$rotated = $this->mirror && metadata_exists( 'user', $uid, 'mbs_token_hash' ) && get_user_meta( $uid, 'mbs_token_hash', true ) !== get_user_meta( $uid, Mdrv_Keys::U_STAFF_TOKEN, true );
				if ( $this->mirror && ! metadata_exists( 'user', $uid, 'mbs_token_hash' ) && metadata_exists( 'user', $uid, Mdrv_Keys::U_STAFF_TOKEN ) ) {
					$wrote = true;
					if ( $this->commit ) {
						foreach ( array_merge( array_values( $staff ), array( 'mdrv_staff_token_seen' ) ) as $n ) {
							delete_user_meta( $uid, $n );
						}
					}
				}
				foreach ( $staff as $o => $n ) {
					if ( metadata_exists( 'user', $uid, $o ) && ( ! metadata_exists( 'user', $uid, $n ) || $rotated ) ) {
						$wrote = true;
						if ( $this->commit ) {
							$v = get_user_meta( $uid, $o, true );
							update_user_meta( $uid, $n, 'mbs_token_hash' === $o ? $v : self::to_unix( $v ) ); // legacy dates are 'Y-m-d H:i:s' text; the check reads unix seconds
						}
					} elseif ( $rotated && $this->commit ) {
						delete_user_meta( $uid, $n ); // the new legacy token has no such date
					}
				}
				if ( $rotated && $this->commit ) {
					delete_user_meta( $uid, 'mdrv_staff_token_seen' );
				}
				$wrote ? $st['copied']++ : $st['skipped']++;
			}
		}
	}

	public static function to_unix( $v ) {
		if ( is_numeric( $v ) ) {
			return (int) $v;
		}
		$t = strtotime( (string) $v );
		return $t ? $t : 0;
	}

	/** Hash of what the legacy fields of an order say right now. */
	public function fingerprint( array $meta ) {
		$d = $this->derive_order( $meta );
		ksort( $d );
		return md5( wp_json_encode( $d ) );
	}

	/** New-side keys the migrator owns (copied from legacy fields). */
	private function owned_keys() {
		$k = array( Mdrv_Keys::O_NOTIFIED );
		foreach ( self::$order_map as $m ) {
			$k[] = $m[0];
		}
		return $k;
	}

	/**
	 * Cutover catch-up (run after the legacy plugin is deactivated): orders whose legacy fields changed since the commit
	 * copy get those keys re-copied (overwrite; a key legacy no longer has is removed) and every order's index row is rebuilt.
	 * Idempotent and resumable: call until complete is true.
	 *
	 * @param array $opts budget (seconds, default 20), restart.
	 * @return array complete, orders (re-copied), index (rows rebuilt), errors, locked
	 */
	public function catch_up( array $opts = array() ) {
		$this->mode      = 'commit';
		$this->commit    = true;
		$this->overwrite = true;
		$this->deadline  = $this->now() + ( isset( $opts['budget'] ) ? (float) $opts['budget'] : 20 );
		$lock = $this->take();
		if ( ! $lock ) {
			return array( 'locked' => true, 'complete' => false, 'orders' => 0, 'index' => 0, 'errors' => 0 );
		}
		$fresh = array( 'cursor' => '', 'done' => 0, 'found' => 0, 'copied' => 0, 'skipped' => 0, 'errors' => 0, 'error_ids' => array(), 'notes' => array(), 'started' => gmdate( 'Y-m-d H:i:s' ), 'finished' => null );
		try {
			$st = $this->data->state_get( 'catchup', 'commit' );
			if ( ! $st || $st['done'] || ! empty( $opts['restart'] ) ) {
				$st = $fresh;
			}
			$after = (int) $st['cursor'];
			$keys  = $this->catch_up_keys();
			$done  = false;
			while ( true ) {
				if ( $this->over_budget() ) {
					break;
				}
				$ids = $this->data->order_ids_after( $after, $this->limit( self::BATCH_ORDERS ), $keys );
				if ( ! $ids ) {
					$done = true;
					break;
				}
				foreach ( $ids as $id ) {
					$after = $id;
					$st['found']++;
					try {
						$r = $this->catch_up_order( $id );
						( $r && $r['copied'] ) ? $st['copied']++ : $st['skipped']++;
					} catch ( \Throwable $e ) {
						$this->err( $st, $id );
					}
				}
				$st['cursor'] = (string) $after;
			}
			$st['cursor'] = (string) $after;
			$st['done']   = $done ? 1 : 0;
			if ( $done ) {
				$st['finished'] = gmdate( 'Y-m-d H:i:s' );
			}
			$this->data->state_put( 'catchup', 'commit', $st );
		} finally {
			$this->give( $lock );
		}
		return array( 'complete' => (bool) $st['done'], 'orders' => $st['copied'], 'index' => $st['found'], 'errors' => $st['errors'], 'locked' => false );
	}

	private function catch_up_keys() {
		return array_merge( array_keys( self::$order_map ), array( Mdrv_Keys::O_MIGRATED ) );
	}

	/**
	 * Catch-up of one order (cutover catch-up, and the parallel-run follow): re-copies the legacy fields when they changed
	 * since the last copy (a key legacy no longer has is removed) and rebuilds the index row. Meta is written by SQL, so no
	 * WooCommerce or mirror hook fires. Orders without any legacy or copied delivery field are left alone (null).
	 *
	 * @return array|null copied (bool), before / after (driver id), row (index row written)
	 */
	public function catch_up_order( $id ) {
		$meta = $this->data->order_meta_all( $id );
		if ( ! array_intersect_key( $meta, array_flip( $this->catch_up_keys() ) ) ) {
			return null;
		}
		$fp       = $this->fingerprint( $meta );
		$now_meta = $meta;
		$copied   = false;
		if ( ! isset( $meta[ self::SRC_KEY ] ) || $meta[ self::SRC_KEY ] !== $fp ) {
			$derived = $this->derive_order( $meta );
			$stale   = array();
			foreach ( $this->owned_keys() as $k ) {
				if ( ! isset( $derived[ $k ] ) && isset( $meta[ $k ] ) && '' !== $meta[ $k ] ) {
					$stale[] = $k;
				}
			}
			if ( $stale ) {
				$this->data->order_delete_meta( $id, $stale );
			}
			$derived[ self::SRC_KEY ] = $fp;
			if ( empty( $meta[ Mdrv_Keys::O_MIGRATED ] ) ) {
				$derived[ Mdrv_Keys::O_MIGRATED ] = gmdate( 'Y-m-d H:i:s' );
			}
			$this->data->order_update_meta( $id, $derived );
			$now_meta = array_merge( array_diff_key( $meta, array_flip( $stale ) ), $derived );
			$copied   = true;
		}
		$row = $this->index_row( $id, $now_meta );
		if ( $row ) {
			$this->data->index_upsert( $row );
		}
		return array(
			'copied' => $copied,
			'before' => isset( $meta[ Mdrv_Keys::O_DRIVER ] ) ? (int) $meta[ Mdrv_Keys::O_DRIVER ] : 0,
			'after'  => isset( $now_meta[ Mdrv_Keys::O_DRIVER ] ) ? (int) $now_meta[ Mdrv_Keys::O_DRIVER ] : 0,
			'row'    => $row,
		);
	}

	/**
	 * After cutover: copy an outside change of the legacy driver field, and only that (never catch_up_order: it would drop
	 * what Metro Driver alone wrote). SQL writes: no status change, no hook, no mirror. @return array|null null = no change.
	 */
	public function follow_driver( $id ) {
		$meta   = $this->data->order_meta_all( $id );
		$after  = isset( $meta['lddfw_driverid'] ) ? (int) $meta['lddfw_driverid'] : 0;
		$before = isset( $meta[ Mdrv_Keys::O_DRIVER ] ) ? (int) $meta[ Mdrv_Keys::O_DRIVER ] : 0;
		if ( $after === $before ) {
			return null;
		}
		$drop = array( Mdrv_Keys::O_STARTED_AT, Mdrv_Keys::O_SORT, 'mdrv_eta_ts' );
		$now  = array_diff_key( $meta, array_flip( $drop ) );
		$this->data->order_delete_meta( $id, $drop );
		if ( $after ) {
			$this->data->order_update_meta( $id, array( Mdrv_Keys::O_DRIVER => $after, 'mdrv_assigned_at' => time() ) );
			$now[ Mdrv_Keys::O_DRIVER ] = $after;
		} else {
			$this->data->order_delete_meta( $id, array( Mdrv_Keys::O_DRIVER, 'mdrv_assigned_at' ) );
			unset( $now[ Mdrv_Keys::O_DRIVER ] );
		}
		$row = $this->index_row( $id, $now );
		if ( $row ) {
			$this->data->index_upsert( $row );
		}
		return array( 'before' => $before, 'after' => $after );
	}

	/**
	 * The whole cutover catch-up: order fields and the index (catch_up), then roles(3), tokens(4), gps(7) and staff(8) are
	 * re-run with overwrite, so what legacy changed after the commit copy is reflected: closed punches, edited shifts, revoked
	 * or rotated tokens, new GPS rows, driver flags. Legacy is the master here (mirror): a token or field legacy removed is
	 * removed. Idempotent and resumable: call until complete is true.
	 *
	 * @param array $opts budget (seconds, default 20), restart.
	 * @return array complete, orders, index, errors, locked, steps
	 */
	public function catch_up_all( array $opts = array() ) {
		$lock = $this->take();
		if ( ! $lock ) {
			return array( 'locked' => true, 'complete' => false, 'orders' => 0, 'index' => 0, 'errors' => 0 );
		}
		$was_held   = $this->held;
		$this->held = true; // catch_up() and the steps below run under this lock
		$rest       = array( 'roles', 'tokens', 'gps', 'staff' );
		$fresh      = array( 'cursor' => '', 'done' => 0, 'found' => 0, 'copied' => 0, 'skipped' => 0, 'errors' => 0, 'error_ids' => array(), 'notes' => array(), 'started' => gmdate( 'Y-m-d H:i:s' ), 'finished' => null );
		try {
			$budget = isset( $opts['budget'] ) ? (float) $opts['budget'] : 20;
			$st     = $this->data->state_get( 'catchup_all', 'commit' );
			if ( ! $st || $st['done'] || ! empty( $opts['restart'] ) ) {
				$st = $fresh;
				$st['cursor'] = 'orders';
				foreach ( $rest as $name ) {
					$this->data->state_put( $name, 'commit', $fresh );
				}
				$this->data->state_put( 'catchup', 'commit', $fresh );
			}
			$r = array( 'orders' => 0, 'index' => 0, 'errors' => 0 );
			if ( 'orders' === $st['cursor'] ) {
				$r = $this->catch_up( array( 'budget' => $budget ) );
				if ( empty( $r['complete'] ) ) {
					return array( 'complete' => false, 'locked' => !empty( $r['locked'] ), 'orders' => $r['orders'], 'index' => $r['index'], 'errors' => $r['errors'] );
				}
				$st['cursor'] = 'rest';
				$this->data->state_put( 'catchup_all', 'commit', $st );
			} else {
				$prev = $this->data->state_get( 'catchup', 'commit' );
				$r    = array( 'orders' => $prev['copied'], 'index' => $prev['found'], 'errors' => $prev['errors'] );
			}
			$this->mode      = 'commit';
			$this->commit    = true;
			$this->overwrite = true;
			$this->mirror    = true;
			$this->deadline  = $this->now() + $budget;
			$all             = true;
			foreach ( $rest as $name ) {
				$s = $this->data->state_get( $name, 'commit' );
				if ( ! $s ) {
					$s = $fresh;
				}
				if ( $s['done'] ) {
					continue;
				}
				$done      = $this->{'step_' . $name}( $s );
				$s['done'] = $done ? 1 : 0;
				if ( $done ) {
					$s['finished'] = gmdate( 'Y-m-d H:i:s' );
				}
				$this->data->state_put( $name, 'commit', $s );
				$r['errors'] += $s['errors'];
				if ( ! $done ) {
					$all = false;
					break;
				}
			}
			if ( $all ) {
				$st['done']     = 1;
				$st['finished'] = gmdate( 'Y-m-d H:i:s' );
				$this->data->state_put( 'catchup_all', 'commit', $st );
			}
			return array( 'complete' => $all, 'locked' => false, 'orders' => $r['orders'], 'index' => $r['index'], 'errors' => $r['errors'] );
		} finally {
			$this->mirror = false;
			$this->held   = $was_held;
			$this->give( $lock );
		}
	}

	private function order_keys() {
		return array_merge( array_keys( self::$order_map ), array( '_mbd_ntf_' ) );
	}

	/** 5. Order meta. Cursor order id. */
	protected function step_orders( array &$st ) {
		$after = (int) $st['cursor'];
		$keys  = array_keys( self::$order_map );
		while ( true ) {
			if ( $this->over_budget() ) {
				$st['cursor'] = (string) $after;
				return false;
			}
			$ids = $this->data->order_ids_after( $after, $this->limit( self::BATCH_ORDERS ), $keys );
			if ( ! $ids ) {
				return true;
			}
			foreach ( $ids as $id ) {
				$after = $id;
				$st['found']++;
				try {
					$meta  = $this->data->order_meta_all( $id );
					$write = array();
					foreach ( $this->derive_order( $meta ) as $k => $v ) {
						if ( ! isset( $meta[ $k ] ) || '' === $meta[ $k ] || $this->overwrite ) {
							$write[ $k ] = $v;
						}
					}
					if ( $write ) {
						$st['copied']++;
						if ( $this->commit ) {
							$write[ Mdrv_Keys::O_MIGRATED ] = gmdate( 'Y-m-d H:i:s' );
							$write[ self::SRC_KEY ]         = $this->fingerprint( $meta );
							$this->data->order_update_meta( $id, $write );
						}
					} else {
						$st['skipped']++;
					}
				} catch ( \Throwable $e ) {
					$this->err( $st, $id );
				}
			}
		}
	}

	/** 6. Order index. Cursor order id. In dry mode the row is derived from the legacy fields. */
	protected function step_index( array &$st ) {
		$after = (int) $st['cursor'];
		$keys  = array_keys( self::$order_map );
		while ( true ) {
			if ( $this->over_budget() ) {
				$st['cursor'] = (string) $after;
				return false;
			}
			$ids = $this->data->order_ids_after( $after, $this->limit( self::BATCH_ORDERS ), $keys );
			if ( ! $ids ) {
				break;
			}
			foreach ( $ids as $id ) {
				$after = $id;
				$st['found']++;
				try {
					$row = $this->index_row( $id );
					if ( ! $row ) {
						$st['skipped']++;
						continue;
					}
					if ( ! $this->commit || $this->data->index_insert_ignore( $row ) ) {
						$st['copied']++;
					} else {
						$st['skipped']++;
					}
				} catch ( \Throwable $e ) {
					$this->err( $st, $id );
				}
			}
		}
		if ( $this->data->table_exists( 'lddfw_orders' ) ) {
			$st['notes'][] = 'Cross-check: legacy order sync table has ' . $this->data->count_rows( 'lddfw_orders' ) . ' rows, ' . $st['found'] . ' orders have driver data.';
		}
		return true;
	}

	/** @param array|null $meta Order meta as just written (the object cache may still hold the old values); null = read it. */
	public function index_row( $id, ?array $meta = null ) {
		$o = $this->data->order_row( $id );
		if ( ! $o ) {
			return null;
		}
		$meta = null === $meta ? $this->data->order_meta_all( $id ) : $meta;
		$v    = array_merge( $this->derive_order( $meta ), array_intersect_key( $meta, array_flip( array( Mdrv_Keys::O_DRIVER, Mdrv_Keys::O_SORT, Mdrv_Keys::O_DELIVERED, Mdrv_Keys::O_FAILED ) ) ) );
		return apply_filters( 'mdrv_index_row', array(
			'order_id'       => (int) $id,
			'driver_id'      => isset( $v[ Mdrv_Keys::O_DRIVER ] ) ? (int) $v[ Mdrv_Keys::O_DRIVER ] : 0,
			'status'         => preg_replace( '/^wc-/', '', (string) $o['status'] ),
			'sort'           => isset( $v[ Mdrv_Keys::O_SORT ] ) ? (int) $v[ Mdrv_Keys::O_SORT ] : 0,
			'total'          => round( (float) $o['total'], 2 ),
			'refund'         => round( (float) $o['refund'], 2 ),
			'payment_method' => (string) $o['payment_method'],
			'city'           => (string) $o['city'],
			'delivered_at'   => ! empty( $v[ Mdrv_Keys::O_DELIVERED ] ) ? $v[ Mdrv_Keys::O_DELIVERED ] : null,
			'failed_at'      => ! empty( $v[ Mdrv_Keys::O_FAILED ] ) ? $v[ Mdrv_Keys::O_FAILED ] : null,
		) );
	}

	private function retention_since_local() {
		$days = (int) ( Mdrv_Settings::get( 'gps_retention_days', 0 ) ? Mdrv_Settings::get( 'gps_retention_days', 30 ) : get_option( 'mbd_gps_retention_days', 30 ) );
		$days = $days > 0 ? $days : 30;
		$utc  = gmdate( 'Y-m-d H:i:s', time() - $days * 86400 );
		return function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( $utc ) : $utc;
	}

	private static function utc_or_null( $v ) {
		if ( null === $v || '' === $v ) {
			return null;
		}
		return is_numeric( $v ) ? gmdate( 'Y-m-d H:i:s', (int) ( $v > 4e10 ? $v / 1000 : $v ) ) : gmdate( 'Y-m-d H:i:s', (int) strtotime( (string) $v . ' UTC' ) );
	}

	/** 7. GPS. Cursor "t:<id>" then "f:<id>". Keyed by legacy row id so re-runs skip. */
	protected function step_gps( array &$st ) {
		list( $phase, $after ) = $this->cursor2( $st['cursor'], 't' );
		$since = $this->retention_since_local();
		if ( ! $this->data->table_exists( 'lddfw_tracking' ) && 't' === $phase ) {
			$phase = 'f';
			$after = 0;
		}
		while ( 't' === $phase ) {
			if ( $this->over_budget() ) {
				$st['cursor'] = "t:$after";
				return false;
			}
			$rows = $this->data->tracking_batch( $after, $this->limit( self::BATCH_GPS ), $since );
			if ( ! $rows ) {
				$phase = 'f';
				$after = 0;
				break;
			}
			$ids  = array_map( function ( $r ) {
				return (int) $r['id'];
			}, $rows );
			$have = array_flip( $this->data->tracking_existing( $ids ) );
			foreach ( $rows as $r ) {
				$after = (int) $r['id'];
				$st['found']++;
				if ( isset( $have[ $after ] ) ) {
					$st['skipped']++;
					continue;
				}
				$recv = self::utc_or_null( isset( $r['received_at'] ) ? $r['received_at'] : null );
				$new  = array(
					'driver_id'   => (int) $r['driver_id'],
					'lat'         => (float) $r['latitude'],
					'lng'         => (float) $r['longitude'],
					'device_time' => self::utc_or_null( isset( $r['device_time'] ) ? $r['device_time'] : null ),
					'received_at' => $recv,
					'accuracy_m'  => isset( $r['accuracy'] ) && is_numeric( $r['accuracy'] ) ? (float) $r['accuracy'] : null,
					'speed_ms'    => isset( $r['m_speed'] ) && is_numeric( $r['m_speed'] ) ? (float) $r['m_speed'] : ( is_numeric( $r['speed'] ) ? (float) $r['speed'] : null ),
					'heading_deg' => isset( $r['heading'] ) && is_numeric( $r['heading'] ) ? (float) $r['heading'] : null,
					'battery_pct' => isset( $r['battery'] ) && is_numeric( $r['battery'] ) ? (int) round( $r['battery'] <= 1 ? $r['battery'] * 100 : $r['battery'] ) : null,
					'charging'    => isset( $r['charging'] ) && '' !== $r['charging'] && null !== $r['charging'] ? (int) (bool) $r['charging'] : null,
					'source'      => isset( $r['source'] ) && in_array( $r['source'], array( 'app', 'web', 'import' ), true ) ? $r['source'] : 'import',
					'flag'        => isset( $r['flag'] ) && 'low_accuracy' === $r['flag'] ? 'low_accuracy' : '',
					'legacy_id'   => $after,
				);
				$utc = Mdrv_Util::local_to_utc( $r['date'] );
				if ( ! $new['received_at'] ) {
					$new['received_at'] = $utc ? $utc : gmdate( 'Y-m-d H:i:s' );
				}
				if ( ! $new['device_time'] ) {
					$new['device_time'] = $new['received_at'];
				}
				if ( ! $this->commit || $this->data->tracking_insert( $new ) ) {
					$st['copied']++;
				} else {
					$this->err( $st, $after );
				}
			}
		}
		while ( 'f' === $phase ) {
			if ( $this->over_budget() ) {
				$st['cursor'] = "f:$after";
				return false;
			}
			$rows = $this->data->flagged_batch( $after, $this->limit( self::BATCH_GPS ), $since );
			if ( ! $rows ) {
				break;
			}
			$have = array_flip( $this->data->flagged_existing( array_map( function ( $r ) {
				return (int) $r['id'];
			}, $rows ) ) );
			foreach ( $rows as $r ) {
				$after = (int) $r['id'];
				$st['found']++;
				if ( isset( $have[ $after ] ) ) {
					$st['skipped']++;
					continue;
				}
				$when = self::utc_or_null( isset( $r['received_at'] ) ? $r['received_at'] : ( isset( $r['device_time'] ) ? $r['device_time'] : null ) );
				$new  = array(
					'driver_id'   => (int) ( isset( $r['driver_id'] ) ? $r['driver_id'] : 0 ),
					'lat'         => isset( $r['latitude'] ) ? (float) $r['latitude'] : ( isset( $r['lat'] ) ? (float) $r['lat'] : null ),
					'lng'         => isset( $r['longitude'] ) ? (float) $r['longitude'] : ( isset( $r['lng'] ) ? (float) $r['lng'] : null ),
					'device_time' => self::utc_or_null( isset( $r['device_time'] ) ? $r['device_time'] : null ),
					'received_at' => $when ? $when : gmdate( 'Y-m-d H:i:s' ),
					'accuracy_m'  => isset( $r['accuracy'] ) && is_numeric( $r['accuracy'] ) ? (float) $r['accuracy'] : null,
					'reason'      => substr( (string) ( isset( $r['flag'] ) ? $r['flag'] : ( isset( $r['reason'] ) ? $r['reason'] : '' ) ), 0, 40 ), // legacy column is flag (jump, low_accuracy, out_of_order)
					'legacy_id'   => $after,
				);
				if ( $when && $when < gmdate( 'Y-m-d H:i:s', time() - 86400 * 30 * 12 ) ) {
					$st['skipped']++;
					continue;
				}
				if ( ! $this->commit || $this->data->flagged_insert( $new ) ) {
					$st['copied']++;
				} else {
					$this->err( $st, 'f' . $after );
				}
			}
		}
		return true;
	}

	/** 8. Staff: user meta, then tables. Cursor "u:<id>" or "t:<table>:<pk>". */
	protected function step_staff( array &$st ) {
		$cur = (string) $st['cursor'];
		if ( '' === $cur || 0 === strpos( $cur, 'u:' ) ) {
			$after = '' === $cur ? 0 : (int) substr( $cur, 2 );
			while ( true ) {
				if ( $this->over_budget() ) {
					$st['cursor'] = "u:$after";
					return false;
				}
				$ids = $this->data->user_ids_meta_like( 'mbs_', $after, $this->limit( self::BATCH_USERS ) );
				if ( ! $ids ) {
					break;
				}
				foreach ( $ids as $uid ) {
					$after = $uid;
					$did   = false;
					foreach ( array_keys( (array) get_user_meta( $uid ) ) as $k ) {
						if ( 0 !== strpos( $k, 'mbs_' ) || preg_match( '/^mbs_token_/', $k ) ) {
							continue;
						}
						$n = 'mdrv_' . substr( $k, 4 );
						if ( ! metadata_exists( 'user', $uid, $n ) || $this->overwrite ) {
							$did = true;
							if ( $this->commit ) {
								update_user_meta( $uid, $n, get_user_meta( $uid, $k, true ) );
							}
						}
					}
					$st['found']++;
					$did ? $st['copied']++ : $st['skipped']++;
				}
			}
			$cur = 't::0';
		}
		$parts = explode( ':', $cur );
		$tbl   = $parts[1];
		$after = (int) $parts[2];
		$todo  = self::$staff_tables;
		if ( '' !== $tbl ) {
			$todo = array_slice( $todo, (int) array_search( $tbl, $todo, true ) );
		}
		foreach ( $todo as $suffix ) {
			$src = 'mbs_' . $suffix;
			$dst = 'mdrv_' . $suffix;
			if ( ! $this->data->table_exists( $src ) ) {
				$after = 0;
				continue;
			}
			if ( ! $this->data->table_exists( $dst ) ) {
				$st['notes'][] = "Target table $dst missing (staff module not installed): skipped.";
				$after = 0;
				continue;
			}
			$pk     = $this->data->table_pk( $src );
			$single = ( 1 === count( $pk ) );
			while ( true ) {
				if ( $this->over_budget() ) {
					$st['cursor'] = "t:$suffix:$after";
					return false;
				}
				list( $last, $found, $copied ) = $this->data->copy_batch( $src, $dst, $single ? $after : null, $this->limit( self::BATCH_ORDERS ), $this->commit, $this->mirror );
				$st['found']  += $found;
				$st['copied'] += $copied;
				$st['skipped'] += $found - $copied;
				if ( $this->commit && 'punches' === $suffix ) { // Office distances are never kept.
					$this->data->null_columns( $dst, array( 'in_office_m', 'out_office_m' ) );
				}
				if ( $this->commit && $copied ) {
					do_action( 'mdrv_migration_table_copied', $suffix, $copied );
				}
				if ( ! $single || null === $last || 0 === $found ) {
					break;
				}
				$after = (int) $last;
			}
			$after = 0;
		}
		return true;
	}

	/** 9. Leftover vendor cron events, only once the legacy plugin is deactivated. */
	protected function step_crons( array &$st ) {
		$hooks = $this->data->cron_hooks();
		$match = array_values( array_filter( $hooks, function ( $h ) {
			return in_array( $h, Mdrv_Migrator::$legacy_crons, true ) || 0 === strpos( $h, 'fs_data_sync_' );
		} ) );
		$st['found'] = count( $match );
		if ( self::legacy_plugin_installed_active() ) {
			if ( $match ) {
				$st['notes'][] = 'Legacy plugin still active: ' . count( $match ) . ' vendor events left alone. Run again after deactivation.';
			}
			return true;
		}
		foreach ( $match as $h ) {
			if ( $this->commit ) {
				$this->data->unschedule_hook( $h );
			}
			$st['copied']++;
		}
		if ( $this->commit ) {
			do_action( 'mdrv_migration_vendor_cron_cleared' ); // An add-on clears the scheduled jobs of the plugins it migrates from.
		}
		return true;
	}

	private function cursor2( $cursor, $default_phase ) {
		if ( preg_match( '/^([a-z]+):(\d+)$/', (string) $cursor, $m ) ) {
			return array( $m[1], (int) $m[2] );
		}
		return array( $default_phase, 0 );
	}

	/* --------------------------------------------------------------- rollback */

	/**
	 * Remove only the mdrv_ copies of migrated data. Never touches legacy data. Post-cutover changes are kept
	 * unless $force. Single pass (rollback is rare); returns counts.
	 */
	const OPT_CREATED = 'mdrv_migration_created';

	/** What the migration wrote: settings and options it created or overwrote, with the value they had before. The first write wins. */
	private static function remember( $type, $name, $had, $prev ) {
		$log = get_option( self::OPT_CREATED, array() );
		$log = is_array( $log ) ? $log : array();
		if ( ! isset( $log[ $type ] ) || ! is_array( $log[ $type ] ) ) { $log[ $type ] = array(); }
		if ( ! array_key_exists( $name, $log[ $type ] ) ) {
			$log[ $type ][ $name ] = array( 'had' => (bool) $had, 'prev' => $had ? $prev : null );
			update_option( self::OPT_CREATED, $log, false );
		}
	}

	public function rollback( $force = false ) {
		$n = array( 'settings' => 0, 'users' => 0, 'tokens' => 0, 'orders' => 0, 'index' => 0, 'tracking' => 0, 'staff_tables' => 0, 'kept' => 0 );
		$lock = $this->take();
		if ( ! $lock ) {
			return array( 'locked' => true );
		}
		try {
			// Only what the migration wrote (OPT_CREATED) is undone: a setting it created is deleted, one it overwrote gets its old
			// value back. Settings and options the site already had and the migration skipped are never touched.
			$log  = get_option( self::OPT_CREATED, array() );
			$log  = is_array( $log ) ? $log : array();
			$der  = $this->derive_settings();
			foreach ( isset( $log['settings'] ) ? (array) $log['settings'] : array() as $k => $w ) {
				$all = Mdrv_Settings::all();
				if ( ! array_key_exists( $k, $all ) ) { unset( $log['settings'][ $k ] ); continue; }
				if ( ! $force && isset( $der[ $k ] ) && $all[ $k ] != $der[ $k ] ) { $n['kept']++; continue; } // phpcs:ignore -- changed since: kept
				if ( ! empty( $w['had'] ) ) { Mdrv_Settings::set( $k, $w['prev'] ); } else { Mdrv_Settings::delete( $k ); }
				unset( $log['settings'][ $k ] );
				$n['settings']++;
			}
			foreach ( isset( $log['options'] ) ? (array) $log['options'] : array() as $name => $w ) {
				$old = array_search( $name, self::$option_copy, true );
				$cur = get_option( $name, null );
				if ( false === $old || null === $cur ) { unset( $log['options'][ $name ] ); continue; }
				$legacy = get_option( $old, null );
				if ( ! $force && null !== $legacy && $cur != self::option_value( $old, $legacy ) ) { $n['kept']++; continue; } // phpcs:ignore -- changed since: kept
				if ( ! empty( $w['had'] ) ) { update_option( $name, $w['prev'], false ); } else { delete_option( $name ); }
				unset( $log['options'][ $name ] );
				$n['settings']++;
			}
			if ( empty( $log['settings'] ) && empty( $log['options'] ) ) { delete_option( self::OPT_CREATED ); } else { update_option( self::OPT_CREATED, $log, false ); }
			$after = 0;
			while ( $ids = $this->data->user_ids_with_meta( array( '_mbd_api_tokens', '_mbd_push_devices', 'lddfw_driver_account', 'mbs_token_hash' ), $after, 500 ) ) {
				foreach ( $ids as $uid ) {
					$after = $uid;
					$list  = Mdrv_Auth::tokens( $uid );
					$keep  = array_values( array_filter( $list, function ( $t ) {
						return empty( $t['migrated'] );
					} ) );
					if ( count( $keep ) !== count( $list ) ) {
						$n['tokens'] += count( $list ) - count( $keep );
						$keep ? update_user_meta( $uid, Mdrv_Keys::U_TOKENS, $keep ) : delete_user_meta( $uid, Mdrv_Keys::U_TOKENS );
					}
					foreach ( $this->derive_user( $uid ) as $k => $v ) {
						if ( metadata_exists( 'user', $uid, $k ) && ( $force || get_user_meta( $uid, $k, true ) == $v ) ) { // phpcs:ignore
							delete_user_meta( $uid, $k );
							$n['users']++;
						}
					}
					$u = get_userdata( $uid );
					if ( $u && in_array( 'driver', (array) $u->roles, true ) && in_array( Mdrv_Caps::ROLE_DRIVER, (array) $u->roles, true ) ) {
						$u->remove_role( Mdrv_Caps::ROLE_DRIVER ); // Only users who also have the legacy role: ours was added by the migrator.
					}
				}
			}
			$after = 0;
			while ( $ids = $this->data->order_ids_marked( $after, self::BATCH_ORDERS ) ) {
				foreach ( $ids as $id ) {
					$after = $id;
					$meta  = $this->data->order_meta_all( $id );
					$del   = array();
					foreach ( $this->derive_order( $meta ) as $k => $v ) {
						if ( isset( $meta[ $k ] ) && ( $force || $meta[ $k ] == $v ) ) { // phpcs:ignore
							$del[] = $k;
						}
					}
					if ( $del ) {
						$n['orders']++;
					}
					$left = array_diff( array_keys( array_intersect_key( $meta, array_flip( array( Mdrv_Keys::O_DRIVER, Mdrv_Keys::O_DELIVERED, Mdrv_Keys::O_FAILED ) ) ) ), $del );
					if ( ! $left ) {
						$del[] = Mdrv_Keys::O_MIGRATED;
						$del[] = self::SRC_KEY;
						$this->data->index_delete( $id );
						$n['index']++;
					} else {
						$n['kept']++;
					}
					$this->data->order_delete_meta( $id, $del );
				}
			}
			$n['tracking'] = $this->data->tracking_delete_migrated() + $this->data->flagged_delete_migrated();
			if ( $force ) {
				foreach ( self::$staff_tables as $s ) {
					if ( $this->data->table_exists( 'mbs_' . $s ) && $this->data->table_exists( 'mdrv_' . $s ) ) {
						$n['staff_tables'] += $this->data->delete_copied( 'mbs_' . $s, 'mdrv_' . $s );
					}
				}
			}
			$this->data->state_clear( 'commit' );
		} finally {
			$this->give( $lock );
		}
		return $n;
	}
}
