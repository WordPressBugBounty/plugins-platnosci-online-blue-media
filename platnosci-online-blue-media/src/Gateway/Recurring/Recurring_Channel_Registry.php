<?php
/**
 * Canonical, static metadata about every GatewayID this plugin treats as a
 * recurring (subscription) payment channel.
 *
 * @package bm-woocommerce
 */

namespace Ilabs\BM_Woocommerce\Gateway\Recurring;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

/**
 * Pure metadata registry -- never reads the Gateway List, never performs an
 * HTTP request, never touches a `WC_Order`. Adding a future recurring channel
 * is a new entry in {@see CHANNELS}, nothing else in this file.
 */
final class Recurring_Channel_Registry {

	/**
	 * Every registered recurring channel's metadata, keyed by GatewayID.
	 *
	 * @var array<int, array{instrument: string, option_key: string, supports_auto: bool, supports_manual: bool, supports_deactivation: bool, zero_amount_currency_restriction: ?string}>
	 */
	private const CHANNELS = [
		Blue_Media_Gateway::CARD_RECURRING_CHANNEL => [
			'instrument'                       => 'card',
			'option_key'                       => 'bm_recurring_card_enabled',
			'supports_auto'                    => true,
			'supports_manual'                  => true,
			'supports_deactivation'            => true,
			// Zero-amount activation is INIT_WITH_REFUND (1 PLN + refund). Autopay
			// documents only the 1 PLN charge, no non-PLN equivalent -- this is a
			// deliberate fail-closed to PLN, not an Autopay-documented "PLN-only".
			'zero_amount_currency_restriction' => 'PLN',
		],
		Blue_Media_Gateway::BLIK_RECURRING_CHANNEL => [
			'instrument'                       => 'blik',
			'option_key'                       => 'bm_recurring_blik_enabled',
			'supports_auto'                    => true,
			// MANUAL is not available for BLIK -- confirmed in two independent
			// places in Autopay's documentation (contract.md §3).
			'supports_manual'                  => false,
			'supports_deactivation'            => true,
			// Zero-amount activation is INIT_WITHOUT_PAYMENT -- no additional documented
			// currency restriction beyond the channel's normal Gateway List
			// availability for the order's currency, unlike card's INIT_WITH_REFUND.
			'zero_amount_currency_restriction' => null,
		],
	];

	/**
	 * Every known recurring GatewayID, in registry order.
	 *
	 * @return array<int, int>
	 */
	public static function all(): array {
		return array_keys( self::CHANNELS );
	}

	/**
	 * Whether the given GatewayID is a registered recurring channel.
	 *
	 * @param int $gateway_id Autopay GatewayID (e.g. 1503, 524).
	 *
	 * @return bool
	 */
	public static function is_known( int $gateway_id ): bool {
		return array_key_exists( $gateway_id, self::CHANNELS );
	}

	/**
	 * The WC_Settings_API option key gating this channel's new-activation eligibility.
	 *
	 * @param int $gateway_id Autopay GatewayID.
	 *
	 * @return string|null The option key, or null if unknown.
	 */
	public static function get_option_key( int $gateway_id ): ?string {
		return self::CHANNELS[ $gateway_id ]['option_key'] ?? null;
	}

	/**
	 * The instrument type behind a registered recurring channel.
	 *
	 * @param int $gateway_id Autopay GatewayID.
	 *
	 * @return string|null 'card' / 'blik', or null if unknown.
	 */
	public static function get_instrument( int $gateway_id ): ?string {
		return self::CHANNELS[ $gateway_id ]['instrument'] ?? null;
	}

	/**
	 * Whether this channel supports unattended (AUTO) renewal charges.
	 *
	 * @param int $gateway_id Autopay GatewayID.
	 *
	 * @return bool False for an unknown channel.
	 */
	public static function supports_auto( int $gateway_id ): bool {
		return self::CHANNELS[ $gateway_id ]['supports_auto'] ?? false;
	}

	/**
	 * Whether this channel supports one-click MANUAL renewal repayment.
	 *
	 * @param int $gateway_id Autopay GatewayID.
	 *
	 * @return bool False for an unknown channel.
	 */
	public static function supports_manual( int $gateway_id ): bool {
		return self::CHANNELS[ $gateway_id ]['supports_manual'] ?? false;
	}

	/**
	 * Whether this channel supports remote deactivation (RPDN).
	 *
	 * @param int $gateway_id Autopay GatewayID.
	 *
	 * @return bool False for an unknown channel.
	 */
	public static function supports_deactivation( int $gateway_id ): bool {
		return self::CHANNELS[ $gateway_id ]['supports_deactivation'] ?? false;
	}

	/**
	 * ISO-4217 currency this channel's zero-amount/free-trial activation is
	 * restricted to, or null if it carries no additional documented restriction --
	 * eligibility then still follows the channel's normal Gateway List availability.
	 *
	 * @param int $gateway_id Autopay GatewayID.
	 *
	 * @return string|null
	 */
	public static function get_zero_amount_currency_restriction( int $gateway_id ): ?string {
		return self::CHANNELS[ $gateway_id ]['zero_amount_currency_restriction'] ?? null;
	}
}
