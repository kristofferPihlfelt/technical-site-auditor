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
			'html_no_lang'        => array(
				'title'       => __( 'HTML missing lang attribute', 'technical-site-auditor' ),
				'description' => __( 'The <html> element should have a lang attribute for accessibility and SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'Screen readers need the lang attribute to pronounce content correctly. Without it, an English screen reader might mispronounce Swedish text. Search engines also use this to understand the page\'s primary language for proper regional targeting.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add the lang attribute based on your WordPress site language. Or manually add lang="en" (or your language code) to the <html> tag in header.php. WordPress usually adds this automatically via language_attributes().', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_html_lang',
			),
			'missing_form_labels' => array(
				'title'       => __( 'Form inputs missing labels', 'technical-site-auditor' ),
				'description' => __( 'Form inputs should have associated labels for accessibility.', 'technical-site-auditor' ),
				'why_matters' => __( 'Screen reader users rely on labels to understand what each form field is for. Without labels, they hear "edit text" with no context. Placeholder text disappears on focus and isn\'t announced by all screen readers - it\'s not a substitute.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add <label for="input-id">Label Text</label> for each form input. The "for" attribute must match the input\'s "id". Alternatively, wrap the input inside the label tag: <label>Name <input type="text"></label>. Or add aria-label="Description" to the input.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'empty_button'        => array(
				'title'       => __( 'Button with no accessible text', 'technical-site-auditor' ),
				'description' => __( 'Buttons should have text content or aria-label for screen readers.', 'technical-site-auditor' ),
				'why_matters' => __( 'Icon-only buttons (like hamburger menus or close buttons) are invisible to screen readers without accessible text. Users hear "button" with no indication of what it does. This makes your site unusable for visually impaired visitors.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add aria-label="Menu" or aria-label="Close" to icon-only buttons. Or include visually hidden text: <span class="screen-reader-text">Menu</span>. If using SVG icons, add <title>Menu</title> inside the SVG element.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'image_link_no_alt'   => array(
				'title'       => __( 'Image link with no accessible text', 'technical-site-auditor' ),
				'description' => __( 'Links containing only images need alt text to describe the link destination.', 'technical-site-auditor' ),
				'why_matters' => __( 'When a link contains only an image (like a logo linking home), screen readers need the image\'s alt text to describe where the link goes. Without it, users just hear "link" or "graphic" with no destination info.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add descriptive alt text to the image that explains the link destination: alt="Company Name - Home" for a logo link. Or add aria-label="Home" to the link itself. The alt should describe where you\'ll go, not what the image looks like.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'missing_skip_link'   => array(
				'title'       => __( 'Missing skip-to-content link', 'technical-site-auditor' ),
				'description' => __( 'Pages should have a skip link for keyboard users to bypass navigation.', 'technical-site-auditor' ),
				'why_matters' => __( 'Keyboard users must tab through every navigation link to reach main content - often 20-50 tabs. A skip link (usually hidden until focused) lets them jump directly to content. This is a WCAG 2.1 Level A requirement.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add as the first focusable element in your page: <a href="#main-content" class="skip-link">Skip to content</a>. Add id="main-content" to your main content area. CSS should hide it visually but show on focus. Many themes include this - check your theme settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'tabindex_positive'   => array(
				'title'       => __( 'Positive tabindex values', 'technical-site-auditor' ),
				'description' => __( 'Positive tabindex values disrupt natural tab order and should be avoided.', 'technical-site-auditor' ),
				'why_matters' => __( 'Positive tabindex (1, 2, 3...) forces custom tab order, making keyboard navigation unpredictable. Users expect to tab through elements in visual/DOM order. Breaking this creates a confusing, frustrating experience for keyboard and screen reader users.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Remove positive tabindex values. Use tabindex="0" to add elements to natural tab order, or tabindex="-1" to make elements focusable via JavaScript only. Rely on proper HTML structure and CSS for visual order instead of forced tab sequences.', 'technical-site-auditor' ),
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
		$dom    = $context['dom'];
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Check 1: HTML lang attribute.
		$html = $dom->getElementsByTagName( 'html' )->item( 0 );
		if ( $html ) {
			$lang = $html->getAttribute( 'lang' );
			if ( empty( $lang ) ) {
				$issues[] = $this->create_issue( 'html_no_lang', $url );
			}
		}

		// Check 2: Form labels.
		$label_issues = $this->check_form_labels( $xpath, $url );
		$issues       = array_merge( $issues, $label_issues );

		// Check 3: Empty buttons.
		$button_issues = $this->check_empty_buttons( $xpath, $url );
		$issues        = array_merge( $issues, $button_issues );

		// Check 4: Image-only links.
		$image_link_issues = $this->check_image_links( $xpath, $url );
		$issues            = array_merge( $issues, $image_link_issues );

		// Check 5: Skip link (only on front page or singular pages).
		if ( ! empty( $context['is_front'] ) || ! empty( $context['is_singular'] ) ) {
			$skip_issues = $this->check_skip_link( $xpath, $url );
			$issues      = array_merge( $issues, $skip_issues );
		}

		// Check 6: Positive tabindex.
		$tabindex_issues = $this->check_tabindex( $xpath, $url );
		$issues          = array_merge( $issues, $tabindex_issues );

		return $issues;
	}

	/**
	 * Check for form inputs missing labels.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_form_labels( $xpath, $url ) {
		$issues = array();

		// Get all form inputs that need labels.
		$inputs = $xpath->query(
			'//input[@type!="hidden" and @type!="submit" and @type!="button" and @type!="image" and @type!="reset"] | ' .
			'//select | ' .
			'//textarea'
		);

		$inputs_without_labels = array();

		foreach ( $inputs as $input ) {
			$id              = $input->getAttribute( 'id' );
			$name            = $input->getAttribute( 'name' );
			$aria_label      = $input->getAttribute( 'aria-label' );
			$aria_labelledby = $input->getAttribute( 'aria-labelledby' );
			$placeholder     = $input->getAttribute( 'placeholder' );

			$has_label = false;

			// Check for associated label via id.
			if ( ! empty( $id ) ) {
				$label     = $xpath->query( "//label[@for='{$id}']" );
				$has_label = $label->length > 0;
			}

			// Check for aria-label or aria-labelledby.
			if ( ! $has_label && ( ! empty( $aria_label ) || ! empty( $aria_labelledby ) ) ) {
				$has_label = true;
			}

			// Check for wrapping label.
			if ( ! $has_label ) {
				$parent = $input->parentNode;
				if ( $parent && 'label' === strtolower( $parent->nodeName ) ) {
					$has_label = true;
				}
			}

			// Placeholder alone is not sufficient for accessibility.
			if ( ! $has_label ) {
				$identifier = $name ? $name : ( $id ? $id : 'unnamed' );
				if ( count( $inputs_without_labels ) < 10 ) {
					$inputs_without_labels[] = $identifier;
				}
			}
		}

		if ( ! empty( $inputs_without_labels ) ) {
			$issues[] = $this->create_issue(
				'missing_form_labels',
				$url,
				array(
					'count'  => count( $inputs_without_labels ),
					'inputs' => array_slice( $inputs_without_labels, 0, 5 ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for empty buttons.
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
			'//input[@type="submit"] | ' .
			'//*[@role="button"]'
		);

		$empty_count = 0;

		foreach ( $buttons as $button ) {
			$text       = trim( $button->textContent );
			$aria_label = $button->getAttribute( 'aria-label' );
			$value      = $button->getAttribute( 'value' );
			$title      = $button->getAttribute( 'title' );

			// Check for image with alt.
			$img     = $button->getElementsByTagName( 'img' )->item( 0 );
			$img_alt = $img ? $img->getAttribute( 'alt' ) : '';

			// Check for SVG with title.
			$svg       = $button->getElementsByTagName( 'svg' )->item( 0 );
			$svg_title = '';
			if ( $svg ) {
				$svg_title_el = $svg->getElementsByTagName( 'title' )->item( 0 );
				$svg_title    = $svg_title_el ? trim( $svg_title_el->textContent ) : '';
			}

			if ( empty( $text ) && empty( $aria_label ) && empty( $value ) && empty( $title ) && empty( $img_alt ) && empty( $svg_title ) ) {
				++$empty_count;
			}
		}

		if ( $empty_count > 0 ) {
			$issues[] = $this->create_issue(
				'empty_button',
				$url,
				array(
					'count' => $empty_count,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for image-only links without alt text.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_image_links( $xpath, $url ) {
		$issues = array();

		// Find links that contain images but no text.
		$links = $xpath->query( '//a[img]' );

		$bad_links = array();

		foreach ( $links as $link ) {
			$text       = trim( $link->textContent );
			$aria_label = $link->getAttribute( 'aria-label' );
			$title      = $link->getAttribute( 'title' );

			// If link has text content, it's fine.
			if ( ! empty( $text ) || ! empty( $aria_label ) || ! empty( $title ) ) {
				continue;
			}

			// Check if image has alt text.
			$img = $link->getElementsByTagName( 'img' )->item( 0 );
			$alt = $img ? $img->getAttribute( 'alt' ) : '';

			if ( empty( $alt ) ) {
				if ( count( $bad_links ) < 5 ) {
					$bad_links[] = $link->getAttribute( 'href' );
				}
			}
		}

		if ( ! empty( $bad_links ) ) {
			$issues[] = $this->create_issue(
				'image_link_no_alt',
				$url,
				array(
					'count' => count( $bad_links ),
					'links' => $bad_links,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for skip-to-content link.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @return array Issues found.
	 */
	private function check_skip_link( $xpath, $url ) {
		$issues = array();

		$skip_links = $xpath->query(
			'//a[contains(@class, "skip")] | ' .
			'//a[contains(@href, "#content")] | ' .
			'//a[contains(@href, "#main")] | ' .
			'//a[contains(translate(., "SKIP", "skip"), "skip to")] | ' .
			'//a[contains(translate(., "HOPPA", "hoppa"), "hoppa till")]'  // Swedish.
		);

		if ( 0 === $skip_links->length ) {
			$issues[] = $this->create_issue( 'missing_skip_link', $url );
		}

		return $issues;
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

		foreach ( $positive_tabindex as $el ) {
			$tabindex = (int) $el->getAttribute( 'tabindex' );
			if ( $tabindex > 0 ) {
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
					'count'    => count( $bad_elements ),
					'elements' => $bad_elements,
				)
			);
		}

		return $issues;
	}
}
