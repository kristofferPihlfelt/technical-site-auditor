<?php
/**
 * Clean Action Scheduler Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_Action_Scheduler class.
 *
 * Two parts:
 *
 * 1. Ongoing (the option wtsa_clean_action_scheduler): Action Scheduler's
 *    own cleaner keeps finished actions for 7 days instead of 30, through
 *    the action_scheduler_retention_period filter registered at file scope.
 *    This is what keeps the table small from now on.
 * 2. Once, when applied: completed, failed and canceled actions older than
 *    7 days are deleted right away - the same rows Action Scheduler's
 *    delete_old_actions() removes with the new retention, but in large
 *    batches and with a row backup (object types 'as_action' and 'as_log',
 *    captured per batch immediately before that batch is deleted), so the
 *    deletion can be undone for 30 days. delete_old_actions() itself works
 *    in batches of 20 per queue run and gives no way to capture what it
 *    deletes, which is why the rows are selected and deleted here.
 *
 * Pending and in-progress actions are never touched.
 *
 * Revert switches the 7-day retention off again and puts the backed-up
 * actions and their log entries back.
 */
class WTSA_Fixer_Clean_Action_Scheduler extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_clean_action_scheduler';

	/**
	 * Retention set by the fix.
	 *
	 * @var int
	 */
	const RETENTION_DAYS = 7;

	/**
	 * Actions per batch.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 500;

	/**
	 * Seconds the one-time purge may take in one request.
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
		return 'clean_action_scheduler';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Clean Up Action Scheduler', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Keep finished Action Scheduler entries (used by WooCommerce and many other plugins) for 7 days instead of 30, and delete completed, failed and canceled entries older than 7 days now. Pending actions are never touched. The deleted entries are backed up and can be restored from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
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
		return array( 'action_scheduler_bloat' );
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Revertible: the retention option is switched off and the backed-up rows
	 * are re-inserted.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Action Scheduler table names.
	 *
	 * @return array { actions: string, logs: string }
	 */
	private function tables() {
		global $wpdb;

		return array(
			'actions' => $wpdb->prefix . 'actionscheduler_actions',
			'logs'    => $wpdb->prefix . 'actionscheduler_logs',
		);
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Whether Action Scheduler (its tables) is present.
	 *
	 * @return bool
	 */
	private function has_action_scheduler() {
		$tables = $this->tables();

		return $this->table_exists( $tables['actions'] );
	}

	/**
	 * Cutoff for "older than 7 days" (GMT, like the table's dates).
	 *
	 * @return string
	 */
	private function cutoff() {
		return gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * WHERE clause selecting finished actions older than the cutoff.
	 *
	 * Completed and failed actions are dated by their last attempt; canceled
	 * ones (never attempted) by their scheduled date.
	 *
	 * @return string SQL with one %s placeholder (the cutoff).
	 */
	private function old_actions_where() {
		return "status IN ('complete','failed','canceled')
			AND COALESCE( NULLIF( last_attempt_gmt, '0000-00-00 00:00:00' ), scheduled_date_gmt ) < %s";
	}

	/**
	 * Count finished actions older than 7 days.
	 *
	 * @return int
	 */
	public function count_old_actions() {
		global $wpdb;

		if ( ! $this->has_action_scheduler() ) {
			return 0;
		}

		$tables = $this->tables();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$tables['actions']} WHERE " . $this->old_actions_where(), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- old_actions_where() is a fixed clause with %s placeholders only.
				$this->cutoff()
			)
		);
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active() && $this->has_action_scheduler() && $this->backup->rows_table_exists();
	}

	/**
	 * Why the fix cannot be applied.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active: Action Scheduler keeps finished entries for 7 days.', 'technical-site-auditor' );
		}

		if ( ! $this->has_action_scheduler() ) {
			return __( 'Action Scheduler is not installed on this site (no plugin that bundles it is active).', 'technical-site-auditor' );
		}

		return __( 'The backup table is missing, so the deleted entries could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		if ( ! $this->can_apply() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		wp_raise_memory_limit( 'admin' );

		$tables    = $this->tables();
		$has_logs  = $this->table_exists( $tables['logs'] );
		$total     = $this->count_old_actions();
		$cutoff    = $this->cutoff();
		$deadline  = microtime( true ) + self::TIME_BUDGET;

		// Parent record first: every captured row references it.
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of actions */
				__( 'Action Scheduler: 7-day retention, %d old entries deleted', 'technical-site-auditor' ),
				$total
			),
			array(
				'previous_option'  => get_option( self::OPTION, null ),
				'count'            => 0,
				'capture_complete' => false,
			),
			$total,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'previous_option'  => get_option( self::OPTION, null ),
				'count'            => 0,
				'capture_complete' => false,
			)
		);

		$deleted          = 0;
		$capture_complete = true;
		$timed_out        = false;

		while ( true ) {
			if ( microtime( true ) >= $deadline ) {
				$timed_out = true;
				break;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$tables['actions']} WHERE " . $this->old_actions_where() . ' ORDER BY action_id ASC LIMIT %d', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- old_actions_where() is a fixed clause with %s placeholders only.
					$cutoff,
					self::BATCH_SIZE
				),
				ARRAY_A
			);

			if ( empty( $rows ) ) {
				break;
			}

			$ids          = array_map( 'absint', wp_list_pluck( $rows, 'action_id' ) );
			$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$log_rows     = array();

			if ( $has_logs ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$log_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$tables['logs']} WHERE action_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$ids
					),
					ARRAY_A
				);
			}

			// Capture this batch immediately before deleting it.
			$stored = $this->backup->store_rows( $backup_id, 'as_action', $rows );

			if ( ! is_wp_error( $stored ) && ! empty( $log_rows ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'as_log', $log_rows );
			}

			if ( is_wp_error( $stored ) ) {
				// Nothing of this batch is deleted without a backup; what was
				// captured backs up the batches already deleted and is kept
				// (the clean_spam_comments reference implementation).
				$capture_complete = false;
				break;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$batch_deleted = $wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$tables['actions']} WHERE action_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$ids
				)
			);

			if ( $has_logs ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$wpdb->query(
					$wpdb->prepare(
						"DELETE FROM {$tables['logs']} WHERE action_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$ids
					)
				);
			}

			if ( false === $batch_deleted || 0 === (int) $batch_deleted ) {
				break;
			}

			$deleted += (int) $batch_deleted;
		}

		update_option( self::OPTION, true );

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'previous_option'  => null,
				'count'            => $deleted,
				'capture_complete' => $capture_complete,
			)
		);

		$message = sprintf(
			/* translators: 1: retention days, 2: deleted entries */
			__( 'Action Scheduler now keeps finished entries for %1$d days, and %2$d completed, failed or canceled entries older than that were deleted. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			self::RETENTION_DAYS,
			$deleted
		);

		$remaining = $this->count_old_actions();

		if ( $remaining > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: entries left */
				__( '%d older entries are left; Action Scheduler\'s own cleanup removes them over the coming days with the new 7-day setting (those deletions are its own and have no backup here).', 'technical-site-auditor' ),
				$remaining
			);

			if ( ! $capture_complete ) {
				$message .= ' ' . __( 'This run stopped early because the backup reached its size limit.', 'technical-site-auditor' );
			} elseif ( $timed_out ) {
				$message .= ' ' . __( 'This run stopped early to stay within the request time limit.', 'technical-site-auditor' );
			}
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
	 * @param array $backup_data        Backup data.
	 * @param int   $fallback_backup_id Backup record ID.
	 * @return array
	 */
	public function revert( $backup_data, $fallback_backup_id = 0 ) {
		global $wpdb;

		delete_option( self::OPTION );

		$backup_id = isset( $backup_data['backup_id'] ) ? (int) $backup_data['backup_id'] : (int) $fallback_backup_id;
		$tables    = $this->tables();

		if ( $backup_id <= 0 || 0 === $this->backup->count_rows( $backup_id ) || ! $this->has_action_scheduler() ) {
			return array(
				'success' => true,
				'message' => __( 'Action Scheduler keeps finished entries for its default 30 days again. No deleted entries are left to restore (none were deleted, the 30-day undo window has passed, or Action Scheduler is no longer installed).', 'technical-site-auditor' ),
			);
		}

		$has_logs = $this->table_exists( $tables['logs'] );
		$restored = array();
		$skipped  = 0;
		$failed   = 0;
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'as_action', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id  = $row['id'];
				$action    = $row['data'];
				$action_id = isset( $action['action_id'] ) ? (int) $action['action_id'] : 0;

				if ( $action_id <= 0 ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT action_id FROM {$tables['actions']} WHERE action_id = %d", $action_id ) );

				if ( $exists ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( false === $wpdb->insert( $tables['actions'], $action ) ) {
					++$failed;
					continue;
				}

				$restored[ $action_id ] = true;
			}
		} while ( ! empty( $rows ) );

		if ( $has_logs ) {
			$after_id = 0;
			do {
				$rows = $this->backup->get_rows( $backup_id, 'as_log', $after_id, 500 );

				foreach ( $rows as $row ) {
					$after_id = $row['id'];
					$log      = $row['data'];

					if ( empty( $log['action_id'] ) || ! isset( $restored[ (int) $log['action_id'] ] ) ) {
						continue;
					}

					$log_id = isset( $log['log_id'] ) ? (int) $log['log_id'] : 0;

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					if ( $log_id > 0 && $wpdb->get_var( $wpdb->prepare( "SELECT log_id FROM {$tables['logs']} WHERE log_id = %d", $log_id ) ) ) {
						unset( $log['log_id'] );
					}

					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$wpdb->insert( $tables['logs'], $log );
				}
			} while ( ! empty( $rows ) );
		}

		$message = sprintf(
			/* translators: 1: restored entries, 2: skipped entries */
			__( 'Action Scheduler keeps finished entries for its default 30 days again, and %1$d deleted entries were restored (%2$d skipped because an entry with the same ID exists). Restored entries older than 30 days are removed again by Action Scheduler\'s own cleanup.', 'technical-site-auditor' ),
			count( $restored ),
			$skipped
		);

		if ( $failed > 0 ) {
			// The option is already off; put it back so the record stays
			// consistent with "still active" and a retry is possible.
			update_option( self::OPTION, true );

			$message = sprintf(
				/* translators: %d: entries that failed */
				__( '%d entries could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => 0 === $failed,
			'message' => $message,
		);
	}
}

/**
 * Shorten Action Scheduler's retention period while the fix is on.
 *
 * @param int $period Retention in seconds (Action Scheduler default: 30 days).
 * @return int
 */
function wtsa_action_scheduler_retention_period( $period ) {
	if ( ! get_option( 'wtsa_clean_action_scheduler' ) ) {
		return $period;
	}

	$ours = WTSA_Fixer_Clean_Action_Scheduler::RETENTION_DAYS * DAY_IN_SECONDS;

	// Never lengthen a shorter period another plugin or the site set.
	return ( (int) $period > 0 && (int) $period < $ours ) ? (int) $period : $ours;
}

/**
 * Register the retention filter.
 *
 * @return void
 */
function wtsa_clean_action_scheduler_init() {
	add_filter( 'action_scheduler_retention_period', 'wtsa_action_scheduler_retention_period', 20 );
}

// Required from wtsa_init() on 'init' priority 5: run now when init is under
// way, never as add_action( 'init', ..., 1 ) alone (wiring rule 5).
if ( did_action( 'init' ) ) {
	wtsa_clean_action_scheduler_init();
} else {
	add_action( 'init', 'wtsa_clean_action_scheduler_init', 1 );
}
