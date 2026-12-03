<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** The delivery emails (WooCommerce > Settings > Emails): out for delivery, driver on the way, delivery failed (admin). */
class Mdrv_Dlv_Emails {
	const START_SENT = 'mdrv_start_email_at';

	public static function init() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register' ) );
	}

	public static function register( $emails ) {
		require_once MDRV_DLV_DIR . 'class-mdrv-dlv-email-classes.php';
		foreach ( array( 'Mdrv_Email_Out', 'Mdrv_Email_Start', 'Mdrv_Email_Failed' ) as $c ) { $emails[ $c ] = new $c(); }
		return $emails;
	}

	/** Not while a legacy plugin is active unless $parallel_too (it still sends its own), never in the way of the driver's action. */
	private static function send( $class, $order, $parallel_too = false ) {
		if ( ( Mdrv_Cron::held() && ! $parallel_too ) || ! apply_filters( 'mdrv_order_email_allowed', true, $order->get_id() ) ) { return false; }
		try {
			$all = WC()->mailer()->get_emails();
			if ( isset( $all[ $class ] ) ) { $all[ $class ]->trigger( $order ); }
		} catch ( \Throwable $e ) { return false; }
		return true;
	}

	public static function on_status( $kind, $order ) {
		if ( 'out' === $kind ) { self::send( 'Mdrv_Email_Out', $order ); }
		if ( 'failed' === $kind ) { self::send( 'Mdrv_Email_Failed', $order ); }
	}

	/** Once per order: a Deliver again start does not repeat it. Parallel run too: the vendor sends its start email only from its own portal, and only a pilot gets here then. */
	public static function on_started( $order ) {
		if ( $order->get_meta( self::START_SENT ) || ! self::send( 'Mdrv_Email_Start', $order, true ) ) { return; }
		$order->update_meta_data( self::START_SENT, time() );
		$order->save_meta_data();
	}

	/** Customer copy, one paragraph per line; the tracking link is added by the caller. No em dashes. */
	public static function lines( $type, $order ) {
		$n = $order->get_order_number(); $store = get_bloginfo( 'name' );
		$first = (string) $order->get_billing_first_name();
		$hi = '' !== $first ? 'Hi ' . $first . ', ' : '';
		$drv = get_userdata( (int) $order->get_meta( 'mdrv_driver_id' ) );
		$name = ( $drv && Mdrv_Dlv_Settings::get( 'show_name' ) ) ? Mdrv_Dlv_Text::clean_name( strtok( $drv->first_name ?: $drv->display_name, ' ' ) ) : '';
		$who = '' !== $name ? $name : 'Your driver';
		if ( 'start' === $type ) {
			$l = array( $hi . $who . ' is heading straight to you now with order #' . $n . '.', 'Keep your phone close.' );
		} else {
			$l = array( $hi . 'order #' . $n . ' is out for delivery.', 'Keep your phone close. ' . $who . ' will call or text when outside.' );
		}
		$l['track'] = 'Track your driver';
		$phone = (string) ( Mdrv_Dlv_Settings::get( 'dispatch_phone' ) ?: Mdrv_Dlv_Settings::get( 'store_phone' ) );
		if ( '' !== $phone ) { $l[] = 'Questions? Call dispatch at ' . $phone . '.'; }
		$l[] = 'Thanks for choosing ' . $store . '!';
		return $l;
	}

	public static function admin_lines( $order ) {
		$l = array( 'Order #' . $order->get_order_number() . ' could not be delivered.' );
		$name = Mdrv_Dlv_Orders::name( (int) $order->get_meta( 'mdrv_driver_id' ) );
		if ( '' !== $name ) { $l[] = 'Driver: ' . $name; }
		foreach ( array( 'mdrv_failed_reason' => 'Reason: ', 'mdrv_failed_note' => 'Note: ' ) as $k => $label ) {
			$v = (string) $order->get_meta( $k );
			if ( '' !== $v ) { $l[] = $label . $v; }
		}
		return $l;
	}
}
