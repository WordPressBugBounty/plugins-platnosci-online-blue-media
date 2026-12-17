<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Channel_List_Renderer — assembles the Classic checkout channel list markup from
 * an already-sorted/filtered View_Model_Group[] tree. Knows the list's overall
 * structure (wrapper, hidden field); delegates each row's own markup to
 * Channel_Item_Renderer/Bank_Tile_Renderer.
 *
 * @package Ilabs\BM_Woocommerce\Gateway\Rendering
 */

namespace Ilabs\BM_Woocommerce\Gateway\Rendering;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway as View_Model_Gateway;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group;

/**
 * Renders the full `.atp-channel-list` for the Classic checkout.
 */
class Channel_List_Renderer {

	/**
	 * Renders one channel row (also used for the bank-group disclosure trigger).
	 *
	 * @var Channel_Item_Renderer
	 */
	private Channel_Item_Renderer $channel_item_renderer;

	/**
	 * Renders one bank tile.
	 *
	 * @var Bank_Tile_Renderer
	 */
	private Bank_Tile_Renderer $bank_tile_renderer;

	/**
	 * Constructor.
	 *
	 * @param Channel_Item_Renderer $channel_item_renderer Renders one channel row.
	 * @param Bank_Tile_Renderer    $bank_tile_renderer     Renders one bank tile.
	 */
	public function __construct(
		Channel_Item_Renderer $channel_item_renderer,
		Bank_Tile_Renderer $bank_tile_renderer
	) {
		$this->channel_item_renderer = $channel_item_renderer;
		$this->bank_tile_renderer    = $bank_tile_renderer;
	}

	/**
	 * Render the full channel list block (radiogroup).
	 *
	 * The gateway's own configured description used to be echoed here as a
	 * standalone paragraph above the list -- moved into the header's
	 * `.atp-gateway__summary` instead (see `Hooks::append_brand_icon_strip()` /
	 * `Brand_Strip_Service::resolve_summary_text()`), matching where the reference
	 * places it (`.ap-summary-text`, next to the badges, not above the channel
	 * list) and avoiding it being shown twice (CR-6 follow-up, live staging feedback).
	 *
	 * @param View_Model_Group[] $group_arr Sorted/filtered groups to render.
	 *
	 * @return void
	 */
	public function render( array $group_arr ): void {
		echo '<div class="payment_box payment_method_bacs">';
		echo '<div class="bm-payment-channels-wrapper">';

		printf(
			'<ul class="atp-channel-list" role="radiogroup" aria-label="%s">',
			esc_attr__( 'Payment channel', 'platnosci-online-blue-media' )
		);

		foreach ( $group_arr as $group ) {
			if ( empty( $group->getGateways() ) ) {
				continue;
			}

			if ( $group->isToggled() ) {
				$this->render_toggle_group( $group );
			} else {
				foreach ( $group->getGateways() as $gateway ) {
					if ( $gateway instanceof View_Model_Gateway ) {
						$this->channel_item_renderer->render_gateway( $gateway );
					}
				}
			}
		}

		echo '<input type="hidden" name="bm_standard_checkout" value="1">';
		echo '</ul></div></div>';
	}

	/**
	 * Render the one expandable group (bank-group disclosure + bank tile grid).
	 * Rendered as a plain `.atp-channel` row whose own detail slot holds the bank
	 * grid instead of an inline widget -- so it gets the exact same border/selection
	 * styling as every other channel for free, with no separate "group selected"
	 * state to track (the trigger radio IS the one real radiogroup member; picking a
	 * bank tile writes the bank's gatewayID onto it, see front.js:selectBankTile()).
	 *
	 * @param View_Model_Group $group The expandable group to render.
	 *
	 * @return void
	 */
	private function render_toggle_group( View_Model_Group $group ): void {
		echo '<li class="atp-channel" role="presentation">';
		$this->channel_item_renderer->render_group_trigger( $group );

		printf(
			'<div class="atp-group__grid" id="atp-group-grid" role="group" aria-label="%s">',
			esc_attr( $group->getTitle() )
		);

		foreach ( $group->getGateways() as $bank ) {
			if ( $bank instanceof View_Model_Gateway ) {
				$this->bank_tile_renderer->render( $bank );
			}
		}

		echo '</div></li>';
	}
}
