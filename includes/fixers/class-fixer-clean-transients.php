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
 *
 * Deletes expired transient rows straight from the database, the way core's
 * delete_expired_transients() does - NOT through delete_transient().
 *
 * delete_transient() is the wrong tool here: with a persistent object cache
 * it only clears the cache entry (core option.php), so the stale database
 * rows that this fix is about stayed where they were, the run reported
 * "Removed 0" and a fresh backup record was written every time. It also only
 * deletes a timeout row when the value row exists, so orphaned timeout rows
 * were never cleaned.
 *
 * What one run deletes, in batches of BATCH_SIZE timeout rows:
 *
 * - expired _transient_timeout_* rows in the options table, together with
 *   their _transient_* value rows;
 * - the same for _site_transient_timeout_* / _site_transient_* rows in the
 *   options table (single site);
 * - orphaned timeout rows (expired, value row already gone) - they match the
 *   same query, so they are removed along the way;
 * - on multisite, on the main site only: expired site transients in the
 *   network's sitemeta table.
 *
 * Every batch is captured into the row backup immediately before it is
 * deleted (object types 'option' and 'site_meta').
 */
class WTSA_Fixer_Clean_Transients extends WTSA_Fixer_Base {

	/**
	 * Timeout rows handled per batch (value rows come on top).
	 *
	 * @var int
	 */
	const BATCH_SIZE = 500;

	/**
	 * Seconds one run may spend before it stops and asks for another run.
	 *
	 * @var int
	 */
	const TIME_BUDGET = 20;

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
		return __( 'Delete expired transients (temporary cached values whose expiry time has passed) from the database, including leftover expiry rows whose value is already gone. WordPress normally does this once a day; this catches up when that cleanup has not been running. The deleted rows are backed up and can be restored from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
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
		return array( 'clean_transients' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && $this->count_expired_transients() > 0;
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->backup->rows_table_exists() ) {
			return __( 'The backup table is missing, so the deleted rows could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
		}

		return __( 'No expired transients found in the database.', 'technical-site-auditor' );
	}

	/**
	 * Whether the network's sitemeta table is cleaned from this request.
	 *
	 * @return bool
	 */
	private function cleans_sitemeta() {
		global $wpdb;

		return is_multisite()
			&& ! empty( $wpdb->sitemeta )
			&& function_exists( 'is_main_site' )
			&& is_main_site();
	}

	/**
	 * The two transient families stored in the options table.
	 *
	 * @return array[] Each { timeout: string, value: string }.
	 */
	private static function option_families() {
		return array(
			array(
				'timeout' => '_transient_timeout_',
				'value'   => '_transient_',
			),
			array(
				'timeout' => '_site_transient_timeout_',
				'value'   => '_site_transient_',
			),
		);
	}

	/**
	 * Count expired transients (timeout rows whose time has passed).
	 *
	 * The same rows the checker counts: _transient_timeout_* and
	 * _site_transient_timeout_* in the options table, plus sitemeta on the
	 * multisite main site.
	 *
	 * @return int
	 */
	public function count_expired_transients() {
		global $wpdb;

		$time = time();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options}
				WHERE (option_name LIKE %s OR option_name LIKE %s)
				AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
				$time
			)
		);

		if ( $this->cleans_sitemeta() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$count += (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->sitemeta}
					WHERE meta_key LIKE %s AND meta_value < %d",
					$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
					$time
				)
			);
		}

		return $count;
	}

	/**
	 * Delete one batch of expired transients from the options table.
	 *
	 * @param int    $backup_id Backup ID.
	 * @param array  $family    { timeout, value } prefixes.
	 * @param int    $time      Expiry reference time.
	 * @param array  $run       Run state (deleted, transients, too_large), updated.
	 * @return bool True when the batch deleted something (call again), false when done.
	 */
	private function delete_option_batch( $backup_id, array $family, $time, array &$run ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$timeouts = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options}
				WHERE option_name LIKE %s AND option_value < %d
				ORDER BY option_id ASC
				LIMIT %d",
				$wpdb->esc_like( $family['timeout'] ) . '%',
				$time,
				self::BATCH_SIZE
			)
		);

		if ( empty( $timeouts ) ) {
			return false;
		}

		$names = array();

		foreach ( $timeouts as $timeout_name ) {
			$names[] = $timeout_name;
			$names[] = $family['value'] . substr( $timeout_name, strlen( $family['timeout'] ) );
		}

		$placeholders = implode( ',', array_fill( 0, count( $names ), '%s' ) );

		// Capture the batch (value rows that no longer exist simply are not
		// returned - those are the orphaned timeouts).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$names
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return false;
		}

		$stored = $this->backup->store_rows( $backup_id, 'option', $rows );

		if ( is_wp_error( $stored ) ) {
			// Nothing of this batch is deleted without a backup. What was
			// captured before backs up the batches already deleted, so it is
			// kept (see clean_spam_comments, the reference implementation).
			$run['too_large'] = true;
			return false;
		}

		$row_names    = wp_list_pluck( $rows, 'option_name' );
		$placeholders = implode( ',', array_fill( 0, count( $row_names ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$row_names
			)
		);

		if ( false === $deleted || 0 === (int) $deleted ) {
			$run['error'] = ( false === $deleted );
			return false;
		}

		// Keep the options cache in step with the table (works with and
		// without a persistent object cache).
		foreach ( $row_names as $name ) {
			wp_cache_delete( $name, 'options' );
		}

		$run['deleted']    += (int) $deleted;
		$run['transients'] += count( $timeouts );

		return true;
	}

	/**
	 * Delete one batch of expired site transients from sitemeta (multisite).
	 *
	 * @param int   $backup_id Backup ID.
	 * @param int   $time      Expiry reference time.
	 * @param array $run       Run state, updated.
	 * @return bool True when the batch deleted something.
	 */
	private function delete_sitemeta_batch( $backup_id, $time, array &$run ) {
		global $wpdb;

		$timeout_prefix = '_site_transient_timeout_';
		$value_prefix   = '_site_transient_';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$timeouts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT meta_key, site_id FROM {$wpdb->sitemeta}
				WHERE meta_key LIKE %s AND meta_value < %d
				ORDER BY meta_id ASC
				LIMIT %d",
				$wpdb->esc_like( $timeout_prefix ) . '%',
				$time,
				self::BATCH_SIZE
			),
			ARRAY_A
		);

		if ( empty( $timeouts ) ) {
			return false;
		}

		$ids = array();

		foreach ( $timeouts as $timeout ) {
			$value_key = $value_prefix . substr( $timeout['meta_key'], strlen( $timeout_prefix ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$pair = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key IN (%s, %s)",
					(int) $timeout['site_id'],
					$timeout['meta_key'],
					$value_key
				),
				ARRAY_A
			);

			foreach ( (array) $pair as $row ) {
				$ids[ (int) $row['meta_id'] ] = $row;
			}
		}

		if ( empty( $ids ) ) {
			return false;
		}

		$stored = $this->backup->store_rows( $backup_id, 'site_meta', array_values( $ids ) );

		if ( is_wp_error( $stored ) ) {
			$run['too_large'] = true;
			return false;
		}

		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->sitemeta} WHERE meta_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				array_keys( $ids )
			)
		);

		if ( false === $deleted || 0 === (int) $deleted ) {
			$run['error'] = ( false === $deleted );
			return false;
		}

		foreach ( $ids as $row ) {
			wp_cache_delete( (int) $row['site_id'] . ':' . $row['meta_key'], 'site-options' );
		}

		$run['deleted']    += (int) $deleted;
		$run['transients'] += count( $timeouts );

		return true;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$total = $this->count_expired_transients();

		if ( 0 === $total ) {
			return array(
				'success' => true,
				'message' => __( 'No expired transients found in the database.', 'technical-site-auditor' ),
			);
		}

		// Parent backup first: every captured row references it.
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of transients */
				__( 'Removed %d expired transients', 'technical-site-auditor' ),
				$total
			),
			array( 'count' => $total ),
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
		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => 0,
				'rows'             => 0,
				'capture_complete' => false,
			)
		);

		$time     = time();
		$deadline = microtime( true ) + self::TIME_BUDGET;
		$run      = array(
			'deleted'    => 0,
			'transients' => 0,
			'too_large'  => false,
			'error'      => false,
		);

		foreach ( self::option_families() as $family ) {
			while ( ! $run['too_large'] && microtime( true ) < $deadline && $this->delete_option_batch( $backup_id, $family, $time, $run ) ) {
				// Each call captures and deletes one batch.
			}
		}

		if ( $this->cleans_sitemeta() ) {
			while ( ! $run['too_large'] && microtime( true ) < $deadline && $this->delete_sitemeta_batch( $backup_id, $time, $run ) ) {
				// Each call captures and deletes one batch.
			}
		}

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		$remaining = $this->count_expired_transients();

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => $run['transients'],
				'rows'             => $run['deleted'],
				'capture_complete' => ! $run['too_large'],
			)
		);

		if ( 0 === $run['deleted'] ) {
			// Nothing was deleted: close the empty record instead of leaving
			// an "applied" entry that undoes nothing.
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => $run['too_large']
					? __( 'The expired transients could not be backed up, so nothing was removed. No data was lost.', 'technical-site-auditor' )
					: __( 'No expired transient could be removed (database error). No data was lost.', 'technical-site-auditor' ),
			);
		}

		$message = sprintf(
			/* translators: 1: number of transients, 2: number of database rows */
			__( 'Removed %1$d expired transients (%2$d database rows). It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			$run['transients'],
			$run['deleted']
		);

		if ( $remaining > 0 ) {
			$message .= ' ' . ( $run['too_large']
				? sprintf(
					/* translators: %d: expired transients left */
					__( 'The backup reached its size limit, so %d expired transients were left in place untouched. Run this fix again to continue.', 'technical-site-auditor' ),
					$remaining
				)
				: sprintf(
					/* translators: %d: expired transients left */
					__( '%d expired transients remain; run this fix again to continue.', 'technical-site-auditor' ),
					$remaining
				) );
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
	 * Re-inserts the captured rows with their original autoload values. Rows
	 * whose name meanwhile exists again are skipped - a fresh transient with
	 * the same name must not be clobbered. When every row is skipped there is
	 * nothing left to do, which is reported as a success.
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

		$restored = 0;
		$skipped  = 0;
		$failed   = 0;

		// Options table rows.
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'option', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$option   = $row['data'];

				if ( empty( $option['option_name'] ) ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT option_id FROM {$wpdb->options} WHERE option_name = %s",
						$option['option_name']
					)
				);

				if ( $exists ) {
					++$skipped;
					continue;
				}

				$insert = array(
					'option_name'  => $option['option_name'],
					'option_value' => isset( $option['option_value'] ) ? $option['option_value'] : '',
					'autoload'     => isset( $option['autoload'] ) ? $option['autoload'] : 'off',
				);
				$format = array( '%s', '%s', '%s' );

				// Put the row back under its original ID while that ID is
				// still free (records written before 3.3.0 have no ID).
				if ( ! empty( $option['option_id'] ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$id_taken = (int) $wpdb->get_var(
						$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_id = %d", (int) $option['option_id'] )
					);

					if ( 0 === $id_taken ) {
						$insert['option_id'] = (int) $option['option_id'];
						$format[]            = '%d';
					}
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$result = $wpdb->insert( $wpdb->options, $insert, $format );

				if ( false === $result ) {
					++$failed;
					continue;
				}

				++$restored;
				wp_cache_delete( $option['option_name'], 'options' );
			}
		} while ( ! empty( $rows ) );

		// Network sitemeta rows (multisite main site).
		if ( is_multisite() && ! empty( $wpdb->sitemeta ) ) {
			$after_id = 0;
			do {
				$rows = $this->backup->get_rows( $backup_id, 'site_meta', $after_id, 500 );

				foreach ( $rows as $row ) {
					$after_id = $row['id'];
					$meta     = $row['data'];

					if ( empty( $meta['meta_key'] ) || ! isset( $meta['site_id'] ) ) {
						++$skipped;
						continue;
					}

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$exists = (int) $wpdb->get_var(
						$wpdb->prepare(
							"SELECT meta_id FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s",
							(int) $meta['site_id'],
							$meta['meta_key']
						)
					);

					if ( $exists ) {
						++$skipped;
						continue;
					}

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$result = $wpdb->insert(
						$wpdb->sitemeta,
						array(
							'site_id'    => (int) $meta['site_id'],
							'meta_key'   => $meta['meta_key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
							'meta_value' => isset( $meta['meta_value'] ) ? $meta['meta_value'] : '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_value
						),
						array( '%d', '%s', '%s' )
					);

					if ( false === $result ) {
						++$failed;
						continue;
					}

					++$restored;
					wp_cache_delete( (int) $meta['site_id'] . ':' . $meta['meta_key'], 'site-options' );
				}
			} while ( ! empty( $rows ) );
		}

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		// A partial restore (a database error halfway) must not be reported as a
		// success: the caller marks the backup as reverted on success, which
		// would block any retry. Re-running is safe - every insert checks first.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: restored rows, 2: backed-up rows, 3: skipped rows */
			__( 'Restored %1$d of %2$d transient rows (%3$d skipped because a transient with the same name exists again).', 'technical-site-auditor' ),
			$restored,
			$expected,
			$skipped
		);

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of rows that could not be restored */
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
