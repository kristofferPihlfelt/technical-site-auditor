<?php
/**
 * Frontend runtime loader.
 *
 * =============================================================================
 * WHY THIS CLASS EXISTS
 * =============================================================================
 *
 * Before this class, every single frontend page load parsed the whole plugin:
 * all checker classes, all fixer classes, the scanner, the database layer, the
 * backup/restore subsystem and the issue catalogue - roughly 100 files and
 * 1.7 MB of PHP - even though a visitor never triggers any of it.
 *
 * A visitor only needs one thing: the small runtime hooks that a handful of
 * fixer files register at file scope (disable emoji, lazy-load iframes, the
 * `wp_revisions_to_keep` filter, the CSP header, ...). Those hooks live in the
 * fixer files next to the fixer classes, and each one is gated behind its own
 * `wtsa_*` option.
 *
 * WTSA_Runtime knows which option belongs to which fixer file and loads ONLY
 * the files whose fix is actually switched on. Nothing else is touched.
 *
 * =============================================================================
 * WHY THE FIXER FILE IS LOADED INSTEAD OF THE HOOK BEING RE-IMPLEMENTED HERE
 * =============================================================================
 *
 * The runtime callbacks are deliberately NOT copied into this class:
 *
 * 1. Zero divergence. The fixer file stays the single source of truth, so a
 *    change to a runtime callback can never silently disagree with a copy.
 * 2. No double registration. WTSA_Unified_Optimizer::runtime_map() may only
 *    contain options that do NOT appear in fix_map() below, so exactly one of
 *    the two registers any given behaviour. Copying a callback here would
 *    break that rule from the other direction. (An earlier version of this
 *    note described per-callback `function_exists()` guards in the optimizer;
 *    those are gone - the disjointness rule replaced them.)
 *
 * Loading the file for an ACTIVE fix reproduces today's behaviour byte for
 * byte; the saving comes from never loading the ~50 files whose fix is off.
 *
 * =============================================================================
 * ADDING A NEW RUNTIME FIX
 * =============================================================================
 *
 * If a fixer file registers a hook at file scope, add its option name and file
 * to fix_map() below. If it does not (the fix only runs from the admin/AJAX
 * side), do nothing - it must not be loaded on the frontend.
 *
 * @package WTSA
 * @since 3.2.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Runtime class.
 *
 * Loads the frontend runtime hooks of active fixes and nothing else.
 */
class WTSA_Runtime {

	/**
	 * Autoloaded option caching the list of currently active runtime fixes.
	 *
	 * Holds array( 'version' => WTSA_VERSION, 'fixes' => array( option, ... ) )
	 * where every entry of 'fixes' is a key of fix_map(). It is a pure cache:
	 * deleting it is always safe, the next request rebuilds it.
	 *
	 * @var string
	 */
	const ACTIVE_CACHE_OPTION = 'wtsa_active_runtime_fixes';

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * fix_map() filtered to the fixer files that exist in this build.
	 *
	 * Computed once per request (one file_exists() per distinct file).
	 *
	 * @var array<string,string>|null
	 */
	private static $existing_map = null;

	/**
	 * Whether the cache invalidation hooks have been registered.
	 *
	 * @var bool
	 */
	private static $invalidation_registered = false;

	/**
	 * Map of fix option name => fixer file that registers its runtime hook.
	 *
	 * Every entry here is a fixer file with a file-scope add_action() /
	 * add_filter(). Several options can share one file (e.g. the cleanup and
	 * wp_head cleanup bundles); the file is loaded once if any of them is on.
	 *
	 * @return array<string,string> Option name => file name in includes/fixers/.
	 */
	public static function fix_map() {
		if ( null !== self::$existing_map ) {
			return self::$existing_map;
		}

		$map = array(
			// the_content filter.
			'wtsa_add_noopener'                     => 'class-fixer-add-noopener.php',

			// wp_head action.
			'wtsa_preconnect_hints'                 => 'class-fixer-add-preconnect.php',

			// send_headers action.
			'wtsa_security_headers_php'             => 'class-fixer-add-security-headers.php',

			// Header fixes that default to PHP delivery (send_headers) so they
			// work on nginx/IIS too, not just Apache with .htaccess.
			'wtsa_add_hsts_header'                  => 'class-fixer-add-hsts.php',
			'wtsa_hide_php_version'                 => 'class-fixer-hide-php-version.php',

			// init action (template_redirect, rest_endpoints, users sitemap,
			// oEmbed author_url). 3.3 merged three fixes into this one; the
			// three pre-3.3 options keep loading the file (and are read by it)
			// until WTSA_Fixer_Block_User_Enumeration migrates them.
			'wtsa_block_user_enumeration'           => 'class-fixer-block-user-enum.php',
			'wtsa_block_user_enum'                  => 'class-fixer-block-user-enum.php',
			'wtsa_disable_rest_users'               => 'class-fixer-block-user-enum.php',
			'wtsa_block_author_enumeration'         => 'class-fixer-block-user-enum.php',

			// init action - one bundle, six independent toggles.
			'wtsa_disable_comments'                 => 'class-fixer-cleanup.php',
			'wtsa_disable_pingbacks'                => 'class-fixer-cleanup.php',
			'wtsa_clean_dashboard_widgets'          => 'class-fixer-cleanup.php',
			'wtsa_simplify_admin_bar'               => 'class-fixer-cleanup.php',
			'wtsa_unregister_unused_widgets'        => 'class-fixer-cleanup.php',
			'wtsa_restrict_rest_api'                => 'class-fixer-cleanup.php',

			// send_headers action.
			'wtsa_csp_upgrade_insecure'             => 'class-fixer-csp-upgrade-insecure.php',

			// script_loader_tag filter.
			'wtsa_defer_scripts'                    => 'class-fixer-defer-scripts.php',

			// wp_sitemaps_enabled filter.
			'wtsa_disable_core_sitemap'             => 'class-fixer-disable-core-sitemap.php',

			// init action.
			'wtsa_disable_emoji'                    => 'class-fixer-disable-emoji.php',

			// file_mod_allowed + map_meta_cap filters.
			'wtsa_file_editing_disabled'            => 'class-fixer-disable-file-editing.php',

			// wp_default_scripts action.
			'wtsa_jquery_migrate_disabled'          => 'class-fixer-disable-jquery-migrate.php',

			// init action.
			'wtsa_disable_oembed'                   => 'class-fixer-disable-oembed.php',

			// xmlrpc_enabled + wp_headers filters; 403 on xmlrpc.php (init).
			'wtsa_xmlrpc_disabled'                  => 'class-fixer-disable-xmlrpc.php',

			// style_loader_src filter.
			'wtsa_font_display_swap'                => 'class-fixer-font-display.php',

			// init action.
			'wtsa_hide_versions'                    => 'class-fixer-hide-versions.php',
			// Pre-3.3 remove_generator option, read by the same file until
			// WTSA_Fixer_Hide_Versions migrates it.
			'wtsa_remove_generator'                 => 'class-fixer-hide-versions.php',

			// init action.
			'wtsa_lazy_load_iframes'                => 'class-fixer-lazy-load-iframes.php',

			// wp_revisions_to_keep filter.
			'wtsa_limit_revisions'                  => 'class-fixer-limit-revisions.php',

			// action_scheduler_retention_period filter (init:1 guarded).
			'wtsa_clean_action_scheduler'           => 'class-fixer-clean-action-scheduler.php',

			// robots_txt filters (init:1 guarded). The AI crawler fix's
			// state IS its policy array (empty/absent = writes nothing).
			'wtsa_add_sitemap_to_robots'            => 'class-fixer-add-sitemap-to-robots.php',
			'wtsa_ai_crawler_policy'                => 'class-fixer-manage-ai-crawlers.php',

			// init action - two independent toggles.
			'wtsa_disable_application_passwords'    => 'class-fixer-security-extras.php',

			// template_redirect (priority 0): http:// and www twin -> home_url().
			'wtsa_force_https_redirect'             => 'class-fixer-force-https-redirect.php',

			// wp_headers + send_headers: drop X-XSS-Protection / Expect-CT.
			'wtsa_remove_deprecated_headers'        => 'class-fixer-remove-deprecated-headers.php',

			// display_errors off at file load (init). Free set.
			'wtsa_hide_php_errors'                  => 'class-fixer-hide-php-errors.php',

			// wp_robots filter (noindex) and wp_head action (canonical) - four
			// independent toggles.
			'wtsa_noindex_empty_taxonomy'           => 'class-fixer-seo-noindex.php',
			'wtsa_noindex_attachments'              => 'class-fixer-seo-noindex.php',
			'wtsa_noindex_empty_product_cat'        => 'class-fixer-seo-noindex.php',
			'wtsa_add_canonical'                    => 'class-fixer-seo-noindex.php',

			// wp_enqueue_scripts.
			'wtsa_wc_conditional_assets'            => 'class-fixer-woocommerce-performance.php',

			// init action - three independent toggles.
			'wtsa_disable_feed_links'               => 'class-fixer-wp-head-cleanup.php',
			'wtsa_disable_rsd_link'                 => 'class-fixer-wp-head-cleanup.php',
			'wtsa_disable_shortlink'                => 'class-fixer-wp-head-cleanup.php',

			// 3.3 fixes.
			// image_editor_output_format filter (REST uploads take this path).
			'wtsa_enable_webp_output'               => 'class-fixer-enable-webp-output.php',
			// language_attributes filter.
			'wtsa_fix_html_lang'                    => 'class-fixer-fix-html-lang.php',
			// wp_head + wp_body_open actions.
			'wtsa_add_skip_link'                    => 'class-fixer-add-skip-link.php',
			// pre_ping action (pings can run in an ALTERNATE_WP_CRON visitor request).
			'wtsa_disable_self_pingbacks'           => 'class-fixer-disable-self-pingbacks.php',
			// wp_enqueue_scripts.
			'wtsa_conditional_comment_reply'        => 'class-fixer-conditional-comment-reply.php',
			'wtsa_disable_wc_blocks'                => 'class-fixer-disable-wc-blocks.php',
			// wp_robots filter + template_redirect header.
			'wtsa_noindex_wc_pages'                 => 'class-fixer-noindex-wc-pages.php',
			// wp_speculation_rules_configuration filter + wp_footer.
			'wtsa_restore_speculative_loading'      => 'class-fixer-restore-speculative-loading.php',
			// wp_robots filter (search), template_redirect (author archive),
			// after_setup_theme / direct add_theme_support + wp_head fallback
			// (title-tag) - three independent toggles.
			'wtsa_noindex_search_results'           => 'class-fixer-seo-visibility.php',
			'wtsa_redirect_author_archive'          => 'class-fixer-seo-visibility.php',
			'wtsa_add_title_tag_support'            => 'class-fixer-seo-visibility.php',
			// wp_robots filter on date and post-format archives (3.4).
			'wtsa_noindex_date_archives'            => 'class-fixer-seo-visibility.php',
			// the_content filter (3.4).
			'wtsa_add_sponsored_rel'                => 'class-fixer-add-sponsored-rel.php',
		);

		// Only files that exist in THIS build. The free build does not ship
		// the Pro fixer files (build-config exclude_from_free), so after a
		// downgrade a Pro fix's option must neither count as an active
		// runtime fix nor make get_optimizer_type() call it 'runtime'. The
		// Pro fix simply stops applying - the deactivation warning says so.
		if ( null === self::$existing_map ) {
			$dir = WTSA_PLUGIN_DIR . 'includes/fixers/';

			self::$existing_map = array();

			foreach ( $map as $option => $file ) {
				if ( file_exists( $dir . $file ) ) {
					self::$existing_map[ $option ] = $file;
				}
			}
		}

		return self::$existing_map;
	}

	/**
	 * Load the runtime hooks of every active fix.
	 *
	 * Must run at the same point in the request that WTSA_Fixer_Manager used
	 * to run (wtsa_init on `init`, priority 5) so the file-scope hooks are in
	 * place before `init` callbacks and before WTSA_Unified_Optimizer decides
	 * whether it needs to register its own duplicates.
	 *
	 * @return void
	 */
	public static function boot() {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		$active = self::get_active_fixes();

		if ( empty( $active ) ) {
			return;
		}

		$map   = self::fix_map();
		$files = array();

		foreach ( $active as $option ) {
			if ( isset( $map[ $option ] ) ) {
				$files[ $map[ $option ] ] = true;
			}
		}

		if ( empty( $files ) ) {
			return;
		}

		$dir = WTSA_PLUGIN_DIR . 'includes/fixers/';

		// Every fixer file declares classes extending the base class.
		require_once $dir . 'class-fixer-base.php';

		foreach ( array_keys( $files ) as $file ) {
			$path = $dir . $file;

			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}

		/**
		 * Fires after the frontend runtime hooks have been loaded.
		 *
		 * @since 3.2.0
		 *
		 * @param array $active Option names of the active runtime fixes.
		 */
		do_action( 'wtsa_runtime_loaded', $active );
	}

	/**
	 * Get the list of active runtime fixes (option names).
	 *
	 * Served from a single autoloaded aggregate option so a frontend request
	 * needs one option read instead of one per known fix. Rebuilds itself when
	 * the cache is missing, so it is always safe to delete.
	 *
	 * @return string[] Active fix option names.
	 */
	public static function get_active_fixes() {
		$cached = get_option( self::ACTIVE_CACHE_OPTION, null );

		// The cache is stamped with the plugin version so an update that adds
		// a new runtime fix to fix_map() cannot be served a stale list.
		if ( is_array( $cached )
			&& isset( $cached['version'], $cached['fixes'] )
			&& WTSA_VERSION === $cached['version']
			&& is_array( $cached['fixes'] )
		) {
			return $cached['fixes'];
		}

		return self::refresh_active_cache();
	}

	/**
	 * Rebuild and store the active runtime fix cache.
	 *
	 * Call this from anywhere a `wtsa_*` fix option is written outside of the
	 * options API (direct SQL, imports, ...). Regular update_option() /
	 * delete_option() writes are picked up automatically - see
	 * register_cache_invalidation().
	 *
	 * @return string[] The freshly built list of active fix option names.
	 */
	public static function refresh_active_cache() {
		$alloptions = function_exists( 'wp_load_alloptions' ) ? wp_load_alloptions() : array();
		$alloptions = is_array( $alloptions ) ? $alloptions : array();

		$active = array();

		foreach ( self::fix_map() as $option => $file ) {
			if ( array_key_exists( $option, $alloptions ) ) {
				// Autoloaded: already in memory, no query.
				$value = $alloptions[ $option ];
			} else {
				// Not autoloaded (or no alloptions cache): ask the options API.
				$value = get_option( $option, false );
			}

			if ( ! empty( $value ) && 'no' !== $value ) {
				$active[] = $option;
			}
		}

		$active = array_values( array_unique( $active ) );

		update_option(
			self::ACTIVE_CACHE_OPTION,
			array(
				'version' => WTSA_VERSION,
				'fixes'   => $active,
			),
			true
		);

		return $active;
	}

	/**
	 * Drop the cached list so the next request rebuilds it.
	 *
	 * @return void
	 */
	public static function invalidate_active_cache() {
		delete_option( self::ACTIVE_CACHE_OPTION );
	}

	/**
	 * Keep the aggregate cache in sync with the individual fix options.
	 *
	 * Hooking the options API means no fixer, optimizer or admin code has to
	 * know this cache exists.
	 *
	 * @return void
	 */
	public static function register_cache_invalidation() {
		if ( self::$invalidation_registered ) {
			return;
		}

		self::$invalidation_registered = true;

		add_action( 'added_option', array( __CLASS__, 'maybe_invalidate_cache' ), 10, 1 );
		add_action( 'updated_option', array( __CLASS__, 'maybe_invalidate_cache' ), 10, 1 );
		add_action( 'deleted_option', array( __CLASS__, 'maybe_invalidate_cache' ), 10, 1 );
	}

	/**
	 * Invalidate the cache when a mapped fix option changes.
	 *
	 * @param string $option Option name that was added/updated/deleted.
	 * @return void
	 */
	public static function maybe_invalidate_cache( $option ) {
		if ( self::ACTIVE_CACHE_OPTION === $option ) {
			return;
		}

		$map = self::fix_map();

		if ( isset( $map[ $option ] ) ) {
			self::invalidate_active_cache();
		}
	}

	/**
	 * Whether any optimization state exists that the Unified Optimizer would
	 * act on during a frontend request.
	 *
	 * The optimizer registers its runtime hooks per active item, so with no
	 * active item its 96 KB of code has nothing to do and can stay unparsed.
	 *
	 * Deliberately implemented as a deny-list over the already-in-memory
	 * autoloaded options rather than an allow-list of item names: a fix added
	 * later is then picked up automatically, and the worst case of an unknown
	 * bookkeeping option is that the optimizer is loaded when it need not be.
	 *
	 * @return bool
	 */
	public static function has_active_optimizations() {
		if ( ! empty( self::get_active_fixes() ) ) {
			return true;
		}

		if ( ! function_exists( 'wp_load_alloptions' ) ) {
			return true;
		}

		$alloptions = wp_load_alloptions();

		if ( ! is_array( $alloptions ) ) {
			return true;
		}

		$ignored = self::non_fix_options();

		foreach ( $alloptions as $name => $value ) {
			if ( 0 !== strncmp( $name, 'wtsa_', 5 ) ) {
				continue;
			}

			if ( isset( $ignored[ $name ] ) ) {
				continue;
			}

			// Dynamically named bookkeeping options.
			if ( 0 === strncmp( $name, 'wtsa_last_', 10 )
				|| 0 === strncmp( $name, 'wtsa_failed_urls_', 17 )
				|| 0 === strncmp( $name, 'wtsa_restore_state_', 19 )
				|| 0 === strncmp( $name, 'wtsa_dismiss', 12 )
				|| 0 === strncmp( $name, 'wtsa_hygiene_', 13 )
			) {
				continue;
			}

			// wp_load_alloptions() hands back the raw stored string, so an
			// empty array arrives as 'a:0:{}' - which is not empty as a string.
			// Unserialize before testing, or every emptied array counts as an
			// active fix and pulls the whole optimizer onto the frontend.
			if ( is_string( $value ) && is_serialized( $value ) ) {
				$value = maybe_unserialize( $value );
			}

			if ( empty( $value ) || 'no' === $value ) {
				continue;
			}

			return true;
		}

		return false;
	}

	/**
	 * Plugin options that never represent an active optimization.
	 *
	 * @return array<string,bool> Option name => true.
	 */
	private static function non_fix_options() {
		return array(
			'wtsa_version'                    => true,
			'wtsa_db_version'                 => true,
			'wtsa_settings'                   => true,
			'wtsa_thresholds'                 => true,
			'wtsa_active_checkers'            => true,
			'wtsa_modules'                    => true,
			'wtsa_module_tables_version'      => true,
			'wtsa_license'                    => true,
			'wtsa_detected_plugins'           => true,
			'wtsa_schedule'                   => true,
			'wtsa_cron_anchors'               => true,
			'wtsa_network_summary'            => true,
			'wtsa_fix_verified'               => true,
			'wtsa_scheduled_scan_run'         => true,
			'wtsa_wp_latest_seen'             => true,
			'wtsa_optimizations'              => true,
			'wtsa_full_backups'               => true,
			'wtsa_optimizer_options_migrated' => true,
			'wtsa_log_suffix'                 => true,
			// Configuration for the defer fix, not a toggle of its own.
			'wtsa_defer_scripts_exclude'      => true,
			// Configuration for the preconnect fix (host list), not a toggle.
			'wtsa_preconnect_hosts'           => true,
			// Configuration (3.4): the affiliate host list of the sponsored
			// check and fix, and the security.txt contact address.
			'wtsa_affiliate_hosts'            => true,
			'wtsa_security_txt_contact'       => true,
			// Bookkeeping written as a side effect of using the plugin, not a
			// fix that has to be re-applied on the frontend. Without these a
			// site that ever applied an .htaccess fix or created a redirect
			// would load the full optimizer on every visitor request forever -
			// the exact cost this class exists to avoid.
			'wtsa_htaccess_backups'           => true,
			// Backup directory and its one-time migration (3.4).
			'wtsa_htaccess_sections'          => true,
			'wtsa_redirects'                  => true,
			'wtsa_db_tables_missing'          => true,
			'wtsa_deactivation_report'        => true,
			'wtsa_mixed_content_db_progress'  => true,
			// optimize_tables sweep cursor (not autoloaded).
			'wtsa_optimize_tables_progress'   => true,
			// File-state fixes: the option only records that the fixer
			// changed a file (.htaccess block, deleted readme.html). The
			// change itself needs nothing on a visitor request, and neither
			// fix has an optimizer runtime hook.
			'wtsa_add_browser_caching'        => true,
			'wtsa_add_gzip_compression'       => true,
			'wtsa_block_install_php'          => true,
			'wtsa_delete_readme'              => true,
			'wtsa_disable_directory_listing'  => true,
			'wtsa_protect_debug_log'          => true,
			// Third-party settings fixes: the state lives in the page
			// builder's own options; nothing runs on the frontend.
			'wtsa_divi_optimize'              => true,
			'wtsa_elementor_optimize'         => true,
			// Admin-only fixes (dashboard welcome panel, core update
			// notices). Their fixer files hook wp-admin at file scope and are
			// always loaded on full-load requests, so a visitor request has
			// nothing to do for them.
			'wtsa_hide_welcome_panel'         => true,
			// Settings of runtime fixes, not switches of their own (3.3).
			'wtsa_hsts_max_age'               => true,
			'wtsa_hsts_include_subdomains'    => true,
			'wtsa_xmlrpc_mode'                => true,
			// Admin UI state saved with autoload=false (3.3): ignored checks
			// and the plugin-hygiene change log. Not fixes.
			'wtsa_ignored_checks'             => true,
			'wtsa_hygiene_ui_changes'         => true,
			// Vulnerability records already alerted for (3.4, Pro alert).
			// Bookkeeping, saved without autoload.
			'wtsa_hygiene_vuln_alerted'       => true,
			// One-time changes recorded by their fixer; nothing runs on the
			// frontend for them (core option default_role, file mode).
			'wtsa_set_default_role'           => true,
			'wtsa_fix_wp_config_permissions'  => true,
			'wtsa_disable_update_nags'        => true,
			// Scheduled maintenance (3.3): settings, run log, pending
			// summary. Saved without autoload; not fixes.
			'wtsa_maintenance'                => true,
			'wtsa_maintenance_log'            => true,
			'wtsa_maintenance_summary'        => true,
			// Report branding and the user's own presets (3.4, Pro).
			// Settings saved without autoload; not fixes.
			'wtsa_report_branding'            => true,
			'wtsa_custom_presets'             => true,
			// Mail monitor (3.3): last wp_mail() failure/success and the
			// last test e-mail. Bookkeeping, saved without autoload.
			'wtsa_last_mail_error'            => true,
			'wtsa_last_mail_success'          => true,
			'wtsa_last_mail_test'             => true,
			// 404 log (3.4): today's salt of the visitor hash. Bookkeeping,
			// saved without autoload.
			'wtsa_404_salt'                   => true,
			self::ACTIVE_CACHE_OPTION         => true,
		);
	}
}
