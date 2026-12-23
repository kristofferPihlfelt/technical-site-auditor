<?php
/**
 * Meta Checker.
 *
 * Checks for title, meta description, viewport, canonical, Open Graph and
 * Twitter Card tags per page; favicon and sorted-archive indexing once per
 * scan (check_site_wide()); duplicate titles/descriptions and undersized
 * og:image across the whole scan (finalize()).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Meta class.
 *
 * Checks meta tag issues.
 */
class WTSA_Checker_Meta extends WTSA_Checker_Base {

	/**
	 * Lifetime of the per-scan state transient.
	 *
	 * Long enough for a slow scan of a large site; finalize() deletes it.
	 *
	 * @var int
	 */
	const STATE_TTL = 2 * DAY_IN_SECONDS;

	/**
	 * Remote og:image size probes allowed per scan.
	 *
	 * Images whose size can be read from og:image:width/height or from the
	 * attachment metadata never use the budget.
	 *
	 * @var int
	 */
	const OG_PROBES_PER_SCAN = 20;

	/**
	 * Remote og:image size probes allowed per request (one scan batch).
	 *
	 * @var int
	 */
	const OG_PROBES_PER_REQUEST = 4;

	/**
	 * Bytes fetched from a remote image to read its dimensions.
	 *
	 * @var int
	 */
	const OG_PROBE_BYTES = 32768;

	/**
	 * Duplicate groups reported per issue type and scan.
	 *
	 * @var int
	 */
	const MAX_DUPLICATE_GROUPS = 100;

	/**
	 * Canonical targets probed per scan (canonical_to_redirect / _noindex).
	 *
	 * @var int
	 */
	const CANONICAL_PROBES_PER_SCAN = 20;

	/**
	 * Canonical targets probed per request (one scan batch).
	 *
	 * @var int
	 */
	const CANONICAL_PROBES_PER_REQUEST = 5;

	/**
	 * Bytes read from a canonical target (its head is all that is needed).
	 *
	 * @var int
	 */
	const CANONICAL_PROBE_BYTES = 65536;

	/**
	 * State accumulated during this request, keyed by scan ID.
	 *
	 * Shape: array(
	 *     'pages'  => array( url => 'titlehash|deschash|oghash' ),
	 *     'texts'  => array( hash => sample text ),
	 *     'og'     => array( oghash => array( 'u' => url, 'w' => int, 'h' => int, 's' => source ) ),
	 *     'probes' => int remote probes used by this request,
	 * )
	 *
	 * @var array
	 */
	private static $pending = array();

	/**
	 * Stored state read once per request, keyed by scan ID (read-only cache).
	 *
	 * @var array
	 */
	private static $stored = array();

	/**
	 * Whether the shutdown flush is registered.
	 *
	 * @var bool
	 */
	private static $flush_registered = false;

	/**
	 * Remote image probes done in this request.
	 *
	 * @var int
	 */
	private static $request_probes = 0;

	/**
	 * Canonical probes made by this request.
	 *
	 * @var int
	 */
	private static $canonical_request_probes = 0;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'meta';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Meta & Head', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'head_closed_early'           => array(
				'title'       => __( 'The <head> ends early, so tags in it are not read', 'technical-site-auditor' ),
				'description' => __( 'An element that is only allowed in the body (for example a <div>, <img>, <noscript> with an image, or stray text) sits inside <head>. Browsers and search engines close the head at that point, so the tags printed after it - listed in the details - end up in the body, where they are ignored.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find what prints the element named in the details inside <head>. 1) View the page source and look at what comes right before it - the surrounding comment or script usually names the plugin (tracking pixels, chat widgets, cookie banners and "header code" boxes are the usual sources). 2) Move that code: a snippet with <div>, <img> or <iframe> belongs after the opening <body> tag (the wp_body_open hook, or the "body" box of the plugin), not in the header box. A <noscript> in the head may only contain <link>, <style> and <meta>. 3) If it comes from the theme, move the markup out of header.php above wp_head() or out of a wp_head callback. Scan again: the title, viewport and canonical findings for these pages are reported here instead of one by one.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'dev',
				'collapse'    => true,
				'collapse_keys' => array( 'culprit', 'tags' ),
			),
			'missing_title'               => array(
				'title'       => __( 'Missing title tag', 'technical-site-auditor' ),
				'description' => __( 'The page has no <title> element, or it is empty.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress prints the <title> itself when the theme declares title-tag support. 1) If every page is affected, check the theme: block themes and most classic themes call add_theme_support( \'title-tag\' ) in functions.php; an older classic theme without it needs either that line (add it in a child theme) or a <title><?php wp_title(); ?></title> in header.php. Also make sure header.php calls wp_head() inside <head>. 2) If only this page is affected, open it in the editor and give it a title, or fill in the SEO title field of your SEO plugin (Yoast SEO, Rank Math, SEOPress, All in One SEO). 3) If an SEO plugin is active, check that its title template for this content type is not empty (Yoast: Settings → Content types; Rank Math: Titles & Meta). Rescan the page afterwards.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'title_too_short'             => array(
				'title'       => __( 'Title may be too short', 'technical-site-auditor' ),
				'description' => __( 'The title is shorter than the configured minimum (30 characters by default). This is a heuristic: search engines measure titles in pixels, not characters, and a short title is only a problem when it does not describe the page. Pages marked noindex are not checked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Write a title that says what the page is about and who it is for, usually 30-60 characters: for example "Shoes" becomes "Trail running shoes for men | Brand". Change it in your SEO plugin\'s SEO title field for this page (Yoast SEO, Rank Math, SEOPress, All in One SEO), or edit the page title itself if no SEO plugin is active. If every page is short because the title template only prints the page name, add the site name through the SEO plugin\'s title template or under Settings → General → Site Title. You can change the minimum under Site Auditor → Settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'title_too_long'              => array(
				'title'       => __( 'Title may be truncated', 'technical-site-auditor' ),
				'description' => __( 'The title is longer than the configured maximum (60 characters by default). This is a heuristic: Google cuts titles at roughly 580 pixels on desktop, which is often 50-60 characters, and it may rewrite titles anyway. Pages marked noindex are not checked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Put the words that matter most at the start, and cut filler and repeated keywords so the essentials fit in about 50-60 characters. Edit the SEO title field for this page in your SEO plugin, or the page title if no SEO plugin is active. If every page is too long because a long site name or tagline is appended, shorten that part in the SEO plugin\'s title template or under Settings → General. You can change the maximum under Site Auditor → Settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_meta_desc'           => array(
				'title'       => __( 'Missing meta description', 'technical-site-auditor' ),
				'description' => __( 'The page has no <meta name="description"> tag, or it is empty. Search engines then build the result snippet from page text. Pages marked noindex are not checked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress core does not output meta descriptions; an SEO plugin does. 1) With an SEO plugin (Yoast SEO, Rank Math, SEOPress, All in One SEO): open the page, find the plugin\'s meta description field below or beside the editor, and write 120-160 characters that summarise the page. For many similar pages (products, categories) set a description template in the plugin\'s settings for that content type. 2) Without an SEO plugin: install one, or add the tag from a child theme with a wp_head action. Google may still show its own snippet when it matches the search better; a good description improves the odds that yours is used.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'meta_desc_too_short'         => array(
				'title'       => __( 'Meta description may be too short', 'technical-site-auditor' ),
				'description' => __( 'The meta description is shorter than the configured minimum (120 characters by default). This is a heuristic, not a rule. Pages marked noindex are not checked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Expand the description in your SEO plugin\'s meta description field for this page to roughly 120-160 characters: say what the visitor gets on the page and why it is worth the click. If a description template is producing the short text, change the template in the SEO plugin\'s settings for this content type. You can change the minimum under Site Auditor → Settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'meta_desc_too_long'          => array(
				'title'       => __( 'Meta description may be truncated', 'technical-site-auditor' ),
				'description' => __( 'The meta description is longer than the configured maximum (160 characters by default). Search engines cut long snippets by pixel width, so the end of the text may not be shown. Pages marked noindex are not checked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Shorten the description in your SEO plugin\'s meta description field to about 150-160 characters and put the most important point first, so a cut-off ending loses nothing essential. If a template generates the text (for example from an excerpt), shorten the template or write manual descriptions for the affected pages. You can change the maximum under Site Auditor → Settings.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_viewport'            => array(
				'title'       => __( 'Missing viewport meta tag', 'technical-site-auditor' ),
				'description' => __( 'The page has no <meta name="viewport"> tag, so mobile browsers render it as a zoomed-out desktop page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The viewport tag comes from the theme. Block themes and every current default theme print it automatically, so a missing tag usually means an old or custom classic theme. Add <meta name="viewport" content="width=device-width, initial-scale=1"> inside <head> in header.php - in a child theme, so a theme update does not remove it - or update or replace the theme. Do not add user-scalable=no or maximum-scale=1: they block zooming, which is an accessibility failure. If only some pages are affected, check for a page template or landing page builder that prints its own <head>.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'dev',
				'collapse'    => true,
			),
			'missing_favicon'             => array(
				'title'       => __( 'No site icon (favicon) set', 'technical-site-auditor' ),
				'description' => __( 'No Site Icon is set in WordPress, the front page has no icon link, and /favicon.ico is either missing or WordPress\'s default fallback icon. Browser tabs, bookmarks and the mobile home screen then show a generic icon.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Set a Site Icon: go to Settings → General → Site Icon (on WordPress versions that do not have it there yet, use Appearance → Customize → Site Identity → Site Icon; block themes can also set it from the Site Logo block in the Site Editor). Upload a square image of at least 512 x 512 pixels. WordPress then prints the icon links on every page, including the Apple touch icon, and redirects /favicon.ico to it. If your theme or a plugin prints its own icon links instead, make sure they are output on every page; a physical favicon.ico in the web root also works for browser tabs, but not for the mobile home-screen icon.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_og_tags'             => array(
				'title'       => __( 'Missing Open Graph tags', 'technical-site-auditor' ),
				'description' => __( 'The page has no Open Graph title (og:title). Facebook, LinkedIn, Slack, Messenger and most chat apps then guess the title, text and image of the link preview.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress core does not output Open Graph tags. Turn them on in your SEO plugin: Yoast SEO → Settings → Site features → Open Graph data (on by default); Rank Math → General Settings → Others / Titles & Meta → Social Meta; SEOPress → Social Networks → Facebook (Open Graph); All in One SEO → Social Networks → Facebook. Without an SEO plugin, a dedicated Open Graph plugin works too. Keep only one source - two plugins printing og: tags produce conflicting previews. Test a URL afterwards in the Facebook Sharing Debugger or LinkedIn Post Inspector, which also refreshes their cached preview.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'missing_og_image'            => array(
				'title'       => __( 'Missing og:image', 'technical-site-auditor' ),
				'description' => __( 'The page has Open Graph tags but no og:image, so shared links show no picture or one the platform picks itself.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give the page a featured image (the SEO plugin uses it as og:image), or set a specific social image in the SEO plugin\'s Social tab for this page. To cover every page that has no image of its own, set a default social image: Yoast SEO → Settings → Site representation / Site basics → Site image; Rank Math → Titles & Meta → Global Meta → OpenGraph Thumbnail; SEOPress → Social Networks → Facebook → default image. Use at least 1200 x 630 pixels.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'og_image_small'              => array(
				'title'       => __( 'Social sharing image is smaller than 1200 x 630', 'technical-site-auditor' ),
				'description' => __( 'The og:image used by these pages is smaller than 1200 x 630 pixels. Facebook and LinkedIn then show a small thumbnail beside the link instead of the large preview card, or upscale the image so it looks blurry.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Replace the image with one of at least 1200 x 630 pixels (ratio 1.91:1; a square image of at least 1200 x 1200 also works). The details show which image is affected and how many pages use it. If it is the featured image of a post, upload a larger version and set it as the featured image, or set a separate social image in the SEO plugin\'s Social tab for the post. If it is the site-wide default, replace it in the SEO plugin\'s default social image setting. Also check that the SEO plugin uses the full-size image and not a thumbnail size. Re-scrape the URL in the Facebook Sharing Debugger afterwards so the cached preview updates.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_language_meta'       => array(
				'title'       => __( 'Missing language declaration', 'technical-site-auditor' ),
				'description' => __( 'The <html> element has no lang attribute and there is no Content-Language meta tag. Screen readers then cannot pick the right voice and pronunciation for the page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress prints the lang attribute through language_attributes() in the <html> tag, using Settings → General → Site Language. Block themes always do this. A missing attribute therefore means a classic theme (or a page builder template) that hard-codes <html> without it. Open header.php - in a child theme - and make the tag read <html <?php language_attributes(); ?>>. If a page builder or landing-page template prints its own <html> tag, enable its language option or switch that page to the theme template. Then confirm Settings → General → Site Language is set to the language of your content.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'missing_twitter_card'        => array(
				'title'       => __( 'Missing Twitter Card meta', 'technical-site-auditor' ),
				'description' => __( 'The page has neither a twitter:card tag nor complete Open Graph tags (og:title and og:image), so links shared on X show no rich preview.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'X reads Open Graph tags when Twitter Card tags are absent, so the simplest fix is complete Open Graph output: turn on Open Graph in your SEO plugin and make sure pages have an image (see "Missing Open Graph tags"). To get the large image card, also enable Twitter/X card data in the SEO plugin (Yoast SEO → Settings → Site features → X card data; Rank Math → Titles & Meta → Social Meta → Twitter Card Type) and choose "Summary with large image".', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'missing_twitter_title'       => array(
				'title'       => __( 'Missing Twitter title', 'technical-site-auditor' ),
				'description' => __( 'The page has a twitter:card tag but neither twitter:title nor og:title, so X has to guess the title of the preview.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Turn on Open Graph output in your SEO plugin (X uses og:title as the fallback), or fill in the X/Twitter title in the plugin\'s Social tab for this page. If a theme or plugin prints a lone twitter:card tag without the rest, switch that output off and let the SEO plugin print the full set.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_twitter_image'       => array(
				'title'       => __( 'Missing Twitter image', 'technical-site-auditor' ),
				'description' => __( 'The page has a twitter:card tag but neither twitter:image nor og:image, so shared links on X show no picture.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give the page a featured image or a social image in the SEO plugin\'s Social tab, and set a default social image in the SEO plugin for pages without one (X falls back to og:image). For the large card use at least 1200 x 628 pixels; the image must be publicly reachable without a login or hotlink protection.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'missing_canonical'           => array(
				'title'       => __( 'Missing canonical tag', 'technical-site-auditor' ),
				'description' => __( 'The page has no <link rel="canonical">. WordPress prints one on single posts and pages by itself, but not on the blog home, category, tag, author, date or other archive pages.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'What to do depends on the page type shown in the details. Single posts and pages: WordPress core prints the canonical from rel_canonical() during wp_head(), so a missing tag means the theme\'s header.php does not call wp_head(), or a plugin or snippet removed the action (look for remove_action( \'wp_head\', \'rel_canonical\' ) or an SEO plugin whose canonical output is switched off) - restore it. Archives and the blog home: core prints no canonical there. An SEO plugin (Yoast SEO, Rank Math, SEOPress, All in One SEO, Slim SEO) adds self-referencing canonicals to archives automatically; if one is active, check that its canonical output is not disabled for this archive type. Without an SEO plugin, install one or print the tag from a child theme with a wp_head action.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_canonical',
				'collapse'    => true,
			),
			'canonical_mismatch'          => array(
				'title'       => __( 'Canonical points to a different URL', 'technical-site-auditor' ),
				'description' => __( 'The page\'s canonical tag names another URL (a different path, scheme or host), or the page has several canonical tags that disagree. Search engines are then asked to index the other URL instead of this one.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the page and compare the canonical in the details with the page address. 1) If this page should rank on its own, clear the "Canonical URL" field in your SEO plugin\'s advanced settings for the page so the plugin falls back to the page\'s own permalink. 2) If the scheme differs (http vs https) or the host differs only by www, fix the site address under Settings → General (WordPress Address and Site Address) and check any CDN or proxy that rewrites URLs. 3) If there are several canonical tags, two plugins (or the theme and a plugin) both print one - switch one of them off. 4) A canonical to another domain is legitimate for syndicated content and some multilingual setups; leave it if it is intentional. Paginated archives pointing to page 1 are not reported.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'canonical_with_params'       => array(
				'title'       => __( 'Canonical contains query parameters', 'technical-site-auditor' ),
				'description' => __( 'The canonical URL carries tracking or sorting parameters (ref, sort, orderby, utm_*, filter_*), so search engines are told the parameter variant is the original.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find what builds the canonical. Most SEO plugins have a per-page "Canonical URL" field in their advanced settings - clear it so the plugin uses the clean permalink, or enter the clean URL. If a theme or snippet builds the canonical from the current request, make it use get_permalink() (or the term link on archives) instead of the requested URL. Pagination parameters are not flagged and can stay.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'filter_url_indexed'          => array(
				'title'       => __( 'Sorted archive URLs can be indexed', 'technical-site-auditor' ),
				'description' => __( 'A sample of category and tag archives was requested with sorting parameters (?orderby=title&order=asc). They answered 200 without a noindex and without a canonical pointing to the clean archive URL, so every sort or filter combination can be indexed as a separate near-duplicate page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Make sorted and filtered archive URLs point to the clean archive. 1) With an SEO plugin (Yoast SEO, Rank Math, SEOPress, All in One SEO), check that canonical output is on for archives: their canonical on a sorted archive names the clean term URL, which solves this. 2) For WooCommerce layered navigation and filter plugins, enable the plugin\'s "noindex filtered results" option if it has one. 3) Without an SEO plugin, print a canonical to the term link on archives from a child theme, or add a noindex for requests that carry orderby or filter_ parameters through the wp_robots filter. Do not block these URLs in robots.txt: a blocked page cannot be read, so its noindex or canonical is never seen.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'hreflang_missing'            => array(
				'title'       => __( 'Missing hreflang tags', 'technical-site-auditor' ),
				'description' => __( 'The site has more than one language and this page has translations, but it carries no <link rel="alternate" hreflang="..."> tags.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WPML, Polylang and TranslatePress print hreflang automatically through wp_head() once translations are linked. 1) Check that the theme\'s header.php calls wp_head(). 2) Open the page in the translation editor and check that its translations are connected to it (Polylang: the Languages box; WPML: the Language box / translation status; TranslatePress: the page must not be excluded from translation). 3) Check that hreflang output is not switched off in the multilingual plugin or in your SEO plugin\'s integration settings, and that a caching plugin is not serving an old copy. Each page should list every language version, including itself, and ideally an x-default.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'duplicate_titles'            => array(
				'title'       => __( 'Several pages share the same title', 'technical-site-auditor' ),
				'description' => __( 'Two or more indexable pages in this scan have exactly the same title. Search results then show identical headlines for different pages, and search engines find it harder to tell which page answers which search.', 'technical-site-auditor' ),
				/* translators: %title% and %sitename% are SEO-plugin title variables, shown literally; they are not placeholders. */
				'how_to_fix'  => __( 'Give each page a title that says what is different about it. The details list the pages that share the title. 1) If they are separate pages (products, locations, posts), edit the SEO title field of each one in your SEO plugin, or change the page titles. 2) If the title comes from a template - for example every page shows only the site name - fix the template: enable title-tag support in the theme, or set a title template such as "%title% | %sitename%" in the SEO plugin for that content type. 3) If the pages really are the same content, keep one, redirect the others to it, or point their canonical at it. Pages marked noindex, pages with a canonical elsewhere and paginated pages are not counted.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'duplicate_meta_descriptions' => array(
				'title'       => __( 'Several pages share the same meta description', 'technical-site-auditor' ),
				'description' => __( 'Two or more indexable pages in this scan have exactly the same meta description, which usually comes from a template or a copied page. Search engines then tend to ignore it and build their own snippet.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Write a description per page that summarises that page. The details list the pages that share it. If a template generates the same text everywhere (for example the site tagline as a default description), change the description template in the SEO plugin for that content type to use the excerpt, or leave the default empty so search engines pick text from each page. For many products, a template built from the product name and short description is a practical start. Pages marked noindex, pages with a canonical elsewhere and paginated pages are not counted.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'canonical_to_redirect'       => array(
				'title'       => __( 'Canonical points to a URL that redirects', 'technical-site-auditor' ),
				'description' => __( 'The page\'s canonical tag names another URL on this site, and that URL answers with a redirect. Search engines are told to index an address that is not a page. Up to 20 different canonical targets are checked per scan.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Point the canonical at the final address shown in the details (where the redirect ends). Common causes: http instead of https or www versus non-www in Settings → General (WordPress Address and Site Address must match the address the site is served on), a changed slug whose old URL is still entered in the SEO plugin\'s per-page "Canonical URL" field, or a trailing-slash difference. Clear or correct the canonical field in the SEO plugin (Yoast SEO, Rank Math, SEOPress: the page\'s Advanced tab) so the plugin generates the right one, then reload the page and check the canonical in the page source.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'canonical_to_noindex'        => array(
				'title'       => __( 'Canonical points to a noindexed URL', 'technical-site-auditor' ),
				'description' => __( 'The page\'s canonical tag names another URL on this site, and that URL carries noindex (robots meta tag or X-Robots-Tag header). The two signals contradict each other: this page hands its ranking to a page that asks not to be indexed, so often neither appears in search. Up to 20 different canonical targets are checked per scan.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Decide which page should be in search results. If it is the canonical target, remove its noindex (SEO plugin: the target page\'s Advanced / Robots setting). If the target is meant to stay out of search, change this page\'s canonical to point at itself - clear the "Canonical URL" field in the SEO plugin\'s per-page settings so the plugin prints a self-referencing canonical - or to another indexable page with the same content. Re-scan to confirm.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'missing_title_tag_support'   => array(
				'title'       => __( 'Theme does not declare title-tag support', 'technical-site-auditor' ),
				'description' => __( 'The active classic theme does not call add_theme_support( \'title-tag\' ), so WordPress does not print the document <title> itself. The theme either prints no title at all, or writes its own <title> tag, which SEO plugins\' title settings and the document title filters cannot reliably control.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Update the theme, or ask its author to add title-tag support. In a child theme (or a code-snippet plugin) add add_theme_support( \'title-tag\' ); in a function hooked to after_setup_theme. If the theme\'s header.php contains its own <title>...</title> line (often <title><?php wp_title(); ?></title>), remove that line at the same time, otherwise the page gets two titles. Afterwards check the page source of the home page and a post: exactly one <title> tag, with the text your SEO plugin or Settings → General sets.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_title_tag_support',
			),
		);
	}

	/**
	 * Run meta checks on one page.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$dom    = isset( $context['dom'] ) ? $context['dom'] : null;
		$url    = isset( $context['url'] ) ? (string) $context['url'] : '';

		// Pages the scanner could not parse carry no DOM - nothing to read.
		if ( ! ( $xpath instanceof DOMXPath ) || ! ( $dom instanceof DOMDocument ) || '' === $url ) {
			return $issues;
		}

		$page_url   = $this->get_page_url( $context );
		$is_noindex = $this->page_is_noindex( $xpath, $context );
		$is_paged   = $this->is_paged_context( $context, $page_url );
		$title_text = '';
		$desc_text  = '';

		// Thresholds.
		$min_title_length     = (int) $this->threshold( 'min_title_length', 30 );
		$max_title_length     = (int) $this->threshold( 'max_title_length', 60 );
		$min_meta_desc_length = (int) $this->threshold( 'min_meta_desc_length', 120 );
		$max_meta_desc_length = (int) $this->threshold( 'max_meta_desc_length', 160 );

		// Check 1: Title tag.
		$title_node = $xpath->query( '//head/title' );

		if ( ! $title_node || 0 === $title_node->length ) {
			$issues[] = $this->create_issue( 'missing_title', $url );
		} else {
			$title_text   = $this->clean_text( $title_node->item( 0 )->textContent );
			$title_length = $this->text_length( $title_text );

			if ( '' === $title_text ) {
				$issues[] = $this->create_issue( 'missing_title', $url );
			} elseif ( $title_length < $min_title_length ) {
				$issues[] = $this->create_issue(
					'title_too_short',
					$url,
					array(
						'length'  => $title_length,
						'minimum' => $min_title_length,
						'title'   => $title_text,
					)
				);
			} elseif ( $title_length > $max_title_length ) {
				$issues[] = $this->create_issue(
					'title_too_long',
					$url,
					array(
						'length'  => $title_length,
						'maximum' => $max_title_length,
						'title'   => $title_text,
					)
				);
			}
		}

		// Check 2: Meta description.
		$meta_desc = $xpath->query( '//head/meta[translate(@name, "DESCRIPTION", "description")="description"]/@content' );

		if ( ! $meta_desc || 0 === $meta_desc->length ) {
			$issues[] = $this->create_issue( 'missing_meta_desc', $url );
		} else {
			$desc_text   = $this->clean_text( $meta_desc->item( 0 )->nodeValue );
			$desc_length = $this->text_length( $desc_text );

			if ( '' === $desc_text ) {
				$issues[] = $this->create_issue( 'missing_meta_desc', $url );
			} elseif ( $desc_length < $min_meta_desc_length ) {
				$issues[] = $this->create_issue(
					'meta_desc_too_short',
					$url,
					array(
						'length'  => $desc_length,
						'minimum' => $min_meta_desc_length,
					)
				);
			} elseif ( $desc_length > $max_meta_desc_length ) {
				$issues[] = $this->create_issue(
					'meta_desc_too_long',
					$url,
					array(
						'length'  => $desc_length,
						'maximum' => $max_meta_desc_length,
					)
				);
			}
		}

		// A noindexed page (cart, checkout, account, thank-you pages, pages
		// hidden on purpose) never shows a search snippet, so its title
		// length and description are not findings. A missing title still is.
		if ( $is_noindex ) {
			$snippet_types = array( 'title_too_short', 'title_too_long', 'missing_meta_desc', 'meta_desc_too_short', 'meta_desc_too_long' );
			$issues        = array_values(
				array_filter(
					$issues,
					function ( $issue ) use ( $snippet_types ) {
						return ! ( is_array( $issue ) && isset( $issue['issue_type'] ) && in_array( $issue['issue_type'], $snippet_types, true ) );
					}
				)
			);
		}

		// Check 3: Viewport.
		$viewport = $xpath->query( '//head/meta[translate(@name, "VIEWPORT", "viewport")="viewport"]' );

		if ( ! $viewport || 0 === $viewport->length ) {
			$issues[] = $this->create_issue( 'missing_viewport', $url );
		}

		// Check 4: Open Graph tags.
		$og_title = $xpath->query( '//head/meta[@property="og:title"]' );
		$og_desc  = $xpath->query( '//head/meta[@property="og:description"]' );
		$og_image = $xpath->query( '//head/meta[@property="og:image" or @property="og:image:url"]/@content' );

		if ( 0 === $og_title->length && 0 === $og_desc->length && 0 === $og_image->length ) {
			// No Open Graph tags at all.
			$issues[] = $this->create_issue( 'missing_og_tags', $url );
		} else {
			if ( 0 === $og_title->length ) {
				// Partial OG set without og:title is still incomplete.
				$issues[] = $this->create_issue(
					'missing_og_tags',
					$url,
					array(
						'note' => __( 'Some Open Graph tags are present but og:title is missing.', 'technical-site-auditor' ),
					)
				);
			}

			if ( 0 === $og_image->length ) {
				$issues[] = $this->create_issue( 'missing_og_image', $url );
			}
		}

		// Check 5: Language declaration. The accessibility checker reports the
		// same condition (html_no_lang) when it is active, so only report it
		// here when that checker is not running - one finding per condition.
		if ( ! $this->accessibility_checker_active() ) {
			$html = $dom->getElementsByTagName( 'html' )->item( 0 );
			$lang = $html ? trim( $html->getAttribute( 'lang' ) ) : '';

			$content_language = $xpath->query( '//head/meta[translate(@http-equiv, "CONTENT-LANGUAGE", "content-language")="content-language"]' );

			if ( '' === $lang && 0 === $content_language->length ) {
				$issues[] = $this->create_issue( 'missing_language_meta', $url );
			}
		}

		// Check 6: Twitter Cards.
		$twitter_card  = $xpath->query( '//head/meta[@name="twitter:card"]' );
		$twitter_title = $xpath->query( '//head/meta[@name="twitter:title"]' );
		$twitter_image = $xpath->query( '//head/meta[@name="twitter:image"]' );

		// Complete Open Graph tags (og:title + og:image) work as a Twitter
		// Card fallback, so only flag when OG is also incomplete.
		$has_complete_og = ( $og_title->length > 0 && $og_image->length > 0 );

		if ( 0 === $twitter_card->length ) {
			if ( ! $has_complete_og ) {
				$issues[] = $this->create_issue( 'missing_twitter_card', $url );
			}
		} else {
			if ( 0 === $twitter_title->length && 0 === $og_title->length ) {
				$issues[] = $this->create_issue( 'missing_twitter_title', $url );
			}
			if ( 0 === $twitter_image->length && 0 === $og_image->length ) {
				$issues[] = $this->create_issue( 'missing_twitter_image', $url );
			}
		}

		// Check 7: Canonical URL.
		$canonical_result = $this->check_canonical( $xpath, $context, $page_url );
		$issues           = array_merge( $issues, $canonical_result['issues'] );

		// Check 7b: where the canonical points - a redirect or a noindexed
		// page (budgeted probe, only when it names another URL).
		if ( '' !== $canonical_result['canonical'] ) {
			$issues = array_merge(
				$issues,
				$this->check_canonical_target( isset( $context['scan_id'] ) ? (int) $context['scan_id'] : 0, $url, $page_url, $canonical_result['canonical'], $context )
			);
		}

		// Check 8: Hreflang (multilingual sites with more than one language).
		if ( $this->page_should_have_hreflang( $context ) ) {
			$hreflang = $xpath->query( '//head/link[translate(@rel, "ALTERNATE", "alternate")="alternate"][@hreflang]' );

			if ( 0 === $hreflang->length ) {
				$issues[] = $this->create_issue( 'hreflang_missing', $url );
			}
		}

		// Scan-wide state for finalize(): duplicate titles/descriptions and the
		// og:image size verdict. Noindexed pages are not in the index, so they
		// cannot compete with anything; paginated pages legitimately repeat
		// the base title; a page canonicalised elsewhere is consolidated.
		$scan_id = isset( $context['scan_id'] ) ? (int) $context['scan_id'] : 0;

		if ( $scan_id > 0 && ! $is_noindex ) {
			$count_text = ! $is_paged && ! $canonical_result['points_elsewhere'];
			$og_url     = ( $og_image->length > 0 ) ? trim( (string) $og_image->item( 0 )->nodeValue ) : '';

			$this->record_page(
				$scan_id,
				$page_url,
				$count_text ? $title_text : '',
				$count_text ? $desc_text : '',
				$og_url,
				$xpath
			);
		}

		return $this->fold_head_closed_early( $issues, $xpath, $url );
	}

	/**
	 * Site-wide checks, run once per scan.
	 *
	 * @param array $context Site-wide context (home_url, home_html, deadline, ...).
	 * @return array Issues found.
	 */
	public function check_site_wide( $context ) {
		$issues = array();

		if ( ! is_array( $context ) ) {
			$context = array();
		}

		try {
			$issues = array_merge( $issues, $this->check_favicon( $context ) );
		} catch ( Throwable $e ) {
			unset( $e );
		}

		try {
			$issues = array_merge( $issues, $this->check_filter_urls( $context ) );
		} catch ( Throwable $e ) {
			unset( $e );
		}

		try {
			$issues = array_merge( $issues, $this->check_title_tag_support( $context ) );
		} catch ( Throwable $e ) {
			unset( $e );
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * End-of-scan pass: duplicate titles, duplicate meta descriptions and
	 * og:image files smaller than 1200 x 630.
	 *
	 * Duplicates that were found are real whether or not the scan covered the
	 * whole site, so they are reported on incomplete scans too - only the
	 * absence of duplicates would depend on completeness, and nothing is
	 * concluded from that. An incomplete scan adds a note that more pages may
	 * share the value.
	 *
	 * @param int   $scan_id Scan ID.
	 * @param array $context End-of-scan context, see WTSA_Checker_Base::finalize().
	 * @return array Issues found.
	 */
	public function finalize( $scan_id, $context = array() ) {
		$scan_id = (int) $scan_id;

		if ( $scan_id <= 0 ) {
			return array();
		}

		// The last batch runs finalize() in its own request, before the
		// shutdown flush - store what it accumulated first.
		$this->flush_state( $scan_id );

		$key   = $this->state_key( $scan_id );
		$state = get_transient( $key );

		// Consumed here and nowhere else: drop it before evaluating, so it
		// cannot leak into a later scan if the evaluation bails out.
		delete_transient( $key );
		unset( self::$stored[ $scan_id ], self::$pending[ $scan_id ] );

		if ( ! $this->is_valid_state( $state, $scan_id ) || empty( $state['pages'] ) ) {
			return array();
		}

		$complete = ! empty( $context['complete'] );
		$issues   = array();

		try {
			$groups = array(
				0 => array(),
				1 => array(),
				2 => array(),
			);

			foreach ( $state['pages'] as $page => $packed ) {
				$parts = explode( '|', (string) $packed );

				for ( $i = 0; $i < 3; $i++ ) {
					if ( ! empty( $parts[ $i ] ) ) {
						$groups[ $i ][ $parts[ $i ] ][] = (string) $page;
					}
				}
			}

			$issues = array_merge(
				$this->build_duplicate_issues( 'duplicate_titles', $groups[0], $state, $complete ),
				$this->build_duplicate_issues( 'duplicate_meta_descriptions', $groups[1], $state, $complete ),
				$this->build_og_image_issues( $groups[2], $state )
			);
		} catch ( Throwable $e ) {
			unset( $e );
			return array();
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Check the canonical tag of one page.
	 *
	 * This is the only canonical implementation in the plugin (the robots
	 * checker used to carry a second one with different rules).
	 *
	 * Rules:
	 * - The page is compared as it was actually served: when the request was
	 *   redirected, the final URL is the page whose HTML was read.
	 * - Hosts compare case-insensitively; paths compare after percent-decoding
	 *   and case-folding (WordPress resolves case variants of a slug to the
	 *   same post) and without the trailing slash; query strings are ignored
	 *   on both sides.
	 * - A paginated archive (/page/N/, ?paged=N) or a paginated post (/N/)
	 *   pointing at its first page is a deliberate SEO-plugin choice and is
	 *   not reported.
	 * - A scheme mismatch and a www/non-www mismatch are warnings; a canonical
	 *   on a completely different host is a notice (syndication and some
	 *   multilingual setups do this on purpose).
	 * - Several canonical tags that disagree are reported, because search
	 *   engines then ignore all of them.
	 *
	 * @param DOMXPath $xpath    XPath instance.
	 * @param array    $context  Per-URL context.
	 * @param string   $page_url URL of the page as served.
	 * @return array {
	 *     @type array $issues           Issues found.
	 *     @type bool  $points_elsewhere True when the canonical names another page.
	 * }
	 */
	private function check_canonical( $xpath, $context, $page_url ) {
		$result = array(
			'issues'           => array(),
			'points_elsewhere' => false,
			'canonical'        => '',
		);

		$url   = (string) $context['url'];
		$nodes = $xpath->query( '//head/link[contains(concat(" ", translate(normalize-space(@rel), "CANONICAL", "canonical"), " "), " canonical ")]/@href' );

		if ( ! $nodes || 0 === $nodes->length ) {
			$result['issues'][] = $this->create_missing_canonical_issue( $context );
			return $result;
		}

		$canonicals = array();

		foreach ( $nodes as $node ) {
			$href = trim( (string) $node->nodeValue );

			if ( '' !== $href ) {
				$canonicals[] = $this->normalize_url( $href, $page_url );
			}
		}

		if ( empty( $canonicals ) ) {
			$result['issues'][] = $this->create_missing_canonical_issue( $context );
			return $result;
		}

		$canonical_url = $canonicals[0];

		// Several canonical tags that name different URLs.
		$distinct = array_unique( array_map( array( $this, 'canonical_compare_key' ), $canonicals ) );

		if ( count( $distinct ) > 1 ) {
			$result['issues'][] = $this->create_issue(
				'canonical_mismatch',
				$url,
				array(
					'canonical'  => implode( ', ', array_slice( array_unique( $canonicals ), 0, 3 ) ),
					'current'    => $page_url,
					'note'       => __( 'The page has more than one canonical tag and they name different URLs. Search engines ignore conflicting canonicals, so keep exactly one - usually two plugins, or the theme and a plugin, both print one.', 'technical-site-auditor' ),
					'dedupe_key' => 'multiple',
				)
			);
			$result['points_elsewhere'] = true;
			return $result;
		}

		$result['canonical'] = $canonical_url;

		$parsed_canonical = wp_parse_url( $canonical_url );
		$parsed_page      = wp_parse_url( $page_url );

		if ( ! is_array( $parsed_canonical ) || ! is_array( $parsed_page ) ) {
			return $result;
		}

		// Tracking or sorting parameters in the canonical.
		if ( ! empty( $parsed_canonical['query'] ) ) {
			$query_params = array();
			wp_parse_str( (string) $parsed_canonical['query'], $query_params );

			$bad_names    = array( 'ref', 'sort', 'orderby', 'order', 'fbclid', 'gclid' );
			$bad_prefixes = array( 'utm_', 'filter_' );

			foreach ( array_keys( $query_params ) as $param_name ) {
				$param_name = strtolower( (string) $param_name );
				$is_bad     = in_array( $param_name, $bad_names, true );

				if ( ! $is_bad ) {
					foreach ( $bad_prefixes as $prefix ) {
						if ( 0 === strpos( $param_name, $prefix ) ) {
							$is_bad = true;
							break;
						}
					}
				}

				if ( $is_bad ) {
					$result['issues'][] = $this->create_issue(
						'canonical_with_params',
						$url,
						array(
							'canonical' => $canonical_url,
							'params'    => (string) $parsed_canonical['query'],
						)
					);
					break;
				}
			}
		}

		$canonical_host   = isset( $parsed_canonical['host'] ) ? strtolower( (string) $parsed_canonical['host'] ) : '';
		$page_host        = isset( $parsed_page['host'] ) ? strtolower( (string) $parsed_page['host'] ) : '';
		$canonical_scheme = isset( $parsed_canonical['scheme'] ) ? strtolower( (string) $parsed_canonical['scheme'] ) : '';
		$page_scheme      = isset( $parsed_page['scheme'] ) ? strtolower( (string) $parsed_page['scheme'] ) : '';

		// Different host.
		if ( '' !== $canonical_host && '' !== $page_host && $canonical_host !== $page_host ) {
			$result['points_elsewhere'] = true;

			$www_only = ( preg_replace( '/^www\./', '', $canonical_host ) === preg_replace( '/^www\./', '', $page_host ) );

			$details = array(
				'canonical' => $canonical_url,
				'current'   => $page_url,
			);

			if ( $www_only ) {
				$details['note'] = __( 'The canonical differs from the page only by "www." - the site is reachable under one host but declares the other. Make WordPress Address and Site Address (Settings → General) use the host you want, and redirect the other one to it.', 'technical-site-auditor' );
			} else {
				$details['note']     = __( 'The canonical points to a different domain - verify this is intentional (syndicated content and some multilingual setups do this on purpose).', 'technical-site-auditor' );
				$details['severity'] = 'notice';
			}

			$result['issues'][] = $this->create_issue( 'canonical_mismatch', $url, $details );
			return $result;
		}

		$canonical_path = $this->canonical_path( $canonical_url );
		$page_path      = $this->canonical_path( $page_url );

		if ( $canonical_path !== $page_path ) {
			if ( $this->is_first_page_of( $page_path, $canonical_path, $context ) ) {
				// Paginated page canonicalised to page 1: deliberate.
				$result['points_elsewhere'] = true;
				return $result;
			}

			$result['points_elsewhere'] = true;
			$result['issues'][]         = $this->create_issue(
				'canonical_mismatch',
				$url,
				array(
					'canonical' => $canonical_url,
					'current'   => $page_url,
				)
			);

			return $result;
		}

		// Same page, different scheme (http canonical on an https page or the
		// other way round): it names a different URL.
		if ( '' !== $canonical_scheme && '' !== $page_scheme && $canonical_scheme !== $page_scheme ) {
			$result['issues'][] = $this->create_issue(
				'canonical_mismatch',
				$url,
				array(
					'canonical' => $canonical_url,
					'current'   => $page_url,
					'note'      => __( 'The canonical URL uses a different scheme (http/https) than the page itself. Point the canonical at the same scheme as the page - usually by making both addresses under Settings → General start with https://.', 'technical-site-auditor' ),
				)
			);
		}

		return $result;
	}

	/**
	 * One finding instead of three when the head was closed early.
	 *
	 * A body-only element inside <head> (a <div> from a tracking snippet, an
	 * <img> in a <noscript>) ends the head for every HTML parser. The <title>,
	 * viewport and canonical printed after it are then children of <body>, and
	 * the three "missing" checks, which rightly look in the head only, each
	 * reported a tag the site does print. They are replaced by one issue that
	 * names the cause.
	 *
	 * @param array    $issues Issues of this page.
	 * @param DOMXPath $xpath  XPath of the page.
	 * @param string   $url    Page URL.
	 * @return array
	 */
	private function fold_head_closed_early( $issues, $xpath, $url ) {
		$in_body = array(
			'missing_title'     => array( '//body//title[not(ancestor::*[local-name()="svg"])]', '<title>' ),
			'missing_viewport'  => array( '//body//meta[translate(@name, "VIEWPORT", "viewport")="viewport"]', '<meta name="viewport">' ),
			'missing_canonical' => array( '//body//link[contains(concat(" ", translate(normalize-space(@rel), "CANONICAL", "canonical"), " "), " canonical ")]', '<link rel="canonical">' ),
		);

		$moved = array();

		foreach ( $issues as $issue ) {
			$type = ( is_array( $issue ) && isset( $issue['issue_type'] ) ) ? (string) $issue['issue_type'] : '';

			if ( ! isset( $in_body[ $type ] ) || isset( $moved[ $type ] ) ) {
				continue;
			}

			// An empty <title> in the head is a real missing title.
			if ( 'missing_title' === $type ) {
				$in_head = $xpath->query( '//head/title' );

				if ( $in_head && $in_head->length > 0 ) {
					continue;
				}
			}

			$nodes = $xpath->query( $in_body[ $type ][0] );

			if ( $nodes && $nodes->length > 0 ) {
				$moved[ $type ] = $in_body[ $type ][1];
			}
		}

		if ( empty( $moved ) ) {
			return $issues;
		}

		// The element that ended the head is the first one in the body.
		$culprit = '';
		$first   = $xpath->query( '//body/*[1]' );

		if ( $first && $first->length > 0 && $first->item( 0 ) instanceof DOMElement ) {
			$node    = $first->item( 0 );
			$culprit = '<' . strtolower( $node->nodeName );

			foreach ( array( 'id', 'class' ) as $attribute ) {
				$value = trim( (string) $node->getAttribute( $attribute ) );

				if ( '' !== $value ) {
					$culprit .= ' ' . $attribute . '="' . substr( $value, 0, 60 ) . '"';
				}
			}

			$culprit .= '>';
		}

		$kept = array();

		foreach ( $issues as $issue ) {
			$type = ( is_array( $issue ) && isset( $issue['issue_type'] ) ) ? (string) $issue['issue_type'] : '';

			if ( ! isset( $moved[ $type ] ) ) {
				$kept[] = $issue;
			}
		}

		$tags = array_values( $moved );
		sort( $tags );

		$kept[] = $this->create_issue(
			'head_closed_early',
			$url,
			array(
				'culprit' => $culprit,
				'tags'    => $tags,
				'items'   => array_map(
					function ( $tag ) {
						return array(
							'label' => $tag,
							'url'   => '',
						);
					},
					$tags
				),
			)
		);

		return $kept;
	}

	/**
	 * Build the missing_canonical issue for a page, with the fix type that
	 * fits the page kind.
	 *
	 * WordPress core prints rel=canonical itself on singular pages, so there
	 * a missing tag is a theme/plugin fault the add_canonical fix does not
	 * address (guided). On archives and the blog home core prints nothing;
	 * the add_canonical fix covers that case when no SEO plugin owns the
	 * canonical (auto), otherwise the SEO plugin's settings do (guided).
	 *
	 * @param array $context Per-URL context.
	 * @return array Issue.
	 */
	private function create_missing_canonical_issue( $context ) {
		$singular = $this->is_singular_context( $context );

		if ( $singular ) {
			$details = array(
				'page_kind' => 'singular',
				'fix_type'  => 'guided',
				'note'      => __( 'WordPress prints a canonical on single posts and pages by itself. It is missing here, so the theme does not call wp_head() or a plugin or snippet removed rel_canonical.', 'technical-site-auditor' ),
			);
		} else {
			$details = array(
				'page_kind' => 'archive',
				'note'      => __( 'WordPress core does not print a canonical on archives or the blog home; an SEO plugin or the canonical fix adds one.', 'technical-site-auditor' ),
			);

			$seo_plugin = $this->get_seo_plugin_name();

			if ( '' !== $seo_plugin ) {
				$details['fix_type']   = 'guided';
				$details['seo_plugin'] = $seo_plugin;
				$details['note']       = sprintf(
					/* translators: %s: SEO plugin name. */
					__( '%s is active but prints no canonical on this page. Check that its canonical output is not switched off for this archive type.', 'technical-site-auditor' ),
					$seo_plugin
				);
			}
		}

		return $this->create_issue( 'missing_canonical', (string) $context['url'], $details );
	}

	/**
	 * Whether a page is the n-th page of something whose first page is the
	 * canonical.
	 *
	 * @param string $page_path      Normalised page path.
	 * @param string $canonical_path Normalised canonical path.
	 * @param array  $context        Per-URL context.
	 * @return bool
	 */
	private function is_first_page_of( $page_path, $canonical_path, $context ) {
		// Archive pagination: /page/N.
		if ( preg_match( '#/page/\d+$#', $page_path ) ) {
			return preg_replace( '#/page/\d+$#', '', $page_path ) === $canonical_path;
		}

		// Paginated single post (<!--nextpage-->): /post-name/N.
		if ( $this->is_singular_context( $context ) && preg_match( '#/\d+$#', $page_path ) ) {
			return preg_replace( '#/\d+$#', '', $page_path ) === $canonical_path;
		}

		// Plain permalinks (?paged=N / ?page=N) never get here: queries are
		// ignored, so their path equals the canonical's.
		return false;
	}

	/**
	 * Normalised path for canonical comparison.
	 *
	 * @param string $url URL.
	 * @return string Lowercased, percent-decoded path without trailing slash.
	 */
	private function canonical_path( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		$path = is_string( $path ) ? rawurldecode( $path ) : '';
		$path = rtrim( $path, '/' );

		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $path, 'UTF-8' ) : strtolower( $path );
	}

	/**
	 * Comparison key (scheme + host + path) for telling canonicals apart.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private function canonical_compare_key( $url ) {
		$scheme = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_SCHEME ) );
		$host   = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );

		return $scheme . '://' . $host . $this->canonical_path( $url );
	}

	/**
	 * URL of the page whose HTML was read: the final URL after redirects.
	 *
	 * @param array $context Per-URL context.
	 * @return string
	 */
	private function get_page_url( $context ) {
		if ( ! empty( $context['redirected'] ) && ! empty( $context['final_url'] ) && is_string( $context['final_url'] ) ) {
			return $context['final_url'];
		}

		return (string) $context['url'];
	}

	/**
	 * Whether the page is singular for WordPress (rel_canonical() prints).
	 *
	 * A static front page is singular too.
	 *
	 * @param array $context Per-URL context.
	 * @return bool
	 */
	private function is_singular_context( $context ) {
		$type = isset( $context['type'] ) ? (string) $context['type'] : '';

		if ( ! empty( $context['is_singular'] ) || in_array( $type, array( 'singular', 'attachment' ), true ) ) {
			return true;
		}

		if ( 'home' === $type || ! empty( $context['is_front'] ) ) {
			return 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) > 0;
		}

		return false;
	}

	/**
	 * Whether this is page 2+ of a listing.
	 *
	 * @param array  $context  Per-URL context.
	 * @param string $page_url Page URL as served.
	 * @return bool
	 */
	private function is_paged_context( $context, $page_url ) {
		if ( isset( $context['type'] ) && 'paged' === $context['type'] ) {
			return true;
		}

		$path = (string) wp_parse_url( $page_url, PHP_URL_PATH );

		if ( preg_match( '#/page/(\d+)/?$#', $path, $match ) && (int) $match[1] > 1 ) {
			return true;
		}

		$query = (string) wp_parse_url( $page_url, PHP_URL_QUERY );

		if ( '' !== $query ) {
			$params = array();
			wp_parse_str( $query, $params );

			foreach ( array( 'paged', 'page' ) as $name ) {
				if ( isset( $params[ $name ] ) && is_scalar( $params[ $name ] ) && (int) $params[ $name ] > 1 ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Whether the page is noindex (robots/googlebot meta or X-Robots-Tag).
	 *
	 * @param DOMXPath $xpath   XPath instance.
	 * @param array    $context Per-URL context.
	 * @return bool
	 */
	private function page_is_noindex( $xpath, $context ) {
		$metas = $xpath->query( '//head/meta[translate(@name, "ROBTSGLE", "robtsgle")="robots" or translate(@name, "ROBTSGLE", "robtsgle")="googlebot"]/@content' );

		if ( $metas ) {
			foreach ( $metas as $meta ) {
				if ( preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/i', (string) $meta->nodeValue ) ) {
					return true;
				}
			}
		}

		$header = $this->header_value( isset( $context['headers'] ) ? $context['headers'] : array(), 'x-robots-tag' );

		return '' !== $header && 1 === preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/i', $header );
	}

	/**
	 * Read a response header as a string, whatever shape the headers come in.
	 *
	 * Repeated headers arrive as arrays; WordPress may hand over a
	 * case-insensitive dictionary object instead of an array.
	 *
	 * @param mixed  $headers Headers (array, ArrayAccess or object).
	 * @param string $name    Lowercase header name.
	 * @return string
	 */
	private function header_value( $headers, $name ) {
		$value = null;

		if ( is_array( $headers ) ) {
			foreach ( $headers as $key => $header_value ) {
				if ( strtolower( (string) $key ) === $name ) {
					$value = $header_value;
					break;
				}
			}
		} elseif ( $headers instanceof ArrayAccess ) {
			$value = isset( $headers[ $name ] ) ? $headers[ $name ] : null;
		}

		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Collapse whitespace and decode entities in a title or description.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private function clean_text( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( is_string( $text ) ? $text : '' );
	}

	/**
	 * Character length of a string.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private function text_length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Name of the active SEO plugin that owns canonicals, or ''.
	 *
	 * Constants and classes rather than active_plugins, so network-activated
	 * plugins on multisite count too.
	 *
	 * @return string
	 */
	private function get_seo_plugin_name() {
		$plugins = array(
			'Yoast SEO'         => defined( 'WPSEO_VERSION' ),
			'Rank Math'         => class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ),
			'All in One SEO'    => defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ),
			'SEOPress'          => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework' => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
			'Slim SEO'          => defined( 'SLIM_SEO_VER' ) || class_exists( 'SlimSEO\\Plugin' ),
			'Squirrly SEO'      => defined( 'SQ_VERSION' ),
		);

		foreach ( $plugins as $name => $active ) {
			if ( $active ) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Whether the accessibility checker (html_no_lang) is active this scan.
	 *
	 * @return bool
	 */
	private function accessibility_checker_active() {
		static $active = null;

		if ( null === $active ) {
			$active = class_exists( 'WTSA_Checker_Accessibility' ) && function_exists( 'wtsa_is_checker_enabled' ) && wtsa_is_checker_enabled( 'accessibility' );
		}

		return $active;
	}

	/**
	 * Whether this page should carry hreflang links.
	 *
	 * Only on sites with more than one language, and only on pages that have
	 * a translation (Polylang and WPML print hreflang only for translated
	 * content; TranslatePress translates every page automatically).
	 *
	 * @param array $context Per-URL context.
	 * @return bool
	 */
	private function page_should_have_hreflang( $context ) {
		$post_id   = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;
		$post_type = isset( $context['post_type'] ) ? (string) $context['post_type'] : '';
		$is_front  = ! empty( $context['is_front'] ) || ( isset( $context['type'] ) && 'home' === $context['type'] );

		// Polylang.
		if ( function_exists( 'pll_languages_list' ) ) {
			$languages = pll_languages_list();

			if ( ! is_array( $languages ) || count( $languages ) < 2 ) {
				return false;
			}

			if ( $is_front ) {
				return true;
			}

			if ( $post_id > 0 && function_exists( 'pll_get_post_translations' ) ) {
				$translations = pll_get_post_translations( $post_id );
				return is_array( $translations ) && count( $translations ) > 1;
			}

			return false;
		}

		// WPML.
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$languages = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );

			if ( ! is_array( $languages ) || count( $languages ) < 2 ) {
				return false;
			}

			if ( $is_front ) {
				return true;
			}

			if ( $post_id > 0 && '' !== $post_type ) {
				$element_type = 'post_' . $post_type;
				$trid         = apply_filters( 'wpml_element_trid', null, $post_id, $element_type );

				if ( $trid ) {
					$translations = apply_filters( 'wpml_get_element_translations', null, $trid, $element_type );
					return is_array( $translations ) && count( $translations ) > 1;
				}
			}

			return false;
		}

		// TranslatePress: every page exists in every published language.
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			$settings  = get_option( 'trp_settings', array() );
			$languages = ( is_array( $settings ) && isset( $settings['publish-languages'] ) && is_array( $settings['publish-languages'] ) ) ? $settings['publish-languages'] : array();

			return count( $languages ) > 1;
		}

		return false;
	}

	/**
	 * Whether the site-wide time budget is used up.
	 *
	 * @param array $context Site-wide context.
	 * @return bool
	 */
	private function past_deadline( $context ) {
		return isset( $context['deadline'] ) && (int) $context['deadline'] > 0 && time() > (int) $context['deadline'];
	}

	/**
	 * Site-wide: no Site Icon, no icon link and no real /favicon.ico.
	 *
	 * Since WordPress 5.4 a request for /favicon.ico without a physical file
	 * is answered by do_favicon() with a redirect to the Site Icon, or to the
	 * grey WordPress logo when none is set. Following that redirect would
	 * always find "an image", so the probe does not follow redirects.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_favicon( $context ) {
		if ( function_exists( 'has_site_icon' ) && has_site_icon() ) {
			return array();
		}

		$home_url  = ! empty( $context['home_url'] ) && is_string( $context['home_url'] ) ? $context['home_url'] : home_url( '/' );
		$home_html = isset( $context['home_html'] ) && is_string( $context['home_html'] ) ? $context['home_html'] : '';

		// The theme or a plugin prints its own icon link.
		if ( '' !== $home_html && preg_match( '/<link\b[^>]*\brel\s*=\s*["\']?[^"\'>]*\bicon\b/i', $home_html ) ) {
			return array();
		}

		if ( $this->past_deadline( $context ) ) {
			return array();
		}

		$response = wp_remote_get(
			home_url( '/favicon.ico' ),
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'reject_unsafe_urls'  => true,
				'sslverify'           => false,
				'limit_response_size' => 1024,
			)
		);

		if ( is_wp_error( $response ) ) {
			// Inconclusive: say nothing rather than guess.
			return array();
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$type     = $this->header_value( wp_remote_retrieve_headers( $response ), 'content-type' );
		$location = $this->header_value( wp_remote_retrieve_headers( $response ), 'location' );

		// A physical favicon.ico in the web root.
		if ( 200 === $code && 0 === stripos( $type, 'image/' ) ) {
			return array();
		}

		$details = array();

		if ( $code >= 300 && $code < 400 ) {
			if ( false !== strpos( $location, '/wp-includes/images/w-logo' ) ) {
				$details['note'] = __( 'Browsers asking for /favicon.ico get the default grey WordPress logo.', 'technical-site-auditor' );
			} elseif ( '' !== $location ) {
				// Redirected somewhere else (CDN, custom handler): assume handled.
				return array();
			}
		} elseif ( 200 === $code ) {
			// 200 but not an image (soft 404 page, HTML).
			$details['note'] = __( '/favicon.ico answers with a page that is not an image.', 'technical-site-auditor' );
		} elseif ( $code >= 400 && $code < 500 ) {
			$details['note'] = __( '/favicon.ico does not exist.', 'technical-site-auditor' );
		} else {
			// 5xx and anything unexpected: inconclusive.
			return array();
		}

		$details['status'] = $code;

		return array( $this->create_issue( 'missing_favicon', $home_url, $details ) );
	}

	/**
	 * Site-wide: are sorted archive URLs indexable?
	 *
	 * The scan never discovers query-string URLs, so the sorted variants are
	 * probed directly: up to three term archives of public taxonomies (with
	 * posts), requested with ?orderby=title&order=asc - both are public
	 * query vars WordPress honours on every archive. A variant counts as
	 * indexable when it answers 200, carries no noindex (meta or
	 * X-Robots-Tag) and has no canonical naming the clean archive URL.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_filter_urls( $context ) {
		if ( ! function_exists( 'get_taxonomies' ) || ! function_exists( 'get_terms' ) ) {
			return array();
		}

		// A site hidden from search engines is reported once, by the security
		// checker (blog_public_discouraged); nothing here is indexable.
		if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
			return array();
		}

		$taxonomies = get_taxonomies(
			array(
				'public'             => true,
				'publicly_queryable' => true,
			),
			'names'
		);

		if ( ! is_array( $taxonomies ) ) {
			return array();
		}

		unset( $taxonomies['post_format'] );

		// Product taxonomies first: that is where layered navigation creates
		// real crawlable filter links.
		$preferred  = array_values( array_intersect( array( 'product_cat', 'product_tag', 'category', 'post_tag' ), $taxonomies ) );
		$taxonomies = array_values( array_unique( array_merge( $preferred, array_values( $taxonomies ) ) ) );
		$terms      = array();

		foreach ( $taxonomies as $taxonomy ) {
			$found = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
					'number'     => 1,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);

			$first = is_array( $found ) ? reset( $found ) : false;

			if ( is_object( $first ) ) {
				$terms[] = $first;
			}

			if ( count( $terms ) >= 3 ) {
				break;
			}
		}

		$indexable = array();
		$probed    = 0;

		foreach ( $terms as $term ) {
			if ( $this->past_deadline( $context ) ) {
				break;
			}

			$clean_url = get_term_link( $term );

			if ( ! is_string( $clean_url ) || '' === $clean_url ) {
				continue;
			}

			$probe_url = add_query_arg(
				array(
					'orderby' => 'title',
					'order'   => 'asc',
				),
				$clean_url
			);

			$response = wp_remote_get(
				$probe_url,
				array(
					'timeout'             => 8,
					'redirection'         => 3,
					'reject_unsafe_urls'  => true,
					'sslverify'           => false,
					'limit_response_size' => 512 * 1024,
				)
			);

			++$probed;

			if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
				continue;
			}

			$headers = wp_remote_retrieve_headers( $response );
			$robots  = $this->header_value( $headers, 'x-robots-tag' );

			if ( false !== stripos( $robots, 'noindex' ) ) {
				continue;
			}

			$body = (string) wp_remote_retrieve_body( $response );
			$head = $body;
			$pos  = stripos( $body, '</head>' );

			if ( false !== $pos ) {
				$head = substr( $body, 0, $pos );
			}

			if ( preg_match_all( '/<meta\b[^>]*>/i', $head, $metas ) ) {
				$noindex = false;

				foreach ( $metas[0] as $meta ) {
					if ( preg_match( '/\bname\s*=\s*["\']?(robots|googlebot)\b/i', $meta ) && preg_match( '/\bcontent\s*=\s*["\'][^"\']*(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/i', $meta ) ) {
						$noindex = true;
						break;
					}
				}

				if ( $noindex ) {
					continue;
				}
			}

			$canonical = '';

			if ( preg_match_all( '/<link\b[^>]*>/i', $head, $links ) ) {
				foreach ( $links[0] as $link ) {
					if ( preg_match( '/\brel\s*=\s*["\']?[^"\'>]*\bcanonical\b/i', $link ) && preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $link, $href ) ) {
						$canonical = $this->normalize_url( html_entity_decode( trim( $href[1] ), ENT_QUOTES, 'UTF-8' ), $probe_url );
						break;
					}
				}
			}

			// A canonical naming the clean archive consolidates every variant.
			if ( '' !== $canonical && '' === (string) wp_parse_url( $canonical, PHP_URL_QUERY ) && $this->canonical_path( $canonical ) === $this->canonical_path( $clean_url ) ) {
				continue;
			}

			$indexable[] = array(
				'url'       => $probe_url,
				'taxonomy'  => $term->taxonomy,
				'canonical' => '' !== $canonical ? $canonical : __( '(none)', 'technical-site-auditor' ),
			);
		}

		if ( empty( $indexable ) ) {
			return array();
		}

		$details = array(
			'probed'    => $probed,
			'indexable' => $indexable,
			'note'      => __( 'Sorted variants of these archives can be indexed as separate pages.', 'technical-site-auditor' ),
		);

		// Layered navigation turns product archives into many crawlable
		// filter links, so a product taxonomy is a real duplicate risk.
		foreach ( $indexable as $entry ) {
			if ( in_array( $entry['taxonomy'], array( 'product_cat', 'product_tag' ), true ) ) {
				$details['severity'] = 'warning';
				break;
			}
		}

		return array( $this->create_issue( 'filter_url_indexed', $indexable[0]['url'], $details ) );
	}

	/**
	 * Transient key of a scan's meta state.
	 *
	 * @param int $scan_id Scan ID.
	 * @return string
	 */
	private function state_key( $scan_id ) {
		return 'wtsa_meta_state_' . (int) $scan_id;
	}

	/**
	 * Whether a stored state belongs to the scan.
	 *
	 * @param mixed $state   Stored value.
	 * @param int   $scan_id Scan ID.
	 * @return bool
	 */
	private function is_valid_state( $state, $scan_id ) {
		return is_array( $state )
			&& isset( $state['scan_id'], $state['pages'], $state['texts'], $state['og'] )
			&& (int) $state['scan_id'] === (int) $scan_id
			&& is_array( $state['pages'] )
			&& is_array( $state['texts'] )
			&& is_array( $state['og'] );
	}

	/**
	 * Empty state for a scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array
	 */
	private function empty_state( $scan_id ) {
		return array(
			'scan_id' => (int) $scan_id,
			'pages'   => array(),
			'texts'   => array(),
			'og'      => array(),
			'probes'  => 0,
			'canon'   => array(),
			'cprobes' => 0,
		);
	}

	/**
	 * Stored state of a scan, read once per request.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array
	 */
	private function get_stored_state( $scan_id ) {
		if ( ! isset( self::$stored[ $scan_id ] ) ) {
			$state = get_transient( $this->state_key( $scan_id ) );

			self::$stored[ $scan_id ] = $this->is_valid_state( $state, $scan_id ) ? $state : $this->empty_state( $scan_id );
		}

		return self::$stored[ $scan_id ];
	}

	/**
	 * Short hash of a normalised value.
	 *
	 * @param string $prefix Namespace ('t', 'd' or 'o').
	 * @param string $value  Value.
	 * @return string
	 */
	private function short_hash( $prefix, $value ) {
		return $prefix . substr( md5( $value ), 0, 11 );
	}

	/**
	 * Record one page's title, description and og:image for finalize().
	 *
	 * Stored per page URL, so a batch that is retried after a crash simply
	 * overwrites its own entries instead of counting pages twice. Held in
	 * memory and written once per request (see flush_state()).
	 *
	 * @param int      $scan_id    Scan ID.
	 * @param string   $page_url   Page URL as served.
	 * @param string   $title_text Title ('' = do not count).
	 * @param string   $desc_text  Description ('' = do not count).
	 * @param string   $og_url     og:image URL ('' = none).
	 * @param DOMXPath $xpath      XPath instance (for og:image:width/height).
	 * @return void
	 */
	private function record_page( $scan_id, $page_url, $title_text, $desc_text, $og_url, $xpath ) {
		if ( ! isset( self::$pending[ $scan_id ] ) ) {
			self::$pending[ $scan_id ] = $this->empty_state( $scan_id );
			$this->register_flush();
		}

		$parts = array( '', '', '' );

		if ( '' !== $title_text ) {
			$norm     = $this->normalize_for_duplicates( $title_text );
			$parts[0] = $this->short_hash( 't', $norm );
			$this->remember_text( $scan_id, $parts[0], $title_text );
		}

		if ( '' !== $desc_text ) {
			$norm     = $this->normalize_for_duplicates( $desc_text );
			$parts[1] = $this->short_hash( 'd', $norm );
			$this->remember_text( $scan_id, $parts[1], $desc_text );
		}

		if ( '' !== $og_url ) {
			$og_url = $this->normalize_url( html_entity_decode( $og_url, ENT_QUOTES, 'UTF-8' ), $page_url );

			if ( preg_match( '#^https?://#i', $og_url ) ) {
				$parts[2] = $this->short_hash( 'o', $og_url );
				$this->measure_og_image( $scan_id, $parts[2], $og_url, $xpath );
			}
		}

		self::$pending[ $scan_id ]['pages'][ $page_url ] = implode( '|', $parts );
	}

	/**
	 * Normalise a title or description for duplicate comparison.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private function normalize_for_duplicates( $text ) {
		$text = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
		$text = preg_replace( '/\s+/u', ' ', $text );

		return trim( is_string( $text ) ? $text : '' );
	}

	/**
	 * Keep a short sample of a title/description text for the report.
	 *
	 * @param int    $scan_id Scan ID.
	 * @param string $hash    Hash.
	 * @param string $text    Text.
	 * @return void
	 */
	private function remember_text( $scan_id, $hash, $text ) {
		if ( isset( self::$pending[ $scan_id ]['texts'][ $hash ] ) ) {
			return;
		}

		$stored = $this->get_stored_state( $scan_id );

		if ( isset( $stored['texts'][ $hash ] ) ) {
			return;
		}

		if ( $this->text_length( $text ) > 120 ) {
			$text = ( function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 117, 'UTF-8' ) : substr( $text, 0, 117 ) ) . '...';
		}

		self::$pending[ $scan_id ]['texts'][ $hash ] = $text;
	}

	/**
	 * Determine the pixel size of an og:image, once per image and scan.
	 *
	 * Cheapest source first: og:image:width/height in the page, then the
	 * attachment metadata of a Media Library image, then a ranged GET of the
	 * first 32 KB (enough for the header of JPEG, PNG, GIF and WebP files)
	 * within a per-scan and per-request budget. An image whose size cannot
	 * be determined is never reported.
	 *
	 * @param int      $scan_id Scan ID.
	 * @param string   $hash    Image hash.
	 * @param string   $img_url Absolute image URL.
	 * @param DOMXPath $xpath   XPath instance.
	 * @return void
	 */
	private function measure_og_image( $scan_id, $hash, $img_url, $xpath ) {
		if ( isset( self::$pending[ $scan_id ]['og'][ $hash ] ) ) {
			return;
		}

		$stored = $this->get_stored_state( $scan_id );

		if ( isset( $stored['og'][ $hash ] ) ) {
			return;
		}

		$width  = 0;
		$height = 0;
		$source = '';

		// 1) Declared in the page (Yoast SEO, Rank Math and others print it).
		$w_node = $xpath->query( '//head/meta[@property="og:image:width"]/@content' );
		$h_node = $xpath->query( '//head/meta[@property="og:image:height"]/@content' );

		if ( $w_node && $h_node && $w_node->length > 0 && $h_node->length > 0 ) {
			$width  = (int) $w_node->item( 0 )->nodeValue;
			$height = (int) $h_node->item( 0 )->nodeValue;
			$source = 'meta';
		}

		// 2) Media Library metadata.
		if ( ( $width <= 0 || $height <= 0 ) && $this->is_internal_url( $img_url ) ) {
			$size = $this->attachment_image_size( $img_url );

			if ( $size ) {
				list( $width, $height ) = $size;
				$source                 = 'attachment';
			}
		}

		// 3) Remote ranged read within budget.
		if ( $width <= 0 || $height <= 0 ) {
			$width  = 0;
			$height = 0;
			$used   = (int) $stored['probes'] + (int) self::$pending[ $scan_id ]['probes'];

			if ( $used < self::OG_PROBES_PER_SCAN && self::$request_probes < self::OG_PROBES_PER_REQUEST ) {
				++self::$request_probes;
				++self::$pending[ $scan_id ]['probes'];

				$size = $this->probe_remote_image_size( $img_url );

				if ( $size ) {
					list( $width, $height ) = $size;
					$source                 = 'remote';
				}
			} else {
				// Out of budget: recorded as unknown so later pages using the
				// same image do not try again. Unknown sizes are never reported.
				$source = 'skipped';
			}
		}

		self::$pending[ $scan_id ]['og'][ $hash ] = array(
			'u' => $img_url,
			'w' => (int) $width,
			'h' => (int) $height,
			's' => $source,
		);
	}

	/**
	 * Pixel size of a Media Library image URL (full size or a sub-size).
	 *
	 * @param string $img_url Image URL.
	 * @return array|false array( width, height ) or false.
	 */
	private function attachment_image_size( $img_url ) {
		if ( ! function_exists( 'attachment_url_to_postid' ) || ! function_exists( 'wp_get_attachment_metadata' ) ) {
			return false;
		}

		$clean = strtok( $img_url, '?#' );
		$clean = is_string( $clean ) ? $clean : $img_url;
		$id    = (int) attachment_url_to_postid( $clean );

		// A sub-size (name-1200x630.jpg) is not the attached file itself.
		if ( 0 === $id ) {
			$original = preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $clean );

			if ( is_string( $original ) && $original !== $clean ) {
				$id = (int) attachment_url_to_postid( $original );

				if ( 0 === $id ) {
					// Big-image threshold (WP 5.3+): name-scaled.jpg is attached.
					$scaled = preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $original );
					$id     = is_string( $scaled ) ? (int) attachment_url_to_postid( $scaled ) : 0;
				}
			}
		}

		if ( 0 === $id ) {
			return false;
		}

		$meta = wp_get_attachment_metadata( $id );

		if ( ! is_array( $meta ) ) {
			return false;
		}

		$basename = wp_basename( $clean );

		if ( ! empty( $meta['sizes'] ) && is_array( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( is_array( $size ) && isset( $size['file'], $size['width'], $size['height'] ) && $size['file'] === $basename ) {
					return array( (int) $size['width'], (int) $size['height'] );
				}
			}
		}

		if ( isset( $meta['width'], $meta['height'] ) && (int) $meta['width'] > 0 ) {
			return array( (int) $meta['width'], (int) $meta['height'] );
		}

		return false;
	}

	/**
	 * Read the dimensions of a remote image from its first bytes.
	 *
	 * @param string $img_url Image URL.
	 * @return array|false array( width, height ) or false.
	 */
	private function probe_remote_image_size( $img_url ) {
		if ( ! function_exists( 'getimagesizefromstring' ) ) {
			return false;
		}

		$response = wp_remote_get(
			$img_url,
			array(
				'timeout'             => 5,
				'redirection'         => 2,
				'reject_unsafe_urls'  => true,
				'sslverify'           => false,
				'headers'             => array( 'Range' => 'bytes=0-' . ( self::OG_PROBE_BYTES - 1 ) ),
				'limit_response_size' => self::OG_PROBE_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 200 !== $code && 206 !== $code ) {
			return false;
		}

		$body = (string) wp_remote_retrieve_body( $response );

		if ( '' === $body ) {
			return false;
		}

		$info = @getimagesizefromstring( $body ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- truncated data is expected.

		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) ) {
			return false;
		}

		return array( (int) $info[0], (int) $info[1] );
	}

	/**
	 * Make sure the accumulated state is stored before the request ends.
	 *
	 * @return void
	 */
	private function register_flush() {
		if ( self::$flush_registered ) {
			return;
		}

		self::$flush_registered = true;

		register_shutdown_function( array( $this, 'flush_state' ) );
	}

	/**
	 * Merge this request's state into the stored transient.
	 *
	 * The stored value is re-read immediately before the write and merged,
	 * so two overlapping batches of the same scan add to each other instead
	 * of the later one overwriting the earlier one.
	 *
	 * Public because it is also the shutdown callback.
	 *
	 * @param int $scan_id Scan to flush, or 0 for all of them.
	 * @return void
	 */
	public function flush_state( $scan_id = 0 ) {
		if ( empty( self::$pending ) ) {
			return;
		}

		$scan_id = (int) $scan_id;

		foreach ( self::$pending as $id => $pending ) {
			if ( $scan_id > 0 && (int) $id !== $scan_id ) {
				continue;
			}

			// Dropped before the write so a failing write is not retried on
			// every later flush of the same request.
			unset( self::$pending[ $id ] );

			if ( ! is_array( $pending ) || ( empty( $pending['pages'] ) && empty( $pending['og'] ) && empty( $pending['canon'] ) && empty( $pending['cprobes'] ) ) ) {
				continue;
			}

			$stored = get_transient( $this->state_key( $id ) );

			if ( ! $this->is_valid_state( $stored, $id ) ) {
				$stored = $this->empty_state( $id );
			}

			$merged = array(
				'scan_id' => (int) $id,
				'pages'   => array_merge( $stored['pages'], $pending['pages'] ),
				'texts'   => $stored['texts'] + $pending['texts'],
				'og'      => $stored['og'] + $pending['og'],
				'probes'  => (int) ( isset( $stored['probes'] ) ? $stored['probes'] : 0 ) + (int) $pending['probes'],
				'canon'   => ( isset( $stored['canon'] ) && is_array( $stored['canon'] ) ? $stored['canon'] : array() ) + $pending['canon'],
				'cprobes' => (int) ( isset( $stored['cprobes'] ) ? $stored['cprobes'] : 0 ) + (int) $pending['cprobes'],
			);

			set_transient( $this->state_key( $id ), $merged, self::STATE_TTL );

			self::$stored[ $id ] = $merged;
		}
	}

	/**
	 * Build duplicate_titles / duplicate_meta_descriptions issues.
	 *
	 * @param string $type     Issue type.
	 * @param array  $groups   Hash => list of page URLs.
	 * @param array  $state    Stored state.
	 * @param bool   $complete Whether the scan covered the whole site.
	 * @return array Issues.
	 */
	private function build_duplicate_issues( $type, $groups, $state, $complete ) {
		$duplicates = array();

		foreach ( $groups as $hash => $pages ) {
			$pages = array_values( array_unique( $pages ) );

			if ( count( $pages ) > 1 ) {
				$duplicates[ $hash ] = $pages;
			}
		}

		if ( empty( $duplicates ) ) {
			return array();
		}

		// Largest groups first, then cap.
		uasort(
			$duplicates,
			function ( $a, $b ) {
				return count( $b ) - count( $a );
			}
		);

		$duplicates = array_slice( $duplicates, 0, self::MAX_DUPLICATE_GROUPS, true );
		$issues     = array();

		foreach ( $duplicates as $hash => $pages ) {
			$details = array(
				'value'      => isset( $state['texts'][ $hash ] ) ? (string) $state['texts'][ $hash ] : '',
				'count'      => count( $pages ),
				'urls'       => array_slice( $pages, 0, 20 ),
				'dedupe_key' => (string) $hash,
			);

			if ( ! $complete ) {
				$details['note'] = __( 'The scan did not cover every page of the site, so more pages may share this value.', 'technical-site-auditor' );
			}

			$issues[] = $this->create_issue( $type, $pages[0], $details );
		}

		return $issues;
	}

	/**
	 * Build og_image_small issues: one per image, on the first page using it.
	 *
	 * @param array $groups Image hash => list of page URLs.
	 * @param array $state  Stored state.
	 * @return array Issues.
	 */
	private function build_og_image_issues( $groups, $state ) {
		$min_width  = (int) $this->threshold( 'og_image_min_width', 1200 );
		$min_height = (int) $this->threshold( 'og_image_min_height', 630 );
		$issues     = array();

		foreach ( $groups as $hash => $pages ) {
			if ( empty( $state['og'][ $hash ] ) || ! is_array( $state['og'][ $hash ] ) ) {
				continue;
			}

			$image  = $state['og'][ $hash ];
			$width  = isset( $image['w'] ) ? (int) $image['w'] : 0;
			$height = isset( $image['h'] ) ? (int) $image['h'] : 0;

			// Unknown size: never guess.
			if ( $width <= 0 || $height <= 0 ) {
				continue;
			}

			if ( $width >= $min_width && $height >= $min_height ) {
				continue;
			}

			$pages = array_values( array_unique( $pages ) );

			$issues[] = $this->create_issue(
				'og_image_small',
				$pages[0],
				array(
					'image'       => isset( $image['u'] ) ? (string) $image['u'] : '',
					'width'       => $width,
					'height'      => $height,
					'minimum'     => $min_width . 'x' . $min_height,
					'pages'       => count( $pages ),
					'sample_urls' => array_slice( $pages, 0, 5 ),
					'dedupe_key'  => (string) $hash,
				)
			);

			if ( count( $issues ) >= self::MAX_DUPLICATE_GROUPS ) {
				break;
			}
		}

		return $issues;
	}

	// =====================================================================
	// 3.3: canonical targets and title-tag support
	// =====================================================================

	/**
	 * Whether a URL may be requested by a probe at all.
	 *
	 * Never anything that acts (add to cart, remove from cart, log out,
	 * nonces, comment replies) or an endpoint that is not a page.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	private function is_probe_safe_url( $url ) {
		$path  = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );

		if ( preg_match( '#/(wp-admin|wp-login\.php|xmlrpc\.php|wp-cron\.php|wp-json|wc-api|customer-logout|order-received|order-pay)(/|$)#', $path ) ) {
			return false;
		}

		if ( '' !== $query ) {
			$args = array();
			wp_parse_str( $query, $args );

			foreach ( array( 'add-to-cart', 'add_to_cart', 'remove_item', 'undo_item', 'removed_item', 'wc-ajax', 'wc-api', 'download_file', '_wpnonce', 'nonce', 'replytocom', 'action', 'customer-logout', 'order_again' ) as $key ) {
				if ( isset( $args[ $key ] ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Whether a probe response carries noindex; the source, or ''.
	 *
	 * @param array $response wp_remote_get() response.
	 * @return string 'X-Robots-Tag', 'meta robots' or ''.
	 */
	private function response_noindex_source( $response ) {
		$header = wp_remote_retrieve_header( $response, 'x-robots-tag' );
		$header = is_array( $header ) ? implode( ', ', array_map( 'strval', $header ) ) : (string) $header;

		if ( preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/i', $header ) ) {
			return 'X-Robots-Tag';
		}

		$body     = (string) wp_remote_retrieve_body( $response );
		$head_end = stripos( $body, '</head>' );

		if ( false !== $head_end ) {
			$body = substr( $body, 0, $head_end );
		}

		if ( preg_match_all( '#<meta\b[^>]*>#i', $body, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( preg_match( '#\bname\s*=\s*["\']?(robots|googlebot)["\'\s/>]#i', $tag )
					&& preg_match( '#\bcontent\s*=\s*["\']([^"\']*)["\']#i', $tag, $content )
					&& preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/i', $content[1] ) ) {
					return 'meta robots';
				}
			}
		}

		return '';
	}

	/**
	 * Probe a canonical URL that names another page of this site.
	 *
	 * One GET without following redirects, body capped at
	 * CANONICAL_PROBE_BYTES (enough for the head) - it stands in for HEAD,
	 * because WordPress answers HEAD without a body and the robots meta tag
	 * of the target is needed too. Each target is probed once per scan, at
	 * most CANONICAL_PROBES_PER_SCAN targets per scan and
	 * CANONICAL_PROBES_PER_REQUEST per batch, never past the deadline.
	 *
	 * @param int    $scan_id   Scan ID (0 outside a scan: per-request budget only).
	 * @param string $url       Page URL as scanned.
	 * @param string $page_url  Page URL as served.
	 * @param string $canonical Absolute canonical URL.
	 * @param array  $context   Per-URL context.
	 * @return array Issues found.
	 */
	private function check_canonical_target( $scan_id, $url, $page_url, $canonical, $context ) {
		if ( '' === $canonical || $this->canonical_compare_key( $canonical ) === $this->canonical_compare_key( $page_url ) ) {
			return array();
		}

		if ( ! preg_match( '#^https?://#i', $canonical ) || ! $this->is_internal_url( $canonical ) || ! $this->is_probe_safe_url( $canonical ) ) {
			return array();
		}

		$hash   = $this->short_hash( 'c', $canonical );
		$result = null;

		if ( $scan_id > 0 ) {
			if ( isset( self::$pending[ $scan_id ]['canon'][ $hash ] ) ) {
				$result = self::$pending[ $scan_id ]['canon'][ $hash ];
			} else {
				$stored = $this->get_stored_state( $scan_id );

				if ( isset( $stored['canon'][ $hash ] ) ) {
					$result = $stored['canon'][ $hash ];
				}
			}
		}

		if ( null === $result ) {
			if ( $this->past_deadline( $context ) || self::$canonical_request_probes >= self::CANONICAL_PROBES_PER_REQUEST ) {
				return array();
			}

			if ( $scan_id > 0 ) {
				if ( ! isset( self::$pending[ $scan_id ] ) ) {
					self::$pending[ $scan_id ] = $this->empty_state( $scan_id );
					$this->register_flush();
				}

				$stored = $this->get_stored_state( $scan_id );
				$used   = ( isset( $stored['cprobes'] ) ? (int) $stored['cprobes'] : 0 ) + (int) self::$pending[ $scan_id ]['cprobes'];

				if ( $used >= self::CANONICAL_PROBES_PER_SCAN ) {
					return array();
				}

				++self::$pending[ $scan_id ]['cprobes'];
			}

			++self::$canonical_request_probes;

			$timeout = 5;

			if ( ! empty( $context['deadline'] ) ) {
				$timeout = (int) max( 1, min( 5, (int) $context['deadline'] - time() ) );
			}

			$response = wp_remote_get(
				$canonical,
				array(
					'timeout'             => $timeout,
					'sslverify'           => false,
					'redirection'         => 0,
					'reject_unsafe_urls'  => true,
					'limit_response_size' => self::CANONICAL_PROBE_BYTES,
				)
			);

			$result = array( 'r' => 'unknown' );

			if ( ! is_wp_error( $response ) ) {
				$status = (int) wp_remote_retrieve_response_code( $response );

				if ( $status >= 300 && $status < 400 ) {
					$location = wp_remote_retrieve_header( $response, 'location' );
					$location = is_array( $location ) ? (string) end( $location ) : (string) $location;

					$result = array(
						'r' => 'redirect',
						's' => $status,
						't' => '' !== $location ? $this->normalize_url( $location, $canonical ) : '',
					);
				} elseif ( 200 === $status ) {
					$source = $this->response_noindex_source( $response );
					$result = '' !== $source ? array(
						'r' => 'noindex',
						's' => $status,
						'n' => $source,
					) : array( 'r' => 'ok' );
				}
			}

			if ( $scan_id > 0 ) {
				self::$pending[ $scan_id ]['canon'][ $hash ] = $result;
			}
		}

		if ( 'redirect' === $result['r'] ) {
			return array(
				$this->create_issue(
					'canonical_to_redirect',
					$url,
					array(
						'canonical'   => $canonical,
						'status'      => (int) $result['s'],
						'destination' => isset( $result['t'] ) ? (string) $result['t'] : '',
					)
				),
			);
		}

		if ( 'noindex' === $result['r'] ) {
			return array(
				$this->create_issue(
					'canonical_to_noindex',
					$url,
					array(
						'canonical' => $canonical,
						'source'    => (string) $result['n'],
					)
				),
			);
		}

		return array();
	}

	/**
	 * Site-wide: the active classic theme does not support title-tag.
	 *
	 * Block themes are skipped: their templates print the title regardless
	 * (_block_template_render_title_tag()). The home page HTML tells whether
	 * the theme prints a <title> of its own; then adding support would print
	 * a second one, so the issue is a theme change, not a one-click fix.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_title_tag_support( $context ) {
		if ( ! function_exists( 'current_theme_supports' ) || current_theme_supports( 'title-tag' ) ) {
			return array();
		}

		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return array();
		}

		$details = array(
			'theme' => function_exists( 'wp_get_theme' ) ? (string) wp_get_theme()->get( 'Name' ) : '',
		);

		$html = ( isset( $context['home_html'] ) && is_string( $context['home_html'] ) ) ? $context['home_html'] : '';

		if ( '' !== $html ) {
			$head_end = stripos( $html, '</head>' );
			$head     = false !== $head_end ? substr( $html, 0, $head_end ) : $html;
			$titles   = (int) preg_match_all( '#<title[\s>]#i', $head );

			$details['title_tags_on_home'] = $titles;

			if ( $titles > 0 ) {
				$details['fix_type'] = 'dev';
				$details['severity'] = 'notice';
				$details['note']     = __( 'The theme prints its own <title> tag (usually with wp_title() in header.php). Adding title-tag support on top of it would print a second title, so this needs a theme change: remove the theme\'s <title> line and declare title-tag support (see How to fix).', 'technical-site-auditor' );
			} else {
				$details['note'] = __( 'The home page has no <title> tag at all.', 'technical-site-auditor' );
			}
		}

		return array( $this->create_issue( 'missing_title_tag_support', home_url( '/' ), $details ) );
	}
}
