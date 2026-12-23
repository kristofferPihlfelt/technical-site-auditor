<?php
/**
 * Fixer: Hide Welcome Panel.
 *
 * Hides the "Welcome to WordPress" panel on the Dashboard for every user
 * while the fix is on, by reporting the show_welcome_panel user meta as 0 -
 * the same value the panel's own "Dismiss" link stores.
 *
 * Nothing is written to any user's meta. Each user's own Dismiss / Screen
 * Options choice is therefore kept as it is and applies again the moment the
 * fix is switched off.
 *
 * 3.2 wrote show_welcome_panel = 0 for up to 500 administrators and editors
 * and set it to 1 for all of them on revert, which showed the panel again to
 * users who had dismissed it themselves. Reverting such an old record leaves
 * user meta alone.
 *
 * The hook is registered at file scope; this file is loaded on every full
 * (wp-admin) request, which is the only place the panel exists. It is not in
 * WTSA_Runtime::fix_map() because a visitor request never shows it.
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
	 * On/off option.
	 */
	const OPTION = 'wtsa_hide_welcome_panel';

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
		return __( 'Hides the "Welcome to WordPress" panel on the Dashboard for all users (it is only ever shown to administrators who can edit theme options) while the fix is on. Users\' own Dismiss settings are not changed and apply again when the fix is switched off.', 'technical-site-auditor' );
	}

	/**
	 * Get the fix category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'other';
	}

	/**
	 * No issue maps to this preference; it is a plain Fixes page card.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array();
	}

	/**
	 * The option that stores this fix's state.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Re-applied on every wp-admin request by a file-scope hook.
	 *
	 * The option is not in WTSA_Runtime::fix_map() (nothing runs for
	 * visitors), so the derived type would say 'permanent'.
	 *
	 * @return string
	 */
	public function get_optimizer_type() {
		return 'runtime';
	}

	/**
	 * Check if this fix can be applied.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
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
			array(
				'mode'       => 'meta_filter',
				'was_hidden' => (bool) get_option( self::OPTION, false ),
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

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'The Dashboard welcome panel is now hidden for all users. Their own settings are untouched and apply again when you switch this off.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		// A 3.2 record (affected_users, no mode) wrote 0 into those users'
		// meta without keeping the previous values. Setting 1 for all of them,
		// as 3.2 did, would show the panel to users who had dismissed it, so
		// their meta is left as it is.
		if ( is_array( $backup_data ) && empty( $backup_data['mode'] ) && ! empty( $backup_data['affected_users'] ) ) {
			return array(
				'success' => true,
				'message' => __( 'The welcome panel fix is off. An earlier version of this plugin saved "hidden" for administrators and editors without keeping their previous choice; those users can show the panel again under Screen Options on the Dashboard.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'The welcome panel follows each user\'s own setting again.', 'technical-site-auditor' ),
		);
	}
}

// Runtime (wp-admin). Not an init hook: get_user_metadata is a filter that
// is read when wp-admin/index.php decides whether to show the panel.
add_filter( 'get_user_metadata', 'wtsa_filter_show_welcome_panel', 10, 4 );

/**
 * Report show_welcome_panel = 0 while the fix is on.
 *
 * @param mixed  $value     Short-circuit value (null to continue).
 * @param int    $object_id User ID.
 * @param string $meta_key  Meta key.
 * @param bool   $single    Whether a single value was requested.
 * @return mixed
 */
function wtsa_filter_show_welcome_panel( $value, $object_id, $meta_key, $single ) {
	unset( $object_id );

	if ( 'show_welcome_panel' !== $meta_key || ! get_option( 'wtsa_hide_welcome_panel' ) ) {
		return $value;
	}

	return $single ? '0' : array( '0' );
}
