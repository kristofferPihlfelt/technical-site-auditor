<?php
/**
 * Performance Checker.
 *
 * Site-wide performance facts: plugin load, object cache, cron, head output
 * and front-end features read from the homepage HTML.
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
 * Settings and database facts are checked in check(); everything that has to
 * be read from the rendered front end is checked in check_site_wide(), from
 * the homepage HTML the scanner fetched as a logged-out visitor. That keeps the
 * markup checks honest: has_action( 'wp_head', ... ) answered in an admin or
 * cron request says nothing about what a visitor actually receives.
 */
class WTSA_Checker_Performance extends WTSA_Checker_Base {

	/**
	 * HTML of one published singular page, fetched lazily (false = not yet).
	 *
	 * @var string|false
	 */
	private $singular_html = false;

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
			'too_many_plugins'             => array(
				'title'       => __( 'Many active plugins', 'technical-site-auditor' ),
				'description' => __( 'The number of active plugins is above the threshold set in Settings. The count alone is not a fault, but every active plugin is code that loads on every request and has to be kept updated.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Go to Plugins → Installed Plugins and list what each active plugin is for. 2) Deactivate and delete plugins you no longer use or that duplicate a feature another plugin (or WordPress itself) already provides. 3) Replace groups of small single-purpose plugins with one well-maintained plugin where that makes sense. 4) Test the site after each removal. There is no magic number: a site with 40 well-built plugins can be faster than one with 10 heavy ones, so judge by what each plugin does, not by the count.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'inactive_plugins'             => array(
				'title'       => __( 'Inactive plugins installed', 'technical-site-auditor' ),
				'description' => __( 'Plugins are installed but not active. Their files stay on the server and can still be reached directly, even though WordPress does not run them.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Plugins → Installed Plugins, click "Inactive", and delete every plugin you do not plan to use again (Delete removes its files; some plugins also remove their settings). If you might need one later, note its name and settings first - reinstalling from the plugin directory is quick. On multisite, network-activated plugins are counted as active.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'jquery_migrate_loaded'        => array(
				'title'       => __( 'jQuery Migrate loaded', 'technical-site-auditor' ),
				'description' => __( 'The front end loads jQuery Migrate, a compatibility layer for code written for old jQuery versions.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Open your site with the browser console open (F12 → Console) and look for "JQMIGRATE" messages: they name code that still relies on removed jQuery features. 2) Update or replace the theme or plugins that cause them. 3) Then stop loading jQuery Migrate, for example with a performance plugin\'s "Remove jQuery Migrate" option or a snippet in a child theme\'s functions.php that removes "jquery-migrate" from the dependencies of the "jquery" script on the front end. 4) Test forms, sliders, menus and checkout afterwards; if something breaks, load it again.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_jquery_migrate',
			),
			'no_object_cache'              => array(
				'title'       => __( 'No persistent object cache', 'technical-site-auditor' ),
				'description' => __( 'WordPress is not using a persistent object cache (Redis, Memcached or similar), so cached data only lives for a single request.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Ask your host whether Redis or Memcached is available for your account - many managed hosts offer it in the hosting panel. 2) If it is, install the drop-in the host recommends (for Redis usually the "Redis Object Cache" plugin, then Settings → Redis → Enable Object Cache). 3) Confirm under Tools → Site Health → Info → "Constants"/"Object cache" that the persistent cache is in use. Small brochure sites behind a page cache gain little; stores, membership sites and busy admin areas gain the most. Do not install an object-cache drop-in without a running Redis/Memcached server behind it.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'wp_cron_on_request'           => array(
				'title'       => __( 'WP-Cron depends on visits and is falling behind', 'technical-site-auditor' ),
				'description' => __( 'Scheduled tasks are only started when someone visits the site, and some of them are more than an hour overdue. That usually means the site does not get enough traffic to run them on time.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Create a real cron job in your hosting panel (cPanel → Cron Jobs, Plesk → Scheduled Tasks, or ask your host) that runs every 5 minutes: wget -q -O - "https://example.com/wp-cron.php?doing_wp_cron" >/dev/null 2>&1 (replace example.com with your domain; "wp cron event run --due-now" via WP-CLI also works). 2) Once that job runs, add define( \'DISABLE_WP_CRON\', true ); to wp-config.php above the "That\'s all, stop editing!" line so visits no longer trigger cron. 3) Check Tools → Site Health again after a day. Do not set DISABLE_WP_CRON without the server job: scheduled posts, updates and emails would stop entirely.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'duplicate_functionality'      => array(
				'title'       => __( 'Overlapping plugins active', 'technical-site-auditor' ),
				'description' => __( 'More than one plugin of the same kind is active (for example two SEO, two page-cache or two firewall plugins). Plugins of the same kind usually hook the same output and settings and get in each other\'s way.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'For each category listed in the details: 1) decide which plugin you keep; 2) check whether the other one holds data you need (SEO titles, redirects, firewall rules) and use the kept plugin\'s import tool if it has one; 3) deactivate and delete the other plugin; 4) clear every cache and test the site. Running one page-cache plugin together with your host\'s own cache layer is normal - it is two caching plugins that conflict.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'emoji_scripts_loaded'         => array(
				'title'       => __( 'WordPress emoji scripts loaded', 'technical-site-auditor' ),
				'description' => __( 'The front end outputs WordPress\'s emoji detection: inline settings, a small loader and, in browsers that cannot draw a given emoji, the emoji script and images from WordPress.org\'s CDN.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Every current browser draws emoji natively, so the detection can go. Either enable the "Disable emojis" option in a performance plugin you already use, or add to a child theme\'s functions.php: remove_action( \'wp_head\', \'print_emoji_detection_script\', 7 ); remove_action( \'wp_print_styles\', \'print_emoji_styles\' ); Emoji typed in posts keep working. The saving per page is small (one inline script and, sometimes, one extra request).', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_emoji',
			),
			'oembed_enabled'               => array(
				'title'       => __( 'oEmbed discovery links output', 'technical-site-auditor' ),
				'description' => __( 'Your pages output oEmbed discovery links (<link type="application/json+oembed">), which let other sites embed your posts as rich cards.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep this if you want your posts to appear as embedded cards when someone pastes a link into another WordPress site, Slack, Discord or similar. To stop advertising it, add to a child theme\'s functions.php: remove_action( \'wp_head\', \'wp_oembed_add_discovery_links\' ); Leave the REST API oEmbed route alone - the block editor uses it to embed YouTube, Vimeo and other providers in your own posts. Embedding other services on your site keeps working either way.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_oembed',
			),
			'dashicons_frontend'           => array(
				'title'       => __( 'Dashicons loaded for visitors', 'technical-site-auditor' ),
				'description' => __( 'The Dashicons icon font stylesheet is loaded for logged-out visitors. WordPress only loads it for guests when a theme or plugin asks for it, so something on your site uses it on purpose.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Find out who enqueues it: view the page source and look at what loads right after "dashicons-css", or use the Query Monitor plugin (Scripts & Styles → dashicons, "Dependents"). 2) If the theme or plugin really shows Dashicons icons to visitors, keep it - removing it breaks those icons. 3) If it is enqueued for nothing, ask the vendor to load it only where needed, or use the plugin\'s own setting to stop it. Removing the "dashicons" style blindly also removes every stylesheet that depends on it, so do not deregister it site-wide.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'block_editor_css_frontend'    => array(
				'title'       => __( 'Full block library stylesheet on a page without blocks', 'technical-site-auditor' ),
				'description' => __( 'This classic theme on WordPress older than 6.9 loads the complete block library stylesheet (wp-block-library) on the homepage, although the page contains no block markup. WordPress 6.9 and later load block styles only for the blocks a page uses.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The best fix is to update WordPress to 6.9 or later, which loads block CSS on demand in classic themes. Until then, add to a child theme\'s functions.php: add_filter( \'should_load_separate_core_block_assets\', \'__return_true\' ); WordPress then loads each block\'s CSS only on pages that contain that block. Check a few pages built with blocks, and any block widgets, afterwards.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'rsd_link_enabled'             => array(
				'title'       => __( 'RSD link in header', 'technical-site-auditor' ),
				'description' => __( 'The page head contains the Really Simple Discovery link (rel="EditURI"), which advertises the XML-RPC endpoint to old desktop blogging clients.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add remove_action( \'wp_head\', \'rsd_link\' ); to a child theme\'s functions.php, or use the matching option in a performance or security plugin. Desktop editors that still use XML-RPC can be pointed at xmlrpc.php directly; the WordPress mobile apps do not need this link. The link is tiny, so this is a tidy-up, not a speed fix.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_rsd_link',
			),
			'shortlink_enabled'            => array(
				'title'       => __( 'Shortlink in header', 'technical-site-auditor' ),
				'description' => __( 'Pages output <link rel="shortlink"> pointing at the ?p=123 form of the URL. Few services read it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add remove_action( \'wp_head\', \'wp_shortlink_wp_head\' ); and, for the HTTP header version, remove_action( \'template_redirect\', \'wp_shortlink_header\', 11 ); to a child theme\'s functions.php. ?p=123 links keep working - only the tag is removed. This is a tidy-up with no measurable speed effect.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_shortlink',
			),
			'feed_links_enabled'           => array(
				'title'       => __( 'Feed discovery links in header', 'technical-site-auditor' ),
				'description' => __( 'The page head contains RSS feed discovery links (rel="alternate" type="application/rss+xml"). Feed readers and podcast apps use them to find your feed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep them if you publish a blog, news or podcast that people subscribe to. If the site has no feed meant for readers (a store or brochure site), remove them with remove_action( \'wp_head\', \'feed_links\', 2 ); and remove_action( \'wp_head\', \'feed_links_extra\', 3 ); in a child theme\'s functions.php. The /feed/ URL itself keeps working; only the discovery tags go.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_feed_links',
			),
			'global_styles_inline'         => array(
				'title'       => __( 'Very large inline global styles', 'technical-site-auditor' ),
				'description' => __( 'The inline global styles block (global-styles-inline-css) generated from theme.json is larger than 40 KB on the homepage. Normal sizes are 5-20 KB.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'The block is generated from the theme\'s theme.json and Appearance → Editor → Styles, and it is required for the page to look right - do not remove it. Make it smaller instead: 1) In a child theme\'s theme.json, turn off presets you do not use, for example "settings": { "color": { "defaultPalette": false, "defaultGradients": false, "defaultDuotone": false }, "typography": { "defaultFontSizes": false } }. 2) Remove unused custom palettes, gradients, font sizes and per-block style variations. 3) In Appearance → Editor → Styles → Revisions, check whether large custom CSS was pasted into Additional CSS. 4) Plugins that register many block style variations also add to it - deactivate them one at a time and compare.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'revisions_unlimited'          => array(
				'title'       => __( 'Post revisions unlimited', 'technical-site-auditor' ),
				'description' => __( 'WordPress keeps every revision of every post and page, because WP_POST_REVISIONS is not limited.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add define( \'WP_POST_REVISIONS\', 10 ); (or another number) to wp-config.php above the "That\'s all, stop editing!" line. Be aware that WordPress applies the limit to existing posts too: the next time a post is saved, its revisions beyond the limit are deleted permanently. Back up the database first if you rely on old revisions. Excess revisions on posts you never edit again stay until you clean them up separately.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'limit_revisions',
			),
			'comment_reply_js_loaded'      => array(
				'title'       => __( 'comment-reply script loaded without a comment form', 'technical-site-auditor' ),
				'description' => __( 'The homepage loads WordPress\'s comment-reply script, but there is no comment form on it. The script only does something on pages with threaded comments.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Load it only where it is needed. Add to a child theme\'s functions.php: add_action( \'wp_enqueue_scripts\', function () { if ( ! is_singular() || ! comments_open() || ! get_option( \'thread_comments\' ) ) { wp_dequeue_script( \'comment-reply\' ); } }, 100 ); Because the conditions mirror how WordPress decides it is needed, the script still loads on posts with open, threaded comments. Remove the snippet to undo. Many performance plugins offer the same as a toggle.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'conditional_comment_reply',
			),
			'self_pingbacks_enabled'       => array(
				'title'       => __( 'Self-pingbacks enabled', 'technical-site-auditor' ),
				'description' => __( 'Published posts link to other pages on this site and both pingback settings are on, so WordPress pings itself for each internal link when a post is published and adds a pingback to your own post. Whether the ping succeeds also depends on xmlrpc.php being reachable, which this check cannot verify.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Choose one: 1) Keep pingbacks from other sites but stop pinging yourself - hook the pre_ping action in a child theme\'s functions.php and remove every link whose host is your own (the "No Self Pings" plugin does exactly this). 2) Stop sending pings altogether: Settings → Discussion → uncheck "Attempt to notify any blogs linked to from the post". That setting only applies to new posts; existing posts keep their own setting. Then delete existing self-pingbacks under Comments → Pingbacks. Both changes are reversible.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_self_pingbacks',
			),
			'attachment_pages_enabled'     => array(
				'title'       => __( 'Attachment pages enabled', 'technical-site-auditor' ),
				'description' => __( 'Every uploaded file has its own public attachment page. Sites installed before WordPress 6.4 keep these pages on; new installs have them off.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WordPress has no setting screen for this. Set the core option wp_attachment_pages_enabled to 0: with WP-CLI run wp option update wp_attachment_pages_enabled 0, or open /wp-admin/options.php as an administrator, find wp_attachment_pages_enabled, set it to 0 and save. Attachment URLs then redirect to the file itself. SEO plugins (Yoast, Rank Math) have their own "redirect attachment URLs" option that does the same. Images in your posts are not affected.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_attachment_pages',
			),
			'speculative_loading_disabled' => array(
				'title'       => __( 'Speculative loading turned off', 'technical-site-auditor' ),
				'description' => __( 'WordPress 6.8 and later prefetch the page a visitor is about to open (speculation rules), but the homepage served to logged-out visitors has no speculation rules. A plugin, theme or snippet has switched the feature off.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Look for a "speculative loading", "prefetch" or "instant page" option in your performance or caching plugin, or a snippet that returns null from the wp_speculation_rules_configuration filter, and remove it. 2) If another plugin deliberately replaces it with its own prefetching, that is fine - leave it. 3) After the change, view the page source as a logged-out visitor and look for <script type="speculationrules">. WordPress only enables it for logged-out visitors on sites with pretty permalinks, and browsers without support simply ignore it.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'restore_speculative_loading',
			),
			'dom_too_large'                => array(
				'title'       => __( 'Very large DOM on the homepage', 'technical-site-auditor' ),
				'description' => __( 'The homepage HTML contains more elements than the threshold (1,500 by default). Large DOMs make style calculation, layout and every script that walks the page slower, especially on phones.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Find where the elements come from: in Chrome DevTools run document.querySelectorAll(\'*\').length in the Console, then collapse sections in the Elements panel. Common sources are mega menus duplicated for mobile, sliders with many hidden slides, page-builder sections nested several containers deep, long product grids and icon fonts rendered as inline SVG. 2) Show fewer items per section and paginate long lists. 3) Replace deeply nested builder layouts with simpler blocks or containers. 4) Render off-screen menus and tabs once instead of once per breakpoint.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run the settings- and database-based performance checks.
	 *
	 * Markup-based checks live in check_site_wide().
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// get_plugins() lives in an admin include that cron and WP-CLI scans
		// do not load; without it inactive_plugins would flip between scans.
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$active_plugins = $this->get_active_plugins();

		// Check 1: Count active plugins.
		$plugin_count = count( $active_plugins );
		$max_plugins  = (int) $this->threshold( 'max_plugins', 30 );

		if ( $plugin_count > $max_plugins ) {
			$issues[] = $this->create_issue(
				'too_many_plugins',
				home_url( '/' ),
				array(
					'count' => $plugin_count,
					'max'   => $max_plugins,
				)
			);
		}

		// Check 2: Inactive plugins - the installed plugins that are not in
		// the active list. Counting all minus active is wrong whenever the
		// active list holds stale entries or network-activated plugins.
		if ( function_exists( 'get_plugins' ) ) {
			$all_plugins = get_plugins();
			$inactive    = array_values( array_diff( array_keys( $all_plugins ), $active_plugins ) );

			if ( ! empty( $inactive ) ) {
				$items = array();

				foreach ( array_slice( $inactive, 0, 50 ) as $plugin_file ) {
					$items[] = array(
						'label' => isset( $all_plugins[ $plugin_file ]['Name'] ) ? $all_plugins[ $plugin_file ]['Name'] : $plugin_file,
						'url'   => admin_url( 'plugins.php?plugin_status=inactive' ),
					);
				}

				$issues[] = $this->create_issue(
					'inactive_plugins',
					home_url( '/' ),
					array(
						'count' => count( $inactive ),
						'items' => $items,
					)
				);
			}
		}

		// Check 3: Object cache.
		if ( ! wp_using_ext_object_cache() ) {
			$issues[] = $this->create_issue( 'no_object_cache', home_url( '/' ) );
		}

		// Check 4: WP-Cron triggered by visits AND demonstrably falling
		// behind. spawn_cron() is non-blocking, so visit-triggered cron is
		// not a fault in itself - only on sites where events run late.
		if ( ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) ) {
			$overdue = $this->count_overdue_cron_events( HOUR_IN_SECONDS );

			if ( $overdue > 0 ) {
				$issues[] = $this->create_issue(
					'wp_cron_on_request',
					home_url( '/' ),
					array(
						'overdue_events' => $overdue,
						'overdue_by'     => __( 'more than 1 hour', 'technical-site-auditor' ),
					)
				);
			}
		}

		// Check 5: Overlapping plugins - one issue listing every category.
		$duplicates = $this->detect_duplicate_functionality( $active_plugins );

		if ( ! empty( $duplicates ) ) {
			$names = function_exists( 'get_plugins' ) ? get_plugins() : array();
			$items = array();

			foreach ( $duplicates as $type => $plugins ) {
				$labels = array();
				foreach ( $plugins as $plugin_file ) {
					$labels[] = isset( $names[ $plugin_file ]['Name'] ) ? $names[ $plugin_file ]['Name'] : $plugin_file;
				}

				$items[] = array(
					/* translators: 1: plugin category (e.g. SEO), 2: comma-separated plugin names. */
					'label' => sprintf( __( '%1$s: %2$s', 'technical-site-auditor' ), $this->get_category_label( $type ), implode( ', ', $labels ) ),
					'url'   => admin_url( 'plugins.php?plugin_status=active' ),
				);
			}

			$issues[] = $this->create_issue(
				'duplicate_functionality',
				home_url( '/' ),
				array(
					'count'      => count( $duplicates ),
					'categories' => array_keys( $duplicates ),
					'items'      => $items,
				)
			);
		}

		// Check 6: Revisions unlimited (core always defines WP_POST_REVISIONS).
		// Skip when the limit_revisions fixer already caps revisions through
		// the wp_revisions_to_keep filter.
		if ( defined( 'WP_POST_REVISIONS' ) && true === WP_POST_REVISIONS && ! get_option( 'wtsa_limit_revisions' ) && $this->revisions_effectively_unlimited() ) {
			$issues[] = $this->create_issue( 'revisions_unlimited', home_url( '/' ) );
		}

		// Check 7: Attachment pages (WP 6.4+). Fresh installs get '0'; sites
		// upgraded from pre-6.4 were grandfathered in with '1'.
		if ( version_compare( get_bloginfo( 'version' ), '6.4', '>=' ) && get_option( 'wp_attachment_pages_enabled' ) ) {
			$issues[] = $this->create_issue( 'attachment_pages_enabled', home_url( '/' ) );
		}

		// Check 8: Self-pingbacks.
		$issues = array_merge( $issues, $this->check_self_pingbacks( $active_plugins ) );

		return $issues;
	}

	/**
	 * Run the markup-based checks against the homepage the scanner fetched.
	 *
	 * Called once per scan by WTSA_Scanner with home_url, home_html,
	 * home_headers, home_status, deadline, ... Nothing here falls back to
	 * has_action() or option values: when the homepage could not be fetched,
	 * the markup checks are simply skipped.
	 *
	 * @param array $context Site-wide context.
	 * @return array Array of issues.
	 */
	public function check_site_wide( $context ) {
		$issues = array();
		$html   = ( is_array( $context ) && isset( $context['home_html'] ) ) ? (string) $context['home_html'] : '';
		$status = ( is_array( $context ) && isset( $context['home_status'] ) ) ? (int) $context['home_status'] : 200;
		$home   = home_url( '/' );

		if ( '' === $html || $status >= 400 || false === stripos( $html, '<head' ) ) {
			return $issues;
		}

		$head = $this->extract_head( $html );

		// jQuery Migrate: the actual script tag (the handle is registered on
		// every site, so registration says nothing).
		if ( preg_match( '/<script[^>]+src=["\'][^"\']*jquery-migrate(?:\.min)?\.js/i', $html ) ) {
			$issues[] = $this->create_issue( 'jquery_migrate_loaded', $home );
		}

		// Emoji detection: WP 6.4+ prints inline JSON settings
		// (id="wp-emoji-settings") plus a module loader; older versions print
		// _wpemojiSettings and wp-emoji-release.min.js.
		if ( preg_match( '/wp-emoji-settings|_wpemojiSettings|wp-emoji-release\.min\.js|wp-emoji-loader/i', $html ) ) {
			$issues[] = $this->create_issue( 'emoji_scripts_loaded', $home );
		}

		// Dashicons for a logged-out visitor: core never does this on its own.
		if ( preg_match( '/<link[^>]+(?:id=["\']dashicons-css["\']|href=["\'][^"\']*dashicons(?:\.min)?\.css)/i', $html ) ) {
			$issues[] = $this->create_issue( 'dashicons_frontend', $home );
		}

		// Full block library stylesheet: only a fault on WP < 6.9 with a
		// classic theme, on a page that contains no block markup.
		$wp_version = get_bloginfo( 'version' );
		$is_block   = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		if ( version_compare( $wp_version, '6.9', '<' ) && ! $is_block &&
			preg_match( '/<link[^>]+id=["\']wp-block-library-css["\']/i', $html ) &&
			! preg_match( '/class=["\'][^"\']*\bwp-block-/i', $this->extract_body( $html ) ) ) {
			$issues[] = $this->create_issue( 'block_editor_css_frontend', $home );
		}

		// Global styles: only when the inline block is genuinely large.
		$max_kb = (int) $this->threshold( 'max_global_styles_kb', 40 );
		if ( preg_match( '/<style[^>]+id=["\']global-styles-inline-css["\'][^>]*>(.*?)<\/style>/is', $html, $gs ) ) {
			$size = strlen( $gs[1] );
			if ( $size > $max_kb * 1024 ) {
				$issues[] = $this->create_issue(
					'global_styles_inline',
					$home,
					array(
						'size_kb'      => round( $size / 1024, 1 ),
						'threshold_kb' => $max_kb,
					)
				);
			}
		}

		// Head links. RSD and feed links are printed on every page, so the
		// homepage is representative for them.
		if ( preg_match( '/<link[^>]+rel=["\']EditURI["\']/i', $head ) ) {
			$issues[] = $this->create_issue( 'rsd_link_enabled', $home );
		}

		if ( preg_match( '/<link[^>]+type=["\']application\/(?:rss|atom)\+xml["\']/i', $head ) ) {
			$issues[] = $this->create_issue( 'feed_links_enabled', $home );
		}

		// Shortlink and oEmbed discovery links are only printed on singular
		// pages. Use the homepage when it is one; otherwise look at one
		// published post.
		$singular_head = $head;
		if ( ! preg_match( '/<link[^>]+rel=["\']shortlink["\']|application\/json\+oembed/i', $head ) ) {
			$singular_head = $this->extract_head( $this->get_singular_html( $context ) );
		}

		if ( preg_match( '/<link[^>]+rel=["\']shortlink["\']/i', $singular_head ) ) {
			$issues[] = $this->create_issue( 'shortlink_enabled', $home );
		}

		if ( preg_match( '/<link[^>]+type=["\']application\/json\+oembed["\']/i', $singular_head ) ) {
			$issues[] = $this->create_issue( 'oembed_enabled', $home );
		}

		// comment-reply.js on a page with no comment form.
		if ( preg_match( '/<script[^>]+(?:id=["\']comment-reply-js["\']|src=["\'][^"\']*comment-reply(?:\.min)?\.js)/i', $html ) &&
			! $this->html_has_comment_form( $html ) ) {
			$issues[] = $this->create_issue(
				'comment_reply_js_loaded',
				$home,
				array(
					'checked_url' => $home,
				)
			);
		}

		// Speculative loading (WP 6.8+): on by default for logged-out
		// visitors on sites with pretty permalinks.
		// Not on a front page at the scanner's 2 MB limit: core prints the
		// rules in the footer, which was cut off.
		if ( version_compare( $wp_version, '6.8', '>=' ) && get_option( 'permalink_structure' ) &&
			strlen( $html ) < ( 2 * MB_IN_BYTES - KB_IN_BYTES ) &&
			! preg_match( '/<script[^>]+type=["\']speculationrules["\']/i', $html ) &&
			! $this->header_present( $context, 'speculation-rules' ) ) {
			$issues[] = $this->create_issue( 'speculative_loading_disabled', $home );
		}

		// DOM size.
		$issues = array_merge( $issues, $this->check_dom_size( $html, $home ) );

		return $issues;
	}

	/**
	 * Active plugin files, including network-activated ones on multisite.
	 *
	 * @return array Plugin basenames.
	 */
	private function get_active_plugins() {
		$active_plugins = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$network_plugins = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
			$active_plugins  = array_merge( $active_plugins, $network_plugins );
		}

		return array_values( array_unique( array_filter( array_map( 'strval', $active_plugins ) ) ) );
	}

	/**
	 * Whether a post would keep unlimited revisions after every filter.
	 *
	 * Asks wp_revisions_to_keep() for a throw-away post object so a limit set
	 * through the wp_revisions_to_keep filters (by a plugin or this plugin's
	 * own fix) is respected.
	 *
	 * @return bool True when the effective limit is unlimited (-1).
	 */
	private function revisions_effectively_unlimited() {
		if ( ! function_exists( 'wp_revisions_to_keep' ) || ! class_exists( 'WP_Post' ) ) {
			return true;
		}

		$post = new WP_Post(
			(object) array(
				'ID'        => 0,
				'post_type' => 'post',
			)
		);

		return -1 === (int) wp_revisions_to_keep( $post );
	}

	/**
	 * Count cron events that are overdue by more than a given age.
	 *
	 * @param int $min_age Seconds an event must be past due.
	 * @return int Number of overdue events.
	 */
	private function count_overdue_cron_events( $min_age ) {
		if ( ! function_exists( '_get_cron_array' ) ) {
			return 0;
		}

		$crons = _get_cron_array();

		if ( ! is_array( $crons ) ) {
			return 0;
		}

		$limit = time() - (int) $min_age;
		$count = 0;

		foreach ( $crons as $timestamp => $hooks ) {
			if ( (int) $timestamp >= $limit ) {
				break; // The cron array is sorted by timestamp.
			}
			if ( is_array( $hooks ) ) {
				foreach ( $hooks as $events ) {
					$count += is_array( $events ) ? count( $events ) : 0;
				}
			}
		}

		return $count;
	}

	/**
	 * Inspect the DOM size of the homepage.
	 *
	 * @param string $html Homepage HTML.
	 * @param string $home Home URL.
	 * @return array Issues found.
	 */
	private function check_dom_size( $html, $home ) {
		if ( ! class_exists( 'DOMDocument' ) || strlen( $html ) > 3 * 1024 * 1024 ) {
			return array();
		}

		$dom      = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $dom->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOWARNING | LIBXML_NOERROR );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		if ( ! $loaded ) {
			return array();
		}

		$body = $dom->getElementsByTagName( 'body' )->item( 0 );
		if ( ! $body ) {
			return array();
		}

		$count = $body->getElementsByTagName( '*' )->length + 1;
		$max   = (int) $this->threshold( 'max_dom_nodes', 1500 );

		if ( $count <= $max ) {
			return array();
		}

		return array(
			$this->create_issue(
				'dom_too_large',
				$home,
				array(
					'elements'  => $count,
					'threshold' => $max,
				)
			),
		);
	}

	/**
	 * Whether a response header is present in the site-wide context.
	 *
	 * @param array  $context Site-wide context.
	 * @param string $name    Lower-case header name.
	 * @return bool
	 */
	private function header_present( $context, $name ) {
		if ( empty( $context['home_headers'] ) ) {
			return false;
		}

		$headers = $context['home_headers'];
		if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
			$headers = $headers->getAll();
		}

		if ( ! is_array( $headers ) && ! $headers instanceof ArrayAccess ) {
			return false;
		}

		foreach ( $headers as $key => $value ) {
			if ( strtolower( (string) $key ) === $name ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Return the <head> section of a document (or the whole string when no
	 * closing head tag exists).
	 *
	 * @param string $html HTML document.
	 * @return string
	 */
	private function extract_head( $html ) {
		$html = (string) $html;
		$pos  = stripos( $html, '</head>' );

		return false === $pos ? $html : substr( $html, 0, $pos );
	}

	/**
	 * Return the <body> section of a document.
	 *
	 * @param string $html HTML document.
	 * @return string
	 */
	private function extract_body( $html ) {
		$pos = stripos( $html, '<body' );

		return false === $pos ? $html : substr( $html, $pos );
	}

	/**
	 * Fetch the HTML of one published post (or page) once per scan.
	 *
	 * Only used when the homepage is not a singular page, for head output
	 * WordPress prints on singular pages only. Honours the scan deadline.
	 *
	 * @param array $context Site-wide context.
	 * @return string HTML, or '' when unavailable.
	 */
	private function get_singular_html( $context ) {
		if ( false !== $this->singular_html ) {
			return $this->singular_html;
		}

		$this->singular_html = '';

		if ( ! empty( $context['deadline'] ) && time() > (int) $context['deadline'] - 10 ) {
			return '';
		}

		$posts = get_posts(
			array(
				'post_type'        => array( 'post', 'page' ),
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => 1,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_post__not_in
				'post__not_in'     => array_filter( array( (int) get_option( 'page_on_front' ), (int) get_option( 'page_for_posts' ) ) ),
			)
		);

		if ( empty( $posts ) ) {
			return '';
		}

		$url = get_permalink( (int) $posts[0] );
		if ( empty( $url ) ) {
			return '';
		}

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 8,
				'redirection' => 2,
				'sslverify'   => false,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$this->singular_html = (string) wp_remote_retrieve_body( $response );

		return $this->singular_html;
	}

	/**
	 * Whether HTML contains a comment form.
	 *
	 * @param string $html HTML to inspect.
	 * @return bool True when a comment form was found.
	 */
	private function html_has_comment_form( $html ) {
		return (bool) preg_match(
			'/id=["\'](?:commentform|respond)["\']|class=["\'][^"\']*\b(?:comment-(?:form|respond)|wp-block-post-comments-form)\b/i',
			$html
		);
	}

	/**
	 * Check whether the site can pingback itself.
	 *
	 * Requires all of: incoming pings accepted (default_ping_status), outgoing
	 * pings attempted (default_pingback_flag - without it WordPress never
	 * sends a ping at all, so no self-ping is possible), at least one
	 * published post whose content links to this same site, and no plugin
	 * already suppressing self-pings.
	 *
	 * @param array $active_plugins Active plugin files.
	 * @return array Issues found.
	 */
	private function check_self_pingbacks( $active_plugins ) {
		$issues = array();

		if ( 'open' !== get_option( 'default_ping_status' ) ) {
			return $issues;
		}

		// No outgoing pings means no self-pings, whatever else is set.
		if ( ! get_option( 'default_pingback_flag' ) ) {
			return $issues;
		}

		// Fixes that remove the pingback path outright: "Disable pingbacks"
		// unsets pingback.ping, "Disable comments" forces pings_open false,
		// "Disable self-pingbacks" filters pre_ping. "Disable XML-RPC" is not
		// one of them - it only filters authenticated methods.
		if ( get_option( 'wtsa_disable_pingbacks' ) || get_option( 'wtsa_disable_comments' ) || get_option( 'wtsa_disable_self_pingbacks' ) ) {
			return $issues;
		}

		if ( $this->has_self_ping_plugin( $active_plugins ) ) {
			return $issues;
		}

		$internal_linking_posts = $this->count_posts_linking_to_self();

		if ( $internal_linking_posts < 1 ) {
			return $issues;
		}

		$issues[] = $this->create_issue(
			'self_pingbacks_enabled',
			home_url( '/' ),
			array(
				'posts_with_internal_links' => $internal_linking_posts,
				'capped_at'                 => 100,
			)
		);

		return $issues;
	}

	/**
	 * Whether a plugin that suppresses self-pings is active.
	 *
	 * @param array $active_plugins Active plugin files.
	 * @return bool True when self-pings are already handled.
	 */
	private function has_self_ping_plugin( $active_plugins ) {
		$plugins = array(
			'no-self-ping/no-self-ping.php',
			'no-self-pings/no-self-pings.php',
			'disable-self-pingbacks/disable-self-pingbacks.php',
		);

		foreach ( $plugins as $plugin ) {
			if ( in_array( $plugin, $active_plugins, true ) ) {
				return true;
			}
		}

		return has_action( 'pre_ping' ) ? true : false;
	}

	/**
	 * Count published posts whose content links back to this site.
	 *
	 * Self-pings are triggered by links (href) inside post_content, so only
	 * href attributes are matched - an image src pointing at the uploads
	 * folder never generates a ping. The inner LIMIT keeps the scan cheap.
	 *
	 * @return int Number of matching posts (capped at 100).
	 */
	private function count_posts_linking_to_self() {
		global $wpdb;

		$host = wp_parse_url( home_url(), PHP_URL_HOST );

		if ( empty( $host ) ) {
			return 0;
		}

		$likes = array();
		foreach ( array( '"', "'" ) as $quote ) {
			foreach ( array( 'https://', 'http://', '//' ) as $scheme ) {
				$likes[] = '%' . $wpdb->esc_like( 'href=' . $quote . $scheme . $host . '/' ) . '%';
			}
		}

		$where = implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT ID FROM {$wpdb->posts}
					WHERE post_status = 'publish'
					AND post_type IN ( 'post', 'page' )
					AND ( {$where} )
					LIMIT 100
				) AS linking_posts",
				$likes
			)
		);
		// phpcs:enable

		return (int) $count;
	}

	/**
	 * Human label for a duplicate-functionality category.
	 *
	 * @param string $type Category key.
	 * @return string
	 */
	private function get_category_label( $type ) {
		$labels = array(
			'seo'          => __( 'SEO', 'technical-site-auditor' ),
			'cache'        => __( 'Page cache', 'technical-site-auditor' ),
			'security'     => __( 'Security / firewall', 'technical-site-auditor' ),
			'optimization' => __( 'Asset optimization', 'technical-site-auditor' ),
		);

		return isset( $labels[ $type ] ) ? $labels[ $type ] : $type;
	}

	/**
	 * Detect plugins with overlapping functionality.
	 *
	 * Only categories where two active plugins genuinely compete for the same
	 * output are listed. Two backup plugins are redundant but do not conflict,
	 * so backups are not a category.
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
				'slim-seo/slim-seo.php',
			),
			'cache'        => array(
				'wp-super-cache/wp-cache.php',
				'w3-total-cache/w3-total-cache.php',
				'wp-rocket/wp-rocket.php',
				'litespeed-cache/litespeed-cache.php',
				'wp-fastest-cache/wpFastestCache.php',
				'cache-enabler/cache-enabler.php',
				'comet-cache/comet-cache.php',
				'breeze/breeze.php',
				'sg-cachepress/sg-cachepress.php',
			),
			'security'     => array(
				'wordfence/wordfence.php',
				'better-wp-security/better-wp-security.php',
				'sucuri-scanner/sucuri.php',
				'all-in-one-wp-security-and-firewall/wp-security.php',
				'wp-cerber/wp-cerber.php',
				'defender-security/wp-defender.php',
			),
			'optimization' => array(
				'perfmatters/perfmatters.php',
				'wp-asset-clean-up/wpacu.php',
				'fast-velocity-minify/fvm.php',
				'asset-cleanup/asset-cleanup.php',
				'autoptimize/autoptimize.php',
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
