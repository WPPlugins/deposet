<?php
/**
 * Plans Migration
 *
 * Step 3 of the unified Plans architecture: a one-time, guarded, reversible
 * conversion of the legacy deposit configuration (global settings, category
 * rules, per-product overrides) into Plans.
 *
 * - Runs once (guarded by an option flag).
 * - Backs up the legacy state before touching anything, so it can be rolled back.
 * - Does NOT delete legacy data; the resolver simply prefers Plans once they exist.
 *
 * @package Deposet
 */

namespace Deposet\Install;

use Deposet\Plans\PlanRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Migration class.
 */
class Migration {

	/**
	 * Flag option: set once migration has run.
	 */
	const FLAG = 'deposet_plans_migrated';

	/**
	 * Backup option: snapshot of legacy state for rollback.
	 */
	const BACKUP = 'deposet_plans_migration_backup';

	/**
	 * Notice option: show the "migrated" admin notice once.
	 */
	const NOTICE = 'deposet_plans_migration_notice';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );
		add_action( 'admin_init', array( $this, 'maybe_handle_dismiss' ) );
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
	}

	/**
	 * Run the migration once, if needed.
	 */
	public function maybe_migrate() {
		if ( get_option( self::FLAG ) ) {
			return;
		}

		// WooCommerce must be available for product/category lookups.
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		// Lock to prevent concurrent runs.
		if ( get_transient( 'deposet_migrating_plans' ) ) {
			return;
		}
		set_transient( 'deposet_migrating_plans', 1, 60 );

		$this->backup();
		$created = $this->migrate();

		update_option( self::FLAG, DEPOSET_VERSION );
		update_option( self::NOTICE, (int) $created );

		delete_transient( 'deposet_migrating_plans' );
	}

	/**
	 * Snapshot the legacy configuration for rollback.
	 */
	private function backup() {
		if ( get_option( self::BACKUP ) ) {
			return; // Never overwrite an existing backup.
		}

		$backup = array(
			'created_at'      => current_time( 'mysql' ),
			'options'         => array(
				'deposet_enable'            => get_option( 'deposet_enable' ),
				'deposet_type'              => get_option( 'deposet_type' ),
				'deposet_amount'            => get_option( 'deposet_amount' ),
				'deposet_force_deposit'     => get_option( 'deposet_force_deposit' ),
				'deposet_default_selection' => get_option( 'deposet_default_selection' ),
				'deposet_category_rules'    => get_option( 'deposet_category_rules' ),
			),
			'existing_plans'  => get_option( PlanRepository::OPTION ),
			'product_meta'    => $this->collect_product_overrides(),
		);

		update_option( self::BACKUP, $backup );
	}

	/**
	 * Build Plans from the legacy data.
	 *
	 * @return int Number of plans created.
	 */
	private function migrate() {
		$created = 0;

		// 1) Per-product overrides → product-scoped plans (and disabled list).
		$disabled_product_ids = array();
		$overrides            = $this->collect_product_overrides();

		foreach ( $overrides as $row ) {
			$product_id = $row['id'];

			if ( 'yes' === $row['enable'] && '' !== $row['type'] && '' !== (string) $row['amount'] ) {
				$product = wc_get_product( $product_id );
				$label   = $product ? $product->get_name() : ( '#' . $product_id );

				PlanRepository::save(
					array(
						'name'          => sprintf(
							/* translators: %s: product name */
							__( 'Product: %s', 'deposet' ),
							$label
						),
						'type'          => $row['type'],
						'amount'        => $row['amount'],
						'force_deposit' => 'yes' === $row['force'],
						'scope'         => 'products',
						'products'      => array( $product_id ),
						'priority'      => 10,
						'enabled'       => true,
					)
				);
				$created++;
			} elseif ( 'no' === $row['enable'] ) {
				// Deposits explicitly disabled for this product → exclude from the global plan.
				$disabled_product_ids[] = $product_id;
			}
		}

		// 2) Category rules → category-scoped plans.
		$category_rules = get_option( 'deposet_category_rules', array() );
		if ( is_array( $category_rules ) ) {
			foreach ( $category_rules as $rule ) {
				if ( ! isset( $rule['category_id'], $rule['deposit_type'], $rule['deposit_amount'] ) ) {
					continue;
				}

				$term  = get_term( $rule['category_id'], 'product_cat' );
				$label = ( $term && ! is_wp_error( $term ) ) ? $term->name : ( '#' . $rule['category_id'] );

				PlanRepository::save(
					array(
						'name'       => sprintf(
							/* translators: %s: category name */
							__( 'Category: %s', 'deposet' ),
							$label
						),
						'type'       => $rule['deposit_type'],
						'amount'     => $rule['deposit_amount'],
						'scope'      => 'categories',
						'categories' => array( (int) $rule['category_id'] ),
						'priority'   => 10,
						'enabled'    => true,
					)
				);
				$created++;
			}
		}

		// 3) Global settings → one "all products" default plan.
		PlanRepository::save(
			array(
				'name'              => __( 'Store Default Deposit', 'deposet' ),
				'type'              => get_option( 'deposet_type', 'percentage' ),
				'amount'            => get_option( 'deposet_amount', '50' ),
				'force_deposit'     => 'yes' === get_option( 'deposet_force_deposit' ),
				'default_selection' => get_option( 'deposet_default_selection', 'deposit' ),
				'scope'             => 'all',
				'exclude_products'  => array_values( array_unique( $disabled_product_ids ) ),
				'priority'          => 10,
				'enabled'           => 'yes' === get_option( 'deposet_enable' ),
			)
		);
		$created++;

		return $created;
	}

	/**
	 * Collect per-product deposit overrides (inherit = no).
	 *
	 * @return array
	 */
	private function collect_product_overrides() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_deposet_inherit',
						'value' => 'no',
					),
				),
			)
		);

		$rows = array();
		foreach ( $ids as $id ) {
			$rows[] = array(
				'id'     => (int) $id,
				'enable' => get_post_meta( $id, '_deposet_enable', true ),
				'force'  => get_post_meta( $id, '_deposet_force', true ),
				'type'   => get_post_meta( $id, '_deposet_type', true ),
				'amount' => get_post_meta( $id, '_deposet_amount', true ),
			);
		}

		return $rows;
	}

	/**
	 * Roll back the migration: restore legacy options and remove generated plans.
	 *
	 * @return bool
	 */
	public static function rollback() {
		$backup = get_option( self::BACKUP );

		if ( ! is_array( $backup ) || empty( $backup['options'] ) ) {
			return false;
		}

		foreach ( $backup['options'] as $key => $value ) {
			if ( null === $value || false === $value ) {
				delete_option( $key );
			} else {
				update_option( $key, $value );
			}
		}

		// Restore plans to their pre-migration state (usually empty).
		if ( isset( $backup['existing_plans'] ) && is_array( $backup['existing_plans'] ) ) {
			update_option( PlanRepository::OPTION, $backup['existing_plans'] );
		} else {
			delete_option( PlanRepository::OPTION );
		}

		delete_option( self::FLAG );
		delete_option( self::NOTICE );
		delete_option( self::BACKUP );

		return true;
	}

	/**
	 * Handle dismissing the migration notice.
	 */
	public function maybe_handle_dismiss() {
		if ( isset( $_GET['deposet_dismiss_migration'] ) && current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			delete_option( self::NOTICE );
		}
	}

	/**
	 * Show a one-time notice after migration.
	 */
	public function render_notice() {
		$count = get_option( self::NOTICE );

		if ( false === $count || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$plans_url   = admin_url( 'admin.php?page=deposet-plans' );
		$dismiss_url = add_query_arg( 'deposet_dismiss_migration', '1' );
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<strong><?php esc_html_e( 'Deposet:', 'deposet' ); ?></strong>
				<?php
				printf(
					/* translators: 1: number of rules, 2: opening link tag, 3: closing link tag */
					esc_html__( 'Your existing deposit settings were converted into %1$d %2$sdeposit rule(s)%3$s. Review them to make sure everything looks right.', 'deposet' ),
					(int) $count,
					'<a href="' . esc_url( $plans_url ) . '">',
					'</a>'
				);
				?>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" style="margin-left:6px;"><?php esc_html_e( 'Dismiss', 'deposet' ); ?></a>
			</p>
		</div>
		<?php
	}
}
