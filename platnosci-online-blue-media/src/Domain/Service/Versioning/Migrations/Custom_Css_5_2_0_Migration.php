<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Custom_Css_5_2_0_Migration — switches the merchant's own checkout CSS off on
 * the upgrade that rewrote the markup it was written against.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles\Css_Editor;
use Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles\Custom_Css_Disabled_Notice;

/**
 * Switches the merchant's own CSS off when a store crosses into 5.2.0, and only
 * then.
 *
 * 5.2.0 rewrote the checkout channel list in both surfaces, so every class the
 * old markup offered as a styling hook is gone: `.bm-payment-channel-item`,
 * `.bm-payment-channel-label`, `.bm-payment-channel-method-logo`,
 * `.bm-payment-channel-method-name`, the whole `.bm-group-*` family,
 * `.bm-selected-group`, `.selected`, and the `#shipping_method` /
 * `.woocommerce-shipping-methods` markup the old list borrowed from WooCommerce
 * shipping methods. Rules written against those simply stop matching, which is
 * harmless.
 *
 * The dangerous half is CSS written against WooCommerce's own selectors, which
 * still match a structure that no longer means the same thing. The real example
 * this came from (ka7tek.pl, WOOCOMERCE-579):
 *
 *     .payment_method_bluemedia label img { background-color: white; }
 *
 * In 5.1.x that `<label>` held one image, the Autopay logo. In 5.2.0 every
 * channel row is a `<label class="atp-channel__label">` holding an
 * `<img class="atp-channel__brand">` (Channel_Item_Renderer::render()), so the
 * same rule now paints a white box behind every channel and bank logo. A
 * checkout that renders wrongly is worse than one that renders plainly.
 *
 * The CSS itself is never touched -- only the switch moves -- so the merchant can
 * review it against the new checkout and turn it back on.
 *
 * Deliberately limited: this reaches only the CSS the plugin itself stores. Rules
 * a merchant put in the theme (Appearance -> Customize -> Additional CSS) or
 * patched straight into the plugin's stylesheet over FTP are outside the plugin's
 * control and keep applying.
 */
final class Custom_Css_5_2_0_Migration implements Migration {

	/**
	 * The release whose checkout rewrite this migration answers.
	 *
	 * @inheritDoc
	 */
	public function version(): string {
		return '5.2.0';
	}

	/**
	 * Switches the feature off, and raises the notice, only for a store where the
	 * merchant's CSS was both switched on and had something in it. A store with
	 * the feature off, or switched on over an empty box, is left exactly as it
	 * was: no option written, no notice raised, nothing for the merchant to read
	 * about a checkout that did not change.
	 *
	 * @param string|null $from_version The version the store is coming from.
	 *
	 * @return void
	 */
	public function run( ?string $from_version ): void {
		$editor = new Css_Editor();

		if ( ! $editor->is_enabled() ) {
			return;
		}

		if ( ! self::has_effective_css( $editor->get_editor_content() ) ) {
			return;
		}

		$editor->disable();

		Custom_Css_Disabled_Notice::raise();

		blue_media()->get_woocommerce_logger()->log_debug(
			sprintf(
				'[Custom_Css_5_2_0_Migration] [custom CSS switched off] [from version: %s]',
				null === $from_version ? 'unrecorded' : $from_version
			)
		);
	}

	/**
	 * Whether the stored CSS would actually have styled anything.
	 *
	 * A box holding only comments styles nothing, and the box a merchant has
	 * never typed into holds exactly that: Css_Editor::get_default_css_code()
	 * seeds it with a single translated comment. Stripping comments rather than
	 * comparing against that default keeps this working whatever locale the box
	 * was seeded in, and also covers a merchant who commented their rules out
	 * themselves.
	 *
	 * Pure, so the rule can be tested without WordPress.
	 *
	 * @param string $css The stored CSS.
	 *
	 * @return bool True when something in it would apply.
	 */
	public static function has_effective_css( string $css ): bool {
		$without_comments = preg_replace( '#/\*.*?\*/#s', '', $css );

		if ( null === $without_comments ) {
			// A catastrophic backtrack or malformed input: treat the box as
			// meaningful rather than silently deciding it is empty.
			return '' !== trim( $css );
		}

		return '' !== trim( $without_comments );
	}
}
