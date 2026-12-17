<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- pre-existing phpcs.xml.dist config artifact (reported against whichever file phpcs scans first), unrelated to this file's content.
/**
 * Canonical list of banks that support BLIK Recurring (Model O, GatewayID 524)
 * -- shown as a logo list under "Available at:" on checkout.
 *
 * @package bm-woocommerce
 */

namespace Ilabs\BM_Woocommerce\Gateway\Recurring;

defined( 'ABSPATH' ) || exit;

/**
 * Pure metadata registry -- the Autopay gatewayList API does not return a bank
 * roster for channel 524, so this plugin ships its own. Classic checkout
 * ({@see \Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway::get_blik_recurring_description_html()})
 * and block checkout both read {@see all()} through that same method and
 * render it generically -- adding a bank never requires touching a PHP
 * template or the Blocks component, only a new entry below plus its logo
 * file under assets/img/blik-recurring-banks/.
 */
final class Blik_Recurring_Bank_Registry {

	/**
	 * Directory (relative to `assets/img/`) holding each bank's logo file.
	 */
	public const LOGO_DIRECTORY = 'blik-recurring-banks';

	/**
	 * Every bank Autopay has confirmed supports BLIK Recurring, in display order.
	 *
	 * Client-confirmed roster (2026-11-12) -- 9 banks, each with its own logo file
	 * under assets/img/blik-recurring-banks/. Names match exactly what the client
	 * specified for checkout display; do not expand to a fuller legal entity name
	 * without re-confirming with the client first.
	 *
	 * Example entry for a developer adding a bank later -- the logo file name must
	 * exist under assets/img/blik-recurring-banks/ (placeholder.svg is kept there
	 * as a stand-in until a real logo file is supplied):
	 * [
	 *     'name' => 'Example Bank S.A.',
	 *     'logo' => 'example-bank.svg',
	 * ],
	 *
	 * @var array<int, array{name: string, logo: string}>
	 */
	private const BANKS = [
		[
			'name' => 'PKO BP',
			'logo' => 'pko-bp.jpg',
		],
		[
			'name' => 'ING',
			'logo' => 'ing.jpg',
		],
		[
			'name' => 'Erste',
			'logo' => 'erste.jpg',
		],
		[
			'name' => 'Millennium',
			'logo' => 'millennium.jpg',
		],
		[
			'name' => 'Alior',
			'logo' => 'alior.jpg',
		],
		[
			'name' => 'Credit Agricole',
			'logo' => 'credit-agricole.jpg',
		],
		[
			'name' => 'SGB',
			'logo' => 'sgb.jpg',
		],
		[
			'name' => 'Nest',
			'logo' => 'nest.jpg',
		],
		[
			'name' => 'mBank',
			'logo' => 'mbank.jpg',
		],
	];

	/**
	 * Every registered bank, in display order.
	 *
	 * @return array<int, array{name: string, logo: string}>
	 */
	public static function all(): array {
		return self::BANKS;
	}

	/**
	 * Full logo URL for a registry entry's `logo` filename.
	 *
	 * @param string $logo_filename File name from a {@see all()} entry.
	 */
	public static function get_logo_url( string $logo_filename ): string {
		return blue_media()->get_plugin_images_url() . '/' . self::LOGO_DIRECTORY . '/' . $logo_filename;
	}
}
