<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 * Shared head. Vars: $brand, $title.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$mdrv_theme = in_array( $brand['theme'], array( 'dark', 'light' ), true ) ? $brand['theme'] : 'auto';
?><!doctype html>
<html lang="<?php echo esc_attr( isset( $lang ) && 'en' !== $lang ? $lang : get_bloginfo( 'language' ) ); ?>"<?php echo isset( $lang ) && 'rtl' === Mdrv_Dlv_Lang::dir( $lang ) ? ' dir="rtl"' : ''; ?> data-theme="<?php echo esc_attr( $mdrv_theme ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="referrer" content="no-referrer">
<title><?php echo esc_html( $title ); ?></title>
<?php Mdrv_Dlv_Util::print_asset( 'style', 'mdrv-portal', 'css/mdrv-portal.css', ':root{--mdrv-accent:' . esc_html( $brand['color'] ) . '}' ); ?>
<?php Mdrv_Dlv_Util::print_asset( 'script', 'mdrv-pagereveal', 'js/mdrv-pagereveal.js' ); ?>
</head>
