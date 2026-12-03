<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Add-on switches. Metro Driver itself has no paid features and no limits. The separate Metro Driver Pro add-on answers the two filters below for the
 * features it ships (mdrv_is_pro, mdrv_feature_on); without an add-on both are false.
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Features {

	const PRO_URL  = 'https://blueprintsyndicate.com/agent/metro-driver-pro/'; // define( 'MDRV_PRO_URL', ... ) overrides it (the free build sets it with listing utm tags).
	const BOX_META = 'mdrv_pro_box_dismissed'; // User meta: this person closed the free version's upgrade box.

	public static function is_pro() {
		return (bool) apply_filters( 'mdrv_is_pro', false );
	}

	/** True when an add-on that ships $feature has it switched on. */
	public static function on( $feature ) {
		return (bool) apply_filters( 'mdrv_feature_on', self::is_pro(), (string) $feature );
	}

	public static function __callStatic( $m, $a ) {
		return Mdrv_Ext::call( __CLASS__, $m, $a );
	}

	public static function pro_url() {
		$u = defined( 'MDRV_PRO_URL' ) ? (string) MDRV_PRO_URL : self::PRO_URL;
		return 0 === strpos( $u, 'https://' ) ? $u : self::PRO_URL;
	}

	const SHOP     = 'https://blueprintsyndicate.com/';
	const UTM      = 'utm_source=wordpress.org&utm_medium=plugin-admin&utm_campaign=metro-driver-free';

	public static function init() {
		add_action( 'admin_post_mdrv_dismiss_pro_box', array( __CLASS__, 'dismiss_box' ) );
		add_action( 'mdrv_loaded', array( __CLASS__, 'register_get_pro' ), 99 );
		add_filter( 'plugin_action_links_' . plugin_basename( MDRV_FILE ), array( __CLASS__, 'row_link' ) );
	}

	/** True when the Pro add-on is installed (licensed or not): it then has its own tab and no Get Pro is shown. */
	private static function has_addon() {
		return defined( 'MDRV_PRO_VERSION' ) || self::is_pro();
	}

	/** Free version only: the Get Pro tab on the plugin's own settings page. */
	public static function register_get_pro() {
		if ( ! self::has_addon() ) {
			Mdrv_Settings::register_section( 'get_pro', 'Get Pro', array(), array( 'order' => 99, 'render' => array( __CLASS__, 'render_get_pro' ) ) );
		}
	}

	/** Plugins screen: "Get Pro" first on this plugin's row. */
	public static function row_link( $links ) {
		if ( self::has_addon() ) {
			return $links;
		}
		return array( 'mdrv_get_pro' => '<a href="' . esc_url( Mdrv_Admin::url( 'get_pro' ) ) . '">' . esc_html__( 'Get Pro', 'blueprint-syndicate-metro-driver' ) . '</a>' ) + (array) $links;
	}

	/** Checkout link that puts one plan in the cart. */
	private static function buy_url( $args ) {
		return self::SHOP . 'checkout/?' . $args . '&' . self::UTM;
	}

	public static function render_get_pro() {
		$plans = array(
			array( __( 'Monthly', 'blueprint-syndicate-metro-driver' ), '$29', __( 'a month, renews until you cancel', 'blueprint-syndicate-metro-driver' ), 'add-to-cart=2155' ),
			array( __( '1 year', 'blueprint-syndicate-metro-driver' ), '$249', __( 'once, does not renew by itself', 'blueprint-syndicate-metro-driver' ), 'add-to-cart=2151&variation_id=2152&attribute_licence=1+Year' ),
			array( __( '3 years', 'blueprint-syndicate-metro-driver' ), '$599', __( 'once, does not renew by itself', 'blueprint-syndicate-metro-driver' ), 'add-to-cart=2151&variation_id=2153&attribute_licence=3+Years' ),
			array( __( 'Lifetime', 'blueprint-syndicate-metro-driver' ), '$999', __( 'once, never expires', 'blueprint-syndicate-metro-driver' ), 'add-to-cart=2151&variation_id=2154&attribute_licence=Lifetime' ),
		);
		$adds = array(
			__( 'Metro Driver phone app for drivers (iPhone and Android) with push alerts', 'blueprint-syndicate-metro-driver' ),
			__( 'Live GPS on the dispatch map', 'blueprint-syndicate-metro-driver' ),
			__( 'Route planning: nearest stop first, with delivery times', 'blueprint-syndicate-metro-driver' ),
			__( 'Delivery time and "driver is close" texts and emails for customers', 'blueprint-syndicate-metro-driver' ),
			__( 'Time clock, schedules and payroll', 'blueprint-syndicate-metro-driver' ),
			__( 'Cash turn-in and safe counts', 'blueprint-syndicate-metro-driver' ),
			__( 'Connect ChatGPT or Claude to ask about drivers, pay and cash', 'blueprint-syndicate-metro-driver' ),
		);
		echo '<h2>' . esc_html__( 'Metro Driver Pro', 'blueprint-syndicate-metro-driver' ) . '</h2><p>' . esc_html__( 'A separate add-on that runs next to this plugin, with the same data. Nothing here changes or is deleted when you add it.', 'blueprint-syndicate-metro-driver' ) . '</p><ul style="list-style:disc;padding-left:20px">';
		foreach ( $adds as $a ) {
			echo '<li>' . esc_html( $a ) . '</li>';
		}
		echo '</ul><p><strong>' . esc_html__( 'One licence covers one store on one site. Every plan includes every Pro feature.', 'blueprint-syndicate-metro-driver' ) . '</strong></p>';
		echo '<table class="widefat striped" style="max-width:640px"><tbody>';
		foreach ( $plans as $p ) {
			echo '<tr><td><strong>' . esc_html( $p[0] ) . '</strong></td><td><strong>' . esc_html( $p[1] ) . '</strong> ' . esc_html( $p[2] ) . '</td><td><a class="button button-primary" href="' . esc_url( self::buy_url( $p[3] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Buy', 'blueprint-syndicate-metro-driver' ) . ' ' . esc_html( $p[0] ) . '</a></td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html__( 'Payment cancelled within 48 hours: full refund. No refunds after that.', 'blueprint-syndicate-metro-driver' ) . ' <a href="' . esc_url( self::pro_url() ) . '" target="_blank" rel="noopener">' . esc_html__( 'Full details', 'blueprint-syndicate-metro-driver' ) . '</a></p>';
		echo '<h2>' . esc_html__( 'After you buy', 'blueprint-syndicate-metro-driver' ) . '</h2><ol>'
			. '<li>' . esc_html__( 'Your licence key comes by email and is in your account.', 'blueprint-syndicate-metro-driver' ) . '</li>'
			. '<li><a href="' . esc_url( self::SHOP . 'my-account/downloads/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Download the Metro Driver Pro zip', 'blueprint-syndicate-metro-driver' ) . '</a></li>'
			. '<li><a href="' . esc_url( admin_url( 'plugin-install.php?tab=upload' ) ) . '">' . esc_html__( 'Upload it here and activate it', 'blueprint-syndicate-metro-driver' ) . '</a></li>'
			. '<li>' . esc_html__( 'Paste the key on Metro Driver > Licence. Pro switches on right away.', 'blueprint-syndicate-metro-driver' ) . '</li></ol>';
	}

	/** Free version only: the one upgrade box, at the top of the plugin's own settings page, until the person closes it. */
	public static function free_box() {
		if ( defined( 'MDRV_PRO_VERSION' ) || get_user_meta( get_current_user_id(), self::BOX_META, true ) ) {
			return; // The Pro add-on has its own Pro tab.
		}
		$close = wp_nonce_url( admin_url( 'admin-post.php?action=mdrv_dismiss_pro_box' ), 'mdrv_dismiss_pro_box' );
		echo '<div class="notice notice-info inline mdrv-upgrade"><p><strong>' . esc_html__( 'Metro Driver Pro', 'blueprint-syndicate-metro-driver' ) . ':</strong> '
			. esc_html__( 'a phone app for drivers, route planning and delivery times, time clock and payroll, cash turn-in and customer texts. It is a separate add-on that runs next to this plugin, with the same data.', 'blueprint-syndicate-metro-driver' )
			. ' <a href="' . esc_url( Mdrv_Admin::url( 'get_pro' ) ) . '">' . esc_html__( 'See plans and prices', 'blueprint-syndicate-metro-driver' ) . '</a>'
			. ' | <a href="' . esc_url( $close ) . '">' . esc_html__( 'Dismiss', 'blueprint-syndicate-metro-driver' ) . '</a></p></div>';
	}

	/** Free version only: one plain line on the plugin's own screens saying what Pro adds there. No box, no nag. */
	public static function pro_hint( $text ) {
		if ( self::is_pro() ) {
			return;
		}
		echo '<p class="description mdrv-pro-hint">' . esc_html( $text ) . ' <a href="' . esc_url( Mdrv_Admin::url( 'get_pro' ) ) . '">' . esc_html__( 'Get Pro', 'blueprint-syndicate-metro-driver' ) . '</a></p>';
	}

	public static function dismiss_box() {
		check_admin_referer( 'mdrv_dismiss_pro_box' );
		if ( ! current_user_can( Mdrv_Caps::SETTINGS ) ) {
			wp_die( '', 403 );
		}
		update_user_meta( get_current_user_id(), self::BOX_META, 1 );
		wp_safe_redirect( Mdrv_Admin::url() );
		exit;
	}

}
