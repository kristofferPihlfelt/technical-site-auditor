<?php
/**
 * Disable Emoji Fixer.
 *
 * Removes WordPress emoji scripts and styles that load on every page.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Emoji class.
 */
class WTSA_Fixer_Disable_Emoji extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_emoji';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable WordPress emoji scripts and styles (~15KB saved)', 'technical-site-auditor' );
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
		return array( 'emoji_scripts_loaded', 'unnecessary_scripts' );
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
	 * Check if emoji is already disabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		// Check both backup system and actual option.
		return parent::is_active() || get_option( 'wtsa_disable_emoji' );
	}

	/**
	 * Get the legacy option name for this fix.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_disable_emoji';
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
			array( 'emoji_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_emoji', true );

		return array(
			'success'   => true,
			'message'   => __( 'WordPress emoji scripts disabled. Saves ~15KB per page load.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_emoji' );

		return array(
			'success' => true,
			'message' => __( 'WordPress emoji scripts re-enabled.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Remove emoji scripts and styles when option is set.
 */
function wtsa_disable_emoji_init() {
	if ( ! get_option( 'wtsa_disable_emoji' ) ) {
		return;
	}

	// Don't disable in admin - some plugins may need it.
	if ( is_admin() ) {
		return;
	}

	// Remove emoji detection script.
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );

	// Remove emoji styles.
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );

	// Remove emoji from RSS feeds.
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );

	// Remove emoji from emails.
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

	// Remove TinyMCE emoji plugin.
	add_filter( 'tiny_mce_plugins', 'wtsa_disable_emoji_tinymce' );

	// Remove emoji DNS prefetch.
	add_filter( 'wp_resource_hints', 'wtsa_disable_emoji_dns_prefetch', 10, 2 );
}
add_action( 'init', 'wtsa_disable_emoji_init' );

/**
 * Remove TinyMCE emoji plugin.
 *
 * @param array $plugins TinyMCE plugins.
 * @return array
 */
function wtsa_disable_emoji_tinymce( $plugins ) {
	if ( is_array( $plugins ) ) {
		return array_diff( $plugins, array( 'wpemoji' ) );
	}
	return $plugins;
}

/**
 * Remove emoji DNS prefetch.
 *
 * @param array  $urls          URLs to prefetch.
 * @param string $relation_type Relation type.
 * @return array
 */
function wtsa_disable_emoji_dns_prefetch( $urls, $relation_type ) {
	if ( 'dns-prefetch' === $relation_type ) {
		$urls = array_filter( $urls, function( $url ) {
			return strpos( $url, 'https://s.w.org/images/core/emoji/' ) === false;
		} );
	}
	return $urls;
}
