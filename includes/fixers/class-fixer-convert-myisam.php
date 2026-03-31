<?php
/**
 * Convert MyISAM to InnoDB Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Convert_MyISAM class.
 */
class WTSA_Fixer_Convert_MyISAM extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'convert_myisam_to_innodb';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Convert MyISAM tables to InnoDB for better performance', 'technical-site-auditor' );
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
		return array( 'myisam_tables' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return count( $this->get_myisam_tables() ) > 0;
	}

	/**
	 * Get list of MyISAM tables.
	 *
	 * @return array
	 */
	public function get_myisam_tables() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT TABLE_NAME
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND ENGINE = 'MyISAM'
				AND TABLE_NAME LIKE %s",
				DB_NAME,
				$wpdb->prefix . '%'
			)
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

		$tables = $this->get_myisam_tables();

		if ( empty( $tables ) ) {
			return array(
				'success' => false,
				'message' => __( 'No MyISAM tables found.', 'technical-site-auditor' ),
			);
		}

		$backup_id = $this->backup->create_backup(
			'table',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of tables */
				__( 'Converted %d tables from MyISAM to InnoDB', 'technical-site-auditor' ),
				count( $tables )
			),
			array( 'tables' => $tables ),
			count( $tables ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		$converted = 0;
		$errors    = array();

		foreach ( $tables as $table ) {
			// Sanitize table name.
			$safe_table = esc_sql( $table );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $wpdb->query( "ALTER TABLE `{$safe_table}` ENGINE = InnoDB" );

			if ( false !== $result ) {
				++$converted;
			} else {
				$errors[] = $table;
			}
		}

		if ( 0 === $converted ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to convert any tables.', 'technical-site-auditor' ),
			);
		}

		$message = sprintf(
			/* translators: 1: converted count, 2: total count */
			__( 'Converted %1$d of %2$d tables to InnoDB.', 'technical-site-auditor' ),
			$converted,
			count( $tables )
		);

		if ( ! empty( $errors ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of failed tables */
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
		global $wpdb;

		$tables = isset( $backup_data['tables'] ) ? $backup_data['tables'] : array();

		if ( empty( $tables ) ) {
			return array(
				'success' => false,
				'message' => __( 'No tables in backup data.', 'technical-site-auditor' ),
			);
		}

		$converted = 0;

		foreach ( $tables as $table ) {
			$safe_table = esc_sql( $table );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $wpdb->query( "ALTER TABLE `{$safe_table}` ENGINE = MyISAM" );

			if ( false !== $result ) {
				++$converted;
			}
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: number of tables */
				__( 'Reverted %d tables back to MyISAM.', 'technical-site-auditor' ),
				$converted
			),
		);
	}
}
