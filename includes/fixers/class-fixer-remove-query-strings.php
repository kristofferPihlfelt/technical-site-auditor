<?php
/**
 * Remove Query Strings Fixer.
 *
 * Removes version query strings from static resources for better caching.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Remove_Query_Strings class.
 */
class WTSA_Fixer_Remove_Query_Strings extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'remove_query_strings';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove version query strings from CSS/JS for better CDN caching', 'technical-site-auditor' );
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
		return array( 'query_strings_on_static', 'cache_headers_missing' );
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
	 * Check if query strings are already removed.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_remove_query_strings' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_remove_query_strings';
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
			array( 'query_strings_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_remove_query_strings', true );

		return array(
			'success'   => true,
			'message'   => __( 'Query strings removed from static resources. This improves CDN and proxy caching.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_remove_query_strings' );

		return array(
			'success' => true,
			'message' => __( 'Query strings restored on static resources.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Remove query strings from scripts and styles.
 */
function wtsa_remove_query_strings_init() {
	if ( ! get_option( 'wtsa_remove_query_strings' ) ) {
		return;
	}

	// Don't remove in admin - version strings help with cache busting during updates.
	if ( is_admin() ) {
		return;
	}

	add_filter( 'script_loader_src', 'wtsa_remove_query_strings_filter', 15 );
	add_filter( 'style_loader_src', 'wtsa_remove_query_strings_filter', 15 );
}
add_action( 'init', 'wtsa_remove_query_strings_init' );

/**
 * Remove query string from URL.
 *
 * @param string $src Source URL.
 * @return string
 */
function wtsa_remove_query_strings_filter( $src ) {
	if ( empty( $src ) ) {
		return $src;
	}

	// Only process local resources.
	$site_url = wp_parse_url( home_url(), PHP_URL_HOST );
	$src_host = wp_parse_url( $src, PHP_URL_HOST );

	// Skip external resources - they need their query strings.
	if ( $src_host && $src_host !== $site_url ) {
		return $src;
	}

	// Remove version query string.
	if ( strpos( $src, '?ver=' ) !== false || strpos( $src, '&ver=' ) !== false ) {
		$src = remove_query_arg( 'ver', $src );
	}

	return $src;
}
