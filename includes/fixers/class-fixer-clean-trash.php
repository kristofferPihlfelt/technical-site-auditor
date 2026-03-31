<?php
/**
 * Clean Trash Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_Trash class.
 */
class WTSA_Fixer_Clean_Trash extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_trash';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Empty trash (posts and comments)', 'technical-site-auditor' );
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
		return array( 'excessive_trash' );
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
		return $this->count_trash() > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$comments = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'"
		);

		$total = $posts + $comments;

		if ( $total > 0 ) {
			$parts = array();
			if ( $posts > 0 ) {
				$parts[] = sprintf(
					/* translators: %d: number of posts */
					_n( '%d post', '%d posts', $posts, 'technical-site-auditor' ),
					$posts
				);
			}
			if ( $comments > 0 ) {
				$parts[] = sprintf(
					/* translators: %d: number of comments */
					_n( '%d comment', '%d comments', $comments, 'technical-site-auditor' ),
					$comments
				);
			}

			return array(
				'can_apply' => true,
				'reason'    => sprintf(
					/* translators: %s: list of items */
					__( '%s in trash', 'technical-site-auditor' ),
					implode( ', ', $parts )
				),
			);
		}

		return array(
			'can_apply' => false,
			'reason'    => __( 'Trash is empty', 'technical-site-auditor' ),
		);
	}

	/**
	 * Count trashed items.
	 *
	 * @return int
	 */
	public function count_trash() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$comments = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'"
		);

		return $posts + $comments;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		// Count before deletion.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts_count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$comments_count = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'"
		);

		$total = $posts_count + $comments_count;

		if ( 0 === $total ) {
			return array(
				'success' => true,
				'message' => __( 'Trash is empty.', 'technical-site-auditor' ),
			);
		}

		// Create backup (metadata only).
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of items */
				__( 'Emptied trash: %d items', 'technical-site-auditor' ),
				$total
			),
			array(
				'posts'    => $posts_count,
				'comments' => $comments_count,
			),
			$total,
			false // Cannot revert.
		);

		// Delete trashed posts permanently.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$trashed_posts = $wpdb->get_col(
			"SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);

		foreach ( $trashed_posts as $post_id ) {
			wp_delete_post( $post_id, true ); // Force delete.
		}

		// Delete trashed comments.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->comments} WHERE comment_approved = 'trash'"
		);

		// Clean up orphaned comment meta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->commentmeta}
			WHERE comment_id NOT IN (SELECT comment_ID FROM {$wpdb->comments})"
		);

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: posts count, 2: comments count */
				__( 'Trash emptied: %1$d posts and %2$d comments deleted.', 'technical-site-auditor' ),
				$posts_count,
				$comments_count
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
			'message' => __( 'Permanently deleted items cannot be restored.', 'technical-site-auditor' ),
		);
	}
}
