<?php
/**
 * Issue Details class.
 *
 * Knowledge base: why each issue type matters and what fixing it changes.
 * The step-by-step instruction is not stored here: it is the owning checker
 * definition's how_to_fix (see wtsa_get_fix_guidance()).
 *
 * One entry per issue slug defined by a checker in includes/checkers/.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Issue_Details class.
 *
 * Knowledge base for issue explanations.
 */
class WTSA_Issue_Details {

	/**
	 * Get detailed information for an issue type.
	 *
	 * @param string $issue_type Issue type identifier.
	 * @return array Array with 'why', 'impact' and 'learn_more' (URL or '').
	 */
	public static function get( $issue_type ) {
		$details = self::get_all_details();

		if ( isset( $details[ $issue_type ] ) ) {
			return wp_parse_args( $details[ $issue_type ], array( 'learn_more' => '' ) );
		}

		// Generic details for an issue type without an entry.
		return array(
			'why'        => __( 'This issue may affect your site\'s performance, SEO, or user experience.', 'technical-site-auditor' ),
			'impact'     => __( 'Fixing this issue can improve your site\'s overall health.', 'technical-site-auditor' ),
			'learn_more' => '',
		);
	}

	/**
	 * Check if detailed info exists for an issue type.
	 *
	 * @param string $issue_type Issue type identifier.
	 * @return bool True if details exist.
	 */
	public static function has_details( $issue_type ) {
		$details = self::get_all_details();
		return isset( $details[ $issue_type ] );
	}

	/**
	 * Get all issue details, grouped by owning checker.
	 *
	 * @return array Associative array of issue_type => array( 'why', 'impact', optional 'learn_more' ).
	 */
	private static function get_all_details() {
		static $details = null;

		if ( null !== $details ) {
			return $details;
		}

		$details = array(
			// =================================================================
			// Performance (performance)
			// =================================================================

			'too_many_plugins' => array(
				'why'    => __( 'Every active plugin is code that loads on every request and must be kept updated. The count itself is not a fault - one heavy plugin can cost more than ten light ones - but a long list usually contains plugins nobody needs any more.', 'technical-site-auditor' ),
				'impact' => __( 'Fewer plugins means less code to load, fewer updates to apply and fewer places for conflicts and vulnerabilities. Measure the effect with a profiler such as Query Monitor rather than counting.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/plugin-basics/best-practices/',
			),

			'inactive_plugins' => array(
				'why'    => __( 'An inactive plugin does not run, but its files stay on the server and can still be requested directly, so a vulnerable file in it can in some cases still be exploited. Inactive plugins are also easy to forget when updating.', 'technical-site-auditor' ),
				'impact' => __( 'Deleting plugins you do not use removes that attack surface and keeps the plugin list honest. There is no speed gain - inactive plugins are not loaded.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'jquery_migrate_loaded' => array(
				'why'    => __( 'jQuery Migrate restores jQuery features that were removed years ago, so old code keeps working. Up-to-date themes and plugins do not need it, but WordPress still loads it whenever something depends on "jquery".', 'technical-site-auditor' ),
				'impact' => __( 'It is one more script to download and run before interactive code starts (roughly 5 KB compressed). Removing it is a small gain, and it breaks anything that still relies on removed jQuery features - check the console for JQMIGRATE warnings first.', 'technical-site-auditor' ),
				'learn_more' => 'https://jquery.com/upgrade-guide/3.0/',
			),

			'no_object_cache' => array(
				'why'    => __( 'WordPress caches options, posts and query results in memory, but without a persistent object cache (Redis, Memcached or a host-provided equivalent) that cache is thrown away at the end of every request, so the next request asks the database again.', 'technical-site-auditor' ),
				'impact' => __( 'A persistent object cache cuts database work on every uncached page view and in wp-admin, which matters most for logged-in users, WooCommerce carts and busy sites. Small sites served mostly from a page cache gain little. It needs server support, so it is usually enabled through the host.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/classes/wp_object_cache/',
			),

			'wp_cron_on_request' => array(
				'why'    => __( 'WP-Cron only starts when someone visits the site. On sites with little traffic, scheduled tasks therefore run late - and some tasks here are more than an hour overdue. The visit itself is not slowed down: WordPress starts cron in a separate, non-blocking request.', 'technical-site-auditor' ),
				'impact' => __( 'Late cron means scheduled posts publish late, backups and update checks run late, and e-mail digests or WooCommerce follow-ups are delayed. A real server cron job runs them on time regardless of traffic.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/cron/',
			),

			'duplicate_functionality' => array(
				'why'    => __( 'Two plugins of the same kind (two SEO plugins, two page caches, two firewalls, two asset optimizers) hook the same output and settings. They write duplicate meta tags or schema, cache each other\'s output or block each other\'s requests.', 'technical-site-auditor' ),
				'impact' => __( 'Duplicate tags confuse search engines, double caching causes stale or broken pages, and two firewalls make problems hard to diagnose. Keeping one plugin per job removes the conflict.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/plugin-basics/best-practices/',
			),

			'emoji_scripts_loaded' => array(
				'why'    => __( 'WordPress prints an inline emoji settings block and a small loader on every page. The loader checks whether the browser can draw emoji and only then fetches the emoji script and images. Every current browser can, so the work is almost always unnecessary.', 'technical-site-auditor' ),
				'impact' => __( 'The saving is small - a few kilobytes of inline script and, in rare cases, one request - but removing it has no visible effect: emoji still display, drawn by the browser.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_enqueue_emoji_styles/',
			),

			'oembed_enabled' => array(
				'why'    => __( 'WordPress adds oEmbed discovery links to posts and pages so other sites, chat apps and social tools can show your posts as embedded cards. They are only a pair of <link> tags; WordPress also uses oEmbed in the editor to embed YouTube, Vimeo and other services in your own posts.', 'technical-site-auditor' ),
				'impact' => __( 'Removing the discovery links stops others from embedding your posts as rich cards. The performance effect is negligible. Never disable the oEmbed REST route itself - the block editor needs it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_oembed_add_discovery_links/',
			),

			'dashicons_frontend' => array(
				'why'    => __( 'WordPress only loads the Dashicons icon font for logged-out visitors when a theme or plugin asks for it. Seeing it on the front end therefore means something on your site enqueues it - often because it actually displays Dashicons icons.', 'technical-site-auditor' ),
				'impact' => __( 'The stylesheet and font are about 40-50 KB. If the icons are really used, removing them breaks them; if they are not, the plugin or theme that loads them should be configured or asked to stop. Deregistering the style also removes every stylesheet that depends on it.', 'technical-site-auditor' ),
			),

			'block_editor_css_frontend' => array(
				'why'    => __( 'On WordPress before 6.9, classic themes load the complete block library stylesheet on every page, including pages with no blocks at all. WordPress 6.9 and later load block styles only for the blocks a page actually uses.', 'technical-site-auditor' ),
				'impact' => __( 'On pages built with the classic editor or a page builder the stylesheet is mostly unused CSS that delays rendering slightly. Updating WordPress, or enabling separate block assets, removes it without breaking block content.', 'technical-site-auditor' ),
			),

			'rsd_link_enabled' => array(
				'why'    => __( 'The RSD link advertises xmlrpc.php to desktop blogging clients. Almost no current software uses it; the WordPress apps do not need it.', 'technical-site-auditor' ),
				'impact' => __( 'Removing it is a tidy-up: a few bytes per page and one less pointer to XML-RPC. It does not disable XML-RPC, and it has no measurable speed effect.', 'technical-site-auditor' ),
			),

			'shortlink_enabled' => array(
				'why'    => __( 'WordPress prints <link rel="shortlink"> with the ?p=123 address on posts and pages, for URL-shortening services that hardly anyone uses any more.', 'technical-site-auditor' ),
				'impact' => __( 'Removing it saves a few bytes per page. The ?p=123 addresses keep working; nothing visible changes.', 'technical-site-auditor' ),
			),

			'feed_links_enabled' => array(
				'why'    => __( 'Feed discovery links let feed readers, podcast apps and browser extensions find your RSS feed from any page. They are useful on blogs, news sites and podcasts, and pointless on sites without a feed meant for readers.', 'technical-site-auditor' ),
				'impact' => __( 'The links are a few hundred bytes; removing them has no speed effect worth measuring. Removing them on a blog makes it harder for readers to subscribe. The /feed/ URL keeps working either way.', 'technical-site-auditor' ),
			),

			'global_styles_inline' => array(
				'why'    => __( 'WordPress generates the global styles block from theme.json and the Site Editor: colour, font-size and spacing presets plus block style variations. It is required for the page to look right. Normal sizes are 5-20 KB; above 40 KB the theme, a plugin or custom styles add far more presets or CSS than the page needs.', 'technical-site-auditor' ),
				'impact' => __( 'The block is part of every HTML response and cannot be cached separately, so an oversized block makes every page heavier. Removing it breaks the layout - shrink it instead by turning off unused presets.', 'technical-site-auditor' ),
			),

			'revisions_unlimited' => array(
				'why'    => __( 'Without a limit WordPress keeps every revision of every post and page; each revision is a full copy of the content in the posts table.', 'technical-site-auditor' ),
				'impact' => __( 'A database that grows without bound makes backups, migrations and some queries slower. Setting a limit also deletes the older revisions of a post the next time it is saved, and those cannot be recovered, so back up first if you rely on old versions.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#revision-limits',
			),

			'comment_reply_js_loaded' => array(
				'why'    => __( 'comment-reply.js only moves the reply form under the comment being answered. The homepage loads it although it has no comment form, so it is a script download and execution that does nothing there.', 'technical-site-auditor' ),
				'impact' => __( 'The script is small, so this is a tidy-up. Loading it conditionally - only on singular pages with open, threaded comments - is safe because it keeps working exactly where it is needed.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_dequeue_script/',
			),

			'self_pingbacks_enabled' => array(
				'why'    => __( 'With both pingback settings on, WordPress pings every page a new post links to - including pages on your own site - and records the result as a pingback comment on your own post.', 'technical-site-auditor' ),
				'impact' => __( 'Self-pingbacks clutter the comment queue with notices you already know about and add an outgoing request per internal link when publishing, which slows saving link-heavy posts. Stopping self-pings does not affect pingbacks from other sites.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/settings-discussion-screen/',
			),

			'attachment_pages_enabled' => array(
				'why'    => __( 'Every uploaded file gets its own public attachment page showing little more than the file. WordPress 6.4 and later turn these pages off on new installs; older sites keep them on until the wp_attachment_pages_enabled option is changed.', 'technical-site-auditor' ),
				'impact' => __( 'Attachment pages are thin URLs that can be crawled and indexed. With them off, attachment URLs redirect to the file itself; images in posts are not affected.', 'technical-site-auditor' ),
				'learn_more' => 'https://make.wordpress.org/core/2023/10/16/changes-to-attachment-pages/',
			),

			'speculative_loading_disabled' => array(
				'why'    => __( 'Since WordPress 6.8, pages for logged-out visitors include speculation rules that let supporting browsers prefetch a page when the visitor is about to click a link (conservative by default). Something on this site has removed them.', 'technical-site-auditor' ),
				'impact' => __( 'Prefetching makes the next page appear almost instantly in Chrome and Edge at very little server cost with the default conservative setting. Browsers without support ignore the rules, so restoring them carries little risk.', 'technical-site-auditor' ),
				'learn_more' => 'https://make.wordpress.org/core/2025/03/06/speculative-loading-in-6-8/',
			),

			'dom_too_large' => array(
				'why'    => __( 'The homepage contains an unusually large number of HTML elements. Every element has to be styled and laid out, and scripts that walk or change the page get slower as it grows. Common causes are duplicated mobile menus, sliders, deeply nested builder sections and long product grids.', 'technical-site-auditor' ),
				'impact' => __( 'A large DOM slows rendering and interaction, especially on phones, and shows up in Interaction to Next Paint (INP). Lighthouse warns above roughly 800 body elements and flags pages above about 1,400.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.chrome.com/docs/lighthouse/performance/dom-size',
			),

			// =================================================================
			// CSS & JavaScript (assets)
			// =================================================================

			'render_blocking_css' => array(
				'why'    => __( 'CSS files in the document head block page rendering until they\'re fully downloaded and parsed. Too many CSS files or large stylesheets delay the first paint.', 'technical-site-auditor' ),
				'impact' => __( 'Reducing render-blocking CSS improves First Contentful Paint (FCP) and Largest Contentful Paint (LCP). Users see content faster, reducing bounce rate.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/render-blocking-resources/',
			),

			'render_blocking_js' => array(
				'why'    => __( 'Classic scripts in the page head without defer or async stop the browser from parsing the rest of the HTML until each one has downloaded and run. jQuery and jQuery Migrate are not counted, because many plugins print inline code that needs them immediately.', 'technical-site-auditor' ),
				'impact' => __( 'Deferring scripts lets the page render sooner (better First Contentful Paint and Largest Contentful Paint) and reduces long tasks during load (Total Blocking Time / Interaction to Next Paint).', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/render-blocking-resources/',
			),

			'too_many_css_files' => array(
				'why'    => __( 'A long list of stylesheets usually means plugins load their CSS on every page, including pages that never use it. With HTTP/2 and HTTP/3 the number of requests matters little; the unused CSS the browser must download and apply before it can render is the real cost.', 'technical-site-auditor' ),
				'impact' => __( 'Loading only the CSS a page needs shortens the time before the first paint and reduces the work on low-end phones.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/render-blocking-resources/',
			),

			'too_many_js_files' => array(
				'why'    => __( 'Many separate scripts usually means plugins load their JavaScript site-wide. Every script has to be downloaded, parsed and executed, even where its feature is not on the page.', 'technical-site-auditor' ),
				'impact' => __( 'Less JavaScript means less main-thread work, so the page responds to taps and clicks sooner (Interaction to Next Paint) and uses less data.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/reduce-javascript-payloads-with-code-splitting/',
			),

			'large_inline_css' => array(
				'why'    => __( 'CSS in <style> blocks is part of the HTML, so it is downloaded again with every page view and cannot be cached on its own. Page builders and very large theme.json style sets are the usual sources.', 'technical-site-auditor' ),
				'impact' => __( 'Moving bulky inline CSS into cached files makes every HTML response smaller and repeat page views faster. A small amount of inline critical CSS is fine and can even help.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/extract-critical-css/',
			),

			'page_html_large' => array(
				'why'    => __( 'The HTML document for this page is over 500 KB on its own, before any images, stylesheets or scripts are counted. At that size the usual cause is a page builder inlining its CSS into the markup, or a single page carrying an unusually large amount of content. The scan reports the measured size so you can see how far past the mark it is.', 'technical-site-auditor' ),
				'impact' => __( 'A smaller HTML document arrives sooner and is parsed faster, which helps most on mobile devices and slow connections. It also gives the browser a head start on everything that follows, since nothing can render until the markup has been read.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/articles/optimize-lcp',
			),

			'cache_busting_missing' => array(
				'why'    => __( 'This page loads CSS or JavaScript files from your own site whose URLs carry no version marker - no ?ver= query string and no fingerprint in the filename such as style.a1b2c3.css - while the server sends them with a long cache lifetime. A browser that already has such a file will not ask for it again until the lifetime expires, so editing the file changes nothing for returning visitors.', 'technical-site-auditor' ),
				'impact' => __( 'With a version in every asset URL, an edited stylesheet or script reaches visitors on their next page view, and you can keep long cache lifetimes without serving a stale mix of old and new files. The lifetime is measured on one file per file type and assumed to apply to the others, which is true on a normally configured server.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_enqueue_script/',
			),

			'page_html_too_large' => array(
				'why'    => __( 'The HTML document for this page is over 1 MB on its own. At this size the markup itself - not the images or scripts - is the bottleneck: the browser has to download and parse a megabyte of text before it can show anything. Page builders that inline their entire stylesheet into every page are the usual cause.', 'technical-site-auditor' ),
				'impact' => __( 'Bringing the document back to a normal size shortens the wait before anything appears on screen and cuts the bandwidth every visitor pays for, on every page view. This is the single biggest win available on a page this heavy.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/articles/optimize-lcp',
			),

			'mixed_content' => array(
				'why'    => __( 'A page delivered over HTTPS that pulls in resources over plain http:// is "mixed content": those requests travel unencrypted and can be read or altered on the way. Browsers therefore block insecure scripts, stylesheets and frames outright, and either upgrade insecure images and media to https:// or drop them when that fails. The padlock is downgraded or removed.', 'technical-site-auditor' ),
				'impact' => __( 'With every resource on https:// the page looks and works as designed - no missing styling, broken menus, sliders, forms or embeds because a blocked file never loaded - and visitors see a secure connection without warnings. Leftover http:// addresses of the site itself usually date from before the switch to HTTPS and live in the database.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/Security/Mixed_content',
			),

			// =================================================================
			// Images (images)
			// =================================================================

			'missing_alt' => array(
				'why'    => __( 'Screen readers announce an image without an alt attribute by its file name or as "image", and search engines have no text to understand it. Decorative images need an empty alt (alt="") so they are skipped.', 'technical-site-auditor' ),
				'impact' => __( 'Good alt text makes the content usable for blind and low-vision visitors (WCAG 1.1.1) and helps the image appear in image search.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/',
			),

			'alt_is_filename' => array(
				'why'    => __( 'Alt text such as "IMG_1234.jpg" or "DSC0001" is read aloud by screen readers but says nothing about the image. It usually comes from an import, a plugin or a template, not from WordPress itself.', 'technical-site-auditor' ),
				'impact' => __( 'A real description gives screen reader users the information sighted visitors get, and gives search engines meaningful text.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/',
			),

			'alt_too_long' => array(
				'why'    => __( 'Screen readers read the whole alt text and users cannot skim it, so a long description is tedious - and long keyword-filled alt text looks like spam to search engines. About one sentence (roughly 125 characters) is a common guideline, not a technical limit.', 'technical-site-auditor' ),
				'impact' => __( 'Concise alt text is quicker to listen to; detailed explanations of charts or diagrams belong in visible text or a caption.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/',
			),

			'missing_dimensions' => array(
				'why'    => __( 'Images without explicit width/height attributes cause layout shift (CLS) as the browser doesn\'t know how much space to reserve.', 'technical-site-auditor' ),
				'impact' => __( 'Layout shift hurts Core Web Vitals (CLS) and provides a poor user experience as content jumps around.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/cls/',
			),

			'missing_lazy_loading' => array(
				'why'    => __( 'Images below the fold should load lazily to improve initial page load time.', 'technical-site-auditor' ),
				'impact' => __( 'Loading all images immediately wastes bandwidth and slows down initial render, especially on image-heavy pages.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lazy-loading-images/',
			),

			'missing_srcset' => array(
				'why'    => __( 'Without srcset every device downloads the same large file. WordPress adds srcset automatically for Media Library images output through blocks or wp_get_attachment_image(); missing srcset usually means hand-written <img> tags or external images.', 'technical-site-auditor' ),
				'impact' => __( 'Responsive images let phones download a smaller version, saving data and speeding up the Largest Contentful Paint on mobile.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/serve-responsive-images/',
			),

			'no_webp_support' => array(
				'why'    => __( 'Recent uploads are JPEG or PNG, WordPress is not saving new uploads in a modern format, and no WebP/AVIF delivery was found on the home page. WebP and AVIF files are usually considerably smaller than JPEG/PNG at the same visual quality, and every current browser supports WebP.', 'technical-site-auditor' ),
				'impact' => __( 'Smaller images load faster - especially the large hero image that often decides Largest Contentful Paint - and use less bandwidth. Converting new uploads does not change existing images until they are regenerated.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/serve-images-webp/',
			),

			'missing_fetchpriority' => array(
				'why'    => __( 'The first large image outside the site header is likely the Largest Contentful Paint element, and no image on the page has fetchpriority="high". WordPress 6.3+ adds the attribute itself for images it outputs, so this usually points at a theme, slider or builder that prints its own image. The detection is a heuristic.', 'technical-site-auditor' ),
				'impact' => __( 'Marking the LCP image high priority lets the browser start downloading it before less important resources, which often improves Largest Contentful Paint noticeably.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/priority-hints/',
			),

			'hero_lazy_loaded' => array(
				'why'    => __( 'The first large image outside the site header (with known dimensions) is lazy-loaded. Lazy loading makes the browser wait until layout is known before requesting the image, which delays the image most likely to be the Largest Contentful Paint. The detection is a heuristic; confirm the LCP element in PageSpeed Insights.', 'technical-site-auditor' ),
				'impact' => __( 'Loading the main above-the-fold image eagerly (ideally with fetchpriority="high") usually improves Largest Contentful Paint directly.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lcp-lazy-loading/',
			),

			'conflicting_image_priority' => array(
				'why'    => __( 'The page sends contradictory hints: several images marked high priority, an image that is both lazy-loaded and high priority, or an image preload for a file the page does not show. Such conflicts usually come from two plugins (performance, SEO, image optimiser, page builder) each adding their own hint.', 'technical-site-auditor' ),
				'impact' => __( 'When everything is high priority nothing is: the real LCP image competes for bandwidth. One clear hint for one image gives the browser a correct order.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/articles/fetch-priority',
			),

			'orphaned_attachments' => array(
				'why'    => __( 'These images are not attached to any post and are not used as a featured image, product or category image, logo, site icon, header image or placeholder, and they are not referenced in post content, templates, reusable blocks, widgets or Elementor/Beaver Builder data. Images used only in CSS, theme options or other plugins\' settings cannot be detected, so treat the list as candidates.', 'technical-site-auditor' ),
				'impact' => __( 'Removing media that is really unused frees disk space, shrinks backups and makes the Media Library easier to work with. Deleting an attachment deletes its files too, so back up first.', 'technical-site-auditor' ),
			),

			'unused_image_sizes' => array(
				'why'    => __( 'WordPress creates one file per registered image size for every upload. The theme and plugins on this site register an unusually large number of extra sizes, many of which may never be displayed.', 'technical-site-auditor' ),
				'impact' => __( 'Fewer registered sizes means faster uploads, less disk space and smaller backups. Existing files stay until they are cleaned up.', 'technical-site-auditor' ),
			),

			// =================================================================
			// Font Loading (fonts)
			// =================================================================

			'too_many_font_families' => array(
				'why'    => __( 'Each font family, weight and style is a separate download, and text using it waits for that file (or swaps when it arrives). Most designs need two families at most.', 'technical-site-auditor' ),
				'impact' => __( 'Fewer font files means text appears in its final font sooner, with less layout shift from font swapping and less data to download. The size per file varies widely; woff2 subsets are often 15-50 KB each.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/reduce-webfont-size/',
			),

			'font_no_display_swap' => array(
				'why'    => __( 'Without a display parameter the Google Fonts stylesheet uses the browser default, which hides text for up to about 3 seconds while the font downloads. display=swap (or optional/fallback) shows a fallback font immediately.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors can read the text straight away instead of looking at blank space, especially on slow connections.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/font-display/',
			),

			'google_fonts_remote' => array(
				'why'    => __( 'This page loads fonts from fonts.googleapis.com and fonts.gstatic.com. Two things follow from that. Performance: the stylesheet and the font files come from two extra domains, each needing DNS, TCP and TLS before a single byte of font arrives - and text rendering waits on it, whereas the same woff2 files served from your own domain reuse a connection the browser already has. Privacy: requesting a font from Google transmits the visitor\'s IP address and user-agent to Google.', 'technical-site-auditor' ),
				'impact' => __( 'German courts have ruled that embedding Google Fonts this way without consent breached GDPR in the cases before them, and that reasoning has driven a wave of EU sites to self-host. That is not a universal ruling and it is not a finding about your site - but self-hosting removes the question entirely, at no cost to how the fonts look. Treat this as an option worth taking rather than a defect.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/articles/font-best-practices',
			),

			'font_preconnect_missing' => array(
				'why'    => __( 'Web fonts are loaded from a font CDN (such as Bunny Fonts or Adobe Fonts) without a preconnect hint, so the browser only starts the DNS, TCP and TLS setup for that domain once it finds the font stylesheet. Google Fonts are covered by the self-hosting recommendation instead.', 'technical-site-auditor' ),
				'impact' => __( 'A preconnect lets the connection be ready when the font is requested, which can make text appear in its web font sooner.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-rel-preconnect/',
			),

			// =================================================================
			// Iframes & Embeds (iframes)
			// =================================================================

			'iframe_no_lazy' => array(
				'why'    => __( 'Iframes further down the page (videos, maps, widgets) load immediately even though the visitor may never scroll to them. WordPress lazy-loads iframes in post content itself, so these usually come from templates, widgets, builders or plugins. Hidden tracking frames are ignored.', 'technical-site-auditor' ),
				'impact' => __( 'Lazy loading off-screen iframes saves the download and script work of embeds the visitor never sees, which speeds up the initial load.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/articles/iframe-lazy-loading',
			),

			'iframe_no_title' => array(
				'why'    => __( 'Screen readers announce an iframe by its title. Without one, users hear only "frame" and cannot tell a video from a map or a form without entering it. Hidden tracking frames are ignored.', 'technical-site-auditor' ),
				'impact' => __( 'A short descriptive title lets screen reader users decide whether to enter the frame (WCAG 4.1.2).', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Techniques/html/H64',
			),

			'iframe_youtube_facade' => array(
				'why'    => __( 'A YouTube or Vimeo embed was found on this page. Video embeds pull in a large amount of third-party JavaScript, CSS and cookies. Lazy loading only delays that cost - it does not remove it. Once the embed scrolls into view the full player is downloaded and executed, adding a substantial amount of JavaScript and several third-party connections, on a main thread that is also busy with your own page.', 'technical-site-auditor' ),
				'impact' => __( 'A facade replaces the iframe with a static thumbnail and a play button, and only inserts the real player after a click. Visitors who never press play never pay for the player at all - and on most pages that is the majority of them. The trade-off is real but small: with a facade the video cannot start on its own, so autoplay embeds are not a good fit, and the first click costs a moment while the player loads.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.chrome.com/docs/lighthouse/performance/third-party-facades',
			),

			'iframe_no_dimensions' => array(
				'why'    => __( 'Iframes without explicit dimensions cause Cumulative Layout Shift (CLS) as the browser reserves no space for them initially.', 'technical-site-auditor' ),
				'impact' => __( 'When the iframe loads, content shifts around it, creating a jarring user experience. CLS is a Core Web Vital that affects SEO.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/cls/',
			),

			// =================================================================
			// Internal Links (links)
			// =================================================================

			'broken_internal_link' => array(
				'why'    => __( 'An internal link leads to a page that answers 404/410 or a server error. Trashed posts count as 404, because that is what WordPress serves. Temporary answers (503, 429) are not counted. Links in the header, footer, menus and sidebars are reported once for the whole site.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors hit a dead end and search engines spend crawl requests on pages that do not exist. Fixing menu and footer links has the biggest effect, because they appear on every page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'link_via_redirect' => array(
				'why'    => __( 'The link points to an address that answers with a redirect (301/302/307/308), so every click and every crawler visit takes an extra request before reaching the page. Common causes are http:// links on an https site, a missing trailing slash, or a page whose slug changed.', 'technical-site-auditor' ),
				'impact' => __( 'Linking straight to the final address saves visitors a round trip and gives search engines the canonical URL directly. Google passes link value through redirects, so this is a speed and tidiness fix, not a ranking emergency. Links in menus and templates are reported once for the whole site.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'click_here_anchor' => array(
				'why'    => __( 'The link\'s accessible name - what screen readers announce, taken from aria-labelledby, aria-label, the visible text or image alt text, then the title attribute - is generic, such as "click here", "read more" or "here".', 'technical-site-auditor' ),
				'impact' => __( 'Screen-reader users often browse a list of the links on a page, where ten "read more" entries are indistinguishable (WCAG 2.4.4 Link Purpose). Descriptive anchor text, or an aria-label naming the target, also gives search engines a better hint about the linked page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#text',
			),

			'empty_anchor' => array(
				'why'    => __( 'The link has no accessible name: no text, no image alt text, no aria-label, no aria-labelledby and no title. Screen readers announce it only as "link" (or read out the URL), so the user cannot tell where it goes. This fails WCAG 2.4.4 (Link Purpose, Level A). Typical causes are icon-only social links, logo links whose image has empty alt text, and thumbnail links next to a text link.', 'technical-site-auditor' ),
				'impact' => __( 'Giving each link a name makes it usable for screen reader and voice control users, and gives search engines anchor text for the target page.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/link-purpose-in-context.html',
			),

			'orphan_page' => array(
				'why'    => __( 'Nothing in this scan links to this page. A page with no inbound links can only be reached from search results or a shared URL - it is not reachable by navigating the site. Search engines discover and re-crawl content by following links, and a page with none also receives no internal link value from the rest of the site. Orphans are rarely deliberate: they are usually pages that lost their link when a menu or a hub page was rebuilt.', 'technical-site-auditor' ),
				'impact' => __( 'One link from a well-connected page is enough to make the page discoverable again; links from genuinely related content help more. Important: this is judged only against the pages included in this scan. A link from a page the scan did not reach - or one rendered by JavaScript, or living in a menu the crawler could not read - is invisible here, so verify before treating it as a finding.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#internal-links',
			),

			'email_missing_mailto' => array(
				'why'    => __( 'One or more links use a bare email address as their destination - href="you@example.com" instead of href="mailto:you@example.com". A browser reads that as a relative page address, so clicking it opens a page that does not exist instead of the visitor\'s email app.', 'technical-site-auditor' ),
				'impact' => __( 'Adding the mailto: prefix makes the link start a new message as visitors expect, and stops the address from being crawled as a broken URL. Links inside post and page content can be fixed automatically; links in menus, widgets and templates have to be edited by hand.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/a',
			),

			// =================================================================
			// External Links (external_links)
			// =================================================================

			'external_link_404' => array(
				'why'    => __( 'A link to another site answers 404, 410 or a server error, even after a retry, so visitors who click it reach an error page instead of the source you pointed to.', 'technical-site-auditor' ),
				'impact' => __( 'Broken outbound links make content look neglected and send visitors away from your site with nothing to show for it. Replacing the link with the moved page, an archived copy or a different source keeps the reference useful.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'external_link_unverified' => array(
				'why'    => __( 'The destination answered the automated check with "access denied" (401/403), "too many requests" (429), "temporarily unavailable" (503), LinkedIn\'s non-standard 999, or a 400 from a social network, even after a second attempt with a normal GET request. Many large sites and anything behind bot protection answer every link checker like this while working fine in a browser, so the scan cannot tell whether the link works.', 'technical-site-auditor' ),
				'impact' => __( 'Usually none: most of these links work for visitors. It is listed so you can spot-check links the scan could not confirm. Only a link that also fails in your own browser needs to be changed.', 'technical-site-auditor' ),
			),

			'external_link_timeout' => array(
				'why'    => __( 'A link to another site did not answer within the time limit. The destination may be down, very slow, or blocking automated requests.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors may wait a long time or see a browser error. Open the link yourself before changing it: a single timeout can be temporary.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'external_link_parked' => array(
				'why'    => __( 'This is the failure mode a status-code check cannot see. The domain expired, someone re-registered it or the registrar took it over, and it now serves an advertising or "buy this domain" page that answers HTTP 200 perfectly happily. Only links that already returned 200 are examined, and the verdict comes from reading the destination page for parking-service markers.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors who click land on advertising instead of the source you cited, and search engines see you vouching for a page you never intended to link to. Because detection is heuristic rather than definitive, treat each finding as a strong hint and confirm it yourself - a false accusation against a live site is worse than missing a parked one, which is why the threshold is deliberately strict and only a few links per page are checked.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/essentials/spam-policies#expired-domain-abuse',
			),

			'external_no_noopener' => array(
				'why'    => __( 'A link that opens in a new tab (target="_blank") without rel="noopener" or rel="noreferrer" used to give the opened page access to window.opener, which allowed "tabnabbing". Every current browser (Chrome 88+, Firefox 79+, Safari 12.1+) now treats target="_blank" as noopener by default, and the block editor adds rel="noopener" itself.', 'technical-site-auditor' ),
				'impact' => __( 'Low. Adding rel="noopener" only protects visitors on outdated browsers. It is a hardening step, not a fix for an active vulnerability. rel="noreferrer" also prevents it but hides the referrer from the destination\'s analytics.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Attributes/rel/noopener',
			),

			'nofollow_internal' => array(
				'why'    => __( 'rel="nofollow" tells search engines you do not vouch for the target. Google treats it as a hint for crawling and indexing since 2019. On a link to your own content it signals that you do not want that page credited, which is rarely intended. Links WordPress and WooCommerce mark nofollow on purpose (comment replies, add-to-cart buttons, login and feed links, user-generated content) are not reported.', 'technical-site-auditor' ),
				'impact' => __( 'Removing nofollow from normal internal links lets search engines follow and credit them like the rest of your navigation. The effect is usually small, but it removes a mixed signal about which of your pages matter.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/qualify-outbound-links',
			),

			// =================================================================
			// Content Structure (content)
			// =================================================================

			'missing_h1' => array(
				'why'    => __( 'The H1 is the page\'s main heading. It tells visitors and screen-reader users what the page is about, and search engines use it as one signal of the topic. In most themes the page title is the H1.', 'technical-site-auditor' ),
				'impact' => __( 'Without one, screen-reader users lose the quickest way to the start of the content and search engines lose a clear topic signal. It is not a ranking penalty on its own.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'multiple_h1' => array(
				'why'    => __( 'HTML allows several H1 elements and Google has said multiple H1s are fine. One main heading per page is still the clearest outline for screen-reader users.', 'technical-site-auditor' ),
				'impact' => __( 'Mostly a structure preference: a second H1 (often the logo or a builder widget) makes the outline slightly less clear. It has no measurable SEO cost.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'empty_h1' => array(
				'why'    => __( 'An H1 element exists but contains no text, usually from an empty Heading or Title block, or a theme header with no title set.', 'technical-site-auditor' ),
				'impact' => __( 'Screen readers announce an empty heading, which is confusing, and the page loses its main heading signal.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'image_only_h1' => array(
				'why'    => __( 'The H1 consists only of an image without alt text, so the heading has no text for search engines and screen readers at all.', 'technical-site-auditor' ),
				'impact' => __( 'With alt text the image becomes the heading text; without it the page has no usable main heading.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'heading_skip' => array(
				'why'    => __( 'Screen-reader users jump through a page by heading level. A jump from H2 straight to H4 in the main content suggests a missing section and makes the outline harder to follow.', 'technical-site-auditor' ),
				'impact' => __( 'An accessibility and structure issue (WCAG treats it as good practice, not a hard failure). It has no direct SEO effect.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/page-structure/headings/',
			),

			'duplicate_headings' => array(
				'why'    => __( 'Several headings in the main content have identical text, so headings that should describe different sections sound the same. Repeated headings inside card lists (products, team members, related posts) are expected and not counted.', 'technical-site-auditor' ),
				'impact' => __( 'Screen-reader users navigating by heading cannot tell the sections apart. It is a clarity issue, not a ranking penalty.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'thin_content' => array(
				'why'    => __( 'This indexable page has little visible text in its main content. Google sets no word minimum; the threshold (300 words by default) is a prompt to check that the page answers what a visitor came for. The store pages (shop, cart, checkout, account, terms), the privacy policy, contact-form and noindexed pages are not checked.', 'technical-site-auditor' ),
				'impact' => __( 'Pages that do not satisfy the visitor tend to rank poorly. Short pages that fully answer the question are fine; pages with no search value can be set to noindex or merged.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content',
			),

			'long_paragraphs' => array(
				'why'    => __( 'Paragraphs over 300 words are hard to read, particularly on phones, where they fill several screens.', 'technical-site-auditor' ),
				'impact' => __( 'Readers skim and leave sooner. Shorter paragraphs and subheadings make the same content easier to take in.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.nngroup.com/articles/how-users-read-on-the-web/',
			),

			'high_link_density' => array(
				'why'    => __( 'Within the main content of this page (menus, header and footer are not counted), links make up an unusually large share of the text, or there are more links than the threshold.', 'technical-site-auditor' ),
				'impact' => __( 'Pages that are mostly links give readers little context and are harder to use. Search engines do not penalise link counts as such; this is a usability and content-quality prompt.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/essentials/spam-policies',
			),

			'sample_content_published' => array(
				'why'    => __( 'WordPress installs a "Hello world!" post and a "Sample Page", WooCommerce can import sample products, and themes ship placeholder text. Left published, they appear in menus, archives, sitemaps and search results.', 'technical-site-auditor' ),
				'impact' => __( 'Sample content looks unfinished to visitors, adds thin pages to the index and, for products, can be ordered. Moving it to draft is reversible.', 'technical-site-auditor' ),
			),

			'staging_urls_found' => array(
				'why'    => __( 'The page references a local, staging or temporary host - usually left behind when the site was moved from a development or staging copy, or copied between environments.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors cannot reach those hosts, so the links break and the images, scripts or styles fail to load. Browsers may also warn about mixed content, and the staging host can leak in search results.', 'technical-site-auditor' ),
			),

			'goo_gl_links' => array(
				'why'    => __( 'Google shut down the goo.gl URL shortener. Since 25 August 2025 most goo.gl links no longer redirect; only links Google saw in active use were kept.', 'technical-site-auditor' ),
				'impact' => __( 'Links that no longer resolve are broken for visitors and pass nothing to the destination. Replacing them with the final URL makes them independent of the shortener.', 'technical-site-auditor' ),
			),

			// =================================================================
			// Accessibility Basics (accessibility)
			// =================================================================

			'html_no_lang' => array(
				'why'    => __( 'The lang attribute on <html> tells screen readers which voice and pronunciation rules to use, and tells browsers which language to offer translation from. WordPress prints it through language_attributes(); a missing value means the theme or a plugin outputs its own <html> tag.', 'technical-site-auditor' ),
				'impact' => __( 'Screen readers may read the page with the wrong pronunciation. A missing page language fails WCAG 3.1.1 Language of Page (Level A).', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/language-of-page.html',
			),

			'html_lang_invalid' => array(
				'why'    => __( 'The lang value is not a valid BCP 47 tag - typically sv_SE (the PHP locale with an underscore) instead of sv-SE, or a language name. WordPress itself always prints the hyphen form, so the value comes from a theme or plugin printing the locale directly.', 'technical-site-auditor' ),
				'impact' => __( 'Screen readers do not recognise the value and fall back to their default language. WCAG 3.1.1 (Level A) requires a valid language tag, not merely the attribute.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/International/questions/qa-choosing-language-tags',
			),

			'viewport_blocks_zoom' => array(
				'why'    => __( 'user-scalable=no or a low maximum-scale in the viewport tag tells mobile browsers to stop pinch-zoom. People with low vision rely on zooming to read text.', 'technical-site-auditor' ),
				'impact' => __( 'Where the browser honours it, visitors cannot enlarge text, which fails WCAG 1.4.4 Resize Text (AA). Safari on iOS ignores the restriction, but many Android browsers apply it.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG22/Understanding/resize-text.html',
			),

			'aria_hidden_focusable' => array(
				'why'    => __( 'One or more elements marked aria-hidden="true" contain links, buttons or form fields that may still be reachable with the Tab key. aria-hidden removes an element from the accessibility tree but does nothing to keyboard focus, so a screen reader user tabbing through the page can land on a control the screen reader has been told does not exist - it is announced as blank, or skipped entirely, and focus appears to vanish.', 'technical-site-auditor' ),
				'impact' => __( 'Where it holds, this is a documented failure of WCAG 4.1.2 (Name, Role, Value). It usually comes from off-canvas menus, carousels or icon wrappers where aria-hidden was added to hide decoration but ended up on a container holding real controls - which means one attribute in one template is often responsible for every instance. Two limits are worth knowing. Only elements present in the served HTML are examined, so controls inserted later by JavaScript are invisible here. And whether a container is actually rendered can only be decided in a browser: a stylesheet rule such as .modal { display: none } is invisible to a static scan, so markup belonging to a framework widget (modals, off-canvas panels, dropdowns) is skipped rather than reported. That is why this is a notice - confirm what remains by pressing Tab and watching where focus goes.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/name-role-value.html',
			),

			'inline_style_low_contrast' => array(
				'why'    => __( 'Elements whose own style attribute sets both a text colour and a background colour were measured below the WCAG contrast minimum. Text that does not stand out from its background is hard to read for anyone in bright light and genuinely difficult for people with low vision or colour vision deficiency. Hand-picked colours typed into the editor are a frequent source of failures, because nothing warns the author at the time.', 'technical-site-auditor' ),
				'impact' => __( 'WCAG 2.1 sets a minimum of 4.5:1 for normal text and 3:1 for large text (1.4.3 Contrast (Minimum), Level AA). Which of the two applies depends on the font size, and the size is often not in the same style attribute as the colours. When it is missing, the relaxed 3:1 large-text threshold is used and the finding says so - meaning the real shortfall may be larger than the number shown, if the text turns out to be normal size. Be clear about the other limits too: this check reads only colours written directly in an element\'s style attribute, and only hex and rgb() values. Colours from your stylesheet, theme settings, CSS variables, hover and focus states, or text sitting on a background image are all invisible to it. A clean result here is not a clean contrast audit.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/contrast-minimum.html',
			),

			'missing_form_labels' => array(
				'why'    => __( 'A visible form field without a label, aria-label, aria-labelledby or title has no accessible name, so screen readers announce only "edit text". Placeholder text disappears when typing starts and is not a reliable label.', 'technical-site-auditor' ),
				'impact' => __( 'Screen-reader and voice-control users cannot tell what to enter, which fails WCAG 1.3.1 and 4.1.2 (Level A). Hidden fields, CAPTCHA response fields and spam honeypots are not counted.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/labels-or-instructions.html',
			),

			'empty_button' => array(
				'why'    => __( 'Icon-only buttons - menu toggles, close, search, slider arrows - need text, an aria-label or aria-labelledby, otherwise screen readers announce just "button".', 'technical-site-auditor' ),
				'impact' => __( 'Screen-reader and voice-control users cannot tell what the button does, which fails WCAG 4.1.2 Name, Role, Value (Level A). Usually one template fix resolves it on every page.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/name-role-value.html',
			),

			'image_link_no_alt' => array(
				'why'    => __( 'When a link contains only an image or icon, the image\'s alt text (or an aria-label on the link) is the link\'s name. Without either, screen readers read the file name or just "link".', 'technical-site-auditor' ),
				'impact' => __( 'Users cannot tell where the link goes, which fails WCAG 2.4.4 Link Purpose and 1.1.1 Non-text Content (Level A). Logos and social icons in the header or footer are the usual cause, so one fix covers every page.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/functional/',
			),

			'missing_skip_link' => array(
				'why'    => __( 'A skip link lets keyboard users jump past the header and menu straight to the content. It is the most common way to meet WCAG 2.4.1 Bypass Blocks; proper landmarks and headings can also meet it. Block themes get a skip link from WordPress automatically when the template has a <main> element.', 'technical-site-auditor' ),
				'impact' => __( 'Without one, keyboard users tab through every menu item on every page before reaching the content.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/bypass-blocks.html',
			),

			'tabindex_positive' => array(
				'why'    => __( 'A tabindex above 0 moves an element ahead of everything else in the keyboard order, regardless of where it appears on the page.', 'technical-site-auditor' ),
				'impact' => __( 'Focus jumps around unpredictably for keyboard and screen-reader users, which can fail WCAG 2.4.3 Focus Order. Removing the positive values restores the natural order.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/focus-order.html',
			),

			// =================================================================
			// Breadcrumbs (breadcrumbs)
			// =================================================================

			'breadcrumbs_missing' => array(
				'why'    => __( 'Breadcrumbs show visitors where a page sits in the site and give one-click links to parent sections. With BreadcrumbList structured data, Google can show the trail instead of the URL in desktop results.', 'technical-site-auditor' ),
				'impact' => __( 'Mainly a navigation aid on sites with categories or several levels. Small flat sites can do without.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			'breadcrumbs_no_schema' => array(
				'why'    => __( 'The breadcrumb trail is visible but has no BreadcrumbList structured data, so search engines see only ordinary links.', 'technical-site-auditor' ),
				'impact' => __( 'Google is less likely to show the trail in results. Visitors are not affected.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			'breadcrumbs_home_missing' => array(
				'why'    => __( 'Breadcrumb trails normally start with the homepage. This trail does not, so it gives no one-click way back to the start.', 'technical-site-auditor' ),
				'impact' => __( 'A small navigation and consistency issue; most breadcrumb plugins have a setting for it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			// =================================================================
			// Pagination SEO (pagination)
			// =================================================================

			'pagination_self_canonical' => array(
				'why'    => __( 'Each page of a paginated archive lists different posts, so each should name itself as canonical. This page names an unrelated URL, telling search engines to index that page instead.', 'technical-site-auditor' ),
				'impact' => __( 'Posts that only appear on page 2 and later are discovered less reliably, and the canonical hint may be ignored as inconsistent.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			// =================================================================
			// Page Builders (pagebuilders)
			// =================================================================

			'elementor_google_fonts_global' => array(
				'why'    => __( 'Elementor loads the Google Fonts used by your designs and kit typography from fonts.googleapis.com on pages that render Elementor content. "Load Google Fonts Locally" serves the same fonts from your own server.', 'technical-site-auditor' ),
				'impact' => __( 'Remote fonts add connections to Google before text can render, and send visitors\' IP addresses to Google, which several EU courts and data-protection authorities have objected to without consent.', 'technical-site-auditor' ),
				'learn_more' => 'https://elementor.com/help/load-google-fonts-locally/',
			),

			'elementor_font_display_not_swap' => array(
				'why'    => __( 'Elementor\'s "Google Fonts Load" setting controls font-display. With the default "auto", most browsers hide text for up to three seconds while the font downloads.', 'technical-site-auditor' ),
				'impact' => __( '"Swap" shows text at once in a fallback font, which improves perceived speed and First/Largest Contentful Paint; the font switches in when it arrives.', 'technical-site-auditor' ),
			),

			'elementor_css_print_inline' => array(
				'why'    => __( 'With "CSS Print Method" set to "Internal Embedding", Elementor writes each page\'s CSS into the HTML instead of into cacheable files.', 'technical-site-auditor' ),
				'impact' => __( 'Every page view downloads the CSS again as part of the HTML; with external files the browser caches it across pages.', 'technical-site-auditor' ),
			),

			'divi_static_css_disabled' => array(
				'why'    => __( 'With "Static CSS File Generation" off, Divi builds its page CSS on every request instead of writing it once to cached files in wp-content/et-cache/.', 'technical-site-auditor' ),
				'impact' => __( 'More PHP work per request (slower Time to First Byte) and CSS that cannot be cached across pages.', 'technical-site-auditor' ),
			),

			'divi_critical_css_disabled' => array(
				'why'    => __( 'Divi 4.10 and later can inline the CSS needed for the visible part of the page and defer the rest (Theme Options -> General -> Performance -> Critical CSS). It is switched off here.', 'technical-site-auditor' ),
				'impact' => __( 'The browser must download Divi\'s full stylesheet before drawing anything, which delays First and Largest Contentful Paint.', 'technical-site-auditor' ),
			),

			'pagebuilder_not_used' => array(
				'why'    => __( 'A page builder plugin is active, but no published post, page or template is built with it.', 'technical-site-auditor' ),
				'impact' => __( 'An unused builder still loads its code on every request and in the admin, and adds update and security upkeep, without providing anything.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/plugin-basics/best-practices/',
			),

			// =================================================================
			// Meta & Head (meta)
			// =================================================================

			'missing_title' => array(
				'why'    => __( 'The <title> element is the page name shown in browser tabs, bookmarks and, usually, as the clickable headline in search results.', 'technical-site-auditor' ),
				'impact' => __( 'Without a title, search engines write a headline from the page content and browsers show the bare URL in the tab. WordPress prints the title through wp_head() when the theme declares title-tag support, so a missing one usually points at the theme or at an SEO plugin setting.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'title_too_short' => array(
				'why'    => __( 'The title is shorter than the configured minimum (30 characters by default). This is a heuristic: what matters is whether the title tells searchers what the page is and why to pick it; a short title often leaves out the words people search for.', 'technical-site-auditor' ),
				'impact' => __( 'A descriptive title helps searchers and search engines understand the page. Google may rewrite titles it finds unhelpful, so a good one also keeps your wording in the result.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'title_too_long' => array(
				'why'    => __( 'The title is longer than the configured maximum (60 characters by default). Google truncates titles by pixel width - roughly 580 pixels on desktop, often 50-60 characters - and may rewrite them, so the end of a long title is frequently not shown.', 'technical-site-auditor' ),
				'impact' => __( 'Putting the important words first means nothing essential is lost when the title is cut off. This is a notice, not an error: long titles are not penalised.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'missing_meta_desc' => array(
				'why'    => __( 'The meta description appears in search results below your title. Without one, Google generates a snippet from your content.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines then write the snippet from page text. That is often fine, but a written description gives you control over the summary shown for the most important pages. It is not a ranking factor.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'meta_desc_too_short' => array(
				'why'    => __( 'The meta description is shorter than the configured minimum (120 characters by default). This is a heuristic: a short description can be fine if it says what the page offers.', 'technical-site-auditor' ),
				'impact' => __( 'A fuller description uses the space in the search result to tell searchers why to choose this page. Google may replace a description it finds unhelpful with text from the page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'meta_desc_too_long' => array(
				'why'    => __( 'The meta description is longer than the configured maximum (160 characters by default). Search engines cut snippets by pixel width - roughly 920 pixels on desktop and less on mobile - so the end of a long description may not be shown.', 'technical-site-auditor' ),
				'impact' => __( 'Putting the key message in the first 120-150 characters means nothing important is lost when the snippet is cut. Length is not a ranking factor, and Google often writes its own snippet anyway, so this is a notice, not an error.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'missing_viewport' => array(
				'why'    => __( 'The viewport meta tag tells mobile browsers to lay the page out at the width of the device. Without it they render the page at desktop width (about 980 pixels) and shrink it to fit the screen.', 'technical-site-auditor' ),
				'impact' => __( 'Text and buttons appear tiny and visitors have to zoom and scroll sideways, even on a responsive theme. Google indexes the mobile version of pages, so a page that is not usable on phones is also judged on that. WordPress themes print the tag in header.php or through wp_head(); a missing one points at a custom header template.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/responsive-web-design-basics/#viewport',
			),

			'head_closed_early' => array(
				'why'    => __( 'HTML only allows a few elements inside <head> (title, meta, link, style, script, base, noscript). When anything else appears there - most often a <div> or <img> from a tracking or chat snippet pasted into a "header code" box - every browser and crawler treats the head as finished and moves the rest into the body.', 'technical-site-auditor' ),
				'impact' => __( 'Tags after that point are no longer head tags: a <title> in the body is not the page title, a viewport tag there may be ignored, and Google does not accept a canonical or robots meta tag outside the head. The page can look fine in a browser while search engines see it without a title or canonical.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/valid-page-metadata',
			),

			'missing_favicon' => array(
				'why'    => __( 'No Site Icon is set in WordPress, the front page has no icon link, and /favicon.ico is missing or is WordPress\'s default fallback (since WordPress 5.4 a missing favicon.ico is redirected to a grey WordPress logo).', 'technical-site-auditor' ),
				'impact' => __( 'Browser tabs, bookmarks, history and the mobile home screen show a generic icon, and Google shows a generic globe next to your site in mobile results, which makes the site harder to recognise.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/favicon-in-search',
			),

			'missing_og_tags' => array(
				'why'    => __( 'Open Graph tags (og:title, og:description, og:image) control how the page appears when it is shared on Facebook, LinkedIn, messaging apps and, as a fallback, on X.', 'technical-site-auditor' ),
				'impact' => __( 'Without them each platform builds its own preview from the page, often with the wrong title, a random image or no image at all. SEO plugins print the tags automatically once social output is switched on.', 'technical-site-auditor' ),
				'learn_more' => 'https://ogp.me/',
			),

			'missing_og_image' => array(
				'why'    => __( 'The og:image tag names the picture that Facebook, LinkedIn, messaging apps and X (as a fallback) show when the page is shared.', 'technical-site-auditor' ),
				'impact' => __( 'Without it, shared links show no picture or one the platform picks from the page, which may be a logo, an icon or an advert. Link previews with a relevant image take more space in the feed and are clicked more often.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.facebook.com/docs/sharing/best-practices#images',
			),

			'og_image_small' => array(
				'why'    => __( 'The image named in og:image is smaller than 1200 x 630 pixels. Facebook, LinkedIn and most messaging apps use that image for the link preview; below their large-card size they fall back to a small thumbnail next to the text, or scale the image up so it looks soft. The size is read from og:image:width/height, the Media Library or the start of the image file; images whose size cannot be read are not reported.', 'technical-site-auditor' ),
				'impact' => __( 'A full-size sharing image gives shared links the large preview card, which takes more space in the feed and is more likely to be clicked. One fix to a default image covers every page that uses it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.facebook.com/docs/sharing/best-practices#images',
			),

			'missing_language_meta' => array(
				'why'    => __( 'The <html> element has no lang attribute and there is no Content-Language meta tag. Screen readers use the page language to choose the voice and pronunciation rules; without it they read the page with the user\'s default language. WordPress prints the attribute through language_attributes(), so a missing one points to a theme or page builder that hard-codes <html>.', 'technical-site-auditor' ),
				'impact' => __( 'Declaring the language makes the page read correctly with assistive technology and meets WCAG 3.1.1 (Language of Page). Google does not use the lang attribute to decide the language of a page, so the effect is on accessibility, not rankings.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/International/questions/qa-html-language-declarations',
			),

			'missing_twitter_card' => array(
				'why'    => __( 'X (formerly Twitter) decides how to show a shared link from the twitter:card tag, and falls back to the Open Graph tags when they are complete. This page has neither a twitter:card tag nor og:title plus og:image.', 'technical-site-auditor' ),
				'impact' => __( 'Links shared on X then show as a plain link without the preview card. Turning on social output in an SEO plugin adds both sets of tags at once.', 'technical-site-auditor' ),
			),

			'missing_twitter_title' => array(
				'why'    => __( 'The page has a twitter:card tag but neither twitter:title nor og:title, so X has to take the title for the card from elsewhere on the page.', 'technical-site-auditor' ),
				'impact' => __( 'The preview may show the site name or a truncated heading instead of the page title. Outputting og:title (which X uses as the fallback) fixes it for every platform.', 'technical-site-auditor' ),
			),

			'missing_twitter_image' => array(
				'why'    => __( 'The page has a twitter:card tag but neither twitter:image nor og:image, so X has no picture for the card.', 'technical-site-auditor' ),
				'impact' => __( 'The card is shown without an image, or with a small generic one, which makes shared links easier to scroll past. Adding og:image covers X and the other platforms in one go.', 'technical-site-auditor' ),
			),

			'missing_canonical' => array(
				'why'    => __( 'The page has no <link rel="canonical">. WordPress core prints one on single posts and pages from wp_head(), so a missing tag there means the theme does not call wp_head() or a plugin removed it. On the blog home and archive pages core prints none; an SEO plugin (or a small snippet) adds a self-referencing one.', 'technical-site-auditor' ),
				'impact' => __( 'A self-referencing canonical tells search engines which address is the original when the same page is reachable with tracking parameters, sorting options or other variants, so signals are not split between duplicates.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'canonical_mismatch' => array(
				'why'    => __( 'The canonical tag names a different URL than the page itself - another path, the other scheme (http/https), the www/non-www host, another domain - or the page carries several canonical tags that disagree. Paginated archives pointing to page 1 are not reported.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines treat a canonical as a strong hint to index the named URL instead of this one. If that is not intended, this page can drop out of results; conflicting canonicals are ignored altogether.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'canonical_with_params' => array(
				'why'    => __( 'The canonical tag on this page points at a URL that still carries tracking or sorting parameters. The scan flags the parameter names ref, sort and orderby, plus anything starting with utm_ or filter_. A canonical is meant to name the one clean address of the page, so a parameterised canonical tells search engines that the tracked variant is the original.', 'technical-site-auditor' ),
				'impact' => __( 'A clean, parameter-free canonical keeps ranking signals consolidated on a single URL and avoids a campaign or filter variant being indexed in place of the real page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'filter_url_indexed' => array(
				'why'    => __( 'A sample of category and tag archives was requested with sorting parameters (?orderby=title&order=asc). The sorted versions answered normally, carried no noindex and had no canonical pointing to the clean archive URL, so every sort or filter combination can be indexed as a page of its own. Product archives with layered navigation are where this matters most, because their filters are real links search engines follow.', 'technical-site-auditor' ),
				'impact' => __( 'A canonical to the clean archive (or a noindex on filtered variants) keeps crawling and ranking signals on your real category pages instead of thousands of near-identical sorted and filtered copies.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/block-indexing',
			),

			'hreflang_missing' => array(
				'why'    => __( 'The site is set up with more than one language (WPML, Polylang or TranslatePress) and this page has a translation, but it carries no <link rel="alternate" hreflang="..."> tags. Those tags tell search engines which URLs are translations of one another.', 'technical-site-auditor' ),
				'impact' => __( 'With hreflang in place, search engines can show each visitor the version in their own language instead of treating your translations as competing duplicates of one another.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/specialty/international/localized-versions',
			),

			'duplicate_titles' => array(
				'why'    => __( 'Two or more pages in this scan that search engines can index carry exactly the same <title>. Search results then show identical headlines for different pages, so searchers cannot tell them apart, and search engines have a weaker signal for which page answers which query. Pages marked noindex, pages whose canonical points elsewhere and paginated archive pages are left out of the comparison.', 'technical-site-auditor' ),
				'impact' => __( 'A distinct title per page helps the right page rank for the right search and makes each result recognisable, which supports click-through. When the same title comes from a template, fixing the template fixes every affected page at once.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'duplicate_meta_descriptions' => array(
				'why'    => __( 'Two or more indexable pages in this scan have exactly the same meta description - usually a template default, a copied page, or the site tagline used everywhere. A description that does not match the page is usually ignored by search engines, which then build their own snippet from page text.', 'technical-site-auditor' ),
				'impact' => __( 'A description written for each page gives you more say over the snippet shown in search results. It is not a ranking factor, so the gain is in how attractive and accurate your results look, not in position.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'canonical_to_redirect' => array(
				'why'    => __( 'A canonical tag tells search engines which URL is the preferred address of a page. When that URL redirects, the preferred address is itself not a page - search engines have to follow the redirect and guess which signal to trust.', 'technical-site-auditor' ),
				'impact' => __( 'Google treats a canonical that redirects as a weak or broken hint: it may ignore it, pick its own canonical, or index the wrong variant. Pointing the canonical straight at the final URL makes the consolidation reliable.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'canonical_to_noindex' => array(
				'why'    => __( 'This page says "index the other URL instead of me", and the other URL says "do not index me". The two directives cancel each other out.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines may drop both pages: this one because it defers to its canonical, the canonical because it is noindexed. Content that should rank can disappear from results without any error being shown.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'missing_title_tag_support' => array(
				'why'    => __( 'Since WordPress 4.1 themes declare add_theme_support( \'title-tag\' ) and let WordPress print the <title>. Older classic themes print the title themselves in header.php, or not at all.', 'technical-site-auditor' ),
				'impact' => __( 'Without the support, the document_title filters that SEO plugins and WordPress use do not apply, so titles set in an SEO plugin may never reach the page, and some themes print no title at all - the most important on-page text for search results and browser tabs.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/add_theme_support/#title-tag',
			),

			// =================================================================
			// Schema / Structured Data (schema)
			// =================================================================

			'missing_organization_schema' => array(
				'why'    => __( 'The front page\'s structured data does not say who is behind the site: there is no Organization (or a subtype such as LocalBusiness or OnlineStore) and no Person node. SEO plugins add one once you fill in the site representation settings.', 'technical-site-auditor' ),
				'impact' => __( 'It helps Google connect your site to your name, logo and social profiles, which can inform the logo and details it shows for your brand. It does not guarantee a Knowledge Panel.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/organization',
			),

			'missing_breadcrumb_schema' => array(
				'why'    => __( 'BreadcrumbList schema enables breadcrumb-style navigation in search results.', 'technical-site-auditor' ),
				'impact' => __( 'Breadcrumbs can appear in desktop search results and help users and search engines understand your site structure.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			'schema_syntax_error' => array(
				'why'    => __( 'Invalid JSON in your schema markup prevents search engines from parsing it.', 'technical-site-auditor' ),
				'impact' => __( 'Broken schema provides no benefit. You miss rich results opportunities entirely.', 'technical-site-auditor' ),
				'learn_more' => 'https://search.google.com/test/rich-results',
			),

			'schema_validation_error' => array(
				'why'    => __( 'A schema node is missing properties: required ones that Google needs before it can show a rich result (for example headline on an Article, name and address on a LocalBusiness, offers, review or aggregateRating on a Product), or recommended ones that improve it. Organization nodes are only checked for name - address is optional for an Organization.', 'technical-site-auditor' ),
				'impact' => __( 'Nodes with their required properties are eligible for the matching rich result; recommended properties make the result more complete. Missing recommended properties never make a page ineligible.', 'technical-site-auditor' ),
				'learn_more' => 'https://search.google.com/test/rich-results',
			),

			'missing_article_schema' => array(
				'why'    => __( 'Article, BlogPosting or NewsArticle structured data tells search engines the headline, author, publication and update dates and main image of a post. SEO plugins add it to posts automatically when schema output is on.', 'technical-site-auditor' ),
				'impact' => __( 'It helps Google show the right title, image and dates for the post in Search, Discover and News surfaces. Posts can rank without it, so this is a notice; it costs nothing to add through an SEO plugin.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/article',
			),

			'missing_faq_schema' => array(
				'why'    => __( 'FAQPage structured data marks up question-and-answer content in a machine-readable way. Google stopped showing FAQ rich results in Search on 7 May 2026 (they had been limited to government and health sites since 2023), so the markup no longer changes how your page looks in Google.', 'technical-site-auditor' ),
				'impact' => __( 'Low. The markup is still valid schema.org data that other search engines and tools can read, but adding it no longer earns any special display in Google. Concentrate on clear headings and answers in the visible content instead.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/updates#removing-faq-rich-result',
			),

			'missing_local_business' => array(
				'why'    => __( 'Local business pages without LocalBusiness schema miss local SEO opportunities.', 'technical-site-auditor' ),
				'impact' => __( 'LocalBusiness markup confirms your name, address, phone and opening hours to search engines. Visibility in the local map results is driven mainly by your Google Business Profile, so treat this as supporting data. Online-only businesses can ignore it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/local-business',
			),

			'schema_duplicate_emission' => array(
				'why'    => __( 'Two or more separate JSON-LD script blocks on this page each declare the same schema type. The check watches Product, Article, BlogPosting, NewsArticle, Organization, WebSite, BreadcrumbList and LocalBusiness, and only reports a type when it appears in different blocks - several products inside one @graph are perfectly normal and are not flagged. It usually means an SEO plugin and a theme, page builder or second plugin are both emitting structured data.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines usually merge or pick one of the copies, so this is rarely harmful, but copies that disagree on name, price or availability can lead to the wrong values being used. Keeping one source per type removes the guesswork.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/sd-policies',
			),

			'schema_product_merchant_fields' => array(
				'why'    => __( 'A Product node on this page is missing something Google\'s merchant listing experiences look for: a product identifier (any gtin variant, or mpn together with brand), or one of its offers uses an availability value that is not a valid schema.org URL, or has a price with no priceCurrency next to it. The issue details name the affected products and which of these applies to each.', 'technical-site-auditor' ),
				'impact' => __( 'Complete identifiers and valid offer data let Google match your product to its catalogue, which is what qualifies the page for product and merchant listing rich results.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/merchant-listing',
			),

			'schema_broken_graph_refs' => array(
				'why'    => __( 'The @graph on this page references node @ids that nothing on the page defines - for example a WebPage pointing at "#organization" when no Organization node is output anywhere. Only same-site references are checked (bare #fragments, and @ids on this page\'s own host); references to other domains are skipped because they may legitimately resolve elsewhere. The details list up to five of the unresolved ids.', 'technical-site-auditor' ),
				'impact' => __( 'When every reference resolves, search engines can follow the connections your SEO plugin builds - page to publisher, product to brand - and read your site as one connected entity rather than a set of loose fragments.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/sd-policies',
			),

			// =================================================================
			// Robots & Indexing (robots)
			// =================================================================

			'noindex_important' => array(
				'why'    => __( 'The page carries a noindex directive, in a robots meta tag or an X-Robots-Tag header, so Google and Bing will drop it from their results or never add it. Some pages are noindexed on purpose (thank-you pages, campaign landing pages); the front page and pages in the main menu almost never are.', 'technical-site-auditor' ),
				'impact' => __( 'A noindexed page gets no organic search traffic at all. On the front page or a main-menu page that is usually a large share of the site\'s visitors; elsewhere it is worth a check, because a noindex left over from a staging copy or a mis-set SEO plugin option is a common, silent cause of lost traffic.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/block-indexing',
			),

			'robots_txt_blocking' => array(
				'why'    => __( 'robots.txt tells each crawler which paths it may fetch. Googlebot and Bingbot obey their own group when one exists and the "User-agent: *" group otherwise. A rule there that disallows the whole site, or the folders and file types holding the site\'s CSS and JavaScript, keeps them out of content they need. Rules in groups for other crawlers, such as AI bots, do not affect search.', 'technical-site-auditor' ),
				'impact' => __( 'Blocking "/" for a search engine means it stops crawling the site and its listings decay to bare URLs without descriptions. Blocking CSS or JavaScript means Google cannot render pages as visitors see them, which can hurt how mobile-friendly and relevant the pages are judged to be.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots/intro',
			),

			'robots_txt_syntax' => array(
				'why'    => __( 'Crawlers read robots.txt line by line and silently skip anything they cannot parse: text that is not "field: value", rules placed before any User-agent line, relative Sitemap URLs. A theme or cache that serves an HTML page at /robots.txt makes the whole file unreadable. Unknown but well-formed fields are simply ignored.', 'technical-site-auditor' ),
				'impact' => __( 'A skipped line is a rule that does not exist, so a path you meant to block stays crawlable, or a Sitemap you declared is never found. Unknown fields have no effect either way; they are listed so you know crawlers ignore them.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots/create-robots-txt',
			),

			'robots_txt_no_sitemap' => array(
				'why'    => __( 'The Sitemap line in robots.txt is the standard way for any crawler to find your sitemap without being told in a webmaster tool. WordPress adds the core sitemap to its virtual robots.txt automatically, but when an SEO plugin replaces the core sitemap, or a physical robots.txt is used, the line is often missing or still points at an old address.', 'technical-site-auditor' ),
				'impact' => __( 'Google and Bing still use a sitemap submitted in their webmaster tools, so the effect is modest. Other crawlers, and search engines where you never submitted the sitemap, discover new and updated pages more slowly.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap',
			),

			'plain_permalinks' => array(
				'why'    => __( 'With the "Plain" permalink setting every address is a query string such as ?p=123. Search engines index such URLs, but they carry no readable words, look untrustworthy when shared, and WordPress features with their own addresses (the sitemap, the REST API) only answer under query-string forms.', 'technical-site-auditor' ),
				'impact' => __( 'Readable URLs are a small ranking and click-through factor and make links easier to share and recognise. Switching is a one-time change: WordPress redirects old ?p= links to the new addresses, so existing links keep working.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/settings-permalinks-screen/',
			),

			'missing_sitemap' => array(
				'why'    => __( 'An XML sitemap lists the pages you want indexed, with their last change dates. No working sitemap was found at the addresses declared in robots.txt or at the usual WordPress and SEO-plugin locations.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines then rely on links alone to find pages. Well-linked pages are still found, but new, deep or poorly linked pages are discovered later or not at all, which matters most on larger sites.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview',
			),

			'sitemap_404' => array(
				'why'    => __( 'robots.txt names a sitemap URL that does not return a sitemap: it answers 404 or 410, fails with a server error, or returns an HTML page. Crawlers that follow the Sitemap line get nothing usable.', 'technical-site-auditor' ),
				'impact' => __( 'Google Search Console reports the sitemap as unreadable, and any search engine relying on that line does not get your page list. It usually means the sitemap moved (for example after changing SEO plugin) and robots.txt was not updated.', 'technical-site-auditor' ),
			),

			'sitemap_noindex' => array(
				'why'    => __( 'A sitemap is a list of the pages you want indexed, so a URL that is listed there while carrying a noindex directive sends two opposite instructions at once. Search engines resolve the conflict by obeying the noindex, which means the crawl of that URL bought nothing - and if the same mismatch runs through a large part of the sitemap, the file becomes a less reliable signal overall.', 'technical-site-auditor' ),
				'impact' => __( 'This almost always points at pages that were noindexed after publication without being taken out of the sitemap, so resolving it usually clarifies your own intent as much as the crawler\'s. Note that only a sample of the URLs listed in the sitemap was fetched and checked, not the whole file - other listed URLs may be noindexed too. The noindex was read from the robots meta tag or the X-Robots-Tag header on each sampled page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview',
			),

			'sitemap_url_errors' => array(
				'why'    => __( 'A sitemap should list only the final, canonical address of each page, answering 200 OK. URLs that redirect, return an error or declare another URL as their canonical tell search engines to crawl addresses you do not want indexed.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines spend crawl requests on those URLs and trust the sitemap less as a signal; Google Search Console reports them as sitemap errors or "Page with redirect". The findings come from a sample, so other listed URLs may be affected too.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap',
			),

			'sitemap_missing_pages' => array(
				'why'    => __( 'The sitemap was read completely and compared with published, indexable posts and pages in the database. Some of them are not listed, so the sitemap does not describe the site you actually publish. The usual cause is an exclusion setting in the SEO plugin or a cached sitemap.', 'technical-site-auditor' ),
				'impact' => __( 'Pages missing from the sitemap can still be found through links, but new or poorly linked ones are crawled later, and changes to them are not signalled. If the exclusion is deliberate, the page should normally be noindexed as well, so the two signals agree.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap',
			),

			'sitemap_lastmod_invalid' => array(
				'why'    => __( 'lastmod is the one hint in a sitemap that tells crawlers which pages actually changed, so it is worth having right. The sitemap contains values that look wrong: dates in the future, values that are not parseable as dates, or one identical timestamp shared by nearly every URL. Note what that last one is and is not - it is an observation, not a diagnosis. A generator stamping its own build time produces it, but so does a site migration, a content import or a bulk edit, where the shared date is perfectly honest. Start by checking which of the two you are looking at.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines detect that pattern and start ignoring lastmod for the whole site, which means genuinely updated pages no longer stand out from the rest. Getting the dates right restores that signal. If accurate dates are not achievable, omitting lastmod entirely is a better outcome than publishing values crawlers have learned to distrust - an absent hint is neutral, a wrong one is actively discounted.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/blog/2023/06/sitemaps-lastmod-ping',
			),

			'empty_category_indexed' => array(
				'why'    => __( 'A category, tag or other blog taxonomy term has no published posts, yet its archive page answers 200 without noindex. The page shows only a "nothing found" message under the site\'s navigation.', 'technical-site-auditor' ),
				'impact' => __( 'A few empty archives do little harm; Google usually treats them as soft 404s. Many of them add low-value pages to the crawl and the index. Noindexing, filling or deleting them keeps the index focused on pages with content.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content',
			),

			'author_page_thin' => array(
				'why'    => __( 'Author archives list an author\'s posts. With only one or two posts, or on a single-author site where the author archive repeats the blog listing, the page adds nothing that is not already elsewhere on the site.', 'technical-site-auditor' ),
				'impact' => __( 'The effect on rankings is small, but thin duplicate listings take crawl requests and can compete with the blog page for the same searches. Switching author archives off or noindexing thin ones removes them cleanly.', 'technical-site-auditor' ),
			),

			'attachment_indexed' => array(
				'why'    => __( 'With attachment pages ("media pages") switched on, WordPress gives every uploaded file its own HTML page that shows little more than the file. WordPress 6.4 and later turns them off on new installs, but sites upgraded from older versions keep them on.', 'technical-site-auditor' ),
				'impact' => __( 'On a site with many uploads this creates many near-empty pages that search engines may index and show instead of the post the image belongs to. Turning them off makes the attachment URLs redirect to the file itself.', 'technical-site-auditor' ),
				'learn_more' => 'https://make.wordpress.org/core/2023/10/16/changes-to-attachment-pages/',
			),

			'duplicate_sitemaps' => array(
				'why'    => __( 'An SEO plugin sitemap and the WordPress core sitemap (/wp-sitemap.xml) are both responding. Search engines that discover both crawl two overlapping sitemaps with different contents.', 'technical-site-auditor' ),
				'impact' => __( 'Keeping a single sitemap avoids wasted crawl budget and conflicting signals, and stops the core sitemap from exposing URLs (author archives, attachments) that your SEO plugin deliberately excludes. Your SEO plugin\'s sitemap is the one to keep.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap',
			),

			'x_robots_tag_noindex' => array(
				'why'    => __( 'X-Robots-Tag is an HTTP response header with the same power as a robots meta tag. Hosts and servers add "X-Robots-Tag: noindex" to keep staging and development copies out of search, and the header often survives when the copy goes live. It does not appear in the page source, so it is easy to miss.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines drop every page that sends it from their results - the whole site, when the header is set server-wide. Traffic from search falls off within days of the next crawl.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag#xrobotstag',
			),

			'robots_directives_conflict' => array(
				'why'    => __( 'A page can get indexing instructions from two places: the robots meta tag in its HTML and the X-Robots-Tag HTTP header. When they disagree, search engines follow the most restrictive one.', 'technical-site-auditor' ),
				'impact' => __( 'The SEO plugin shows the page as indexable while the server header keeps it out of search (or the reverse), so the setting you look at is not the one that takes effect. Pages vanish from results with no visible reason.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag#combining',
			),

			'search_results_indexable' => array(
				'why'    => __( 'WordPress search results live at ?s=<query>, and every query is a separate URL. Since 5.7 WordPress marks them noindex itself (wp_robots_noindex_search); a theme, plugin or snippet that removes or overrides that rule makes them indexable again.', 'technical-site-auditor' ),
				'impact' => __( 'Indexable search pages add endless thin, near-duplicate URLs to the crawl, and spammers exploit them by linking to searches that put their text on your domain. Google recommends keeping internal search results out of the index.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/essentials/spam-policies',
			),

			// Checks added in 3.4.
			'date_archives_indexable' => array(
				'why'    => __( 'WordPress builds an archive for every year, month and day that has posts (/2026/05/), and for every post format in use. They list the same posts as the blog page and the category archives, only sorted by date, and nothing on this site marks them noindex.', 'technical-site-auditor' ),
				'impact' => __( 'Date archives rarely answer a search, so they add thin, overlapping listing pages to the crawl and can compete with your category pages. Marking them noindex keeps them usable for visitors while search engines concentrate on the pages that matter. If your site is a news archive that people browse by date, leaving them indexable is a valid choice.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/block-indexing',
			),

			'affiliate_links_unsponsored' => array(
				'why'    => __( 'These links point to a host on your affiliate list (Settings → Checks & thresholds) and carry neither rel="sponsored" nor rel="nofollow". Only the hosts you listed are checked, so the finding depends on that list being right.', 'technical-site-auditor' ),
				'impact' => __( 'Google asks for affiliate and paid links to be qualified with rel="sponsored" (rel="nofollow" is still accepted). Unqualified paid links can be treated as an attempt to pass ranking credit and lead to a manual action against the site. Qualifying them does not change how the link works for visitors or how the affiliate network tracks it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/qualify-outbound-links',
			),

			'staging_urls_in_meta' => array(
				'why'    => __( 'Addresses of a development or staging copy are stored outside the post content: in custom fields, menu links, page-builder data (Elementor keeps its layout as JSON in post meta), a widget or the theme\'s Customizer settings. This is typical after a site was moved with a search-and-replace that skipped serialized or JSON-escaped data.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors get images that do not load and links that lead to a server they cannot reach, or to a staging copy with outdated content. Because the data is serialized or JSON, a plain database search-and-replace breaks it; it has to be rewritten by a tool that keeps the structure intact.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/cli/commands/search-replace/',
			),

			'link_depth_deep' => array(
				'why'    => __( 'Starting at the front page and following the links in the HTML of the scanned pages, the shortest path to this page is four clicks or longer. Pages in an assigned navigation menu were counted as one click away. The check stays silent unless the front page and the pages one click from it were read completely and link only to pages the scan knows, so that no unseen shortcut can exist.', 'technical-site-auditor' ),
				'impact' => __( 'Pages buried deep in the structure are found late by visitors, are crawled less often and receive little internal link value, so they tend to rank worse than their content deserves. One link from a page near the front page is usually enough to change that.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/links-crawlable',
			),

			'security_txt_missing' => array(
				'why'    => __( 'security.txt (RFC 9116) is a small text file at /.well-known/security.txt that tells security researchers where to report a vulnerability they found on your site. The file was requested here and in the legacy location /security.txt; neither answered with a text file that has a Contact line.', 'technical-site-auditor' ),
				'impact' => __( 'Without it, someone who finds a problem has to guess whom to tell, and reports end up in a general inbox or are never sent. The file is optional and has no effect on ranking or speed, which is why this is a notice. The address in it is public, so use a role address such as security@ rather than a personal one.', 'technical-site-auditor' ),
				'learn_more' => 'https://securitytxt.org/',
			),

			'security_txt_expired' => array(
				'why'    => __( 'The site\'s security.txt has an Expires date in the past. RFC 9116 makes the field mandatory so that stale contact details are not trusted for ever; after that date the file must be considered out of date.', 'technical-site-auditor' ),
				'impact' => __( 'Researchers and automated tools treat an expired security.txt as untrustworthy and may not use the contact in it, so a vulnerability report may never reach you.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.rfc-editor.org/rfc/rfc9116#name-expires',
			),

			'spf_too_many_lookups' => array(
				'why'    => __( 'An SPF check may cause at most 10 DNS lookups (RFC 7208, section 4.6.4). Every include, a, mx, exists, ptr and redirect in the record counts, and so does everything inside the records they include. This domain\'s record was followed to the end and needs more than 10, or includes itself in a loop.', 'technical-site-auditor' ),
				'impact' => __( 'A receiving mail server that hits the limit stops and returns a permanent error (permerror). SPF then fails for every message from the domain, DMARC can no longer pass on SPF, and mail from the site - order confirmations, password resets, contact forms - is more likely to be rejected or filed as spam.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.rfc-editor.org/rfc/rfc7208#section-4.6.4',
			),

			'author_archive_duplicate' => array(
				'why'    => __( 'On a site where only one person publishes, the author archive (/author/name/) lists exactly the same posts in the same order as the blog page.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines find two listings of the same content and may rank the author archive instead of the blog page. Redirecting it to the home page removes the duplicate and keeps any links it has earned.', 'technical-site-auditor' ),
			),

			'sitemap_too_large' => array(
				'why'    => __( 'The sitemaps protocol limits one sitemap file to 50,000 URLs and 50 MB uncompressed. Larger sites split their URLs over several files listed in a sitemap index.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines may reject an oversized sitemap or read only part of it, so URLs beyond the limit are discovered late or not at all. Very large files are also slow to generate and download on every crawl.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.sitemaps.org/protocol.html#index',
			),

			// =================================================================
			// AI Visibility (ai_visibility)
			// =================================================================

			'llms_txt_missing' => array(
				'why'    => __( 'llms.txt is a young, community-proposed convention (llmstxt.org): a Markdown file at your site root offering AI assistants a curated overview of your most important pages. Adoption is limited, and major search engines have stated they do not use it.', 'technical-site-auditor' ),
				'impact' => __( 'There is no SEO impact either way. Some AI tools read llms.txt, so publishing one may help AI assistants summarize and cite your site more accurately. It is an option to consider, not something your site lacks.', 'technical-site-auditor' ),
				'learn_more' => 'https://llmstxt.org/',
			),

			'ai_crawler_policy' => array(
				'why'    => __( 'robots.txt names none of the known AI crawlers (GPTBot, ClaudeBot, Google-Extended, PerplexityBot and others), so each of them follows the "User-agent: *" group. That is usually full access, and a full block when that group disallows the whole site. There is no objectively correct policy.', 'technical-site-auditor' ),
				'impact' => __( 'Allowing AI crawlers can increase how often AI assistants cite and link to your site. Blocking training crawlers limits use of your content as training data, while blocking assistant fetchers (ChatGPT-User, Claude-User, Perplexity-User) also stops live answers from quoting your pages. Naming the crawlers makes the choice explicit either way.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/overview-google-crawlers',
			),

			// =================================================================
			// URL Structure (urls)
			// =================================================================

			'url_too_long' => array(
				'why'    => __( 'Very long URLs are hard to share, may get truncated, and can indicate poor structure.', 'technical-site-auditor' ),
				'impact' => __( 'Long URLs are harder to read, share and remember, and may be cut off in some places. URL length is not a ranking problem in itself.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/url-structure',
			),

			'url_has_uppercase' => array(
				'why'    => __( 'URLs with uppercase letters can cause duplicate content if both versions work.', 'technical-site-auditor' ),
				'impact' => __( 'WordPress serves /Page and /page as the same post, so mixed-case links create duplicate URLs and split analytics data.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/url-structure',
			),

			'url_has_special_chars' => array(
				'why'    => __( 'Special characters in URLs can cause encoding issues and make URLs harder to share.', 'technical-site-auditor' ),
				'impact' => __( 'Some characters must be URL-encoded, making links messy and potentially breaking.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/url-structure',
			),

			'url_too_deep' => array(
				'why'    => __( 'The URL has many path segments (/a/b/c/d/...). Depth in the address itself is not a ranking factor, but deep paths often mirror deep category trees whose pages are many clicks from the home page.', 'technical-site-auditor' ),
				'impact' => __( 'What matters for crawling is click depth - how many links a visitor or crawler needs to reach the page - not the number of slashes. Shallower structures are easier to read and share; if the page is also hard to reach by navigation, linking it from a higher-level page helps more than renaming the URL.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#navigation',
			),

			'inconsistent_trailing_slash' => array(
				'why'    => __( 'This URL does not follow the site\'s trailing-slash convention. WordPress usually 301-redirects the other form, so this mostly points at a plugin that builds URLs without user_trailingslashit().', 'technical-site-auditor' ),
				'impact' => __( 'Links to the non-canonical form cost visitors and crawlers an extra redirect and can show up as duplicate URLs in analytics.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			// =================================================================
			// Redirects (redirects)
			// =================================================================

			'redirect_loop' => array(
				'why'    => __( 'A redirect loop occurs when URL A redirects to B, and B redirects back to A.', 'technical-site-auditor' ),
				'impact' => __( 'Browsers show an error and search engines can\'t access the content.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'redirect_chain' => array(
				'why'    => __( 'A redirect chain occurs when one redirect leads to another (A -> B -> C) before the final page is reached. Every hop is a separate request the browser or crawler has to wait for.', 'technical-site-auditor' ),
				'impact' => __( 'Each hop adds a round trip before the page starts loading, which is noticeable on mobile connections. Google follows a limited number of hops (up to 10) and passes signals through 301 redirects, so short chains are a speed and tidiness issue rather than a ranking loss; pointing the first redirect straight at the final URL removes the extra waits.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'redirect_to_404' => array(
				'why'    => __( 'A redirect points to a page that no longer exists (404).', 'technical-site-auditor' ),
				'impact' => __( 'Visitors following the old link land on an error page instead of the content they expected, and the value of links pointing at the old address is lost. Pointing the rule at a live page, or removing it so the old URL answers 404 or 410 honestly, resolves it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'should_be_301' => array(
				'why'    => __( 'This redirect uses a temporary status (302 or 307) although the move appears to be for good (a 301 or 308 is the status for that). A temporary redirect tells search engines the old address will come back.', 'technical-site-auditor' ),
				'impact' => __( 'With a temporary redirect, search engines may keep the old URL indexed instead of switching to the new one.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			// =================================================================
			// 404 Page (404_page)
			// =================================================================

			'404_returns_200' => array(
				'why'    => __( 'A 404 page must return HTTP status 404, not 200 OK. Returning 200 is called a "soft 404" and confuses search engines.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines cannot tell missing pages from real ones, so they keep crawling and may index error pages as thin content. Search Console reports them as soft 404s.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/crawling/docs/troubleshooting/http-status-codes',
			),

			'404_template_error' => array(
				'why'    => __( 'A request for a missing URL returned a server error (5xx) instead of the 404 page. The 404 template, or a plugin hooked into 404 requests, crashes - often a theme function or widget that assumes a post exists when none does.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors following a broken link see an error page instead of navigation, and search engines see 5xx answers, which they treat as a sign the site is unreliable and may crawl less. The PHP error log for that request usually names the failing file.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/templates/template-hierarchy/',
			),

			'404_redirects_instead' => array(
				'why'    => __( 'A request for a URL that does not exist came back as a redirect rather than HTTP 404. Redirecting every unknown URL - usually to the home page - hides broken links instead of surfacing them. You never learn which of your links are broken, and a visitor who followed a wrong one lands on a page that has nothing to do with what they asked for.', 'technical-site-auditor' ),
				'impact' => __( 'Search engines treat this as a soft 404: the URL keeps getting crawled, and the redirect target can be devalued because it does not answer the request that was made. A real 404 is the honest answer, and it is what makes broken links visible in Search Console and in this plugin - so restoring it is what turns your broken links from invisible into fixable.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/crawling/docs/troubleshooting/http-status-codes',
			),

			'404_no_navigation' => array(
				'why'    => __( 'The 404 page has no navigation menu or links back into the site, so a visitor who followed a broken link has nowhere to go but the back button.', 'technical-site-auditor' ),
				'impact' => __( 'Visitors who land on a dead end usually leave. A menu, a link to the home page and links to popular sections turn a broken link into a detour instead of an exit.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/templates/template-hierarchy/',
			),

			'404_no_search' => array(
				'why'    => __( 'The 404 page has no search form. Someone who followed an outdated link usually still wants the content, just at its new address.', 'technical-site-auditor' ),
				'impact' => __( 'A search box on the 404 page lets visitors find the moved or renamed page themselves. Block themes can add the Search block to the 404 template; classic themes can call get_search_form() in 404.php.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/templates/template-hierarchy/',
			),

			'four_oh_four_hits' => array(
				'why'    => __( 'A scan only finds the broken links on your own pages. This finding comes from the other direction: addresses that real visitors asked for and that answered "404 Not Found" - a page that was renamed or deleted, a link on another site, an old bookmark, a mistyped address in a newsletter or an ad. The plugin logs such requests (the address, how often and from which site, never an IP address) and reports an address once it was requested at least 3 times by at least 2 different visitors, so a single typo or a bot does not show up here.', 'technical-site-auditor' ),
				'impact' => __( 'Every one of these visits ended on an error page instead of the content the visitor came for, and most visitors leave at that point. When the address used to be a real page, the links pointing to it also stop counting for the page that replaced it until a 301 redirect connects the two. A redirect to the right page fixes both; an address with no replacement can stay a 404.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/301-redirects',
			),

			// =================================================================
			// Security (security)
			// =================================================================

			'ssl_error' => array(
				'why'    => __( 'HTTPS encrypts everything between the visitor and your server - logins, form submissions, cookies. On plain HTTP anyone on the network path (public Wi-Fi, a compromised router) can read or change pages in transit.', 'technical-site-auditor' ),
				'impact' => __( 'Browsers label HTTP pages "Not secure" and warn on every form, which costs trust and conversions; many modern browser features require HTTPS. HTTPS is also a light ranking signal for Google, but the browser warning is the real cost.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/why-https-matters/',
			),

			'wordpress_version_exposed' => array(
				'why'    => __( 'The generator meta tag and the ?ver= argument on core scripts and styles both show the exact WordPress version. Automated scanners use it to pick sites running versions with known vulnerabilities.', 'technical-site-auditor' ),
				'impact' => __( 'Hiding the version is minor hardening: it removes one easy signal but does not make an outdated site safe - keeping WordPress updated does. Both the generator tag and the core ?ver= values must be removed, otherwise the version stays visible.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'php_version_exposed' => array(
				'why'    => __( 'The X-Powered-By header reveals the exact PHP version, which tells attackers whether the server runs a PHP release with known vulnerabilities.', 'technical-site-auditor' ),
				'impact' => __( 'Removing the header is minor hardening with no downside. The real protection is running a supported PHP version.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/manual/en/ini.core.php#ini.expose-php',
			),

			'file_editing_enabled' => array(
				'why'    => __( 'WordPress allows editing theme and plugin files directly from the admin dashboard. If an attacker gains admin access, they can inject malicious code.', 'technical-site-auditor' ),
				'impact' => __( 'Anyone who gets into an administrator account - through a reused password or a stolen session - can insert a backdoor or malicious redirect from the browser without any file access. Switching the editors off removes that shortcut; it does not stop administrators installing plugins.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'xmlrpc_enabled' => array(
				'why'    => __( 'xmlrpc.php accepts username and password with every authenticated call, and system.multicall lets one request try hundreds of passwords. Many login-limit plugins only watch wp-login.php.', 'technical-site-auditor' ),
				'impact' => __( 'Blocking XML-RPC (or at least its authenticated methods) removes a brute-force channel that bypasses ordinary login protection. Check first that nothing still needs it: old Jetpack versions, the WordPress mobile apps without Application Passwords, and some desktop editors use it.', 'technical-site-auditor' ),
				'learn_more' => 'https://kinsta.com/blog/xmlrpc-php/',
			),

			'rest_api_user_enum' => array(
				'why'    => __( 'The public /wp-json/wp/v2/users endpoint lists the slug of every user with published posts. The slug is the login name unless it was changed.', 'technical-site-auditor' ),
				'impact' => __( 'Knowing valid usernames lets attackers concentrate brute-force attempts on real accounts. Restricting the endpoint to logged-in users does not affect the block editor.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/',
			),

			'debug_log_public' => array(
				'why'    => __( 'The PHP debug log is publicly downloadable. It records errors with full server paths, plugin and theme names, SQL fragments and sometimes e-mail addresses or request data.', 'technical-site-auditor' ),
				'impact' => __( 'The log hands attackers a map of the site\'s internals and of the plugins that throw errors. Moving it outside the web root and deleting the public copy closes the leak; already-downloaded content cannot be recalled.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/',
			),

			'readme_exists' => array(
				'why'    => __( 'readme.html in the WordPress root is public. In current WordPress releases it no longer contains the version number - it only confirms that the site runs WordPress.', 'technical-site-auditor' ),
				'impact' => __( 'Very low: WordPress can be identified in many other ways. Removing or blocking the file is tidy hardening; core updates restore it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'hsts_missing' => array(
				'why'    => __( 'Strict-Transport-Security tells browsers to use only HTTPS for your domain for a set time, so a visitor who types the address or follows an old http:// link cannot be downgraded to plain HTTP by an attacker on the network.', 'technical-site-auditor' ),
				'impact' => __( 'HSTS closes the first-request downgrade window. It is sticky: browsers refuse HTTP for the whole max-age, so start with a short value and add includeSubDomains only after every subdomain has a valid certificate.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Strict-Transport-Security',
			),

			'hsts_weak' => array(
				'why'    => __( 'An HSTS header is sent, but with a max-age below 180 days, with preload but without includeSubDomains, more than once, or over plain HTTP where browsers ignore it.', 'technical-site-auditor' ),
				'impact' => __( 'A short max-age lets the protection lapse for visitors who return less often than that; a preload token without includeSubDomains (and a one-year max-age) does not qualify for browser preload lists; HSTS on an http:// response has no effect. Fixing the value makes the protection you already intended actually work.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/Strict-Transport-Security',
			),

			'missing_x_content_type' => array(
				'why'    => __( 'X-Content-Type-Options: nosniff prevents browsers from MIME-sniffing responses.', 'technical-site-auditor' ),
				'impact' => __( 'MIME sniffing can lead to security vulnerabilities with uploaded files.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Content-Type-Options',
			),

			'missing_x_frame_options' => array(
				'why'    => __( 'X-Frame-Options prevents your site from being embedded in iframes (clickjacking).', 'technical-site-auditor' ),
				'impact' => __( 'Attackers could overlay invisible iframes to trick users into clicking malicious links.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Frame-Options',
			),

			'missing_referrer_policy' => array(
				'why'    => __( 'Referrer-Policy controls how much of the current URL is sent to other sites when visitors follow links or load third-party resources.', 'technical-site-auditor' ),
				'impact' => __( 'Current browsers already default to strict-origin-when-cross-origin, so the gain is mainly an explicit policy - and the option of a stricter one. Without it, older browsers or a looser policy set elsewhere can leak full URLs including query strings.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Referrer-Policy',
			),

			'csp_missing' => array(
				'why'    => __( 'No enforcing Content-Security-Policy was found. A CSP tells the browser which sources may load scripts, styles and frames, so code injected through a compromised plugin or an XSS hole is blocked instead of executed.', 'technical-site-auditor' ),
				'impact' => __( 'It is the strongest browser-side defence against injected scripts, but a full policy for an existing WordPress site is a project: theme, page-builder, analytics and consent scripts all have to be allowed, so build it in Report-Only mode first. A policy that only says upgrade-insecure-requests fixes mixed content and gives no script protection.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/CSP',
			),

			'deprecated_security_headers' => array(
				'why'    => __( 'The response sends X-XSS-Protection with the legacy auditor switched on, or Expect-CT. Neither header does anything in any current browser. X-XSS-Protection controlled the old built-in XSS auditor, which browser vendors removed - partly because the auditor itself could be abused to leak data or break pages that were not under attack. Expect-CT was retired once Certificate Transparency became mandatory for all publicly trusted certificates.', 'technical-site-auditor' ),
				'impact' => __( 'Removing them costs nothing and loses no protection, since there is none left to lose. The more useful signal is what their presence implies: a hardening snippet copied from an outdated guide, worth reading through as a whole. "X-XSS-Protection: 0" is not reported.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Reference/Headers/X-XSS-Protection',
			),

			'missing_permissions_policy' => array(
				'why'    => __( 'Permissions-Policy tells the browser which powerful features (camera, microphone, geolocation, payment and others) the page and any embedded frames may use.', 'technical-site-auditor' ),
				'impact' => __( 'An explicit policy limits what injected or third-party code can ask the visitor for. Keep the features your site really uses allowed: geolocation for maps and store locators, payment for some checkout integrations, camera or microphone for video calls.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Permissions-Policy',
			),

			'pingback_enabled' => array(
				'why'    => __( 'The site accepts incoming pingbacks through XML-RPC on posts whose pings are open. The "allow link notifications" setting only affects new posts; existing posts keep their own setting.', 'technical-site-auditor' ),
				'impact' => __( 'Almost all pingbacks are spam, and the pingback endpoint can be abused to make your server send requests to third parties (reflection/DDoS). Most sites lose nothing by switching them off.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'author_enumeration' => array(
				'why'    => __( 'Requesting /?author=N redirects to (or renders) the author archive, whose URL or page reveals the user slug - by default the login name. Walking N = 1, 2, 3 lists the accounts.', 'technical-site-auditor' ),
				'impact' => __( 'Attackers who know valid usernames only need to guess passwords. Blocking ?author=N for logged-out visitors (together with the REST users endpoint) removes the easiest way to collect them; author archives at /author/slug/ keep working.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'login_no_rate_limit' => array(
				'why'    => __( 'No login-protection plugin or known host-level protection was detected, so wp-login.php and xmlrpc.php may accept unlimited password attempts. Protection in a firewall, CDN or fail2ban outside WordPress is invisible to this check.', 'technical-site-auditor' ),
				'impact' => __( 'Rate limiting makes brute-force attacks impractical and reduces the server load they cause. If your host already limits login attempts, this notice can be ignored.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'directory_listing' => array(
				'why'    => __( 'Directory listing allows anyone to browse your folders and see every file. This exposes your site structure, backup files, and potentially sensitive information.', 'technical-site-auditor' ),
				'impact' => __( 'Anyone can browse the listed folder and download every file in it - including files never linked from the site, such as old exports, private PDFs or backup archives placed in uploads.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'install_php_accessible' => array(
				'why'    => __( 'wp-admin/install.php answers publicly. On an installed site it only prints "Already Installed", so this is not an open hole by itself.', 'technical-site-auditor' ),
				'impact' => __( 'Low. Blocking install.php and setup-config.php removes a needless public entry point that would become the installer if the database tables were ever lost or emptied.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'admin_user_exists' => array(
				'why'    => __( 'The username "admin" is the first one attackers try in brute force attacks. Using "admin" means attackers only need to guess your password, not your username.', 'technical-site-auditor' ),
				'impact' => __( 'Brute-force tools try "admin" first, so the attacker only has to guess the password. The risk is highest when this account has the Administrator or Editor role.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'blog_public_discouraged' => array(
				'why'    => __( 'The "Discourage search engines from indexing this site" checkbox (Settings -> Reading) adds a sitewide noindex tag and disables the XML sitemap. It is the single most damaging indexing setting in WordPress and is meant only for sites under development.', 'technical-site-auditor' ),
				'impact' => __( 'Turning indexing back on lets search engines crawl and rank the site again; sites launched with the setting still on can stay invisible in Google for weeks. On a staging or development copy the setting is intended and should stay on.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/settings-reading-screen/',
			),

			'registration_default_role' => array(
				'why'    => __( '"Anyone can register" is on and new accounts get a role that can publish, upload files or manage the site (for example Author, Editor, Shop Manager or Administrator). Bots find open registration forms within hours.', 'technical-site-auditor' ),
				'impact' => __( 'Any visitor can create an account that publishes spam, uploads files or - with an editor or administrator role - takes over the site. Open registration with the Subscriber or Customer role is safe.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/settings-general-screen/',
			),

			'wp_config_permissions' => array(
				'why'    => __( 'wp-config.php holds the database credentials and secret keys. It is world-writable (for example 0666 or 0777), so every account on the server can change it.', 'technical-site-auditor' ),
				'impact' => __( 'On shared hosting another tenant - or malware in another account - could rewrite the file and take over the site and database. 0640 or 0600 limits it to your account and the web server.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/server/file-permissions/',
			),

			'uploads_php_execution' => array(
				'why'    => __( 'The uploads directory is where attackers most often plant PHP backdoors, usually through an insecure upload form or a vulnerable plugin. If the server will execute PHP files from uploads, one uploaded file becomes full remote code execution. Note: this is a static check of protective rules, not a live exploit test.', 'technical-site-auditor' ),
				'impact' => __( 'Blocking PHP execution in uploads neutralizes the most common malware-dropper technique: even if an attacker manages to upload a PHP file, the server refuses to run it. Legitimate uploads (images, PDFs) are unaffected - they never need to execute PHP.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'sensitive_files_exposed' => array(
				'why'    => __( 'A file that should never be public is served over HTTP and its content was confirmed: an environment file, Git metadata, a wp-config.php backup, a database dump, a phpinfo() page or the Adminer database tool. Automated scanners request these exact file names on every site.', 'technical-site-auditor' ),
				'impact' => __( 'Environment files, config backups and dumps hand out database passwords, API keys and user data directly; Git metadata can let the whole source be downloaded; phpinfo pages and Adminer reveal configuration or offer a database login. Delete the file, block the pattern, and rotate any secret that was in it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'default_salts' => array(
				'why'    => __( 'The eight authentication keys and salts in wp-config.php sign login cookies and nonces. One or more is missing, still the sample phrase, shorter than 32 characters or identical to another.', 'technical-site-auditor' ),
				'impact' => __( 'WordPress replaces missing or sample keys with random values kept in the database, so logins still work - but then anyone who can read the database (an SQL injection, a leaked backup) can forge login cookies. Short custom keys are used as they are and are weaker still. Generating fresh keys logs everyone out once.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#security-keys',
			),

			'php_errors_displayed' => array(
				'why'    => __( 'PHP warnings or errors are printed into the page HTML, or the site is configured to print them (display_errors / WP_DEBUG_DISPLAY) in production.', 'technical-site-auditor' ),
				'impact' => __( 'Visible errors reveal server paths and plugin names to anyone, break page layouts and can corrupt JSON or AJAX responses. Hiding them from visitors (and logging them privately instead) loses nothing.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/',
			),

			'https_redirect_missing' => array(
				'why'    => __( 'The site also answers with full content on http:// or on the www / non-www variant of the domain, instead of sending one 301 redirect to the address in Settings -> General.', 'technical-site-auditor' ),
				'impact' => __( 'Two live copies split links and ranking signals between addresses and can be indexed as duplicates; visitors reaching the http:// copy get no encryption. A single 301 redirect consolidates everything on the canonical address.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/https/',
			),

			// =================================================================
			// Server & Hosting (server)
			// =================================================================

			'php_version_eol' => array(
				'why'    => __( 'The PHP branch this site runs has reached end of life: the PHP project no longer publishes fixes for it, not even for security vulnerabilities. Any flaw found from now on stays open on this server.', 'technical-site-auditor' ),
				'impact' => __( 'Unpatched PHP vulnerabilities can be used against the whole site, and plugin and theme authors drop support for end-of-life branches, so updates start to fail or are withheld. Moving to a supported branch also makes the site faster.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/supported-versions.php',
			),

			'php_version_old' => array(
				'why'    => __( 'This PHP branch is in its security-only phase: the PHP project still fixes security problems but no longer fixes ordinary bugs, and security support ends on the date shown. The fully supported branches are listed in the details.', 'technical-site-auditor' ),
				'impact' => __( 'Nothing breaks today, but bugs in PHP itself stay unfixed, and once security support ends the site runs on an unpatched runtime. Plan the upgrade before that date; newer branches are also faster.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/supported-versions.php',
			),

			'memory_limit_low' => array(
				'why'    => __( 'PHP stops a request with a fatal error when it needs more memory than memory_limit allows. WooCommerce, page builders, imports and image processing are the usual cases that need more than a basic limit.', 'technical-site-auditor' ),
				'impact' => __( 'Pages or admin actions can fail with "Allowed memory size exhausted" or a blank screen, often only on the heaviest pages or during imports and updates. The value is read from the PHP configuration as it was before the scan changed anything.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#increasing-memory-allocated-to-php',
			),

			'max_execution_low' => array(
				'why'    => __( 'PHP ends any request that runs longer than max_execution_time. The value is read from the PHP configuration before the scan raised it for its own work.', 'technical-site-auditor' ),
				'impact' => __( 'Long tasks such as imports, backups, large updates and image regeneration can stop halfway when they cannot extend their own time limit. Normal page views are not affected.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/manual/en/info.configuration.php#ini.max-execution-time',
			),

			'opcache_disabled' => array(
				'why'    => __( 'OPcache keeps compiled PHP code in memory. Without it PHP reads and compiles every WordPress, plugin and theme file again on every request.', 'technical-site-auditor' ),
				'impact' => __( 'Pages are generated noticeably slower and the server uses more CPU, which also limits how many visitors it can serve at once. This check is skipped in WP-CLI/system-cron scans, where OPcache is normally off.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/manual/en/book.opcache.php',
			),

			'gzip_disabled' => array(
				'why'    => __( 'The server sent the homepage without text compression. Gzip, Brotli or zstd usually shrink HTML, CSS and JavaScript to a third of their size or less.', 'technical-site-auditor' ),
				'impact' => __( 'Uncompressed pages take longer to download, especially on mobile connections, and that delays the first render. Compression is a server setting with no visible effect on the site itself.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-text-compression/',
			),

			'http2_disabled' => array(
				'why'    => __( 'The connection to your site negotiated HTTP/1.1. Under HTTP/1.1 a browser opens a handful of connections per host and sends requests over them largely one at a time, so a page with many CSS, JS, image and font files spends much of its load waiting in queues. HTTP/2 multiplexes every request over a single connection and compresses headers; HTTP/3 does the same over QUIC, which also survives packet loss and network changes better - useful on mobile.', 'technical-site-auditor' ),
				'impact' => __( 'The more separate files a page loads, the more HTTP/2 or HTTP/3 helps - a heavily optimized site with few bundled assets will notice less. Both are negotiated automatically, so nothing in WordPress needs changing and there is no compatibility risk: browsers that do not support them fall back to HTTP/1.1. Note that this is detected from the connection this scan made, so a CDN or proxy in front of your site is what determines the answer.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Evolution_of_HTTP',
			),

			'ssl_expiring' => array(
				'why'    => __( 'The HTTPS certificate is close to its expiry date and has not been renewed at the point where automatic renewal normally happens (about a third of its lifetime before expiry), which suggests renewal is failing.', 'technical-site-auditor' ),
				'impact' => __( 'When the certificate expires, browsers block the site with a full-page security warning, and payments, APIs and webhooks stop working until it is replaced. Behind a CDN or proxy this check sees the edge certificate.', 'technical-site-auditor' ),
				'learn_more' => 'https://letsencrypt.org/docs/',
			),

			'ssl_certificate_invalid' => array(
				'why'    => __( 'The certificate the server presents for this hostname is expired, not yet valid, issued for another name, self-signed, or its chain could not be verified against the public root certificates that ship with WordPress.', 'technical-site-auditor' ),
				'impact' => __( 'Browsers show a full-page warning or refuse the connection for the first four cases. A certificate that cannot be verified because of a missing intermediate often still works in desktop browsers, but payment gateways, API clients, webhooks and some mobile devices reject it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/https/',
			),

			'tls_version_outdated' => array(
				'why'    => __( 'The HTTPS connection to this site negotiated TLS 1.0 or TLS 1.1. A TLS handshake always settles on the newest version both sides support, so ending up on 1.0 or 1.1 means the server had nothing newer to offer. Both versions depend on cryptography that is no longer considered safe, and all major browsers removed support for them in 2020.', 'technical-site-auditor' ),
				'impact' => __( 'On current browsers, visitors can be met by a hard error page instead of your site - not a warning they can click past. PCI DSS also requires TLS 1.2 or newer wherever card payments are handled. Enabling TLS 1.2 and 1.3 is a configuration change with no visible effect on the site itself; the only clients that lose access are ones that cannot reach a modern browser anyway.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.ssllabs.com/ssltest/',
			),

			'wordpress_outdated' => array(
				'why'    => __( 'A newer WordPress release is available. Minor releases contain security and maintenance fixes; major releases add features and keep the site compatible with current plugins.', 'technical-site-auditor' ),
				'impact' => __( 'Once a security release is published its fixes are public, and attackers scan for sites that have not updated. Running behind also makes plugins and themes that need newer WordPress stop updating.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/updating-wordpress/',
			),

			// =================================================================
			// System Health (system_health)
			// =================================================================

			'no_smtp_configured' => array(
				'why'    => __( 'This is a heuristic: no SMTP plugin or email-service integration was detected, and no recent test e-mail showed SMTP in use, so the site most likely hands email to the server\'s own mail() function. Mail configured in custom code or at server level cannot always be seen by this check, so treat it as a hint.', 'technical-site-auditor' ),
				'impact' => __( 'Mail sent through a web server\'s mail() is unauthenticated and often lands in spam or is rejected without notice, which affects password resets, order emails and form notifications. An SMTP or transactional email service authenticates the mail and lets you see whether it was delivered.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_mail/',
			),

			'loopback_failed' => array(
				'why'    => __( 'A request from the server to the site\'s own homepage failed. WordPress uses such loopback requests to start WP-Cron and for Site Health tests and background processing.', 'technical-site-auditor' ),
				'impact' => __( 'Scheduled posts, automatic updates, email queues and other background tasks may not run, and some plugins report errors. A 401 means HTTP password protection is blocking the server from reaching itself.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/',
			),

			'rest_api_disabled' => array(
				'why'    => __( 'The REST API did not answer correctly. The block editor, Site Editor, Site Health and many plugins use it. An API that is only restricted to logged-in users is not reported, because the editor works fine with that.', 'technical-site-auditor' ),
				'impact' => __( 'Editing in the block editor, saving posts and plugin features that use the API can fail with errors such as "The response is not a valid JSON response".', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/',
			),

			'php_modules_missing' => array(
				'why'    => __( 'Some PHP extensions are not loaded. WordPress strictly requires only json and mysqli; the others (cURL, DOM, mbstring, intl, Imagick or GD, Zip, Exif, OpenSSL, Fileinfo, XML) are recommended because core and plugins use them when available.', 'technical-site-auditor' ),
				'impact' => __( 'A missing required extension stops WordPress. Missing recommended ones disable or slow specific features: no image resizing without Imagick or GD, slower HTTP requests without cURL, and broken multibyte text handling without mbstring.', 'technical-site-auditor' ),
				'learn_more' => 'https://make.wordpress.org/hosting/handbook/server-environment/',
			),

			'no_default_theme' => array(
				'why'    => __( 'No WordPress default theme is installed. When the active theme fails, WordPress switches to its default theme (WP_DEFAULT_THEME, currently the theme named in the details).', 'technical-site-auditor' ),
				'impact' => __( 'Without a fallback, a broken theme can leave the site and the Themes screen unusable until a theme is uploaded by SFTP. One installed default theme is enough; extra unused themes are reported by the cleanup checks.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/getting-started/',
			),

			'wporg_not_reachable' => array(
				'why'    => __( 'Your site cannot connect to WordPress.org. This connection is required for checking updates, downloading plugins/themes, and verifying core file integrity.', 'technical-site-auditor' ),
				'impact' => __( 'You won\'t receive notifications about security updates. Installing plugins and themes from the directory will fail. Your site may become vulnerable.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/site-health-screen/',
			),

			'core_files_modified' => array(
				'why'    => __( 'One or more WordPress core files have been modified from their original state. This could indicate a hack, malware injection, or unauthorized changes.', 'technical-site-auditor' ),
				'impact' => __( 'Modified core files could contain malicious code (backdoors, spam injectors, redirects). Even benign modifications will be overwritten on WordPress updates.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'cron_overdue' => array(
				'why'    => __( 'WP-Cron events that have a working callback are well past their scheduled time. Events without any callback are ignored here; the cleanup checks report those as orphaned.', 'technical-site-auditor' ),
				'impact' => __( 'Scheduled posts publish late, backups and cleanups do not run on time, and update and email tasks pile up. On low-traffic sites or with DISABLE_WP_CRON set, only a server cron job keeps them on schedule.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/cron/',
			),

			'auto_updates_disabled' => array(
				'why'    => __( 'WordPress will not install minor core releases (maintenance and security fixes) automatically. The details name the setting, constant or filter that causes it.', 'technical-site-auditor' ),
				'impact' => __( 'Security fixes wait until someone updates by hand, while the vulnerability they fix is already public. Major-version updates are a separate setting and are not affected.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/upgrade/upgrading/#automatic-background-updates',
			),

			'abilities_secret_settings' => array(
				'why'    => __( 'WordPress 7.2 lets AI agents and connected clients read site settings through the Abilities API. A setting is only readable when the code that registers it opts in with show_in_abilities; core does that for harmless settings such as the site title and time zone.', 'technical-site-auditor' ),
				'impact' => __( 'An exposed API key, token or password is included in what the agent reads, and with that sent to the AI provider behind it and possibly stored in its logs. Anyone who gets hold of it there can use the service the key belongs to (payments, e-mail, storage) at your expense. Only an administrator-level connection can read settings, so this is a leak towards third parties, not a hole in the site itself.', 'technical-site-auditor' ),
				'learn_more' => 'https://make.wordpress.org/core/2026/11/24/core-abilities-for-content-users-and-settings-in-wordpress-7-2/',
			),

			'auto_updates_blocked_by_vcs' => array(
				'why'    => __( 'WordPress looks for a version-control folder or file (.git, .svn, .hg, .bzr) in the site folder and in every folder above it. When it finds one it treats the site as deployed from a repository and switches every background update off.', 'technical-site-auditor' ),
				'impact' => __( 'On a site that is deployed from Git this is intended. On any other site it means security releases, and plugin or theme auto-updates that are switched on, never install - while the Updates screen still says automatic updates are enabled. A forgotten .git folder, or a repository in the hosting account above the site, is enough.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/upgrade/upgrading/#automatic-background-updates',
			),

			'email_dns_records' => array(
				'why'    => __( 'No SPF and/or DMARC record was found for the domain your site sends email from. Gmail and Yahoo require every sender to pass SPF or DKIM, and bulk senders (thousands of messages a day) also need DMARC.', 'technical-site-auditor' ),
				'impact' => __( 'Without SPF (and DKIM) mail from your site is far more likely to go to spam or be rejected. DMARC tells receivers what to do with mail that fails, and makes it harder for others to send mail that pretends to be from your domain.', 'technical-site-auditor' ),
				'learn_more' => 'https://support.google.com/mail/answer/81126',
			),

			'email_dns_syntax' => array(
				'why'    => __( 'An SPF or DMARC record exists but is broken or permissive: more than one SPF record, an SPF record ending in +all or ?all, more than one DMARC record, or a DMARC record without a valid p= policy.', 'technical-site-auditor' ),
				'impact' => __( 'Several SPF records make SPF fail for every message, and duplicate or policy-less DMARC records are ignored. +all lets any server in the world send as your domain. In all these cases the records stop helping delivery and give no spoofing protection.', 'technical-site-auditor' ),
				'learn_more' => 'https://support.google.com/mail/answer/81126',
			),

			'email_mx_missing' => array(
				'why'    => __( 'The domain in the From address of your site\'s email has no MX record and no A/AAAA record that could serve as one, or it publishes a null MX that says it accepts no mail at all.', 'technical-site-auditor' ),
				'impact' => __( 'Mail sent from this domain cannot receive bounces or replies, so failed deliveries go unnoticed and customers who answer an order or form e-mail reach no one. Many receiving servers check that the sender\'s domain can receive mail and reject or spam-folder mail from one that cannot.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.rfc-editor.org/rfc/rfc7505',
			),

			'email_dkim_not_found' => array(
				'why'    => __( 'No DKIM key was found for your sending domain at the selector names mail providers commonly use. This is a heuristic: DKIM keys are published under a provider-chosen selector that cannot be listed, so a key under a custom name is not seen.', 'technical-site-auditor' ),
				'impact' => __( 'Without DKIM, receivers can only use SPF to check your mail, and SPF breaks when mail is forwarded. Gmail and Yahoo require SPF or DKIM on all mail and both for bulk senders, and DMARC passes far more reliably with an aligned DKIM signature, so unsigned mail is more likely to land in spam.', 'technical-site-auditor' ),
				'learn_more' => 'https://support.google.com/a/answer/174124',
			),

			'email_send_failed' => array(
				'why'    => __( 'The last e-mail WordPress tried to send - the test e-mail or a message sent from the admin area or a scheduled task - failed with the error shown, and nothing has been sent successfully since.', 'technical-site-auditor' ),
				'impact' => __( 'Password resets, new-user notifications, order confirmations and contact-form messages are probably not going out, and nobody is told: the visitor sees "message sent" while the mail never left the server.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/hooks/wp_mail_failed/',
			),

			'theme_closed_on_wporg' => array(
				'why'    => __( 'The active theme or its parent was served by the WordPress.org theme directory on this site before and is no longer listed there. Themes are suspended for security problems or guideline violations, or removed at the author\'s request; the reason is not published.', 'technical-site-auditor' ),
				'impact' => __( 'The theme no longer receives updates through WordPress, so any security fix the author releases will not reach this site automatically. If it was removed for a vulnerability, that vulnerability stays open.', 'technical-site-auditor' ),
			),

			'theme_abandoned' => array(
				'why'    => __( 'The active theme or its parent has had no release on WordPress.org for more than two years.', 'technical-site-auditor' ),
				'impact' => __( 'Old themes miss fixes for newer WordPress and PHP versions and for security problems found since. The site may keep working, but the risk grows with each WordPress release.', 'technical-site-auditor' ),
			),

			'theme_update_overdue' => array(
				'why'    => __( 'WordPress reports an update for the active theme or its parent that has not been installed.', 'technical-site-auditor' ),
				'impact' => __( 'Theme updates often contain security and compatibility fixes, and once they are published the fixed problems are public. Direct edits to the theme\'s files are overwritten by an update, so move them to a child theme first.', 'technical-site-auditor' ),
			),

			'child_theme_parent_missing' => array(
				'why'    => __( 'The active theme is a child theme, but the parent theme named in its style.css Template header is not installed.', 'technical-site-auditor' ),
				'impact' => __( 'A child theme cannot work without its parent: pages can render without styles or templates or fail completely, and WordPress marks the theme as broken in Appearance -> Themes.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/advanced-topics/child-themes/',
			),

			'theme_vulnerable' => array(
				'why'    => __( 'A public vulnerability database lists a security flaw whose affected versions include the installed version of the active theme or its parent theme. Theme code runs on every page of the site, and published flaws are scanned for automatically. The match is made on the version number alone, so read the linked advisory to see what the flaw allows.', 'technical-site-auditor' ),
				'impact' => __( 'Updating the theme to the fixed version closes the flaw. Where no fixed version exists, switching to a maintained theme is the only way to close it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			// =================================================================
			// Plugin Hygiene (plugin_hygiene)
			// =================================================================

			'plugin_closed_on_wporg' => array(
				'why'    => __( 'These plugins have been closed in the WordPress.org directory and no longer receive updates from it. WordPress.org states a reason for most closures (for example "Security Issue" or "Author Request"); a security closure means a known vulnerability may be unpatched.', 'technical-site-auditor' ),
				'impact' => __( 'Replacing a plugin closed for security removes a known attack target. For other closure reasons the risk grows over time, because the plugin will not be adapted to future WordPress and PHP changes.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/',
			),

			'plugin_abandoned' => array(
				'why'    => __( 'These plugins have not been updated on WordPress.org for over 2 years. Long-unmaintained plugins accumulate unpatched security issues, deprecated PHP code, and incompatibilities with current WordPress.', 'technical-site-auditor' ),
				'impact' => __( 'Replacing abandoned plugins with maintained alternatives reduces security risk and future breakage when WordPress or PHP is upgraded.', 'technical-site-auditor' ),
			),

			'plugin_untested_wp' => array(
				'why'    => __( 'The authors of these plugins have not verified compatibility with a recent WordPress version - their "Tested up to" value is 3 or more major releases behind what this site runs. That signals low maintenance activity.', 'technical-site-auditor' ),
				'impact' => __( 'Confirming or restoring compatibility prevents subtle breakage with newer WordPress APIs, the block editor and current PHP versions.', 'technical-site-auditor' ),
			),

			'plugin_update_overdue' => array(
				'why'    => __( 'These plugins have updates available that are not installed. Updates often contain security fixes, and once a fix is public, the vulnerability it patches is public too. Updates marked "blocked" need a newer PHP or WordPress first.', 'technical-site-auditor' ),
				'impact' => __( 'Installing pending updates closes known vulnerabilities and is one of the most valuable, lowest-effort security actions on any WordPress site.', 'technical-site-auditor' ),
			),

			'plugin_requirements_conflict' => array(
				'why'    => __( 'The installed version of these plugins declares a minimum PHP or WordPress version that this site does not meet, so parts of the plugin may fail.', 'technical-site-auditor' ),
				'impact' => __( 'Upgrading PHP or WordPress removes the mismatch, and usually improves speed and security too. Until then the plugin may break in specific code paths that are hard to trace.', 'technical-site-auditor' ),
			),

			'plugin_not_in_directory' => array(
				'why'    => __( 'These plugins could not be matched to the WordPress.org directory, so their update status cannot be checked there. Commercial and custom plugins are normal here; a plugin that was closed before this site was first checked can also appear.', 'technical-site-auditor' ),
				'impact' => __( 'Knowing which plugins fall outside WordPress.org\'s update system lets you make sure each one has its own update path (vendor license or a responsible developer).', 'technical-site-auditor' ),
			),

			'plugin_vulnerable' => array(
				'why'    => __( 'A public vulnerability database lists a security flaw whose affected versions include the version of this plugin installed here. Once a flaw is published, attackers scan for sites that still run an affected version; most hacked WordPress sites are entered through a known flaw in an outdated plugin. The match is made on the version number alone, so read the linked advisory to see what the flaw allows and who can use it.', 'technical-site-auditor' ),
				'impact' => __( 'Updating to the fixed version closes the flaw. Where no fixed version exists, removing the plugin is the only way to close it. An inactive plugin does not run inside WordPress, but its files can still be requested directly, so deleting it removes the risk completely.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			// =================================================================
			// Database Health (database)
			// =================================================================

			'myisam_tables' => array(
				'why'    => __( 'MyISAM is an older storage engine. InnoDB is faster, more reliable, and supports transactions.', 'technical-site-auditor' ),
				'impact' => __( 'MyISAM tables can cause performance issues, data corruption, and don\'t support row-level locking.', 'technical-site-auditor' ),
				'learn_more' => 'https://dev.mysql.com/doc/refman/8.0/en/innodb-storage-engine.html',
			),

			'large_autoload' => array(
				'why'    => __( 'Options marked for autoloading are read from the database and kept in memory on every request, whether or not the page needs them. Plugins often store large caches or logs this way and leave them autoloaded.', 'technical-site-auditor' ),
				'impact' => __( 'Autoloaded options are read on every request, so a large set adds memory and query time to every page and admin screen. WordPress\'s Site Health warns above 800 KB; sites with a persistent object cache are less affected.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/get_option/',
			),

			'expired_transients' => array(
				'why'    => __( 'WordPress deletes expired transients once a day. A large pile, or transients that have been expired for over a week, means that daily cleanup is not running, usually because WP-Cron does not run.', 'technical-site-auditor' ),
				'impact' => __( 'The rows only waste space in the options table, but the stalled cleanup is the real finding: other scheduled tasks (updates, trash, scheduled posts) are probably not running either.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/apis/transients/',
			),

			'orphaned_postmeta' => array(
				'why'    => __( 'Post meta rows whose post no longer exists. A few are normal after imports and deletions; hundreds or thousands usually come from plugins that delete posts directly in the database.', 'technical-site-auditor' ),
				'impact' => __( 'Removing them shrinks the postmeta table and its indexes, which helps meta queries and backups on large sites. Small numbers make no measurable difference.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/delete_post_meta/',
			),

			'orphaned_usermeta' => array(
				'why'    => __( 'User meta rows whose user no longer exists, usually left by plugins or direct database deletions.', 'technical-site-auditor' ),
				'impact' => __( 'Removing them shrinks the usermeta table. The effect is small unless there are many thousands of rows.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/delete_user_meta/',
			),

			'excessive_spam' => array(
				'why'    => __( 'Spam comments in the database waste storage space and slow down comment queries.', 'technical-site-auditor' ),
				'impact' => __( 'Large spam tables affect admin performance, especially on pages listing comments.', 'technical-site-auditor' ),
				'learn_more' => 'https://akismet.com/',
			),

			'excessive_trash' => array(
				'why'    => __( 'Many posts are in the trash. WordPress empties it after 30 days (EMPTY_TRASH_DAYS), but only while WP-Cron runs; items older than that mean the scheduled cleanup has stopped.', 'technical-site-auditor' ),
				'impact' => __( 'Trashed posts keep their meta, revisions and attachments in the database. Emptying the trash, and fixing WP-Cron if items are older than the window, keeps the database lean.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_delete_post/',
			),

			'excessive_revisions' => array(
				'why'    => __( 'WordPress stores a full copy of a post each time it is saved, without a limit unless WP_POST_REVISIONS is set. Autosaves are not counted here.', 'technical-site-auditor' ),
				'impact' => __( 'Revisions often outnumber real content many times over, which enlarges the posts table, backups and the revisions screen. With a limit set, WordPress trims each post\'s older revisions the next time it is saved.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#revision-limits',
			),

			'fragmented_tables' => array(
				'why'    => __( 'Database tables fragment over time as data is added, updated, and deleted.', 'technical-site-auditor' ),
				'impact' => __( 'Fragmentation can slow down queries. Optimization reclaims wasted space.', 'technical-site-auditor' ),
				'learn_more' => 'https://dev.mysql.com/doc/refman/8.0/en/optimize-table.html',
			),

			'action_scheduler_bloat' => array(
				'why'    => __( 'Action Scheduler (used by WooCommerce and many other plugins) keeps a log row for every background job. Completed jobs are purged after 30 days, but failed and canceled jobs stay, and busy stores can collect hundreds of thousands of rows.', 'technical-site-auditor' ),
				'impact' => __( 'A smaller table makes the queue runner\'s queries, the Scheduled Actions screen and backups faster. The queue runs from WP-Cron and async requests, not on every page view, so visitors rarely notice the bloat directly.', 'technical-site-auditor' ),
				'learn_more' => 'https://actionscheduler.org/admin/',
			),

			'tables_not_utf8mb4' => array(
				'why'    => __( 'Some of this site\'s tables still use utf8 (utf8mb3) or latin1. Those character sets cannot store four-byte characters such as emoji and some Asian scripts, so WordPress either strips them or the save fails.', 'technical-site-auditor' ),
				'impact' => __( 'Converting to utf8mb4 lets every table store any character your editors and visitors type, and matches what WordPress has used for new installs since 4.2. The conversion rewrites each table, so take a backup and run it outside busy hours.', 'technical-site-auditor' ),
			),

			// =================================================================
			// Cleanup & Optimization (cleanup)
			// =================================================================

			'comments_enabled' => array(
				'why'    => __( 'New posts accept comments, but the site has never approved a single comment.', 'technical-site-auditor' ),
				'impact' => __( 'Open comment forms attract spam bots and add comment queries to uncached page views. If you do not use comments, closing them removes that work; if you want comments later you can reopen them.', 'technical-site-auditor' ),
			),

			'orphaned_cron_events' => array(
				'why'    => __( 'Some scheduled events have no code attached to them, usually because the plugin that scheduled them was removed without cleaning up. Some plugins attach their code only while cron runs, so a missing handler is a hint, not proof.', 'technical-site-auditor' ),
				'impact' => __( 'An event without a handler does nothing when it runs: it causes no PHP errors. The cost is a slightly larger cron option that WordPress loads on every request, so removing confirmed leftovers is housekeeping, not a fix for a fault.', 'technical-site-auditor' ),
			),

			'inactive_themes' => array(
				'why'    => __( 'More than one inactive theme is installed. Keeping one recent default theme as a fallback is useful; the rest is code that still has to be updated.', 'technical-site-auditor' ),
				'impact' => __( 'Vulnerable files in an inactive theme can still be requested directly, so every extra theme is something to keep patched. Deleting the ones you do not need removes that work and risk.', 'technical-site-auditor' ),
			),

			'default_themes_unused' => array(
				'why'    => __( 'More than one inactive WordPress default theme (Twenty Twenty-Five, Twenty Twenty-Four and so on) is installed. Keeping one recent default theme is useful as the fallback WordPress switches to if the active theme breaks; the others serve no purpose.', 'technical-site-auditor' ),
				'impact' => __( 'Every installed theme has to be kept updated, and vulnerable files in an inactive theme can still be requested directly. Deleting all but one default theme removes that upkeep without losing the fallback.', 'technical-site-auditor' ),
			),

			'auto_drafts_exist' => array(
				'why'    => __( 'WordPress creates an empty auto-draft each time someone opens "Add New" and deletes the ones older than 7 days once a day. Auto-drafts older than that mean the daily cleanup is not running.', 'technical-site-auditor' ),
				'impact' => __( 'The rows themselves are harmless; the stalled cleanup is the finding. Fix WP-Cron so this and the other scheduled maintenance tasks run again.', 'technical-site-auditor' ),
			),

			// =================================================================
			// WooCommerce store setup & security (woocommerce_setup)
			// =================================================================

			'wc_pages_missing' => array(
				'why'    => __( 'WooCommerce needs a published page for each of Cart, Checkout and My account. One of them is not selected under WooCommerce -> Settings -> Advanced -> Page setup, or the selected page has been trashed, deleted or set back to draft or private. "View cart" links, the redirect after adding to the cart, the checkout button and the account and password-reset links in WooCommerce emails all point at these pages.', 'technical-site-auditor' ),
				'impact' => __( 'Without the cart or checkout page no order can be placed, which is why that case is critical; without My account customers cannot log in, see orders or reset passwords. Restoring the pages puts the purchase flow and customer self-service back together.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/woocommerce-pages/',
			),

			'wc_terms_page_missing' => array(
				'why'    => __( 'No published page is selected as the terms and conditions under WooCommerce -> Settings -> Advanced -> Page setup. When one is set, the classic checkout shows an acceptance checkbox linking to it and the block checkout\'s Terms and Conditions block links to it. The check only looks at the setting and whether the page is published, not at what the page says.', 'technical-site-auditor' ),
				'impact' => __( 'Showing customers your conditions of sale before they order gives both sides a clear basis when a delivery, return or refund is disputed, and in many markets you must provide this information before the contract is made.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/woocommerce-pages/',
			),

			'privacy_page_missing' => array(
				'why'    => __( 'WordPress has no published page selected as the privacy policy under Settings -> Privacy (either none is selected, or the selected page is a draft, private, trashed or deleted). WooCommerce links to that page from checkout and from its account and registration forms, and a store always collects personal data - names, addresses, email addresses and order history.', 'technical-site-auditor' ),
				'impact' => __( 'A published privacy policy tells customers what you collect and why at the points where you ask for their data. Privacy laws such as the GDPR and CCPA require that disclosure.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/settings-privacy-screen/',
			),

			'no_payment_gateway' => array(
				'why'    => __( 'None of the payment methods registered on this store is switched on. The check reads each method\'s own enabled setting rather than what happens to be available for a given cart, so this is not a currency or cart-contents quirk. A store with no published products is reported as a warning, because nobody can reach checkout yet.', 'technical-site-auditor' ),
				'impact' => __( 'Customers can fill their cart and reach checkout, but there is nothing to pay with, so every order attempt is lost. Enabling one method completes the purchase flow.', 'technical-site-auditor' ),
			),

			'tax_not_configured' => array(
				'why'    => __( 'The store has published products and either "Enable tax rates and calculations" is off, or it is on but no tax rate exists in any tax class (and no automated tax service was detected). The check can see the settings only - it cannot know whether your business must charge tax, so the "taxes off" case is a notice; taxes switched on with no rates is a warning, because that combination is never intended.', 'technical-site-auditor' ),
				'impact' => __( 'If you are required to collect tax, configured rates mean the right amount is charged at checkout and recorded on each order instead of being missing from your revenue.', 'technical-site-auditor' ),
			),

			'wc_pages_cached' => array(
				'why'    => __( 'The cart, checkout or My account page was requested without cookies, like a first-time visitor, and the response was marked as coming from a cache (a HIT header from the CDN or server cache, a Varnish hit, a positive Age header, or a caching plugin\'s footprint in the HTML). These pages are different for every customer: WooCommerce sends no-cache headers for them and caching plugins normally exclude them.', 'technical-site-auditor' ),
				'impact' => __( 'A cached cart or checkout shows customers someone else\'s cart, an empty cart after adding items, stale prices or a checkout that fails on submit; a cached account page can show another customer\'s details. It breaks orders and can leak personal data. The probe runs from the server to its own address, so a CDN may not have been in the path - a clean result does not rule a CDN out.', 'technical-site-auditor' ),
			),

			'wc_pages_indexable' => array(
				'why'    => __( 'WooCommerce marks the cart, checkout and My account pages noindex itself (through the wp_robots filter). One of these pages was served without a noindex in its robots meta tag or X-Robots-Tag header, so an SEO plugin setting, the theme or a plugin has overridden that.', 'technical-site-auditor' ),
				'impact' => __( 'These pages have no value in search results and are personal to each visitor. Indexed copies waste crawl budget and send searchers to an empty cart or a login form instead of your products.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag',
			),

			'wc_rest_api_unauthenticated' => array(
				'why'    => __( 'The WooCommerce management REST API (wc/v3) is supposed to require authenticated API keys. An unauthenticated request to wc/v3/products returned HTTP 200 with product data, which means something on this site is bypassing REST authentication. The public Store API (/wc/store/) is public by design and is not what was tested.', 'technical-site-auditor' ),
				'impact' => __( 'If products are readable without credentials, the same misconfiguration typically also exposes orders and customers - names, addresses, emails, and purchase history - to anyone on the internet. This is a serious data exposure.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.github.io/woocommerce-rest-api-docs/#authentication',
			),

			'wc_legacy_api_enabled' => array(
				'why'    => __( 'The WooCommerce Legacy REST API was removed from core in version 9.0 and moved to a separate feature plugin. This site still has it enabled via the legacy setting or the feature plugin.', 'technical-site-auditor' ),
				'impact' => __( 'The legacy API uses an older authentication model and carries a larger attack surface than the modern wc/v3 API, and it no longer receives active feature development. Keeping it enabled without a concrete need exposes extra endpoints for no benefit.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.woocommerce.com/2023/10/03/the-legacy-rest-api-will-move-to-a-dedicated-extension-in-woocommerce-9-0/',
			),

			'wc_insecure_webhooks' => array(
				'why'    => __( 'Active WooCommerce webhooks deliver their payloads to plain http:// URLs on the public internet. Loopback and private-network targets (localhost, 10.x, 192.168.x, .local, service names) are not counted. Webhook payloads can contain order and customer data such as names, addresses, emails and order contents.', 'technical-site-auditor' ),
				'impact' => __( 'Data sent to an http:// URL crosses the network unencrypted and can be read or altered in transit, and the receiver cannot be sure the request really came from your store.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/webhooks/',
			),

			'wc_store_api_exposed' => array(
				'why'    => __( 'An unauthenticated request to wc/store/v1/cart, sent with no cookies and no cart session, came back with a billing or shipping address containing personal data - a name, email or phone number. The Store API is public by design and the block cart and checkout call it without authentication, so its existence is not the problem and is not what is being reported here. The content is: a request with no session must return an empty cart with empty address fields.', 'technical-site-auditor' ),
				'impact' => __( 'Personal data in that response means someone else\'s cart is being handed out. The cause is almost always a page cache, CDN or reverse proxy caching /wp-json/wc/store/ despite WooCommerce sending Cache-Control: no-store, or a plugin reusing sessions across visitors. Either way it is a live data leak to anonymous visitors, not a theoretical one. Only the field names are recorded by this check; the values are deliberately not stored. One thing this probe cannot tell you: it is sent from the server to its own site address, so it is usually answered by the origin without passing through your CDN. A finding therefore points at the origin\'s own cache first - and a clean result does not rule out CDN caching, which has to be checked separately from a browser.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.woocommerce.com/docs/apis/store-api/',
			),

			'wc_checkout_not_https' => array(
				'why'    => __( 'The store\'s checkout page is reachable over plain http://, or the site address is not https at all. Everything a customer types into an http:// checkout - name, address, email, phone and card details - travels across the network as readable text that anyone on the same network or path can capture or alter.', 'technical-site-auditor' ),
				'impact' => __( 'Browsers mark such pages "Not secure" and block or warn on card fields, most payment gateways refuse to operate over http, and card processing rules (PCI DSS) require encryption in transit. Customers abandon a checkout that warns them, so this costs orders as directly as it costs security. A TLS certificate is free and typically takes minutes to enable, which makes this one of the cheapest critical issues to close. On a site detected as local or development this is reported as a notice with "(local environment)" in the title: no real customer is typing card details into it, so it means fix this before launch rather than you are losing orders now.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/ssl-and-https/',
			),

			// =================================================================
			// WooCommerce (woocommerce)
			// =================================================================

			'product_no_category' => array(
				'why'    => __( 'These products are not in any category, so they do not appear in category archives or category-based navigation and filters.', 'technical-site-auditor' ),
				'impact' => __( 'Shoppers browsing the catalogue never see them, and they get no internal links from category pages. Assigning a real category makes them reachable.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/managing-product-taxonomies/',
			),

			'product_no_image' => array(
				'why'    => __( 'Published products have no product image, so WooCommerce shows its grey placeholder in the shop, on the product page and in the cart.', 'technical-site-auditor' ),
				'impact' => __( 'Shoppers rely on the picture more than on any other product information, and products without one look unfinished. Products without images also cannot appear in image search or in product feeds that require an image.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/adding-product-images-and-galleries/',
			),

			'product_no_sku' => array(
				'why'    => __( 'SKUs are your own product codes. Stock, fulfilment, accounting and marketplace integrations use them to match products and orders, and WooCommerce outputs them as the sku property in Product structured data.', 'technical-site-auditor' ),
				'impact' => __( 'Without SKUs, orders and stock are harder to match across systems, and feed or inventory plugins that key on the SKU may skip the product or use the internal ID instead. Google Merchant Center identifies products by GTIN or MPN plus brand, so add those as well if you sell through Google Shopping.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/managing-products/',
			),

			'product_short_title' => array(
				'why'    => __( 'These product titles are shorter than 10 characters - typically a single word or a code that does not say what the product is. Titles of normal length such as "iPhone 15 Pro" are not flagged.', 'technical-site-auditor' ),
				'impact' => __( 'The product title is what shoppers see in listings, search results and shared links. A title that names the product and its distinguishing detail helps shoppers pick the right item and helps search engines match it to queries.', 'technical-site-auditor' ),
			),

			'product_no_description' => array(
				'why'    => __( 'These products have no description, so the product page offers nothing beyond the title, price and image, and search engines have no text to understand the product by.', 'technical-site-auditor' ),
				'impact' => __( 'A description answers the questions shoppers would otherwise have to ask - materials, sizes, compatibility, what is included - and gives the page text that can rank for product searches.', 'technical-site-auditor' ),
			),

			'product_short_description' => array(
				'why'    => __( 'Among the 200 most recent products that have a description, these have an empty or very short (under 10 words) product short description - the summary most themes show next to the price and that many product feeds use. Products with no description at all are reported separately.', 'technical-site-auditor' ),
				'impact' => __( 'The short description is often the only product text visible without scrolling. A two- or three-sentence summary of the key facts helps shoppers decide quickly; if your theme does not show it and no feed uses it, this can be ignored.', 'technical-site-auditor' ),
			),

			'duplicate_sku' => array(
				'why'    => __( 'Several products share the same SKU. WooCommerce normally refuses duplicate SKUs when you save a product, so duplicates usually come from imports, migrations or direct database changes.', 'technical-site-auditor' ),
				'impact' => __( 'Stock updates, order exports and integrations that look products up by SKU may hit the wrong product, which leads to overselling, wrong shipments and accounting errors.', 'technical-site-auditor' ),
			),

			'wc_sample_sku_prefix' => array(
				'why'    => __( 'WooCommerce\'s sample products all carry SKUs that start with "woo-". Published products with that prefix which are not the sample products themselves are usually duplicates or edited copies of the demo data, or test products created while the store was being built. Stores with more than 50 such SKUs are assumed to use the prefix on purpose and are not reported.', 'technical-site-auditor' ),
				'impact' => __( 'Leftover test products can be found in the shop, in search and in product feeds, and can be ordered. Removing them, or giving real products a SKU in the store\'s own pattern, keeps the catalogue and the integrations that work by SKU clean.', 'technical-site-auditor' ),
			),

			'duplicate_product_title' => array(
				'why'    => __( 'More than one published product has exactly the same title, so shoppers see identical names in listings, search results and the cart, and search engines see several pages competing for the same name.', 'technical-site-auditor' ),
				'impact' => __( 'Distinct titles (adding the colour, size, model or material) let shoppers tell the products apart and give each product page its own search phrase. If they are really the same product, merging them into one variable product is usually cleaner.', 'technical-site-auditor' ),
			),

			'wc_empty_category_indexed' => array(
				'why'    => __( 'These product categories contain no published product - neither directly nor in any of their sub-categories - yet their archive pages are public and can be indexed. A parent category whose products all sit in its sub-categories is not counted as empty.', 'technical-site-auditor' ),
				'impact' => __( 'An empty category page is a dead end for shoppers who land on it from search or the menu, and search engines treat such pages as thin content. Filling, removing or noindexing them keeps the indexed catalogue to pages that sell something.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content',
			),

			'uncategorized_products' => array(
				'why'    => __( 'Published products are in the store\'s default product category ("Uncategorized" unless you renamed it or chose another default). WooCommerce puts a product there when no category was chosen, so it usually means the category step was skipped.', 'technical-site-auditor' ),
				'impact' => __( 'Products filed under real categories show up in the right archives and navigation, benefit from internal linking, and are easier for shoppers to browse to.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/managing-product-taxonomies/',
			),

			'variation_no_price' => array(
				'why'    => __( 'Product variations (like sizes or colors) each need their own price. Variations without prices cannot be purchased.', 'technical-site-auditor' ),
				'impact' => __( 'Customers cannot buy variations without prices. This causes lost sales and confusion.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/variable-product/',
			),

			'variation_no_image' => array(
				'why'    => __( 'More than five published variable products have at least one enabled variation with no image of its own, so the photo does not change when a shopper picks that option. All variable products are checked; the details list the products with the most variations missing an image.', 'technical-site-auditor' ),
				'impact' => __( 'Variation images let shoppers see exactly what they are selecting, which matters for colour, pattern and finish options - and a customer who saw the right thing before ordering is less likely to return it.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/variable-product/',
			),

			'too_many_variations' => array(
				'why'    => __( 'Some published products have more than 50 variations each. WooCommerce loads variation data for the product page, so very large variation sets make the page heavier and the admin editor slower to work with. The details name the products and how many variations each one has.', 'technical-site-auditor' ),
				'impact' => __( 'Trimming very large variation sets lightens the product page and makes the choice in front of the shopper simpler to work through.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/variable-product/',
			),

			'product_no_weight' => array(
				'why'    => __( 'More than ten published simple physical products have no weight set. Virtual, external, grouped and variable parent products are not counted. Weight is what weight-based shipping rates and carrier integrations calculate from.', 'technical-site-auditor' ),
				'impact' => __( 'With weights filled in, weight-based shipping rates quote the real cost instead of a fallback, and carrier and label integrations have the figure they need. Stores shipping at flat or free rates can ignore this.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/product-shipping-classes/',
			),

			'product_no_dimensions' => array(
				'why'    => __( 'More than ten published simple physical products have no length, width or height set - only products where all three are empty are counted, and virtual, external, grouped and variable parent products are excluded. Carriers bill large, light parcels on volumetric weight, and box-packing plugins need dimensions.', 'technical-site-auditor' ),
				'impact' => __( 'Filling in dimensions lets volumetric and box-packing shipping rates quote realistically, and gives shoppers the size information they often look for before ordering.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/product-shipping-classes/',
			),

			'no_shipping_zones' => array(
				'why'    => __( 'The store sells physical products (virtual, external and grouped products are ignored), shipping is enabled, but no shipping zone - including "Locations not covered by your other zones" - has an enabled shipping method, and block-checkout Local pickup is off. A zone without an enabled method offers nothing at checkout.', 'technical-site-auditor' ),
				'impact' => __( 'Customers with physical products in the cart get "no shipping options available" and cannot complete the order. One zone with one enabled method is enough to let orders through.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/setting-up-shipping-zones/',
			),

			'wc_shipping_zone_empty' => array(
				'why'    => __( 'WooCommerce matches each customer to the first shipping zone that covers their address and offers only that zone\'s methods; an address no zone covers gets "Locations not covered by your other zones". If that zone has no enabled method, the customer is offered no shipping at all. Checked are the countries the store ships to (WooCommerce → Settings → General). Zones limited to postcodes or states, stores with block-checkout Local pickup, stores with a shipping method that works outside the zones, and stores whose only method is Local pickup (for the countries without a zone) are not reported.', 'technical-site-auditor' ),
				'impact' => __( 'Customers in those countries can fill the cart but cannot place the order: the checkout says that no shipping options are available. Either offer a method there, or stop listing the country so the customer is told before reaching the checkout.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/setting-up-shipping-zones/',
			),

			'out_of_stock_visible' => array(
				'why'    => __( 'More than five published products are out of stock and "Hide out of stock items from the catalogue" is off, so they still appear in shop and category listings. This is a preference, not a fault - some stores deliberately keep sold-out items visible for back-in-stock signups and to preserve the URLs.', 'technical-site-auditor' ),
				'impact' => __( 'Hiding sold-out items keeps listings to what shoppers can actually buy today. Keeping them visible preserves their pages and lets interested customers register their interest. Either is a reasonable choice - it depends on how quickly you restock.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/configuring-woocommerce-settings/',
			),

			'low_stock_no_notification' => array(
				'why'    => __( 'Stock management is switched on and products track their stock, but WooCommerce\'s low stock email is off, so nobody is told when a product reaches the low stock threshold.', 'technical-site-auditor' ),
				'impact' => __( 'A low stock email gives warning before an item sells out, while reordering is still unhurried. Without it the first sign is usually a product showing out of stock.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/configuring-woocommerce-settings/',
			),

			'product_no_gallery' => array(
				'why'    => __( 'More than ten published products have a featured image but an empty product gallery, so shoppers see a single photo and nothing else. The check counts products in that state and lists a sample of them.', 'technical-site-auditor' ),
				'impact' => __( 'Extra gallery images answer the questions a single photo leaves open - other angles, detail, scale, the product in use - so shoppers can decide without having to ask you.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/adding-product-images-and-galleries/',
			),

			'reviews_disabled' => array(
				'why'    => __( 'Product reviews are switched off for the store. That is a legitimate choice for some catalogues - made-to-order work, wholesale-only stores, or anywhere moderation is not worth the effort - so this is a suggestion rather than a fault. The check reads the WooCommerce setting only.', 'technical-site-auditor' ),
				'impact' => __( 'Reviews give shoppers something to judge a product by other than your own description, and add fresh content to product pages. With Product structured data in place, aggregate ratings can also appear in search results.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/product-reviews/',
			),

			'no_cross_sells' => array(
				'why'    => __( 'More than 80% of your published products have no cross-sells set. Cross-sells are the complementary items WooCommerce suggests on the cart page. This is a suggestion, not a defect - the check simply noticed that a feature you have available is going unused. It is only run on stores with at least five products.', 'technical-site-auditor' ),
				'impact' => __( 'Cross-sells put genuinely useful companion products in front of someone who has already decided to buy, which is the easiest moment to be helpful about it.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/related-products-up-sells-and-cross-sells/',
			),

			'no_upsells' => array(
				'why'    => __( 'More than 80% of your published products have no upsells set. Upsells are the alternatives WooCommerce suggests on the product page itself - typically a larger, better or newer version of what the shopper is looking at. This is a suggestion, not a defect. It is only run on stores with at least five products.', 'technical-site-auditor' ),
				'impact' => __( 'Upsells give a shopper who is already interested an easy way to find the version that actually suits them, instead of leaving to compare elsewhere.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/related-products-up-sells-and-cross-sells/',
			),

			'ajax_cart_disabled' => array(
				'why'    => __( 'AJAX add to cart is switched off, so pressing "Add to cart" on a shop or category listing reloads the whole page instead of adding the item in place. Some themes and custom cart flows switch this off on purpose, so treat it as a suggestion. The check reads the WooCommerce setting only - it does not test the buttons.', 'technical-site-auditor' ),
				'impact' => __( 'With AJAX on, shoppers can add several items from a listing without losing their place on the page each time.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/configuring-woocommerce-settings/',
			),

			'cart_fragments_all_pages' => array(
				'why'    => __( 'The wc-cart-fragments script was found in your homepage HTML. Since WooCommerce 7.8 it is no longer loaded by default: only the classic Cart widget, or a theme or plugin that asks for it, enqueues it. Where it runs, it sends an uncached AJAX request on every page view to refresh the mini cart.', 'technical-site-auditor' ),
				'impact' => __( 'That request bypasses page caching and costs server time on every view of every page that carries the widget. Replacing a classic Cart widget you do not need with the Mini-Cart block (or removing it) takes that load away; simply dequeuing the script while the widget stays leaves the widget showing a stale cart.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_dequeue_script/',
			),

			'wc_blocks_everywhere' => array(
				'why'    => __( 'On this classic theme the homepage loads the wc-blocks-style stylesheet although no WooCommerce block is rendered on it. WooCommerce itself only loads that stylesheet from pages that render one of its blocks, so a theme or plugin enqueues it site-wide.', 'technical-site-auditor' ),
				'impact' => __( 'An unused render-blocking stylesheet delays the first paint of every page that carries it. Removing it from pages without WooCommerce blocks makes them lighter without affecting the shop pages that need it.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_dequeue_script/',
			),

			'wc_marketplace_suggestions' => array(
				'why'    => __( 'Marketplace suggestions are switched on, so WooCommerce shows extension recommendations in various admin screens and fetches them from WooCommerce.com in the background. These are product suggestions rather than functionality; the setting affects the admin area only.', 'technical-site-auditor' ),
				'impact' => __( 'Turning suggestions off removes promotional panels from the screens you work in every day, along with the requests that fetch them.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/managing-woocommerce-com-subscriptions/',
			),

			'hpos_not_enabled' => array(
				'why'    => __( 'This store still keeps orders in the wp_posts and wp_postmeta tables, alongside posts, pages and media, rather than in WooCommerce\'s dedicated order tables. High-Performance Order Storage (HPOS) is stable and is the default for new stores; it gives orders their own properly indexed tables.', 'technical-site-auditor' ),
				'impact' => __( 'On a store with a substantial order history, dedicated order tables make order lists, searches and reports noticeably quicker, and stop order data from bloating the tables your content lives in.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/high-performance-order-storage/',
			),

			'hpos_sync_enabled' => array(
				'why'    => __( 'With HPOS compatibility mode on, WooCommerce writes every order twice: to its own order tables and to wp_posts/wp_postmeta, and background jobs keep the two copies in step. It exists so a store can switch back during the migration.', 'technical-site-auditor' ),
				'impact' => __( 'Each checkout, status change and refund costs extra database writes, the posts tables keep growing with order data, and sync jobs run in Action Scheduler. Once HPOS has proven itself, turning compatibility mode off halves the order writes.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.woocommerce.com/docs/features/high-performance-order-storage/',
			),

			'wc_gateway_test_mode' => array(
				'why'    => __( 'Payment gateways have a test (sandbox) mode for trying the checkout without real money. Left on after launch or after a test, every payment is simulated. Only payment plugins whose test-mode setting is known are judged (Stripe, WooPayments, PayPal Payments, PayPal Standard, Klarna Payments, Kustom Checkout, Svea Checkout, Nexi/Nets Easy, Qliro, Swish by BjornTech).', 'technical-site-auditor' ),
				'impact' => __( 'Orders arrive and look paid or pending, goods may be shipped, yet no money reaches the account - often noticed only at the next payout. It costs revenue from the first order, which is why this is critical on a live site.', 'technical-site-auditor' ),
			),

			'wc_db_update_pending' => array(
				'why'    => __( 'WooCommerce keeps the version of its database schema separately from its code. After an update, migration routines add the tables, columns and data the new code expects.', 'technical-site-auditor' ),
				'impact' => __( 'Until they have run, the new code works against the old schema: features can misbehave, admin screens show errors, and some order or product data may be read or written incorrectly.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/how-to-update-woocommerce/',
			),

			'wc_outdated_templates' => array(
				'why'    => __( 'Themes customise WooCommerce by copying its templates into a woocommerce/ folder. WooCommerce marks each template with a @version and changes markup, hooks and escaping over time; the theme\'s copy stays as it was.', 'technical-site-auditor' ),
				'impact' => __( 'Outdated overrides can break the cart, checkout or account pages, miss security and accessibility fixes, or drop hooks that payment and shipping extensions rely on. The problems typically appear right after a WooCommerce update.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/fix-outdated-templates-woocommerce/',
			),

			'wc_order_emails_disabled' => array(
				'why'    => __( 'WooCommerce sends the customer an order confirmation when payment is received (Processing order), a notice when the order is completed, and the shop a New order notice. Each can be switched off on its own.', 'technical-site-auditor' ),
				'impact' => __( 'Without the confirmation customers do not know their order went through and contact support or order twice; without New order notices orders sit unnoticed. Missing confirmations also weaken the shop\'s position in payment disputes.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/configuring-woocommerce-settings/emails/',
			),

			'wc_logs_bloat' => array(
				'why'    => __( 'WooCommerce and its extensions write logs - payment gateway debug output, fatal errors, webhook deliveries. WooCommerce deletes logs older than its retention period (30 days by default) once a day, but debug logging left on, a raised retention period or a stalled cleanup lets them pile up.', 'technical-site-auditor' ),
				'impact' => __( 'A large log table slows database backups and queries, and large log files fill the disk quota and every file backup. Logs can contain customer data, which becomes a privacy liability the longer they are kept.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/finding-php-error-logs/',
			),

			'wc_tax_rates_missing' => array(
				'why'    => __( 'WooCommerce charges tax only when a rate matches the customer\'s country (or the shop address, depending on "Calculate tax based on"). A country without any rate is charged zero tax, without any warning.', 'technical-site-auditor' ),
				'impact' => __( 'Orders from those countries are under-taxed: the shop still owes the tax it did not collect, out of its own margin, and receipts show wrong amounts. For EU stores, VAT is due on sales to consumers in other EU countries whether or not the OSS threshold is passed.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/setting-up-taxes-in-woocommerce/',
			),

			'wc_tax_display_mismatch' => array(
				'why'    => __( 'WooCommerce has two separate settings for how prices are displayed: one for the shop and product pages, one for the cart, the checkout and order e-mails. Here taxes are enabled and the two differ. Some business-to-business stores do this deliberately; stores where a plugin sets the display per customer are not reported.', 'technical-site-auditor' ),
				'impact' => __( 'The price in the cart is not the price the customer saw on the product page, which looks like a price change at the last step. The amount actually charged is the same either way; only the display differs.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/setting-up-taxes-in-woocommerce/',
			),

			'wc_product_images_no_alt' => array(
				'why'    => __( 'Alternative text describes an image to people using screen readers and to search engines. WooCommerce reads it from the image\'s Media Library entry; only the product-page gallery falls back to the product name.', 'technical-site-auditor' ),
				'impact' => __( 'Shop, category and search listings then show images that screen readers announce without meaning, and product images are harder to find in image search. Alt text describing what the image shows improves both.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/',
			),

			'wc_transients_bloat' => array(
				'why'    => __( 'Your options table holds more WooCommerce transients (_transient_wc_* rows, not counting their timeout partners) than the configured threshold, which defaults to 1,000. WooCommerce caches product, price and shipping data this way; without a persistent object cache these accumulate in the database.', 'technical-site-auditor' ),
				'impact' => __( 'Clearing the accumulated rows shrinks the options table and speeds up the queries that read it. WooCommerce regenerates whatever it still needs on demand.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/apis/transients/',
			),

			'wc_sessions_expired' => array(
				'why'    => __( 'The woocommerce_sessions table holds more than the threshold (default 1,000) of sessions that expired over a day ago. WooCommerce deletes expired sessions twice a day through the woocommerce_cleanup_sessions scheduled action, so a backlog this old means that action is not running.', 'technical-site-auditor' ),
				'impact' => __( 'Every guest cart leaves a row, so on a busy store the table grows without limit, slowing session reads and writes on every cart and checkout request and bloating backups. It is also a sign that other scheduled WooCommerce jobs may be stalled.', 'technical-site-auditor' ),
			),

			'action_scheduler_failures' => array(
				'why'    => __( 'Action Scheduler runs WooCommerce\'s background work - order emails, webhook deliveries, subscription renewals, analytics imports and cleanups. In the last 7 days at least 10 actions failed, or more than 100 pending actions are over an hour past their scheduled time. The details list the failing hooks.', 'technical-site-auditor' ),
				'impact' => __( 'Failed or stuck actions mean work silently did not happen: emails not sent, integrations not notified, renewals not charged, data not synced. A growing past-due queue usually means WP-Cron or loopback requests are broken, which affects every scheduled task on the site.', 'technical-site-auditor' ),
				'learn_more' => 'https://actionscheduler.org/faq/',
			),

			'wc_stale_api_keys' => array(
				'why'    => __( 'REST API keys with write permission have not been used for more than 6 months, or have never been used and are older than 30 days. The keys table records no creation date, so a never-used key\'s age is taken from when a scan first saw it, or from a newer key already being in use more than 30 days ago. Unused write keys usually belong to abandoned integrations.', 'technical-site-auditor' ),
				'impact' => __( 'Every write-capable key can create and change products, orders and coupons. A forgotten key that leaks (old config files, decommissioned services, former staff) gives silent write access that nobody is watching.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/woocommerce-rest-api/',
			),

			'wc_webhooks_auto_disabled' => array(
				'why'    => __( 'WooCommerce switches a webhook to Disabled when its deliveries fail more than five times in a row (any non-2xx response). These webhooks have that status and a recorded failure count, so they were stopped by WooCommerce, not paused by an administrator.', 'technical-site-auditor' ),
				'impact' => __( 'The services behind these webhooks - fulfilment, accounting, CRM, marketing - no longer receive order or product events, and nothing alerts you. Every event since the webhook was disabled is missing on the other side until you repair and resync it.', 'technical-site-auditor' ),
				'learn_more' => 'https://woocommerce.com/document/webhooks/',
			),

			'checkout_no_autocomplete' => array(
				'why'    => __( 'On the classic checkout, fields for the customer\'s name, address, email or phone have no autocomplete attribute, or have it set to off. WooCommerce sets the correct tokens itself, so a field editor plugin, the theme or custom code has removed them. WCAG 2.2 success criterion 1.3.5 (Identify Input Purpose, level AA) requires them on fields collecting the user\'s own data. The block checkout sets them itself and is not checked.', 'technical-site-auditor' ),
				'impact' => __( 'Without autocomplete, browsers and password managers cannot fill in the address, and people with motor or cognitive impairments must type everything by hand - on the one form where every extra keystroke costs orders.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG22/Understanding/identify-input-purpose.html',
			),
		);

		return $details;
	}
}
