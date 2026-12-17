<?php

namespace Ilabs\BM_Woocommerce\Controller\Model;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;
use Ilabs\BM_Woocommerce\Utilities\Test_Connection\Response_Interface;

class Payment_Status_Response_Value_Object implements Response_Interface {

	const STATUS_SUCCESS = 'payment_success';

	const STATUS_ERROR = 'error';

	const STATUS_CHECK_DEVICE = 'check_device';

	const STATUS_WAIT = 'wait';

	/**
	 * The request could not be verified, so this endpoint simply does not know what
	 * happened to the payment.
	 *
	 * Deliberately NOT self::STATUS_ERROR. A failed verification says something about
	 * the REQUEST, not about the payment -- the payment's outcome is decided solely by
	 * the ITN from Autopay. Answering such a request with STATUS_ERROR made both
	 * checkouts render "Payment failed" over a payment that was being confirmed
	 * normally (AP-192).
	 *
	 * Clients must treat it as "status unknown": show it in the neutral/process style,
	 * never as a failure, and hand the customer over to the order-received page, which
	 * is the authority on the real status.
	 */
	const STATUS_UNKNOWN = 'status_unknown';

	/**
	 * @var string
	 */
	private $status;

	/**
	 * @var string
	 */
	private $message;

	/**
	 * @var string | null
	 */
	private $order_received_url;

	/**
	 * @var string
	 */
	private $continue_transaction_redirect_url;

	protected string $stage_name = '';


	/**
	 * @param string      $status
	 * @param string      $message
	 * @param string|null $order_received_url
	 * @param string|null $continue_transaction_redirect_url
	 */
	public function __construct(
		string $status,
		string $message,
		?string $order_received_url,
		?string $continue_transaction_redirect_url
	) {
		$this->status                            = $status;
		$this->message                           = $message;
		$this->order_received_url                = $order_received_url;
		$this->continue_transaction_redirect_url = $continue_transaction_redirect_url;
	}


	/**
	 * @return string
	 */
	public function get_status(): string {
		return $this->status;
	}

	/**
	 * @return string
	 */
	public function get_stage_name(): string {
		return $this->stage_name;
	}

	/**
	 * @return string
	 */
	public function get_message(): string {
		return $this->message;
	}

	/**
	 * @return string|null
	 */
	public function get_order_received_url(): ?string {
		return $this->order_received_url;
	}

	/**
	 * @return string|null
	 */
	public function get_continue_transaction_redirect_url(): ?string {
		return $this->continue_transaction_redirect_url;
	}

	public function to_array(): array {
		return [
			'status'                            => $this->status,
			'message'                           => $this->message,
			'order_received_url'                => $this->order_received_url,
			'continue_transaction_redirect_url' => (string) $this->continue_transaction_redirect_url,
		];
	}

	/**
	 * Message for {@see self::STATUS_UNKNOWN}.
	 *
	 * Same msgid as the `default:` arm of get_message_by_itn_status_id() below -- it is
	 * already translated in every locale this plugin ships, and it is accurate here:
	 * the confirmation is exactly what is still missing when a request cannot be
	 * verified.
	 *
	 * @return string
	 */
	public static function get_unknown_status_message(): string {
		return __( 'Waiting for transaction confirmation.',
			'platnosci-online-blue-media' );
	}

	public static function get_message_by_itn_status_id( string $itn_status_id ): string {
		switch ( $itn_status_id ) {
			case Blue_Media_Gateway::ITN_SUCCESS_STATUS_ID:
				return __( 'Payment successful.',
					'platnosci-online-blue-media' );

			case Blue_Media_Gateway::ITN_PENDING_STATUS_ID:
				return __( 'Check your device.',
					'platnosci-online-blue-media' );

			case Blue_Media_Gateway::ITN_FAILURE_STATUS_ID:
				return __( 'Payment failed.',
					'platnosci-online-blue-media' );

			default:
				return __( 'Waiting for transaction confirmation.',
					'platnosci-online-blue-media' );
		}
	}
}
