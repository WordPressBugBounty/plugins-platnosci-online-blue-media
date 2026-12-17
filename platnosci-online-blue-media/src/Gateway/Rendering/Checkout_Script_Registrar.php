<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Checkout_Script_Registrar — localizes the small set of PHP-side values
 * front.js needs (gateway-ID map, update_checkout compatibility timer).
 * Enqueue-only: builds no markup, prints no inline <script> (CR-3 moved the
 * payment-method-switch handler itself into front.js, registered once there
 * instead of being re-emitted -- and its internal listeners re-nested -- on
 * every render_channels_v3() call, i.e. every WooCommerce update_checkout
 * AJAX refresh).
 *
 * @package Ilabs\BM_Woocommerce\Gateway\Rendering
 */

namespace Ilabs\BM_Woocommerce\Gateway\Rendering;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

/**
 * Localizes gateway-ID constants and the update_checkout compatibility timer
 * value for front.js.
 */
class Checkout_Script_Registrar {

	/**
	 * The main Autopay gateway instance.
	 *
	 * @var Blue_Media_Gateway
	 */
	private Blue_Media_Gateway $gateway;

	/**
	 * Constructor.
	 *
	 * @param Blue_Media_Gateway $gateway The main Autopay gateway instance.
	 */
	public function __construct( Blue_Media_Gateway $gateway ) {
		$this->gateway = $gateway;
	}

	/**
	 * Localize the gateway-ID map consumed by front.js's getAutopayChannelId(),
	 * and the update_checkout compatibility timer value. Must run before
	 * front.js is printed (it's enqueued in_footer); this is always called
	 * earlier, during the page body render.
	 *
	 * @return void
	 */
	public function localize_config(): void {
		wp_localize_script(
			blue_media()->get_plugin_prefix() . '_front_js',
			'autopayChannelIds',
			array(
				'CARD' => Blue_Media_Gateway::CARD_CHANNEL,
				'GPAY' => Blue_Media_Gateway::GPAY_CHANNEL,
			)
		);

		wp_localize_script(
			blue_media()->get_plugin_prefix() . '_front_js',
			'autopayCheckoutConfig',
			array(
				'updateCheckoutTimerMs' => 'yes' === $this->gateway->get_option( 'compatibility_with_live_update_checkout', 'no' ) ? 1500 : 0,
			)
		);
	}
}
