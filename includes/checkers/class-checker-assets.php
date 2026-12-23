<?php
/**
 * Assets Checker.
 *
 * Checks for CSS and JavaScript optimization issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Assets class.
 *
 * Checks CSS and JavaScript issues (per-URL).
 */
class WTSA_Checker_Assets extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'assets';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'CSS & JavaScript', 'technical-site-auditor' );
	}

	/**
	 * XPath predicate that excludes markup the browser never renders as part
	 * of the page: <noscript> fallbacks (parsed as elements by libxml),
	 * <template> contents and anything inside inline SVG.
	 */
	const RENDERED = 'not(ancestor::noscript) and not(ancestor::template) and not(ancestor::svg)';

	/**
	 * Script handles the defer fixer never touches (mirrors
	 * class-fixer-defer-scripts.php). They are not counted as render-blocking,
	 * so the issue only lists scripts the fix can actually defer.
	 *
	 * @var string[]
	 */
	private static $defer_excluded_handles = array( 'jquery', 'jquery-core', 'jquery-migrate' );

	/**
	 * Default file-count threshold (3.3). WTSA_Core::maybe_upgrade() migrates
	 * the pre-3.3 stored defaults (10 CSS / 15 JS), so the stored value can be
	 * trusted here.
	 */
	const DEFAULT_MAX_FILES = 25;

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'render_blocking_css'   => array(
				'title'       => __( 'Render-blocking CSS', 'technical-site-auditor' ),
				'description' => __( 'Several stylesheets in the page head must download before the browser can show anything.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The details list the stylesheets; the path (/plugins/name/ or /themes/name/) tells you who loads each one. 1) Remove what the page does not need: switch off unused plugin features, or stop a plugin\'s stylesheet on pages that do not use it - with wp_dequeue_style() in a wp_enqueue_scripts callback, or with an asset manager such as Asset CleanUp or Perfmatters. 2) Use your performance plugin\'s critical-CSS option (WP Rocket, LiteSpeed Cache, FlyingPress and similar), which inlines the above-the-fold CSS and loads the rest without blocking. 3) Give stylesheets that only apply to print or other media a matching media attribute (for example media="print"). Block themes already load core block styles only for blocks on the page, so concentrate on plugin and theme stylesheets. Check the page visually after each change: deferring the wrong stylesheet causes a flash of unstyled content.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'render_blocking_js'    => array(
				'title'       => __( 'Render-blocking JavaScript', 'technical-site-auditor' ),
				'description' => __( 'Scripts in the page head without defer or async stop the browser from building the page until they have downloaded and run. jQuery and jQuery Migrate are not counted, because many plugins print inline code that needs them immediately.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) For scripts your own theme or plugin enqueues, use the loading strategy WordPress has supported since 6.3: wp_enqueue_script( $handle, $src, $deps, $ver, array( \'strategy\' => \'defer\', \'in_footer\' => true ) ), or wp_script_add_data( $handle, \'strategy\', \'defer\' ) for a script that is already registered. WordPress then keeps dependent inline scripts in the right order. 2) For scripts added by other plugins, use the "defer JavaScript" option of your performance plugin and exclude any script that breaks. 3) Scripts that must run before the page renders (consent banners, A/B testing, some payment and captcha scripts) are better left as they are. After each change, test menus, forms, sliders, the cart and the checkout with the browser console open.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'defer_render_blocking_js',
				'collapse'    => true,
			),
			'too_many_css_files'    => array(
				'title'       => __( 'Many CSS files', 'technical-site-auditor' ),
				'description' => __( 'The page loads an unusually large number of stylesheets. Each plugin often adds its own stylesheet to every page, so this usually means CSS is loaded on pages that never use it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Over HTTP/2 and HTTP/3 the number of files matters far less than the amount of unused CSS, so do not spend time combining files. Instead: 1) open the page source, list the stylesheets and note which plugin each comes from; 2) for plugins whose features are not on this page (forms, sliders, galleries, shop widgets), stop their stylesheet on pages that do not need it - many plugins have a "load assets only where used" setting, otherwise use an asset manager such as Asset CleanUp or Perfmatters, or wp_dequeue_style() in your child theme; 3) deactivate plugins you no longer use.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'too_many_js_files'     => array(
				'title'       => __( 'Many JavaScript files', 'technical-site-auditor' ),
				'description' => __( 'The page loads an unusually large number of external scripts. Plugins often load their scripts on every page, even where their feature is not used.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Over HTTP/2 and HTTP/3 the number of files matters far less than the amount of JavaScript that has to be parsed and run, so do not spend time combining files. Instead: 1) open the page source and note which plugin each script belongs to; 2) stop scripts on pages that do not use them - a contact form plugin only needs its script on the contact page - via the plugin\'s own "load only where used" setting, an asset manager such as Asset CleanUp or Perfmatters, or wp_dequeue_script() in your child theme; 3) remove plugins whose features you no longer use; 4) check marketing and chat widgets, which often load several scripts each.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'large_inline_css'      => array(
				'title'       => __( 'Large inline CSS', 'technical-site-auditor' ),
				'description' => __( 'The page contains a lot of CSS in <style> blocks. Inline CSS is downloaded again with every page and cannot be cached on its own.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find the largest <style> blocks in the page source (their id usually names the plugin or theme). 1) Page builders: write CSS to files instead of inline - Elementor: Elementor → Settings → Performance (Advanced in older versions) → CSS Print Method → External File; Divi: Divi → Theme Options → Builder → Advanced → Static CSS File Generation. 2) Block themes print the theme.json styles inline (id="global-styles-inline-css"); that is normal, but trim unused custom font sizes, colours and per-block styles from theme.json or Appearance → Editor → Styles if it is very large. 3) Custom CSS in Appearance → Customize → Additional CSS or the Site Editor is also inline - move large amounts of it into a child-theme stylesheet.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
				// The size and the <style> ids differ per page on a page builder
				// site; the fact (over the limit) is the template's.
				'collapse_keys' => array( 'max_kb' ),
			),
			'page_html_large'       => array(
				'title'       => __( 'Page HTML is large', 'technical-site-auditor' ),
				'description' => __( 'The HTML document is larger than recommended (over 500 KB).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'View the page source and look for what takes the space: large <style> or <script> blocks, inline SVG, base64 images (data:image/...), JSON data blobs and repeated hidden layouts. 1) Page builders: output CSS to files instead of inline (Elementor: Settings → Performance → CSS Print Method → External File; Divi: Theme Options → Builder → Advanced → Static CSS File Generation), and remove hidden duplicate desktop/mobile sections. 2) Replace base64 images and large inline SVG sprites with image files. 3) On long archive or shop pages, show fewer items per page (Settings → Reading → Blog pages show at most; for WooCommerce, Appearance → Customize → WooCommerce → Product Catalog, or the Product Collection block settings in a block theme). 4) Split very long pages.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'cache_busting_missing' => array(
				'title'       => __( 'Assets cached for a long time with no version in the URL', 'technical-site-auditor' ),
				'description' => __( 'CSS/JS files are sent with a far-future cache lifetime but their URLs never change, so returning visitors keep the old files after an update. The lifetime is measured on one file per file type and taken to apply to the rest.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep a version fingerprint in every asset URL. 1) Do not enable any "remove query strings from static resources" option - it does not measurably speed up a modern site and it breaks cache invalidation. 2) Pass a version to wp_enqueue_style()/wp_enqueue_script() as the $ver argument - your theme or plugin version, or filemtime() of the file, so it changes whenever the file does. 3) A hashed filename counts too: if your build writes style.a1b2c3.css or app.1a2b3c4d.js, no query string is needed. 4) Until the URLs change, ask affected visitors to hard-refresh (Ctrl/Cmd+Shift+R), or shorten the cache lifetime for CSS and JS on the server or CDN.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
				// A fact about the site's asset URLs and cache headers, not about
				// the page; the file counts differ per page.
				'collapse_keys' => array( 'cache_seconds' ),
			),
			'page_html_too_large'   => array(
				'title'       => __( 'Page HTML is too large', 'technical-site-auditor' ),
				'description' => __( 'The HTML document size is excessive (over 1 MB), often because CSS, scripts or images are embedded in the page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'View the page source and find what takes the space - usually inline CSS from a page builder, base64 images (data:image/...), inline SVG, large JSON blobs or very long listings. 1) Divi: Divi → Theme Options → Builder → Advanced → enable Static CSS File Generation. 2) Elementor: Elementor → Settings → Performance (Advanced in older versions) → CSS Print Method → External File. 3) Replace base64 images and inline SVG sprites with image files. 4) Show fewer posts or products per page and split very long pages. 5) Remove unused builder sections, including hidden mobile/desktop duplicates.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'mixed_content'         => array(
				'title'       => __( 'Mixed content on an HTTPS page', 'technical-site-auditor' ),
				'description' => __( 'This page is served over HTTPS but loads scripts, stylesheets, frames, images or media over plain http://. Browsers block insecure scripts, stylesheets and frames outright, and upgrade or drop insecure images and media. Only resources the browser actually loads are counted: <noscript> fallbacks and ordinary links are not.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The details list the http:// addresses. 1) Make sure WordPress itself uses HTTPS: under Settings → General both the WordPress Address and the Site Address must start with https://. 2) For addresses of this site stored in posts, pages, widgets and settings, run a search-and-replace of http://your-domain with https://your-domain using a plugin that understands serialized data (Better Search Replace, Search & Replace) or WP-CLI (wp search-replace), after taking a database backup. 3) Addresses that are still there afterwards come from theme or plugin settings (logo, header or background images, custom CSS, tracking or chat snippets) or are hard-coded in a theme or plugin: update them in those settings, or ask the developer to use https:// or protocol-relative URLs. 4) Third-party resources: change the address to https:// - almost every provider supports it - or remove the resource if it does not. 5) A CDN or caching plugin may keep its own copy of old URLs: update its origin/CDN URL setting and clear its cache. Re-scan the page afterwards; the browser console also lists every blocked resource.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_mixed_content_db',
				'collapse'    => true,
			),
		);
	}

	/**
	 * Run asset checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$url    = $context['url'];

		// Page size: the real size as downloaded (A1: html_size_actual is
		// recorded before the scanner cuts the body at 2 MB), so a 4 MB page
		// is reported as 4 MB and not as "2 MB".
		if ( isset( $context['html_size_actual'] ) && (int) $context['html_size_actual'] > 0 ) {
			$html_size = (int) $context['html_size_actual'];
		} elseif ( isset( $context['html_size'] ) ) {
			$html_size = (int) $context['html_size'];
		} else {
			$html_size = isset( $context['html'] ) ? strlen( (string) $context['html'] ) : 0;
		}

		$truncated = ! empty( $context['html_truncated'] );

		if ( $html_size > 1024 * 1024 ) {
			$size_kb  = round( $html_size / 1024 );
			$size_mb  = round( $html_size / ( 1024 * 1024 ), 1 );
			$details  = array(
				'size_bytes' => $html_size,
				'size_kb'    => $size_kb,
				'size_mb'    => $size_mb,
				'message'    => sprintf(
					/* translators: 1: size in MB, 2: size in KB. */
					__( 'HTML size: %1$s MB (%2$s KB)', 'technical-site-auditor' ),
					$size_mb,
					number_format_i18n( $size_kb )
				),
			);

			if ( $truncated ) {
				$details['note'] = __( 'Only the first 2 MB of this page were analysed; the other checks on this page may have missed elements further down.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( 'page_html_too_large', $url, $details );
		} elseif ( $html_size > 500 * 1024 ) {
			$size_kb  = round( $html_size / 1024 );
			$issues[] = $this->create_issue(
				'page_html_large',
				$url,
				array(
					'size_bytes' => $html_size,
					'size_kb'    => $size_kb,
					'message'    => sprintf(
						/* translators: %s: size in KB. */
						__( 'HTML size: %s KB', 'technical-site-auditor' ),
						number_format_i18n( $size_kb )
					),
				)
			);
		}

		// Skip DOM-based checks if xpath is not available.
		$xpath = isset( $context['xpath'] ) ? $context['xpath'] : null;
		if ( ! $xpath ) {
			return $issues;
		}

		$rendered = self::RENDERED;

		// Check 1: Count CSS files (noscript fallbacks and templates excluded,
		// so a stylesheet loaded async with a <noscript> copy counts once).
		$css_files = $xpath->query( '//link[contains(concat(" ", normalize-space(translate(@rel, "STYLESHEET", "stylesheet")), " "), " stylesheet ") and ' . $rendered . ']' );
		$max_css   = $this->file_count_threshold( 'max_css_files' );

		if ( $css_files && $css_files->length > $max_css ) {
			$issues[] = $this->create_issue(
				'too_many_css_files',
				$url,
				array(
					'count' => $css_files->length,
					'max'   => $max_css,
					'items' => $this->node_items( $css_files, 'href' ),
				)
			);
		}

		// Check 2: Count JS files that the browser actually executes.
		$executable_js = array();
		$js_nodes      = $xpath->query( '//script[@src and ' . $rendered . ']' );

		if ( $js_nodes ) {
			foreach ( $js_nodes as $script ) {
				if ( $this->is_executable_script( $script ) ) {
					$executable_js[] = $script;
				}
			}
		}

		$max_js = $this->file_count_threshold( 'max_js_files' );

		if ( count( $executable_js ) > $max_js ) {
			$issues[] = $this->create_issue(
				'too_many_js_files',
				$url,
				array(
					'count' => count( $executable_js ),
					'max'   => $max_js,
					'items' => $this->node_items( $executable_js, 'src' ),
				)
			);
		}

		// Check 3: Render-blocking CSS (in head, applies to screen).
		$blocking_css = $xpath->query( '//head//link[contains(concat(" ", normalize-space(@rel), " "), " stylesheet ") and (not(@media) or @media="" or @media="all" or @media="screen") and not(@disabled) and ' . $rendered . ']' );
		$max_blocking = $this->threshold( 'max_render_blocking_css', 5 );

		if ( $blocking_css && $blocking_css->length > $max_blocking ) {
			$issues[] = $this->create_issue(
				'render_blocking_css',
				$url,
				array(
					'count' => $blocking_css->length,
					'items' => $this->node_items( $blocking_css, 'href' ),
				)
			);
		}

		// Check 4: Render-blocking JS - executable classic scripts in <head>
		// without defer/async, excluding the jQuery handles the defer fixer
		// deliberately leaves alone (counting them produced an Auto-Fix that
		// changed nothing).
		$blocking_js   = array();
		$fixer_skipped = 0;
		$head_scripts  = $xpath->query( '//head//script[@src and not(@defer) and not(@async) and ' . $rendered . ']' );

		if ( $head_scripts ) {
			foreach ( $head_scripts as $script ) {
				if ( ! $this->is_executable_script( $script ) || 'module' === $this->script_type( $script ) ) {
					continue;
				}

				if ( $this->is_defer_excluded( $script ) ) {
					continue;
				}

				$blocking_js[] = $script;

				$src = strtolower( $script->getAttribute( 'src' ) );
				if ( false !== strpos( $src, 'recaptcha' ) || false !== strpos( $src, 'stripe' ) ) {
					++$fixer_skipped;
				}
			}
		}

		if ( ! empty( $blocking_js ) ) {
			$details = array(
				'count' => count( $blocking_js ),
				'items' => $this->node_items( $blocking_js, 'src' ),
			);

			// The defer fixer never touches captcha/payment scripts. When
			// those are all that is left, the fix cannot help.
			if ( $fixer_skipped === count( $blocking_js ) ) {
				$details['fix_type'] = 'guided';
				$details['note']     = __( 'The remaining scripts are captcha or payment scripts, which the defer fix deliberately leaves alone. Defer them only if the provider documents that it is supported.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( 'render_blocking_js', $url, $details );
		}

		// Check 5: Inline CSS size (styles inside noscript/template/svg are
		// not applied to the page and are not counted).
		$inline_styles = $xpath->query( '//style[' . $rendered . ']' );
		$total_inline  = 0;
		$largest       = array();

		if ( $inline_styles ) {
			foreach ( $inline_styles as $style ) {
				$size          = strlen( $style->textContent );
				$total_inline += $size;

				$id = $style->getAttribute( 'id' );
				if ( '' !== $id ) {
					$largest[ $id ] = $size;
				}
			}
		}

		$max_inline = (float) $this->threshold( 'max_inline_css_kb', 100 ) * 1024;

		if ( $total_inline > $max_inline ) {
			arsort( $largest );
			$items = array();

			foreach ( array_slice( $largest, 0, 10, true ) as $id => $size ) {
				$items[] = array(
					/* translators: 1: style element id, 2: size in KB. */
					'label' => sprintf( __( '<style id="%1$s">: %2$s KB', 'technical-site-auditor' ), $id, round( $size / 1024, 1 ) ),
					'url'   => '',
				);
			}

			$issues[] = $this->create_issue(
				'large_inline_css',
				$url,
				array(
					'size_kb' => round( $total_inline / 1024, 1 ),
					'max_kb'  => $max_inline / 1024,
					'items'   => $items,
				)
			);
		}

		// Check 6: mixed content - only on a page that was really delivered
		// over HTTPS (the final URL after redirects, not is_ssl()).
		$mixed_issue = $this->check_mixed_content( $xpath, $url, $context );

		if ( $mixed_issue ) {
			$issues[] = $mixed_issue;
		}

		// Check 7: far-future caching combined with unversioned asset URLs.
		$cache_busting_issue = $this->check_cache_busting( $xpath, $url );

		if ( $cache_busting_issue ) {
			$issues[] = $cache_busting_issue;
		}

		// Note: Google Fonts preconnect and font-display checks are owned by
		// the Fonts checker (WTSA_Checker_Fonts) to avoid duplicate issues.

		return $issues;
	}

	/**
	 * File-count threshold with a sane floor.
	 *
	 * @param string $key Threshold key.
	 * @return int Threshold.
	 */
	private function file_count_threshold( $key ) {
		$value = (int) $this->threshold( $key, self::DEFAULT_MAX_FILES );

		return $value > 0 ? $value : self::DEFAULT_MAX_FILES;
	}

	/**
	 * Lower-cased script type, '' for a classic script without a type.
	 *
	 * @param DOMElement $script Script element.
	 * @return string Type.
	 */
	private function script_type( $script ) {
		$type = strtolower( trim( $script->getAttribute( 'type' ) ) );
		$type = trim( (string) preg_replace( '/;.*$/', '', $type ) );

		return $type;
	}

	/**
	 * Whether the browser executes this script element.
	 *
	 * text/plain (consent managers park scripts like this), templates, JSON
	 * and nomodule fallbacks are never executed by a current browser.
	 *
	 * @param DOMElement $script Script element.
	 * @return bool True when it executes.
	 */
	private function is_executable_script( $script ) {
		if ( $script->hasAttribute( 'nomodule' ) ) {
			return false;
		}

		$type = $this->script_type( $script );

		$executable = array( '', 'text/javascript', 'application/javascript', 'application/x-javascript', 'text/ecmascript', 'application/ecmascript', 'module' );

		return in_array( $type, $executable, true );
	}

	/**
	 * Whether the defer fixer excludes this script (jQuery handles and the
	 * user's own exclusion list from wtsa_defer_scripts_exclude).
	 *
	 * WordPress prints enqueued scripts with id="{handle}-js".
	 *
	 * @param DOMElement $script Script element.
	 * @return bool True when excluded.
	 */
	private function is_defer_excluded( $script ) {
		$handles = self::$defer_excluded_handles;
		$user    = get_option( 'wtsa_defer_scripts_exclude', '' );

		if ( is_string( $user ) && '' !== trim( $user ) ) {
			$handles = array_merge( $handles, array_filter( array_map( 'trim', explode( ',', $user ) ) ) );
		}

		$id = $script->getAttribute( 'id' );

		if ( '' !== $id && '-js' === substr( $id, -3 ) && in_array( substr( $id, 0, -3 ), $handles, true ) ) {
			return true;
		}

		$path = strtolower( (string) wp_parse_url( $script->getAttribute( 'src' ), PHP_URL_PATH ) );

		return (bool) preg_match( '#/jquery(?:\.min)?\.js$|/jquery-migrate(?:\.min)?\.js$#', $path );
	}

	/**
	 * Turn asset elements into the generic 'items' list (label + url).
	 *
	 * @param iterable $nodes     DOMNodeList or array of elements.
	 * @param string   $attribute Attribute holding the URL.
	 * @param int      $limit     Maximum items.
	 * @return array List of array( 'label' => string, 'url' => string ).
	 */
	private function node_items( $nodes, $attribute, $limit = 50 ) {
		$items = array();

		foreach ( $nodes as $node ) {
			if ( count( $items ) >= $limit ) {
				break;
			}

			$value = trim( $node->getAttribute( $attribute ) );

			if ( '' === $value ) {
				continue;
			}

			$items[] = array(
				'label' => $this->truncate_url( $value ),
				'url'   => preg_match( '#^(https?:)?//#i', $value ) ? $value : '',
			);
		}

		return $items;
	}

	/**
	 * Report http:// resources loaded by an https:// page.
	 *
	 * Counted: <script src>, <link rel="stylesheet" href>, <img src/srcset>,
	 * <iframe src>, <video>/<audio>/<source> src (and <source srcset> inside
	 * <picture>), and url(...) in style attributes and <style> blocks.
	 * Markup the browser never loads (<noscript>, <template>, inline SVG) is
	 * skipped, and so are ordinary links: navigating to an http:// page is
	 * not mixed content.
	 *
	 * Severity is raised to critical when a script, stylesheet or frame is
	 * among them, because browsers block those outright (active mixed
	 * content); images and media are passive and only produce a warning.
	 *
	 * The fix (fix_mixed_content_db) rewrites this site's own http:// address
	 * in the database. When none of the URLs are on this site, or when the
	 * site address itself is still http://, the issue is downgraded to guided.
	 *
	 * @param DOMXPath $xpath   XPath instance for the page.
	 * @param string   $url     Page URL.
	 * @param array    $context Page context.
	 * @return array|null Issue array, or null when there is nothing to report.
	 */
	private function check_mixed_content( $xpath, $url, $context ) {
		$final_url = ( isset( $context['final_url'] ) && '' !== (string) $context['final_url'] ) ? (string) $context['final_url'] : $url;

		if ( 'https' !== strtolower( (string) wp_parse_url( $final_url, PHP_URL_SCHEME ) ) ) {
			return null;
		}

		$rendered = self::RENDERED;
		$found    = array();
		$blocking = false;

		$collect = function ( $value, $is_blocking ) use ( &$found, &$blocking ) {
			$value = trim( html_entity_decode( (string) $value, ENT_QUOTES ) );

			if ( 0 !== stripos( $value, 'http://' ) ) {
				return;
			}

			if ( ! isset( $found[ $value ] ) ) {
				$found[ $value ] = true;
			}

			if ( $is_blocking ) {
				$blocking = true;
			}
		};

		$srcset_urls = function ( $srcset ) {
			$urls = array();

			foreach ( preg_split( '/,\s+/', trim( (string) $srcset ) ) as $candidate ) {
				$parts = preg_split( '/\s+/', trim( $candidate ) );

				if ( ! empty( $parts[0] ) ) {
					$urls[] = $parts[0];
				}
			}

			return $urls;
		};

		// Active content: blocked by every current browser.
		foreach ( $xpath->query( '//script[@src and ' . $rendered . ']' ) as $node ) {
			if ( $this->is_executable_script( $node ) ) {
				$collect( $node->getAttribute( 'src' ), true );
			}
		}

		foreach ( $xpath->query( '//link[@href and contains(concat(" ", normalize-space(translate(@rel, "STYLESHEET", "stylesheet")), " "), " stylesheet ") and ' . $rendered . ']' ) as $node ) {
			$collect( $node->getAttribute( 'href' ), true );
		}

		foreach ( $xpath->query( '//iframe[@src and ' . $rendered . ']' ) as $node ) {
			$collect( $node->getAttribute( 'src' ), true );
		}

		// Passive content: upgraded or dropped by the browser.
		foreach ( $xpath->query( '//img[' . $rendered . '] | //source[' . $rendered . ']' ) as $node ) {
			if ( $node->hasAttribute( 'src' ) ) {
				$collect( $node->getAttribute( 'src' ), false );
			}

			if ( $node->hasAttribute( 'srcset' ) ) {
				foreach ( $srcset_urls( $node->getAttribute( 'srcset' ) ) as $candidate ) {
					$collect( $candidate, false );
				}
			}
		}

		foreach ( $xpath->query( '//video[@src and ' . $rendered . '] | //audio[@src and ' . $rendered . ']' ) as $node ) {
			$collect( $node->getAttribute( 'src' ), false );
		}

		$css_sources = array();

		foreach ( $xpath->query( '//*[@style and ' . $rendered . ']' ) as $node ) {
			$css_sources[] = $node->getAttribute( 'style' );
		}

		foreach ( $xpath->query( '//style[' . $rendered . ']' ) as $node ) {
			$css_sources[] = $node->textContent;
		}

		foreach ( $css_sources as $css ) {
			if ( false === stripos( $css, 'http://' ) ) {
				continue;
			}

			if ( preg_match_all( '~url\(\s*([\'"]?)(http://[^\'")\s]+)\1\s*\)~i', $css, $matches ) ) {
				foreach ( $matches[2] as $candidate ) {
					$collect( $candidate, false );
				}
			}
		}

		if ( empty( $found ) ) {
			return null;
		}

		$urls  = array_keys( $found );
		$items = array();

		foreach ( array_slice( $urls, 0, 50 ) as $mixed ) {
			$items[] = array(
				'label' => $mixed,
				'url'   => '',
			);
		}

		$details = array(
			'count' => count( $urls ),
			'items' => $items,
		);

		if ( $blocking ) {
			$details['severity'] = 'critical';
		}

		// Can the database fix help? It rewrites the http:// form of this
		// site's own address, and only once that address is https://.
		$home     = home_url();
		$own_http = preg_replace( '#^https://#i', 'http://', $home );

		if ( 'https' !== strtolower( (string) wp_parse_url( $home, PHP_URL_SCHEME ) ) ) {
			$details['fix_type'] = 'guided';
			$details['note']     = __( 'The site address under Settings → General is still http://, so WordPress itself prints http:// addresses. Change the WordPress Address and Site Address to https:// first.', 'technical-site-auditor' );
		} else {
			$own_pattern = '~^' . preg_quote( $own_http, '~' ) . '(?![A-Za-z0-9_\-]|\.[A-Za-z0-9])~i';
			$own         = 0;

			foreach ( $urls as $mixed ) {
				if ( preg_match( $own_pattern, $mixed ) ) {
					++$own;
				}
			}

			if ( 0 === $own ) {
				$details['fix_type'] = 'guided';
				$details['note']     = __( 'All of these addresses belong to other sites, so they have to be changed where they are set (theme, plugin or embed settings) or with the provider.', 'technical-site-auditor' );
			}
		}

		return $this->create_issue( 'mixed_content', $url, $details );
	}

	/**
	 * Check for far-future caching without cache busting.
	 *
	 * Two conditions have to hold at the same time before this says anything:
	 *
	 *   1. the site's own CSS/JS URLs carry no version fingerprint - neither a
	 *      ?ver= (or equivalent) query string nor a hash in the filename, and
	 *   2. the server really does hand those files a far-future cache lifetime
	 *      (measured with a HEAD request, not guessed from the .htaccess).
	 *
	 * Either one alone is fine. A long cache lifetime is exactly what you want
	 * when the URL changes on every release, and an unversioned URL is
	 * harmless when the file is only cached for a few minutes. Together they
	 * mean a visitor keeps a stale stylesheet until the cache expires - the
	 * failure the removed "remove query strings" fix used to cause.
	 *
	 * @param DOMXPath $xpath XPath instance for the page.
	 * @param string   $url   Page URL.
	 * @return array|null Issue array, or null when there is nothing to report.
	 */
	private function check_cache_busting( $xpath, $url ) {
		$candidates = array();

		foreach ( $xpath->query( '//link[@rel="stylesheet"][@href]' ) as $link ) {
			$candidates[] = $link->getAttribute( 'href' );
		}

		foreach ( $xpath->query( '//script[@src]' ) as $script ) {
			$candidates[] = $script->getAttribute( 'src' );
		}

		$seen     = array();
		$total    = 0;
		$unbusted = array();

		foreach ( $candidates as $candidate ) {
			$absolute = $this->normalize_url( $candidate, $url );

			if ( '' === $absolute || isset( $seen[ $absolute ] ) ) {
				continue;
			}

			$seen[ $absolute ] = true;

			// Only this site's own files: a CDN or third-party script is not
			// something the site owner can re-version from WordPress.
			if ( ! $this->is_internal_url( $absolute ) ) {
				continue;
			}

			$path = (string) wp_parse_url( $absolute, PHP_URL_PATH );

			// Only real .css/.js files. A PHP endpoint that emits CSS is not
			// served by the static-file caching rules this check is about.
			if ( ! preg_match( '/\.(?:css|js)$/i', $path ) ) {
				continue;
			}

			++$total;

			if ( ! $this->has_cache_busting( $absolute ) ) {
				$unbusted[] = $absolute;
			}
		}

		if ( empty( $unbusted ) ) {
			return null;
		}

		// Condition 2. Cache lifetime can differ per file type, so CSS and JS
		// are probed separately; each probe happens at most once per request.
		$threshold    = (int) $this->threshold( 'min_far_future_cache_seconds', WEEK_IN_SECONDS );
		$by_extension = array();

		foreach ( $unbusted as $asset ) {
			$extension = strtolower( (string) pathinfo( (string) wp_parse_url( $asset, PHP_URL_PATH ), PATHINFO_EXTENSION ) );

			$by_extension[ $extension ][] = $asset;
		}

		$affected = array();
		$lifetime = 0;
		$probed   = array();

		foreach ( $by_extension as $extension => $assets ) {
			// One file per extension is probed and its lifetime is taken to
			// apply to the others with the same extension. That is what a
			// server-level Cache-Control rule normally does, but it is an
			// assumption, not a measurement - a per-directory rule or a CDN
			// that treats some files differently would break it. The issue
			// details say which file was actually asked.
			$seconds = $this->get_asset_cache_lifetime( $assets[0] );

			// -1 means the probe could not answer (request failed, no caching
			// headers at all). An unknown lifetime is never reported as a
			// far-future one.
			if ( $seconds < $threshold ) {
				continue;
			}

			$affected = array_merge( $affected, $assets );
			$lifetime = max( $lifetime, $seconds );
			$probed[] = array(
				'extension' => $extension,
				'url'       => $this->truncate_url( $assets[0] ),
				'files'     => count( $assets ),
			);
		}

		if ( empty( $affected ) ) {
			return null;
		}

		$samples = array();

		foreach ( array_slice( $affected, 0, 5 ) as $asset ) {
			$samples[] = $this->truncate_url( $asset );
		}

		$readable = human_time_diff( 0, $lifetime );

		return $this->create_issue(
			'cache_busting_missing',
			$url,
			array(
				'count'          => count( $affected ),
				'total'          => $total,
				'cache_seconds'  => $lifetime,
				'cache_lifetime' => $readable,
				'assets'         => $samples,
				'probed'         => $probed,
				'message'        => sprintf(
					/* translators: 1: number of asset files, 2: total number of asset files, 3: human readable cache lifetime */
					__( '%1$d of %2$d CSS/JS files have no version in their URL, but are cached for %3$s — visitors keep the old file that long after an update. A hashed filename (style.a1b2c3.css) counts as a version too.', 'technical-site-auditor' ),
					count( $affected ),
					$total,
					$readable
				),
				'note'           => sprintf(
					/* translators: 1: number of files whose headers were requested, 2: human readable cache lifetime */
					_n(
						'The cache lifetime was measured on %1$d file (one per file type) and assumed to apply to the rest, which is how a server-level Cache-Control rule normally works. If a directory or CDN rule gives some of the files listed a shorter lifetime than %2$s, those are unaffected.',
						'The cache lifetime was measured on %1$d files (one per file type) and assumed to apply to the rest, which is how a server-level Cache-Control rule normally works. If a directory or CDN rule gives some of the files listed a shorter lifetime than %2$s, those are unaffected.',
						count( $probed ),
						'technical-site-auditor'
					),
					count( $probed ),
					$readable
				),
			)
		);
	}

	/**
	 * Whether an asset URL carries something that busts the browser cache.
	 *
	 * Either a version in the query string (what wp_enqueue_style() and
	 * wp_enqueue_script() add as ?ver=) or a fingerprint in the filename
	 * (style.a1b2c3.css, app-1712345678.js) counts - both make the URL change
	 * when the file changes, which is all that matters.
	 *
	 * @param string $asset_url Absolute asset URL.
	 * @return bool True when the URL changes with the file.
	 */
	private function has_cache_busting( $asset_url ) {
		$query = wp_parse_url( $asset_url, PHP_URL_QUERY );

		if ( ! empty( $query ) ) {
			$args = array();
			parse_str( $query, $args );

			foreach ( $args as $key => $value ) {
				if ( ! is_scalar( $value ) || '' === (string) $value ) {
					continue;
				}

				// ?ver= is the WordPress default and is trusted on its own:
				// its value is whatever the enqueue call passed.
				if ( 'ver' === strtolower( (string) $key ) ) {
					return true;
				}

				if ( $this->looks_like_fingerprint( (string) $value ) ) {
					return true;
				}
			}
		}

		$name = basename( (string) wp_parse_url( $asset_url, PHP_URL_PATH ) );
		$name = preg_replace( '/\.(?:css|js)$/i', '', $name );
		$name = preg_replace( '/\.min$/i', '', $name );

		// A dotted version suffix: style-1.2.3.css, app.v2.0.js.
		if ( preg_match( '/[._-]v?\d+(?:\.\d+)+$/', $name ) ) {
			return true;
		}

		$tokens = preg_split( '/[._-]+/', $name );

		if ( empty( $tokens ) ) {
			return false;
		}

		return $this->looks_like_fingerprint( (string) end( $tokens ) );
	}

	/**
	 * Whether a string looks like a version or content fingerprint.
	 *
	 * Deliberately conservative: when in doubt this returns false, which at
	 * worst means the asset is counted as unversioned. The check only fires
	 * when the server also caches far into the future, so a false positive
	 * costs a look at the URL - never a broken site.
	 *
	 * @param string $value Candidate string.
	 * @return bool True when it looks like a version or hash.
	 */
	private function looks_like_fingerprint( $value ) {
		// A timestamp or build number: 1712345678, 20240115.
		if ( preg_match( '/^\d{6,}$/', $value ) ) {
			return true;
		}

		// A dotted version: 1.2, 6.4.3, v3.7.1-beta.
		if ( preg_match( '/^v?\d+(?:\.\d+)+/', $value ) ) {
			return true;
		}

		// A content hash: at least 6 characters, letters and digits mixed, so
		// ordinary filename words ("frontend", "bootstrap") are not mistaken
		// for a fingerprint.
		return strlen( $value ) >= 6
			&& (bool) preg_match( '/^[0-9a-z]+$/i', $value )
			&& (bool) preg_match( '/\d/', $value )
			&& (bool) preg_match( '/[a-z]/i', $value );
	}

	/**
	 * How long the server tells browsers to keep an asset, in seconds.
	 *
	 * Probes the real response with a HEAD request rather than reading the
	 * .htaccess, so a caching layer in front of the site (or a host that
	 * ignores .htaccess entirely) is measured as visitors experience it. The
	 * result is cached per file extension for the lifetime of the request, so
	 * a scan makes at most one probe for CSS and one for JS.
	 *
	 * @param string $asset_url Absolute asset URL.
	 * @return int Seconds, or -1 when the lifetime could not be determined.
	 */
	private function get_asset_cache_lifetime( $asset_url ) {
		static $cache = array();

		$extension = strtolower( (string) pathinfo( (string) wp_parse_url( $asset_url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );

		if ( array_key_exists( $extension, $cache ) ) {
			return $cache[ $extension ];
		}

		// Recorded as "unknown" up front so a fatal or timeout below can never
		// cause a second probe for the same extension.
		$cache[ $extension ] = -1;

		$response = wp_remote_head(
			$asset_url,
			array(
				'timeout'            => 10,
				'sslverify'          => false,
				'redirection'        => 2,
				'reject_unsafe_urls' => true,
				'user-agent'         => wtsa_get_option( 'user_agent', 'WTSA Bot/' . WTSA_VERSION ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return -1;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( $code < 200 || $code >= 300 ) {
			return -1;
		}

		$cache[ $extension ] = $this->parse_cache_lifetime( $response );

		return $cache[ $extension ];
	}

	/**
	 * Read the cache lifetime out of a response's headers.
	 *
	 * @param array $response wp_remote_* response.
	 * @return int Seconds, or -1 when no caching headers were sent.
	 */
	private function parse_cache_lifetime( $response ) {
		$cache_control = strtolower( $this->header_value( $response, 'cache-control' ) );

		if ( '' !== $cache_control ) {
			// no-store/no-cache force a revalidation on every request, so the
			// file is never served stale no matter what max-age says.
			if ( preg_match( '/\b(?:no-store|no-cache)\b/', $cache_control ) ) {
				return 0;
			}

			if ( preg_match( '/\bmax-age\s*=\s*"?(\d+)/', $cache_control, $matches ) ) {
				return (int) $matches[1];
			}
		}

		$expires = $this->header_value( $response, 'expires' );

		if ( '' === $expires ) {
			return -1;
		}

		$expires_at = strtotime( $expires );

		if ( ! $expires_at ) {
			// "Expires: 0" and other unparseable values mean "already stale".
			return 0;
		}

		// Measured against the response's own Date header, so a clock skew
		// between this server and the front end cannot invent a long lifetime.
		$date = $this->header_value( $response, 'date' );
		$now  = $date ? strtotime( $date ) : 0;

		if ( ! $now ) {
			$now = time();
		}

		return max( 0, $expires_at - $now );
	}

	/**
	 * Read a single response header as a string.
	 *
	 * wp_remote_retrieve_header() returns an array when the header was sent
	 * more than once, which a plain string cast would turn into "Array".
	 *
	 * @param array  $response wp_remote_* response.
	 * @param string $name     Header name.
	 * @return string Header value, or '' when absent.
	 */
	private function header_value( $response, $name ) {
		$value = wp_remote_retrieve_header( $response, $name );

		if ( is_array( $value ) ) {
			$value = implode( ', ', $value );
		}

		return trim( (string) $value );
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

		// Remove query string for cleaner display.
		$path = preg_replace( '/\?.*$/', '', $path );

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

		// For cache plugins, show cache folder name.
		if ( preg_match( '#/wp-content/(cache|wpo-cache)/([^/]+)/#', $path, $matches ) ) {
			$type = $matches[1];
			$name = $matches[2];
			return "/wp-content/{$type}/{$name}/.../{$filename}";
		}

		// Default: show last part of path.
		$dir_parts = explode( '/', trim( $dir, '/' ) );
		if ( count( $dir_parts ) > 3 ) {
			$shortened_dir = '/' . implode( '/', array_slice( $dir_parts, 0, 3 ) ) . '/...';
		} else {
			$shortened_dir = $dir;
		}

		return $shortened_dir . '/' . $filename;
	}
}
