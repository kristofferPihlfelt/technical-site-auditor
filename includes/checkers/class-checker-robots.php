<?php
/**
 * Robots Checker.
 *
 * Checks robots.txt, sitemaps, permalinks and indexing issues.
 *
 * Page-specific checks (noindex on important pages) run per URL in check().
 * Everything that is a fact about the whole site - robots.txt, the sitemap,
 * the permalink structure, empty term archives, attachment pages and author
 * archives - runs once per scan in check_site_wide().
 *
 * Canonical tags are checked by WTSA_Checker_Meta only (one implementation).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Robots class.
 *
 * Checks indexing and crawling issues.
 */
class WTSA_Checker_Robots extends WTSA_Checker_Base {

	/**
	 * Cached robots.txt content (null when not fetched or not usable).
	 *
	 * @var string|null
	 */
	private static $robots_txt = null;

	/**
	 * Whether robots.txt answered 200 during this scan.
	 *
	 * @var bool
	 */
	private static $robots_fetched = false;

	/**
	 * Cached sitemap check results.
	 *
	 * @var array
	 */
	private static $sitemap_cache = array();

	/**
	 * Normalised URLs linked from the classic navigation menus (null = not built).
	 *
	 * @var array|null
	 */
	private static $nav_urls = null;

	/**
	 * Scan currently being processed (0 outside a scan).
	 *
	 * @var int
	 */
	private $scan_id = 0;

	/**
	 * Unix time after which no further HTTP probe may start (0 = none set).
	 *
	 * @var int
	 */
	private $deadline = 0;

	/**
	 * Maximum number of sitemap URLs that are fetched and inspected.
	 *
	 * @var int
	 */
	const SITEMAP_SAMPLE_LIMIT = 10;

	/**
	 * Maximum number of <url> entries parsed out of one sitemap document.
	 *
	 * @var int
	 */
	const SITEMAP_ENTRY_LIMIT = 2000;

	/**
	 * Maximum number of <url> entries collected over all child sitemaps.
	 *
	 * @var int
	 */
	const SITEMAP_TOTAL_ENTRY_LIMIT = 20000;

	/**
	 * Maximum number of child sitemaps of an index that are read.
	 *
	 * @var int
	 */
	const SITEMAP_CHILD_LIMIT = 20;

	/**
	 * How long a sitemap analysis is cached. The cache key includes the scan
	 * ID, so this only protects a retried first batch of the same scan.
	 *
	 * @var int
	 */
	const SITEMAP_SAMPLE_TTL = HOUR_IN_SECONDS;

	/**
	 * Wall-clock budget, in seconds, for the noindex/status sampling loop.
	 *
	 * @var int
	 */
	const SITEMAP_SAMPLE_BUDGET = 15;

	/**
	 * Wall-clock budget, in seconds, for reading the sitemap documents.
	 *
	 * @var int
	 */
	const SITEMAP_READ_BUDGET = 15;

	/**
	 * How long the pre-sampling placeholder result is cached.
	 *
	 * Written BEFORE sampling starts, so that a request killed mid-sample does
	 * not hand the identical cost to the next attempt of the same batch.
	 *
	 * @var int
	 */
	const SITEMAP_SAMPLE_PENDING_TTL = 15 * MINUTE_IN_SECONDS;

	/**
	 * Minimum number of dated entries before the "identical lastmod" rule applies.
	 *
	 * @var int
	 */
	const SITEMAP_LASTMOD_MINIMUM = 10;

	/**
	 * Individual issues per site-wide finding before they are aggregated.
	 *
	 * @var int
	 */
	const SITE_FINDING_LIMIT = 20;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'robots';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Robots & Indexing', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'noindex_important'       => array(
				'title'       => __( 'Important page has noindex', 'technical-site-auditor' ),
				'description' => __( 'The front page, a post, a page or a product carries a noindex directive (robots meta tag or X-Robots-Tag header), so search engines will leave it out of their results. Critical for the front page and pages linked from the main menu; a warning elsewhere, because some pages (thank-you or landing pages) are noindexed on purpose.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The details show where the noindex comes from. Meta tag: edit the page and open your SEO plugin\'s per-page settings - Yoast SEO: Advanced tab, "Allow search engines to show this content in search results?" = Yes; Rank Math: Advanced tab, Robots Meta = Index; All in One SEO: Advanced tab, Robots Setting = use default settings. Then check the plugin\'s global setting for the whole content type (Yoast: Settings -> Content types -> "Show ... in search results"; Rank Math: Titles & Meta -> the post type -> Robots Meta). X-Robots-Tag header: it is sent by the web server, a security or cache plugin, or the host - look for "Header set X-Robots-Tag" in .htaccess or "add_header X-Robots-Tag" in the nginx configuration, and ask the host when the site was copied from a staging environment. If the page is meant to stay out of search results, ignore this issue for that URL. After the change, request indexing for the URL in Google Search Console (URL Inspection).', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'robots_txt_blocking'     => array(
				'title'       => __( 'robots.txt blocks search engines', 'technical-site-auditor' ),
				'description' => __( 'The robots.txt rules that Googlebot or Bingbot follow (their own group, or "User-agent: *" when they have none) block the whole site or the CSS and JavaScript search engines need to render pages. Groups for other crawlers, such as AI bots, are not evaluated here.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open /robots.txt and find the group named in the details. "Disallow: /" in that group keeps the crawler out of the entire site: delete the line, or replace it with the paths you really want to keep private. "Disallow: /wp-content/", "Disallow: /wp-includes/" or wildcard rules for .css/.js files stop search engines from loading the styles and scripts they need to render the page: remove them (WordPress\'s own default is only "Disallow: /wp-admin/" plus "Allow: /wp-admin/admin-ajax.php"). Where to edit: if a physical robots.txt file exists in the site root, edit it over SFTP or with the host\'s file manager; if there is no file, robots.txt is generated by WordPress and your plugins - use the SEO plugin\'s editor (Yoast SEO: Tools -> File editor; Rank Math: General Settings -> Edit robots.txt) or look for code using the robots_txt filter. Afterwards check the result in Google Search Console (Settings -> robots.txt) and in Bing Webmaster Tools.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'robots_txt_syntax'       => array(
				'title'       => __( 'robots.txt syntax issues', 'technical-site-auditor' ),
				'description' => __( 'robots.txt contains lines crawlers cannot use: text that is not a "field: value" line, rules placed before any User-agent line, a relative Sitemap URL, or an HTML page served as robots.txt. Unknown but well-formed fields are reported as a notice only, because crawlers simply ignore them.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Correct the lines listed in the details. Every line must have the form "Field: value". The fields crawlers act on are User-agent, Allow, Disallow and Sitemap (Crawl-delay is honoured by Bing and Yandex, ignored by Google). Every Allow/Disallow line must come after a User-agent line, paths should start with "/" or "*", and Sitemap needs a full URL including https://. An HTML response means a theme, a cache or the web server serves a page instead of the file - check that /robots.txt is not cached as a page and that no physical robots.txt contains HTML. Unknown fields such as Noindex (dropped by Google in 2019) are ignored by crawlers; remove them unless something you use depends on them. Edit the physical robots.txt in the site root, or - when there is no file - the SEO plugin\'s robots.txt editor, and confirm the result in Google Search Console (Settings -> robots.txt).', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'robots_txt_no_sitemap'   => array(
				'title'       => __( 'robots.txt does not point to your sitemap', 'technical-site-auditor' ),
				'description' => __( 'A working sitemap was found, but robots.txt has no Sitemap line for it, or its Sitemap lines point to another host or scheme than the site. Crawlers that read robots.txt first will not find the sitemap from there.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add one line "Sitemap: " followed by the full URL of the sitemap shown in the details, for example "Sitemap: https://example.com/sitemap_index.xml". The line can go anywhere in robots.txt and does not belong to a User-agent group. Use the site\'s own https address. With a physical robots.txt file, edit it in the site root over SFTP or the host\'s file manager. With a virtual robots.txt (no file), WordPress adds the core sitemap itself, so a missing line usually means an SEO plugin replaced the core sitemap: add the line in its robots.txt editor (Yoast SEO: Tools -> File editor; Rank Math: General Settings -> Edit robots.txt). Submit the same URL in Google Search Console and Bing Webmaster Tools.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_sitemap_to_robots',
			),
			'plain_permalinks'        => array(
				'title'       => __( 'Site uses plain permalinks', 'technical-site-auditor' ),
				'description' => __( 'The permalink structure is set to "Plain", so every address looks like ?p=123 or ?page_id=45. URLs carry no readable words, and WordPress features with their own URLs (the sitemap at /wp-sitemap.xml, the REST API at /wp-json/) only answer under their query-string forms.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Settings -> Permalinks, choose "Post name" (or another structure that suits the site) and click Save Changes. This needs URL rewriting on the server: on Apache, WordPress writes the rules to .htaccess itself and shows them for copying when the file is not writable; on nginx the host (or you) must add "try_files $uri $uri/ /index.php?$args;" to the "location /" block. Old ?p= links keep working, because WordPress redirects them to the new addresses. Afterwards open a few posts, check the sitemap URL, and resubmit the sitemap in Google Search Console.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'set_pretty_permalinks',
				'confirm'     => sprintf(
					/* translators: %s: permalink structure tag, /%postname%/ */
					__( 'Switches the permalink structure to "Post name" (%s), so every post and page address changes. WordPress redirects old ?p= links to the new addresses with a 301, and this can be undone from Fixes → Applied & history. Resubmit the sitemap in Google Search Console afterwards. Continue?', 'technical-site-auditor' ),
					'/%postname%/'
				),
			),
			'missing_sitemap'         => array(
				'title'       => __( 'Missing sitemap', 'technical-site-auditor' ),
				'description' => __( 'No working XML sitemap was found at the usual addresses or in robots.txt. Sitemaps help search engines discover new and updated content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress has built-in sitemaps since 5.5 at /wp-sitemap.xml (/?sitemap=index with plain permalinks). They are switched off when "Discourage search engines" is on (reported separately), when an SEO plugin replaces them, or when code returns false from the wp_sitemaps_enabled filter. If you use an SEO plugin, turn its sitemap on (Yoast SEO: Settings -> Site features -> XML sitemaps; Rank Math: Dashboard -> Modules -> Sitemap; All in One SEO: Sitemaps -> General Sitemap). Without an SEO plugin, search the theme\'s functions.php and any code-snippet plugin for wp_sitemaps_enabled and remove the filter. Then open the sitemap URL to confirm it shows XML, add a "Sitemap:" line to robots.txt, and submit it in Google Search Console -> Sitemaps.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'sitemap_404'             => array(
				'title'       => __( 'Declared sitemap does not load', 'technical-site-auditor' ),
				'description' => __( 'A sitemap URL listed in robots.txt does not return a sitemap: it answers 404 or 410, fails with a server error, or returns an HTML page instead of XML.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the URL from the details and compare it with the sitemap your SEO plugin actually generates. If the sitemap has moved (for example after switching between Yoast SEO, Rank Math and the core /wp-sitemap.xml), correct the "Sitemap:" line in robots.txt - in the physical file, or in the SEO plugin\'s robots.txt editor when there is no file. If the sitemap should exist, enable it in the SEO plugin and re-save Settings -> Permalinks to rebuild the rewrite rules. A 5xx error means the sitemap generator crashes: check the PHP error log and lower the number of entries per sitemap. An HTML page means a cache or the theme answers instead: exclude sitemap URLs from page caching. Resubmit the corrected URL in Google Search Console.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'sitemap_noindex'         => array(
				'title'       => __( 'Sitemap has noindex URLs', 'technical-site-auditor' ),
				'description' => __( 'A sample of the URLs listed in your sitemap was fetched, and at least one of them carries a noindex directive (robots meta tag or X-Robots-Tag header).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Decide which of the two signals is right for each URL listed in the details. If the page should be indexed, remove its noindex (SEO plugin: the per-page "Allow search engines to show this page" setting). If it should not be indexed, keep the noindex and exclude the URL from the sitemap - most SEO plugins do that automatically, so a page appearing in both usually means the sitemap comes from somewhere else (a second plugin, the core /wp-sitemap.xml, a static file) or is served from a cache. Purge the cache for the sitemap URLs after the change.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'sitemap_url_errors'      => array(
				'title'       => __( 'Sitemap lists URLs that redirect, fail or are not canonical', 'technical-site-auditor' ),
				'description' => __( 'A sample of the URLs listed in your sitemap was fetched. Some of them redirect elsewhere, return an error, or declare a different canonical URL. A sitemap should list only the final, canonical address of each page, answering 200 OK.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Work through the URLs in the details. A redirect (3xx) means the sitemap lists an outdated address: usually http instead of https, www versus non-www, a missing trailing slash or a changed slug. Check that Settings -> General (WordPress Address and Site Address) uses the address the site really runs on, then let the SEO plugin rebuild the sitemap and purge any cache for the sitemap URLs. An error (404, 410, 5xx) means the page was deleted, made private or fails: restore or fix it, or remove it properly (trash it or set it to draft) so the generator drops it. "Canonical elsewhere" means the page names another URL as its original: either correct the canonical in the SEO plugin\'s per-page settings, or exclude the page from the sitemap. If the URLs do not look like what your SEO plugin produces, check that only one sitemap generator is active.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'sitemap_missing_pages'   => array(
				'title'       => __( 'Published pages are missing from the sitemap', 'technical-site-auditor' ),
				'description' => __( 'The sitemap was read in full and compared with published, indexable posts and pages from the database (posts published in the last 24 hours are left out). Some of them are not listed. Only content types that appear in the sitemap at all are compared, so a type the sitemap leaves out deliberately is not reported.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each URL listed in the details and check why the sitemap skips it. Most often the SEO plugin excludes it: Yoast SEO leaves out posts set to "Allow search engines to show this content" = No and post IDs excluded with the wpseo_exclude_from_sitemap_by_post_ids filter; Rank Math has Sitemap Settings -> the post type -> "Exclude Posts" and the per-post "Exclude from sitemap" checkbox. If the exclusion is deliberate, also set the page to noindex so the two signals agree. If it is not, remove the exclusion. A sitemap served from a page cache or CDN can also be out of date: purge the cache for the sitemap URLs. Finally make sure the sitemap submitted in Google Search Console is the one your SEO plugin generates.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'sitemap_lastmod_invalid' => array(
				'title'       => __( 'Sitemap lastmod dates look unreliable', 'technical-site-auditor' ),
				'description' => __( 'The sitemap contains <lastmod> values that are dated in the future, unparseable, or identical for nearly every URL. What was observed is listed below; the cause is not something a scan of the file can determine.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Start by checking whether the shared date is real: if the site was migrated, imported or bulk-edited on or around that date, the sitemap is telling the truth and no change is needed - the values will spread out again as pages are edited. Otherwise, find what generates the sitemap (SEO plugin, cache plugin, or custom code) and make it output each page\'s real modification date - in WordPress that is post_modified_gmt. Future dates are always worth fixing: they usually mean a wrong site timezone or a scheduled/imported post carrying a future date, so check Settings -> General first. If accurate dates are not achievable, omitting lastmod entirely is better than publishing values search engines cannot trust.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'empty_category_indexed'  => array(
				'title'       => __( 'Empty category or tag archive is indexable', 'technical-site-auditor' ),
				'description' => __( 'A blog category, tag or other public taxonomy term has no published posts, yet its archive page answers 200 without noindex. WooCommerce product categories are checked by the WooCommerce checker.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'For each term in the details choose one of three options. Give it content: assign relevant posts to it. Delete it: Posts -> Categories (or Tags), hover the term, click Delete - posts are never deleted with it, and posts left without a category fall back to the default category set in Settings -> Writing (which itself cannot be deleted). Or keep it but noindex empty archives: Rank Math has the option "Noindex Empty Category and Tag Archives" under Titles & Meta; with Yoast SEO set the term itself to "Allow search engines to show this Category in search results?" = No on its edit screen. Rescan to confirm the archive now carries noindex or is gone.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_empty_taxonomy',
			),
			'author_page_thin'        => array(
				'title'       => __( 'Thin author archive is indexable', 'technical-site-auditor' ),
				'description' => __( 'An author archive with fewer published posts than the configured minimum answers 200 without noindex. On a single-author site the author archive also repeats the blog listing.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Single-author site: switch author archives off, so they redirect to the home page - Yoast SEO: Settings -> Advanced -> Author archives -> turn off "Enable author archives"; Rank Math: Titles & Meta -> Authors -> Author Archives = Disabled. Multi-author site: keep the archives but keep thin ones out of search results (Yoast SEO: Settings -> Advanced -> Author archives -> turn off "Show archives for authors without posts in search results"; Rank Math: Titles & Meta -> Authors -> Author Robots Meta), or make the page worth indexing with a real author bio (Users -> Profile -> Biographical Info, if the theme shows it). The minimum number of posts is a setting in TSA\'s thresholds.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'attachment_indexed'      => array(
				'title'       => __( 'Attachment pages are indexable', 'technical-site-auditor' ),
				'description' => __( 'Attachment pages ("media pages") are switched on, and a sampled attachment page answers 200 without noindex. Every upload then has its own HTML page that shows little more than the file. WordPress 6.4 and later switches them off on new installs; sites upgraded from older versions keep them on.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Unless the theme gives attachment pages real content, switch them off so their URLs redirect to the file itself. WordPress 6.4+ stores this in the option wp_attachment_pages_enabled, which has no screen in the admin: run "wp option update wp_attachment_pages_enabled 0" with WP-CLI, or open /wp-admin/options.php, set wp_attachment_pages_enabled to 0 and save. With an SEO plugin you can use its setting instead - Yoast SEO: Settings -> Advanced -> Media pages -> turn off "Enable media pages"; Rank Math: General Settings -> Links -> "Redirect Attachments" (redirects to the parent post). Rescan to confirm the attachment URL now redirects.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_attachments',
			),
			'duplicate_sitemaps'      => array(
				'title'       => __( 'Two competing sitemaps are active', 'technical-site-auditor' ),
				'description' => __( 'Both an SEO plugin sitemap and the WordPress core sitemap (/wp-sitemap.xml) respond. Search engines may crawl both.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep the SEO plugin\'s sitemap and switch the core one off. SEO plugins normally do this themselves, so a live /wp-sitemap.xml usually means a theme, a code-snippet plugin or another plugin re-enables it: search for "wp_sitemaps_enabled" and remove that code. To switch the core sitemap off by hand, add add_filter( \'wp_sitemaps_enabled\', \'__return_false\' ); to a small must-use plugin (a PHP file in wp-content/mu-plugins/) or a code-snippet plugin. Afterwards /wp-sitemap.xml should answer 404; in Google Search Console remove /wp-sitemap.xml under Sitemaps and keep only the SEO plugin\'s sitemap.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_core_sitemap',
			),
			'x_robots_tag_noindex'       => array(
				'title'       => __( 'Server sends X-Robots-Tag: noindex', 'technical-site-auditor' ),
				'description' => __( 'The home page or a recent post answers with an X-Robots-Tag HTTP header containing noindex or none, on a site WordPress reports as production. Search engines obey the header like a robots meta tag, but it is invisible in the page source - a typical leftover from a staging copy or a host\'s "development mode".', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find what sends the header. Look in .htaccess (and in .htaccess files of parent folders) for "Header set X-Robots-Tag" or "Header always set X-Robots-Tag", and in the nginx configuration for "add_header X-Robots-Tag"; remove the line or limit it to the paths that should stay out of search. Check the hosting control panel for a staging, development or "block search engines" switch, and security, cache and SEO plugins for a header or "hide from search engines" setting. When the site was copied from staging, ask the host to remove the staging header. Then load the page with your browser\'s developer tools (Network tab, response headers) or curl -I and confirm that X-Robots-Tag no longer says noindex, and request indexing of the home page in Google Search Console.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'robots_directives_conflict' => array(
				'title'       => __( 'Robots meta tag and X-Robots-Tag header disagree', 'technical-site-auditor' ),
				'description' => __( 'On this page the robots meta tag says index while the X-Robots-Tag header says noindex, or the other way round. Search engines apply the most restrictive of the two, so the page is treated as noindex whatever the SEO plugin\'s setting suggests.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Decide whether the page should be in search results, then make both signals say the same. The meta tag comes from WordPress or your SEO plugin (the page\'s Advanced / Robots setting). The header comes from the server, a security or cache plugin, or the host - look for "X-Robots-Tag" in .htaccess or the nginx configuration and in those plugins\' header settings. Usually the header is the leftover: remove it, or change it so it no longer contradicts the meta tag. Re-check the response headers afterwards (browser developer tools, Network tab).', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'search_results_indexable'   => array(
				'title'       => __( 'Internal search results can be indexed', 'technical-site-auditor' ),
				'description' => __( 'A search results page (/?s=test) answers 200 without noindex. WordPress noindexes search results by itself (since 5.7), so a theme, plugin or snippet has removed or overridden that. Every search query then makes a new indexable URL with thin, duplicate content, and spammers can link to search URLs with their own text in them.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give search results pages noindex, follow. With an SEO plugin use its setting: Rank Math: Titles & Meta → Misc Pages → "Noindex Search Results"; SEOPress: Titles & Metas → Archives → Search; All in One SEO: Search Appearance → Archives → Search page → no-index; Yoast SEO noindexes search pages by itself. Without an SEO plugin, look for what removed WordPress\'s own rule: a theme or snippet calling remove_filter( \'wp_robots\', \'wp_robots_noindex_search\' ), or a wp_robots filter that sets index on search pages - remove it, or add a wp_robots filter that sets noindex and follow when is_search() is true. Do not block /?s= in robots.txt: a blocked URL can still be indexed from links, and the noindex then cannot be read.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_search_results',
			),
			'date_archives_indexable'    => array(
				'title'       => __( 'Date archives can be indexed', 'technical-site-auditor' ),
				'description' => __( 'A date archive (for example /2026/05/) answers 200 without noindex. Date archives list the same posts as the blog page and the category archives, sorted by month, so search engines get more thin listing pages of the same content. Checked on production sites with at least 10 published posts, and not reported when a menu links to a date archive.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give date archives noindex, follow (or switch them off). Yoast SEO: Settings → Advanced → Date archives → turn off "Show date archives in search results" (or turn the archives off altogether). Rank Math: Titles & Meta → Misc Pages → "Date Archives Robots Meta" → No Index (or disable "Date Archives"). SEOPress: Titles & Metas → Archives → Date archives → "Do not display date archives in search engine results (noindex)". All in One SEO: Search Appearance → Archives → Date Archives → "Show in Search Results" = No. The SEO Framework: SEO Settings → Robots Meta Settings → Indexing → apply noindex to date archives. Post-format archives (/type/aside/) have the same kind of setting next to it (Yoast SEO: Settings → Advanced → Format archives). Without an SEO plugin, add a wp_robots filter that sets noindex and follow when is_date() is true. If visitors use your date archives and you want them in search results, ignore this check.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_date_archives',
				'confirm'     => __( 'This adds noindex, follow to every date archive (year, month and day) and every post-format archive. They stay reachable for visitors, but search engines drop them from their index after the next crawl. This can be undone from Fixes → Applied & history. Continue?', 'technical-site-auditor' ),
			),
			'author_archive_duplicate'   => array(
				'title'       => __( 'Author archive duplicates the blog on a single-author site', 'technical-site-auditor' ),
				'description' => __( 'Only one user has published posts, and that user\'s author archive (/author/name/) answers 200 without noindex. It lists the same posts as the blog page, so search engines find two listings of the same content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Switch author archives off so they redirect to the home page: Yoast SEO: Settings → Advanced → Author archives → turn off "Enable author archives"; Rank Math: Titles & Meta → Authors → "Author Archives" = Disabled; SEOPress: Titles & Metas → Archives → Author → "Disable author archives". Without an SEO plugin, a template_redirect snippet that sends a 301 to the home page when is_author() is true does the same. If you plan to add more authors, noindex the archive instead of redirecting it. Check that menus and theme templates do not link to the author archive afterwards.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'redirect_author_archive',
				'confirm'     => __( 'Redirects the author archive (/author/name/) to the home page with a 301 for as long as only one user has published posts; the redirect stops by itself when a second author publishes. Author feeds are left alone. This can be undone from Fixes → Applied & history. Continue?', 'technical-site-auditor' ),
			),
			'sitemap_too_large'          => array(
				'title'       => __( 'Sitemap file over the 50,000 URL or 50 MB limit', 'technical-site-auditor' ),
				'description' => __( 'A sitemap file lists more than 50,000 URLs or is larger than 50 MB uncompressed - the limits of the sitemaps protocol. Search engines may read only part of it or reject it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Split the sitemap into several files listed in a sitemap index. SEO plugins do this automatically: Yoast SEO and Rank Math cap each file at 1,000 to 2,000 entries (Rank Math: Sitemap Settings → General → "Links Per Sitemap"), and the WordPress core sitemap at 2,000. A file this large usually comes from a static sitemap generator, an old plugin or a custom script - switch to an SEO plugin\'s sitemap or set the generator\'s per-file limit well below 50,000, then update the Sitemap line in robots.txt and the sitemap submitted in Google Search Console and Bing Webmaster Tools.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Check if this is a per-URL checker.
	 *
	 * Page checks run per URL; site facts run in check_site_wide().
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return true;
	}

	/**
	 * Run the per-URL robots checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$url = isset( $context['url'] ) ? (string) $context['url'] : '';

		if ( '' === $url ) {
			return array();
		}

		return array_merge(
			$this->check_noindex( $url, $context ),
			$this->check_directive_conflict( $url, $context )
		);
	}

	/**
	 * Check for noindex on important pages.
	 *
	 * Reads every robots/googlebot/bingbot meta tag (case-insensitively) and
	 * every X-Robots-Tag header line that applies to Google or Bing.
	 *
	 * Stays silent when "Discourage search engines" is on (the root cause is
	 * reported once as blog_public_discouraged) and for the WooCommerce cart,
	 * checkout and account pages, which WooCommerce noindexes on purpose.
	 *
	 * @param string $url     Page URL.
	 * @param array  $context Context array.
	 * @return array Issues found.
	 */
	private function check_noindex( $url, $context ) {
		$issues = array();

		if ( '0' === (string) get_option( 'blog_public', '1' ) ) {
			return $issues;
		}

		$is_front  = ! empty( $context['is_front'] );
		$post_type = ! empty( $context['post_type'] ) ? (string) $context['post_type'] : 'post';
		$post_id   = ! empty( $context['post_id'] ) ? (int) $context['post_id'] : 0;

		$is_important = $is_front;

		if ( ! $is_important && ! empty( $context['is_singular'] ) ) {
			$is_important = in_array( $post_type, array( 'post', 'page', 'product' ), true );
		}

		if ( ! $is_important ) {
			return $issues;
		}

		if ( ! $is_front && $post_id > 0 && $this->is_woocommerce_private_page( $post_id ) ) {
			return $issues;
		}

		$directives = $this->collect_robots_directives( $context );
		$sources    = array();

		foreach ( $directives as $directive ) {
			if ( preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/i', $directive['content'] ) ) {
				$sources[] = $directive;
			}
		}

		if ( empty( $sources ) ) {
			return $issues;
		}

		// Critical only where losing the page from search is certain to hurt:
		// the front page and pages linked from the main navigation.
		$severity = 'warning';

		$nav_urls = $this->get_nav_menu_urls();

		if ( $is_front || isset( $nav_urls[ $this->url_key( $url ) ] ) ) {
			$severity = 'critical';
		}

		// Staging and development hosts commonly inject noindex on purpose.
		if ( $this->is_local_environment( $url ) || ( function_exists( 'wp_get_environment_type' ) && 'staging' === wp_get_environment_type() ) ) {
			$severity = 'notice';
		}

		$issues[] = $this->create_issue(
			'noindex_important',
			$url,
			array(
				'source'   => $sources[0]['source'],
				'robots'   => $sources[0]['content'],
				'sources'  => $sources,
				'type'     => $is_front ? 'front_page' : $post_type,
				'severity' => $severity,
			)
		);

		return $issues;
	}

	/**
	 * Collect robots directives that apply to Google or Bing on a page.
	 *
	 * @param array $context Per-URL context.
	 * @return array List of array( 'source' => string, 'content' => string ).
	 */
	private function collect_robots_directives( $context ) {
		$found = array();
		$xpath = isset( $context['xpath'] ) ? $context['xpath'] : null;

		if ( $xpath instanceof DOMXPath ) {
			$name  = "translate(@name,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')";
			$nodes = $xpath->query( "//meta[{$name}='robots' or {$name}='googlebot' or {$name}='bingbot']" );

			if ( $nodes ) {
				foreach ( $nodes as $node ) {
					$found[] = array(
						'source'  => 'meta ' . strtolower( trim( (string) $node->getAttribute( 'name' ) ) ),
						'content' => strtolower( trim( (string) $node->getAttribute( 'content' ) ) ),
					);
				}
			}
		} elseif ( ! empty( $context['html'] ) && is_string( $context['html'] ) ) {
			// No DOM (very large page): read the head with a regex.
			$head     = $context['html'];
			$head_end = stripos( $head, '</head>' );

			if ( false !== $head_end ) {
				$head = substr( $head, 0, $head_end );
			}

			if ( preg_match_all( '#<meta\b[^>]*>#i', $head, $tags ) ) {
				foreach ( $tags[0] as $tag ) {
					if ( ! preg_match( '#\bname\s*=\s*["\']?(robots|googlebot|bingbot)["\'\s/>]#i', $tag, $name_match ) ) {
						continue;
					}

					if ( preg_match( '#\bcontent\s*=\s*["\']([^"\']*)["\']#i', $tag, $content ) ) {
						$found[] = array(
							'source'  => 'meta ' . strtolower( $name_match[1] ),
							'content' => strtolower( trim( $content[1] ) ),
						);
					}
				}
			}
		}

		$headers = isset( $context['headers'] ) ? $context['headers'] : array();

		if ( ( is_array( $headers ) || $headers instanceof ArrayAccess ) && isset( $headers['x-robots-tag'] ) ) {
			foreach ( (array) $headers['x-robots-tag'] as $line ) {
				$content = $this->x_robots_tag_for_search( (string) $line );

				if ( '' !== $content ) {
					$found[] = array(
						'source'  => 'X-Robots-Tag header',
						'content' => $content,
					);
				}
			}
		}

		return $found;
	}

	/**
	 * Return the part of one X-Robots-Tag header line that applies to Google
	 * or Bing ('' when the line targets another crawler only).
	 *
	 * "X-Robots-Tag: otherbot: noindex" restricts the directives to otherbot.
	 *
	 * @param string $line Header value.
	 * @return string Lower-cased directives.
	 */
	private function x_robots_tag_for_search( $line ) {
		$line = strtolower( trim( $line ) );

		if ( preg_match( '/^([a-z0-9_.-]+)\s*:\s*(.*)$/', $line, $match ) ) {
			$known = array( 'all', 'noindex', 'nofollow', 'none', 'noarchive', 'nosnippet', 'notranslate', 'noimageindex', 'unavailable_after', 'max-snippet', 'max-image-preview', 'max-video-preview', 'indexifembedded', 'nocache' );

			if ( ! in_array( $match[1], $known, true ) ) {
				// A user-agent prefix.
				if ( ! in_array( $match[1], array( 'googlebot', 'bingbot', 'msnbot' ), true ) ) {
					return '';
				}

				return trim( $match[2] );
			}
		}

		return $line;
	}

	/**
	 * Whether a post is one of the WooCommerce pages WooCommerce noindexes.
	 *
	 * @param int $post_id Post ID.
	 * @return bool True for cart, checkout and my-account.
	 */
	private function is_woocommerce_private_page( $post_id ) {
		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return false;
		}

		foreach ( array( 'cart', 'checkout', 'myaccount' ) as $page ) {
			if ( (int) wc_get_page_id( $page ) === (int) $post_id ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Normalised URLs linked from the classic navigation menus.
	 *
	 * Block-theme navigation (wp_navigation posts) is not read; pages linked
	 * only from there are reported as warning, never as critical.
	 *
	 * @return array Map of url_key() => true.
	 */
	private function get_nav_menu_urls() {
		if ( null !== self::$nav_urls ) {
			return self::$nav_urls;
		}

		self::$nav_urls = array();

		if ( ! function_exists( 'get_nav_menu_locations' ) || ! function_exists( 'wp_get_nav_menu_items' ) ) {
			return self::$nav_urls;
		}

		foreach ( (array) get_nav_menu_locations() as $menu_id ) {
			if ( empty( $menu_id ) ) {
				continue;
			}

			$items = wp_get_nav_menu_items( $menu_id );

			if ( ! is_array( $items ) ) {
				continue;
			}

			foreach ( $items as $item ) {
				if ( is_object( $item ) && ! empty( $item->url ) && is_string( $item->url ) ) {
					self::$nav_urls[ $this->url_key( $item->url ) ] = true;
				}
			}

			if ( count( self::$nav_urls ) > 1000 ) {
				break;
			}
		}

		return self::$nav_urls;
	}

	/**
	 * Normalise a URL for set comparisons.
	 *
	 * Scheme and a leading "www." are ignored; host and path are compared
	 * case-insensitively, percent-encoding is decoded and a trailing slash is
	 * dropped. The query string is kept.
	 *
	 * @param string $url URL.
	 * @return string Comparison key.
	 */
	private function url_key( $url ) {
		$url   = trim( (string) $url );
		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return strtolower( $url );
		}

		$host = strtolower( preg_replace( '/^www\./i', '', (string) $parts['host'] ) );
		$path = isset( $parts['path'] ) ? rawurldecode( (string) $parts['path'] ) : '';
		$path = '/' . trim( $path, '/' );

		$key = $host . ( ! empty( $parts['port'] ) ? ':' . $parts['port'] : '' ) . strtolower( $path );

		if ( isset( $parts['query'] ) && '' !== $parts['query'] ) {
			$key .= '?' . $parts['query'];
		}

		return $key;
	}

	/**
	 * Run the site-wide checks, once per scan.
	 *
	 * @param array $context Site-wide context (home_url, scan_id, deadline, ...).
	 * @return array Issues found.
	 */
	public function check_site_wide( $context ) {
		$issues = array();

		$this->scan_id  = isset( $context['scan_id'] ) ? (int) $context['scan_id'] : 0;
		$this->deadline = ! empty( $context['deadline'] ) ? (int) $context['deadline'] : time() + 45;

		// Every scan starts from a clean slate: a static cache filled by an
		// earlier scan in the same PHP process (WP-CLI) must not leak in.
		self::clear_cache();

		$issues = array_merge( $issues, $this->check_permalink_structure() );
		$issues = array_merge( $issues, $this->check_robots_txt() );
		$issues = array_merge( $issues, $this->check_sitemap() );

		// With "Discourage search engines" on, every archive is noindexed by
		// core; the root cause is reported once as blog_public_discouraged.
		if ( '0' !== (string) get_option( 'blog_public', '1' ) ) {
			$issues = array_merge( $issues, $this->check_x_robots_header( $context ) );
			$issues = array_merge( $issues, $this->check_search_results() );
			$issues = array_merge( $issues, $this->check_date_archives() );
			$issues = array_merge( $issues, $this->check_empty_terms() );
			$issues = array_merge( $issues, $this->check_attachment_pages() );
			$issues = array_merge( $issues, $this->check_author_archives() );
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Whether the shared site-wide deadline leaves room for another request.
	 *
	 * @param int $reserve Seconds that must remain.
	 * @return bool True when no further request should start.
	 */
	private function out_of_time( $reserve = 2 ) {
		return $this->deadline > 0 && ( time() + $reserve ) > $this->deadline;
	}

	/**
	 * Timeout for the next request: at most $max, never past the deadline.
	 *
	 * @param int $max Maximum timeout in seconds.
	 * @return int Timeout in seconds (at least 1).
	 */
	private function request_timeout( $max = 10 ) {
		if ( $this->deadline <= 0 ) {
			return $max;
		}

		return (int) max( 1, min( $max, $this->deadline - time() - 1 ) );
	}

	/**
	 * Make sure the shared robots.txt helpers are loaded.
	 *
	 * They live on WTSA_Checker_AI_Visibility; WTSA_Core requires every
	 * checker file, but a filtered checker list could leave it out.
	 *
	 * @return bool True when the helpers are available.
	 */
	private function robots_helpers_available() {
		if ( ! class_exists( 'WTSA_Checker_AI_Visibility' ) ) {
			$file = __DIR__ . '/class-checker-ai-visibility.php';

			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}

		return class_exists( 'WTSA_Checker_AI_Visibility' )
			&& method_exists( 'WTSA_Checker_AI_Visibility', 'parse_robots_groups' )
			&& method_exists( 'WTSA_Checker_AI_Visibility', 'rules_for_agent' );
	}

	/**
	 * URL of the robots.txt crawlers read (always the host root).
	 *
	 * @return string robots.txt URL.
	 */
	private function robots_txt_url() {
		if ( $this->robots_helpers_available() ) {
			return WTSA_Checker_AI_Visibility::get_robots_txt_url();
		}

		return home_url( '/robots.txt' );
	}

	/**
	 * Whether robots.txt is virtual (generated by WordPress, filterable).
	 *
	 * @return bool True when the robots_txt filter controls the output.
	 */
	private function robots_txt_is_virtual() {
		if ( $this->robots_helpers_available() ) {
			return WTSA_Checker_AI_Visibility::is_robots_txt_virtual();
		}

		return ! file_exists( ABSPATH . 'robots.txt' );
	}

	/**
	 * Report plain permalinks.
	 *
	 * @return array Issues found.
	 */
	private function check_permalink_structure() {
		if ( '' !== (string) get_option( 'permalink_structure', '' ) ) {
			return array();
		}

		$details = array(
			'permalink_structure' => __( 'Plain', 'technical-site-auditor' ),
			'example'             => home_url( '/?p=123' ),
		);

		// The one-click fix needs URL rewriting on the server, exactly as
		// Settings -> Permalinks does (got_url_rewrite(): mod_rewrite, nginx,
		// Caddy or IIS rewrite). Without it the fix is a server task.
		if ( ! function_exists( 'got_url_rewrite' ) && file_exists( ABSPATH . 'wp-admin/includes/misc.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}

		if ( function_exists( 'got_url_rewrite' ) && ! got_url_rewrite() ) {
			$details['fix_type'] = 'server';
			$details['note']     = __( 'This server does not report URL rewriting (Apache mod_rewrite, nginx, Caddy or IIS URL Rewrite), so pretty permalinks would return 404 errors until the host enables it.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'plain_permalinks', home_url( '/' ), $details ) );
	}

	/**
	 * Check robots.txt: blocking rules for search engines and syntax.
	 *
	 * @return array Issues found.
	 */
	private function check_robots_txt() {
		$issues     = array();
		$robots_url = $this->robots_txt_url();

		if ( $this->out_of_time() ) {
			return $issues;
		}

		$response = wp_remote_get(
			$robots_url,
			array(
				'timeout'             => $this->request_timeout( 10 ),
				'sslverify'           => false,
				'redirection'         => 3,
				'limit_response_size' => 512 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = (string) wp_remote_retrieve_body( $response );

		if ( 200 !== $status_code ) {
			return $issues;
		}

		self::$robots_fetched = true;

		// Strip a UTF-8 BOM so the first directive parses correctly.
		if ( "\xEF\xBB\xBF" === substr( $body, 0, 3 ) ) {
			$body = substr( $body, 3 );
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );

		if ( is_array( $content_type ) ) {
			$content_type = implode( ', ', $content_type );
		}

		$trimmed = ltrim( $body );

		// A themed page or a cached HTML document served as robots.txt.
		if ( false !== stripos( (string) $content_type, 'html' )
			|| preg_match( '/^<(!doctype|html|head|body)\b/i', $trimmed ) ) {
			$issues[] = $this->create_issue(
				'robots_txt_syntax',
				$robots_url,
				array(
					'served_as_html' => true,
					'content_type'   => (string) $content_type,
					'errors'         => array(
						array(
							'line'    => 1,
							'content' => substr( trim( $trimmed ), 0, 50 ),
							'reason'  => __( 'robots.txt is served as an HTML page, so crawlers cannot read any rules from it.', 'technical-site-auditor' ),
						),
					),
				)
			);

			return $issues;
		}

		if ( '' === trim( $body ) ) {
			return $issues;
		}

		self::$robots_txt = $body;

		$issues = array_merge( $issues, $this->check_robots_blocking( $body, $robots_url ) );
		$issues = array_merge( $issues, $this->check_robots_syntax( $body, $robots_url ) );

		return $issues;
	}

	/**
	 * Evaluate the rules Googlebot and Bingbot obey for blocking patterns.
	 *
	 * Each crawler obeys only its own group (or "User-agent: *" when it has
	 * none), so a "Disallow: /" in a group for GPTBot is not a problem for
	 * search. "*" is evaluated as well, for every other crawler; a full block
	 * there is critical only when Googlebot or Bingbot actually inherit it.
	 *
	 * @param string $body       robots.txt content.
	 * @param string $robots_url robots.txt URL.
	 * @return array Issues found.
	 */
	private function check_robots_blocking( $body, $robots_url ) {
		if ( ! $this->robots_helpers_available() ) {
			return array();
		}

		$groups = WTSA_Checker_AI_Visibility::parse_robots_groups( $body );

		if ( empty( $groups ) ) {
			return array();
		}

		$agents = array(
			'googlebot' => 'Googlebot',
			'bingbot'   => 'Bingbot',
			'*'         => '*',
		);

		$findings   = array();
		$full_block = false;
		$inherited  = array();

		foreach ( $agents as $token => $label ) {
			$effective = WTSA_Checker_AI_Visibility::rules_for_agent( $token, $groups );

			if ( 'none' === $effective['via'] ) {
				continue;
			}

			if ( '*' !== $token && 'wildcard' === $effective['via'] ) {
				// Inherits "*": reported under the "*" label below.
				$inherited[] = $label;
				continue;
			}

			foreach ( $this->find_blocking_rules( $effective['rules'] ) as $pattern => $is_full ) {
				$findings[ $pattern ][] = $label;

				if ( $is_full && '*' !== $token ) {
					$full_block = true;
				}
			}
		}

		if ( empty( $findings ) ) {
			return array();
		}

		// A "*" full block hits Google/Bing only when they inherit "*".
		if ( isset( $findings['Disallow: /'] ) && in_array( '*', $findings['Disallow: /'], true ) && ! empty( $inherited ) ) {
			$full_block = true;
		}

		$lines = array();

		foreach ( $findings as $pattern => $labels ) {
			$applies = array();

			foreach ( $labels as $label ) {
				if ( '*' === $label ) {
					$applies[] = empty( $inherited )
						? __( 'User-agent: * (crawlers without their own group)', 'technical-site-auditor' )
						/* translators: %s: crawler names such as "Googlebot, Bingbot". */
						: sprintf( __( 'User-agent: * (also followed by %s)', 'technical-site-auditor' ), implode( ', ', $inherited ) );
				} else {
					/* translators: %s: crawler name. */
					$applies[] = sprintf( __( 'User-agent: %s', 'technical-site-auditor' ), $label );
				}
			}

			$lines[] = $pattern . ' - ' . implode( '; ', $applies );
		}

		return array(
			$this->create_issue(
				'robots_txt_blocking',
				$robots_url,
				array(
					'patterns' => array_keys( $findings ),
					'pattern'  => implode( ', ', array_keys( $findings ) ),
					'findings' => $lines,
					'severity' => $full_block ? 'critical' : 'warning',
				)
			),
		);
	}

	/**
	 * Find blocking rules in one crawler's effective rule list.
	 *
	 * @param array $rules List of array( 'directive', 'value' ).
	 * @return array Map of pattern label => bool (true for a whole-site block).
	 */
	private function find_blocking_rules( $rules ) {
		$found      = array();
		$allow_root = false;
		$allows     = array();

		foreach ( $rules as $rule ) {
			$value = strtolower( trim( (string) $rule['value'] ) );

			if ( 'allow' === $rule['directive'] ) {
				$allows[] = $value;

				if ( in_array( $value, array( '/', '/*', '/$' ), true ) ) {
					$allow_root = true;
				}
			}
		}

		$allows_assets = function ( $pattern ) use ( $allows ) {
			foreach ( $allows as $allow ) {
				if ( preg_match( $pattern, $allow ) ) {
					return true;
				}
			}

			return false;
		};

		foreach ( $rules as $rule ) {
			if ( 'disallow' !== $rule['directive'] ) {
				continue;
			}

			$value = strtolower( trim( (string) $rule['value'] ) );

			if ( '' === $value ) {
				continue;
			}

			if ( in_array( $value, array( '/', '/*' ), true ) ) {
				if ( ! $allow_root ) {
					$found['Disallow: /'] = true;
				}
			} elseif ( preg_match( '#^/wp-content/?\*?$#', $value ) ) {
				if ( ! $allows_assets( '#\.(css|js)|/wp-content/themes#' ) ) {
					$found['Disallow: /wp-content/'] = false;
				}
			} elseif ( preg_match( '#^/wp-includes/?\*?$#', $value ) ) {
				if ( ! $allows_assets( '#\.(css|js)|/wp-includes/(js|css)#' ) ) {
					$found['Disallow: /wp-includes/'] = false;
				}
			} elseif ( preg_match( '#^[/*]*\*?\.css\$?$#', $value ) ) {
				if ( ! $allows_assets( '#\.css#' ) ) {
					$found['Disallow: *.css'] = false;
				}
			} elseif ( preg_match( '#^[/*]*\*?\.js\$?$#', $value ) ) {
				if ( ! $allows_assets( '#\.js#' ) ) {
					$found['Disallow: *.js'] = false;
				}
			}
		}

		return $found;
	}

	/**
	 * Check robots.txt syntax.
	 *
	 * Real errors (warning): lines that are not "field: value", rules before
	 * any User-agent line, empty User-agent values, paths that do not start
	 * with "/" or "*", relative Sitemap URLs. Unknown but well-formed fields
	 * (notice only): crawlers ignore them. Cloudflare's Content-Signal and the
	 * Crawl-delay/Host/Clean-param extensions are accepted silently.
	 *
	 * @param string $body       robots.txt content.
	 * @param string $robots_url robots.txt URL.
	 * @return array Issues found.
	 */
	private function check_robots_syntax( $body, $robots_url ) {
		$extensions = array( 'crawl-delay', 'host', 'clean-param', 'content-signal', 'request-rate', 'visit-time' );

		$errors     = array();
		$unknown    = array();
		$seen_agent = false;

		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $index => $raw ) {
			$line = trim( preg_replace( '/#.*$/', '', $raw ) );

			if ( '' === $line ) {
				continue;
			}

			$entry = array(
				'line'    => $index + 1,
				'content' => substr( $line, 0, 80 ),
			);

			if ( ! preg_match( '/^([A-Za-z][A-Za-z0-9_-]*)\s*:\s*(.*)$/', $line, $match ) ) {
				$entry['reason'] = __( 'Not a "field: value" line.', 'technical-site-auditor' );
				$errors[]        = $entry;
				continue;
			}

			$field = strtolower( $match[1] );
			$value = trim( $match[2] );

			if ( 'user-agent' === $field ) {
				$seen_agent = true;

				if ( '' === $value ) {
					$entry['reason'] = __( 'User-agent without a value.', 'technical-site-auditor' );
					$errors[]        = $entry;
				}
			} elseif ( 'allow' === $field || 'disallow' === $field ) {
				if ( ! $seen_agent ) {
					$entry['reason'] = __( 'Rule before any User-agent line; crawlers ignore it.', 'technical-site-auditor' );
					$errors[]        = $entry;
				} elseif ( '' !== $value && '/' !== $value[0] && '*' !== $value[0] ) {
					$entry['reason'] = __( 'Path should start with "/" or "*".', 'technical-site-auditor' );
					$errors[]        = $entry;
				}
			} elseif ( 'sitemap' === $field ) {
				if ( ! preg_match( '#^https?://#i', $value ) ) {
					$entry['reason'] = __( 'Sitemap needs a full URL including https://.', 'technical-site-auditor' );
					$errors[]        = $entry;
				}
			} elseif ( ! in_array( $field, $extensions, true ) ) {
				$entry['field'] = $field;
				$unknown[]      = $entry;
			}
		}

		if ( empty( $errors ) && empty( $unknown ) ) {
			return array();
		}

		$details = array();

		if ( ! empty( $errors ) ) {
			$details['line']   = $errors[0]['line'];
			$details['errors'] = array_slice( $errors, 0, 20 );
		} else {
			$details['line']     = $unknown[0]['line'];
			$details['severity'] = 'notice';
			$details['note']     = __( 'These fields are not part of the robots.txt standard. Crawlers ignore fields they do not know, so they are harmless; Google, for example, ignores a Noindex field since 2019.', 'technical-site-auditor' );
		}

		if ( ! empty( $unknown ) ) {
			$details['informational'] = array_slice( $unknown, 0, 20 );
		}

		return array( $this->create_issue( 'robots_txt_syntax', $robots_url, $details ) );
	}

	/**
	 * Find the sitemap, and check it.
	 *
	 * Sitemaps declared in robots.txt are tried first, and each of them must
	 * work. When none is declared (or none works) the usual addresses are
	 * tried: /sitemap.xml, /sitemap_index.xml, /wp-sitemap.xml and, with
	 * plain permalinks, /?sitemap=index.
	 *
	 * @return array Issues found.
	 */
	private function check_sitemap() {
		$issues   = array();
		$declared = $this->get_declared_sitemaps();

		$found_url    = '';
		$inconclusive = false;

		foreach ( $declared as $sitemap_url ) {
			if ( $this->out_of_time() ) {
				$inconclusive = true;
				break;
			}

			$probe   = $this->probe_sitemap_resolved( $sitemap_url );
			$verdict = $this->sitemap_verdict( $probe );

			if ( 'ok' === $verdict ) {
				if ( '' === $found_url ) {
					$found_url = $sitemap_url;
				}
				continue;
			}

			if ( 'unknown' === $verdict ) {
				$inconclusive = true;
				continue;
			}

			$issues[] = $this->create_issue(
				'sitemap_404',
				$sitemap_url,
				array(
					'status_code' => $probe['status'],
					'final_url'   => $probe['final_url'],
					'reason'      => ( 200 === $probe['status'] )
						? __( 'The URL answers 200 but returns no sitemap XML (usually an HTML page).', 'technical-site-auditor' )
						/* translators: %d: HTTP status code. */
						: sprintf( __( 'The URL answers HTTP %d.', 'technical-site-auditor' ), $probe['status'] ),
				)
			);
		}

		if ( '' === $found_url ) {
			$candidates = array(
				home_url( '/sitemap.xml' ),
				home_url( '/sitemap_index.xml' ),
				home_url( '/wp-sitemap.xml' ),
			);

			if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
				array_unshift( $candidates, home_url( '/?sitemap=index' ) );
			}

			foreach ( $candidates as $sitemap_url ) {
				if ( in_array( $sitemap_url, $declared, true ) ) {
					continue;
				}

				if ( $this->out_of_time() ) {
					$inconclusive = true;
					break;
				}

				$probe   = $this->probe_sitemap_resolved( $sitemap_url );
				$verdict = $this->sitemap_verdict( $probe );

				if ( 'ok' === $verdict ) {
					$found_url = $sitemap_url;
					break;
				}

				if ( 'unknown' === $verdict ) {
					$inconclusive = true;
				}
			}
		}

		if ( '' === $found_url ) {
			// "Discourage search engines" disables the core sitemap by design;
			// blog_public_discouraged covers that root cause. A probe that
			// could not be completed is not evidence of a missing sitemap.
			if ( '0' !== (string) get_option( 'blog_public', '1' ) && ! $inconclusive ) {
				$issues[] = $this->create_issue(
					'missing_sitemap',
					home_url( '/' ),
					array(
						'checked' => array_values( array_unique( array_merge( $declared, isset( $candidates ) ? $candidates : array() ) ) ),
					)
				);
			}

			return $issues;
		}

		$issues = array_merge( $issues, $this->check_robots_sitemap_line( $declared, $found_url ) );
		$issues = array_merge( $issues, $this->check_duplicate_sitemaps( $found_url ) );
		$issues = array_merge( $issues, $this->check_sitemap_contents( $found_url ) );

		return $issues;
	}

	/**
	 * Sitemap URLs declared in robots.txt.
	 *
	 * @return array List of absolute URLs (at most 5).
	 */
	private function get_declared_sitemaps() {
		if ( empty( self::$robots_txt ) ) {
			return array();
		}

		if ( ! preg_match_all( '/^\s*sitemap\s*:\s*(\S+)/im', self::$robots_txt, $matches ) ) {
			return array();
		}

		$urls = array();

		foreach ( $matches[1] as $url ) {
			$url = trim( $url );

			if ( preg_match( '#^https?://#i', $url ) ) {
				$urls[] = $url;
			}
		}

		return array_slice( array_values( array_unique( $urls ) ), 0, 5 );
	}

	/**
	 * Classify a sitemap probe.
	 *
	 * @param array $probe Result of probe_sitemap_resolved().
	 * @return string 'ok', 'broken' or 'unknown'.
	 */
	private function sitemap_verdict( $probe ) {
		if ( 0 === $probe['status'] ) {
			return 'unknown';
		}

		if ( 200 === $probe['status'] ) {
			return ( $probe['is_sitemap'] || ! empty( $probe['is_gzip'] ) ) ? 'ok' : 'broken';
		}

		// Access denied to the loopback, rate limiting, maintenance: these say
		// nothing about whether the sitemap exists.
		if ( in_array( $probe['status'], array( 401, 403, 429, 503 ), true ) ) {
			return 'unknown';
		}

		return 'broken';
	}

	/**
	 * Check that robots.txt points crawlers to the working sitemap.
	 *
	 * @param array  $declared  Sitemap URLs declared in robots.txt.
	 * @param string $found_url The working sitemap URL.
	 * @return array Issues found.
	 */
	private function check_robots_sitemap_line( $declared, $found_url ) {
		if ( ! self::$robots_fetched || null === self::$robots_txt ) {
			return array();
		}

		$home_host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$home_scheme = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) );
		$reason      = '';

		if ( empty( $declared ) ) {
			$reason = 'missing';
		} else {
			$reason = 'other_host';

			foreach ( $declared as $url ) {
				$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
				$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );

				if ( $host === $home_host && $scheme === $home_scheme ) {
					$reason = '';
					break;
				}
			}
		}

		if ( '' === $reason ) {
			return array();
		}

		$details = array(
			'sitemap'  => $found_url,
			'declared' => $declared,
			'reason'   => 'missing' === $reason
				? __( 'robots.txt has no Sitemap line.', 'technical-site-auditor' )
				: __( 'The Sitemap lines in robots.txt use another host or scheme than the site address.', 'technical-site-auditor' ),
			'suggested_line' => 'Sitemap: ' . $found_url,
		);

		// The fix appends the line through the robots_txt filter, which only
		// reaches a robots.txt WordPress generates itself.
		if ( ! $this->robots_txt_is_virtual() ) {
			$details['fix_type']        = 'guided';
			$details['physical_robots'] = true;
		}

		return array( $this->create_issue( 'robots_txt_no_sitemap', $this->robots_txt_url(), $details ) );
	}

	/**
	 * Inspect the contents of the discovered sitemap.
	 *
	 * Findings: sampled URLs that are noindexed (sitemap_noindex), sampled
	 * URLs that redirect, fail or name another canonical (sitemap_url_errors),
	 * untrustworthy <lastmod> values (sitemap_lastmod_invalid) and published
	 * pages absent from a completely read sitemap (sitemap_missing_pages).
	 *
	 * @param string $sitemap_url Sitemap URL that responded during discovery.
	 * @return array Issues found.
	 */
	private function check_sitemap_contents( $sitemap_url ) {
		$issues = array();

		$analysis = $this->analyze_sitemap( $sitemap_url );

		// Finding 0: a sitemap file over the protocol limits.
		if ( is_array( $analysis ) ) {
			$issues = array_merge( $issues, $this->build_sitemap_size_issue( $analysis ) );
		}

		if ( empty( $analysis ) || empty( $analysis['entries'] ) ) {
			return $issues;
		}

		$sampled = isset( $analysis['sampled'] ) ? (int) $analysis['sampled'] : 0;

		$note = sprintf(
			/* translators: 1: number of URLs fetched, 2: number of URLs found in the sitemap. */
			__( 'A sample of %1$d of the %2$d URLs found in this sitemap was fetched and checked - not the whole sitemap. Other listed URLs may be affected too.', 'technical-site-auditor' ),
			$sampled,
			(int) $analysis['entries']
		);

		if ( isset( $analysis['stopped'] ) && in_array( $analysis['stopped'], array( 'time_budget', 'no_time_budget', 'incomplete' ), true ) ) {
			$note .= ' ' . __( 'Sampling stopped early because it ran out of its time budget, so this sample is smaller than the usual one.', 'technical-site-auditor' );
		}

		// Finding 1: sampled URLs that are noindexed.
		if ( ! empty( $analysis['noindex'] ) ) {
			$issues[] = $this->create_issue(
				'sitemap_noindex',
				$analysis['sitemap'],
				array(
					'sitemap'       => $analysis['sitemap'],
					'count'         => count( $analysis['noindex'] ),
					'urls'          => $analysis['noindex'],
					'sampled'       => $sampled,
					'total_entries' => $analysis['entries'],
					'note'          => $note,
				)
			);
		}

		// Finding 2: sampled URLs that redirect, fail or are not canonical.
		if ( ! empty( $analysis['errors'] ) ) {
			$issues[] = $this->create_issue(
				'sitemap_url_errors',
				$analysis['sitemap'],
				array(
					'sitemap'       => $analysis['sitemap'],
					'count'         => count( $analysis['errors'] ),
					'urls'          => $analysis['errors'],
					'sampled'       => isset( $analysis['attempted'] ) ? (int) $analysis['attempted'] : $sampled,
					'total_entries' => $analysis['entries'],
					'note'          => $note,
				)
			);
		}

		// Finding 3: lastmod values that cannot be trusted.
		$issues = array_merge( $issues, $this->build_lastmod_issue( $analysis ) );

		// Finding 4: published pages missing from the sitemap.
		if ( ! empty( $analysis['missing'] ) && ! empty( $analysis['missing']['count'] ) ) {
			$issues[] = $this->create_issue(
				'sitemap_missing_pages',
				$analysis['sitemap'],
				array(
					'sitemap'       => $analysis['sitemap'],
					'count'         => (int) $analysis['missing']['count'],
					'checked'       => (int) $analysis['missing']['checked'],
					'urls'          => $analysis['missing']['urls'],
					'post_types'    => $analysis['missing']['post_types'],
					'total_entries' => $analysis['entries'],
					'note'          => __( 'Only the most recently modified published posts of each content type were compared (up to 100 per type), and only types that appear in the sitemap at all.', 'technical-site-auditor' ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Read a sitemap (following an index into its child sitemaps) and analyse it.
	 *
	 * Request budget: the sitemap itself, at most SITEMAP_CHILD_LIMIT child
	 * sitemaps within SITEMAP_READ_BUDGET seconds, plus at most
	 * SITEMAP_SAMPLE_LIMIT page requests within SITEMAP_SAMPLE_BUDGET seconds -
	 * all of it inside the scan's shared site-wide deadline. The result is
	 * cached under a key that includes the scan ID, so a rescan after a fix
	 * always reads the sitemap afresh.
	 *
	 * @param string $sitemap_url Sitemap URL.
	 * @return array Analysis data (empty array when nothing could be analysed).
	 */
	private function analyze_sitemap( $sitemap_url ) {
		$cache_key = 'sample:' . $sitemap_url;

		if ( isset( self::$sitemap_cache[ $cache_key ] ) ) {
			return self::$sitemap_cache[ $cache_key ];
		}

		$transient_key = 'wtsa_sitemap_sample_' . md5( $this->scan_id . '|' . $sitemap_url );
		$cached        = get_transient( $transient_key );

		if ( is_array( $cached ) ) {
			self::$sitemap_cache[ $cache_key ] = $cached;
			return $cached;
		}

		$analysis   = array();
		$collection = $this->collect_sitemap_entries( $sitemap_url );

		if ( empty( $collection['entries'] ) ) {
			if ( ! empty( $collection['oversized'] ) ) {
				$analysis = array(
					'sitemap'   => $collection['url'],
					'oversized' => $collection['oversized'],
				);
			}

			set_transient( $transient_key, $analysis, self::SITEMAP_SAMPLE_PENDING_TTL );
			self::$sitemap_cache[ $cache_key ] = $analysis;

			return $analysis;
		}

		$analysis = array_merge(
			array(
				'sitemap'   => $collection['url'],
				'entries'   => count( $collection['entries'] ),
				'truncated' => ! $collection['complete'],
				'complete'  => $collection['complete'],
				'oversized' => $collection['oversized'],
			),
			$this->analyze_lastmod_values( $collection['entries'] )
		);

		// The missing-pages comparison needs no HTTP request, but it is only
		// meaningful when every post sitemap was read in full.
		$analysis['missing'] = $collection['complete'] ? $this->find_pages_missing_from_sitemap( $collection['keys'] ) : null;

		// Cache what is already known BEFORE the sampling requests start, so a
		// retried batch does not pay the same cost again.
		$pending = array_merge(
			$analysis,
			array(
				'sampled'   => 0,
				'attempted' => 0,
				'noindex'   => array(),
				'errors'    => array(),
				'stopped'   => 'incomplete',
			)
		);

		set_transient( $transient_key, $pending, self::SITEMAP_SAMPLE_PENDING_TTL );

		$analysis = array_merge( $analysis, $this->sample_sitemap_entries( $collection['entries'] ) );

		set_transient( $transient_key, $analysis, self::SITEMAP_SAMPLE_TTL );
		self::$sitemap_cache[ $cache_key ] = $analysis;

		return $analysis;
	}

	/**
	 * Collect the <url> entries of a sitemap or sitemap index.
	 *
	 * Child sitemaps that clearly list taxonomies, authors, images, videos or
	 * news are skipped: they never hold post URLs.
	 *
	 * @param string $sitemap_url Sitemap URL.
	 * @return array {
	 *     @type string $url      Final URL of the sitemap.
	 *     @type array  $entries  Entries (loc, lastmod), capped.
	 *     @type array  $keys     Map of url_key() => true for every entry.
	 *     @type bool   $complete True when every relevant document was read in full.
	 * }
	 */
	private function collect_sitemap_entries( $sitemap_url ) {
		$result = array(
			'url'       => $sitemap_url,
			'entries'   => array(),
			'keys'      => array(),
			'complete'  => true,
			'oversized' => array(),
		);

		$read_deadline = microtime( true ) + self::SITEMAP_READ_BUDGET;

		if ( $this->out_of_time( 5 ) ) {
			$result['complete'] = false;
			return $result;
		}

		$document      = $this->fetch_sitemap_document( $sitemap_url, $this->request_timeout( 10 ) );
		$result['url'] = $document['url'];

		$this->note_sitemap_size( $result, $document );

		if ( '' === $document['body'] ) {
			$result['complete'] = false;
			return $result;
		}

		if ( false !== strpos( $document['body'], '<sitemapindex' ) ) {
			if ( $document['truncated'] ) {
				$result['complete'] = false;
			}

			$fetched = 0;

			foreach ( $this->sitemap_child_locs( $document['body'] ) as $child ) {
				if ( $this->is_non_post_sitemap( $child ) ) {
					continue;
				}

				if ( $fetched >= self::SITEMAP_CHILD_LIMIT || microtime( true ) > $read_deadline || $this->out_of_time( 5 ) ) {
					$result['complete'] = false;
					break;
				}

				++$fetched;

				$child_document = $this->fetch_sitemap_document( $child, $this->request_timeout( 8 ) );

				$this->note_sitemap_size( $result, $child_document );

				if ( '' === $child_document['body'] || false === strpos( $child_document['body'], '<urlset' ) ) {
					$result['complete'] = false;
					continue;
				}

				if ( $child_document['truncated'] ) {
					$result['complete'] = false;
				}

				$this->add_sitemap_entries( $result, $child_document['body'] );
			}

			if ( 0 === $fetched ) {
				$result['complete'] = false;
			}

			return $result;
		}

		if ( false === strpos( $document['body'], '<urlset' ) ) {
			$result['complete'] = false;
			return $result;
		}

		if ( $document['truncated'] ) {
			$result['complete'] = false;
		}

		$this->add_sitemap_entries( $result, $document['body'] );

		return $result;
	}

	/**
	 * Add the entries of one urlset document to a collection.
	 *
	 * @param array  $result Collection (by reference).
	 * @param string $body   Sitemap XML.
	 * @return void
	 */
	private function add_sitemap_entries( &$result, $body ) {
		$overflow = false;
		$entries  = $this->parse_sitemap_entries( $body, $overflow );

		if ( $overflow ) {
			$result['complete'] = false;
		}

		foreach ( $entries as $entry ) {
			if ( count( $result['keys'] ) >= self::SITEMAP_TOTAL_ENTRY_LIMIT ) {
				$result['complete'] = false;
				return;
			}

			$result['keys'][ $this->url_key( $entry['loc'] ) ] = true;

			if ( count( $result['entries'] ) < self::SITEMAP_TOTAL_ENTRY_LIMIT ) {
				$result['entries'][] = $entry;
			}
		}
	}

	/**
	 * Whether a child sitemap URL clearly lists no posts.
	 *
	 * @param string $url Child sitemap URL.
	 * @return bool True for taxonomy, author, image, video and news sitemaps.
	 */
	private function is_non_post_sitemap( $url ) {
		$path = strtolower( basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ) );
		$path = $path . '?' . strtolower( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ) );

		return (bool) preg_match( '#(taxonom|categor|post_tag|tag-sitemap|author|users-|user-sitemap|product_cat|product_tag|product_brand|pa_|image|video|news|local-sitemap|locations)#', $path );
	}

	/**
	 * Seconds available for the sitemap sampling loop.
	 *
	 * Never more than SITEMAP_SAMPLE_BUDGET, never past the shared site-wide
	 * deadline, and less when the PHP time limit of this request is close.
	 * Returns 0 when there is no room left.
	 *
	 * @return float Seconds available.
	 */
	private function sitemap_sample_budget() {
		$budget = (float) self::SITEMAP_SAMPLE_BUDGET;

		if ( $this->deadline > 0 ) {
			$budget = min( $budget, $this->deadline - microtime( true ) - 3 );
		}

		$limit = (int) ini_get( 'max_execution_time' );

		// 0 means unlimited (CLI, or a host that removed the limit).
		if ( $limit > 0 ) {
			$started = isset( $GLOBALS['timestart'] ) ? (float) $GLOBALS['timestart'] : 0.0;

			if ( $started > 0 ) {
				// Leave a margin so the batch still has time to save its results.
				$budget = min( $budget, $limit - ( microtime( true ) - $started ) - 10 );
			}
		}

		return max( 0.0, $budget );
	}

	/**
	 * Fetch a sitemap document.
	 *
	 * @param string $url     Sitemap URL.
	 * @param int    $timeout Request timeout in seconds.
	 * @return array Array with 'url' (final URL), 'body' and 'truncated'.
	 */
	private function fetch_sitemap_document( $url, $timeout = 10 ) {
		$result = array(
			'url'            => $url,
			'body'           => '',
			'truncated'      => false,
			'content_length' => 0,
			'encoded'        => false,
		);

		$max_bytes = 1024 * KB_IN_BYTES;

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => (int) max( 1, $timeout ),
				'sslverify'           => false,
				'redirection'         => 3,
				'limit_response_size' => $max_bytes,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $result;
		}

		$body = (string) wp_remote_retrieve_body( $response );

		$result['url']       = $this->get_final_url( $response, $url );
		$result['body']      = $body;
		$result['truncated'] = ( strlen( $body ) >= $max_bytes );

		// For sitemap_too_large: the size the server declares. With a
		// content encoding (gzip, br) it is the compressed size.
		$length   = wp_remote_retrieve_header( $response, 'content-length' );
		$encoding = wp_remote_retrieve_header( $response, 'content-encoding' );

		$result['content_length'] = (int) ( is_array( $length ) ? end( $length ) : $length );
		$result['encoded']        = '' !== trim( (string) ( is_array( $encoding ) ? end( $encoding ) : $encoding ) ) && 'identity' !== strtolower( trim( (string) ( is_array( $encoding ) ? end( $encoding ) : $encoding ) ) );

		return $result;
	}

	/**
	 * Get the child sitemap URLs from a sitemap index.
	 *
	 * @param string $body Sitemap index XML.
	 * @return array Child sitemap URLs (at most 200).
	 */
	private function sitemap_child_locs( $body ) {
		$locs = array();

		if ( ! preg_match_all( '#<sitemap\b[^>]*>(.*?)</sitemap\s*>#is', $body, $blocks ) ) {
			return $locs;
		}

		foreach ( $blocks[1] as $block ) {
			if ( preg_match( '#<loc\b[^>]*>(.*?)</loc\s*>#is', $block, $loc ) ) {
				$url = $this->clean_xml_value( $loc[1] );

				if ( '' !== $url ) {
					$locs[] = $url;
				}
			}

			if ( count( $locs ) >= 200 ) {
				break;
			}
		}

		return $locs;
	}

	/**
	 * Parse <url> entries out of a sitemap document.
	 *
	 * @param string $body     Sitemap XML.
	 * @param bool   $overflow Set to true when the document held more entries
	 *                         than SITEMAP_ENTRY_LIMIT.
	 * @return array List of arrays with 'loc' and 'lastmod'.
	 */
	private function parse_sitemap_entries( $body, &$overflow = false ) {
		$entries  = array();
		$overflow = false;

		if ( ! preg_match_all( '#<url\b[^>]*>(.*?)</url\s*>#is', $body, $blocks ) ) {
			return $entries;
		}

		foreach ( $blocks[1] as $block ) {
			if ( count( $entries ) >= self::SITEMAP_ENTRY_LIMIT ) {
				$overflow = true;
				break;
			}

			if ( ! preg_match( '#<loc\b[^>]*>(.*?)</loc\s*>#is', $block, $loc ) ) {
				continue;
			}

			$url = $this->clean_xml_value( $loc[1] );

			if ( '' === $url ) {
				continue;
			}

			$lastmod = '';

			if ( preg_match( '#<lastmod\b[^>]*>(.*?)</lastmod\s*>#is', $block, $modified ) ) {
				$lastmod = $this->clean_xml_value( $modified[1] );
			}

			$entries[] = array(
				'loc'     => $url,
				'lastmod' => $lastmod,
			);
		}

		return $entries;
	}

	/**
	 * Fetch a spread sample of sitemap URLs and inspect each response.
	 *
	 * Requests do not follow redirects: a URL listed in a sitemap should be
	 * the final address, so a 3xx is itself a finding. A 200 is checked for
	 * noindex and for a canonical pointing elsewhere. 401/403/429/503 and
	 * request failures are inconclusive and not counted.
	 *
	 * @param array $entries Parsed sitemap entries.
	 * @return array Analysis fragment with 'sampled', 'attempted', 'noindex',
	 *               'errors' and 'stopped'.
	 */
	private function sample_sitemap_entries( $entries ) {
		$result = array(
			'sampled'   => 0,
			'attempted' => 0,
			'noindex'   => array(),
			'errors'    => array(),
			'stopped'   => 'complete',
		);

		// A staging or local host commonly injects X-Robots-Tag: noindex, or
		// runs in a Coming Soon mode, which would flag every sampled URL.
		if ( $this->is_local_environment() ) {
			$result['stopped'] = 'local_environment';

			return $result;
		}

		$budget = $this->sitemap_sample_budget();

		if ( $budget <= 1 ) {
			$result['stopped'] = 'no_time_budget';

			return $result;
		}

		// Shrink the sample when the budget is tight.
		$limit = (int) floor( self::SITEMAP_SAMPLE_LIMIT * ( $budget / self::SITEMAP_SAMPLE_BUDGET ) );
		$limit = max( 2, min( self::SITEMAP_SAMPLE_LIMIT, $limit ) );

		$deadline = microtime( true ) + $budget;

		foreach ( $this->pick_spread_sample( $entries, $limit ) as $entry ) {
			$remaining = $deadline - microtime( true );

			if ( $remaining <= 1 ) {
				$result['stopped'] = 'time_budget';
				break;
			}

			$url = $entry['loc'];

			// Only this site's own URLs are fetched.
			if ( ! $this->is_internal_url( $url ) ) {
				continue;
			}

			$response = wp_remote_get(
				$url,
				array(
					'timeout'             => (int) max( 1, min( 8, floor( $remaining ) ) ),
					'sslverify'           => false,
					'redirection'         => 0,
					'limit_response_size' => 150 * KB_IN_BYTES,
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( in_array( $status, array( 401, 403, 429, 503 ), true ) || 0 === $status ) {
				continue;
			}

			++$result['attempted'];

			if ( $status >= 300 && $status < 400 ) {
				$location = wp_remote_retrieve_header( $response, 'location' );

				if ( is_array( $location ) ) {
					$location = (string) end( $location );
				}

				$result['errors'][] = array(
					'url'    => $url,
					'status' => $status,
					'reason' => 'redirect',
					'target' => '' !== (string) $location ? $this->normalize_url( (string) $location, $url ) : '',
				);
				continue;
			}

			if ( 200 !== $status ) {
				$result['errors'][] = array(
					'url'    => $url,
					'status' => $status,
					'reason' => 'error',
				);
				continue;
			}

			++$result['sampled'];

			$source = $this->find_noindex_source( $response );

			if ( '' !== $source ) {
				$result['noindex'][] = array(
					'url'    => $url,
					'source' => $source,
				);
			}

			$canonical = $this->find_canonical( (string) wp_remote_retrieve_body( $response ) );

			if ( '' !== $canonical ) {
				$canonical = $this->normalize_url( $canonical, $url );

				if ( $this->url_key( $canonical ) !== $this->url_key( $url ) ) {
					$result['errors'][] = array(
						'url'    => $url,
						'status' => $status,
						'reason' => 'canonical_elsewhere',
						'target' => $canonical,
					);
				}
			}
		}

		return $result;
	}

	/**
	 * Read the canonical URL from the head of an HTML document.
	 *
	 * @param string $body HTML.
	 * @return string Canonical href, or '' when there is none.
	 */
	private function find_canonical( $body ) {
		$head_end = stripos( $body, '</head>' );

		if ( false !== $head_end ) {
			$body = substr( $body, 0, $head_end );
		}

		if ( ! preg_match_all( '#<link\b[^>]*>#i', $body, $tags ) ) {
			return '';
		}

		foreach ( $tags[0] as $tag ) {
			if ( ! preg_match( '#\brel\s*=\s*["\']?canonical["\'\s/>]#i', $tag ) ) {
				continue;
			}

			if ( preg_match( '#\bhref\s*=\s*["\']([^"\']+)["\']#i', $tag, $href ) ) {
				return html_entity_decode( trim( $href[1] ), ENT_QUOTES );
			}
		}

		return '';
	}

	/**
	 * Find published, indexable posts that a completely read sitemap omits.
	 *
	 * Per public post type, the 100 most recently modified published posts
	 * (older than a day, not password protected) are compared with the
	 * sitemap. A post type none of whose sampled posts is in the sitemap is
	 * skipped: the generator leaves that type out deliberately. Posts that an
	 * SEO plugin marks noindex, the posts page and the WooCommerce shop, cart,
	 * checkout and account pages are not counted, nor are WooCommerce
	 * products. Multilingual sites are
	 * skipped, because their sitemaps are often split per language.
	 *
	 * @param array $keys Map of url_key() => true for every sitemap entry.
	 * @return array|null Result, or null when the comparison was not made.
	 */
	private function find_pages_missing_from_sitemap( $keys ) {
		if ( empty( $keys ) || defined( 'ICL_SITEPRESS_VERSION' ) || function_exists( 'pll_languages_list' ) || defined( 'TRP_PLUGIN_VERSION' ) ) {
			return null;
		}

		$post_types = get_post_types( array( 'public' => true ), 'names' );

		// Attachments have no sitemap of their own; WooCommerce products are
		// left to the WooCommerce checker (hidden catalog visibility and
		// similar store settings legitimately keep products out of sitemaps).
		unset( $post_types['attachment'], $post_types['product'], $post_types['product_variation'] );

		$excluded_ids = array( (int) get_option( 'page_for_posts', 0 ) );

		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount' ) as $page ) {
				$excluded_ids[] = (int) wc_get_page_id( $page );
			}
		}

		$excluded_ids = array_filter( $excluded_ids );
		$missing      = array();
		$checked      = 0;
		$types_used   = array();

		foreach ( array_slice( array_values( $post_types ), 0, 10 ) as $post_type ) {
			$posts = get_posts(
				array(
					'post_type'        => $post_type,
					'post_status'      => 'publish',
					'has_password'     => false,
					'numberposts'      => 100,
					'orderby'          => 'modified',
					'order'            => 'DESC',
					'date_query'       => array(
						array(
							'column' => 'post_date_gmt',
							'before' => '1 day ago',
						),
					),
					'no_found_rows'    => true,
				)
			);

			if ( empty( $posts ) ) {
				continue;
			}

			$type_missing = array();
			$type_present = false;

			foreach ( $posts as $post ) {
				if ( in_array( (int) $post->ID, $excluded_ids, true ) || $this->post_is_noindexed( $post->ID ) ) {
					continue;
				}

				$permalink = get_permalink( $post );

				if ( ! is_string( $permalink ) || '' === $permalink ) {
					continue;
				}

				++$checked;

				if ( isset( $keys[ $this->url_key( $permalink ) ] ) ) {
					$type_present = true;
					continue;
				}

				$type_missing[] = array(
					'url'       => $permalink,
					'post_id'   => (int) $post->ID,
					'post_type' => $post_type,
					'title'     => get_the_title( $post ),
				);
			}

			if ( $type_present && ! empty( $type_missing ) ) {
				$missing      = array_merge( $missing, $type_missing );
				$types_used[] = $post_type;
			}
		}

		return array(
			'count'      => count( $missing ),
			'checked'    => $checked,
			'urls'       => array_slice( $missing, 0, 20 ),
			'post_types' => $types_used,
		);
	}

	/**
	 * Whether an SEO plugin marks a post noindex (per-post setting).
	 *
	 * @param int $post_id Post ID.
	 * @return bool True when noindexed by Yoast SEO, Rank Math, SEOPress or
	 *              The SEO Framework.
	 */
	private function post_is_noindexed( $post_id ) {
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}

		$rank_math = get_post_meta( $post_id, 'rank_math_robots', true );

		if ( is_array( $rank_math ) && in_array( 'noindex', $rank_math, true ) ) {
			return true;
		}

		if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
			return true;
		}

		return '1' === (string) get_post_meta( $post_id, '_genesis_noindex', true );
	}

	/**
	 * Probe a site URL without following redirects and say whether it is an
	 * indexable page (200 without noindex).
	 *
	 * @param string $url URL to probe.
	 * @return string 'indexable', 'not_indexable' or 'unknown'.
	 */
	private function probe_indexable( $url ) {
		if ( '' === (string) $url || $this->out_of_time() ) {
			return 'unknown';
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => $this->request_timeout( 8 ),
				'sslverify'           => false,
				'redirection'         => 0,
				'limit_response_size' => 150 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return 'unknown';
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( in_array( $status, array( 0, 401, 403, 429, 503 ), true ) ) {
			return 'unknown';
		}

		if ( 200 !== $status ) {
			// Redirected (archives switched off) or gone.
			return 'not_indexable';
		}

		return '' === $this->find_noindex_source( $response ) ? 'indexable' : 'not_indexable';
	}

	/**
	 * Report blog taxonomy terms without posts whose archives are indexable.
	 *
	 * Read from the database (empty terms are never discovered as URLs). Only
	 * public, non-WooCommerce taxonomies are considered - product categories
	 * belong to the WooCommerce checker. A parent term whose descendants have
	 * posts is not empty: its archive lists the children's posts. One empty
	 * term per taxonomy (at most three taxonomies) is probed over HTTP; when it
	 * already carries noindex, redirects or 404s (an SEO plugin or the TSA fix
	 * handles empty archives), that taxonomy is not reported.
	 *
	 * @return array Issues found.
	 */
	private function check_empty_terms() {
		global $wpdb;

		$taxonomies = $this->get_blog_taxonomies();

		if ( empty( $taxonomies ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $taxonomies ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT term_id, taxonomy FROM {$wpdb->term_taxonomy} WHERE count = 0 AND taxonomy IN ( {$placeholders} ) ORDER BY term_id ASC LIMIT 300", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				$taxonomies
			)
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$by_taxonomy = array();

		foreach ( $rows as $row ) {
			$term_id  = (int) $row->term_id;
			$taxonomy = (string) $row->taxonomy;

			if ( is_taxonomy_hierarchical( $taxonomy ) && $this->term_descendants_have_posts( $term_id, $taxonomy ) ) {
				continue;
			}

			$by_taxonomy[ $taxonomy ][] = $term_id;
		}

		// Probe the taxonomies with the most empty terms first.
		uasort(
			$by_taxonomy,
			static function ( $a, $b ) {
				return count( $b ) - count( $a );
			}
		);

		$confirmed = array();
		$probed    = 0;

		foreach ( $by_taxonomy as $taxonomy => $term_ids ) {
			if ( $probed >= 3 ) {
				break;
			}

			$link = get_term_link( (int) $term_ids[0], $taxonomy );

			if ( is_wp_error( $link ) || ! is_string( $link ) ) {
				continue;
			}

			++$probed;

			if ( 'indexable' !== $this->probe_indexable( $link ) ) {
				continue;
			}

			$taxonomy_object = get_taxonomy( $taxonomy );
			$label           = ( $taxonomy_object && isset( $taxonomy_object->labels->singular_name ) ) ? $taxonomy_object->labels->singular_name : $taxonomy;

			foreach ( $term_ids as $term_id ) {
				$term = get_term( $term_id, $taxonomy );
				$url  = get_term_link( $term_id, $taxonomy );

				if ( ! ( $term instanceof WP_Term ) || is_wp_error( $url ) || ! is_string( $url ) ) {
					continue;
				}

				$confirmed[] = array(
					'url'      => $url,
					'term_id'  => $term_id,
					'name'     => $term->name,
					'taxonomy' => $taxonomy,
					'label'    => $label,
				);
			}
		}

		return $this->emit_site_findings(
			'empty_category_indexed',
			$confirmed,
			'term_',
			'term_id',
			static function ( $item ) {
				return array(
					'term'     => $item['name'],
					'taxonomy' => $item['taxonomy'],
					'label'    => $item['label'],
					'term_id'  => $item['term_id'],
					'posts'    => 0,
				);
			}
		);
	}

	/**
	 * Public blog taxonomies (no WooCommerce product taxonomies).
	 *
	 * @return array Taxonomy names.
	 */
	private function get_blog_taxonomies() {
		$names   = array();
		$exclude = array( 'post_format', 'product_cat', 'product_tag', 'product_shipping_class', 'product_visibility', 'product_type', 'product_brand' );

		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $name => $taxonomy ) {
			if ( in_array( $name, $exclude, true ) || 0 === strpos( $name, 'pa_' ) ) {
				continue;
			}

			if ( empty( $taxonomy->publicly_queryable ) ) {
				continue;
			}

			$object_types = isset( $taxonomy->object_type ) ? (array) $taxonomy->object_type : array();

			// Attached to WooCommerce products only.
			if ( ! empty( $object_types ) && array() === array_diff( $object_types, array( 'product', 'product_variation' ) ) ) {
				continue;
			}

			$names[] = $name;
		}

		return $names;
	}

	/**
	 * Whether any descendant of a hierarchical term has published posts.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy name.
	 * @return bool True when the archive is not really empty.
	 */
	private function term_descendants_have_posts( $term_id, $taxonomy ) {
		global $wpdb;

		$children = get_term_children( $term_id, $taxonomy );

		if ( is_wp_error( $children ) || empty( $children ) ) {
			return false;
		}

		$children     = array_slice( array_map( 'intval', $children ), 0, 500 );
		$placeholders = implode( ', ', array_fill( 0, count( $children ), '%d' ) );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(count) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s AND term_id IN ( {$placeholders} )", // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				array_merge( array( $taxonomy ), $children )
			)
		);

		return (int) $total > 0;
	}

	/**
	 * Report attachment pages when they are on and indexable.
	 *
	 * WordPress 6.4+ stores the switch in wp_attachment_pages_enabled ('0' on
	 * new installs, '1' on upgraded sites); older sites have no option and
	 * always serve attachment pages. One attachment page is probed: an SEO
	 * plugin that redirects or noindexes them settles it.
	 *
	 * @return array Issues found.
	 */
	private function check_attachment_pages() {
		if ( '1' !== (string) get_option( 'wp_attachment_pages_enabled', '1' ) ) {
			return array();
		}

		$counts = wp_count_posts( 'attachment' );
		$total  = ( is_object( $counts ) && isset( $counts->inherit ) ) ? (int) $counts->inherit : 0;

		if ( $total < 1 ) {
			return array();
		}

		$ids = get_posts(
			array(
				'post_type'        => 'attachment',
				'post_status'      => 'inherit',
				'numberposts'      => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
			)
		);

		if ( empty( $ids ) ) {
			return array();
		}

		$url = get_attachment_link( (int) $ids[0] );

		if ( ! is_string( $url ) || 'indexable' !== $this->probe_indexable( $url ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'attachment_indexed',
				$url,
				array(
					'attachment_count' => $total,
					'sample_url'       => $url,
					'option'           => 'wp_attachment_pages_enabled = 1',
				)
			),
		);
	}

	/**
	 * Report indexable author archives with fewer posts than the minimum.
	 *
	 * One thin archive is probed: when author archives redirect, 404 or carry
	 * noindex (an SEO plugin setting), nothing is reported.
	 *
	 * @return array Issues found.
	 */
	private function check_author_archives() {
		$minimum = (int) $this->threshold( 'min_author_posts', 3 );

		$user_ids = get_users(
			array(
				'has_published_posts' => array( 'post' ),
				'fields'              => 'ID',
				'number'              => 100,
			)
		);

		if ( empty( $user_ids ) ) {
			return array();
		}

		// Single-author site: the one archive repeats the blog listing. When
		// that is reported, the same archive is not reported as thin too.
		if ( 1 === count( $user_ids ) ) {
			$duplicate = $this->check_single_author_archive( (int) $user_ids[0] );

			if ( ! empty( $duplicate ) ) {
				return $duplicate;
			}
		}

		if ( $minimum < 2 ) {
			return array();
		}

		$thin = array();

		foreach ( $user_ids as $user_id ) {
			$count = (int) count_user_posts( (int) $user_id, 'post', true );

			if ( $count < $minimum ) {
				$thin[] = array(
					'author_id'  => (int) $user_id,
					'post_count' => $count,
					'url'        => get_author_posts_url( (int) $user_id ),
				);
			}
		}

		if ( empty( $thin ) || 'indexable' !== $this->probe_indexable( $thin[0]['url'] ) ) {
			return array();
		}

		return $this->emit_site_findings(
			'author_page_thin',
			$thin,
			'author_',
			'author_id',
			static function ( $item ) use ( $minimum ) {
				return array(
					'author_id'  => $item['author_id'],
					'post_count' => $item['post_count'],
					'minimum'    => $minimum,
				);
			}
		);
	}

	/**
	 * Emit one issue per finding, or a single aggregate past the limit.
	 *
	 * @param string   $type      Issue type.
	 * @param array    $items     Findings, each with at least 'url'.
	 * @param string   $key_base  Prefix for the dedupe key.
	 * @param string   $id_field  Field holding the item's ID.
	 * @param callable $describe  Returns the details array for one item.
	 * @return array Issues.
	 */
	private function emit_site_findings( $type, $items, $key_base, $id_field, $describe ) {
		$issues = array();

		if ( empty( $items ) ) {
			return $issues;
		}

		if ( count( $items ) <= self::SITE_FINDING_LIMIT ) {
			foreach ( $items as $item ) {
				$details               = call_user_func( $describe, $item );
				$details['dedupe_key'] = $key_base . $item[ $id_field ];
				$issues[]              = $this->create_issue( $type, $item['url'], $details );
			}

			return $issues;
		}

		$sample = array();

		foreach ( array_slice( $items, 0, self::SITE_FINDING_LIMIT ) as $item ) {
			$sample[] = array_merge( array( 'url' => $item['url'] ), call_user_func( $describe, $item ) );
		}

		$issues[] = $this->create_issue(
			$type,
			home_url( '/' ),
			array(
				'count'      => count( $items ),
				'urls'       => $sample,
				'dedupe_key' => $key_base . 'aggregate',
				'note'       => sprintf(
					/* translators: 1: number of findings, 2: number listed. */
					__( '%1$d pages are affected; the first %2$d are listed.', 'technical-site-auditor' ),
					count( $items ),
					self::SITE_FINDING_LIMIT
				),
			)
		);

		return $issues;
	}

	/**
	 * Build the lastmod issue from a sitemap analysis, if warranted.
	 *
	 * @param array $analysis Result of analyze_sitemap().
	 * @return array Issues found.
	 */
	private function build_lastmod_issue( $analysis ) {
		$issues  = array();
		$details = array(
			'sitemap'       => $analysis['sitemap'],
			'total_entries' => $analysis['entries'],
			'dated_entries' => $analysis['lastmod_count'],
		);

		$reasons = array();

		if ( ! empty( $analysis['future'] ) ) {
			$details['future_examples'] = $analysis['future'];
			$details['future_count']    = $analysis['future_count'];

			$reasons[] = sprintf(
				/* translators: %d: number of sitemap entries dated in the future. */
				_n(
					'%d entry has a lastmod date in the future.',
					'%d entries have lastmod dates in the future.',
					(int) $analysis['future_count'],
					'technical-site-auditor'
				),
				(int) $analysis['future_count']
			);
		}

		if ( ! empty( $analysis['malformed_count'] ) ) {
			$details['malformed_examples'] = $analysis['malformed'];
			$details['malformed_count']    = $analysis['malformed_count'];

			$reasons[] = sprintf(
				/* translators: %d: number of sitemap entries with an unreadable lastmod value. */
				_n(
					'%d entry has a lastmod value that is not a valid date.',
					'%d entries have lastmod values that are not valid dates.',
					(int) $analysis['malformed_count'],
					'technical-site-auditor'
				),
				(int) $analysis['malformed_count']
			);
		}

		if ( ! empty( $analysis['identical'] ) ) {
			$details['shared_lastmod']       = $analysis['identical']['value'];
			$details['shared_lastmod_count'] = $analysis['identical']['count'];

			$reasons[] = sprintf(
				/* translators: 1: number of entries, 2: total dated entries, 3: the repeated timestamp. */
				__( '%1$d of %2$d dated entries share the identical timestamp %3$s. That is what the sitemap says - the cause is not something this scan can see. It is the usual signature of a generator stamping its own run time, but a site migration, an import or a bulk edit gives every page the same real modification date and produces exactly the same picture.', 'technical-site-auditor' ),
				(int) $analysis['identical']['count'],
				(int) $analysis['lastmod_count'],
				$analysis['identical']['value']
			);
		}

		if ( empty( $reasons ) ) {
			return $issues;
		}

		$details['findings'] = $reasons;

		if ( ! empty( $analysis['truncated'] ) ) {
			$details['note'] = __( 'The sitemap was larger than this check reads, so only its first entries were analysed.', 'technical-site-auditor' );
		}

		$issues[] = $this->create_issue(
			'sitemap_lastmod_invalid',
			$analysis['sitemap'],
			$details
		);

		return $issues;
	}

	/**
	 * Normalize a value taken out of a sitemap XML node.
	 *
	 * @param string $value Raw node contents.
	 * @return string Cleaned value.
	 */
	private function clean_xml_value( $value ) {
		$value = (string) $value;

		// Unwrap CDATA sections.
		if ( preg_match( '#<!\[CDATA\[(.*?)\]\]>#is', $value, $cdata ) ) {
			$value = $cdata[1];
		}

		$value = str_replace(
			array( '&amp;', '&lt;', '&gt;', '&quot;', '&apos;', '&#39;' ),
			array( '&', '<', '>', '"', "'", "'" ),
			$value
		);

		return trim( $value );
	}

	/**
	 * Analyse the <lastmod> values of a set of sitemap entries.
	 *
	 * Future dates are only counted beyond a day of slack, so a timezone
	 * difference between the server and the sitemap generator never produces a
	 * finding on its own.
	 *
	 * @param array $entries Parsed sitemap entries.
	 * @return array Analysis fragment.
	 */
	private function analyze_lastmod_values( $entries ) {
		$result = array(
			'lastmod_count'   => 0,
			'future'          => array(),
			'future_count'    => 0,
			'malformed'       => array(),
			'malformed_count' => 0,
			'identical'       => null,
		);

		$tolerance = time() + DAY_IN_SECONDS;
		$values    = array();

		foreach ( $entries as $entry ) {
			if ( '' === $entry['lastmod'] ) {
				continue;
			}

			++$result['lastmod_count'];

			$timestamp = strtotime( $entry['lastmod'] );

			if ( false === $timestamp ) {
				++$result['malformed_count'];

				if ( count( $result['malformed'] ) < 5 ) {
					$result['malformed'][] = array(
						'url'     => $entry['loc'],
						'lastmod' => $entry['lastmod'],
					);
				}

				continue;
			}

			if ( $timestamp > $tolerance ) {
				++$result['future_count'];

				if ( count( $result['future'] ) < 5 ) {
					$result['future'][] = array(
						'url'     => $entry['loc'],
						'lastmod' => $entry['lastmod'],
					);
				}
			}

			// Compare the values as written: a generator that stamps its run
			// time repeats the exact same string.
			if ( ! isset( $values[ $entry['lastmod'] ] ) ) {
				$values[ $entry['lastmod'] ] = 0;
			}

			++$values[ $entry['lastmod'] ];
		}

		// The "everything shares one timestamp" rule needs enough dated entries
		// to mean anything - on a handful of pages it is perfectly normal.
		if ( $result['lastmod_count'] >= self::SITEMAP_LASTMOD_MINIMUM && ! empty( $values ) ) {
			arsort( $values );

			$value = key( $values );
			$count = current( $values );

			if ( ( $count / $result['lastmod_count'] ) > 0.9 ) {
				$result['identical'] = array(
					'value' => $value,
					'count' => $count,
				);
			}
		}

		return $result;
	}

	/**
	 * Pick an evenly spread sample from a list, always including first and last.
	 *
	 * @param array $entries List to sample.
	 * @param int   $limit   Maximum sample size.
	 * @return array Sampled entries.
	 */
	private function pick_spread_sample( $entries, $limit ) {
		$total = count( $entries );

		if ( $total <= $limit ) {
			return $entries;
		}

		$sample  = array();
		$indexes = array();

		for ( $i = 0; $i < $limit; $i++ ) {
			$index = (int) round( $i * ( $total - 1 ) / ( $limit - 1 ) );

			if ( isset( $indexes[ $index ] ) ) {
				continue;
			}

			$indexes[ $index ] = true;
			$sample[]          = $entries[ $index ];
		}

		return $sample;
	}

	/**
	 * Determine whether a fetched page declares noindex.
	 *
	 * @param array $response Response from wp_remote_get().
	 * @return string Human-readable source of the directive, or '' when none.
	 */
	private function find_noindex_source( $response ) {
		$x_robots = wp_remote_retrieve_header( $response, 'x-robots-tag' );

		if ( is_array( $x_robots ) ) {
			$x_robots = implode( ', ', $x_robots );
		}

		if ( is_string( $x_robots ) && false !== stripos( $x_robots, 'noindex' ) ) {
			return 'X-Robots-Tag';
		}

		$body = (string) wp_remote_retrieve_body( $response );

		if ( '' === $body ) {
			return '';
		}

		// Only the document head can carry a robots meta tag; cutting there
		// also keeps the word "noindex" in page content from matching.
		$head_end = stripos( $body, '</head>' );

		if ( false !== $head_end ) {
			$body = substr( $body, 0, $head_end );
		}

		if ( ! preg_match_all( '#<meta\b[^>]*>#i', $body, $tags ) ) {
			return '';
		}

		foreach ( $tags[0] as $tag ) {
			if ( ! preg_match( '#name\s*=\s*["\']?(robots|googlebot)["\']?#i', $tag ) ) {
				continue;
			}

			if ( preg_match( '#content\s*=\s*["\']([^"\']*)["\']#i', $tag, $content )
				&& false !== stripos( $content[1], 'noindex' ) ) {
				return 'meta robots';
			}
		}

		return '';
	}

	/**
	 * Check for two competing sitemaps (SEO plugin + core wp-sitemap.xml).
	 *
	 * The discovered sitemap is resolved through any redirects first, because
	 * the most common layout is /sitemap.xml 301-redirecting to the SEO
	 * plugin's real index (/sitemap_index.xml). The core sitemap is then always
	 * fetched on its own URL - never inferred from the discovery loop - and
	 * must answer directly (no redirect) with sitemap XML.
	 *
	 * Nothing is emitted when the discovered sitemap merely resolves to the
	 * core sitemap (an alias), when either URL does not serve sitemap XML, or
	 * when both resolve to the same document.
	 *
	 * @param string $found_sitemap_url The sitemap URL that responded during discovery.
	 * @return array Issues found.
	 */
	private function check_duplicate_sitemaps( $found_sitemap_url ) {
		$issues = array();

		$core_sitemap_url = home_url( '/wp-sitemap.xml' );

		if ( empty( $found_sitemap_url ) ) {
			return $issues;
		}

		// Only relevant when the discovered sitemap is not the core one.
		if ( $this->is_core_sitemap_url( $found_sitemap_url ) ) {
			return $issues;
		}

		// Resolve the discovered sitemap: a 301 to the plugin's real index is
		// the normal layout, so the final URL - not the requested one - decides.
		$plugin_probe = $this->probe_sitemap_resolved( $found_sitemap_url );

		if ( 200 !== $plugin_probe['status'] || ! $plugin_probe['is_sitemap'] ) {
			return $issues;
		}

		// A plugin URL that resolves to the core sitemap is an alias of it,
		// not a second sitemap.
		if ( $this->is_core_sitemap_url( $plugin_probe['final_url'] ) ) {
			return $issues;
		}

		// The core sitemap must answer on its own URL, directly (no redirect),
		// with sitemap XML - otherwise core's sitemap is not live.
		$core_probe = $this->probe_sitemap_direct( $core_sitemap_url );

		if ( 200 !== $core_probe['status'] || ! $core_probe['is_sitemap'] ) {
			return $issues;
		}

		$plugin_sitemap = '' !== $plugin_probe['final_url'] ? $plugin_probe['final_url'] : $found_sitemap_url;

		// Same document served under two URLs is not a duplicate emission.
		if ( untrailingslashit( $plugin_sitemap ) === untrailingslashit( $core_sitemap_url ) ) {
			return $issues;
		}

		$issues[] = $this->create_issue(
			'duplicate_sitemaps',
			$core_sitemap_url,
			array(
				'plugin_sitemap'    => $plugin_sitemap,
				'requested_sitemap' => $found_sitemap_url,
				'core_sitemap'      => $core_sitemap_url,
			)
		);

		return $issues;
	}

	/**
	 * Whether a URL points at WordPress core's own sitemap.
	 *
	 * @param string $url URL to test.
	 * @return bool True for /wp-sitemap.xml and its sub-sitemaps.
	 */
	private function is_core_sitemap_url( $url ) {
		$path = (string) wp_parse_url( (string) $url, PHP_URL_PATH );

		if ( '' === $path ) {
			return false;
		}

		return (bool) preg_match( '#/wp-sitemap[^/]*\.xml$#i', $path );
	}

	/**
	 * Probe a sitemap URL following redirects, reporting the final URL.
	 *
	 * Results are cached per scan request.
	 *
	 * @param string $url Sitemap URL.
	 * @return array Array with 'status' (int), 'final_url' (string), 'is_sitemap' (bool) and 'is_gzip' (bool).
	 */
	private function probe_sitemap_resolved( $url ) {
		$cache_key = 'resolved:' . $url;

		if ( isset( self::$sitemap_cache[ $cache_key ] ) ) {
			return self::$sitemap_cache[ $cache_key ];
		}

		$result = array(
			'status'     => 0,
			'final_url'  => '',
			'is_sitemap' => false,
			'is_gzip'    => false,
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => $this->request_timeout( 10 ),
				'sslverify'           => false,
				'redirection'         => 3,
				'limit_response_size' => 256 * KB_IN_BYTES,
			)
		);

		if ( ! is_wp_error( $response ) ) {
			$result['status']    = (int) wp_remote_retrieve_response_code( $response );
			$result['final_url'] = $this->get_final_url( $response, $url );

			$body = (string) wp_remote_retrieve_body( $response );

			$result['is_sitemap'] = ( false !== strpos( $body, '<sitemapindex' ) || false !== strpos( $body, '<urlset' ) );

			// A gzipped sitemap is valid but cannot be inspected here.
			$content_type = wp_remote_retrieve_header( $response, 'content-type' );

			if ( is_array( $content_type ) ) {
				$content_type = implode( ', ', $content_type );
			}

			$result['is_gzip'] = ( "\x1f\x8b" === substr( $body, 0, 2 ) )
				|| false !== stripos( (string) $content_type, 'gzip' )
				|| (bool) preg_match( '#\.gz$#i', (string) wp_parse_url( $result['final_url'], PHP_URL_PATH ) );
		}

		self::$sitemap_cache[ $cache_key ] = $result;

		return $result;
	}

	/**
	 * Determine the URL a response was finally served from.
	 *
	 * @param array  $response    Response array from wp_remote_get().
	 * @param string $requested   URL that was requested.
	 * @return string Final URL (falls back to the requested URL).
	 */
	private function get_final_url( $response, $requested ) {
		if ( isset( $response['http_response'] ) && is_object( $response['http_response'] )
			&& method_exists( $response['http_response'], 'get_response_object' ) ) {

			$object = $response['http_response']->get_response_object();

			if ( is_object( $object ) && ! empty( $object->url ) ) {
				return (string) $object->url;
			}
		}

		// Fallback: a single Location header on a redirect response.
		$location = wp_remote_retrieve_header( $response, 'location' );

		if ( is_array( $location ) ) {
			$location = end( $location );
		}

		if ( ! empty( $location ) ) {
			return (string) $this->normalize_url( (string) $location, $requested );
		}

		return (string) $requested;
	}

	/**
	 * Probe a sitemap URL directly (no redirects) and verify the body looks
	 * like sitemap XML. Results are cached per scan request.
	 *
	 * @param string $url Sitemap URL.
	 * @return array Array with 'status' (int) and 'is_sitemap' (bool).
	 */
	private function probe_sitemap_direct( $url ) {
		$cache_key = 'direct:' . $url;

		if ( isset( self::$sitemap_cache[ $cache_key ] ) ) {
			return self::$sitemap_cache[ $cache_key ];
		}

		$result = array(
			'status'     => 0,
			'is_sitemap' => false,
		);

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => $this->request_timeout( 10 ),
				'sslverify'           => false,
				'redirection'         => 0,
				'limit_response_size' => 256 * KB_IN_BYTES,
			)
		);

		if ( ! is_wp_error( $response ) ) {
			$result['status'] = (int) wp_remote_retrieve_response_code( $response );

			$body = (string) wp_remote_retrieve_body( $response );

			$result['is_sitemap'] = ( false !== strpos( $body, '<sitemapindex' ) || false !== strpos( $body, '<urlset' ) );
		}

		self::$sitemap_cache[ $cache_key ] = $result;

		return $result;
	}

	// =====================================================================
	// 3.3: header noindex, directive conflicts, search and author archives
	// =====================================================================

	/**
	 * Report a robots meta tag and an X-Robots-Tag header that disagree.
	 *
	 * Only explicit directives count: "index"/"all" against "noindex"/"none".
	 * A page with no meta tag, or a header that only sets snippet limits, is
	 * no conflict.
	 *
	 * @param string $url     Page URL.
	 * @param array  $context Per-URL context.
	 * @return array Issues found.
	 */
	private function check_directive_conflict( $url, $context ) {
		$meta   = array();
		$header = array();

		foreach ( $this->collect_robots_directives( $context ) as $directive ) {
			if ( 0 === strpos( $directive['source'], 'meta ' ) ) {
				$meta[] = $directive['content'];
			} else {
				$header[] = $directive['content'];
			}
		}

		if ( empty( $meta ) || empty( $header ) ) {
			return array();
		}

		$meta_says   = $this->index_verdict( $meta );
		$header_says = $this->index_verdict( $header );

		if ( '' === $meta_says || '' === $header_says || $meta_says === $header_says ) {
			return array();
		}

		// The same gate as its two inputs (noindex_important and the header
		// check): a staging or development host that adds X-Robots-Tag:
		// noindex on purpose is expected to disagree with the page.
		$expected = $this->is_local_environment( $url ) || ( function_exists( 'wp_get_environment_type' ) && 'staging' === wp_get_environment_type() );

		return array(
			$this->create_issue(
				'robots_directives_conflict',
				$url,
				( $expected ? array( 'severity' => 'notice' ) : array() ) + array(
					'meta'      => implode( ' | ', array_unique( $meta ) ),
					'header'    => implode( ' | ', array_unique( $header ) ),
					'effective' => 'noindex',
				)
			),
		);
	}

	/**
	 * What a set of robots directive strings says about indexing.
	 *
	 * @param string[] $contents Lower-cased directive strings.
	 * @return string 'noindex', 'index' or '' (says nothing).
	 */
	private function index_verdict( $contents ) {
		$index = false;

		foreach ( $contents as $content ) {
			if ( preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/', $content ) ) {
				return 'noindex';
			}

			if ( preg_match( '/(^|[\s,])(index|all)([\s,]|$)/', $content ) ) {
				$index = true;
			}
		}

		return $index ? 'index' : '';
	}

	/**
	 * The X-Robots-Tag directives for Google/Bing in a header set.
	 *
	 * @param mixed $headers Response headers (array, ArrayAccess or a
	 *                       WP_HTTP response's header dictionary).
	 * @return string[] Lower-cased directive strings.
	 */
	private function x_robots_lines( $headers ) {
		$value = null;

		if ( is_array( $headers ) ) {
			foreach ( $headers as $name => $header_value ) {
				if ( 'x-robots-tag' === strtolower( (string) $name ) ) {
					$value = $header_value;
					break;
				}
			}
		} elseif ( $headers instanceof ArrayAccess && isset( $headers['x-robots-tag'] ) ) {
			$value = $headers['x-robots-tag'];
		}

		$lines = array();

		foreach ( (array) $value as $line ) {
			if ( ! is_scalar( $line ) ) {
				continue;
			}

			// One header line may carry several comma-joined values.
			$content = $this->x_robots_tag_for_search( (string) $line );

			if ( '' !== $content ) {
				$lines[] = $content;
			}
		}

		return $lines;
	}

	/**
	 * Whether this is a public production site (not staging, dev or local).
	 *
	 * @return bool
	 */
	private function is_production_site() {
		if ( $this->is_local_environment() ) {
			return false;
		}

		return ! function_exists( 'wp_get_environment_type' ) || 'production' === wp_get_environment_type();
	}

	/**
	 * X-Robots-Tag: noindex on the home page or the newest post.
	 *
	 * The home page headers come from the site-wide context; one recent post
	 * (or page, on a site without posts) is fetched with HEAD - WordPress
	 * sends its headers before it would render the template.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_x_robots_header( $context ) {
		if ( ! $this->is_production_site() ) {
			return array();
		}

		$found = array();

		if ( ! empty( $context['home_status'] ) && 200 === (int) $context['home_status'] && isset( $context['home_headers'] ) ) {
			foreach ( $this->x_robots_lines( $context['home_headers'] ) as $line ) {
				if ( preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/', $line ) ) {
					$found[] = array(
						'label' => home_url( '/' ) . ' - X-Robots-Tag: ' . $line,
						'url'   => home_url( '/' ),
					);
					break;
				}
			}
		}

		$recent = get_posts(
			array(
				'post_type'        => array( 'post', 'page' ),
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'has_password'     => false,
				'fields'           => 'ids',
				'no_found_rows'    => true,
			)
		); // get_posts() already sets suppress_filters => true.

		$post_url = ! empty( $recent ) ? get_permalink( (int) $recent[0] ) : '';

		if ( is_string( $post_url ) && '' !== $post_url && ! $this->out_of_time() ) {
			$response = wp_remote_head(
				$post_url,
				array(
					'timeout'     => $this->request_timeout( 8 ),
					'sslverify'   => false,
					'redirection' => 0,
				)
			);

			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				foreach ( $this->x_robots_lines( wp_remote_retrieve_headers( $response ) ) as $line ) {
					if ( preg_match( '/(?<![\w-])(?<!preview:)(?<!preview:\s)(noindex|none)(?![\w-])/', $line ) ) {
						$found[] = array(
							'label' => $post_url . ' - X-Robots-Tag: ' . $line,
							'url'   => $post_url,
						);
						break;
					}
				}
			}
		}

		if ( empty( $found ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'x_robots_tag_noindex',
				home_url( '/' ),
				array(
					'count' => count( $found ),
					'items' => $found,
				)
			),
		);
	}

	/**
	 * Name of an active SEO plugin that prints its own robots meta tag
	 * (replacing core's wp_robots output), or ''.
	 *
	 * @return string
	 */
	private function robots_seo_plugin() {
		$plugins = array(
			'Yoast SEO'         => defined( 'WPSEO_VERSION' ),
			'Rank Math'         => class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ),
			'All in One SEO'    => defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ),
			'SEOPress'          => defined( 'SEOPRESS_VERSION' ),
			'The SEO Framework' => defined( 'THE_SEO_FRAMEWORK_VERSION' ),
		);

		foreach ( $plugins as $name => $active ) {
			if ( $active ) {
				return $name;
			}
		}

		return '';
	}

	/**
	 * Whether a redirect target is still a search results URL.
	 *
	 * @param string $location Location header value (absolute or relative).
	 * @return bool
	 */
	public static function is_search_url( $location ) {
		$parts = wp_parse_url( $location );

		if ( ! is_array( $parts ) ) {
			return false;
		}

		if ( ! empty( $parts['query'] ) ) {
			parse_str( $parts['query'], $query );

			if ( isset( $query['s'] ) && is_string( $query['s'] ) && '' !== $query['s'] ) {
				return true;
			}
		}

		// Pretty search permalinks: /search/term/ (core's search_base).
		$path = isset( $parts['path'] ) ? (string) $parts['path'] : '';

		return (bool) preg_match( '#/search/[^/]+/?$#', $path );
	}

	/**
	 * Internal search results answer 200 without noindex.
	 *
	 * One request for /?s=test (a search URL never creates a session or a
	 * cart). Redirects are followed: some themes rewrite ?s= to /search/.
	 *
	 * @return array Issues found.
	 */
	private function check_search_results() {
		if ( $this->out_of_time() ) {
			return array();
		}

		$url      = home_url( '/?s=test' );
		$target   = $url;
		$response = null;

		// Redirects are followed by hand and only while they still lead to a
		// search page (http to https, a trailing slash, /search/test/). A
		// site that sends ?s= to the front page has no search results to
		// index; judging the front page here reported it on every such site.
		for ( $hop = 0; $hop < 4; $hop++ ) {
			if ( $this->out_of_time() ) {
				return array();
			}

			$response = wp_remote_get(
				$target,
				array(
					'timeout'             => $this->request_timeout( 8 ),
					'sslverify'           => false,
					'redirection'         => 0,
					'limit_response_size' => 150 * KB_IN_BYTES,
				)
			);

			if ( is_wp_error( $response ) ) {
				return array();
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( $code < 300 || $code >= 400 ) {
				break;
			}

			$location = wp_remote_retrieve_header( $response, 'location' );
			$location = is_array( $location ) ? (string) reset( $location ) : (string) $location;

			if ( '' === $location || ! self::is_search_url( $location ) ) {
				return array();
			}

			$target = WP_Http::make_absolute_url( $location, $target );
		}

		if ( ! is_array( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}

		if ( '' !== $this->find_noindex_source( $response ) ) {
			return array();
		}

		$details    = array( 'search_url' => $url );
		$seo_plugin = $this->robots_seo_plugin();

		// The fix works through core's robots meta tag, which these plugins
		// replace with their own: their setting is the way to fix it.
		if ( '' !== $seo_plugin ) {
			$details['fix_type']   = 'guided';
			$details['seo_plugin'] = $seo_plugin;
			$details['note']       = sprintf(
				/* translators: %s: SEO plugin name. */
				__( '%s prints the robots meta tag on this site, so use its search-page setting (see How to fix).', 'technical-site-auditor' ),
				$seo_plugin
			);
		}

		return array( $this->create_issue( 'search_results_indexable', $url, $details ) );
	}

	/**
	 * Date archives (and post-format archives) answer 200 without noindex.
	 *
	 * One request for the month archive of the newest post - the one date
	 * archive that is certain to list something - and, when the theme
	 * supports post formats and a format is in use, one for that format's
	 * archive. Redirects are not followed: an archive that redirects has
	 * been switched off.
	 *
	 * Not reported: non-production sites, sites with fewer than 10 published
	 * posts, and sites whose menus link to a date archive (the owner uses
	 * them as navigation).
	 *
	 * @return array Issues found (at most one).
	 */
	private function check_date_archives() {
		if ( $this->out_of_time() || ! $this->is_production_site() ) {
			return array();
		}

		$counts = wp_count_posts( 'post' );

		if ( ! is_object( $counts ) || ! isset( $counts->publish ) || (int) $counts->publish < 10 ) {
			return array();
		}

		$posts = get_posts(
			array(
				'post_type'        => 'post',
				'post_status'      => 'publish',
				'numberposts'      => 1,
				'has_password'     => false,
				'orderby'          => 'date',
				'order'            => 'DESC',
			)
		);

		if ( empty( $posts ) || ! ( $posts[0] instanceof WP_Post ) ) {
			return array();
		}

		$time = strtotime( $posts[0]->post_date );

		if ( false === $time ) {
			return array();
		}

		$url = get_month_link( (int) gmdate( 'Y', $time ), (int) gmdate( 'n', $time ) );

		if ( ! is_string( $url ) || '' === $url ) {
			return array();
		}

		// A date archive in a menu is navigation the owner chose.
		foreach ( array_keys( $this->get_nav_menu_urls() ) as $key ) {
			if ( self::is_date_archive_key( (string) $key ) ) {
				return array();
			}
		}

		if ( 'indexable' !== $this->probe_indexable( $url ) ) {
			return array();
		}

		$items = array(
			array(
				'label' => $url,
				'url'   => $url,
			),
		);

		// Post-format archives: only where the theme uses formats.
		$format_url = $this->used_post_format_archive();

		if ( '' !== $format_url && 'indexable' === $this->probe_indexable( $format_url ) ) {
			$items[] = array(
				'label' => $format_url,
				'url'   => $format_url,
			);
		}

		$details    = array(
			'archive_url' => $url,
			'count'       => count( $items ),
			'items'       => $items,
		);
		$seo_plugin = $this->robots_seo_plugin();

		// The fix works through core's robots meta tag, which these plugins
		// replace with their own: their setting is the way to fix it.
		if ( '' !== $seo_plugin ) {
			$settings = array(
				'Yoast SEO'         => __( 'Settings → Advanced → Date archives → "Show date archives in search results"', 'technical-site-auditor' ),
				'Rank Math'         => __( 'Titles & Meta → Misc Pages → "Date Archives Robots Meta"', 'technical-site-auditor' ),
				'All in One SEO'    => __( 'Search Appearance → Archives → Date Archives → "Show in Search Results"', 'technical-site-auditor' ),
				'SEOPress'          => __( 'Titles & Metas → Archives → Date archives → noindex', 'technical-site-auditor' ),
				'The SEO Framework' => __( 'SEO Settings → Robots Meta Settings → Indexing → Date archives', 'technical-site-auditor' ),
			);

			$details['fix_type']   = 'guided';
			$details['seo_plugin'] = $seo_plugin;
			$details['note']       = sprintf(
				/* translators: 1: SEO plugin name, 2: path to the setting. */
				__( '%1$s prints the robots meta tag on this site, so use its setting: %2$s.', 'technical-site-auditor' ),
				$seo_plugin,
				isset( $settings[ $seo_plugin ] ) ? $settings[ $seo_plugin ] : __( 'see How to fix', 'technical-site-auditor' )
			);
		}

		return array( $this->create_issue( 'date_archives_indexable', $url, $details ) );
	}

	/**
	 * Whether a url_key() value addresses a date archive.
	 *
	 * Pretty permalinks: the path ends in /YYYY, /YYYY/MM or /YYYY/MM/DD
	 * (a post permalink continues with the post name). Plain permalinks:
	 * ?m=YYYY[MM[DD]] or ?year=.
	 *
	 * @param string $key Comparison key from url_key() (host + path + query).
	 * @return bool
	 */
	public static function is_date_archive_key( $key ) {
		$query = '';
		$pos   = strpos( $key, '?' );

		if ( false !== $pos ) {
			$query = substr( $key, $pos + 1 );
			$key   = substr( $key, 0, $pos );
		}

		if ( '' !== $query ) {
			parse_str( $query, $args );

			if ( ( isset( $args['m'] ) && is_string( $args['m'] ) && preg_match( '/^(19|20)\d{2}(\d{2}){0,2}$/', $args['m'] ) )
				|| ( isset( $args['year'] ) && is_string( $args['year'] ) && preg_match( '/^(19|20)\d{2}$/', $args['year'] ) ) ) {
				return true;
			}
		}

		return (bool) preg_match( '#/(19|20)\d{2}(/(0?[1-9]|1[0-2])(/(0?[1-9]|[12]\d|3[01]))?)?$#', $key );
	}

	/**
	 * Archive URL of a post format that is in use, '' when the theme does
	 * not support post formats or no post has one.
	 *
	 * @return string
	 */
	private function used_post_format_archive() {
		if ( ! current_theme_supports( 'post-formats' ) || ! taxonomy_exists( 'post_format' ) ) {
			return '';
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'post_format',
				'hide_empty' => true,
				'number'     => 1,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);

		if ( is_wp_error( $terms ) || empty( $terms ) || ! is_object( $terms[0] ) ) {
			return '';
		}

		$link = get_term_link( $terms[0] );

		return ( is_string( $link ) && '' !== $link ) ? $link : '';
	}

	/**
	 * Name of an active SEO plugin whose setting switches author archives
	 * off (they then redirect), or ''.
	 *
	 * @return string
	 */
	private static function seo_plugin_disables_author_archives() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			$yoast = get_option( 'wpseo_titles', array() );

			if ( is_array( $yoast ) && ! empty( $yoast['disable-author'] ) ) {
				return 'Yoast SEO';
			}
		}

		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			$rank_math = get_option( 'rank-math-options-titles', array() );

			if ( is_array( $rank_math ) && isset( $rank_math['disable_author_archives'] ) && 'on' === $rank_math['disable_author_archives'] ) {
				return 'Rank Math';
			}
		}

		if ( defined( 'SEOPRESS_VERSION' ) ) {
			$seopress = get_option( 'seopress_titles_option_name', array() );

			if ( is_array( $seopress ) && ! empty( $seopress['seopress_titles_archives_author_disable'] ) ) {
				return 'SEOPress';
			}
		}

		return '';
	}

	/**
	 * Single-author site whose author archive is indexable.
	 *
	 * @param int $user_id The only user with published posts.
	 * @return array Issues found (at most one).
	 */
	private function check_single_author_archive( $user_id ) {
		if ( '' !== self::seo_plugin_disables_author_archives() ) {
			return array();
		}

		$url = get_author_posts_url( (int) $user_id );

		if ( ! is_string( $url ) || '' === $url || 'indexable' !== $this->probe_indexable( $url ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'author_archive_duplicate',
				$url,
				array(
					'author_id'  => (int) $user_id,
					'post_count' => (int) count_user_posts( (int) $user_id, 'post', true ),
				)
			),
		);
	}

	/**
	 * Record the size of one fetched sitemap document when it is over the
	 * protocol limits (50,000 entries or 50 MB uncompressed).
	 *
	 * Uses only the request that was made anyway. A document is read up to
	 * 1 MB, so the limits are judged from Content-Length (uncompressed
	 * responses only; a compressed length is a lower bound) and from the
	 * entry density of the part that was read.
	 *
	 * @param array $result   Collection (by reference); fills 'oversized'.
	 * @param array $document fetch_sitemap_document() result.
	 * @return void
	 */
	private function note_sitemap_size( &$result, $document ) {
		if ( empty( $document['body'] ) ) {
			return;
		}

		$body    = $document['body'];
		$read    = strlen( $body );
		$is_idx  = false !== strpos( $body, '<sitemapindex' );
		$entries = (int) preg_match_all( $is_idx ? '#<sitemap[\s>]#i' : '#<url[\s>]#i', $body );
		$length  = isset( $document['content_length'] ) ? (int) $document['content_length'] : 0;
		$encoded = ! empty( $document['encoded'] );
		$limit   = 50 * 1024 * 1024;

		$size_known  = $document['truncated'] ? ( $length > 0 ? $length : 0 ) : $read;
		$count_known = $entries;
		$estimated   = false;

		if ( $document['truncated'] && $length > $read && ! $encoded && $read > 0 ) {
			$count_known = (int) round( $entries * ( $length / $read ) );
			$estimated   = true;
		}

		$too_big  = $size_known > $limit;
		$too_many = $count_known > 50000;

		if ( ! $too_big && ! $too_many ) {
			return;
		}

		$result['oversized'][] = array(
			'url'       => $document['url'],
			'size_mb'   => $size_known > 0 ? round( $size_known / 1048576, 1 ) : null,
			'entries'   => $count_known,
			'estimated' => $estimated,
			'encoded'   => $encoded,
		);
	}

	/**
	 * The sitemap_too_large issue from a sitemap analysis.
	 *
	 * @param array $analysis analyze_sitemap() result.
	 * @return array Issues found.
	 */
	private function build_sitemap_size_issue( $analysis ) {
		if ( empty( $analysis['oversized'] ) || ! is_array( $analysis['oversized'] ) ) {
			return array();
		}

		$items     = array();
		$estimated = false;

		foreach ( array_slice( $analysis['oversized'], 0, 20 ) as $doc ) {
			$parts = array();

			if ( ! empty( $doc['entries'] ) ) {
				/* translators: %s: number of URLs */
				$parts[] = sprintf( __( '%s URLs', 'technical-site-auditor' ), ( ! empty( $doc['estimated'] ) ? '~' : '' ) . number_format_i18n( (int) $doc['entries'] ) );
			}

			if ( ! empty( $doc['size_mb'] ) ) {
				/* translators: %s: size in MB */
				$parts[] = sprintf( empty( $doc['encoded'] ) ? __( '%s MB', 'technical-site-auditor' ) : __( 'at least %s MB', 'technical-site-auditor' ), number_format_i18n( (float) $doc['size_mb'], 1 ) );
			}

			$estimated = $estimated || ! empty( $doc['estimated'] );
			$items[]   = array(
				'label' => $doc['url'] . ( $parts ? ' - ' . implode( ', ', $parts ) : '' ),
				'url'   => $doc['url'],
			);
		}

		$details = array(
			'count' => count( $analysis['oversized'] ),
			'items' => $items,
		);

		if ( $estimated ) {
			$details['note'] = __( 'Only the first 1 MB of each sitemap file is read; the number of URLs marked ~ is estimated from that part and the file size the server reports.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'sitemap_too_large', isset( $analysis['sitemap'] ) ? $analysis['sitemap'] : home_url( '/' ), $details ) );
	}

	/**
	 * Clear cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$robots_txt     = null;
		self::$robots_fetched = false;
		self::$sitemap_cache  = array();
		self::$nav_urls       = null;
	}
}
