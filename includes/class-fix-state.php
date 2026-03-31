<?php
/**
 * Fix State - Tracks all applied fixes and their state.
 *
 * This is the single source of truth for:
 * - Which fixes have been applied
 * - Which fixes failed
 * - Which fixes have been reverted
 * - Backup data for reverting
 *
 * @package WTSA
 * @since 2.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fix_State class.
 *
 * Manages the state of all applied fixes in the database.
 */
class WTSA_Fix_State {

	/**
	 * Singleton instance.
	 *
	 * @var WTSA_Fix_State
	 */
	private static $instance = null;

	/**
	 * Database table name.
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Status constants.
	 */
	const STATUS_APPLIED  = 'applied';
	const STATUS_FAILED   = 'failed';
	const STATUS_REVERTED = 'reverted';

	/**
	 * Get singleton instance.
	 *
	 * @return WTSA_Fix_State
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		global $wpdb;
		$this->table_name = $wpdb->prefix . 'wtsa_applied_fixes';
	}

	/**
	 * Create the database table.
	 *
	 * Should be called on plugin activation.
	 */
	public function create_table() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$this->table_name} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			fixer_slug varchar(100) NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'applied',
			applied_at datetime NOT NULL,
			reverted_at datetime DEFAULT NULL,
			applied_by bigint(20) unsigned DEFAULT NULL,
			backup_data longtext,
			error_message text,
			issues_fixed text,
			metadata text,
			PRIMARY KEY (id),
			UNIQUE KEY fixer_slug (fixer_slug),
			KEY status (status),
			KEY applied_at (applied_at)
		) $charset_collate;";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Record that a fix was applied.
	 *
	 * @param string $fixer_slug  Fixer action slug.
	 * @param array  $backup_data Data needed to revert the fix.
	 * @param array  $issues_fixed Array of issue IDs that were fixed.
	 * @param array  $metadata    Additional metadata.
	 * @return int|false Insert ID on success, false on failure.
	 */
	public function record_applied( $fixer_slug, $backup_data = array(), $issues_fixed = array(), $metadata = array() ) {
		global $wpdb;

		// Check if already exists.
		$existing = $this->get_fix( $fixer_slug );

		$data = array(
			'fixer_slug'   => $fixer_slug,
			'status'       => self::STATUS_APPLIED,
			'applied_at'   => current_time( 'mysql' ),
			'reverted_at'  => null,
			'applied_by'   => get_current_user_id(),
			'backup_data'  => wp_json_encode( $backup_data ),
			'error_message' => null,
			'issues_fixed' => wp_json_encode( $issues_fixed ),
			'metadata'     => wp_json_encode( $metadata ),
		);

		if ( $existing ) {
			// Update existing record.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->update(
				$this->table_name,
				$data,
				array( 'fixer_slug' => $fixer_slug ),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' ),
				array( '%s' )
			);

			return $result !== false ? $existing->id : false;
		}

		// Insert new record.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->insert(
			$this->table_name,
			$data,
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Record that a fix failed.
	 *
	 * @param string $fixer_slug    Fixer action slug.
	 * @param string $error_message Error details.
	 * @param array  $metadata      Additional metadata.
	 * @return int|false
	 */
	public function record_failed( $fixer_slug, $error_message, $metadata = array() ) {
		global $wpdb;

		$existing = $this->get_fix( $fixer_slug );

		$data = array(
			'fixer_slug'    => $fixer_slug,
			'status'        => self::STATUS_FAILED,
			'applied_at'    => current_time( 'mysql' ),
			'applied_by'    => get_current_user_id(),
			'error_message' => $error_message,
			'metadata'      => wp_json_encode( $metadata ),
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$result = $wpdb->update(
				$this->table_name,
				$data,
				array( 'fixer_slug' => $fixer_slug )
			);

			return $result !== false ? $existing->id : false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->insert(
			$this->table_name,
			$data
		);

		return $result ? $wpdb->insert_id : false;
	}

	/**
	 * Record that a fix was reverted.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return bool
	 */
	public function record_reverted( $fixer_slug ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->update(
			$this->table_name,
			array(
				'status'      => self::STATUS_REVERTED,
				'reverted_at' => current_time( 'mysql' ),
			),
			array( 'fixer_slug' => $fixer_slug ),
			array( '%s', '%s' ),
			array( '%s' )
		);

		return $result !== false;
	}

	/**
	 * Get the state of a specific fix.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return object|null Fix record or null.
	 */
	public function get_fix( $fixer_slug ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE fixer_slug = %s",
				$fixer_slug
			)
		);

		if ( $row ) {
			$row->backup_data  = json_decode( $row->backup_data, true );
			$row->issues_fixed = json_decode( $row->issues_fixed, true );
			$row->metadata     = json_decode( $row->metadata, true );
		}

		return $row;
	}

	/**
	 * Check if a fix is currently applied.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return bool
	 */
	public function is_applied( $fixer_slug ) {
		$fix = $this->get_fix( $fixer_slug );

		return $fix && self::STATUS_APPLIED === $fix->status;
	}

	/**
	 * Check if a fix failed.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return bool
	 */
	public function is_failed( $fixer_slug ) {
		$fix = $this->get_fix( $fixer_slug );

		return $fix && self::STATUS_FAILED === $fix->status;
	}

	/**
	 * Check if a fix was reverted.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return bool
	 */
	public function is_reverted( $fixer_slug ) {
		$fix = $this->get_fix( $fixer_slug );

		return $fix && self::STATUS_REVERTED === $fix->status;
	}

	/**
	 * Get all applied fixes.
	 *
	 * @return array
	 */
	public function get_applied_fixes() {
		return $this->get_fixes_by_status( self::STATUS_APPLIED );
	}

	/**
	 * Get all failed fixes.
	 *
	 * @return array
	 */
	public function get_failed_fixes() {
		return $this->get_fixes_by_status( self::STATUS_FAILED );
	}

	/**
	 * Get all reverted fixes.
	 *
	 * @return array
	 */
	public function get_reverted_fixes() {
		return $this->get_fixes_by_status( self::STATUS_REVERTED );
	}

	/**
	 * Get fixes by status.
	 *
	 * @param string $status Status to filter by.
	 * @return array
	 */
	public function get_fixes_by_status( $status ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$this->table_name} WHERE status = %s ORDER BY applied_at DESC",
				$status
			)
		);

		foreach ( $rows as &$row ) {
			$row->backup_data  = json_decode( $row->backup_data, true );
			$row->issues_fixed = json_decode( $row->issues_fixed, true );
			$row->metadata     = json_decode( $row->metadata, true );
		}

		return $rows;
	}

	/**
	 * Get all fixes (regardless of status).
	 *
	 * @return array
	 */
	public function get_all_fixes() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$rows = $wpdb->get_results(
			"SELECT * FROM {$this->table_name} ORDER BY applied_at DESC"
		);

		foreach ( $rows as &$row ) {
			$row->backup_data  = json_decode( $row->backup_data, true );
			$row->issues_fixed = json_decode( $row->issues_fixed, true );
			$row->metadata     = json_decode( $row->metadata, true );
		}

		return $rows;
	}

	/**
	 * Get backup data for a fix.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return array|null Backup data or null.
	 */
	public function get_backup_data( $fixer_slug ) {
		$fix = $this->get_fix( $fixer_slug );

		return $fix ? $fix->backup_data : null;
	}

	/**
	 * Delete a fix record.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return bool
	 */
	public function delete_fix( $fixer_slug ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$result = $wpdb->delete(
			$this->table_name,
			array( 'fixer_slug' => $fixer_slug ),
			array( '%s' )
		);

		return $result !== false;
	}

	/**
	 * Get statistics about fixes.
	 *
	 * @return array
	 */
	public function get_stats() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$stats = $wpdb->get_row(
			"SELECT
				COUNT(*) as total,
				SUM(CASE WHEN status = 'applied' THEN 1 ELSE 0 END) as applied,
				SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed,
				SUM(CASE WHEN status = 'reverted' THEN 1 ELSE 0 END) as reverted
			FROM {$this->table_name}"
		);

		return array(
			'total'    => (int) $stats->total,
			'applied'  => (int) $stats->applied,
			'failed'   => (int) $stats->failed,
			'reverted' => (int) $stats->reverted,
		);
	}

	/**
	 * Mark related issues as fixed when a fix is applied.
	 *
	 * @param string $fixer_slug  Fixer action slug.
	 * @param array  $issue_types Issue type slugs that were fixed.
	 * @return int Number of issues updated.
	 */
	public function mark_issues_fixed( $fixer_slug, $issue_types = array() ) {
		global $wpdb;

		if ( empty( $issue_types ) ) {
			// Get from registry.
			$registry    = WTSA_Fix_Registry::instance();
			$issue_types = $registry->get_issues_for_fixer( $fixer_slug );
		}

		if ( empty( $issue_types ) ) {
			return 0;
		}

		$issues_table = $wpdb->prefix . 'wtsa_issues';

		// Build placeholders for IN clause.
		$placeholders = implode( ',', array_fill( 0, count( $issue_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$issues_table}
				SET is_fixed = 1, fixed_at = %s
				WHERE issue_type IN ($placeholders) AND is_fixed = 0 AND ignored = 0",
				array_merge(
					array( current_time( 'mysql' ) ),
					$issue_types
				)
			)
		);

		return $updated;
	}

	/**
	 * Reopen issues when a fix is reverted.
	 *
	 * @param string $fixer_slug Fixer action slug.
	 * @return int Number of issues updated.
	 */
	public function reopen_issues( $fixer_slug ) {
		global $wpdb;

		$registry    = WTSA_Fix_Registry::instance();
		$issue_types = $registry->get_issues_for_fixer( $fixer_slug );

		if ( empty( $issue_types ) ) {
			return 0;
		}

		$issues_table = $wpdb->prefix . 'wtsa_issues';

		// Build placeholders for IN clause.
		$placeholders = implode( ',', array_fill( 0, count( $issue_types ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$issues_table}
				SET is_fixed = 0, fixed_at = NULL
				WHERE issue_type IN ($placeholders) AND is_fixed = 1",
				$issue_types
			)
		);

		return $updated;
	}

	/**
	 * Get the status label for display.
	 *
	 * @param string $status Status string.
	 * @return string Translated label.
	 */
	public static function get_status_label( $status ) {
		$labels = array(
			self::STATUS_APPLIED  => __( 'Applied', 'technical-site-auditor' ),
			self::STATUS_FAILED   => __( 'Failed', 'technical-site-auditor' ),
			self::STATUS_REVERTED => __( 'Reverted', 'technical-site-auditor' ),
		);

		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	/**
	 * Get the CSS class for a status.
	 *
	 * @param string $status Status string.
	 * @return string CSS class.
	 */
	public static function get_status_class( $status ) {
		$classes = array(
			self::STATUS_APPLIED  => 'wtsa-status-applied',
			self::STATUS_FAILED   => 'wtsa-status-failed',
			self::STATUS_REVERTED => 'wtsa-status-reverted',
		);

		return isset( $classes[ $status ] ) ? $classes[ $status ] : '';
	}

	/**
	 * Clean up old reverted entries.
	 *
	 * @param int $days_old Remove entries older than this many days.
	 * @return int Number of entries removed.
	 */
	public function cleanup_old_reverted( $days_old = 30 ) {
		global $wpdb;

		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( "-{$days_old} days" ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$this->table_name}
				WHERE status = %s AND reverted_at < %s",
				self::STATUS_REVERTED,
				$cutoff
			)
		);

		return $deleted;
	}
}
