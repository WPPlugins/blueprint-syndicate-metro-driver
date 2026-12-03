<?php
/**
 * Plugin Name: Metro Driver - Delivery Driver & Dispatch Manager
 * Description: Delivery drivers for WooCommerce: assign orders, out for delivery, delivered or not delivered, a customer tracking page and email notices.
 * Version: 1.1.7
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: WFV LLC
 * Author URI: https://blueprintsyndicate.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: blueprint-syndicate-metro-driver
 *
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'MDRV_VERSION' ) ) {
	return; // Already loaded.
}

define( 'MDRV_VERSION', '1.1.7' );
define( 'MDRV_FILE', __FILE__ );
define( 'MDRV_DIR', plugin_dir_path( __FILE__ ) );
define( 'MDRV_URL', plugin_dir_url( __FILE__ ) );
define( 'MDRV_DB_VERSION', '1' );
defined( 'MDRV_PRO_URL' ) || define( 'MDRV_PRO_URL', 'https://blueprintsyndicate.com/agent/metro-driver-pro/?utm_source=wordpress.org&utm_medium=plugin-admin&utm_campaign=metro-driver-free' );

/* Load order: core, api, migration, then every module. Modules register in their module.php. */
foreach ( array( 'core', 'api', 'migration' ) as $mdrv_layer ) {
	$mdrv_files = glob( MDRV_DIR . 'includes/' . $mdrv_layer . '/*.php' );
	sort( $mdrv_files );
	foreach ( $mdrv_files as $mdrv_file ) {
		require_once $mdrv_file;
	}
}
$mdrv_modules = glob( MDRV_DIR . 'includes/modules/*/module.php' );
if ( $mdrv_modules ) {
	sort( $mdrv_modules );
	foreach ( $mdrv_modules as $mdrv_file ) {
		require_once $mdrv_file;
	}
}
unset( $mdrv_layer, $mdrv_files, $mdrv_modules, $mdrv_file );

register_activation_hook( __FILE__, array( 'Mdrv_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Mdrv_Activator', 'deactivate' ) );

Mdrv_Bootstrap::init();
