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
	 * Table name.
	 *
	 * @var string
	 */
	private $table;

	/**
	 * Constructor.
	 */
	public function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'wtsa_backups';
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
	 * @param string $action Fix action slug.
	 * @return array|null Backup data or null.
	 */
	public function get_active_fix( $action ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table} WHERE fix_action = %s AND is_active = 1 LIMIT 1",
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
	 * Cleanup old expired backups.
	 *
	 * @return int Number of deleted records.
	 */
	public function cleanup_expired() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table} WHERE expires_at < %s AND is_active = 0",
				current_time( 'mysql' )
			)
		);
	}
}
