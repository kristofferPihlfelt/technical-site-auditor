<?php
/**
 * Hide Versions Fixer.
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
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'hide_versions';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Hide WordPress version from source code', 'technical-site-auditor' );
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
			array( 'was_visible' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_hide_versions', true );

		return array(
			'success'   => true,
			'message'   => __( 'WordPress version hidden from source code.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_hide_versions' );

		return array(
			'success' => true,
			'message' => __( 'WordPress version is now visible again.', 'technical-site-auditor' ),
		);
	}
}

// Apply hooks when option is set.
add_action( 'init', 'wtsa_init_hide_versions' );

/**
 * Initialize version hiding.
 */
function wtsa_init_hide_versions() {
	if ( get_option( 'wtsa_hide_versions' ) ) {
		// Remove generator meta tag.
		remove_action( 'wp_head', 'wp_generator' );

		// Remove version from RSS feeds.
		add_filter( 'the_generator', '__return_empty_string' );

		// Remove version from scripts and styles.
		add_filter( 'style_loader_src', 'wtsa_remove_version_from_assets', 10, 2 );
		add_filter( 'script_loader_src', 'wtsa_remove_version_from_assets', 10, 2 );
	}
}

/**
 * Remove version parameter from asset URLs.
 *
 * @param string $src    Asset URL.
 * @param string $handle Asset handle.
 * @return string
 */
function wtsa_remove_version_from_assets( $src, $handle ) {
	if ( strpos( $src, 'ver=' ) ) {
		$src = remove_query_arg( 'ver', $src );
	}
	return $src;
}
