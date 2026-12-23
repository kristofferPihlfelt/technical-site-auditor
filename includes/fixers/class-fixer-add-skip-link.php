<?php
/**
 * Fixer: Add a Skip-to-Content Link (classic themes).
 *
 * Prints a "Skip to content" link as the first element of <body> through the
 * wp_body_open hook, plus a few lines of inline CSS that keep it off-screen
 * until it receives keyboard focus. A tiny inline script points the link at
 * the page's main content (main, [role=main], #main, #content, #primary,
 * #site-content) and gives that element an id when it has none; without
 * JavaScript the link targets #content, the classic-theme convention.
 *
 * Classic themes only. Block themes get WordPress's own skip link as soon as
 * the template contains a <main> element, so the fix refuses there. A
 * classic theme that never calls wp_body_open() cannot be reached either;
 * the fix refuses when the theme's header.php does not contain the call.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Skip_Link class.
 */
class WTSA_Fixer_Add_Skip_Link extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_add_skip_link';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_skip_link';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Add a Skip-to-Content Link', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Adds a "Skip to content" link at the very start of every page (classic themes). It is hidden until a keyboard user tabs to it and jumps to the main content area. Block themes get WordPress\'s own skip link instead; themes that do not call wp_body_open() cannot be reached.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'content';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'missing_skip_link' );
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
	 * Whether the active theme is a block theme.
	 *
	 * @return bool
	 */
	private function is_block_theme() {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	}

	/**
	 * Whether the classic theme's header.php calls wp_body_open().
	 *
	 * Child theme first, then the parent. Unknown (no header.php found)
	 * counts as yes.
	 *
	 * @return bool
	 */
	private function theme_calls_body_open() {
		$files = array_unique( array( get_stylesheet_directory() . '/header.php', get_template_directory() . '/header.php' ) );

		foreach ( $files as $file ) {
			if ( is_readable( $file ) ) {
				$contents = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local theme file.

				return false !== strpos( $contents, 'wp_body_open' );
			}
		}

		return true;
	}

	/**
	 * Prove the fix on the front page (see WTSA_Fixer_Base::verify_effect()).
	 *
	 * The link is printed on wp_body_open, which a theme has to fire.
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

		return false !== strpos( $page['body'], 'id="wtsa-skip-link"' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active() && ! $this->is_block_theme() && $this->theme_calls_body_open();
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( $this->is_active() ) {
			return '';
		}

		if ( $this->is_block_theme() ) {
			return __( 'This is a block theme. WordPress adds its own skip link when the template contains a main element: open Appearance → Editor → Templates, select the content Group block and set Advanced → HTML element to <main>.', 'technical-site-auditor' );
		}

		if ( ! $this->theme_calls_body_open() ) {
			return __( 'The theme\'s header.php does not call wp_body_open(), so there is no place to add the link. Call wp_body_open() right after the opening body tag in a child theme\'s header.php, or add the skip link there by hand.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->can_apply() ) {
			$status = $this->get_status_info();

			return array(
				'success' => false,
				'message' => $status['reason'],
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
			'message'   => __( 'A "Skip to content" link is now the first element on every page. Press Tab on a fresh page load to see it. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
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
			'message' => __( 'The added skip link was removed.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. Not init hooks.
add_action( 'wp_head', 'wtsa_skip_link_styles', 99 );
add_action( 'wp_body_open', 'wtsa_skip_link_output', 1 );

/**
 * Whether the skip link should be printed on this request.
 *
 * @return bool
 */
function wtsa_skip_link_enabled() {
	if ( ! get_option( 'wtsa_add_skip_link' ) || is_admin() || is_feed() ) {
		return false;
	}

	// Block themes have WordPress's own skip link.
	return ! ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() );
}

/**
 * Inline CSS: off-screen until focused.
 *
 * @return void
 */
function wtsa_skip_link_styles() {
	if ( ! wtsa_skip_link_enabled() ) {
		return;
	}

	echo '<style id="wtsa-skip-link-css">.wtsa-skip-link{position:absolute;left:-9999rem;top:0;width:1px;height:1px;overflow:hidden;z-index:999999}.wtsa-skip-link:focus{left:.5rem;top:.5rem;width:auto;height:auto;overflow:visible;padding:.75rem 1.25rem;background:#fff;color:#1d2327;font-size:1rem;font-weight:600;line-height:1.4;text-decoration:underline;outline:2px solid currentColor;box-shadow:0 0 0 4px #fff}</style>' . "\n";
}

/**
 * Print the link and the target resolver.
 *
 * @return void
 */
function wtsa_skip_link_output() {
	if ( ! wtsa_skip_link_enabled() ) {
		return;
	}

	printf(
		'<a class="wtsa-skip-link" id="wtsa-skip-link" href="#content">%s</a>' . "\n",
		esc_html__( 'Skip to content', 'technical-site-auditor' )
	);

	// Point the link at the real main content once the DOM exists, and make
	// the target focusable so keyboard focus actually moves there.
	echo '<script id="wtsa-skip-link-js">document.addEventListener("DOMContentLoaded",function(){var a=document.getElementById("wtsa-skip-link");if(!a){return;}var t=document.querySelector("main,[role=main],#main,#content,#primary,#site-content,#main-content");if(!t){a.parentNode.removeChild(a);return;}if(!t.id){t.id="wtsa-main-content";}a.setAttribute("href","#"+t.id);if(!t.hasAttribute("tabindex")){t.setAttribute("tabindex","-1");}});</script>' . "\n";
}
