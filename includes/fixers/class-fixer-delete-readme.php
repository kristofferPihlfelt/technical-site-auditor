<?php
/**
 * Delete Readme Fixer.
 *
 * Deletes readme.html from the WordPress root. Current WordPress releases no
 * longer print the version number in it, but the file still confirms that
 * the site runs WordPress. Core updates put it back.
 *
 * State is the file itself: active = the file is missing. The undo record
 * (with the file content) is only written after the delete succeeded.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Delete_Readme class.
 */
class WTSA_Fixer_Delete_Readme extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'delete_readme';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Delete readme.html', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Delete readme.html from the WordPress root. It no longer contains the version number in current releases, but it confirms that the site runs WordPress. WordPress core updates restore the file, so run this again after an update (or block the file at server level). Low-priority hardening.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Delete readme.html, which confirms the site runs WordPress. Core updates restore it.', 'technical-site-auditor' );
	}

	/**
	 * Get fix type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'file';
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'security';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'readme_exists' );
	}

	/**
	 * No option: the state is whether the file exists.
	 *
	 * @return null
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * The 3.2 bookkeeping option, deleted when the fix is undone.
	 *
	 * @return string[]
	 */
	public function get_legacy_option_names() {
		return array( 'wtsa_delete_readme' );
	}

	/**
	 * Deleting a file is state outside the database.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		return true;
	}

	/**
	 * Path of readme.html.
	 *
	 * @return string
	 */
	private function readme_path() {
		return trailingslashit( wp_normalize_path( ABSPATH ) ) . 'readme.html';
	}

	/**
	 * Active = readme.html is not there.
	 *
	 * A core update recreates the file, and the fix then reads inactive again
	 * (in 3.2 it stayed "active" forever and hid the re-detected issue).
	 *
	 * @return bool
	 */
	public function is_active() {
		return ! file_exists( $this->readme_path() );
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'readme.html does not exist, so there is nothing to delete.', 'technical-site-auditor' );
		}

		if ( class_exists( 'WTSA_Core' ) && method_exists( 'WTSA_Core', 'can_change_server_files' ) && ! WTSA_Core::can_change_server_files() ) {
			return __( 'On a multisite network only a super admin can delete readme.html, because the file belongs to every site in the network.', 'technical-site-auditor' );
		}

		// Deleting a file needs a writable directory, not a writable file.
		if ( ! wp_is_writable( dirname( $this->readme_path() ) ) ) {
			return __( 'readme.html cannot be deleted because the WordPress root directory is not writable by the web server. Delete it over SFTP or with your host\'s file manager.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return '' === $this->blocking_reason();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return $this->blocking_reason();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$reason = $this->blocking_reason();

		if ( '' !== $reason ) {
			return array(
				'success' => false,
				'message' => $reason,
			);
		}

		$path    = $this->readme_path();
		$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $content ) {
			return array(
				'success' => false,
				'message' => __( 'readme.html could not be read, so it was not deleted (its content is kept for the undo).', 'technical-site-auditor' ),
			);
		}

		wp_delete_file( $path );
		clearstatcache( true, $path );

		if ( file_exists( $path ) ) {
			return array(
				'success' => false,
				'message' => __( 'readme.html could not be deleted (the server refused). Nothing was changed. Delete it over SFTP or with your host\'s file manager.', 'technical-site-auditor' ),
			);
		}

		// Only now, with the file gone, is there something to undo.
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'path'    => $path,
				'content' => $content,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			// Put the file back rather than leave a change without an undo record.
			file_put_contents( $path, $content, LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so readme.html was restored. Please try again.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'readme.html was deleted. WordPress core updates put it back; the next scan reports it again when that happens. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Restores readme.html from the content stored in the undo record.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$path = ( is_array( $backup_data ) && ! empty( $backup_data['path'] ) ) ? (string) $backup_data['path'] : $this->readme_path();

		delete_option( 'wtsa_delete_readme' );

		if ( file_exists( $path ) ) {
			return array(
				'success' => true,
				'message' => __( 'readme.html already exists again (a WordPress update probably restored it), so there was nothing to restore.', 'technical-site-auditor' ),
			);
		}

		if ( empty( $backup_data['content'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'The undo record holds no copy of readme.html, so it cannot be restored here. The next WordPress core update puts the file back.', 'technical-site-auditor' ),
			);
		}

		if ( ! wp_is_writable( dirname( $path ) ) ) {
			return array(
				'success' => false,
				'message' => __( 'readme.html cannot be restored because the WordPress root directory is not writable.', 'technical-site-auditor' ),
			);
		}

		if ( false === file_put_contents( $path, $backup_data['content'], LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return array(
				'success' => false,
				'message' => __( 'readme.html could not be written.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'readme.html was restored.', 'technical-site-auditor' ),
		);
	}
}
