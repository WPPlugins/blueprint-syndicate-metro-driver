<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Admin screen "Migration": detect sources, dry-run report, migrate, rollback, page takeover.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Migration_Admin {

	public static function init() {
		add_action( 'admin_post_mdrv_migrate', array( __CLASS__, 'handle' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		Mdrv_Settings::register_section( 'migration', 'Migration', array(), array( 'order' => 80, 'render' => array( __CLASS__, 'render' ) ) );
	}

	public static function notice() {
		if ( ! current_user_can( Mdrv_Caps::SETTINGS ) ) {
			return;
		}
		$src = (array) get_option( Mdrv_Keys::OPT_SOURCES, array() );
		if ( $src && ! get_option( 'mdrv_migration_report_commit' ) && get_option( 'mdrv_migration_report_dry' ) ) {
			printf( '<div class="notice notice-info"><p>%s <a href="%s">%s</a></p></div>', esc_html__( 'Metro Driver found data from a previous delivery plugin. A dry-run report is ready; nothing has been copied.', 'blueprint-syndicate-metro-driver' ), esc_url( Mdrv_Admin::url( 'migration' ) ), esc_html__( 'Open report', 'blueprint-syndicate-metro-driver' ) );
		}
	}

	private static function table( $rep ) {
		if ( ! is_array( $rep ) || empty( $rep['steps'] ) ) {
			echo '<p>' . esc_html__( 'No report yet.', 'blueprint-syndicate-metro-driver' ) . '</p>';
			return;
		}
		echo '<p><strong>' . esc_html( ucfirst( $rep['mode'] ) ) . '</strong> ' . ( $rep['complete'] ? esc_html__( 'complete', 'blueprint-syndicate-metro-driver' ) : esc_html__( 'in progress (continues automatically)', 'blueprint-syndicate-metro-driver' ) ) . ', ' . esc_html( $rep['generated'] ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>Step</th><th>Found</th><th>Copied</th><th>Already there</th><th>Errors</th><th>Notes</th></tr></thead><tbody>';
		foreach ( $rep['steps'] as $name => $s ) {
			printf( '<tr><td>%s</td><td>%d</td><td>%d</td><td>%d</td><td>%d %s</td><td>%s</td></tr>', esc_html( $name ), (int) $s['found'], (int) $s['copied'], (int) $s['skipped'], (int) $s['errors'], esc_html( implode( ',', array_slice( (array) $s['error_ids'], 0, 50 ) ) ), esc_html( implode( ' ', (array) $s['notes'] ) ) );
		}
		echo '</tbody></table>';
		if ( ! empty( $rep['unused_settings'] ) ) {
			echo '<p><strong>' . esc_html__( 'Unused legacy settings (not copied):', 'blueprint-syndicate-metro-driver' ) . '</strong> ' . esc_html( implode( ', ', $rep['unused_settings'] ) ) . '</p>';
		}
	}

	public static function button( $do, $label, $class = 'button' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
		wp_nonce_field( 'mdrv_migrate' );
		printf( '<input type="hidden" name="action" value="mdrv_migrate"><input type="hidden" name="do" value="%s"><button class="%s">%s</button></form>', esc_attr( $do ), esc_attr( $class ), esc_html( $label ) );
	}

	public static function render() {
		$msgs = get_transient( 'mdrv_mig_msg_' . get_current_user_id() );
		if ( $msgs ) {
			delete_transient( 'mdrv_mig_msg_' . get_current_user_id() );
			echo '<div class="notice notice-info"><p>' . esc_html( implode( ' ', (array) $msgs ) ) . '</p></div>';
		}
		$src = (array) get_option( Mdrv_Keys::OPT_SOURCES, array() );
		echo '<h2>' . esc_html__( 'Sources found', 'blueprint-syndicate-metro-driver' ) . '</h2><p>' . ( $src ? esc_html( implode( ', ', $src ) ) : esc_html__( 'None. This store is ready.', 'blueprint-syndicate-metro-driver' ) ) . '</p>';
		do_action( 'mdrv_migration_admin_top' );
		self::button( 'dry', __( 'Run dry run', 'blueprint-syndicate-metro-driver' ) );
		self::button( 'commit', __( 'Migrate', 'blueprint-syndicate-metro-driver' ), 'button button-primary' );
		self::button( 'continue', __( 'Continue', 'blueprint-syndicate-metro-driver' ) );
		self::button( 'rollback', __( 'Roll back copied data', 'blueprint-syndicate-metro-driver' ) );
		echo '<h2>' . esc_html__( 'Latest dry-run report', 'blueprint-syndicate-metro-driver' ) . '</h2>';
		self::table( get_option( 'mdrv_migration_report_dry' ) );
		echo '<h2>' . esc_html__( 'Latest migration report', 'blueprint-syndicate-metro-driver' ) . '</h2>';
		self::table( get_option( 'mdrv_migration_report_commit' ) );
		do_action( 'mdrv_migration_admin_bottom' );
	}

	public static function handle() {
		check_admin_referer( 'mdrv_migrate' );
		if ( ! current_user_can( Mdrv_Caps::SETTINGS ) ) {
			wp_die( '', 403 );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$m  = new Mdrv_Migrator();
		$msg = (array) apply_filters( 'mdrv_migration_admin_do', array(), $do ); // Buttons an add-on prints answer here.
		if ( 'rollback' === $do ) {
			$msg[] = 'Rolled back: ' . wp_json_encode( $m->rollback( false ) );
		} elseif ( in_array( $do, array( 'dry', 'commit', 'continue' ), true ) ) {
			$mode = 'dry' === $do ? 'dry' : 'commit';
			$rep  = $m->run( $mode, array( 'restart' => 'dry' === $do ) );
			if ( ! empty( $rep['locked'] ) ) {
				$msg[] = 'Another migration run is in progress.';
			} elseif ( empty( $rep['complete'] ) ) {
				wp_schedule_single_event( time() + 10, 'mdrv_migrate_continue', array( $mode ) );
				$msg[] = 'Time budget reached; it continues in the background.';
			}
		}
		set_transient( 'mdrv_mig_msg_' . get_current_user_id(), $msg, 120 );
		wp_safe_redirect( Mdrv_Admin::url( 'migration' ) );
		exit;
	}
}
