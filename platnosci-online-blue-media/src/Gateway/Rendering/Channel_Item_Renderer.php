<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Channel_Item_Renderer — renders one radio+brand+name+detail row of the Classic
 * checkout channel list (either a plain channel, or the "Przelew internetowy"
 * bank-group disclosure trigger, which shares the exact same markup skeleton).
 *
 * @package Ilabs\BM_Woocommerce\Gateway\Rendering
 */

namespace Ilabs\BM_Woocommerce\Gateway\Rendering;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\Config;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway as View_Model_Gateway;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

/**
 * Renders a single `.atp-channel` row (radio + brand slot + name + detail slot).
 */
class Channel_Item_Renderer {

	/**
	 * Render a plain (leaf) gateway channel row.
	 *
	 * @param View_Model_Gateway $gateway The gateway to render.
	 *
	 * @return void
	 */
	public function render_gateway( View_Model_Gateway $gateway ): void {
		$id            = (int) $gateway->getGatewayID();
		$special_class = '';

		if ( Blue_Media_Gateway::APPLE_PAY_CHANNEL === $id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plugin-generated inline script element; not user input.
			echo Config::get_applepay_check_script();
			$special_class = 'atp-channel--apple-pay';
		}

		$aria_hint   = $this->resolve_aria_hint( $gateway );
		$hint_id     = esc_attr( 'atp-channel-' . $id . '-hint' );
		$hint_markup = null !== $aria_hint
			? '<span id="' . $hint_id . '" class="atp-visually-hidden">' . esc_html( $aria_hint ) . '</span>'
			: '';

		$described_by_ids = [];
		if ( null !== $aria_hint ) {
			$described_by_ids[] = $hint_id;
		}

		// BLIK Recurring's standing-order disclosure lives in the detail slot, which
		// is a SIBLING of <label> here -- nothing links it to the radio on its own,
		// so a screen reader would announce the channel without ever mentioning that
		// picking it authorises future automatic charges. The id is fixed and always
		// emitted by Blue_Media_Gateway::get_blik_recurring_description_html(); gated
		// on getInlineHtml() for the same reason resolve_aria_hint() is -- that markup
		// only reaches the DOM when the recurring widget is actually attached.
		if ( Blue_Media_Gateway::BLIK_RECURRING_CHANNEL === $id && null !== $gateway->getInlineHtml() ) {
			$described_by_ids[] = 'bm-blik-recurring-description';
		}

		$described_by = empty( $described_by_ids )
			? ''
			: ' aria-describedby="' . esc_attr( implode( ' ', $described_by_ids ) ) . '"';

		printf(
			'<li class="atp-channel %1$s" role="presentation">
				<label class="atp-channel__label" for="atp-channel-%2$d">
					<input type="radio" name="bm-payment-channel" onchange="addCurrentClass(this)" id="atp-channel-%2$d" value="%2$d" class="atp-channel__radio"%6$s>
					<img src="%3$s" class="atp-channel__brand" alt="">
					<span class="atp-channel__name">%4$s</span>
				</label>
				%7$s
				%5$s
			</li>',
			esc_attr( $special_class ),
			esc_attr( $id ),
			esc_url( $gateway->getIconUrl() ),
			esc_html( $gateway->getName() ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrap_detail() only ever wraps resolve_detail_html(), which already escapes/kses's its own return value (inline_html is plugin-generated, never user input; the description fallback is run through wp_kses_post()).
			$this->wrap_detail( $this->resolve_detail_html( $gateway ) ),
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $described_by is built above from esc_attr()'d pieces only.
			$described_by,
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $hint_markup is built above from esc_attr()/esc_html()'d pieces only.
			$hint_markup
		);
	}

	/**
	 * Screen-reader-only hint (aria-describedby) for a channel whose selection
	 * requires a further action inside the checkout itself -- typing a code,
	 * filling an embedded widget, or clicking a button. Gated on whether that
	 * specific inline widget is actually attached for the CURRENT config
	 * (getInlineHtml() non-null, set by
	 * Payment_Channel_Renderer::apply_special_gateway_descriptions() only when
	 * the admin has that redirect-less mode enabled) -- never a bare gatewayID
	 * check, since e.g. BLIK/Google Pay/card can just as validly be configured as
	 * a plain redirect channel needing no extra on-page action.
	 *
	 * @param View_Model_Gateway $gateway The gateway to resolve a hint for.
	 *
	 * @return string|null The hint text, or null if this channel needs no extra hint.
	 */
	private function resolve_aria_hint( View_Model_Gateway $gateway ): ?string {
		if ( null === $gateway->getInlineHtml() ) {
			return null;
		}

		switch ( (int) $gateway->getGatewayID() ) {
			case Blue_Media_Gateway::BLIK_0_CHANNEL:
			case Blue_Media_Gateway::BLIK_RECURRING_CHANNEL:
				return __( 'After selecting BLIK, enter the 6-digit code in the field below.', 'platnosci-online-blue-media' );
			case Blue_Media_Gateway::GPAY_CHANNEL:
				return __( 'After selecting Google Pay, continue to the Google Pay button below to pay.', 'platnosci-online-blue-media' );
			case Blue_Media_Gateway::CARD_CHANNEL:
				return __( 'After selecting card payment, fill in your card details in the form below.', 'platnosci-online-blue-media' );
			default:
				return null;
		}
	}

	/**
	 * Render the bank-group disclosure trigger row (e.g. "Przelew internetowy").
	 * Structurally identical to a plain channel row -- the only difference is the
	 * empty radio value (never a real gateway choice on its own, see
	 * Blue_Media_Gateway::process_payment()). No aria-expanded/aria-controls here:
	 * role="radio" (implicit from type="radio") doesn't support aria-expanded per
	 * the ARIA spec (axe: "aria-* attributes do not match their roles") -- the
	 * bank grid's visibility is already implied by this same radio's native
	 * :checked, exactly like every other channel's detail-reveal-on-select.
	 *
	 * @param View_Model_Group $group The expandable group to render a trigger for.
	 *
	 * @return void
	 */
	public function render_group_trigger( View_Model_Group $group ): void {
		printf(
			'<label class="atp-channel__label" for="atp-group-trigger">
				<input type="radio" name="bm-payment-channel" onchange="addCurrentClass(this)" id="atp-group-trigger" value="" class="atp-channel__radio atp-group__trigger" aria-describedby="atp-group-trigger-hint">
				<img src="%1$s" class="atp-channel__brand" alt="">
				<span class="atp-channel__name">%2$s</span>
			</label>
			<span id="atp-group-trigger-hint" class="atp-visually-hidden">%4$s</span>
			%3$s',
			esc_url( $group->getIconUrl() ),
			esc_html( $group->getTitle() ),
			// Group short description comes from the same Autopay API field family as gateway description; may contain HTML markup.
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrap_detail() only wraps the wp_kses_post()'d value passed to it.
			$this->wrap_detail( wp_kses_post( (string) $group->getShortDescription() ) ),
			// Unconditional, unlike resolve_aria_hint() -- picking a bank always
			// requires choosing one from the grid below, there is no redirect
			// variant of this group the way BLIK/Google Pay/card have one.
			esc_html__( 'After selecting bank transfer, choose your bank from the list below.', 'platnosci-online-blue-media' )
		);
	}

	/**
	 * Resolve the HTML for a gateway's detail slot: either its pre-attached special
	 * inline widget (BLIK-0/BLIK Recurring/Google Pay/Card Widget -- see
	 * Payment_Channel_Renderer::apply_special_gateway_descriptions()), or its plain
	 * API-supplied description as a fallback.
	 *
	 * @param View_Model_Gateway $gateway The gateway to resolve detail HTML for.
	 *
	 * @return string
	 */
	private function resolve_detail_html( View_Model_Gateway $gateway ): string {
		$inline_html = $gateway->getInlineHtml();

		if ( null !== $inline_html ) {
			return $inline_html;
		}

		// Gateway description may contain HTML markup (e.g. BNPL BLIK's <div class="payway_desc">)
		// sent by the Autopay API for styling; wp_kses_post() allows it through a safe
		// whitelist instead of escaping it to literal text.
		return wp_kses_post( (string) $gateway->getDescription() );
	}

	/**
	 * Wrap detail HTML in its `.atp-channel__detail` slot -- or return nothing at
	 * all when that HTML would render as blank.
	 *
	 * The slot carries its own padding, so emitting an empty one still expands the
	 * selected row by ~19px of dead space. That is plainly visible on channels the
	 * Autopay API ships with neither an inline widget nor a description (Visa
	 * Mobile, PayPo) and was reported in the client's 2026-11 review. Dropping the
	 * element is preferred over hiding it in CSS: nothing to out-specify, and no
	 * empty node for a screen reader to land on. Blocks does the same in
	 * ChannelItem.tsx (`hasDetail`).
	 *
	 * Emptiness is judged on rendered output, not on the raw string: the API
	 * sometimes sends structural markup with no text (e.g. `<p></p>`), while a
	 * legitimately text-free widget may still render media (an iframe, a button).
	 *
	 * @param string $html Already-escaped/kses'd detail HTML.
	 *
	 * @return string The wrapped slot, or an empty string.
	 */
	private function wrap_detail( string $html ): string {
		$has_text  = '' !== trim( wp_strip_all_tags( $html ) );
		$has_media = 1 === preg_match( '/<(?:img|iframe|input|button|svg|canvas|video|select|textarea)\b/i', $html );

		if ( ! $has_text && ! $has_media ) {
			return '';
		}

		return '<span class="atp-channel__detail">' . $html . '</span>';
	}
}
