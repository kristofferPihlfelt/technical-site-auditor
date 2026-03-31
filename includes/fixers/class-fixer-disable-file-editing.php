<?php
/**
 * Disable File Editing Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_File_Editing class.
 */
class WTSA_Fixer_Disable_File_Editing extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_file_editing';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable theme and plugin file editor in admin', 'technical-site-auditor' );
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
		return array( 'file_editing_enabled' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Can apply if file editing is currently enabled and not already fixed.
		if ( $this->is_active() ) {
			return false;
		}
		return ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT;
	}

	/**
	 * Check if file editing is already disabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		// Check our option or the constant.
		return parent::is_active()
			|| get_option( 'wtsa_file_editing_disabled' )
			|| ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_file_editing_disabled';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'was_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_file_editing_disabled', true );

		return array(
			'success'   => true,
			'message'   => __( 'File editing disabled. Note: For permanent effect, add DISALLOW_FILE_EDIT to wp-config.php', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_file_editing_disabled' );

		return array(
			'success' => true,
			'message' => __( 'File editing re-enabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to filter capabilities when option is set.
add_filter( 'user_has_cap', 'wtsa_filter_file_editing_cap', 10, 3 );

/**
 * Remove file editing capabilities.
 *
 * @param array $allcaps All capabilities.
 * @param array $caps    Required capabilities.
 * @param array $args    Arguments.
 * @return array
 */
function wtsa_filter_file_editing_cap( $allcaps, $caps, $args ) {
	if ( get_option( 'wtsa_file_editing_disabled' ) ) {
		$edit_caps = array( 'edit_themes', 'edit_plugins', 'edit_files' );
		foreach ( $edit_caps as $cap ) {
			if ( isset( $allcaps[ $cap ] ) ) {
				$allcaps[ $cap ] = false;
			}
		}
	}
	return $allcaps;
}
