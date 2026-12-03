<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * Wires core services together. Modules hook `mdrv_loaded` (fires on plugins_loaded 20).
 */

defined( 'ABSPATH' ) || exit;

final class Mdrv_Bootstrap {

	public static function init() {
		Mdrv_Schema::register_core_tables();
		self::register_core_settings();
		Mdrv_Caps::init();
		Mdrv_Cron::init();
		Mdrv_Rest::init();
		Mdrv_Admin::init();
		Mdrv_Migration_Admin::init();
		Mdrv_Privacy::init();

		add_action( 'mdrv_migrate_continue', array( 'Mdrv_Migrator', 'cron_continue' ) );

		add_action( 'init', array( 'Mdrv_Schema', 'maybe_upgrade' ), 5 );
		add_action( 'plugins_loaded', array( __CLASS__, 'loaded' ), 20 );
		add_action( 'before_woocommerce_init', array( __CLASS__, 'declare_hpos' ) );

		do_action( 'mdrv_core_ready' ); // Every core class and module is loaded and registered: add-ons boot here.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Mdrv_Migration_Cli::register();
		}
	}

	public static function loaded() {
		do_action( 'mdrv_loaded' );
	}

	public static function declare_hpos() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MDRV_FILE, true );
		}
	}

	private static function register_core_settings() {
		Mdrv_Settings::register_section( 'general', 'General', array(
			'status_ready'     => array( 'label' => 'Ready-to-claim order status (slug, no wc- prefix)', 'type' => 'text', 'default' => 'processing' ),
			'status_assigned'  => array( 'label' => 'Assigned status', 'type' => 'text', 'default' => 'driver-assigned' ),
			'status_out'       => array( 'label' => 'Out for delivery status', 'type' => 'text', 'default' => 'out-for-delivery' ),
			'status_delivered' => array( 'label' => 'Delivered status', 'type' => 'text', 'default' => 'completed' ),
			'status_failed'    => array( 'label' => 'Failed delivery status', 'type' => 'text', 'default' => 'failed-delivery' ),
			'portal_slug'      => array( 'label' => 'Driver portal page slug', 'type' => 'text', 'format' => 'slug', 'default' => 'driver' ),
			'tracking_slug'    => array( 'label' => 'Customer tracking page slug', 'type' => 'text', 'format' => 'slug', 'default' => 'tracking' ),
			'link_prefix'      => array( 'label' => 'Short link prefix', 'type' => 'text', 'format' => 'slug', 'default' => 't' ),
			'dispatch_phone'   => array( 'label' => 'Dispatch phone', 'type' => 'text', 'format' => 'phone', 'default' => '' ),
			'brand_title'      => array( 'label' => 'Portal title', 'type' => 'text', 'format' => 'text', 'max' => 80, 'default' => '' ),
			'brand_subtitle'   => array( 'label' => 'Portal subtitle', 'type' => 'text', 'format' => 'text', 'max' => 160, 'default' => '' ),
			'brand_logo_id'    => array( 'label' => 'Logo (media id)', 'type' => 'number', 'default' => 0, 'min' => 0 ),
			'brand_background' => array( 'label' => 'Background colour', 'type' => 'text', 'format' => 'color', 'default' => '' ),
			'brand_text_color' => array( 'label' => 'Text colour', 'type' => 'text', 'format' => 'color', 'default' => '' ),
			'brand_button_bg'  => array( 'label' => 'Button colour', 'type' => 'text', 'format' => 'color', 'default' => '' ),
			'brand_button_color' => array( 'label' => 'Button text colour', 'type' => 'text', 'format' => 'color', 'default' => '' ),
			'portal_theme'     => array( 'label' => 'Portal default theme', 'type' => 'select', 'options' => array( 'dark' => 'Dark', 'light' => 'Light' ), 'default' => 'dark' ),
			'distance_unit'    => array( 'label' => 'Distance units (shown to staff and customers)', 'type' => 'select', 'options' => array( '' => 'From the store country (miles in the US, UK, Liberia, Myanmar; km elsewhere)', 'mi' => 'Miles', 'km' => 'Kilometres' ), 'default' => '' ),
		), array( 'order' => 10 ) );

		Mdrv_Settings::register_section( 'drivers', 'Drivers', array(
			'self_claim'    => array( 'label' => 'Drivers can claim orders', 'type' => 'checkbox', 'default' => 1 ),
			'show_waiting_orders' => array( 'label' => 'Drivers can see orders waiting at dispatch', 'type' => 'checkbox', 'default' => 1, 'help' => 'Off: drivers do not see waiting orders or how many there are, and they cannot claim, because the waiting list is the only way to claim. Dispatch assigns every order. Their own assigned orders always show.' ),
			'claim_limit'   => array( 'label' => 'Max orders held (0 = no limit)', 'type' => 'number', 'default' => 0, 'min' => 0 ),
			'claim_map'     => array( 'label' => 'Show map on the claim screen', 'type' => 'checkbox', 'default' => 0 ),
			'show_customer' => array( 'label' => 'Show customer contact', 'type' => 'checkbox', 'default' => 1 ),
			'show_products' => array( 'label' => 'Show products', 'type' => 'checkbox', 'default' => 1 ),
			'show_prices'   => array( 'label' => 'Show prices', 'type' => 'checkbox', 'default' => 0 ),
			'show_billing'  => array( 'label' => 'Show billing address', 'type' => 'checkbox', 'default' => 0 ),
			'failed_reasons' => array( 'label' => 'Not delivered reasons (one per line, max 5)', 'type' => 'list', 'default' => array( 'No answer', 'Wrong address', 'Customer refused' ) ), // A new store can mark not delivered out of the box.
			'nav_app'       => array( 'label' => 'Default navigation app', 'type' => 'select', 'options' => array( 'google_maps' => 'Google Maps', 'waze' => 'Waze' ), 'default' => 'google_maps' ),
			'paid_statuses' => array( 'label' => 'Paid-like order statuses (one per line)', 'type' => 'list', 'default' => array( 'processing', 'completed' ) ),
			'shared_logins' => array( 'label' => 'Shared device logins (user ids, one per line)', 'type' => 'list', 'value_type' => 'int', 'default' => array() ),
		), array( 'order' => 20 ) );

		Mdrv_Settings::register_section( 'modules', 'Modules', array(
			'delete_data_on_uninstall' => array( 'label' => 'Delete ALL Metro Driver data when the plugin is deleted (tables, settings, user and order data, roles). Off keeps your records.', 'type' => 'checkbox', 'default' => 0 ),
		), array( 'order' => 70 ) );

		Mdrv_Features::init(); // The free version's one upgrade box (Dismiss link).
		Mdrv_Drivers::init();  // Drivers list tab.
	}
}
