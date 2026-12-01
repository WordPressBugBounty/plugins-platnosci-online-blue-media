<?php

namespace Ilabs\BM_Woocommerce\Gateway\Hooks;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Session_Bridge;

class Payment_On_Account_Page {

	public function init() {

		add_action( 'wp', function () {
			if ( ! is_wc_endpoint_url( 'order-pay' ) ) {
				return;
			}

			$this->payment_on_account_page_stage_1();

			if ( ! isset( $_POST['autopay_checkout_on_account_page'] ) ) {
				return;
			}

			$nonce = sanitize_text_field( wp_unslash( $_POST['woocommerce-pay-nonce'] ?? '' ) );
			if ( ! wp_verify_nonce( $nonce, 'woocommerce-pay' ) ) {
				return;
			}

			$this->payment_on_account_page_stage_2();
		}, 10 );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing flag; stage 3 is protected by HMAC signature verification via verify_signature().
		if ( isset( $_GET['autopay_payment_on_account_page'] )
		     // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing flag; stage 3 is protected by HMAC signature verification via verify_signature().
			&& '1' === sanitize_key( wp_unslash( $_GET['autopay_payment_on_account_page'] ) ) ) {
			$this->payment_on_account_page_stage_3();
		}
	}

	private function payment_on_account_page() {
	}

	private function payment_on_account_page_stage_2() {
		blue_media()
			->get_woocommerce_logger()
			->log_debug( '[payment_on_account_page_stage_2]' );

		add_filter( 'autopay_payment_on_account_page',
			function ( bool $return ) {
				return true;
			} );
	}

	private function payment_on_account_page_stage_3() {
		blue_media()
			->get_woocommerce_logger()
			->log_debug( '[payment_on_account_page_stage_3]' );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC signature in $_GET['sig'] is verified via verify_signature() before any state change occurs.
		if ( empty( $_GET['sig'] ) || empty( $_GET['order_id'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC signature verified via verify_signature() on the line below before any state changes occur.
		$signature = sanitize_key( wp_unslash( $_GET['sig'] ?? '' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC signature verified via verify_signature() on the line below before any state changes occur.
		$order_id = absint( wp_unslash( $_GET['order_id'] ?? '0' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Expiry is an input to the HMAC below, so tampering with it invalidates the signature.
		$expires_at = absint( wp_unslash( $_GET['exp'] ?? '0' ) );

		if ( 64 !== strlen( $signature ) || ! ctype_xdigit( $signature ) ) {
			return;
		}

		if ( $expires_at <= 0 || $expires_at < time() ) {
			blue_media()
				->get_woocommerce_logger()
				->log_error( '[payment_on_account_page_stage_3] [refused: signature expired or missing exp]' );

			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		// Verify AFTER loading the order: the order_key is part of the signed payload, so
		// the signature is bound to this specific order and cannot be replayed onto another.
		if ( ! self::verify_signature( $signature, $order, $expires_at ) ) {
			blue_media()
				->get_woocommerce_logger()
				->log_error( '[payment_on_account_page_stage_3] [refused: signature mismatch]' );

			return;
		}

		$order_params_recovered = $order->get_meta( 'bm_order_payment_params' );

		if ( empty( $order_params_recovered ) ) {
			return;
		}

		blue_media()
			->get_woocommerce_logger()
			->log_debug( sprintf( '[payment_on_account_page_stage_3] [OrderId: %s] [order_params_recovered: found]',
					$order_id,
				)
			);

		if ( ! is_object( WC()->session ) ) {
			WC()->initialize_session();
		}

		WC()->session->set( 'bm_order_payment_params',
			$order_params_recovered );
		Session_Bridge::save();

		$order->delete_meta_data( 'bm_order_payment_params' );
		$order->save_meta_data();

		add_filter( 'autopay_filter_can_redirect_to_payment_gateway',
			static function ( bool $return ): bool {
				return true;
			} );
	}

	private function payment_on_account_page_stage_1() {
		blue_media()
			->get_woocommerce_logger()
			->log_debug( '[payment_on_account_page_stage_1]' );

		add_action( 'autopay_after_payment_field', function () {
			echo "<input type='hidden' name='autopay_checkout_on_account_page'  value='1' />";
		} );
	}

	/**
	 * How long a stage-3 resume link stays valid. These links are consumed within
	 * minutes of starting a payment (they ARE the return URL handed to Autopay), so a
	 * day is generous; what matters is that they stop being valid bearer tokens
	 * forever.
	 */
	private const SIGNATURE_TTL = DAY_IN_SECONDS;

	/**
	 * Compute the stage-3 signature.
	 *
	 * Signs order id + order_key + expiry, not just the order id:
	 *
	 * - the order_key binds the signature to one specific order AND makes it
	 *   unguessable even to someone who can enumerate order ids;
	 * - the expiry stops the link from being a permanent bearer token, which matters
	 *   because this URL travels to Autopay and into browser history/Referer.
	 *
	 * @param \WC_Order $order      Order the link is for.
	 * @param int       $expires_at Unix timestamp after which the link is refused.
	 *
	 * @return string 64-char hex HMAC.
	 */
	private static function compute_signature( \WC_Order $order, int $expires_at ): string {
		$secret = NONCE_KEY . AUTH_KEY;

		$payload = implode(
			'|',
			[
				(string) $order->get_id(),
				(string) $order->get_order_key(),
				(string) $expires_at,
			]
		);

		return hash_hmac( 'sha256', $payload, $secret );
	}

	private static function verify_signature(
		string $test_signature,
		\WC_Order $order,
		int $expires_at
	): bool {
		return hash_equals( self::compute_signature( $order, $expires_at ), $test_signature );
	}

	/**
	 * Build the query arguments for a signed stage-3 resume link.
	 *
	 * Returns the whole argument set (not just the signature) so the expiry can never
	 * be forgotten at a call site -- omitting `exp` would make the link unusable, which
	 * fails closed rather than open.
	 *
	 * @param int $order_id Order the link is for.
	 *
	 * @return array Query args for add_query_arg(), or an empty array when the order
	 *               cannot be loaded.
	 */
	public static function build_signed_query_args( int $order_id ): array {
		$order = wc_get_order( $order_id );

		if ( ! $order instanceof \WC_Order ) {
			return [];
		}

		$expires_at = time() + self::SIGNATURE_TTL;

		return [
			'autopay_payment_on_account_page' => '1',
			'sig'                             => self::compute_signature( $order, $expires_at ),
			'exp'                             => $expires_at,
			'order_id'                        => $order_id,
		];
	}
}
