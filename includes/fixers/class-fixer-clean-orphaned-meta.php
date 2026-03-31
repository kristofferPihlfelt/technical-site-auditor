<?php
/**
 * Clean Orphaned Meta Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_Orphaned_Meta class.
 */
class WTSA_Fixer_Clean_Orphaned_Meta extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_orphaned_meta';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove orphaned post and user meta entries', 'technical-site-auditor' );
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
		return array( 'orphaned_postmeta', 'orphaned_usermeta' );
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
		$counts = $this->count_orphaned();
		return ( $counts['postmeta'] + $counts['usermeta'] ) > 0;
	}

	/**
	 * Count orphaned meta entries.
	 *
	 * @return array
	 */
	public function count_orphaned() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$postmeta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta}
			WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$usermeta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta}
			WHERE user_id NOT IN (SELECT ID FROM {$wpdb->users})"
		);

		return array(
			'postmeta' => $postmeta,
			'usermeta' => $usermeta,
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$counts = $this->count_orphaned();
		$total  = $counts['postmeta'] + $counts['usermeta'];

		if ( 0 === $total ) {
			return array(
				'success' => true,
				'message' => __( 'No orphaned meta entries found.', 'technical-site-auditor' ),
			);
		}

		// Create backup (metadata only).
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of entries */
				__( 'Deleted %d orphaned meta entries', 'technical-site-auditor' ),
				$total
			),
			$counts,
			$total,
			false // Cannot revert.
		);

		// Delete orphaned postmeta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted_postmeta = $wpdb->query(
			"DELETE FROM {$wpdb->postmeta}
			WHERE post_id NOT IN (SELECT ID FROM {$wpdb->posts})"
		);

		// Delete orphaned usermeta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted_usermeta = $wpdb->query(
			"DELETE FROM {$wpdb->usermeta}
			WHERE user_id NOT IN (SELECT ID FROM {$wpdb->users})"
		);

		// Also clean comment meta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->commentmeta}
			WHERE comment_id NOT IN (SELECT comment_ID FROM {$wpdb->comments})"
		);

		// Also clean term meta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->termmeta}
			WHERE term_id NOT IN (SELECT term_id FROM {$wpdb->terms})"
		);

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: postmeta count, 2: usermeta count */
				__( 'Deleted orphaned meta: %1$d postmeta, %2$d usermeta entries.', 'technical-site-auditor' ),
				$deleted_postmeta,
				$deleted_usermeta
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
			'message' => __( 'Deleted orphaned meta cannot be restored.', 'technical-site-auditor' ),
		);
	}
}
