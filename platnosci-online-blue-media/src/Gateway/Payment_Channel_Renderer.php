<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Payment_Channel_Renderer — renders Autopay payment channel selection UI.
 *
 * @package Ilabs\BM_Woocommerce\Gateway
 */

namespace Ilabs\BM_Woocommerce\Gateway;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway_List_Response;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group_Factory;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway as View_Model_Gateway;
use Ilabs\BM_Woocommerce\Domain\Service\Gateway_List\Channel_Order_Service;
use Ilabs\BM_Woocommerce\Domain\Service\Settings\Settings_Manager;
use Ilabs\BM_Woocommerce\Gateway\Currency\Payment_Currency_Context;
use Ilabs\BM_Woocommerce\Gateway\Rendering\Bank_Tile_Renderer;
use Ilabs\BM_Woocommerce\Gateway\Rendering\Channel_Item_Renderer;
use Ilabs\BM_Woocommerce\Gateway\Rendering\Channel_List_Renderer;
use Ilabs\BM_Woocommerce\Gateway\Rendering\Checkout_Script_Registrar;
use Ilabs\BM_Woocommerce\Helpers\Autopay_Urls;

/**
 * Renders the payment channel selection UI for checkout and admin panel.
 */
class Payment_Channel_Renderer {

	/**
	 * The main Autopay gateway instance.
	 *
	 * @var Blue_Media_Gateway
	 */
	private Blue_Media_Gateway $gateway;

	/**
	 * Cached HTML snippet for inline BLIK-0 form.
	 *
	 * @var string|null
	 */
	private ?string $blik_inline_template = null;

	/**
	 * Cached HTML snippet for inline BLIK Recurring form.
	 *
	 * @var string|null
	 */
	private ?string $blik_recurring_inline_template = null;

	/**
	 * Cached Google Pay inline template/data.
	 *
	 * @var string|null
	 */
	private ?string $gpay_inline_template = null;

	/**
	 * Cached Card Widget inline template.
	 *
	 * @var string|null
	 */
	private ?string $card_widget_inline_template = null;

	/**
	 * Shared channel ordering/slugging logic (also used by Checkout Blocks).
	 *
	 * @var Channel_Order_Service
	 */
	private Channel_Order_Service $channel_order_service;

	/**
	 * Constructor.
	 *
	 * @param Blue_Media_Gateway $gateway The main Autopay gateway instance.
	 */
	public function __construct( Blue_Media_Gateway $gateway ) {
		$this->gateway               = $gateway;
		$this->channel_order_service = new Channel_Order_Service();
	}

	/**
	 * Render payment channels for the classic WooCommerce checkout (v3 layout).
	 *
	 * @param Gateway_List_Response $gateway_list_response  The gateway list API response.
	 * @param array                 $temporary_ignore_this_param Unused legacy parameter.
	 *
	 * @return void
	 */
	public function render_channels_v3( // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- pre-existing legacy/back-compat trailing parameter; out of scope for AP-180-1.
		Gateway_List_Response $gateway_list_response,
		array $temporary_ignore_this_param = array()
	) {
		$group_arr = ( new View_Model_Group_Factory() )->create(
			$gateway_list_response,
			true
		);
		$group_arr = $this->channel_order_service->sort_groups( $group_arr );
		$group_arr = $this->remove_google_pay_channel_when_terms_disabled( $group_arr );
		$group_arr = $this->apply_special_gateway_descriptions( $group_arr );

		// Single source of truth for gateway IDs/timer config referenced by front.js --
		// must run before front.js is printed (it's enqueued in_footer); this render
		// always happens earlier, in the page body.
		( new Checkout_Script_Registrar( $this->gateway ) )->localize_config();

		blue_media()->get_woocommerce_logger( 'bm_debug_group_arr' )->log_debug(
			sprintf( '$group_arr: %s', wp_json_encode( $this->summarize_groups_for_logging( $group_arr ) ) )
		);

		( new Channel_List_Renderer(
			new Channel_Item_Renderer(),
			new Bank_Tile_Renderer()
		) )->render( $group_arr );
	}

	/**
	 * Build a plain-array summary of view-model groups for debug logging.
	 *
	 * `View_Model_Group`/`Gateway` expose only private properties behind getters, so
	 * `wp_json_encode()`-ing them directly yields empty `{}` entries -- this pulls out
	 * just the fields useful for diagnosing which channels actually reached the
	 * renderer (e.g. confirming a recurring channel was filtered out upstream).
	 *
	 * @param View_Model_Group[] $groups The groups to summarize.
	 *
	 * @return array<int, array{title: string, gateways: array<int, array{gateway_id: int, name: string}>}>
	 */
	private function summarize_groups_for_logging( array $groups ): array {
		$summary = [];

		foreach ( $groups as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}

			$gateways = [];
			foreach ( $group->getGateways() as $gateway ) {
				if ( ! $gateway instanceof View_Model_Gateway ) {
					continue;
				}

				$gateways[] = [
					'gateway_id' => $gateway->getGatewayID(),
					'name'       => $gateway->getName(),
				];
			}

			$summary[] = [
				'title'    => $group->getTitle(),
				'gateways' => $gateways,
			];
		}

		return $summary;
	}

	/**
	 * Render payment channels for the WooCommerce admin panel.
	 *
	 * @param Gateway_List_Response $gateway_list_response The gateway list API response.
	 *
	 * @return void
	 */
	public function render_channels_for_admin_panel(
		Gateway_List_Response $gateway_list_response
	) {
		$group_arr = ( new View_Model_Group_Factory() )->create( $gateway_list_response );
		$group_arr = $this->channel_order_service->sort_groups( $group_arr );

		echo '<ul id="shipping_method" class="woocommerce-shipping-methods payment_box payment_box_wpadmin payment_method_bacs bm-payment-channels__wrapper">';

		// Iterate over groups and render each payment channel in the admin panel.
		foreach ( $group_arr as $group ) {
			// phpcs:ignore Squiz.PHP.CommentedOutCode.Found -- Type hint for IDE.
			/* @var View_Model_Group $group */
			$expandable_group = $group->isToggled();
			$group_slug       = $this->channel_order_service->get_group_slug( $group );

			if ( empty( $group->getGateways() ) ) {
				continue;
			}

			if ( $this->channel_order_service->is_split_group( $group ) ) {
				foreach ( $group->getGateways() as $gateway ) {
					if ( ! $gateway instanceof View_Model_Gateway ) {
						continue;
					}

					$gateway_slug = $this->channel_order_service->get_gateway_slug( $gateway );

					printf(
						"<li class='bm-payment-channel bm-group-%s' data-slug='%s'><ul class='bm-payment-channel__wrapper'>",
						esc_attr( $gateway_slug ),
						esc_attr( $gateway_slug ),
					);

					printf(
						'<li class="bm-payment-channel__item bm-inside-single-item">
							<img class="bm-payment-channel__logo" src="%s" alt="%s">
							<p class="bm-payment-channel__desc bm-inside-single-item">%s</p>
						</li>',
						esc_url( $gateway->getIconUrl() ),
						esc_attr( $gateway->getName() ),
						esc_html( $gateway->getName() ),
					);

					echo '</ul></li>';
				}

				continue;
			}

			printf(
				"<li class='bm-payment-channel bm-group-%s%s' data-slug='%s'><ul class='bm-payment-channel__wrapper'>",
				esc_attr( $group_slug ),
				$expandable_group ? ' bm-group-expandable' : '',
				esc_attr( $group_slug )
			);

			if ( $expandable_group ) {
				printf(
					"<p class='bm-group-name'>%s</p>",
					esc_html( $group->getTitle() )
				);
			}

			foreach ( $group->getGateways() as $item ) {
				if ( ! $item instanceof View_Model_Gateway ) {
					continue;
				}

				printf(
					'<li class="bm-payment-channel__item %s"><img class="bm-payment-channel__logo" src="%s" alt="%s"><p class="bm-payment-channel__desc %s">%s</p></li>',
					'',
					esc_url( $item->getIconUrl() ),
					esc_attr( $item->getName() ),
					$expandable_group ? 'bm-inside-expandable-group' : 'bm-inside-single-item',
					esc_html( $item->getName() ),
				);
			}

			printf( '</li></ul>' );
		}

		echo '</ul>';
	}

	/**
	 * Remove Google Pay from the classic checkout channel list when the store does not
	 * show the WooCommerce terms checkbox (Google Pay must not be offered without it).
	 *
	 * @param View_Model_Group[] $groups The groups to filter.
	 *
	 * @return View_Model_Group[]
	 */
	private function remove_google_pay_channel_when_terms_disabled( array $groups ): array {
		if ( $this->gateway->should_offer_google_pay_on_checkout() ) {
			return $groups;
		}

		foreach ( $groups as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}
			$filtered = array_values(
				array_filter(
					$group->getGateways(),
					static function ( $gateway ): bool {
						if ( ! $gateway instanceof View_Model_Gateway ) {
							return true;
						}

						return (int) $gateway->getGatewayID() !== Blue_Media_Gateway::GPAY_CHANNEL;
					},
				)
			);
			$group->setGateways( $filtered );
		}

		return $groups;
	}

	/**
	 * Attach legacy inline HTML snippets (e.g. BLIK-0 form) to selected gateways.
	 *
	 * @param View_Model_Group[] $groups The groups to process.
	 *
	 * @return View_Model_Group[]
	 */
	private function apply_special_gateway_descriptions( array $groups ): array {
		$blik_html = '';
		if ( $this->is_inline_blik_enabled() ) {
			$blik_html = $this->get_blik_inline_template();
		}

		// BLIK Recurring always takes the code in checkout (never a redirect), so
		// this is computed unconditionally, unlike $blik_html above.
		$blik_recurring_html = $this->get_blik_recurring_inline_template();

		$gpay_html = '';
		if ( $this->gateway->should_offer_google_pay_on_checkout() && $this->is_inline_gpay_enabled() ) {
			$gpay_html = $this->get_gpay_inline_template();
		}
		$card_widget = $this->get_card_widget_inline_template();

		foreach ( $groups as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}

			foreach ( $group->getGateways() as $gateway ) {
				if ( ! $gateway instanceof View_Model_Gateway ) {
					continue;
				}

				if ( '' !== $blik_html && (int) $gateway->getGatewayID() === Blue_Media_Gateway::BLIK_0_CHANNEL ) {
					$gateway->setInlineHtml( $blik_html );
				}

				if ( '' !== $blik_recurring_html && (int) $gateway->getGatewayID() === Blue_Media_Gateway::BLIK_RECURRING_CHANNEL ) {
					$gateway->setInlineHtml( $blik_recurring_html );
				}

				if ( '' !== $gpay_html && (int) $gateway->getGatewayID() === Blue_Media_Gateway::GPAY_CHANNEL ) {
					$gateway->setInlineHtml( $gpay_html );
				}

				if ( '' !== $card_widget && (int) $gateway->getGatewayID() === Blue_Media_Gateway::CARD_CHANNEL ) {
					$gateway->setInlineHtml( $card_widget );
				}
			}
		}

		return $groups;
	}

	/**
	 * Check whether inline BLIK-0 mode is enabled.
	 *
	 * @return bool
	 */
	private function is_inline_blik_enabled(): bool {
		return 'blik_0_without_redirect' === $this->gateway->get_option(
			'blik_type',
			'with_redirect'
		);
	}

	/**
	 * Checks whether inline Google Pay mode is enabled.
	 *
	 * @return bool
	 */
	private function is_inline_gpay_enabled(): bool {
		// The payment's own currency, not get_woocommerce_currency(): on order-pay that
		// is the order's currency, which WooCommerce's shop-level currency never follows.
		return 'without_redirect' === $this->gateway->get_option(
			Settings_Manager::get_currency_option_key( 'gpay_type',
				( new Payment_Currency_Context() )->resolve_code() ),
			'with_redirect'
		);
	}

	/**
	 * Return the cached inline BLIK-0 HTML template.
	 *
	 * @return string
	 */
	private function get_blik_inline_template(): string {
		if ( null !== $this->blik_inline_template ) {
			return $this->blik_inline_template;
		}

		ob_start();
		blue_media()->locate_template( 'blik_0.php' );
		$this->blik_inline_template = (string) ob_get_clean();

		return $this->blik_inline_template;
	}

	/**
	 * Return the cached inline BLIK Recurring HTML template.
	 *
	 * @return string
	 */
	private function get_blik_recurring_inline_template(): string {
		if ( null !== $this->blik_recurring_inline_template ) {
			return $this->blik_recurring_inline_template;
		}

		ob_start();
		blue_media()->locate_template( 'blik_recurring.php' );
		$this->blik_recurring_inline_template = (string) ob_get_clean();

		return $this->blik_recurring_inline_template;
	}

	/**
	 * Return the cached inline Google Pay HTML template.
	 *
	 * @return string
	 */
	private function get_gpay_inline_template(): string {
		if ( null !== $this->gpay_inline_template ) {
			return $this->gpay_inline_template;
		}

		if ( ! $this->gateway->should_offer_google_pay_on_checkout() ) {
			$this->gpay_inline_template = '';

			return '';
		}

		$gpay_form_data = $this->gateway->get_gpay_form_data();
		if ( empty( $gpay_form_data ) || ! is_array( $gpay_form_data ) ) {
			return '';
		}

		ob_start();
		blue_media()->locate_template(
			'google_pay.php',
			array(
				'response_data'       => $gpay_form_data,
				'environment'         => $this->gateway->resolve_is_test_mode() ? 'TEST' : 'PRODUCTION',
				'shopBaseCountryCode' => WC()->countries->get_base_country(),
			)
		);
		$this->gpay_inline_template = (string) ob_get_clean();

		return $this->gpay_inline_template;
	}

	/**
	 * Return Card Widget inline template.
	 *
	 * @return string
	 */
	private function get_card_widget_inline_template(): string {
		if ( null === $this->card_widget_inline_template ) {
			ob_start();
			blue_media()->locate_template(
				'card_widget.php',
				array(
					'autopay_card_widget_data' => array(
						'service_id'   => $this->gateway->get_service_id(),
						'is_test'      => $this->gateway->resolve_is_test_mode(),
						'amount'       => WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0,
						'currency'     => get_woocommerce_currency(),
						'language'     => substr( get_locale(), 0, 2 ),
						'cards_domain' => Autopay_Urls::get_cards_domain( $this->gateway->resolve_is_test_mode() ),
					),
				)
			);
			$this->card_widget_inline_template = (string) ob_get_clean();
		}

		return $this->card_widget_inline_template;
	}
}
