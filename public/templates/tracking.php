<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 * Customer tracking page: standalone, no theme, no trackers. Vars: $cfg.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$mdrv_theme = in_array( $cfg['theme'], array( 'dark', 'light' ), true ) ? $cfg['theme'] : 'auto';
?><!doctype html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>" data-theme="<?php echo esc_attr( $mdrv_theme ); ?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
<title>Track your order - <?php echo esc_html( $cfg['store'] ); ?></title>
<?php Mdrv_Dlv_Util::print_asset( 'style', 'mdrv-tracking', 'css/mdrv-tracking.css', ':root{--mdrv-accent:' . esc_html( $cfg['brand'] ) . '}' ); ?></head>
<body>
<main id="trk" aria-live="polite"><p class="trk-load">Loading...</p></main>
<?php Mdrv_Dlv_Util::print_asset( 'script', 'mdrv-tracking', 'js/mdrv-tracking.js', 'window.MDRV_TRK=' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';' ); ?>
</body></html>
