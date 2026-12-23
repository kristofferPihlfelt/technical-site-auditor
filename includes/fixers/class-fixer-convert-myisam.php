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

// Shares the own-tables rule with optimize_tables (and the database checker).
if ( ! class_exists( 'WTSA_Fixer_Optimize_Tables' ) && file_exists( __DIR__ . '/class-fixer-optimize-tables.php' ) ) {
	require_once __DIR__ . '/class-fixer-optimize-tables.php';
}

/**
 * WTSA_Fixer_Convert_MyISAM class.
 *
 * Converts this site's MyISAM tables to InnoDB.
 *
 * Backup per table: the record is written BEFORE the first ALTER and
 * updated after every converted table, so a request that dies mid-run still
 * knows exactly which tables it changed (until 3.3 the record was written
 * after the loop - a timeout left no trace of what had been converted).
 *
 * Limits per run: no single table over TABLE_CAP (ALTER TABLE copies the
 * whole table and locks it), at most TOTAL_CAP bytes in total and
 * TIME_BUDGET seconds; the rest is left for the next run.
 */
class WTSA_Fixer_Convert_MyISAM extends WTSA_Fixer_Base {

	/**
	 * Largest table converted with one click (500 MB).
	 *
	 * @var int
	 */
	const TABLE_CAP = 524288000;

	/**
	 * Most data converted in one run (1 GB).
	 *
	 * @var int
	 */
	const TOTAL_CAP = 1073741824;

	/**
	 * Seconds one run may spend (checked between tables).
	 *
	 * @var int
	 */
	const TIME_BUDGET = 20;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'convert_myisam_to_innodb';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Convert MyISAM Tables to InnoDB', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Convert this site\'s MyISAM tables to InnoDB, the engine WordPress expects (crash recovery, row-level locking). Tables over 500 MB are skipped because the conversion copies and locks the whole table; at most 1 GB is converted per run. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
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
	 * Runs on demand; the undo record is the only state.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card: driven by the detected issue.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * MyISAM tables of this site.
	 *
	 * @return array[] Rows from WTSA_Fixer_Optimize_Tables::get_own_tables().
	 */
	private function get_myisam_rows() {
		if ( ! class_exists( 'WTSA_Fixer_Optimize_Tables' ) ) {
			return array();
		}

		$out = array();

		foreach ( WTSA_Fixer_Optimize_Tables::get_own_tables() as $table ) {
			if ( 'MYISAM' === $table['engine'] ) {
				$out[] = $table;
			}
		}

		return $out;
	}

	/**
	 * Get list of MyISAM table names.
	 *
	 * @return string[]
	 */
	public function get_myisam_tables() {
		return wp_list_pluck( $this->get_myisam_rows(), 'name' );
	}

	/**
	 * Check whether the InnoDB engine is available on this server.
	 *
	 * @return bool
	 */
	private function is_innodb_available() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$engines = $wpdb->get_results( 'SHOW ENGINES', ARRAY_A );

		foreach ( (array) $engines as $engine ) {
			if ( isset( $engine['Engine'], $engine['Support'] )
				&& 'innodb' === strtolower( $engine['Engine'] )
				&& in_array( strtoupper( $engine['Support'] ), array( 'YES', 'DEFAULT' ), true )
			) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Split the MyISAM tables into convertible and oversized ones.
	 *
	 * @return array { ok: array[], oversized: string[] }
	 */
	private function get_work() {
		$ok        = array();
		$oversized = array();

		foreach ( $this->get_myisam_rows() as $table ) {
			if ( ( $table['data_length'] + $table['index_length'] ) > self::TABLE_CAP ) {
				$oversized[] = $table['name'];
			} else {
				$ok[] = $table;
			}
		}

		return array(
			'ok'        => $ok,
			'oversized' => $oversized,
		);
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		$work = $this->get_work();

		return ! empty( $work['ok'] ) && $this->is_innodb_available();
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! class_exists( 'WTSA_Fixer_Optimize_Tables' ) ) {
			return __( 'A required file of this plugin is missing (class-fixer-optimize-tables.php). Reinstall the plugin.', 'technical-site-auditor' );
		}

		$work = $this->get_work();

		if ( empty( $work['ok'] ) && ! empty( $work['oversized'] ) ) {
			return sprintf(
				/* translators: %s: list of table names */
				__( 'The remaining MyISAM tables are larger than 500 MB: %s. Convert them manually (wp db query "ALTER TABLE … ENGINE=InnoDB" or phpMyAdmin) during a maintenance window, after a database backup.', 'technical-site-auditor' ),
				implode( ', ', $work['oversized'] )
			);
		}

		if ( empty( $work['ok'] ) ) {
			return __( 'No MyISAM tables found.', 'technical-site-auditor' );
		}

		if ( ! $this->is_innodb_available() ) {
			return __( 'The InnoDB storage engine is not available on this database server.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		if ( ! $this->can_apply() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$work = $this->get_work();

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}

		// Record first: updated after every table, so an interrupted run still
		// knows what it converted.
		$backup_id = $this->backup->create_backup(
			'table',
			$this->get_action(),
			__( 'Converted MyISAM tables to InnoDB', 'technical-site-auditor' ),
			array(
				'tables'   => array(),
				'complete' => false,
			),
			0,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup, so no table was converted.', 'technical-site-auditor' ),
			);
		}

		$deadline  = microtime( true ) + self::TIME_BUDGET;
		$budget    = self::TOTAL_CAP;
		$converted = array();
		$errors    = array();
		$deferred  = 0;

		foreach ( $work['ok'] as $table ) {
			$size = (int) ( $table['data_length'] + $table['index_length'] );

			if ( microtime( true ) >= $deadline || ( ! empty( $converted ) && $size > $budget ) ) {
				++$deferred;
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- identifier quoted by quote_table(); prepare() cannot take identifiers.
			$result = $wpdb->query( 'ALTER TABLE ' . WTSA_Fixer_Optimize_Tables::quote_table( $table['name'] ) . ' ENGINE = InnoDB' );

			if ( false === $result ) {
				$errors[] = $table['name'];
				continue;
			}

			$converted[] = $table['name'];
			$budget     -= $size;

			$this->backup->update_backup_data(
				$backup_id,
				array(
					'tables'   => $converted,
					'complete' => false,
				)
			);
		}

		if ( empty( $converted ) ) {
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: list of tables */
					__( 'No table could be converted. Failed: %s', 'technical-site-auditor' ),
					implode( ', ', $errors )
				),
			);
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'tables'   => $converted,
				'complete' => true,
			)
		);

		$message = sprintf(
			/* translators: 1: converted count, 2: total count */
			__( 'Converted %1$d of %2$d MyISAM tables to InnoDB. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			count( $converted ),
			count( $work['ok'] ) + count( $work['oversized'] )
		);

		if ( $deferred > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of tables */
				__( '%d tables were left for the next run (time or size limit per run); run this fix again to continue.', 'technical-site-auditor' ),
				$deferred
			);
		}

		if ( ! empty( $work['oversized'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Not converted because they are larger than 500 MB (convert them manually during a maintenance window): %s.', 'technical-site-auditor' ),
				implode( ', ', $work['oversized'] )
			);
		}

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
	 * Only tables this run converted are in the backup list; tables that are
	 * already MyISAM again, or no longer exist, are skipped.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		global $wpdb;

		$tables = isset( $backup_data['tables'] ) && is_array( $backup_data['tables'] ) ? $backup_data['tables'] : array();

		if ( empty( $tables ) ) {
			return array(
				'success' => false,
				'message' => __( 'No tables in backup data.', 'technical-site-auditor' ),
			);
		}

		$reverted = 0;
		$skipped  = 0;
		$failed   = array();

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$engine = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s',
					class_exists( 'WTSA_Fixer_Optimize_Tables' ) ? WTSA_Fixer_Optimize_Tables::get_db_name() : DB_NAME,
					$table
				)
			);

			if ( null === $engine || 'MYISAM' === strtoupper( (string) $engine ) ) {
				++$skipped;
				continue;
			}

			$quoted = '`' . esc_sql( str_replace( '`', '', (string) $table ) ) . '`';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$result = $wpdb->query( "ALTER TABLE {$quoted} ENGINE = MyISAM" );

			if ( false === $result ) {
				$failed[] = $table;
			} else {
				++$reverted;
			}
		}

		$message = sprintf(
			/* translators: 1: number of tables, 2: skipped tables */
			__( 'Converted %1$d tables back to MyISAM (%2$d skipped because they are MyISAM already or no longer exist). MyISAM has no crash recovery or row-level locking; keep it only if you have a specific reason.', 'technical-site-auditor' ),
			$reverted,
			$skipped
		);

		if ( ! empty( $failed ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Failed: %s — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				implode( ', ', $failed )
			);
		}

		return array(
			'success' => empty( $failed ),
			'message' => $message,
		);
	}
}
