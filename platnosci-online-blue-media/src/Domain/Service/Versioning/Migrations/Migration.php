<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Migration — the contract for a one-time adjustment a store goes through when
 * it crosses into a newer plugin version.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * A one-time adjustment a store has to go through when it crosses into the
 * release the migration belongs to.
 *
 * Migrations are run by Migration_Runner, in the order they are registered, and
 * never run twice: the runner records the version the store reached and skips
 * every migration the store is already past. A migration must therefore decide
 * for itself whether its change is actually needed on THIS store, and do nothing
 * when it is not -- the runner only decides whether to offer it the chance.
 */
interface Migration {

	/**
	 * The release this migration belongs to, e.g. '5.2.0'. A store that already
	 * recorded this version or a later one never sees it again.
	 *
	 * @return string
	 */
	public function version(): string;

	/**
	 * Performs the migration. Must be a no-op when the store does not need it,
	 * and safe to run twice -- two concurrent requests can both reach it.
	 *
	 * @param string|null $from_version The version the store is coming from, null when it was never recorded.
	 *
	 * @return void
	 */
	public function run( ?string $from_version ): void;
}
