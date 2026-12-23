<?php
/**
 * Fixer: Empty the 404 Log.
 *
 * Deletes every entry of the 404 log ({prefix}wtsa_404_log, written by
 * WTSA_404_Monitor), once. Entries the user chose to ignore are kept: they
 * record a decision, and deleting them would bring every ignored address
 * back with its next hit.
 *
 * One-time and NOT revertible, said so in the confirmation: the log is a
 * diagnostic record that prunes itself after 30 days, not site data. Backing
 * it up would keep exactly what the user asked to remove. The run leaves a
 * history record only. Logging itself continues - it is switched off under
 * Settings → Advanced.
 *
 * Nothing on the site changes (no rule, no page), so no page cache is
 * purged: a one-time cleanup of type 'database'.
 *
 * @package WTSA
 * @since   3.4.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Clean_404_Log class.
 */
class WTSA_Fixer_Clean_404_Log extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_404_log';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Empty the 404 Log', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Deletes the logged "not found" (404) requests, once. Addresses you chose to ignore stay ignored. The log is a diagnostic record, not site data: it is not backed up and cannot be restored. Logging continues afterwards; switch it off under Settings → Advanced.', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'database';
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
	 * Claims no issue type: emptying the log fixes no 404.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array();
	}

	/**
	 * No state option: a one-time run records wtsa_last_clean_404_log_run.
	 *
	 * @return null
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * A one-time cleanup: never "active", re-runnable.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * Deleted log entries are not backed up, so there is nothing to undo.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return false;
	}

	/**
	 * Irreversible deletion: always ask first.
	 *
	 * @return string
	 */
	public function get_confirm_text() {
		return __( 'Permanently deletes every entry of the 404 log, including the addresses the last scan reported. Addresses you chose to ignore stay ignored. No backup is made and this cannot be undone. Continue?', 'technical-site-auditor' );
	}

	/**
	 * Entries the run would delete.
	 *
	 * @return int
	 */
	private function count_entries() {
		if ( ! class_exists( 'WTSA_404_Monitor' ) || ! WTSA_404_Monitor::table_exists() ) {
			return 0;
		}

		return WTSA_404_Monitor::count_rows( array( 'status' => WTSA_404_Monitor::STATUS_OPEN ) )
			+ WTSA_404_Monitor::count_rows( array( 'status' => WTSA_404_Monitor::STATUS_REDIRECTED ) );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->count_entries() > 0;
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! class_exists( 'WTSA_404_Monitor' ) || ! WTSA_404_Monitor::table_exists() ) {
			return __( 'The 404 log table does not exist yet. It is created the next time a plugin page is opened in wp-admin.', 'technical-site-auditor' );
		}

		return __( 'The 404 log is empty, so there is nothing to delete.', 'technical-site-auditor' );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->can_apply() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$deleted = WTSA_404_Monitor::clear();

		// History record only: nothing can be restored.
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of log entries */
				_n( 'Deleted %d entry of the 404 log', 'Deleted %d entries of the 404 log', $deleted, 'technical-site-auditor' ),
				$deleted
			),
			array( 'deleted' => $deleted ),
			max( 1, $deleted ),
			false
		);

		if ( $backup_id ) {
			$this->backup->mark_reverted( $backup_id );
		}

		update_option( 'wtsa_last_' . $this->get_action() . '_run', time(), false );

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: number of log entries */
				_n( 'Deleted %d entry of the 404 log. This cannot be undone (the log is not backed up).', 'Deleted %d entries of the 404 log. This cannot be undone (the log is not backed up).', $deleted, 'technical-site-auditor' ),
				$deleted
			),
		);
	}

	/**
	 * Nothing to revert: deleted log entries are not backed up.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		unset( $backup_data );

		return array(
			'success' => false,
			'message' => __( 'Deleted 404 log entries cannot be restored - they were not backed up, because the log is a diagnostic record rather than site data.', 'technical-site-auditor' ),
		);
	}
}
