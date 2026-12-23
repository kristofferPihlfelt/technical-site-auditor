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
		return sprintf(
			/* translators: %d: revisions kept per post */
			__( 'Delete old post revisions, keeping the %d most recent for each post (the WP_POST_REVISIONS value from wp-config.php when it sets a number, otherwise 5). Autosaves are never touched - they can hold someone\'s unsaved work. The deleted revisions are backed up and can be restored from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			self::get_keep_count()
		);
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
		// post_revisions_excessive (cleanup checker) was removed in 3.3 as a
		// duplicate of excessive_revisions.
		return array( 'excessive_revisions' );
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
	 * Revisions kept per post.
	 *
	 * WP_POST_REVISIONS from wp-config.php when it is a number (0 included:
	 * the site has said it wants no revisions); 5 when it is unlimited (true,
	 * -1 or undefined), the same cap the Limit Post Revisions fix uses.
	 *
	 * @return int
	 */
	public static function get_keep_count() {
		if ( defined( 'WP_POST_REVISIONS' ) && is_int( WP_POST_REVISIONS ) && WP_POST_REVISIONS >= 0 ) {
			return (int) WP_POST_REVISIONS;
		}

		if ( defined( 'WP_POST_REVISIONS' ) && is_string( WP_POST_REVISIONS ) && ctype_digit( WP_POST_REVISIONS ) ) {
			return (int) WP_POST_REVISIONS;
		}

		if ( defined( 'WP_POST_REVISIONS' ) && false === WP_POST_REVISIONS ) {
			return 0;
		}

		return 5;
	}

	/**
	 * LIKE pattern of autosave revisions (post_name "<parent>-autosave-v1").
	 *
	 * Passed as a %s argument, never pre-prepared into the SQL string.
	 *
	 * @return string
	 */
	private function autosave_pattern() {
		global $wpdb;

		return '%' . $wpdb->esc_like( '-autosave-v1' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && $this->count_excess_revisions() > 0;
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->backup->rows_table_exists() ) {
			return __( 'The backup table is missing, so the deleted revisions could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
		}

		return sprintf(
			/* translators: %d: revisions kept per post */
			__( 'No post has more than %d revisions (autosaves are not counted).', 'technical-site-auditor' ),
			self::get_keep_count()
		);
	}

	/**
	 * Count revisions to delete.
	 *
	 * @return int
	 */
	public function count_excess_revisions() {
		global $wpdb;

		$keep = self::get_keep_count();

		// Count only revisions beyond the most recent $keep per post.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(excess), 0) FROM (
					SELECT COUNT(*) - %d AS excess
					FROM {$wpdb->posts}
					WHERE post_type = 'revision' AND post_parent > 0 AND post_name NOT LIKE %s
					GROUP BY post_parent
					HAVING COUNT(*) > %d
				) AS t",
				$keep,
				$this->autosave_pattern(),
				$keep
			)
		);
	}

	/**
	 * Apply the fix.
	 *
	 * Captures each batch of revision rows (plus their post meta) into the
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

		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$keep_count    = self::get_keep_count();
		$max_deletions = 500;

		// Get parent post IDs that have more revisions than the keep limit.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$parent_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_parent FROM {$wpdb->posts}
				WHERE post_type = 'revision' AND post_parent > 0 AND post_name NOT LIKE %s
				GROUP BY post_parent
				HAVING COUNT(*) > %d",
				$this->autosave_pattern(),
				$keep_count
			)
		);

		if ( empty( $parent_ids ) ) {
			return array(
				'success' => true,
				'message' => __( 'No excess revisions found.', 'technical-site-auditor' ),
			);
		}

		// Collect the revision IDs to delete in this run (batched per invocation).
		$delete_ids    = array();
		$posts_cleaned = 0;

		foreach ( $parent_ids as $parent_id ) {
			if ( count( $delete_ids ) >= $max_deletions ) {
				break;
			}

			// Get revisions for this post, newest first. Autosaves are never
			// selected; ID breaks ties between revisions saved in the same
			// second (post_date has one-second resolution).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$revisions = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts}
					WHERE post_type = 'revision'
					AND post_parent = %d
					AND post_name NOT LIKE %s
					ORDER BY post_date DESC, ID DESC",
					$parent_id,
					$this->autosave_pattern()
				)
			);

			// Keep the most recent ones, delete the rest.
			$to_delete = array_slice( $revisions, $keep_count );

			foreach ( $to_delete as $revision_id ) {
				if ( count( $delete_ids ) >= $max_deletions ) {
					break;
				}
				$delete_ids[] = (int) $revision_id;
			}

			++$posts_cleaned;
		}

		// Create the parent backup record first so captured rows can reference it.
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of revisions */
				__( 'Deleted %d old revisions', 'technical-site-auditor' ),
				count( $delete_ids )
			),
			array(
				'deleted_count' => count( $delete_ids ),
				'posts_cleaned' => $posts_cleaned,
				'kept_per_post' => $keep_count,
			),
			count( $delete_ids ),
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
				'deleted_count'    => 0,
				'posts_cleaned'    => $posts_cleaned,
				'kept_per_post'    => $keep_count,
				'capture_complete' => false,
				'captured_through' => 0,
			)
		);

		$deleted          = 0;
		$capture_complete = true;
		$captured_through = 0;

		// Capture and delete in batches of 100.
		foreach ( array_chunk( $delete_ids, 100 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$revision_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->posts} WHERE ID IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$chunk
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->postmeta} WHERE post_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$chunk
				),
				ARRAY_A
			);

			$stored = $this->backup->store_rows( $backup_id, 'post', $revision_rows );

			if ( ! is_wp_error( $stored ) && ! empty( $meta_rows ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'post_meta', $meta_rows );
			}

			if ( is_wp_error( $stored ) ) {
				// The size guard tripped (or storage failed). Everything captured
				// so far is the only backup of the batches that are already
				// deleted, so it is kept; this batch is left in place because it
				// could not be backed up.
				$capture_complete = false;
				break;
			}

			foreach ( $chunk as $revision_id ) {
				if ( wp_delete_post_revision( $revision_id ) ) {
					++$deleted;
				}
			}

			$captured_through = max( $captured_through, max( array_map( 'absint', $chunk ) ) );
		}

		$remaining = $this->count_excess_revisions();

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'deleted_count'    => $deleted,
				'posts_cleaned'    => $posts_cleaned,
				'kept_per_post'    => $keep_count,
				'capture_complete' => $capture_complete,
				'captured_through' => $captured_through,
			)
		);

		$message = sprintf(
			/* translators: 1: number of revisions, 2: revisions kept per post */
			__( 'Deleted %1$d old revisions (kept the %2$d most recent for each post; autosaves were not touched). It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			$deleted,
			$keep_count
		);

		if ( ! $capture_complete ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the remaining revisions were left in place untouched. Run this fix again to continue.', 'technical-site-auditor' );
		} elseif ( $remaining > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of excess revisions remaining */
				__( '%d excess revisions remain — run this fix again to continue.', 'technical-site-auditor' ),
				$remaining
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
	 * Re-inserts the captured revision rows (post_type 'revision', original
	 * post_parent) and their post meta with the original IDs, skipping any
	 * that already exist. Post meta is only restored for revisions this run
	 * actually re-inserted, so it can never be attached to a different live
	 * post that reused the ID.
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

		$expected = $this->backup->count_rows( $backup_id, 'post' );

		if ( 0 === $this->backup->count_rows( $backup_id ) ) {
			return array(
				'success' => false,
				'message' => ! empty( $backup_data['too_large'] )
					? __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' )
					: __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$restored          = 0;
		$skipped           = 0;
		$failed            = 0;
		$restored_post_ids = array();

		// Restore revision post rows (batched).
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'post', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$revision = $row['data'];
				$post_id  = isset( $revision['ID'] ) ? (int) $revision['ID'] : 0;

				if ( $post_id <= 0 ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $post_id )
				);

				if ( $exists ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( false === $wpdb->insert( $wpdb->posts, $revision ) ) {
					// A real database error, not a benign skip: the revert is
					// reported as failed so it is not marked as done.
					++$failed;
					continue;
				}

				++$restored;
				$restored_post_ids[ $post_id ] = true;
				clean_post_cache( $post_id );
			}
		} while ( ! empty( $rows ) );

		// Restore revision post meta rows (batched) for restored revisions only,
		// keeping original meta_ids where still free.
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'post_meta', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$meta     = $row['data'];
				$meta_id  = isset( $meta['meta_id'] ) ? (int) $meta['meta_id'] : 0;
				$post_id  = isset( $meta['post_id'] ) ? (int) $meta['post_id'] : 0;

				if ( $meta_id <= 0 || ! isset( $restored_post_ids[ $post_id ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_id = %d", $meta_id )
				);

				if ( $exists ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert( $wpdb->postmeta, $meta );
			}
		} while ( ! empty( $rows ) );

		// A partial restore (a database error halfway) must not be reported as a
		// success: the caller marks the backup as reverted on success, which
		// would block any retry. Re-running the revert is safe - every insert
		// checks the primary key first.
		// Every row skipped = nothing left to restore: a success, not a loop.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: restored revisions, 2: backed-up revisions, 3: skipped revisions */
			__( 'Restored %1$d of %2$d revisions (%3$d skipped because they already exist).', 'technical-site-auditor' ),
			$restored,
			$expected,
			$skipped
		);

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of revisions that could not be restored */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => $success,
			'message' => $message,
		);
	}
}
