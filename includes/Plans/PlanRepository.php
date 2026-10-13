<?php
/**
 * Plan Repository
 *
 * Storage layer for deposit Plans. Step 2 of the unified Plans architecture.
 * Plans are stored as a keyed array in a single option, mirroring the existing
 * `deposet_category_rules` pattern. Can be swapped for a custom table later
 * without touching callers.
 *
 * @package Deposet
 */

namespace Deposet\Plans;

defined( 'ABSPATH' ) || exit;

/**
 * PlanRepository class.
 */
class PlanRepository {

	/**
	 * Option name where plans are stored.
	 */
	const OPTION = 'deposet_plans';

	/**
	 * Default plan structure.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'id'               => '',
			'name'             => '',
			'type'             => 'percentage',
			'amount'           => '',
			'force_deposit'    => false,
			'default_selection' => 'deposit',
			// Payment plan (installments) settings, used when type = payment_plan.
			// `schedule` is the row-based definition: each row = { percent, after, unit }.
			// The legacy fields below are kept as a fallback for old plans.
			'schedule'         => array(),
			'installments'     => 3,
			'interval'         => 'month',
			'interval_count'   => 1,
			'down_payment'     => 0,
			'scope'            => 'all',
			'categories'       => array(),
			'products'         => array(),
			'exclude_products' => array(),
			'priority'         => 10,
			'enabled'          => true,
		);
	}

	/**
	 * Get all plans.
	 *
	 * @return array
	 */
	public static function get_all() {
		$plans = get_option( self::OPTION, array() );

		if ( ! is_array( $plans ) ) {
			return array();
		}

		// Normalise each plan against defaults so callers can rely on all keys.
		$defaults = self::defaults();
		foreach ( $plans as $id => $plan ) {
			$plans[ $id ] = array_merge( $defaults, (array) $plan );
		}

		return $plans;
	}

	/**
	 * Get only enabled plans.
	 *
	 * @return array
	 */
	public static function get_enabled() {
		return array_filter(
			self::get_all(),
			static function ( $plan ) {
				return ! empty( $plan['enabled'] );
			}
		);
	}

	/**
	 * Get a single plan by ID.
	 *
	 * @param string $id Plan ID.
	 * @return array|false
	 */
	public static function get( $id ) {
		$plans = self::get_all();
		return isset( $plans[ $id ] ) ? $plans[ $id ] : false;
	}

	/**
	 * Create or update a plan.
	 *
	 * @param array $plan Plan data.
	 * @return string The plan ID.
	 */
	public static function save( $plan ) {
		$plan  = array_merge( self::defaults(), $plan );
		$plans = self::get_all();

		if ( empty( $plan['id'] ) ) {
			$plan['id'] = 'plan_' . time() . '_' . wp_rand( 1000, 9999 );
		}

		$plans[ $plan['id'] ] = $plan;
		update_option( self::OPTION, $plans );

		return $plan['id'];
	}

	/**
	 * Delete a plan.
	 *
	 * @param string $id Plan ID.
	 * @return bool
	 */
	public static function delete( $id ) {
		$plans = self::get_all();

		if ( isset( $plans[ $id ] ) ) {
			unset( $plans[ $id ] );
			update_option( self::OPTION, $plans );
			return true;
		}

		return false;
	}

	/**
	 * Whether any plans exist at all.
	 *
	 * @return bool
	 */
	public static function has_plans() {
		return ! empty( self::get_all() );
	}
}
