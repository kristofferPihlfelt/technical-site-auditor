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
	 * On/off option.
	 */
	const OPTION = 'wtsa_jquery_migrate_disabled';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_jquery_migrate';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Disable jQuery Migrate', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Stops loading jQuery Migrate on the frontend by removing it from jQuery\'s dependencies. Old themes and plugins that still use jQuery functions removed in jQuery 3 can break; a script that enqueues jquery-migrate itself still gets it. wp-admin is not affected.', 'technical-site-auditor' );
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
	 * The option that stores this fix's state.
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
			'message'   => __( 'jQuery Migrate is no longer loaded on the frontend. Check the site with the browser console open; if you see jQuery errors, switch this fix off.', 'technical-site-auditor' ),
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
			'message' => __( 'jQuery Migrate re-enabled.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. wp_default_scripts normally fires when WP_Scripts is first created
// (after this file is loaded); wp_enqueue_scripts is the fallback for a site
// where something created WP_Scripts earlier. No init hook involved.
add_action( 'wp_default_scripts', 'wtsa_dequeue_jquery_migrate' );
add_action( 'wp_enqueue_scripts', 'wtsa_dequeue_jquery_migrate_late', PHP_INT_MAX );

/**
 * Remove jQuery Migrate from jQuery's dependencies.
 *
 * @param WP_Scripts $scripts Scripts object.
 * @return void
 */
function wtsa_dequeue_jquery_migrate( $scripts ) {
	if ( is_admin() || ! get_option( 'wtsa_jquery_migrate_disabled' ) ) {
		return;
	}

	if ( is_object( $scripts ) && isset( $scripts->registered['jquery'] ) && is_array( $scripts->registered['jquery']->deps ) ) {
		$scripts->registered['jquery']->deps = array_values(
			array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) )
		);
	}
}

/**
 * Fallback for the case wp_default_scripts already ran.
 *
 * @return void
 */
function wtsa_dequeue_jquery_migrate_late() {
	if ( function_exists( 'wp_scripts' ) ) {
		wtsa_dequeue_jquery_migrate( wp_scripts() );
	}
}
