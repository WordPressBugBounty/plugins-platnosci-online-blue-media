<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Config — legacy per-gateway description/class/script snippets.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Model\White_Label
 */

namespace Ilabs\BM_Woocommerce\Domain\Model\White_Label;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

/**
 * Legacy per-gateway description/class/script config.
 */
class Config {

	const UNSPECIFIED_IDS = null;

	/**
	 * Legacy per-gateway config (unused by the current CHECKOUT-REWRITE rendering
	 * pipeline — kept as-is, not in scope for this change).
	 *
	 * @return array
	 */
	public function get_config(): array {

		$blik0_type = blue_media()
			->get_blue_media_gateway()
			->get_option( 'blik_type', 'with_redirect' );

		return [
			[
				'name'       => 'Blik',
				'position'   => 0,
				'ids'        => [ 509 ],
				'extra_html' => 'blik_0_without_redirect' === $blik0_type ? $this->get_blik0_html_info()
					: $this->get_desc_html_info( __( 'Pay comfortably using BLIK payments',
						'platnosci-online-blue-media' ) ),
				'data'       => [
					'blik0'    => 'blik_0_without_redirect' === $blik0_type,
					'test_key' => 'test_value',
				],
			],
			[
				'name'              => __( 'Card Payment', 'platnosci-online-blue-media' ),
				'position'          => 1,
				'ids'               => [ 1500 ],
				'extra_html'        => $this->get_desc_html_info( __( 'We will redirect you to the website of our partner Autopay, where you will provide your card details',
					'platnosci-online-blue-media' ) ),
				'block_description' => __( 'We will redirect you to the website of our partner Autopay, where you will provide your card details',
					'platnosci-online-blue-media' ),

			],
			[
				'name'     => __( 'Online bank transfer', 'platnosci-online-blue-media' ),
				'position' => 2,
				'ids'      => self::UNSPECIFIED_IDS,
			],
			[
				'name'              => __( 'VisaMobile', 'platnosci-online-blue-media' ),
				'position'          => 3,
				'ids'               => [ 1523 ],
				'extra_html'        => $this->get_desc_html_info( __( 'Enter your phone number and confirm the payment in the application',
					'platnosci-online-blue-media' ) ),
				'block_description' => __( 'Enter your phone number and confirm the payment in the application',
					'platnosci-online-blue-media' ),
			],
			[
				'name'              => __( 'Google Pay', 'platnosci-online-blue-media' ),
				'position'          => 4,
				'ids'               => [ 1512 ],
				'extra_html'        => $this->get_desc_html_info( __( 'Pay without having to log in to online banking',
					'platnosci-online-blue-media' ) ),
				'block_description' => __( 'Pay without having to log in to online banking',
					'platnosci-online-blue-media' ),
			],
			[
				'name'              => __( 'Apple Pay', 'platnosci-online-blue-media' ),
				'position'          => 5,
				'ids'               => [ 1513 ],
				'extra_class'       => 'bm-apple-pay',
				'extra_script'      => $this->get_applepay_check_script(),
				'extra_html'        => $this->get_desc_html_info( __( 'Pay without having to log in to online banking',
					'platnosci-online-blue-media' ) ),
				'block_description' => __( 'Pay without having to log in to online banking',
					'platnosci-online-blue-media' ),
			],
			[
				'name'              => __( 'Alior installments',
					'platnosci-online-blue-media' ),
				'position'          => 7,
				'ids'               => [ 1506 ],
				'extra_html'        => $this->get_alior_html_info(),
				'block_description' => $this->get_alior_html_info_for_block(),
			],
			[
				'name'              => __( 'PayPo', 'platnosci-online-blue-media' ),
				'position'          => 8,
				'ids'               => [ 705 ],
				'extra_html'        => $this->get_paypo_html_info(),
				'block_description' => $this->get_paypo_html_info_for_block(),
			],
			[
				'name'              => __( 'Spingo', 'platnosci-online-blue-media' ),
				'position'          => 9,
				'ids'               => [ 706 ],
				'extra_html'        => $this->get_desc_html_info( __( 'Deferred payment for companies',
					'platnosci-online-blue-media' ) ),
				'block_description' => __( 'Deferred payment for companies',
					'platnosci-online-blue-media' ),
			],
			[
				'name'              => __( 'BLIK Pay Later', 'platnosci-online-blue-media' ),
				'position'          => 10,
				'ids'               => [ 523 ],
				'extra_html'        => $this->get_desc_html_info( __( 'Buy now and pay within 30 days',
					'platnosci-online-blue-media' ) ),
				'block_description' => __( 'Buy now and pay within 30 days',
					'platnosci-online-blue-media' ),
			],
		];
	}

	/**
	 * Flatten every gateway id referenced by {@see get_config()}.
	 *
	 * @return array
	 */
	public function get_ids(): array {
		$return = [];

		foreach ( $this->get_config() as $v ) {
			if ( $v['ids'] ) {
				$return = array_merge( $return, $v['ids'] );
			}
		}

		return $return;
	}

	/**
	 * PayPo inline description (Classic).
	 *
	 * @return string
	 */
	private function get_paypo_html_info(): string {
		return sprintf( ' <span><span class="payment-method-description">%s </span>
                            <span class="payment-method-help-text">%s</span><a href="https://start.paypo.pl/" target="_blank"><span style=""><br>%s</a></span>',
			__( 'Pick up your purchases, check them out and pay later - in 30 days or in convenient installments.',
				'platnosci-online-blue-media' ),
			__( 'We will redirect you to the PayPo partner website.',
				'platnosci-online-blue-media' ),
			__( 'Get the details.', 'platnosci-online-blue-media' )
		);
	}


	/**
	 * PayPo inline description (Blocks).
	 *
	 * @return string
	 */
	private function get_paypo_html_info_for_block(): string {
		return sprintf( '<span>%s</span><span class="atp-payment-method-help-text">%s</span><a href="https://start.paypo.pl/" target="_blank"><span style=""><br>%s</a>',
			__( 'Pick up your purchases, check them out and pay later - in 30 days or in convenient installments.',
				'platnosci-online-blue-media' ),
			__( 'We will redirect you to the PayPo partner website.',
				'platnosci-online-blue-media' ),
			__( 'Get the details.', 'platnosci-online-blue-media' )
		);
	}

	/**
	 * BLIK-0 inline form (Classic).
	 *
	 * @return string
	 */
	private function get_blik0_html_info(): string {
		ob_start();
		blue_media()->locate_template( 'blik_0.php' );
		$blik0_html = ob_get_contents();
		ob_end_clean();

		return $blik0_html;
	}

	/**
	 * Google Pay inline form (Classic).
	 *
	 * @return string
	 */
	private function get_gpay_html_info(): string {
		ob_start();
		blue_media()->locate_template( 'google_pay.php',
			[ 'response_data' => $this->gpay_form_data ] );
		$html = ob_get_contents();
		ob_end_clean();

		return $html;
	}

	/**
	 * Alior installments inline description (Classic).
	 *
	 * @return string
	 */
	private function get_alior_html_info(): string {
		return sprintf( ' <span><span class="payment-method-description">%s </span>
                            <a href="https://kalkulator.raty.aliorbank.pl/init?supervisor=B776&promotionList=B" target="_blank"><span style="">%s</a></span>',
			__( 'Spread the payment into convenient installments and buy without any problems.',
				'platnosci-online-blue-media' ),
			__( 'Find out more', 'platnosci-online-blue-media' )
		);
	}

	/**
	 * Alior installments inline description (Blocks).
	 *
	 * @return string
	 */
	private function get_alior_html_info_for_block(): string {
		return sprintf( '<span>%s</span><a href="https://kalkulator.raty.aliorbank.pl/init?supervisor=B776&promotionList=B" target="_blank"><span>%s</a>',
			__( 'Spread the payment into convenient installments and buy without any problems.',
				'platnosci-online-blue-media' ),
			__( 'Find out more', 'platnosci-online-blue-media' )
		);
	}

	/**
	 * Generic plain-description wrapper markup.
	 *
	 * @param string $text The description text.
	 *
	 * @return string
	 */
	private function get_desc_html_info( string $text ): string {
		return sprintf( ' <span><span class="payment-method-description">%s </span>',
			$text
		);
	}

	/**
	 * Hides the Apple Pay channel row on browsers without `window.ApplePaySession`
	 * (Safari/Apple-device only -- Chromium-based browsers, including on macOS,
	 * never expose it). Selector updated for CHECKOUT-REWRITE CR-2's markup
	 * (`.atp-channel--apple-pay`, see `Channel_Item_Renderer::render_gateway()`) --
	 * the old `.bm-apple-pay`/`.bm-group-*`/`.bm-payment-channel-item` selectors this
	 * previously targeted no longer exist in the DOM since CR-2's rewrite, which
	 * silently broke this check (Apple Pay stayed visible on every browser; CR-7
	 * live staging feedback). CR-2 also flattened the old "group wrapper" markup
	 * entirely, so there is no longer a parent group element to additionally hide
	 * when it would otherwise be left empty.
	 *
	 * @return string
	 */
	public static function get_applepay_check_script(): string {
		return "<script>jQuery(document).ready(function () {
    if (!window.ApplePaySession) {
        jQuery('.atp-channel--apple-pay').css('display', 'none');
    }
})</script>";
	}

	/**
	 * Hides the Apple Pay badge in the header summary strip on browsers without
	 * `window.ApplePaySession` -- the badge list is built server-side
	 * (`Brand_Strip_Service`) and has no way to know about this browser-only
	 * capability, so without this it kept showing a badge for an option the
	 * channel list correctly omits (CR-7 live staging feedback).
	 *
	 * @return string
	 */
	public static function get_apple_pay_badge_check_script(): string {
		return '<script>jQuery(document).ready(function () {
    if (!window.ApplePaySession) {
        jQuery(\'.atp-gateway__badge[data-gateway-id="' . Blue_Media_Gateway::APPLE_PAY_CHANNEL . '"]\').css(\'display\', \'none\');
    }
})</script>';
	}
}
