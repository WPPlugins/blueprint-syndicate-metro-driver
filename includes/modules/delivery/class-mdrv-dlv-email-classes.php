<?php
/**
 * Metro Driver. Copyright (c) 2026 WFV LLC. Licensed under the GNU General Public License v2 or later.
 *
 * WC_Email subclasses, loaded by Mdrv_Dlv_Emails::register once WooCommerce's mailer exists.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

abstract class Mdrv_Email_Base extends WC_Email {
	protected $default_subject = ''; protected $default_heading = '';

	public function get_default_subject() { return $this->default_subject; }
	public function get_default_heading() { return $this->default_heading; }

	public function init_form_fields() {
		$this->form_fields = array(
			'enabled' => array( 'title' => 'Enable/Disable', 'type' => 'checkbox', 'label' => 'Enable this email', 'default' => 'yes' ),
			'subject' => array( 'title' => 'Subject', 'type' => 'text', 'desc_tip' => true, 'description' => 'Placeholders: {order_number}, {site_title}', 'placeholder' => $this->default_subject, 'default' => '' ),
			'heading' => array( 'title' => 'Email heading', 'type' => 'text', 'placeholder' => $this->default_heading, 'default' => '' ),
			'email_type' => array( 'title' => 'Email type', 'type' => 'select', 'default' => 'html', 'class' => 'email_type wc-enhanced-select', 'options' => $this->get_email_type_options() ),
		);
	}

	public function trigger( $order ) {
		$this->setup_locale();
		$this->object = $order;
		$this->placeholders['{order_number}'] = $order->get_order_number();
		$this->pick_recipient( $order );
		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
		$this->restore_locale();
	}

	protected function pick_recipient( $order ) { $this->recipient = $order->get_billing_email(); }

	/** @return array Paragraphs. A 'track' key holds the label of the tracking link. */
	abstract protected function lines();

	public function get_content_html() {
		$order = $this->object;
		ob_start();
		do_action( 'woocommerce_email_header', $this->get_heading(), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hooks
		foreach ( $this->lines() as $k => $line ) {
			if ( 'track' === $k ) {
				printf( '<p><a href="%s"><strong>%s</strong></a></p>', esc_url( Mdrv_Dlv_Customer::tracking_url( $order ) ), esc_html( $line ) );
			} else {
				echo '<p>' . esc_html( $line ) . '</p>';
			}
		}
		do_action( 'woocommerce_email_order_details', $order, ! $this->customer_email, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hooks
		do_action( 'woocommerce_email_customer_details', $order, ! $this->customer_email, false, $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hooks
		do_action( 'woocommerce_email_footer', $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce email template hooks
		return (string) ob_get_clean();
	}

	public function get_content_plain() {
		$out = '';
		foreach ( $this->lines() as $k => $line ) { $out .= ( 'track' === $k ? $line . ': ' . Mdrv_Dlv_Customer::tracking_url( $this->object ) : $line ) . "\n\n"; }
		return $out;
	}
}

class Mdrv_Email_Out extends Mdrv_Email_Base {
	public function __construct() {
		$this->id = 'mdrv_out_for_delivery'; $this->customer_email = true; $this->title = 'Metro Driver: out for delivery';
		$this->description = 'Sent to the customer when an order goes out for delivery, with the tracking link.';
		$this->default_subject = 'Track your driver for {site_title} order: {order_number}'; $this->default_heading = 'Your order is now out for delivery!';
		$this->placeholders = array( '{order_number}' => '' );
		parent::__construct();
	}
	protected function lines() { return Mdrv_Dlv_Emails::lines( 'out', $this->object ); }
}

class Mdrv_Email_Start extends Mdrv_Email_Base {
	public function __construct() {
		$this->id = 'mdrv_start_delivery'; $this->customer_email = true; $this->title = 'Metro Driver: driver on the way';
		$this->description = 'Sent to the customer when the driver taps Start for their stop.';
		$this->default_subject = 'Your {site_title} order will be there soon!'; $this->default_heading = 'Your driver is on the way straight to you now!';
		$this->placeholders = array( '{order_number}' => '' );
		parent::__construct();
	}
	protected function lines() { return Mdrv_Dlv_Emails::lines( 'start', $this->object ); }
}

class Mdrv_Email_Failed extends Mdrv_Email_Base {
	public function __construct() {
		$this->id = 'mdrv_failed_delivery'; $this->title = 'Metro Driver: delivery failed (admin)';
		$this->description = 'Sent to the store when an order is marked not delivered.';
		$this->default_subject = 'Delivery failed for order #{order_number}'; $this->default_heading = 'Failed Delivery';
		$this->placeholders = array( '{order_number}' => '' );
		parent::__construct();
	}
	public function init_form_fields() {
		parent::init_form_fields();
		$this->form_fields = array( 'recipient' => array( 'title' => 'Recipient(s)', 'type' => 'text', 'description' => 'Comma separated. Blank = the store admin email.', 'placeholder' => '', 'default' => '' ) ) + $this->form_fields;
	}
	protected function pick_recipient( $order ) { $r = trim( (string) $this->get_option( 'recipient', '' ) ); $this->recipient = '' !== $r ? $r : (string) get_option( 'admin_email' ); }
	protected function lines() { return Mdrv_Dlv_Emails::admin_lines( $this->object ); }
}
