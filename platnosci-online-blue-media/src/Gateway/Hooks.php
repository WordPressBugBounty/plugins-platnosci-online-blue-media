<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Hooks — aggregate gateway-level hook registration entry point.
 *
 * @package Ilabs\BM_Woocommerce\Gateway
 */

namespace Ilabs\BM_Woocommerce\Gateway;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\Config;
use Ilabs\BM_Woocommerce\Domain\Service\Gateway_List\Brand_Strip_Service;
use Ilabs\BM_Woocommerce\Gateway\Hooks\Payment_On_Account_Page;

/**
 * Registers gateway-level WordPress/WooCommerce hooks.
 */
class Hooks {

	/**
	 * Register all gateway-level hooks.
	 *
	 * @return void
	 */
	public function init() {
		( new Payment_On_Account_Page() )->init();

		// Mirrors the brand icon strip already shown next to this gateway on Checkout
		// Blocks (CSS overlay in blocks/resources/scss/frontend/app.scss) -- Classic's
		// native gateway row has no equivalent, see AP-180-5.
		add_filter( 'woocommerce_gateway_icon', [ $this, 'append_brand_icon_strip' ], 10, 2 );
	}

	/**
	 * Appends the dynamic brand badge strip (max 5, currently-available channels) next
	 * to this gateway's icon on the classic checkout gateway list (CHECKOUT-REWRITE
	 * CR-6, absorbs AP-180-10's scope) — replaces the old static `safe-brands.png`.
	 *
	 * @param string $icon_html  Existing icon markup for the gateway.
	 * @param string $gateway_id Gateway id the filter is currently rendering for.
	 *
	 * @return string
	 */
	public function append_brand_icon_strip( string $icon_html, string $gateway_id ): string {
		if ( 'bluemedia' !== $gateway_id ) {
			return $icon_html;
		}

		$gateway = blue_media()->get_blue_media_gateway();
		if ( ! $gateway instanceof Blue_Media_Gateway ) {
			return $icon_html;
		}

		// Mirrors Blocks' own gate (WC_Gateway_Autopay_Blocks_Support::get_payment_method_data())
		// -- the channel list, and therefore this strip, only exists in white-label mode.
		if ( ! $gateway->is_whitelabel_mode_enabled() ) {
			return $icon_html;
		}

		// Same recurring classification/manual-renewal/API-error guards payment_fields()
		// applies to its own channel picker -- the strip must never show a channel the
		// customer cannot actually pick on this request (CR-7 correction).
		$response = $gateway->resolve_offered_gateway_list_response();
		if ( null === $response ) {
			return $icon_html;
		}

		$service = new Brand_Strip_Service();
		$badges  = $service->get_badges( $response, $gateway->should_offer_google_pay_on_checkout() );

		// Empty list (e.g. API error) -> no strip at all, no fallback to the old
		// static asset (CR-6 §0 point 4).
		if ( empty( $badges ) ) {
			return $icon_html;
		}

		$has_apple_pay_badge = false;
		$badges_html         = '';
		foreach ( $badges as $badge ) {
			if ( Blue_Media_Gateway::APPLE_PAY_CHANNEL === $badge['gatewayID'] ) {
				$has_apple_pay_badge = true;
			}
			$badges_html .= sprintf(
				'<span class="atp-gateway__badge" data-gateway-id="%d"><img src="%s" alt=""></span>',
				$badge['gatewayID'],
				esc_url( $badge['iconUrl'] )
			);
		}

		// The badge list is built server-side and has no idea whether THIS browser
		// actually supports Apple Pay (ApplePaySession is Safari/WebKit-only, never
		// present on Chromium -- even on macOS) -- hide the badge the same way the
		// channel row itself is already hidden, so the header never implies an
		// option is available when the channel list correctly omits it (CR-7 live
		// staging feedback).
		$apple_pay_badge_check_script = $has_apple_pay_badge ? Config::get_apple_pay_badge_check_script() : '';

		// Short method-list summary ("Przelewy bankowe, Blik, Karta, ...") next to
		// the badges, same spot as the reference's `.ap-summary-text` -- previously
		// rendered as its own standalone paragraph above the channel list
		// (Channel_List_Renderer), which is not where the reference puts it; moved
		// here instead of duplicated (CR-6 follow-up, live staging feedback).
		$summary_text      = $service->resolve_summary_text( (string) $gateway->get_description(), $response );
		$summary_text_html = '' !== trim( wp_strip_all_tags( $summary_text ) )
			? sprintf( '<span class="atp-gateway__summary-text">%s</span>', wp_kses_post( wptexturize( $summary_text ) ) )
			: '';

		return $icon_html . $apple_pay_badge_check_script . sprintf(
			'<span class="atp-gateway__summary">%s<span class="atp-gateway__summary-logos">%s</span></span>',
			$summary_text_html,
			$badges_html
		);
	}
}
