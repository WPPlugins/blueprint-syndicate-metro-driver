<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Canonical names of options, user meta and order meta. Every module uses these constants.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Keys {
	// Options.
	const OPT_SETTINGS     = 'mdrv_settings';      // Array of all settings (see Mdrv_Settings).
	const OPT_LINK_SALT    = 'mdrv_link_salt';     // Short-link HMAC secret.
	const OPT_PEPPER       = 'mdrv_ticket_pepper'; // Secret pepper for tickets.
	const OPT_DB_VERSION   = 'mdrv_db_version';
	const OPT_SOURCES      = 'mdrv_sources';       // Detected legacy sources.
	const OPT_PARALLEL     = 'mdrv_parallel_run';  // 1 = the store chose a parallel run with its legacy delivery plugin.
	const OPT_TAKEOVER     = 'mdrv_takeover';      // Page takeover candidates / state.
	const OPT_SESSION_LOG  = 'mdrv_session_log';   // Capped log of ticket events.
	const OPT_COMPAT       = 'mdrv_compat';        // Old-app compatibility state (hits).
	const OPT_OFFICE       = 'mdrv_office_secret'; // Encrypted office (staff module).

	// User meta.
	/** Order statuses that are finished (no wc- prefix): delivered and paid, cancelled, refunded, never to be assigned. */
	const FINAL_STATUSES = array( 'completed', 'cancelled', 'refunded', 'failed', 'trash', 'auto-draft', 'checkout-draft' );
	/** Finished statuses some stores add (paid on delivery, fake order): used only where they exist. */
	const EXTRA_FINAL_STATUSES = array( 'cash-received', 'crypto-received', 'zelle-received', 'fake-order' );
	/** Paid-on-delivery statuses some stores add (COD cash in hand). */
	const PAID_STATUSES = array( 'cash-received', 'crypto-received', 'zelle-received' );

	/** $slugs the store has. $have: the wc_get_order_statuses() keys (default); with no list to check, all of $slugs. */
	public static function only_existing( array $slugs, $have = null ) {
		if ( null === $have ) {
			$have = function_exists( 'wc_get_order_statuses' ) ? array_keys( (array) wc_get_order_statuses() ) : array();
		}
		if ( ! $have ) {
			return $slugs;
		}
		return array_values( array_filter( $slugs, function ( $s ) use ( $have ) {
			return in_array( 'wc-' . $s, $have, true ) || in_array( $s, $have, true );
		} ) );
	}

	/** Finished statuses on this store (no wc- prefix). */
	public static function final_statuses( $have = null ) {
		return array_merge( self::FINAL_STATUSES, self::only_existing( self::EXTRA_FINAL_STATUSES, $have ) );
	}

	const U_ACCOUNT      = 'mdrv_account';        // 1 = driver account active.
	const U_BLOCKED      = 'mdrv_blocked';        // 1 = blocked.
	const U_AVAILABILITY = 'mdrv_availability';   // On duty toggle ('1'/'0').
	const U_CLAIM        = 'mdrv_claim';          // Per-driver claim permission.
	const U_TRACKING     = 'mdrv_tracking_status';
	const U_VEHICLE      = 'mdrv_vehicle';
	const U_PLATE        = 'mdrv_plate';
	const U_PHOTO        = 'mdrv_photo_id';
	const U_NAV_APP      = 'mdrv_nav_app';
	const U_ROUTE_PREFS  = 'mdrv_route_prefs';    // array(vehicle, nav).
	const U_RATING_AVG   = 'mdrv_rating_avg';
	const U_RATING_COUNT = 'mdrv_rating_count';
	const U_TOKENS       = 'mdrv_api_tokens';     // List of {id, hash, label, created, last_used, scope, prefix, migrated}.
	const U_DEVICES      = 'mdrv_push_devices';   // Map sha1(token) => device.
	const U_STAFF_TOKEN  = 'mdrv_staff_token_hash'; // Migrated legacy staff token HMAC (old tokens only).

	// Order meta (values: see MODULE_API.md). Dates are UTC 'Y-m-d H:i:s'.
	const O_DRIVER      = 'mdrv_driver_id';
	const O_ASSIGNED_AT = 'mdrv_assigned_at';
	const O_OUT_AT      = 'mdrv_out_at';
	const O_STARTED_AT  = 'mdrv_started_at';
	const O_DELIVERED   = 'mdrv_delivered_at';
	const O_FAILED      = 'mdrv_failed_at';
	const O_FAILED_RSN  = 'mdrv_failed_reason';
	const O_FAILED_NOTE = 'mdrv_failed_note';
	const O_NOTE_DRIVER = 'mdrv_note_to_driver';
	const O_SORT        = 'mdrv_route_sort';
	const O_GEOCODE     = 'mdrv_address_geocode'; // array(lat, lng, formatted, source, at).
	const O_NOTIFIED    = 'mdrv_notified';        // array(type => unix time).
	const O_MIGRATED    = 'mdrv_migrated_at';     // Marker written by the migrator.
}
