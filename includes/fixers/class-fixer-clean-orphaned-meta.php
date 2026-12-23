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
	 * Whether every batch of this run could be captured into the row backup.
	 *
	 * False once a capture failed: no further rows may be deleted, because
	 * deleting without a backup is what makes a run unrecoverable.
	 *
	 * @var bool
	 */
	private $capture_complete = true;

	/**
	 * Highest meta ID that was captured and deleted during this run.
	 *
	 * @var int
	 */
	private $captured_through = 0;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_orphaned_meta';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Clean Orphaned Metadata', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove meta entries whose post, user, comment or term no longer exists. The deleted entries are backed up and can be restored from Fixes → Applied & history for 30 days; an entry is only put back while its original object is still missing, so it can never be attached to a new post or user that re-used the old ID.', 'technical-site-auditor' );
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
	 * No Optimize page card: the cleanup is offered from its issues and the
	 * Fixes page (moved here from WTSA_Fixer_Base::non_optimizer_actions()).
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Check if can apply.
	 *
	 * Counts all four meta tables - apply() cleans all four, so a site with
	 * only orphaned comment or term meta must be able to run it too.
	 *
	 * @return bool
	 */
	public function can_apply() {
		if ( ! $this->backup->rows_table_exists() ) {
			return false;
		}

		return array_sum( $this->count_orphaned() ) > 0;
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->backup->rows_table_exists() ) {
			return __( 'The backup table is missing, so the deleted entries could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
		}

		return self::reason_nothing_to_fix();
	}

	/**
	 * Whether the network-wide users tables may be cleaned from this site.
	 *
	 * On multisite wp_users / wp_usermeta belong to the whole network; only the
	 * main site touches them (the checker reports them only there, too).
	 *
	 * @return bool
	 */
	private function may_clean_usermeta() {
		return ! is_multisite() || ( function_exists( 'is_main_site' ) && is_main_site() );
	}

	/**
	 * Count orphaned meta entries in all four meta tables.
	 *
	 * @return array { postmeta, usermeta, commentmeta, termmeta }
	 */
	public function count_orphaned() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$postmeta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
			LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.ID IS NULL AND pm.post_id > 0"
		);

		$usermeta = 0;

		if ( $this->may_clean_usermeta() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$usermeta = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} um
				LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id
				WHERE u.ID IS NULL AND um.user_id > 0"
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$commentmeta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->commentmeta} cm
			LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
			WHERE c.comment_ID IS NULL AND cm.comment_id > 0"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$termmeta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->termmeta} tm
			LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id
			WHERE t.term_id IS NULL AND tm.term_id > 0"
		);

		return array(
			'postmeta'    => $postmeta,
			'usermeta'    => $usermeta,
			'commentmeta' => $commentmeta,
			'termmeta'    => $termmeta,
		);
	}

	/**
	 * Map of backup object types to their meta table and primary key column.
	 *
	 * @return array
	 */
	private function get_object_type_map() {
		global $wpdb;

		return array(
			'post_meta'    => array(
				'table'         => $wpdb->postmeta,
				'pk'            => 'meta_id',
				'object_col'    => 'post_id',
				'parent_table'  => $wpdb->posts,
				'parent_id_col' => 'ID',
			),
			'user_meta'    => array(
				'table'         => $wpdb->usermeta,
				'pk'            => 'umeta_id',
				'object_col'    => 'user_id',
				'parent_table'  => $wpdb->users,
				'parent_id_col' => 'ID',
			),
			'comment_meta' => array(
				'table'         => $wpdb->commentmeta,
				'pk'            => 'meta_id',
				'object_col'    => 'comment_id',
				'parent_table'  => $wpdb->comments,
				'parent_id_col' => 'comment_ID',
			),
			'term_meta'    => array(
				'table'         => $wpdb->termmeta,
				'pk'            => 'meta_id',
				'object_col'    => 'term_id',
				'parent_table'  => $wpdb->terms,
				'parent_id_col' => 'term_id',
			),
		);
	}

	/**
	 * Delete orphaned rows from a meta table in batches, capturing each batch
	 * into the row-level backup right before deleting it.
	 *
	 * Selects orphaned meta rows via LEFT JOIN (capped per batch), stores
	 * them under $object_type, then deletes them by primary key, repeating
	 * until no rows remain or the iteration cap is reached.
	 *
	 * @param int    $backup_id      Backup ID for row capture.
	 * @param string $object_type    Backup object type for this table.
	 * @param string $meta_table     Meta table name.
	 * @param string $meta_id_col    Primary key column of the meta table.
	 * @param string $object_id_col  Object ID column of the meta table.
	 * @param string $parent_table   Parent table name.
	 * @param string $parent_id_col  Primary key column of the parent table.
	 * @return array { deleted: int, error: bool, more: bool }
	 */
	private function clean_orphaned_table( $backup_id, $object_type, $meta_table, $meta_id_col, $object_id_col, $parent_table, $parent_id_col ) {
		global $wpdb;

		$deleted        = 0;
		$error          = false;
		$more           = false;
		$batch_size     = 1000;
		$max_iterations = 20;

		if ( ! $this->capture_complete ) {
			// An earlier capture failed: nothing more may be deleted in this run.
			return array(
				'deleted' => 0,
				'error'   => false,
				'more'    => true,
			);
		}

		for ( $i = 0; $i < $max_iterations; $i++ ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT m.* FROM {$meta_table} m
					LEFT JOIN {$parent_table} p ON p.{$parent_id_col} = m.{$object_id_col}
					WHERE p.{$parent_id_col} IS NULL AND m.{$object_id_col} > 0
					LIMIT %d",
					$batch_size
				),
				ARRAY_A
			);

			if ( empty( $meta_rows ) ) {
				break;
			}

			// Capture this batch before deleting it.
			$stored = $this->backup->store_rows( $backup_id, $object_type, $meta_rows );

			if ( is_wp_error( $stored ) ) {
				// The size guard tripped (or storage failed). Everything captured
				// so far is the only backup of the batches that are already
				// deleted, so it is kept; this batch is left in place because it
				// could not be backed up.
				$this->capture_complete = false;
				$more                   = true;
				break;
			}

			$meta_ids     = array_map( 'absint', wp_list_pluck( $meta_rows, $meta_id_col ) );
			$placeholders = implode( ',', array_fill( 0, count( $meta_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$result = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$meta_table} WHERE {$meta_id_col} IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$meta_ids
				)
			);

			if ( false === $result ) {
				$error = true;
				break;
			}

			$deleted               += (int) $result;
			$this->captured_through = max( $this->captured_through, max( $meta_ids ) );

			if ( count( $meta_rows ) < $batch_size ) {
				break;
			}

			if ( $i === $max_iterations - 1 ) {
				$more = true;
			}
		}

		return array(
			'deleted' => $deleted,
			'error'   => $error,
			'more'    => $more,
		);
	}

	/**
	 * Apply the fix.
	 *
	 * Captures each batch of orphaned meta rows into the row-level backup
	 * immediately before deleting that batch, so the fix can be reverted
	 * within the 30-day undo window.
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

		$counts = $this->count_orphaned();
		$total  = array_sum( $counts );

		if ( 0 === $total ) {
			return array(
				'success' => true,
				'message' => __( 'No orphaned meta entries found.', 'technical-site-auditor' ),
			);
		}

		// Create the parent backup record first so captured rows can reference it.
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
				'postmeta'         => 0,
				'usermeta'         => 0,
				'commentmeta'      => 0,
				'termmeta'         => 0,
				'capture_complete' => false,
				'captured_through' => 0,
			)
		);

		$this->capture_complete = true;
		$this->captured_through = 0;

		// Delete orphaned meta in batches per table, capturing each batch first.
		$results = array(
			'postmeta'    => $this->clean_orphaned_table( $backup_id, 'post_meta', $wpdb->postmeta, 'meta_id', 'post_id', $wpdb->posts, 'ID' ),
			'usermeta'    => $this->may_clean_usermeta()
				? $this->clean_orphaned_table( $backup_id, 'user_meta', $wpdb->usermeta, 'umeta_id', 'user_id', $wpdb->users, 'ID' )
				: array(
					'deleted' => 0,
					'error'   => false,
					'more'    => false,
				),
			'commentmeta' => $this->clean_orphaned_table( $backup_id, 'comment_meta', $wpdb->commentmeta, 'meta_id', 'comment_id', $wpdb->comments, 'comment_ID' ),
			'termmeta'    => $this->clean_orphaned_table( $backup_id, 'term_meta', $wpdb->termmeta, 'meta_id', 'term_id', $wpdb->terms, 'term_id' ),
		);

		$had_error = false;
		$has_more  = false;

		foreach ( $results as $result ) {
			$had_error = $had_error || $result['error'];
			$has_more  = $has_more || $result['more'];
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'postmeta'         => $results['postmeta']['deleted'],
				'usermeta'         => $results['usermeta']['deleted'],
				'commentmeta'      => $results['commentmeta']['deleted'],
				'termmeta'         => $results['termmeta']['deleted'],
				'capture_complete' => $this->capture_complete,
				'captured_through' => $this->captured_through,
			)
		);

		$message = sprintf(
			/* translators: 1: postmeta count, 2: usermeta count, 3: commentmeta count, 4: termmeta count */
			__( 'Deleted orphaned meta: %1$d postmeta, %2$d usermeta, %3$d commentmeta, %4$d termmeta entries.', 'technical-site-auditor' ),
			$results['postmeta']['deleted'],
			$results['usermeta']['deleted'],
			$results['commentmeta']['deleted'],
			$results['termmeta']['deleted']
		);

		$message .= ' ' . __( 'It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );

		if ( ! $this->capture_complete ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the remaining orphaned entries were left in place untouched. Run this fix again to continue.', 'technical-site-auditor' );
		}

		if ( $had_error ) {
			return array(
				'success'   => false,
				'message'   => $message . ' ' . __( 'A database error occurred before cleanup finished — some orphaned entries may remain.', 'technical-site-auditor' ),
				'backup_id' => $backup_id,
			);
		}

		if ( $has_more && $this->capture_complete ) {
			$message .= ' ' . __( 'More orphaned entries remain — run this fix again to continue.', 'technical-site-auditor' );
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
	 * Re-inserts the captured meta rows into their original tables with the
	 * original meta IDs where the ID is still free, skipping any whose ID
	 * exists (AUTO_INCREMENT values can be reused: MariaDB and MySQL < 8.0
	 * recompute the counter to MAX(id)+1 on restart).
	 *
	 * Parent-existence check per row: the rows were orphans when they were
	 * deleted, so their object did not exist. If an object with that ID
	 * exists NOW, it is a different post/user/comment/term that re-used the
	 * ID - restoring the row would attach a stranger's meta to it. Such rows
	 * are skipped.
	 *
	 * When every row is skipped there is nothing left to restore, and that is
	 * reported as a success so the record is closed instead of answering
	 * "nothing could be restored, try again" forever.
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

		$expected = $this->backup->count_rows( $backup_id );

		if ( 0 === $expected ) {
			return array(
				'success' => false,
				'message' => ! empty( $backup_data['too_large'] )
					? __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' )
					: __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$map            = $this->get_object_type_map();
		$restored       = 0;
		$skipped        = 0;
		$skipped_reused = 0;
		$failed         = 0;
		$parent_cache   = array();

		foreach ( $map as $object_type => $target ) {
			$after_id = 0;

			do {
				$rows = $this->backup->get_rows( $backup_id, $object_type, $after_id, 500 );

				foreach ( $rows as $row ) {
					$after_id = $row['id'];
					$meta     = $row['data'];
					$pk       = $target['pk'];
					$meta_id  = isset( $meta[ $pk ] ) ? (int) $meta[ $pk ] : 0;

					if ( $meta_id <= 0 ) {
						++$skipped;
						continue;
					}

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$exists = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT {$pk} FROM {$target['table']} WHERE {$pk} = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
							$meta_id
						)
					);

					if ( $exists ) {
						++$skipped;
						continue;
					}

					$object_id = isset( $meta[ $target['object_col'] ] ) ? (int) $meta[ $target['object_col'] ] : 0;
					$cache_key = $object_type . ':' . $object_id;

					if ( ! isset( $parent_cache[ $cache_key ] ) ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$parent_cache[ $cache_key ] = $object_id > 0 && (bool) $wpdb->get_var(
							$wpdb->prepare(
								"SELECT {$target['parent_id_col']} FROM {$target['parent_table']} WHERE {$target['parent_id_col']} = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
								$object_id
							)
						);
					}

					if ( $parent_cache[ $cache_key ] ) {
						// The ID belongs to a new object now: never attach the
						// old orphan's meta to it.
						++$skipped;
						++$skipped_reused;
						continue;
					}

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
					if ( false === $wpdb->insert( $target['table'], $meta ) ) {
						// A real database error, not a benign skip: the revert is
						// reported as failed so it is not marked as done.
						++$failed;
						continue;
					}

					++$restored;
				}
			} while ( ! empty( $rows ) );
		}

		// A partial restore (a database error halfway) must not be reported as a
		// success: the caller marks the backup as reverted on success, which
		// would block any retry. Re-running the revert is safe - every insert
		// checks the primary key first.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: restored entries, 2: backed-up entries, 3: skipped entries */
			__( 'Restored %1$d of %2$d orphaned meta entries (%3$d skipped).', 'technical-site-auditor' ),
			$restored,
			$expected,
			$skipped
		);

		if ( $skipped_reused > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of skipped entries */
				_n(
					'%d entry was not restored because its old post, user, comment or term ID now belongs to a different object.',
					'%d entries were not restored because their old post, user, comment or term IDs now belong to different objects.',
					$skipped_reused,
					'technical-site-auditor'
				),
				$skipped_reused
			);
		}

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of entries that could not be restored */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		} elseif ( 0 === $restored && $expected > 0 ) {
			$message .= ' ' . __( 'Nothing needed restoring, so the undo is complete.', 'technical-site-auditor' );
		}

		return array(
			'success' => $success,
			'message' => $message,
		);
	}
}
