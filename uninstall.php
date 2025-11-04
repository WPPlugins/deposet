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

// Check if user wants to keep data.
$keep_data = get_option( 'deposet_keep_data_on_uninstall', 'yes' );

if ( 'yes' === $keep_data ) {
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
	'deposet_type',
	'deposet_amount',
	'deposet_default_selection',
	'deposet_stock_reduce',
	'deposet_disabled_gateways',
	'deposet_category_rules',
	'deposet_payment_plans',
	'deposet_keep_data_on_uninstall',
);

foreach ( $options as $option ) {
	delete_option( $option );
}

// Delete product meta.
$wpdb->query(
	"DELETE FROM {$wpdb->postmeta} 
	WHERE meta_key LIKE '_deposet_%'"
);

// Delete order meta.
$wpdb->query(
	"DELETE FROM {$wpdb->postmeta} 
	WHERE meta_key LIKE '_deposet_%'"
);

// Delete custom table.
$table_name = $wpdb->prefix . 'deposet_payment_plans';
$wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );

// Clear scheduled events.
wp_clear_scheduled_hook( 'deposet_send_payment_reminder' );

// Clear any cached data.
wp_cache_flush();