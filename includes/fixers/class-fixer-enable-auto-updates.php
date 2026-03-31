<?php
/**
 * Enable Auto Updates Fixer.
 *
 * Enables automatic security updates for WordPress core.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Enable_Auto_Updates class.
 */
class WTSA_Fixer_Enable_Auto_Updates extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'enable_auto_updates';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Enable automatic security updates for WordPress core', 'technical-site-auditor' );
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
		return array( 'auto_updates_disabled' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Check if wp-config.php is writable.
		$wp_config = ABSPATH . 'wp-config.php';

		if ( ! file_exists( $wp_config ) ) {
			$wp_config = dirname( ABSPATH ) . '/wp-config.php';
		}

		return file_exists( $wp_config ) && is_writable( $wp_config );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$wp_config = ABSPATH . 'wp-config.php';

		if ( ! file_exists( $wp_config ) ) {
			$wp_config = dirname( ABSPATH ) . '/wp-config.php';
		}

		if ( ! file_exists( $wp_config ) || ! is_writable( $wp_config ) ) {
			return array(
				'success' => false,
				'message' => __( 'Cannot write to wp-config.php. Add manually: define("WP_AUTO_UPDATE_CORE", "minor");', 'technical-site-auditor' ),
			);
		}

		// Read current config.
		$config_content = file_get_contents( $wp_config );

		if ( $config_content === false ) {
			return array(
				'success' => false,
				'message' => __( 'Cannot read wp-config.php.', 'technical-site-auditor' ),
			);
		}

		// Create backup.
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'file_path' => $wp_config,
				'content'   => $config_content,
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

		// Check if constant already exists.
		if ( preg_match( '/define\s*\(\s*[\'"]WP_AUTO_UPDATE_CORE[\'"]/i', $config_content ) ) {
			// Replace existing value.
			$new_content = preg_replace(
				'/define\s*\(\s*[\'"]WP_AUTO_UPDATE_CORE[\'"]\s*,\s*[^)]+\)/i',
				"define( 'WP_AUTO_UPDATE_CORE', 'minor' )",
				$config_content
			);
		} else {
			// Add new constant before "That's all, stop editing!".
			$marker = "/* That's all, stop editing!";

			if ( strpos( $config_content, $marker ) !== false ) {
				$new_content = str_replace(
					$marker,
					"// Enable automatic security updates.\ndefine( 'WP_AUTO_UPDATE_CORE', 'minor' );\n\n" . $marker,
					$config_content
				);
			} else {
				// Fallback: add after opening PHP tag.
				$new_content = preg_replace(
					'/(<\?php)/i',
					"$1\n\n// Enable automatic security updates.\ndefine( 'WP_AUTO_UPDATE_CORE', 'minor' );",
					$config_content,
					1
				);
			}
		}

		// Write new config.
		$result = file_put_contents( $wp_config, $new_content );

		if ( $result === false ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to write to wp-config.php.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'Automatic security updates enabled. WordPress will now automatically install minor security releases.', 'technical-site-auditor' ),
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
		if ( ! isset( $backup_data['file_path'] ) || ! isset( $backup_data['content'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid backup data.', 'technical-site-auditor' ),
			);
		}

		$result = file_put_contents( $backup_data['file_path'], $backup_data['content'] );

		if ( $result === false ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to restore wp-config.php.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'wp-config.php restored to original state.', 'technical-site-auditor' ),
		);
	}
}
