<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Custom_Css_Disabled_Notice — the admin notice telling a merchant that their
 * own CSS was switched off, and why.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Custom_Styles;

defined( 'ABSPATH' ) || exit;

/**
 * Raised only by Custom_Css_5_2_0_Migration, and only on a store where CSS was
 * actually switched off -- a store that had nothing stored, or had the feature
 * off, never sees this. Shown on every admin screen until dismissed, because the
 * merchant whose checkout just lost its styling has to learn why without first
 * having to find the plugin's settings page.
 *
 * Dismissal is the ordinary WordPress "X" (`is-dismissible`). That button alone
 * only hides the notice for the current page view, so the click is also sent to
 * `wp_ajax_` to clear the flag for good.
 *
 * There is deliberately no second way to clear it. Clearing it when the merchant
 * opens the settings tab, which this class did at first, raced the migration:
 * both run in one request, in the order `init` (the migration raises the flag),
 * `admin_init` (the clear), `admin_notices` (too late, nothing to print). A
 * merchant sitting on the Autopay settings page during the upgrade -- the most
 * likely person to be there, since that is where the CSS editor lives -- would
 * have the one notice about their CSS consumed before it was ever drawn.
 */
final class Custom_Css_Disabled_Notice {

	/**
	 * Set to '1' when the merchant's CSS was switched off; deleted on dismissal.
	 */
	const OPTION = 'autopay_custom_css_disabled_notice';

	/**
	 * AJAX action and nonce action for dismissing.
	 */
	const DISMISS_ACTION = 'autopay_dismiss_custom_css_notice';

	/**
	 * The plugin settings tab holding the CSS editor.
	 */
	const SETTINGS_TAB = 'advanced_settings';

	/**
	 * Hooks the notice and its dismissal.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_notices', [ $this, 'maybe_print' ] );
		add_action( 'wp_ajax_' . self::DISMISS_ACTION, [ $this, 'ajax_dismiss' ] );
	}

	/**
	 * Marks the notice as owed to the merchant.
	 *
	 * @return void
	 */
	public static function raise(): void {
		update_option( self::OPTION, '1' );
	}

	/**
	 * Clears the notice when the "X" is clicked.
	 *
	 * @return void
	 */
	public function ajax_dismiss(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( null, 403 );
		}

		check_ajax_referer( self::DISMISS_ACTION );

		delete_option( self::OPTION );

		wp_send_json_success();
	}

	/**
	 * Prints the notice.
	 *
	 * @return void
	 */
	public function maybe_print(): void {
		if ( '1' !== get_option( self::OPTION ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$settings_url = admin_url(
			'admin.php?page=wc-settings&tab=checkout&section=bluemedia&bmtab=' . self::SETTINGS_TAB
		);

		printf(
			'<div class="notice notice-warning is-dismissible" data-autopay-notice="%1$s" data-autopay-nonce="%2$s"><p><strong>%3$s</strong></p><p>%4$s</p><p>%5$s</p><p><a href="%6$s" class="button button-primary">%7$s</a></p></div>',
			esc_attr( self::DISMISS_ACTION ),
			esc_attr( wp_create_nonce( self::DISMISS_ACTION ) ),
			esc_html__( 'Autopay – Custom CSS has been disabled', 'platnosci-online-blue-media' ),
			esc_html__( 'Due to changes in the layout and structure of the payment methods list, your existing custom CSS may cause display issues at checkout.', 'platnosci-online-blue-media' ),
			esc_html__( 'Your custom CSS has been preserved. Please review its compatibility with the updated checkout before re-enabling it.', 'platnosci-online-blue-media' ),
			esc_url( $settings_url ),
			esc_html__( 'Review your CSS', 'platnosci-online-blue-media' )
		);

		$this->print_dismiss_script();
	}

	/**
	 * Sends the "X" click to the server, so the notice stays dismissed.
	 *
	 * Inline rather than an enqueued file: it is three lines, it is only ever
	 * printed next to the notice itself, and it must not outlive it.
	 *
	 * @return void
	 */
	private function print_dismiss_script(): void {
		?>
		<script>
			( function () {
				var notice = document.querySelector( '[data-autopay-notice]' );

				if ( ! notice ) {
					return;
				}

				notice.addEventListener( 'click', function ( event ) {
					if ( ! event.target.classList.contains( 'notice-dismiss' ) ) {
						return;
					}

					var body = new FormData();
					body.append( 'action', notice.dataset.autopayNotice );
					body.append( '_wpnonce', notice.dataset.autopayNonce );

					window.fetch( <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, {
						method: 'POST',
						credentials: 'same-origin',
						body: body
					} );
				} );
			} )();
		</script>
		<?php
	}
}
