<?php
/**
 * Optimize Tables Fixer.
 *
 * Also home of WTSA_Fixer_Optimize_Tables::get_own_tables(), the table list
 * the three schema fixers (optimize_tables, convert_myisam_to_innodb,
 * convert_tables_utf8mb4) share with the database checker's rule.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Optimize_Tables class.
 *
 * Runs OPTIMIZE TABLE on the tables the database checker reports as
 * fragmented - the SAME threshold (MyISAM with more than 1 MB free, or any
 * engine with more than 5 MB and more than 20 % of the table free). Until
 * 3.3 it used "DATA_FREE above 10 %", which on InnoDB matches almost every
 * small table (extent reservation), so dozens of tables were rebuilt for
 * nothing.
 *
 * Batched per request: each run optimizes tables until TIME_BUDGET seconds
 * have passed, remembers what it did in PROGRESS_OPTION and continues with
 * the rest on the next run. The cursor matters on shared InnoDB tablespaces
 * (innodb_file_per_table = OFF), where DATA_FREE stays the same after an
 * OPTIMIZE - without it the same tables would be rebuilt on every run.
 *
 * Permanent (nothing to undo: OPTIMIZE rewrites the same rows).
 */
class WTSA_Fixer_Optimize_Tables extends WTSA_Fixer_Base {

	/**
	 * Option holding the batching cursor (not autoloaded, not a fix state).
	 *
	 * @var string
	 */
	const PROGRESS_OPTION = 'wtsa_optimize_tables_progress';

	/**
	 * Seconds one run may spend before it stops (checked between tables).
	 *
	 * @var int
	 */
	const TIME_BUDGET = 20;

	/**
	 * Tables above this size are never optimized with one click.
	 *
	 * @var int
	 */
	const SIZE_CAP = 1073741824;

	/**
	 * A sweep older than this is forgotten and starts over.
	 *
	 * @var int
	 */
	const SWEEP_TTL = DAY_IN_SECONDS;

	/**
	 * Per-request cache of get_own_tables().
	 *
	 * @var array|null
	 */
	private static $own_tables = null;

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
		return __( 'Run OPTIMIZE TABLE on the tables the scan reports as fragmented (more than 5 MB and 20 % unused space, or MyISAM tables with more than 1 MB). Tables over 1 GB are skipped because the rebuild locks them while it runs. Large sites are handled over several runs. This cannot be undone, and does not need to be: the rows stay the same.', 'technical-site-auditor' );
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
	 * OPTIMIZE TABLE cannot be (and needs no) undo.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return false;
	}

	/**
	 * Runs on demand and never holds an "active" state.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	// =====================================================================
	// Shared table list
	// =====================================================================

	/**
	 * Name of the database WordPress is connected to.
	 *
	 * $wpdb->dbname reflects what the connection really uses (HyperDB /
	 * LudicrousDB drop-ins need not use DB_NAME).
	 *
	 * @return string
	 */
	public static function get_db_name() {
		global $wpdb;

		if ( ! empty( $wpdb->dbname ) && is_string( $wpdb->dbname ) ) {
			return $wpdb->dbname;
		}

		return defined( 'DB_NAME' ) ? (string) DB_NAME : '';
	}

	/**
	 * This site's own tables, with engine, size and collation data.
	 *
	 * Same rule as WTSA_Checker_Database::get_own_tables() - tables of other
	 * installs sharing the database with a longer prefix (wp_ vs
	 * wp_staging_) are excluded; views are skipped - with one difference
	 * on multisite: only the multisite main site, for a super admin, works on
	 * the whole network (base prefix, all subsites). Every other site works
	 * on its own prefix only (wp_2_...), so a subsite admin can never lock or
	 * rewrite another site's tables.
	 *
	 * @param bool $force Re-read instead of using the per-request cache.
	 * @return array[] Each { name, engine, collation, data_free, data_length, index_length }.
	 */
	public static function get_own_tables( $force = false ) {
		if ( null !== self::$own_tables && ! $force ) {
			return self::$own_tables;
		}

		global $wpdb;

		self::$own_tables = array();

		$network_wide = ! is_multisite()
			|| ( function_exists( 'is_main_site' ) && is_main_site() && is_super_admin() );

		$prefix = ( is_multisite() && $network_wide && isset( $wpdb->base_prefix ) ) ? $wpdb->base_prefix : $wpdb->prefix;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, DATA_FREE, DATA_LENGTH, INDEX_LENGTH, TABLE_TYPE
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME LIKE %s",
				self::get_db_name(),
				$wpdb->esc_like( $prefix ) . '%'
			),
			ARRAY_A
		);

		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return self::$own_tables;
		}

		$names = array();
		foreach ( $rows as $row ) {
			if ( isset( $row['TABLE_NAME'] ) ) {
				$names[ (string) $row['TABLE_NAME'] ] = true;
			}
		}

		// Prefixes of other installs: "<longer prefix>options" next to a
		// "<longer prefix>posts" table, that is not this site or a subsite.
		$foreign_prefixes = array();

		foreach ( array_keys( $names ) as $name ) {
			if ( substr( $name, -7 ) !== 'options' ) {
				continue;
			}

			$candidate = substr( $name, 0, -7 );

			if ( $candidate === $prefix || $candidate === $wpdb->prefix ) {
				continue;
			}

			if ( is_multisite() && $network_wide && preg_match( '/^' . preg_quote( $prefix, '/' ) . '\d+_$/', $candidate ) ) {
				continue;
			}

			if ( isset( $names[ $candidate . 'posts' ] ) ) {
				$foreign_prefixes[] = $candidate;
			}
		}

		foreach ( $rows as $row ) {
			$name = isset( $row['TABLE_NAME'] ) ? (string) $row['TABLE_NAME'] : '';

			if ( '' === $name ) {
				continue;
			}

			if ( isset( $row['TABLE_TYPE'] ) && 'VIEW' === strtoupper( (string) $row['TABLE_TYPE'] ) ) {
				continue;
			}

			foreach ( $foreign_prefixes as $foreign ) {
				if ( 0 === strpos( $name, $foreign ) ) {
					continue 2;
				}
			}

			// The main site of a network without super-admin rights: the
			// base prefix also matches every subsite (wp_2_...), skip those.
			if ( is_multisite() && ! $network_wide && isset( $wpdb->base_prefix ) && $prefix === $wpdb->base_prefix
				&& preg_match( '/^' . preg_quote( $prefix, '/' ) . '\d+_/', $name )
			) {
				continue;
			}

			self::$own_tables[] = array(
				'name'         => $name,
				'engine'       => strtoupper( (string) ( isset( $row['ENGINE'] ) ? $row['ENGINE'] : '' ) ),
				'collation'    => (string) ( isset( $row['TABLE_COLLATION'] ) ? $row['TABLE_COLLATION'] : '' ),
				'data_free'    => (float) ( isset( $row['DATA_FREE'] ) ? $row['DATA_FREE'] : 0 ),
				'data_length'  => (float) ( isset( $row['DATA_LENGTH'] ) ? $row['DATA_LENGTH'] : 0 ),
				'index_length' => (float) ( isset( $row['INDEX_LENGTH'] ) ? $row['INDEX_LENGTH'] : 0 ),
			);
		}

		return self::$own_tables;
	}

	/**
	 * Quote a table name for SQL.
	 *
	 * @param string $table Table name.
	 * @return string Backtick-quoted name.
	 */
	public static function quote_table( $table ) {
		return '`' . esc_sql( str_replace( '`', '', (string) $table ) ) . '`';
	}

	// =====================================================================
	// Selection
	// =====================================================================

	/**
	 * Whether a table counts as fragmented - the database checker's rule.
	 *
	 * @param array $table Row from get_own_tables().
	 * @return bool
	 */
	public static function is_fragmented( array $table ) {
		$size = $table['data_length'] + $table['index_length'];

		if ( 'MYISAM' === $table['engine'] && $table['data_free'] > 1048576 ) {
			return true;
		}

		return $table['data_free'] > 5 * 1048576 && $size > 0 && $table['data_free'] > 0.2 * $size;
	}

	/**
	 * Get fragmented tables.
	 *
	 * @return array[] Rows from get_own_tables().
	 */
	public function get_fragmented_tables() {
		$out = array();

		foreach ( self::get_own_tables() as $table ) {
			if ( self::is_fragmented( $table ) ) {
				$out[] = $table;
			}
		}

		return $out;
	}

	/**
	 * Read the sweep cursor.
	 *
	 * @return array { started: int, done: string[] }
	 */
	private function get_progress() {
		$progress = get_option( self::PROGRESS_OPTION, array() );

		if ( ! is_array( $progress ) || empty( $progress['started'] ) || ( time() - (int) $progress['started'] ) > self::SWEEP_TTL ) {
			return array(
				'started' => 0,
				'done'    => array(),
			);
		}

		return array(
			'started' => (int) $progress['started'],
			'done'    => isset( $progress['done'] ) && is_array( $progress['done'] ) ? array_values( $progress['done'] ) : array(),
		);
	}

	/**
	 * Fragmented tables that this sweep has not optimized yet.
	 *
	 * @return array { todo: array[], too_large: string[] }
	 */
	private function get_work() {
		$progress  = $this->get_progress();
		$done      = array_flip( $progress['done'] );
		$todo      = array();
		$too_large = array();

		foreach ( $this->get_fragmented_tables() as $table ) {
			if ( isset( $done[ $table['name'] ] ) ) {
				continue;
			}

			if ( ( $table['data_length'] + $table['index_length'] ) > self::SIZE_CAP ) {
				$too_large[] = $table['name'];
				continue;
			}

			$todo[] = $table;
		}

		return array(
			'todo'      => $todo,
			'too_large' => $too_large,
		);
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		$work = $this->get_work();

		return ! empty( $work['todo'] );
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		$work = $this->get_work();

		if ( ! empty( $work['too_large'] ) ) {
			return sprintf(
				/* translators: %s: list of table names */
				__( 'The only fragmented tables are larger than 1 GB and are not optimized with one click, because OPTIMIZE TABLE locks them while it runs: %s. Optimize them during a maintenance window (for example with wp db optimize).', 'technical-site-auditor' ),
				implode( ', ', $work['too_large'] )
			);
		}

		$progress = $this->get_progress();

		if ( ! empty( $progress['done'] ) ) {
			return __( 'Every fragmented table was optimized in the last 24 hours. If the scan still reports them, the database keeps its free space in a shared tablespace (innodb_file_per_table is off), where OPTIMIZE TABLE cannot give it back.', 'technical-site-auditor' );
		}

		return __( 'No table is fragmented beyond the scan\'s threshold (more than 5 MB and 20 % unused space, or MyISAM with more than 1 MB).', 'technical-site-auditor' );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$work = $this->get_work();

		if ( empty( $work['todo'] ) ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 300 );
		}

		$progress = $this->get_progress();

		if ( empty( $progress['started'] ) ) {
			$progress['started'] = time();
		}

		$deadline    = microtime( true ) + self::TIME_BUDGET;
		$optimized   = array();
		$errors      = array();
		$total_freed = 0;

		foreach ( $work['todo'] as $table ) {
			if ( microtime( true ) >= $deadline ) {
				break;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- identifier quoted by quote_table(); prepare() cannot take identifiers.
			$result = $wpdb->query( 'OPTIMIZE TABLE ' . self::quote_table( $table['name'] ) );

			// Done either way: a table that failed is not retried in this sweep.
			$progress['done'][] = $table['name'];
			update_option( self::PROGRESS_OPTION, $progress, false );

			if ( false !== $result ) {
				$optimized[]  = $table['name'];
				$total_freed += (int) $table['data_free'];
			} else {
				$errors[] = $table['name'];
			}
		}

		$remaining = max( 0, count( $work['todo'] ) - count( $optimized ) - count( $errors ) );

		if ( 0 === $remaining ) {
			// The sweep is complete. The cursor is kept for SWEEP_TTL so a
			// shared tablespace does not trigger the same rebuilds again.
			update_option( self::PROGRESS_OPTION, $progress, false );
		}

		$backup_id = 0;

		if ( ! empty( $optimized ) ) {
			// History record only (metadata, cannot be reverted).
			$backup_id = $this->backup->create_backup(
				'database',
				$this->get_action(),
				sprintf(
					/* translators: %d: number of tables */
					__( 'Optimized %d fragmented tables', 'technical-site-auditor' ),
					count( $optimized )
				),
				array(
					'tables'      => $optimized,
					'space_freed' => $total_freed,
				),
				count( $optimized ),
				false
			);
		}

		$message = sprintf(
			/* translators: 1: number of tables, 2: MB reclaimable */
			__( 'Optimized %1$d tables. About %2$s MB was reported as unused space; with a shared InnoDB tablespace the database file on disk does not shrink. This cannot be undone and does not need to be.', 'technical-site-auditor' ),
			count( $optimized ),
			round( $total_freed / 1024 / 1024, 2 )
		);

		if ( $remaining > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of tables */
				__( '%d fragmented tables remain; run this fix again to continue.', 'technical-site-auditor' ),
				$remaining
			);
		}

		if ( ! empty( $work['too_large'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Skipped tables over 1 GB (optimize them during a maintenance window): %s.', 'technical-site-auditor' ),
				implode( ', ', $work['too_large'] )
			);
		}

		if ( ! empty( $errors ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of tables */
				__( 'Failed: %s', 'technical-site-auditor' ),
				implode( ', ', $errors )
			);
		}

		return array(
			'success'   => ! empty( $optimized ),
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
			'message' => __( 'Table optimization cannot be reverted, and does not need to be: OPTIMIZE TABLE rewrites the same rows.', 'technical-site-auditor' ),
		);
	}
}
