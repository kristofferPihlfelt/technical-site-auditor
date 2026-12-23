<?php
/**
 * Font Display Fixer.
 *
 * Adds display=swap to Google Fonts stylesheet URLs, so text is shown in a
 * fallback font while the web font downloads.
 *
 * Covered:
 * - Google Fonts stylesheets enqueued the WordPress way (style_loader_src);
 * - Google Fonts URLs printed directly into the page <head> - a hard-coded
 *   <link> or an @import inside an inline <style> block. These are rewritten
 *   through an output buffer that is opened at the very start of wp_head and
 *   closed at its very end, so nothing outside the head is ever buffered.
 *   When another plugin leaves a buffer of its own open inside wp_head, the
 *   head is passed through unchanged.
 *
 * Not covered: @import rules inside external .css files, Google Fonts loaded
 * outside the head or by JavaScript (Web Font Loader), and self-hosted
 * @font-face rules (they need font-display: swap in the CSS itself).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Font_Display class.
 */
class WTSA_Fixer_Font_Display extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_font_display_swap';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_font_display_swap';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Add display=swap to Google Fonts', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Adds display=swap to Google Fonts stylesheets that are enqueued through WordPress or printed in the page head (a link tag or an @import in an inline style), so text shows immediately in a fallback font. Not covered: @import inside external CSS files, fonts loaded by JavaScript, and self-hosted fonts, which need font-display: swap in their own @font-face rules.', 'technical-site-auditor' );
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
		return array( 'font_no_display_swap' );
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
	 * Driven by detected Google Fonts URLs, not a site-wide toggle card.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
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
			'message'   => __( 'display=swap is now added to Google Fonts stylesheets enqueued through WordPress or printed in the page head. Google Fonts loaded from inside other CSS files or by JavaScript are not changed. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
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
			'message' => __( 'Google Fonts URLs are printed unchanged again.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. None of these is an init hook.
add_filter( 'style_loader_src', 'wtsa_add_font_display_swap', 10, 2 );
add_action( 'wp_head', 'wtsa_font_display_head_start', ~PHP_INT_MAX );
add_action( 'wp_head', 'wtsa_font_display_head_end', PHP_INT_MAX );

/**
 * Append display=swap to one Google Fonts stylesheet URL.
 *
 * @param string $url URL (raw or HTML-escaped).
 * @return string
 */
function wtsa_font_display_append_swap( $url ) {
	if ( ! is_string( $url ) || false === stripos( $url, 'fonts.googleapis.com' ) || false !== stripos( $url, 'display=' ) ) {
		return $url;
	}

	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . 'display=swap';
}

/**
 * Add display=swap to enqueued Google Fonts URLs.
 *
 * @param string $src    Stylesheet URL.
 * @param string $handle Style handle.
 * @return string
 */
function wtsa_add_font_display_swap( $src, $handle = '' ) {
	unset( $handle );

	if ( ! get_option( 'wtsa_font_display_swap' ) ) {
		return $src;
	}

	return wtsa_font_display_append_swap( $src );
}

/**
 * Open the head buffer (first callback on wp_head).
 *
 * @return void
 */
function wtsa_font_display_head_start() {
	if ( is_admin() || is_feed() || ! get_option( 'wtsa_font_display_swap' ) ) {
		return;
	}

	$GLOBALS['wtsa_font_display_ob_level'] = ob_get_level();
	ob_start();
}

/**
 * Close the head buffer (last callback on wp_head) and rewrite it.
 *
 * Only when the buffer on top is still ours: if something inside wp_head
 * opened a buffer and left it open, closing "ours" would close theirs, so
 * the head is left alone and our buffer simply flushes with the page.
 *
 * @return void
 */
function wtsa_font_display_head_end() {
	if ( ! isset( $GLOBALS['wtsa_font_display_ob_level'] ) ) {
		return;
	}

	$level = (int) $GLOBALS['wtsa_font_display_ob_level'];
	unset( $GLOBALS['wtsa_font_display_ob_level'] );

	if ( ob_get_level() !== $level + 1 ) {
		return;
	}

	$head = ob_get_clean();

	if ( ! is_string( $head ) ) {
		return;
	}

	echo wtsa_font_display_rewrite_head( $head ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page's own head markup, only Google Fonts URLs extended.
}

/**
 * Add display=swap to every Google Fonts stylesheet URL in head markup.
 *
 * Matches the css and css2 endpoints only (never the bare preconnect host),
 * up to the closing quote, parenthesis, whitespace or tag end.
 *
 * @param string $html Head markup.
 * @return string
 */
function wtsa_font_display_rewrite_head( $html ) {
	if ( false === stripos( $html, 'fonts.googleapis.com/css' ) ) {
		return $html;
	}

	$result = preg_replace_callback(
		'#(?:https?:)?//fonts\.googleapis\.com/css2?\?[^"\'\s()<>\\\\]*#i',
		function ( $matches ) {
			return wtsa_font_display_append_swap( $matches[0] );
		},
		$html
	);

	return is_string( $result ) ? $result : $html;
}
