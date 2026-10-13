<?php
/**
 * Payment Reminder Email Class
 *
 * @package Deposet
 */

namespace Deposet\Emails;

defined( 'ABSPATH' ) || exit;

/**
 * PaymentReminder class.
 */
class PaymentReminder extends \WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'deposet_payment_reminder';
		$this->title          = __( 'Payment Reminder', 'deposet' );
		$this->description    = __( 'This email is sent to customers as a reminder to pay their remaining balance.', 'deposet' );
		$this->customer_email = true;

		$this->template_html  = 'emails/payment-reminder.php';
		$this->template_plain = 'emails/plain/payment-reminder.php';

		// Triggers for this email.
		add_action( 'deposet_send_payment_reminder_email', array( $this, 'trigger' ), 10, 1 );

		// Call parent constructor.
		parent::__construct();
		$this->template_base = DEPOSET_PLUGIN_DIR . 'templates/';
	}

	/**
	 * Trigger the sending of this email.
	 *
	 * @param int $order_id Order ID.
	 */
	public function trigger( $order_id ) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$this->object = $order;
		$this->placeholders['{order_date}'] = wc_format_datetime( $this->object->get_date_created() );
		$this->placeholders['{order_number}'] = $this->object->get_order_number();
		$this->placeholders['{site_title}'] = get_bloginfo( 'name' );

		// Add payment link. A parent order cannot be paid once its deposit is in,
		// so send the customer to its first unpaid payment order instead.
		$payable_order = $this->object;

		if ( 'deposet_payment' !== $this->object->get_type() ) {
			$unpaid = wc_get_orders( array(
				'parent' => $this->object->get_id(),
				'type'   => 'deposet_payment',
				'status' => array( 'pending', 'failed', 'on-hold' ),
				'limit'  => 1,
			) );

			if ( ! empty( $unpaid ) ) {
				$payable_order = $unpaid[0];
			}
		}

		$payment_link_text = __( 'Pay Now', 'deposet' );
		$this->placeholders['{payment_link}'] = '<a href="' . esc_url( $payable_order->get_checkout_payment_url() ) . '">' . $payment_link_text . '</a>';

		// Add remaining amount
		$remaining_amount = $this->object->get_meta( '_deposet_total_remaining', true );
		$this->placeholders['{remaining_amount}'] = wc_price( $remaining_amount, array( 'currency' => $this->object->get_currency() ) );

		$this->recipient = $this->object->get_billing_email();

		if ( ! $this->is_enabled() || ! $this->get_recipient() ) {
			return;
		}

		$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
	}

	/**
	 * Get content html.
	 *
	 * @return string
	 */
	public function get_content_html() {
		ob_start();
		wc_get_template(
			$this->template_html,
			array(
				'order'             => $this->object,
				'email_heading'     => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'email_text'        => $this->get_email_text(),
				'payment_text'      => $this->get_payment_text(),
				'plain_text'        => false,
				'sent_to_admin'     => false,
				'email'             => $this,
			),
			'',
			$this->template_base
		);
		return ob_get_clean();
	}

	/**
	 * Get content plain.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		ob_start();
		wc_get_template(
			$this->template_plain,
			array(
				'order'             => $this->object,
				'email_heading'     => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'email_text'        => $this->get_email_text(),
				'payment_text'      => $this->get_payment_text(),
				'plain_text'        => true,
				'sent_to_admin'     => false,
				'email'             => $this,
			),
			'',
			$this->template_base
		);
		return ob_get_clean();
	}

	/**
	 * Get email text.
	 *
	 * @return string
	 */
	public function get_email_text() {
		$text = $this->get_option( 'email_text', $this->get_default_email_text() );
		return $this->format_string( $text );
	}

	/**
	 * Get payment text.
	 *
	 * @return string
	 */
	public function get_payment_text() {
		$text = $this->get_option( 'payment_text', $this->get_default_payment_text() );
		return $this->format_string( $text );
	}

	/**
	 * Get default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Payment Reminder', 'deposet' );
	}

	/**
	 * Get default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'Payment Reminder - Order #{order_number}', 'deposet' );
	}

	/**
	 * Get default email text.
	 *
	 * @return string
	 */
	public function get_default_email_text() {
		return __( 'This is a friendly reminder that you have a remaining balance of {remaining_amount} for your order #{order_number}.', 'deposet' );
	}

	/**
	 * Get default payment text.
	 *
	 * @return string
	 */
	public function get_default_payment_text() {
		return __( 'Please complete your payment by clicking the following link: {payment_link}', 'deposet' );
	}

	/**
	 * Initialize form fields.
	 */
	public function init_form_fields() {
		/* translators: %s: Available placeholders list */
		$placeholder_text = sprintf(
			/* translators: %s: Available placeholders list */
			wp_kses( __( 'Available placeholders: %s', 'deposet' ), array( 'code' => array() ) ),
			'<code>' . esc_html( implode( ', ', array_keys( $this->placeholders ) ) ) . '</code>'
		);

		$this->form_fields = array(
			'enabled' => array(
				'title'   => __( 'Enable/Disable', 'deposet' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable this email notification', 'deposet' ),
				'default' => 'yes',
			),
			'subject' => array(
				'title'       => __( 'Subject', 'deposet' ),
				'type'        => 'text',
				'description' => $placeholder_text,
				'placeholder' => $this->get_default_subject(),
				'default'     => $this->get_default_subject(),
			),
			'heading' => array(
				'title'       => __( 'Email Heading', 'deposet' ),
				'type'        => 'text',
				/* translators: %s: Placeholder text */
				'description' => sprintf( wp_kses( __( 'Main heading contained within the email. <code>%s</code>.', 'deposet' ), array( 'code' => array() ) ), $placeholder_text ),
				'placeholder' => $this->get_default_heading(),
				'default'     => $this->get_default_heading(),
			),
			'email_text' => array(
				'title'       => __( 'Email Text', 'deposet' ),
				'type'        => 'textarea',
				'placeholder' => $this->get_default_email_text(),
				'default'     => $this->get_default_email_text(),
				'css'         => 'width:400px; height: 50px;',
			),
			'payment_text' => array(
				'title'       => __( 'Payment Text', 'deposet' ),
				'type'        => 'textarea',
				'description' => __( 'Text that appears with payment link', 'deposet' ) . ' ' . $placeholder_text,
				'placeholder' => $this->get_default_payment_text(),
				'default'     => $this->get_default_payment_text(),
				'css'         => 'width:400px; height: 50px;',
			),
			'additional_content' => array(
				'title'       => __( 'Additional Content', 'deposet' ),
				'type'        => 'textarea',
				'description' => __( 'Text to appear below the main email content.', 'deposet' ) . ' ' . $placeholder_text,
				'placeholder' => __( 'N/A', 'deposet' ),
				'default'     => $this->get_default_additional_content(),
				'css'         => 'width:400px; height: 50px;',
			),
			'email_type' => array(
				'title'   => __( 'Email Type', 'deposet' ),
				'type'    => 'select',
				'default' => 'html',
				'class'   => 'email_type',
				'options' => array(
					'plain'     => __( 'Plain Text', 'deposet' ),
					'html'      => __( 'HTML', 'deposet' ),
					'multipart' => __( 'Multipart', 'deposet' ),
				),
			),
		);
	}
}