<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * WC_Gateway_Autopay_Blocks_Support — WooCommerce Blocks checkout integration.
 *
 * @package Ilabs\BM_Woocommerce\Integration\Woocommerce_Blocks
 */

namespace Ilabs\BM_Woocommerce\Integration\Woocommerce_Blocks;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Exception;
use Ilabs\BM_Woocommerce\Controller\Payment_Status_Controller;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway_List_Response;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway_List_Response_Factory;
use Ilabs\BM_Woocommerce\Domain\Service\Gateway_List\Brand_Strip_Service;
use Ilabs\BM_Woocommerce\Domain\Service\Gateway_List\Gateway_List_Channels;
use Ilabs\BM_Woocommerce\Domain\Service\Gateway_List\Gateway_List_Mapper_Block_Checkout;
use Ilabs\BM_Woocommerce\Domain\Service\Gateway_List\Gateway_List_Recurring_Filter;
use Ilabs\BM_Woocommerce\Domain\Service\Settings\Settings_Manager;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;
use Ilabs\BM_Woocommerce\Gateway\Currency\Payment_Currency_Context;
use Ilabs\BM_Woocommerce\Gateway\Google_Pay\Google_Pay_Assets;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Recurring_Context;
use Ilabs\BM_Woocommerce\Helpers\Autopay_Urls;
use WC_Cart;
use WC_Order;

/**
 * WooCommerce Blocks integration for the Autopay (Blue Media) gateway.
 *
 * @since 1.0.3
 */
final class WC_Gateway_Autopay_Blocks_Support extends AbstractPaymentMethodType {

	/**
	 * The classic WC_Payment_Gateway instance this Blocks integration wraps.
	 *
	 * @var Blue_Media_Gateway|null
	 */
	private $gateway;

	/**
	 * Payment method name used by WooCommerce Blocks registration.
	 *
	 * @var string
	 */
	protected $name = 'bluemedia';

	/**
	 * Settings passed in by WooCommerce Blocks payment method registration.
	 *
	 * @var array<string, mixed>
	 */
	protected $settings = [];

	/**
	 * Bootstrap the gateway instance for this payment method integration.
	 *
	 * @return void
	 */
	public function initialize() {
		$this->maybe_bootstrap_gateway();
	}

	/**
	 * Resolve the WC gateway instance when Blocks bootstrap order differs from {@see initialize()}.
	 */
	private function maybe_bootstrap_gateway(): void {
		if ( $this->gateway ) {
			return;
		}

		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways ) {
			return;
		}

		$gateways = WC()->payment_gateways->payment_gateways();

		if ( ! isset( $gateways[ $this->name ] ) ) {
			return;
		}

		$this->gateway = $gateways[ $this->name ];
	}

	/**
	 * Whether this payment method should be offered on Checkout Blocks.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		if ( ! $this->gateway ) {
			return false;
		}

		return $this->gateway->is_available();
	}

	/**
	 * Registers `autopay-payments-blocks` and, when the card channel (1500) can appear on whitelabel checkout,
	 * registers `autopay_card_widget` (same URL as classic) so it loads before the Blocks bundle via script order.
	 *
	 * @return array<int, string>
	 * @throws Exception When the gateway list cannot be resolved.
	 */
	public function get_payment_method_script_handles() {
		$this->maybe_bootstrap_gateway();

		$script_path         = 'blocks/assets/js/frontend/blocks.js';
		$script_path_css     = 'blocks/assets/js/frontend/blocks-styles.css';
		$script_asset_path   = blue_media()->get_plugin_dir() . '/blocks/assets/js/frontend/blocks.asset.php';
		$script_asset        = file_exists( $script_asset_path )
			? require $script_asset_path
			: [
				'dependencies' => [],
				'version'      => '1.2.0',
			];
		$script_url          = blue_media()->get_plugin_url() . $script_path;
		$script_url_css      = blue_media()->get_plugin_url() . $script_path_css;
		$script_dependencies = $script_asset['dependencies'];
		// WooCommerce attaches payment method script handles to both the Cart and the Checkout
		// block bundles, so the Google Pay scripts must be gated on the checkout context as well --
		// otherwise `pay.js` (and its Google cookies) would also load on the cart page. Those two
		// answers are block-specific; every other condition lives in the shared policy.
		$offer_gpay = $this->gateway instanceof Blue_Media_Gateway
			&& $this->gateway->get_google_pay_script_policy()->can_load(
				$this->is_checkout_context(),
				$this->should_offer_google_pay_for_blocks()
			);

		if ( $offer_gpay ) {
			// Only the local loader becomes a dependency. `pay.js` itself is injected from
			// ChannelItem.tsx, in the branch that keeps the Google Pay channel in the DOM --
			// so a channel the frontend ends up hiding never costs a request to
			// pay.google.com, and never a Google cookie (AP-183).
			$script_dependencies[] = Google_Pay_Assets::register_loader();
		}

		if ( $this->gateway instanceof Blue_Media_Gateway
			&& $this->gateway->is_whitelabel_mode_enabled()
			&& $this->gateway->is_available() ) {
			$cards_domain = Autopay_Urls::get_cards_domain(
				$this->gateway->resolve_is_test_mode()
			);
			wp_register_script(
				'autopay_card_widget',
				$cards_domain . '/widget-new/widget-communication.min.js',
				[ 'jquery' ],
				null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- External Autopay card widget CDN script; version is managed by the Autopay payment infrastructure.
				true
			);
			$script_dependencies[] = 'autopay_card_widget';
		}

		wp_register_script(
			'autopay-payments-blocks',
			$script_url,
			$script_dependencies,
			$script_asset['version'],
			true,
		);

		wp_enqueue_style(
			'autopay-payments-blocks-css',
			$script_url_css,
			[],
			$script_asset['version'],
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			$result = wp_set_script_translations( 'autopay-payments-blocks',
				blue_media()->get_text_domain(),
				blue_media()->get_plugin_dir() . blue_media()->get_from_config( 'lang_dir' ) );
		}

		return [ 'autopay-payments-blocks' ];
	}

	/**
	 * Build frontend config payload for the Checkout Block payment method.
	 *
	 * @return array<string, mixed>
	 */
	public function get_payment_method_data(): array {
		$this->maybe_bootstrap_gateway();

		if ( ! $this->gateway instanceof Blue_Media_Gateway ) {
			return $this->get_payment_method_data_when_gateway_unavailable();
		}

		$is_whitelabel  = $this->gateway->is_whitelabel_mode_enabled();
		$classification = $this->gateway->get_recurring_context()->classify_current_request();

		// The same authorized resolver classify_current_request() uses, so the two can
		// never disagree about which order (if any) this request is paying for, and the
		// currency/amount handed to the recurring-channel filter below always match the
		// classification. Reading the order-pay query var directly would accept any
		// order id appended to the ordinary checkout page this method renders on, and
		// resolve a stranger's order -- see Payment_Currency_Context::order_pay_order().
		$order_pay = ( new Payment_Currency_Context() )->order_pay_order();
		$currency  = $order_pay instanceof WC_Order ? $order_pay->get_currency() : get_woocommerce_currency();
		$amount    = $order_pay instanceof WC_Order
			? (float) $order_pay->get_total()
			: ( WC()->cart instanceof WC_Cart ? (float) WC()->cart->get_total( 'edit' ) : 0.0 );

		// Fetched at most once per request, using the same up-to-10-minute cache as
		// Classic checkout's payment_fields() (CR-1b: this used to force-rebuild on
		// every initial render, unlike Classic -- unified so both surfaces share one
		// cache freshness policy; the live, cart-triggered refresh still reuses the
		// cache, see register_store_api_cart_extension()). Reused below for BOTH the
		// recurring channel filter and has_card_channel -- never fetched twice.
		$gateway_list_data = [];
		if ( $is_whitelabel ) {
			try {
				$gateway_list_data = blue_media()
					->get_blue_media_gateway()
					->gateway_list();
			} catch ( Exception $exception ) {
				$gateway_list_data = [];
			}
		}

		$recurring_payload = $this->build_recurring_channels_payload( $classification, $currency, $amount, true, $gateway_list_data );

		$has_card_channel   = $this->gateway_list_api_response_contains_card_channel(
			is_array( $gateway_list_data ) ? $gateway_list_data : []
		);
		$card_widget_config = $this->build_card_widget_config_payload( $has_card_channel );
		$brand_strip        = $this->build_brand_strip(
			$recurring_payload['gateway_list_response'],
			$this->should_offer_google_pay_for_blocks()
		);

		return [
			'title'                        => $this->gateway->get_title(),
			'description'                  => $this->gateway->get_description(),
			'icon_src'                     => $this->gateway->get_checkout_logo_banner_url(),
			'whitelabel'                   => $is_whitelabel,
			'offer_google_pay_on_checkout' => $this->should_offer_google_pay_for_blocks(),
			// The payment's own currency, not get_woocommerce_currency(): on order-pay that
			// is the order's currency, which WooCommerce's shop-level currency never follows.
			'gpay_type'                    => blue_media()
				->get_blue_media_gateway()
				->get_option(
					Settings_Manager::get_currency_option_key( 'gpay_type',
						( new Payment_Currency_Context() )->resolve_code() ),
					'with_redirect'
				),
			'place_order_button_label'     => __( 'Pay with Autopay',
				'platnosci-online-blue-media' ),
			'supports'                     => array_filter( $this->gateway->supports,
				[ $this->gateway, 'supports' ] ),
			'channels'                     => $recurring_payload['channels'],
			'recurring_blocked'            => $recurring_payload['recurring_blocked'],
			'recurring_blocked_message'    => $recurring_payload['recurring_blocked_message'],
			'messages'                     => $this->get_payment_method_messages(),
			'adminAjaxUrl'                 => esc_url( admin_url( 'admin-ajax.php' ) ),
			'nonce'                        => wp_create_nonce( Payment_Status_Controller::NONCE_ACTION ),
			// Sent alongside the nonce by the BLIK status poll. The nonce is bound to the
			// user id it was minted under, so creating an account at checkout invalidates
			// it mid-payment; this one is bound to the WooCommerce session instead and
			// survives that. See Payment_Status_Controller::get_session_token() (AP-192).
			'status_token'                 => Payment_Status_Controller::get_session_token(),
			'environment'                  => $this->gateway->resolve_is_test_mode() ? 'sandbox' : 'production',
			'shopBaseCountryCode'          => WC()->countries->get_base_country(),
			'card_widget_config'           => $card_widget_config,
			'brand_badges'                 => $brand_strip['badges'],
			'brand_summary_text'           => $brand_strip['summary_text'],
		];
	}

	/**
	 * Resolve the header summary strip (max 5 badges + resolved description text,
	 * CHECKOUT-REWRITE CR-6) from the already-filtered Gateway_List_Response
	 * {@see build_recurring_channels_payload()} resolved for this request's `channels`
	 * -- no new network request, and the strip can never show a channel the customer
	 * cannot actually pick (CR-7 correction). `description` mirrors Classic's
	 * `Hooks::append_brand_icon_strip()` -- same `Brand_Strip_Service`, same
	 * `{methods}` token resolution, so both surfaces show identical header text.
	 *
	 * @param Gateway_List_Response|null $gateway_list_response        Already-filtered response, or null when no
	 *                                                                 channel picker is offered on this request
	 *                                                                 (non-whitelabel, renewal order, unsupported
	 *                                                                 subscription cart, or an API error/empty list).
	 * @param bool                       $offer_google_pay_on_checkout Whether Google Pay is currently offered on
	 *                                                                 Checkout Blocks.
	 *
	 * @return array{badges: array<int,array{gatewayID:int,name:string,iconUrl:string}>, summary_text: string}
	 */
	private function build_brand_strip( ?Gateway_List_Response $gateway_list_response, bool $offer_google_pay_on_checkout ): array {
		if ( null === $gateway_list_response ) {
			return [
				'badges'       => [],
				'summary_text' => '',
			];
		}

		$service = new Brand_Strip_Service();
		$badges  = $service->get_badges( $gateway_list_response, $offer_google_pay_on_checkout );

		if ( empty( $badges ) ) {
			return [
				'badges'       => [],
				'summary_text' => '',
			];
		}

		return [
			'badges'       => $badges,
			'summary_text' => $service->resolve_summary_text( (string) $this->gateway->get_description(), $gateway_list_response ),
		];
	}

	/**
	 * Computes the recurring-aware channel list + blocking message for a given
	 * `Recurring_Context` classification — shared by {@see get_payment_method_data()}
	 * (order-pay aware, static page-render snapshot) and
	 * {@see get_live_recurring_cart_data()} (cart-only, refreshed on every Store API
	 * cart mutation via `register_store_api_cart_extension()`).
	 *
	 * `RENEWAL_ORDER` and non-whitelabel both return an empty, unblocked channel list —
	 * rendering for the former is owned entirely elsewhere (never filtered/blocked here),
	 * and the latter never had a local channel picker to filter (classic mirrors this in
	 * `payment_fields()`).
	 *
	 * @param string     $classification     One of the `Recurring_Context` constants.
	 * @param string     $currency           ISO-4217 currency of the order/cart this
	 *                                       classification was computed for (same
	 *                                       source as `$classification` — see call sites).
	 * @param float      $amount             Order/cart total, same source as `$currency` —
	 *                                       used only for the zero-amount check in
	 *                                       `get_enabled_and_available_channels_for_currency()`.
	 * @param bool       $force_rebuild_cache Passed to `gateway_list()` only when
	 *                                        `$gateway_list_data` is not already supplied.
	 * @param array|null $gateway_list_data  Already-fetched raw Gateway List response to
	 *                                       reuse instead of fetching again (avoids a
	 *                                       second Gateway List lookup within the same
	 *                                       request) — null fetches it internally.
	 *
	 * @return array{channels: array, recurring_blocked: bool, recurring_blocked_message: string, gateway_list_response: Gateway_List_Response|null}
	 */
	private function build_recurring_channels_payload( string $classification, string $currency, float $amount, bool $force_rebuild_cache, ?array $gateway_list_data = null ): array {
		$unblocked_empty = [
			'channels'                  => [],
			'recurring_blocked'         => false,
			'recurring_blocked_message' => '',
			'gateway_list_response'     => null,
		];

		if ( Recurring_Context::UNSUPPORTED_SUBSCRIPTION_CART === $classification ) {
			return [
				'channels'                  => [],
				'recurring_blocked'         => true,
				'recurring_blocked_message' => Recurring_Context::get_unsupported_subscription_cart_message(),
				'gateway_list_response'     => null,
			];
		}

		if ( Recurring_Context::RENEWAL_ORDER === $classification || ! $this->gateway->is_whitelabel_mode_enabled() ) {
			return $unblocked_empty;
		}

		if ( null === $gateway_list_data ) {
			try {
				$gateway_list_data = $this->gateway->gateway_list( $force_rebuild_cache );
			} catch ( Exception $exception ) {
				return $unblocked_empty;
			}
		}

		if ( empty( $gateway_list_data ) ) {
			return $unblocked_empty;
		}

		$response = ( new Gateway_List_Response_Factory() )->create( $gateway_list_data );

		if ( Recurring_Context::ORDINARY === $classification
			|| Recurring_Context::SUPPORTED_SUBSCRIPTION_FIRST_PAYMENT === $classification
		) {
			$allowed_gateway_ids = Recurring_Context::SUPPORTED_SUBSCRIPTION_FIRST_PAYMENT === $classification
				? $this->gateway->get_recurring_context()->get_enabled_and_available_channels_for_currency( $currency, $amount <= 0.0 )
				: [];
			$response            = Gateway_List_Recurring_Filter::filter( $response, $classification, $allowed_gateway_ids );
		}

		$offer_gpay     = $this->should_offer_google_pay_for_blocks();
		$gpay_form_data = [];
		if ( $offer_gpay ) {
			try {
				$gpay_form_data = blue_media()
					->get_blue_media_gateway()
					->configure_google_pay();
			} catch ( Exception $exception ) {
				$gpay_form_data = null;
			}
		}

		$channels_mapped_for_blocks = ( new Gateway_List_Mapper_Block_Checkout(
			$response,
			is_array( $gpay_form_data ) ? $gpay_form_data : [],
			$offer_gpay
		) )->map_for_blocks();

		return [
			'channels'                  => $channels_mapped_for_blocks,
			'recurring_blocked'         => false,
			'recurring_blocked_message' => '',
			'gateway_list_response'     => $response,
		];
	}

	/**
	 * Registers the live, cart-triggered counterpart of `channels`/`recurring_blocked`
	 * on the Store API cart endpoint (`/wc/store/v1/cart`), under
	 * `extensions.bluemedia_recurring`. WooCommerce Blocks refetches this endpoint on
	 * every cart mutation (add/remove/quantity/coupon/shipping), which is what makes the
	 * channel list/blocking message react to a cart change without a page reload —
	 * `get_payment_method_data()` above only ever runs once, at the initial page render.
	 *
	 * Deliberately always classifies the SESSION CART (`classify_cart()`), never
	 * `classify_current_request()` — the Store API cart endpoint has no `order-pay` query
	 * var to read (it is a bare REST request, not a front-end page load), and
	 * conceptually represents the cart being purchased, not any specific existing order.
	 *
	 * @return void
	 */
	public function register_store_api_cart_extension(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			[
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => 'bluemedia_recurring',
				'data_callback'   => [ self::class, 'get_live_recurring_cart_data' ],
				'schema_callback' => static function (): array {
					return [
						'channels'                  => [
							'description' => __( 'Recurring-aware Autopay payment channel list for the current cart.', 'platnosci-online-blue-media' ),
							'type'        => [ 'array', 'null' ],
							'context'     => [ 'view', 'edit' ],
							'readonly'    => true,
						],
						'recurring_blocked'         => [
							'description' => __( 'Whether Autopay cannot process the current cart in its present shape.', 'platnosci-online-blue-media' ),
							'type'        => 'boolean',
							'context'     => [ 'view', 'edit' ],
							'readonly'    => true,
						],
						'recurring_blocked_message' => [
							'description' => __( 'Message to display when recurring_blocked is true.', 'platnosci-online-blue-media' ),
							'type'        => 'string',
							'context'     => [ 'view', 'edit' ],
							'readonly'    => true,
						],
					];
				},
				'schema_type'     => ARRAY_A,
			]
		);
	}

	/**
	 * `data_callback` for {@see register_store_api_cart_extension()}. Static because the
	 * Store API endpoint invokes it with no arguments, on a fresh request outside this
	 * class's own instance lifecycle — bootstraps a throwaway instance purely to reuse
	 * {@see build_recurring_channels_payload()} rather than duplicating it.
	 *
	 * @return array{channels: array, recurring_blocked: bool, recurring_blocked_message: string}
	 */
	public static function get_live_recurring_cart_data(): array {
		$instance = new self();
		$instance->maybe_bootstrap_gateway();

		if ( ! $instance->gateway instanceof Blue_Media_Gateway ) {
			return [
				'channels'                  => [],
				'recurring_blocked'         => false,
				'recurring_blocked_message' => '',
			];
		}

		$classification = $instance->gateway->get_recurring_context()->classify_cart();

		// Same cart/currency source classify_cart() itself reads internally.
		$currency = get_woocommerce_currency();
		$amount   = WC()->cart instanceof WC_Cart ? (float) WC()->cart->get_total( 'edit' ) : 0.0;

		// Cache-friendly (no forced rebuild) -- this callback fires on every cart
		// mutation while the customer is on the checkout page. Reuses the SAME cache
		// gateway_list() already maintains (shared with get_payment_method_data()'s
		// initial fetch since CR-1b); never a second, redundant Gateway List fetch
		// beyond what that cache's own TTL already governs.
		$payload = $instance->build_recurring_channels_payload( $classification, $currency, $amount, false );

		// The Store API schema registered in register_store_api_cart_extension() only
		// declares these 3 keys -- gateway_list_response exists for build_brand_strip()'s
		// page-render use (get_payment_method_data()) and is never needed by the live,
		// cart-only extension (the header does not re-render on cart mutation).
		unset( $payload['gateway_list_response'] );

		return $payload;
	}

	/**
	 * Same keys as {@see get_payment_method_data()} when the gateway instance is missing
	 * (e.g. race during bootstrap) so Blocks JS never receives a partial shape.
	 *
	 * Includes {@see get_payment_method_data()} `card_widget_config` as null.
	 */
	private function get_payment_method_data_when_gateway_unavailable(): array {
		$wc = WC();

		return [
			'title'                        => '',
			'description'                  => '',
			'icon_src'                     => blue_media()->get_plugin_images_url() . '/logo-autopay-banner.svg',
			'whitelabel'                   => false,
			'offer_google_pay_on_checkout' => false,
			'place_order_button_label'     => __( 'Pay with Autopay',
				'platnosci-online-blue-media' ),
			'supports'                     => [],
			'channels'                     => [],
			'recurring_blocked'            => false,
			'recurring_blocked_message'    => '',
			'messages'                     => $this->get_payment_method_messages(),
			'adminAjaxUrl'                 => esc_url( admin_url( 'admin-ajax.php' ) ),
			'nonce'                        => wp_create_nonce( Payment_Status_Controller::NONCE_ACTION ),
			// Sent alongside the nonce by the BLIK status poll. The nonce is bound to the
			// user id it was minted under, so creating an account at checkout invalidates
			// it mid-payment; this one is bound to the WooCommerce session instead and
			// survives that. See Payment_Status_Controller::get_session_token() (AP-192).
			'status_token'                 => Payment_Status_Controller::get_session_token(),
			'environment'                  => 'production',
			'shopBaseCountryCode'          => ( $wc && $wc->countries ) ? $wc->countries->get_base_country() : '',
			'card_widget_config'           => null,
			'brand_badges'                 => [],
			'brand_summary_text'           => '',
		];
	}

	/**
	 * Checkout Block messages (BLIK, GPay, card widget, etc.).
	 *
	 * Translations are resolved server-side via {@see __()} and the loaded `.mo` file,
	 * then exposed to React through `MessagesService` (no JS-side `wp_set_script_translations` needed).
	 */
	private function get_payment_method_messages(): array {
		return [
			'payment_failed'                          => __( 'Payment failed',
				'platnosci-online-blue-media' ),
			// Shown when the shop cannot determine the payment's outcome (a poll it could
			// not verify, a timeout, a transport error). Deliberately not a failure
			// message -- the outcome is decided by the ITN from Autopay. Same msgid as
			// Payment_Status_Response_Value_Object::get_unknown_status_message(), so
			// Classic and Blocks say the same thing.
			'payment_status_unknown'                  => __( 'Waiting for transaction confirmation.',
				'platnosci-online-blue-media' ),
			'no_payment_channel_selected'             => __( 'No payment channel selected.',
				'platnosci-online-blue-media' ),
			// Same msgid as the aria-label used on #shipping_method in Classic
			// Checkout (Payment_Channel_Renderer.php) -- one translation covers both surfaces.
			'payment_channel'                         => __( 'Payment channel',
				'platnosci-online-blue-media' ),
			'enter_the_blik_code'                     => __( 'Enter the BLIK code.',
				'platnosci-online-blue-media' ),
			'the_code_has_6_digits_note'              => __( "You'll find it in your banking app.",
				'platnosci-online-blue-media' ),
			'code_is_invalid_code_should_be_6_digits' => __( 'The code you provided is invalid. Code should be 6 digits.',
				'platnosci-online-blue-media' ),
			'accept_terms'                            => __( 'Please read and accept the',
				'platnosci-online-blue-media' ),
			'terms_and_conditions'                    => __( 'Terms & Conditions',
				'platnosci-online-blue-media' ),
			'pay_with_google_pay'                     => __( 'Pay with Google Pay',
				'platnosci-online-blue-media' ),
			'card_widget_wait_message'                => __( 'Enter your card details in the form above to place the order.',
				'platnosci-online-blue-media' ),
			'card_widget_fill_message'                => __( 'Complete the card form before placing the order.',
				'platnosci-online-blue-media' ),
			'card_payment_form_title'                 => __( 'Card payment form',
				'platnosci-online-blue-media' ),
			// Screen-reader-only hints (aria-describedby) for channel radios whose
			// selection requires a further action inside the checkout itself (type a
			// code, use an embedded widget, click a button) -- same msgids as Classic
			// (Channel_Item_Renderer.php), one translation covers both surfaces. Only
			// shown when that specific inline widget is actually active for the
			// current config (see ChannelItem.tsx/resolveAriaHint()), never hardcoded
			// per gateway ID alone -- e.g. no hint for BLIK/Google Pay/card when the
			// merchant uses their redirect variant instead.
			'blik_code_hint'                          => __( 'After selecting BLIK, enter the 6-digit code in the field below.',
				'platnosci-online-blue-media' ),
			'gpay_button_hint'                        => __( 'After selecting Google Pay, continue to the Google Pay button below to pay.',
				'platnosci-online-blue-media' ),
			'card_widget_hint'                        => __( 'After selecting card payment, fill in your card details in the form below.',
				'platnosci-online-blue-media' ),
			'bank_transfer_hint'                      => __( 'After selecting bank transfer, choose your bank from the list below.',
				'platnosci-online-blue-media' ),
		];
	}

	/**
	 * Whether Google Pay should be offered on Checkout Blocks.
	 *
	 * @return bool
	 */
	private function should_offer_google_pay_for_blocks(): bool {
		if ( ! $this->gateway->should_offer_google_pay_on_checkout() ) {
			return false;
		}

		return $this->is_terms_checkbox_enabled_in_checkout_block();
	}

	/**
	 * Whether the page currently being rendered is the checkout (and not the cart).
	 *
	 * Safe to call here: WooCommerce registers block assets from
	 * `AbstractBlock::render_callback()`, i.e. while rendering a concrete page, so the
	 * conditional tags are already resolved at this point.
	 *
	 * @return bool
	 */
	private function is_checkout_context(): bool {
		return function_exists( 'is_checkout' )
			&& is_checkout()
			&& ! ( function_exists( 'is_cart' ) && is_cart() );
	}

	/**
	 * Whether the checkout page's Terms & Conditions block has its checkbox enabled.
	 *
	 * @return bool
	 */
	private function is_terms_checkbox_enabled_in_checkout_block(): bool {
		if ( ! function_exists( 'has_block' ) || ! function_exists( 'parse_blocks' ) ) {
			return true;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post ) {
			return true;
		}

		if ( ! has_block( 'woocommerce/checkout', $post ) ) {
			return true;
		}

		$terms_block = $this->find_checkout_terms_block( parse_blocks( (string) $post->post_content ) );
		if ( null === $terms_block ) {
			return false;
		}

		return ! empty( $terms_block['attrs']['checkbox'] );
	}

	/**
	 * Recursively search parsed block tree for the checkout terms block.
	 *
	 * @param array<int,array<string,mixed>> $blocks Parsed block tree to search.
	 *
	 * @return array<string,mixed>|null
	 */
	private function find_checkout_terms_block( array $blocks ): ?array {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			if ( isset( $block['blockName'] ) && 'woocommerce/checkout-terms-block' === $block['blockName'] ) {
				return $block;
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$found = $this->find_checkout_terms_block( $block['innerBlocks'] );
				if ( null !== $found ) {
					return $found;
				}
			}
		}

		return null;
	}

	/**
	 * Detect gateway ID 1500 (cards) inside gatewayList/v3 payload.
	 *
	 * @param array<string, mixed> $gateway_list_response Raw API-decoded body.
	 */
	private function gateway_list_api_response_contains_card_channel( array $gateway_list_response ): bool {
		return Gateway_List_Channels::contains( $gateway_list_response, Blue_Media_Gateway::CARD_CHANNEL );
	}

	/**
	 * Snapshot for WidgetConnection-style clients (aligned with templates/card_widget.php `card_widget_data`).
	 *
	 * Only exposed when the card channel can appear on block checkout. Amount is the cart total at server render
	 * time; refresh from the cart client-side when totals change before paying.
	 *
	 * @param bool $has_card_channel Whether channel 1500 is present in the current gateway list response.
	 *
	 * @return array<string, mixed>|null
	 */
	private function build_card_widget_config_payload( bool $has_card_channel ): ?array {
		if ( ! $has_card_channel ) {
			return null;
		}

		if ( ! $this->gateway instanceof Blue_Media_Gateway ) {
			return null;
		}

		$cards_domain = Autopay_Urls::get_cards_domain( $this->gateway->resolve_is_test_mode() );

		return [
			'cardsDomain' => untrailingslashit( $cards_domain ),
			'serviceId'   => $this->gateway->get_service_id(),
			'amount'      => WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0.0,
			'currency'    => get_woocommerce_currency(),
			'language'    => substr( get_locale(), 0, 2 ),
		];
	}
}
