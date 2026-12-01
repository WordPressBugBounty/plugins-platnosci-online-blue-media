<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Transaction_Request_Builder — builds and signs Autopay API payment parameters.
 *
 * @package Ilabs\BM_Woocommerce\Gateway
 */

namespace Ilabs\BM_Woocommerce\Gateway;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Recurring\Recurring_Logger;
use WC_Order;

/**
 * Builds and signs payment request parameters for the Autopay API.
 *
 * Re-instantiated by Blue_Media_Gateway::setup_variables() on each currency switch.
 */
class Transaction_Request_Builder {

	/**
	 * Autopay service ID for the currency this builder was created for.
	 *
	 * @var string
	 */
	private $service_id;

	/**
	 * Autopay private key matching {@see self::$service_id}.
	 *
	 * @var string
	 */
	private $private_key;

	/**
	 * Create builder for a specific currency context.
	 *
	 * @param string $service_id  Autopay service ID for the active currency.
	 * @param string $private_key Autopay private key for the active currency.
	 */
	public function __construct( string $service_id, string $private_key ) {
		$this->service_id  = $service_id;
		$this->private_key = $private_key;
	}

	/**
	 * Build a signed parameter array for an initial payment request.
	 *
	 * @param WC_Order    $order             WooCommerce order.
	 * @param int         $gateway_id        Autopay channel ID (0 = let gateway decide).
	 * @param array|null  $recurring_params  Optional recurring-activation fields
	 *                                       (`RecurringAcceptanceState`/`RecurringAction`),
	 *                                       merged in only when not
	 *                                       null -- every existing caller (BLIK/PBL/GPay)
	 *                                       passes null and gets byte-identical output to
	 *                                       before this parameter existed. Values must
	 *                                       never be empty strings: `hash()` joins every
	 *                                       array value with `implode()` unconditionally,
	 *                                       so an empty value would still occupy a
	 *                                       position in the hashed string instead of
	 *                                       being skipped, unlike Autopay's documented
	 *                                       "absent optional field" rule.
	 * @param string|null $order_id_override Per-attempt OrderID
	 *                                       (Attempt_State_Store::build_order_id()) for a
	 *                                       renewal-order repayment. Used only when not
	 *                                       null -- every existing caller passes null and
	 *                                       OrderID remains `$order->get_id()`, unchanged.
	 * @param string|null $amount_override   Technical `Amount` for an `INIT_WITH_REFUND`
	 *                                       card-recurring activation (order total is
	 *                                       0). Used only when not null -- every other
	 *                                       caller passes null and `Amount` remains
	 *                                       `$order->get_total()`.
	 *
	 * @return array Params including Hash.
	 */
	public function build( WC_Order $order, int $gateway_id = 0, ?array $recurring_params = null, ?string $order_id_override = null, ?string $amount_override = null ): array {
		$params = [
			'ServiceID'     => $this->service_id,
			'OrderID'       => $order_id_override ?? $order->get_id(),
			'Amount'        => $amount_override ?? $this->get_price( $order ),
			'GatewayID'     => $gateway_id,
			// Currency MUST come from the order, never from the ambient request-global
			// currency context. Currency::$shop_currency is a static latched on the
			// first read of the PHP request -- Plugin::init() does that on `init`:10,
			// before a multi-currency plugin has resolved the customer's currency for
			// a Store API/REST checkout. Reading it here produced requests carrying the
			// order's Amount with the shop's base Currency (order in EUR sent as PLN),
			// which Autopay accepted and the ITN then rejected with
			// `order_currency_mismatch` (see Ilabs\BM_Woocommerce\Gateway\ITN_Webhook_Handler).
			'Currency'      => $order->get_currency(),
			'CustomerEmail' => $order->get_billing_email(),
		];

		// Platform* fields are omitted entirely -- not just left out of the hash --
		// ONLY for the 1503/INIT_WITH_PAYMENT call ($recurring_params !== null; today
		// the only caller passing it, Blue_Media_Gateway.php process_payment()
		// CARD_RECURRING_CHANNEL branch). Every other caller (BLIK/PBL/GPay,
		// $recurring_params === null) still sends all three fields as before.
		if ( null === $recurring_params ) {
			$params['PlatformName']          = 'Woocommerce';
			$params['PlatformVersion']       = WC_VERSION;
			$params['PlatformPluginVersion'] = blue_media()->get_plugin_version();
		} else {
			$params = array_merge( $params, $recurring_params );

			( new Recurring_Logger() )->debug( 'platform_fields_omitted', [
				'order_id' => $params['OrderID'],
				'note'     => 'PlatformName/PlatformVersion/PlatformPluginVersion omitted before hash for this request',
			] );

			( new Recurring_Logger() )->debug( 'request_params_before_hash', [
				'order_id'                      => $params['OrderID'],
				'field_names'                   => array_keys( $params ),
				'field_count'                   => count( $params ),
				'GatewayID'                     => $params['GatewayID'],
				'Currency'                      => $params['Currency'],
				'Amount'                        => $params['Amount'],
				'CustomerEmail'                 => $params['CustomerEmail'],
				'RecurringAcceptanceState'      => $params[ Autopay_Payment_Protocol::FIELD_RECURRING_ACCEPTANCE_STATE ] ?? null,
				'RecurringAction'               => $params[ Autopay_Payment_Protocol::FIELD_RECURRING_ACTION ] ?? null,
				'RecurringAcceptanceID_present' => array_key_exists( 'RecurringAcceptanceID', $params ),
			] );
		}

		// Sanitize BEFORE hashing, and send exactly what was hashed -- see
		// sanitize_params(). CustomerEmail is the one free-text field in this list and
		// WordPress' own is_email()/sanitize_email() accept `|` in the local part.
		$params = self::sanitize_params( $params );

		$hash = $this->hash( $params );

		if ( null !== $recurring_params ) {
			( new Recurring_Logger() )->debug( 'hash_computed', [
				'order_id'      => $params['OrderID'],
				'hash_present'  => true,
				'hash_length'   => strlen( $hash ),
				'field_count'   => count( $params ),
				'hashed_fields' => array_keys( $params ),
			] );
		}

		return array_merge( $params, [ 'Hash' => $hash ] );
	}

	/**
	 * Character Autopay's hashing rule uses to join field VALUES before the private
	 * key is appended ({@see self::hash()}).
	 */
	public const FIELD_SEPARATOR = '|';

	/**
	 * Whether a single value may be fed to {@see self::hash()} as one field.
	 *
	 * The Autopay signature is `sha256( implode( '|', $values ) . '|' . $private_key )`.
	 * That construction carries no field boundaries of its own: the separator inside a
	 * VALUE is indistinguishable from the separator BETWEEN values. So a value carrying
	 * `|` does not merely set what one field holds -- it decides how many fields the
	 * signed string contains, and therefore lets whoever controls that value obtain a
	 * valid signature over a field list that was never sent.
	 *
	 * That matters in both directions:
	 *
	 * - Outbound, the signature we compute for a customer's own payment is handed to
	 *   that customer's browser in the redirect form. `CustomerEmail` is free text, and
	 *   WordPress' `is_email()`/`sanitize_email()` both allow `|` in the local part
	 *   (it is inside the permitted `{|}~` run), so `a|b@example.test` reaches
	 *   `$order->get_billing_email()` intact. Signing it verbatim hands the customer a
	 *   valid signature over `ServiceID|OrderID|Amount|GatewayID|Currency|a|b@example.test|…`
	 *   -- a list they chose the middle of. ITN verification hashes the same shape
	 *   (`ServiceID` first, then the transaction's own field values), so that signature
	 *   can be replayed as a forged `SUCCESS` ITN for their own unpaid order.
	 * - Inbound, echoing a separator-bearing value back inside a signed response turns
	 *   the endpoint into a signing oracle for arbitrary field lists
	 *   ({@see \Ilabs\BM_Woocommerce\Gateway\Webhook\RPAN_Webhook_Handler::respond_unauthenticated()}).
	 *
	 * @param mixed $value Candidate field value.
	 */
	public static function is_safe_hash_value( $value ): bool {
		if ( is_array( $value ) || is_object( $value ) ) {
			return false;
		}

		return false === strpos( (string) $value, self::FIELD_SEPARATOR );
	}

	/**
	 * Strip the field separator out of every value, so the array can be both hashed
	 * and transmitted without the two disagreeing.
	 *
	 * Removing rather than rejecting is deliberate: `|` in a billing e-mail is
	 * pathological, never meaningful to Autopay (CustomerEmail is informational on
	 * their side), and failing the checkout over it would turn a hardening measure into
	 * an outage for a customer who typed something odd. The caller must send the
	 * SANITIZED array -- hashing one value and transmitting another would make Autopay
	 * reject every such payment.
	 *
	 * @param array $params Ordered key-value pairs about to be hashed and sent.
	 *
	 * @return array Same keys and order, with separators removed from values.
	 */
	public static function sanitize_params( array $params ): array {
		foreach ( $params as $key => $value ) {
			if ( is_array( $value ) || is_object( $value ) || self::is_safe_hash_value( $value ) ) {
				continue;
			}

			$params[ $key ] = str_replace( self::FIELD_SEPARATOR, '', (string) $value );

			blue_media()->get_woocommerce_logger()->log_warning(
				sprintf(
					'[Transaction_Request_Builder] [hash field separator removed from value] [field: %s]',
					$key
				)
			);
		}

		return $params;
	}

	/**
	 * Hash a parameter array with the configured private key (SHA-256).
	 *
	 * Callers that build their own parameter array must run it through
	 * {@see self::sanitize_params()} first and send that same array -- this method
	 * cannot do it for them, because the value Autopay hashes is the value we
	 * transmitted, not the one we hashed locally.
	 *
	 * @param array $params Ordered key-value pairs to hash.
	 *
	 * @return string Hexadecimal SHA-256 hash.
	 */
	public function hash( array $params ): string {
		$private_key_secured     = $this->secure_key( $this->private_key );
		$imploded_string_secured = implode( '|', $params ) . '|' . $private_key_secured;
		$imploded_string         = implode( '|', $params ) . '|' . $this->private_key;

		blue_media()->get_woocommerce_logger()->log_debug(
			sprintf( '[hash_parameters] [fields_count: %d]', count( $params ) )
		);

		// Tripwire, not a gate: a caller that skipped sanitize_params() is a latent
		// signature-forgery hole (see is_safe_hash_value()), and it would otherwise be
		// invisible -- the hash still computes, it is just computed over a field list
		// the sender chose. Logged rather than thrown so a single odd value can never
		// take payments down; the log is what makes the omission findable.
		foreach ( $params as $key => $value ) {
			if ( ! self::is_safe_hash_value( $value ) ) {
				blue_media()->get_woocommerce_logger()->log_error(
					sprintf(
						'[hash_parameters] [UNSANITIZED field reached hash(): value contains the field separator] [field: %s]',
						$key
					)
				);
			}
		}

		return hash( 'sha256', $imploded_string );
	}

	/**
	 * Mask all but the last 4 characters of the private key for safe logging.
	 *
	 * @param string $key Raw private key.
	 *
	 * @return string Masked key.
	 */
	private function secure_key( string $key ): string {
		$length = strlen( $key );
		if ( $length <= 4 ) {
			return $key;
		}

		return str_repeat( '*', $length - 4 ) . substr( $key, -4 );
	}

	/**
	 * Format WC order total as a decimal string accepted by the Autopay API.
	 *
	 * @param WC_Order $order WooCommerce order.
	 *
	 * @return string Decimal price string, e.g. "19.99".
	 */
	private function get_price( WC_Order $order ): string {
		$price = str_replace( ',', '.', (string) $order->get_total( false ) );
		if ( false === strpos( $price, '.' ) ) {
			$price .= '.00';
		}

		return $price;
	}
}
