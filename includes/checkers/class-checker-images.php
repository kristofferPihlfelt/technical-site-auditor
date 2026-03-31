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
		return array(
			'missing_alt'          => array(
				'title'       => __( 'Image missing alt text', 'technical-site-auditor' ),
				'description' => __( 'Images should have alt attributes for accessibility and SEO.', 'technical-site-auditor' ),
				'why_matters' => __( 'Screen reader users hear "image" with no description, making your site inaccessible. Google uses alt text to understand image content for Image Search rankings. Missing alt is also an accessibility law violation in many countries.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit each image in Media Library and add descriptive alt text. Describe what the image shows, not "image of..." Keep it under 125 characters. For decorative images, use empty alt="" (not missing alt).', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'alt_is_filename'      => array(
				'title'       => __( 'Alt text is filename', 'technical-site-auditor' ),
				'description' => __( 'Image alt text appears to be just the filename instead of descriptive text.', 'technical-site-auditor' ),
				'why_matters' => __( 'Alt text like "IMG_2847.jpg" or "photo-1" provides zero value for SEO or accessibility. Screen readers will read the filename character by character, which is confusing and unhelpful.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Replace the filename with descriptive text explaining what the image shows. Example: Change "DSC0012.jpg" to "Red 2024 Tesla Model 3 parked in driveway". Be specific and descriptive.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'alt_too_long'         => array(
				'title'       => __( 'Alt text too long', 'technical-site-auditor' ),
				'description' => __( 'Alt text is longer than recommended. Keep it concise.', 'technical-site-auditor' ),
				'why_matters' => __( 'Alt text over 125 characters gets truncated by screen readers, cutting off important information. Long alt text can also look spammy to search engines if stuffed with keywords.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Shorten the alt text to under 125 characters. Focus on the most important details. Remove unnecessary words like "image of" or "picture showing". Be descriptive but concise.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_dimensions'   => array(
				'title'       => __( 'Image missing width/height', 'technical-site-auditor' ),
				'description' => __( 'Images without explicit dimensions can cause layout shift (CLS).', 'technical-site-auditor' ),
				'why_matters' => __( 'When images load without width/height, the page jumps around as images push content down. This hurts your Core Web Vitals (CLS score), frustrates users, and can lower Google rankings.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add width and height attributes to img tags in your theme/content. WordPress adds these automatically for Media Library images. For external images, add attributes manually. Use CSS aspect-ratio as a modern alternative.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'large_image'          => array(
				'title'       => __( 'Large image file', 'technical-site-auditor' ),
				'description' => __( 'Image file is larger than recommended for web performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'Large images (over 200KB) slow down page loading significantly, especially on mobile. Each extra second of load time can reduce conversions by 7%. Google penalizes slow sites in rankings.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Compress images using TinyPNG, Squoosh, or an optimization plugin (Imagify, ShortPixel). Convert to WebP format for 25-35% smaller files. Resize images to the maximum display size needed.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'missing_lazy_loading' => array(
				'title'       => __( 'Image missing lazy loading', 'technical-site-auditor' ),
				'description' => __( 'Non-critical images should have loading="lazy" for performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without lazy loading, all images load immediately, even those far below the fold. This wastes bandwidth, slows initial page load, and delays the Largest Contentful Paint (LCP).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress 5.5+ adds lazy loading automatically. If missing, check if a plugin is stripping it. Add loading="lazy" to img tags in custom code. Note: Do NOT lazy load above-the-fold images.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_srcset'       => array(
				'title'       => __( 'Image missing srcset', 'technical-site-auditor' ),
				'description' => __( 'Large images should have srcset for responsive sizing.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without srcset, mobile users download desktop-sized images they don\'t need, wasting bandwidth. A 1200px image on a 400px phone screen loads 3x more data than necessary.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress automatically generates srcset for Media Library images. If missing, ensure image sizes are being created (Settings → Media) and your theme supports responsive images. External images need manual srcset.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'dev',
			),
			'no_webp_support'      => array(
				'title'       => __( 'No WebP images detected', 'technical-site-auditor' ),
				'description' => __( 'WebP format reduces image size by 25-35% compared to JPEG/PNG.', 'technical-site-auditor' ),
				'why_matters' => __( 'WebP images are 25-35% smaller than JPEG/PNG with same quality. Using older formats means your pages load slower than competitors using WebP. All modern browsers support WebP.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install an image optimization plugin (Imagify, ShortPixel, EWWW) that converts to WebP automatically. Or enable WebP in WordPress 5.8+ by adding WebP support in your theme. Re-upload existing images after setup.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'oversized_images'     => array(
				'title'       => __( 'Oversized images in content', 'technical-site-auditor' ),
				'description' => __( 'Images larger than needed for their display size waste bandwidth.', 'technical-site-auditor' ),
				'why_matters' => __( 'Uploading a 3000px image when it displays at 600px wastes 5x the bandwidth. This dramatically slows page load, hurts mobile users on limited data plans, and worsens Core Web Vitals.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Resize images before uploading to 2x the display size max (for retina). A 600px displayed image should be max 1200px wide. Use WordPress image sizes or regenerate thumbnails after resizing.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'missing_fetchpriority' => array(
				'title'       => __( 'LCP image missing fetchpriority', 'technical-site-auditor' ),
				'description' => __( 'Hero/LCP images should have fetchpriority="high" for faster loading.', 'technical-site-auditor' ),
				'why_matters' => __( 'The Largest Contentful Paint (LCP) image is critical for Core Web Vitals. Without fetchpriority="high", the browser may deprioritize it, delaying your LCP score and hurting rankings.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add fetchpriority="high" to your hero/banner image in your theme template. In WordPress 6.3+, this is automatic for the first image. For older versions, edit your theme\'s header or hero section template.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'hero_lazy_loaded'     => array(
				'title'       => __( 'Hero image has lazy loading', 'technical-site-auditor' ),
				'description' => __( 'Above-the-fold images should NOT have loading="lazy" as it delays LCP.', 'technical-site-auditor' ),
				'why_matters' => __( 'Lazy loading your hero image is counterproductive - it delays the most important visual element until after other content loads. This dramatically hurts your LCP Core Web Vital score.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Remove loading="lazy" from above-the-fold images. In WordPress 6.3+, use wp_img_tag_add_loading_optimization_attrs filter to skip lazy loading for the hero. Add loading="eager" explicitly to override.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'orphaned_attachments' => array(
				'title'       => __( 'Orphaned media attachments', 'technical-site-auditor' ),
				'description' => __( 'Media files not used in any content, wasting storage space.', 'technical-site-auditor' ),
				'why_matters' => __( 'Unused media files waste server storage and make your Media Library cluttered. Large sites can accumulate gigabytes of orphaned images, increasing backup sizes and hosting costs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use a plugin like Media Cleaner to identify unused media. Review the list carefully before deleting (some images may be used in CSS or page builders). Always backup before bulk deletion.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'unused_image_sizes'   => array(
				'title'       => __( 'Unused image sizes registered', 'technical-site-auditor' ),
				'description' => __( 'Plugins/themes register image sizes that create files but are never used.', 'technical-site-auditor' ),
				'why_matters' => __( 'Each registered image size creates a new file for every uploaded image. With 10+ unused sizes, uploading one 1MB image creates 10MB+ of files you never use, wasting storage.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Review registered sizes with a plugin like "Stop Generating Unnecessary Thumbnails". Disable sizes you don\'t use. After changes, use "Regenerate Thumbnails" to clean up existing images.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'no_image_optimization' => array(
				'title'       => __( 'No image optimization plugin', 'technical-site-auditor' ),
				'description' => __( 'Consider using an image optimization plugin for automatic compression.', 'technical-site-auditor' ),
				'why_matters' => __( 'Manual image optimization is tedious and often forgotten. Without an optimization plugin, most uploaded images are 2-5x larger than necessary, significantly slowing your site.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install an image optimization plugin: Imagify (easy, paid), ShortPixel (great quality), EWWW (privacy-focused), or Smush (free option). Configure for automatic optimization on upload and WebP conversion.', 'technical-site-auditor' ),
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
		$xpath  = $context['xpath'];
		$url    = $context['url'];

		// Thresholds.
		$max_alt_length   = $this->threshold( 'max_alt_length', 125 );
		$max_image_size_kb = $this->threshold( 'max_image_size_kb', 200 );

		// Get all images.
		$images = $xpath->query( '//img' );

		$missing_alt_count    = 0;
		$missing_alt_images   = array();
		$missing_dim_count    = 0;
		$missing_dim_images   = array();
		$missing_lazy_count   = 0;
		$missing_lazy_images  = array();
		$missing_srcset_count = 0;
		$missing_srcset_images = array();

		// Track above-the-fold images (first 3).
		$image_index = 0;

		foreach ( $images as $img ) {
			$src    = $img->getAttribute( 'src' );
			$srcset = $img->getAttribute( 'srcset' );
			$alt    = $img->getAttribute( 'alt' );
			$width  = $img->getAttribute( 'width' );
			$height = $img->getAttribute( 'height' );
			$loading = $img->getAttribute( 'loading' );

			// Skip images without src.
			if ( empty( $src ) ) {
				continue;
			}

			// Skip data URIs and SVG.
			if ( strpos( $src, 'data:' ) === 0 || strpos( $src, '.svg' ) !== false ) {
				continue;
			}

			// Skip 1x1 tracking pixels.
			if ( '1' === $width || '1' === $height ) {
				continue;
			}

			++$image_index;

			// Check 1: Missing alt.
			if ( ! $img->hasAttribute( 'alt' ) ) {
				++$missing_alt_count;
				if ( count( $missing_alt_images ) < 5 ) {
					$missing_alt_images[] = $this->truncate_url( $src );
				}
			} elseif ( ! empty( $alt ) ) {
				// Check 2: Alt is filename.
				if ( $this->is_filename_alt( $alt, $src ) ) {
					$issues[] = $this->create_issue(
						'alt_is_filename',
						$url,
						array(
							'src' => $this->truncate_url( $src ),
							'alt' => $alt,
						)
					);
				}

				// Check 3: Alt too long.
				if ( mb_strlen( $alt ) > $max_alt_length ) {
					$issues[] = $this->create_issue(
						'alt_too_long',
						$url,
						array(
							'src'    => $this->truncate_url( $src ),
							'length' => mb_strlen( $alt ),
							'max'    => $max_alt_length,
						)
					);
				}
			}

			// Check 4: Missing dimensions (causes CLS).
			$has_dimensions = ( ! empty( $width ) && ! empty( $height ) );

			// Check inline styles for dimensions.
			if ( ! $has_dimensions ) {
				$style = $img->getAttribute( 'style' );
				if ( preg_match( '/width\s*:/', $style ) && preg_match( '/height\s*:/', $style ) ) {
					$has_dimensions = true;
				}
			}

			if ( ! $has_dimensions ) {
				++$missing_dim_count;
				if ( count( $missing_dim_images ) < 5 ) {
					$missing_dim_images[] = $this->truncate_url( $src );
				}
			}

			// Check 5: Missing lazy loading (skip first 3 images).
			if ( $image_index > 3 && empty( $loading ) ) {
				++$missing_lazy_count;
				if ( count( $missing_lazy_images ) < 5 ) {
					$missing_lazy_images[] = $this->truncate_url( $src );
				}
			}

			// Check 6: Missing srcset for large images.
			if ( empty( $srcset ) ) {
				// Only check if image is large (width > 300 or no width specified).
				$img_width = absint( $width );
				if ( $img_width > 300 || empty( $width ) ) {
					++$missing_srcset_count;
					if ( count( $missing_srcset_images ) < 5 ) {
						$missing_srcset_images[] = $this->truncate_url( $src );
					}
				}
			}
		}

		// Create summary issues.
		if ( $missing_alt_count > 0 ) {
			$issues[] = $this->create_issue(
				'missing_alt',
				$url,
				array(
					'count'  => $missing_alt_count,
					'images' => $missing_alt_images,
				)
			);
		}

		if ( $missing_dim_count > 0 ) {
			$issues[] = $this->create_issue(
				'missing_dimensions',
				$url,
				array(
					'count'  => $missing_dim_count,
					'images' => $missing_dim_images,
				)
			);
		}

		if ( $missing_lazy_count > 3 ) { // Only report if more than 3 images are missing lazy loading.
			$issues[] = $this->create_issue(
				'missing_lazy_loading',
				$url,
				array(
					'count'  => $missing_lazy_count,
					'images' => $missing_lazy_images,
				)
			);
		}

		if ( $missing_srcset_count > 5 ) { // Only report if many images.
			$issues[] = $this->create_issue(
				'missing_srcset',
				$url,
				array(
					'count'  => $missing_srcset_count,
					'images' => $missing_srcset_images,
				)
			);
		}

		// Check for WebP usage.
		$has_webp        = false;
		$total_images    = 0;
		$non_webp_images = array();

		foreach ( $images as $img ) {
			$src = $img->getAttribute( 'src' );
			if ( empty( $src ) || strpos( $src, 'data:' ) === 0 ) {
				continue;
			}

			$total_images++;

			if ( preg_match( '/\.webp/i', $src ) ) {
				$has_webp = true;
			} else {
				if ( count( $non_webp_images ) < 5 ) {
					$non_webp_images[] = $this->truncate_url( $src );
				}
			}
		}

		if ( $total_images > 5 && ! $has_webp ) {
			$issues[] = $this->create_issue(
				'no_webp_support',
				$url,
				array(
					'total_images' => $total_images,
					'images'       => $non_webp_images,
				)
			);
		}

		// Check first image for LCP optimization (fetchpriority and eager loading).
		if ( $images->length > 0 ) {
			$first_img = $images->item( 0 );
			if ( $first_img ) {
				$first_src     = $first_img->getAttribute( 'src' );
				$fetchpriority = $first_img->getAttribute( 'fetchpriority' );
				$loading       = $first_img->getAttribute( 'loading' );

				// Skip small images and data URIs.
				$width = absint( $first_img->getAttribute( 'width' ) );
				if ( ! empty( $first_src ) && strpos( $first_src, 'data:' ) !== 0 && ( $width > 100 || empty( $width ) ) ) {
					// Check fetchpriority.
					if ( 'high' !== $fetchpriority ) {
						$issues[] = $this->create_issue(
							'missing_fetchpriority',
							$url,
							array(
								'image'   => $this->truncate_url( $first_src ),
								'current' => $fetchpriority ?: __( 'not set', 'technical-site-auditor' ),
							)
						);
					}

					// Check if hero has lazy loading (bad for LCP).
					if ( 'lazy' === $loading ) {
						$issues[] = $this->create_issue(
							'hero_lazy_loaded',
							$url,
							array(
								'image' => $this->truncate_url( $first_src ),
							)
						);
					}
				}
			}
		}

		return $issues;
	}

	/**
	 * Run site-wide image checks.
	 *
	 * Called once per scan for checks that don't need per-URL analysis.
	 *
	 * @return array Array of issues.
	 */
	public function check_site_wide() {
		$issues = array();

		// Check for orphaned attachments.
		$issues = array_merge( $issues, $this->check_orphaned_attachments() );

		// Check for unused image sizes.
		$issues = array_merge( $issues, $this->check_unused_image_sizes() );

		// Check for image optimization plugin.
		$issues = array_merge( $issues, $this->check_image_optimization_plugin() );

		return $issues;
	}

	/**
	 * Check for orphaned media attachments.
	 *
	 * @return array Issues found.
	 */
	private function check_orphaned_attachments() {
		$issues = array();
		global $wpdb;

		// This is a simplified check - real orphan detection is complex.
		// We look for attachments not set as featured image and not in content.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orphan_count = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} p
			WHERE p.post_type = 'attachment'
			AND p.post_mime_type LIKE 'image/%'
			AND p.post_parent = 0
			AND p.ID NOT IN (
				SELECT meta_value FROM {$wpdb->postmeta}
				WHERE meta_key = '_thumbnail_id'
			)"
		);

		$threshold = 100; // Only report if significant.

		if ( $orphan_count > $threshold ) {
			$issues[] = $this->create_issue(
				'orphaned_attachments',
				home_url(),
				array(
					'count'     => (int) $orphan_count,
					'threshold' => $threshold,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for unused image sizes.
	 *
	 * @return array Issues found.
	 */
	private function check_unused_image_sizes() {
		$issues = array();

		// Get all registered image sizes.
		$sizes          = wp_get_registered_image_subsizes();
		$default_sizes  = array( 'thumbnail', 'medium', 'medium_large', 'large', '1536x1536', '2048x2048' );
		$custom_sizes   = array_diff( array_keys( $sizes ), $default_sizes );

		// If many custom sizes, flag for review.
		if ( count( $custom_sizes ) > 10 ) {
			$issues[] = $this->create_issue(
				'unused_image_sizes',
				home_url(),
				array(
					'count'  => count( $custom_sizes ),
					'sizes'  => array_slice( $custom_sizes, 0, 10 ),
					'impact' => __( 'Each upload creates files for all registered sizes', 'technical-site-auditor' ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for image optimization plugin.
	 *
	 * @return array Issues found.
	 */
	private function check_image_optimization_plugin() {
		$issues = array();

		$optimization_plugins = array(
			'imagify/imagify.php',
			'shortpixel-image-optimiser/wp-shortpixel.php',
			'wp-smushit/wp-smush.php',
			'ewww-image-optimizer/ewww-image-optimizer.php',
			'optimole-wp/optimole-wp.php',
			'tiny-compress-images/tiny-compress-images.php',
			'kraken-image-optimizer/kraken.php',
		);

		$active_plugins = get_option( 'active_plugins', array() );
		$has_optimizer  = false;

		foreach ( $optimization_plugins as $plugin ) {
			if ( in_array( $plugin, $active_plugins, true ) ) {
				$has_optimizer = true;
				break;
			}
		}

		// Also check for WP built-in WebP support (WP 5.8+).
		if ( function_exists( 'wp_image_editor_supports' ) ) {
			if ( wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
				$has_optimizer = true; // Has basic WebP support at least.
			}
		}

		if ( ! $has_optimizer ) {
			$issues[] = $this->create_issue(
				'no_image_optimization',
				home_url(),
				array(
					'recommendation' => __( 'Consider Imagify, ShortPixel, or Smush for automatic optimization', 'technical-site-auditor' ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check if alt text appears to be a filename.
	 *
	 * @param string $alt Alt text.
	 * @param string $src Image source URL.
	 * @return bool True if alt looks like filename.
	 */
	private function is_filename_alt( $alt, $src ) {
		// Get filename from src.
		$filename = basename( wp_parse_url( $src, PHP_URL_PATH ) );
		$filename_no_ext = pathinfo( $filename, PATHINFO_FILENAME );

		// Clean up filename (remove hyphens, underscores, numbers).
		$clean_filename = preg_replace( '/[-_\d]+/', ' ', $filename_no_ext );
		$clean_filename = trim( strtolower( $clean_filename ) );

		// Clean up alt.
		$clean_alt = preg_replace( '/[-_\d]+/', ' ', $alt );
		$clean_alt = trim( strtolower( $clean_alt ) );

		// Check for patterns.
		$patterns = array(
			// Exact filename match.
			strtolower( $filename ),
			strtolower( $filename_no_ext ),
			// Common filename patterns.
			'/^img[-_]?\d*$/i',
			'/^image[-_]?\d*$/i',
			'/^photo[-_]?\d*$/i',
			'/^picture[-_]?\d*$/i',
			'/^dsc[-_]?\d+$/i',
			'/^img_\d+$/i',
			'/^screenshot[-_]?\d*$/i',
		);

		if ( strtolower( $alt ) === strtolower( $filename ) ||
			strtolower( $alt ) === strtolower( $filename_no_ext ) ) {
			return true;
		}

		// Check similarity.
		similar_text( $clean_alt, $clean_filename, $percent );
		if ( $percent > 80 ) {
			return true;
		}

		// Check patterns.
		foreach ( $patterns as $pattern ) {
			if ( strpos( $pattern, '/' ) === 0 ) {
				if ( preg_match( $pattern, $alt ) ) {
					return true;
				}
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
