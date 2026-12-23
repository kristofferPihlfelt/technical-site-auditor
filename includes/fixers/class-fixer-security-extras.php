<?php
/**
 * Additional Security Fixers.
 *
 * Holds disable_application_passwords. (block_author_enumeration lived here
 * until 3.3; it is merged into block_user_enumeration in
 * class-fixer-block-user-enum.php.)
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Application_Passwords class.
 *
 * Disables the WordPress Application Passwords feature. No issue maps to it
 * (3.3 removed the application_passwords check: the feature is a core
 * default, not a problem), so it is an Optimize page card only.
 */
class WTSA_Fixer_Disable_Application_Passwords extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_disable_application_passwords';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_application_passwords';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Disable Application Passwords', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Turn off Application Passwords, so no user can create one and existing ones stop working. The WordPress, Jetpack and WooCommerce mobile apps and integrations that sign in with an application password (Zapier, n8n, some backup and publishing tools) stop authenticating.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Turn off Application Passwords. Mobile apps and integrations that sign in with one stop working.', 'technical-site-auditor' );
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
	 * No issue maps to this fix.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array();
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
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return $this->is_active()
			? __( 'Already active - Application Passwords are disabled.', 'technical-site-auditor' )
			: '';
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
			'message'   => __( 'Application Passwords are disabled. Existing application passwords are kept in the database but no longer accepted. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
			'warning'   => __( 'Mobile apps and integrations that sign in with an application password (WordPress, Jetpack and WooCommerce apps, Zapier and similar services) can no longer authenticate.', 'technical-site-auditor' ),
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

		return array(
			'success' => true,
			'message' => __( 'Application Passwords are available again; existing ones work again.', 'technical-site-auditor' ),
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
 * Apply the security extras based on their options.
 *
 * @return void
 */
function wtsa_security_extras_init() {
	if ( get_option( 'wtsa_disable_application_passwords' ) ) {
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
	}
}

// Loaded from wtsa_init(), which runs on 'init' priority 5, so a priority-1
// callback here would never fire - WP_Hook does not return to a priority it has
// already passed. The filter registered above is read well after init, so
// running now is equivalent.
if ( did_action( 'init' ) ) {
	wtsa_security_extras_init();
} else {
	add_action( 'init', 'wtsa_security_extras_init', 1 );
}
