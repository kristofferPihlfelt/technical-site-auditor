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
	 * Called on plugin activation and upgrade.
	 *
	 * @return void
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
			created_at DATETIME NOT NULL,
			PRIMARY KEY (id),
			KEY scan_id (scan_id),
			KEY url_hash (url_hash),
			KEY post_id (post_id),
			KEY checker (checker),
			KEY issue_type (issue_type),
			KEY severity (severity),
			KEY is_fixed (is_fixed)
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

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		foreach ( $sql as $query ) {
			dbDelta( $query );
		}

		update_option( 'wtsa_db_version', WTSA_DB_VERSION );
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
			$wpdb->prefix . 'wtsa_full_backups',
			$wpdb->prefix . 'wtsa_applied_fixes',
			$wpdb->prefix . 'wtsa_redirects',
			$wpdb->prefix . 'wtsa_meta',
		);

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}

		delete_option( 'wtsa_db_version' );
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

		// Delete scan.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->delete( $this->scans_table, array( 'id' => $id ), array( '%d' ) );
	}

	// =========================================================================
	// ISSUES CRUD
	// =========================================================================

	/**
	 * Save multiple issues (batch insert).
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
			$url_hash   = wtsa_url_hash( $issue['url'] );
			$issue_type = $issue['issue_type'];

			// For site-wide issues, only check by scan_id + issue_type (ignore URL).
			// This prevents duplicates when the same issue is reported for multiple URLs.
			$is_site_wide = WTSA_Issue_Classifier::is_site_wide( $issue_type );

			if ( $is_site_wide ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						"SELECT id FROM {$this->issues_table} WHERE scan_id = %d AND issue_type = %s LIMIT 1",
						$scan_id,
						$issue_type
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
			$previously_ignored = 0;
			if ( $is_site_wide ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$previously_ignored = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT ignored FROM {$this->issues_table} WHERE issue_type = %s AND ignored = 1 LIMIT 1",
						$issue_type
					)
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
				$previously_ignored = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT ignored FROM {$this->issues_table} WHERE url_hash = %s AND issue_type = %s AND ignored = 1 LIMIT 1",
						$url_hash,
						$issue_type
					)
				);
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->insert(
				$this->issues_table,
				array(
					'scan_id'     => $scan_id,
					'url'         => $issue['url'],
					'url_hash'    => $url_hash,
					'post_id'     => isset( $issue['post_id'] ) ? $issue['post_id'] : null,
					'checker'     => $issue['checker'],
					'issue_type'  => $issue_type,
					'severity'    => $issue['severity'],
					'fix_type'    => $issue['fix_type'],
					'title'       => $issue['title'],
					'description' => isset( $issue['description'] ) ? $issue['description'] : '',
					'details'     => isset( $issue['details'] ) ? wp_json_encode( $issue['details'] ) : null,
					'ignored'     => $previously_ignored,
					'created_at'  => $now,
				),
				array( '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' )
			);

			if ( $result ) {
				++$inserted;
			}
		}

		return $inserted;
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

		$placeholders = implode( ',', array_fill( 0, count( $site_wide_types ), '%s' ) );

		$where = $wpdb->prepare( "scan_id = %d", $scan_id );
		$where .= " AND issue_type IN ({$placeholders})";

		// Handle status filters.
		if ( isset( $args['is_fixed'] ) && '' !== $args['is_fixed'] ) {
			$where .= $wpdb->prepare( ' AND is_fixed = %d', (int) $args['is_fixed'] );
		} elseif ( isset( $args['ignored'] ) && '' !== $args['ignored'] ) {
			$where .= $wpdb->prepare( ' AND ignored = %d', (int) $args['ignored'] );
		} else {
			$where .= ' AND is_fixed = 0 AND ignored = 0';
		}

		// Add filters.
		if ( ! empty( $args['checker'] ) ) {
			$where .= $wpdb->prepare( ' AND checker = %s', $args['checker'] );
		}
		if ( ! empty( $args['severity'] ) ) {
			$where .= $wpdb->prepare( ' AND severity = %s', $args['severity'] );
		}

		// Build query with placeholders.
		$query_args = array_merge( array( $scan_id ), $site_wide_types );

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
				...$query_args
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

		// Exclude site-wide issues.
		if ( ! empty( $site_wide_types ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $site_wide_types ), '%s' ) );
			$where .= $wpdb->prepare( " AND issue_type NOT IN ({$placeholders})", ...$site_wide_types );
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
		return false !== $wpdb->update(
			$this->issues_table,
			array( 'ignored' => 0 ),
			array( 'id' => $id ),
			array( '%d' ),
			array( '%d' )
		);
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

	// =========================================================================
	// BACKUPS CRUD
	// =========================================================================

	/**
	 * Create a backup record.
	 *
	 * @param array $data Backup data.
	 * @return int Backup ID.
	 */
	public function create_backup( $data ) {
		global $wpdb;

		$defaults = array(
			'issue_id'     => null,
			'fixer'        => '',
			'backup_type'  => 'option',
			'backup_key'   => '',
			'backup_value' => '',
			'expires_at'   => null,
		);

		$data = wp_parse_args( $data, $defaults );

		// Set default expiration (90 days).
		if ( empty( $data['expires_at'] ) ) {
			$data['expires_at'] = gmdate( 'Y-m-d H:i:s', strtotime( '+90 days' ) );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$wpdb->insert(
			$this->backups_table,
			array(
				'issue_id'     => $data['issue_id'],
				'fixer'        => $data['fixer'],
				'backup_type'  => $data['backup_type'],
				'backup_key'   => $data['backup_key'],
				'backup_value' => maybe_serialize( $data['backup_value'] ),
				'expires_at'   => $data['expires_at'],
				'created_at'   => wtsa_current_time(),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return $wpdb->insert_id;
	}

	/**
	 * Get a backup by ID.
	 *
	 * @param int $id Backup ID.
	 * @return array|null Backup data or null if not found.
	 */
	public function get_backup( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->backups_table} WHERE id = %d",
				$id
			),
			ARRAY_A
		);

		if ( $row && ! empty( $row['backup_value'] ) ) {
			$row['backup_value'] = maybe_unserialize( $row['backup_value'] );
		}

		return $row;
	}

	/**
	 * Get active (non-reverted) backups.
	 *
	 * @param array $args Query arguments.
	 * @return array Array of backups.
	 */
	public function get_active_backups( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'fixer'    => '',
			'per_page' => 50,
			'page'     => 1,
		);

		$args = wp_parse_args( $args, $defaults );

		$where = 'is_reverted = 0';

		if ( ! empty( $args['fixer'] ) ) {
			$where .= $wpdb->prepare( ' AND fixer = %s', $args['fixer'] );
		}

		$offset = ( $args['page'] - 1 ) * $args['per_page'];

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->backups_table} WHERE {$where} ORDER BY created_at DESC LIMIT %d OFFSET %d",
				$args['per_page'],
				$offset
			),
			ARRAY_A
		);

		// Unserialize backup values.
		foreach ( $items as &$item ) {
			if ( ! empty( $item['backup_value'] ) ) {
				$item['backup_value'] = maybe_unserialize( $item['backup_value'] );
			}
		}

		return $items;
	}

	/**
	 * Mark backup as reverted.
	 *
	 * @param int $id Backup ID.
	 * @return bool True on success, false on failure.
	 */
	public function mark_backup_reverted( $id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		return false !== $wpdb->update(
			$this->backups_table,
			array(
				'is_reverted' => 1,
				'reverted_at' => wtsa_current_time(),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Delete expired backups.
	 *
	 * @return int Number of backups deleted.
	 */
	public function cleanup_expired_backups() {
		global $wpdb;

		$now = wtsa_current_time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->backups_table} WHERE expires_at IS NOT NULL AND expires_at < %s",
				$now
			)
		);

		return (int) $deleted;
	}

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
