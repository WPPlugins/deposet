<?php
/**
 * Deposet Uninstall
 *
 * @package Deposet
 */

// If uninstall not called from WordPress, exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Remove all Deposet data on uninstall, unless the merchant chose to keep it.
 *
 * Wrapped in a function so no variables leak into the global scope.
 *
 * @return void
 */
function deposet_run_uninstall() {
	// Respect the "keep data on uninstall" preference.
	if ( 'yes' === get_option( 'deposet_keep_data_on_uninstall', 'yes' ) ) {
		return;
	}

	global $wpdb;

	// Delete plugin options.
	$options = array(
		'deposet_enable',
		'deposet_force_deposit',
		'deposet_require_login',
		'deposet_disable_roles',
		'deposet_checkout_enabled',
		'deposet_deposit_display',
		'deposet_type',
		'deposet_amount',
		'deposet_default_selection',
		'deposet_deposit_base',
		'deposet_stock_reduce',
		'deposet_disabled_gateways',
		'deposet_category_rules',
		'deposet_plans',
		'deposet_plans_migrated',
		'deposet_plans_migration_backup',
		'deposet_plans_migration_notice',
		'deposet_keep_data_on_uninstall',
	);

	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Delete all Deposet product and order meta. One-time cleanup on uninstall,
	// so direct access and the lack of caching are intentional.
	$like = $wpdb->esc_like( '_deposet_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );

	// Clear scheduled events.
	wp_clear_scheduled_hook( 'deposet_send_payment_reminder' );

	// Clear any cached data.
	wp_cache_flush();
}

deposet_run_uninstall();
