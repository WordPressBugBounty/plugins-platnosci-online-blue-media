<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Renewal_Order_Diagnostics_Panel — read-only recurring diagnostics on the
 * renewal order edit screen.
 *
 * Rendered as a side metabox that deliberately mirrors
 * `Subscription_Diagnostics_Metabox` on the subscription screen — same title,
 * same label/value shape. The earlier implementation printed a bare `<h3>` plus
 * one paragraph through `woocommerce_admin_order_data_after_billing_address`:
 * technically correct and verifiably present in the DOM, but it read as part of
 * the billing address column rather than as an Autopay panel, and its only
 * content was the raw `seq=1 state=success source=auto`. A pre-release
 * regression test reported "no Autopay panel on the renewal order, no attempt
 * number, no status" while looking straight at it. Both halves of that report
 * are addressed here: a recognisable container, and labelled fields instead of
 * machine strings.
 *
 * Registered on whichever order screen `add_meta_boxes` is firing for, so the
 * same code covers the legacy posts table (`shop_order`) and HPOS
 * (`wc_get_page_screen_id( 'shop-order' )`) without having to know which
 * storage backend is active.
 *
 * No AJAX, no unblock/force-resolve tooling — read-only.
 *
 * @package bm-woocommerce
 */

namespace Ilabs\BM_Woocommerce\Gateway\Recurring\Admin;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Gateway\Recurring\Attempt_State_Store;
use WC_Order;
use WP_Post;
use WPDesk\FlexibleSubscriptions\Subscription\Renewal\Renewal;

/**
 * Renders a read-only "Autopay — recurring" side metabox on the renewal order
 * edit screen.
 */
final class Renewal_Order_Diagnostics_Panel {

	/**
	 * Diagnostic-only snapshot of the last resolved attempt, written by
	 * `Recurring_Result_Applier` inside the same side-effects-claim-protected path
	 * that deletes the live `Attempt_State_Store` record. Read here by its literal
	 * key for the same reason that class documents writing it: it is a diagnostic
	 * trail, never a source of truth for any decision.
	 *
	 * @var string
	 */
	private const LAST_ATTEMPT_SNAPSHOT_META_KEY = '_autopay_last_attempt_snapshot';

	/**
	 * Registers the `add_meta_boxes` callback.
	 */
	public function register(): void {
		add_action( 'add_meta_boxes', [ $this, 'maybe_add_meta_box' ], 10, 2 );
	}

	/**
	 * Registers the metabox on the order screen currently being built, and only
	 * for an order this integration actually has something to say about.
	 *
	 * `add_meta_boxes` fires for every edit screen in wp-admin, so the order is
	 * resolved (and rejected) first; registering a metabox that would render
	 * "nothing to show" on every post type is worse than not registering it.
	 *
	 * @param string                $screen_id     Post type (legacy posts table) or
	 *                                             screen id (HPOS) — both are accepted
	 *                                             by `add_meta_box()`.
	 * @param WP_Post|WC_Order|null $post_or_order Post (legacy) or order (HPOS) being edited.
	 */
	public function maybe_add_meta_box( $screen_id, $post_or_order = null ): void {
		$order = $this->resolve_order( $post_or_order );

		if ( ! $order instanceof WC_Order || ! $this->has_recurring_history( $order ) ) {
			return;
		}

		add_meta_box(
			'autopay-renewal-attempt-diagnostics',
			// Deliberately the SAME title as the subscription-screen metabox: an
			// admin who learned to look for this box on one screen must find it
			// under the same name on the other.
			__( 'Autopay — recurring', 'platnosci-online-blue-media' ),
			[ $this, 'render' ],
			is_string( $screen_id ) && '' !== $screen_id ? $screen_id : null,
			'side',
			'default'
		);
	}

	/**
	 * Renders the metabox contents.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (legacy posts table) or order (HPOS).
	 */
	public function render( $post_or_order ): void {
		$order = $this->resolve_order( $post_or_order );

		if ( ! $order instanceof WC_Order ) {
			echo '<p>' . esc_html__( 'No diagnostic data available.', 'platnosci-online-blue-media' ) . '</p>';

			return;
		}

		$attempt = ( new Attempt_State_Store() )->get_current_attempt( $order->get_id() );

		if ( null !== $attempt ) {
			$this->render_current_attempt( $order, $attempt );

			return;
		}

		$snapshot = $this->read_last_attempt_snapshot( $order );

		if ( null !== $snapshot ) {
			$this->render_last_attempt( $order, $snapshot );

			return;
		}

		echo '<p>' . esc_html__( 'No recurring attempt recorded for this order.', 'platnosci-online-blue-media' ) . '</p>';
	}

	/**
	 * Renders the live, unresolved attempt record.
	 *
	 * @param WC_Order $order   Order being edited.
	 * @param array    $attempt Record from `Attempt_State_Store::get_current_attempt()`.
	 */
	private function render_current_attempt( WC_Order $order, array $attempt ): void {
		$state = (string) ( $attempt['state'] ?? '' );
		$seq   = (int) ( $attempt['seq'] ?? 0 );

		echo '<p><strong>' . esc_html__( 'Current attempt', 'platnosci-online-blue-media' ) . '</strong></p>';

		$this->render_row( __( 'Attempt number', 'platnosci-online-blue-media' ), (string) $seq );
		$this->render_row( __( 'Status', 'platnosci-online-blue-media' ), $this->state_label( $state ) );
		$this->render_row(
			__( 'Source', 'platnosci-online-blue-media' ),
			$this->source_label( (string) ( $attempt['context']['source'] ?? '' ) )
		);
		$this->render_row(
			__( 'Gateway OrderID', 'platnosci-online-blue-media' ),
			Attempt_State_Store::build_order_id( $order->get_id(), $seq )
		);
		$this->render_row(
			__( 'Autopay transaction ID', 'platnosci-online-blue-media' ),
			(string) ( $attempt['remote_id'] ?? '' )
		);
		$this->render_row( __( 'Reason', 'platnosci-online-blue-media' ), (string) ( $attempt['reason'] ?? '' ) );
		$this->render_row(
			__( 'Started', 'platnosci-online-blue-media' ),
			$this->format_timestamp( $attempt['started_at'] ?? null )
		);

		if ( Attempt_State_Store::STATE_UNKNOWN === $state ) {
			echo '<p style="color:#b32d2e;">'
				. esc_html(
					sprintf(
						/* translators: %s: machine-readable reason the outcome could not be determined. */
						__( 'Blocked — requires manual review (reason: %s).', 'platnosci-online-blue-media' ),
						(string) ( $attempt['reason'] ?? '' )
					)
				)
				. '</p>';

			return;
		}

		if ( in_array( $state, [ Attempt_State_Store::STATE_STARTING, Attempt_State_Store::STATE_SENT ], true ) ) {
			echo '<p>' . esc_html__( 'Blocked — an attempt is currently in progress.', 'platnosci-online-blue-media' ) . '</p>';
		}
	}

	/**
	 * Renders the diagnostic snapshot left behind by the last resolved attempt.
	 *
	 * @param WC_Order $order    Order being edited.
	 * @param array    $snapshot Decoded `_autopay_last_attempt_snapshot` meta.
	 */
	private function render_last_attempt( WC_Order $order, array $snapshot ): void {
		$seq = (int) ( $snapshot['seq'] ?? 0 );

		echo '<p><strong>' . esc_html__( 'Last attempt (diagnostic only, not authoritative)', 'platnosci-online-blue-media' ) . '</strong></p>';

		$this->render_row( __( 'Attempt number', 'platnosci-online-blue-media' ), (string) $seq );
		$this->render_row(
			__( 'Status', 'platnosci-online-blue-media' ),
			$this->state_label( (string) ( $snapshot['state'] ?? '' ) )
		);
		$this->render_row(
			__( 'Source', 'platnosci-online-blue-media' ),
			$this->source_label( (string) ( $snapshot['source'] ?? '' ) )
		);
		$this->render_row(
			__( 'Gateway OrderID', 'platnosci-online-blue-media' ),
			Attempt_State_Store::build_order_id( $order->get_id(), $seq )
		);
		$this->render_row(
			__( 'Autopay transaction ID', 'platnosci-online-blue-media' ),
			(string) ( $snapshot['remote_id'] ?? '' )
		);
		$this->render_row( __( 'Reason', 'platnosci-online-blue-media' ), (string) ( $snapshot['reason'] ?? '' ) );
		$this->render_row(
			__( 'Resolved', 'platnosci-online-blue-media' ),
			$this->format_timestamp( $snapshot['resolved_at'] ?? null )
		);
	}

	/**
	 * Prints one label/value row, or nothing at all when the value is empty — an
	 * empty "Reason:" line tells the reader less than its absence does.
	 *
	 * @param string $label Field label.
	 * @param string $value Already-resolved field value.
	 */
	private function render_row( string $label, string $value ): void {
		if ( '' === $value ) {
			return;
		}

		echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( $value ) . '</p>';
	}

	/**
	 * Human-readable attempt state. Falls back to the raw stored value rather than
	 * to an empty string: an unmapped state is itself diagnostic information.
	 *
	 * @param string $state Raw `Attempt_State_Store` state.
	 *
	 * @return string
	 */
	private function state_label( string $state ): string {
		switch ( $state ) {
			case Attempt_State_Store::STATE_STARTING:
				return __( 'Started — not sent to Autopay yet', 'platnosci-online-blue-media' );
			case Attempt_State_Store::STATE_SENT:
				return __( 'Sent — awaiting Autopay confirmation', 'platnosci-online-blue-media' );
			case Attempt_State_Store::STATE_SUCCESS:
				return __( 'Success', 'platnosci-online-blue-media' );
			case Attempt_State_Store::STATE_FAILURE:
				return __( 'Failure', 'platnosci-online-blue-media' );
			case Attempt_State_Store::STATE_UNKNOWN:
				return __( 'Undetermined — requires manual review', 'platnosci-online-blue-media' );
			default:
				return $state;
		}
	}

	/**
	 * Human-readable attempt source. The three values below are the only ones this
	 * plugin ever writes into an attempt context (`auto`, `manual`, `ordinary`);
	 * anything else is passed through unchanged for the same reason as in
	 * state_label().
	 *
	 * @param string $source Raw attempt context source.
	 *
	 * @return string
	 */
	private function source_label( string $source ): string {
		switch ( $source ) {
			case 'auto':
				return __( 'automatic renewal charge', 'platnosci-online-blue-media' );
			case 'manual':
				return __( 'manual charge on the saved instrument', 'platnosci-online-blue-media' );
			case 'ordinary':
				return __( 'one-off repayment by the customer', 'platnosci-online-blue-media' );
			default:
				return $source;
		}
	}

	/**
	 * Formats a stored UNIX timestamp in the site's timezone and date format.
	 *
	 * @param mixed $timestamp Raw stored value; anything non-positive yields ''.
	 *
	 * @return string
	 */
	private function format_timestamp( $timestamp ): string {
		$timestamp = is_numeric( $timestamp ) ? (int) $timestamp : 0;

		if ( $timestamp <= 0 ) {
			return '';
		}

		return (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Reads and decodes the last-attempt snapshot meta.
	 *
	 * @param WC_Order $order Order being edited.
	 *
	 * @return array|null Decoded snapshot, or null when absent/unreadable.
	 */
	private function read_last_attempt_snapshot( WC_Order $order ): ?array {
		$raw = $order->get_meta( self::LAST_ATTEMPT_SNAPSHOT_META_KEY );

		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}

		$snapshot = json_decode( $raw, true );

		return is_array( $snapshot ) ? $snapshot : null;
	}

	/**
	 * Whether this order is one this panel has anything to say about.
	 *
	 * Deliberately NOT gated on `Renewal::is_renewal_order()` alone. That call is
	 * the single reason the panel can vanish without a trace: it depends on a
	 * Flexible Subscriptions class AND on FS's own `_fsb_order_type` meta, and when
	 * either is absent the panel used to render nothing at all — indistinguishable,
	 * from the outside, from "there is no data". Our own attempt record and
	 * snapshot are written by this plugin and are therefore the signals we can
	 * actually vouch for; FS's markers only widen the net so a renewal order that
	 * has not been charged yet still gets the "no attempt recorded" line.
	 *
	 * Ordered cheapest-first: the three meta reads are already loaded with the
	 * order, the `Attempt_State_Store` lookup is a query and runs last.
	 *
	 * @param WC_Order $order Order being edited.
	 *
	 * @return bool
	 */
	private function has_recurring_history( WC_Order $order ): bool {
		if ( 'renewal' === (string) $order->get_meta( '_fsb_order_type' ) ) {
			return true;
		}

		if ( 0 < (int) $order->get_meta( '_subscription_renewal' ) ) {
			return true;
		}

		if ( class_exists( Renewal::class ) && Renewal::is_renewal_order( $order ) ) {
			return true;
		}

		if ( null !== $this->read_last_attempt_snapshot( $order ) ) {
			return true;
		}

		return null !== ( new Attempt_State_Store() )->get_current_attempt( $order->get_id() );
	}

	/**
	 * Resolves the object `add_meta_boxes`/the metabox callback was handed into a
	 * WC_Order. WordPress passes a WP_Post on the legacy posts table and
	 * WooCommerce passes the order itself under HPOS; everything else (every other
	 * post type's edit screen) resolves to null.
	 *
	 * @param WP_Post|WC_Order|mixed $post_or_order Whatever WordPress/WooCommerce passed.
	 *
	 * @return WC_Order|null
	 */
	private function resolve_order( $post_or_order ): ?WC_Order {
		if ( $post_or_order instanceof WC_Order ) {
			return $post_or_order;
		}

		if ( $post_or_order instanceof WP_Post && 'shop_order' === $post_or_order->post_type ) {
			$order = wc_get_order( $post_or_order->ID );

			return $order instanceof WC_Order ? $order : null;
		}

		return null;
	}
}
