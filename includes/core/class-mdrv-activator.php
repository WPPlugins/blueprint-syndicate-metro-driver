<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Activation (idempotent) and deactivation.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Activator {

	public static function activate() {
		Mdrv_Schema::install();
		Mdrv_Caps::create_roles();
		add_option( Mdrv_Keys::OPT_SETTINGS, array(), '', 'no' );
		if ( false === get_option( Mdrv_Keys::OPT_LINK_SALT, false ) ) {
			add_option( Mdrv_Keys::OPT_LINK_SALT, Mdrv_Util::random( 32 ), '', 'no' );
			add_option( 'mdrv_link_salt_auto', 1, '', 'no' ); // Lets the migrator replace it with the old salt.
		}
		add_option( Mdrv_Keys::OPT_PEPPER, Mdrv_Util::random( 32 ), '', 'no' );
		self::ensure_pages();

		$sources = Mdrv_Migrator::detect_sources();
		update_option( Mdrv_Keys::OPT_SOURCES, $sources, false );
		if ( $sources && false === get_option( 'mdrv_dry_run_done', false ) ) {
			update_option( 'mdrv_dry_run_done', 0, false );
			if ( ! wp_next_scheduled( 'mdrv_migrate_continue' ) ) {
				wp_schedule_single_event( time() + 30, 'mdrv_migrate_continue', array( 'dry' ) );
			}
		}
		Mdrv_Cron::heal();
		do_action( 'mdrv_activate' );
	}

	public static function deactivate() {
		Mdrv_Cron::clear_all();
		do_action( 'mdrv_deactivate' );
	}

	/** Create or adopt the portal and tracking pages. A slug taken by someone else gets our own slug. */
	public static function ensure_pages() {
		$takeover = (array) get_option( Mdrv_Keys::OPT_TAKEOVER, array() );
		foreach ( array( 'portal' => 'driver', 'tracking' => 'tracking' ) as $kind => $default_slug ) {
			$setting = $kind . '_page_id';
			$id      = (int) Mdrv_Settings::get( $setting, 0 );
			if ( $id && 'page' === get_post_type( $id ) && 'trash' !== get_post_status( $id ) ) {
				continue;
			}
			$slug     = sanitize_title( (string) Mdrv_Settings::get( $kind . '_slug', $default_slug ) );
			$existing = get_page_by_path( $slug );
			if ( $existing && $kind === get_post_meta( $existing->ID, '_mdrv_page', true ) ) {
				Mdrv_Settings::set( $setting, (int) $existing->ID );
				continue;
			}
			if ( $existing ) { // Someone else's page: use our own slug and offer takeover later.
				$takeover[ $kind . '_foreign' ] = (int) $existing->ID;
				$slug                           = 'portal' === $kind ? 'metro-driver' : 'metro-driver-tracking';
			}
			$new = wp_insert_post( array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'portal' === $kind ? 'Driver portal' : 'Order tracking',
				'post_name'    => $slug,
				'post_content' => '',
			) );
			if ( $new && ! is_wp_error( $new ) ) {
				update_post_meta( $new, '_mdrv_page', $kind );
				Mdrv_Settings::set( $setting, (int) $new );
			}
		}
		update_option( Mdrv_Keys::OPT_TAKEOVER, $takeover, false );
	}
}
