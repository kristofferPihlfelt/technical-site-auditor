<?php
/**
 * Add Noopener Fixer.
 *
 * Adds rel="noopener" to links in post and page content that open in a new
 * tab (target="_blank") and have neither noopener nor noreferrer.
 *
 * Scope: the_content only. Links in menus, widgets, the theme's header and
 * footer and page-builder templates are not touched - the external-links
 * checker reports those as guided issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Noopener class.
 */
class WTSA_Fixer_Add_Noopener extends WTSA_Fixer_Base {

	/**
	 * The option that switches the runtime filter on.
	 */
	const OPTION = 'wtsa_add_noopener';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_noopener';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Add noopener to New-Tab Content Links', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Adds rel="noopener" to links in post and page content that open in a new tab (target="_blank") and have neither noopener nor noreferrer. Links in menus, widgets and theme templates are not changed. Current browsers already treat such links as noopener, so this is hardening for older browsers.', 'technical-site-auditor' );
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
		return array( 'external_no_noopener' );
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
			'message'   => __( 'rel="noopener" is now added to new-tab links in post and page content when the page is displayed. The stored content is not changed. Links in menus, widgets and theme templates must be fixed where they are defined.', 'technical-site-auditor' ),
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
			'message' => __( 'Content links are shown exactly as stored again (rel="noopener" is no longer added).', 'technical-site-auditor' ),
		);
	}
}

// Runtime: post and page content only. No init hook involved, so the
// init-priority rule does not apply here.
add_filter( 'the_content', 'wtsa_add_noopener_to_content', 999 );

/**
 * Add rel="noopener" to new-tab links in content.
 *
 * Only real <a> elements are touched (never <area>, <abbr> or any other tag
 * whose name starts with "a"), only the rel attribute itself is read and
 * written (never data-rel or aria-*), and a link that already carries
 * noopener or noreferrer is left alone.
 *
 * @param string $content Post content.
 * @return string
 */
function wtsa_add_noopener_to_content( $content ) {
	if ( ! is_string( $content ) || '' === $content || ! get_option( 'wtsa_add_noopener' ) ) {
		return $content;
	}

	if ( false === stripos( $content, '_blank' ) ) {
		return $content;
	}

	if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
		$processor = new WP_HTML_Tag_Processor( $content );
		$changed   = false;

		while ( $processor->next_tag( array( 'tag_name' => 'a' ) ) ) {
			$target = $processor->get_attribute( 'target' );

			if ( ! is_string( $target ) || '_blank' !== strtolower( trim( $target ) ) ) {
				continue;
			}

			$rel    = $processor->get_attribute( 'rel' );
			$rel    = is_string( $rel ) ? $rel : '';
			$tokens = wtsa_noopener_rel_tokens( $rel );

			if ( in_array( 'noopener', $tokens, true ) || in_array( 'noreferrer', $tokens, true ) ) {
				continue;
			}

			$processor->set_attribute( 'rel', trim( $rel . ' noopener' ) );
			$changed = true;
		}

		return $changed ? $processor->get_updated_html() : $content;
	}

	// WordPress < 6.2: a strict tag matcher. "<a" must be followed by
	// whitespace or ">", so <abbr>, <area> and <address> never match.
	$result = preg_replace_callback(
		'/<a(\s[^>]*)?>/i',
		'wtsa_noopener_rewrite_tag',
		$content
	);

	// A regex failure (backtrack limit on huge content) returns null; never
	// blank the content because of it.
	return is_string( $result ) ? $result : $content;
}

/**
 * Lower-case rel tokens.
 *
 * @param string $rel Raw rel value.
 * @return string[]
 */
function wtsa_noopener_rel_tokens( $rel ) {
	$tokens = preg_split( '/\s+/', strtolower( trim( (string) $rel ) ) );

	return is_array( $tokens ) ? array_filter( $tokens ) : array();
}

/**
 * Rewrite one <a> start tag (fallback parser for WordPress < 6.2).
 *
 * @param array $matches preg match: 0 = whole tag, 1 = attribute string.
 * @return string
 */
function wtsa_noopener_rewrite_tag( $matches ) {
	$tag        = $matches[0];
	$attributes = isset( $matches[1] ) ? $matches[1] : '';

	if ( '' === $attributes ) {
		return $tag;
	}

	// name, optionally = "value" | 'value' | value.
	if ( ! preg_match_all( '/([^\s=\/>"\']+)(?:\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+))?/', $attributes, $found, PREG_SET_ORDER ) ) {
		return $tag;
	}

	$target  = null;
	$rel     = null;
	$rel_raw = '';

	foreach ( $found as $attribute ) {
		$name  = strtolower( $attribute[1] );
		$value = isset( $attribute[2] ) ? trim( $attribute[2], '"\'' ) : '';

		if ( 'target' === $name && null === $target ) {
			$target = $value;
		} elseif ( 'rel' === $name && null === $rel ) {
			$rel     = $value;
			$rel_raw = $attribute[0];
		}
	}

	if ( null === $target || '_blank' !== strtolower( trim( html_entity_decode( $target, ENT_QUOTES ) ) ) ) {
		return $tag;
	}

	$tokens = wtsa_noopener_rel_tokens( null === $rel ? '' : $rel );

	if ( in_array( 'noopener', $tokens, true ) || in_array( 'noreferrer', $tokens, true ) ) {
		return $tag;
	}

	if ( null === $rel ) {
		// No rel attribute at all: add one right after "<a".
		return '<a rel="noopener"' . $attributes . substr( $tag, 2 + strlen( $attributes ) );
	}

	$new_rel = 'rel="' . esc_attr( trim( $rel . ' noopener' ) ) . '"';
	$pos     = strpos( $tag, $rel_raw );

	if ( false === $pos ) {
		return $tag;
	}

	return substr( $tag, 0, $pos ) . $new_rel . substr( $tag, $pos + strlen( $rel_raw ) );
}
