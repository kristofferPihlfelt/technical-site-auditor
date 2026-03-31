<?php
/**
 * Disable jQuery Migrate Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_jQuery_Migrate class.
 */
class WTSA_Fixer_Disable_jQuery_Migrate extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_jquery_migrate';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove jQuery Migrate script (not needed for modern themes/plugins)', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'jquery_migrate_loaded' );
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
	 * Check if jQuery Migrate is already disabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_jquery_migrate_disabled' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_jquery_migrate_disabled';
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

		update_option( 'wtsa_jquery_migrate_disabled', true );

		return array(
			'success'   => true,
			'message'   => __( 'jQuery Migrate disabled. If you notice JavaScript errors, revert this change.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_jquery_migrate_disabled' );

		return array(
			'success' => true,
			'message' => __( 'jQuery Migrate re-enabled.', 'technical-site-auditor' ),
		);
	}
}

// Remove jQuery Migrate when option is set.
add_action( 'wp_default_scripts', 'wtsa_dequeue_jquery_migrate' );

/**
 * Remove jQuery Migrate from scripts.
 *
 * @param WP_Scripts $scripts Scripts object.
 */
function wtsa_dequeue_jquery_migrate( $scripts ) {
	if ( get_option( 'wtsa_jquery_migrate_disabled' ) && ! is_admin() ) {
		if ( isset( $scripts->registered['jquery'] ) ) {
			$scripts->registered['jquery']->deps = array_diff(
				$scripts->registered['jquery']->deps,
				array( 'jquery-migrate' )
			);
		}
	}
}
