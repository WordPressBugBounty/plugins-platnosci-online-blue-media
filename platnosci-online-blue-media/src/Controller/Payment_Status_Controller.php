<?php

namespace Ilabs\BM_Woocommerce\Controller;

defined( 'ABSPATH' ) || exit;

use Exception;
use Ilabs\BM_Woocommerce\Controller\Model\Payment_Status_Response_Value_Object;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;
class Payment_Status_Controller extends Abstract_Controller implements Controller_Interface {

	const ACTION_NAME = 'payment_get_status';

	const NONCE_ACTION = 'bluemedia_payment';

	/**
	 * WooCommerce session key holding this checkout's status-poll token.
	 *
	 * @see self::get_session_token()
	 */
	const SESSION_TOKEN_KEY = 'bm_payment_status_token';

	public function execute_request() {
		$order_id = WC()->session->get( 'bm_wc_order_id' );
		// Cast, because WC_Session::get() answers null for a key that was never set and
		// send_response() below takes a non-nullable string: an absent key used to make
		// this endpoint fatal with a TypeError, which the checkout saw as a 500 and
		// reported as a failed payment. Gateway::process_payment() normally seeds the key
		// with '' before polling starts, so this only bites when the session is not what
		// we expect -- exactly when the poll must stay harmless.
		$transaction_start_error = (string) WC()->session->get( 'bm_continue_transaction_start_error', '' );

		if ( empty( $order_id ) ) {
			blue_media()->get_woocommerce_logger()->log_error(
				sprintf( '[Payment_Status_Controller] [order_id is empty]'
				) );

			return;
		}

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		$token = isset( $_POST['status_token'] ) ? sanitize_text_field( wp_unslash( $_POST['status_token'] ) ) : '';

		// Two independent proofs that this poll belongs to the checkout that started the
		// payment, and either one is enough.
		//
		// The nonce alone was not: wp_verify_nonce() binds it to the CURRENT user id and
		// WP session token, while the nonce itself is minted when the payment form is
		// rendered. Creating an account at checkout (or logging in mid-order) changes the
		// identity between those two moments and invalidates every nonce already on the
		// page -- a completely normal purchase, not an attack (AP-192).
		//
		// The session token is not bound to the user id, and WooCommerce migrates the
		// whole guest session onto the user session on login
		// (WC_Session_Handler::migrate_guest_session_to_user_session()), so it survives
		// exactly the event that kills the nonce. It is random, per-session and never
		// leaves this shop's own checkout, so it is CSRF protection of the same kind:
		// an attacker on another origin cannot read it, and cannot read this response
		// either.
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) && ! self::verify_session_token( $token ) ) {
			blue_media()->get_woocommerce_logger()->log_error(
				sprintf( '[Payment_Status_Controller] [request verification failed]  [order_id: %s]',
					wp_json_encode( $order_id )
				) );

			// NOT STATUS_ERROR: an unverifiable request tells us nothing about the
			// payment, and claiming otherwise is what put "Payment failed" in front of
			// customers whose payment was going through normally. The client shows this
			// neutrally and moves on to the order-received page, which reports the real,
			// ITN-decided status.
			$this->send_response(
				Payment_Status_Response_Value_Object::STATUS_UNKNOWN,
				Payment_Status_Response_Value_Object::get_unknown_status_message(),
				WC()->session->get( 'bm_original_order_received_url' ),
				null
			);
			return;
		}

		if ( '' !== $transaction_start_error ) {
			blue_media()->get_woocommerce_logger()->log_error(
				sprintf( '[Payment_Status_Controller] [transaction_start_error: %s]  [order_id: %s]',
					wp_json_encode( $transaction_start_error ),
					wp_json_encode( $order_id )
				) );

			$this->send_response(
				Payment_Status_Response_Value_Object::STATUS_ERROR,
				$transaction_start_error,
				WC()->session->get( 'bm_original_order_received_url' ),
				null
			);
		}

		$order      = wc_get_order( $order_id );
		$itn_status = (string) $order->get_meta( 'bm_order_itn_status' );

		$continue_transaction_redirect_url = WC()->session->get( 'bm_continue_transaction_redirect_url' );

		if ( ! wc_is_valid_url( $continue_transaction_redirect_url ) ) {
			$continue_transaction_redirect_url = null;
		}

		switch ( $itn_status ) {
			case Blue_Media_Gateway::ITN_SUCCESS_STATUS_ID:
				$status = Payment_Status_Response_Value_Object::STATUS_SUCCESS;
				break;

			case Blue_Media_Gateway::ITN_PENDING_STATUS_ID:
				$status = Payment_Status_Response_Value_Object::STATUS_CHECK_DEVICE;
				break;

			case Blue_Media_Gateway::ITN_FAILURE_STATUS_ID:
				$status = Payment_Status_Response_Value_Object::STATUS_ERROR;
				break;

			default:
				$status = Payment_Status_Response_Value_Object::STATUS_WAIT;
		}

		$this->send_response( $status,
			Payment_Status_Response_Value_Object::get_message_by_itn_status_id( $itn_status ),
			WC()->session->get( 'bm_original_order_received_url' ),
			$continue_transaction_redirect_url
		);
	}

	public function handle() {
		add_action( $this->get_ajax_action_name( self::ACTION_NAME ),
			function () {
				$this->execute_request();
			} );

		add_action( $this->get_ajax_action_name_nopriv( self::ACTION_NAME ),
			function () {
				$this->execute_request();
			} );
	}

	/**
	 * This checkout's status-poll token, minted once per WooCommerce session.
	 *
	 * Printed next to the nonce by every surface that polls this endpoint (the classic
	 * BLIK templates and the block checkout's script data). Returns an empty string
	 * when there is no session to mint it in (admin, block editor preview); callers
	 * simply send nothing and fall back to the nonce.
	 *
	 * @return string
	 */
	public static function get_session_token(): string {
		if ( ! function_exists( 'WC' ) || ! isset( WC()->session ) || ! WC()->session ) {
			return '';
		}

		$token = (string) WC()->session->get( self::SESSION_TOKEN_KEY, '' );

		if ( '' === $token ) {
			$token = wp_generate_password( 43, false, false );
			WC()->session->set( self::SESSION_TOKEN_KEY, $token );
		}

		return $token;
	}

	/**
	 * Constant-time comparison of a posted token against this session's own.
	 *
	 * @param string $token Token as posted by the checkout.
	 *
	 * @return bool
	 */
	private static function verify_session_token( string $token ): bool {
		if ( '' === $token || ! function_exists( 'WC' ) || ! isset( WC()->session ) || ! WC()->session ) {
			return false;
		}

		$expected = (string) WC()->session->get( self::SESSION_TOKEN_KEY, '' );

		return '' !== $expected && hash_equals( $expected, $token );
	}
}
