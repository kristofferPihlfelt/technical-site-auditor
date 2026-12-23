<?php
/**
 * Defer Scripts Fixer.
 *
 * Asks WordPress to load the scripts it prints in the page head with the
 * "defer" loading strategy (WordPress 6.3+ script strategy API). WordPress
 * itself then decides per script whether deferring is safe: a script that has
 * an "after" inline script, or a dependent that must run immediately, stays
 * blocking. The script tags are never rewritten with a regex.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Defer_Scripts class.
 */
class WTSA_Fixer_Defer_Scripts extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_defer_scripts';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'defer_render_blocking_js';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Defer Render-Blocking JavaScript', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Sets WordPress\'s "defer" loading strategy on the scripts enqueued in the page head. WordPress keeps a script blocking where an inline script or a dependent script needs it immediately. jQuery, jQuery Migrate, captcha and payment scripts and the handles in your exclusion list are never deferred. Scripts printed directly by a theme or plugin (not enqueued) are not touched. Test menus, forms, sliders, the cart and the checkout afterwards.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'assets';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'render_blocking_js' );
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
	 * Whether this WordPress version has the script strategy API (6.3+).
	 *
	 * @return bool
	 */
	private function is_supported() {
		return version_compare( get_bloginfo( 'version' ), '6.3', '>=' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->is_supported() && ! $this->is_active();
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->is_supported() ) {
			return __( 'This fix uses the script loading strategy API of WordPress 6.3 and later. Update WordPress first.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->is_supported() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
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
			'message'   => __( 'Enqueued head scripts now use WordPress\'s "defer" loading strategy where WordPress considers it safe. Check the site with the browser console open; if something breaks, add the script\'s handle to the exclusion list or switch this fix off.', 'technical-site-auditor' ),
			'warning'   => __( 'Inline scripts that a theme or plugin prints by hand (not through WordPress) and that call a deferred library immediately will fail. Clear your page cache and test the pages that use JavaScript features.', 'technical-site-auditor' ),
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
			'message' => __( 'Scripts load with their original strategy again. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. wp_enqueue_scripts at a late priority catches the normal
// enqueues; wp_print_scripts (fired right before the head scripts are
// printed) catches scripts enqueued later. Both are idempotent. No init hook.
add_action( 'wp_enqueue_scripts', 'wtsa_defer_head_scripts', PHP_INT_MAX );
add_action( 'wp_print_scripts', 'wtsa_defer_head_scripts', PHP_INT_MAX );

/**
 * Handles the defer fix never touches.
 *
 * @return string[]
 */
function wtsa_defer_scripts_excluded_handles() {
	$exclude = array( 'jquery', 'jquery-core', 'jquery-migrate' );

	// User-configurable exclusion list (comma-separated handles).
	$user_exclude = get_option( 'wtsa_defer_scripts_exclude', '' );

	if ( is_string( $user_exclude ) && '' !== trim( $user_exclude ) ) {
		$exclude = array_merge( $exclude, array_filter( array_map( 'trim', explode( ',', $user_exclude ) ) ) );
	}

	/**
	 * Filter excluded scripts from defer.
	 *
	 * @param string[] $exclude Excluded handles.
	 */
	$exclude = apply_filters( 'wtsa_defer_scripts_exclude', $exclude );

	return is_array( $exclude ) ? $exclude : array();
}

/**
 * Set the "defer" strategy on enqueued head scripts.
 *
 * @return void
 */
function wtsa_defer_head_scripts() {
	if ( is_admin() || ! get_option( 'wtsa_defer_scripts' ) || ! function_exists( 'wp_scripts' ) || ! function_exists( 'wp_script_add_data' ) ) {
		return;
	}

	$scripts = wp_scripts();

	if ( ! is_object( $scripts ) || empty( $scripts->queue ) || ! is_array( $scripts->registered ) ) {
		return;
	}

	$exclude = wtsa_defer_scripts_excluded_handles();
	$seen    = array();
	$stack   = array_values( (array) $scripts->queue );

	// The queue plus every dependency: a dependency is printed in the head
	// too when its dependent is.
	while ( ! empty( $stack ) ) {
		$handle = array_pop( $stack );

		if ( ! is_string( $handle ) || isset( $seen[ $handle ] ) || ! isset( $scripts->registered[ $handle ] ) ) {
			continue;
		}

		$seen[ $handle ] = true;
		$script          = $scripts->registered[ $handle ];

		if ( ! empty( $script->deps ) && is_array( $script->deps ) ) {
			foreach ( $script->deps as $dep ) {
				$stack[] = $dep;
			}
		}

		// Aliases (no src) have nothing to defer.
		if ( empty( $script->src ) || ! is_string( $script->src ) ) {
			continue;
		}

		if ( in_array( $handle, $exclude, true ) ) {
			continue;
		}

		// Footer scripts do not block rendering.
		if ( (int) $scripts->get_data( $handle, 'group' ) > 0 ) {
			continue;
		}

		// A strategy chosen by the script's author wins.
		if ( $scripts->get_data( $handle, 'strategy' ) ) {
			continue;
		}

		// Captcha and payment scripts break easily when delayed.
		$src = strtolower( $script->src );
		if ( false !== strpos( $src, 'recaptcha' ) || false !== strpos( $src, 'hcaptcha' ) || false !== strpos( $src, 'turnstile' ) || false !== strpos( $src, 'stripe' ) ) {
			continue;
		}

		wp_script_add_data( $handle, 'strategy', 'defer' );
	}
}
