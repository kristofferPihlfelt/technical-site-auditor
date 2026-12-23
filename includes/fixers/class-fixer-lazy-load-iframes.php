<?php
/**
 * Lazy Load Iframes Fixer.
 *
 * Adds loading="lazy" to iframes in post and page content that have no
 * loading attribute yet. The first iframe of the main content is left alone,
 * like WordPress core does: it is usually above the fold (a hero video or
 * map), and lazy-loading it would delay the largest paint.
 *
 * Scope: the_content only. Iframes in widgets, theme templates and
 * page-builder sections outside the content are not touched.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Lazy_Load_Iframes class.
 */
class WTSA_Fixer_Lazy_Load_Iframes extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_lazy_load_iframes';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'lazy_load_iframes';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Lazy Load Content Iframes', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Adds loading="lazy" to iframes (videos, maps, embeds) in post and page content that do not have a loading attribute yet. The first iframe of the main content is left to load normally, as WordPress itself does, because it is usually visible straight away. Iframes in widgets and theme templates are not changed.', 'technical-site-auditor' );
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
		return array( 'iframe_no_lazy' );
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
			'message'   => __( 'Iframes in post and page content now load lazily, except the first one in the main content. Iframes in widgets and theme templates are unchanged. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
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
			'message' => __( 'Content iframes are printed unchanged again (WordPress\'s own lazy loading still applies).', 'technical-site-auditor' ),
		);
	}
}

// Runtime: after core's wp_filter_content_tags (priority 12), so iframes core
// already marked keep core's decision. Not an init hook.
add_filter( 'the_content', 'wtsa_lazy_load_iframes_content', 99 );

/**
 * Add loading="lazy" to content iframes without a loading attribute.
 *
 * @param string $content Content.
 * @return string
 */
function wtsa_lazy_load_iframes_content( $content ) {
	static $main_content_seen = false;

	if ( ! is_string( $content ) || '' === $content || false === stripos( $content, '<iframe' ) ) {
		return $content;
	}

	if ( is_admin() || is_feed() || ! get_option( 'wtsa_lazy_load_iframes' ) ) {
		return $content;
	}

	// The first iframe of the first main-loop content stays eager, like core
	// (wp_get_loading_optimization_attributes). Secondary loops and widgets
	// are not above-the-fold content, so they get no exemption.
	$skip_first = false;

	if ( ! $main_content_seen && in_the_loop() && is_main_query() ) {
		$main_content_seen = true;
		$skip_first        = true;
	}

	$result = preg_replace_callback(
		'/<iframe(?=[\s>\/])[^>]*>/i',
		function ( $matches ) use ( &$skip_first, $content ) {
			$tag    = $matches[0][0];
			$offset = (int) $matches[0][1];

			// A <noscript> fallback (the Google Tag Manager frame) and hidden
			// or 0/1-pixel frames are not content: they are neither "the first
			// iframe" nor worth lazy-loading. Same rule as the iframes checker
			// (WTSA_Checker_Iframes::is_hidden_iframe()).
			if ( wtsa_lazy_load_iframes_in_noscript( $content, $offset ) || wtsa_lazy_load_iframes_is_hidden( $tag ) ) {
				return $tag;
			}

			if ( $skip_first ) {
				$skip_first = false;
				return $tag;
			}

			// Already decided by core, the author or another plugin.
			if ( preg_match( '/\sloading\s*=/i', $tag ) ) {
				return $tag;
			}

			return preg_replace( '/^<iframe/i', '<iframe loading="lazy"', $tag );
		},
		$content,
		-1,
		$count,
		PREG_OFFSET_CAPTURE
	);

	// A regex failure returns null; never blank out the content.
	return is_string( $result ) ? $result : $content;
}

/**
 * Whether the byte offset lies inside a <noscript> element.
 *
 * @param string $content Content.
 * @param int    $offset  Byte offset of the iframe tag.
 * @return bool
 */
function wtsa_lazy_load_iframes_in_noscript( $content, $offset ) {
	$before = strtolower( substr( $content, 0, $offset ) );
	$open   = strrpos( $before, '<noscript' );

	if ( false === $open ) {
		return false;
	}

	$close = strrpos( $before, '</noscript' );

	return false === $close || $close < $open;
}

/**
 * Whether an iframe tag is invisible: the hidden attribute, display:none or
 * visibility:hidden inline, or a 0/1-pixel width or height (attribute or
 * inline style).
 *
 * @param string $tag Opening iframe tag.
 * @return bool
 */
function wtsa_lazy_load_iframes_is_hidden( $tag ) {
	// The hidden attribute, looked for outside the quoted attribute values
	// (title="hidden gems" is not hidden).
	$bare = preg_replace( '/"[^"]*"|\'[^\']*\'/', '""', $tag );

	if ( is_string( $bare ) && preg_match( '/\shidden(?:\s|=|>|\/)/i', $bare ) ) {
		return true;
	}

	if ( preg_match_all( '/\s(width|height)\s*=\s*["\']?\s*([0-9.]+)\s*(?:px)?\s*["\']?/i', $tag, $sizes, PREG_SET_ORDER ) ) {
		foreach ( $sizes as $size ) {
			if ( (float) $size[2] <= 1 ) {
				return true;
			}
		}
	}

	if ( preg_match( '/\sstyle\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $style ) ) {
		$css = strtolower( preg_replace( '/\s+/', '', isset( $style[3] ) && '' !== $style[3] ? $style[3] : $style[2] ) );

		if ( false !== strpos( $css, 'display:none' ) || false !== strpos( $css, 'visibility:hidden' ) ) {
			return true;
		}

		if ( preg_match( '/(?:^|;)(?:width|height):(?:0|1)(?:px)?(?:;|$|!)/', $css ) ) {
			return true;
		}
	}

	return false;
}
