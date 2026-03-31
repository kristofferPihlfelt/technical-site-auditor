<?php
/**
 * Protect Debug Log Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Protect_Debug_Log class.
 */
class WTSA_Fixer_Protect_Debug_Log extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'protect_debug_log';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Protect debug.log from public access via .htaccess', 'technical-site-auditor' );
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
		return array( 'debug_log_public' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		$htaccess_path = WP_CONTENT_DIR . '/.htaccess';

		// Check if we can write to wp-content.
		if ( ! is_writable( WP_CONTENT_DIR ) ) {
			return false;
		}

		// Check if .htaccess already protects debug.log.
		if ( file_exists( $htaccess_path ) ) {
			$content = file_get_contents( $htaccess_path );
			if ( strpos( $content, 'debug.log' ) !== false ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$htaccess_path = WP_CONTENT_DIR . '/.htaccess';
		$original      = '';

		if ( file_exists( $htaccess_path ) ) {
			$original = file_get_contents( $htaccess_path );
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'path'     => $htaccess_path,
				'original' => $original,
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

		$rules = "\n# TSA: Protect debug.log\n<Files debug.log>\n\tOrder allow,deny\n\tDeny from all\n</Files>\n# END WTSA\n";

		$result = file_put_contents( $htaccess_path, $original . $rules );

		if ( false === $result ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to write .htaccess file.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'debug.log protected via .htaccess.', 'technical-site-auditor' ),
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
		$htaccess_path = isset( $backup_data['path'] ) ? $backup_data['path'] : WP_CONTENT_DIR . '/.htaccess';
		$original      = isset( $backup_data['original'] ) ? $backup_data['original'] : '';

		$result = file_put_contents( $htaccess_path, $original );

		if ( false === $result ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to restore .htaccess file.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( '.htaccess restored to original state.', 'technical-site-auditor' ),
		);
	}
}
