<?php
/**
 * Disable Emoji Fixer.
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
	 * On/off option.
	 */
	const OPTION = 'wtsa_disable_emoji';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_emoji';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Disable Emoji Scripts', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Removes WordPress\'s emoji detection script and emoji styles from the frontend (a few KB of inline code per page) plus the emoji DNS prefetch. Emoji still display, using the visitor\'s own system emoji font, which every current browser has.', 'technical-site-auditor' );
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
		return array( 'emoji_scripts_loaded' );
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
	 * Prove the fix on the front page (see WTSA_Fixer_Base::verify_effect()).
	 *
	 * The emoji detection script and its settings object are gone.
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

		return false === strpos( $page['body'], '_wpemojiSettings' ) && false === strpos( $page['body'], 'wp-emoji-release' );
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
			'message'   => __( 'WordPress emoji script and styles removed from the frontend. Emoji keep displaying with the visitor\'s system font. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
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
			'message' => __( 'WordPress emoji script and styles re-enabled.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Remove emoji scripts and styles when the option is set.
 *
 * @return void
 */
function wtsa_disable_emoji_init() {
	if ( ! get_option( 'wtsa_disable_emoji' ) ) {
		return;
	}

	// Frontend only - wp-admin keeps its emoji support.
	if ( is_admin() ) {
		return;
	}

	// Detection script.
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );

	// Styles: WordPress 6.4+ enqueues them, older versions printed them.
	remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );

	// Emoji images in feeds and emails.
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

	// Classic editor on the frontend.
	add_filter( 'tiny_mce_plugins', 'wtsa_disable_emoji_tinymce' );

	// Emoji CDN DNS prefetch.
	add_filter( 'wp_resource_hints', 'wtsa_disable_emoji_dns_prefetch', 10, 2 );
}

// This file is required from wtsa_init() on 'init' priority 5; WP_Hook never
// returns to a priority it has passed, so run directly when init is under way.
if ( did_action( 'init' ) ) {
	wtsa_disable_emoji_init();
} else {
	add_action( 'init', 'wtsa_disable_emoji_init', 10 );
}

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
	if ( 'dns-prefetch' === $relation_type && is_array( $urls ) ) {
		$urls = array_filter(
			$urls,
			function ( $url ) {
				// Removes core's emoji CDN prefetch hint; nothing is loaded from it.
				return ! is_string( $url ) || false === strpos( $url, 's.w.org/images/core/emoji/' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- filters the CDN URL out, loads nothing.
			}
		);
	}

	return $urls;
}
