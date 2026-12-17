<?php
/**
 * BLIK Recurring inline template.
 *
 * @package bm-woocommerce
 */

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Controller\Model\Payment_Status_Response_Value_Object;
use Ilabs\BM_Woocommerce\Controller\Payment_Status_Controller;
use Ilabs\BM_Woocommerce\Gateway\Blue_Media_Gateway;

$autopay_generic_error_message = __( 'Payment failed.',
	'platnosci-online-blue-media' );

$autopay_blik_recurring_gateway_id = (int) Blue_Media_Gateway::BLIK_RECURRING_CHANNEL;

$autopay_blik_recurring_json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
if ( defined( 'JSON_INVALID_UTF8_SUBSTITUTE' ) ) {
	$autopay_blik_recurring_json_flags |= JSON_INVALID_UTF8_SUBSTITUTE;
}
$autopay_blik_recurring_generic_error_json = wp_json_encode( $autopay_generic_error_message, $autopay_blik_recurring_json_flags );
if ( false === $autopay_blik_recurring_generic_error_json ) {
	$autopay_blik_recurring_generic_error_json = '"Payment failed."';
}

// Shown whenever the shop cannot tell what happened to the payment: a poll it could not
// verify, a malformed or empty reply, a transport error. None of those is a failed
// payment, and printing "Payment failed." over them is exactly what customers reported
// in AP-192. Reuses the message that Payment_Status_Response_Value_Object::STATUS_UNKNOWN carries, so the
// whole class of "status not known" has one wording and one translation.
$autopay_blik_recurring_unknown_status_json = wp_json_encode(
	Payment_Status_Response_Value_Object::get_unknown_status_message(),
	$autopay_blik_recurring_json_flags
);
if ( false === $autopay_blik_recurring_unknown_status_json ) {
	$autopay_blik_recurring_unknown_status_json = '"Waiting for transaction confirmation."';
}

// Shares every class name with templates/blik_0.php -- .bm-blik-overlay,
// .bm-blik-code-wrapper/-text/-hint/-field/-lines -- so the two BLIK channels are
// styled by one set of rules and cannot drift apart. Only the *ids* stay
// recurring-specific: BLIK-0 (509) and BLIK Recurring (524) can both be offered on
// the same checkout, so every id and every JS selector below must address exactly
// one of them (hence #bm-blik-recurring-overlay, not .bm-blik-overlay, in
// blueMediaUpdateBlikRecurringStatus()).
?>
<div id="bm-blik-recurring-overlay" class="bm-blik-overlay">
	<p><span class="bm-blik-overlay-status" id="bm-blik-recurring-overlay-status" role="status"></span>
	</p>
</div>
<div class="bm-blik-code-wrapper">
	<?php
	// Label and hint share one flex item so they stack together on the left of the
	// code field instead of the hint being pushed onto its own full-width row BELOW
	// the 44px-tall field -- same structure and same reasoning as blik_0.php.
	?>
	<div class="bm-blik-code-text">
		<label
			for="bluemedia_blik_recurring_code">
			<?php
			esc_html_e( 'Enter the BLIK code.',
				'platnosci-online-blue-media' );
			?>
		</label>

		<span id="bm-blik-recurring-code-hint" class="bm-blik-code-hint">
			<?php
			esc_html_e( 'The code has 6 digits. You\'ll find it in your banking app.',
				'platnosci-online-blue-media' );
			?>
		</span>
	</div>

	<div class="bm-blik-code-field">
		<input id="bluemedia_blik_recurring_code" type="text" name="bluemedia_blik_recurring_code"
				inputmode="numeric" minlength="6" maxlength="6" autocomplete="off"
				aria-describedby="bm-blik-recurring-code-hint" aria-invalid="false">
		<span class="bm-blik-code-lines" aria-hidden="true">
			<span></span><span></span><span></span><span></span><span></span><span></span>
		</span>
	</div>

	<div class="bluemedia-simple-status-box" aria-live="polite" aria-atomic="true">
		<div class="bluemedia-success-wrapper">
			<span id="bluemedia-recurring-success-msg"></span>
		</div>
		<div class="bluemedia-info-wrapper">
			<span id="bluemedia-recurring-info-msg"></span>
		</div>
		<div class="bluemedia-error-wrapper" role="alert">
			<span id="bluemedia-recurring-error-msg"></span>
		</div>
	</div>
</div>

<?php
// Standing-order disclosure + "Available at:" bank strip -- the only
// recurring-specific part of this widget. Deliberately a SIBLING of
// .bm-blik-code-wrapper, not a child: the wrapper is a flex row holding label/hint
// and the code field, and this block must sit below the whole thing. Same position
// and same .bm-blik-recurring-info wrapper as block checkout
// (DetailRendererRegistry's BlikDetail), so both surfaces share one set of rules.
?>
<div class="bm-blik-recurring-info">
	<?php
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_blik_recurring_description_html() already escapes/kses-filters its content.
	echo Blue_Media_Gateway::get_blik_recurring_description_html();
	?>
</div>


<script>
	var bm_blik_recurring_payment_in_progress = false;

	var autopayBlikRecurringTimePassed = false;
	var autopayBlikRecurringTimerRunning = false;

	function autopayBlikRecurringCountdown() {
		if (autopayBlikRecurringTimePassed || autopayBlikRecurringTimerRunning) {
			return;
		}
		autopayBlikRecurringTimerRunning = true;
		setTimeout(function () {
			autopayBlikRecurringTimePassed = true;
			autopayBlikRecurringTimerRunning = false;
		}, 120000);
	}


	jQuery(document).ready(function ($) {
		var originalTriggerHandlerBlikRecurring = $.fn.triggerHandler;

		var $blikRecurringRadio = $('#atp-channel-<?php echo (int) $autopay_blik_recurring_gateway_id; ?>');
		var $bmBlikRecurringCode = $('#bluemedia_blik_recurring_code');

		$bmBlikRecurringCode.on('keydown', function (e) {
			if ($.inArray(e.keyCode, [8, 9, 13, 27, 46, 37, 38, 39, 40]) !== -1) {
				return;
			}
			if ((e.keyCode < 48 || e.keyCode > 57) && (e.keyCode < 96 || e.keyCode > 105)) {
				e.preventDefault();
			}
		});

		$bmBlikRecurringCode.on('input', function () {
			var value = $(this).val();
			bmBlikRecurringCodeValidate.call(this, value)
		});

		$blikRecurringRadio.on('change', function () {
			BmDeactivateNewOrderButton()
		});

		function bmBlikRecurringCodeValidate(value) {
			if (/^\d{6}$/.test(value)) {
				$(this).removeClass('not-valid').attr('aria-invalid', 'false');
				BmActivateNewOrderButton()
			} else {
				$(this).addClass('not-valid').attr('aria-invalid', 'true');
				BmDeactivateNewOrderButton()
			}
		}


		$.fn.triggerHandler = function (event, data) {
			if (event === 'checkout_place_order_success') {
				if ($('#atp-channel-<?php echo (int) $autopay_blik_recurring_gateway_id; ?>').is(':checked')) {
					if (false === bm_blik_recurring_payment_in_progress) {
						bm_blik_recurring_payment_in_progress = true
					}
				}

				bmCheckBlikRecurringStatus()

				return originalTriggerHandlerBlikRecurring.apply(this, arguments);
			}

			return originalTriggerHandlerBlikRecurring.apply(this, arguments);
		};


		function bmCheckBlikRecurringStatus() {
			jQuery('.bluemedia-loader').show()
			jQuery('.bluemedia-status-box').show()

			autopayBlikRecurringCountdown();

			var data = {
				action: "bm_payment_get_status_action",
				nonce: "<?php echo esc_js( wp_create_nonce( Payment_Status_Controller::NONCE_ACTION ) ); ?>",
				// Survives the account-creation/login that invalidates the nonce mid-checkout;
				// see Payment_Status_Controller::get_session_token().
				status_token: "<?php echo esc_js( Payment_Status_Controller::get_session_token() ); ?>"
			};

			jQuery.post('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', data, function (response) {

				if (response !== 0) {
					response = JSON.parse(response);

					if (response.hasOwnProperty('status')
						&& (response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_SUCCESS ); ?>'
							|| response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_ERROR ); ?>'
							|| response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_WAIT ); ?>'
							||
							response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_CHECK_DEVICE ); ?>'
							|| response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>'
						)
					) {
						if (response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_SUCCESS ); ?>') {

							if (response.hasOwnProperty('message')

							) {
								blueMediaUpdateBlikRecurringStatus(response.message, response.status)

								setTimeout(function () {
									window.location.href = response.order_received_url;

								}, 3000)

								return false
							}
							blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>')
							setTimeout(function () {
								window.location.href = response.order_received_url;
							}, 3000)
							return false
						}

						// The shop could not verify this poll, so it does not know the payment's
						// outcome. Render it neutrally -- never as a failure -- and hand the customer
						// to the order-received page, which reports the real, ITN-decided status.
						if (response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>') {
							blueMediaUpdateBlikRecurringStatus(response.message || <?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, response.status)

							if (response.order_received_url) {
								setTimeout(function () {
									window.location.href = response.order_received_url;
								}, 3000)
							}

							return false
						}

						if (response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_WAIT ); ?>'
							|| response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_CHECK_DEVICE ); ?>') {

							if (response.hasOwnProperty('message')

							) {

								if (autopayBlikRecurringTimePassed) {
									var baseUrl = response.order_received_url;
									var sepBlikRecurring = baseUrl.indexOf('?') >= 0 ? '&' : '?';
									var blikRecurringTimeoutUrl = baseUrl + sepBlikRecurring + 'blik_recurring_timeout=1';
									blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_generic_error_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, 'error')
									setTimeout(function () {
										window.location.href = blikRecurringTimeoutUrl;
									}, 3000)

								} else {
									blueMediaUpdateBlikRecurringStatus(response.message, response.status)

									setTimeout(function () {
										bmCheckBlikRecurringStatus()
									}, 3000)
								}


								return false
							}
							console.error('[Autopay] Unexpected payment status response', response);
							blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>')
							return false
						}


						if (response.status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_ERROR ); ?>') {
							if (response.hasOwnProperty('message')) {
								blueMediaUpdateBlikRecurringStatus(response.message, response.status)
								setTimeout(function () {
									window.location.href = response.order_received_url;
								}, 3000)
								return false
							}

							console.error('[Autopay] Unexpected payment status response', response);
							blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>')

							return false

						}
					}
					console.error('[Autopay] Unexpected payment status response', response);
					blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>')

					return false
				} else {
					console.error('[Autopay] Unexpected payment status response', response);
					blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>')
				}


			}).fail(function (jqXHR, textStatus, errorThrown) {
				jQuery('.bluemedia-loader').hide()
				console.error('[Autopay] Payment status request failed', textStatus, jqXHR.status);
				blueMediaUpdateBlikRecurringStatus(<?php echo $autopay_blik_recurring_unknown_status_json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>, '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>');

				return false
			});


		}


		function blueMediaUpdateBlikRecurringStatus(message, status) {
			$('#bm-blik-recurring-overlay').show();

			var $targetSpan = $('#bm-blik-recurring-overlay-status');

			if (status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_SUCCESS ); ?>') {
				$targetSpan.addClass('bm-blik-overlay-status--success').removeClass('bm-blik-overlay-status--process bm-blik-overlay-status--error');
			} else if (status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_CHECK_DEVICE ); ?>') {
				$targetSpan.addClass('bm-blik-overlay-status--process').removeClass('bm-blik-overlay-status--success bm-blik-overlay-status--error');
			} else if (status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_WAIT ); ?>') {
				$targetSpan.addClass('bm-blik-overlay-status--process').removeClass('bm-blik-overlay-status--success bm-blik-overlay-status--error');
			} else if (status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_UNKNOWN ); ?>') {
				$targetSpan.addClass('bm-blik-overlay-status--process').removeClass('bm-blik-overlay-status--success bm-blik-overlay-status--error');
			} else if (status === '<?php echo esc_js( Payment_Status_Response_Value_Object::STATUS_ERROR ); ?>') {
				$targetSpan.addClass('bm-blik-overlay-status--error').removeClass('bm-blik-overlay-status--success bm-blik-overlay-status--process');
			}

			$targetSpan.text(message);
		}

	})
	;

</script>
