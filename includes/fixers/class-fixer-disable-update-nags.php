<?php
/**
 * Fixer: Hide Core Update Notices from Users Who Cannot Update.
 *
 * WordPress shows every wp-admin user a "WordPress X.Y is available! Please
 * notify the site administrator." notice (and a similar one after a failed
 * automatic update) even when they cannot update anything. This fix hides
 * those two core notices for users WITHOUT the update_core capability.
 *
 * Exactly that, nothing more:
 * - administrators (users who can update) still see every notice;
 * - plugin and theme update notices are not touched - WordPress only shows
 *   them to users who can install updates in the first place.
 *
 * Replaces the 3.2 "pending" Optimize toggle of the same slug and option,
 * whose text promised plugin and theme notices as well.
 *
 * The hook is registered at file scope and only matters in wp-admin, where
 * this file is always loaded; it is not in WTSA_Runtime::fix_map().
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Update_Nags class.
 */
class WTSA_Fixer_Disable_Update_Nags extends WTSA_Fixer_Base {

	/**
	 * On/off option (same name as the 3.2 toggle).
	 */
	const OPTION = 'wtsa_disable_update_nags';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_update_nags';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Hide Core Update Notices from Non-Admins', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Hides WordPress\'s "a new version is available - please notify the site administrator" notice (and the failed-automatic-update notice) for users who cannot update WordPress, such as editors and authors. Administrators still see them. Plugin and theme update notices are not affected; WordPress only shows those to users who can install updates.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'other';
	}

	/**
	 * An admin preference; no issue maps to it.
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
	 * Check if can apply.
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
			array( 'option_was_set' => (bool) get_option( self::OPTION ) ),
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
			'message'   => __( 'Users who cannot update WordPress no longer see the core update notices. Administrators still do.', 'technical-site-auditor' ),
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
		unset( $backup_data );

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Core update notices are shown to all users again.', 'technical-site-auditor' ),
		);
	}
}

// Runtime (wp-admin). admin_init runs after wp-admin/includes/admin-filters.php
// has hooked the notices and after the current user is known. Not an init hook.
add_action( 'admin_init', 'wtsa_disable_update_nags' );

/**
 * Unhook the core update notices for users who cannot update.
 *
 * @return void
 */
function wtsa_disable_update_nags() {
	if ( ! get_option( 'wtsa_disable_update_nags' ) || current_user_can( 'update_core' ) ) {
		return;
	}

	foreach ( array( 'admin_notices', 'network_admin_notices' ) as $hook ) {
		remove_action( $hook, 'update_nag', 3 );
		remove_action( $hook, 'maintenance_nag', 10 );
	}
}
