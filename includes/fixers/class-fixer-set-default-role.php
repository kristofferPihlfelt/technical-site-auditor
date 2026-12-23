<?php
/**
 * Fixer: Set a Safe Default Role for New Users.
 *
 * Changes Settings → General → "New User Default Role" (the core option
 * default_role) to Subscriber - or Customer when WooCommerce is active - and
 * keeps the previous value in the undo record. On multisite it changes only
 * the current site's default role.
 *
 * Free set. The change is made once, in the core option, so nothing has to
 * run on visitor requests and the file is not in WTSA_Runtime::fix_map().
 * wtsa_set_default_role only records that this plugin made the change;
 * is_active() also requires the core option to still hold a low-privilege
 * role, so a later change back to e.g. Editor shows up as "not active" and
 * the issue is reported again.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Set_Default_Role class.
 */
class WTSA_Fixer_Set_Default_Role extends WTSA_Fixer_Base {

	/**
	 * Marker option: the role this fix set.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_set_default_role';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'set_default_role';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Safe Default Role for New Users', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Set Settings → General → "New User Default Role" to Subscriber (Customer on a WooCommerce shop), so people who register themselves cannot publish, upload files or manage the site. Existing users keep their roles - review accounts that registered with the old role under Users.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Give self-registered users the Subscriber role (Customer on WooCommerce). Existing users are not changed.', 'technical-site-auditor' );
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
		return array( 'registration_default_role' );
	}

	/**
	 * The marker option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * The role this fix sets.
	 *
	 * @return string Role slug, or '' when neither role exists.
	 */
	public function get_target_role() {
		if ( class_exists( 'WooCommerce' ) && get_role( 'customer' ) ) {
			return 'customer';
		}

		return get_role( 'subscriber' ) ? 'subscriber' : '';
	}

	/**
	 * Whether a role can publish, upload or manage (same rule as the check).
	 *
	 * @param string $role_name Role slug.
	 * @return bool
	 */
	private function is_elevated( $role_name ) {
		$role = get_role( $role_name );
		$caps = ( $role && is_array( $role->capabilities ) ) ? array_keys( array_filter( $role->capabilities ) ) : array();

		if ( empty( $caps ) ) {
			return in_array( $role_name, array( 'administrator', 'editor', 'author' ), true );
		}

		$elevated = array(
			'manage_options',
			'edit_users',
			'promote_users',
			'create_users',
			'install_plugins',
			'activate_plugins',
			'edit_plugins',
			'edit_themes',
			'unfiltered_html',
			'edit_others_posts',
			'manage_woocommerce',
			'publish_posts',
			'publish_pages',
			'upload_files',
			'edit_published_posts',
		);

		return (bool) array_intersect( $elevated, $caps );
	}

	/**
	 * Active = this plugin set the role and it still holds a safe role.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( ! get_option( self::OPTION ) ) {
			return false;
		}

		return ! $this->is_elevated( (string) get_option( 'default_role', 'subscriber' ) );
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - new users get a low-privilege role.', 'technical-site-auditor' );
		}

		if ( '' === $this->get_target_role() ) {
			return __( 'Neither the Subscriber nor the Customer role exists on this site, so there is no safe role to set. Choose one in Settings → General.', 'technical-site-auditor' );
		}

		if ( ! $this->is_elevated( (string) get_option( 'default_role', 'subscriber' ) ) ) {
			return __( 'The default role for new users is already a low-privilege role, so there is nothing to change.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return '' === $this->blocking_reason();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return $this->blocking_reason();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$reason = $this->blocking_reason();

		if ( '' !== $reason ) {
			return array(
				'success' => false,
				'message' => $reason,
			);
		}

		$previous = (string) get_option( 'default_role', 'subscriber' );
		$target   = $this->get_target_role();

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'option'   => 'default_role',
				'previous' => $previous,
				'set'      => $target,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the role was not changed. Please try again.', 'technical-site-auditor' ),
			);
		}

		update_option( 'default_role', $target );
		update_option( self::OPTION, $target, false );

		$names    = function_exists( 'wp_roles' ) ? wp_roles()->get_names() : array();
		$old_name = isset( $names[ $previous ] ) ? translate_user_role( $names[ $previous ] ) : $previous;
		$new_name = isset( $names[ $target ] ) ? translate_user_role( $names[ $target ] ) : $target;

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: old role name, 2: new role name */
				__( 'New users now get the role "%2$s" instead of "%1$s". Existing users were not changed: check Users → All Users for accounts that registered with the old role. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
				$old_name,
				$new_name
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Puts the previous role back only while the setting still holds the role
	 * this fix set - a role chosen since then is left alone.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$backup_data = is_array( $backup_data ) ? $backup_data : array();
		$previous    = isset( $backup_data['previous'] ) ? (string) $backup_data['previous'] : '';
		$set         = isset( $backup_data['set'] ) ? (string) $backup_data['set'] : (string) get_option( self::OPTION );
		$current     = (string) get_option( 'default_role', 'subscriber' );

		delete_option( self::OPTION );

		if ( '' === $previous ) {
			return array(
				'success' => false,
				'message' => __( 'The undo record holds no previous role, so the setting was left as it is. Change it in Settings → General if needed.', 'technical-site-auditor' ),
			);
		}

		if ( $current !== $set ) {
			return array(
				'success' => true,
				'message' => __( 'The default role has been changed since this fix ran, so it was left as it is.', 'technical-site-auditor' ),
			);
		}

		if ( ! get_role( $previous ) ) {
			return array(
				'success' => true,
				'message' => sprintf(
					/* translators: %s: role slug */
					__( 'The previous default role "%s" no longer exists, so the current role was kept.', 'technical-site-auditor' ),
					$previous
				),
			);
		}

		update_option( 'default_role', $previous );

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s: role slug */
				__( 'The default role for new users is "%s" again.', 'technical-site-auditor' ),
				$previous
			),
		);
	}
}
