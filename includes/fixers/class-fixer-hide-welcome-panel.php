<?php
/**
 * Fixer: Hide Welcome Panel.
 *
 * Hides the WordPress welcome panel in the admin dashboard.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Hide_Welcome_Panel class.
 */
class WTSA_Fixer_Hide_Welcome_Panel extends WTSA_Fixer_Base {

	/**
	 * Get the unique action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'hide_welcome_panel';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Hide Welcome Panel', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Hides the WordPress welcome panel from the admin dashboard for all users.', 'technical-site-auditor' );
	}

	/**
	 * Get the fix category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * Get related issue types.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'welcome_panel_shown' );
	}

	/**
	 * Check if this fix can be applied.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Can apply if not already hidden.
		return ! get_option( 'wtsa_hide_welcome_panel', false );
	}

	/**
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		$is_hidden = get_option( 'wtsa_hide_welcome_panel', false );

		if ( $is_hidden ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Welcome panel is already hidden.', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to hide welcome panel.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		// Save backup data (current state).
		$backup_data = array(
			'was_hidden' => get_option( 'wtsa_hide_welcome_panel', false ),
		);

		// Create backup.
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			$backup_data,
			1,
			true
		);

		// Apply the fix by setting the option.
		update_option( 'wtsa_hide_welcome_panel', true );

		// Also hide for all existing users by setting their preference.
		$users = get_users( array( 'role__in' => array( 'administrator', 'editor' ) ) );
		foreach ( $users as $user ) {
			update_user_meta( $user->ID, 'show_welcome_panel', 0 );
		}

		return array(
			'success'     => true,
			'message'     => __( 'Welcome panel hidden successfully.', 'technical-site-auditor' ),
			'backup_id'   => $backup_id,
			'backup_data' => $backup_data,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		// Restore original state.
		if ( isset( $backup_data['was_hidden'] ) && ! $backup_data['was_hidden'] ) {
			delete_option( 'wtsa_hide_welcome_panel' );

			// Re-enable for users.
			$users = get_users( array( 'role__in' => array( 'administrator', 'editor' ) ) );
			foreach ( $users as $user ) {
				update_user_meta( $user->ID, 'show_welcome_panel', 1 );
			}
		}

		return array(
			'success' => true,
			'message' => __( 'Welcome panel restored.', 'technical-site-auditor' ),
		);
	}
}
