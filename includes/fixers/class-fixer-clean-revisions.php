<?php
/**
 * Clean Revisions Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_Revisions class.
 */
class WTSA_Fixer_Clean_Revisions extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_revisions';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove old post revisions (keep latest 5 per post)', 'technical-site-auditor' );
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
		return array( 'excessive_revisions' );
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
		return $this->count_excess_revisions() > 0;
	}

	/**
	 * Count revisions to delete.
	 *
	 * @return int
	 */
	public function count_excess_revisions() {
		global $wpdb;

		// Count revisions beyond the 5 most recent per post.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts}
			WHERE post_type = 'revision'"
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		// Get all parent post IDs with revisions.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$parent_ids = $wpdb->get_col(
			"SELECT DISTINCT post_parent FROM {$wpdb->posts}
			WHERE post_type = 'revision' AND post_parent > 0"
		);

		if ( empty( $parent_ids ) ) {
			return array(
				'success' => true,
				'message' => __( 'No revisions found.', 'technical-site-auditor' ),
			);
		}

		$keep_count  = 5;
		$deleted     = 0;
		$total_posts = count( $parent_ids );

		foreach ( $parent_ids as $parent_id ) {
			// Get revisions for this post, ordered newest first.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$revisions = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_type = 'revision'
					AND post_parent = %d
					ORDER BY post_date DESC",
					$parent_id
				)
			);

			// Keep the most recent ones, delete the rest.
			$to_delete = array_slice( $revisions, $keep_count );

			foreach ( $to_delete as $revision_id ) {
				wp_delete_post_revision( $revision_id );
				++$deleted;
			}
		}

		// Create backup (metadata only).
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of revisions */
				__( 'Deleted %d old revisions', 'technical-site-auditor' ),
				$deleted
			),
			array(
				'deleted_count' => $deleted,
				'posts_cleaned' => $total_posts,
				'kept_per_post' => $keep_count,
			),
			$deleted,
			false // Cannot revert.
		);

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of revisions */
				__( 'Deleted %d old revisions. Kept the 5 most recent for each post.', 'technical-site-auditor' ),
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
			'message' => __( 'Deleted revisions cannot be restored.', 'technical-site-auditor' ),
		);
	}
}
