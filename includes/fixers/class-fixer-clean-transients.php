<?php
/**
 * Clean Transients Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_Transients class.
 */
class WTSA_Fixer_Clean_Transients extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_expired_transients';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove expired transients from database', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'option';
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
		return array( 'expired_transients' );
	}

	/**
	 * This cannot be reverted.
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
		return $this->count_expired_transients() > 0;
	}

	/**
	 * Count expired transients.
	 *
	 * @return int
	 */
	public function count_expired_transients() {
		global $wpdb;

		$time = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options}
				WHERE option_name LIKE %s
				AND option_value < %d",
				'_transient_timeout_%',
				$time
			)
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$time = time();

		// Get expired transient names.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT REPLACE(option_name, '_transient_timeout_', '')
				FROM {$wpdb->options}
				WHERE option_name LIKE %s
				AND option_value < %d",
				'_transient_timeout_%',
				$time
			)
		);

		if ( empty( $expired ) ) {
			return array(
				'success' => true,
				'message' => __( 'No expired transients found.', 'technical-site-auditor' ),
			);
		}

		// Create backup (just metadata, not actual transient values).
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of transients */
				__( 'Removed %d expired transients', 'technical-site-auditor' ),
				count( $expired )
			),
			array(
				'count'  => count( $expired ),
				'sample' => array_slice( $expired, 0, 10 ),
			),
			count( $expired ),
			false // Cannot revert.
		);

		// Delete expired transients.
		$deleted = 0;

		foreach ( $expired as $transient ) {
			if ( delete_transient( $transient ) ) {
				++$deleted;
			}
		}

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of transients */
				__( 'Removed %d expired transients.', 'technical-site-auditor' ),
				$deleted
			),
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
			'message' => __( 'Transient cleanup cannot be reverted. Transients are recreated automatically as needed.', 'technical-site-auditor' ),
		);
	}
}
