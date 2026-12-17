<?php // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.ShortPrefixPassed -- "bm" in package name is a pre-existing convention across this codebase.
/**
 * Channel_Order_Service — applies the merchant's saved drag-and-drop channel order
 * to a gateway-group tree. Single source of truth shared by Classic (Payment_Channel_Renderer)
 * and Blocks (Gateway_List_Mapper_Block_Checkout), which previously each maintained their
 * own byte-for-byte copy of this logic.
 *
 * @package Ilabs\BM_Woocommerce\Domain\Service\Gateway_List
 */

namespace Ilabs\BM_Woocommerce\Domain\Service\Gateway_List;

defined( 'ABSPATH' ) || exit;

use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\Gateway as View_Model_Gateway;
use Ilabs\BM_Woocommerce\Domain\Model\White_Label\v3\View_Model\View_Model_Group;

/**
 * Sorts gateway groups/gateways according to the admin's saved drag-and-drop order,
 * and resolves the stable slugs that order is keyed by.
 */
class Channel_Order_Service {

	/**
	 * Group slugs whose gateways are rendered as individually-orderable siblings in the
	 * admin drag-and-drop panel, rather than as one collapsible group. Grew reactively as
	 * Autopay's own API shape changed (e.g. 'wallet' split into 'apple_pay'/'google_pay').
	 */
	private const SPLIT_GROUP_SLUGS = [
		'wallet',     // Apple Pay / Google Pay (legacy gatewayList groupType).
		'apple_pay',  // Apple Pay (gatewayList groupType APPLE_PAY).
		'google_pay', // Google Pay (gatewayList groupType GOOGLE_PAY).
		'bnpl',       // Kup teraz, zapłać później / PayPo.
		'fr',         // Volkswagen / SGB / Other banks.
	];

	/**
	 * Apply saved drag-and-drop ordering to view-model groups.
	 *
	 * @param View_Model_Group[] $groups The groups to sort.
	 *
	 * @return View_Model_Group[]
	 */
	public function sort_groups( array $groups ): array {
		$saved_order = $this->get_saved_group_order();

		if ( empty( $saved_order ) || empty( $groups ) ) {
			return $groups;
		}

		$slug_to_group      = array();
		$gateway_pref_order = array();

		foreach ( $groups as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}

			$group_slug                   = $this->get_group_slug( $group );
			$slug_to_group[ $group_slug ] = $group;

			if ( $this->is_split_group( $group ) ) {
				foreach ( $group->getGateways() as $gateway ) {
					if ( ! $gateway instanceof View_Model_Gateway ) {
						continue;
					}
					$slug_to_group[ $this->get_gateway_slug( $gateway ) ] = $group;
				}
			}
		}

		$sorted = array();
		$added  = array();

		foreach ( $saved_order as $slug ) {
			if ( isset( $slug_to_group[ $slug ] ) ) {
				$group      = $slug_to_group[ $slug ];
				$group_slug = $this->get_group_slug( $group );

				if ( $this->is_split_group( $group ) && 0 === strpos( $slug, 'gateway-' ) ) {
					$gateway_pref_order[ $group_slug ][] = $slug;
				}

				if ( isset( $added[ $group_slug ] ) ) {
					continue;
				}

				$sorted[]             = $group;
				$added[ $group_slug ] = true;
			}
		}

		foreach ( $groups as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}
			$group_slug = $this->get_group_slug( $group );
			if ( isset( $added[ $group_slug ] ) ) {
				continue;
			}
			$sorted[]             = $group;
			$added[ $group_slug ] = true;
		}

		// Reorder gateways inside split groups according to saved preferences.
		foreach ( $sorted as $group ) {
			if ( ! $group instanceof View_Model_Group ) {
				continue;
			}
			if ( ! $this->is_split_group( $group ) ) {
				continue;
			}

			$gateways = $group->getGateways();
			if ( empty( $gateways ) ) {
				continue;
			}

			$gateway_map = array();
			foreach ( $gateways as $gateway ) {
				if ( ! $gateway instanceof View_Model_Gateway ) {
					continue;
				}
				$gateway_map[ $this->get_gateway_slug( $gateway ) ] = $gateway;
			}

			$ordered    = array();
			$group_slug = $this->get_group_slug( $group );

			if ( isset( $gateway_pref_order[ $group_slug ] ) ) {
				foreach ( $gateway_pref_order[ $group_slug ] as $slug ) {
					if ( isset( $gateway_map[ $slug ] ) ) {
						$ordered[] = $gateway_map[ $slug ];
						unset( $gateway_map[ $slug ] );
					}
				}
			}

			foreach ( $gateways as $gateway ) {
				if ( ! $gateway instanceof View_Model_Gateway ) {
					continue;
				}
				$slug = $this->get_gateway_slug( $gateway );
				if ( isset( $gateway_map[ $slug ] ) ) {
					$ordered[] = $gateway_map[ $slug ];
					unset( $gateway_map[ $slug ] );
				}
			}

			$group->setGateways( $ordered );
		}

		return $sorted;
	}

	/**
	 * Build stable identifier for group ordering / CSS hooks.
	 *
	 * @param View_Model_Group $group The group to build slug for.
	 *
	 * @return string
	 */
	public function get_group_slug( View_Model_Group $group ): string {
		$source = $group->getType() ? $group->getType() : $group->getTitle();
		$slug   = sanitize_title( $source );

		if ( '' === $slug ) {
			$slug = 'group-' . substr( md5( $group->getTitle() . '|' . $group->getOrder() ), 0, 8 );
		}

		return $slug;
	}

	/**
	 * Build slug for individual gateway.
	 *
	 * @param View_Model_Gateway $gateway The gateway to build slug for.
	 *
	 * @return string
	 */
	public function get_gateway_slug( View_Model_Gateway $gateway ): string {
		return 'gateway-' . (int) $gateway->getGatewayID();
	}

	/**
	 * Check whether a group's gateways should be rendered as individually-orderable
	 * siblings in the admin panel, rather than as one collapsible group.
	 *
	 * @param View_Model_Group $group The group to check.
	 *
	 * @return bool
	 */
	public function is_split_group( View_Model_Group $group ): bool {
		return in_array( $this->get_group_slug( $group ), self::SPLIT_GROUP_SLUGS, true );
	}

	/**
	 * Retrieve normalized list of saved slugs from the admin UI.
	 *
	 * @return string[]
	 */
	private function get_saved_group_order(): array {
		$saved = (string) get_option( 'bm_payment_methods_order', '' );

		if ( '' === $saved ) {
			return array();
		}

		$parts      = array_filter( array_map( 'trim', explode( ',', $saved ) ) );
		$normalized = array();

		foreach ( $parts as $slug ) {
			$slug = strtolower( $slug );

			// Backward compatibility: older plugin versions saved slugs with a
			// 'bm-group-' prefix; current admin-sortable.js never writes it anymore.
			if ( 0 === strpos( $slug, 'bm-group-' ) ) {
				$slug = substr( $slug, 9 );
			}

			$slug = sanitize_title( $slug );

			if ( '' !== $slug ) {
				$normalized[] = $slug;
			}
		}

		return array_unique( $normalized );
	}
}
