<?php
/**
 * Fixer: Hide PHP Errors From Visitors.
 *
 * Sets display_errors to 0 on every request that is not a wp-admin screen,
 * so PHP warnings, notices and errors are no longer printed into pages,
 * feeds, REST responses or sitemaps. Logging is not changed: with
 * WP_DEBUG_LOG on, errors are still written to the log.
 *
 * Runs from this file at the moment WordPress loads it (init, priority 5 via
 * WTSA_Runtime on visitor requests). Errors raised before that point - in
 * wp-config.php, while plugins are loading, or on plugins_loaded - can still
 * be printed; only display_errors = Off in php.ini (or WP_DEBUG_DISPLAY set
 * to false) covers those, and the apply message says so.
 *
 * Free set: works with nothing but this file and the base class loaded; the
 * runtime hook reads only the option wtsa_hide_php_errors (which the
 * security check also reads, because its scan request is not a frontend
 * request).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Hide_PHP_Errors class.
 */
class WTSA_Fixer_Hide_PHP_Errors extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_hide_php_errors';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'hide_php_errors';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Hide PHP Errors From Visitors', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Stop PHP warnings and errors from being printed into pages for visitors (display_errors off on everything except wp-admin screens). Error logging is not changed. Errors that happen before WordPress has loaded its plugins can still show; set display_errors = Off in php.ini or WP_DEBUG_DISPLAY to false in wp-config.php to cover those too, and fix the warnings themselves.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Stop PHP warnings and errors from appearing on the site for visitors. Logging is not changed.', 'technical-site-auditor' );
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
		return array( 'php_errors_displayed' );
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
	 * Deleting the option is the complete undo.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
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
			? __( 'Already active - PHP errors are hidden from visitors.', 'technical-site-auditor' )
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

		$message = __( 'PHP errors are no longer printed for visitors (display_errors is switched off on every request except wp-admin screens). Errors are still logged if logging is on.', 'technical-site-auditor' );

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$message .= ' ' . __( 'WP_DEBUG is on in wp-config.php; on a live site set it to false, or at least set WP_DEBUG_DISPLAY to false.', 'technical-site-auditor' );
		}

		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'warning'   => __( 'Errors that happen before WordPress has loaded its plugins (in wp-config.php or while a plugin loads) can still be shown. Only display_errors = Off in php.ini, or WP_DEBUG_DISPLAY false in wp-config.php, hides those - and the warnings themselves should be fixed: the message names the plugin or theme file.', 'technical-site-auditor' ),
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
			'message' => __( 'PHP errors are shown again wherever PHP\'s own display_errors setting allows it.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Switch display_errors off for everything except wp-admin screens.
 *
 * @return void
 */
function wtsa_hide_php_errors_init() {
	if ( ! get_option( 'wtsa_hide_php_errors' ) ) {
		return;
	}

	// wp-admin screens keep PHP's setting so an administrator who debugs
	// there still sees errors. admin-ajax.php counts as a frontend request
	// here: its output often lands in visitors' pages.
	if ( is_admin() && ! wp_doing_ajax() ) {
		return;
	}

	ini_set( 'display_errors', '0' ); // phpcs:ignore WordPress.PHP.IniSet.display_errors_Disallowed
}

// This file is required from wtsa_init() on 'init' priority 5, and WP_Hook
// never returns to a priority it has already passed, so act now when init is
// under way - the earliest point this file can run on a visitor request.
if ( did_action( 'init' ) ) {
	wtsa_hide_php_errors_init();
} else {
	add_action( 'init', 'wtsa_hide_php_errors_init', 1 );
}
