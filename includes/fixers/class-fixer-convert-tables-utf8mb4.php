<?php
/**
 * Convert Tables to utf8mb4 Fixer.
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
 * WTSA_Fixer_Convert_Tables_Utf8mb4 class.
 *
 * Converts this site's utf8 / utf8mb3 tables to utf8mb4 with core's own
 * maybe_convert_table_to_utf8mb4(), one table at a time.
 *
 * - Only tables whose collation is utf8_* / utf8mb3_* (the checker's
 *   details['utf8_tables']); latin1 and other character sets are never
 *   touched (core refuses them too: converting them needs a data migration).
 * - Schema snapshot first: before a table is altered, its SHOW CREATE TABLE
 *   output, its collation and every column's collation are written into the
 *   backup record, so the record always describes what was changed even
 *   when the request dies mid-run.
 * - Batched: TIME_BUDGET seconds per run, no single table over TABLE_CAP
 *   (ALTER TABLE copies and locks the table); the rest is left for the next
 *   run.
 * - One-time: re-runnable, never "active".
 *
 * Revert converts each table back to its original character set and
 * collation - but only when it holds no 4-byte characters (emoji and other
 * characters utf8mb3 cannot store) in any text column, because converting
 * those back would destroy them. Such tables are reported and left as
 * utf8mb4.
 */
class WTSA_Fixer_Convert_Tables_Utf8mb4 extends WTSA_Fixer_Base {

	/**
	 * Largest table converted with one click (500 MB).
	 *
	 * @var int
	 */
	const TABLE_CAP = 524288000;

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
		return 'convert_tables_utf8mb4';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Convert Tables to utf8mb4', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Convert this site\'s utf8 (utf8mb3) tables to utf8mb4 with WordPress\'s own conversion routine, so they can store every character, including emoji. Tables in other character sets (latin1 and so on) are not touched, and tables over 500 MB are skipped because the conversion locks them. Make a database backup first. It can be undone from Fixes → Applied & history for 30 days while a table holds no characters that utf8 cannot store.', 'technical-site-auditor' );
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
		return array( 'tables_not_utf8mb4' );
	}

	/**
	 * One-time, re-runnable; never "active".
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card: driven by the detected tables.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Revertible (see the class comment for the 4-byte rule).
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Whether the server can store utf8mb4 at all.
	 *
	 * @return bool
	 */
	private function server_supports_utf8mb4() {
		global $wpdb;

		return ! method_exists( $wpdb, 'has_cap' ) || $wpdb->has_cap( 'utf8mb4' );
	}

	/**
	 * Convertible tables (utf8 / utf8mb3 collation) and the oversized ones.
	 *
	 * @return array { ok: array[], oversized: string[] }
	 */
	private function get_work() {
		$ok        = array();
		$oversized = array();

		if ( ! class_exists( 'WTSA_Fixer_Optimize_Tables' ) ) {
			return array(
				'ok'        => $ok,
				'oversized' => $oversized,
			);
		}

		foreach ( WTSA_Fixer_Optimize_Tables::get_own_tables( true ) as $table ) {
			$collation = strtolower( $table['collation'] );

			if ( 0 !== strpos( $collation, 'utf8_' ) && 0 !== strpos( $collation, 'utf8mb3_' ) ) {
				continue;
			}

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
		if ( ! $this->server_supports_utf8mb4() ) {
			return false;
		}

		$work = $this->get_work();

		return ! empty( $work['ok'] );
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

		if ( ! $this->server_supports_utf8mb4() ) {
			return __( 'This database server does not support utf8mb4.', 'technical-site-auditor' );
		}

		$work = $this->get_work();

		if ( ! empty( $work['oversized'] ) ) {
			return sprintf(
				/* translators: %s: list of tables */
				__( 'The remaining utf8 tables are larger than 500 MB: %s. Convert them during a maintenance window, after a database backup (wp db query "ALTER TABLE … CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci").', 'technical-site-auditor' ),
				implode( ', ', $work['oversized'] )
			);
		}

		return __( 'No utf8 (utf8mb3) table left to convert. Tables in other character sets, such as latin1, need a manual migration and are never converted automatically.', 'technical-site-auditor' );
	}

	/**
	 * Schema snapshot of one table.
	 *
	 * @param string $table Table name.
	 * @return array|null { table, create, collation, columns: array<string,string> }
	 */
	private function snapshot( $table ) {
		global $wpdb;

		$quoted = WTSA_Fixer_Optimize_Tables::quote_table( $table );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$create = $wpdb->get_row( "SHOW CREATE TABLE {$quoted}", ARRAY_N );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$columns = $wpdb->get_results( "SHOW FULL COLUMNS FROM {$quoted}", ARRAY_A );

		if ( empty( $create[1] ) || empty( $status['Collation'] ) ) {
			return null;
		}

		$column_collations = array();

		foreach ( (array) $columns as $column ) {
			if ( ! empty( $column['Collation'] ) ) {
				$column_collations[ (string) $column['Field'] ] = (string) $column['Collation'];
			}
		}

		return array(
			'table'     => $table,
			'create'    => (string) $create[1],
			'collation' => (string) $status['Collation'],
			'columns'   => $column_collations,
		);
	}

	/**
	 * The utf8mb4 collation WordPress itself would choose.
	 *
	 * @return string
	 */
	private function target_collation() {
		global $wpdb;

		return ( method_exists( $wpdb, 'has_cap' ) && $wpdb->has_cap( 'utf8mb4_520' ) ) ? 'utf8mb4_unicode_520_ci' : 'utf8mb4_unicode_ci';
	}

	/**
	 * Convert one table.
	 *
	 * maybe_convert_table_to_utf8mb4() first (core's routine, which refuses
	 * tables with non-utf8 columns). Some core versions read a "utf8mb3_"
	 * column collation as an unknown character set and refuse; for those the
	 * same ALTER core would run is issued here, after the same column check.
	 *
	 * @param array $snapshot Snapshot from snapshot().
	 * @return bool
	 */
	private function convert( array $snapshot ) {
		global $wpdb;

		if ( ! function_exists( 'maybe_convert_table_to_utf8mb4' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/upgrade.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		if ( function_exists( 'maybe_convert_table_to_utf8mb4' ) && maybe_convert_table_to_utf8mb4( $snapshot['table'] ) ) {
			return true;
		}

		foreach ( $snapshot['columns'] as $collation ) {
			$charset = strtolower( strtok( $collation, '_' ) );

			if ( ! in_array( $charset, array( 'utf8', 'utf8mb3', 'utf8mb4' ), true ) ) {
				return false;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- identifier quoted by quote_table(), collation from a fixed list; prepare() cannot take identifiers.
		return false !== $wpdb->query( 'ALTER TABLE ' . WTSA_Fixer_Optimize_Tables::quote_table( $snapshot['table'] ) . ' CONVERT TO CHARACTER SET utf8mb4 COLLATE ' . $this->target_collation() );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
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

		$backup_id = $this->backup->create_backup(
			'table',
			$this->get_action(),
			$this->get_name(),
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
		$snapshots = array();
		$converted = array();
		$failed    = array();
		$deferred  = 0;

		foreach ( $work['ok'] as $table ) {
			if ( microtime( true ) >= $deadline ) {
				++$deferred;
				continue;
			}

			$snapshot = $this->snapshot( $table['name'] );

			if ( null === $snapshot ) {
				$failed[] = $table['name'];
				continue;
			}

			// Snapshot into the record BEFORE the ALTER.
			$snapshots[] = $snapshot;
			$this->backup->update_backup_data(
				$backup_id,
				array(
					'tables'   => $snapshots,
					'complete' => false,
				)
			);

			if ( $this->convert( $snapshot ) ) {
				$converted[] = $table['name'];
			} else {
				array_pop( $snapshots );
				$failed[] = $table['name'];
			}
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'tables'   => $snapshots,
				'complete' => true,
			)
		);

		if ( empty( $converted ) ) {
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: list of tables */
					__( 'No table could be converted (often an index that is too long for utf8mb4 on older MySQL versions). Failed: %s', 'technical-site-auditor' ),
					implode( ', ', $failed )
				),
			);
		}

		$message = sprintf(
			/* translators: %d: number of tables */
			__( 'Converted %d tables to utf8mb4. It can be undone from Fixes → Applied & history for 30 days, for every table that does not yet hold characters only utf8mb4 can store.', 'technical-site-auditor' ),
			count( $converted )
		);

		if ( $deferred > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of tables */
				__( '%d tables were left for the next run (time limit per run); run this fix again to continue.', 'technical-site-auditor' ),
				$deferred
			);
		}

		if ( ! empty( $work['oversized'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Not converted because they are larger than 500 MB: %s.', 'technical-site-auditor' ),
				implode( ', ', $work['oversized'] )
			);
		}

		if ( ! empty( $failed ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Failed: %s', 'technical-site-auditor' ),
				implode( ', ', $failed )
			);
		}

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Whether a table holds characters utf8mb3 cannot store.
	 *
	 * Converting such a value to utf8mb3 shortens it (each 4-byte character
	 * becomes a 1-byte "?"), which LENGTH() detects.
	 *
	 * @param string $table   Table name.
	 * @param array  $columns Column => collation (text columns).
	 * @return bool
	 */
	private function has_4byte_chars( $table, array $columns ) {
		global $wpdb;

		$quoted = WTSA_Fixer_Optimize_Tables::quote_table( $table );

		foreach ( array_keys( $columns ) as $column ) {
			$col = '`' . str_replace( '`', '', (string) $column ) . '`';

			// "utf8" (not utf8mb3) so the query also runs on MariaDB < 10.6.
			$wpdb->last_error = '';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$found = $wpdb->get_var( "SELECT 1 FROM {$quoted} WHERE LENGTH({$col}) <> LENGTH(CONVERT({$col} USING utf8)) LIMIT 1" );

			// A failed check must keep the table on utf8mb4: converting back
			// would turn every 4-byte character saved since into "?".
			if ( $found || '' !== (string) $wpdb->last_error ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		global $wpdb;

		$tables = isset( $backup_data['tables'] ) && is_array( $backup_data['tables'] ) ? $backup_data['tables'] : array();

		if ( empty( $tables ) || ! class_exists( 'WTSA_Fixer_Optimize_Tables' ) ) {
			return array(
				'success' => false,
				'message' => __( 'No table snapshot was stored for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		$reverted  = array();
		$kept_4byte = array();
		$skipped   = 0;
		$failed    = array();
		$mixed     = array();

		foreach ( $tables as $snapshot ) {
			if ( empty( $snapshot['table'] ) || empty( $snapshot['collation'] ) ) {
				++$skipped;
				continue;
			}

			$table = (string) $snapshot['table'];

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$status = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table ) ), ARRAY_A );

			if ( empty( $status['Collation'] ) || 0 !== strpos( strtolower( (string) $status['Collation'] ), 'utf8mb4' ) ) {
				// Gone, or not utf8mb4 any more: nothing to undo.
				++$skipped;
				continue;
			}

			$columns = isset( $snapshot['columns'] ) && is_array( $snapshot['columns'] ) ? $snapshot['columns'] : array();

			if ( $this->has_4byte_chars( $table, $columns ) ) {
				$kept_4byte[] = $table;
				continue;
			}

			$collation = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $snapshot['collation'] );
			$charset   = strtok( $collation, '_' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- identifier quoted by quote_table(); charset/collation are the stored original values, restored verbatim.
			$result = $wpdb->query( 'ALTER TABLE ' . WTSA_Fixer_Optimize_Tables::quote_table( $table ) . " CONVERT TO CHARACTER SET {$charset} COLLATE {$collation}" );

			if ( false === $result ) {
				$failed[] = $table;
				continue;
			}

			$reverted[] = $table;

			// Columns that had their own collation are listed, not rebuilt: the
			// snapshot's SHOW CREATE TABLE output holds their definitions.
			foreach ( $columns as $column_collation ) {
				if ( strtolower( $column_collation ) !== strtolower( $collation ) ) {
					$mixed[ $table ] = true;
					break;
				}
			}
		}

		$message = sprintf(
			/* translators: 1: reverted tables, 2: skipped tables */
			__( 'Converted %1$d tables back to their original character set (%2$d skipped because they no longer exist or are not utf8mb4).', 'technical-site-auditor' ),
			count( $reverted ),
			$skipped
		);

		if ( ! empty( $kept_4byte ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Left as utf8mb4 because they now hold characters (such as emoji) that the old character set cannot store, and converting back would destroy them: %s.', 'technical-site-auditor' ),
				implode( ', ', $kept_4byte )
			);
		}

		if ( ! empty( $mixed ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'These tables had columns with their own collation, which were converted to the table\'s collation; the original definitions are in the backup record: %s.', 'technical-site-auditor' ),
				implode( ', ', array_keys( $mixed ) )
			);
		}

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
