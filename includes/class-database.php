<?php
/**
 * Database class.
 *
 * Handles all database operations: table creation, CRUD for scans and issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Database class.
 *
 * Manages database tables and CRUD operations.
 */
class WTSA_Database {

	/**
	 * Scans table name (with prefix).
	 *
	 * @var string
	 */
	private $scans_table;

	/**
	 * Issues table name (with prefix).
	 *
	 * @var string
	 */
	private $issues_table;

	/**
	 * Backups table name (with prefix).
	 *
	 * @var string
	 */
	private $backups_table;

	/**
	 * Full backups table name (with prefix).
	 *
	 * @var string
	 */
	private $full_backups_table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;

		$this->scans_table        = $wpdb->prefix . 'wtsa_scans';
		$this->issues_table       = $wpdb->prefix . 'wtsa_issues';
		$this->backups_table      = $wpdb->prefix . 'wtsa_backups';
		$this->full_backups_table = $wpdb->prefix . 'wtsa_full_backups';
	}

	/**
	 * Create all database tables.
	 *
	 * Called on plugin activation and upgrade. The stored DB version is only
	 * bumped once the tables are verified to exist, so a failed migration is
	 * retried on the next run instead of being recorded as complete.
	 *
	 * @return bool True when all required tables exist, false otherwise.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sql = array();

		// Scans table.
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_scans (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			started_at DATETIME NULL,
			completed_at DATETIME NULL,
			total_urls INT UNSIGNED NOT NULL DEFAULT 0,
			scanned_urls INT UNSIGNED NOT NULL DEFAULT 0,
			issues_found INT UNSIGNED NOT NULL DEFAULT 0,
			settings LONGTEXT NULL,
			error_message TEXT NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		// Issues table.
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_issues (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			scan_id BIGINT(20) UNSIGNED NOT NULL,
			url VARCHAR(2048) NOT NULL,
			url_hash VARCHAR(32) NOT NULL,
			post_id BIGINT(20) UNSIGNED NULL,
			checker VARCHAR(50) NOT NULL,
			issue_type VARCHAR(50) NOT NULL,
			severity VARCHAR(20) NOT NULL DEFAULT 'warning',
			fix_type VARCHAR(20) NOT NULL DEFAULT 'dev',
			title VARCHAR(255) NOT NULL,
			description TEXT NULL,
			details LONGTEXT NULL,
			is_fixed TINYINT(1) NOT NULL DEFAULT 0,
			fixed_at DATETIME NULL,
			ignored TINYINT(1) NOT NULL DEFAULT 0,
			fix_active TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY scan_id (scan_id),
			KEY url_hash (url_hash),
			KEY post_id (post_id),
			KEY checker (checker),
			KEY issue_type (issue_type),
			KEY severity (severity),
			KEY is_fixed (is_fixed),
			KEY fix_active (fix_active)
		) {$charset_collate};";

		// Backups table (for auto-fix undo functionality).
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_backups (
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
		) {$charset_collate};";

		// Full backups table (for site/database/theme/plugin backups).
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_full_backups (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			backup_type VARCHAR(20) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'pending',
			file_path VARCHAR(500) NULL,
			file_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			chunks_total INT UNSIGNED NOT NULL DEFAULT 0,
			chunks_completed INT UNSIGNED NOT NULL DEFAULT 0,
			error_message TEXT NULL,
			skipped_files LONGTEXT NULL,
			created_at DATETIME NOT NULL,
			completed_at DATETIME NULL,
			download_token VARCHAR(64) NULL,
			PRIMARY KEY (id),
			KEY backup_type (backup_type),
			KEY status (status),
			KEY download_token (download_token),
			KEY created_at (created_at)
		) {$charset_collate};";

		// Backup rows table (row-level backups for destructive database cleanups).
		// Stores the original rows deleted by cleanup fixers so those fixes can
		// be reverted. Row data expires after 30 days (shorter than the parent
		// backup record, which keeps its metadata for 90 days).
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_backup_rows (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			backup_id BIGINT(20) UNSIGNED NOT NULL,
			object_type VARCHAR(32) NOT NULL,
			object_data LONGTEXT NOT NULL,
			created_at DATETIME NOT NULL,
			expires_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY backup_id (backup_id),
			KEY expires_at (expires_at)
		) {$charset_collate};";

		// Applied fixes table (tracks state of all applied fixes).
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_applied_fixes (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			fixer_slug VARCHAR(100) NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'applied',
			applied_at DATETIME NOT NULL,
			reverted_at DATETIME NULL,
			applied_by BIGINT(20) UNSIGNED NULL,
			backup_data LONGTEXT NULL,
			error_message TEXT NULL,
			issues_fixed TEXT NULL,
			metadata TEXT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY fixer_slug (fixer_slug),
			KEY status (status),
			KEY applied_at (applied_at)
		) {$charset_collate};";

		// Issue history (3.3, DB version 6): one row per URL + issue type,
		// when it was first and last detected, written at scan completion.
		// Created in every build so the schema never depends on the build.
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_issue_history (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			url_hash VARCHAR(32) NOT NULL,
			issue_type VARCHAR(50) NOT NULL,
			url VARCHAR(2048) NOT NULL DEFAULT '',
			first_seen_at DATETIME NOT NULL,
			last_seen_at DATETIME NOT NULL,
			first_scan_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			last_scan_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY issue_key (url_hash,issue_type),
			KEY issue_type (issue_type),
			KEY last_scan_id (last_scan_id)
		) {$charset_collate};";

		// 404 log (3.4, DB version 7): one row per normalised path that
		// answered 404 to a visit, written by WTSA_404_Monitor on visitor
		// requests. path is percent-encoded ASCII; times are UTC. No IP
		// address or user agent is stored: visitor_hash is a daily-salted
		// hash kept only until a second visitor is seen (see the class).
		// status: 0 open, 1 ignored, 2 redirect created.
		$sql[] = "CREATE TABLE {$wpdb->prefix}wtsa_404_log (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			path_hash VARCHAR(32) NOT NULL,
			path VARCHAR(512) NOT NULL,
			referer_host VARCHAR(191) NOT NULL DEFAULT '',
			ua_class VARCHAR(10) NOT NULL DEFAULT 'bot',
			first_seen DATETIME NOT NULL,
			last_seen DATETIME NOT NULL,
			hits INT UNSIGNED NOT NULL DEFAULT 0,
			human_hits INT UNSIGNED NOT NULL DEFAULT 0,
			visitors TINYINT UNSIGNED NOT NULL DEFAULT 0,
			visitor_hash VARCHAR(16) NOT NULL DEFAULT '',
			status TINYINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (id),
			UNIQUE KEY path_hash (path_hash),
			KEY last_seen (last_seen),
			KEY status (status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( $sql as $query ) {
			dbDelta( $query );
		}

		// dbDelta() fails silently when the database user lacks CREATE
		// privileges. Recording the new DB version anyway would stop the
		// migration from ever running again - and a missing wtsa_backup_rows
		// table means every row-level backup fails, which silently degrades the
		// destructive cleanup fixers to permanent deletion. So verify first.
		$required = array(
			$wpdb->prefix . 'wtsa_scans',
			$wpdb->prefix . 'wtsa_issues',
			$wpdb->prefix . 'wtsa_backups',
			$wpdb->prefix . 'wtsa_backup_rows',
			$wpdb->prefix . 'wtsa_full_backups',
			$wpdb->prefix . 'wtsa_applied_fixes',
			$wpdb->prefix . 'wtsa_issue_history',
			$wpdb->prefix . 'wtsa_404_log',
		);

		$missing = array();

		foreach ( $required as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

			if ( $found !== $table ) {
				$missing[] = $table;
			}
		}

		if ( ! empty( $missing ) ) {
			$context = array(
				'missing'  => $missing,
				'db_error' => $wpdb->last_error,
			);

			if ( class_exists( 'WTSA_Logger' ) ) {
				$logger = new WTSA_Logger();
				$logger->error( 'Database tables could not be created - the plugin will retry on the next load.', $context );
			}

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'WTSA Database: tables could not be created ' . wp_json_encode( $context ) );
			}

			update_option( 'wtsa_db_tables_missing', $missing, false );

			return false;
		}

		delete_option( 'wtsa_db_tables_missing' );

		update_option( 'wtsa_db_version', WTSA_DB_VERSION );

		return true;
	}

	/**
	 * Drop all plugin tables.
	 *
	 * Called on plugin uninstall.
	 *
	 * @return void
	 */
	public static function drop_tables() {
		global $wpdb;

		$tables = array(
			$wpdb->prefix . 'wtsa_scans',
			$wpdb->prefix . 'wtsa_issues',
			$wpdb->prefix . 'wtsa_backups',
			$wpdb->prefix . 'wtsa_backup_rows',
			$wpdb->prefix . 'wtsa_full_backups',
			$wpdb->prefix . 'wtsa_applied_fixes',
			$wpdb->prefix . 'wtsa_404_log',
			$wpdb->prefix . 'wtsa_issue_history',
			$wpdb->prefix . 'wtsa_redirects',
			$wpdb->prefix . 'wtsa_meta',
		);

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}

		delete_option( 'wtsa_db_version' );
		delete_option( 'wtsa_db_tables_missing' );

		// Scan-derived caches describe scans that no longer exist (3.3).
		delete_option( 'wtsa_intlink_cache' );
		delete_option( 'wtsa_extlink_cache' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'wtsa_lgc_' ) . '%',
				$wpdb->esc_like( '_transient_wtsa_meta_state_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_wtsa_meta_state_' ) . '%'
			)
		);
	}

	// =========================================================================
	// SCANS CRUD
	// =========================================================================

	/**
	 * Create a new scan.
	 *
	 * @param array $settings Optional scan settings.
	 * @return int Scan ID.
	 */
	public function create_scan( $settings = array() ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->insert(
			$this->scans_table,
			array(
				'status'     => 'pending',
				'settings'   => wp_json_encode( $settings ),
				'created_at' => wtsa_current_time(),
			),
			array( '%s', '%s', '%s' )
		);

		return $wpdb->insert_id;
	}

	/**
	 * Get a scan by ID.
	 *
	 * @param int $id Scan ID.
	 * @return array|null Scan data or null if not found.
	 */
	public function get_scan( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->scans_table} WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		if ( $row && ! empty( $row['settings'] ) ) {
			$row['settings'] = json_decode( $row['settings'], true );
		}

		return $row;
	}

	/**
	 * Update a scan.
	 *
	 * @param int   $id   Scan ID.
	 * @param array $data Data to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_scan( $id, $data ) {
		global $wpdb;

		$allowed = array(
			'status',
			'started_at',
			'completed_at',
			'total_urls',
			'scanned_urls',
			'issues_found',
			'settings',
			'error_message',
		);

		$update  = array();
		$formats = array();

		foreach ( $allowed as $field ) {
			if ( isset( $data[ $field ] ) ) {
				$value = $data[ $field ];

				if ( 'settings' === $field && is_array( $value ) ) {
					$value = wp_json_encode( $value );
				}

				$update[ $field ] = $value;
				$formats[]        = is_int( $value ) ? '%d' : '%s';
			}
		}

		if ( empty( $update ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->scans_table,
			$update,
			array( 'id' => $id ),
			$formats,
			array( '%d' )
		);
	}

	/**
	 * Get the latest scan.
	 *
	 * @return array|null Scan data or null if none found.
	 */
	public function get_latest_scan() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			"SELECT * FROM {$this->scans_table} ORDER BY id DESC LIMIT 1",
			ARRAY_A
		);

		if ( $row && ! empty( $row['settings'] ) ) {
			$row['settings'] = json_decode( $row['settings'], true );
		}

		return $row;
	}

	/**
	 * Get the latest completed scan.
	 *
	 * @return array|null Scan data or null if none found.
	 */
	public function get_latest_completed_scan() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			"SELECT * FROM {$this->scans_table} WHERE status = 'completed' ORDER BY id DESC LIMIT 1",
			ARRAY_A
		);

		if ( $row && ! empty( $row['settings'] ) ) {
			$row['settings'] = json_decode( $row['settings'], true );
		}

		return $row;
	}

	/**
	 * Get scans with pagination.
	 *
	 * @param array $args Query arguments.
	 * @return array Array with 'items', 'total', 'pages', 'page', 'per_page'.
	 */
	public function get_scans( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'per_page' => 20,
			'page'     => 1,
			'status'   => '',
			'orderby'  => 'id',
			'order'    => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		$where = '1=1';

		if ( ! empty( $args['status'] ) ) {
			$where .= $wpdb->prepare( ' AND status = %s', $args['status'] );
		}

		$orderby = sanitize_sql_orderby( "{$args['orderby']} {$args['order']}" );
		if ( ! $orderby ) {
			$orderby = 'id DESC';
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->scans_table} WHERE {$where} ORDER BY {$orderby} LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Decode settings JSON.
		foreach ( $items as &$item ) {
			if ( ! empty( $item['settings'] ) ) {
				$item['settings'] = json_decode( $item['settings'], true );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->scans_table} WHERE {$where}" );

		return array(
			'items'    => $items,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $args['per_page'] ),
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		);
	}

	/**
	 * Delete a scan and its issues.
	 *
	 * @param int $id Scan ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_scan( $id ) {
		global $wpdb;

		// Delete issues first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->delete( $this->issues_table, array( 'scan_id' => $id ), array( '%d' ) );

		// Clean up per-scan scanner state (failed URL tracking).
		delete_option( 'wtsa_failed_urls_' . $id );
		delete_transient( 'wtsa_failed_urls_' . $id );
		delete_transient( 'wtsa_problem_url_' . $id );

		// Per-scan checker state (3.2): the scanner has no end-of-scan hook, so
		// these carry state across batches and are keyed by scan ID. They expire
		// on their own, but a deleted scan should not leave them behind.
		delete_transient( 'wtsa_scan_failures_' . $id );
		delete_transient( 'wtsa_link_graph_' . $id );

		// Scanner state added in 3.3 (in-flight URL, resumable site-wide pass,
		// checker failures).
		delete_transient( 'wtsa_scan_inflight_' . $id );
		delete_transient( 'wtsa_sitewide_state_' . $id );
		delete_transient( 'wtsa_checker_failures_' . $id );

		// Checker state added in 3.3 that finalize() normally consumes; a
		// scan deleted (or cancelled) before finalize leaves it behind.
		self::delete_scan_checker_state( (int) $id );

		// Delete scan.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->delete( $this->scans_table, array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Delete the per-scan state checkers persist between batches (3.3).
	 *
	 * - meta: finalize state transient wtsa_meta_state_<scan>;
	 * - links: link-graph chunks wtsa_lgc_<scan>_<random> (options, autoload
	 *   off) and the internal-link status cache wtsa_intlink_cache when it
	 *   belongs to this scan.
	 *
	 * The cross-scan caches (wtsa_extlink_cache, theme-hygiene and email DNS
	 * transients, wtsa_last_* bookkeeping) are not scan data and stay; they
	 * expire on their own and uninstall.php removes them.
	 *
	 * @since 3.3.0
	 *
	 * @param int $id Scan ID.
	 * @return void
	 */
	private static function delete_scan_checker_state( $id ) {
		global $wpdb;

		delete_transient( 'wtsa_meta_state_' . $id );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$chunks = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'wtsa_lgc_' . $id . '_' ) . '%'
			)
		);

		foreach ( (array) $chunks as $chunk ) {
			delete_option( $chunk );
		}

		$status_cache = get_option( 'wtsa_intlink_cache', false );

		if ( is_array( $status_cache ) && isset( $status_cache['scan_id'] ) && (int) $status_cache['scan_id'] === $id ) {
			delete_option( 'wtsa_intlink_cache' );
		}
	}

	// =========================================================================
	// ISSUES CRUD
	// =========================================================================

	/**
	 * Save multiple issues (batch insert).
	 *
	 * Deduplication within a scan (an issue already stored is skipped):
	 *
	 * - page-specific issues: scan + URL + issue type;
	 * - site-wide issues (WTSA_Issue_Classifier::is_site_wide(), given the
	 *   issue itself): scan + issue type, whatever the URL;
	 * - in both cases, when the issue sets details['dedupe_key'], that key is
	 *   part of the identity too: two images with alt_is_filename on one page
	 *   are two issues, the same image reported twice is one.
	 *
	 * Per-issue overrides from create_issue() ('fix_type', 'severity') are
	 * already merged into the issue and are stored as given. 'fix_active'
	 * (set by WTSA_Scanner::filter_fixed_issues()) fills the fix_active
	 * column: the issue is still detected although a claiming fix is active.
	 *
	 * The ignore state carries over from earlier scans with the same identity
	 * (URL + type for page issues, type for site-wide ones, plus the dedupe
	 * key when there is one).
	 *
	 * @param int   $scan_id Scan ID.
	 * @param array $issues  Array of issue data.
	 * @return int Number of issues inserted.
	 */
	public function save_issues( $scan_id, $issues ) {
		global $wpdb;

		if ( empty( $issues ) ) {
			return 0;
		}

		$inserted = 0;
		$now      = wtsa_current_time();

		foreach ( $issues as $issue ) {
			if ( ! is_array( $issue ) || empty( $issue['issue_type'] ) || empty( $issue['url'] ) ) {
				continue;
			}

			$url_hash   = wtsa_url_hash( $issue['url'] );
			$issue_type = $issue['issue_type'];
			$details    = ( isset( $issue['details'] ) && is_array( $issue['details'] ) ) ? $issue['details'] : null;

			$dedupe_key = ( is_array( $details ) && isset( $details['dedupe_key'] ) && is_scalar( $details['dedupe_key'] ) && '' !== (string) $details['dedupe_key'] )
				? (string) $details['dedupe_key']
				: '';

			// A LIKE fragment that matches the key as wp_json_encode() wrote it.
			$key_like = '' !== $dedupe_key
				? '%' . $wpdb->esc_like( '"dedupe_key":' . wp_json_encode( $dedupe_key ) ) . '%'
				: '';

			$is_site_wide = WTSA_Issue_Classifier::is_site_wide( $issue_type, $issue );

			if ( $is_site_wide ) {
				// Site-wide: scan + type (+ key), the URL does not matter.
				if ( '' !== $key_like ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$this->issues_table} WHERE scan_id = %d AND issue_type = %s AND details LIKE %s LIMIT 1",
							$scan_id,
							$issue_type,
							$key_like
						)
					);
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
					$exists = $wpdb->get_var(
						$wpdb->prepare(
							"SELECT id FROM {$this->issues_table} WHERE scan_id = %d AND issue_type = %s LIMIT 1",
							$scan_id,
							$issue_type
						)
					);
				}
			} elseif ( '' !== $key_like ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$this->issues_table} WHERE scan_id = %d AND url_hash = %s AND issue_type = %s AND details LIKE %s LIMIT 1",
						$scan_id,
						$url_hash,
						$issue_type,
						$key_like
					)
				);
			} else {
				// For per-URL issues, check by scan_id + url_hash + issue_type.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$this->issues_table} WHERE scan_id = %d AND url_hash = %s AND issue_type = %s LIMIT 1",
						$scan_id,
						$url_hash,
						$issue_type
					)
				);
			}

			if ( $exists ) {
				// Skip duplicate.
				continue;
			}

			// Check if this issue was previously ignored (across ANY scan).
			// This preserves ignore status across scans.
			$ignore_sql    = $is_site_wide
				? "SELECT ignored FROM {$this->issues_table} WHERE issue_type = %s AND ignored = 1"
				: "SELECT ignored FROM {$this->issues_table} WHERE url_hash = %s AND issue_type = %s AND ignored = 1";
			$ignore_params = $is_site_wide ? array( $issue_type ) : array( $url_hash, $issue_type );

			if ( '' !== $key_like ) {
				$ignore_sql     .= ' AND details LIKE %s';
				$ignore_params[] = $key_like;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$previously_ignored = (int) $wpdb->get_var( $wpdb->prepare( $ignore_sql . ' LIMIT 1', $ignore_params ) );

			$fix_active = ! empty( $issue['fix_active'] ) || ( is_array( $details ) && ! empty( $details['fix_active'] ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->insert(
				$this->issues_table,
				array(
					'scan_id'     => $scan_id,
					'url'         => $issue['url'],
					'url_hash'    => $url_hash,
					'post_id'     => isset( $issue['post_id'] ) ? $issue['post_id'] : null,
					'checker'     => isset( $issue['checker'] ) ? $issue['checker'] : '',
					'issue_type'  => $issue_type,
					'severity'    => isset( $issue['severity'] ) ? $issue['severity'] : 'warning',
					'fix_type'    => isset( $issue['fix_type'] ) ? $issue['fix_type'] : 'guided',
					'title'       => isset( $issue['title'] ) ? $issue['title'] : $issue_type,
					'description' => isset( $issue['description'] ) ? $issue['description'] : '',
					'details'     => null !== $details ? wp_json_encode( $details ) : null,
					'ignored'     => $previously_ignored,
					'fix_active'  => $fix_active ? 1 : 0,
					'created_at'  => $now,
				),
				array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s' )
			);

			if ( $result ) {
				++$inserted;
			}
		}

		return $inserted;
	}

	/**
	 * Every stored issue of one type in one scan (for the collapse pass).
	 *
	 * @since 3.3.0
	 *
	 * @param int    $scan_id    Scan ID.
	 * @param string $issue_type Issue type.
	 * @param int    $limit      Safety cap on rows read.
	 * @return array Rows with details decoded.
	 */
	public function get_scan_issues_by_type( $scan_id, $issue_type, $limit = 20000 ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->issues_table} WHERE scan_id = %d AND issue_type = %s ORDER BY id ASC LIMIT %d",
				(int) $scan_id,
				$issue_type,
				(int) $limit
			),
			ARRAY_A
		);

		// Iterate $rows itself: a by-reference foreach over "(array) $rows"
		// walks a temporary copy, which left details undecoded (string or
		// NULL) and made the collapse pass throw on array_diff_key().
		$rows = is_array( $rows ) ? $rows : array();

		foreach ( $rows as &$row ) {
			$row['details'] = ! empty( $row['details'] ) ? json_decode( $row['details'], true ) : array();

			if ( ! is_array( $row['details'] ) ) {
				$row['details'] = array();
			}
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Delete issues by ID (for the collapse pass).
	 *
	 * @since 3.3.0
	 *
	 * @param int   $scan_id Scan ID (the IDs must belong to it).
	 * @param array $ids     Issue IDs.
	 * @return int Number of deleted rows.
	 */
	public function delete_issues( $scan_id, $ids ) {
		global $wpdb;

		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );

		if ( empty( $ids ) ) {
			return 0;
		}

		$deleted = 0;

		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"DELETE FROM {$this->issues_table} WHERE scan_id = %d AND id IN ({$placeholders})",
					array_merge( array( (int) $scan_id ), $chunk )
				)
			);

			if ( false !== $result ) {
				$deleted += (int) $result;
			}
		}

		return $deleted;
	}

	/**
	 * LIKE pattern for issues the scanner flagged site-wide.
	 *
	 * wp_json_encode() writes the flag as "site_wide":true.
	 *
	 * @return string
	 */
	private static function site_wide_like() {
		global $wpdb;

		return '%' . $wpdb->esc_like( '"site_wide":true' ) . '%';
	}

	/**
	 * Get issues with pagination and filters.
	 *
	 * @param array $args Query arguments.
	 * @return array Array with 'items', 'total', 'pages', 'page', 'per_page'.
	 */
	public function get_issues( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'scan_id'    => 0,
			'per_page'   => 50,
			'page'       => 1,
			'checker'    => '',
			'severity'   => '',
			'fix_type'   => '',
			'is_fixed'   => '',
			'ignored'    => '',
			'fix_active' => '', // '' = any, 0/1 = filter (3.3).
			'search'     => '',
			'orderby'    => 'severity',
			'order'      => 'ASC',
		);

		$args = wp_parse_args( $args, $defaults );

		$where = '1=1';

		if ( $args['scan_id'] ) {
			$where .= $wpdb->prepare( ' AND scan_id = %d', $args['scan_id'] );
		}

		if ( $args['checker'] ) {
			$where .= $wpdb->prepare( ' AND checker = %s', $args['checker'] );
		}

		if ( $args['severity'] ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
		}

		if ( $args['fix_type'] ) {
			$where .= $wpdb->prepare( ' AND fix_type = %s', $args['fix_type'] );
		}

		if ( '' !== $args['is_fixed'] ) {
			$where .= $wpdb->prepare( ' AND is_fixed = %d', (int) $args['is_fixed'] );
		}

		if ( '' !== $args['ignored'] ) {
			$where .= $wpdb->prepare( ' AND ignored = %d', (int) $args['ignored'] );
		}

		if ( '' !== $args['fix_active'] && null !== $args['fix_active'] ) {
			$where .= $wpdb->prepare( ' AND fix_active = %d', (int) $args['fix_active'] );
		}

		if ( $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND (url LIKE %s OR title LIKE %s)', $like, $like );
		}

		// Custom sort for severity.
		$orderby = $args['orderby'];
		if ( 'severity' === $orderby ) {
			if ( 'DESC' === $args['order'] ) {
				$orderby = "FIELD(severity, 'notice', 'warning', 'critical')";
			} else {
				$orderby = "FIELD(severity, 'critical', 'warning', 'notice')";
			}
		} else {
			$orderby = sanitize_sql_orderby( "{$orderby} {$args['order']}" );
			if ( ! $orderby ) {
				$orderby = 'id DESC';
			}
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->issues_table} WHERE {$where} ORDER BY {$orderby} LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Decode details JSON.
		foreach ( $items as &$item ) {
			if ( ! empty( $item['details'] ) ) {
				$item['details'] = json_decode( $item['details'], true );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->issues_table} WHERE {$where}" );

		return array(
			'items'    => $items,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $args['per_page'] ),
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		);
	}

	/**
	 * Get issues grouped by URL with pagination.
	 *
	 * @param array $args Query arguments.
	 * @return array Array with 'items' (grouped), 'total', 'pages', 'page', 'per_page'.
	 */
	public function get_issues_grouped( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'scan_id'  => 0,
			'per_page' => 20,
			'page'     => 1,
			'checker'  => '',
			'severity' => '',
			'search'   => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$where = '1=1';

		if ( $args['scan_id'] ) {
			$where .= $wpdb->prepare( ' AND scan_id = %d', $args['scan_id'] );
		}

		if ( $args['checker'] ) {
			$where .= $wpdb->prepare( ' AND checker = %s', $args['checker'] );
		}

		if ( $args['severity'] ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
		}

		if ( $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND (url LIKE %s OR title LIKE %s)', $like, $like );
		}

		// Exclude fixed and ignored issues.
		$where .= ' AND is_fixed = 0 AND ignored = 0';

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// Get unique URLs with issue counts and most severe issue.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$url_groups = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					url,
					url_hash,
					post_id,
					COUNT(*) as issue_count,
					SUM(CASE WHEN severity = 'critical' THEN 1 ELSE 0 END) as critical_count,
					SUM(CASE WHEN severity = 'warning' THEN 1 ELSE 0 END) as warning_count,
					SUM(CASE WHEN severity = 'notice' THEN 1 ELSE 0 END) as notice_count,
					MAX(CASE severity
						WHEN 'critical' THEN 3
						WHEN 'warning' THEN 2
						WHEN 'notice' THEN 1
						ELSE 0
					END) as max_severity_order
				FROM {$this->issues_table}
				WHERE {$where}
				GROUP BY url_hash
				ORDER BY max_severity_order DESC, issue_count DESC
				LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Get total count of unique URLs.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT url_hash) FROM {$this->issues_table} WHERE {$where}"
		);

		// For each URL group, get the issues.
		foreach ( $url_groups as &$group ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$group['issues'] = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->issues_table}
					WHERE {$where} AND url_hash = %s
					ORDER BY FIELD(severity, 'critical', 'warning', 'notice'), title ASC",
					$group['url_hash']
				),
				ARRAY_A
			);

			// Decode details JSON.
			foreach ( $group['issues'] as &$issue ) {
				if ( ! empty( $issue['details'] ) ) {
					$issue['details'] = json_decode( $issue['details'], true );
				}
			}

			// Get page title if we have post_id.
			if ( ! empty( $group['post_id'] ) ) {
				$group['title'] = get_the_title( $group['post_id'] );
			} else {
				// Try to get title from URL (home page, etc).
				$group['title'] = $this->get_url_title( $group['url'] );
			}
		}

		return array(
			'items'    => $url_groups,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $args['per_page'] ),
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		);
	}

	/**
	 * Get a title for a URL.
	 *
	 * @param string $url URL.
	 * @return string Title.
	 */
	private function get_url_title( $url ) {
		$home_url = home_url( '/' );

		if ( $url === $home_url || trailingslashit( $url ) === $home_url ) {
			return __( 'Homepage', 'technical-site-auditor' );
		}

		// Parse URL and return path as title.
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( $path && '/' !== $path ) {
			return trim( $path, '/' );
		}

		return $url;
	}

	/**
	 * Get issues grouped by issue type.
	 *
	 * Returns issues organized by type (e.g., "hsts_missing") with all affected URLs.
	 * Useful for site-wide issues that appear on multiple pages.
	 *
	 * @param array $args Query arguments.
	 * @return array Issues grouped by type.
	 */
	public function get_issues_by_type( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'scan_id'  => 0,
			'per_page' => 20,
			'page'     => 1,
			'checker'  => '',
			'severity' => '',
			'search'   => '',
			'is_fixed' => '',
			'ignored'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		$where = '1=1';

		if ( $args['scan_id'] ) {
			$where .= $wpdb->prepare( ' AND scan_id = %d', $args['scan_id'] );
		}

		if ( $args['checker'] ) {
			$where .= $wpdb->prepare( ' AND checker = %s', $args['checker'] );
		}

		if ( $args['severity'] ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
		}

		if ( $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND (issue_type LIKE %s OR title LIKE %s OR url LIKE %s)', $like, $like, $like );
		}

		// Handle status filters.
		if ( '' !== $args['is_fixed'] ) {
			$where .= $wpdb->prepare( ' AND is_fixed = %d', (int) $args['is_fixed'] );
		} elseif ( '' !== $args['ignored'] ) {
			$where .= $wpdb->prepare( ' AND ignored = %d', (int) $args['ignored'] );
		} else {
			// Default: exclude fixed and ignored issues.
			$where .= ' AND is_fixed = 0 AND ignored = 0';
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// Get unique issue types with counts and severity.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$type_groups = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					issue_type,
					checker,
					title,
					severity,
					fix_type,
					COUNT(*) as url_count,
					COUNT(DISTINCT url_hash) as unique_urls,
					MIN(id) as sample_id,
					MAX(CASE severity
						WHEN 'critical' THEN 3
						WHEN 'warning' THEN 2
						WHEN 'notice' THEN 1
						ELSE 0
					END) as severity_order
				FROM {$this->issues_table}
				WHERE {$where}
				GROUP BY issue_type, checker, severity, fix_type
				ORDER BY severity_order DESC, url_count DESC
				LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Get total count of unique issue types.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT issue_type) FROM {$this->issues_table} WHERE {$where}"
		);

		// For each type group, get some sample URLs (limited to 10).
		foreach ( $type_groups as &$group ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$group['affected_urls'] = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, url, post_id
					FROM {$this->issues_table}
					WHERE {$where} AND issue_type = %s
					GROUP BY url_hash
					ORDER BY url ASC
					LIMIT 10",
					$group['issue_type']
				),
				ARRAY_A
			);

			// Get all issue IDs for bulk operations.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$group['issue_ids'] = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT id FROM {$this->issues_table}
					WHERE {$where} AND issue_type = %s",
					$group['issue_type']
				)
			);

			// Get a sample issue for details.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$sample = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT details FROM {$this->issues_table} WHERE id = %d",
					$group['sample_id']
				),
				ARRAY_A
			);

			if ( $sample && ! empty( $sample['details'] ) ) {
				$group['details'] = json_decode( $sample['details'], true );
			} else {
				$group['details'] = array();
			}
		}

		return array(
			'items'    => $type_groups,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $args['per_page'] ),
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		);
	}

	/**
	 * Get site-wide issues (deduplicated by issue type).
	 *
	 * @param int $scan_id Scan ID.
	 * @param array $args Additional query args.
	 * @return array Site-wide issues.
	 */
	public function get_site_wide_issues( $scan_id, $args = array() ) {
		global $wpdb;

		$site_wide_types = WTSA_Issue_Classifier::get_site_wide_types();

		if ( empty( $site_wide_types ) ) {
			return array();
		}

		// Build WHERE clause and matching parameter list in lockstep so
		// placeholders and arguments always line up in a single prepare().
		$placeholders = implode( ',', array_fill( 0, count( $site_wide_types ), '%s' ) );

		// Type-level site-wide slugs, plus single issues the scanner flagged
		// site-wide (check_site_wide() output at home_url() and collapsed
		// template facts carry details "site_wide":true).
		$where  = "scan_id = %d AND ( issue_type IN ({$placeholders}) OR details LIKE %s )";
		$params = array_merge( array( (int) $scan_id ), array_values( $site_wide_types ), array( self::site_wide_like() ) );

		// Handle status filters.
		if ( isset( $args['is_fixed'] ) && '' !== $args['is_fixed'] ) {
			$where   .= ' AND is_fixed = %d';
			$params[] = (int) $args['is_fixed'];
		} elseif ( isset( $args['ignored'] ) && '' !== $args['ignored'] ) {
			$where   .= ' AND ignored = %d';
			$params[] = (int) $args['ignored'];
		} else {
			$where .= ' AND is_fixed = 0 AND ignored = 0';
		}

		if ( isset( $args['fix_active'] ) && '' !== $args['fix_active'] && null !== $args['fix_active'] ) {
			$where   .= ' AND fix_active = %d';
			$params[] = (int) $args['fix_active'];
		}

		// Add filters.
		if ( ! empty( $args['checker'] ) ) {
			$where   .= ' AND checker = %s';
			$params[] = $args['checker'];
		}
		if ( ! empty( $args['severity'] ) ) {
			$where   .= ' AND severity = %s';
			$params[] = $args['severity'];
		}
		if ( ! empty( $args['search'] ) ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where   .= ' AND (url LIKE %s OR title LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		// Get unique site-wide issues (one per type).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$issues = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					MIN(id) as id,
					issue_type,
					checker,
					title,
					description,
					severity,
					fix_type,
					details,
					COUNT(*) as occurrence_count,
					GROUP_CONCAT(DISTINCT id) as all_ids
				FROM {$this->issues_table}
				WHERE {$where}
				GROUP BY issue_type, checker, title, severity, fix_type
				ORDER BY FIELD(severity, 'critical', 'warning', 'notice'), title ASC",
				$params
			),
			ARRAY_A
		);

		// Decode details and parse all_ids.
		foreach ( $issues as &$issue ) {
			if ( ! empty( $issue['details'] ) ) {
				$issue['details'] = json_decode( $issue['details'], true );
			}
			$issue['all_ids'] = ! empty( $issue['all_ids'] ) ? explode( ',', $issue['all_ids'] ) : array();
			$issue['is_site_wide'] = true;
		}

		return $issues;
	}

	/**
	 * Get page-specific issues grouped by URL.
	 *
	 * Excludes site-wide issues.
	 *
	 * @param array $args Query arguments.
	 * @return array Same structure as get_issues_grouped().
	 */
	public function get_page_specific_issues( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'scan_id'  => 0,
			'per_page' => 20,
			'page'     => 1,
			'checker'  => '',
			'severity' => '',
			'search'   => '',
			'is_fixed' => '',
			'ignored'  => '',
		);

		$args = wp_parse_args( $args, $defaults );

		// Get site-wide types to exclude.
		$site_wide_types = WTSA_Issue_Classifier::get_site_wide_types();

		$where = '1=1';

		if ( $args['scan_id'] ) {
			$where .= $wpdb->prepare( ' AND scan_id = %d', $args['scan_id'] );
		}

		if ( $args['checker'] ) {
			$where .= $wpdb->prepare( ' AND checker = %s', $args['checker'] );
		}

		if ( $args['severity'] ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
		}

		if ( $args['search'] ) {
			$like   = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where .= $wpdb->prepare( ' AND (url LIKE %s OR title LIKE %s)', $like, $like );
		}

		// Exclude site-wide issues (type-level, and single issues the scanner
		// flagged site-wide - see get_site_wide_issues()).
		if ( ! empty( $site_wide_types ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $site_wide_types ), '%s' ) );
			$where .= $wpdb->prepare( " AND issue_type NOT IN ({$placeholders})", ...$site_wide_types );
		}

		$where .= $wpdb->prepare( ' AND ( details IS NULL OR details NOT LIKE %s )', self::site_wide_like() );

		if ( isset( $args['fix_active'] ) && '' !== $args['fix_active'] && null !== $args['fix_active'] ) {
			$where .= $wpdb->prepare( ' AND fix_active = %d', (int) $args['fix_active'] );
		}

		// Handle status filters.
		if ( '' !== $args['is_fixed'] ) {
			$where .= $wpdb->prepare( ' AND is_fixed = %d', (int) $args['is_fixed'] );
		} elseif ( '' !== $args['ignored'] ) {
			$where .= $wpdb->prepare( ' AND ignored = %d', (int) $args['ignored'] );
		} else {
			// Default: exclude fixed and ignored issues.
			$where .= ' AND is_fixed = 0 AND ignored = 0';
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// Get unique URLs with issue counts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$url_groups = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					url,
					url_hash,
					post_id,
					COUNT(*) as issue_count,
					SUM(CASE WHEN severity = 'critical' THEN 1 ELSE 0 END) as critical_count,
					SUM(CASE WHEN severity = 'warning' THEN 1 ELSE 0 END) as warning_count,
					SUM(CASE WHEN severity = 'notice' THEN 1 ELSE 0 END) as notice_count,
					MAX(CASE severity
						WHEN 'critical' THEN 3
						WHEN 'warning' THEN 2
						WHEN 'notice' THEN 1
						ELSE 0
					END) as max_severity_order
				FROM {$this->issues_table}
				WHERE {$where}
				GROUP BY url_hash
				ORDER BY max_severity_order DESC, issue_count DESC
				LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Get total count.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(DISTINCT url_hash) FROM {$this->issues_table} WHERE {$where}"
		);

		// For each URL group, get the issues.
		foreach ( $url_groups as &$group ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$group['issues'] = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$this->issues_table}
					WHERE {$where} AND url_hash = %s
					ORDER BY FIELD(severity, 'critical', 'warning', 'notice'), title ASC",
					$group['url_hash']
				),
				ARRAY_A
			);

			// Decode details JSON.
			foreach ( $group['issues'] as &$issue ) {
				if ( ! empty( $issue['details'] ) ) {
					$issue['details'] = json_decode( $issue['details'], true );
				}
				$issue['is_site_wide'] = false;
			}

			// Get page title.
			if ( ! empty( $group['post_id'] ) ) {
				$group['title'] = get_the_title( $group['post_id'] );
			} else {
				$group['title'] = $this->get_url_title( $group['url'] );
			}
		}

		return array(
			'items'    => $url_groups,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $args['per_page'] ),
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		);
	}

	/**
	 * Mark multiple issues as fixed.
	 *
	 * @param array $ids Issue IDs.
	 * @return int Number of issues marked.
	 */
	public function mark_fixed_bulk( $ids ) {
		global $wpdb;

		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return 0;
		}

		$ids        = array_map( 'absint', $ids );
		$ids_string = implode( ',', $ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->query(
			"UPDATE {$this->issues_table}
			SET is_fixed = 1, fixed_at = NOW()
			WHERE id IN ({$ids_string})"
		);
	}

	/**
	 * Mark multiple issues as ignored.
	 *
	 * @param array $ids Issue IDs.
	 * @return int Number of issues marked.
	 */
	public function mark_ignored_bulk( $ids ) {
		global $wpdb;

		if ( empty( $ids ) || ! is_array( $ids ) ) {
			return 0;
		}

		$ids        = array_map( 'absint', $ids );
		$ids_string = implode( ',', $ids );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->query(
			"UPDATE {$this->issues_table}
			SET ignored = 1
			WHERE id IN ({$ids_string})"
		);
	}

	/**
	 * Get issue by ID.
	 *
	 * @param int $id Issue ID.
	 * @return array|null Issue data or null if not found.
	 */
	public function get_issue( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->issues_table} WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		if ( $row && ! empty( $row['details'] ) ) {
			$row['details'] = json_decode( $row['details'], true );
		}

		return $row;
	}

	/**
	 * Mark issue as fixed.
	 *
	 * @param int $id Issue ID.
	 * @return bool True on success, false on failure.
	 */
	public function mark_fixed( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->issues_table,
			array(
				'is_fixed' => 1,
				'fixed_at' => wtsa_current_time(),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Refresh a stored issue with a fresh detection of the same issue.
	 *
	 * Used by WTSA_Scanner::rescan_url(): when a re-check finds the issue
	 * again, its details, severity, fix type, description and fix_active flag
	 * are brought up to date so the row does not show stale counts or URLs.
	 * Ignore/resolved state and created_at are left alone.
	 *
	 * @since 3.3.0
	 *
	 * @param int   $id    Issue ID.
	 * @param array $issue Fresh issue array (as produced by the checkers).
	 * @return bool True on success.
	 */
	public function refresh_issue( $id, $issue ) {
		global $wpdb;

		$details    = isset( $issue['details'] ) && is_array( $issue['details'] ) ? $issue['details'] : null;
		$fix_active = ! empty( $issue['fix_active'] ) || ( is_array( $details ) && ! empty( $details['fix_active'] ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->issues_table,
			array(
				'severity'    => isset( $issue['severity'] ) ? $issue['severity'] : 'warning',
				'fix_type'    => isset( $issue['fix_type'] ) ? $issue['fix_type'] : 'guided',
				'title'       => isset( $issue['title'] ) ? $issue['title'] : '',
				'description' => isset( $issue['description'] ) ? $issue['description'] : '',
				'details'     => null !== $details ? wp_json_encode( $details ) : null,
				'fix_active'  => $fix_active ? 1 : 0,
			),
			array( 'id' => (int) $id ),
			array( '%s', '%s', '%s', '%s', '%s', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Mark issue as unfixed.
	 *
	 * @param int $id Issue ID.
	 * @return bool True on success, false on failure.
	 */
	public function mark_unfixed( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->issues_table,
			array(
				'is_fixed' => 0,
				'fixed_at' => null,
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Mark issue as ignored.
	 *
	 * @param int $id Issue ID.
	 * @return bool True on success, false on failure.
	 */
	public function mark_ignored( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->issues_table,
			array( 'ignored' => 1 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Mark issue as not ignored.
	 *
	 * @param int $id Issue ID.
	 * @return bool True on success, false on failure.
	 */
	public function mark_unignored( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare( "SELECT url_hash, issue_type, details FROM {$this->issues_table} WHERE id = %d", $id ),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$done = false !== $wpdb->update(
			$this->issues_table,
			array( 'ignored' => 0 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);

		// save_issues() inherits ignored=1 from ANY older row with the same
		// key, so the older copies must be cleared too or the next scan
		// would bring the issue back as ignored.
		if ( $done && $row ) {
			$details    = is_string( $row['details'] ) ? json_decode( $row['details'], true ) : null;
			$dedupe_key = ( is_array( $details ) && isset( $details['dedupe_key'] ) && is_scalar( $details['dedupe_key'] ) && '' !== (string) $details['dedupe_key'] )
				? (string) $details['dedupe_key']
				: '';
			$site_wide  = class_exists( 'WTSA_Issue_Classifier' )
				&& WTSA_Issue_Classifier::is_site_wide( $row['issue_type'], array( 'issue_type' => $row['issue_type'], 'details' => is_array( $details ) ? $details : array() ) );

			$sql    = $site_wide
				? "UPDATE {$this->issues_table} SET ignored = 0 WHERE issue_type = %s AND ignored = 1"
				: "UPDATE {$this->issues_table} SET ignored = 0 WHERE url_hash = %s AND issue_type = %s AND ignored = 1";
			$params = $site_wide ? array( $row['issue_type'] ) : array( $row['url_hash'], $row['issue_type'] );

			if ( '' !== $dedupe_key ) {
				$sql     .= ' AND details LIKE %s';
				$params[] = '%' . $wpdb->esc_like( '"dedupe_key":' . wp_json_encode( $dedupe_key ) ) . '%';
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( $wpdb->prepare( $sql, $params ) );
		}

		return $done;
	}

	/**
	 * Get counts of ignored and fixed issues for a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Array with 'ignored', 'fixed' counts.
	 */
	public function get_dismissed_counts( $scan_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$ignored = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->issues_table} WHERE scan_id = %d AND ignored = 1",
				$scan_id
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$fixed = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->issues_table} WHERE scan_id = %d AND is_fixed = 1",
				$scan_id
			)
		);

		return array(
			'ignored' => $ignored,
			'fixed'   => $fixed,
		);
	}

	/**
	 * Unignore all issues matching a certain issue type (across all scans).
	 * This is useful for restoring previously ignored issue types.
	 *
	 * @param string $issue_type Issue type slug.
	 * @return int Number of issues unignored.
	 */
	public function unignore_issue_type( $issue_type ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$this->issues_table} SET ignored = 0 WHERE issue_type = %s AND ignored = 1",
				$issue_type
			)
		);
	}

	/**
	 * Get issue counts by severity for a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Array with 'critical', 'warning', 'notice', 'total'.
	 */
	public function get_issue_counts( $scan_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT severity, COUNT(*) as count
				FROM {$this->issues_table}
				WHERE scan_id = %d AND is_fixed = 0 AND ignored = 0
				GROUP BY severity",
				$scan_id
			),
			ARRAY_A
		);

		$counts = array(
			'critical' => 0,
			'warning'  => 0,
			'notice'   => 0,
			'total'    => 0,
		);

		foreach ( $results as $row ) {
			$counts[ $row['severity'] ] = (int) $row['count'];
			$counts['total']           += (int) $row['count'];
		}

		return $counts;
	}

	/**
	 * Get issue counts by checker for a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Array with checker slugs as keys and counts as values.
	 */
	public function get_issue_counts_by_checker( $scan_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT checker, COUNT(*) as count
				FROM {$this->issues_table}
				WHERE scan_id = %d AND is_fixed = 0 AND ignored = 0
				GROUP BY checker",
				$scan_id
			),
			ARRAY_A
		);

		$counts = array();

		foreach ( $results as $row ) {
			$counts[ $row['checker'] ] = (int) $row['count'];
		}

		return $counts;
	}

	/**
	 * Get all unique issue types found in a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array Array of issue types with their type slug.
	 */
	public function get_all_issue_types( $scan_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT issue_type
				FROM {$this->issues_table}
				WHERE scan_id = %d AND is_fixed = 0 AND ignored = 0",
				$scan_id
			),
			ARRAY_A
		);

		return $results ?: array();
	}

	/**
	 * Get issues for a specific URL.
	 *
	 * @param int    $scan_id Scan ID.
	 * @param string $url     URL to get issues for.
	 * @return array Array of issues.
	 */
	public function get_issues_for_url( $scan_id, $url ) {
		global $wpdb;

		$url_hash = wtsa_url_hash( $url );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->issues_table} WHERE scan_id = %d AND url_hash = %s ORDER BY severity",
				$scan_id,
				$url_hash
			),
			ARRAY_A
		);

		// Decode details JSON.
		foreach ( $items as &$item ) {
			if ( ! empty( $item['details'] ) ) {
				$item['details'] = json_decode( $item['details'], true );
			}
		}

		return $items;
	}

	// NOTE: The old BACKUPS CRUD methods (create_backup, get_backup,
	// get_active_backups, mark_backup_reverted, cleanup_expired_backups)
	// were removed: they referenced columns that do not exist in the
	// wtsa_backups schema and had zero callers. Fix backups are managed by
	// WTSA_Backup_Manager.

	// =========================================================================
	// FULL BACKUPS CRUD (Site/Database/Theme/Plugin backups)
	// =========================================================================

	/**
	 * Create a full backup record.
	 *
	 * @param array $data Backup data.
	 * @return int Backup ID.
	 */
	public function create_full_backup( $data ) {
		global $wpdb;

		$defaults = array(
			'backup_type'      => 'database',
			'status'           => 'pending',
			'file_path'        => null,
			'file_size'        => 0,
			'chunks_total'     => 0,
			'chunks_completed' => 0,
			'error_message'    => null,
			'download_token'   => null,
		);

		$data = wp_parse_args( $data, $defaults );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->insert(
			$this->full_backups_table,
			array(
				'backup_type'      => $data['backup_type'],
				'status'           => $data['status'],
				'file_path'        => $data['file_path'],
				'file_size'        => $data['file_size'],
				'chunks_total'     => $data['chunks_total'],
				'chunks_completed' => $data['chunks_completed'],
				'error_message'    => $data['error_message'],
				'download_token'   => $data['download_token'],
				'created_at'       => wtsa_current_time(),
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s' )
		);

		return $wpdb->insert_id;
	}

	/**
	 * Get a full backup by ID.
	 *
	 * @param int $id Backup ID.
	 * @return array|null Backup data or null if not found.
	 */
	public function get_full_backup( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->full_backups_table} WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		if ( $row && ! empty( $row['skipped_files'] ) ) {
			$row['skipped_files'] = json_decode( $row['skipped_files'], true );
		}

		return $row;
	}

	/**
	 * Get a full backup by download token.
	 *
	 * @param string $token Download token.
	 * @return array|null Backup data or null if not found.
	 */
	public function get_full_backup_by_token( $token ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->full_backups_table} WHERE download_token = %s AND status = 'completed'",
				$token
			),
			ARRAY_A
		);
	}

	/**
	 * Update a full backup.
	 *
	 * @param int   $id   Backup ID.
	 * @param array $data Data to update.
	 * @return bool True on success, false on failure.
	 */
	public function update_full_backup( $id, $data ) {
		global $wpdb;

		$allowed = array(
			'status',
			'file_path',
			'file_size',
			'chunks_total',
			'chunks_completed',
			'error_message',
			'skipped_files',
			'completed_at',
			'download_token',
		);

		$update  = array();
		$formats = array();

		foreach ( $allowed as $field ) {
			if ( array_key_exists( $field, $data ) ) {
				$value = $data[ $field ];

				// JSON encode skipped_files if it's an array.
				if ( 'skipped_files' === $field && is_array( $value ) ) {
					$value = wp_json_encode( $value );
				}

				$update[ $field ] = $value;

				if ( in_array( $field, array( 'file_size', 'chunks_total', 'chunks_completed' ), true ) ) {
					$formats[] = '%d';
				} else {
					$formats[] = '%s';
				}
			}
		}

		if ( empty( $update ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->full_backups_table,
			$update,
			array( 'id' => $id ),
			$formats,
			array( '%d' )
		);
	}

	/**
	 * Get all full backups.
	 *
	 * @param array $args Query arguments.
	 * @return array Array with 'items', 'total'.
	 */
	public function get_full_backups( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'backup_type' => '',
			'status'      => '',
			'per_page'    => 50,
			'page'        => 1,
			'orderby'     => 'created_at',
			'order'       => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		$where = '1=1';

		if ( ! empty( $args['backup_type'] ) ) {
			$where .= $wpdb->prepare( ' AND backup_type = %s', $args['backup_type'] );
		}

		if ( ! empty( $args['status'] ) ) {
			$where .= $wpdb->prepare( ' AND status = %s', $args['status'] );
		}

		$orderby = sanitize_sql_orderby( "{$args['orderby']} {$args['order']}" );
		if ( ! $orderby ) {
			$orderby = 'created_at DESC';
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->full_backups_table} WHERE {$where} ORDER BY {$orderby} LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Decode skipped_files JSON.
		foreach ( $items as &$item ) {
			if ( ! empty( $item['skipped_files'] ) ) {
				$item['skipped_files'] = json_decode( $item['skipped_files'], true );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->full_backups_table} WHERE {$where}" );

		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Delete a full backup record.
	 *
	 * @param int $id Backup ID.
	 * @return bool True on success, false on failure.
	 */
	public function delete_full_backup( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->delete(
			$this->full_backups_table,
			array( 'id' => $id ),
			array( '%d' )
		);
	}

	/**
	 * Delete old full backups.
	 *
	 * @param int $max_age_days Max age in days.
	 * @return int Number of backups deleted.
	 */
	public function cleanup_old_full_backups( $max_age_days = 30 ) {
		global $wpdb;

		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$max_age_days} days" ) );

		// Fetch old records first so backup files can be removed as well.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$old_backups = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, file_path FROM {$this->full_backups_table} WHERE created_at < %s",
				$cutoff
			),
			ARRAY_A
		);

		if ( empty( $old_backups ) ) {
			return 0;
		}

		foreach ( $old_backups as $backup ) {
			// file_path is a file name inside wp-content/tsa-backups.
			$path = ! empty( $backup['file_path'] ) ? WP_CONTENT_DIR . '/tsa-backups/' . basename( (string) $backup['file_path'] ) : '';
			if ( '' !== $path && is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->full_backups_table} WHERE created_at < %s",
				$cutoff
			)
		);

		return (int) $deleted;
	}
}
