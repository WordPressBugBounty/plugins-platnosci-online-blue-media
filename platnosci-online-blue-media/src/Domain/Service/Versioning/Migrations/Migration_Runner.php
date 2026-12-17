<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Migration_Runner — runs the pending version migrations once per upgrade and
 * records how far the store got.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Versioning\Migrations;

defined( 'ABSPATH' ) || exit;

use Throwable;

/**
 * Runs the one-time migrations a store needs when it moves from one plugin
 * version to another, and remembers how far it got.
 *
 * The marker it keeps (`autopay_plugin_version`) is bookkeeping, not a decision:
 * it is written on every upgrade, including upgrades where no migration had
 * anything to do. That matters. If the marker were only written when something
 * was migrated, a store that upgrades with nothing to migrate would keep looking
 * like a store that has never upgraded -- and the next time the merchant changed
 * a setting, a migration meant for the move out of an older release would fire
 * against it. The marker says "this store has been through these migrations",
 * which is true whether or not any of them had work to do.
 *
 * Deciding whether THIS store actually needs the change is each migration's own
 * job (see Migration::run()).
 */
final class Migration_Runner {

	/**
	 * Plugin version this store last ran. Absent on every store upgrading from
	 * 5.1.x or earlier, because the option is introduced together with the first
	 * migration -- which is what makes "absent" mean "older than 5.2.0".
	 */
	const VERSION_OPTION = 'autopay_plugin_version';

	/**
	 * Migrations in the order they must run.
	 *
	 * @var Migration[]
	 */
	private array $migrations;

	/**
	 * Takes the migrations this plugin version knows about.
	 *
	 * @param Migration[] $migrations Migrations in the order they must run.
	 */
	public function __construct( array $migrations ) {
		$this->migrations = $migrations;
	}

	/**
	 * Hooks the run.
	 *
	 * Called from Plugin::before_init(), which runs at plugin load time, before
	 * `init` fires -- so hooking `init` here is still in time. Priority 1, so a
	 * migration lands before anything built on top of the settings it touches.
	 *
	 * @return void
	 */
	public function register(): void {
		// Registering a priority-1 callback while `init` is already running at
		// priority 10 silently registers nothing WordPress will ever call. That
		// is not a theoretical hazard: this runner was first wired up from
		// Plugin::init(), which IS the `init` callback, and no migration ran.
		// Whoever registers it should not have to know that, so the runner
		// handles both cases itself.
		if ( did_action( 'init' ) ) {
			$this->run();

			return;
		}

		add_action( 'init', [ $this, 'run' ], 1 );
	}

	/**
	 * Runs every migration this store has not been through yet, then records the
	 * version it reached.
	 *
	 * @return void
	 */
	public function run(): void {
		$current = $this->read_current_version();

		if ( '' === $current ) {
			return;
		}

		$from = $this->read_stored_version();

		if ( null !== $from && version_compare( $from, $current, '>=' ) ) {
			return;
		}

		foreach ( $this->migrations as $migration ) {
			if ( null !== $from && version_compare( $from, $migration->version(), '>=' ) ) {
				continue;
			}

			$migration->run( $from );
		}

		update_option( self::VERSION_OPTION, $current );
	}

	/**
	 * Reads the version marker.
	 *
	 * @return string|null Version this store last ran, null when never recorded.
	 */
	private function read_stored_version(): ?string {
		$stored = get_option( self::VERSION_OPTION );

		return is_string( $stored ) && '' !== $stored ? $stored : null;
	}

	/**
	 * Reads the version actually running, from the plugin header.
	 *
	 * @return string The running plugin version, '' when it cannot be read.
	 */
	private function read_current_version(): string {
		try {
			return (string) blue_media()->get_plugin_version();
		} catch ( Throwable $e ) {
			return '';
		}
	}
}
