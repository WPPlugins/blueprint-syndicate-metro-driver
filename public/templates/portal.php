<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 * Signed-in driver portal shell. Screens are rendered by js/mdrv-portal.js from the REST API.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
$title = $brand['title'];
$lang = $cfg['lang'];
include __DIR__ . '/head.php';
?>
<body data-mdrv-screen="dashboard" data-mdrv-clock-state="<?php echo esc_attr( $cfg['clockState'] ); ?>" data-mdrv-online="1">
<header class="mdrv-top">
	<?php if ( $brand['logo'] ) : ?><img class="mdrv-logo-sm" src="<?php echo esc_url( $brand['logo'] ); ?>" alt=""><?php endif; ?>
	<strong><?php echo esc_html( $brand['title'] ); ?></strong>
	<button type="button" class="mdrv-icon" data-mdrv-action="menu" aria-label="<?php echo esc_attr( Mdrv_Dlv_Lang::t( 'Menu', $lang ) ); ?>" aria-expanded="false">&#9776;</button>
</header>
<nav id="mdrv-menu" class="mdrv-menu" hidden aria-label="<?php echo esc_attr( Mdrv_Dlv_Lang::t( 'Driver menu', $lang ) ); ?>"></nav>
<?php
do_action( 'mdrv_portal_header', $cfg, $lang ); // Add-ons print their cards here (the time clock card and banner).
?>
<p id="mdrv-msg" class="mdrv-msg" role="status" data-mdrv-message="info" hidden></p>
<main id="mdrv-main" tabindex="-1"></main>
<div id="mdrv-sheet" class="mdrv-sheet" hidden role="dialog" aria-modal="true"></div>
<?php do_action( 'mdrv_portal_scripts', $cfg ); // Add-on scripts (window.MDRV_PORTAL_ADDONS) go before the portal script. ?>
<?php Mdrv_Dlv_Util::print_asset( 'script', 'mdrv-portal', 'js/mdrv-portal.js', 'window.MDRV_CFG=' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';' ); ?>
</body></html>
