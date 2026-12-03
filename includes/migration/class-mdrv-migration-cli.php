<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * WP-CLI: wp metro-driver migrate|takeover|cutover
 */

defined( 'ABSPATH' ) || exit;

class Mdrv_Migration_Cli {

	public static function register() {
		WP_CLI::add_command( 'metro-driver', (string) apply_filters( 'mdrv_cli_class', __CLASS__ ) ); // An add-on may extend the command set.
	}

	/**
	 * Run the migration. Dry run unless --commit.
	 *
	 * ## OPTIONS
	 *
	 * [--commit]
	 * : Write data (default is a dry run).
	 * [--step=<n>]
	 * : Run only step n (1-9).
	 * [--batch=<n>]
	 * : Batch size override.
	 * [--overwrite]
	 * : Overwrite settings that already exist.
	 * [--restart]
	 * : Forget saved progress for this mode.
	 * [--rollback]
	 * : Remove the copies made by the migrator (legacy data is never touched).
	 * [--force]
	 * : With --rollback: also remove data changed after cutover and staff tables.
	 */
	public function migrate( $args, $assoc ) {
		$m = new Mdrv_Migrator();
		if ( isset( $assoc['rollback'] ) ) {
			WP_CLI::success( wp_json_encode( $m->rollback( isset( $assoc['force'] ) ) ) );
			return;
		}
		$mode = isset( $assoc['commit'] ) ? 'commit' : 'dry';
		$opts = array( 'budget' => 20 );
		foreach ( array( 'step', 'batch' ) as $k ) {
			if ( isset( $assoc[ $k ] ) ) {
				$opts[ $k ] = (int) $assoc[ $k ];
			}
		}
		$opts['overwrite'] = isset( $assoc['overwrite'] );
		$opts['restart']   = isset( $assoc['restart'] );
		do {
			$rep = $m->run( $mode, $opts );
			if ( ! empty( $rep['locked'] ) ) {
				WP_CLI::error( 'Another migration run holds the lock.' );
			}
			$opts['restart'] = false;
		} while ( empty( $rep['complete'] ) && ! isset( $opts['step'] ) );
		foreach ( $rep['steps'] as $name => $s ) {
			WP_CLI::log( sprintf( '%-9s found %d, copied %d, already there %d, errors %d %s', $name, $s['found'], $s['copied'], $s['skipped'], $s['errors'], implode( ' ', (array) $s['notes'] ) ) );
		}
		if ( $rep['unused_settings'] ) {
			WP_CLI::log( 'Unused legacy settings: ' . implode( ', ', $rep['unused_settings'] ) );
		}
		$this->info_shared( $m );
		WP_CLI::success( ucfirst( $mode ) . ( $rep['complete'] ? ' complete.' : ' step done.' ) );
	}

	/** Information only: dispatch does pickups on its shared login, so open orders on it are normal. */
	public function info_shared( Mdrv_Migrator $m ) {
		foreach ( $m->shared_login_orders() as $uid => $ids ) {
			WP_CLI::log( sprintf( 'Info: dispatch login #%d holds open orders (normal, pickups): %s.', $uid, implode( ', ', $ids ) ) );
		}
	}

}
