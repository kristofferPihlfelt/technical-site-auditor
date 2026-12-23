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
		return __( 'Permanently delete everything in the trash (posts, pages and comments). The deleted posts are backed up together with their metadata, categories and tags, comments, revisions and the menu items that pointed to them, and can be restored to the trash from Fixes → Applied & history for 30 days. Attachment files and data that other plugins delete along with a post (for example WooCommerce product variations or WPML translation links) are not backed up and are not restored.', 'technical-site-auditor' );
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
		// trashed_posts_exist (cleanup checker) was removed in 3.3 as a
		// duplicate of excessive_trash.
		return array( 'excessive_trash' );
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
	 * Declared here instead of in WTSA_Fixer_Base::one_time_cleanup_actions().
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * Check if can apply.
	 *
	 * Refuses when the row-backup table is missing: every deleted post would
	 * then be gone for good while the messages promise an undo.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && $this->count_trash() > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		global $wpdb;

		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'The backup table is missing, so the deleted posts could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' ),
			);
		}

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
	 * Capture rows for a batch of posts into the row backup.
	 *
	 * Captured per batch, immediately before the batch is deleted:
	 *
	 * - the trashed post rows, their post meta and term relationships;
	 * - their comments and comment meta (wp_delete_post() deletes them);
	 * - their revisions (wp_delete_post() deletes every revision of the
	 *   post) with the revisions' meta;
	 * - the nav menu items that point to the posts, with their meta and
	 *   their term relationship to the menu (core's
	 *   _wp_delete_post_menu_item() deletes them on 'delete_post');
	 * - 'post_parent_ref' rows recording which posts point at the posts that
	 *   are about to be deleted: wp_delete_post() re-parents same-type
	 *   children to the deleted post's own parent and detaches attachments,
	 *   and without these rows that side effect could not be undone.
	 *
	 * Revisions and menu items are stored as ordinary 'post' rows, so the
	 * restore path treats them exactly like the posts themselves.
	 *
	 * Not captured, and said so in every message: attachment FILES (deleted
	 * from disk when a trashed attachment is removed) and rows other plugins
	 * delete on their own 'delete_post' hooks (WooCommerce variations and
	 * lookup tables, HPOS order tables, WPML translation links, ...).
	 *
	 * @param int   $backup_id Backup ID.
	 * @param array $posts     Post rows (ARRAY_A, full columns).
	 * @param array $counts    Running counters (revisions, menu_items), updated.
	 * @return true|WP_Error True on success, WP_Error when storage failed / size guard tripped.
	 */
	private function capture_post_batch( $backup_id, array $posts, array &$counts ) {
		global $wpdb;

		$post_ids     = array_map( 'absint', wp_list_pluck( $posts, 'ID' ) );
		$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );

		// Revisions of the trashed posts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$revision_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_ids
			),
			ARRAY_A
		);

		// Menu items that link to the trashed posts (same query core's
		// _wp_delete_post_menu_item() runs through wp_get_associated_nav_menu_items()).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$menu_item_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} obj ON obj.post_id = p.ID AND obj.meta_key = '_menu_item_object_id'
				INNER JOIN {$wpdb->postmeta} typ ON typ.post_id = p.ID AND typ.meta_key = '_menu_item_type' AND typ.meta_value = 'post_type'
				WHERE p.post_type = 'nav_menu_item' AND obj.meta_value IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_map( 'strval', $post_ids )
			)
		);

		$menu_item_rows = array();
		$menu_item_ids  = array_values( array_diff( array_map( 'absint', (array) $menu_item_ids ), $post_ids ) );

		if ( ! empty( $menu_item_ids ) ) {
			$menu_placeholders = implode( ',', array_fill( 0, count( $menu_item_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$menu_item_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->posts} WHERE ID IN ({$menu_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$menu_item_ids
				),
				ARRAY_A
			);
		}

		// Every post row this batch deletes: the trashed posts plus the
		// revisions and menu items that go with them.
		$all_ids = array_values(
			array_unique(
				array_merge(
					$post_ids,
					array_map( 'absint', wp_list_pluck( (array) $revision_rows, 'ID' ) ),
					array_map( 'absint', wp_list_pluck( $menu_item_rows, 'ID' ) )
				)
			)
		);
		$all_placeholders = implode( ',', array_fill( 0, count( $all_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->postmeta} WHERE post_id IN ({$all_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$all_ids
			),
			ARRAY_A
		);

		// Term relationships: categories/tags of the posts and the menu
		// membership of the menu items.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$term_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->term_relationships} WHERE object_id IN ({$all_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$all_ids
			),
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$comment_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->comments} WHERE comment_post_ID IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_ids
			),
			ARRAY_A
		);

		// Children of the posts being deleted: core re-parents same-type children
		// and detaches attachments, so their original post_parent is captured.
		// Revisions are excluded - they are captured whole above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$parent_ref_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_parent FROM {$wpdb->posts} WHERE post_type <> 'revision' AND post_parent IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$post_ids
			),
			ARRAY_A
		);

		$comment_meta_rows = array();

		if ( ! empty( $comment_rows ) ) {
			$comment_ids          = array_map( 'absint', wp_list_pluck( $comment_rows, 'comment_ID' ) );
			$comment_placeholders = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$comment_meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->commentmeta} WHERE comment_id IN ({$comment_placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$comment_ids
				),
				ARRAY_A
			);
		}

		$sets = array(
			'post'              => array_merge( $posts, (array) $revision_rows, $menu_item_rows ),
			'post_meta'         => $meta_rows,
			'term_relationship' => $term_rows,
			'comment'           => $comment_rows,
			'comment_meta'      => $comment_meta_rows,
			'post_parent_ref'   => $parent_ref_rows,
		);

		foreach ( $sets as $object_type => $rows ) {
			if ( empty( $rows ) ) {
				continue;
			}

			$stored = $this->backup->store_rows( $backup_id, $object_type, $rows );

			if ( is_wp_error( $stored ) ) {
				return $stored;
			}
		}

		$counts['revisions']  += count( (array) $revision_rows );
		$counts['menu_items'] += count( $menu_item_rows );

		return true;
	}

	/**
	 * Apply the fix.
	 *
	 * Captures each batch of trashed posts (with meta, term relationships and
	 * comments) and trashed comments (with meta) into the row-level backup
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

		// Create the parent backup record first so captured rows can reference it.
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
				'posts'            => 0,
				'comments'         => 0,
				'capture_complete' => false,
				'captured_through' => 0,
			)
		);

		$capture_complete = true;
		$captured_through = 0;
		$deleted_posts    = 0;
		$deleted_comments = 0;
		$side_counts      = array(
			'revisions'  => 0,
			'menu_items' => 0,
		);

		// Delete trashed posts permanently, in batches, capturing each batch first.
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$trashed_posts = $wpdb->get_results(
				"SELECT * FROM {$wpdb->posts} WHERE post_status = 'trash' LIMIT 100",
				ARRAY_A
			);

			if ( empty( $trashed_posts ) ) {
				break;
			}

			$captured = $this->capture_post_batch( $backup_id, $trashed_posts, $side_counts );

			if ( is_wp_error( $captured ) ) {
				// The size guard tripped (or storage failed). Everything captured
				// so far is the only backup of the batches that are already
				// deleted, so it is kept; this batch is left in place because it
				// could not be backed up.
				$capture_complete = false;
				break;
			}

			$batch_deleted = 0;

			foreach ( $trashed_posts as $trashed_post ) {
				if ( wp_delete_post( (int) $trashed_post['ID'], true ) ) { // Force delete.
					++$batch_deleted;
				}
			}

			$deleted_posts   += $batch_deleted;
			$captured_through = max( $captured_through, max( array_map( 'absint', wp_list_pluck( $trashed_posts, 'ID' ) ) ) );

			// Stop if nothing could be deleted in this batch to avoid looping forever.
			if ( 0 === $batch_deleted ) {
				break;
			}
		} while ( true );

		// Delete trashed comments via wp_delete_comment() so counts, hooks,
		// caches and comment meta stay correct, in batches, capturing each
		// batch first. Skipped entirely when the row capture already failed:
		// nothing further may be deleted without a backup.
		do {
			if ( ! $capture_complete ) {
				break;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$trashed_comments = $wpdb->get_results(
				"SELECT * FROM {$wpdb->comments} WHERE comment_approved = 'trash' LIMIT 100",
				ARRAY_A
			);

			if ( empty( $trashed_comments ) ) {
				break;
			}

			$comment_ids  = array_map( 'absint', wp_list_pluck( $trashed_comments, 'comment_ID' ) );
			$placeholders = implode( ',', array_fill( 0, count( $comment_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->commentmeta} WHERE comment_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$comment_ids
				),
				ARRAY_A
			);

			$stored = $this->backup->store_rows( $backup_id, 'comment', $trashed_comments );

			if ( ! is_wp_error( $stored ) && ! empty( $meta_rows ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'comment_meta', $meta_rows );
			}

			if ( is_wp_error( $stored ) ) {
				// Keep what is already captured (it backs up the batches that
				// are already gone) and leave this batch in place.
				$capture_complete = false;
				break;
			}

			$batch_deleted = 0;

			foreach ( $trashed_comments as $trashed_comment ) {
				if ( wp_delete_comment( (int) $trashed_comment['comment_ID'], true ) ) {
					++$batch_deleted;
				}
			}

			$deleted_comments += $batch_deleted;

			if ( 0 === $batch_deleted ) {
				break;
			}
		} while ( true );

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'posts'            => $deleted_posts,
				'comments'         => $deleted_comments,
				'revisions'        => $side_counts['revisions'],
				'menu_items'       => $side_counts['menu_items'],
				'capture_complete' => $capture_complete,
				'captured_through' => $captured_through,
			)
		);

		$message = sprintf(
			/* translators: 1: posts count, 2: comments count, 3: revisions count, 4: menu items count */
			__( 'Deleted %1$d trashed posts and %2$d trashed comments, together with %3$d revisions and %4$d menu items that belonged to those posts.', 'technical-site-auditor' ),
			$deleted_posts,
			$deleted_comments,
			$side_counts['revisions'],
			$side_counts['menu_items']
		);

		$message .= ' ' . __( 'It can be undone from Fixes → Applied & history for 30 days: the posts return to the trash with their metadata, categories and tags, comments, revisions and menu items. Attachment files and data that other plugins delete along with a post (for example WooCommerce variations or WPML translation links) are not restored.', 'technical-site-auditor' );

		if ( ! $capture_complete ) {
			$message .= ' ' . sprintf(
				/* translators: %d: items left in the trash */
				__( 'The backup reached its size limit, so %d items were left in the trash untouched. Run this fix again to continue.', 'technical-site-auditor' ),
				$this->count_trash()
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
	 * Re-inserts the captured rows with their original IDs. Posts are restored
	 * with their captured post_status ('trash'), so restored items return to the
	 * trash — not to publish. Comments keep comment_approved exactly as captured.
	 *
	 * An ID that is taken again is skipped: AUTO_INCREMENT values can be reused
	 * (MariaDB and MySQL < 8.0 recompute the counter to MAX(id)+1 on restart).
	 * For that reason child rows — post meta, term relationships and comment
	 * meta — are only restored for the objects this run actually re-inserted;
	 * they must never be attached to a different live object that happens to
	 * hold the old ID.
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

		$expected_posts    = $this->backup->count_rows( $backup_id, 'post' );
		$expected_comments = $this->backup->count_rows( $backup_id, 'comment' );
		$expected          = $expected_posts + $expected_comments;

		if ( 0 === $this->backup->count_rows( $backup_id ) ) {
			return array(
				'success' => false,
				'message' => ! empty( $backup_data['too_large'] )
					? __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' )
					: __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$restored_posts       = 0;
		$restored_comments    = 0;
		$reparented           = 0;
		$skipped              = 0;
		$failed               = 0;
		$comment_post_ids     = array();
		$restored_post_ids    = array();
		$restored_parent_of   = array();
		$restored_comment_ids = array();
		$affected_tt_ids      = array();

		// 1. Restore post rows (batched) with original IDs and captured status ('trash').
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'post', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$post     = $row['data'];
				$post_id  = isset( $post['ID'] ) ? (int) $post['ID'] : 0;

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
				if ( false === $wpdb->insert( $wpdb->posts, $post ) ) {
					// A real database error, not a benign skip: the revert is
					// reported as failed so it is not marked as done.
					++$failed;
					continue;
				}

				++$restored_posts;
				$restored_post_ids[ $post_id ]  = true;
				$restored_parent_of[ $post_id ] = isset( $post['post_parent'] ) ? (int) $post['post_parent'] : 0;
				clean_post_cache( $post_id );
			}
		} while ( ! empty( $rows ) );

		// 2. Restore postmeta rows (batched) for restored posts only, keeping
		// original meta_ids where still free.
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

		// 3. Restore term relationships (batched) for restored posts only,
		// skipping pairs that already exist.
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'term_relationship', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$rel      = $row['data'];

				if ( empty( $rel['object_id'] ) || ! isset( $rel['term_taxonomy_id'] ) ) {
					continue;
				}

				$object_id = (int) $rel['object_id'];
				$tt_id     = (int) $rel['term_taxonomy_id'];

				if ( ! isset( $restored_post_ids[ $object_id ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT object_id FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d",
						$object_id,
						$tt_id
					)
				);

				if ( $exists ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( false !== $wpdb->insert( $wpdb->term_relationships, $rel ) ) {
					$affected_tt_ids[ $tt_id ] = true;
				}
			}
		} while ( ! empty( $rows ) );

		// wp_delete_post() decremented wp_term_taxonomy.count for every removed
		// relationship, so the counts have to be recalculated for the terms that
		// got their relationships back.
		$this->recount_terms( array_keys( $affected_tt_ids ) );

		// 4. Restore comment rows (batched) with comment_approved as captured.
		$after_id = 0;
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
					++$failed;
					continue;
				}

				++$restored_comments;
				$restored_comment_ids[ $comment_id ] = true;
				clean_comment_cache( $comment_id );

				if ( ! empty( $comment['comment_post_ID'] ) ) {
					$comment_post_ids[ (int) $comment['comment_post_ID'] ] = true;
				}
			}
		} while ( ! empty( $rows ) );

		// 5. Restore comment meta rows (batched) for restored comments only.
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

		// 6. Undo the re-parenting wp_delete_post() performed: same-type children
		// were moved to the deleted post's own parent and attachments were
		// detached. Only children whose parent was restored in this run are
		// touched, and only while they still hold the value core wrote — a parent
		// changed by hand since the deletion is left alone.
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'post_parent_ref', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id  = $row['id'];
				$ref       = $row['data'];
				$child_id  = isset( $ref['ID'] ) ? (int) $ref['ID'] : 0;
				$parent_id = isset( $ref['post_parent'] ) ? (int) $ref['post_parent'] : 0;

				if ( $child_id <= 0 || $parent_id <= 0 || ! isset( $restored_post_ids[ $parent_id ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$current = $wpdb->get_var(
					$wpdb->prepare( "SELECT post_parent FROM {$wpdb->posts} WHERE ID = %d", $child_id )
				);

				if ( null === $current ) {
					continue;
				}

				$current     = (int) $current;
				$grandparent = isset( $restored_parent_of[ $parent_id ] ) ? $restored_parent_of[ $parent_id ] : 0;

				if ( $current === $parent_id ) {
					continue;
				}

				// 0 covers detached attachments, $grandparent covers re-parented
				// children of the same post type.
				if ( 0 !== $current && $current !== $grandparent ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$updated = $wpdb->update(
					$wpdb->posts,
					array( 'post_parent' => $parent_id ),
					array( 'ID' => $child_id ),
					array( '%d' ),
					array( '%d' )
				);

				if ( false !== $updated ) {
					clean_post_cache( $child_id );
					++$reparented;
				}
			}
		} while ( ! empty( $rows ) );

		// Refresh comment counts for all affected posts.
		foreach ( array_keys( $comment_post_ids ) as $post_id ) {
			wp_update_comment_count( $post_id );
		}

		// A partial restore (a database error halfway) must not be reported as a
		// success: the caller marks the backup as reverted on success, which
		// would block any retry. Re-running the revert is safe - every insert
		// checks the primary key first.
		//
		// When every row was skipped (all IDs exist again, for example because
		// an earlier revert already put them back) there is nothing left to do:
		// that is a success, or the record would stay active and every retry
		// would answer "nothing could be restored" forever.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: restored posts (including revisions and menu items), 2: backed-up posts, 3: restored comments, 4: backed-up comments, 5: skipped items */
			__( 'Restored %1$d of %2$d post rows (trashed posts, their revisions and menu items) and %3$d of %4$d comments; the posts are back in the trash (%5$d skipped because a row with the same ID exists again).', 'technical-site-auditor' ),
			$restored_posts,
			$expected_posts,
			$restored_comments,
			$expected_comments,
			$skipped
		);

		if ( $success && 0 === $restored_posts + $restored_comments && $expected > 0 ) {
			$message .= ' ' . __( 'Nothing needed restoring: every backed-up row already exists again.', 'technical-site-auditor' );
		}

		$message .= ' ' . __( 'Attachment files and data other plugins removed along with the posts are not part of the backup.', 'technical-site-auditor' );

		if ( $reparented > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of child posts re-attached */
				__( '%d child items were re-attached to their original parent.', 'technical-site-auditor' ),
				$reparented
			);
		}

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of items that could not be restored */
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

	/**
	 * Recalculate term counts for a set of term_taxonomy_ids.
	 *
	 * @param array $tt_ids Term taxonomy IDs.
	 * @return void
	 */
	private function recount_terms( array $tt_ids ) {
		if ( empty( $tt_ids ) ) {
			return;
		}

		$by_taxonomy = array();

		foreach ( $tt_ids as $tt_id ) {
			$term = get_term_by( 'term_taxonomy_id', (int) $tt_id );

			if ( ! $term || is_wp_error( $term ) ) {
				continue;
			}

			$by_taxonomy[ $term->taxonomy ]['tt'][]   = (int) $tt_id;
			$by_taxonomy[ $term->taxonomy ]['term'][] = (int) $term->term_id;
		}

		foreach ( $by_taxonomy as $taxonomy => $ids ) {
			wp_update_term_count( $ids['tt'], $taxonomy );
			clean_term_cache( $ids['term'], $taxonomy );
		}
	}
}
