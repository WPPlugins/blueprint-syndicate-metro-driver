<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Drivers tab (used when the staff module is off, as in the free version): make an existing user a driver or switch one off.
 * No limit on drivers. Switching off keeps the user, role and history.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Drivers {

	public static function init() {
		Mdrv_Settings::register_section( 'drivers_list', 'Drivers list', array(), array( 'order' => 21, 'render' => array( __CLASS__, 'render_tab' ) ) );
		add_action( 'admin_post_mdrv_drivers', array( __CLASS__, 'handle_post' ) );
	}

	public static function active_ids() {
		$ids = array();
		foreach ( (array) get_users( array( 'role' => Mdrv_Caps::ROLE_DRIVER, 'fields' => 'ID', 'number' => 1000 ) ) as $u ) {
			$id = is_object( $u ) ? (int) $u->ID : (int) $u;
			if ( Mdrv_Caps::is_active_driver( $id ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	public static function active_count() {
		return count( self::active_ids() );
	}

	/** @return true|WP_Error */
	public static function add( $uid ) {
		$uid  = (int) $uid;
		$user = get_userdata( $uid );
		if ( ! $user ) {
			return new WP_Error( 'no_user', __( 'No user found with that email or username.', 'blueprint-syndicate-metro-driver' ) );
		}
		if ( Mdrv_Caps::is_active_driver( $uid, $user ) ) {
			return true;
		}
		$user->add_role( Mdrv_Caps::ROLE_DRIVER );
		update_user_meta( $uid, Mdrv_Keys::U_ACCOUNT, '1' );
		return true;
	}

	public static function remove( $uid ) {
		update_user_meta( (int) $uid, Mdrv_Keys::U_ACCOUNT, '0' ); // Role, orders and history stay.
		return true;
	}

	public static function handle_post() {
		check_admin_referer( 'mdrv_drivers' );
		if ( ! current_user_can( Mdrv_Caps::SETTINGS ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'blueprint-syndicate-metro-driver' ), 403 );
		}
		$do  = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$msg = 'ok';
		if ( 'add' === $do ) {
			$who  = isset( $_POST['who'] ) ? sanitize_text_field( wp_unslash( $_POST['who'] ) ) : '';
			$user = false !== strpos( $who, '@' ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
			$r    = self::add( $user ? $user->ID : 0 );
			$msg  = is_wp_error( $r ) ? $r->get_error_code() : 'added';
		} elseif ( 'remove' === $do ) {
			self::remove( isset( $_POST['user'] ) ? (int) $_POST['user'] : 0 );
			$msg = 'removed';
		}
		wp_safe_redirect( add_query_arg( 'mdrv_msg', $msg, Mdrv_Admin::url( 'drivers_list' ) ) );
		exit;
	}

	public static function render_tab() {
		if ( apply_filters( 'mdrv_drivers_managed_elsewhere', false ) ) { // An add-on with its own team screen.
			echo '<p>' . esc_html__( 'Drivers are managed on the Staff > Team page.', 'blueprint-syndicate-metro-driver' ) . '</p>';
			return;
		}
		$msg = isset( $_GET['mdrv_msg'] ) ? sanitize_key( wp_unslash( $_GET['mdrv_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken
		if ( 'no_user' === $msg ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'No user found with that email or username.', 'blueprint-syndicate-metro-driver' ) . '</p></div>';
		} elseif ( 'added' === $msg || 'removed' === $msg ) {
			echo '<div class="notice notice-success inline"><p>' . esc_html( 'added' === $msg ? __( 'Driver added.', 'blueprint-syndicate-metro-driver' ) : __( 'Driver switched off.', 'blueprint-syndicate-metro-driver' ) ) . '</p></div>';
		}
		// Several forms on one screen: the nonce and buttons carry no id (wp_nonce_field and submit_button would repeat id="_wpnonce" / id="submit").
		$nonce = '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'mdrv_drivers' ) ) . '">';
		$ids = self::active_ids();
		echo '<h2>' . esc_html__( 'Drivers', 'blueprint-syndicate-metro-driver' ) . ' (' . (int) count( $ids ) . ')</h2>';
		echo '<table class="widefat striped"><tbody>';
		foreach ( $ids as $id ) {
			$u = get_userdata( $id );
			echo '<tr><td>' . esc_html( $u ? $u->display_name : '#' . $id ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="mdrv_drivers"><input type="hidden" name="do" value="remove"><input type="hidden" name="user" value="' . (int) $id . '">';
			echo $nonce . '<button type="submit" class="button button-secondary button-small">' . esc_html__( 'Switch off', 'blueprint-syndicate-metro-driver' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput
			echo '</form></td></tr>';
		}
		if ( ! $ids ) {
			echo '<tr><td>' . esc_html__( 'No drivers yet.', 'blueprint-syndicate-metro-driver' ) . '</td></tr>';
		}
		echo '</tbody></table><h3>' . esc_html__( 'Add a driver', 'blueprint-syndicate-metro-driver' ) . '</h3>';
		echo '<p>' . esc_html__( 'Create the person under Users first, then enter their email or username here.', 'blueprint-syndicate-metro-driver' ) . '</p>';
		Mdrv_Features::pro_hint( __( 'With Pro, drivers use the Metro Driver phone app with live GPS, push alerts and a planned route with delivery times.', 'blueprint-syndicate-metro-driver' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="mdrv_drivers"><input type="hidden" name="do" value="add">';
		echo $nonce . '<input type="text" name="who" class="regular-text" required aria-label="' . esc_attr__( 'Email or username', 'blueprint-syndicate-metro-driver' ) . '"> '; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<button type="submit" class="button button-primary">' . esc_html__( 'Add driver', 'blueprint-syndicate-metro-driver' ) . '</button>';
		echo '</form>';
	}
}
