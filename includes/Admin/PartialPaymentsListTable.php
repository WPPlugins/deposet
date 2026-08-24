<?php
/**
 * Admin List Table for Partial Payments
 *
 * @package Deposet
 */

namespace Deposet\Admin;

use Deposet\Helpers\PartialPaymentHelper;

defined( 'ABSPATH' ) || exit;

// This admin list-table reads $_GET / $_REQUEST only for filtering, sorting,
// searching and view counts: read-only navigation parameters with no state
// change. Bulk actions are processed through the WordPress core
// `handle_bulk_actions-*` hook, which verifies the bulk nonce before our
// handler runs. Nonce verification is therefore not applicable to these reads.
// phpcs:disable WordPress.Security.NonceVerification.Recommended
// phpcs:disable WordPress.Security.NonceVerification.Missing

/**
 * PartialPaymentsListTable class.
 */
class PartialPaymentsListTable {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'current_screen', array( $this, 'setup_screen' ) );
		add_action( 'manage_deposet_payment_posts_custom_column', array( $this, 'render_custom_columns' ), 10, 2 );
		add_filter( 'manage_deposet_payment_posts_columns', array( $this, 'add_custom_columns' ) );
		add_filter( 'manage_edit-deposet_payment_sortable_columns', array( $this, 'add_sortable_columns' ) );
		add_action( 'restrict_manage_posts', array( $this, 'add_filters' ) );
		add_action( 'pre_get_posts', array( $this, 'modify_query' ) );
		add_filter( 'bulk_actions-edit-deposet_payment', array( $this, 'add_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-edit-deposet_payment', array( $this, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( $this, 'bulk_admin_notices' ) );
		add_filter( 'get_search_query', array( $this, 'search_label' ) );
		add_filter( 'query_vars', array( $this, 'add_custom_query_var' ) );
		add_action( 'parse_query', array( $this, 'search_custom_fields' ) );
		add_filter( 'views_edit-deposet_payment', array( $this, 'add_status_views' ) );
		
	}

	/**
	 * Setup screen for partial payments.
	 */
	public function setup_screen() {
		$screen = get_current_screen();
		
		if ( ! $screen || 'edit-deposet_payment' !== $screen->id ) {
			return;
		}

		// Add custom columns
		add_filter( 'manage_deposet_payment_posts_columns', array( $this, 'add_custom_columns' ) );
		add_action( 'manage_deposet_payment_posts_custom_column', array( $this, 'render_custom_columns' ), 10, 2 );
		
		// Add enhanced title override
		add_filter( 'the_title', array( $this, 'override_title' ), 10, 2 );
	}

	/**
	 * Add custom columns to match screenshot structure.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_custom_columns( $columns ) {
		$new_columns = array();
		
		// Checkbox column
		$new_columns['cb'] = $columns['cb'];
		
		// Partial Payment column (with customer name)
		$new_columns['partial_payment'] = __( 'Partial Payment', 'deposet' );
		
		// Order column (parent order)
		$new_columns['parent_order'] = __( 'Parent Order', 'deposet' );
		
	
		
		// Status column
		$new_columns['status'] = __( 'Status', 'deposet' );
		
		// Total column
		$new_columns['total'] = __( 'Total', 'deposet' );

		// Date column
		$new_columns['date'] = __( 'Date', 'deposet' );
		
		return $new_columns;
	}

	/**
	 * Render custom columns.
	 *
	 * @param string $column Column name.
	 * @param int    $post_id Post ID.
	 */
	public function render_custom_columns( $column, $post_id ) {
		try {
			$order = wc_get_order( $post_id );
			
			if ( ! $order ) {
				return;
			}

			switch ( $column ) {
				case 'partial_payment':
					$customer_name = $this->get_customer_name( $order );
					
					// Use enhanced order number if available
					if ( method_exists( $order, 'get_order_number' ) ) {
						$formatted_number = $order->get_order_number();
					} else {
						$formatted_number = PartialPaymentHelper::get_formatted_payment_number( $post_id );
					}
					
					echo '<a href="' . esc_url( admin_url( 'post.php?post=' . $post_id . '&action=edit' ) ) . '" class="order-view">';
					echo '<strong>#' . esc_html( $formatted_number ) . ' ' . esc_html( $customer_name ) . '</strong>';
					echo '</a>';
					break;

				case 'parent_order': 
					$parent_id = $order->get_parent_id();
					if ( $parent_id ) {
						$parent_order = wc_get_order( $parent_id );
						if ( $parent_order ) {
							$edit_url = admin_url( 'post.php?post=' . $parent_id . '&action=edit' );
							echo '<a href="' . esc_url( $edit_url ) . '">#' . esc_html( $parent_order->get_order_number() ) . '</a>';
						}
					} else {
						echo '—';
					}
					 
					break;

				case 'date':
					$order_date = $order->get_date_created();
					if ( $order_date ) {
						echo '<time datetime="' . esc_attr( $order_date->date( 'c' ) ) . '">';
						echo esc_html( $order_date->date_i18n( 'M j, Y' ) );
						echo '</time>';
					} else {
						echo '—';
					}
					break;

				case 'status':
					$status = $order->get_status();
					$status_name = wc_get_order_status_name( $status );
					echo '<mark class="order-status status-' . esc_attr( $status ) . '">';
					echo '<span>' . esc_html( $status_name ) . '</span>';
					echo '</mark>';
					break;

				case 'total':
					echo wp_kses_post( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) );
					break;
			}
		} catch ( Exception $e ) {
			echo esc_html__( 'Error loading order data.', 'deposet' );
		}
	}

	/**
	 * Override post title for enhanced display.
	 *
	 * @param string $title Post title.
	 * @param int    $post_id Post ID.
	 * @return string
	 */
	public function override_title( $title, $post_id ) {
		global $pagenow, $typenow;
		
		if ( 'edit.php' !== $pagenow || 'deposet_payment' !== $typenow ) {
			return $title;
		}
		
		try {
			$order = wc_get_order( $post_id );
			if ( ! $order ) {
				return $title;
			}
			
		// Use enhanced order number if available
		if ( method_exists( $order, 'get_order_number' ) ) {
			$order_number = esc_html( $order->get_order_number() );
			$customer_name = esc_html( $this->get_customer_name( $order ) );
			return '#' . $order_number . ' ' . $customer_name;
		}
			
			return $title;
		} catch ( Exception $e ) {
			return $title;
		}
	}


	/**
	 * Get customer name for display.
	 *
	 * @param \WC_Order $order Order object.
	 * @return string
	 */
	private function get_customer_name( $order ) {
		$customer_id = $order->get_customer_id();
		
		if ( $customer_id ) {
			$customer = get_user_by( 'id', $customer_id );
			if ( $customer ) {
				return $customer->display_name;
			}
		}
		
		// Fallback to billing name
		$first_name = $order->get_billing_first_name();
		$last_name = $order->get_billing_last_name();
		
		if ( $first_name || $last_name ) {
			return trim( $first_name . ' ' . $last_name );
		}
		
		// Final fallback to email
		return $order->get_billing_email();
	}

	/**
	 * Add sortable columns.
	 *
	 * @param array $columns Sortable columns.
	 * @return array
	 */
	public function add_sortable_columns( $columns ) {
		$columns['partial_payment'] = 'ID';
		$columns['parent_order'] = 'parent_id';
		$columns['date'] = 'date';
		$columns['status'] = 'status';
		$columns['total'] = 'total';
		
		return $columns;
	}

	/**
	 * Add bulk actions.
	 *
	 * @param array $actions Existing actions.
	 * @return array
	 */
	public function add_bulk_actions( $actions ) {
		$actions['mark_processing'] = __( 'Change status to processing', 'deposet' );
		$actions['mark_completed'] = __( 'Change status to completed', 'deposet' );
		$actions['mark_pending'] = __( 'Change status to pending', 'deposet' );
		
		return $actions;
	}

	/**
	 * Handle bulk actions.
	 *
	 * @param string $redirect_to URL to redirect to.
	 * @param string $action Action name.
	 * @param array  $ids List of IDs.
	 * @return string
	 */
	public function handle_bulk_actions( $redirect_to, $action, $ids ) {
		$ids = array_reverse( array_map( 'absint', $ids ) );
		$changed = 0;

		if ( false !== strpos( $action, 'mark_' ) ) {
			$new_status = substr( $action, 5 ); // Get the status name from action.
			$order_statuses = wc_get_order_statuses();

			if ( isset( $order_statuses[ 'wc-' . $new_status ] ) ) {
				foreach ( $ids as $id ) {
					$order = wc_get_order( $id );
					if ( $order ) {
						$order->update_status( $new_status, __( 'Order status changed by bulk edit:', 'deposet' ), true );
						$changed++;
					}
				}
			}
		}

		if ( $changed ) {
			$redirect_to = add_query_arg(
				array(
					'post_type' => 'deposet_payment',
					'bulk_action' => 'marked_' . $new_status,
					'changed' => $changed,
					'ids' => join( ',', $ids ),
				),
				$redirect_to
			);
		}

		return esc_url_raw( $redirect_to );
	}

	/**
	 * Show confirmation message that order status changed for number of orders.
	 */
	public function bulk_admin_notices() {
		global $post_type, $pagenow;

		if ( 'edit.php' !== $pagenow || 'deposet_payment' !== $post_type || ! isset( $_REQUEST['bulk_action'] ) ) {
			return;
		}

		$order_statuses = wc_get_order_statuses();
		$number = isset( $_REQUEST['changed'] ) ? absint( $_REQUEST['changed'] ) : 0;
		$bulk_action = sanitize_text_field( wp_unslash( $_REQUEST['bulk_action'] ) );

		foreach ( $order_statuses as $slug => $name ) {
			if ( 'marked_' . str_replace( 'wc-', '', $slug ) === $bulk_action ) {
				/* translators: %d: orders count */
				$message = sprintf( _n( '%s order status changed.', '%s order statuses changed.', $number, 'deposet' ), number_format_i18n( $number ) );
				echo '<div class="updated"><p>' . esc_html( $message ) . '</p></div>';
				break;
			}
		}
	}

	/**
	 * Add filters.
	 */
	public function add_filters() {
		global $typenow;
		
		if ( 'deposet_payment' !== $typenow ) {
			return;
		}

		// Date filter
		$selected_date = isset( $_GET['m'] ) ? sanitize_text_field( wp_unslash( $_GET['m'] ) ) : '';
		echo '<select name="m">';
		echo '<option value="">' . esc_html__( 'All dates', 'deposet' ) . '</option>';
		
		// Get last 12 months
		for ( $i = 0; $i < 12; $i++ ) {
			$month = gmdate( 'Y-m', strtotime( "-$i months" ) );
			$month_label = gmdate( 'F Y', strtotime( "-$i months" ) );
			echo '<option value="' . esc_attr( $month ) . '"' . selected( $selected_date, $month, false ) . '>';
			echo esc_html( $month_label );
			echo '</option>';
		}
		echo '</select>';

		// Payment type filter
		$payment_types = array(
			'deposit' => __( 'Deposit', 'deposet' ),
			'remaining' => __( 'Remaining', 'deposet' ),
		);

		$selected_type = isset( $_GET['payment_type'] ) ? sanitize_text_field( wp_unslash( $_GET['payment_type'] ) ) : '';
		
		echo '<select name="payment_type">';
		echo '<option value="">' . esc_html__( 'All Payment Types', 'deposet' ) . '</option>';
		
		foreach ( $payment_types as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $selected_type, $value, false ) . '>';
			echo esc_html( $label );
			echo '</option>';
		}
		
		echo '</select>';

		// Status filter
		$statuses = wc_get_order_statuses();
		$selected_status = isset( $_GET['post_status'] ) ? sanitize_text_field( wp_unslash( $_GET['post_status'] ) ) : '';
		
		echo '<select name="post_status">';
		echo '<option value="">' . esc_html__( 'All Statuses', 'deposet' ) . '</option>';
		
		foreach ( $statuses as $value => $label ) {
			$value = str_replace( 'wc-', '', $value );
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $selected_status, $value, false ) . '>';
			echo esc_html( $label );
			echo '</option>';
		}
		
		echo '</select>';
 
	}

	/**
	 * Modify query for filters.
	 *
	 * @param \WP_Query $query Query object.
	 */
	public function modify_query( $query ) {
		global $pagenow, $typenow;

		if ( ! is_admin() || 'edit.php' !== $pagenow || 'deposet_payment' !== $typenow ) {
			return;
		}

		// update if it's not the main query
		if ( ! $query->is_main_query() ) {
			return;
		}

		// Ensure we're only showing deposet_payment posts
		$query->set( 'post_type', 'deposet_payment' );

		// Handle status filtering
		$post_status = isset( $_GET['post_status'] ) ? sanitize_text_field( wp_unslash( $_GET['post_status'] ) ) : '';
		
		if ( ! empty( $post_status ) ) {
			// Specific status filter
			if ( strpos( $post_status, 'wc-' ) === 0 ) {
				$query->set( 'post_status', $post_status );
			} else {
				$query->set( 'post_status', 'wc-' . $post_status );
			}
		} else {
			$order_statuses = wc_get_order_statuses();
			$statuses = array_keys( $order_statuses );
			$query->set( 'post_status', $statuses );
		}

		$meta_query = array();

		// Date filter
		if ( isset( $_GET['m'] ) && ! empty( $_GET['m'] ) ) {
			$date = sanitize_text_field( wp_unslash( $_GET['m'] ) );
			$year = substr( $date, 0, 4 );
			$month = substr( $date, 5, 2 );
			
			$query->set( 'year', $year );
			$query->set( 'monthnum', $month );
		}

		// Payment type filter
		if ( isset( $_GET['payment_type'] ) && ! empty( $_GET['payment_type'] ) ) {
			$payment_type = sanitize_text_field( wp_unslash( $_GET['payment_type'] ) );
			$meta_query[] = array(
				'key' => '_deposet_payment_type',
				'value' => $payment_type,
				'compare' => '=',
			);
		}

		if ( ! empty( $meta_query ) ) {
			$query->set( 'meta_query', $meta_query );
		}

		// Handle sorting
		if ( isset( $_GET['orderby'] ) ) {
			$orderby = sanitize_text_field( wp_unslash( $_GET['orderby'] ) );
			
			switch ( $orderby ) {
				case 'total':
					$query->set( 'meta_key', '_order_total' );
					$query->set( 'orderby', 'meta_value_num' );
					break;
				case 'parent_id':
					$query->set( 'meta_key', '_parent_id' );
					$query->set( 'orderby', 'meta_value_num' );
					break;
				case 'status':
					$query->set( 'meta_key', '_order_status' );
					$query->set( 'orderby', 'meta_value' );
					break;
				default:
					$query->set( 'orderby', $orderby );
					break;
			}
		} else {
			// Default order by date descending
			$query->set( 'orderby', 'date' );
		}

		$order = isset( $_GET['order'] ) ? sanitize_text_field( wp_unslash( $_GET['order'] ) ) : 'DESC';
		$query->set( 'order', $order );
	}

	/**
	 * Change the label when searching orders.
	 *
	 * @param mixed $query Current search query.
	 * @return string
	 */
	public function search_label( $query ) {
		global $pagenow, $typenow;

		if ( 'edit.php' !== $pagenow || 'deposet_payment' !== $typenow || ! get_query_var( 'deposet_payment_search' ) || ! isset( $_GET['s'] ) ) {
			return $query;
		}

		return sanitize_text_field( wp_unslash( $_GET['s'] ) );
	}

	/**
	 * Query vars for custom searches.
	 *
	 * @param mixed $public_query_vars Array of query vars.
	 * @return array
	 */
	public function add_custom_query_var( $public_query_vars ) {
		$public_query_vars[] = 'deposet_payment_search';
		return $public_query_vars;
	}

	/**
	 * Search custom fields as well as content.
	 *
	 * @param \WP_Query $wp Query object.
	 */
	public function search_custom_fields( $wp ) {
		global $pagenow;

		if ( 'edit.php' !== $pagenow || empty( $wp->query_vars['s'] ) || 'deposet_payment' !== $wp->query_vars['post_type'] || ! isset( $_GET['s'] ) ) {
			return;
		}

		$search_term = sanitize_text_field( wp_unslash( $_GET['s'] ) );
		$post_ids = $this->search_orders( $search_term );

		if ( ! empty( $post_ids ) ) { 
			unset( $wp->query_vars['s'] );
 
			$wp->query_vars['deposet_payment_search'] = true;

			// Search by found posts.
			$wp->query_vars['post__in'] = array_merge( $post_ids, array( 0 ) );
		}
	}

	/**
	 * Search orders by various fields.
	 *
	 * @param string $search_term Search term.
	 * @return array
	 */
	private function search_orders( $search_term ) {
		global $wpdb;

		$post_ids = array();

		// Search by order ID
		if ( is_numeric( $search_term ) ) {
			$post_ids[] = absint( $search_term );
		}

		// Search by customer name or email across order meta. No WP API equivalent
		// for this cross-meta search; results are request-scoped.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$customer_results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm1 ON p.ID = pm1.post_id AND pm1.meta_key = '_billing_first_name'
				LEFT JOIN {$wpdb->postmeta} pm2 ON p.ID = pm2.post_id AND pm2.meta_key = '_billing_last_name'
				LEFT JOIN {$wpdb->postmeta} pm3 ON p.ID = pm3.post_id AND pm3.meta_key = '_billing_email'
				WHERE p.post_type = 'deposet_payment'
				AND p.post_status IN ('publish', 'wc-pending', 'wc-completed', 'wc-processing')
				AND (
					CONCAT(pm1.meta_value, ' ', pm2.meta_value) LIKE %s
					OR pm3.meta_value LIKE %s
				)",
				'%' . $wpdb->esc_like( $search_term ) . '%',
				'%' . $wpdb->esc_like( $search_term ) . '%'
			)
		);

		foreach ( $customer_results as $result ) {
			$post_ids[] = $result->ID;
		}

		// Search by parent order ID stored in meta. No WP API equivalent; results
		// are request-scoped.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$parent_results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = '_parent_id'
				WHERE p.post_type = 'deposet_payment'
				AND p.post_status IN ('publish', 'wc-pending', 'wc-completed', 'wc-processing')
				AND pm.meta_value LIKE %s",
				'%' . $wpdb->esc_like( $search_term ) . '%'
			)
		);

		foreach ( $parent_results as $result ) {
			$post_ids[] = $result->ID;
		}

		return array_unique( $post_ids );
	}

	/**
	 * Add status views with counts.
	 *
	 * @param array $views Existing views.
	 * @return array
	 */
	public function add_status_views( $views ) {
		global $wpdb;

		// Get counts for each status
		$status_counts = array();
		$order_statuses = wc_get_order_statuses();

		foreach ( $order_statuses as $status => $label ) {
			// Per-status counts for the list-table view tabs. Request-scoped.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'deposet_payment' AND post_status = %s",
				$status
			) );
			$status_counts[ $status ] = $count;
		}

		// Get total count
		$total_count = array_sum( $status_counts );

		// Build views array
		$new_views = array();

		// All tab
		$current_status = isset( $_GET['post_status'] ) ? sanitize_text_field( wp_unslash( $_GET['post_status'] ) ) : '';
		$all_url = admin_url( 'edit.php?post_type=deposet_payment' );
		$all_class = empty( $current_status ) ? 'current' : '';
		
		$new_views['all'] = sprintf(
			'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
			esc_url( $all_url ),
			$all_class,
			__( 'All', 'deposet' ),
			$total_count
		);

		// Individual status tabs
		foreach ( $order_statuses as $status => $label ) {
			$count = $status_counts[ $status ];
			if ( $count > 0 ) {
				$status_url = admin_url( 'edit.php?post_type=deposet_payment&post_status=' . $status );
				$status_class = ( $current_status === $status ) ? 'current' : '';
				
				$new_views[ $status ] = sprintf(
					'<a href="%s" class="%s">%s <span class="count">(%d)</span></a>',
					esc_url( $status_url ),
					$status_class,
					$label,
					$count
				);
			}
		}

		return $new_views;
	}

}