<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * wp-admin shell: top-level menu "Metro Driver", one tab per registered settings section.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Admin {

	public static function __callStatic( $m, $a ) {
		return Mdrv_Ext::call( __CLASS__, $m, $a );
	}

	const SLUG = 'metro-driver';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 30 ); // After the staff menu: nested under it.
		add_action( 'admin_post_mdrv_save_settings', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
	}

	public static function menu() {
		$parent = (string) apply_filters( 'mdrv_admin_parent_slug', self::SLUG );
		if ( self::SLUG !== $parent ) { // Another plugin hosts the menu: one Delivery Drivers menu.
			add_submenu_page( $parent, 'Metro Driver settings', 'Metro Driver settings', Mdrv_Caps::SETTINGS, self::SLUG, array( __CLASS__, 'page' ) );
			return;
		}
		add_menu_page( 'Metro Driver', 'Metro Driver', Mdrv_Caps::SETTINGS, self::SLUG, array( __CLASS__, 'page' ), 'dashicons-location-alt', 56 );
	}

	public static function url( $tab = '' ) {
		return add_query_arg( array( 'page' => self::SLUG, 'tab' => $tab ), admin_url( 'admin.php' ) );
	}

	public static function page() {
		$sections = Mdrv_Settings::visible_sections();
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken
		if ( ! isset( $sections[ $tab ] ) ) {
			$tab = (string) key( $sections );
		}
		echo '<div class="wrap"><h1>Metro Driver</h1><nav class="nav-tab-wrapper">';
		foreach ( $sections as $id => $s ) {
			printf( '<a class="nav-tab%s" href="%s">%s</a>', $id === $tab ? ' nav-tab-active' : '', esc_url( self::url( $id ) ), esc_html( $s['label'] ) );
		}
		echo '</nav>';
		Mdrv_Features::free_box();
		if ( ! empty( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter, no action taken
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Saved.', 'blueprint-syndicate-metro-driver' ) . '</p></div>';
		}
		$s = $sections[ $tab ];
		if ( $s['fields'] ) {
			self::render_form( $tab, $s );
		}
		if ( $s['render'] ) {
			call_user_func( $s['render'], $tab );
		}
		echo '</div>';
	}

	private static function render_form( $id, array $s ) {
		$can = current_user_can( $s['cap'] );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="mdrv_save_settings"><input type="hidden" name="section" value="' . esc_attr( $id ) . '">';
		wp_nonce_field( 'mdrv_settings_' . $id );
		echo '<table class="form-table"><tbody>';
		foreach ( Mdrv_Settings::visible_fields( $s['fields'] ) as $key => $f ) {
			$type = isset( $f['type'] ) ? $f['type'] : 'text';
			$val  = Mdrv_Settings::get( $key, isset( $f['default'] ) ? $f['default'] : '' );
			$name = esc_attr( $key );
			$dis  = $can ? '' : ' disabled';
			if ( Mdrv_Settings::in_miles( $f ) ) { // Kept in km, shown in the store's miles.
				$val        = round( (float) $val / Mdrv_Settings::KM_PER_MI, 3 ); // 3 places: saving it unchanged gives the same km back
				$f['label'] = str_replace( '(km)', '(miles)', $f['label'] );
			}
			echo '<tr><th scope="row"><label for="' . esc_attr( $key ) . '">' . esc_html( $f['label'] ) . '</label></th><td>';
			switch ( $type ) {
				case 'checkbox':
					printf( '<input type="checkbox" id="%1$s" name="%1$s" value="1"%2$s%3$s>', $name, checked( (bool) $val, true, false ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput
					break;
				case 'select':
					echo '<select id="' . $name . '" name="' . $name . '"' . $dis . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
					foreach ( $f['options'] as $ov => $ol ) {
						printf( '<option value="%s"%s>%s</option>', esc_attr( $ov ), selected( (string) $val, (string) $ov, false ), esc_html( $ol ) ); // phpcs:ignore WordPress.Security.EscapeOutput
					}
					echo '</select>';
					break;
				case 'textarea':
					printf( '<textarea id="%1$s" name="%1$s" rows="4" class="large-text"%3$s>%2$s</textarea>', $name, esc_textarea( (string) $val ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput
					break;
				case 'list':
					printf( '<textarea id="%1$s" name="%1$s" rows="4" class="regular-text"%3$s>%2$s</textarea>', $name, esc_textarea( implode( "\n", (array) $val ) ), $dis ); // phpcs:ignore WordPress.Security.EscapeOutput
					break;
				case 'secret':
					printf( '<input type="password" id="%1$s" name="%1$s" value="" placeholder="%2$s" class="regular-text" autocomplete="new-password"%3$s>', $name, $val ? esc_attr( '********' . substr( (string) $val, -4 ) ) : '', $dis ); // phpcs:ignore WordPress.Security.EscapeOutput
					break;
				default:
					printf( '<input type="%4$s" id="%1$s" name="%1$s" value="%2$s" class="regular-text"%3$s>', $name, esc_attr( (string) $val ), $dis . ( 'number' === $type ? ' step="any"' : '' ), 'number' === $type ? 'number' : 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput
			}
			if ( ! empty( $f['help'] ) ) {
				echo '<p class="description">' . esc_html( $f['help'] ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		if ( $can ) {
			submit_button();
		} else {
			echo '<p><em>' . esc_html__( 'View only: you cannot change these settings.', 'blueprint-syndicate-metro-driver' ) . '</em></p>';
		}
		echo '</form>';
	}

	public static function handle_save() {
		$id       = isset( $_POST['section'] ) ? sanitize_key( wp_unslash( $_POST['section'] ) ) : '';
		$sections = Mdrv_Settings::sections();
		if ( ! isset( $sections[ $id ] ) ) {
			wp_die( 'Invalid section', 400 );
		}
		check_admin_referer( 'mdrv_settings_' . $id );
		if ( ! current_user_can( $sections[ $id ]['cap'] ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'blueprint-syndicate-metro-driver' ), 403 );
		}
		Mdrv_Settings::save_section( $id, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification
		do_action( 'mdrv_settings_saved', $id );
		wp_safe_redirect( add_query_arg( 'saved', 1, self::url( $id ) ) );
		exit;
	}


	public static function notices() {
		if ( ! current_user_can( Mdrv_Caps::SETTINGS ) ) {
			return;
		}
		if ( Mdrv_Migrator::legacy_plugin_active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Legacy delivery plugin active: Metro Driver is in parallel mode.', 'blueprint-syndicate-metro-driver' ) . '</p></div>';
		} elseif ( Mdrv_Migrator::legacy_plugin_installed_active() ) {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Another delivery driver plugin is still active. Metro Driver is running, so customers may get two sets of emails. Move your data on the Migration tab, then deactivate the other plugin.', 'blueprint-syndicate-metro-driver' ) . '</p></div>';
		}
		if ( ! class_exists( 'WooCommerce' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Metro Driver needs WooCommerce.', 'blueprint-syndicate-metro-driver' ) . '</p></div>';
		}
	}
}
