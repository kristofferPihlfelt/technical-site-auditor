<?php
/**
 * Disable File Editing Fixer.
 *
 * The PHP equivalent of define( 'DISALLOW_FILE_EDIT', true ): it answers the
 * file_mod_allowed filter with false for the 'capability_edit_themes'
 * context, which is exactly the branch core's map_meta_cap() takes for
 * edit_themes / edit_plugins / edit_files. That branch adds do_not_allow,
 * which also binds super admins on multisite (the old user_has_cap filter
 * did not: super admins pass has_cap() before that filter runs). A
 * map_meta_cap filter adds do_not_allow as well, for code that calls
 * map_meta_cap() with its own file_mod_allowed handling.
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
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_file_editing_disabled';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_file_editing';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Disable File Editor', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove Appearance → Theme File Editor and Plugins → Plugin File Editor for every user, including super admins on multisite - the same effect as DISALLOW_FILE_EDIT in wp-config.php. Plugin and theme updates and installs keep working.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Disable the theme and plugin file editors for every user (same effect as DISALLOW_FILE_EDIT).', 'technical-site-auditor' );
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
	 * The canonical option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Whether a wp-config.php constant already disables the editors.
	 *
	 * @return bool
	 */
	private function disabled_by_constant() {
		return ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT )
			|| ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active() && ! $this->disabled_by_constant();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - the theme and plugin file editors are disabled.', 'technical-site-auditor' );
		}

		if ( $this->disabled_by_constant() ) {
			return __( 'Nothing to do - wp-config.php already disables the file editors (DISALLOW_FILE_EDIT or DISALLOW_FILE_MODS).', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		update_option( self::OPTION, 1 );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'option' => self::OPTION ),
			1,
			true
		);

		if ( ! $backup_id ) {
			delete_option( self::OPTION );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was not made. Please try again.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'The theme and plugin file editors are disabled for every user, including super admins. Updates and installs keep working. The setting lives in this plugin: if you deactivate it, the editors come back - add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php for a permanent setting. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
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
		delete_option( self::OPTION );

		$message = $this->disabled_by_constant()
			? __( 'This plugin no longer disables the file editors. They stay disabled because wp-config.php sets DISALLOW_FILE_EDIT or DISALLOW_FILE_MODS.', 'technical-site-auditor' )
			: __( 'The theme and plugin file editors are available again.', 'technical-site-auditor' );

		return array(
			'success' => true,
			'message' => $message,
		);
	}

	/**
	 * Deleting the option is the complete undo.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}
}

/**
 * Answer file_mod_allowed with false for the file-editor context.
 *
 * core's map_meta_cap() asks wp_is_file_mod_allowed( 'capability_edit_themes' )
 * for edit_themes / edit_plugins / edit_files only, so updates and installs
 * (other contexts) are unaffected.
 *
 * @param bool   $allowed Whether file modifications are allowed.
 * @param string $context The usage context.
 * @return bool
 */
function wtsa_filter_file_editing_mod_allowed( $allowed, $context ) {
	if ( 'capability_edit_themes' === $context && get_option( 'wtsa_file_editing_disabled' ) ) {
		return false;
	}

	return $allowed;
}

/**
 * Add do_not_allow to the three file-editor capabilities.
 *
 * do_not_allow is honoured for super admins too (WP_User::has_cap()).
 *
 * @param string[] $caps Primitive capabilities.
 * @param string   $cap  Capability being checked.
 * @return string[]
 */
function wtsa_filter_file_editing_meta_cap( $caps, $cap ) {
	if ( in_array( $cap, array( 'edit_themes', 'edit_plugins', 'edit_files' ), true ) && get_option( 'wtsa_file_editing_disabled' ) ) {
		$caps[] = 'do_not_allow';
	}

	return $caps;
}

add_filter( 'file_mod_allowed', 'wtsa_filter_file_editing_mod_allowed', 10, 2 );
add_filter( 'map_meta_cap', 'wtsa_filter_file_editing_meta_cap', 10, 2 );
