<?php
/**
 * Delete Readme Fixer.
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
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Delete readme.html to hide WordPress version', 'technical-site-auditor' );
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
		$readme_path = ABSPATH . 'readme.html';
		return file_exists( $readme_path ) && is_writable( $readme_path );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$readme_path = ABSPATH . 'readme.html';

		if ( ! file_exists( $readme_path ) ) {
			return array(
				'success' => true,
				'message' => __( 'readme.html does not exist.', 'technical-site-auditor' ),
			);
		}

		// Create backup with file content (even though we can't fully restore).
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'path'    => $readme_path,
				'content' => file_get_contents( $readme_path ),
			),
			1,
			false // Cannot revert.
		);

		$result = wp_delete_file( $readme_path );

		// Check if file was deleted.
		if ( file_exists( $readme_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to delete readme.html.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'readme.html deleted successfully. Note: It may return after WordPress updates.', 'technical-site-auditor' ),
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
			'message' => __( 'Cannot restore deleted file. The file will be recreated on next WordPress update.', 'technical-site-auditor' ),
		);
	}
}
