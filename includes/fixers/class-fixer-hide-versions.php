<?php
/**
 * Hide Versions Fixer.
 *
 * Removes the WordPress version from the page source: the generator meta
 * tag, the generator line in feeds, and ver=<core version> on core scripts,
 * styles and script modules. 3.3 merged the generator-only remove_generator
 * fix into this one; its option is read as a legacy name and migrated.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Hide_Versions class.
 */
class WTSA_Fixer_Hide_Versions extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_hide_versions';

	/**
	 * Option of the merged pre-3.3 remove_generator fix.
	 *
	 * @var string
	 */
	const LEGACY_OPTION = 'wtsa_remove_generator';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'hide_versions';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Hide WordPress Version', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove the WordPress version from the page source: the generator meta tag, the generator line in feeds, and the ?ver= parameter of core scripts, styles and script modules when it equals the WordPress version (it is replaced by a site-specific hash, so caches still refresh after updates). Plugin and theme version parameters are left alone. This is minor hardening; keeping WordPress updated is what protects the site.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Remove the WordPress version from the generator tag, feeds and core asset URLs (?ver=).', 'technical-site-auditor' );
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
		return array( 'wordpress_version_exposed' );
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
	 * Option of the merged remove_generator fix.
	 *
	 * @return string[]
	 */
	public function get_legacy_option_names() {
		return array( self::LEGACY_OPTION );
	}

	/**
	 * Slug of the merged remove_generator fix.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'remove_generator' );
	}

	/**
	 * Gets an Optimize page card (since 3.3 this is the one version card).
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return true;
	}

	/**
	 * Whether the fix is on. Migrates the remove_generator option once.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( get_option( self::OPTION ) ) {
			return true;
		}

		if ( false === get_option( self::LEGACY_OPTION, false ) ) {
			return false;
		}

		$legacy = (bool) get_option( self::LEGACY_OPTION );

		delete_option( self::LEGACY_OPTION );

		if ( $legacy ) {
			update_option( self::OPTION, 1 );
		}

		return $legacy;
	}

	/**
	 * Prove the fix on the front page (see WTSA_Fixer_Base::verify_effect()).
	 *
	 * No generator meta tag names WordPress any more.
	 *
	 * @since 3.4.0
	 *
	 * @return bool|null
	 */
	public function verify_effect() {
		$page = $this->fetch_front();

		if ( null === $page || 200 !== $page['status'] || false === stripos( $page['body'], '</head>' ) ) {
			return null;
		}

		return ! preg_match( '/<meta[^>]+name=["\']generator["\'][^>]+content=["\']WordPress\b/i', $page['body'] );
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
			? __( 'Already active - the WordPress version is hidden from the page source.', 'technical-site-auditor' )
			: '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		delete_option( self::LEGACY_OPTION );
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
			'message'   => __( 'The WordPress version is no longer printed in the generator tag or feeds, and ?ver= on core assets now carries a site-specific hash instead of the version. A page cache may keep serving the old HTML until it is cleared. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix (also undo records of remove_generator).
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );
		delete_option( self::LEGACY_OPTION );

		return array(
			'success' => true,
			'message' => __( 'The WordPress version is visible in the page source again.', 'technical-site-auditor' ),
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
 * Register the version-hiding hooks.
 *
 * Also honours the option of the merged remove_generator fix, so an upgraded
 * site stays covered before an admin screen has migrated it.
 *
 * @return void
 */
function wtsa_init_hide_versions() {
	if ( ! get_option( 'wtsa_hide_versions' ) && ! get_option( 'wtsa_remove_generator' ) ) {
		return;
	}

	// Generator meta tag in <head>.
	remove_action( 'wp_head', 'wp_generator' );

	// Generator line in RSS/Atom/RDF feeds and anywhere else the_generator runs.
	add_filter( 'the_generator', '__return_empty_string' );

	// ?ver=<core version> on scripts, styles and script modules (6.5+; the
	// import map uses the same source, so it is covered too).
	add_filter( 'style_loader_src', 'wtsa_remove_version_from_assets', 10, 2 );
	add_filter( 'script_loader_src', 'wtsa_remove_version_from_assets', 10, 2 );
	add_filter( 'script_module_loader_src', 'wtsa_remove_version_from_assets', 10, 2 );
}

/**
 * Replace the version parameter on asset URLs when it exposes the WordPress
 * core version. Other ver= values (plugin/theme versions) are left untouched
 * so cache busting keeps working.
 *
 * @param string $src    Asset URL.
 * @param string $handle Asset handle or script module ID.
 * @return string
 */
function wtsa_remove_version_from_assets( $src, $handle = '' ) {
	if ( ! is_string( $src ) || false === strpos( $src, 'ver=' ) ) {
		return $src;
	}

	$query = wp_parse_url( $src, PHP_URL_QUERY );

	if ( empty( $query ) ) {
		return $src;
	}

	parse_str( $query, $params );

	if ( empty( $params['ver'] ) || get_bloginfo( 'version' ) !== $params['ver'] ) {
		return $src;
	}

	// Replace the fingerprinting core version with a stable site-specific hash
	// so the URL still busts caches on core updates without exposing the version.
	$salt = defined( 'NONCE_SALT' ) ? NONCE_SALT : wp_salt();

	return add_query_arg( 'ver', substr( md5( $params['ver'] . $salt ), 0, 12 ), $src );
}

// This file is required from wtsa_init() on 'init' priority 5; WP_Hook never
// returns to a priority it has already passed, so run now when init is under
// way. Every hook registered above fires later.
if ( did_action( 'init' ) ) {
	wtsa_init_hide_versions();
} else {
	add_action( 'init', 'wtsa_init_hide_versions', 1 );
}
