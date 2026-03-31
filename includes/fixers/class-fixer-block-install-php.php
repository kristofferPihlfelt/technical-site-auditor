<?php
/**
 * Block Install PHP Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_Install_Php class.
 *
 * Blocks access to wp-admin/install.php via .htaccess.
 */
class WTSA_Fixer_Block_Install_Php extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_install_php';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Block access to wp-admin/install.php', 'technical-site-auditor' );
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
		return array( 'install_php_accessible' );
	}

	/**
	 * Check if fix is currently active.
	 *
	 * @return bool
	 */
	public function is_active() {
		$htaccess_path = ABSPATH . 'wp-admin/.htaccess';

		if ( ! file_exists( $htaccess_path ) ) {
			return false;
		}

		$content = file_get_contents( $htaccess_path );
		return strpos( $content, '# WTSA Block install.php' ) !== false;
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

		// Check if wp-admin directory is writable.
		if ( ! is_writable( ABSPATH . 'wp-admin' ) ) {
			return false;
		}

		// Check if .htaccess exists and is writable, or can be created.
		$htaccess_path = ABSPATH . 'wp-admin/.htaccess';
		if ( file_exists( $htaccess_path ) && ! is_writable( $htaccess_path ) ) {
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
				'reason'    => __( 'Already active - install.php is already blocked', 'technical-site-auditor' ),
			);
		}

		if ( ! is_writable( ABSPATH . 'wp-admin' ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Cannot apply - wp-admin directory is not writable', 'technical-site-auditor' ),
			);
		}

		$htaccess_path = ABSPATH . 'wp-admin/.htaccess';
		if ( file_exists( $htaccess_path ) && ! is_writable( $htaccess_path ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Cannot apply - wp-admin/.htaccess is not writable', 'technical-site-auditor' ),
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
		$htaccess_path = ABSPATH . 'wp-admin/.htaccess';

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

		// Add block rules.
		$rules = "\n# WTSA Block install.php\n";
		$rules .= "<Files install.php>\n";
		$rules .= "    Order allow,deny\n";
		$rules .= "    Deny from all\n";
		$rules .= "</Files>\n";
		$rules .= "# End WTSA Block install.php\n";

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
			'message'   => __( 'Access to install.php has been blocked.', 'technical-site-auditor' ),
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
		$htaccess_path = ABSPATH . 'wp-admin/.htaccess';

		if ( ! empty( $backup_data['original_content'] ) ) {
			// Restore original content.
			$result = file_put_contents( $htaccess_path, $backup_data['original_content'] );
		} else {
			// Remove only our rules.
			if ( file_exists( $htaccess_path ) ) {
				$content = file_get_contents( $htaccess_path );
				$content = preg_replace(
					'/\n?# WTSA Block install\.php.*?# End WTSA Block install\.php\n?/s',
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
			'message' => __( 'Install.php block removed.', 'technical-site-auditor' ),
		);
	}
}
