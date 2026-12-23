<?php
/**
 * Fixer: Restore WordPress's Speculative Loading.
 *
 * WordPress 6.8+ prints speculation rules for logged-out visitors on sites
 * with pretty permalinks, so browsers can prefetch the page a visitor is
 * about to open. A plugin, theme or snippet can switch that off by returning
 * null from the wp_speculation_rules_configuration filter or by unhooking
 * wp_print_speculation_rules from wp_footer.
 *
 * This fix undoes exactly that, and nothing more:
 * - a filter at the very last priority turns a null configuration back into
 *   core's default (mode and eagerness "auto") - but only in the situation
 *   where core itself would enable it (logged-out visitor, pretty
 *   permalinks); a configuration another plugin set to something other than
 *   null is left alone;
 * - if wp_print_speculation_rules was unhooked from wp_footer, it is hooked
 *   back.
 *
 * Page caches keep serving the old HTML until they are cleared.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Restore_Speculative_Loading class.
 */
class WTSA_Fixer_Restore_Speculative_Loading extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_restore_speculative_loading';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'restore_speculative_loading';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Restore Speculative Loading', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Switches WordPress\'s own speculative loading (WordPress 6.8+) back on for logged-out visitors when a plugin, theme or snippet has turned it off, so browsers can prefetch the next page. It uses core\'s default settings; a different configuration another plugin chose on purpose is left alone. If a plugin switched it off because of a conflict (for example page-view counting in analytics), leave this off.', 'technical-site-auditor' );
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
		return array( 'speculative_loading_disabled' );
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
	 * Whether this WordPress version has speculative loading (6.8+).
	 *
	 * @return bool
	 */
	private function is_supported() {
		return function_exists( 'wp_get_speculation_rules_configuration' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->is_supported() && (bool) get_option( 'permalink_structure' ) && ! $this->is_active();
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->is_supported() ) {
			return __( 'Speculative loading was added in WordPress 6.8. Update WordPress first.', 'technical-site-auditor' );
		}

		if ( ! get_option( 'permalink_structure' ) ) {
			return __( 'WordPress only uses speculative loading with pretty permalinks. Choose a permalink structure other than "Plain" under Settings → Permalinks first.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->can_apply() ) {
			$status = $this->get_status_info();

			return array(
				'success' => false,
				'message' => $status['reason'],
			);
		}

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
			'message'   => __( 'WordPress\'s speculative loading is back on for logged-out visitors (core defaults). Clear your page cache, then look for a script of type "speculationrules" in the page source as a logged-out visitor.', 'technical-site-auditor' ),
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
			'message' => __( 'Speculative loading is left to WordPress and your other plugins again.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. Not init hooks.
add_filter( 'wp_speculation_rules_configuration', 'wtsa_restore_speculative_loading_config', PHP_INT_MAX );
add_action( 'wp_footer', 'wtsa_restore_speculative_loading_print_hook', 0 );

/**
 * Turn a null configuration back into core's default where core enables it.
 *
 * @param array|null $config Configuration, or null for "disabled".
 * @return array|null
 */
function wtsa_restore_speculative_loading_config( $config ) {
	if ( null !== $config || ! get_option( 'wtsa_restore_speculative_loading' ) ) {
		return $config;
	}

	if ( is_user_logged_in() || ! get_option( 'permalink_structure' ) ) {
		return $config;
	}

	return array(
		'mode'      => 'auto',
		'eagerness' => 'auto',
	);
}

/**
 * Re-hook core's speculation-rules printer if something unhooked it.
 *
 * Runs at wp_footer priority 0, before core's own priority 10.
 *
 * @return void
 */
function wtsa_restore_speculative_loading_print_hook() {
	if ( ! get_option( 'wtsa_restore_speculative_loading' ) || ! function_exists( 'wp_print_speculation_rules' ) ) {
		return;
	}

	if ( false === has_action( 'wp_footer', 'wp_print_speculation_rules' ) ) {
		add_action( 'wp_footer', 'wp_print_speculation_rules' );
	}
}
