<?php
/**
 * Issue Details class.
 *
 * Provides detailed explanations, impact descriptions, and fix instructions
 * for all issue types detected by the plugin.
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
	 * @return array Array with 'why', 'impact', 'how_to_fix', 'learn_more'.
	 */
	public static function get( $issue_type ) {
		$details = self::get_all_details();

		if ( isset( $details[ $issue_type ] ) ) {
			return $details[ $issue_type ];
		}

		// Return generic details if specific not found.
		return array(
			'why'        => __( 'This issue may affect your site\'s performance, SEO, or user experience.', 'technical-site-auditor' ),
			'impact'     => __( 'Fixing this issue can improve your site\'s overall health.', 'technical-site-auditor' ),
			'how_to_fix' => __( 'Review the issue and follow the recommended fix type.', 'technical-site-auditor' ),
			'learn_more' => '',
		);
	}

	/**
	 * Get all issue details.
	 *
	 * @return array Associative array of issue_type => details.
	 */
	private static function get_all_details() {
		return array(
			// =================================================================
			// Performance Issues
			// =================================================================
			'missing_preconnect' => array(
				'why'        => __( 'Your site loads resources from external domains (like Google Fonts, CDNs, or analytics). Without preconnect hints, the browser must complete a full DNS lookup, TCP handshake, and TLS negotiation for each domain before downloading resources.', 'technical-site-auditor' ),
				'impact'     => __( 'Adding preconnect can reduce load time by 100-500ms per external domain. This is especially important for render-blocking resources like fonts. Google considers page speed a ranking factor.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add preconnect link tags in your theme\'s header or use a performance plugin. Example: <link rel="preconnect" href="https://fonts.googleapis.com" crossorigin>', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-rel-preconnect/',
			),

			'large_image' => array(
				'why'        => __( 'Large image files significantly slow down page loading. Images often account for 50-80% of a page\'s total weight.', 'technical-site-auditor' ),
				'impact'     => __( 'Optimizing images can reduce page load time by several seconds, improve Core Web Vitals (LCP), reduce bandwidth costs, and improve mobile user experience. Google uses page speed as a ranking factor.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Compress images using tools like TinyPNG, ShortPixel, or Imagify. Use WebP format where possible. Resize images to the maximum display size needed.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-optimized-images/',
			),

			'missing_lazy_load' => array(
				'why'        => __( 'Without lazy loading, all images load immediately when the page opens, even those far below the visible area. This wastes bandwidth and slows initial page rendering.', 'technical-site-auditor' ),
				'impact'     => __( 'Lazy loading defers off-screen images until users scroll near them. This can significantly improve initial page load time and Core Web Vitals (LCP), especially on image-heavy pages.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'WordPress 5.5+ includes native lazy loading. Ensure images have loading="lazy" attribute. Most modern themes and page builders support this automatically.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lazy-loading-images/',
			),

			'render_blocking_css' => array(
				'why'        => __( 'CSS files in the document head block page rendering until they\'re fully downloaded and parsed. Too many CSS files or large stylesheets delay the first paint.', 'technical-site-auditor' ),
				'impact'     => __( 'Reducing render-blocking CSS improves First Contentful Paint (FCP) and Largest Contentful Paint (LCP). Users see content faster, reducing bounce rate.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a caching plugin (WP Rocket, LiteSpeed Cache, Autoptimize) with "Generate Critical CSS" and "Load CSS Deferred" options. CSS optimization requires careful testing as inline critical CSS varies per page.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/render-blocking-resources/',
			),

			'render_blocking_js' => array(
				'why'        => __( 'JavaScript files block HTML parsing and rendering while they download and execute. This delays when users can see and interact with your page.', 'technical-site-auditor' ),
				'impact'     => __( 'Deferring or async-loading JavaScript improves Time to Interactive (TTI) and reduces Total Blocking Time. Users can interact with your site sooner.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use the Auto-Fix button to add defer attributes to scripts automatically. jQuery is excluded to prevent compatibility issues. If problems occur, you can revert the change.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/render-blocking-resources/',
			),

			// =================================================================
			// SEO Issues
			// =================================================================
			'missing_meta_description' => array(
				'why'        => __( 'The meta description is the snippet shown in search results below your page title. Without it, search engines generate their own (often poorly chosen) excerpt.', 'technical-site-auditor' ),
				'impact'     => __( 'A compelling meta description improves click-through rates from search results. While not a direct ranking factor, higher CTR signals to Google that your page is relevant.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add a unique, compelling meta description (120-160 characters) for each page using your SEO plugin (Yoast, Rank Math, etc.) or theme settings.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'thin_content' => array(
				'why'        => __( 'Pages with very little text content provide limited value to users and search engines. Google\'s algorithms may consider them low-quality.', 'technical-site-auditor' ),
				'impact'     => __( 'Thin content pages rarely rank well and can negatively affect your site\'s overall quality score. They may be filtered out of search results entirely.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Expand the content with valuable, relevant information. Aim for at least 300 words on informational pages. Consider consolidating similar thin pages.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content',
			),

			'duplicate_title' => array(
				'why'        => __( 'Multiple pages with identical titles confuse search engines about which page to rank. They also provide a poor user experience in search results.', 'technical-site-auditor' ),
				'impact'     => __( 'Duplicate titles can cause keyword cannibalization where your pages compete against each other. This dilutes ranking potential and reduces click-through rates.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Create unique, descriptive titles for each page. Include relevant keywords naturally. Use your SEO plugin to customize titles.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'missing_alt_text' => array(
				'why'        => __( 'Alt text describes images for visually impaired users using screen readers and helps search engines understand image content.', 'technical-site-auditor' ),
				'impact'     => __( 'Missing alt text hurts accessibility (potential legal issues), reduces image SEO, and misses opportunities to rank in Google Image search.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add descriptive alt text to all meaningful images. Describe what the image shows concisely. Decorative images can use empty alt="" attribute.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/image-alt/',
			),

			// =================================================================
			// Security Issues
			// =================================================================
			'xmlrpc_enabled' => array(
				'why'        => __( 'XML-RPC is a legacy API that allows remote applications to interact with WordPress. It\'s frequently exploited for brute force attacks and DDoS amplification.', 'technical-site-auditor' ),
				'impact'     => __( 'Attackers can attempt thousands of password combinations in a single XML-RPC request, bypassing login rate limiting. It\'s also used for pingback DDoS attacks.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Disable XML-RPC unless you specifically need it (Jetpack, mobile apps). Use a security plugin or add code to block access.', 'technical-site-auditor' ),
				'learn_more' => 'https://kinsta.com/blog/xmlrpc-php/',
			),

			'missing_security_headers' => array(
				'why'        => __( 'HTTP security headers instruct browsers to enable built-in security features. Without them, your site is more vulnerable to XSS, clickjacking, and other attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'Missing headers leave your site and users exposed to attacks that could steal data, hijack sessions, or damage your reputation.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add security headers via your hosting panel, .htaccess file, or a security plugin. Key headers: X-Content-Type-Options, X-Frame-Options, Content-Security-Policy.', 'technical-site-auditor' ),
				'learn_more' => 'https://owasp.org/www-project-secure-headers/',
			),

			'mixed_content' => array(
				'why'        => __( 'Mixed content occurs when a secure (HTTPS) page loads resources over insecure (HTTP) connections. Browsers block or warn about this content.', 'technical-site-auditor' ),
				'impact'     => __( 'Mixed content breaks the security of HTTPS, triggers browser warnings, may prevent resources from loading, and hurts SEO rankings.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update all resource URLs to use HTTPS. Check images, scripts, stylesheets, and iframes. Use a plugin like Better Search Replace to fix database URLs.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/what-is-mixed-content/',
			),

			'file_editing_enabled' => array(
				'why'        => __( 'WordPress allows editing theme and plugin files directly from the admin dashboard. If an attacker gains admin access, they can inject malicious code.', 'technical-site-auditor' ),
				'impact'     => __( 'An attacker with admin access could insert backdoors, redirect users to malicious sites, steal data, or completely take over your server.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add define(\'DISALLOW_FILE_EDIT\', true); to your wp-config.php file. This removes the file editor from the admin dashboard.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			// =================================================================
			// Database Issues
			// =================================================================
			'high_autoload' => array(
				'why'        => __( 'Autoloaded options are loaded into memory on every WordPress page load. Too much autoloaded data slows down every request.', 'technical-site-auditor' ),
				'impact'     => __( 'High autoload values can add hundreds of milliseconds to every page load. This affects both admin and frontend performance, reducing user experience and SEO rankings.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Review autoloaded options and set large or unused options to autoload=no. Remove leftover data from deactivated plugins. Consider using a database optimization plugin.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/get_option/',
			),

			'excessive_revisions' => array(
				'why'        => __( 'WordPress saves a revision every time you save a post. Over time, this can bloat your database with thousands of unnecessary rows.', 'technical-site-auditor' ),
				'impact'     => __( 'Excessive revisions increase database size, slow down queries, and make backups larger. This affects admin performance, especially on the post editor.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Delete old revisions using a plugin like WP-Optimize or WP-Sweep. Limit future revisions by adding define(\'WP_POST_REVISIONS\', 5); to wp-config.php.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/revisions/',
			),

			'expired_transients' => array(
				'why'        => __( 'Transients are temporary cached data with expiration times. WordPress should clean them up automatically, but expired transients often accumulate.', 'technical-site-auditor' ),
				'impact'     => __( 'Expired transients waste database space and can slightly slow down option queries. While not critical, cleaning them improves database hygiene.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a database optimization plugin to clean expired transients, or run a cleanup query manually.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/apis/transients/',
			),

			// =================================================================
			// Link Issues
			// =================================================================
			'broken_link' => array(
				'why'        => __( 'Broken links (404 errors) provide a poor user experience and signal to search engines that your site may be poorly maintained.', 'technical-site-auditor' ),
				'impact'     => __( 'Broken links frustrate users, increase bounce rate, waste crawl budget, and can negatively impact SEO rankings.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update or remove the broken link. If the target page moved, update to the new URL. Consider setting up redirects for commonly linked broken URLs.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'redirect_chain' => array(
				'why'        => __( 'A redirect chain occurs when one redirect leads to another (A→B→C). Each redirect adds latency and may lose link equity.', 'technical-site-auditor' ),
				'impact'     => __( 'Redirect chains slow page loads (each hop adds 50-100ms+), may cause search engines to give up crawling, and dilute link equity passed between pages.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update redirects to point directly to the final destination. Change A→B→C to A→C. Review your redirect rules regularly.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'missing_noopener' => array(
				'why'        => __( 'Links with target="_blank" without rel="noopener" allow the opened page to access your page via window.opener and potentially redirect it.', 'technical-site-auditor' ),
				'impact'     => __( 'This is a security vulnerability (tabnabbing) and can also cause performance issues as the new page runs in the same process as yours.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add rel="noopener" or rel="noopener noreferrer" to all links with target="_blank". Modern WordPress automatically adds this to editor links.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/external-anchors-use-rel-noopener/',
			),

			// =================================================================
			// Schema/Structured Data Issues
			// =================================================================
			'missing_schema' => array(
				'why'        => __( 'Schema markup (structured data) helps search engines understand your content type and can enable rich results like star ratings, FAQ accordions, and more.', 'technical-site-auditor' ),
				'impact'     => __( 'Without schema, you miss opportunities for enhanced search listings that attract more clicks. Competitors with rich results get more visibility.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add relevant schema markup using your SEO plugin, a dedicated schema plugin, or manually in your theme. Common types: Article, Product, FAQ, LocalBusiness, Organization.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/intro-structured-data',
			),

			'invalid_schema' => array(
				'why'        => __( 'Your schema markup has errors or is missing required properties. Search engines may ignore invalid structured data.', 'technical-site-auditor' ),
				'impact'     => __( 'Invalid schema won\'t generate rich results and may trigger warnings in Google Search Console. Your competitors with valid schema get the visibility instead.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Test your pages with Google\'s Rich Results Test. Fix missing required properties and correct any formatting errors.', 'technical-site-auditor' ),
				'learn_more' => 'https://search.google.com/test/rich-results',
			),

			// =================================================================
			// Server/Hosting Issues
			// =================================================================
			'missing_gzip' => array(
				'why'        => __( 'GZIP compression reduces the size of text-based files (HTML, CSS, JS) sent from server to browser, typically by 70-90%.', 'technical-site-auditor' ),
				'impact'     => __( 'Without GZIP, pages load slower due to larger file transfers. This wastes bandwidth and hurts user experience, especially on slow connections.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable GZIP in your hosting panel, add rules to .htaccess (Apache), or configure nginx. Most managed hosting enables this by default.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-text-compression/',
			),

			'php_version_outdated' => array(
				'why'        => __( 'Older PHP versions lack security patches and performance improvements. PHP 7.4 is end-of-life; PHP 8.x offers significant speed improvements.', 'technical-site-auditor' ),
				'impact'     => __( 'Outdated PHP is a security risk (no patches), runs slower, and may not support modern WordPress features. PHP 8.x can be 2-3x faster than PHP 7.x.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update PHP version in your hosting control panel. Test your site on staging first to ensure plugin compatibility.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/supported-versions.php',
			),

			'missing_ssl' => array(
				'why'        => __( 'SSL/HTTPS encrypts data between visitors and your server. Google requires HTTPS for safe browsing and marks HTTP sites as "Not Secure".', 'technical-site-auditor' ),
				'impact'     => __( 'Without HTTPS: browser warnings scare away visitors, form data is vulnerable to interception, SEO rankings suffer, and some features (geolocation, etc.) won\'t work.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Install an SSL certificate through your hosting provider (often free via Let\'s Encrypt). Update WordPress URLs to HTTPS and set up redirects.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/why-https-matters/',
			),

			// =================================================================
			// Robots & Indexing Issues
			// =================================================================
			'robots_txt_blocking' => array(
				'why'        => __( 'Your robots.txt file contains rules that may prevent search engines from crawling important content. This includes blocking entire directories, CSS/JS files, or content paths.', 'technical-site-auditor' ),
				'impact'     => __( 'Blocked content won\'t be indexed by Google. Blocking CSS/JS prevents Googlebot from rendering your pages correctly, which can hurt rankings. Overly broad rules can accidentally block your entire site.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Review your robots.txt file. Safe to block: /wp-admin/, /readme.html, /license.txt. Avoid blocking: /, /wp-content/, /wp-includes/, CSS/JS files.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots/intro',
			),

			'robots_txt_syntax' => array(
				'why'        => __( 'Your robots.txt contains invalid syntax that search engines may not understand correctly. This could cause unintended crawling behavior.', 'technical-site-auditor' ),
				'impact'     => __( 'Invalid syntax may be ignored or misinterpreted by search engine crawlers. This could either block content you want indexed or fail to block content you wanted hidden.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit robots.txt to use only valid directives: User-agent, Disallow, Allow, Sitemap, Crawl-delay. Each directive should be on its own line.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/robots/create-robots-txt',
			),

			'noindex_important' => array(
				'why'        => __( 'An important page (like your homepage, posts, or products) has a noindex directive telling search engines not to include it in search results.', 'technical-site-auditor' ),
				'impact'     => __( 'The page will be completely invisible in Google search. This is critical for business pages, as organic search traffic is typically 50-70% of website traffic.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check Settings → Reading to ensure "Discourage search engines" is unchecked. In your SEO plugin, verify the page is set to "Index". Check for noindex in theme code.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/block-indexing',
			),

			'missing_canonical' => array(
				'why'        => __( 'Canonical tags tell search engines which URL is the "official" version of a page. Without it, duplicate content from URL variations (www vs non-www, trailing slashes, query parameters) can confuse search engines.', 'technical-site-auditor' ),
				'impact'     => __( 'Without canonical tags, link equity may be split between duplicate URLs, and Google may index the wrong version of your page.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Your SEO plugin should add canonical tags automatically. Check that it\'s enabled in your SEO plugin settings.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'canonical_mismatch' => array(
				'why'        => __( 'The canonical URL points to a different page than the current URL. This tells search engines to credit a different page instead of this one.', 'technical-site-auditor' ),
				'impact'     => __( 'If intentional (like pagination), this is fine. If accidental, this page won\'t rank because Google will prefer the canonical URL.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Verify the canonical is intentional. If not, edit the page in your SEO plugin and correct or clear the canonical URL field.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			'missing_sitemap' => array(
				'why'        => __( 'An XML sitemap helps search engines discover all your important pages. Without it, crawlers must find pages through links, which may miss some content.', 'technical-site-auditor' ),
				'impact'     => __( 'Pages may be discovered more slowly or not at all. Large sites especially benefit from sitemaps for efficient crawling.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable XML sitemap in your SEO plugin (Yoast, Rank Math, etc.) or use the built-in WordPress sitemap at /wp-sitemap.xml.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview',
			),

			'empty_category_indexed' => array(
				'why'        => __( 'This category or tag archive has no posts but is being indexed by search engines. Empty archives are considered thin content with no value.', 'technical-site-auditor' ),
				'impact'     => __( 'Thin content pages can negatively affect your site\'s overall quality score. Google may see your site as low-quality if many pages have little content.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Either add posts to this category, delete it if unused, or set empty taxonomies to noindex in your SEO plugin settings.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/creating-helpful-content',
			),

			'attachment_indexed' => array(
				'why'        => __( 'WordPress creates a separate "attachment page" for each uploaded image. These pages contain only the image and are considered thin content.', 'technical-site-auditor' ),
				'impact'     => __( 'Thousands of thin attachment pages dilute your site quality. Users searching for your content may land on useless image pages instead.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'In your SEO plugin, enable "Redirect attachment URLs to the parent post" or set attachment pages to noindex.', 'technical-site-auditor' ),
				'learn_more' => 'https://yoast.com/help/attachment-pages/',
			),

			// =================================================================
			// Content Issues
			// =================================================================
			'missing_h1' => array(
				'why'        => __( 'The H1 tag is the main heading of a page and signals to search engines what the page is about. Every page should have exactly one H1.', 'technical-site-auditor' ),
				'impact'     => __( 'Without an H1, search engines have less clarity about your page topic. This can affect both rankings and how your page appears in search results.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add an H1 heading to your content. Most themes use the page/post title as H1 automatically. Check your theme settings.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'multiple_h1' => array(
				'why'        => __( 'While HTML5 technically allows multiple H1s, SEO best practice recommends one H1 per page to clearly signal the main topic.', 'technical-site-auditor' ),
				'impact'     => __( 'Multiple H1s can confuse search engines about which topic is most important. It may dilute the keyword focus of your page.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Keep only one H1 per page. Change additional H1 tags to H2 or other appropriate heading levels.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			// =================================================================
			// Additional Content Issues
			// =================================================================
			'empty_h1' => array(
				'why'        => __( 'An empty H1 heading provides no context to search engines or users about your page content.', 'technical-site-auditor' ),
				'impact'     => __( 'Search engines cannot understand what your page is about, significantly hurting your SEO and accessibility.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add descriptive text content to your H1 heading that clearly describes the page topic.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'image_only_h1' => array(
				'why'        => __( 'An H1 containing only an image provides limited context for search engines. The alt text may not be weighted as heavily as actual text content.', 'technical-site-auditor' ),
				'impact'     => __( 'Search engines may not properly understand your page\'s main topic, reducing SEO effectiveness.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add text content alongside or instead of the image in your H1, or ensure the image has a descriptive alt attribute.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'heading_skip' => array(
				'why'        => __( 'Heading levels (H1-H6) should follow a logical hierarchy. Skipping levels (e.g., H1 to H3) creates accessibility issues for screen readers.', 'technical-site-auditor' ),
				'impact'     => __( 'Screen reader users rely on headings to navigate. Skipped levels create confusion and can affect accessibility compliance.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Restructure headings to follow proper hierarchy: H1 → H2 → H3, etc. Don\'t skip levels.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/page-structure/headings/',
			),

			'duplicate_headings' => array(
				'why'        => __( 'Multiple identical headings on a page can indicate repetitive or poorly structured content.', 'technical-site-auditor' ),
				'impact'     => __( 'Duplicate headings may confuse both users and search engines about content structure. It can also indicate thin or duplicate content issues.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Review and differentiate duplicate headings. Each heading should be unique and descriptive of its section.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#use-heading-tags',
			),

			'long_paragraphs' => array(
				'why'        => __( 'Very long paragraphs are difficult to read, especially on mobile devices. They reduce readability and user engagement.', 'technical-site-auditor' ),
				'impact'     => __( 'Poor readability increases bounce rate and reduces time on page. Users may leave without reading important content.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Break long paragraphs into shorter ones (3-5 sentences). Use subheadings, bullet points, and white space to improve readability.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.nngroup.com/articles/how-users-read-on-the-web/',
			),

			'high_link_density' => array(
				'why'        => __( 'Pages with excessive links can be seen as low-quality or spammy by search engines.', 'technical-site-auditor' ),
				'impact'     => __( 'High link density dilutes page value and may trigger spam filters. Each link passes less value when there are many.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Reduce the number of links to only essential ones. Consider moving some to a separate resource page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/essentials/spam-policies',
			),

			// =================================================================
			// Meta Tag Issues
			// =================================================================
			'missing_title' => array(
				'why'        => __( 'The title tag is one of the most important SEO elements. It\'s the clickable headline shown in search results.', 'technical-site-auditor' ),
				'impact'     => __( 'Without a title, Google will generate one from your content, often poorly. This drastically reduces click-through rates.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add a unique, descriptive title tag using your SEO plugin. Include your primary keyword and keep it under 60 characters.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'title_too_short' => array(
				'why'        => __( 'Very short titles don\'t provide enough context about your page content and miss keyword opportunities.', 'technical-site-auditor' ),
				'impact'     => __( 'Short titles may not be compelling enough to generate clicks. You\'re missing valuable SEO real estate.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Expand your title to 30-60 characters. Include your primary keyword and make it descriptive and compelling.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'title_too_long' => array(
				'why'        => __( 'Titles over 60 characters are typically truncated in search results, cutting off important information.', 'technical-site-auditor' ),
				'impact'     => __( 'Truncated titles look unprofessional and may cut off key information or calls to action.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Shorten your title to under 60 characters while keeping it descriptive and including your primary keyword.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/title-link',
			),

			'missing_meta_desc' => array(
				'why'        => __( 'The meta description appears in search results below your title. Without one, Google generates a snippet from your content.', 'technical-site-auditor' ),
				'impact'     => __( 'Auto-generated snippets are often poor quality. A well-crafted meta description improves click-through rates.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Write a compelling meta description (120-160 characters) summarizing the page and including a call to action.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'meta_desc_too_short' => array(
				'why'        => __( 'Very short meta descriptions don\'t make full use of the available space to convince users to click.', 'technical-site-auditor' ),
				'impact'     => __( 'You\'re missing an opportunity to provide more context and convince searchers to visit your page.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Expand your meta description to 120-160 characters with a compelling summary and call to action.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'meta_desc_too_long' => array(
				'why'        => __( 'Meta descriptions over 160 characters are typically truncated in search results.', 'technical-site-auditor' ),
				'impact'     => __( 'Your carefully crafted message may be cut off mid-sentence, reducing effectiveness.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Shorten to 120-160 characters, front-loading the most important information.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/snippet',
			),

			'missing_viewport' => array(
				'why'        => __( 'The viewport meta tag tells browsers how to scale the page on mobile devices. Without it, mobile users see a tiny desktop version.', 'technical-site-auditor' ),
				'impact'     => __( 'Your site will be unusable on mobile devices. This is a critical mobile SEO and usability issue.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add viewport meta tag in your theme header: <meta name="viewport" content="width=device-width, initial-scale=1">', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/responsive-web-design-basics/#viewport',
			),

			'missing_favicon' => array(
				'why'        => __( 'A favicon is the small icon shown in browser tabs and bookmarks. Missing favicons look unprofessional.', 'technical-site-auditor' ),
				'impact'     => __( 'Without a favicon, your site looks incomplete. It also causes 404 errors in server logs.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add a favicon in WordPress: Appearance → Customize → Site Identity → Site Icon.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lighthouse-pwa/#installable',
			),

			'missing_og_tags' => array(
				'why'        => __( 'Open Graph tags control how your page appears when shared on Facebook, LinkedIn, and other social platforms.', 'technical-site-auditor' ),
				'impact'     => __( 'Without OG tags, social platforms generate poor previews that may not include your best image or description.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable Open Graph in your SEO plugin (Yoast, Rank Math). Set og:title, og:description, and og:image.', 'technical-site-auditor' ),
				'learn_more' => 'https://ogp.me/',
			),

			'missing_og_image' => array(
				'why'        => __( 'The og:image tag specifies which image appears when your page is shared on social media.', 'technical-site-auditor' ),
				'impact'     => __( 'Posts without images get significantly less engagement. Social platforms may pick a random image.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Set a featured image for the page, or specify og:image in your SEO plugin. Recommended size: 1200x630 pixels.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.facebook.com/docs/sharing/best-practices#images',
			),

			'missing_language_meta' => array(
				'why'        => __( 'The language declaration helps browsers and search engines understand what language your content is in.', 'technical-site-auditor' ),
				'impact'     => __( 'Without it, search engines may incorrectly classify your content language, affecting rankings in language-specific searches.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Ensure the HTML lang attribute is set. WordPress should do this automatically based on Settings → General → Site Language.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/International/questions/qa-html-language-declarations',
			),

			'missing_twitter_card' => array(
				'why'        => __( 'Twitter Card meta tags control how your content appears when shared on Twitter.', 'technical-site-auditor' ),
				'impact'     => __( 'Without Twitter Cards, your tweets with links show basic text only, missing the opportunity for rich media cards.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable Twitter Cards in your SEO plugin. Set twitter:card, twitter:title, and twitter:image.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.twitter.com/en/docs/twitter-for-websites/cards/overview/abouts-cards',
			),

			'missing_twitter_title' => array(
				'why'        => __( 'The twitter:title tag specifies the title shown in Twitter Cards.', 'technical-site-auditor' ),
				'impact'     => __( 'Without it, Twitter falls back to og:title or the page title, which may not be optimized for Twitter.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Set twitter:title in your SEO plugin, or ensure og:title is set as a fallback.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.twitter.com/en/docs/twitter-for-websites/cards/guides/getting-started',
			),

			'missing_twitter_image' => array(
				'why'        => __( 'The twitter:image tag specifies the image shown in Twitter Cards.', 'technical-site-auditor' ),
				'impact'     => __( 'Tweets with images get much higher engagement. Missing images means missing opportunities.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Set twitter:image in your SEO plugin, or ensure og:image is set. Minimum 300x157 pixels.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.twitter.com/en/docs/twitter-for-websites/cards/overview/summary-card-with-large-image',
			),

			// =================================================================
			// Image Issues
			// =================================================================
			'missing_alt' => array(
				'why'        => __( 'Images without alt text are invisible to screen readers and search engines cannot understand their content.', 'technical-site-auditor' ),
				'impact'     => __( 'Missing alt text hurts accessibility and SEO. You miss Google Image search traffic and may face accessibility compliance issues.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Media Library, edit each image, and add descriptive alt text explaining what the image shows.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/image-alt/',
			),

			'alt_is_filename' => array(
				'why'        => __( 'Alt text like "IMG_12345.jpg" or "photo-1.png" provides no useful information about the image content.', 'technical-site-auditor' ),
				'impact'     => __( 'Filename-style alt text doesn\'t help screen readers or SEO. It\'s almost as bad as no alt text at all.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Replace filename alt text with descriptive text explaining what the image shows.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/image-alt/',
			),

			'alt_too_long' => array(
				'why'        => __( 'Alt text over 125 characters may be cut off by screen readers and can be overwhelming for users.', 'technical-site-auditor' ),
				'impact'     => __( 'Overly long alt text reduces accessibility. Keep it concise and descriptive.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Shorten alt text to under 125 characters while keeping it descriptive. For complex images, use aria-describedby.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/',
			),

			'missing_dimensions' => array(
				'why'        => __( 'Images without explicit width/height attributes cause layout shift (CLS) as the browser doesn\'t know how much space to reserve.', 'technical-site-auditor' ),
				'impact'     => __( 'Layout shift hurts Core Web Vitals (CLS) and provides a poor user experience as content jumps around.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add width and height attributes to img tags, or use CSS aspect-ratio. WordPress usually handles this automatically.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/cls/',
			),

			'missing_lazy_loading' => array(
				'why'        => __( 'Images below the fold should load lazily to improve initial page load time.', 'technical-site-auditor' ),
				'impact'     => __( 'Loading all images immediately wastes bandwidth and slows down initial render, especially on image-heavy pages.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'WordPress 5.5+ adds loading="lazy" automatically. Check your theme isn\'t removing it.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lazy-loading-images/',
			),

			'missing_srcset' => array(
				'why'        => __( 'Large images should have srcset to serve appropriately-sized versions on different devices.', 'technical-site-auditor' ),
				'impact'     => __( 'Without srcset, mobile users download unnecessarily large images, wasting bandwidth and slowing load times.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use WordPress\'s built-in responsive images (srcset is added automatically). If missing, regenerate thumbnails.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/serve-responsive-images/',
			),

			// =================================================================
			// Link Issues
			// =================================================================
			'broken_internal_link' => array(
				'why'        => __( 'Internal links pointing to 404 pages waste crawl budget and create a poor user experience.', 'technical-site-auditor' ),
				'impact'     => __( 'Broken links frustrate users and waste link equity that could boost other pages.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit the page containing the broken link. Update to the correct URL or remove the link.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'link_via_redirect' => array(
				'why'        => __( 'Links pointing to URLs that redirect add an unnecessary hop, slowing down navigation.', 'technical-site-auditor' ),
				'impact'     => __( 'Each redirect adds latency. It also slightly dilutes link equity being passed to the target page.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update links to point directly to the final destination URL instead of the redirecting URL.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'click_here_anchor' => array(
				'why'        => __( 'Generic anchor text like "click here" or "read more" provides no context about the link destination.', 'technical-site-auditor' ),
				'impact'     => __( 'Poor anchor text hurts SEO and accessibility. Screen readers announce "click here" without context.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Replace generic text with descriptive anchor text that explains what the user will find.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#text',
			),

			'empty_anchor' => array(
				'why'        => __( 'Links without visible text or accessible name are invisible to screen readers.', 'technical-site-auditor' ),
				'impact'     => __( 'Critical accessibility issue. Screen reader users cannot understand or interact with these links.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add text content, aria-label, or ensure image links have alt text.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/link-purpose-in-context.html',
			),

			'orphan_page' => array(
				'why'        => __( 'Orphan pages have no internal links pointing to them, making them hard to discover.', 'technical-site-auditor' ),
				'impact'     => __( 'Search engines may not find or rank orphan pages well. Users can\'t discover them through navigation.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add internal links to this page from related content, category pages, or menus.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#internal-links',
			),

			// =================================================================
			// Schema Issues
			// =================================================================
			'missing_organization_schema' => array(
				'why'        => __( 'Organization schema helps Google understand your brand and can enable a Knowledge Panel.', 'technical-site-auditor' ),
				'impact'     => __( 'Without it, you miss the opportunity for brand-related rich results and a Knowledge Panel.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add Organization schema via your SEO plugin\'s settings or manually in JSON-LD format.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/organization',
			),

			'missing_breadcrumb_schema' => array(
				'why'        => __( 'BreadcrumbList schema enables breadcrumb-style navigation in search results.', 'technical-site-auditor' ),
				'impact'     => __( 'Breadcrumbs in search results improve click-through rates and help users understand your site structure.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable breadcrumbs in your SEO plugin (Yoast, Rank Math) or add BreadcrumbList schema manually.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			'schema_syntax_error' => array(
				'why'        => __( 'Invalid JSON in your schema markup prevents search engines from parsing it.', 'technical-site-auditor' ),
				'impact'     => __( 'Broken schema provides no benefit. You miss rich results opportunities entirely.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Validate your JSON-LD at schema.org or Google\'s Rich Results Test. Fix any syntax errors.', 'technical-site-auditor' ),
				'learn_more' => 'https://search.google.com/test/rich-results',
			),

			'schema_validation_error' => array(
				'why'        => __( 'Your schema is missing required properties that Google needs to generate rich results.', 'technical-site-auditor' ),
				'impact'     => __( 'Incomplete schema may not generate rich results. Google requires certain fields for each schema type.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use Google\'s Rich Results Test to identify missing fields. Add required properties.', 'technical-site-auditor' ),
				'learn_more' => 'https://search.google.com/test/rich-results',
			),

			'missing_article_schema' => array(
				'why'        => __( 'Article schema helps blog posts appear as rich results with author info and publish dates.', 'technical-site-auditor' ),
				'impact'     => __( 'Without it, your articles miss opportunities for enhanced visibility in Google News and Discover.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Your SEO plugin should add this automatically for posts. Check schema settings.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/article',
			),

			'missing_faq_schema' => array(
				'why'        => __( 'FAQ content without FAQPage schema misses the opportunity for rich FAQ dropdowns in search results.', 'technical-site-auditor' ),
				'impact'     => __( 'FAQ rich results take more space in search results and have higher click-through rates.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add FAQPage schema using a plugin like Yoast FAQ blocks or manually in JSON-LD format.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/faqpage',
			),

			'missing_local_business' => array(
				'why'        => __( 'Local business pages without LocalBusiness schema miss local SEO opportunities.', 'technical-site-auditor' ),
				'impact'     => __( 'LocalBusiness schema helps you appear in local pack results with address, hours, and reviews.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add LocalBusiness schema with your NAP (Name, Address, Phone) information.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/local-business',
			),

			'invalid_schema' => array(
				'why'        => __( 'Your schema markup has errors that prevent search engines from using it.', 'technical-site-auditor' ),
				'impact'     => __( 'Invalid schema won\'t generate rich results. You miss opportunities your competitors may have.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Test your pages with Google\'s Rich Results Test and fix all errors shown.', 'technical-site-auditor' ),
				'learn_more' => 'https://search.google.com/test/rich-results',
			),

			// =================================================================
			// Database Issues
			// =================================================================
			'myisam_tables' => array(
				'why'        => __( 'MyISAM is an older storage engine. InnoDB is faster, more reliable, and supports transactions.', 'technical-site-auditor' ),
				'impact'     => __( 'MyISAM tables can cause performance issues, data corruption, and don\'t support row-level locking.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Convert tables to InnoDB using phpMyAdmin or a database plugin. Back up first!', 'technical-site-auditor' ),
				'learn_more' => 'https://dev.mysql.com/doc/refman/8.0/en/innodb-storage-engine.html',
			),

			'large_autoload' => array(
				'why'        => __( 'Options with autoload=yes are loaded into memory on every WordPress page load.', 'technical-site-auditor' ),
				'impact'     => __( 'Excessive autoloaded data slows every page. Over 1MB significantly impacts performance.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a database optimization plugin to identify and disable autoload on large options.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/get_option/',
			),

			'orphaned_postmeta' => array(
				'why'        => __( 'Post meta entries without associated posts waste database space.', 'technical-site-auditor' ),
				'impact'     => __( 'Orphaned data accumulates over time, slowly degrading database performance.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use WP-Optimize or similar plugin to clean orphaned post meta safely.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/delete_post_meta/',
			),

			'orphaned_usermeta' => array(
				'why'        => __( 'User meta entries without associated users waste database space.', 'technical-site-auditor' ),
				'impact'     => __( 'Similar to orphaned postmeta, this is database bloat that can be safely cleaned.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a database optimization plugin to clean orphaned user meta.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/delete_user_meta/',
			),

			'excessive_spam' => array(
				'why'        => __( 'Spam comments in the database waste storage space and slow down comment queries.', 'technical-site-auditor' ),
				'impact'     => __( 'Large spam tables affect admin performance, especially on pages listing comments.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Comments → Spam and click "Empty Spam". Consider using Akismet for automatic cleanup.', 'technical-site-auditor' ),
				'learn_more' => 'https://akismet.com/',
			),

			'excessive_trash' => array(
				'why'        => __( 'Trashed posts remain in the database for 30 days by default, consuming space.', 'technical-site-auditor' ),
				'impact'     => __( 'While not critical, regularly cleaning trash keeps your database lean.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Posts → Trash and click "Empty Trash". Or use WP-Optimize to automate this.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_delete_post/',
			),

			'fragmented_tables' => array(
				'why'        => __( 'Database tables fragment over time as data is added, updated, and deleted.', 'technical-site-auditor' ),
				'impact'     => __( 'Fragmentation can slow down queries. Optimization reclaims wasted space.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use phpMyAdmin or a plugin like WP-Optimize to optimize database tables.', 'technical-site-auditor' ),
				'learn_more' => 'https://dev.mysql.com/doc/refman/8.0/en/optimize-table.html',
			),

			// =================================================================
			// Performance Issues
			// =================================================================
			'too_many_plugins' => array(
				'why'        => __( 'Each plugin adds code that runs on every request. Too many plugins increase load time and complexity.', 'technical-site-auditor' ),
				'impact'     => __( 'More plugins mean more database queries, more files to load, and more potential conflicts.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Review active plugins and deactivate/delete any you don\'t need. Consolidate where possible.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/plugin-basics/best-practices/',
			),

			'inactive_plugins' => array(
				'why'        => __( 'Inactive plugins still exist on your server and can be security vulnerabilities.', 'technical-site-auditor' ),
				'impact'     => __( 'Inactive plugins can be exploited if they have vulnerabilities, even when not active.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Delete any plugins you\'re not using. Go to Plugins → Inactive and click Delete.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'heartbeat_default' => array(
				'why'        => __( 'The Heartbeat API runs every 15-60 seconds, making AJAX requests to the server.', 'technical-site-auditor' ),
				'impact'     => __( 'On shared hosting or high-traffic sites, frequent heartbeats can cause load issues.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a plugin like Heartbeat Control to reduce frequency or disable on frontend.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/javascript/heartbeat-api/',
			),

			'jquery_migrate_loaded' => array(
				'why'        => __( 'jQuery Migrate is a compatibility layer for old jQuery code. Modern themes shouldn\'t need it.', 'technical-site-auditor' ),
				'impact'     => __( 'It\'s an extra ~10KB of JavaScript that adds to page weight.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Test your site without it. If nothing breaks, use a plugin to remove it.', 'technical-site-auditor' ),
				'learn_more' => 'https://jquery.com/upgrade-guide/3.0/',
			),

			'no_object_cache' => array(
				'why'        => __( 'Object caching stores database query results in memory (Redis/Memcached) for faster access.', 'technical-site-auditor' ),
				'impact'     => __( 'Without object caching, WordPress queries the database repeatedly for the same data.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Install Redis or Memcached on your server, then use a plugin like Redis Object Cache.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/classes/wp_object_cache/',
			),

			'wp_cron_on_request' => array(
				'why'        => __( 'By default, WP-Cron runs on page loads, adding latency to user requests.', 'technical-site-auditor' ),
				'impact'     => __( 'On high-traffic sites, page loads can be delayed. On low-traffic sites, cron may not run often enough.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Disable WP-Cron in wp-config.php and set up a real server cron job to call wp-cron.php.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/cron/',
			),

			'duplicate_functionality' => array(
				'why'        => __( 'Multiple plugins doing the same thing (e.g., two SEO plugins) cause conflicts and waste resources.', 'technical-site-auditor' ),
				'impact'     => __( 'Duplicate plugins can conflict, output duplicate code, and confuse settings.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Choose one plugin for each function and deactivate the others.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/plugin-basics/best-practices/',
			),

			'emoji_scripts_loaded' => array(
				'why'        => __( 'WordPress loads emoji detection scripts (~15KB) on every page. These scripts convert text emoticons to emoji images, but modern browsers handle this natively.', 'technical-site-auditor' ),
				'impact'     => __( 'Disabling emoji scripts saves approximately 15KB per page load and removes 2 HTTP requests. This improves page speed scores.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use the Auto-Fix button to disable emoji scripts. The change can be reverted if needed. Modern browsers will still display emojis correctly.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/reference/functions/wp_enqueue_emoji_styles/',
			),

			'oembed_enabled' => array(
				'why'        => __( 'oEmbed discovery allows other WordPress sites to embed your content as rich previews. This adds REST API endpoints and discovery links to your pages.', 'technical-site-auditor' ),
				'impact'     => __( 'If you don\'t need others to embed your posts, disabling oEmbed removes unnecessary code and API endpoints, slightly improving performance and reducing attack surface.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use the Auto-Fix button to disable oEmbed discovery. You can still embed content from other sites (YouTube, Twitter, etc.). Only the ability for others to embed YOUR content is disabled.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/javascript/oembed/',
			),

			'query_strings_on_static' => array(
				'why'        => __( 'WordPress adds ?ver= query strings to CSS and JS files for cache busting. However, some CDNs and proxies don\'t cache URLs with query strings.', 'technical-site-auditor' ),
				'impact'     => __( 'Removing query strings can improve caching with certain CDNs and proxy servers. This is a low-risk optimization that can be reverted.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use the Auto-Fix button to remove version query strings from local CSS/JS files. External resources keep their query strings. The change can be reverted if needed.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/http-cache/',
			),

			'iframe_not_lazy' => array(
				'why'        => __( 'Iframes (YouTube videos, maps, social embeds) load immediately even when they\'re below the visible area. This delays initial page rendering.', 'technical-site-auditor' ),
				'impact'     => __( 'Adding lazy loading to iframes defers their loading until users scroll near them. This improves initial page load time and Core Web Vitals.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use the Auto-Fix button to add loading="lazy" to iframes. All major browsers support this native feature. The change can be reverted if needed.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/iframe-lazy-loading/',
			),

			// =================================================================
			// System Health Issues
			// =================================================================
			'email_not_working' => array(
				'why'        => __( 'WordPress cannot send emails. This affects password resets, contact forms, WooCommerce order notifications, and all plugin emails.', 'technical-site-auditor' ),
				'impact'     => __( 'Users cannot reset passwords, you miss contact form submissions, and customers don\'t receive order confirmations. Critical for any site with user interaction.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Install an SMTP plugin like WP Mail SMTP, FluentSMTP, or Post SMTP. Configure it with your email provider (Gmail, SendGrid, Mailgun, Amazon SES, etc.). Test by sending a test email.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/email/',
			),

			'no_smtp_configured' => array(
				'why'        => __( 'Your site uses PHP mail() function instead of SMTP. PHP mail() often fails because it lacks proper authentication and many hosts block it.', 'technical-site-auditor' ),
				'impact'     => __( 'Emails may end up in spam folders or not be delivered at all. SMTP provides authentication, encryption, and delivery tracking.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Install WP Mail SMTP, FluentSMTP, or similar plugin. Configure with your email provider credentials. Free options: Gmail SMTP, Brevo (Sendinblue), Mailgun, SendGrid free tier.', 'technical-site-auditor' ),
				'learn_more' => 'https://wpmailsmtp.com/docs/how-to-set-up-wp-mail-smtp/',
			),

			'loopback_failed' => array(
				'why'        => __( 'Your site cannot make HTTP requests to itself (loopback). This is required for WP-Cron, REST API, plugin updates, and many core WordPress features.', 'technical-site-auditor' ),
				'impact'     => __( 'Scheduled tasks won\'t run, background updates fail, and some plugins (especially page builders and caching plugins) won\'t work correctly.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Common causes: firewall blocking requests, incorrect server configuration, SSL issues, or basic auth password protection. Contact your hosting provider if the issue persists.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/',
			),

			'rest_api_disabled' => array(
				'why'        => __( 'The WordPress REST API is disabled or blocked. Many WordPress features depend on it, including the block editor (Gutenberg), site health checks, and numerous plugins.', 'technical-site-auditor' ),
				'impact'     => __( 'The block editor may not work. Many modern plugins require REST API. Some integrations and headless WordPress setups will fail completely.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check if a security plugin is blocking the REST API. Review .htaccess rules. Ensure no code is using the "rest_authentication_errors" filter to block requests. Contact your host if server-level blocks exist.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/',
			),

			'php_modules_missing' => array(
				'why'        => __( 'Some PHP extensions recommended by WordPress are not installed. These extensions provide important functionality like image processing, encryption, and internationalization.', 'technical-site-auditor' ),
				'impact'     => __( 'Missing modules can cause features to fail silently or fall back to slower alternatives. For example, without Imagick, image processing is slower and supports fewer formats.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Contact your hosting provider to install the missing PHP modules. Most quality hosts can enable these via control panel or on request. Required: curl, dom, json, mbstring, openssl, xml, zip.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/before-install/requirements/',
			),

			'utf8mb4_not_supported' => array(
				'why'        => __( 'Your database doesn\'t support UTF8MB4 character encoding. UTF8MB4 is required for full Unicode support, including emojis and many non-Latin characters.', 'technical-site-auditor' ),
				'impact'     => __( 'Emojis and some special characters may not display correctly or cause database errors. Modern content often includes emojis from social media.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Upgrade MySQL to 5.5.3+ or MariaDB 5.5+. Then convert your database tables to utf8mb4. Many hosts can do this for you. Backup your database first!', 'technical-site-auditor' ),
				'learn_more' => 'https://make.wordpress.org/core/2015/04/02/the-utf8mb4-upgrade/',
			),

			'no_default_theme' => array(
				'why'        => __( 'No WordPress default theme (Twenty Twenty-Four, Twenty Twenty-Three, etc.) is installed. A default theme is essential for troubleshooting when your active theme has problems.', 'technical-site-auditor' ),
				'impact'     => __( 'If your theme causes errors, WordPress needs a fallback theme. Without one, troubleshooting is harder and recovery from theme errors requires FTP access.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Appearance → Themes → Add New and install the latest Twenty Twenty-* theme. You don\'t need to activate it, just have it installed as a fallback.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/getting-started/',
			),

			'wporg_not_reachable' => array(
				'why'        => __( 'Your site cannot connect to WordPress.org. This connection is required for checking updates, downloading plugins/themes, and verifying core file integrity.', 'technical-site-auditor' ),
				'impact'     => __( 'You won\'t receive notifications about security updates. Installing plugins and themes from the directory will fail. Your site may become vulnerable.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check firewall settings. Ensure cURL and OpenSSL are enabled. Contact your host if api.wordpress.org is blocked. Some corporate networks block this.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/apis/wordpress-org/',
			),

			'core_files_modified' => array(
				'why'        => __( 'One or more WordPress core files have been modified from their original state. This could indicate a hack, malware injection, or unauthorized changes.', 'technical-site-auditor' ),
				'impact'     => __( 'Modified core files could contain malicious code (backdoors, spam injectors, redirects). Even benign modifications will be overwritten on WordPress updates.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Compare files with originals using the file integrity check. If hacked: restore from backup, change passwords, scan for malware. For legitimate changes: move customizations to a plugin or child theme.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'cron_overdue' => array(
				'why'        => __( 'Scheduled WordPress tasks (WP-Cron) are significantly behind schedule. Tasks that should have run haven\'t executed on time.', 'technical-site-auditor' ),
				'impact'     => __( 'Scheduled posts won\'t publish on time. Backup plugins miss schedules. Email queues back up. Update checks are delayed.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'If using DISABLE_WP_CRON, ensure your server cron job is running. Check for plugins that might be blocking cron. On low-traffic sites, visit wp-cron.php manually or set up a real cron job.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/cron/',
			),

			'auto_updates_disabled' => array(
				'why'        => __( 'WordPress automatic updates are disabled. This means security patches won\'t install automatically, leaving your site vulnerable between manual updates.', 'technical-site-auditor' ),
				'impact'     => __( 'Security vulnerabilities may remain unpatched for days or weeks. WordPress releases urgent security updates that should be applied immediately.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use the Auto-Fix button to enable automatic updates for security releases. You can keep major version updates manual while allowing security patches. Or enable via wp-config.php: define("WP_AUTO_UPDATE_CORE", "minor");', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/upgrade/upgrading/#automatic-background-updates',
			),

			// =================================================================
			// Breadcrumbs Issues
			// =================================================================
			'breadcrumbs_missing' => array(
				'why'        => __( 'Breadcrumbs help users understand their location in your site hierarchy and navigate back to parent pages. They also help search engines understand your site structure.', 'technical-site-auditor' ),
				'impact'     => __( 'Without breadcrumbs, users may have difficulty navigating your site. Google uses breadcrumbs in search results, showing the path to pages which can improve click-through rates.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable breadcrumbs in your SEO plugin (Yoast, Rank Math) or theme settings. You can also activate the WTSA Breadcrumbs module under Site Auditor → Modules for a lightweight solution.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			'breadcrumbs_no_schema' => array(
				'why'        => __( 'Your breadcrumbs lack structured data (schema markup). While visible to users, search engines cannot reliably parse them without schema.', 'technical-site-auditor' ),
				'impact'     => __( 'Google shows breadcrumbs in search results when it detects schema markup. Without it, your breadcrumb trail won\'t appear in search results.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a plugin that outputs BreadcrumbList schema (Yoast, Rank Math, WTSA Breadcrumbs module). Or add JSON-LD structured data manually to your breadcrumb template.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			'breadcrumbs_home_missing' => array(
				'why'        => __( 'Breadcrumb trails should start with a link to the homepage. This is the expected pattern that users understand and that Google recommends.', 'technical-site-auditor' ),
				'impact'     => __( 'Users may be confused if breadcrumbs don\'t provide a clear path back to the homepage. It also deviates from best practices.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Configure your breadcrumb plugin or theme to include a "Home" link as the first item. Check the breadcrumb settings in your SEO plugin or theme options.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/breadcrumb',
			),

			// =================================================================
			// Server Issues
			// =================================================================
			'php_version_eol' => array(
				'why'        => __( 'Your PHP version has reached end-of-life and no longer receives security patches.', 'technical-site-auditor' ),
				'impact'     => __( 'Critical security risk. Known vulnerabilities will not be fixed.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update PHP in your hosting control panel. Test on staging first.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/supported-versions.php',
			),

			'php_version_old' => array(
				'why'        => __( 'Newer PHP versions are faster and have better security. PHP 8.x can be 2-3x faster than 7.x.', 'technical-site-auditor' ),
				'impact'     => __( 'You\'re missing performance improvements and may face compatibility issues with plugins.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update PHP in your hosting control panel. Test on staging first.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/supported-versions.php',
			),

			'memory_limit_low' => array(
				'why'        => __( 'Low PHP memory limits can cause errors when processing large pages or running plugins.', 'technical-site-auditor' ),
				'impact'     => __( 'You may see "Allowed memory size exhausted" errors, especially during imports or with page builders.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Increase memory_limit in php.ini or wp-config.php: define("WP_MEMORY_LIMIT", "256M");', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#increasing-memory-allocated-to-php',
			),

			'max_execution_low' => array(
				'why'        => __( 'Scripts that exceed max_execution_time are terminated, causing partial operations.', 'technical-site-auditor' ),
				'impact'     => __( 'Imports, backups, and updates may fail or timeout.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Increase max_execution_time in php.ini via hosting panel. 60-300 seconds is typical.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/manual/en/info.configuration.php#ini.max-execution-time',
			),

			'opcache_disabled' => array(
				'why'        => __( 'OPcache stores compiled PHP code in memory, eliminating the need to recompile on every request.', 'technical-site-auditor' ),
				'impact'     => __( 'Without OPcache, PHP code is compiled on every request, which is slow.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable OPcache in your hosting control panel or php.ini.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/manual/en/book.opcache.php',
			),

			'gzip_disabled' => array(
				'why'        => __( 'GZIP compression reduces the size of HTML, CSS, and JS files by 70-90%.', 'technical-site-auditor' ),
				'impact'     => __( 'Without compression, pages are much larger and slower to download.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Enable GZIP in hosting panel or add rules to .htaccess (Apache) or nginx.conf.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-text-compression/',
			),

			'http2_disabled' => array(
				'why'        => __( 'HTTP/2 allows multiple files to download over a single connection, improving performance.', 'technical-site-auditor' ),
				'impact'     => __( 'HTTP/1.1 limits parallel downloads. HTTP/2 is especially beneficial for sites with many assets.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Contact your hosting provider to enable HTTP/2. Most modern hosts support it.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/performance-http2/',
			),

			'ssl_expiring' => array(
				'why'        => __( 'Your SSL certificate will expire soon. Expired SSL causes browser warnings.', 'technical-site-auditor' ),
				'impact'     => __( 'When expired, browsers show "Not Secure" warnings, scaring away visitors.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Renew your SSL certificate through your hosting provider or certificate authority.', 'technical-site-auditor' ),
				'learn_more' => 'https://letsencrypt.org/docs/',
			),

			'wordpress_outdated' => array(
				'why'        => __( 'WordPress updates include security patches, bug fixes, and new features.', 'technical-site-auditor' ),
				'impact'     => __( 'Outdated WordPress is a security risk. Hackers actively target known vulnerabilities.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Back up your site, then update WordPress via Dashboard → Updates.', 'technical-site-auditor' ),
				'learn_more' => 'https://wordpress.org/documentation/article/updating-wordpress/',
			),

			// =================================================================
			// Security Issues
			// =================================================================
			'ssl_error' => array(
				'why'        => __( 'HTTPS encrypts data between your visitors and your server. HTTP is not secure.', 'technical-site-auditor' ),
				'impact'     => __( 'Browsers warn users. Forms are vulnerable to interception. Google penalizes HTTP sites.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Install an SSL certificate (many hosts offer free Let\'s Encrypt) and update WordPress URLs to HTTPS.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/why-https-matters/',
			),

			'wordpress_version_exposed' => array(
				'why'        => __( 'Exposing your WordPress version helps attackers know which vulnerabilities to exploit.', 'technical-site-auditor' ),
				'impact'     => __( 'If you\'re not updated, attackers can target known vulnerabilities for your version.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add code to remove the generator meta tag, or use a security plugin.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'php_version_exposed' => array(
				'why'        => __( 'The X-Powered-By header reveals your PHP version, helping attackers identify vulnerabilities.', 'technical-site-auditor' ),
				'impact'     => __( 'Security through obscurity is limited, but there\'s no reason to expose this information.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add expose_php = Off to php.ini or configure in your hosting panel.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.php.net/manual/en/ini.core.php#ini.expose-php',
			),

			'rest_api_user_enum' => array(
				'why'        => __( 'The REST API can expose usernames, making brute force attacks easier.', 'technical-site-auditor' ),
				'impact'     => __( 'Attackers can enumerate usernames, then focus brute force attacks on valid accounts.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a security plugin to restrict REST API user endpoints, or add custom code.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/',
			),

			'debug_log_public' => array(
				'why'        => __( 'Debug.log contains error messages that may reveal sensitive information about your site.', 'technical-site-auditor' ),
				'impact'     => __( 'File paths, database errors, and plugin information could help attackers.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Move debug.log outside web root or add .htaccess rules to block access.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/debug/debug-wordpress/',
			),

			'readme_exists' => array(
				'why'        => __( 'readme.html exposes your WordPress version and installation details.', 'technical-site-auditor' ),
				'impact'     => __( 'Minor security concern, but easy to fix.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Delete readme.html from your WordPress root. Note: it may return after updates.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'hsts_missing' => array(
				'why'        => __( 'HSTS tells browsers to always use HTTPS, preventing downgrade attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'Without HSTS, man-in-the-middle attacks could force users to HTTP versions.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add Strict-Transport-Security header in .htaccess, nginx, or via a plugin.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Strict-Transport-Security',
			),

			'security_headers_missing' => array(
				'why'        => __( 'Security headers protect against XSS, clickjacking, and other attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'Your site and users are more vulnerable to common web attacks.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add security headers via .htaccess, nginx, or a security plugin.', 'technical-site-auditor' ),
				'learn_more' => 'https://owasp.org/www-project-secure-headers/',
			),

			'missing_x_content_type' => array(
				'why'        => __( 'X-Content-Type-Options: nosniff prevents browsers from MIME-sniffing responses.', 'technical-site-auditor' ),
				'impact'     => __( 'MIME sniffing can lead to security vulnerabilities with uploaded files.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add header: X-Content-Type-Options: nosniff', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Content-Type-Options',
			),

			'missing_x_frame_options' => array(
				'why'        => __( 'X-Frame-Options prevents your site from being embedded in iframes (clickjacking).', 'technical-site-auditor' ),
				'impact'     => __( 'Attackers could overlay invisible iframes to trick users into clicking malicious links.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add header: X-Frame-Options: SAMEORIGIN', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/X-Frame-Options',
			),

			'missing_referrer_policy' => array(
				'why'        => __( 'Referrer-Policy controls how much referrer information is sent with requests.', 'technical-site-auditor' ),
				'impact'     => __( 'Without it, URLs (which may contain sensitive info) can leak to external sites.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add header: Referrer-Policy: strict-origin-when-cross-origin', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Referrer-Policy',
			),

			'missing_permissions_policy' => array(
				'why'        => __( 'Permissions-Policy controls which browser features (camera, mic, etc.) can be used.', 'technical-site-auditor' ),
				'impact'     => __( 'Limits potential abuse if your site is compromised or has XSS vulnerabilities.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add Permissions-Policy header to restrict unnecessary features.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.mozilla.org/en-US/docs/Web/HTTP/Headers/Permissions-Policy',
			),

			// =================================================================
			// Asset Issues
			// =================================================================
			'too_many_css_files' => array(
				'why'        => __( 'Each CSS file requires a separate HTTP request. Many files slow down loading.', 'technical-site-auditor' ),
				'impact'     => __( 'HTTP/1.1 especially suffers from many files. Even with HTTP/2, fewer files is better.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a caching plugin like WP Rocket or Autoptimize to combine CSS files.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/render-blocking-resources/',
			),

			'too_many_js_files' => array(
				'why'        => __( 'Each JavaScript file adds HTTP overhead and can block rendering.', 'technical-site-auditor' ),
				'impact'     => __( 'More scripts mean more parse and execute time, delaying interactivity.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use an optimization plugin to combine/minify JS. Remove unused scripts.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/reduce-javascript-payloads-with-code-splitting/',
			),

			'large_inline_css' => array(
				'why'        => __( 'Excessive inline CSS increases HTML size and can\'t be cached separately.', 'technical-site-auditor' ),
				'impact'     => __( 'Large HTML files take longer to download and parse. Inline CSS can\'t be cached.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Move large inline styles to external CSS files. Keep only critical CSS inline.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/extract-critical-css/',
			),

			'font_display_missing' => array(
				'why'        => __( 'Without font-display: swap, text is invisible while custom fonts load (FOIT).', 'technical-site-auditor' ),
				'impact'     => __( 'Users see a blank page or invisible text until fonts finish loading.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add font-display: swap to @font-face rules. For Google Fonts, add &display=swap.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/font-display/',
			),

			'no_preconnect' => array(
				'why'        => __( 'Preconnect hints allow browsers to set up connections to external domains early.', 'technical-site-auditor' ),
				'impact'     => __( 'Without preconnect, DNS/TCP/TLS setup happens when resources are needed, adding latency.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add <link rel="preconnect" href="https://fonts.googleapis.com"> in your theme head.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-rel-preconnect/',
			),

			// =================================================================
			// URL Issues
			// =================================================================
			'url_too_long' => array(
				'why'        => __( 'Very long URLs are hard to share, may get truncated, and can indicate poor structure.', 'technical-site-auditor' ),
				'impact'     => __( 'Long URLs are harder to remember and share. Some systems truncate them.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit the permalink to be shorter and more descriptive. Focus on key words.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/url-structure',
			),

			'url_has_uppercase' => array(
				'why'        => __( 'URLs with uppercase letters can cause duplicate content if both versions work.', 'technical-site-auditor' ),
				'impact'     => __( 'example.com/Page and example.com/page may be seen as different pages.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Change permalinks to lowercase. Add a redirect from uppercase to lowercase version.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/url-structure',
			),

			'url_has_special_chars' => array(
				'why'        => __( 'Special characters in URLs can cause encoding issues and make URLs harder to share.', 'technical-site-auditor' ),
				'impact'     => __( 'Some characters must be URL-encoded, making links messy and potentially breaking.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use only lowercase letters, numbers, and hyphens in URLs.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/url-structure',
			),

			'url_too_deep' => array(
				'why'        => __( 'Deep URL paths (many slashes) can indicate poor site structure and reduce crawl efficiency.', 'technical-site-auditor' ),
				'impact'     => __( 'Deep pages may get less crawl budget and link equity from the homepage.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Flatten your URL structure. Important pages should be accessible in 3 clicks.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/fundamentals/seo-starter-guide#navigation',
			),

			'inconsistent_trailing_slash' => array(
				'why'        => __( 'URLs should consistently have OR not have trailing slashes. Mixed usage causes duplicates.', 'technical-site-auditor' ),
				'impact'     => __( '/page and /page/ may be seen as different pages, splitting link equity.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Choose one style (WordPress defaults to trailing slashes) and redirect the other.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			// =================================================================
			// Additional Robots/Sitemap Issues
			// =================================================================
			'sitemap_noindex' => array(
				'why'        => __( 'Your sitemap contains URLs that have noindex directives.', 'technical-site-auditor' ),
				'impact'     => __( 'Search engines see conflicting signals: sitemap says "index this" but the page says "don\'t".', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Either remove noindex pages from sitemap, or remove the noindex directive if they should be indexed.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview',
			),

			// =================================================================
			// Redirect Issues
			// =================================================================
			'redirect_loop' => array(
				'why'        => __( 'A redirect loop occurs when URL A redirects to B, and B redirects back to A.', 'technical-site-auditor' ),
				'impact'     => __( 'Browsers show an error and search engines can\'t access the content.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check your redirect rules and remove the circular reference.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'redirect_to_404' => array(
				'why'        => __( 'A redirect points to a page that no longer exists (404).', 'technical-site-auditor' ),
				'impact'     => __( 'Users following old links land on error pages. Link equity is wasted.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update the redirect to point to a valid, relevant page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			'should_be_301' => array(
				'why'        => __( 'Permanent changes should use 301 redirects, not 302 temporary redirects.', 'technical-site-auditor' ),
				'impact'     => __( '302 redirects don\'t pass full link equity. Search engines may keep indexing the old URL.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Change 302 redirects to 301 for permanent changes.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors#redirects',
			),

			// =================================================================
			// External Link Issues
			// =================================================================
			'external_link_404' => array(
				'why'        => __( 'Links to external sites that return errors create a poor user experience.', 'technical-site-auditor' ),
				'impact'     => __( 'Users clicking broken external links get frustrated and may leave your site.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Update or remove links to external pages that no longer exist.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'external_link_timeout' => array(
				'why'        => __( 'External links that timeout may indicate the destination site has problems.', 'technical-site-auditor' ),
				'impact'     => __( 'Users waiting for slow external sites have a poor experience.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check if the external site is still active. Remove or update if permanently down.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/http-network-errors',
			),

			'external_no_noopener' => array(
				'why'        => __( 'Links with target="_blank" without rel="noopener" can be exploited for tabnabbing attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'The opened page could redirect your page to a phishing site.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add rel="noopener" to all links with target="_blank". Modern WordPress does this automatically.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/external-anchors-use-rel-noopener/',
			),

			'nofollow_internal' => array(
				'why'        => __( 'Using rel="nofollow" on internal links wastes link equity that could boost other pages.', 'technical-site-auditor' ),
				'impact'     => __( 'Internal pages get less ranking power. Nofollow should be for external/untrusted links.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Remove rel="nofollow" from internal links. Only use for external/sponsored/user-generated links.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/qualify-outbound-links',
			),

			// =================================================================
			// 404 Page Issues
			// =================================================================
			'404_returns_200' => array(
				'why'        => __( 'A 404 page must return HTTP status 404, not 200 OK. Returning 200 is called a "soft 404" and confuses search engines.', 'technical-site-auditor' ),
				'impact'     => __( 'Soft 404s waste crawl budget, cause search engines to index error pages, and can hurt SEO as Google may see low-quality content.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check your theme\'s 404.php template. Ensure your server/theme is not redirecting 404s to the homepage or using a plugin that changes the status code.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/soft-404-errors',
			),

			'404_no_navigation' => array(
				'why'        => __( 'When users land on a 404 page, they need a way to navigate to valid content. Without navigation, they will likely leave.', 'technical-site-auditor' ),
				'impact'     => __( 'Users who hit 404 pages without navigation have high bounce rates. Providing navigation helps retain visitors.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit your theme\'s 404.php template to include your site\'s main navigation menu and helpful links.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/soft-404-errors',
			),

			'404_no_search' => array(
				'why'        => __( 'A search form on your 404 page helps users find what they were looking for, even if the specific URL is broken.', 'technical-site-auditor' ),
				'impact'     => __( 'Without a search option, users may leave your site entirely. A search form can convert a frustrated visitor into an engaged one.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add <?php get_search_form(); ?> to your 404.php template, or manually add a search form to the page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/themes/functionality/custom-404-page/',
			),

			// =================================================================
			// Pagination Issues
			// =================================================================
			'pagination_no_rel' => array(
				'why'        => __( 'rel="next" and rel="prev" link elements help search engines understand the relationship between paginated pages.', 'technical-site-auditor' ),
				'impact'     => __( 'While Google no longer uses these for indexing signals, they help other search engines and screen readers understand content structure.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Most SEO plugins add these automatically. Check your SEO plugin settings or add them manually in your theme.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/specialty/ecommerce/pagination-and-incremental-page-loading',
			),

			'pagination_self_canonical' => array(
				'why'        => __( 'Paginated pages should have a canonical tag pointing either to themselves or to page 1, depending on your SEO strategy.', 'technical-site-auditor' ),
				'impact'     => __( 'Incorrect canonical tags can cause search engines to ignore paginated content or consolidate pages incorrectly.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check your SEO plugin settings for pagination canonicals. Most recommend self-referencing canonicals for each paginated page.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls',
			),

			// =================================================================
			// Iframe Issues
			// =================================================================
			'iframe_no_lazy' => array(
				'why'        => __( 'Iframes (like embedded videos or maps) load immediately by default, even if they\'re far below the visible area.', 'technical-site-auditor' ),
				'impact'     => __( 'Loading heavy iframes immediately slows initial page load and wastes bandwidth. Lazy loading defers loading until the user scrolls near the iframe.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add loading="lazy" attribute to iframe elements. This is supported in all modern browsers.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lazy-loading-video/',
			),

			'iframe_no_title' => array(
				'why'        => __( 'Screen readers use the iframe title attribute to describe embedded content to visually impaired users.', 'technical-site-auditor' ),
				'impact'     => __( 'Without a title, screen reader users cannot understand what the embedded content is. This is an accessibility requirement (WCAG).', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add a descriptive title attribute to each iframe, e.g., title="YouTube video about our product".', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Techniques/html/H64',
			),

			'iframe_no_dimensions' => array(
				'why'        => __( 'Iframes without explicit dimensions cause Cumulative Layout Shift (CLS) as the browser reserves no space for them initially.', 'technical-site-auditor' ),
				'impact'     => __( 'When the iframe loads, content shifts around it, creating a jarring user experience. CLS is a Core Web Vital that affects SEO.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add width and height attributes to iframes, or use CSS aspect-ratio to reserve space.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/cls/',
			),

			// =================================================================
			// Font Loading Issues
			// =================================================================
			'too_many_font_families' => array(
				'why'        => __( 'Each font family requires downloading font files. Loading many fonts increases page weight and render time.', 'technical-site-auditor' ),
				'impact'     => __( 'More fonts mean more HTTP requests, larger page size, and slower rendering. Each font can add 50-300KB to page weight.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Limit fonts to 2-3 families maximum. Choose system fonts where possible, or use a single versatile font family.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/reduce-webfont-size/',
			),

			'font_no_display_swap' => array(
				'why'        => __( 'Without font-display: swap, text is invisible while custom fonts load (FOIT - Flash of Invisible Text).', 'technical-site-auditor' ),
				'impact'     => __( 'Users see blank text areas while fonts download, which is a poor experience especially on slow connections.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'For Google Fonts, add &display=swap to the URL. For self-hosted fonts, add font-display: swap in your @font-face rules.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/font-display/',
			),

			'font_preconnect_missing' => array(
				'why'        => __( 'Google Fonts loads from two domains: fonts.googleapis.com (CSS) and fonts.gstatic.com (font files). Preconnect hints allow early connection setup.', 'technical-site-auditor' ),
				'impact'     => __( 'Without preconnect, the browser must wait until it discovers the fonts before connecting. This can add 100-300ms to font loading.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add <link rel="preconnect" href="https://fonts.googleapis.com"> and <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin> to your theme\'s head.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/uses-rel-preconnect/',
			),

			// =================================================================
			// Page Builder Issues
			// =================================================================
			'elementor_assets_not_optimized' => array(
				'why'        => __( 'Elementor\'s improved asset loading experiment reduces CSS and JS by only loading what\'s needed on each page.', 'technical-site-auditor' ),
				'impact'     => __( 'Without optimized loading, Elementor loads all global CSS/JS on every page, increasing page weight significantly.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Elementor → Settings → Experiments and enable "Improved Asset Loading" and other performance experiments.', 'technical-site-auditor' ),
				'learn_more' => 'https://elementor.com/help/experiments/',
			),

			'elementor_google_fonts_global' => array(
				'why'        => __( 'By default, Elementor loads Google Fonts globally on all pages, even pages not built with Elementor.', 'technical-site-auditor' ),
				'impact'     => __( 'This adds unnecessary HTTP requests and font weight to pages that don\'t use those fonts.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Elementor → Settings → Advanced and set Google Fonts to "Disable" or configure per-page loading.', 'technical-site-auditor' ),
				'learn_more' => 'https://elementor.com/help/google-fonts-not-loading/',
			),

			'elementor_fa_global' => array(
				'why'        => __( 'Elementor loads Font Awesome icons globally, even if your pages don\'t use icons.', 'technical-site-auditor' ),
				'impact'     => __( 'Font Awesome adds significant page weight (50-100KB+). Loading it unnecessarily slows down all pages.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Elementor → Settings → Advanced and disable Font Awesome 4/5 Shim. Consider using SVG icons instead.', 'technical-site-auditor' ),
				'learn_more' => 'https://elementor.com/help/font-awesome-not-loading/',
			),

			'divi_static_css_disabled' => array(
				'why'        => __( 'Divi can generate static CSS files instead of inline CSS. Static files are cacheable and more efficient.', 'technical-site-auditor' ),
				'impact'     => __( 'Without static CSS, Divi generates CSS dynamically on each page load, which is slower and cannot be browser-cached.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Divi → Theme Options → Builder → Advanced and enable "Static CSS File Generation".', 'technical-site-auditor' ),
				'learn_more' => 'https://www.elegantthemes.com/documentation/divi/performance/',
			),

			'divi_critical_css_disabled' => array(
				'why'        => __( 'Divi can extract critical CSS (above-the-fold styles) to inline and defer the rest.', 'technical-site-auditor' ),
				'impact'     => __( 'Without critical CSS, the browser must download all CSS before rendering, which delays First Contentful Paint.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Divi → Theme Options → Performance and enable "Critical CSS".', 'technical-site-auditor' ),
				'learn_more' => 'https://www.elegantthemes.com/documentation/divi/performance/',
			),

			'pagebuilder_not_used' => array(
				'why'        => __( 'A page builder plugin is installed and active but no content has been created with it.', 'technical-site-auditor' ),
				'impact'     => __( 'Inactive page builders add overhead: loading CSS/JS, database queries, and potential security risks without providing value.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Either start using the page builder, or deactivate and delete it to reduce plugin bloat.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/plugins/plugin-basics/best-practices/',
			),

			'high_dom_complexity' => array(
				'why'        => __( 'Page builders often create many nested div elements. Very high DOM node counts (>1500) slow down JavaScript and layout.', 'technical-site-auditor' ),
				'impact'     => __( 'Complex DOM trees increase memory usage, slow down JavaScript selectors, and cause layout thrashing during scrolling.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Simplify your page structure: fewer nested sections, combine elements where possible, avoid empty containers.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/dom-size/',
			),

			// =================================================================
			// WooCommerce Issues
			// =================================================================
			'product_no_category' => array(
				'why'        => __( 'Products without categories are harder for customers to find and may not appear in category archive pages.', 'technical-site-auditor' ),
				'impact'     => __( 'Uncategorized products reduce discoverability, hurt internal linking, and make your catalog harder to navigate.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit each uncategorized product in WooCommerce → Products and assign at least one relevant category.', 'technical-site-auditor' ),
				'learn_more' => 'https://woo.com/document/managing-product-taxonomies/',
			),

			'product_no_image' => array(
				'why'        => __( 'Product images are essential for e-commerce. Products without images have significantly lower conversion rates.', 'technical-site-auditor' ),
				'impact'     => __( 'Missing images reduce trust, hurt SEO (no image search traffic), and dramatically reduce purchase likelihood.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit each product without an image and add a high-quality featured image. Consider adding gallery images too.', 'technical-site-auditor' ),
				'learn_more' => 'https://woo.com/document/adding-product-images-and-galleries/',
			),

			'product_no_sku' => array(
				'why'        => __( 'SKUs (Stock Keeping Units) are unique product identifiers essential for inventory management and Google Merchant Center.', 'technical-site-auditor' ),
				'impact'     => __( 'Without SKUs, inventory management is harder, Product schema is incomplete, and Google Shopping may reject listings.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit each product in WooCommerce → Products and add a unique SKU in the Inventory tab.', 'technical-site-auditor' ),
				'learn_more' => 'https://woo.com/document/managing-products/',
			),

			'variation_no_price' => array(
				'why'        => __( 'Product variations (like sizes or colors) each need their own price. Variations without prices cannot be purchased.', 'technical-site-auditor' ),
				'impact'     => __( 'Customers cannot buy variations without prices. This causes lost sales and confusion.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Edit the variable product, go to Variations tab, and ensure each variation has a price set.', 'technical-site-auditor' ),
				'learn_more' => 'https://woo.com/document/variable-product/',
			),

			'missing_product_schema' => array(
				'why'        => __( 'Product schema markup enables rich results in Google with price, availability, and reviews.', 'technical-site-auditor' ),
				'impact'     => __( 'Without Product schema, your products won\'t show rich snippets in search results. Competitors with schema get more clicks.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'WooCommerce adds basic Product schema. For enhanced markup, use an SEO plugin like Yoast, Rank Math, or Schema Pro.', 'technical-site-auditor' ),
				'learn_more' => 'https://developers.google.com/search/docs/appearance/structured-data/product',
			),

			// =================================================================
			// WP Head Cleanup Issues
			// =================================================================
			'shortlink_enabled' => array(
				'why'        => __( 'WordPress adds a shortlink (<link rel="shortlink">) to every page header for ?p=123 style URLs. This feature was designed for URL shortening services, but few services actually use it. Your ?p=123 URLs work with or without this tag.', 'technical-site-auditor' ),
				'impact'     => __( 'While minimal, it adds unnecessary bytes to every page. Removing it slightly reduces HTML size and removes an unused feature. No functionality is lost.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to remove the shortlink tag from your HTML header. Your short URLs (?p=123) will continue to work normally.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'rsd_link_enabled' => array(
				'why'        => __( 'RSD (Really Simple Discovery) was designed for desktop blog editors like Windows Live Writer and other XML-RPC clients. These tools are obsolete - Windows Live Writer was discontinued in 2017. The RSD link serves no purpose for modern WordPress sites.', 'technical-site-auditor' ),
				'impact'     => __( 'The RSD link adds useless bytes to every page. It also hints at XML-RPC availability which has security implications. Removing it has zero negative effects.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to remove the RSD link. Unless you use an ancient desktop blogging tool, this has no impact.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'wlw_manifest_enabled' => array(
				'why'        => __( 'Windows Live Writer manifest link was for Microsoft\'s blog editing software, discontinued in 2017. Absolutely no one uses WLW anymore. This is dead code from WordPress\'s legacy past.', 'technical-site-auditor' ),
				'impact'     => __( 'Pure bloat - adds bytes to every page for software that no longer exists. Safe to remove with zero side effects.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to remove the WLW manifest link. This is 100% safe.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'feed_links_enabled' => array(
				'why'        => __( 'WordPress adds RSS feed auto-discovery links to every page header. Feed readers can use these to find your RSS feed automatically. However, most users who subscribe via RSS go directly to /feed/ - they don\'t rely on auto-discovery.', 'technical-site-auditor' ),
				'impact'     => __( 'Adds 200+ bytes to every page. If you have RSS subscribers, the direct /feed/ URL still works. Only removes the auto-discovery tags.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to remove feed auto-discovery links. Your /feed/ URL continues working normally.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'dashicons_frontend' => array(
				'why'        => __( 'Dashicons (~46KB) are WordPress admin icons. They load for ALL visitors by default, even though non-logged-in users never see the admin bar. Only logged-in users need Dashicons.', 'technical-site-auditor' ),
				'impact'     => __( 'Wastes ~46KB of bandwidth for 99% of visitors who will never see admin icons. On mobile, this extra download is especially wasteful.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to disable Dashicons for non-logged-in users. Test your site after - some themes/plugins use Dashicons for frontend icons.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'block_editor_css_frontend' => array(
				'why'        => __( 'WordPress loads Gutenberg block styles (~50KB) on every page, even pages built with Classic Editor or page builders that don\'t use blocks.', 'technical-site-auditor' ),
				'impact'     => __( 'Wastes ~50KB on pages that don\'t use blocks. If you use Elementor, Divi, or Classic Editor, this CSS is completely unused.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to only load block CSS on pages that actually use Gutenberg blocks. Test your pages after enabling.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'global_styles_inline' => array(
				'why'        => __( 'WordPress 5.9+ injects 10-30KB of inline CSS for global styles/theme.json on every page. This CSS often duplicates styles already in your theme\'s stylesheet.', 'technical-site-auditor' ),
				'impact'     => __( 'Bloats HTML with large inline CSS that can\'t be cached. Increases Time to First Byte and page weight significantly.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to optimize global styles output. Test your site\'s appearance after enabling.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			// =================================================================
			// Security Issues - Additional
			// =================================================================
			'pingback_enabled' => array(
				'why'        => __( 'Pingbacks notify other blogs when you link to them and vice versa. Unfortunately, pingbacks are heavily abused for DDoS amplification attacks and spam. Your site can be weaponized to attack other sites.', 'technical-site-auditor' ),
				'impact'     => __( 'Security risk: your site can be used in DDoS attacks. Spam risk: pingback spam is common. Most sites gain zero value from pingbacks.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to disable pingbacks. Or go to Settings → Discussion and uncheck pingback options.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'author_enumeration' => array(
				'why'        => __( 'Visiting /?author=1 reveals your admin username by redirecting to /author/username/. Attackers use this to find valid usernames for brute force attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'Attackers who know your username only need to guess your password. Without username enumeration, they must guess both.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to block author enumeration. Users will see 403 Forbidden instead of being redirected to author archives.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'application_passwords' => array(
				'why'        => __( 'Application Passwords (WordPress 5.6+) allow third-party apps to access your site via REST API using generated passwords. If you don\'t use any apps that need this, it\'s an unused attack surface.', 'technical-site-auditor' ),
				'impact'     => __( 'Each enabled feature is a potential vulnerability. If you don\'t use mobile apps, Zapier, or other integrations requiring app passwords, disable this feature.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to disable Application Passwords. Note: This breaks any apps using this feature.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/rest-api/using-the-rest-api/authentication/',
			),

			'directory_listing' => array(
				'why'        => __( 'Directory listing allows anyone to browse your folders and see every file. This exposes your site structure, backup files, and potentially sensitive information.', 'technical-site-auditor' ),
				'impact'     => __( 'Attackers can discover backup files, old scripts, configuration files, and understand your site structure for targeted attacks.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to add "Options -Indexes" to .htaccess, preventing directory browsing.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'install_php_accessible' => array(
				'why'        => __( 'wp-admin/install.php is the WordPress installer. If your wp-config.php gets deleted or database connection fails, anyone could run install.php and take over your site.', 'technical-site-auditor' ),
				'impact'     => __( 'Critical security risk if database becomes unavailable. An attacker could create a new admin account and take over.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to block access to install.php via .htaccess. The file remains for legitimate reinstallation but cannot be accessed publicly.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'database_prefix_default' => array(
				'why'        => __( 'The default "wp_" table prefix is used by automated SQL injection attacks. Attackers assume your tables are named wp_users, wp_options, etc.', 'technical-site-auditor' ),
				'impact'     => __( 'Changing the prefix is "security through obscurity" but does add a small barrier. It\'s harder to change on existing sites than new ones.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'This is easiest to do during installation. For existing sites, use a plugin like Brozzme DB Prefix or do it manually (backup first!).', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'admin_user_exists' => array(
				'why'        => __( 'The username "admin" is the first one attackers try in brute force attacks. Using "admin" means attackers only need to guess your password, not your username.', 'technical-site-auditor' ),
				'impact'     => __( 'Significantly increases brute force attack success rate. Attackers can focus 100% on password guessing.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Create a new administrator with a unique username, transfer content ownership, then delete the "admin" user.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			'login_no_rate_limit' => array(
				'why'        => __( 'Without rate limiting, attackers can try unlimited password combinations. Brute force attacks can try thousands of passwords per minute against your login page.', 'technical-site-auditor' ),
				'impact'     => __( 'Weak passwords can be cracked quickly. Your server also suffers load from attack traffic.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Install a security plugin like Limit Login Attempts Reloaded, Wordfence, or WP Cerber. These block IPs after failed attempts.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/security/hardening/',
			),

			// =================================================================
			// Cleanup Issues
			// =================================================================
			'comments_enabled' => array(
				'why'        => __( 'Comments are enabled globally but you may not want them on all posts. Default comment settings can lead to unexpected comment sections appearing.', 'technical-site-auditor' ),
				'impact'     => __( 'Open comments without moderation invite spam. Even moderated comments require time to manage. Many modern sites disable comments entirely.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Go to Settings → Discussion to change default settings. Use bulk edit to disable comments on existing posts, or click Auto-Fix to disable globally.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'pingbacks_enabled' => array(
				'why'        => __( 'Pingbacks notify other WordPress sites when you link to them. This feature is heavily abused for spam and DDoS attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'Your site can be used as part of DDoS attacks against other sites. Pingback spam is also common.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix or go to Settings → Discussion and uncheck pingback options.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'welcome_panel_shown' => array(
				'why'        => __( 'The Dashboard welcome panel shows beginner tips and links. On established sites, it takes up space without providing value to experienced users.', 'technical-site-auditor' ),
				'impact'     => __( 'Minor visual clutter. Pushes more useful widgets down the page.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click "Dismiss" on the panel, use Screen Options, or click Auto-Fix to hide it permanently.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'dashboard_widgets_default' => array(
				'why'        => __( 'WordPress\'s default dashboard includes widgets for WordPress News, Quick Draft, and other features many users never use.', 'technical-site-auditor' ),
				'impact'     => __( 'Visual clutter and minor performance overhead. More useful widgets get pushed below the fold.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use Screen Options to hide widgets, or click Auto-Fix to remove common unused widgets.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'unused_widgets_registered' => array(
				'why'        => __( 'WordPress registers 15+ widget types by default (Calendar, Meta, Tag Cloud, etc.). Most sites use 3-5 widgets at most.', 'technical-site-auditor' ),
				'impact'     => __( 'Clutters the Widgets screen. Minor overhead from loading unused widget code.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to unregister rarely-used widgets like Calendar, Meta, Tag Cloud, Archives, and Recent Comments.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'rest_users_exposed' => array(
				'why'        => __( 'The /wp-json/wp/v2/users endpoint exposes usernames to anyone. Attackers use this for reconnaissance before brute force attacks.', 'technical-site-auditor' ),
				'impact'     => __( 'Attackers can enumerate all usernames without authentication, making targeted attacks easier.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to restrict the users endpoint to logged-in users only.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'generator_meta_visible' => array(
				'why'        => __( 'WordPress adds a generator meta tag revealing your WordPress version. This helps attackers identify sites running vulnerable versions.', 'technical-site-auditor' ),
				'impact'     => __( 'If you\'re not updated, attackers can target known vulnerabilities for your specific version.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to remove the generator meta tag from your HTML.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'orphaned_cron_events' => array(
				'why'        => __( 'Cron events scheduled by deactivated plugins remain in the database. These orphaned events serve no purpose and can cause errors.', 'technical-site-auditor' ),
				'impact'     => __( 'Orphaned cron jobs try to execute but fail. This can cause PHP errors and slow down wp-cron execution.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to remove cron events that reference non-existent functions.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'auto_drafts_exist' => array(
				'why'        => __( 'Auto-drafts are automatically created when you start a new post. Old auto-drafts accumulate and waste database space.', 'technical-site-auditor' ),
				'impact'     => __( 'Minor database bloat. WordPress should clean these up but doesn\'t always.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to delete auto-drafts older than 7 days.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'trashed_posts_exist' => array(
				'why'        => __( 'Trashed posts remain in your database until manually emptied. WordPress should auto-delete after 30 days but this doesn\'t always work.', 'technical-site-auditor' ),
				'impact'     => __( 'Database bloat. Trashed posts with many revisions can significantly increase database size.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Review your trash first, then click Auto-Fix to empty it permanently.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'spam_comments_exist' => array(
				'why'        => __( 'Spam comments accumulate in the spam folder. Without regular cleanup, thousands of spam entries bloat your comments table.', 'technical-site-auditor' ),
				'impact'     => __( 'Database bloat. Slows comment queries and admin pages. Increases backup size.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to permanently delete all spam comments.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'post_revisions_excessive' => array(
				'why'        => __( 'WordPress saves a revision every time you save a post. A post edited 100 times has 100 complete copies in your database.', 'technical-site-auditor' ),
				'impact'     => __( 'Revisions can exceed your actual content by 10x. Significant database bloat.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Click Auto-Fix to keep only the latest 5 revisions per post. Add WP_POST_REVISIONS constant to limit future revisions.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'revisions_unlimited' => array(
				'why'        => __( 'WordPress saves unlimited revisions by default. Every save creates a complete copy of your content in the database.', 'technical-site-auditor' ),
				'impact'     => __( 'Database grows unbounded. Active blogs can have thousands of unnecessary revisions.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add to wp-config.php: define(\'WP_POST_REVISIONS\', 5); This limits future revisions to 5 per post.', 'technical-site-auditor' ),
				'learn_more' => 'https://developer.wordpress.org/advanced-administration/wordpress/wp-config/#revision-limits',
			),

			'autosave_frequent' => array(
				'why'        => __( 'WordPress autosaves every 60 seconds by default. A 30-minute editing session creates 30 autosave revisions.', 'technical-site-auditor' ),
				'impact'     => __( 'Creates many revisions. Constant AJAX requests while editing.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add to wp-config.php: define(\'AUTOSAVE_INTERVAL\', 300); This changes autosave to every 5 minutes.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			// =================================================================
			// Accessibility Issues
			// =================================================================
			'html_no_lang' => array(
				'why'        => __( 'The HTML lang attribute tells browsers and screen readers what language your content is in. Without it, assistive technologies may mispronounce text or use wrong dictionaries.', 'technical-site-auditor' ),
				'impact'     => __( 'Screen reader users hear content in the wrong language accent. Search engines may misidentify your content language. WCAG 2.1 Level A violation.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Ensure your WordPress language is set correctly in Settings → General → Site Language. The lang attribute is added automatically based on this setting.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/language-of-page.html',
			),

			'missing_form_labels' => array(
				'why'        => __( 'Form inputs without associated labels are inaccessible to screen reader users. They cannot understand what information to enter in each field.', 'technical-site-auditor' ),
				'impact'     => __( 'Screen reader users cannot complete forms. WCAG 2.1 Level A violation. Potential legal accessibility issues. Poor user experience for all users.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add <label> elements with for="" attributes matching input id="" attributes. Or wrap inputs inside label elements. Contact forms and search forms are common offenders.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/labels-or-instructions.html',
			),

			'empty_button' => array(
				'why'        => __( 'Buttons without text content are inaccessible to screen readers. Users cannot know what the button does without visible or aria-label text.', 'technical-site-auditor' ),
				'impact'     => __( 'Screen reader users hear "button" with no context. Cannot navigate or interact properly. WCAG 2.1 Level A violation.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add visible text to buttons, or use aria-label attribute for icon-only buttons. Example: <button aria-label="Close menu"><svg>...</svg></button>', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/name-role-value.html',
			),

			'image_link_no_alt' => array(
				'why'        => __( 'When an image is the only content inside a link, it must have alt text describing the link destination. Otherwise, screen readers announce "link, image" with no context.', 'technical-site-auditor' ),
				'impact'     => __( 'Screen reader users cannot understand where the link goes. Navigation becomes impossible. WCAG 2.1 Level A violation.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add alt text to images inside links that describes the link destination. Example: alt="Visit our About page" not alt="arrow icon".', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/tutorials/images/functional/',
			),

			'missing_skip_link' => array(
				'why'        => __( 'Skip links allow keyboard users to jump directly to main content, bypassing repetitive navigation. Without them, users must tab through every menu item on every page.', 'technical-site-auditor' ),
				'impact'     => __( 'Keyboard-only users face frustration tabbing through dozens of nav items. WCAG 2.1 Level A requirement. Poor experience for motor-impaired users.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add a "Skip to content" link as the first focusable element. It should be visually hidden but appear on focus, linking to id="main-content" or similar.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/bypass-blocks.html',
			),

			'tabindex_positive' => array(
				'why'        => __( 'Positive tabindex values (1, 2, 3...) override natural tab order, creating confusing and unpredictable keyboard navigation. Users cannot predict where focus will go next.', 'technical-site-auditor' ),
				'impact'     => __( 'Keyboard navigation becomes chaotic. Focus jumps unexpectedly. Extremely frustrating for keyboard users. WCAG 2.1 violation.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Remove positive tabindex values. Use tabindex="0" to make elements focusable in natural order, or tabindex="-1" for programmatic focus only. Reorder DOM instead.', 'technical-site-auditor' ),
				'learn_more' => 'https://www.w3.org/WAI/WCAG21/Understanding/focus-order.html',
			),

			// =================================================================
			// Admin & Dashboard Issues
			// =================================================================
			'admin_bar_bloated' => array(
				'why'        => __( 'Too many items in the WordPress admin bar slows down page rendering and creates a cluttered, confusing interface for editors and administrators.', 'technical-site-auditor' ),
				'impact'     => __( 'Slower admin page loads. Difficult navigation for users. Many added items are rarely used but always loaded.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Identify plugins adding unnecessary admin bar items. Use a plugin like Admin Menu Editor or add code to remove specific items with remove_node().', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'rest_api_public' => array(
				'why'        => __( 'The WordPress REST API exposes data publicly by default. While necessary for many features, unrestricted access can leak sensitive information.', 'technical-site-auditor' ),
				'impact'     => __( 'User data, post metadata, and site structure are accessible to anyone. Potential privacy and security concerns.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Review what data your REST API exposes. Consider restricting access to authenticated users for sensitive endpoints using plugins like Disable REST API.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			// =================================================================
			// Media & Image Issues
			// =================================================================
			'media_unused' => array(
				'why'        => __( 'Unused media files consume storage space and clutter your Media Library. They may be orphaned from deleted posts or unused theme uploads.', 'technical-site-auditor' ),
				'impact'     => __( 'Wasted hosting storage costs. Slower Media Library loading. Larger backups. Harder to find actual images.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use a plugin like Media Cleaner to identify and remove unused media. Always backup first as detection may have false positives.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'inactive_themes' => array(
				'why'        => __( 'Inactive themes still receive automatic updates and can contain security vulnerabilities. Each unused theme increases your attack surface.', 'technical-site-auditor' ),
				'impact'     => __( 'Security risk from unpatched vulnerabilities. Storage waste. Potential update conflicts. More items to maintain.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Keep only your active theme and one default theme (like Twenty Twenty-Four) as a fallback. Delete all other unused themes.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'default_themes_unused' => array(
				'why'        => __( 'Multiple default WordPress themes (Twenty Twenty-One, Twenty Twenty-Two, etc.) are installed but not used. These take up space and require updates.', 'technical-site-auditor' ),
				'impact'     => __( 'Each theme is ~5-10MB. More update notifications. Larger attack surface if vulnerabilities are found.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Keep only the latest default theme as a fallback (recommended by WordPress) and delete older default themes.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'no_webp_support' => array(
				'why'        => __( 'WebP images are 25-35% smaller than JPEG/PNG at equivalent quality. Your site is serving older formats, using more bandwidth.', 'technical-site-auditor' ),
				'impact'     => __( 'Slower image loading. Higher bandwidth costs. Worse Core Web Vitals scores. Most browsers support WebP since 2020.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use an image optimization plugin (ShortPixel, Imagify, Smush) that auto-converts to WebP. Or convert manually and upload WebP versions.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/serve-images-webp/',
			),

			'oversized_images' => array(
				'why'        => __( 'Images are being served at dimensions larger than displayed. A 3000px image displayed at 300px wastes 99% of downloaded data.', 'technical-site-auditor' ),
				'impact'     => __( 'Massively increased page weight. Slow loading especially on mobile. Wasted bandwidth. Poor Core Web Vitals (LCP).', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use responsive images with srcset. WordPress generates multiple sizes automatically - ensure your theme uses wp_get_attachment_image() which includes srcset.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/serve-responsive-images/',
			),

			'missing_fetchpriority' => array(
				'why'        => __( 'The fetchpriority="high" attribute tells browsers to prioritize downloading your hero/LCP image immediately, before other resources.', 'technical-site-auditor' ),
				'impact'     => __( 'Your largest image loads later than necessary. Slower Largest Contentful Paint (LCP). Lower Core Web Vitals scores.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add fetchpriority="high" to your hero image or above-the-fold banner. WordPress 6.3+ adds this automatically to the first content image.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/priority-hints/',
			),

			'hero_lazy_loaded' => array(
				'why'        => __( 'Your hero/banner image has loading="lazy" which delays its loading until scroll. But hero images are visible immediately and should load first.', 'technical-site-auditor' ),
				'impact'     => __( 'Hero image loads late, creating visible delay. Hurts Largest Contentful Paint (LCP). Users see placeholder or blank space.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Remove loading="lazy" from above-the-fold images. Add fetchpriority="high" instead. WordPress 6.3+ handles this automatically for the first image.', 'technical-site-auditor' ),
				'learn_more' => 'https://web.dev/lcp-lazy-loading/',
			),

			'orphaned_attachments' => array(
				'why'        => __( 'Attachments in your Media Library are not linked to any post or page. They may be from deleted content or unused uploads.', 'technical-site-auditor' ),
				'impact'     => __( 'Wasted storage space. Cluttered Media Library. Larger database backups. Harder to manage media.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Use Media Cleaner plugin to identify orphaned media. Review before deleting as some may be used in widgets, theme options, or external links.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'unused_image_sizes' => array(
				'why'        => __( 'WordPress and plugins register many image sizes (thumbnail, medium, large, custom). Each upload generates all sizes, even if unused.', 'technical-site-auditor' ),
				'impact'     => __( 'A single upload creates 10-20 files. Massive storage waste. Slower uploads. Huge backup sizes.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Audit which image sizes your theme actually uses. Remove unused sizes with remove_image_size() or plugins like Stop Generating Unnecessary Thumbnails.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			// =================================================================
			// SEO & Sitemap Issues
			// =================================================================
			'sitemap_404' => array(
				'why'        => __( 'Your XML sitemap URL returns a 404 error. Search engines cannot discover your pages through the sitemap.', 'technical-site-auditor' ),
				'impact'     => __( 'Search engines miss pages not found through crawling. Slower indexing of new content. Lost SEO opportunity.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Check your SEO plugin sitemap settings (Yoast: /sitemap_index.xml, Rank Math: /sitemap_index.xml). Ensure sitemaps are enabled. Check for conflicting plugins.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'author_page_thin' => array(
				'why'        => __( 'Author archive pages have little unique content - just a list of posts also found elsewhere. Google may see these as thin or duplicate content.', 'technical-site-auditor' ),
				'impact'     => __( 'Thin content dilutes your site quality signals. Crawl budget wasted on low-value pages. Potential duplicate content issues.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add author bios with unique content, or noindex author archives in your SEO plugin. Consider redirecting to about page for single-author sites.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			// =================================================================
			// WooCommerce Product Issues
			// =================================================================
			'product_short_title' => array(
				'why'        => __( 'Product titles are very short and generic. Good product titles include key details like brand, model, size, or distinguishing features.', 'technical-site-auditor' ),
				'impact'     => __( 'Poor SEO - missing keyword opportunities. Users cannot distinguish products. Lower click-through rates in search results.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Expand product titles to include: Brand + Product Name + Key Feature + Size/Color. Example: "Nike Air Max 90 Running Shoes - Black/White - Size 10"', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'product_no_description' => array(
				'why'        => __( 'Products without descriptions give search engines nothing to index. Users cannot make informed purchase decisions.', 'technical-site-auditor' ),
				'impact'     => __( 'Zero SEO value. Higher bounce rates. Lower conversion rates. Cannot rank for product-related keywords.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Add unique, detailed descriptions for each product. Include features, benefits, specifications, and use cases. Aim for 150+ words minimum.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'product_short_description' => array(
				'why'        => __( 'Product descriptions are too short to provide value. Brief descriptions cannot adequately explain features or convince buyers.', 'technical-site-auditor' ),
				'impact'     => __( 'Lost SEO opportunity. Users go elsewhere for information. Lower conversion rates. Poor shopping experience.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Expand descriptions to at least 150 words. Include: what the product is, key features, benefits, specifications, who it is for.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'duplicate_sku' => array(
				'why'        => __( 'Multiple products share the same SKU. SKUs should be unique identifiers for inventory management and order tracking.', 'technical-site-auditor' ),
				'impact'     => __( 'Inventory errors. Order fulfillment mistakes. Accounting issues. Integration problems with external systems.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Assign unique SKUs to each product and variation. Use a consistent SKU format like CATEGORY-PRODUCT-VARIANT.', 'technical-site-auditor' ),
				'learn_more' => '',
			),

			'duplicate_product_title' => array(
				'why'        => __( 'Multiple products have identical titles. This confuses customers and search engines, and hurts your SEO.', 'technical-site-auditor' ),
				'impact'     => __( 'SEO keyword cannibalization. Customer confusion. Difficult inventory management. Google may filter duplicate titles.', 'technical-site-auditor' ),
				'how_to_fix' => __( 'Make each product title unique by including distinguishing details like size, color, model number, or variation.', 'technical-site-auditor' ),
				'learn_more' => '',
			),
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
}
