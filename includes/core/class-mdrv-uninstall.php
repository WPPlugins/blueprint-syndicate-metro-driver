<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Uninstall (plugin deleted). Always: scheduled events.
 * Only with the setting "Delete all Metro Driver data on uninstall": tables, options, user and order meta, the roles (also
 * taken off every user), the driver and tracking pages it created, and orders in its own statuses go back to a core status.
 * Default is to keep delivery records.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Uninstall {

	public static function wants_all_data_gone() {
		$s = get_option( 'mdrv_settings', array() );
		return is_array( $s ) && ! empty( $s['delete_data_on_uninstall'] );
	}

	/** @param object $db wpdb */
	public static function run( $db ) {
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
		// Always: credentials and device data.
		$db->query( $db->prepare( "DELETE FROM {$db->usermeta} WHERE meta_key IN (%s, %s, %s, %s, %s, %s)", 'mdrv_api_tokens', 'mdrv_push_devices', 'mdrv_staff_token_hash', 'mdrv_staff_token_created', 'mdrv_staff_token_last_used', 'mdrv_staff_token_seen' ) );
		$db->query( $db->prepare( "DELETE FROM {$db->options} WHERE option_name LIKE %s", $db->esc_like( 'mdrv_tkt_' ) . '%' ) );
		if ( ! self::wants_all_data_gone() ) {
			return false;
		}
		foreach ( (array) $db->get_col( $db->prepare( 'SHOW TABLES LIKE %s', $db->esc_like( $db->prefix . 'mdrv_' ) . '%' ) ) as $t ) {
			if ( 0 === strpos( $t, $db->prefix . 'mdrv_' ) && preg_match( '/^[A-Za-z0-9_]+$/', $t ) ) {
				$db->query( "DROP TABLE IF EXISTS `$t`" );
			}
		}
		$db->query( $db->prepare( "DELETE FROM {$db->options} WHERE option_name LIKE %s", $db->esc_like( 'mdrv_' ) . '%' ) );
		// Transients too (rate limits mdrv_rl_*, geocode cache, notices). shortcut: with a persistent object cache they live there and expire on their own.
		foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $pre ) {
			$db->query( $db->prepare( "DELETE FROM {$db->options} WHERE option_name LIKE %s", $db->esc_like( $pre . 'mdrv_' ) . '%' ) );
		}
		$db->query( $db->prepare( "DELETE FROM {$db->usermeta} WHERE meta_key LIKE %s", $db->esc_like( 'mdrv_' ) . '%' ) );
		$db->query( $db->prepare( "DELETE FROM {$db->postmeta} WHERE meta_key LIKE %s", $db->esc_like( 'mdrv_' ) . '%' ) );
		$hpos = $db->prefix . 'wc_orders_meta';
		if ( $hpos === $db->get_var( $db->prepare( 'SHOW TABLES LIKE %s', $hpos ) ) ) {
			$db->query( $db->prepare( "DELETE FROM `$hpos` WHERE meta_key LIKE %s", $db->esc_like( 'mdrv_' ) . '%' ) );
		}
		self::release_orders();
		self::remove_pages();
		foreach ( array( 'mdrv_driver', 'mdrv_dispatch' ) as $role ) { // uninstall.php loads this class alone: no Mdrv_Caps here
			foreach ( (array) get_users( array( 'role' => $role ) ) as $u ) {
				$u->remove_role( $role );
			}
			remove_role( $role );
		}
		return true;
	}

	/** Our own statuses => the core status an order goes back to. */
	const STATUS_BACK = array( 'driver-assigned' => 'processing', 'out-for-delivery' => 'processing', 'failed-delivery' => 'on-hold' );

	/**
	 * Orders left in one of our statuses would be stuck once the plugin is gone: they go back to a core status with a note.
	 * No email or text goes out (WooCommerce status hooks, mail and YITH SMS are off while they move). A slug another active
	 * plugin registers is that plugin's, so its orders are not ours to move.
	 */
	private static function release_orders() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$ours = array();
		foreach ( array_keys( self::STATUS_BACK ) as $slug ) {
			if ( ! get_post_status_object( 'wc-' . $slug ) ) {
				// WP_Query drops a status nobody registered, which would match every order.
				register_post_status( 'wc-' . $slug, array( 'label' => $slug, 'public' => false, 'exclude_from_search' => true ) );
				$ours[] = $slug;
			} elseif ( class_exists( 'Mdrv_Dlv_Statuses' ) && isset( Mdrv_Dlv_Statuses::mine()[ 'wc-' . $slug ] ) ) {
				$ours[] = $slug; // Deleted in the request that loaded the plugin: this registration is our own.
			}
		}
		if ( ! $ours ) {
			return;
		}
		$list = function ( $s ) use ( $ours ) {
			foreach ( $ours as $slug ) {
				if ( ! isset( $s[ 'wc-' . $slug ] ) ) {
					$s[ 'wc-' . $slug ] = $slug;
				}
			}
			return $s;
		};
		add_filter( 'wc_order_statuses', $list );
		global $wp_filter;
		$muted = array();
		foreach ( $ours as $from ) {
			$to = self::STATUS_BACK[ $from ];
			foreach ( array( "woocommerce_order_status_$to", "woocommerce_order_status_{$from}_to_{$to}", "woocommerce_order_status_{$from}_to_{$to}_notification", 'woocommerce_order_status_changed' ) as $h ) {
				if ( isset( $wp_filter[ $h ] ) && ! isset( $muted[ $h ] ) ) {
					$muted[ $h ] = $wp_filter[ $h ];
					unset( $wp_filter[ $h ] );
				}
			}
		}
		add_filter( 'pre_wp_mail', '__return_false', 999 );
		add_filter( 'ywsn_allow_sms_sending', '__return_false', 999 );
		try {
			$done = array();
			do {
				$moved = 0;
				foreach ( (array) wc_get_orders( array( 'status' => $ours, 'limit' => 100, 'return' => 'ids', 'type' => 'shop_order' ) ) as $id ) {
					$order = isset( $done[ $id ] ) ? null : wc_get_order( $id );
					$done[ $id ] = 1;
					$from  = $order ? (string) $order->get_status() : '';
					if ( ! in_array( $from, $ours, true ) ) {
						continue; // Only an order really in our status moves.
					}
					$order->set_status( self::STATUS_BACK[ $from ] );
					$order->save();
					$order->add_order_note( sprintf( 'Metro Driver was deleted with all its data, so this order moved from "%s" back to "%s". No email or text was sent.', $from, self::STATUS_BACK[ $from ] ) );
					$moved++;
				}
			} while ( $moved );
		} finally {
			remove_filter( 'pre_wp_mail', '__return_false', 999 );
			remove_filter( 'ywsn_allow_sms_sending', '__return_false', 999 );
			remove_filter( 'wc_order_statuses', $list );
			foreach ( $muted as $h => $cb ) {
				$wp_filter[ $h ] = $cb;
			}
		}
	}

	/** The driver and tracking pages we created (_mdrv_page): never touched since = deleted; edited = trashed, so the store can restore it. */
	private static function remove_pages() {
		foreach ( (array) get_posts( array( 'post_type' => 'page', 'post_status' => 'any', 'meta_key' => '_mdrv_page', 'posts_per_page' => -1, 'no_found_rows' => true ) ) as $p ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- once, at uninstall
			if ( '' === trim( (string) $p->post_content ) && $p->post_modified_gmt === $p->post_date_gmt ) {
				wp_delete_post( $p->ID, true );
			} else {
				delete_post_meta( $p->ID, '_mdrv_page' );
				wp_trash_post( $p->ID );
			}
		}
	}
}
