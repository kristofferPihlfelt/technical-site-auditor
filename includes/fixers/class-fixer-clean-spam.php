<?php
/**
 * Clean Spam Comments Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_Spam class.
 */
class WTSA_Fixer_Clean_Spam extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_spam_comments';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Delete all spam comments', 'technical-site-auditor' );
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
		return array( 'excessive_spam' );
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
		return $this->count_spam() > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		$count = $this->count_spam();

		if ( $count > 0 ) {
			return array(
				'can_apply' => true,
				'reason'    => sprintf(
					/* translators: %d: number of spam comments */
					__( '%d spam comments found', 'technical-site-auditor' ),
					$count
				),
			);
		}

		return array(
			'can_apply' => false,
			'reason'    => __( 'No spam comments found', 'technical-site-auditor' ),
		);
	}

	/**
	 * Count spam comments.
	 *
	 * @return int
	 */
	public function count_spam() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$count = $this->count_spam();

		if ( 0 === $count ) {
			return array(
				'success' => true,
				'message' => __( 'No spam comments found.', 'technical-site-auditor' ),
			);
		}

		// Create backup (metadata only).
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of comments */
				__( 'Deleted %d spam comments', 'technical-site-auditor' ),
				$count
			),
			array( 'count' => $count ),
			$count,
			false // Cannot revert.
		);

		// Delete spam comments.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			"DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);

		// Also clean up comment meta for deleted comments.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->commentmeta}
			WHERE comment_id NOT IN (SELECT comment_ID FROM {$wpdb->comments})"
		);

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of comments */
				__( 'Deleted %d spam comments.', 'technical-site-auditor' ),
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
			'message' => __( 'Deleted spam comments cannot be restored.', 'technical-site-auditor' ),
		);
	}
}
