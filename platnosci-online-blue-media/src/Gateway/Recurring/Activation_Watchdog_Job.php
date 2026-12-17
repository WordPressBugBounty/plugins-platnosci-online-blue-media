<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Activation_Watchdog_Job — closes the recurring-activation state machine.
 *
 * Mandate activation is two-phase and the phases travel independently: the
 * Przedtransakcja answers synchronously about the PAYMENT only, while the
 * mandate itself (`ClientHash`) arrives later, in a separate RPAN webhook
 * (`RPAN_Webhook_Handler::save_activation()` — the only writer of that data).
 * Nothing used to ask whether phase two ever happened, so an activation that
 * silently stopped half-way surfaced only at the first renewal attempt, i.e.
 * after a full billing period: the customer had paid, the subscription read
 * "active", and the shop held no signal at all.
 *
 * This job is that missing question, asked once, shortly after checkout.
 *
 * It does NOT repair anything — a mandate can only ever be created by an RPAN
 * following a fresh bank authorisation, so automatic renewal stays unavailable.
 * What it does is convert a silent failure into a recorded one while someone
 * can still act on it: the subscription is flagged
 * (`Recurring_Subscription_Store::mark_mandate_missing()`), support sees why in
 * the order notes, and the customer is told that renewals will need paying by
 * hand.
 *
 * @package bm-woocommerce
 */

namespace Ilabs\BM_Woocommerce\Gateway\Recurring;

defined( 'ABSPATH' ) || exit;

use WC_Order;
use WPDesk\FlexibleSubscriptions\Subscription\Subscription;

/**
 * Verifies, after a delay, that an initiated recurring activation actually completed.
 */
class Activation_Watchdog_Job {

	private const HOOK = 'bm_recurring_activation_watchdog';

	/**
	 * How long to wait before asking whether the mandate arrived.
	 *
	 * No documented Autopay SLA for RPAN delivery exists. Observed successful
	 * activations landed within the same second as the payment confirmation
	 * (testbox, 2026-11-30), so this is deliberately an order of magnitude more
	 * generous: long enough that a merely slow RPAN is never mistaken for a
	 * missing one, short enough that the shop learns about a real failure the
	 * same day rather than a billing period later.
	 */
	public const DELAY_SECONDS = 15 * MINUTE_IN_SECONDS;

	/**
	 * How many times this check may run for one order. The second pass exists
	 * only so a payment that had not settled by the first one still gets
	 * checked — never to retry the verdict itself.
	 *
	 * Only the order id and this counter cross into Action Scheduler's storage —
	 * never a ClientHash or a BLIK code; everything else is re-derived at run
	 * time, the same convention `Deactivation_Retry_Job` already follows.
	 */
	public const MAX_ATTEMPTS = 2;

	/**
	 * Schedules the check for one order whose activation was accepted by Autopay.
	 *
	 * @param int $order_id WooCommerce order whose activation was initiated.
	 * @param int $attempt  1 for the initial check; 2 when re-armed because the
	 *                      payment had not settled yet (see run()).
	 *
	 * @return bool True when a check was actually scheduled.
	 */
	public static function schedule( int $order_id, int $attempt = 1 ): bool {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			// Action Scheduler ships with WooCommerce, but this must never fatal on
			// a checkout request if it is somehow unavailable — the activation
			// itself already succeeded and must not be rolled back over a missing
			// diagnostic.
			( new Recurring_Logger() )->warning( 'activation_watchdog_not_scheduled', [
				'order_id' => $order_id,
				'reason'   => 'action_scheduler_unavailable',
			] );

			return false;
		}

		if ( function_exists( 'as_has_scheduled_action' )
			&& as_has_scheduled_action( self::HOOK, [
				'order_id' => $order_id,
				'attempt'  => $attempt,
			] )
		) {
			// Same order reaching this branch twice (an order-pay retry of a
			// still-unpaid order) must not queue a second identical check.
			return false;
		}

		$scheduled = as_schedule_single_action(
			time() + self::DELAY_SECONDS,
			self::HOOK,
			[
				'order_id' => $order_id,
				'attempt'  => $attempt,
			]
		);

		( new Recurring_Logger() )->debug( 'activation_watchdog_scheduled', [
			'order_id'      => $order_id,
			'attempt'       => $attempt,
			'delay_seconds' => self::DELAY_SECONDS,
			'scheduled'     => 0 !== $scheduled,
		] );

		return 0 !== $scheduled;
	}

	/**
	 * Registers the Action Scheduler callback. Must be called unconditionally at
	 * plugin boot (`Plugin::before_init()`), not deferred into
	 * `Blue_Media_Gateway`'s constructor — same reasoning as
	 * `Deactivation_Retry_Job`/`Renewal_Status_Check_Job`: a bare queue-runner
	 * request has no reason to construct the gateway on its own.
	 */
	public function register(): void {
		add_action( self::HOOK, [ $this, 'run' ], 10, 2 );
	}

	/**
	 * Action Scheduler callback.
	 *
	 * @param int $order_id WooCommerce order whose activation was initiated.
	 * @param int $attempt  Which pass this is; see MAX_ATTEMPTS.
	 */
	public function run( int $order_id, int $attempt = 1 ): void {
		if ( function_exists( 'WC' ) ) {
			WC()->payment_gateways();
		}

		$logger = new Recurring_Logger();
		$order  = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			$logger->warning( 'activation_watchdog_skipped', [
				'order_id' => $order_id,
				'reason'   => 'order_not_found',
			] );

			return;
		}

		if ( $order->has_status( [ 'failed', 'cancelled' ] ) ) {
			// Autopay accepted the activation synchronously, but the payment then
			// failed outright. Reporting here would be actively wrong: the
			// customer-facing note states that the payment went through, and there
			// is no live subscription to warn anyone about. Autopay's own test
			// matrix reaches this state deliberately (a no-RPAN code combined with
			// a FAILURE-triggering amount), so it is reachable, not theoretical.
			$logger->debug( 'activation_watchdog_skipped', [
				'order_id' => $order_id,
				'reason'   => 'payment_failed',
				'status'   => $order->get_status(),
			] );

			return;
		}

		if ( $order->needs_payment() ) {
			// Not failed, just not settled yet -- Autopay can delay the status
			// notification (its test matrix does so on purpose). Skipping outright
			// would reintroduce exactly the silence this job exists to break, so
			// re-arm once instead of deciding on incomplete information.
			if ( $attempt < self::MAX_ATTEMPTS ) {
				self::schedule( $order_id, $attempt + 1 );

				$logger->debug( 'activation_watchdog_deferred', [
					'order_id' => $order_id,
					'attempt'  => $attempt,
					'status'   => $order->get_status(),
				] );

				return;
			}

			$logger->warning( 'activation_watchdog_skipped', [
				'order_id' => $order_id,
				'reason'   => 'still_unpaid_after_final_attempt',
				'status'   => $order->get_status(),
			] );

			return;
		}

		$store        = new Recurring_Subscription_Store();
		$subscription = $store->find_subscription_for_order( $order );

		if ( ! $subscription instanceof Subscription ) {
			// find_subscription_for_order() already logs the "not exactly one"
			// case itself; nothing actionable here either way.
			$logger->warning( 'activation_watchdog_skipped', [
				'order_id' => $order_id,
				'reason'   => 'no_subscription_for_order',
			] );

			return;
		}

		// Deliberately the status-ignoring read: the question is "did a mandate
		// ever exist", not "is one usable now". An RPAN that arrived and was then
		// deactivated (RPDN, cancellation) within this window is a completed
		// activation, and must not be reported as one that never happened.
		if ( null !== $store->get_recurring_data_ignoring_status( $subscription ) ) {
			$logger->debug( 'activation_watchdog_ok', [
				'order_id'        => $order_id,
				'subscription_id' => $subscription->get_id(),
			] );

			return;
		}

		if ( $store->is_mandate_missing( $subscription ) ) {
			// Already recorded — by the synchronous checkout fallback, or by an
			// earlier run of this job. Never note or notify twice.
			return;
		}

		if ( $subscription->is_finalized() ) {
			// Cancelled/expired/switched in the meantime — there is no future
			// renewal to warn anyone about.
			$logger->debug( 'activation_watchdog_skipped', [
				'order_id'        => $order_id,
				'subscription_id' => $subscription->get_id(),
				'reason'          => 'subscription_finalized',
			] );

			return;
		}

		$logger->warning( 'activation_watchdog_mandate_missing', [
			'order_id'        => $order_id,
			'subscription_id' => $subscription->get_id(),
		] );

		$store->mark_mandate_missing( $subscription );

		// Admin/support-only — deliberately carries the same recognisable wording
		// as the synchronous fallback's note, because to whoever reads the order
		// later the two situations are the same fact: this subscription will not
		// renew by itself.
		$order->add_order_note( sprintf(
			/* translators: %s: technical reason the activation never completed. */
			__( 'Autopay: BLIK Recurring activation failed (%s) -- the payment was collected, but no recurring mandate was ever registered. Automatic renewal is not available for this subscription.', 'platnosci-online-blue-media' ),
			'no RPAN received'
		) );

		// Unlike a failed renewal, nothing else emails the customer here: this
		// order was paid successfully, so no failed-order mail is ever sent for
		// it. The second argument is what both stores the note and delivers it --
		// WC_Order::add_order_note() fires `woocommerce_new_customer_note` itself
		// for a customer note (class-wc-order.php), so firing it again here would
		// send the very same mail twice.
		$order->add_order_note(
			__( 'We were unable to set up automatic renewal for this subscription. Your payment went through, but future renewals will need to be paid manually -- we will email you a secure payment link ahead of each one.', 'platnosci-online-blue-media' ),
			true
		);
	}
}
