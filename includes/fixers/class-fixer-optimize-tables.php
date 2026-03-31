<?php
/**
 * Optimize Tables Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Optimize_Tables class.
 */
class WTSA_Fixer_Optimize_Tables extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'optimize_tables';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Optimize fragmented database tables', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'table';
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'database';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'fragmented_tables' );
	}

	/**
	 * This cannot be reverted (optimization is always safe).
	 *
	 * @return bool
	 */
	public function can_revert() {
		return false;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return count( $this->get_fragmented_tables() ) > 0;
	}

	/**
	 * Get fragmented tables.
	 *
	 * @return array
	 */
	public function get_fragmented_tables() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME, DATA_FREE, DATA_LENGTH
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME LIKE %s
				AND DATA_FREE > 0
				AND DATA_FREE > (DATA_LENGTH * 0.1)
				ORDER BY DATA_FREE DESC",
				DB_NAME,
				$wpdb->prefix . '%'
			),
			ARRAY_A
		);

		return $results ? $results : array();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$tables = $this->get_fragmented_tables();

		if ( empty( $tables ) ) {
			return array(
				'success' => true,
				'message' => __( 'No fragmented tables found.', 'technical-site-auditor' ),
			);
		}

		$table_names = array_column( $tables, 'TABLE_NAME' );
		$total_freed = array_sum( array_column( $tables, 'DATA_FREE' ) );

		// Create backup (metadata only).
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of tables */
				__( 'Optimized %d fragmented tables', 'technical-site-auditor' ),
				count( $table_names )
			),
			array(
				'tables'      => $table_names,
				'space_freed' => $total_freed,
			),
			count( $table_names ),
			false // Cannot revert.
		);

		$optimized = 0;
		$errors    = array();

		foreach ( $table_names as $table ) {
			$safe_table = esc_sql( $table );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$result = $wpdb->query( "OPTIMIZE TABLE `{$safe_table}`" );

			if ( false !== $result ) {
				++$optimized;
			} else {
				$errors[] = $table;
			}
		}

		$freed_mb = round( $total_freed / 1024 / 1024, 2 );

		$message = sprintf(
			/* translators: 1: number of tables, 2: MB freed */
			__( 'Optimized %1$d tables, freed approximately %2$s MB.', 'technical-site-auditor' ),
			$optimized,
			$freed_mb
		);

		if ( ! empty( $errors ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Failed: %s', 'technical-site-auditor' ),
				implode( ', ', $errors )
			);
		}

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		return array(
			'success' => false,
			'message' => __( 'Table optimization cannot be reverted (it is a safe operation).', 'technical-site-auditor' ),
		);
	}
}
