<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
defined( 'ABSPATH' ) || exit;

/** Pure claim rules, in the order the spec fixes. */
class Mdrv_Dlv_Claim {
	/**
	 * Batch-level check. $ctx: active (bool), self_claim (bool), can_claim (bool, from filter mdrv_driver_can_claim).
	 * @return array|null null = allowed, else {code,message}
	 */
	public static function refusal( array $ctx ) {
		if ( empty( $ctx['active'] ) ) { return array( 'code' => 'mdrv_not_driver', 'message' => 'Your driver account is not active.' ); }
		if ( empty( $ctx['self_claim'] ) ) { return array( 'code' => 'mdrv_claim_disabled', 'message' => 'Claiming orders is turned off. Ask dispatch.' ); }
		if ( empty( $ctx['can_claim'] ) ) { return array( 'code' => 'mdrv_clock_in_required', 'message' => 'Clock in to claim orders.' ); }
		return null;
	}

	/** Per-order check: is it still ready with no driver, and is there room under the claim limit (0 = no limit)? */
	public static function order_refusal( $is_ready, $driver_id, $held, $limit ) {
		if ( ! $is_ready || $driver_id ) { return array( 'code' => 'mdrv_already_taken', 'message' => 'Already taken.' ); }
		if ( $limit > 0 && $held >= $limit ) { return array( 'code' => 'mdrv_claim_limit', 'message' => 'You are holding the most orders allowed.' ); }
		return null;
	}

	/** After the lock and a fresh read: the order must still belong to this driver (dispatch may have reassigned it meanwhile). */
	public static function still_mine( $driver_now, $uid ) {
		return (int) $uid > 0 && (int) $driver_now === (int) $uid;
	}

	/** GET /orders/{id}: only orders currently assigned or out to this driver, or finished by them within the last 24 hours. */
	public static function can_view( $kind, $driver_id, $uid, $done_ts, $now ) {
		if ( (int) $uid < 1 || (int) $driver_id !== (int) $uid ) { return false; }
		if ( in_array( $kind, array( 'assigned', 'out' ), true ) ) { return true; }
		if ( in_array( $kind, array( 'delivered', 'failed' ), true ) ) { return (int) $done_ts > 0 && $now - (int) $done_ts <= 86400; }
		return false;
	}
}
