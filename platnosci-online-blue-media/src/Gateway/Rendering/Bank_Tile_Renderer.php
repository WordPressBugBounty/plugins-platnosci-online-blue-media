<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Bank_Tile_Renderer — renders one bank tile inside the "Przelew internetowy"
 * disclosure grid.
 *
 * @package Ilabs\BM_Woocommerce\Gateway\Rendering
 */

namespace Ilabs\BM_Woocommerce\Gateway\Rendering;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway as View_Model_Gateway;

/**
 * Renders a single bank tile (`.atp-bank`) -- a plain, selectable button, NOT a
 * native radio. Banks are "an option under an option": they live one level below
 * the top-level checkout channels and don't need to participate in the native
 * `bm-payment-channel` radiogroup themselves. Selecting a tile instead writes the
 * chosen bank's gatewayID onto the group's own disclosure radio (see
 * `Channel_List_Renderer`/`front.js:selectBankTile()`), which stays the one real
 * radiogroup member -- preserving the exact same `$_POST['bm-payment-channel']`
 * contract `process_payment()` already reads, and the Tab/arrow-key continuity
 * across top-level channels (AP-180-0/AP-180-6) untouched.
 */
class Bank_Tile_Renderer {

	/**
	 * Render one bank tile.
	 *
	 * @param View_Model_Gateway $bank The bank gateway to render as a tile.
	 *
	 * @return void
	 */
	public function render( View_Model_Gateway $bank ): void {
		printf(
			'<button type="button" class="atp-bank" data-gateway-id="%1$d" aria-pressed="false" title="%2$s" aria-label="%2$s">
				<img src="%3$s" alt="">
			</button>',
			(int) $bank->getGatewayID(),
			esc_attr( $bank->getName() ),
			esc_url( $bank->getIconUrl() )
		);
	}
}
