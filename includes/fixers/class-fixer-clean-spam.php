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
		return __( 'Permanently delete every comment in the spam queue. The deleted comments are backed up with their metadata and can be restored to the spam queue from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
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
		// spam_comments_exist (cleanup checker) was removed in 3.3 as a
		// duplicate of excessive_spam.
		return array( 'excessive_spam' );
	}

	/**
	 * This can be reverted (row-level backup, 30-day window).
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * A one-time cleanup: it runs, finishes and leaves an undo record.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * Slug older versions used (moved here from the base class table).
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'clean_spam' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && $this->count_spam() > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'The backup table is missing, so the deleted comments could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' ),
			);
		}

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
	 * Captures each batch of comment rows (plus their comment meta) into the
	 * row-level backup immediately before deleting that batch, so the fix can
	 * be reverted within the 30-day undo window.
	 *
	 * Capture state is recorded in the backup record's original_data:
	 * 'backup_id' (written right after the record is created), 'capture_complete'
	 * and 'captured_through'. When a capture fails mid-run the already captured
	 * rows are kept - they are the only backup of the batches that were already
	 * deleted - and the run stops before deleting anything that is not backed up.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		$count = $this->count_spam();

		if ( 0 === $count ) {
			return array(
				'success' => true,
				'message' => __( 'No spam comments found.', 'technical-site-auditor' ),
			);
		}

		// Create the parent backup record first so captured rows can reference it.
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
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Persist the backup ID immediately: if this request dies before the
		// final update, the stored rows can still be found and restored.
		// capture_complete stays false until the run finishes, so an
		// interrupted run is never reported as a complete capture.
		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => 0,
				'capture_complete' => false,
				'captured_through' => 0,
			)
		);

		// Delete spam comments in batches via wp_delete_comment() so comment
		// counts, hooks, caches and comment meta stay correct. Each batch is
		// captured into the row backup right before it is deleted.
		$deleted          = 0;
		$capture_complete = true;
		$captured_through = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$comments = $wpdb->get_results(
				"SELECT * FROM {$wpdb->comments} WHERE comment_approved = 'spam' LIMIT 200",
				ARRAY_A
			);

			if ( empty( $comments ) ) {
				break;
			}

			$comment_ids  = array_map( 'absint', wp_list_pluck( $comments, 'comment_ID' ) );
			$placeholders = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->commentmeta} WHERE comment_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$comment_ids
				),
				ARRAY_A
			);

			// Replies to these comments that are NOT spam themselves:
			// wp_delete_comment() re-parents them to the deleted comment's own
			// parent, so their original comment_parent is recorded.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$child_refs = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT comment_ID, comment_parent FROM {$wpdb->comments} WHERE comment_parent IN ({$placeholders}) AND comment_approved <> 'spam'", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$comment_ids
				),
				ARRAY_A
			);

			$stored = $this->backup->store_rows( $backup_id, 'comment', $comments );

			if ( ! is_wp_error( $stored ) && ! empty( $meta_rows ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'comment_meta', $meta_rows );
			}

			if ( ! is_wp_error( $stored ) && ! empty( $child_refs ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'comment_parent_ref', $child_refs );
			}

			if ( is_wp_error( $stored ) ) {
				// The size guard tripped (or storage failed). Everything captured
				// so far is the only backup of the batches that are already
				// deleted, so it is kept; this batch is left in place because it
				// could not be backed up.
				$capture_complete = false;
				break;
			}

			$batch_deleted = 0;

			foreach ( $comments as $comment ) {
				if ( wp_delete_comment( (int) $comment['comment_ID'], true ) ) {
					++$batch_deleted;
				}
			}

			$deleted         += $batch_deleted;
			$captured_through = max( $captured_through, max( $comment_ids ) );

			// Stop if nothing could be deleted in this batch to avoid looping forever.
			if ( 0 === $batch_deleted ) {
				break;
			}
		} while ( true );

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => $deleted,
				'capture_complete' => $capture_complete,
				'captured_through' => $captured_through,
			)
		);

		$message = sprintf(
			/* translators: %d: number of comments */
			__( 'Deleted %d spam comments. It can be undone from Fixes → Applied & history for 30 days; restored comments go back to the spam queue.', 'technical-site-auditor' ),
			$deleted
		);

		if ( ! $capture_complete ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of comments left in place */
				__( 'The backup reached its size limit, so %d spam comments were left in place untouched. Run this fix again to continue.', 'technical-site-auditor' ),
				$this->count_spam()
			);
		}

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Re-inserts the captured comment rows with their original comment_IDs and
	 * comment_approved exactly as captured ('spam'), so restored comments return
	 * to the spam queue — not the public site. A comment_ID that is taken again
	 * is skipped (AUTO_INCREMENT values can be reused: MariaDB and MySQL < 8.0
	 * recompute the counter to MAX(id)+1 on restart), and comment meta is only
	 * restored for comments this run actually re-inserted.
	 *
	 * @param array $backup_data        Backup data.
	 * @param int   $fallback_backup_id Backup record ID, used when the stored
	 *                                  data has no 'backup_id' (older records).
	 * @return array
	 */
	public function revert( $backup_data, $fallback_backup_id = 0 ) {
		global $wpdb;

		$backup_id = isset( $backup_data['backup_id'] ) ? (int) $backup_data['backup_id'] : 0;

		if ( $backup_id <= 0 ) {
			$backup_id = (int) $fallback_backup_id;
		}

		if ( $backup_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		$expected = $this->backup->count_rows( $backup_id, 'comment' );

		if ( 0 === $this->backup->count_rows( $backup_id ) ) {
			return array(
				'success' => false,
				'message' => ! empty( $backup_data['too_large'] )
					? __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' )
					: __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$restored             = 0;
		$skipped              = 0;
		$failed               = 0;
		$post_ids             = array();
		$restored_comment_ids = array();
		$after_id             = 0;

		// Restore comment rows (batched).
		do {
			$rows = $this->backup->get_rows( $backup_id, 'comment', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id   = $row['id'];
				$comment    = $row['data'];
				$comment_id = isset( $comment['comment_ID'] ) ? (int) $comment['comment_ID'] : 0;

				if ( $comment_id <= 0 ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT comment_ID FROM {$wpdb->comments} WHERE comment_ID = %d", $comment_id )
				);

				if ( $exists ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( false === $wpdb->insert( $wpdb->comments, $comment ) ) {
					// A real database error, not a benign skip: the revert is
					// reported as failed so it is not marked as done.
					++$failed;
					continue;
				}

				++$restored;
				$restored_comment_ids[ $comment_id ] = true;
				clean_comment_cache( $comment_id );

				if ( ! empty( $comment['comment_post_ID'] ) ) {
					$post_ids[ (int) $comment['comment_post_ID'] ] = true;
				}
			}
		} while ( ! empty( $rows ) );

		// Restore comment meta rows (batched), keeping original meta_ids where
		// still free. Meta is only restored for comments this run re-inserted:
		// if the comment_ID is taken by a different live comment, its meta must
		// never be attached to that comment.
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'comment_meta', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id   = $row['id'];
				$meta       = $row['data'];
				$meta_id    = isset( $meta['meta_id'] ) ? (int) $meta['meta_id'] : 0;
				$comment_id = isset( $meta['comment_id'] ) ? (int) $meta['comment_id'] : 0;

				if ( $meta_id <= 0 || ! isset( $restored_comment_ids[ $comment_id ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT meta_id FROM {$wpdb->commentmeta} WHERE meta_id = %d", $meta_id )
				);

				if ( $exists ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert( $wpdb->commentmeta, $meta );
			}
		} while ( ! empty( $rows ) );

		// Undo the re-parenting wp_delete_comment() did to replies that were
		// not spam: they were moved to the deleted comment's own parent. Only
		// replies of comments restored in this run, and only while they still
		// hold the value core wrote.
		$restored_parent_of = array();
		$after_id           = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'comment', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$cid      = isset( $row['data']['comment_ID'] ) ? (int) $row['data']['comment_ID'] : 0;

				if ( isset( $restored_comment_ids[ $cid ] ) ) {
					$restored_parent_of[ $cid ] = isset( $row['data']['comment_parent'] ) ? (int) $row['data']['comment_parent'] : 0;
				}
			}
		} while ( ! empty( $rows ) );

		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'comment_parent_ref', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id  = $row['id'];
				$child_id  = isset( $row['data']['comment_ID'] ) ? (int) $row['data']['comment_ID'] : 0;
				$parent_id = isset( $row['data']['comment_parent'] ) ? (int) $row['data']['comment_parent'] : 0;

				if ( $child_id <= 0 || ! isset( $restored_parent_of[ $parent_id ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$current = $wpdb->get_var(
					$wpdb->prepare( "SELECT comment_parent FROM {$wpdb->comments} WHERE comment_ID = %d", $child_id )
				);

				if ( null === $current || (int) $current !== $restored_parent_of[ $parent_id ] ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->update(
					$wpdb->comments,
					array( 'comment_parent' => $parent_id ),
					array( 'comment_ID' => $child_id ),
					array( '%d' ),
					array( '%d' )
				);
				clean_comment_cache( $child_id );
			}
		} while ( ! empty( $rows ) );

		// Refresh comment counts for all affected posts.
		foreach ( array_keys( $post_ids ) as $post_id ) {
			wp_update_comment_count( $post_id );
		}

		// A partial restore (a database error halfway) must not be reported as a
		// success: the caller marks the backup as reverted on success, which
		// would block any retry. Re-running the revert is safe - every insert
		// checks the primary key first. A run where every comment was skipped
		// (they all exist again) has nothing left to do and is a success.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: number of restored comments, 2: number of backed-up comments, 3: number of skipped comments */
			__( 'Restored %1$d of %2$d spam comments to the spam queue (%3$d skipped because they already exist).', 'technical-site-auditor' ),
			$restored,
			$expected,
			$skipped
		);

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of comments that could not be restored */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		} elseif ( isset( $backup_data['capture_complete'] ) && ! $backup_data['capture_complete'] ) {
			$message .= ' ' . __( 'The backup for this run was incomplete, but everything that was deleted has been restored.', 'technical-site-auditor' );
		}

		return array(
			'success' => $success,
			'message' => $message,
		);
	}
}
