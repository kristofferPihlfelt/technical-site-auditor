<?php
/**
 * Disable oEmbed Discovery Fixer.
 *
 * Stops OTHER sites from embedding this site's posts as rich WordPress
 * embeds: removes the oEmbed discovery <link> tags from the head and the
 * /embed/ endpoint that serves the embeddable version of each post.
 *
 * Deliberately NOT touched:
 * - the REST routes oembed/1.0/embed and oembed/1.0/proxy. The block
 *   editor's Embed block fetches previews through /proxy; removing the routes
 *   broke every new YouTube, Vimeo, X or Spotify embed in the editor.
 * - the wp-embed host script. WordPress only loads it on pages that embed a
 *   post from another WordPress site, and those embeds need it to display.
 * - embedding content from other sites (YouTube, Vimeo, ...), which keeps
 *   working exactly as before.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_oEmbed class.
 */
class WTSA_Fixer_Disable_oEmbed extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_disable_oembed';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_oembed';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Disable oEmbed Discovery', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Removes the oEmbed discovery links from the page head and the /embed/ version of your posts, so other sites can no longer show your posts as rich WordPress embeds (a plain link still works). Embedding YouTube, Vimeo and other services in your own content, and the block editor\'s Embed block, keep working. Embedding one of your own posts in another of your posts stops working.', 'technical-site-auditor' );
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
		return array( 'oembed_enabled' );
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

		// Rebuild the rewrite rules without the /embed/ endpoint (the
		// rewrite_rules_array filter below reads the option just written).
		flush_rewrite_rules( false );

		return array(
			'success'   => true,
			'message'   => __( 'oEmbed discovery links and the /embed/ endpoint removed. Other sites now show your posts as plain links instead of rich embeds. Embeds from YouTube, Vimeo and other services in your own content are not affected. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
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
		flush_rewrite_rules( false );

		return array(
			'success' => true,
			'message' => __( 'oEmbed discovery links and the /embed/ endpoint restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Remove the discovery links when the option is set.
 *
 * @return void
 */
function wtsa_disable_oembed_init() {
	if ( ! get_option( 'wtsa_disable_oembed' ) ) {
		return;
	}

	// WordPress hooks the discovery links at priority 4 (and, for
	// back-compat, at the default priority until the first run).
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 4 );
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
}

// This file is required from wtsa_init() on 'init' priority 5; WP_Hook never
// returns to a priority it has passed, so run directly when init is under way.
if ( did_action( 'init' ) ) {
	wtsa_disable_oembed_init();
} else {
	add_action( 'init', 'wtsa_disable_oembed_init', 10 );
}

// The /embed/ rewrite rules. Applies whenever the rules are (re)built, which
// apply() and revert() trigger themselves.
add_filter( 'rewrite_rules_array', 'wtsa_disable_oembed_rewrites' );

// The ?embed=true query form (plain permalinks, or a direct query string).
add_action( 'template_redirect', 'wtsa_disable_oembed_embed_requests', 1 );

/**
 * Drop every rewrite rule that maps to an embed request.
 *
 * @param array $rules Rewrite rules.
 * @return array
 */
function wtsa_disable_oembed_rewrites( $rules ) {
	if ( ! is_array( $rules ) || ! get_option( 'wtsa_disable_oembed' ) ) {
		return $rules;
	}

	foreach ( $rules as $regex => $rewrite ) {
		if ( is_string( $rewrite ) && false !== strpos( $rewrite, 'embed=true' ) ) {
			unset( $rules[ $regex ] );
		}
	}

	return $rules;
}

/**
 * Answer embed requests with a 404.
 *
 * @return void
 */
function wtsa_disable_oembed_embed_requests() {
	if ( ! get_option( 'wtsa_disable_oembed' ) || ! function_exists( 'is_embed' ) || ! is_embed() ) {
		return;
	}

	global $wp_query;

	if ( is_object( $wp_query ) && method_exists( $wp_query, 'set_404' ) ) {
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}
}
