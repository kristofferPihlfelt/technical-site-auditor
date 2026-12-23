<?php
/**
 * Iframes Checker.
 *
 * Checks for iframe lazy loading, title attribute, and dimensions.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Iframes class.
 *
 * Checks iframe and embed issues.
 */
class WTSA_Checker_Iframes extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'iframes';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Iframes & Embeds', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'iframe_no_lazy'        => array(
				'title'       => __( 'Iframe missing lazy loading', 'technical-site-auditor' ),
				'description' => __( 'Iframes further down the page load immediately instead of when they scroll into view. The first visible iframe on the page is skipped, as it is likely above the fold; hidden tracking iframes (such as the Google Tag Manager noscript frame) and iframes already lazy-loaded by a script are ignored.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress adds loading="lazy" to iframes in post content automatically (except the first one), so a missing attribute usually comes from a theme template, a widget, a page builder module or a plugin that prints its own iframe. 1) In the block editor, embed videos and maps with the Embed blocks rather than pasting raw iframe code into a Custom HTML block. 2) For iframes in your own templates or Custom HTML blocks, add the attribute yourself: <iframe loading="lazy" ...>. 3) Page builders: enable the lazy-load option of the video or map module. Do not lazy-load an iframe that is visible without scrolling - that delays it. The one-click fix covers iframes in post content and oEmbeds only.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'lazy_load_iframes',
				'collapse'    => true,
			),
			'iframe_no_title'       => array(
				'title'       => __( 'Iframe missing title attribute', 'technical-site-auditor' ),
				'description' => __( 'Visible iframes should have a title so screen reader users know what the embedded content is. Hidden tracking iframes are ignored.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give each iframe a short title that says what it contains, for example title="Video: how to assemble the shelf" or title="Map of our shop". 1) Embeds created with the block editor\'s Embed blocks normally get the provider\'s title automatically; re-insert old embeds that were pasted as raw HTML. 2) In a Custom HTML block or a theme template, add the title attribute to the <iframe> tag. 3) For iframes injected by a plugin (chat, booking, reviews, maps), look for an accessibility or title setting in that plugin, or ask its developer.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'iframe_youtube_facade' => array(
				'title'       => __( 'Video embed could use a click-to-load facade', 'technical-site-auditor' ),
				'description' => __( 'A YouTube or Vimeo embed was found on this page. Video embeds pull in a large amount of third-party JavaScript, CSS and cookies as soon as they load.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Replace the embed with a facade: a static thumbnail with a play button that inserts the real player only when the visitor clicks. The common pattern is a lightweight element such as lite-youtube or lite-vimeo; many performance plugins offer it as "replace YouTube iframe with preview image" or "click to load video". Keep the poster image the same size and aspect ratio as the player so nothing shifts. With a facade the video does not start until the visitor clicks, so it is not a good fit for autoplay or background videos.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'iframe_no_dimensions'  => array(
				'title'       => __( 'Iframe missing dimensions', 'technical-site-auditor' ),
				'description' => __( 'Visible iframes without width/height (or a CSS aspect ratio) make the page jump when they load. Hidden tracking iframes are ignored.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Reserve the space before the iframe loads. 1) Add width and height attributes, e.g. <iframe width="560" height="315" ...> for a 16:9 video, and let CSS scale it (width: 100%; height: auto). 2) Or wrap it in an element with aspect-ratio: 16 / 9. Embed blocks in the block editor do this for you when "Resize for smaller devices" is on, so re-inserting a raw iframe as an Embed block also works. 3) For iframes added by a plugin or page builder module, set a fixed height or aspect ratio in that module\'s settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
		);
	}

	/**
	 * Run iframe checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = $context['url'];

		if ( ! $xpath ) {
			return $issues;
		}

		// Iframes inside <noscript>/<template> are never rendered for a
		// browser with scripting on; libxml parses them as elements anyway.
		$iframes = $xpath->query( '//iframe[not(ancestor::noscript) and not(ancestor::template)]' );

		if ( ! $iframes ) {
			return $issues;
		}

		$no_lazy          = array();
		$no_lazy_content  = 0;
		$no_title         = array();
		$no_dims          = array();
		$video_src        = array();
		$video_count      = 0;
		$video_lazy_count = 0;

		$iframe_index = 0;

		foreach ( $iframes as $iframe ) {
			$src         = trim( $iframe->getAttribute( 'src' ) );
			$lazy_src    = trim( $iframe->getAttribute( 'data-src' ) );
			$lazy_src    = '' !== $lazy_src ? $lazy_src : trim( $iframe->getAttribute( 'data-lazy-src' ) );
			$placeholder = ( '' === $src || 0 === stripos( $src, 'about:blank' ) ) && '' !== $lazy_src;

			// A script-driven lazy loader keeps the real URL in data-src and
			// puts about:blank (or nothing) in src until the frame is near
			// the viewport: that IS lazy loading.
			if ( $placeholder ) {
				$src = $lazy_src;
			}

			// Skip iframes without a real source.
			if ( '' === $src || 0 === stripos( $src, 'about:blank' ) || 0 === stripos( $src, 'javascript:' ) ) {
				continue;
			}

			// Hidden and 0/1-pixel frames (tag managers, tracking, cookie
			// sync) are not content: no title, size or lazy loading applies.
			if ( $this->is_hidden_iframe( $iframe ) ) {
				continue;
			}

			$loading = strtolower( trim( $iframe->getAttribute( 'loading' ) ) );
			$is_lazy = 'lazy' === $loading || $placeholder || false !== strpos( ' ' . strtolower( $iframe->getAttribute( 'class' ) ) . ' ', ' lazyload ' );

			++$iframe_index;

			// Check 1: Lazy loading. Skip the first visible iframe - it is
			// likely above the fold, where lazy loading is discouraged (core
			// does the same for content iframes).
			if ( $iframe_index > 1 && ! $is_lazy ) {
				$no_lazy[] = $src;

				if ( $this->is_in_post_content( $iframe ) ) {
					++$no_lazy_content;
				}
			}

			// Check 2: Title for accessibility (aria-label/aria-labelledby
			// also give the frame an accessible name).
			if ( '' === trim( $iframe->getAttribute( 'title' ) )
				&& '' === trim( $iframe->getAttribute( 'aria-label' ) )
				&& '' === trim( $iframe->getAttribute( 'aria-labelledby' ) ) ) {
				$no_title[] = $src;
			}

			// Check 3: Dimensions for CLS.
			if ( ! $this->has_reserved_space( $iframe ) ) {
				$no_dims[] = $src;
			}

			// Check 4: Video embeds that would benefit from a facade.
			//
			// An iframe carrying a srcdoc attribute IS the facade this check
			// recommends: the browser renders the inline srcdoc document and
			// never requests src, so the player is only fetched once the
			// visitor clicks.
			$is_facade = '' !== trim( $iframe->getAttribute( 'srcdoc' ) );

			if ( ! $is_facade && $this->is_video_embed( $src ) ) {
				++$video_count;

				if ( $is_lazy ) {
					++$video_lazy_count;
				}

				$video_src[] = $src;
			}
		}

		if ( ! empty( $no_lazy ) ) {
			$details = array(
				'count' => count( $no_lazy ),
				'items' => $this->src_items( $no_lazy ),
			);

			// The lazy_load_iframes fix filters post content and oEmbeds
			// only. Iframes from templates, widgets or builders stay eager,
			// so the Fix button would not change anything for them.
			if ( 0 === $no_lazy_content ) {
				$details['fix_type'] = 'guided';
				$details['note']     = __( 'None of these iframes are in the post content, so the lazy-loading fix (which works on post content and oEmbeds) will not change them. Add loading="lazy" in the template, widget or page builder module that prints them.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( 'iframe_no_lazy', $url, $details );
		}

		if ( ! empty( $no_title ) ) {
			$issues[] = $this->create_issue(
				'iframe_no_title',
				$url,
				array(
					'count' => count( $no_title ),
					'items' => $this->src_items( $no_title ),
				)
			);
		}

		if ( ! empty( $no_dims ) ) {
			$issues[] = $this->create_issue(
				'iframe_no_dimensions',
				$url,
				array(
					'count' => count( $no_dims ),
					'items' => $this->src_items( $no_dims ),
				)
			);
		}

		if ( $video_count > 0 ) {
			$all_lazy = ( $video_lazy_count === $video_count );

			$issue = $this->create_issue(
				'iframe_youtube_facade',
				$url,
				array(
					'count'      => $video_count,
					'lazy_count' => $video_lazy_count,
					'all_lazy'   => $all_lazy,
					'items'      => $this->src_items( $video_src ),
				)
			);

			// The facade recommendation stands whether or not the embed is
			// already lazy-loaded, but the wording should not tell someone to
			// do work they have already done.
			if ( ! empty( $issue ) ) {
				if ( $all_lazy ) {
					$issue['description'] = __( 'A YouTube or Vimeo embed was found on this page. It already uses lazy loading, which is good - but lazy loading only postpones the player, it does not avoid it. A click-to-load facade removes the cost entirely for visitors who never press play.', 'technical-site-auditor' );
				} elseif ( $video_lazy_count > 0 ) {
					$issue['description'] = __( 'YouTube or Vimeo embeds were found on this page. Some already use lazy loading, but lazy loading only postpones the player - it still downloads in full once scrolled into view. A click-to-load facade removes the cost entirely for visitors who never press play.', 'technical-site-auditor' );
				} else {
					$issue['description'] = __( 'A YouTube or Vimeo embed was found on this page, loading eagerly. Video embeds pull in a large amount of third-party JavaScript, CSS and cookies. Adding loading="lazy" helps, but a click-to-load facade avoids the player entirely until the visitor presses play.', 'technical-site-auditor' );
				}

				$issues[] = $issue;
			}
		}

		return $issues;
	}

	/**
	 * Whether an iframe is invisible: hidden attribute, display:none or
	 * visibility:hidden inline, a hidden ancestor (up to three levels), or a
	 * 0/1-pixel size such as the Google Tag Manager noscript frame
	 * (height="0" width="0" style="display:none;visibility:hidden").
	 *
	 * @param DOMElement $iframe Iframe element.
	 * @return bool True when the frame is not visible content.
	 */
	private function is_hidden_iframe( $iframe ) {
		foreach ( array( 'width', 'height' ) as $attribute ) {
			if ( $iframe->hasAttribute( $attribute ) ) {
				$value = trim( $iframe->getAttribute( $attribute ) );

				if ( '' !== $value && is_numeric( rtrim( $value, 'px' ) ) && (float) rtrim( $value, 'px' ) <= 1 ) {
					return true;
				}
			}
		}

		$node  = $iframe;
		$depth = 0;

		while ( $node && XML_ELEMENT_NODE === $node->nodeType && $depth < 4 ) {
			if ( $node->hasAttribute( 'hidden' ) ) {
				return true;
			}

			$style = strtolower( preg_replace( '/\s+/', '', $node->getAttribute( 'style' ) ) );

			if ( '' !== $style ) {
				if ( false !== strpos( $style, 'display:none' ) || false !== strpos( $style, 'visibility:hidden' ) ) {
					return true;
				}

				if ( $node === $iframe && preg_match( '/(?:^|;)(?:width|height):(?:0|1)(?:px)?(?:;|$|!)/', $style ) ) {
					return true;
				}
			}

			$node = $node->parentNode;
			++$depth;
		}

		return false;
	}

	/**
	 * Whether the iframe sits in post content (where the lazy_load_iframes
	 * fix and core's own lazy loading apply).
	 *
	 * @param DOMElement $iframe Iframe element.
	 * @return bool True when inside a post-content wrapper or embed block.
	 */
	private function is_in_post_content( $iframe ) {
		$markers  = array( 'entry-content', 'wp-block-post-content', 'post-content', 'wp-block-embed', 'wp-embed-responsive' );
		$ancestor = $iframe->parentNode;

		while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType ) {
			$class = ' ' . strtolower( $ancestor->getAttribute( 'class' ) ) . ' ';

			foreach ( $markers as $marker ) {
				if ( false !== strpos( $class, $marker ) ) {
					return true;
				}
			}

			$ancestor = $ancestor->parentNode;
		}

		return false;
	}

	/**
	 * Whether the iframe has its box reserved before it loads.
	 *
	 * A width or height attribute, an inline width + height or aspect-ratio,
	 * or a responsive wrapper all count. "0" is a value, not a missing one.
	 *
	 * @param DOMElement $iframe Iframe element.
	 * @return bool True when space is reserved.
	 */
	private function has_reserved_space( $iframe ) {
		if ( '' !== trim( $iframe->getAttribute( 'width' ) ) || '' !== trim( $iframe->getAttribute( 'height' ) ) ) {
			return true;
		}

		$style = strtolower( $iframe->getAttribute( 'style' ) );

		if ( '' !== $style ) {
			if ( false !== strpos( $style, 'aspect-ratio' ) ) {
				return true;
			}

			$has_width  = (bool) preg_match( '/(?:^|[;\s])width\s*:\s*(?!auto)[^;]+/', $style );
			$has_height = (bool) preg_match( '/(?:^|[;\s])height\s*:\s*(?!auto)[^;]+/', $style );

			if ( $has_width && $has_height ) {
				return true;
			}
		}

		// Responsive wrappers (e.g. .ratio, .aspect-*, .responsive-embed)
		// reserve space via CSS.
		return $this->has_responsive_wrapper( $iframe );
	}

	/**
	 * Build the generic 'items' list from iframe sources.
	 *
	 * @param string[] $sources Iframe sources.
	 * @param int      $limit   Maximum items.
	 * @return array List of array( 'label' => string, 'url' => string ).
	 */
	private function src_items( $sources, $limit = 50 ) {
		$items = array();

		foreach ( array_slice( array_values( array_unique( $sources ) ), 0, $limit ) as $src ) {
			$items[] = array(
				'label' => $this->truncate_src( $src ),
				'url'   => preg_match( '#^(https?:)?//#i', $src ) ? $src : '',
			);
		}

		return $items;
	}

	/**
	 * Whether an iframe src points at a YouTube or Vimeo player.
	 *
	 * Matched on the URL host (not a substring of the whole URL) so a link or
	 * tracking parameter that merely mentions youtube.com is not misread as an
	 * embed.
	 *
	 * @param string $src Iframe source URL.
	 * @return bool True for a video embed.
	 */
	private function is_video_embed( $src ) {
		$src = trim( $src );

		if ( '' === $src ) {
			return false;
		}

		// Protocol-relative srcs still parse correctly once given a scheme.
		if ( 0 === strpos( $src, '//' ) ) {
			$src = 'https:' . $src;
		}

		$host = wp_parse_url( $src, PHP_URL_HOST );

		if ( empty( $host ) ) {
			return false;
		}

		$host = strtolower( preg_replace( '/^www\./i', '', $host ) );

		$video_hosts = array(
			'youtube.com',
			'youtube-nocookie.com',
			'youtu.be',
			'player.vimeo.com',
		);

		return in_array( $host, $video_hosts, true );
	}

	/**
	 * Whether the iframe sits inside a responsive wrapper element.
	 *
	 * Looks for ancestor classes commonly used for responsive embeds
	 * ("ratio", "aspect", "responsive", "embed").
	 *
	 * @param DOMNode $iframe Iframe node.
	 * @return bool True if a responsive wrapper was found.
	 */
	private function has_responsive_wrapper( $iframe ) {
		$keywords = array( 'ratio', 'aspect', 'responsive', 'embed' );
		$ancestor = $iframe->parentNode;
		$depth    = 0;

		while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType && $depth < 3 ) {
			$class = strtolower( $ancestor->getAttribute( 'class' ) );

			if ( '' !== $class ) {
				foreach ( $keywords as $keyword ) {
					if ( false !== strpos( $class, $keyword ) ) {
						return true;
					}
				}
			}

			$ancestor = $ancestor->parentNode;
			++$depth;
		}

		return false;
	}

	/**
	 * Truncate src for display.
	 *
	 * @param string $src Source URL.
	 * @return string Truncated source.
	 */
	private function truncate_src( $src ) {
		if ( strlen( $src ) > 80 ) {
			return substr( $src, 0, 40 ) . '...' . substr( $src, -35 );
		}
		return $src;
	}
}
