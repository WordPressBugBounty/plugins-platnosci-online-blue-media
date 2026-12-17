<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Brand_Strip_Service — picks the (max 5) channel badges shown in the "Płatności
 * Autopay" header summary strip, shared by Classic and Blocks (CHECKOUT-REWRITE CR-6,
 * absorbs AP-180-10's scope).
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Gateway_List
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Gateway_List;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway as View_Model_Gateway;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway_List_Response;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group_Factory;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

/**
 * Builds the header badge list from an already-fetched Gateway List response — no new
 * network request, reuses whatever the caller already has cached (AP-180-10.md).
 */
class Brand_Strip_Service {

	/**
	 * Maximum number of badges shown in the header strip (product decision, CR-6 §0).
	 */
	private const MAX_BADGES = 5;

	/**
	 * Shared channel ordering logic (also used by Classic/Blocks channel-list rendering).
	 *
	 * @var Channel_Order_Service
	 */
	private Channel_Order_Service $channel_order_service;

	/**
	 * Constructor.
	 *
	 * @param Channel_Order_Service|null $channel_order_service Injected for testability; defaults to a new instance.
	 */
	public function __construct( ?Channel_Order_Service $channel_order_service = null ) {
		$this->channel_order_service = $channel_order_service ?? new Channel_Order_Service();
	}

	/**
	 * Build the header badge list (max 5), in saved drag-and-drop display order, from
	 * the gateway's own `iconUrl` — the same field/asset already used for its channel
	 * row elsewhere, not a separately guessed asset path (CR-7 correction: an earlier
	 * version of this service built badge URLs from a hardcoded template pointing at a
	 * non-production host).
	 *
	 * @param Gateway_List_Response $gateway_list_response         The gateway list API response, already filtered down
	 *                                                              to the channels actually offered on this request
	 *                                                              (recurring/order-pay classification applied by the
	 *                                                              caller) — this service never re-derives that filter.
	 * @param bool                  $offer_google_pay_on_checkout  Whether Google Pay (gatewayID 1512) is currently
	 *                                                              offered on checkout; when false, it is omitted from
	 *                                                              the strip even if still present in the response.
	 *
	 * @return array<int,array{gatewayID:int,name:string,iconUrl:string}>
	 */
	public function get_badges( Gateway_List_Response $gateway_list_response, bool $offer_google_pay_on_checkout = true ): array {
		$groups = ( new View_Model_Group_Factory() )->create( $gateway_list_response, true );
		$groups = $this->channel_order_service->sort_groups( $groups );

		$badges = [];

		foreach ( $groups as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}

			// PBL/"Przelew Bankowy" gets no badge of its own in the header strip (CR-6
			// §0 point 1, confirmed against the visual reference) — its own channel-row
			// logo elsewhere is a separate, unrelated element.
			if ( $group->isToggled() ) {
				continue;
			}

			foreach ( $group->getGateways() as $gateway ) {
				if ( ! $gateway instanceof View_Model_Gateway ) {
					continue;
				}

				$gateway_id = (int) $gateway->getGatewayID();

				if ( ! $offer_google_pay_on_checkout && Blue_Media_Gateway::GPAY_CHANNEL === $gateway_id ) {
					continue;
				}

				$badges[] = [
					'gatewayID' => $gateway_id,
					'name'      => $gateway->getName(),
					'iconUrl'   => (string) $gateway->getIconUrl(),
				];

				if ( count( $badges ) >= self::MAX_BADGES ) {
					return $badges;
				}
			}
		}

		return $badges;
	}

	/**
	 * Resolve the header summary text: the merchant's configured gateway
	 * description, with a literal `{methods}` token replaced by the comma-separated
	 * list of available payment group titles in display order — the same
	 * resolution Classic's `Channel_List_Renderer` used to do for its own,
	 * now-removed standalone paragraph above the channel list. Moved into the
	 * header (next to the badges) to match the reference, where the two are one
	 * element (`.ap-summary-text` + `.ap-summary-logos` inside `.ap-gateway-summary`).
	 *
	 * @param string                $raw_description       The gateway's configured description (may contain `{methods}`).
	 * @param Gateway_List_Response $gateway_list_response The gateway list API response.
	 *
	 * @return string
	 */
	public function resolve_summary_text( string $raw_description, Gateway_List_Response $gateway_list_response ): string {
		if ( false === strpos( $raw_description, '{methods}' ) ) {
			return $raw_description;
		}

		$groups = ( new View_Model_Group_Factory() )->create( $gateway_list_response, true );
		$groups = $this->channel_order_service->sort_groups( $groups );

		$names = [];
		foreach ( $groups as $group ) {
			if ( $group instanceof View_Model_Group ) {
				$names[] = $group->getTitle();
			}
		}

		return str_replace( '{methods}', implode( ', ', $names ), $raw_description );
	}
}
