<?php
/**
 * Performance Checker.
 *
 * Checks for performance issues like too many plugins, cron settings, etc.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Performance class.
 *
 * Checks performance issues (site-wide).
 */
class WTSA_Checker_Performance extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'performance';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Performance', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'too_many_plugins'            => array(
				'title'       => __( 'Many active plugins', 'technical-site-auditor' ),
				'description' => __( 'Large number of active plugins can slow down your site.', 'technical-site-auditor' ),
				'why_matters' => __( 'Each plugin adds PHP files that load on every request. With 30+ plugins, WordPress spends more time loading plugins than serving content. Every plugin also adds potential security vulnerabilities.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Audit your plugins: 1) Delete plugins you don\'t use. 2) Replace multiple single-purpose plugins with one comprehensive solution. 3) Consider if some functionality could be custom code instead. Aim for under 20 active plugins.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'inactive_plugins'            => array(
				'title'       => __( 'Inactive plugins installed', 'technical-site-auditor' ),
				'description' => __( 'Inactive plugins should be deleted for security and cleanliness.', 'technical-site-auditor' ),
				'why_matters' => __( 'Inactive plugins can still be exploited by hackers - the vulnerable code exists even if not running. They also clutter your admin, waste disk space, and complicate troubleshooting.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Plugins → Installed Plugins, filter by "Inactive", and delete plugins you don\'t need. If you might need one later, note its name - reinstalling is easy.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'heartbeat_default'           => array(
				'title'       => __( 'Heartbeat API at default interval', 'technical-site-auditor' ),
				'description' => __( 'Heartbeat interval can be increased to reduce server load.', 'technical-site-auditor' ),
				'why_matters' => __( 'The Heartbeat API pings your server every 15-60 seconds for autosave, login status, etc. This creates constant server load, especially with multiple admin tabs open. On shared hosting, this can cause timeouts.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to increase the heartbeat interval to 60 seconds. This reduces server load by 75% with no noticeable impact on autosave or other features.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'optimize_heartbeat',
			),
			'jquery_migrate_loaded'       => array(
				'title'       => __( 'jQuery Migrate loaded', 'technical-site-auditor' ),
				'description' => __( 'jQuery Migrate is usually not needed with modern themes/plugins.', 'technical-site-auditor' ),
				'why_matters' => __( 'jQuery Migrate (~12KB) provides backwards compatibility for old jQuery code. Modern themes and plugins don\'t need it. Loading it adds an extra HTTP request and delays page interactivity.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable jQuery Migrate. If something breaks (rare with modern plugins), you can re-enable it. Test your forms and interactive elements after disabling.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_jquery_migrate',
			),
			'no_object_cache'             => array(
				'title'       => __( 'No object cache detected', 'technical-site-auditor' ),
				'description' => __( 'Object caching can significantly improve performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without object caching, WordPress queries the database for the same data repeatedly. Object cache (Redis/Memcached) stores query results in memory, reducing database load by 50-90% and speeding up page generation.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Ask your host if Redis or Memcached is available. Many managed hosts offer one-click setup. For Redis: install Redis Object Cache plugin. For Memcached: install Memcached Object Cache. Significant hosting upgrade if not available.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'wp_cron_on_request'          => array(
				'title'       => __( 'WP-Cron runs on page load', 'technical-site-auditor' ),
				'description' => __( 'WP-Cron should be triggered by server cron for better performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'By default, WP-Cron checks for scheduled tasks on EVERY page load. This adds 50-200ms to each request. On busy sites, tasks may run multiple times simultaneously causing conflicts.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Add to wp-config.php: define(\'DISABLE_WP_CRON\', true); 2. Set up server cron to run: wget -q -O - https://yoursite.com/wp-cron.php?doing_wp_cron >/dev/null 2>&1 every 5 minutes. Ask your host for help with server cron.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'duplicate_functionality'     => array(
				'title'       => __( 'Duplicate plugin functionality', 'technical-site-auditor' ),
				'description' => __( 'Multiple plugins providing the same functionality.', 'technical-site-auditor' ),
				'why_matters' => __( 'Running two SEO plugins, two cache plugins, or two security plugins causes conflicts, wasted resources, and confusing settings. They often fight each other, causing bugs and performance issues.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Choose one plugin per function and deactivate/delete the others. For SEO: pick Yoast, Rank Math, or SEOPress. For caching: pick one. Don\'t run Wordfence AND Sucuri. Consolidate functionality.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'emoji_scripts_loaded'        => array(
				'title'       => __( 'WordPress emoji scripts loaded', 'technical-site-auditor' ),
				'description' => __( 'Emoji scripts load on every page but are rarely needed.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress loads emoji detection scripts (~15KB) on every page to convert text emojis to images. Modern browsers display emojis natively without this script. It\'s unnecessary bloat for most sites.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable WordPress emoji scripts. Emojis will still work - browsers handle them natively. This saves ~15KB and 1-2 HTTP requests per page.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_emoji',
			),
			'oembed_enabled'              => array(
				'title'       => __( 'oEmbed discovery enabled', 'technical-site-auditor' ),
				'description' => __( 'oEmbed allows others to embed your content but adds overhead.', 'technical-site-auditor' ),
				'why_matters' => __( 'oEmbed discovery adds link tags to your HTML and enables the oEmbed endpoint. This lets other sites embed your posts, but most sites don\'t want/need this. It adds HTTP requests and exposes your content structure.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable oEmbed discovery. Your posts won\'t be embeddable on other WordPress sites, but you can still embed YouTube, Twitter, etc. on YOUR site. This is usually fine.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_oembed',
			),
			'query_strings_on_static'     => array(
				'title'       => __( 'Query strings on static resources', 'technical-site-auditor' ),
				'description' => __( 'Version query strings can prevent CDN and proxy caching.', 'technical-site-auditor' ),
				'why_matters' => __( 'URLs like style.css?ver=5.9 can prevent CDNs and proxies from caching these files. Some proxies treat query strings as dynamic content, fetching fresh copies each time instead of serving cached versions.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove version query strings. Note: This can cause caching issues when you update plugins - users may see old CSS/JS. Clear your CDN cache after updates if you notice issues.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'remove_query_strings',
			),
			'iframe_not_lazy'             => array(
				'title'       => __( 'Iframes not using lazy loading', 'technical-site-auditor' ),
				'description' => __( 'Iframes should use native lazy loading to defer offscreen content.', 'technical-site-auditor' ),
				'why_matters' => __( 'YouTube embeds and Google Maps load immediately, even if below the fold. Each iframe can add 500KB-2MB of additional requests. Lazy loading defers these until the user scrolls to them.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add loading="lazy" to iframes. This tells browsers to defer loading until the iframe is near the viewport. Major performance improvement for pages with embedded videos or maps.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'lazy_load_iframes',
			),
			'dashicons_frontend'          => array(
				'title'       => __( 'Dashicons loaded for guests', 'technical-site-auditor' ),
				'description' => __( 'Dashicons CSS loads for non-logged-in users but is rarely needed on frontend.', 'technical-site-auditor' ),
				'why_matters' => __( 'Dashicons (~46KB) are admin icons used in the WordPress dashboard. They load for all visitors even though guests never see the admin bar. This wastes bandwidth for 99% of your visitors.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable Dashicons for non-logged-in users. Logged-in users will still see them. Note: Some themes/plugins use Dashicons on the frontend - test your site after enabling.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_dashicons_frontend',
				'savings'     => '~46KB',
			),
			'block_editor_css_frontend'   => array(
				'title'       => __( 'Block editor CSS on non-block pages', 'technical-site-auditor' ),
				'description' => __( 'Gutenberg/block CSS loads even on pages not using blocks.', 'technical-site-auditor' ),
				'why_matters' => __( 'Block editor styles (~50KB) load on every page, even those built with Classic Editor or page builders. If you don\'t use Gutenberg blocks on the frontend, this is wasted bandwidth.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to only load block CSS on pages that actually use blocks. If you use Gutenberg for all content, leave this disabled. Test your pages after enabling to ensure block content still looks correct.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'conditional_block_css',
				'savings'     => '~50KB',
			),
			'rsd_link_enabled'            => array(
				'title'       => __( 'RSD link in header', 'technical-site-auditor' ),
				'description' => __( 'Really Simple Discovery link is only needed for external blog editors.', 'technical-site-auditor' ),
				'why_matters' => __( 'RSD (Really Simple Discovery) was designed for desktop blog editors like Windows Live Writer. These tools are obsolete. The RSD link is useless bloat in your HTML that no one uses.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the RSD link. Unless you\'re using a very old desktop blogging tool (unlikely), this has zero impact on functionality.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_rsd_link',
			),
			'wlw_manifest_enabled'        => array(
				'title'       => __( 'WLW manifest link in header', 'technical-site-auditor' ),
				'description' => __( 'Windows Live Writer manifest is obsolete (WLW was discontinued).', 'technical-site-auditor' ),
				'why_matters' => __( 'Windows Live Writer was discontinued by Microsoft in 2017. The wlwmanifest link in your HTML serves no purpose - it\'s leftover code for dead software that adds bytes to every page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the WLW manifest link. This is 100% safe - Windows Live Writer no longer exists and no one is using it to post to your blog.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_wlw_manifest',
			),
			'shortlink_enabled'           => array(
				'title'       => __( 'Shortlink in header', 'technical-site-auditor' ),
				'description' => __( 'Shortlink header adds extra bytes. ?p=123 URLs still work without it.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress adds a shortlink (<link rel="shortlink">) to every page for ?p=123 style URLs. Few services use this. Your ?p=123 URLs still work regardless of whether this tag exists.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the shortlink from your HTML header. The actual short URLs (?p=123) will continue to work - only the <link> tag is removed.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_shortlink',
			),
			'feed_links_enabled'          => array(
				'title'       => __( 'RSS feed links in header', 'technical-site-auditor' ),
				'description' => __( 'Auto-discovery feed links add overhead. Direct /feed/ URL still works.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress adds RSS feed links to every page for feed readers to auto-discover. Most users subscribe via direct /feed/ URL anyway. These links add 200+ bytes to every page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove auto-discovery feed links. Your /feed/ URL still works normally. Only disable if you don\'t care about RSS auto-discovery (most sites don\'t).', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_feed_links',
			),
			'global_styles_inline'        => array(
				'title'       => __( 'Large inline global styles', 'technical-site-auditor' ),
				'description' => __( 'WordPress adds large inline CSS for global styles that may not be needed.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress 5.9+ injects 10-30KB of inline CSS for global styles/theme.json on every page. This CSS often duplicates your theme\'s stylesheet and bloats your HTML significantly.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to optimize global styles output. This removes duplicate/unnecessary styles while preserving those your theme needs. Test your site appearance after enabling.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'optimize_global_styles',
				'savings'     => '~10-30KB',
			),
			'revisions_unlimited'         => array(
				'title'       => __( 'Post revisions unlimited', 'technical-site-auditor' ),
				'description' => __( 'Unlimited revisions can bloat your database significantly.', 'technical-site-auditor' ),
				'why_matters' => __( 'By default, WordPress stores infinite revisions. A frequently-edited post can have 100+ revisions, each a complete copy. With many posts, revisions can dwarf your actual content and slow the database.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add to wp-config.php: define(\'WP_POST_REVISIONS\', 5); This limits future revisions to 5 per post. Values of 3-10 are reasonable. Use the Database cleanup to remove existing excess revisions.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'autosave_frequent'           => array(
				'title'       => __( 'Autosave interval too frequent', 'technical-site-auditor' ),
				'description' => __( 'Default 60-second autosave creates many revisions.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress autosaves every 60 seconds while editing. A 30-minute editing session creates 30 autosaves. This floods your database with revisions and triggers constant AJAX requests while you edit.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add to wp-config.php: define(\'AUTOSAVE_INTERVAL\', 300); This changes autosave to every 5 minutes (300 seconds). Values of 120-300 balance data safety with performance.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run performance checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Check 1: Count active plugins.
		$active_plugins = get_option( 'active_plugins', array() );
		$plugin_count   = count( $active_plugins );
		$max_plugins    = $this->threshold( 'max_plugins', 30 );

		if ( $plugin_count > $max_plugins ) {
			$issues[] = $this->create_issue(
				'too_many_plugins',
				home_url(),
				array(
					'count' => $plugin_count,
					'max'   => $max_plugins,
				)
			);
		}

		// Check 2: Inactive plugins.
		if ( function_exists( 'get_plugins' ) ) {
			$all_plugins    = get_plugins();
			$inactive_count = count( $all_plugins ) - $plugin_count;

			if ( $inactive_count > 0 ) {
				$inactive = array_diff( array_keys( $all_plugins ), $active_plugins );
				$inactive_names = array();

				foreach ( array_slice( $inactive, 0, 10 ) as $plugin_file ) {
					if ( isset( $all_plugins[ $plugin_file ] ) ) {
						$inactive_names[] = $all_plugins[ $plugin_file ]['Name'];
					}
				}

				$issues[] = $this->create_issue(
					'inactive_plugins',
					home_url(),
					array(
						'count'   => $inactive_count,
						'plugins' => $inactive_names,
					)
				);
			}
		}

		// Check 3: Heartbeat.
		if ( ! defined( 'HEARTBEAT_INTERVAL' ) ) {
			$issues[] = $this->create_issue( 'heartbeat_default', home_url() );
		}

		// Check 4: jQuery Migrate.
		// Note: This check is simplified - in reality we'd need to check front-end.
		global $wp_scripts;
		if ( isset( $wp_scripts ) && isset( $wp_scripts->registered['jquery-migrate'] ) ) {
			$issues[] = $this->create_issue( 'jquery_migrate_loaded', home_url() );
		}

		// Check 5: Object cache.
		if ( ! wp_using_ext_object_cache() ) {
			$issues[] = $this->create_issue( 'no_object_cache', home_url() );
		}

		// Check 6: WP-Cron.
		if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
			$issues[] = $this->create_issue( 'wp_cron_on_request', home_url() );
		}

		// Check 7: Duplicate functionality detection.
		$duplicates = $this->detect_duplicate_functionality( $active_plugins );

		foreach ( $duplicates as $type => $plugins ) {
			$issues[] = $this->create_issue(
				'duplicate_functionality',
				home_url(),
				array(
					'type'    => $type,
					'plugins' => $plugins,
				)
			);
		}

		// Check 8: Emoji scripts (if not already disabled by WTSA).
		if ( ! get_option( 'wtsa_disable_emoji' ) ) {
			$issues[] = $this->create_issue(
				'emoji_scripts_loaded',
				home_url(),
				array(
					'savings' => '~15KB',
				)
			);
		}

		// Check 9: oEmbed discovery (if not already disabled by WTSA).
		if ( ! get_option( 'wtsa_disable_oembed' ) ) {
			$issues[] = $this->create_issue(
				'oembed_enabled',
				home_url(),
				array(
					'impact' => __( 'Adds extra HTTP requests and allows embedding', 'technical-site-auditor' ),
				)
			);
		}

		// Check 10: Query strings on static resources (if not already removed by WTSA).
		if ( ! get_option( 'wtsa_remove_query_strings' ) ) {
			$issues[] = $this->create_issue(
				'query_strings_on_static',
				home_url(),
				array(
					'impact' => __( 'May prevent CDN and proxy caching', 'technical-site-auditor' ),
				)
			);
		}

		// Check 11: Iframe lazy loading (if not already enabled by WTSA).
		if ( ! get_option( 'wtsa_lazy_load_iframes' ) ) {
			$issues[] = $this->create_issue(
				'iframe_not_lazy',
				home_url(),
				array(
					'impact' => __( 'Offscreen iframes (YouTube, maps) load immediately', 'technical-site-auditor' ),
				)
			);
		}

		// Check 12: Dashicons loaded for non-logged-in users.
		if ( ! get_option( 'wtsa_disable_dashicons_frontend' ) ) {
			$issues[] = $this->create_issue(
				'dashicons_frontend',
				home_url(),
				array(
					'savings' => '~46KB',
					'impact'  => __( 'Dashicons CSS loads on every page for guests', 'technical-site-auditor' ),
				)
			);
		}

		// Check 13: Block editor CSS loading when not using blocks.
		if ( ! get_option( 'wtsa_conditional_block_css' ) ) {
			$issues[] = $this->create_issue(
				'block_editor_css_frontend',
				home_url(),
				array(
					'savings' => '~50KB',
					'impact'  => __( 'Block CSS loads even on classic editor pages', 'technical-site-auditor' ),
				)
			);
		}

		// Check 14: RSD link (Really Simple Discovery).
		if ( has_action( 'wp_head', 'rsd_link' ) && ! get_option( 'wtsa_disable_rsd_link' ) ) {
			$issues[] = $this->create_issue( 'rsd_link_enabled', home_url() );
		}

		// Check 15: WLW manifest (Windows Live Writer).
		if ( has_action( 'wp_head', 'wlwmanifest_link' ) && ! get_option( 'wtsa_disable_wlw_manifest' ) ) {
			$issues[] = $this->create_issue( 'wlw_manifest_enabled', home_url() );
		}

		// Check 16: Shortlink in header.
		if ( has_action( 'wp_head', 'wp_shortlink_wp_head' ) && ! get_option( 'wtsa_disable_shortlink' ) ) {
			$issues[] = $this->create_issue( 'shortlink_enabled', home_url() );
		}

		// Check 17: Feed links in header.
		if ( has_action( 'wp_head', 'feed_links', 2 ) && ! get_option( 'wtsa_disable_feed_links' ) ) {
			$issues[] = $this->create_issue( 'feed_links_enabled', home_url() );
		}

		// Check 18: Global styles inline CSS.
		if ( ! get_option( 'wtsa_optimize_global_styles' ) ) {
			$issues[] = $this->create_issue(
				'global_styles_inline',
				home_url(),
				array(
					'savings' => '~10-30KB',
				)
			);
		}

		// Check 19: Revisions unlimited.
		if ( ! defined( 'WP_POST_REVISIONS' ) || WP_POST_REVISIONS === true ) {
			$issues[] = $this->create_issue(
				'revisions_unlimited',
				home_url(),
				array(
					'recommendation' => __( 'Set WP_POST_REVISIONS to 5-10 in wp-config.php', 'technical-site-auditor' ),
				)
			);
		}

		// Check 20: Autosave interval.
		if ( ! defined( 'AUTOSAVE_INTERVAL' ) || AUTOSAVE_INTERVAL <= 60 ) {
			$issues[] = $this->create_issue(
				'autosave_frequent',
				home_url(),
				array(
					'current'        => defined( 'AUTOSAVE_INTERVAL' ) ? AUTOSAVE_INTERVAL : 60,
					'recommendation' => __( 'Set AUTOSAVE_INTERVAL to 120-300 in wp-config.php', 'technical-site-auditor' ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Detect plugins with overlapping functionality.
	 *
	 * @param array $active_plugins List of active plugin files.
	 * @return array Duplicates by category.
	 */
	private function detect_duplicate_functionality( $active_plugins ) {
		$categories = array(
			'seo'          => array(
				'wordpress-seo/wp-seo.php',
				'seo-by-rank-math/rank-math.php',
				'all-in-one-seo-pack/all_in_one_seo_pack.php',
				'wp-seopress/seopress.php',
				'the-seo-framework/autodescription.php',
			),
			'cache'        => array(
				'wp-super-cache/wp-cache.php',
				'w3-total-cache/w3-total-cache.php',
				'wp-rocket/wp-rocket.php',
				'litespeed-cache/litespeed-cache.php',
				'wp-fastest-cache/wpFastestCache.php',
				'autoptimize/autoptimize.php',
			),
			'security'     => array(
				'wordfence/wordfence.php',
				'better-wp-security/better-wp-security.php',
				'sucuri-scanner/sucuri.php',
				'all-in-one-wp-security-and-firewall/wp-security.php',
			),
			'backup'       => array(
				'updraftplus/updraftplus.php',
				'backwpup/backwpup.php',
				'duplicator/duplicator.php',
				'blogvault-real-time-backup/blogvault.php',
			),
			'optimization' => array(
				'perfmatters/perfmatters.php',
				'wp-asset-clean-up/wpacu.php',
				'fast-velocity-minify/fvm.php',
				'asset-cleanup/asset-cleanup.php',
			),
		);

		$duplicates = array();

		foreach ( $categories as $type => $plugins ) {
			$found = array_intersect( $plugins, $active_plugins );
			if ( count( $found ) > 1 ) {
				$duplicates[ $type ] = array_values( $found );
			}
		}

		return $duplicates;
	}
}
