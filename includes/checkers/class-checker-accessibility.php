<?php
/**
 * Accessibility Checker.
 *
 * Checks for basic accessibility issues that can be detected via DOM.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Accessibility class.
 *
 * Checks basic accessibility issues.
 */
class WTSA_Checker_Accessibility extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'accessibility';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Accessibility Basics', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'html_no_lang'              => array(
				'title'       => __( 'HTML missing lang attribute', 'technical-site-auditor' ),
				'description' => __( 'The <html> element has no lang attribute, so screen readers and translation tools have to guess the page language.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress prints the attribute itself through language_attributes(), so a missing lang almost always means the theme hard-codes its <html> tag. 1) Check Settings → General → Site Language. 2) In a classic theme, open header.php (in a child theme) and make sure the tag reads <html <?php language_attributes(); ?>>. 3) If a page builder, AMP or caching plugin outputs its own <html> tag, look for a language setting there or ask its author. Block themes always use WordPress\'s own document template, so check plugins that replace the template.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'html_lang_invalid'         => array(
				'title'       => __( 'HTML lang attribute is not a valid language tag', 'technical-site-auditor' ),
				'description' => __( 'The <html> element has a lang attribute, but its value is not a valid BCP 47 language tag (valid examples: sv, sv-SE, zh-yue, zh-Hant-TW). Common causes are an underscore (sv_SE, the PHP locale format) or a language name (swedish).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use a hyphen-separated code: a 2-3 letter language, optionally followed by a script and/or a region - sv, sv-SE, en-US, pt-BR, zh-Hant-TW. WordPress\'s language_attributes() always prints this form, so a wrong value means something prints the locale directly: 1) In a classic theme, open header.php and replace a hard-coded lang="..." or lang="<?php echo get_locale(); ?>" with <?php language_attributes(); ?>. 2) If the tag is already correct there, a plugin filters language_attributes - deactivate translation, SEO or AMP plugins one at a time to find it. 3) Confirm Settings → General → Site Language is set.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_html_lang',
				'collapse'    => true,
			),
			'viewport_blocks_zoom'      => array(
				'title'       => __( 'Viewport prevents zooming', 'technical-site-auditor' ),
				'description' => __( 'The viewport meta tag contains user-scalable=no or a maximum-scale below 2, which stops visitors from pinch-zooming the page on many mobile browsers (WCAG 1.4.4 Resize Text).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Change the viewport tag to <meta name="viewport" content="width=device-width, initial-scale=1"> - remove user-scalable=no and maximum-scale. The tag usually comes from the theme: in a classic theme look in header.php or the theme\'s wp_head output (search the theme files for "user-scalable" or "maximum-scale"), otherwise check theme options, an app/PWA or AMP plugin, or a page builder\'s "disable zoom" setting. If it was added to stop iOS zooming into form fields, give the fields a font size of at least 16px instead.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'aria_hidden_focusable'     => array(
				'title'       => __( 'Focusable elements inside aria-hidden="true" (needs manual confirmation)', 'technical-site-auditor' ),
				'description' => __( 'One or more elements marked aria-hidden="true" contain links, buttons or form fields that may still be reachable with the Tab key. CSS that hides the container is not visible to a static scan, so this needs to be confirmed in a browser before it counts as a fault.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Confirm it first: open the page, press Tab repeatedly and watch whether focus enters the container listed in the details. If it never does, the container is hidden by CSS and nothing needs fixing. If focus does land inside: 1) when the content is meant to be hidden (a closed menu or an inactive slide), hide it properly with the hidden attribute, display:none or the inert attribute on the container, which also removes it from the tab order; 2) when the content is visible and usable, remove aria-hidden="true" from the container and use it only on decorative parts such as icons. Never put aria-hidden="true" on an element that can receive focus or on an ancestor of one. If the markup comes from a slider, menu or popup plugin, report it to its author.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'inline_style_low_contrast' => array(
				'title'       => __( 'Low colour contrast in inline styles', 'technical-site-auditor' ),
				'description' => __( 'Elements whose own style attribute sets both a text colour and a background colour were measured below the WCAG contrast minimum (4.5:1, or 3:1 for large text). Only inline hex and rgb() colours are checked; stylesheet colours are invisible to this scan.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the page in the editor, select the block listed in the details and change its colours in the block sidebar (Styles → Color → Text / Background) until a contrast checker such as the WebAIM Contrast Checker shows at least 4.5:1 (3:1 for text of 24px, or 18.66px bold, and larger). The editor\'s colour panel also warns when contrast is too low. For a full contrast audit, including stylesheet colours, hover states and text on images, run a browser tool such as axe DevTools, Lighthouse or WAVE.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_form_labels'       => array(
				'title'       => __( 'Form fields without a label', 'technical-site-auditor' ),
				'description' => __( 'Visible form fields have no accessible name: no <label>, aria-label, aria-labelledby or title. Placeholder text is not a label. Hidden fields, spam honeypots and CAPTCHA response fields are not counted.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give every visible field a label. 1) Form plugins (Contact Form 7, Gravity Forms, WPForms, Fluent Forms): turn on the field label or "show label" option instead of using only a placeholder; to hide a label visually, use the plugin\'s "screen reader only" label setting. 2) The search field: in block themes select the Search block and switch "Show label" on, or set a label text that is hidden visually; in classic themes use get_search_form(), which prints a labelled field. 3) Hand-written HTML: add <label for="field-id">Name</label> matching the field\'s id, or aria-label="Name" on the field. The details list the fields found.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'empty_button'              => array(
				'title'       => __( 'Button with no accessible text', 'technical-site-auditor' ),
				'description' => __( 'Visible buttons have no accessible name - no text, aria-label, aria-labelledby, title or labelled image - so screen readers announce only "button".', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Icon-only buttons (menu toggles, close, search, slider arrows, cart icons) need a name. 1) Theme or plugin buttons: update the theme or plugin first - most fixed this - and otherwise report it to the author. 2) Your own markup or a custom HTML block: add aria-label="Open menu" (describe the action) to the <button>, or put visually hidden text inside it, e.g. <span class="screen-reader-text">Open menu</span>. 3) For an icon <svg>, add aria-hidden="true" to the svg and put the label on the button. The details list sample buttons.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'image_link_no_alt'         => array(
				'title'       => __( 'Image link with no accessible text', 'technical-site-auditor' ),
				'description' => __( 'A link contains only an image (or icon) and neither the image nor the link carries text, so screen readers cannot say where the link goes.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give the image alt text that names the destination, not the picture: "Home" or the site name for a logo, "Instagram" for a social icon. 1) Image inside a post: select the Image block and fill in "Alternative text" in the block sidebar - the alt text is stored in the post, so changing it in the Media Library does not update images already inserted. 2) Site Logo block or Customizer logo: edit the logo image\'s alt text in the Media Library (the logo uses the library value). 3) Social icon or theme markup without an image alt: add aria-label="Instagram" to the link, or use the Social Icons block, which labels each link. The details list sample links.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'missing_skip_link'         => array(
				'title'       => __( 'No skip-to-content link detected', 'technical-site-auditor' ),
				'description' => __( 'No "skip to content" link was found at the top of the page. A skip link lets keyboard users jump past the header and menu; it is the most common way to meet WCAG 2.4.1 Bypass Blocks (landmarks and headings can also meet it). Skip links with unusual markup may not be detected.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Block themes: WordPress adds the skip link itself as long as the template has a <main> element - open Appearance → Editor → Templates, select the content Group block and set Advanced → HTML element to <main>. 2) Classic themes: check the theme\'s settings for an accessibility or skip-link option, or update the theme. Otherwise add, as the first element inside <body> (in a child theme\'s header.php, after wp_body_open()): <a class="skip-link screen-reader-text" href="#content">Skip to content</a>, and make sure the main content wrapper has id="content". The "screen-reader-text" class hides the link until it receives keyboard focus in most themes.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_skip_link',
				'collapse'    => true,
			),
			'tabindex_positive'         => array(
				'title'       => __( 'Positive tabindex values', 'technical-site-auditor' ),
				'description' => __( 'Elements use tabindex values above 0, which move them ahead of everything else in the keyboard tab order regardless of where they appear on the page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Change tabindex="1" (or any positive number) to tabindex="0" if the element must be focusable, or remove the attribute from links, buttons and form fields, which are focusable already. Let the order of the HTML decide the tab order. If the value comes from a form or slider plugin, look for a "tab index" setting in the plugin (Gravity Forms has one) and clear it. Then tab through the page to check the order.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run accessibility checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$dom    = isset( $context['dom'] ) ? $context['dom'] : null;
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = isset( $context['url'] ) ? $context['url'] : '';

		if ( ! $dom instanceof DOMDocument || ! $xpath instanceof DOMXPath || '' === $url ) {
			return $issues;
		}

		// A truncated document cannot prove that something is missing.
		$truncated = ! empty( $context['html_truncated'] );

		// Check 1: HTML lang attribute. The two lang issues are mutually
		// exclusive by construction - a missing attribute is reported as
		// html_no_lang, a present but malformed one as html_lang_invalid.
		$html = $dom->getElementsByTagName( 'html' )->item( 0 );
		if ( $html ) {
			if ( ! $html->hasAttribute( 'lang' ) ) {
				$issues[] = $this->create_issue( 'html_no_lang', $url );
			} else {
				$lang      = trim( $html->getAttribute( 'lang' ) );
				$site_lang = str_replace( '_', '-', (string) get_bloginfo( 'language' ) );

				// WordPress prints some locales in a shape BCP 47 does not
				// have (pt-PT-ao90); the fix would print the same value.
				if ( ! $this->is_valid_language_tag( $lang ) && 0 !== strcasecmp( $lang, $site_lang ) ) {
					$details = array(
						'lang'   => ( '' === $lang ) ? '(empty)' : $lang,
						'reason' => $this->describe_invalid_language_tag( $lang ),
					);

					// The fix filters language_attributes(); a theme that
					// hard-codes its <html> tag never calls it.
					if ( ! $this->theme_uses_language_attributes() ) {
						$details['fix_type'] = 'guided';
						$details['note']     = __( 'The active theme\'s header.php does not call language_attributes(), so the lang value is hard-coded in the theme and has to be corrected there.', 'technical-site-auditor' );
					}

					$issues[] = $this->create_issue( 'html_lang_invalid', $url, $details );
				}
			}
		}

		// Check 2: Viewport that blocks zooming.
		$issues = array_merge( $issues, $this->check_viewport_zoom( $xpath, $url ) );

		// Check 3: Form labels.
		$issues = array_merge( $issues, $this->check_form_labels( $xpath, $url ) );

		// Check 4: Empty buttons.
		$issues = array_merge( $issues, $this->check_empty_buttons( $xpath, $url ) );

		// Check 5: Image-only links.
		$issues = array_merge( $issues, $this->check_image_links( $xpath, $url ) );

		// Check 6: Skip link (only on front page or singular pages).
		if ( ! $truncated && ( ! empty( $context['is_front'] ) || ! empty( $context['is_singular'] ) ) ) {
			$raw_html = isset( $context['html'] ) ? (string) $context['html'] : '';
			$issues   = array_merge( $issues, $this->check_skip_link( $xpath, $url, $raw_html ) );
		}

		// Check 7: Positive tabindex.
		$issues = array_merge( $issues, $this->check_tabindex( $xpath, $url ) );

		// Check 8: Focusable elements inside aria-hidden containers.
		$issues = array_merge( $issues, $this->check_aria_hidden_focusable( $xpath, $url ) );

		// Check 9: Contrast, limited to colours declared in inline styles.
		$issues = array_merge( $issues, $this->check_inline_contrast( $xpath, $url ) );

		return $issues;
	}

	/**
	 * Whether the active theme prints its <html> tag through
	 * language_attributes().
	 *
	 * Block themes always use WordPress's own document template, which does.
	 * For classic themes header.php of the child and parent theme is read.
	 * Unknown means yes (the fix is offered).
	 *
	 * @return bool
	 */
	private function theme_uses_language_attributes() {
		static $result = null;

		if ( null !== $result ) {
			return $result;
		}

		$result = true;

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return $result;
		}

		$files = array_unique(
			array(
				trailingslashit( get_stylesheet_directory() ) . 'header.php',
				trailingslashit( get_template_directory() ) . 'header.php',
			)
		);

		foreach ( $files as $file ) {
			if ( ! is_readable( $file ) ) {
				continue;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$contents = (string) file_get_contents( $file );

			if ( false === stripos( $contents, '<html' ) ) {
				continue;
			}

			$result = false !== strpos( $contents, 'language_attributes' );

			return $result;
		}

		return $result;
	}

	/**
	 * Check the viewport meta tag for zoom restrictions.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_viewport_zoom( $xpath, $url ) {
		$meta = $this->query_first( $xpath, '//meta[translate(@name, "VIEWPORT", "viewport")="viewport"]' );

		if ( ! $meta ) {
			return array();
		}

		$content = strtolower( preg_replace( '/\s+/', '', $meta->getAttribute( 'content' ) ) );
		$reasons = array();

		if ( preg_match( '/user-scalable=(no|0)(?:[,;]|$)/', $content ) ) {
			$reasons[] = 'user-scalable=no';
		}

		if ( preg_match( '/maximum-scale=([0-9.]+)/', $content, $m ) && (float) $m[1] < 2 ) {
			$reasons[] = 'maximum-scale=' . $m[1];
		}

		if ( empty( $reasons ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'viewport_blocks_zoom',
				$url,
				array(
					'viewport' => $meta->getAttribute( 'content' ),
					'reasons'  => $reasons,
				)
			),
		);
	}

	/**
	 * Whether a lang value is a plausible BCP 47 language tag.
	 *
	 * Validates the shape, not membership of the IANA registry: a 2-3 letter
	 * primary subtag, up to three 3-letter extended language subtags (zh-yue),
	 * an optional 4-letter script subtag, an optional 2-letter
	 * or 3-digit region subtag, and optional variant subtags. That is enough
	 * to catch the values that actually break - empty strings, language names
	 * ("swedish") and PHP locales using an underscore ("sv_SE").
	 *
	 * @param string $lang Attribute value (already trimmed).
	 * @return bool True when the value looks like a valid language tag.
	 */
	private function is_valid_language_tag( $lang ) {
		if ( '' === $lang ) {
			return false;
		}

		// Grandfathered/private-use tags are rare but legal - do not flag them.
		if ( preg_match( '/^(x|i)(-[A-Za-z0-9]{1,8})+$/', $lang ) ) {
			return true;
		}

		$pattern = '/^[A-Za-z]{2,3}'          // Primary subtag: sv, eng.
			. '(-[A-Za-z]{3}){0,3}'           // Extended language: zh-yue.
			. '(-[A-Za-z]{4})?'               // Script: Hant.
			. '(-([A-Za-z]{2}|[0-9]{3}))?'    // Region: SE, 419.
			. '((-[A-Za-z0-9]{5,8})|(-[0-9][A-Za-z0-9]{3}))*'  // Variants: 1996.
			. '(-x(-[A-Za-z0-9]{1,8})+)?$/';  // Private use suffix.

		return (bool) preg_match( $pattern, $lang );
	}

	/**
	 * Describe why a lang value was rejected, for the issue details.
	 *
	 * @param string $lang Attribute value (already trimmed).
	 * @return string Human-readable reason.
	 */
	private function describe_invalid_language_tag( $lang ) {
		if ( '' === $lang ) {
			return __( 'The lang attribute is present but empty.', 'technical-site-auditor' );
		}

		if ( false !== strpos( $lang, '_' ) ) {
			return __( 'Underscore used instead of hyphen - this is the PHP locale format (sv_SE), not a language tag (sv-SE).', 'technical-site-auditor' );
		}

		if ( preg_match( '/^[A-Za-z]{4,}$/', $lang ) ) {
			return __( 'This looks like a language name rather than a language code.', 'technical-site-auditor' );
		}

		return __( 'The value does not match the expected language-script-region shape (e.g. sv, sv-SE, zh-Hant-TW).', 'technical-site-auditor' );
	}

	/**
	 * Check for focusable elements inside aria-hidden="true" containers.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_aria_hidden_focusable( $xpath, $url ) {
		$issues = array();

		$hidden_containers = $xpath->query( '//*[@aria-hidden="true"]' );

		if ( ! $hidden_containers || 0 === $hidden_containers->length ) {
			return $issues;
		}

		$focusable_query = './/a[@href] | .//button | .//input | .//select | .//textarea | .//*[@tabindex]';

		$total   = 0;
		$samples = array();

		foreach ( $hidden_containers as $container ) {
			// A container nested inside another aria-hidden container would
			// report the same descendants twice.
			if ( $this->has_aria_hidden_ancestor( $container ) ) {
				continue;
			}

			// Content that is also hidden from rendering is not focusable, so
			// there is nothing to tab into. Only what we can see in the markup
			// is considered - a CSS class that hides it is invisible here.
			if ( $this->is_hidden_from_rendering( $container ) ) {
				continue;
			}

			// Widget markup that a framework stylesheet hides (Bootstrap
			// .modal, .offcanvas, .collapse, .dropdown-menu, ...) is the most
			// common shape of this pattern, and a static scan cannot see the
			// rule that hides it. Reporting it would accuse every Bootstrap
			// site of a WCAG failure for using the framework as documented.
			if ( $this->is_stylesheet_hidden_widget( $container ) ) {
				continue;
			}

			$focusables = $xpath->query( $focusable_query, $container );

			if ( ! $focusables ) {
				continue;
			}

			foreach ( $focusables as $el ) {
				if ( ! $this->is_keyboard_focusable( $el ) ) {
					continue;
				}

				++$total;

				if ( count( $samples ) < 5 ) {
					$samples[] = array(
						'container' => $this->describe_element( $container ),
						'focusable' => $this->describe_element( $el ),
					);
				}
			}
		}

		if ( $total > 0 ) {
			$issues[] = $this->create_issue(
				'aria_hidden_focusable',
				$url,
				array(
					'count'    => $total,
					'elements' => $samples,
				)
			);
		}

		return $issues;
	}

	/**
	 * Whether a node has an aria-hidden="true" ancestor.
	 *
	 * @param DOMNode $node Node to check.
	 * @return bool True when an ancestor is aria-hidden.
	 */
	private function has_aria_hidden_ancestor( $node ) {
		$ancestor = $node->parentNode;

		while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType ) {
			if ( 'true' === strtolower( trim( $ancestor->getAttribute( 'aria-hidden' ) ) ) ) {
				return true;
			}

			$ancestor = $ancestor->parentNode;
		}

		return false;
	}

	/**
	 * Whether an element is hidden from rendering by its own markup.
	 *
	 * Only the hidden/inert attributes and inline display/visibility styles
	 * are visible to a static scan - stylesheet rules are not.
	 *
	 * @param DOMNode $element Element to inspect.
	 * @return bool True when the element is hidden or inert.
	 */
	private function is_hidden_from_rendering( $element ) {
		if ( $element->hasAttribute( 'hidden' ) || $element->hasAttribute( 'inert' ) ) {
			return true;
		}

		$style = strtolower( $element->getAttribute( 'style' ) );

		if ( '' === $style ) {
			return false;
		}

		return (bool) preg_match( '/(?:^|;)\s*display\s*:\s*none/', $style )
			|| (bool) preg_match( '/(?:^|;)\s*visibility\s*:\s*hidden/', $style );
	}

	/**
	 * Whether an element looks like widget markup a stylesheet keeps hidden.
	 *
	 * A static scan reads the served HTML and never the CSS, so a container
	 * hidden by a framework rule (.modal { display: none } in Bootstrap, the
	 * same for .offcanvas, .collapse and .dropdown-menu) is indistinguishable
	 * from a container that is on screen. Verbatim Bootstrap modal markup -
	 * class="modal fade" tabindex="-1" aria-hidden="true" - would otherwise be
	 * reported as a WCAG 4.1.2 failure on every page of every Bootstrap site.
	 *
	 * The element and its ancestors are inspected, because the aria-hidden
	 * attribute is sometimes on an inner wrapper of the widget.
	 *
	 * @param DOMNode $element Element to inspect.
	 * @return bool True when the element is part of a collapsible widget.
	 */
	private function is_stylesheet_hidden_widget( $element ) {
		// Class name fragments used by the collapsible widgets in Bootstrap,
		// Foundation, Bulma, Tailwind component kits and most WP themes.
		$class_pattern = '/(?:^|[\s_-])(?:modal|offcanvas|off-canvas|drawer|dropdown-menu|dropdown-content|submenu|sub-menu|dialog|popover|popup|lightbox|collapse|accordion-collapse|mega-menu|flyout|tooltip)(?:$|[\s_-])/i';

		// Roles that only ever appear on markup a script shows and hides.
		$roles = array( 'dialog', 'alertdialog', 'menu', 'tooltip' );

		$node = $element;

		while ( $node && XML_ELEMENT_NODE === $node->nodeType ) {
			$class = trim( (string) $node->getAttribute( 'class' ) );

			if ( '' !== $class && preg_match( $class_pattern, ' ' . $class . ' ' ) ) {
				return true;
			}

			$role = strtolower( trim( (string) $node->getAttribute( 'role' ) ) );

			if ( '' !== $role && in_array( $role, $roles, true ) ) {
				return true;
			}

			$node = $node->parentNode;
		}

		return false;
	}

	/**
	 * Whether an element can actually receive keyboard focus.
	 *
	 * @param DOMNode $element Element to inspect.
	 * @return bool True when the element is in the tab order.
	 */
	private function is_keyboard_focusable( $element ) {
		$tag = strtolower( $element->nodeName );

		// tabindex="-1" is focusable only programmatically.
		if ( $element->hasAttribute( 'tabindex' ) ) {
			$tabindex = trim( $element->getAttribute( 'tabindex' ) );

			if ( '' === $tabindex || ! is_numeric( $tabindex ) ) {
				return false;
			}

			if ( (int) $tabindex < 0 ) {
				return false;
			}

			// A positive/zero tabindex makes any element focusable.
			if ( ! in_array( $tag, array( 'a', 'button', 'input', 'select', 'textarea' ), true ) ) {
				return true;
			}
		} elseif ( ! in_array( $tag, array( 'a', 'button', 'input', 'select', 'textarea' ), true ) ) {
			return false;
		}

		// Disabled form controls are skipped by the browser.
		if ( $element->hasAttribute( 'disabled' ) ) {
			return false;
		}

		if ( 'input' === $tag && 'hidden' === strtolower( $element->getAttribute( 'type' ) ) ) {
			return false;
		}

		if ( 'a' === $tag && '' === trim( $element->getAttribute( 'href' ) ) && ! $element->hasAttribute( 'tabindex' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Build a short human-readable description of an element.
	 *
	 * @param DOMNode $element Element to describe.
	 * @return string Description such as 'div#menu.offcanvas'.
	 */
	private function describe_element( $element ) {
		$description = strtolower( $element->nodeName );

		$id = trim( $element->getAttribute( 'id' ) );
		if ( '' !== $id ) {
			$description .= '#' . $id;
		}

		$class = trim( $element->getAttribute( 'class' ) );
		if ( '' !== $class ) {
			$classes      = preg_split( '/\s+/', $class );
			$description .= '.' . implode( '.', array_slice( $classes, 0, 2 ) );
		}

		if ( mb_strlen( $description ) > 60 ) {
			$description = mb_substr( $description, 0, 57 ) . '...';
		}

		return $description;
	}

	/**
	 * Whether an element is outside the rendered, perceivable page.
	 *
	 * True for content inside noscript/template, and for elements that are
	 * themselves or through an ancestor hidden by the hidden/inert attribute,
	 * aria-hidden="true" or an inline display:none / visibility:hidden.
	 *
	 * @param DOMNode $element Element to inspect.
	 * @return bool
	 */
	private function is_hidden_element( $element ) {
		$node = $element;

		while ( $node && XML_ELEMENT_NODE === $node->nodeType ) {
			$tag = strtolower( $node->nodeName );

			if ( 'noscript' === $tag || 'template' === $tag ) {
				return true;
			}

			if ( 'true' === strtolower( trim( $node->getAttribute( 'aria-hidden' ) ) ) ) {
				return true;
			}

			if ( $this->is_hidden_from_rendering( $node ) ) {
				return true;
			}

			$node = $node->parentNode;
		}

		return false;
	}

	/**
	 * Text referenced by aria-labelledby.
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param DOMNode  $element Element carrying aria-labelledby.
	 * @return string
	 */
	private function labelledby_text( $xpath, $element ) {
		$ids  = preg_split( '/\s+/', trim( $element->getAttribute( 'aria-labelledby' ) ) );
		$text = '';

		foreach ( (array) $ids as $id ) {
			if ( '' === $id || false !== strpos( $id, "'" ) ) {
				continue;
			}

			$target = $this->query_first( $xpath, "//*[@id='{$id}']" );

			if ( $target ) {
				$text .= ' ' . $target->textContent . ' ' . $target->getAttribute( 'aria-label' );
			}
		}

		return trim( $text );
	}

	/**
	 * Accessible name of a link or button, in the order browsers compute it:
	 * aria-labelledby, aria-label, content (text, img alt, svg title,
	 * input value), then title.
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param DOMNode  $element Element.
	 * @return string Name (empty when none).
	 */
	private function accessible_name( $xpath, $element ) {
		if ( $element->hasAttribute( 'aria-labelledby' ) ) {
			$name = $this->labelledby_text( $xpath, $element );
			if ( '' !== $name ) {
				return $name;
			}
		}

		$aria_label = trim( $element->getAttribute( 'aria-label' ) );
		if ( '' !== $aria_label ) {
			return $aria_label;
		}

		$text = trim( preg_replace( '/\s+/u', ' ', $element->textContent ) );
		if ( '' !== $text ) {
			return $text;
		}

		foreach ( $xpath->query( './/img[@alt] | .//*[@aria-label] | .//svg/title | .//svg/@aria-label', $element ) as $part ) {
			$value = XML_ATTRIBUTE_NODE === $part->nodeType ? $part->nodeValue : ( 'img' === strtolower( $part->nodeName ) ? $part->getAttribute( 'alt' ) : ( 'title' === strtolower( $part->nodeName ) ? $part->textContent : $part->getAttribute( 'aria-label' ) ) );
			if ( '' !== trim( (string) $value ) ) {
				return trim( (string) $value );
			}
		}

		if ( 'input' === strtolower( $element->nodeName ) ) {
			$type = strtolower( $element->getAttribute( 'type' ) );
			if ( 'image' === $type && '' !== trim( $element->getAttribute( 'alt' ) ) ) {
				return trim( $element->getAttribute( 'alt' ) );
			}
			if ( '' !== trim( $element->getAttribute( 'value' ) ) ) {
				return trim( $element->getAttribute( 'value' ) );
			}
		}

		return trim( $element->getAttribute( 'title' ) );
	}

	/**
	 * Whether a form field is a spam trap or CAPTCHA response field that is
	 * never meant to be filled in by a person.
	 *
	 * @param DOMNode $input Field element.
	 * @return bool
	 */
	private function is_machine_field( $input ) {
		$name  = strtolower( $input->getAttribute( 'name' ) );
		$id    = strtolower( $input->getAttribute( 'id' ) );
		$class = strtolower( $input->getAttribute( 'class' ) );

		if ( in_array( $name, array( 'g-recaptcha-response', 'h-captcha-response', 'cf-turnstile-response', 'frc-captcha-solution' ), true ) ) {
			return true;
		}

		if ( preg_match( '/g-recaptcha-response|h-captcha|cf-turnstile|honeypot|(?:^|[_-])hp(?:$|[_-])|ak_hp|nf-field-hp|wpcf7-hp|hidden-field/', $name . ' ' . $id . ' ' . $class ) ) {
			return true;
		}

		// Out of the tab order and hidden from assistive tech, or explicitly
		// switched off for autofill and keyboard: a trap field.
		if ( '-1' === trim( $input->getAttribute( 'tabindex' ) ) && 'off' === strtolower( $input->getAttribute( 'autocomplete' ) ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Short fingerprint of a list of element descriptions, so the scanner
	 * can recognise the same template element on many pages.
	 *
	 * @param array $samples Element descriptions.
	 * @return string
	 */
	private function fingerprint( $samples ) {
		$samples = array_map( 'strval', (array) $samples );
		sort( $samples );

		return md5( implode( '|', $samples ) );
	}

	/**
	 * Check for form fields missing labels.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_form_labels( $xpath, $url ) {
		$issues = array();

		// Use not(@type="...") so inputs without a type attribute (which
		// default to text) are included.
		$inputs = $xpath->query(
			'//input[not(@type="hidden") and not(@type="submit") and not(@type="button") and not(@type="image") and not(@type="reset")] | ' .
			'//select | ' .
			'//textarea'
		);

		$total   = 0;
		$samples = array();

		foreach ( $inputs as $input ) {
			if ( $this->is_hidden_element( $input ) || $this->is_machine_field( $input ) ) {
				continue;
			}

			$id        = $input->getAttribute( 'id' );
			$has_label = '' !== trim( $input->getAttribute( 'aria-label' ) )
				|| '' !== trim( $input->getAttribute( 'title' ) )
				|| ( $input->hasAttribute( 'aria-labelledby' ) && '' !== $this->labelledby_text( $xpath, $input ) );

			// Associated label via id. Skip ids containing quotes, which
			// cannot be embedded safely in the XPath expression.
			if ( ! $has_label && '' !== $id && false === strpos( $id, "'" ) && false === strpos( $id, '"' ) ) {
				$label     = $xpath->query( "//label[@for='{$id}']" );
				$has_label = $label && $label->length > 0;
			}

			// Wrapping label anywhere up the ancestor chain.
			if ( ! $has_label ) {
				$ancestor = $input->parentNode;
				while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType ) {
					if ( 'label' === strtolower( $ancestor->nodeName ) ) {
						$has_label = true;
						break;
					}
					$ancestor = $ancestor->parentNode;
				}
			}

			// Placeholder alone is not a label.
			if ( ! $has_label ) {
				++$total;
				if ( count( $samples ) < 5 ) {
					$name      = $input->getAttribute( 'name' );
					$samples[] = strtolower( $input->nodeName ) . ( $name ? '[name=' . $name . ']' : ( $id ? '#' . $id : '' ) );
				}
			}
		}

		if ( $total > 0 ) {
			$issues[] = $this->create_issue(
				'missing_form_labels',
				$url,
				array(
					'count'       => $total,
					'inputs'      => $samples,
					'fingerprint' => $this->fingerprint( $samples ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for buttons without an accessible name.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_empty_buttons( $xpath, $url ) {
		$issues = array();

		$buttons = $xpath->query(
			'//button | ' .
			'//input[@type="button"] | ' .
			'//input[@type="image"] | ' .
			'//*[@role="button" and not(self::a[@href])]'
		);

		$total   = 0;
		$samples = array();

		foreach ( $buttons as $button ) {
			if ( $this->is_hidden_element( $button ) ) {
				continue;
			}

			if ( '' !== $this->accessible_name( $xpath, $button ) ) {
				continue;
			}

			++$total;
			if ( count( $samples ) < 5 ) {
				$samples[] = $this->describe_element( $button );
			}
		}

		if ( $total > 0 ) {
			$issues[] = $this->create_issue(
				'empty_button',
				$url,
				array(
					'count'       => $total,
					'elements'    => $samples,
					'fingerprint' => $this->fingerprint( $samples ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for image-only links without an accessible name.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_image_links( $xpath, $url ) {
		$issues = array();

		// Links that contain an image or icon anywhere inside.
		$links = $xpath->query( '//a[@href][.//img or .//svg]' );

		$total = 0;
		$items = array();

		foreach ( $links as $link ) {
			if ( $this->is_hidden_element( $link ) ) {
				continue;
			}

			if ( '' !== $this->accessible_name( $xpath, $link ) ) {
				continue;
			}

			++$total;
			if ( count( $items ) < 5 ) {
				$href    = $link->getAttribute( 'href' );
				$items[] = array(
					'label' => $href,
					'url'   => $this->normalize_url( $href, $url ),
				);
			}
		}

		if ( $total > 0 ) {
			$issues[] = $this->create_issue(
				'image_link_no_alt',
				$url,
				array(
					'count'       => $total,
					'links'       => wp_list_pluck( $items, 'label' ),
					'items'       => $items,
					'fingerprint' => $this->fingerprint( wp_list_pluck( $items, 'label' ) ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for a skip-to-content link.
	 *
	 * Block themes: WordPress 7.0+ inserts the link server-side
	 * (a#wp-skip-link); 6.4-6.9 insert it with an inline script that targets
	 * "wp--skip-link--target", so its presence in the HTML counts as a skip
	 * link even though the <a> is not in the served markup.
	 *
	 * @param DOMXPath $xpath    XPath instance.
	 * @param string   $url      Page URL.
	 * @param string   $raw_html Raw page HTML.
	 * @return array Issues found.
	 */
	private function check_skip_link( $xpath, $url, $raw_html ) {
		$issues = array();

		if ( '' !== $raw_html && ( false !== strpos( $raw_html, 'wp--skip-link--target' ) || false !== strpos( $raw_html, 'wp-block-template-skip-link' ) ) ) {
			return $issues;
		}

		$skip_links = $xpath->query(
			'//a[@id="wp-skip-link"] | ' .
			'//a[contains(@class, "skip")] | ' .
			'//a[starts-with(@href, "#") and contains(@class, "screen-reader")] | ' .
			'//a[@href="#content" or @href="#main" or @href="#main-content" or @href="#primary" or @href="#site-content" or @href="#maincontent"] | ' .
			'//a[contains(translate(., "SKIP", "skip"), "skip to")] | ' .
			'//a[contains(translate(., "HOPPA", "hoppa"), "hoppa till")] | ' . // Swedish.
			'//a[contains(translate(., "ZUMINHALTSPRINGEN", "zuminhaltspringen"), "zum inhalt")] | ' . // German.
			'//a[contains(translate(., "ALLERAUCONTENU", "alleraucontenu"), "aller au contenu")]' // French.
		);

		if ( $skip_links && $skip_links->length > 0 ) {
			return $issues;
		}

		$details = array();

		// The fixer injects a link on wp_body_open, which only classic
		// themes rely on; block themes get WordPress's own link once the
		// template has a <main> element.
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			$details['fix_type'] = 'guided';
			$details['note']     = __( 'Block theme: WordPress adds the skip link automatically when the template contains a <main> element.', 'technical-site-auditor' );
		}

		$issues[] = $this->create_issue( 'missing_skip_link', $url, $details );

		return $issues;
	}

	/**
	 * Check contrast for colours declared in inline style attributes.
	 *
	 * Deliberately narrow: an element is only evaluated when its OWN style
	 * attribute declares both color and background-color as a hex or rgb()
	 * value. Anything resolved through a stylesheet, a CSS variable, a theme
	 * setting or an inherited value cannot be seen from static HTML, so it is
	 * left alone rather than guessed at.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_inline_contrast( $xpath, $url ) {
		$issues = array();

		$styled = $xpath->query( '//*[@style]' );

		if ( ! $styled || 0 === $styled->length ) {
			return $issues;
		}

		$total   = 0;
		$unsized = 0;
		$samples = array();

		foreach ( $styled as $element ) {
			$style = $element->getAttribute( 'style' );

			// Cheap pre-filter before running the property regexes.
			if ( false === stripos( $style, 'color' ) || false === stripos( $style, 'background-color' ) ) {
				continue;
			}

			$foreground = $this->parse_css_color( $this->extract_css_property( $style, 'color' ) );
			$background = $this->parse_css_color( $this->extract_css_property( $style, 'background-color' ) );

			if ( null === $foreground || null === $background ) {
				continue;
			}

			// Only the element's own text counts: a descendant that sets its
			// own colour is measured on its own (or not at all).
			if ( '' === trim( $this->own_colour_text( $element ) ) ) {
				continue;
			}

			$ratio       = $this->contrast_ratio( $foreground, $background );
			$requirement = $this->contrast_requirement( $style );

			if ( $ratio >= $requirement['ratio'] ) {
				continue;
			}

			++$total;

			if ( ! $requirement['known'] ) {
				++$unsized;
			}

			if ( count( $samples ) < 5 ) {
				$samples[] = array(
					'element'    => $this->describe_element( $element ),
					'color'      => $this->extract_css_property( $style, 'color' ),
					'background' => $this->extract_css_property( $style, 'background-color' ),
					'ratio'      => round( $ratio, 2 ),
					'required'   => $requirement['ratio'],
					'size_known' => $requirement['known'],
				);
			}
		}

		if ( $total > 0 ) {
			$details = array(
				'count'    => $total,
				'elements' => $samples,
			);

			if ( $unsized > 0 ) {
				$details['unsized_count'] = $unsized;
				$details['note']          = __( 'The font size of some of these elements is not declared in the same inline style, so the rendered text size could not be determined. Those are measured against the 3:1 minimum WCAG sets for large text - the requirement rises to 4.5:1 if the text turns out to be normal size, so the real shortfall may be larger than shown.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue(
				'inline_style_low_contrast',
				$url,
				$details
			);
		}

		return $issues;
	}

	/**
	 * Text of an element, excluding descendants that declare their own
	 * colour and content that is never rendered.
	 *
	 * @param DOMNode $node Element.
	 * @return string
	 */
	private function own_colour_text( $node ) {
		$text = '';

		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType ) {
				$text .= $child->nodeValue;
				continue;
			}

			if ( XML_ELEMENT_NODE !== $child->nodeType ) {
				continue;
			}

			if ( in_array( strtolower( $child->nodeName ), array( 'script', 'style', 'noscript', 'template', 'svg' ), true ) ) {
				continue;
			}

			if ( '' !== $this->extract_css_property( (string) $child->getAttribute( 'style' ), 'color' ) ) {
				continue;
			}

			$text .= $this->own_colour_text( $child );
		}

		return $text;
	}

	/**
	 * Extract a single declaration value from an inline style attribute.
	 *
	 * The leading boundary keeps 'color' from matching inside
	 * 'background-color'.
	 *
	 * @param string $style    Inline style attribute value.
	 * @param string $property Property name to read.
	 * @return string Declaration value, or empty string when absent.
	 */
	private function extract_css_property( $style, $property ) {
		$pattern = '/(?:^|;)\s*' . preg_quote( $property, '/' ) . '\s*:\s*([^;]+)/i';

		if ( preg_match( $pattern, $style, $matches ) ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Parse a hex or rgb()/rgba() colour into RGB components.
	 *
	 * Named colours, hsl(), colour functions and CSS variables return null -
	 * they are skipped rather than approximated. Values with real alpha are
	 * skipped too, because the effective colour depends on what is behind
	 * them.
	 *
	 * @param string $value CSS colour value.
	 * @return array|null Array of three 0-255 integers, or null.
	 */
	private function parse_css_color( $value ) {
		$value = strtolower( trim( (string) $value ) );

		if ( '' === $value ) {
			return null;
		}

		// #rgb / #rgba.
		if ( preg_match( '/^#([0-9a-f]{3})([0-9a-f])?$/', $value, $matches ) ) {
			if ( isset( $matches[2] ) && '' !== $matches[2] && 'f' !== $matches[2] ) {
				return null; // Partially transparent.
			}

			$hex = $matches[1];

			return array(
				hexdec( str_repeat( $hex[0], 2 ) ),
				hexdec( str_repeat( $hex[1], 2 ) ),
				hexdec( str_repeat( $hex[2], 2 ) ),
			);
		}

		// #rrggbb / #rrggbbaa.
		if ( preg_match( '/^#([0-9a-f]{6})([0-9a-f]{2})?$/', $value, $matches ) ) {
			if ( isset( $matches[2] ) && '' !== $matches[2] && 'ff' !== $matches[2] ) {
				return null; // Partially transparent.
			}

			$hex = $matches[1];

			return array(
				hexdec( substr( $hex, 0, 2 ) ),
				hexdec( substr( $hex, 2, 2 ) ),
				hexdec( substr( $hex, 4, 2 ) ),
			);
		}

		// rgb() / rgba(), comma or space separated.
		if ( preg_match( '/^rgba?\(([^)]+)\)$/', $value, $matches ) ) {
			$parts = preg_split( '#[\s,/]+#', trim( $matches[1] ) );
			$parts = array_values( array_filter( $parts, 'strlen' ) );

			if ( count( $parts ) < 3 ) {
				return null;
			}

			if ( isset( $parts[3] ) ) {
				$alpha = rtrim( $parts[3], '%' );

				if ( ! is_numeric( $alpha ) ) {
					return null;
				}

				$alpha = ( false !== strpos( $parts[3], '%' ) ) ? (float) $alpha / 100 : (float) $alpha;

				if ( $alpha < 1 ) {
					return null; // Effective colour depends on what is behind.
				}
			}

			$rgb = array();

			foreach ( array_slice( $parts, 0, 3 ) as $part ) {
				$number = rtrim( $part, '%' );

				if ( ! is_numeric( $number ) ) {
					return null;
				}

				$channel = ( false !== strpos( $part, '%' ) ) ? ( (float) $number * 255 / 100 ) : (float) $number;
				$rgb[]   = max( 0, min( 255, (int) round( $channel ) ) );
			}

			return $rgb;
		}

		return null;
	}

	/**
	 * Contrast ratio between two colours, per WCAG 2.1.
	 *
	 * @param array $foreground RGB components.
	 * @param array $background RGB components.
	 * @return float Ratio between 1 and 21.
	 */
	private function contrast_ratio( $foreground, $background ) {
		$l1 = $this->relative_luminance( $foreground );
		$l2 = $this->relative_luminance( $background );

		$lighter = max( $l1, $l2 );
		$darker  = min( $l1, $l2 );

		return ( $lighter + 0.05 ) / ( $darker + 0.05 );
	}

	/**
	 * Relative luminance of an RGB colour, per WCAG 2.1.
	 *
	 * @param array $rgb RGB components (0-255).
	 * @return float Luminance between 0 and 1.
	 */
	private function relative_luminance( $rgb ) {
		$channels = array();

		foreach ( $rgb as $value ) {
			$value = $value / 255;

			$channels[] = ( $value <= 0.03928 )
				? $value / 12.92
				: pow( ( $value + 0.055 ) / 1.055, 2.4 );
		}

		return ( 0.2126 * $channels[0] ) + ( 0.7152 * $channels[1] ) + ( 0.0722 * $channels[2] );
	}

	/**
	 * Required contrast ratio for an element, based on its inline font size.
	 *
	 * WCAG treats text as "large" at 18pt (24px), or 14pt (18.66px) when bold,
	 * and requires 3:1 rather than 4.5:1 for it.
	 *
	 * The size is only knowable here when the SAME inline style declares a
	 * font-size in an absolute unit. When it does not - which is the common
	 * case, because a colour is typed into the editor while the size comes
	 * from the theme - the strict 4.5:1 must not simply be assumed: an <h1>
	 * rendered at 40px with #808080 on white measures 3.55, which passes AA
	 * for large text, and reporting it as "below the WCAG contrast minimum"
	 * is a false statement about the page. In that case the relaxed 3:1 is
	 * applied and the caller is told the size was not determined, so only
	 * ratios that fail at every text size are reported.
	 *
	 * @param string $style Inline style attribute value.
	 * @return array {
	 *     @type float $ratio Required ratio (4.5 or 3.0).
	 *     @type bool  $known Whether the font size could be determined.
	 * }
	 */
	private function contrast_requirement( $style ) {
		$unknown = array(
			'ratio' => 3.0,
			'known' => false,
		);

		$font_size = $this->extract_css_property( $style, 'font-size' );

		if ( '' === $font_size ) {
			return $unknown;
		}

		if ( ! preg_match( '/^([0-9]*\.?[0-9]+)\s*(px|pt)$/i', trim( $font_size ), $matches ) ) {
			return $unknown; // Relative units cannot be resolved statically.
		}

		$size = (float) $matches[1];

		if ( 'pt' === strtolower( $matches[2] ) ) {
			$size = $size * 4 / 3;
		}

		if ( $size >= 24 ) {
			return array(
				'ratio' => 3.0,
				'known' => true,
			);
		}

		$weight  = strtolower( $this->extract_css_property( $style, 'font-weight' ) );
		$is_bold = ( 'bold' === $weight || 'bolder' === $weight || ( is_numeric( $weight ) && (int) $weight >= 700 ) );

		if ( $is_bold && $size >= 18.66 ) {
			return array(
				'ratio' => 3.0,
				'known' => true,
			);
		}

		return array(
			'ratio' => 4.5,
			'known' => true,
		);
	}

	/**
	 * Check for positive tabindex values.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_tabindex( $xpath, $url ) {
		$issues = array();

		$positive_tabindex = $xpath->query( '//*[@tabindex]' );

		$bad_elements = array();
		$total        = 0;

		foreach ( $positive_tabindex as $el ) {
			$tabindex = (int) $el->getAttribute( 'tabindex' );
			if ( $tabindex > 0 && ! $this->is_hidden_element( $el ) ) {
				++$total;
				if ( count( $bad_elements ) < 5 ) {
					$bad_elements[] = array(
						'tag'      => $el->nodeName,
						'tabindex' => $tabindex,
					);
				}
			}
		}

		if ( ! empty( $bad_elements ) ) {
			$issues[] = $this->create_issue(
				'tabindex_positive',
				$url,
				array(
					'count'    => $total,
					'elements' => $bad_elements,
				)
			);
		}

		return $issues;
	}
}
