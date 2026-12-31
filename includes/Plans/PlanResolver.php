<?php
/**
 * Plan Resolver
 *
 * Single source of truth for "what deposit applies to this product / cart".
 *
 * STEP 1 of the unified Plans architecture: this resolver currently reads the
 * EXISTING data sources (global options, category rules, per-product meta) and
 * reproduces the legacy resolution logic exactly, so behaviour is unchanged.
 * Once the Plans data model + admin UI land, only the bodies of these methods
 * change — every caller already routes through here.
 *
 * @package Deposet
 */

namespace Deposet\Plans;

use Deposet\Helpers\Utilities;
use Deposet\Plans\PlanRepository;
use Deposet\Install\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * PlanResolver class.
 */
class PlanResolver {

	/**
	 * Whether the legacy (pre-Plans) resolution should still be used.
	 *
	 * Once the Plans migration has run, Deposit Rules are the single source of
	 * truth: a product with no matching rule has no deposit. Before that, the
	 * legacy global/category/per-product options keep behaving as they did.
	 *
	 * @return bool
	 */
	private static function use_legacy_fallback() {
		return ! get_option( Migration::FLAG );
	}

	/**
	 * Whether deposits are enabled/available for a given product.
	 *
	 * Mirrors the legacy ProductDeposit::is_deposit_enabled() gating
	 * (global toggle, login requirement, role restrictions, inherit/override).
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function is_enabled_for_product( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		// Global toggle.
		if ( 'yes' !== get_option( 'deposet_enable' ) ) {
			return false;
		}

		// Login requirement.
		if ( 'yes' === get_option( 'deposet_require_login' ) && ! is_user_logged_in() ) {
			return false;
		}

		// Role restrictions.
		if ( is_user_logged_in() ) {
			$disabled_roles = get_option( 'deposet_disable_roles', array() );
			$user           = wp_get_current_user();

			if ( ! empty( $disabled_roles ) && array_intersect( $disabled_roles, $user->roles ) ) {
				return false;
			}
		}

		// The display-location setting governs every deposit shown on the product
		// page. When set to checkout-only nothing renders here — product- and
		// category-specific plans are picked up by the checkout deposit option.
		if ( ! self::product_display_enabled() ) {
			return false;
		}

		// A product- or category-specific deposit is explicit merchant intent.
		if ( self::has_specific_product_deposit( $product ) ) {
			return true;
		}

		// A matching (all-scope) plan applies, with its exclusion list respected.
		if ( self::match_product_plan( $product ) ) {
			return true;
		}

		// No rule matches this product. Without the legacy fallback that means
		// no deposit, rather than silently applying the global default amount.
		if ( ! self::use_legacy_fallback() ) {
			return false;
		}

		// Legacy override explicitly disabling this product.
		return 'no' !== get_post_meta( $product->get_id(), '_deposet_enable', true );
	}

	/**
	 * Whether a product has a product- or category-specific deposit configured.
	 *
	 * This is distinct from the store-wide default deposit: specific deposits are
	 * explicit merchant intent (a plan scoped to this product/category, or a legacy
	 * per-product override / category rule). Where they surface is still governed
	 * by the "deposit display location" setting.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function has_specific_product_deposit( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		// Plan scoped to this product or its categories.
		$plan = self::match_product_plan( $product );
		if ( $plan && in_array( $plan['scope'], array( 'products', 'categories' ), true ) ) {
			return true;
		}

		if ( ! self::use_legacy_fallback() ) {
			return false;
		}

		// Legacy per-product override explicitly enabling deposits.
		if ( 'yes' === get_post_meta( $product->get_id(), '_deposet_enable', true ) ) {
			return true;
		}

		// Legacy category rule.
		if ( self::has_category_deposit( $product ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Where the store-wide default deposit may be offered.
	 *
	 * Reads the `deposet_deposit_display` option; when unset (e.g. before the
	 * setting has been saved), derives a backward-compatible default from the
	 * legacy `deposet_checkout_enabled` toggle so existing stores behave the same.
	 *
	 * @return string 'product' | 'checkout' | 'both'
	 */
	public static function get_display_location() {
		$value = get_option( 'deposet_deposit_display', '' );

		if ( in_array( $value, array( 'product', 'checkout', 'both' ), true ) ) {
			return $value;
		}

		// Legacy: product pages always showed the default; checkout was opt-in.
		return ( 'yes' === get_option( 'deposet_checkout_enabled' ) ) ? 'both' : 'product';
	}

	/**
	 * Whether the store-wide default deposit should appear on product pages.
	 *
	 * @return bool
	 */
	public static function product_display_enabled() {
		return in_array( self::get_display_location(), array( 'product', 'both' ), true );
	}

	/**
	 * Whether the store-wide default deposit should appear on the checkout page.
	 *
	 * @return bool
	 */
	public static function checkout_display_enabled() {
		return in_array( self::get_display_location(), array( 'checkout', 'both' ), true );
	}

	/**
	 * Resolve the deposit data for a product.
	 *
	 * Mirrors the legacy Utilities::get_product_deposit_data() calculation
	 * (inherit -> category rule -> global default), then computes amounts.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false {type, amount, deposit_value, remaining, total} or false.
	 */
	public static function for_product( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		$price = $product->get_price();

		if ( ! $price ) {
			return false;
		}

		// Deposits must be globally enabled.
		if ( 'yes' !== get_option( 'deposet_enable' ) ) {
			return false;
		}

		// Payment plan (installments) takes its own calculation path.
		$plan = self::match_product_plan( $product );
		if ( $plan && 'payment_plan' === $plan['type'] ) {
			return self::build_payment_plan_data( (float) $price, $plan );
		}

		list( $deposit_type, $deposit_amount ) = self::resolve_type_amount( $product );

		if ( ! $deposit_amount ) {
			return false;
		}

		if ( 'percentage' === $deposit_type ) {
			$deposit_value = ( $price * $deposit_amount ) / 100;
		} else {
			$deposit_value = min( floatval( $deposit_amount ), $price );
		}

		$remaining = $price - $deposit_value;

		return array(
			'type'          => $deposit_type,
			'amount'        => $deposit_amount,
			'deposit_value' => $deposit_value,
			'remaining'     => $remaining,
			'total'         => $price,
		);
	}

	/**
	 * All enabled plans that apply to a product, ranked most-specific first.
	 *
	 * Unlike match_product_plan() (which returns only the single best plan), this
	 * returns every matching plan so a product can offer multiple options (e.g. a
	 * 3-month and a 6-month installment plan). Store-wide (all-scope) plans are
	 * only included when the display-location setting allows the product page.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array[] List of plan arrays.
	 */
	public static function matching_plans_for_product( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return array();
		}

		$plans = PlanRepository::get_enabled();
		if ( empty( $plans ) ) {
			return array();
		}

		$product_id   = $product->get_id();
		$parent_id    = $product->get_parent_id();
		$category_ids = $product->get_category_ids();

		// Variations inherit their parent's categories.
		if ( $parent_id && empty( $category_ids ) ) {
			$parent = wc_get_product( $parent_id );
			if ( $parent ) {
				$category_ids = $parent->get_category_ids();
			}
		}

		$ids_to_check    = array_filter( array( $product_id, $parent_id ) );
		$product_display = self::product_display_enabled();
		$scored          = array();

		foreach ( $plans as $plan ) {
			$specificity = self::plan_specificity( $plan, $ids_to_check, $category_ids );

			if ( null === $specificity ) {
				continue;
			}

			// Store-wide defaults respect the display-location setting.
			if ( 'all' === $plan['scope'] && ! $product_display ) {
				continue;
			}

			$scored[] = array(
				'plan' => $plan,
				'rank' => ( $specificity * 1000000 ) + (int) $plan['priority'],
			);
		}

		usort(
			$scored,
			function ( $a, $b ) {
				return $b['rank'] <=> $a['rank'];
			}
		);

		return array_column( $scored, 'plan' );
	}

	/**
	 * Compute deposit data for a specific plan against a price.
	 *
	 * @param float $price Product price.
	 * @param array $plan  Plan data.
	 * @return array|false
	 */
	public static function plan_deposit_data( $price, $plan ) {
		if ( $price <= 0 ) {
			return false;
		}

		if ( 'payment_plan' === $plan['type'] ) {
			return self::build_payment_plan_data( (float) $price, $plan );
		}

		if ( ! in_array( $plan['type'], array( 'fixed', 'percentage' ), true ) || '' === (string) $plan['amount'] ) {
			return false;
		}

		$type   = $plan['type'];
		$amount = $plan['amount'];

		if ( 'percentage' === $type ) {
			$deposit_value = ( $price * $amount ) / 100;
		} else {
			$deposit_value = min( floatval( $amount ), $price );
		}

		return array(
			'type'            => $type,
			'amount'          => $amount,
			'deposit_value'   => $deposit_value,
			'remaining'       => $price - $deposit_value,
			'total'           => $price,
			'is_payment_plan' => false,
		);
	}

	/**
	 * Resolve the deposit data for every plan available on a product.
	 *
	 * Each entry is the usual deposit-data array plus `plan_id` and `plan_name`
	 * so the product template can render one option per plan. Falls back to the
	 * legacy single deposit (plan_id = '') when no plans match.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array[] List of deposit-data arrays.
	 */
	public static function plans_for_product( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return array();
		}

		$price = $product->get_price();
		if ( ! $price ) {
			return array();
		}

		$results = array();

		foreach ( self::matching_plans_for_product( $product ) as $plan ) {
			$data = self::plan_deposit_data( (float) $price, $plan );

			if ( $data ) {
				$data['plan_id']   = (string) $plan['id'];
				$data['plan_name'] = (string) $plan['name'];
				$results[]         = $data;
			}
		}

		// Legacy fallback: a single deposit driven by global/category/product meta.
		if ( empty( $results ) ) {
			$data = self::for_product( $product );

			if ( $data ) {
				$data['plan_id']   = '';
				$data['plan_name'] = '';
				$results[]         = $data;
			}
		}

		return $results;
	}

	/**
	 * Resolve the chosen deposit option (from the product form) to deposit data.
	 *
	 * Validates that the selected plan actually applies to the product, so a
	 * tampered request can't apply an arbitrary plan, and that deposits are
	 * available to this shopper at all (global toggle, login requirement, role
	 * restrictions, display location) - the same check that decides whether the
	 * options are rendered on the product page.
	 *
	 * @param \WC_Product $product Product object.
	 * @param string      $option  Submitted option ('full', 'deposit', or a plan id).
	 * @return array|false
	 */
	public static function deposit_data_for_selection( $product, $option ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		$option = (string) $option;

		if ( '' === $option || 'full' === $option ) {
			return false;
		}

		// Hiding the form is not enough: the field can be posted by hand.
		if ( ! self::is_enabled_for_product( $product ) ) {
			return false;
		}

		// Legacy single deposit.
		if ( 'deposit' === $option ) {
			return self::for_product( $product );
		}

		// A specific plan id — must be one of the product's matching plans.
		foreach ( self::matching_plans_for_product( $product ) as $plan ) {
			if ( (string) $plan['id'] === $option ) {
				$data = self::plan_deposit_data( (float) $product->get_price(), $plan );

				if ( $data ) {
					$data['plan_id']   = (string) $plan['id'];
					$data['plan_name'] = (string) $plan['name'];
				}

				return $data;
			}
		}

		return false;
	}

	/**
	 * Build deposit data for a payment-plan (installments) plan.
	 *
	 * Returns the same keys as for_product() (so the cart/checkout flow keeps
	 * working) plus installment metadata. "deposit_value" is the amount due
	 * today (the first installment / down payment) and "remaining" is the rest.
	 *
	 * @param float $price Product price.
	 * @param array $plan  Matched plan.
	 * @return array|false
	 */
	public static function build_payment_plan_data( $price, $plan ) {
		if ( $price <= 0 ) {
			return false;
		}

		$rows     = self::get_schedule_rows( $plan );
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;

		// Calculate each installment amount from its percentage.
		$amounts = array();
		foreach ( $rows as $row ) {
			$amounts[] = round( $price * ( (float) $row['percent'] / 100 ), $decimals );
		}

		// Fix rounding so the installments sum exactly to the price.
		$sum  = array_sum( $amounts );
		$diff = round( $price - $sum, $decimals );
		if ( abs( $diff ) > 0 ) {
			$amounts[ count( $amounts ) - 1 ] += $diff;
		}

		$due_today = $amounts[0];
		$remaining = $price - $due_today;

		return array(
			'type'                => 'payment_plan',
			'is_payment_plan'     => true,
			'amount'              => count( $rows ),
			'deposit_value'       => $due_today,
			'remaining'           => $remaining,
			'total'               => $price,
			'installments'        => count( $rows ),
			'schedule_rows'       => $rows,
			'installment_amounts' => $amounts,
		);
	}

	/**
	 * Get the normalised schedule rows for a plan.
	 *
	 * Uses the row-based `schedule` if present; otherwise derives rows from the
	 * legacy installments/interval/down_payment fields (back-compat).
	 * Row 0 is always "immediately" (after = 0).
	 *
	 * @param array $plan Plan data.
	 * @return array Array of { percent, after, unit }.
	 */
	public static function get_schedule_rows( $plan ) {
		if ( ! empty( $plan['schedule'] ) && is_array( $plan['schedule'] ) ) {
			$rows = array();
			foreach ( array_values( $plan['schedule'] ) as $i => $row ) {
				$rows[] = array(
					'percent' => (float) $row['percent'],
					'after'   => 0 === $i ? 0 : max( 0, (int) $row['after'] ),
					'unit'    => 0 === $i ? '' : ( in_array( $row['unit'], array( 'day', 'week', 'month' ), true ) ? $row['unit'] : 'month' ),
				);
			}
			return $rows;
		}

		// Legacy fallback.
		$count = max( 2, (int) $plan['installments'] );
		$down  = max( 0, (float) $plan['down_payment'] );
		$unit  = in_array( $plan['interval'], array( 'day', 'week', 'month' ), true ) ? $plan['interval'] : 'month';
		$gap   = max( 1, (int) $plan['interval_count'] );

		$rows = array();
		if ( $down > 0 ) {
			$rows[] = array(
				'percent' => $down,
				'after'   => 0,
				'unit'    => '',
			);
			$each = round( ( 100 - $down ) / ( $count - 1 ), 2 );
			for ( $i = 1; $i < $count; $i++ ) {
				$rows[] = array(
					'percent' => $each,
					'after'   => $gap,
					'unit'    => $unit,
				);
			}
		} else {
			$each   = round( 100 / $count, 2 );
			$rows[] = array(
				'percent' => $each,
				'after'   => 0,
				'unit'    => '',
			);
			for ( $i = 1; $i < $count; $i++ ) {
				$rows[] = array(
					'percent' => $each,
					'after'   => $gap,
					'unit'    => $unit,
				);
			}
		}

		// Make the percentages sum to 100 (fix the last row).
		$sum = array_sum( array_column( $rows, 'percent' ) );
		$rows[ count( $rows ) - 1 ]['percent'] += round( 100 - $sum, 2 );

		return $rows;
	}

	/**
	 * Resolve the checkout-wide deposit for a cart total.
	 *
	 * Centralises the legacy "read global type/amount + calculate" used by the
	 * checkout-wide deposit option (classic and block checkout).
	 *
	 * @param float $total Amount to calculate the deposit against.
	 * @return array|false
	 */
	public static function for_checkout_total( $total ) {
		$plan = self::get_checkout_plan();

		if ( $plan && in_array( $plan['type'], array( 'fixed', 'percentage' ), true ) && '' !== (string) $plan['amount'] ) {
			$deposit_type   = $plan['type'];
			$deposit_amount = $plan['amount'];
		} elseif ( ! self::use_legacy_fallback() ) {
			// No rule covers this cart, so there is no checkout-wide deposit.
			return false;
		} else {
			// Fallback to legacy global settings.
			$deposit_type   = get_option( 'deposet_type', 'percentage' );
			$deposit_amount = get_option( 'deposet_amount', '50' );
		}

		return Utilities::calculate_checkout_deposit( $total, $deposit_type, $deposit_amount );
	}

	/**
	 * Best plan for the checkout-wide deposit option.
	 *
	 * Product- and category-scoped plans matching items in the current cart take
	 * precedence over the store-wide (all-scope) default, so a specific rule
	 * (e.g. fixed deposit on one category) is honoured at checkout instead of
	 * silently falling back to the legacy global percentage.
	 *
	 * @return array|false
	 */
	public static function get_checkout_plan() {
		$specificity = array(
			'products'   => 3,
			'categories' => 2,
			'all'        => 1,
		);

		$best      = false;
		$best_rank = -1;

		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $cart_item ) {
				$product = isset( $cart_item['data'] ) ? $cart_item['data'] : null;

				if ( ! $product instanceof \WC_Product ) {
					continue;
				}

				$plan = self::match_product_plan( $product );

				if ( ! $plan || ! in_array( $plan['type'], array( 'fixed', 'percentage' ), true ) || '' === (string) $plan['amount'] ) {
					continue;
				}

				$rank = ( $specificity[ $plan['scope'] ] * 1000000 ) + (int) $plan['priority'];

				if ( $rank > $best_rank ) {
					$best_rank = $rank;
					$best      = $plan;
				}
			}
		}

		if ( $best ) {
			return $best;
		}

		// No cart context (or no matching plan) — the store-wide default.
		return self::get_store_default_plan();
	}

	/**
	 * Store-wide default payment selection (for the checkout-wide deposit option).
	 *
	 * @return string 'deposit' | 'full'
	 */
	public static function store_default_selection() {
		$plan = self::get_store_default_plan();

		if ( $plan && ! empty( $plan['default_selection'] ) ) {
			return $plan['default_selection'];
		}

		return get_option( 'deposet_default_selection', 'deposit' );
	}

	/**
	 * Get the best enabled "all products" plan (the store-wide default).
	 *
	 * @return array|false
	 */
	public static function get_store_default_plan() {
		$best          = false;
		$best_priority = null;

		foreach ( PlanRepository::get_enabled() as $plan ) {
			if ( 'all' !== $plan['scope'] ) {
				continue;
			}

			if ( null === $best_priority || (int) $plan['priority'] > $best_priority ) {
				$best_priority = (int) $plan['priority'];
				$best          = $plan;
			}
		}

		return $best;
	}

	/**
	 * Resolve the deposit [type, amount] for a product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array [ type, amount ]
	 */
	private static function resolve_type_amount( $product ) {
		// A matching Plan takes precedence over legacy resolution.
		$plan = self::match_product_plan( $product );
		if ( $plan && in_array( $plan['type'], array( 'fixed', 'percentage' ), true ) && '' !== $plan['amount'] ) {
			return array( $plan['type'], $plan['amount'] );
		}

		// No usable rule: no deposit, instead of the global default amount.
		if ( ! self::use_legacy_fallback() ) {
			return array( '', 0 );
		}

		$product_id     = $product->get_id();
		$inherit_global = get_post_meta( $product_id, '_deposet_inherit', true );
		$global_enabled = get_option( 'deposet_enable', 'no' );

		if ( empty( $inherit_global ) ) {
			$inherit_global = ( 'yes' === $global_enabled ) ? 'yes' : 'no';
		}

		if ( 'yes' === $inherit_global ) {
			$category_deposit = self::get_category_deposit( $product );

			if ( $category_deposit ) {
				return array( $category_deposit['type'], $category_deposit['amount'] );
			}

			return array(
				get_option( 'deposet_type', 'percentage' ),
				get_option( 'deposet_amount', '50' ),
			);
		}

		// Override mode.
		$deposit_type   = get_post_meta( $product_id, '_deposet_type', true );
		$deposit_amount = get_post_meta( $product_id, '_deposet_amount', true );

		if ( empty( $deposit_type ) ) {
			$category_deposit = self::get_category_deposit( $product );

			if ( $category_deposit ) {
				return array( $category_deposit['type'], $category_deposit['amount'] );
			}

			return array(
				get_option( 'deposet_type', 'percentage' ),
				get_option( 'deposet_amount', '50' ),
			);
		}

		return array( $deposit_type, $deposit_amount );
	}

	/**
	 * Whether a deposit should be forced for a product.
	 *
	 * Plan setting takes precedence; otherwise falls back to legacy
	 * per-product meta / global option.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function is_force_for_product( $product ) {
		$plan = self::match_product_plan( $product );

		if ( $plan ) {
			return ! empty( $plan['force_deposit'] );
		}

		return 'yes' === get_post_meta( $product->get_id(), '_deposet_force', true )
			|| 'yes' === get_option( 'deposet_force_deposit' );
	}

	/**
	 * Which payment option is pre-selected for a product.
	 *
	 * Plan setting takes precedence; otherwise the global store-wide default.
	 *
	 * @param \WC_Product $product Product object.
	 * @return string 'deposit' | 'full'
	 */
	public static function default_selection_for_product( $product ) {
		$plan = self::match_product_plan( $product );

		if ( $plan && ! empty( $plan['default_selection'] ) ) {
			return $plan['default_selection'];
		}

		return get_option( 'deposet_default_selection', 'deposit' );
	}

	/**
	 * Find the best-matching enabled Plan for a product.
	 *
	 * Resolution order: product-specific > category > all-products, then by
	 * descending priority. Returns false when no plan matches (callers then
	 * fall back to the legacy global/category/meta logic).
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	public static function match_product_plan( $product ) {
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return false;
		}

		$plans = PlanRepository::get_enabled();

		if ( empty( $plans ) ) {
			return false;
		}

		$product_id   = $product->get_id();
		$parent_id    = $product->get_parent_id();
		$category_ids = $product->get_category_ids();

		// Variations inherit their parent's categories.
		if ( $parent_id && empty( $category_ids ) ) {
			$parent = wc_get_product( $parent_id );
			if ( $parent ) {
				$category_ids = $parent->get_category_ids();
			}
		}

		$ids_to_check = array_filter( array( $product_id, $parent_id ) );

		$best      = false;
		$best_rank = -1;

		foreach ( $plans as $plan ) {
			$specificity = self::plan_specificity( $plan, $ids_to_check, $category_ids );

			if ( null === $specificity ) {
				continue;
			}

			// Rank: specificity dominates, priority breaks ties.
			$rank = ( $specificity * 1000000 ) + (int) $plan['priority'];

			if ( $rank > $best_rank ) {
				$best_rank = $rank;
				$best      = $plan;
			}
		}

		return $best;
	}

	/**
	 * Determine how specifically a plan targets a product.
	 *
	 * @param array $plan         Plan data.
	 * @param array $ids_to_check Product (and parent) IDs.
	 * @param array $category_ids Product category IDs.
	 * @return int|null 3=product, 2=category, 1=all, null=no match.
	 */
	private static function plan_specificity( $plan, $ids_to_check, $category_ids ) {
		switch ( $plan['scope'] ) {
			case 'products':
				return array_intersect( $ids_to_check, array_map( 'intval', (array) $plan['products'] ) ) ? 3 : null;

			case 'categories':
				return array_intersect( $category_ids, array_map( 'intval', (array) $plan['categories'] ) ) ? 2 : null;

			case 'all':
				$excluded = array_map( 'intval', (array) $plan['exclude_products'] );
				return array_intersect( $ids_to_check, $excluded ) ? null : 1;
		}

		return null;
	}

	/**
	 * Get the matching category deposit rule for a product (type + amount).
	 *
	 * @param \WC_Product $product Product object.
	 * @return array|false
	 */
	public static function get_category_deposit( $product ) {
		$category_ids = $product->get_category_ids();
		$rules        = get_option( 'deposet_category_rules', array() );

		if ( empty( $rules ) || empty( $category_ids ) ) {
			return false;
		}

		foreach ( $rules as $rule ) {
			if ( isset( $rule['category_id'], $rule['deposit_type'], $rule['deposit_amount'] ) && in_array( $rule['category_id'], $category_ids, true ) ) {
				return array(
					'type'   => $rule['deposit_type'],
					'amount' => $rule['deposit_amount'],
				);
			}
		}

		return false;
	}

	/**
	 * Whether a product has a matching category deposit rule.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function has_category_deposit( $product ) {
		$category_ids = $product->get_category_ids();
		$rules        = get_option( 'deposet_category_rules', array() );

		if ( empty( $rules ) || empty( $category_ids ) ) {
			return false;
		}

		foreach ( $rules as $rule ) {
			if ( isset( $rule['category_id'] ) && in_array( $rule['category_id'], $category_ids, true ) ) {
				return true;
			}
		}

		return false;
	}
}
