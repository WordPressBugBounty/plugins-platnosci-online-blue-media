<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Gateway_List_Mapper_Block_Checkout — maps the White Label gateway list to the
 * array shape consumed by Checkout Blocks' React frontend.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Gateway_List
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Gateway_List;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway_List_Response;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group_Factory;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

/**
 * Maps the White Label gateway list response to the channel array shape consumed
 * by Checkout Blocks' React frontend.
 */
class Gateway_List_Mapper_Block_Checkout {

	/**
	 * The gateway list API response being mapped.
	 *
	 * @var Gateway_List_Response
	 */
	private Gateway_List_Response $gateway_list_response;

	/**
	 * Google Pay form data (merchant/transaction fields) to attach to channel 1512.
	 *
	 * @var array<string,mixed>
	 */
	private array $gpay_form_data = [];

	/**
	 * When false, Google Pay (channel 1512) is omitted from the block checkout channel list.
	 *
	 * @var bool
	 */
	private bool $offer_google_pay_on_checkout = true;

	/**
	 * Shared channel ordering/slugging logic (also used by Classic checkout).
	 *
	 * @var Channel_Order_Service
	 */
	private Channel_Order_Service $channel_order_service;

	/**
	 * Constructor.
	 *
	 * @param Gateway_List_Response $gateway_list_response       The gateway list API response.
	 * @param array<string,mixed>   $gpay_form_data               Google Pay form data, if available.
	 * @param bool                  $offer_google_pay_on_checkout Whether Google Pay should appear in the list.
	 */
	public function __construct(
		Gateway_List_Response $gateway_list_response,
		array $gpay_form_data = [],
		bool $offer_google_pay_on_checkout = true
	) {
		$this->gateway_list_response        = $gateway_list_response;
		$this->gpay_form_data               = $gpay_form_data;
		$this->offer_google_pay_on_checkout = $offer_google_pay_on_checkout;
		$this->channel_order_service        = new Channel_Order_Service();
	}

	/**
	 * Convert a view-model group (and its gateways) to the array shape consumed by the
	 * Blocks frontend.
	 *
	 * @param View_Model_Group $group The group to convert.
	 *
	 * @return array<string,mixed>
	 */
	private function convert_view_model_group_to_array( View_Model_Group $group ): array {

		$items = [];

		foreach ( $group->getGateways() as $item ) {
			$converted = $this->convert_gateway_item_to_array( $item );
			if ( null !== $converted ) {
				$items[] = $converted;
			}
		}

		if ( $group->isToggled() ) {
			return [
				'label'         => $group->getTitle(),
				'slug'          => sanitize_title( $group->getTitle() ),
				'is_expandable' => true,
				'key'           => 'bm_channnel_group_' . wp_rand( 1, 1000 ),
				'value'         => '',
				// Same native radiogroup as every other channel (see AP-180-6) -- a
				// different name here put this trigger in its own, single-member native
				// radio group, breaking Tab/arrow-key continuity across the channel list
				// (observed live; mirrors the identical Classic bug fixed by AP-180-0, then
				// reverted for the same reason in AP-180-6).
				'name'          => 'bm-payment-channel',
				'icon'          => $group->getIconUrl(),
				'items'         => $items,
			];
		}

		return [
			'name'          => $group->getTitle(),
			'slug'          => sanitize_title( $group->getTitle() ),
			'is_expandable' => false,
			'items'         => $items,
		];
	}


	/**
	 * Convert a single gateway to the channel array shape consumed by the Blocks frontend.
	 *
	 * @param Gateway $gateway The gateway to convert.
	 *
	 * @return array<string,mixed>|null Null when the channel should be omitted (e.g. Google Pay disabled).
	 */
	private function convert_gateway_item_to_array( Gateway $gateway ): ?array {
		if ( Blue_Media_Gateway::GPAY_CHANNEL === $gateway->getGatewayID()
			&& ! $this->offer_google_pay_on_checkout ) {
			return null;
		}

		$data = null;
		if ( Blue_Media_Gateway::BLIK_0_CHANNEL === $gateway->getGatewayID() ) {
			$blik0_type = blue_media()
				->get_blue_media_gateway()
				->get_option( 'blik_type', 'with_redirect' );
			if ( 'blik_0_without_redirect' === $blik0_type ) {
				$data['blik0'] = true;
			}
		}

		// No with-redirect/without-redirect toggle like BLIK-0 -- set unconditionally.
		if ( Blue_Media_Gateway::BLIK_RECURRING_CHANNEL === $gateway->getGatewayID() ) {
			$data['blikRecurring'] = true;
		}

		if ( Blue_Media_Gateway::GPAY_CHANNEL === $gateway->getGatewayID() ) {

			if ( ! empty( $this->gpay_form_data ) ) {
				$data['gpay_form_data'] = $this->gpay_form_data;
			}
		}

		// Full replacement, not an append -- mirrors classic checkout, where this
		// same markup (via Payment_Channel_Renderer::apply_special_gateway_descriptions())
		// also fully overrides the gatewayList API's own description for this channel.
		$description = Blue_Media_Gateway::BLIK_RECURRING_CHANNEL === $gateway->getGatewayID()
			? Blue_Media_Gateway::get_blik_recurring_description_html()
			: (string) $gateway->getDescription();

		return [
			'label'             => $gateway->getName(),
			'key'               => 'bm_channnel_' . $gateway->getGatewayID(),
			'value'             => $gateway->getGatewayID(),
			'name'              => 'bm-payment-channel',
			'id'                => $gateway->getGatewayID(),
			'icon'              => $gateway->getIconUrl(),
			'class'             => '',
			'description'       => $description,
			'block_description' => $description,
			'data'              => $data,
		];
	}


	/**
	 * Build the full channel list for Checkout Blocks, in saved drag-and-drop order.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function map_for_blocks(): array {
		$group_arr = ( new View_Model_Group_Factory() )->create( $this->gateway_list_response,
			true );
		$group_arr = $this->channel_order_service->sort_groups( $group_arr );

		$result_arr = [];

		foreach ( $group_arr as $group ) {
			if ( $group->isToggled() ) {
				$result_arr[] = $this->convert_view_model_group_to_array( $group );
			} else {
				$result_arr = array_merge( $result_arr,
					$this->convert_view_model_group_to_array( $group )['items'] );
			}
		}

		return $result_arr;
	}

	/**
	 * Logo URL for an expandable channel group (e.g. PBL).
	 *
	 * @return string
	 */
	private function get_checkout_group_logo_url(): string {
		$gateway = blue_media()->get_blue_media_gateway();
		if ( $gateway instanceof Blue_Media_Gateway ) {
			return $gateway->get_checkout_group_logo_url();
		}

		return blue_media()->get_plugin_images_url() . '/logo-group.svg';
	}
}
