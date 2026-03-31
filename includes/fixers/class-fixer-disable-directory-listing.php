<?php
/**
 * Disable Directory Listing Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Directory_Listing class.
 *
 * Disables directory listing via .htaccess.
 */
class WTSA_Fixer_Disable_Directory_Listing extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_directory_listing';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable directory listing (browsing)', 'technical-site-auditor' );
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
		return array( 'directory_listing' );
	}

	/**
	 * Check if fix is currently active.
	 *
	 * @return bool
	 */
	public function is_active() {
		$htaccess_path = ABSPATH . '.htaccess';

		if ( ! file_exists( $htaccess_path ) ) {
			return false;
		}

		$content = file_get_contents( $htaccess_path );

		// Check for our marker or the directive itself.
		return strpos( $content, '# WTSA Disable Directory Listing' ) !== false
			|| preg_match( '/^\s*Options\s+.*-Indexes/mi', $content );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Already active.
		if ( $this->is_active() ) {
			return false;
		}

		// Check if .htaccess is writable.
		$htaccess_path = ABSPATH . '.htaccess';
		if ( file_exists( $htaccess_path ) && ! is_writable( $htaccess_path ) ) {
			return false;
		}

		// Check if directory is writable (for creating .htaccess).
		if ( ! file_exists( $htaccess_path ) && ! is_writable( ABSPATH ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Get status info with specific reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - directory listing is already disabled', 'technical-site-auditor' ),
			);
		}

		$htaccess_path = ABSPATH . '.htaccess';
		if ( file_exists( $htaccess_path ) && ! is_writable( $htaccess_path ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Cannot apply - .htaccess is not writable', 'technical-site-auditor' ),
			);
		}

		if ( ! file_exists( $htaccess_path ) && ! is_writable( ABSPATH ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Cannot apply - root directory is not writable', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$htaccess_path = ABSPATH . '.htaccess';

		// Read existing content.
		$existing_content = '';
		if ( file_exists( $htaccess_path ) ) {
			$existing_content = file_get_contents( $htaccess_path );
		}

		// Create backup.
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'file_path'        => $htaccess_path,
				'original_content' => $existing_content,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Add disable indexes rule.
		$rules = "\n# WTSA Disable Directory Listing\n";
		$rules .= "Options -Indexes\n";
		$rules .= "# End WTSA Disable Directory Listing\n";

		$new_content = $existing_content . $rules;

		// Write to file.
		$result = file_put_contents( $htaccess_path, $new_content );

		if ( false === $result ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to write to .htaccess file.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'Directory listing has been disabled.', 'technical-site-auditor' ),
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
		$htaccess_path = ABSPATH . '.htaccess';

		if ( ! empty( $backup_data['original_content'] ) ) {
			// Restore original content.
			$result = file_put_contents( $htaccess_path, $backup_data['original_content'] );
		} else {
			// Remove only our rules.
			if ( file_exists( $htaccess_path ) ) {
				$content = file_get_contents( $htaccess_path );
				$content = preg_replace(
					'/\n?# WTSA Disable Directory Listing.*?# End WTSA Disable Directory Listing\n?/s',
					'',
					$content
				);
				$result = file_put_contents( $htaccess_path, $content );
			} else {
				$result = true;
			}
		}

		if ( false === $result ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to revert .htaccess changes.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'Directory listing rule removed.', 'technical-site-auditor' ),
		);
	}
}
