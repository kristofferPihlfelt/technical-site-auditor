<?php
/**
 * Backup Manager.
 *
 * Handles backup creation and management for auto-fix operations.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Backup_Manager class.
 *
 * Manages backups for the undo system.
 */
class WTSA_Backup_Manager {

	/**
	 * How long row-level backup data is kept (days).
	 *
	 * Shorter than the 90-day retention of the parent backup record: after the
	 * row data expires the fix can no longer be reverted, but its metadata
	 * (what was deleted, when, by whom) remains visible in the history.
	 *
	 * @var int
	 */
	const ROW_RETENTION_DAYS = 30;

	/**
	 * Maximum total row payload per backup (bytes). 64 MB.
	 *
	 * If a single fix would capture more than this, the fixer falls back to
	 * permanent (non-revertible) behavior for that run.
	 *
	 * @var int
	 */
	const MAX_ROW_PAYLOAD_BYTES = 67108864;

	/**
	 * Maximum rows per INSERT query when storing row backups.
	 *
	 * Secondary limit only - ROW_INSERT_MAX_BYTES is what keeps a statement
	 * below the server's max_allowed_packet.
	 *
	 * @var int
	 */
	const ROW_INSERT_CHUNK = 200;

	/**
	 * Maximum encoded payload per INSERT query (bytes). 1 MB.
	 *
	 * Chunking by row count alone is not safe: a handful of page-builder posts
	 * can carry several MB of post_content each, so 200 rows can easily build a
	 * 30 MB statement that shared hosts (max_allowed_packet at 4-16 MB) reject.
	 * A rejected INSERT means the backup is not stored and the cleanup becomes
	 * permanent, so the statement size is capped well below any realistic
	 * max_allowed_packet.
	 *
	 * @var int
	 */
	const ROW_INSERT_MAX_BYTES = 1048576;

	/**
	 * Lower bound for the per-INSERT byte budget (bytes). 32 KB.
	 *
	 * Guards against an absurdly small max_allowed_packet reported by the
	 * server turning every insert into a single-row query.
	 *
	 * @var int
	 */
	const ROW_INSERT_MIN_BYTES = 32768;

	/**
	 * Table name.
	 *
	 * @var string
	 */
	private $table;

	/**
	 * Backup rows table name.
	 *
	 * @var string
	 */
	private $rows_table;

	/**
	 * Accumulated row payload bytes per backup ID (within this request).
	 *
	 * @var array
	 */
	private $row_payload_bytes = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->table      = $wpdb->prefix . 'wtsa_backups';
		$this->rows_table = $wpdb->prefix . 'wtsa_backup_rows';
	}

	/**
	 * Create the backups table.
	 */
	public static function create_table() {
		global $wpdb;

		$charset = $wpdb->get_charset_collate();
		$table   = $wpdb->prefix . 'wtsa_backups';

		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			fix_type VARCHAR(50) NOT NULL,
			fix_action VARCHAR(100) NOT NULL,
			fix_description VARCHAR(255) NOT NULL,
			original_data LONGTEXT NOT NULL,
			affected_items INT UNSIGNED DEFAULT 0,
			applied_at DATETIME NOT NULL,
			applied_by BIGINT(20) UNSIGNED NOT NULL,
			reverted_at DATETIME NULL,
			reverted_by BIGINT(20) UNSIGNED NULL,
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			can_revert TINYINT(1) NOT NULL DEFAULT 1,
			expires_at DATETIME NULL,
			PRIMARY KEY (id),
			KEY fix_type (fix_type),
			KEY fix_action (fix_action),
			KEY is_active (is_active),
			KEY applied_at (applied_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Create a backup before applying a fix.
	 *
	 * @param string $type        Fix type (option, table, file, meta, cron, redirect).
	 * @param string $action      Specific action (disable_xmlrpc, etc.).
	 * @param string $description User-friendly description.
	 * @param array  $data        Original data to backup.
	 * @param int    $count       Number of affected items.
	 * @param bool   $can_revert  Whether this fix can be reverted.
	 * @return int|false Backup ID or false on failure.
	 */
	public function create_backup( $type, $action, $description, $data, $count = 1, $can_revert = true ) {
		global $wpdb;

		// fix_description is VARCHAR(255) and wpdb::insert() refuses (returns
		// false) any value longer than its column, whatever the SQL mode. The
		// 3.3 fixer descriptions are full card texts, often 300-500
		// characters, so without this the undo record - and with it the fix -
		// failed for most fixers.
		$description = self::fit_description( (string) $description );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->insert(
			$this->table,
			array(
				'fix_type'        => $type,
				'fix_action'      => $action,
				'fix_description' => $description,
				'original_data'   => wp_json_encode( $data ),
				'affected_items'  => $count,
				'applied_at'      => current_time( 'mysql' ),
				'applied_by'      => get_current_user_id(),
				'is_active'       => 1,
				'can_revert'      => $can_revert ? 1 : 0,
				'expires_at'      => gmdate( 'Y-m-d H:i:s', strtotime( '+90 days' ) ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%s' )
		);

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Shorten a description to the fix_description column (255 characters),
	 * on a word boundary, with an ellipsis when it was cut.
	 *
	 * @since 3.3.0
	 *
	 * @param string $description Description.
	 * @return string
	 */
	public static function fit_description( $description ) {
		$description = trim( $description );
		$limit       = 255;

		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $description, 'UTF-8' ) <= $limit : strlen( $description ) <= $limit ) {
			return $description;
		}

		$cut   = function_exists( 'mb_substr' ) ? mb_substr( $description, 0, $limit - 1, 'UTF-8' ) : substr( $description, 0, $limit - 3 );
		$space = strrpos( $cut, ' ' );

		if ( false !== $space && $space > 100 ) {
			$cut = substr( $cut, 0, $space );
		}

		return rtrim( $cut, " \t\n\r\0\x0B.,;:" ) . "\u{2026}";
	}

	/**
	 * Get a backup by ID.
	 *
	 * @param int $id Backup ID.
	 * @return array|null Backup data or null.
	 */
	public function get_backup( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$this->table} WHERE id = %d", $id ),
			ARRAY_A
		);

		if ( $row && $row['original_data'] ) {
			$row['original_data'] = json_decode( $row['original_data'], true );
		}

		return $row;
	}

	/**
	 * Get all active fixes.
	 *
	 * @param array $args Query arguments.
	 * @return array List of active fixes.
	 */
	public function get_active_fixes( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'type'     => '',
			'per_page' => 50,
			'page'     => 1,
		);
		$args     = wp_parse_args( $args, $defaults );

		$where = 'is_active = 1';

		if ( $args['type'] ) {
			$where .= $wpdb->prepare( ' AND fix_type = %s', $args['type'] );
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table}
				WHERE {$where}
				ORDER BY applied_at DESC
				LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		return $results ? $results : array();
	}

	/**
	 * Get fix history (including reverted).
	 *
	 * @param int $limit Number of records to return.
	 * @return array List of fixes.
	 */
	public function get_history( $limit = 100 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} ORDER BY applied_at DESC LIMIT %d",
				$limit
			),
			ARRAY_A
		);

		return $results ? $results : array();
	}

	/**
	 * Mark a fix as reverted.
	 *
	 * @param int $id Backup ID.
	 * @return bool Success.
	 */
	public function mark_reverted( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->update(
			$this->table,
			array(
				'is_active'   => 0,
				'reverted_at' => current_time( 'mysql' ),
				'reverted_by' => get_current_user_id(),
			),
			array( 'id' => $id ),
			array( '%d', '%s', '%d' ),
			array( '%d' )
		) !== false;
	}

	/**
	 * Check if a specific fix is currently active.
	 *
	 * @param string $action Fix action slug.
	 * @return bool True if active.
	 */
	public function is_fix_active( $action ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$this->table} WHERE fix_action = %s AND is_active = 1 LIMIT 1",
				$action
			)
		);
	}

	/**
	 * Get the active backup for a specific fix action.
	 *
	 * The NEWEST active row wins (ORDER BY id DESC). A fix applied twice has
	 * two active rows, and reverting must undo the latest application first -
	 * without the ORDER BY, MySQL was free to hand back the oldest one.
	 *
	 * @param string $action Fix action slug.
	 * @return array|null Backup data or null.
	 */
	public function get_active_fix( $action ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE fix_action = %s AND is_active = 1 ORDER BY id DESC LIMIT 1",
				$action
			),
			ARRAY_A
		);

		if ( $row && $row['original_data'] ) {
			$row['original_data'] = json_decode( $row['original_data'], true );
		}

		return $row;
	}

	/**
	 * Get count of active fixes.
	 *
	 * @return int Count.
	 */
	public function get_active_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$this->table} WHERE is_active = 1"
		);
	}

	/**
	 * Update the stored original_data of a backup record.
	 *
	 * Used by row-backed fixers to merge in the final counts and the backup ID
	 * itself once the row capture has finished.
	 *
	 * @param int   $id   Backup ID.
	 * @param array $data New data to store.
	 * @return bool Success.
	 */
	public function update_backup_data( $id, array $data ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->update(
			$this->table,
			array( 'original_data' => wp_json_encode( $data ) ),
			array( 'id' => (int) $id ),
			array( '%s' ),
			array( '%d' )
		) !== false;
	}

	/**
	 * Update the can_revert flag of a backup record.
	 *
	 * Used when the size guard trips mid-run: the backup then becomes a
	 * metadata-only (permanent) record.
	 *
	 * @param int  $id         Backup ID.
	 * @param bool $can_revert Whether the backup can be reverted.
	 * @return bool Success.
	 */
	public function set_can_revert( $id, $can_revert ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->update(
			$this->table,
			array( 'can_revert' => $can_revert ? 1 : 0 ),
			array( 'id' => (int) $id ),
			array( '%d' ),
			array( '%d' )
		) !== false;
	}

	/**
	 * Whether the row-level backup table exists.
	 *
	 * dbDelta fails silently when the database user lacks CREATE privileges, so
	 * the table can legitimately be missing on a live site. Cleanup fixers call
	 * this from can_apply() to announce up front that a run cannot be undone,
	 * instead of discovering it only after the rows have been deleted.
	 *
	 * The result is cached per table name for the lifetime of the request.
	 *
	 * @param bool $force Re-check instead of using the cached result.
	 * @return bool True when the table exists.
	 */
	public function rows_table_exists( $force = false ) {
		global $wpdb;

		static $cache = array();

		if ( ! $force && isset( $cache[ $this->rows_table ] ) ) {
			return $cache[ $this->rows_table ];
		}

		$suppress = $wpdb->suppress_errors( true );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $this->rows_table ) ) );

		$wpdb->suppress_errors( $suppress );

		$cache[ $this->rows_table ] = ( $found === $this->rows_table );

		return $cache[ $this->rows_table ];
	}

	/**
	 * Estimate the stored payload size of a set of rows (bytes).
	 *
	 * @param array $rows Rows (each an associative column => value array).
	 * @return int Estimated size in bytes.
	 */
	public static function estimate_payload_size( array $rows ) {
		$bytes = 0;

		foreach ( $rows as $row ) {
			$json = self::encode_row( (array) $row );

			if ( false !== $json ) {
				$bytes += strlen( $json );
			}
		}

		return $bytes;
	}

	/**
	 * Encode a single row for storage.
	 *
	 * wp_json_encode() does NOT fail on invalid UTF-8: _wp_json_sanity_check()
	 * silently scrubs the offending bytes, so post_content or option_value can
	 * come back mutated and serialized blobs then fail to unserialize. Any
	 * value that is not valid UTF-8 is therefore base64-encoded and the
	 * affected columns are listed in the stored payload so get_rows() can
	 * restore the exact original bytes.
	 *
	 * @param array $row Row (column => value).
	 * @return string|false JSON payload, or false when encoding failed.
	 */
	private static function encode_row( array $row ) {
		$encoded = $row;
		$binary  = array();
		$nested  = false;

		foreach ( $encoded as $column => $value ) {
			if ( is_array( $value ) || is_object( $value ) ) {
				$nested = true;
				continue;
			}

			// preg_match with the /u modifier fails (returns false) on invalid
			// UTF-8, which is a fast, allocation-free validity check.
			if ( is_string( $value ) && '' !== $value && 1 !== preg_match( '//u', $value ) ) {
				$encoded[ $column ] = base64_encode( $value ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$binary[]           = (string) $column;
			}
		}

		// Rows are documented as flat column => value maps, but a nested value
		// could hide invalid UTF-8 that the pass above cannot reach. Store those
		// as one serialized, base64-encoded blob rather than risk a scrub.
		if ( $nested && self::has_invalid_utf8( $encoded ) ) {
			return wp_json_encode(
				array( '__wtsa_ser' => base64_encode( serialize( $row ) ) ) // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			);
		}

		if ( ! empty( $binary ) ) {
			$encoded = array(
				'__wtsa_b64' => $binary,
				'__wtsa_row' => $encoded,
			);
		}

		return wp_json_encode( $encoded );
	}

	/**
	 * Whether a value contains invalid UTF-8 anywhere (keys included).
	 *
	 * @param mixed $value Value to inspect.
	 * @return bool True when at least one string is not valid UTF-8.
	 */
	private static function has_invalid_utf8( $value ) {
		if ( is_string( $value ) ) {
			return '' !== $value && 1 !== preg_match( '//u', $value );
		}

		if ( is_object( $value ) ) {
			$value = get_object_vars( $value );
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( self::has_invalid_utf8( $key ) || self::has_invalid_utf8( $item ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Decode a stored row payload.
	 *
	 * Rows written before the base64 wrapper existed are plain column => value
	 * arrays and are returned unchanged.
	 *
	 * @param array $data Decoded JSON payload.
	 * @return array Row (column => value).
	 */
	private static function decode_row( array $data ) {
		if ( isset( $data['__wtsa_ser'] ) && is_string( $data['__wtsa_ser'] ) ) {
			$raw = base64_decode( $data['__wtsa_ser'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

			if ( false !== $raw ) {
				// Plugin-owned payload; objects are never restored.
				$restored = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged

				if ( is_array( $restored ) ) {
					return $restored;
				}
			}

			self::log_error( 'Could not decode a serialized backup row payload.' );

			return $data;
		}

		if ( ! isset( $data['__wtsa_b64'], $data['__wtsa_row'] ) || ! is_array( $data['__wtsa_b64'] ) || ! is_array( $data['__wtsa_row'] ) ) {
			return $data;
		}

		$row = $data['__wtsa_row'];

		foreach ( $data['__wtsa_b64'] as $column ) {
			if ( ! isset( $row[ $column ] ) || ! is_string( $row[ $column ] ) ) {
				continue;
			}

			$decoded = base64_decode( $row[ $column ], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode

			if ( false !== $decoded ) {
				$row[ $column ] = $decoded;
			}
		}

		return $row;
	}

	/**
	 * Maximum encoded payload allowed in a single INSERT statement (bytes).
	 *
	 * Starts from ROW_INSERT_MAX_BYTES and lowers it to half of the server's
	 * max_allowed_packet when that is smaller. Queried once per request.
	 *
	 * @return int Byte budget.
	 */
	private static function get_insert_byte_budget() {
		global $wpdb;

		static $budget = null;

		if ( null !== $budget ) {
			return $budget;
		}

		$budget = self::ROW_INSERT_MAX_BYTES;

		$suppress = $wpdb->suppress_errors( true );

		// Column offset 1: SHOW VARIABLES returns Variable_name, Value.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$packet = $wpdb->get_var( $wpdb->prepare( 'SHOW VARIABLES LIKE %s', 'max_allowed_packet' ), 1 );

		$wpdb->suppress_errors( $suppress );

		$half = (int) ( (int) $packet / 2 );

		if ( $half > 0 && $half < $budget ) {
			$budget = max( $half, self::ROW_INSERT_MIN_BYTES );
		}

		return $budget;
	}

	/**
	 * Log a backup failure.
	 *
	 * Row insert failures used to be invisible, which made them impossible to
	 * diagnose from a support report.
	 *
	 * @param string $message Message.
	 * @param array  $context Context data.
	 * @return void
	 */
	private static function log_error( $message, array $context = array() ) {
		if ( class_exists( 'WTSA_Logger' ) ) {
			$logger = new WTSA_Logger();
			$logger->error( $message, $context );
		}

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( 'WTSA Backup Manager: ' . $message . ' ' . wp_json_encode( $context ) );
		}
	}

	/**
	 * Store row-level backup data for a backup record.
	 *
	 * Every row is JSON-encoded exactly once; the encoded strings are then
	 * grouped into INSERT statements that are closed as soon as they reach the
	 * byte budget (see get_insert_byte_budget()) or ROW_INSERT_CHUNK rows,
	 * whichever comes first. Chunking by row count alone produced statements
	 * larger than max_allowed_packet on page-builder sites, which made the
	 * insert fail and turned an undoable cleanup into a permanent deletion.
	 *
	 * Enforces the 64 MB per-backup size guard: when the accumulated payload
	 * for this backup would exceed the cap, nothing is stored and a WP_Error
	 * with code 'wtsa_backup_too_large' is returned so the fixer can fall back
	 * to permanent behavior.
	 *
	 * @param int    $backup_id   Parent backup ID (wtsa_backups.id).
	 * @param string $object_type Object type (comment, comment_meta, post, post_meta,
	 *                            term_relationship, option, user_meta, term_meta, cron_event).
	 * @param array  $rows        Rows to store (each an associative column => value array).
	 * @return int|WP_Error Number of rows stored, or WP_Error on failure/size guard.
	 */
	public function store_rows( $backup_id, $object_type, array $rows ) {
		$backup_id = (int) $backup_id;

		if ( $backup_id <= 0 ) {
			return new WP_Error( 'wtsa_backup_invalid_id', __( 'Invalid backup ID.', 'technical-site-auditor' ) );
		}

		if ( empty( $rows ) ) {
			return 0;
		}

		if ( ! $this->rows_table_exists() ) {
			self::log_error(
				'Row backup table is missing - the fix cannot be undone.',
				array( 'table' => $this->rows_table )
			);

			return new WP_Error(
				'wtsa_backup_rows_table_missing',
				__( 'The backup table is missing — this run cannot be undone.', 'technical-site-auditor' )
			);
		}

		// Encode every row once and reuse the encoded strings below, so no row
		// is ever JSON-encoded twice.
		$encoded    = array();
		$batch_size = 0;

		foreach ( $rows as $row ) {
			$json = self::encode_row( (array) $row );

			if ( false === $json ) {
				self::log_error(
					'Failed to JSON-encode a row for backup.',
					array(
						'backup_id'   => $backup_id,
						'object_type' => $object_type,
						'json_error'  => function_exists( 'json_last_error_msg' ) ? json_last_error_msg() : '',
					)
				);

				return new WP_Error(
					'wtsa_backup_encode_failed',
					__( 'The data could not be encoded for backup — this run cannot be undone.', 'technical-site-auditor' )
				);
			}

			$encoded[]   = $json;
			$batch_size += strlen( $json );
		}

		$current = isset( $this->row_payload_bytes[ $backup_id ] ) ? $this->row_payload_bytes[ $backup_id ] : 0;

		if ( ( $current + $batch_size ) > self::MAX_ROW_PAYLOAD_BYTES ) {
			return new WP_Error(
				'wtsa_backup_too_large',
				__( 'The data is too large to back up — this run cannot be undone.', 'technical-site-auditor' )
			);
		}

		$created_at   = gmdate( 'Y-m-d H:i:s' );
		$expires_at   = gmdate( 'Y-m-d H:i:s', time() + ( self::ROW_RETENTION_DAYS * DAY_IN_SECONDS ) );
		$budget       = self::get_insert_byte_budget();
		$total        = count( $encoded );
		$stored       = 0;
		$stored_bytes = 0;
		$error        = '';
		$chunk        = array();
		$chunk_bytes  = 0;

		for ( $i = 0; $i <= $total; $i++ ) {
			$length = $i < $total ? strlen( $encoded[ $i ] ) : 0;

			// Close the current chunk *before* adding a row that would push it
			// past the budget, so a statement never overshoots by a full row.
			// A single row larger than the budget still goes out on its own -
			// nothing can be done about that beyond the retry below.
			$full = ! empty( $chunk )
				&& ( ( $chunk_bytes + $length ) > $budget || count( $chunk ) >= self::ROW_INSERT_CHUNK );

			if ( $full || ( $i === $total && ! empty( $chunk ) ) ) {
				$result = $this->insert_row_chunk( $backup_id, $object_type, $chunk, $created_at, $expires_at );

				$stored       += $result['stored'];
				$stored_bytes += $result['bytes'];
				$chunk         = array();
				$chunk_bytes   = 0;

				if ( '' !== $result['error'] ) {
					$error = $result['error'];
					break;
				}
			}

			if ( $i === $total ) {
				break;
			}

			$chunk[]      = $encoded[ $i ];
			$chunk_bytes += $length;

			// Release the encoded copy: the string stays alive through $chunk
			// and is freed once that chunk has been inserted.
			unset( $encoded[ $i ] );
		}

		// Keep the per-backup accumulator accurate on every exit path: only the
		// bytes that actually reached the database are counted.
		$this->row_payload_bytes[ $backup_id ] = $current + $stored_bytes;

		if ( '' !== $error ) {
			return new WP_Error(
				'wtsa_backup_row_insert_failed',
				sprintf(
					/* translators: %s: database error message. */
					__( 'Failed to store backup rows: %s', 'technical-site-auditor' ),
					$error
				)
			);
		}

		return $stored;
	}

	/**
	 * Insert one chunk of encoded rows.
	 *
	 * When the multi-row INSERT is rejected (most often because the statement
	 * still exceeded max_allowed_packet, or because a single row is larger than
	 * the packet limit on its own) the rows are retried one at a time so that
	 * as much of the backup as possible survives, and the database error is
	 * logged instead of being discarded.
	 *
	 * @param int    $backup_id   Parent backup ID.
	 * @param string $object_type Object type.
	 * @param array  $chunk       List of JSON-encoded row payloads.
	 * @param string $created_at  Creation timestamp (UTC, MySQL format).
	 * @param string $expires_at  Expiry timestamp (UTC, MySQL format).
	 * @return array {
	 *     @type int    $stored Rows inserted.
	 *     @type int    $bytes  Bytes inserted.
	 *     @type string $error  Database error, empty string on success.
	 * }
	 */
	private function insert_row_chunk( $backup_id, $object_type, array $chunk, $created_at, $expires_at ) {
		global $wpdb;

		$out = array(
			'stored' => 0,
			'bytes'  => 0,
			'error'  => '',
		);

		if ( empty( $chunk ) ) {
			return $out;
		}

		$placeholders = array_fill( 0, count( $chunk ), '(%d, %s, %s, %s, %s)' );
		$values       = array();
		$chunk_bytes  = 0;

		foreach ( $chunk as $json ) {
			array_push( $values, $backup_id, $object_type, $json, $created_at, $expires_at );
			$chunk_bytes += strlen( $json );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$this->rows_table} (backup_id, object_type, object_data, created_at, expires_at) VALUES " . implode( ', ', $placeholders ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $placeholders holds only literal "(%d, %s, %s, %s, %s)" groups; every value goes through prepare().
				$values
			)
		);

		if ( false !== $result ) {
			$out['stored'] = (int) $result;
			$out['bytes']  = $chunk_bytes;

			return $out;
		}

		$batch_error = $wpdb->last_error;

		self::log_error(
			'Batched backup row insert failed, retrying row by row.',
			array(
				'backup_id'   => $backup_id,
				'object_type' => $object_type,
				'rows'        => count( $chunk ),
				'bytes'       => $chunk_bytes,
				'db_error'    => $batch_error,
			)
		);

		unset( $values );

		foreach ( $chunk as $json ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$single = $wpdb->insert(
				$this->rows_table,
				array(
					'backup_id'   => $backup_id,
					'object_type' => $object_type,
					'object_data' => $json,
					'created_at'  => $created_at,
					'expires_at'  => $expires_at,
				),
				array( '%d', '%s', '%s', '%s', '%s' )
			);

			if ( false === $single ) {
				$out['error'] = '' !== $wpdb->last_error ? $wpdb->last_error : $batch_error;

				self::log_error(
					'Single backup row insert failed - the fix cannot be undone.',
					array(
						'backup_id'   => $backup_id,
						'object_type' => $object_type,
						'bytes'       => strlen( $json ),
						'db_error'    => $out['error'],
					)
				);

				return $out;
			}

			++$out['stored'];
			$out['bytes'] += strlen( $json );
		}

		return $out;
	}

	/**
	 * Fetch a batch of stored backup rows.
	 *
	 * Batched fetch: call repeatedly, passing the highest row ID from the
	 * previous batch as $after_id, until an empty array is returned. Never
	 * loads the whole backup at once.
	 *
	 * @param int         $backup_id   Parent backup ID.
	 * @param string|null $object_type Optional object type filter.
	 * @param int         $after_id    Fetch rows with an ID greater than this.
	 * @param int         $limit       Batch size.
	 * @return array List of rows: { id: int, object_type: string, data: array }.
	 */
	public function get_rows( $backup_id, $object_type = null, $after_id = 0, $limit = 500 ) {
		global $wpdb;

		if ( null !== $object_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, object_type, object_data FROM {$this->rows_table}
					WHERE backup_id = %d AND object_type = %s AND id > %d
					ORDER BY id ASC LIMIT %d",
					(int) $backup_id,
					$object_type,
					(int) $after_id,
					(int) $limit
				),
				ARRAY_A
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$results = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, object_type, object_data FROM {$this->rows_table}
					WHERE backup_id = %d AND id > %d
					ORDER BY id ASC LIMIT %d",
					(int) $backup_id,
					(int) $after_id,
					(int) $limit
				),
				ARRAY_A
			);
		}

		if ( empty( $results ) ) {
			return array();
		}

		$rows = array();

		foreach ( $results as $result ) {
			$data = json_decode( $result['object_data'], true );

			if ( ! is_array( $data ) ) {
				continue;
			}

			$rows[] = array(
				'id'          => (int) $result['id'],
				'object_type' => $result['object_type'],
				'data'        => self::decode_row( $data ),
			);
		}

		return $rows;
	}

	/**
	 * Count stored backup rows for a backup.
	 *
	 * @param int         $backup_id   Parent backup ID.
	 * @param string|null $object_type Optional object type filter.
	 * @return int Row count.
	 */
	public function count_rows( $backup_id, $object_type = null ) {
		global $wpdb;

		if ( null !== $object_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$this->rows_table} WHERE backup_id = %d AND object_type = %s",
					(int) $backup_id,
					$object_type
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->rows_table} WHERE backup_id = %d",
				(int) $backup_id
			)
		);
	}

	/**
	 * Delete all stored backup rows for a backup (batched).
	 *
	 * @param int $backup_id Parent backup ID.
	 * @return int Number of deleted rows.
	 */
	public function delete_rows( $backup_id ) {
		global $wpdb;

		$total = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$deleted = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$this->rows_table} WHERE backup_id = %d LIMIT 1000",
					(int) $backup_id
				)
			);

			if ( false === $deleted ) {
				break;
			}

			$total += (int) $deleted;
		} while ( $deleted >= 1000 );

		return $total;
	}

	/**
	 * Delete one backup record and every row it owns.
	 *
	 * For the Fixes page's "delete from history" and for cleanup paths. It
	 * does NOT revert anything - deleting the record of an active fix only
	 * removes the ability to undo it, so callers must confirm that first.
	 *
	 * @since 3.3.0
	 *
	 * @param int $id Backup ID.
	 * @return bool True when the record was deleted (or did not exist).
	 */
	public function delete_backup( $id ) {
		global $wpdb;

		$id = (int) $id;

		if ( $id <= 0 ) {
			return false;
		}

		$this->delete_rows( $id );
		unset( $this->row_payload_bytes[ $id ] );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = $wpdb->delete( $this->table, array( 'id' => $id ), array( '%d' ) );

		if ( class_exists( 'WTSA_Fixer_Base' ) ) {
			WTSA_Fixer_Base::flush_active_actions();
		}

		return false !== $deleted;
	}

	/**
	 * Fix actions that are one-time cleanups (never an "active" state).
	 *
	 * Derived from the registered fixers' is_one_time_cleanup() (see
	 * WTSA_Fixer_Manager::get_one_time_actions()) whenever the fixer manager
	 * is loaded. The fallback list only covers a request that loaded this
	 * class alone; keep it in step with the fixers (canonical + legacy slugs).
	 *
	 * @return string[]
	 */
	private function get_one_time_actions() {
		if ( class_exists( 'WTSA_Fixer_Base', false ) ) {
			$actions = WTSA_Fixer_Base::get_one_time_cleanup_actions();

			if ( ! empty( $actions ) ) {
				return $actions;
			}
		}

		return array(
			'clean_auto_drafts',
			'clean_expired_transients',
			'clean_transients',
			'clean_orphaned_cron',
			'clean_orphaned_meta',
			'clean_revisions',
			'clean_spam_comments',
			'clean_spam',
			'clean_trash',
			'clean_wc_sessions',
			'clean_wc_transients',
			'convert_myisam_to_innodb',
			'convert_tables_utf8mb4',
			'draft_sample_content',
			'fix_mailto_links',
			'fix_mixed_content_db',
			'fix_redirect_chain',
			'fix_staging_urls',
			'optimize_autoload',
			'optimize_tables',
			'update_redirect_link',
		);
	}

	/**
	 * Cleanup old expired backups.
	 *
	 * Deletes only rows whose expiry has passed, and only for fixes that are
	 * no longer active - the stored original_data of an active fix is what
	 * makes it revertible, so it is never removed. The row itself holds the
	 * stored data (original_data), so deleting the row removes the data too.
	 *
	 * expires_at is written with gmdate() (UTC), so the comparison uses UTC as
	 * well - current_time( 'mysql' ) would be off by the site's UTC offset.
	 *
	 * Called standalone from the daily cron; safe to run at any time.
	 *
	 * Since 3.3 it also removes:
	 *
	 * - one-time cleanup records (get_one_time_actions()) that are still
	 *   is_active = 1 and older than 30 days. Nothing ever reverts them once
	 *   their row data has expired (ROW_RETENTION_DAYS), and an "active"
	 *   record of a run that can no longer be undone only clutters the
	 *   active-fixes list and blocks nothing;
	 * - full-backup records stuck in 'in_progress' for more than 24 hours
	 *   (the browser that drove the chunked backup went away), together with
	 *   their partial archive file and state transient.
	 *
	 * @return int Number of deleted records.
	 */
	public function cleanup_expired() {
		global $wpdb;

		$this->retire_removed_fix_records();
		$this->cleanup_stale_one_time_records();
		$this->cleanup_stalled_full_backups();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table} WHERE expires_at IS NOT NULL AND expires_at < %s AND is_active = 0",
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		// Also delete expired row-level backup data (batched). Row data has a
		// shorter 30-day retention than the parent backup metadata: after the
		// rows expire the fix can no longer be undone, but the metadata record
		// stays visible in the history until its own 90-day expiry.
		$now = gmdate( 'Y-m-d H:i:s' );

		// Note which parents are about to lose their rows, so they can be
		// demoted below. Collected before the delete, since afterwards there is
		// nothing left to identify them by.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$affected = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT backup_id FROM {$this->rows_table} WHERE expires_at < %s",
				$now
			)
		);

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$rows_deleted = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$this->rows_table} WHERE expires_at < %s LIMIT 1000",
					$now
				)
			);
		} while ( false !== $rows_deleted && $rows_deleted >= 1000 );

		$this->demote_rowless_backups( $affected );

		return false === $deleted ? 0 : (int) $deleted;
	}

	/**
	 * Close the active undo records of fixes removed in 3.3.
	 *
	 * The code that applied them is gone, so nothing is switched on and there
	 * is nothing an Undo could run. The record is marked reverted (it stays in
	 * the history, where WTSA_Admin::get_fix_history() labels it as removed).
	 *
	 * @since 3.3.0
	 *
	 * @return int Number of records closed.
	 */
	public function retire_removed_fix_records() {
		global $wpdb;

		if ( ! method_exists( 'WTSA_Core', 'removed_fix_actions' ) ) {
			return 0;
		}

		$actions = WTSA_Core::removed_fix_actions();

		if ( empty( $actions ) ) {
			return 0;
		}

		$placeholders = implode( ', ', array_fill( 0, count( $actions ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$this->table} WHERE is_active = 1 AND fix_action IN ( {$placeholders} ) LIMIT 500",
				$actions
			)
		);

		$closed = 0;

		foreach ( (array) $ids as $id ) {
			if ( $this->mark_reverted( (int) $id ) ) {
				++$closed;
			}
		}

		return $closed;
	}

	/**
	 * Close active one-time cleanup records older than ROW_RETENTION_DAYS.
	 *
	 * Until 3.4 these records were deleted, so a cleanup vanished from the
	 * history the day its undo window ended. Now the record is closed and
	 * marked as no longer undoable ("Undo period ended" under Fixes → Applied
	 * & history) and leaves with its own 90-day expiry; only its row copies,
	 * which have expired anyway, are removed.
	 *
	 * applied_at is written with current_time( 'mysql' ) (site time), so the
	 * cutoff is computed in site time as well.
	 *
	 * @return int Number of closed records.
	 */
	private function cleanup_stale_one_time_records() {
		global $wpdb;

		$actions = $this->get_one_time_actions();

		if ( empty( $actions ) ) {
			return 0;
		}

		$cutoff       = $this->site_time( time() - self::ROW_RETENTION_DAYS * DAY_IN_SECONDS );
		$placeholders = implode( ', ', array_fill( 0, count( $actions ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT id FROM {$this->table} WHERE is_active = 1 AND applied_at < %s AND fix_action IN ( {$placeholders} ) LIMIT 500",
				array_merge( array( $cutoff ), $actions )
			)
		);

		$deleted = 0;

		foreach ( (array) $ids as $id ) {
			$id = (int) $id;

			$this->delete_rows( $id );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$closed = $wpdb->update(
				$this->table,
				array(
					'is_active'  => 0,
					'can_revert' => 0,
				),
				array( 'id' => $id ),
				array( '%d', '%d' ),
				array( '%d' )
			);

			if ( false !== $closed ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Delete full-backup records stuck in 'in_progress' for over 24 hours.
	 *
	 * created_at is written with wtsa_current_time() (site time).
	 *
	 * @return int Number of deleted records.
	 */
	private function cleanup_stalled_full_backups() {
		global $wpdb;

		$table = $wpdb->prefix . 'wtsa_full_backups';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

		if ( $exists !== $table ) {
			return 0;
		}

		$cutoff = $this->site_time( time() - DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$stalled = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, file_path FROM {$table} WHERE status = %s AND created_at < %s LIMIT 100",
				'in_progress',
				$cutoff
			),
			ARRAY_A
		);

		$deleted = 0;

		foreach ( (array) $stalled as $row ) {
			// file_path is a file name inside wp-content/tsa-backups, not an
			// absolute path. Remove the partial archive and its working files.
			if ( ! empty( $row['file_path'] ) && is_string( $row['file_path'] ) ) {
				$name = basename( $row['file_path'] );
				foreach ( array( $name, $name . '.tmp', str_replace( '.zip', '_db.sql.gz', $name ), str_replace( '.zip', '_db.sql.gz', $name ) . '.tmp' ) as $candidate ) {
					$path = WP_CONTENT_DIR . '/tsa-backups/' . $candidate;
					if ( '' !== $candidate && is_file( $path ) ) {
						wp_delete_file( $path );
					}
				}
			}

			delete_transient( 'wtsa_backup_state_' . (int) $row['id'] );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			if ( $wpdb->delete( $table, array( 'id' => (int) $row['id'] ), array( '%d' ) ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Format a Unix timestamp as a MySQL DATETIME in site time.
	 *
	 * Matches current_time( 'mysql' ), which is what applied_at and the full
	 * backups' created_at are written with.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private function site_time( $timestamp ) {
		if ( function_exists( 'wp_date' ) ) {
			return wp_date( 'Y-m-d H:i:s', (int) $timestamp );
		}

		$offset = (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS;

		return gmdate( 'Y-m-d H:i:s', (int) $timestamp + (int) $offset );
	}

	/**
	 * Clear can_revert on backups that no longer have any stored rows.
	 *
	 * Deleting the expired rows is not enough: the parent record kept
	 * can_revert = 1, so the Fixes page still offered an Undo button that could
	 * only fail. A fix whose row data is gone is no longer revertible, and the
	 * UI has to say so.
	 *
	 * Only the given backup IDs are considered, so backups that never used
	 * row-level storage (option, file or htaccess fixes, which revert from
	 * original_data) are never touched.
	 *
	 * @param array $backup_ids Candidate parent backup IDs.
	 * @return int Number of demoted records.
	 */
	private function demote_rowless_backups( $backup_ids ) {
		global $wpdb;

		if ( empty( $backup_ids ) || ! is_array( $backup_ids ) ) {
			return 0;
		}

		$ids = array_values( array_unique( array_filter( array_map( 'absint', $backup_ids ) ) ) );

		if ( empty( $ids ) ) {
			return 0;
		}

		$demoted = 0;

		foreach ( array_chunk( $ids, 100 ) as $chunk ) {
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );

			// The subquery reads the rows table while the update writes the
			// backups table, so this is not a "can't reopen table" case.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"UPDATE {$this->table} SET can_revert = 0
					WHERE can_revert = 1
					AND id IN ( {$placeholders} )
					AND id NOT IN ( SELECT DISTINCT backup_id FROM {$this->rows_table} WHERE backup_id IN ( {$placeholders} ) )",
					array_merge( $chunk, $chunk )
				)
			);

			if ( false !== $result ) {
				$demoted += (int) $result;
			}
		}

		return $demoted;
	}
}
