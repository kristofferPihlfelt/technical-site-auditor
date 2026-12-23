<?php
/**
 * Images Checker.
 *
 * Checks for alt text, dimensions, file size, and lazy loading.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Images class.
 *
 * Checks image-related issues.
 */
class WTSA_Checker_Images extends WTSA_Checker_Base {

	/**
	 * Transient prefix for the modern-format delivery probe.
	 *
	 * Cached per host + source extension, because content negotiation is a
	 * property of the server/CDN handling that host, not of a single file.
	 */
	const FORMAT_PROBE_PREFIX = 'wtsa_imgfmt_';

	/**
	 * Cache lifetime for a conclusive probe result (12 hours).
	 */
	const FORMAT_PROBE_TTL = 12 * HOUR_IN_SECONDS;

	/**
	 * Cache lifetime for an inconclusive probe (shorter - retry sooner).
	 */
	const FORMAT_PROBE_TTL_UNKNOWN = HOUR_IN_SECONDS;

	/**
	 * XPath predicate for images the browser actually renders: <noscript>
	 * fallbacks (libxml parses their contents as elements), <template>
	 * contents and SVG internals are excluded everywhere.
	 */
	const RENDERED = 'not(ancestor::noscript) and not(ancestor::template) and not(ancestor::svg)';

	/**
	 * At most this many per-image issues (alt_is_filename, alt_too_long) are
	 * emitted per page; the rest are counted in the details.
	 */
	const MAX_PER_IMAGE_ISSUES = 5;

	/**
	 * Orphaned attachments: candidates examined and the reporting threshold.
	 */
	const ORPHAN_CANDIDATE_LIMIT = 2000;
	const ORPHAN_MIN_COUNT       = 25;
	const ORPHAN_POST_LIMIT      = 20000;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'images';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Images', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		$alt_where = __( 'Where to edit alt text: for an image inside a post or page, open it in the block editor, select the Image block and fill in Alternative text in the block settings sidebar (classic editor: click the image, then the pencil icon). WordPress copies the alt text into the post content when the image is inserted, so changing it later in Media → Library does not update posts that already use the image - the Media Library value only applies to future inserts and to places that read it live, such as featured images, [gallery] shortcodes and WooCommerce product images. Images in theme templates, block patterns, widgets or page builder modules are edited in that template or module.', 'technical-site-auditor' );

		return array(
			'missing_alt'                => array(
				'title'       => __( 'Image missing alt text', 'technical-site-auditor' ),
				'description' => __( 'Images should have an alt attribute: a short description for meaningful images, or alt="" for decorative ones.', 'technical-site-auditor' ),
				'how_to_fix'  => $alt_where . ' ' . __( 'Describe what the image shows or does - for a linked image, where the link goes - without starting with "image of". A purely decorative image should have an empty alt (alt=""), which in the Image block means leaving Alternative text empty; a missing attribute is not the same as an empty one.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'alt_is_filename'            => array(
				'title'       => __( 'Alt text is filename', 'technical-site-auditor' ),
				'description' => __( 'Image alt text appears to be the filename or a camera-generated name instead of a description.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Replace the filename with a description of what the image shows, for example change "DSC0012" to "Red bicycle leaning against a stone wall". Images uploaded to the Media Library get no alt text automatically, so a filename-like alt usually comes from an import, a plugin or a template.', 'technical-site-auditor' ) . ' ' . $alt_where,
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'alt_too_long'               => array(
				'title'       => __( 'Alt text too long', 'technical-site-auditor' ),
				'description' => __( 'Alt text is much longer than needed. Screen readers read the whole text, which is tedious for long descriptions.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Shorten the alt text to the essentials - about one sentence (roughly 125 characters is a common guideline, not a hard limit). Drop words like "image of" and remove keyword lists. If an image needs a long explanation (a chart or diagram), keep the alt short and put the full description in the visible text or a caption next to it.', 'technical-site-auditor' ) . ' ' . $alt_where,
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_dimensions'         => array(
				'title'       => __( 'Image missing width/height', 'technical-site-auditor' ),
				'description' => __( 'Images without width and height attributes (or a CSS width/height or aspect ratio) make the page jump when they load (layout shift, CLS).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress adds width and height to images inserted from the Media Library, so a missing size usually comes from an image pasted as HTML, an external image, a theme template or a page builder module. 1) In the block editor, re-insert pasted images through an Image block. 2) In templates and Custom HTML, add width and height attributes with the image\'s real pixel size and keep height: auto in CSS so it still scales. 3) For background or decorative images in a builder, set a fixed height or an aspect ratio on the container.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_lazy_loading'       => array(
				'title'       => __( 'Images missing lazy loading', 'technical-site-auditor' ),
				'description' => __( 'Several images further down the page load immediately instead of when they scroll into view. The first three images, the likely hero image and images loaded by a lazy-load script are not counted.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress adds loading="lazy" to images in post content, widgets and templates that use wp_get_attachment_image() or the_post_thumbnail(), except the first images in view. Missing attributes usually come from a theme or plugin that prints <img> tags by hand, or from a plugin that removes lazy loading. 1) Check whether a performance or image plugin has lazy loading switched off or replaced. 2) In custom templates, output images with wp_get_attachment_image() instead of a hand-written <img>, or add loading="lazy" yourself. 3) Never lazy-load the main image at the top of the page.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_srcset'             => array(
				'title'       => __( 'Large images missing srcset', 'technical-site-auditor' ),
				'description' => __( 'Several images wider than 300 px have no srcset, so phones download the full-size file. Images inside <picture>, SVGs and small images are not counted.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress generates srcset for Media Library images when they are output with an Image block, wp_get_attachment_image() or the_post_thumbnail(). 1) Replace hand-written <img> tags and images inserted by URL with Media Library images. 2) Check Settings → Media: if the thumbnail sizes are set to 0, WordPress creates no smaller versions to offer. 3) Images uploaded before a size existed can be given the new sizes with a plugin such as Regenerate Thumbnails. 4) External images (CDN, third-party) need their own srcset or an image CDN that adds one.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'dev',
			),
			'no_webp_support'            => array(
				'title'       => __( 'Images are not converted to WebP or AVIF', 'technical-site-auditor' ),
				'description' => __( 'Recent Media Library uploads are JPEG/PNG, WordPress is not set to save new uploads as WebP or AVIF, and no modern-format delivery was found on the home page. Checked once per scan: the uploads table, the image_editor_output_format setting, <picture>/.webp/.avif markup on the home page, and one representative image requested with an Accept header that advertises AVIF and WebP (so on-the-fly conversion by a CDN or plugin is recognised even when the URL still ends in .jpg).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Pick one approach. 1) Convert new uploads: WordPress can save the sizes it generates for new JPEG uploads as WebP (or AVIF since 6.5, when the server supports it) through the image_editor_output_format filter, e.g. add_filter( \'image_editor_output_format\', function ( $formats ) { $formats[\'image/jpeg\'] = \'image/webp\'; return $formats; } ); in a child theme or a code-snippets plugin. Existing images keep their format until you regenerate them (for example with Regenerate Thumbnails). 2) Use an image optimisation plugin (EWWW Image Optimizer, ShortPixel, Imagify, Converter for Media and similar) that converts existing images and serves WebP/AVIF to browsers that accept them. 3) If the site is behind a CDN, enable its automatic format conversion (for example Cloudflare Polish or an image-resizing service). Whether the server\'s image library can write WebP or AVIF is shown in Tools → Site Health → Info → Media Handling; if it cannot, ask the host to enable WebP/AVIF in Imagick or GD.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'enable_webp_output',
				'collapse'    => true,
			),
			'missing_fetchpriority'      => array(
				'title'       => __( 'Likely LCP image missing fetchpriority', 'technical-site-auditor' ),
				'description' => __( 'The first large image outside the site header (at least 50,000 px², the same rule WordPress uses) has no fetchpriority="high", and no other image on the page has it. Detection is heuristic - confirm the real LCP element in PageSpeed Insights.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress 6.3+ adds fetchpriority="high" to the first large image it outputs in the main content, so a missing attribute usually means the image is printed by a theme, slider or page builder rather than through wp_get_attachment_image()/the_post_thumbnail(), or that a plugin strips the attribute. 1) Confirm in PageSpeed Insights (Largest Contentful Paint element) that this is really the LCP image. 2) If the template is yours, output the image with wp_get_attachment_image( $id, $size, false, array( \'fetchpriority\' => \'high\', \'loading\' => \'eager\' ) ). 3) For a slider or builder hero, look for a "disable lazy load"/"high priority" option on that module, or the preload/LCP setting of your performance plugin. Give only one image per page high priority.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'hero_lazy_loaded'           => array(
				'title'       => __( 'Likely LCP image has lazy loading', 'technical-site-auditor' ),
				'description' => __( 'The first large image outside the site header (with known width and height of at least 50,000 px²) is lazy-loaded, which delays the image most likely to be the Largest Contentful Paint. Detection is heuristic - confirm the real LCP element in PageSpeed Insights.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Confirm in PageSpeed Insights that this image is the LCP element. 2) If it is lazy-loaded by a performance or lazy-load plugin, exclude it there (most have an "exclude first N images" or "exclude by class" setting). 3) If your theme adds loading="lazy" by hand, output the image with wp_get_attachment_image() so WordPress decides, or set loading="eager" and fetchpriority="high" for it. 4) In a page builder, switch off lazy loading for the hero module. A featured image at the top of a post is normally handled correctly by WordPress itself.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'conflicting_image_priority' => array(
				'title'       => __( 'Conflicting image priority hints', 'technical-site-auditor' ),
				'description' => __( 'The page gives the browser contradictory loading hints for images: more than one image with fetchpriority="high", an image that is both lazy-loaded and high priority, or an image preload for a file that is not used in the page markup (it may still be a background image in an external stylesheet).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give high priority to one image only - the one at the top that is the Largest Contentful Paint - and never combine fetchpriority="high" with loading="lazy". Several plugins (performance, SEO, image optimisers, page builders) can each add a hint, so check which ones have a "preload LCP image" or "high priority" option on and keep only one. Remove <link rel="preload" as="image"> tags for images that are not shown above the fold; an unused preload competes with the real LCP image for bandwidth.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'orphaned_attachments'       => array(
				'title'       => __( 'Possibly unused media files', 'technical-site-auditor' ),
				'description' => __( 'Unattached images in the Media Library that are not a featured image, product gallery image, category image, site icon, logo, header image or WooCommerce placeholder, and are not referenced from post content, templates, reusable blocks, widgets or Elementor/Beaver Builder data. Images used only in CSS, theme options or other plugins\' settings cannot be detected and may be listed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Treat the list as candidates, not as a delete list. 1) In Media → Library (list view), filter by "Unattached" and check each file: search your site for the filename, and look at theme options, sliders, forms and page builder templates. 2) For a large clean-up, use a media clean-up plugin that scans more places and moves files to a trash first. 3) Take a full backup (database and uploads) before deleting anything - deleting an attachment also deletes its file from the server.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'unused_image_sizes'         => array(
				'title'       => __( 'Many custom image sizes registered', 'technical-site-auditor' ),
				'description' => __( 'The theme and plugins register an unusually high number of extra image sizes. WordPress creates a file for each of them on every upload, whether or not the size is used.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check the size list in the details and find out which theme or plugin registers each one (the name usually says it). 1) Remove sizes you do not use with remove_image_size() in a child theme (hooked on after_setup_theme with a late priority), or with a plugin that disables image sizes. 2) Do not remove sizes the theme uses for featured images or product images. 3) Existing files stay on disk; a thumbnail-regeneration tool can delete the unused ones afterwards. Take a backup of the uploads folder first.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run image checks.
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

		$max_alt_length = (int) $this->threshold( 'max_alt_length', 125 );

		$images = $xpath->query( '//img[' . self::RENDERED . ']' );

		if ( ! $images ) {
			return $issues;
		}

		$missing_alt   = array();
		$missing_dim   = array();
		$missing_lazy  = array();
		$missing_set   = array();
		$filename_alts = array();
		$long_alts     = array();
		$image_index   = 0;

		foreach ( $images as $img ) {
			$info = $this->image_info( $img );

			if ( ! $info ) {
				continue;
			}

			$src = $info['src'];

			++$image_index;

			// Check 1: Missing alt. aria-hidden images are removed from the
			// accessibility tree, so no alt is needed for them.
			if ( ! $img->hasAttribute( 'alt' ) && 'true' !== strtolower( $img->getAttribute( 'aria-hidden' ) ) ) {
				$missing_alt[] = $src;
			} else {
				$alt = trim( $img->getAttribute( 'alt' ) );

				if ( '' !== $alt ) {
					// Check 2: Alt is filename.
					if ( $this->is_filename_alt( $alt, $src ) ) {
						$filename_alts[] = array(
							'src' => $src,
							'alt' => $alt,
						);
					}

					// Check 3: Alt too long.
					if ( $max_alt_length > 0 && mb_strlen( $alt ) > $max_alt_length ) {
						$long_alts[] = array(
							'src'    => $src,
							'length' => mb_strlen( $alt ),
						);
					}
				}
			}

			// Check 4: Missing dimensions (causes CLS). "0" is a value; only
			// an absent or empty attribute is missing.
			if ( ! $this->has_dimensions( $img ) ) {
				$missing_dim[] = $src;
			}

			// Check 5: Missing lazy loading (skip the first 3 images, images
			// a script lazy-loads, deliberate high/low priority images).
			$priority = strtolower( trim( $img->getAttribute( 'fetchpriority' ) ) );

			if ( $image_index > 3 && ! $info['lazy'] && 'high' !== $priority && 'low' !== $priority ) {
				$missing_lazy[] = $src;
			}

			// Check 6: Missing srcset - only for images that are known to be
			// large enough to have smaller sizes, and never inside <picture>
			// (the <source> elements do the responsive work there).
			if ( '' === trim( $img->getAttribute( 'srcset' ) )
				&& '' === trim( $img->getAttribute( 'data-srcset' ) )
				&& ! $this->has_ancestor( $img, 'picture' )
				&& absint( $img->getAttribute( 'width' ) ) > 300
				&& in_array( $this->get_url_extension( $src ), array( 'jpg', 'jpeg', 'png', 'webp', 'avif', 'gif' ), true ) ) {
				$missing_set[] = $src;
			}
		}

		if ( ! empty( $missing_alt ) ) {
			$issues[] = $this->create_issue(
				'missing_alt',
				$url,
				array(
					'count' => count( $missing_alt ),
					'items' => $this->src_items( $missing_alt ),
				)
			);
		}

		// Per-image issues: one issue per image (dedupe_key keeps them apart),
		// capped per page so a gallery cannot produce hundreds of rows.
		foreach ( array_slice( $filename_alts, 0, self::MAX_PER_IMAGE_ISSUES ) as $entry ) {
			$issues[] = $this->create_issue(
				'alt_is_filename',
				$url,
				array(
					'src'           => $this->truncate_url( $entry['src'] ),
					'alt'           => $entry['alt'],
					'total_on_page' => count( $filename_alts ),
					'dedupe_key'    => md5( $entry['src'] ),
				)
			);
		}

		foreach ( array_slice( $long_alts, 0, self::MAX_PER_IMAGE_ISSUES ) as $entry ) {
			$issues[] = $this->create_issue(
				'alt_too_long',
				$url,
				array(
					'src'           => $this->truncate_url( $entry['src'] ),
					'length'        => $entry['length'],
					'max'           => $max_alt_length,
					'total_on_page' => count( $long_alts ),
					'dedupe_key'    => md5( $entry['src'] ),
				)
			);
		}

		if ( ! empty( $missing_dim ) ) {
			$issues[] = $this->create_issue(
				'missing_dimensions',
				$url,
				array(
					'count' => count( $missing_dim ),
					'items' => $this->src_items( $missing_dim ),
				)
			);
		}

		if ( count( $missing_lazy ) > 3 ) {
			$issues[] = $this->create_issue(
				'missing_lazy_loading',
				$url,
				array(
					'count' => count( $missing_lazy ),
					'items' => $this->src_items( $missing_lazy ),
				)
			);
		}

		if ( count( $missing_set ) >= 3 ) {
			$issues[] = $this->create_issue(
				'missing_srcset',
				$url,
				array(
					'count' => count( $missing_set ),
					'items' => $this->src_items( $missing_set ),
				)
			);
		}

		// The WebP/AVIF verdict is a site fact and is made once per scan in
		// check_site_wide(), not per page.

		// Likely LCP image: fetchpriority and eager loading.
		$explicit_high = $this->count_high_priority( $xpath, $images );
		$lcp_img       = $this->find_lcp_candidate( $images );

		if ( $lcp_img ) {
			$lcp_info      = $this->image_info( $lcp_img );
			$lcp_src       = $lcp_info ? $lcp_info['src'] : $lcp_img->getAttribute( 'src' );
			$fetchpriority = strtolower( trim( $lcp_img->getAttribute( 'fetchpriority' ) ) );

			// Another image (or a preload) already has high priority: the
			// page made a choice, and second-guessing it with a heuristic
			// is not useful. Conflicts are reported separately below.
			if ( 'high' !== $fetchpriority && 0 === $explicit_high ) {
				$issues[] = $this->create_issue(
					'missing_fetchpriority',
					$url,
					array(
						'image'   => $this->truncate_url( $lcp_src ),
						'current' => '' !== $fetchpriority ? $fetchpriority : __( 'not set', 'technical-site-auditor' ),
					)
				);
			}

			if ( $lcp_info && $lcp_info['lazy'] ) {
				$issues[] = $this->create_issue(
					'hero_lazy_loaded',
					$url,
					array(
						'image' => $this->truncate_url( $lcp_src ),
					)
				);
			}
		}

		$conflict = $this->check_priority_conflicts( $xpath, $images, $context );

		if ( $conflict ) {
			$issues[] = $conflict;
		}

		return $issues;
	}

	/**
	 * Normalised facts about one <img>, or null when it is not a real image.
	 *
	 * Script lazy loaders (lazysizes, many optimisation plugins) keep the
	 * real URL in data-src / data-lazy-src and put a data: URI or a
	 * placeholder GIF in src: such an image IS lazy-loaded and its real URL
	 * is the data attribute.
	 *
	 * @param DOMElement $img Image element.
	 * @return array|null array( 'src' => string, 'lazy' => bool ) or null.
	 */
	private function image_info( $img ) {
		$src      = trim( $img->getAttribute( 'src' ) );
		$data_src = '';

		foreach ( array( 'data-src', 'data-lazy-src', 'data-original' ) as $attribute ) {
			$value = trim( $img->getAttribute( $attribute ) );

			if ( '' !== $value && 0 !== strpos( $value, 'data:' ) ) {
				$data_src = $value;
				break;
			}
		}

		$placeholder = '' === $src || 0 === strpos( $src, 'data:' ) || (bool) preg_match( '#(?:^|/)(?:blank|lazy|placeholder|spacer|transparent)\.(?:gif|png|svg)$#i', (string) wp_parse_url( $src, PHP_URL_PATH ) );
		$lazy        = 'lazy' === strtolower( trim( $img->getAttribute( 'loading' ) ) );

		if ( '' !== $data_src && $placeholder ) {
			$src  = $data_src;
			$lazy = true;
		} elseif ( '' !== $data_src || false !== strpos( ' ' . strtolower( $img->getAttribute( 'class' ) ) . ' ', ' lazyload ' ) ) {
			// A lazy-load class or data attribute with a real src: the script
			// swaps it in later; treat as lazy.
			$lazy = true;
		}

		if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
			return null;
		}

		if ( 'svg' === $this->get_url_extension( $src ) ) {
			return null;
		}

		// Tracking pixels and spacers: an explicit 0/1 px width or height.
		foreach ( array( 'width', 'height' ) as $attribute ) {
			$value = trim( $img->getAttribute( $attribute ) );

			if ( '0' === $value || '1' === $value ) {
				return null;
			}
		}

		return array(
			'src'  => $src,
			'lazy' => $lazy,
		);
	}

	/**
	 * Whether an image has its box reserved: width AND height attributes, or
	 * an inline style with a real (non-auto) width and height, or an
	 * aspect-ratio. "max-width:100%" is not a width.
	 *
	 * @param DOMElement $img Image element.
	 * @return bool True when dimensions are known.
	 */
	private function has_dimensions( $img ) {
		if ( '' !== trim( $img->getAttribute( 'width' ) ) && '' !== trim( $img->getAttribute( 'height' ) ) ) {
			return true;
		}

		$style = strtolower( $img->getAttribute( 'style' ) );

		if ( '' === $style ) {
			return false;
		}

		if ( preg_match( '/(?:^|;)\s*aspect-ratio\s*:\s*(?!auto\b)[^;]+/', $style ) ) {
			return true;
		}

		$width  = (bool) preg_match( '/(?:^|;)\s*width\s*:\s*(?!auto\b|inherit\b|initial\b)[^;]+/', $style );
		$height = (bool) preg_match( '/(?:^|;)\s*height\s*:\s*(?!auto\b|inherit\b|initial\b)[^;]+/', $style );

		// One attribute plus the other dimension in CSS is also enough.
		$width  = $width || '' !== trim( $img->getAttribute( 'width' ) );
		$height = $height || '' !== trim( $img->getAttribute( 'height' ) );

		return $width && $height;
	}

	/**
	 * Whether a node has an ancestor element with the given tag name.
	 *
	 * @param DOMNode $node Node.
	 * @param string  $tag  Lower-case tag name.
	 * @return bool True when found.
	 */
	private function has_ancestor( $node, $tag ) {
		$ancestor = $node->parentNode;

		while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType ) {
			if ( strtolower( $ancestor->nodeName ) === $tag ) {
				return true;
			}

			$ancestor = $ancestor->parentNode;
		}

		return false;
	}

	/**
	 * Minimum area (px²) for the likely-LCP image - core's own threshold.
	 *
	 * @return int Pixels.
	 */
	private function min_priority_pixels() {
		/** This filter is documented in wp-includes/media.php */
		return (int) apply_filters( 'wp_min_priority_img_pixels', 50000 );
	}

	/**
	 * Find the likely LCP image.
	 *
	 * Mirrors what WordPress itself does when it picks the image to give
	 * fetchpriority="high": the first image whose declared width × height is
	 * at least wp_min_priority_img_pixels (50,000 px² by default). Skipped:
	 * the site header and navigation (logo, menu icons) - but NOT a
	 * <header> inside <main>/<article>, where themes put the featured image -
	 * avatars (Gravatar), the WooCommerce placeholder, logos and images
	 * without both dimensions (no confident verdict is possible for those).
	 *
	 * @param DOMNodeList $images Rendered img nodes in document order.
	 * @return DOMElement|null Candidate image or null.
	 */
	private function find_lcp_candidate( $images ) {
		$min_pixels = $this->min_priority_pixels();

		foreach ( $images as $img ) {
			$info = $this->image_info( $img );

			if ( ! $info ) {
				continue;
			}

			$src      = strtolower( $info['src'] );
			$class    = strtolower( $img->getAttribute( 'class' ) );
			$priority = strtolower( trim( $img->getAttribute( 'fetchpriority' ) ) );

			if ( false !== strpos( $src, 'gravatar.com' ) || false !== strpos( $class, 'avatar' ) ) {
				continue;
			}

			if ( false !== strpos( $src, 'woocommerce-placeholder' ) || false !== strpos( $class, 'woocommerce-placeholder' ) || false !== strpos( $class, 'wp-post-image-placeholder' ) ) {
				continue;
			}

			if ( false !== strpos( $class, 'logo' ) ) {
				continue;
			}

			// fetchpriority="low" / "auto" is a deliberate choice (carousel
			// slides, navigation overlays, responsive art direction).
			if ( 'low' === $priority || 'auto' === $priority ) {
				continue;
			}

			if ( $this->is_in_site_header( $img ) ) {
				continue;
			}

			$width  = absint( $img->getAttribute( 'width' ) );
			$height = absint( $img->getAttribute( 'height' ) );

			if ( ! $width || ! $height ) {
				continue;
			}

			if ( $width * $height >= $min_pixels ) {
				return $img;
			}
		}

		return null;
	}

	/**
	 * Whether a node is inside the site header or a navigation element.
	 *
	 * A <header> counts as the site header unless it sits inside <main>,
	 * <article> or a role="main" element (an entry header with the featured
	 * image). Block themes wrap the header template part in
	 * <header class="wp-block-template-part">; classic themes typically use
	 * #masthead or .site-header.
	 *
	 * @param DOMNode $node Node to check.
	 * @return bool True if inside the site header or a nav.
	 */
	private function is_in_site_header( $node ) {
		$ancestor = $node->parentNode;

		while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType ) {
			$tag   = strtolower( $ancestor->nodeName );
			$class = ' ' . strtolower( $ancestor->getAttribute( 'class' ) ) . ' ';

			if ( 'nav' === $tag ) {
				return true;
			}

			if ( 'masthead' === strtolower( $ancestor->getAttribute( 'id' ) ) || false !== strpos( $class, ' site-header ' ) ) {
				return true;
			}

			if ( 'header' === $tag ) {
				return ! $this->in_main_content( $ancestor );
			}

			$ancestor = $ancestor->parentNode;
		}

		return false;
	}

	/**
	 * Whether a node is inside <main>, <article> or role="main".
	 *
	 * @param DOMNode $node Node.
	 * @return bool True when inside main content.
	 */
	private function in_main_content( $node ) {
		$ancestor = $node->parentNode;

		while ( $ancestor && XML_ELEMENT_NODE === $ancestor->nodeType ) {
			$tag = strtolower( $ancestor->nodeName );

			if ( 'main' === $tag || 'article' === $tag || 'main' === strtolower( $ancestor->getAttribute( 'role' ) ) ) {
				return true;
			}

			$ancestor = $ancestor->parentNode;
		}

		return false;
	}

	/**
	 * Number of images (and image preloads) explicitly marked high priority.
	 *
	 * @param DOMXPath    $xpath  XPath instance.
	 * @param DOMNodeList $images Rendered img nodes.
	 * @return int Count.
	 */
	private function count_high_priority( $xpath, $images ) {
		$count = 0;

		foreach ( $images as $img ) {
			if ( 'high' === strtolower( trim( $img->getAttribute( 'fetchpriority' ) ) ) ) {
				++$count;
			}
		}

		$preloads = $xpath->query( '//link[@rel="preload" and @as="image" and @fetchpriority="high"]' );

		return $count + ( $preloads ? $preloads->length : 0 );
	}

	/**
	 * Contradictory image priority hints on one page.
	 *
	 * @param DOMXPath    $xpath   XPath instance.
	 * @param DOMNodeList $images  Rendered img nodes.
	 * @param array       $context Page context.
	 * @return array|null Issue or null.
	 */
	private function check_priority_conflicts( $xpath, $images, $context ) {
		$problems   = array();
		$high       = array();
		$lazy_high  = array();
		$used_paths = array();

		foreach ( $images as $img ) {
			$info = $this->image_info( $img );

			if ( ! $info ) {
				continue;
			}

			if ( 'high' === strtolower( trim( $img->getAttribute( 'fetchpriority' ) ) ) ) {
				$high[] = $info['src'];

				if ( 'lazy' === strtolower( trim( $img->getAttribute( 'loading' ) ) ) ) {
					$lazy_high[] = $info['src'];
				}
			}
		}

		if ( count( $high ) > 1 ) {
			$problems[] = array(
				/* translators: %d: number of images */
				'label' => sprintf( __( '%d images have fetchpriority="high"; only one should.', 'technical-site-auditor' ), count( $high ) ),
				'url'   => '',
			);
		}

		foreach ( array_slice( $lazy_high, 0, 5 ) as $src ) {
			$problems[] = array(
				/* translators: %s: image path */
				'label' => sprintf( __( 'Lazy-loaded and high priority at the same time: %s', 'technical-site-auditor' ), $this->truncate_url( $src ) ),
				'url'   => '',
			);
		}

		// Image preloads whose file appears nowhere else in the page markup.
		$preloads = $xpath->query( '//link[@rel="preload" and @as="image" and (@href or @imagesrcset)]' );
		$html     = isset( $context['html'] ) ? (string) $context['html'] : '';

		if ( $preloads && $preloads->length > 0 && '' !== $html ) {
			foreach ( $preloads as $preload ) {
				$href = trim( $preload->getAttribute( 'href' ) );

				if ( '' === $href ) {
					$candidates = preg_split( '/\s*,\s*/', trim( $preload->getAttribute( 'imagesrcset' ) ) );
					$href       = $candidates ? trim( (string) preg_replace( '/\s.*$/', '', $candidates[0] ) ) : '';
				}

				$path = (string) wp_parse_url( $href, PHP_URL_PATH );
				$name = basename( $path );

				if ( '' === $name ) {
					continue;
				}

				// Compare on the file stem without a size suffix, so a
				// preload of photo-1024x683.jpg matches an img showing any
				// size of photo.jpg.
				$stem = (string) preg_replace( '/(?:-\d+x\d+)?(?:-scaled)?\.[a-z0-9]+$/i', '', $name );

				// substr_count() throws on an empty needle (a file named only
				// by its size suffix).
				if ( '' === $stem || isset( $used_paths[ $stem ] ) ) {
					continue;
				}

				// Occurrences outside the preload tag itself (an imagesrcset
				// repeats the stem once per size).
				$own = substr_count( (string) $preload->ownerDocument->saveHTML( $preload ), $stem );

				if ( substr_count( $html, $stem ) - $own <= 0 ) {
					$problems[] = array(
						/* translators: %s: image path */
						'label' => sprintf( __( 'Preloaded but not used in the page markup: %s', 'technical-site-auditor' ), $this->truncate_url( $href ) ),
						'url'   => preg_match( '#^(https?:)?//#i', $href ) ? $href : '',
					);
				}

				$used_paths[ $stem ] = true;
			}
		}

		if ( empty( $problems ) ) {
			return null;
		}

		return $this->create_issue(
			'conflicting_image_priority',
			$context['url'],
			array(
				'count' => count( $problems ),
				'items' => $problems,
			)
		);
	}

	/**
	 * Build the generic 'items' list from image sources.
	 *
	 * @param string[] $sources Image URLs.
	 * @param int      $limit   Maximum items.
	 * @return array List of array( 'label' => string, 'url' => string ).
	 */
	private function src_items( $sources, $limit = 50 ) {
		$items = array();

		foreach ( array_slice( array_values( array_unique( $sources ) ), 0, $limit ) as $src ) {
			$items[] = array(
				'label' => $this->truncate_url( $src ),
				'url'   => preg_match( '#^(https?:)?//#i', $src ) ? $src : '',
			);
		}

		return $items;
	}

	/**
	 * Probe whether the server negotiates a modern image format.
	 *
	 * Many stacks (Cloudflare Polish, EWWW, LiteSpeed, ShortPixel) serve WebP
	 * or AVIF from the original .jpg/.png URL, based on the request's Accept
	 * header. Nothing in the markup reveals that, so one representative image
	 * is requested with an Accept header that advertises AVIF and WebP and the
	 * response Content-Type is inspected. Called once per scan from
	 * check_site_wide(); the verdict is cached per host + source extension.
	 *
	 * @param string $candidate Absolute image URL to probe.
	 * @return array {
	 *     @type string $result       'modern', 'legacy' or 'unknown'.
	 *     @type string $probed_url   URL that was requested (may be empty).
	 *     @type string $content_type Content-Type returned (may be empty).
	 * }
	 */
	private function probe_modern_format_delivery( $candidate ) {
		$unknown = array(
			'result'       => 'unknown',
			'probed_url'   => '',
			'content_type' => '',
		);

		$host = strtolower( (string) wp_parse_url( $candidate, PHP_URL_HOST ) );
		$ext  = $this->get_url_extension( $candidate );

		if ( '' === $host || '' === $ext ) {
			return $unknown;
		}

		$cache_key = self::FORMAT_PROBE_PREFIX . md5( $host . '|' . $ext );
		$cached    = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['result'] ) ) {
			return array_merge( $unknown, $cached );
		}

		$args = array(
			'timeout'             => 8,
			'redirection'         => 3,
			'reject_unsafe_urls'  => true,
			'sslverify'           => false,
			'limit_response_size' => 4096,
			'headers'             => array(
				'Accept' => 'image/avif,image/webp,*/*',
			),
		);

		$probe = $this->classify_format_response( wp_remote_head( $candidate, $args ) );

		// Some servers/CDNs do not answer HEAD (405) or answer it without the
		// negotiated Content-Type. Retry with a range-limited GET.
		if ( 'unknown' === $probe['result'] ) {
			$get_args                     = $args;
			$get_args['headers']['Range'] = 'bytes=0-2047';

			$probe = $this->classify_format_response( wp_remote_get( $candidate, $get_args ) );
		}

		$probe['probed_url'] = $candidate;

		set_transient(
			$cache_key,
			$probe,
			'unknown' === $probe['result'] ? self::FORMAT_PROBE_TTL_UNKNOWN : self::FORMAT_PROBE_TTL
		);

		return $probe;
	}

	/**
	 * Classify a probe response by its Content-Type.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @return array Probe result (see probe_modern_format_delivery()).
	 */
	private function classify_format_response( $response ) {
		$result = array(
			'result'       => 'unknown',
			'probed_url'   => '',
			'content_type' => '',
		);

		if ( is_wp_error( $response ) ) {
			return $result;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		// 206 (partial content) is expected for the range-limited GET.
		if ( $status < 200 || $status >= 400 ) {
			return $result;
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );

		if ( is_array( $content_type ) ) {
			$content_type = implode( ', ', $content_type );
		}

		$content_type = strtolower( trim( (string) $content_type ) );

		if ( '' === $content_type ) {
			return $result;
		}

		$result['content_type'] = $content_type;

		if ( false !== strpos( $content_type, 'image/webp' ) || false !== strpos( $content_type, 'image/avif' ) ) {
			$result['result'] = 'modern';
			return $result;
		}

		// Only an actual image response tells us anything. An HTML error page
		// or a redirect to a placeholder proves nothing.
		if ( 0 === strpos( $content_type, 'image/' ) ) {
			$result['result'] = 'legacy';
		}

		return $result;
	}

	/**
	 * Pick one representative content image for the format probe.
	 *
	 * Largest declared width wins. Logos, icons, avatars, spacers, SVGs and
	 * data URIs are skipped so the probe hits a real content image (those are
	 * the ones an optimizer would convert).
	 *
	 * @param array  $legacy_nodes Non-WebP/AVIF img nodes.
	 * @param string $page_url     URL of the scanned page.
	 * @return string Absolute image URL, or empty string when none qualifies.
	 */
	private function find_format_probe_candidate( $legacy_nodes, $page_url ) {
		$skip_keywords = array( 'logo', 'icon', 'avatar', 'gravatar', 'sprite', 'spacer', 'placeholder', 'emoji' );

		$best_url   = '';
		$best_width = -1;

		foreach ( $legacy_nodes as $img ) {
			$src = trim( $img->getAttribute( 'src' ) );

			if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
				continue;
			}

			$haystack = strtolower( $src . ' ' . $img->getAttribute( 'class' ) . ' ' . $img->getAttribute( 'alt' ) );
			$skip     = false;

			foreach ( $skip_keywords as $keyword ) {
				if ( false !== strpos( $haystack, $keyword ) ) {
					$skip = true;
					break;
				}
			}

			if ( $skip ) {
				continue;
			}

			$absolute = $this->normalize_url( $src, $page_url );

			if ( ! preg_match( '#^https?://#i', $absolute ) ) {
				continue;
			}

			// Only formats an optimizer would convert are meaningful here.
			if ( ! in_array( $this->get_url_extension( $absolute ), array( 'jpg', 'jpeg', 'png' ), true ) ) {
				continue;
			}

			$width = absint( $img->getAttribute( 'width' ) );

			if ( $width > $best_width ) {
				$best_width = $width;
				$best_url   = $absolute;
			}
		}

		return $best_url;
	}

	/**
	 * Get the lowercase file extension from a URL's path.
	 *
	 * @param string $url URL to inspect.
	 * @return string Extension (without dot) or empty string.
	 */
	private function get_url_extension( $url ) {
		$path = wp_parse_url( $url, PHP_URL_PATH );

		if ( empty( $path ) ) {
			return '';
		}

		return strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
	}


	/**
	 * Run site-wide image checks.
	 *
	 * Called once per scan by the scanner (A2), in try/catch, for every
	 * active checker. Each sub-check is isolated so one failing query does
	 * not lose the others.
	 *
	 * @param array $context Site-wide context: home_url, home_html,
	 *                       home_headers, home_status, deadline, ...
	 * @return array Array of issues.
	 */
	public function check_site_wide( $context = array() ) {
		$issues = array();
		$checks = array( 'check_modern_formats', 'check_orphaned_attachments', 'check_unused_image_sizes' );

		foreach ( $checks as $method ) {
			try {
				$found = $this->$method( is_array( $context ) ? $context : array() );

				if ( is_array( $found ) ) {
					$issues = array_merge( $issues, array_filter( $found ) );
				}
			} catch ( \Throwable $e ) {
				if ( defined( 'WTSA_DEBUG' ) && WTSA_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log( 'WTSA images site-wide check ' . $method . ' failed: ' . $e->getMessage() );
				}
			}
		}

		return $issues;
	}

	/**
	 * Whether the site-wide time budget is spent.
	 *
	 * @param array $context Site-wide context.
	 * @return bool True when past the deadline.
	 */
	private function past_deadline( $context ) {
		return ! empty( $context['deadline'] ) && time() > (int) $context['deadline'];
	}

	/**
	 * WebP/AVIF verdict, once per scan.
	 *
	 * Reported only when all of these hold: recent image uploads are mostly
	 * JPEG/PNG; WordPress is not configured to write WebP/AVIF for new
	 * uploads (image_editor_output_format, or the enable_webp_output fix);
	 * the home page has no <picture>/.webp/.avif markup; and a representative
	 * image is confirmed to come back as JPEG/PNG even when the request
	 * advertises AVIF/WebP. An unanswered probe on a public site is not
	 * evidence and reports nothing.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues.
	 */
	private function check_modern_formats( $context ) {
		global $wpdb;

		// 1) New uploads already converted?
		$mapping = function_exists( 'wp_get_image_editor_output_format' )
			? wp_get_image_editor_output_format( 'image.jpg', 'image/jpeg' )
			: apply_filters( 'image_editor_output_format', array(), 'image.jpg', 'image/jpeg' );

		if ( is_array( $mapping ) && isset( $mapping['image/jpeg'] ) && in_array( $mapping['image/jpeg'], array( 'image/webp', 'image/avif' ), true ) ) {
			return array();
		}

		if ( get_option( 'wtsa_enable_webp_output' ) ) {
			return array();
		}

		// 2) What has actually been uploaded recently?
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT post_mime_type, COUNT(*) AS n FROM (
				SELECT post_mime_type FROM {$wpdb->posts}
				WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'
				ORDER BY ID DESC
				LIMIT 200
			) AS recent GROUP BY post_mime_type",
			ARRAY_A
		);

		$legacy = 0;
		$modern = 0;

		foreach ( (array) $rows as $row ) {
			$mime = isset( $row['post_mime_type'] ) ? $row['post_mime_type'] : '';
			$n    = isset( $row['n'] ) ? (int) $row['n'] : 0;

			if ( in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
				$legacy += $n;
			} elseif ( in_array( $mime, array( 'image/webp', 'image/avif' ), true ) ) {
				$modern += $n;
			}
		}

		// Too few images to matter, or modern formats already a real share.
		if ( $legacy < 5 || $modern * 4 >= ( $legacy + $modern ) ) {
			return array();
		}

		// 3) Delivery rewriting visible in the home page markup.
		$home_url  = ! empty( $context['home_url'] ) ? $context['home_url'] : home_url( '/' );
		$home_html = isset( $context['home_html'] ) ? (string) $context['home_html'] : '';
		$candidate = '';

		if ( '' !== $home_html ) {
			if ( preg_match( '/<source\b[^>]*\btype\s*=\s*["\']image\/(?:webp|avif)/i', $home_html )
				|| preg_match( '/\b(?:src|srcset|data-src|data-srcset)\s*=\s*["\'][^"\']*\.(?:webp|avif)\b/i', $home_html ) ) {
				return array();
			}

			$candidate = $this->probe_candidate_from_html( $home_html, $home_url );
		}

		// Fall back to the most recent JPEG/PNG upload.
		if ( '' === $candidate ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$latest = (int) $wpdb->get_var(
				"SELECT ID FROM {$wpdb->posts}
				WHERE post_type = 'attachment' AND post_mime_type IN ( 'image/jpeg', 'image/png' )
				ORDER BY ID DESC LIMIT 1"
			);

			if ( $latest ) {
				$candidate = (string) wp_get_attachment_url( $latest );
			}
		}

		// 4) Negotiated delivery (CDN / server rewrite keeping the .jpg URL).
		$probe = array(
			'result'       => 'unknown',
			'probed_url'   => '',
			'content_type' => '',
		);
		$local = $this->is_local_environment( $home_url );

		if ( '' !== $candidate && ! $local && ! $this->past_deadline( $context ) ) {
			$probe = $this->probe_modern_format_delivery( $candidate );

			if ( 'modern' === $probe['result'] ) {
				return array();
			}

			// The probe could not answer on a public site: no evidence, no
			// report (a site behind Cloudflare Polish really does serve WebP).
			if ( 'unknown' === $probe['result'] ) {
				return array();
			}
		} elseif ( ! $local ) {
			// No probe was possible on a public site (no candidate, or the
			// time budget is gone): stay silent rather than guess.
			return array();
		}

		$supports_webp = function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		$supports_avif = function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/avif' ) );

		$details = array(
			'legacy_uploads' => $legacy,
			'modern_uploads' => $modern,
			'sampled'        => $legacy + $modern,
			'probe'          => $local ? 'skipped_local' : $probe['result'],
			'editor_webp'    => $supports_webp,
			'editor_avif'    => $supports_avif,
			'message'        => sprintf(
				/* translators: 1: number of JPEG/PNG uploads, 2: number of uploads sampled. */
				__( '%1$d of the last %2$d image uploads are JPEG or PNG, and new uploads are not converted to WebP or AVIF.', 'technical-site-auditor' ),
				$legacy,
				$legacy + $modern
			),
		);

		if ( ! empty( $probe['probed_url'] ) ) {
			$details['probed_url'] = $this->truncate_url( $probe['probed_url'] );
		}

		if ( ! empty( $probe['content_type'] ) ) {
			$details['probed_content_type'] = $probe['content_type'];
		}

		if ( $local ) {
			$details['note'] = __( 'This looks like a local or development site, so delivery through a CDN could not be tested; the verdict is based on the uploads and the WordPress setting only.', 'technical-site-auditor' );
		}

		// The fix sets image_editor_output_format, which only works when the
		// server's image library can write the format.
		if ( ! $supports_webp && ! $supports_avif ) {
			$details['fix_type'] = 'server';
			$details['note']     = __( 'The server\'s image library (Imagick or GD) cannot write WebP or AVIF, so WordPress cannot convert uploads until the host enables it. A CDN or an external conversion service still works.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'no_webp_support', $home_url, $details ) );
	}

	/**
	 * Pick a representative JPEG/PNG content image from the home page HTML.
	 *
	 * @param string $html     Home page HTML.
	 * @param string $home_url Home URL (for relative paths).
	 * @return string Absolute URL or ''.
	 */
	private function probe_candidate_from_html( $html, $home_url ) {
		if ( ! class_exists( 'DOMDocument' ) ) {
			return '';
		}

		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return '';
		}

		$xpath  = new DOMXPath( $dom );
		$images = $xpath->query( '//img[' . self::RENDERED . ']' );
		$nodes  = array();

		if ( $images ) {
			foreach ( $images as $img ) {
				$nodes[] = $img;
			}
		}

		return $this->find_format_probe_candidate( $nodes, $home_url );
	}

	/**
	 * Possibly unused media: unattached images referenced nowhere WordPress
	 * itself, WooCommerce or the common builders record image usage.
	 *
	 * Bounded: at most ORPHAN_CANDIDATE_LIMIT candidates and
	 * ORPHAN_POST_LIMIT posts are examined, in batches, and the scan's
	 * site-wide deadline is honoured. If the reference scan cannot finish,
	 * nothing is reported - a partial scan would accuse images that are in
	 * use.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues.
	 */
	private function check_orphaned_attachments( $context ) {
		global $wpdb;

		// Candidates: unattached images that are nobody's featured image.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$candidate_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} pm
					ON pm.meta_key = '_thumbnail_id'
					AND pm.meta_value = p.ID
				WHERE p.post_type = 'attachment'
				AND p.post_mime_type LIKE %s
				AND p.post_parent = 0
				AND pm.meta_id IS NULL
				ORDER BY p.ID DESC
				LIMIT %d",
				$wpdb->esc_like( 'image/' ) . '%',
				self::ORPHAN_CANDIDATE_LIMIT
			)
		);

		$candidate_ids = array_map( 'intval', (array) $candidate_ids );

		if ( count( $candidate_ids ) < self::ORPHAN_MIN_COUNT ) {
			return array();
		}

		$used_ids   = array();
		$used_stems = array();

		// Site-level image settings.
		$header = get_theme_mod( 'header_image_data' );
		$single = array(
			get_option( 'site_icon' ),
			get_option( 'site_logo' ),
			get_theme_mod( 'custom_logo' ),
			get_option( 'woocommerce_placeholder_image' ),
			is_object( $header ) && isset( $header->attachment_id ) ? $header->attachment_id : ( is_array( $header ) && isset( $header['attachment_id'] ) ? $header['attachment_id'] : 0 ),
		);

		foreach ( $single as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$used_ids[ (int) $id ] = true;
			}
		}

		foreach ( array( get_theme_mod( 'header_image' ), get_theme_mod( 'background_image' ) ) as $image_url ) {
			if ( is_string( $image_url ) && '' !== $image_url ) {
				$this->collect_references( $image_url, $used_ids, $used_stems );
			}
		}

		// WooCommerce product galleries (comma-separated IDs) and product
		// category images (term meta thumbnail_id).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$galleries = $wpdb->get_col(
			"SELECT meta_value FROM {$wpdb->postmeta}
			WHERE meta_key = '_product_image_gallery' AND meta_value <> ''
			LIMIT 50000"
		);

		foreach ( (array) $galleries as $gallery ) {
			foreach ( explode( ',', (string) $gallery ) as $id ) {
				$id = (int) trim( $id );

				if ( $id > 0 ) {
					$used_ids[ $id ] = true;
				}
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$term_images = $wpdb->get_col(
			"SELECT meta_value FROM {$wpdb->termmeta}
			WHERE meta_key = 'thumbnail_id' AND meta_value <> '' AND meta_value <> '0'
			LIMIT 50000"
		);

		foreach ( (array) $term_images as $id ) {
			if ( (int) $id > 0 ) {
				$used_ids[ (int) $id ] = true;
			}
		}

		// Widgets (block, image, gallery, text and custom HTML widgets).
		foreach ( array( 'widget_block', 'widget_media_image', 'widget_media_gallery', 'widget_text', 'widget_custom_html' ) as $option ) {
			$value = get_option( $option );

			if ( ! empty( $value ) ) {
				$this->collect_references( wp_json_encode( $value ), $used_ids, $used_stems );
			}
		}

		// Post content of everything that can show an image: posts, pages,
		// products, block templates and template parts, reusable blocks,
		// global styles. Batched by ID; bails out on the deadline.
		$statuses = "'publish','private','draft','future','pending'";
		$last_id  = PHP_INT_MAX;
		$scanned  = 0;
		$complete = false;

		while ( $scanned < self::ORPHAN_POST_LIMIT ) {
			if ( $this->past_deadline( $context ) ) {
				return array();
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_content FROM {$wpdb->posts}
					WHERE ID < %d
					AND post_type NOT IN ( 'attachment', 'revision', 'nav_menu_item', 'customize_changeset', 'oembed_cache' )
					AND post_status IN ( {$statuses} )
					AND post_content <> ''
					ORDER BY ID DESC
					LIMIT 200",
					$last_id
				),
				ARRAY_A
			);

			if ( empty( $rows ) ) {
				$complete = true;
				break;
			}

			foreach ( $rows as $row ) {
				$last_id = (int) $row['ID'];
				$this->collect_references( (string) $row['post_content'], $used_ids, $used_stems );
			}

			$scanned += count( $rows );
		}

		if ( ! $complete ) {
			return array();
		}

		// Builder data stored in post meta (Elementor JSON, Beaver Builder).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$builder_meta = $wpdb->get_col(
			"SELECT meta_value FROM {$wpdb->postmeta}
			WHERE meta_key IN ( '_elementor_data', '_fl_builder_data' ) AND meta_value <> ''
			LIMIT 5000"
		);

		foreach ( (array) $builder_meta as $value ) {
			$this->collect_references( (string) $value, $used_ids, $used_stems );
		}

		// File stems of the candidates, to match content that references the
		// file URL (any size variant) instead of the attachment ID.
		$files = array();

		foreach ( array_chunk( $candidate_ids, 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND post_id IN ( {$placeholders} )",
					$chunk
				),
				ARRAY_A
			);

			foreach ( (array) $rows as $row ) {
				$files[ (int) $row['post_id'] ] = (string) $row['meta_value'];
			}
		}

		$orphans = array();

		foreach ( $candidate_ids as $id ) {
			if ( isset( $used_ids[ $id ] ) ) {
				continue;
			}

			$file = isset( $files[ $id ] ) ? $files[ $id ] : '';
			$stem = '' !== $file ? $this->file_stem( $file ) : '';

			if ( '' !== $stem && isset( $used_stems[ strtolower( $stem ) ] ) ) {
				continue;
			}

			$orphans[ $id ] = $file;
		}

		if ( count( $orphans ) < self::ORPHAN_MIN_COUNT ) {
			return array();
		}

		$items = array();

		foreach ( array_slice( $orphans, 0, 50, true ) as $id => $file ) {
			$items[] = array(
				'label' => '' !== $file ? $file : '#' . $id,
				'url'   => admin_url( 'upload.php?item=' . $id ),
			);
		}

		return array(
			$this->create_issue(
				'orphaned_attachments',
				home_url( '/' ),
				array(
					'count'     => count( $orphans ),
					'threshold' => self::ORPHAN_MIN_COUNT,
					'capped'    => count( $candidate_ids ) >= self::ORPHAN_CANDIDATE_LIMIT,
					'items'     => $items,
					'message'   => sprintf(
						/* translators: %d: number of media files */
						__( '%d unattached images were found that nothing on the site appears to use.', 'technical-site-auditor' ),
						count( $orphans )
					),
				)
			),
		);
	}

	/**
	 * Collect attachment IDs and upload file stems referenced in a string.
	 *
	 * Recognises wp-image-123 classes, block attributes ("id":123,
	 * "mediaId", "imageId"), [gallery ids="1,2"], and uploads URLs (any size
	 * variant, JSON-escaped slashes included).
	 *
	 * @param string $text       Content to search.
	 * @param array  $used_ids   Map of ID => true (by reference).
	 * @param array  $used_stems Map of lower-case stem => true (by reference).
	 * @return void
	 */
	private function collect_references( $text, &$used_ids, &$used_stems ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return;
		}

		$text = str_replace( '\\/', '/', $text );

		if ( preg_match_all( '/wp-image-(\d+)/', $text, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$used_ids[ (int) $id ] = true;
			}
		}

		if ( preg_match_all( '/"(?:id|mediaId|imageId|attachment_id)"\s*:\s*"?(\d+)/', $text, $matches ) ) {
			foreach ( $matches[1] as $id ) {
				$used_ids[ (int) $id ] = true;
			}
		}

		if ( preg_match_all( '/\bids\s*=\s*["\']?([\d,\s]+)/', $text, $matches ) ) {
			foreach ( $matches[1] as $list ) {
				foreach ( explode( ',', $list ) as $id ) {
					if ( (int) $id > 0 ) {
						$used_ids[ (int) $id ] = true;
					}
				}
			}
		}

		if ( preg_match_all( '#/uploads/([^"\'\s?)<>]+?\.(?:jpe?g|png|gif|webp|avif|bmp|tiff?))#i', $text, $matches ) ) {
			foreach ( $matches[1] as $path ) {
				$used_stems[ strtolower( $this->file_stem( $path ) ) ] = true;
			}
		}
	}

	/**
	 * Upload path without extension, size suffix (-300x200) or -scaled,
	 * relative to the uploads folder (for multisite, sites/N/ is dropped).
	 *
	 * @param string $path File path relative to uploads.
	 * @return string Stem.
	 */
	private function file_stem( $path ) {
		$path = preg_replace( '#^sites/\d+/#', '', ltrim( (string) $path, '/' ) );
		$path = preg_replace( '/\.[a-z0-9]+$/i', '', $path );
		$path = preg_replace( '/-\d+x\d+$/', '', $path );
		$path = preg_replace( '/-(?:scaled|rotated)$/', '', $path );

		return (string) $path;
	}

	/**
	 * Check for unused image sizes.
	 *
	 * @param array $context Site-wide context (unused).
	 * @return array Issues found.
	 */
	private function check_unused_image_sizes( $context ) {
		if ( ! function_exists( 'wp_get_registered_image_subsizes' ) ) {
			return array();
		}

		$sizes         = wp_get_registered_image_subsizes();
		$default_sizes = array( 'thumbnail', 'medium', 'medium_large', 'large', '1536x1536', '2048x2048' );
		$custom_sizes  = array_diff( array_keys( $sizes ), $default_sizes );

		if ( count( $custom_sizes ) <= 10 ) {
			return array();
		}

		$items = array();

		foreach ( array_slice( array_values( $custom_sizes ), 0, 50 ) as $name ) {
			$size    = $sizes[ $name ];
			$items[] = array(
				'label' => sprintf(
					/* translators: 1: image size name, 2: width, 3: height, 4: " (cropped)" or "". */
					__( '%1$s: %2$d × %3$d%4$s', 'technical-site-auditor' ),
					$name,
					isset( $size['width'] ) ? (int) $size['width'] : 0,
					isset( $size['height'] ) ? (int) $size['height'] : 0,
					! empty( $size['crop'] ) ? __( ' (cropped)', 'technical-site-auditor' ) : ''
				),
				'url'   => '',
			);
		}

		return array(
			$this->create_issue(
				'unused_image_sizes',
				home_url( '/' ),
				array(
					'count'  => count( $custom_sizes ),
					'sizes'  => array_slice( array_values( $custom_sizes ), 0, 10 ),
					'items'  => $items,
					'impact' => __( 'Each upload creates a file for every registered size.', 'technical-site-auditor' ),
				)
			),
		);
	}

	/**
	 * Check if alt text appears to be a filename.
	 *
	 * @param string $alt Alt text.
	 * @param string $src Image source URL.
	 * @return bool True if alt looks like filename.
	 */
	private function is_filename_alt( $alt, $src ) {
		$alt = trim( $alt );

		// Alt containing a file extension is machine-generated.
		if ( preg_match( '/\.(jpe?g|png|gif|webp|avif|bmp|tiff?|svg)$/i', $alt ) ) {
			return true;
		}

		// Machine-generated patterns (camera prefixes, screenshots, numbers).
		$machine_patterns = array(
			'/^img[-_ ]?\d+$/i',        // img_1234, IMG-1234.
			'/^image[-_ ]?\d+$/i',      // image-001.
			'/^photo[-_ ]?\d+$/i',      // photo_12.
			'/^picture[-_ ]?\d+$/i',    // picture-3.
			'/^dsc[a-z]?[-_ ]?\d+$/i',  // dsc0001, dscn1234.
			'/^dcim[-_ ]?\d+$/i',       // dcim_0001.
			'/^pxl[-_ ]?\d+/i',         // pxl_20240101 (Pixel phones).
			'/^gopr[o]?[-_ ]?\d+$/i',   // gopr0001.
			'/^screen[-_ ]?shot[-_ ]?(?:\d|at\b|from\b)/i', // screenshot-2024-01-01, not "Screenshot of the form".
			'/^capture[-_ ]?\d*$/i',    // capture, capture-2.
			'/^untitled[-_ ]?\d*$/i',   // untitled-1.
			'/^[\d\s._-]+$/',           // Numeric-only (dates, counters).
		);

		foreach ( $machine_patterns as $pattern ) {
			if ( preg_match( $pattern, $alt ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Truncate URL for display - keeps important parts visible.
	 *
	 * Shows: /wp-content/plugins/plugin-name/...filename.ext
	 *
	 * @param string $url URL to truncate.
	 * @return string Truncated URL.
	 */
	private function truncate_url( $url ) {
		// Extract path from full URL.
		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			$path = $url;
		}

		// If short enough, return as-is.
		if ( strlen( $path ) <= 80 ) {
			return $path;
		}

		// Get filename.
		$filename = basename( $path );
		$dir      = dirname( $path );

		// Try to show plugin/theme name context.
		if ( preg_match( '#/wp-content/(plugins|themes)/([^/]+)/#', $path, $matches ) ) {
			$type = $matches[1];
			$name = $matches[2];
			return "/wp-content/{$type}/{$name}/.../{$filename}";
		}

		// For uploads, show year/month.
		if ( preg_match( '#/wp-content/uploads/(\d{4}/\d{2})/#', $path, $matches ) ) {
			return "/wp-content/uploads/{$matches[1]}/.../{$filename}";
		}

		// Default: show start of dir + filename.
		$dir_parts = explode( '/', trim( $dir, '/' ) );
		if ( count( $dir_parts ) > 3 ) {
			$shortened_dir = '/' . implode( '/', array_slice( $dir_parts, 0, 3 ) ) . '/...';
		} else {
			$shortened_dir = $dir;
		}

		return $shortened_dir . '/' . $filename;
	}
}
