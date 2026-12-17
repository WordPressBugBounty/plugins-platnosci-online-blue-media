<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Plugin — main plugin class; boots the plugin, registers hooks, initializes the
 * WooCommerce payment gateway and the Checkout Blocks integration.
 *
 * @package Ilabs\BM_Woocommerce
 */

namespace Ilabs\BM_Woocommerce;

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry;
use Exception;

use Ilabs\BM_Woocommerce\Domain\Service\Ga4\Ga4_Hooks;
use Ilabs\BM_Woocommerce\Domain\Service\Product_Feed\Product_Feed;
use Ilabs\BM_Woocommerce\Domain\Service\Settings\Settings_Manager;
use Ilabs\BM_Woocommerce\Gateway\Webhook\Order_Remote_Status_Manager;
use Ilabs\BM_Woocommerce\Utilities\File_System\Log_Downloader;
use Ilabs\BM_Woocommerce\Utilities\Test_Connection\Async_Request as Connection_Testing_Controller;
use Ilabs\BM_Woocommerce\Data\Remote\Ga4_Service_Client;
use Ilabs\BM_Woocommerce\Domain\Service\Currency\Currency;
use Ilabs\BM_Woocommerce\Gateway\Currency\Payment_Currency_Context;
use Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles\Css_Editor;
use Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles\Css_Frontend;
use Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles\Custom_Css_Disabled_Notice;
use Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations\Custom_Css_5_2_0_Migration;
use Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations\Migration_Runner;
use Ilabs\BM_Woocommerce\Domain\Service\Ga4\Add_Product_To_Cart_Use_Case;
use Ilabs\BM_Woocommerce\Domain\Service\Ga4\Click_On_Product_Use_Case;
use Ilabs\BM_Woocommerce\Domain\Service\Ga4\Complete_Transation_Use_Case;
use Ilabs\BM_Woocommerce\Domain\Service\Ga4\Init_Checkout_Use_Case;
use Ilabs\BM_Woocommerce\Domain\Service\Ga4\Remove_Product_From_Cart_Use_Case;
use Ilabs\BM_Woocommerce\Domain\Service\Ga4\View_Product_On_List_Use_Case;
use Ilabs\BM_Woocommerce\Domain\Service\Settings\Currency_Tabs;
use Ilabs\BM_Woocommerce\Domain\Service\Settings\WC_Form_Fields_Integration;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Admin\Renewal_Order_Diagnostics_Panel;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Admin\Subscription_Diagnostics_Metabox;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Activation_Watchdog_Job;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Attempt_State_Store;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Deactivation_Retry_Job;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Fs_Lifecycle_Bridge;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Fs_Pause_Sync_Retry_Job;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Renewal_Attempt_Sweep;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Renewal_Failed_Order_Email_Cta;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Renewal_Status_Check_Job;
use Ilabs\BM_Woocommerce\Gateway\Recurring\Subscription_Cancellation_Listener;
use WPDesk\FlexibleSubscriptions\Subscription\Renewal\Renewal;
use Ilabs\BM_Woocommerce\Integration\Flexible_Subscriptions\Flexible_Subscriptions_Integration;
use Ilabs\BM_Woocommerce\Integration\Funnel_Builder\Funnel_Builder_Integration;
use Ilabs\BM_Woocommerce\Integration\Woocommerce_Blocks\WC_Gateway_Autopay_Blocks_Support;
use Ilabs\BM_Woocommerce\Utilities\Test_Connection\Strings;
use Ilabs\BM_Woocommerce\Helpers\Autopay_Urls;
use Ilabs\BM_Woocommerce\Gateway\Google_Pay\Google_Pay_Assets;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Abstract_Ilabs_Plugin;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Alerts;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Event_Chain\Event\Wc_Add_To_Cart;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Event_Chain\Event\Wc_Order_Status_Changed;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Event_Chain\Event\Wc_Remove_Cart_Item;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Event_Chain\Interfaces\Wc_Cart_Aware_Interface;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Event_Chain\Interfaces\Wc_Order_Aware_Interface;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Event_Chain\Interfaces\Wc_Product_Aware_Interface;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Features_Config_Interface;
use Isolated\BlueMedia\Ilabs\Ilabs_Plugin\Woocommerce_Logger;
use WC_Order;
use WC_Session;
use WC_Session_Handler;
use Ilabs\BM_Woocommerce\Controller\Payment_Status_Controller;
use WP_Post;
use WP_REST_Request;

/**
 * Boots the plugin: registers hooks, wires the WooCommerce gateway and the
 * Checkout Blocks payment method, and enqueues frontend/admin assets.
 */
class Plugin extends Abstract_Ilabs_Plugin {

	/**
	 * Active Autopay currency symbol for the current request.
	 *
	 * @var string
	 */
	private $blue_media_currency;

	/**
	 * Shared currency-manager singleton, lazily created by {@see get_currency_manager()}.
	 *
	 * @var Currency|null
	 */
	private static ?Currency $currency_manager = null;

	/**
	 * Shared admin "test connection" controller singleton, lazily created by
	 * {@see get_connection_testing_controller()}.
	 *
	 * @var Connection_Testing_Controller|null
	 */
	private static ?Connection_Testing_Controller $connection_testing_controller = null;

	/**
	 * Shared Flexible Subscriptions lifecycle-bridge singleton, lazily created by
	 * {@see get_fs_lifecycle_bridge()}.
	 *
	 * @var Fs_Lifecycle_Bridge|null
	 */
	private static ?Fs_Lifecycle_Bridge $fs_lifecycle_bridge = null;

	/**
	 * The registered Autopay WooCommerce gateway instance.
	 *
	 * @var Blue_Media_Gateway
	 */
	private static $blue_media_gateway;

	/**
	 * Shared admin log-download handler, lazily created by {@see get_file_downloader()}.
	 *
	 * @var Log_Downloader | null
	 */
	protected ?Log_Downloader $file_downloader = null;

	/**
	 * Whether the gateway was deactivated for the current frontend request
	 * (the payment's currency not selected for Autopay) -- set by
	 * {@see init_payment_gateway()}.
	 *
	 * @var bool
	 */
	private static bool $inactive_on_frontend = false;

	/**
	 * Resolve the plugin's WooCommerce logger, forcing it on when the global
	 * debug-enabled transient or admin debug setting is active.
	 *
	 * @param string|null $log_id Override log entry id; defaults to the plugin slug.
	 * @param bool        $force  Force logging on regardless of the debug setting.
	 *
	 * @return Woocommerce_Logger
	 */
	public function get_woocommerce_logger(
		?string $log_id = null,
		bool $force = false
	): Woocommerce_Logger {

		$transient_value = (string) get_transient( 'autopay_debug_enabled' );
		if ( 'on' === $transient_value ) {
			$force = true;
		}

		$settings = get_option( 'woocommerce_bluemedia_settings' );

		$log_id = apply_filters( 'autopay_log_id', $log_id );

		if ( ! $log_id ) {
			$log_id = $this->get_from_config( 'slug' );
		}

		$debug_mode = 'no';
		if ( is_array( $settings ) && isset( $settings['debug_mode'] ) ) {
			$debug_mode = $settings['debug_mode'];
		}

		$logger = new Woocommerce_Logger( $log_id );

		if ( 'yes' === $debug_mode || $force ) {
			$logger->set_null_logger( false );
		} else {
			$logger->set_null_logger( true );
		}

		return $logger;
	}

	/**
	 * Resolve the plugin's feature-flag configuration.
	 *
	 * @return Features_Config_Interface
	 */
	public function get_features_config(): Features_Config_Interface {
		return ( new Features() );
	}

	/**
	 * Boots the plugin: registers unconditional recovery/diagnostics hooks that must
	 * attach regardless of whether Autopay is currently offered at checkout, then --
	 * unless the gateway is hidden for this request -- initializes the payment
	 * gateway, remaining hooks, and frontend asset enqueueing.
	 *
	 * @throws Exception When a dependency required during plugin bootstrap fails to construct.
	 */
	protected function before_init() {
		// Ahead of the Store API guard below, and ahead of everything else here,
		// because a migration is about the store's stored state, not about what
		// this particular request is for. It must not depend on the request
		// being a non-REST one, on WooCommerce being loaded, or on the gateway
		// being offered at all.
		$this->init_version_migrations();

		$request_uri = $this->get_request_uri();
		if ( $request_uri && stripos( $request_uri,
				'wp-json/wc/v3' ) !== false ) {
			return;
		}

		$this->configure_third_party_integrations();
		$this->start_output_buffer_on_itn_request();

		// Registered here, unconditionally, and NOT inside
		// Blue_Media_Gateway's constructor. A bare Action Scheduler queue-runner
		// request (WP-Cron, the async-request runner, or WP-CLI) has no reason to call
		// WC()->payment_gateways() itself, so a gateway-constructor-only registration
		// would silently never attach when these jobs are due to run. Placed before the
		// `resolve_is_autopay_hidden()` guard below on purpose: whether the gateway is
		// currently offered at checkout has no bearing on whether already-active
		// subscriptions still need their recovery jobs to run.
		( new Renewal_Status_Check_Job() )->register();
		( new Renewal_Attempt_Sweep() )->register();

		// Same reasoning as the two registrations above -- FS's own
		// `init`-hooked `fsub/initialized` (activation), `fsub/subscription/cancel`
		// (scheduled end-of-period cancellation), and any bare Action Scheduler
		// worker running a previously-scheduled retry job are none of them
		// guaranteed to construct `Blue_Media_Gateway` on their own, so these four
		// registrations must not be deferred into the gateway's constructor.
		$this->get_fs_lifecycle_bridge()->register();
		( new Subscription_Cancellation_Listener() )->register();
		( new Deactivation_Retry_Job() )->register();
		( new Activation_Watchdog_Job() )->register();
		( new Fs_Pause_Sync_Retry_Job() )->register();

		// Admin-only diagnostics, unconditional for the same
		// reason as the registrations above -- `add_meta_boxes` on the FS subscription
		// screen/the WC order edit screen has no dependency on whether Autopay is
		// currently offered at checkout.
		( new Subscription_Diagnostics_Metabox() )->register();
		( new Renewal_Order_Diagnostics_Panel() )->register();

		// Same reasoning as the registrations above -- WooCommerce can render/send the
		// customer failed-order email from a context that never constructs
		// Blue_Media_Gateway on its own (an admin "resend email" action, or this
		// plugin's own Renewal_Status_Check_Job/Renewal_Attempt_Sweep Action Scheduler
		// workers reaching a `failed` transition), so this registration must not be
		// deferred into the gateway's constructor either.
		( new Renewal_Failed_Order_Email_Cta() )->register();

		if ( $this->resolve_is_autopay_hidden() ) {
			return;
		}
		add_action( 'woocommerce_blocks_loaded',
			[ $this, 'woocommerce_block_support' ] );

		$this->init_payment_gateway();
		$this->register_hooks();
		$this->get_connection_testing_controller()->handle();
		( new Payment_Status_Controller() )->handle();

		// A renewal order belonging to this integration
		// (payment_method=bluemedia, or -- covering the moment before that meta is
		// ever set -- an open card-recurring attempt) is never payable through some
		// OTHER installed WC gateway on order-pay. WC_Payment_Gateways::
		// get_available_payment_gateways() applies this filter fresh on every call,
		// including the one WC_Form_Handler::pay_action() itself makes to validate
		// $_POST['payment_method'] -- so this blocks selection at POST-time too, not
		// only in the rendered list. Scoped to renewal orders "belonging to us" only
		// -- never touches a subscription/renewal-order paid through a different
		// gateway (no global "no other PSP" rule).
		add_filter( 'woocommerce_available_payment_gateways', function ( array $gateways ) {
			if ( is_admin() || ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url( 'order-pay' ) ) {
				return $gateways;
			}

			// Authorized resolver, not a bare get_query_var( 'order-pay' ): `order-pay` is
			// a PUBLIC WooCommerce query var, so the raw read accepts any id appended to
			// any front-end URL. is_wc_endpoint_url() above only asks whether the var is
			// set, not whether the visitor may pay for that order.
			$order    = ( new Payment_Currency_Context() )->order_pay_order();
			$order_id = $order instanceof WC_Order ? $order->get_id() : 0;

			if ( ! $order instanceof WC_Order
				|| ! class_exists( Renewal::class )
				|| ! Renewal::is_renewal_order( $order )
			) {
				return $gateways;
			}

			$is_ours = 'bluemedia' === $order->get_payment_method()
				|| null !== ( new Attempt_State_Store() )->get_current_attempt( $order_id );

			if ( ! $is_ours ) {
				return $gateways;
			}

			return array_intersect_key( $gateways, [ 'bluemedia' => true ] );
		} );

		add_action( 'bm_cancel_failed_pending_order_after_one_hour',
			function ( $order_id ) {
				$order = wc_get_order( $order_id );
				wp_clear_scheduled_hook( 'bm_cancel_failed_pending_order_after_one_hour',
					[ $order_id ] );

				if ( ! $order instanceof WC_Order || ! $order->has_status( [ 'pending' ] ) ) {
					return;
				}

				// A renewal order with an open (not yet fully
				// released) card-recurring attempt must never be cancelled here.
				// get_current_attempt() returning a record at all -- regardless of its
				// state -- is exactly "not yet released": try_release_lock() only ever
				// deletes it for SUCCESS/FAILURE AFTER Recurring_Result_Applier has
				// finished applying the corresponding WC_Order side effects. A terminal
				// SUCCESS/FAILURE whose side effects are not yet applied is therefore
				// ALSO protected here, without inspecting `state` at all -- cancelling
				// in that narrow window would race Recurring_Result_Applier's own
				// payment_complete()/update_order_status() call for the very same
				// order. No second coordination mechanism is introduced: the existing
				// attempt-record lifecycle IS the coordination.
				if ( class_exists( Renewal::class ) && Renewal::is_renewal_order( $order )
					&& null !== ( new Attempt_State_Store() )->get_current_attempt( $order_id )
				) {
					blue_media()->get_woocommerce_logger()->log_debug(
						sprintf(
							'[bm_cancel_failed_pending_order_after_one_hour] [skip: unresolved recurring attempt] [order_id: %d]',
							$order_id
						)
					);

					return;
				}

				$payment_method = (string) $order->get_payment_method();
				$is_test_order  = '1' === (string) $order->get_meta( 'autopay_test_order' );

				if ( 'bluemedia' !== $payment_method && ! $is_test_order ) {
					blue_media()->get_woocommerce_logger()->log_debug(
						sprintf(
							'[bm_cancel_failed_pending_order_after_one_hour] [skip: foreign payment method] [order_id: %d] [payment_method: %s]',
							$order_id,
							$payment_method
						)
					);

					return;
				}

				if ( blue_media()->get_order_remote_status_manager()->is_success_or_applying( (int) $order_id ) ) {
					blue_media()->get_woocommerce_logger()->log_debug(
						sprintf(
							'[bm_cancel_failed_pending_order_after_one_hour] [skip: order paid or payment finalizing] [order_id: %d]',
							$order_id
						)
					);

					return;
				}

				$order->update_status( 'cancelled' );
				$order->add_order_note( __( 'Unpaid order cancelled - time limit reached.',
					'platnosci-online-blue-media' ) );
				$order->save();
			} );

		$this->get_file_downloader()->handle();

		// Frontend assets (including Google Pay) must be enqueued.
		add_action( 'wp_enqueue_scripts',
			[ $this, 'enqueue_frontend_scripts' ] );
	}

	/**
	 * Register the plugin's aggregate hook set.
	 *
	 * @return void
	 */
	private function register_hooks() {
		( new Hooks() )->init();
	}

	/**
	 * On the frontend, inject the admin-configured custom checkout CSS once the
	 * current request is confirmed to be the checkout page.
	 *
	 * @return void
	 */
	private function init_custom_css() {
		if ( ! is_admin() ) {
			add_action( 'wp', function () {
				if ( function_exists( 'wc_get_page_id' ) ) {
					$checkoutpage_id = wc_get_page_id( 'checkout' );

					global $wp_query;
					$post_obj = $wp_query->get_queried_object();
					if ( $post_obj instanceof WP_Post ) {
						$page_id = $post_obj->ID;
						if ( $checkoutpage_id === $page_id ) {
							( new Css_Frontend() )->include();
						}
					}
				} else {
					( new Css_Frontend() )->include();
				}
			} );
		}
	}

	/**
	 * Register the Checkout Blocks payment method and its Store API cart extension,
	 * unless the gateway was deactivated for this frontend request.
	 *
	 * @return void
	 */
	public function woocommerce_block_support() {
		$request_uri = $this->get_request_uri();
		if ( '' === $request_uri ) {
			return;
		}
		$current_url   = $request_uri;
		$search_phrase = 'order-received';
		if ( strpos( $current_url, $search_phrase ) !== false ) {
			return;
		}

		if ( class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			add_action(
				'woocommerce_blocks_payment_method_type_registration',
				function ( PaymentMethodRegistry $payment_method_registry ) {
					if ( false === self::$inactive_on_frontend ) {
						$payment_method_registry->register( new WC_Gateway_Autopay_Blocks_Support() );
					}
				}
			);

			if ( false === self::$inactive_on_frontend ) {
				// Live, cart-triggered counterpart of get_payment_method_data()'s
				// static `channels`/recurring fields -- see register_store_api_cart_extension()
				// for why this cannot simply be computed once at page render.
				( new WC_Gateway_Autopay_Blocks_Support() )->register_store_api_cart_extension();
			}
		}
	}

	/**
	 * Whether Autopay must be hidden from checkout for the current request --
	 * true when the admin-only restriction is enabled and the current visitor
	 * lacks admin capabilities. Never hides it for admin-area or ITN requests.
	 *
	 * @return bool
	 */
	private function resolve_is_autopay_hidden(): bool {
		if ( is_admin() || $this->is_itn_request() ) {
			return false;
		}

		$settings = get_option( 'woocommerce_bluemedia_settings' );

		if ( is_array( $settings ) && isset( $settings['autopay_only_for_admins'] ) ) {
			if ( 'yes' === $settings['autopay_only_for_admins'] ) {
				if ( ! function_exists( 'wp_get_current_user' ) ) {
					$this->require_wp_core_file( 'wp-includes/pluggable.php' );
					if ( ! function_exists( 'wp_get_current_user' ) ) {
						return false;
					}
				}
				$current_user = wp_get_current_user();

				if ( user_can( $current_user, 'manage_options' ) ) {
					blue_media()->get_woocommerce_logger()->log_debug(
						'[resolve_is_autopay_hidden] true' );

					return false;
				} else {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the current request is an Autopay ITN (Instant Transaction
	 * Notification) webhook call.
	 *
	 * @return bool
	 */
	private function is_itn_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ITN detection; read-only routing parameter; no state is changed.
		return isset( $_GET['wc-api'] ) && 'wc_gateway_bluemedia' === sanitize_key( wp_unslash( $_GET['wc-api'] ) );
	}

	/**
	 * Sanitized current request URI, or an empty string when unavailable.
	 *
	 * @return string
	 */
	private function get_request_uri(): string {
		if ( isset( $_SERVER['REQUEST_URI'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		}

		return '';
	}

	/**
	 * Cache-busting version for a plugin asset file: its own modification time
	 * when the file can be found on disk, falling back to the plugin version
	 * otherwise. The plugin version alone (used everywhere else in this method)
	 * never changes between releases of the SAME version, so browsers/CDNs kept
	 * serving a stale `frontend.css`/`front.js` after every CSS/JS-only commit
	 * during CHECKOUT-REWRITE -- Blocks never had this problem because its own
	 * webpack-generated `*.asset.php` files already carry a content-derived
	 * version (CR-7 live staging feedback: Blocks picked up changes, Classic did
	 * not).
	 *
	 * @param string $relative_path Path under the plugin root, e.g. 'assets/css/frontend.css'.
	 *
	 * @return string
	 */
	private function get_asset_version( string $relative_path ): string {
		$absolute_path = $this->get_plugin_dir() . $relative_path;
		$modified_time = file_exists( $absolute_path ) ? filemtime( $absolute_path ) : false;

		return false !== $modified_time ? (string) $modified_time : blue_media()->get_plugin_version();
	}

	/**
	 * Enqueue frontend checkout assets: the plugin's own CSS/JS, Google Pay's SDK
	 * and helper script when eligible, GA4 tracking, the campaign pixel, and the
	 * card widget/Google Pay payment-provider scripts on the checkout page.
	 *
	 * @throws Exception When a dependency required to enqueue frontend assets fails to construct.
	 */
	public function enqueue_frontend_scripts() {
		wp_enqueue_style( $this->get_plugin_prefix() . '_front_css',
			$this->get_plugin_css_url() . '/frontend.css',
			[],
			$this->get_asset_version( 'assets/css/frontend.css' ) );

		// 'wc-checkout' is a real dependency, not just defensive: front.js reads
		// the checked payment_method radio's state on document-ready, which only
		// reflects WC core's default-gateway selection once wc-checkout's own
		// ready handler (init_payment_methods()) has run. Without this listed,
		// WP has no reason to order the two scripts consistently relative to
		// each other, which let that read race WC's own init on this page's
		// previous script-order and left the channel list collapsed until the
		// customer switched gateways and back.
		wp_enqueue_script( $this->get_plugin_prefix() . '_front_js',
			$this->get_plugin_js_url() . '/front.js',
			[ 'jquery', 'wc-checkout' ],
			$this->get_asset_version( 'assets/js/front.js' ),
			true );

		$is_checkout_page       = function_exists( 'is_checkout' ) && is_checkout();
		$is_block_checkout_page = false;

		if ( $is_checkout_page && function_exists( 'has_block' ) ) {
			$post = get_post();
			if ( $post instanceof \WP_Post ) {
				$is_block_checkout_page = has_block( 'woocommerce/checkout', $post );
			}
		}

		// WooCommerce renders order-pay with the CLASSIC checkout form even when the checkout
		// page itself is built from the Checkout block, so that request needs everything the
		// classic branch below provides: `autopayGpay` (front.js reads it to keep the
		// place-order button suppressed while Google Pay is selected) and the Google Pay
		// loader, which templates/google_pay.php reads while rendering the channel list.
		// Without this, on a Checkout-block shop -- the WooCommerce default -- the loader only
		// reaches order-pay in the footer, as a dependency of the Blocks bundle, long after
		// that template has already run, and the Google Pay button never renders (AP-183).
		if ( $is_block_checkout_page
			&& function_exists( 'is_checkout_pay_page' )
			&& is_checkout_pay_page()
		) {
			$is_block_checkout_page = false;
		}

		if ( $is_checkout_page && ! $is_block_checkout_page ) {
			$gateway = blue_media()->get_blue_media_gateway();
			if ( $gateway instanceof \Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway ) {
				// is_checkout() is also true on order-pay, where the payment's currency is
				// the order's, not the shop's -- so the per-currency setting has to be keyed
				// by Payment_Currency_Context, exactly like Payment_Channel_Renderer does.
				$gpay_type = $gateway->get_option(
					Settings_Manager::get_currency_option_key( 'gpay_type',
						( new Payment_Currency_Context() )->resolve_code() ),
					'with_redirect'
				);

				wp_localize_script(
					$this->get_plugin_prefix() . '_front_js',
					'autopayGpay',
					[
						'gpayType' => $gpay_type,
					]
				);

				// Only the small local loader is enqueued, and only when the policy already
				// allows Google Pay. It issues no external request by itself: `pay.js` (and
				// with it any Google cookie) is injected from templates/google_pay.php, which
				// WooCommerce renders exactly when the Google Pay channel reaches the DOM.
				// This branch established the page context (classic checkout, not the cart);
				// the terms checkbox is read from the WooCommerce API here.
				if ( $gateway->get_google_pay_script_policy()->can_load(
					true,
					$gateway->should_offer_google_pay_on_checkout()
				) ) {
					Google_Pay_Assets::enqueue_loader();
				}
			}
		}

		$ga4_tracking_id = ( new Ga4_Service_Client() )->get_tracking_id();

		if ( $ga4_tracking_id ) {
			wp_enqueue_script( $this->get_plugin_prefix() . '_ga4',
				"https://www.googletagmanager.com/gtag/js?id=$ga4_tracking_id",
				[],
				'1.1',
				true );

			wp_localize_script( $this->get_plugin_prefix() . '_front_js',
				'blueMedia',
				[
					'ga4TrackingId' => $ga4_tracking_id,
				]
			);
		}

		if ( $this->get_autopay_option( 'campaign_tracking',
				'no' ) === 'yes' ) {

			$pixel_js_src = $this->get_product_feed()->get_pixel_js_src();

			if ( is_string( $pixel_js_src ) ) {
				wp_enqueue_script(
					$this->get_plugin_prefix() . '_autopay_pixel',
					$pixel_js_src,
					[],
					$this->get_plugin_version(),
					false
				);
			}
		}

		// Load checkout payment provider scripts.
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$is_block_checkout_page = false;
			if ( function_exists( 'has_block' ) ) {
				$post = get_post();
				if ( $post instanceof \WP_Post ) {
					$is_block_checkout_page = has_block( 'woocommerce/checkout', $post );
				}
			}

			$is_test      = 'yes' === $this->get_autopay_option( 'testmode', 'no' );
			$cards_domain = Autopay_Urls::get_cards_domain( $is_test );

			// Card widget script: classic checkout enqueues here; Checkout Block uses WC_Gateway_Autopay_Blocks_Support
			// so `autopay_card_widget` is registered as a dependency of `autopay-payments-blocks` and loads first.
			if ( ! $is_block_checkout_page ) {
				wp_enqueue_script(
					'autopay_card_widget',
					$cards_domain . '/widget-new/widget-communication.min.js',
					[ 'jquery' ],
					null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- External Autopay card widget CDN; version is managed by the Autopay payment infrastructure.
					true
				);
			}
		}
	}

	/**
	 * Enqueue the plugin's admin assets (settings page scripts/styles, test
	 * connection script) when on the Autopay settings tab.
	 *
	 * @throws Exception When a dependency required to enqueue admin assets fails to construct.
	 */
	public function enqueue_dashboard_scripts() {
		$current_screen = get_current_screen();

		if ( is_a( $current_screen,
				'WP_Screen' ) && 'woocommerce_page_wc-settings' === $current_screen->id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing parameter; no state is changed.
			if ( isset( $_GET['tab'] ) && sanitize_key( wp_unslash( $_GET['tab'] ) ) === 'checkout' ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing parameter; no state is changed.
				if ( isset( $_GET['section'] ) && sanitize_key( wp_unslash( $_GET['section'] ) ) === 'bluemedia' ) {

					Css_Editor::enqueue_scripts();

					wp_enqueue_script( $this->get_plugin_prefix() . '_admin_js',
						$this->get_plugin_js_url() . '/admin.js',
						[ 'jquery' ],
						blue_media()->get_plugin_version(),
						true );

					wp_enqueue_script( $this->get_plugin_prefix() . '_test_con_js',
						$this->get_plugin_js_url() . '/testConnection.js',
						[ 'jquery' ],
						blue_media()->get_plugin_version(),
						true );

					wp_localize_script( $this->get_plugin_prefix() . '_test_con_js',
						'autopayAuditData',
						[
							'adminAjaxUrl'        => esc_url( admin_url( 'admin-ajax.php' ) ),
							'adminAjaxActionName' => sanitize_text_field( Connection_Testing_Controller::AJAX_ACTION_NAME ),
							'strings'             => Strings::get_strings(),
						]
					);

					wp_localize_script( $this->get_plugin_prefix() . '_admin_js',
						'blueMedia',
						[
							'whitelabel_description' => WC_Form_Fields_Integration::get_whitelabel_description(),
						]
					);

					wp_enqueue_style( $this->get_plugin_prefix() . '_admin_css',
						$this->get_plugin_css_url() . '/admin.css',
						[],
						blue_media()->get_plugin_version()
					);

					// Vendored locally (finding F-10): loading this from the Autopay CDN let a
					// compromise of that single host inject CSS into every merchant's admin.
					// See assets/css/external/autopay/README.md for provenance and refresh steps.
					wp_enqueue_style( $this->get_plugin_prefix() . '_banner_css',
						$this->get_plugin_css_url() . '/external/autopay/autopay.css',
						[],
						blue_media()->get_plugin_version()
					);

					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing parameter; no state is changed.
					if ( isset( $_GET['bmtab'] ) && sanitize_key( wp_unslash( $_GET['bmtab'] ) ) === 'vas' ) {
						// Vendored locally -- see the F-10 note on the banner stylesheet above.
						wp_enqueue_style( $this->get_plugin_prefix() . '_vas_css',
							$this->get_plugin_css_url() . '/external/autopay/vas.css',
							[],
							blue_media()->get_plugin_version()
						);
					}
				}
			}
		}
	}

	/**
	 * Start an output buffer on an ITN request, so a stray warning/notice emitted
	 * before the plugin finishes handling it can't corrupt the XML response body.
	 *
	 * @return void
	 */
	private function start_output_buffer_on_itn_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ITN detection; read-only routing parameter; no state is changed.
		if ( isset( $_GET['wc-api'] ) && sanitize_key( wp_unslash( $_GET['wc-api'] ) ) === 'wc_gateway_bluemedia' && ! ob_get_level() ) {

			ob_start();
		}
	}

	/**
	 * Abstract_Ilabs_Plugin's `plugins_loaded` hook point -- intentionally empty;
	 * this plugin does its own initialization in {@see before_init()}/{@see init()}.
	 *
	 * @return void
	 */
	protected function plugins_loaded_hooks() {
	}

	/**
	 * Resolve the shop's Autopay currency, register the remaining `template_redirect`/
	 * order-cancellation hooks, reposition the gateway in the payment-method list on
	 * first activation, and load the custom checkout CSS. Disables the gateway
	 * (returns early) when the shop currency is not supported by Autopay.
	 *
	 * @throws Exception When plugin initialization fails to construct a required dependency.
	 */
	public function init() {
		$request_uri = $this->get_request_uri();
		if ( $request_uri && stripos( $request_uri,
				'wp-json/wc/v3' ) !== false ) {
			return;
		}

		$stat = $this->get_order_remote_status_manager();

		$this->init_product_feed();
		$this->check_woocommerce_version();
		$this->blue_media_currency = $this->resolve_blue_media_currency_symbol();

		if ( ! $this->blue_media_currency ) {
			$alerts = new Alerts();
			$msg    = sprintf(
				__( 'The selected currency is not supported by the Autopay payment gateway. The gateway has been disabled',
					'platnosci-online-blue-media' )
			);
			$alerts->add_error( 'Autopay: ' . $msg );

			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';

		add_action( 'template_redirect', [ $this, 'express_payment_gateway_init' ], 1 );
		add_action( 'template_redirect', [ $this, 'return_redirect_handler' ] );
		add_action( 'template_redirect', [ $this, 'blik0_timeout_handler' ] );

		add_filter( 'woocommerce_cancel_unpaid_order',
			[ $this, 'bm_woocommerce_cancel_unpaid_order_filter' ],
			10,
			2 );

		if ( get_option( 'bluemedia_activated' ) === '1' ) {
			$this->reposition_on_activate();
			update_option( 'bluemedia_activated', '0' );
		}

		$this->init_custom_css();
	}

	/**
	 * Register the one-time migrations a store goes through when it moves to a
	 * newer plugin version, and the admin notices they can raise.
	 *
	 * Called from before_init(), which runs while the plugin file is being
	 * loaded, so the `init` hook the runner attaches to is still ahead of us.
	 * Calling it from init() instead -- which IS the `init` callback -- registers
	 * a priority-1 callback on a hook already running at priority 10, and
	 * WordPress never calls it.
	 *
	 * @return void
	 */
	private function init_version_migrations() {
		( new Migration_Runner( [
			new Custom_Css_5_2_0_Migration(),
		] ) )->register();

		( new Custom_Css_Disabled_Notice() )->register();
	}

	/**
	 * Initialize the Autopay product feed.
	 *
	 * @return void
	 */
	private function init_product_feed() {
		$product_feed = new Product_Feed();

		$product_feed->init();
	}

	/**
	 * Register the Autopay gateway with WooCommerce, unless this store cannot take an
	 * Autopay payment in the currency THIS payment is in -- in which case the gateway is
	 * left out of the list and {@see $inactive_on_frontend} is set for the current
	 * frontend request.
	 *
	 * @return void
	 */
	private function init_payment_gateway() {
		add_filter( 'woocommerce_payment_gateways',
			function ( $gateways ) {
				// Same rule as Blue_Media_Gateway::is_available(), applied one level up so the
				// gateway is not even registered for a store whose currency Autopay cannot
				// take. Kept in one place: Payment_Currency_Context owns the rule.
				$currency_context = new Payment_Currency_Context();

				if ( false === is_admin()
					&& false === $currency_context->is_configured( $currency_context->resolve_code() )
				) {
					self::$inactive_on_frontend = true;

					return $gateways;
				}

				$gateways[]      = 'Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway';
				$order_key_found = '';
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing parameter used only for debug logging; no state is changed.
				if ( isset( $_GET['key'] ) ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing parameter used only for debug logging; no state is changed.
					$key_value = sanitize_text_field( wp_unslash( $_GET['key'] ) );
					if ( strpos( $key_value, 'wc_order_' ) === 0 ) {
						$order_key_found = sprintf( '[%s found in GET]',
							$key_value,
						);
					}
				}

				return $gateways;
			}
		);
	}

	/**
	 * Detect and trigger the Autopay express-payment redirect on template_redirect,
	 * before any HTML output. Works without autopay_express_payment URL param —
	 * uses order meta to determine redirect intent.
	 *
	 * @return void
	 */
	public function express_payment_gateway_init(): void {
		if ( wp_doing_ajax() || is_admin() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash
		$has_express_param = isset( $_GET['autopay_express_payment'] );

		if ( ! $has_express_param ) {
			$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;

			if ( ! $order_id && isset( $_GET['key'] ) ) {
				$order_id = function_exists( 'wc_get_order_id_by_order_key' )
					? (int) wc_get_order_id_by_order_key( sanitize_text_field( wp_unslash( $_GET['key'] ) ) )
					: 0;
			}

			if ( ! $order_id ) {
				return;
			}

			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;

			if ( ! $order instanceof WC_Order ) {
				return;
			}

			// Authorisation gate, same one return_redirect_handler() uses. `order_id` here
			// is a bare, sequential, enumerable identifier: without this check the handler
			// reads another customer's order meta (`bm_order_payment_params`,
			// `autopay_returned_from_payment`) for any id an anonymous visitor cares to
			// type, and turns the express-payment flag on in THEIR session off the back of
			// it. Nothing is written to the stranger's order and no key is echoed, which
			// is why the 2026-11-20 audit left it out of the hotfix -- but reading a
			// stranger's order at all is not something this endpoint ever needs to do, and
			// the gate it needs already exists one method below.
			if ( ! $this->request_may_access_order( $order ) ) {
				blue_media()->get_woocommerce_logger()->log_error(
					sprintf( '[express_payment_gateway_init] [refused: request not authorised for order] [order_id: %s]',
						$order->get_id()
					) );

				return;
			}

			if ( 'bluemedia' !== $order->get_payment_method() ) {
				return;
			}

			$meta = $order->get_meta( 'bm_order_payment_params', true );

			if ( empty( $meta ) || ! isset( $meta['params'] ) ) {
				return;
			}

			if ( '1' === (string) $order->get_meta( 'autopay_returned_from_payment', true ) ) {
				return;
			}

			$_GET['autopay_express_payment'] = '1';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash

		if ( ! function_exists( 'WC' ) || ! is_object( WC()->payment_gateways() ) ) {
			return;
		}

		WC()->payment_gateways()->get_available_payment_gateways();
	}

	/**
	 * Decide whether the CURRENT request is entitled to act on, and read the
	 * order_key of, a given order.
	 *
	 * Accepts exactly the three proofs WooCommerce itself recognises:
	 *
	 * 1. A matching `key` query parameter -- the order_key is WooCommerce's own
	 *    per-order bearer token (it is what guards the order-received and order-pay
	 *    pages), compared with hash_equals() to keep the check constant-time.
	 * 2. A logged-in customer who owns the order.
	 * 3. A guest whose WooCommerce session was the one that started this payment
	 *    (`bm_wc_order_id`), which covers the BLIK-0 / Google Pay / card-widget
	 *    flows that set it.
	 *
	 * Anything else -- notably a bare, guessable `OrderID` -- proves nothing and
	 * must be refused.
	 *
	 * @param WC_Order $order Order the request wants to act on.
	 *
	 * @return bool
	 */
	private function request_may_access_order( WC_Order $order ): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The order_key IS the authorisation token being verified here; a WP nonce cannot be added to URLs Autopay redirects to.
		$request_key = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';

		if ( '' !== $request_key && hash_equals( (string) $order->get_order_key(), $request_key ) ) {
			return true;
		}

		$customer_id = (int) $order->get_customer_id();

		if ( $customer_id > 0 && is_user_logged_in() && get_current_user_id() === $customer_id ) {
			return true;
		}

		if ( function_exists( 'WC' ) && is_object( WC()->session ) ) {
			$session_order_id = (int) WC()->session->get( 'bm_wc_order_id' );

			if ( $session_order_id > 0 && $session_order_id === (int) $order->get_id() ) {
				return true;
			}
		}

		// Fourth proof: Autopay's own signature on the browser return. The return URL
		// Autopay redirects to carries `ServiceID`, `OrderID` and a `Hash` --
		// sha256( "ServiceID|OrderID|<private key>" ), the same construction the ITN
		// handler already verifies with validate_itn_hash(). A `key` is NOT present on this
		// return for Pay-by-Link/transfer (confirmed on the sandbox), and the guest may be
		// on another device or an expired session, so this is the only proof available for
		// that flow -- and it is a strong one: an attacker with a bare OrderID cannot forge
		// the Hash without the private key, so the enumeration attack stays closed.
		if ( $this->request_carries_valid_autopay_return_hash( $order ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Verify the Autopay-signed browser return: `?...&ServiceID=&OrderID=&Hash=`.
	 *
	 * The Hash is sha256( implode( '|', [ ServiceID, OrderID ] ) . '|' . <private key> ),
	 * signed with the private key of the ServiceID that took the payment. We recompute it
	 * with the key bound to the order's own currency (the credential Autopay signed with)
	 * and compare constant-time. Only an authentic Autopay return can produce it; a request
	 * carrying a guessed OrderID cannot. The currency context is restored afterwards so a
	 * failed check leaves the rest of the request untouched.
	 *
	 * @param WC_Order $order Order the return claims to be for.
	 *
	 * @return bool
	 */
	private function request_carries_valid_autopay_return_hash( WC_Order $order ): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The Hash IS the authorisation token being verified here; a WP nonce cannot be added to URLs Autopay redirects to.
		$request_service_id = isset( $_GET['ServiceID'] ) ? sanitize_text_field( wp_unslash( $_GET['ServiceID'] ) ) : '';
		$request_hash       = isset( $_GET['Hash'] ) ? sanitize_text_field( wp_unslash( $_GET['Hash'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $request_service_id || '' === $request_hash ) {
			return false;
		}

		// Bound the signed-return proof to the window a genuine return happens in. The Hash
		// is static per order -- sha256( "ServiceID|OrderID|<private key>" ) never changes --
		// so without a time bound it would be an indefinitely replayable key-disclosure
		// oracle for anyone who ever observed the return URL (browser history, a server log,
		// the Autopay-side return hop). A real return lands within minutes of checkout; 24h
		// (the same window F-4 binds the order-pay resume signature to) covers every real
		// case -- a bank redirect, a slow completion -- while refusing a stale replay. The
		// order_key, logged-in-owner and session proofs above are unaffected by this bound.
		// Anchor the window to when the PAYMENT was initiated, not when the order was
		// created. A merchant can mail a pay link for an order raised days earlier, and
		// the guest returning from that bank redirect has no `key` and no session -- this
		// hash is their only proof. Anchoring on order creation refused those returns and
		// reintroduced exactly the guest Pay-by-Link degradation this proof was added to
		// fix. Falls back to order creation for orders written before this meta existed.
		$initiated_at = (int) $order->get_meta( 'bm_payment_initiated_at' );

		if ( $initiated_at <= 0 ) {
			$created = $order->get_date_created();

			$initiated_at = $created instanceof \WC_DateTime
				? $created->getTimestamp()
				: 0;
		}

		if ( $initiated_at <= 0 || ( time() - $initiated_at ) > DAY_IN_SECONDS ) {
			return false;
		}

		// Absolute cap on top of the per-attempt window. Because the Hash is static per
		// order, anchoring on initiation alone means every new payment attempt revives a
		// fresh 24h window for the SAME proof -- so a hash captured long ago (browser
		// history, a server log) would become usable again whenever the order is re-paid.
		// Re-initiating requires the order_key, which is already a stronger proof on its
		// own, so this is narrow -- but the oracle should still have a finite life. A
		// month comfortably covers a merchant's pay link while putting a hard ceiling on
		// how long an observed return URL stays worth anything.
		$created = $order->get_date_created();

		if ( ! $created instanceof \WC_DateTime
		     || ( time() - $created->getTimestamp() ) > ( 30 * DAY_IN_SECONDS ) ) {
			return false;
		}

		$gateway = $this->get_blue_media_gateway();

		if ( ! $gateway instanceof Blue_Media_Gateway ) {
			return false;
		}

		$order_currency    = (string) $order->get_currency();
		$previous_currency = blue_media()->resolve_blue_media_currency_symbol();

		// Verify with the credential bound to the order's currency -- the same one Autopay
		// signed the return with -- mirroring ITN_Webhook_Handler's reconfigure+setup.
		$resolved_currency = blue_media()->get_currency_manager()->reconfigure( $order_currency );
		$gateway->setup_variables();

		$configured_service_id = trim( (string) $gateway->get_service_id() );
		$configured_key        = trim( (string) $gateway->get_private_key() );

		$currency_configured = null !== $resolved_currency
			&& $resolved_currency->get_code() === $order_currency
			&& '' !== $configured_service_id
			&& '' !== $configured_key;

		$service_id_matches = $currency_configured
			&& hash_equals( $configured_service_id, $request_service_id );

		$is_valid = false;

		if ( $service_id_matches ) {
			$expected_hash = $gateway->hash_transaction_parameters(
				[ $configured_service_id, (string) $order->get_id() ]
			);

			$is_valid = hash_equals( (string) $expected_hash, $request_hash );
		}

		// Restore the currency context so a failed check has no side effect on the request.
		blue_media()->get_currency_manager()->reconfigure( (string) $previous_currency );
		$gateway->setup_variables();

		if ( ! $is_valid ) {
			blue_media()->get_woocommerce_logger()->log_warning(
				sprintf( '[request_carries_valid_autopay_return_hash] [rejected] [order_id: %s] [currency: %s]',
					$order->get_id(),
					$order_currency
				) );
		}

		return $is_valid;
	}


	/**
	 * Handle the Autopay "return to shop" redirect: resolve the order from the
	 * `key`/`OrderID` query params, mark it as returned-from-payment, and
	 * redirect to its order-received URL.
	 *
	 * @return void
	 */
	public function return_redirect_handler() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing parameter only; the order is authorised by request_may_access_order() below before any read of its key or any write.
		if ( isset( $_GET['bm_gateway_return'] ) ) {
			$order = null;

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing parameter only; authorised by request_may_access_order() below.
			if ( isset( $_GET['key'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing parameter only; authorised by request_may_access_order() below.
				$order_id = wc_get_order_id_by_order_key( sanitize_text_field( wp_unslash( $_GET['key'] ) ) );
				$order    = wc_get_order( $order_id );
				if ( $order instanceof WC_Order ) {
					$init_params = $order->get_meta( 'bm_transaction_init_params' );
					$order       = is_array( $init_params ) ? $order : null;
				}
			}

			// A bare, sequential `OrderID` proves nothing about who is asking, so it must
			// never be enough on its own. Resolve it only as a fallback and let
			// request_may_access_order() below decide whether this request may use it.
			// `! instanceof` rather than `null ===`: wc_get_order() returns FALSE for an
			// unresolvable key, and a stale `key` must still fall through to the OrderID
			// branch instead of dead-ending the return.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing parameter only; authorised by request_may_access_order() below.
			if ( ! $order instanceof WC_Order && isset( $_GET['OrderID'] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Routing parameter only; authorised by request_may_access_order() below.
				$order = wc_get_order( absint( wp_unslash( $_GET['OrderID'] ) ) );
				if ( $order instanceof WC_Order ) {
					$init_params = $order->get_meta( 'bm_transaction_init_params' );
					$order       = is_array( $init_params ) ? $order : null;
				}
			}

			// Authorisation gate. Without it this handler is an unauthenticated oracle: it
			// writes order meta and then redirects to an order-received URL that carries the
			// order_key, so anyone able to guess an order id could harvest that key -- and
			// with it the customer's full order details -- for every order in the shop.
			if ( $order instanceof WC_Order && ! $this->request_may_access_order( $order ) ) {
				blue_media()->get_woocommerce_logger()->log_error(
					sprintf( '[return_redirect_handler] [refused: request not authorised for order] [order_id: %s]',
						$order->get_id()
					) );

				return;
			}

			if ( $order ) {

				blue_media()->get_woocommerce_logger()->log_debug(
					sprintf( '[return_redirect_handler] [order: %s]',
						$order->get_id()
					) );

				$order->add_meta_data( 'autopay_returned_from_payment', '1' );
				$order->save_meta_data();
				$finish_url = $order->get_meta( 'autopay_order_received_url' );
				if ( empty( $finish_url ) || '#' === $finish_url ) {
					$finish_url = $order->get_meta( 'autopay_original_order_received_url' );
					if ( empty( $finish_url ) ) {
						$finish_url = $order->get_checkout_order_received_url();
					}
				}

				blue_media()->get_woocommerce_logger()->log_debug(
					sprintf( '[return_redirect_handler] [doing redirect] [url: %s]',
						$finish_url
					) );

				wp_safe_redirect( $finish_url );
				exit;
			}
		}
	}

	/**
	 * Mark the order as failed when Autopay reports a BLIK-0 confirmation timeout.
	 *
	 * The order_key in the URL is the authorisation (this is a link the plugin itself
	 * builds during the BLIK-0 flow), but a bearer token says only WHO may ask -- not
	 * that the request makes sense for the order's current state. Without the guards
	 * below, anyone holding a pay link (the customer, or whoever that link was
	 * forwarded to) could replay it at any later time and force the order to `failed`,
	 * including an order that has since been paid and completed. A merchant acting on
	 * that status would be reacting to a state the customer, not the payment, produced.
	 *
	 * So the transition is narrowed to the situation it was written for: our own
	 * gateway, an order that still needs payment, and an order that has not already
	 * been settled by an ITN.
	 *
	 * @return void
	 */
	public function blik0_timeout_handler() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- WooCommerce order key ($_GET['key']) acts as an unguessable per-order token; this URL is generated by the plugin itself during BLIK-0 flow and Autopay redirects back to it. WP nonce cannot be added to Autopay redirect URLs.
		if ( isset( $_GET['key'] ) && isset( $_GET['blik0_timeout'] )
			&& '1' === sanitize_key( wp_unslash( $_GET['blik0_timeout'] ) ) ) {
			$order_id = wc_get_order_id_by_order_key( sanitize_text_field( wp_unslash( $_GET['key'] ) ) );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof WC_Order ) {
				return;
			}

			if ( 'bluemedia' !== $order->get_payment_method() ) {
				return;
			}

			$gateway = $this->get_blue_media_gateway();

			// The gateway registers itself from its own constructor, so it is null until
			// WooCommerce has built the gateway list -- which has not happened on every
			// request that can reach template_redirect. Calling into it unguarded is a
			// fatal error on the customer's return page.
			if ( ! $gateway instanceof Blue_Media_Gateway ) {
				blue_media()->get_woocommerce_logger()->log_error(
					sprintf(
						'[blik0_timeout_handler] [refused: gateway not initialised] [order_id: %s]',
						$order->get_id()
					) );

				return;
			}

			// Allow-list of the states a BLIK-0 confirmation timeout may transition FROM:
			// the states in which this gateway is still waiting to be paid.
			//
			// needs_payment() is too narrow -- it covers only `pending` and `failed`,
			// while a PENDING ITN moves the order to whatever
			// `wc_payment_status_on_bm_pending` is set to (commonly `on-hold`), which is
			// exactly where a genuinely abandoned BLIK-0 ends up. Using it meant a real
			// timeout was never recorded on those shops.
			//
			// is_paid() is too wide -- it covers only `processing` and `completed`, so
			// `cancelled` and `refunded` would stay reachable and a leaked order_key
			// could drag a refunded order back to `failed`.
			//
			// Naming the states explicitly, and taking the waiting state from the shop's
			// own setting rather than guessing it, keeps both ends closed.
			// Resolve the waiting status for the ORDER's currency, not the currency that
			// happens to be configured on this request. get_currency_aware_option() keys
			// off the ambient context, and nothing reconfigures it here -- while
			// ITN_Webhook_Handler DOES reconfigure to the order's currency before writing
			// the status. On a shop with a per-currency
			// `wc_payment_status_on_bm_pending` the two would disagree, and a timeout for
			// a foreign-currency order would be refused again.
			$currency_key = Settings_Manager::get_currency_option_key(
				'wc_payment_status_on_bm_pending',
				$order->get_currency()
			);

			$pending_status = (string) $gateway->get_option( $currency_key, '' );

			if ( '' === $pending_status ) {
				$pending_status = (string) $gateway->get_option( 'wc_payment_status_on_bm_pending', 'pending' );
			}

			$pending_status = str_replace( 'wc-', '', $pending_status );

			$allowed_from = array_unique( array_filter( [ 'pending', 'failed', $pending_status ] ) );

			if ( ! in_array( $order->get_status(), $allowed_from, true ) ) {
				blue_media()->get_woocommerce_logger()->log_warning(
					sprintf(
						'[blik0_timeout_handler] [refused: status not awaiting payment] [order_id: %s] [status: %s] [allowed: %s]',
						$order->get_id(),
						$order->get_status(),
						implode( ',', $allowed_from )
					) );

				return;
			}

			// An ITN already decided this payment's outcome; a client-side timeout must
			// not overrule the authenticated notification that settled it. Only a
			// TERMINAL status counts as decided: PENDING is precisely the state BLIK-0
			// sits in while the customer is being asked to confirm on their phone
			// (ITN_Webhook_Handler writes it, Payment_Status_Controller renders it as
			// "check your device"), and the timeout this handler exists to record is the
			// customer never confirming. Treating PENDING as settled would leave every
			// genuine BLIK-0 timeout stuck in `pending` forever.
			$itn_status = (string) $order->get_meta( 'bm_order_itn_status' );

			if ( in_array(
				$itn_status,
				[ Blue_Media_Gateway::ITN_SUCCESS_STATUS_ID, Blue_Media_Gateway::ITN_FAILURE_STATUS_ID ],
				true
			) ) {
				blue_media()->get_woocommerce_logger()->log_warning(
					sprintf(
						'[blik0_timeout_handler] [refused: ITN already resolved this order] [order_id: %s] [itn_status: %s]',
						$order->get_id(),
						$itn_status
					) );

				return;
			}

			$gateway->update_order_status(
				$order,
				'failed',
				__( 'Autopay BLIK-0: Timed out while waiting for confirmation.', 'platnosci-online-blue-media' )
			);
			$order->save();
		}
	}

	/**
	 * `woocommerce_cancel_unpaid_order` filter: never auto-cancel an unpaid
	 * Autopay order (its own timeout/ITN flow owns that decision), pass through
	 * WooCommerce's own default for every other payment method.
	 *
	 * @param bool     $cancel_order WooCommerce's own default cancel decision.
	 * @param WC_Order $order        The unpaid order being considered for cancellation.
	 *
	 * @return bool
	 */
	public function bm_woocommerce_cancel_unpaid_order_filter(
		$cancel_order,
		$order
	) {
		if ( 'bluemedia' === $order->get_payment_method() ) {
			return false;
		}

		return $cancel_order;
	}

	/**
	 * Store a value in the WooCommerce session, under a key namespaced to this
	 * plugin's slug.
	 *
	 * @param string $key   Cache key, namespaced internally to this plugin's slug.
	 * @param mixed  $value Value to store.
	 *
	 * @throws Exception When the WooCommerce session cannot be initialized.
	 */
	public function update_payment_cache( string $key, $value ) {
		$session = WC()->session;
		if ( ! $session ) {
			$session = new WC_Session_Handler();
			$session->init();
		}
		$session->set( $this->get_from_config( 'slug' ) . '_' . $key, $value );
	}

	/**
	 * Read a value previously stored by {@see update_payment_cache()}.
	 *
	 * @param string $key Cache key, namespaced internally to this plugin's slug.
	 *
	 * @throws Exception When the WooCommerce session cannot be initialized.
	 */
	public function get_from_payment_cache( string $key ) {
		$session = WC()->session;
		if ( ! $session ) {
			WC()->initialize_session();
			$session = WC()->session;
		}

		return $session->get( $this->get_from_config( 'slug' ) . '_' . $key );
	}

	/**
	 * Resolve the active Autopay currency code: the admin's selected currency tab
	 * in wp-admin, or the shop's current currency on the frontend.
	 *
	 * @return string|null
	 */
	public function resolve_blue_media_currency_symbol(): ?string {
		if ( is_admin() ) {
			$currency_tabs = new Currency_Tabs();

			return $currency_tabs->get_active_tab_currency()
				? $currency_tabs->get_active_tab_currency()->get_code()
				: null;
		}

		$shop_currency = self::get_currency_manager()->get_shop_currency();

		return $shop_currency ? $shop_currency->get_code() : null;
	}

	/**
	 * Currency code resolved for the current request by {@see resolve_blue_media_currency_symbol()}.
	 *
	 * @return string
	 */
	public function get_blue_media_currency(): string {
		return $this->blue_media_currency;
	}

	/**
	 * WooCommerce plugin-activation hook: flag the gateway to reposition itself
	 * in the payment-method list on next {@see init()}, and install this
	 * plugin's database schema.
	 *
	 * @return void
	 */
	public function plugin_activate_actions() {
		update_option( 'bluemedia_activated', '1' );

		$this->get_order_remote_status_manager()->install_db_schema();
	}

	/**
	 * Move the Autopay gateway to the front of WooCommerce's saved payment-method
	 * order on plugin activation, just after the WooCommerce Payments promotion
	 * slot when present, then renumber the remaining entries to close the gap.
	 *
	 * @return void
	 */
	private function reposition_on_activate() {
		$id    = 'bluemedia';
		$array = (array) get_option( 'woocommerce_gateway_order' );

		if ( array_key_exists( 'pre_install_woocommerce_payments_promotion',
				$array ) && 0 === $array['pre_install_woocommerce_payments_promotion'] ) {
			$starts_at = 1;
		} else {
			$starts_at = 0;
		}

		if ( array_key_exists( $id, $array ) ) {
			if ( 0 !== $array[ $id ] ) {
				unset( $array[ $id ] );
			} else {
				return;
			}
		}

		foreach ( $array as $key => &$value ) {
			if ( 'pre_install_woocommerce_payments_promotion' !== $key ) {
				++$value;
			}
		}

		$array[ $id ]  = $starts_at;
		$flipped_array = array_flip( $array );
		ksort( $flipped_array );

		$normalized_array = [];
		$counter          = 0;
		foreach ( $flipped_array as $value ) {
			$normalized_array[ $counter++ ] = $value;
		}
		$array = array_flip( $normalized_array );

		update_option( 'woocommerce_gateway_order', $array );
	}

	/**
	 * Register the Autopay gateway instance constructed by WooCommerce, so other
	 * code can reach it via {@see get_blue_media_gateway()} instead of
	 * re-instantiating it.
	 *
	 * @param Blue_Media_Gateway $blue_media_gateway The constructed gateway instance.
	 *
	 * @return void
	 */
	public function set_bluemedia_gateway(
		Blue_Media_Gateway $blue_media_gateway
	) {
		self::$blue_media_gateway = $blue_media_gateway;
	}

	/**
	 * The registered Autopay gateway instance, or null before WooCommerce has
	 * constructed it.
	 *
	 * @return Blue_Media_Gateway | null
	 */
	public function get_blue_media_gateway(): ?Blue_Media_Gateway {
		return self::$blue_media_gateway;
	}

	/**
	 * Surface an admin alert when the installed WooCommerce version predates
	 * Checkout Blocks support.
	 *
	 * @return void
	 */
	private function check_woocommerce_version() {
		if ( defined( 'WC_VERSION' ) ) {
			if ( version_compare( WC_VERSION, '8.1.0', '<' ) ) {
				$alerts = new Alerts();
				$msg    = sprintf(
					__( 'The block-based payment module will not work with the installed version of Woocommerce. Install at least 8.1.0 version.',
						'platnosci-online-blue-media' )
				);
				$alerts->add_error( 'Autopay: ' . $msg );
			}
		}
	}

	/**
	 * Initialize third-party integrations (CartFlows/Funnel Builder, Flexible
	 * Subscriptions).
	 *
	 * @return void
	 */
	private function configure_third_party_integrations(): void {
		( new Funnel_Builder_Integration() )->init();
		( new Flexible_Subscriptions_Integration() )->init();
	}

	/**
	 * Shared `Currency` singleton.
	 *
	 * @return Currency
	 */
	public function get_currency_manager(): Currency {
		if ( ! self::$currency_manager ) {
			self::$currency_manager = new Currency();
			self::$currency_manager->init();
		}

		return self::$currency_manager;
	}

	/**
	 * Shared `Fs_Lifecycle_Bridge` singleton. Must be the SAME
	 * instance whose `register()` observed `fsub/initialized` — every caller that
	 * needs `pause()` (RPDN_Webhook_Handler, Recurring_Result_Applier's late-SUCCESS
	 * guard) MUST go through this accessor, never `new Fs_Lifecycle_Bridge()`.
	 */
	public function get_fs_lifecycle_bridge(): Fs_Lifecycle_Bridge {
		if ( ! self::$fs_lifecycle_bridge ) {
			self::$fs_lifecycle_bridge = new Fs_Lifecycle_Bridge();
		}

		return self::$fs_lifecycle_bridge;
	}

	/**
	 * Shared admin "test connection" controller singleton.
	 *
	 * @return Connection_Testing_Controller
	 */
	public function get_connection_testing_controller(): Connection_Testing_Controller {
		if ( ! self::$connection_testing_controller ) {
			self::$connection_testing_controller = new Connection_Testing_Controller();
		}

		return self::$connection_testing_controller;
	}

	/**
	 * Read an Autopay setting: through the live gateway instance when it's
	 * already constructed, falling back to the raw stored option otherwise.
	 *
	 * @param string $key            Setting key.
	 * @param mixed  $default_value  Value to return when the setting is unset.
	 *
	 * @return mixed
	 */
	public function get_autopay_option( string $key, $default_value = null ) {
		if ( $this->get_blue_media_gateway() ) {
			return $this->get_blue_media_gateway()
			            ->get_option( $key, $default_value );
		} else {
			$settings = get_option( 'woocommerce_bluemedia_settings' );
			if ( is_array( $settings ) && ! empty( $settings[ $key ] ) ) {
				return $settings[ $key ];
			}

			return $default_value;
		}
	}

	/**
	 * Write an Autopay setting: through the live gateway instance when it's
	 * already constructed, falling back to the raw stored option otherwise.
	 *
	 * @param string $key   Setting key.
	 * @param mixed  $value Value to store.
	 *
	 * @return void
	 */
	public function update_autopay_option( string $key, $value ): void {
		blue_media()->get_woocommerce_logger()->log_debug(
			sprintf( '[Plugin] [update_autopay_option] [%s]',
				wp_json_encode( [
					'key'   => $key,
					'value' => $value,
				] ),
			) );
		if ( $this->get_blue_media_gateway() ) {
			$this->get_blue_media_gateway()->update_option( $key, $value );
		} else {
			$settings = get_option( 'woocommerce_bluemedia_settings' );
			if ( is_array( $settings ) ) {
				$settings[ $key ] = $value;
				update_option( 'woocommerce_bluemedia_settings', $settings );
			}
		}
	}

	/**
	 * New `Order_Remote_Status_Manager` instance (stateless; safe to construct
	 * on every call).
	 *
	 * @return Order_Remote_Status_Manager
	 */
	public function get_order_remote_status_manager(): Order_Remote_Status_Manager {
		return new Order_Remote_Status_Manager();
	}

	/**
	 * New `Product_Feed` instance (stateless; safe to construct on every call).
	 *
	 * @return Product_Feed
	 */
	public function get_product_feed(): Product_Feed {
		return new Product_Feed();
	}

	/**
	 * Shared admin log-download handler singleton.
	 *
	 * @return Log_Downloader
	 */
	public function get_file_downloader(): Log_Downloader {
		if ( ! $this->file_downloader ) {
			$file_downloader       = new Log_Downloader();
			$this->file_downloader = $file_downloader;
		}

		return $this->file_downloader;
	}
}
