<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Uninstall keeps tables, settings and delivery records unless "Delete all Metro Driver data on uninstall" is on.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/core/class-mdrv-uninstall.php';
global $wpdb;
Mdrv_Uninstall::run( $wpdb );
