<?php
/**
 * Google Pay checkout template -- classic checkout "without_redirect" flow.
 *
 * @package Ilabs\BM_Woocommerce
 */

defined( 'ABSPATH' ) || exit;
/**
 * Template variables injected by Payment_Channel_Renderer/Config via locate_template().
 *
 * @var array  $response_data
 * @var string $environment
 * @var string $shopBaseCountryCode Shared key name with the Blocks JS payload
 *             (WC_Gateway_Autopay_Blocks_Support.php) -- not snake_case, see
 *
 *             phpcs:ignore below where it's used.
 */

?>


<input
	name="atp_gpay_amount"
	type="hidden"
	value="<?php echo esc_attr( $response_data['cart_total'] ?? '' ); // phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentBeforeOpen,Squiz.PHP.EmbeddedPhp.ContentBeforeEnd -- kept single-line; an auto-formatted multi-line version would put whitespace/newlines inside the HTML attribute value. ?>"
/>
<input
	name="atp_gpay_currency"
	type="hidden"
	value="<?php echo esc_attr( $response_data['currency'] ?? '' ); // phpcs:ignore Squiz.PHP.EmbeddedPhp.ContentBeforeOpen,Squiz.PHP.EmbeddedPhp.ContentBeforeEnd -- kept single-line; an auto-formatted multi-line version would put whitespace/newlines inside the HTML attribute value. ?>"
/><input
	id="atp_gpay_payment_token"
	name="atp_gpay_payment_token"
	type="hidden"
	value=""
/>

<div class="atp-gpay-wrapper">
	<p class="atp-gpay-subtitle">
		<?php
		echo esc_html__( 'Pay with Google Pay',
			'platnosci-online-blue-media' );
		?>
	</p>
	<div id="js-pay-button-wrapper"></div>
	<?php
	/**
	 * Empty on page load, deliberately: an aria-live="assertive"/role="alert"
	 * region must already be visible/present for Safari+VoiceOver to reliably
	 * announce a later change -- toggling display:none<->block without a text
	 * change (the previous approach) does not. The actual message is inserted/
	 * cleared by enforceTermsBeforeGpay() below, a real DOM mutation rather
	 * than a style change.
	 */
	?>
	<p id="atp-gpay-terms-error" class="atp-gpay-terms-error" role="alert" aria-live="assertive"></p>
</div>
<script>
	(function () {
		let responseData = <?php echo wp_json_encode( $response_data ); ?> ||
		{
		}


		let environment = "<?php echo esc_attr( $environment ); ?>";
		const shopBaseCountryCode = "<?php echo esc_attr( $shopBaseCountryCode ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- shared template-arg key name with the Blocks JS payload, see docblock above. ?>";
		// Built server-side from the same translated strings as the (now empty)
		// #atp-gpay-terms-error markup above -- inserted/cleared as real innerHTML
		// by enforceTermsBeforeGpay() below, not toggled via display, so the
		// aria-live region's content actually changes (see its comment).
		const gpayTermsErrorHtml = 
        <?php
			echo wp_json_encode(
				esc_html__( 'Please read and accept the', 'platnosci-online-blue-media' )
				. ' <span class="atp-gpay-terms-error__strong">'
				. esc_html__( 'Terms & Conditions', 'platnosci-online-blue-media' )
				. '</span>'
			);
			?>
            ;
		// Resolved by waitForLoader() at the bottom of this script. The loader is enqueued for
		// this request, but an optimiser plugin, a deferred script or an unusual render order
		// can still leave it in flight while this inline script runs -- so it is polled for
		// rather than read once.
		let loader = null;

		// How long to wait for the loader itself. It is a local file enqueued for this very
		// request, so this only has to cover ordering, not network distance -- the generous
		// budget for fetching pay.js over a slow link lives in the loader's own whenReady().
		const LOADER_WAIT_MS = 5000;

			function logError(message, meta) {
				if (!window.console) {
					return;
				}
				if (typeof window.console.error !== 'function') {
					return;
				}
				console.error('Google Pay:', message, meta || {});
			};


		function initGpay() {
			const requiredKeys = ['authJwt', 'merchantId', 'merchantOrigin', 'merchantName', 'acceptorId'];
			for (let i = 0; i < requiredKeys.length; i++) {
				if (!responseData[requiredKeys[i]]) {
					logError('Missing required field', {
						field: requiredKeys[i],
						responseData: responseData
					});
					return;
				}
			}


			try {
				const gpAtp = new GooglePay(
					environment,
					responseData.authJwt,
					responseData.merchantId,
					responseData.merchantOrigin || window.location.hostname,
					responseData.merchantName,
					responseData.acceptorId.toString(),
					['MASTERCARD', 'VISA'],
					['PAN_ONLY', 'CRYPTOGRAM_3DS']
				);

				gpAtp.setTransactionAmount(responseData.cart_total || '');
				gpAtp.setTransactionStatus('FINAL');
				gpAtp.setTransactionCurrencyCode(responseData.currency || '');
				gpAtp.setTransactionCountryCode(shopBaseCountryCode);

				gpAtp.init(function (data) {

					bm_checkout_locked_by = 'gpay';
					const tokenStr = JSON.stringify(data.paymentMethodData.tokenizationData.token)
					const tokenBase64 = btoa(tokenStr)
					document.getElementById('atp_gpay_payment_token').value = tokenBase64
					const placeOrderBtn = jQuery('button#place_order');
					if (placeOrderBtn) {
						bm_global_gpay_can_continue = true
						setTimeout(function () {
							placeOrderBtn.show().prop('disabled', false);
							placeOrderBtn.click();
						}, 50);
					}
				});
			} catch (e) {
				logError('Init failed', e);
			}

			enforceTermsBeforeGpay();
		}

		function enforceTermsBeforeGpay() {
			const wrapper = document.getElementById('js-pay-button-wrapper');
			const errorBox = document.getElementById('atp-gpay-terms-error');
			// Selectors and lookup live in the shared loader, so the classic checkout and the
			// Checkout Block always agree on what "the terms checkbox" is.
			const termsSelectors = loader.TERMS_SELECTORS;

			function areTermsAccepted() {
				const checkbox = loader.findTermsCheckbox();
				if (!checkbox) {
					return true;
				}
				if (checkbox.checked) {
					return true;
				}
				return false;
			}

			function getGpayButton() {
				if (!wrapper) {
					return null;
				}
				return wrapper.querySelector('button, div[role="button"]');
			}

			function handleGpayClick(event) {
				if (areTermsAccepted()) {
					if (errorBox) {
						errorBox.innerHTML = '';
					}
					return;
				}

				if (errorBox) {
					errorBox.innerHTML = gpayTermsErrorHtml;
				}

				if (event) {
					if (typeof event.stopImmediatePropagation === 'function') {
						event.stopImmediatePropagation();
					}
					if (typeof event.preventDefault === 'function') {
						event.preventDefault();
					}
				}
			}

			// The Google Pay SDK renders its own button as a styled div/role="button",
			// not a native <button> -- browsers only auto-convert Enter/Space to a
			// 'click' DOM event for native interactive elements, never for an
			// ARIA-only button, unless the widget's own JS explicitly wires that
			// (outside our control, third-party markup). Confirmed live via
			// VoiceOver: pressing Enter did NOTHING at all -- no click ever fired,
			// so neither the terms check nor Google's own activation ran.
			function handleGpayKeydown(event) {
				if (!event || (event.key !== 'Enter' && event.key !== ' ' && event.key !== 'Spacebar')) {
					return;
				}

				if (!areTermsAccepted()) {
					// Shows the error and stops the event (see handleGpayClick) --
					// nothing else to do, there is no activation to let through.
					handleGpayClick(event);
					return;
				}

				// Terms already accepted: still no native keydown-to-click mapping
				// on this element, so without this the button would silently never
				// open the Google Pay sheet for a keyboard-only user even though it
				// looks focused and "ready". preventDefault first (Space would
				// otherwise scroll the page); then synthesize the click this
				// element never gets on its own, which runs through the exact same
				// listeners (ours included, idempotently) as a real mouse click.
				if (typeof event.preventDefault === 'function') {
					event.preventDefault();
				}
				if (event.currentTarget && typeof event.currentTarget.click === 'function') {
					event.currentTarget.click();
				}
			}

			function bindGpayClickHandler() {
				const gpayBtn = getGpayButton();
				if (!gpayBtn) {
					return;
				}

				if (gpayBtn.atpGpayTermsHandler) {
					gpayBtn.removeEventListener('click', gpayBtn.atpGpayTermsHandler, true);
				}
				if (gpayBtn.atpGpayTermsKeydownHandler) {
					gpayBtn.removeEventListener('keydown', gpayBtn.atpGpayTermsKeydownHandler, true);
				}

				gpayBtn.atpGpayTermsHandler = handleGpayClick;
				gpayBtn.addEventListener('click', gpayBtn.atpGpayTermsHandler, true);
				gpayBtn.atpGpayTermsKeydownHandler = handleGpayKeydown;
				gpayBtn.addEventListener('keydown', gpayBtn.atpGpayTermsKeydownHandler, true);
			}

			function handleTermsChange(event) {
				if (!event) {
					return;
				}
				if (!event.target) {
					return;
				}

				for (let i = 0; i < termsSelectors.length; i++) {
					if (event.target.matches(termsSelectors[i])) {
						if (areTermsAccepted()) {
							if (errorBox) {
								errorBox.innerHTML = '';
							}
						}
						return;
					}
				}
			}

			if (wrapper) {
				if (typeof MutationObserver !== 'undefined') {
					new MutationObserver(function () {
						bindGpayClickHandler();
					}).observe(wrapper, {childList: true, subtree: true});
				}
			}

			document.addEventListener('change', handleTermsChange);

			bindGpayClickHandler();
		}

		function waitForLoader(onReady) {
			const deadline = Date.now() + LOADER_WAIT_MS;

			(function poll() {
				if (window.AutopayGooglePayLoader) {
					loader = window.AutopayGooglePayLoader;
					onReady();
					return;
				}

				if (Date.now() > deadline) {
					logError('loader script not available');
					return;
				}

				window.setTimeout(poll, 100);
			})();
		}

		// Injecting pay.js here -- rather than enqueueing it with the page -- is the whole
		// point: this template is rendered only when the Google Pay channel actually reaches
		// the DOM, so a checkout that never shows the button never touches pay.google.com
		// and never gets a Google cookie (AP-183).
		waitForLoader(function () {
			loader.whenReady(initGpay);
		});
	})();
</script>
