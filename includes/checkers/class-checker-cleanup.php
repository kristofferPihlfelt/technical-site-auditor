<?php
/**
 * Cleanup Checker.
 *
 * Checks for leftovers and bloat that are safe to remove.
 *
 * Conditions owned by other checkers are not repeated here (3.3): the
 * generator tag (security: wordpress_version_exposed), the REST users
 * endpoint (security: rest_api_user_enum), pingbacks (security:
 * pingback_enabled) and spam/trash/revision counts (database: excessive_*).
 * Admin preferences (welcome panel, dashboard widgets, admin bar, default
 * widgets) are settings on the Fixes page, not issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Cleanup class.
 *
 * Checks for cleanup and optimization opportunities (site-wide).
 */
class WTSA_Checker_Cleanup extends WTSA_Checker_Base {

	/**
	 * Auto-drafts older than this many days mean core's daily
	 * wp_scheduled_auto_draft_delete event (which removes auto-drafts older
	 * than 7 days) has not run.
	 *
	 * @var int
	 */
	const STALE_AUTO_DRAFT_DAYS = 8;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'cleanup';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Cleanup & Optimization', 'technical-site-auditor' );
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
			// Comments System.
			'comments_enabled'     => array(
				'title'       => __( 'Comments open but never used', 'technical-site-auditor' ),
				'description' => __( 'New posts accept comments, but the site has no approved comments at all. If you do not use comments, closing them removes a spam target.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Settings → Discussion and uncheck "Allow people to submit comments on new posts". That only affects new posts: to close comments on existing posts, select them under Posts → All Posts, choose Bulk actions → Edit, set Comments to "Do not allow" and click Update (repeat for Pages). Block themes still show a comment form where the Comments block is in a template until the post is closed.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_comments',
				'category'    => 'comments',
			),
			'orphaned_cron_events' => array(
				'title'       => __( 'Possibly orphaned cron events', 'technical-site-auditor' ),
				'description' => __( 'Scheduled cron events were found that have no registered handler and do not match any active plugin, must-use plugin or theme. They MAY be leftovers from removed plugins. Some plugins register their handler only while cron runs, so verify before removing anything.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install a cron viewer such as WP Crontrol and open Tools → Cron Events. For each listed hook, check whether it belongs to a plugin or theme you have removed (the hook name usually starts with the plugin\'s prefix). Delete only events you can attribute to removed software, with WP Crontrol\'s Delete link or wp cron event delete hook_name. An event without a handler does nothing when it runs, so leaving one in place is harmless.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'category'    => 'cron',
			),
			'inactive_themes'      => array(
				'title'       => __( 'Several inactive themes installed', 'technical-site-auditor' ),
				'description' => __( 'More than one inactive theme is installed. Keeping one default theme as a fallback is recommended; the others are unused code that still needs updates.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep your active theme, its parent theme if you use a child theme, and one recent default theme (Twenty Twenty-Five or newer) as a fallback. Delete the others under Appearance → Themes: click the theme, then Delete in the lower right corner (or wp theme delete theme-slug). On multisite, themes are deleted network-wide under Network Admin → Themes, so check that no subsite uses them first.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'category'    => 'themes',
			),
			'default_themes_unused' => array(
				'title'       => __( 'Several unused default themes', 'technical-site-auditor' ),
				'description' => __( 'More than one inactive Twenty* default theme is installed. One is enough as a fallback.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep the newest Twenty* theme as your fallback (WordPress falls back to it if the active theme breaks) and delete the older ones under Appearance → Themes → click the theme → Delete, or with wp theme delete twentytwentyone. If wp-config.php sets WP_DEFAULT_THEME, keep the theme it names.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'category'    => 'themes',
			),
			'auto_drafts_exist'    => array(
				'title'       => __( 'Old auto-drafts are not being cleaned up', 'technical-site-auditor' ),
				'description' => __( 'Auto-drafts older than a week remain in the database. WordPress normally deletes them daily, so the scheduled cleanup is not running.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Auto-drafts are the empty placeholders WordPress creates when someone opens "Add New". Delete the old ones with a cleanup plugin such as WP-Optimize, or with WP-CLI: wp post delete $(wp post list --post_status=auto-draft --format=ids) --force. Then check why the daily wp_scheduled_auto_draft_delete event did not run: see Tools → Site Health, wp cron event list, and if DISABLE_WP_CRON is set make sure a server cron job calls wp-cron.php.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_auto_drafts',
				'category'    => 'database',
			),
		);
	}

	/**
	 * Run cleanup checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Comments checks.
		$issues = array_merge( $issues, $this->check_comments_system() );

		// Cron checks.
		$issues = array_merge( $issues, $this->check_cron_events() );

		// Theme checks.
		$issues = array_merge( $issues, $this->check_themes() );

		// Database cleanup checks.
		$issues = array_merge( $issues, $this->check_auto_drafts() );

		return $issues;
	}

	/**
	 * Check comments system status.
	 *
	 * @return array Issues found.
	 */
	private function check_comments_system() {
		$issues = array();

		// Check if comments are enabled globally.
		$comments_open = get_option( 'default_comment_status' ) === 'open';

		if ( $comments_open && ! get_option( 'wtsa_disable_comments' ) ) {
			// Check if any posts actually have comments.
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$comment_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = '1'" );

			if ( 0 === $comment_count ) {
				$issues[] = $this->create_issue(
					'comments_enabled',
					home_url(),
					array(
						'comment_count' => 0,
						'impact'        => __( 'Comments are enabled but no approved comments exist', 'technical-site-auditor' ),
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Slugs of every active plugin, including network-activated ones.
	 *
	 * @return array Plugin basenames (dir/file.php).
	 */
	private function get_active_plugin_files() {
		$plugins = get_option( 'active_plugins', array() );
		$plugins = is_array( $plugins ) ? $plugins : array();

		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network ) ) {
				$plugins = array_merge( $plugins, array_keys( $network ) );
			}
		}

		return array_values( array_unique( array_filter( $plugins, 'is_string' ) ) );
	}

	/**
	 * Check cron events.
	 *
	 * @return array Issues found.
	 */
	private function check_cron_events() {
		$issues = array();

		if ( ! function_exists( '_get_cron_array' ) ) {
			return $issues;
		}

		$cron = _get_cron_array();
		if ( empty( $cron ) || ! is_array( $cron ) ) {
			return $issues;
		}

		// WordPress core cron hooks - never flag these.
		$core_hooks = array(
			'wp_version_check',
			'wp_update_plugins',
			'wp_update_themes',
			'wp_maybe_auto_update',
			'wp_scheduled_delete',
			'wp_scheduled_auto_draft_delete',
			'delete_expired_transients',
			'wp_privacy_delete_old_export_files',
			'recovery_mode_clean_expired_keys',
			'wp_site_health_scheduled_check',
			'wp_https_detection',
			'wp_update_user_counts',
			'wp_delete_temp_updater_backups',
			'wp_split_shared_term_batch',
			'wp_update_comment_type_batch',
			'wp_batch_split_terms',
			'do_pings',
			'publish_future_post',
			'importer_scheduled_cleanup',
			'upgrader_scheduled_cleanup',
		);

		// Build loose match candidates from every active plugin (including
		// network-activated ones), every must-use plugin and the active theme
		// and its parent, in '-', '_' and collapsed variants.
		$names = array();

		foreach ( $this->get_active_plugin_files() as $plugin ) {
			$dir = dirname( $plugin );
			if ( '.' !== $dir && '' !== $dir ) {
				$names[] = $dir;
			}
			$names[] = basename( $plugin, '.php' );
		}

		if ( function_exists( 'get_mu_plugins' ) ) {
			foreach ( array_keys( (array) get_mu_plugins() ) as $mu_file ) {
				$names[] = basename( (string) $mu_file, '.php' );
			}
		}

		$names[] = (string) get_stylesheet();
		$names[] = (string) get_template();

		$candidates = array();

		foreach ( $names as $name ) {
			$part = strtolower( trim( (string) $name ) );
			if ( '' === $part ) {
				continue;
			}

			$candidates[] = $part;
			$candidates[] = str_replace( '-', '_', $part );
			$candidates[] = str_replace( '_', '-', $part );
			$candidates[] = str_replace( array( '-', '_' ), '', $part );

			// Individual name segments as aliases (e.g. "wordpress-seo"
			// also matches hooks prefixed "seo_" or "wordpress_").
			foreach ( preg_split( '/[-_]/', $part ) as $segment ) {
				if ( strlen( $segment ) >= 3 ) {
					$candidates[] = $segment;
				}
			}
		}

		$candidates = array_unique( array_filter( $candidates ) );
		$orphaned   = array();

		foreach ( $cron as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}

			foreach ( $hooks as $hook => $events ) {
				$hook = (string) $hook;

				// (a) Skip WP core hooks.
				if ( in_array( $hook, $core_hooks, true ) ) {
					continue;
				}

				// (b) A registered handler means the owner is still active.
				if ( has_action( $hook ) ) {
					continue;
				}

				// (c) Skip hooks whose name loosely matches any active plugin,
				// must-use plugin or theme.
				$hook_lower     = strtolower( $hook );
				$hook_collapsed = str_replace( array( '-', '_' ), '', $hook_lower );
				$matches_active = false;

				foreach ( $candidates as $candidate ) {
					$candidate_collapsed = str_replace( array( '-', '_' ), '', $candidate );
					if ( '' === $candidate_collapsed ) {
						continue;
					}
					if ( false !== strpos( $hook_lower, $candidate ) || false !== strpos( $hook_collapsed, $candidate_collapsed ) ) {
						$matches_active = true;
						break;
					}
				}

				if ( ! $matches_active ) {
					$orphaned[] = $hook;
				}
			}
		}

		$orphaned = array_values( array_unique( $orphaned ) );

		if ( count( $orphaned ) > 0 ) {
			$issues[] = $this->create_issue(
				'orphaned_cron_events',
				home_url(),
				array(
					'events' => array_slice( $orphaned, 0, 10 ),
					'count'  => count( $orphaned ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check themes.
	 *
	 * Consistent with system_health's no_default_theme ("none installed"):
	 * the recommendation everywhere is to keep exactly one default theme as a
	 * fallback, so neither check fires on a site that follows it.
	 *
	 * @return array Issues found.
	 */
	private function check_themes() {
		$issues = array();

		// Themes are network-wide on multisite: report them once, from the
		// main site, and only from the network's point of view.
		if ( is_multisite() && function_exists( 'is_main_site' ) && ! is_main_site() ) {
			return $issues;
		}

		if ( ! function_exists( 'wp_get_themes' ) ) {
			return $issues;
		}

		$all_themes    = wp_get_themes();
		$active_theme  = get_stylesheet();
		$parent_theme  = get_template();
		$fallback      = defined( 'WP_DEFAULT_THEME' ) ? (string) WP_DEFAULT_THEME : '';
		$inactive      = array();
		$default_count = 0;

		foreach ( $all_themes as $slug => $theme ) {
			$slug = (string) $slug;

			if ( $slug === $active_theme || $slug === $parent_theme ) {
				continue;
			}

			$inactive[] = $theme->get( 'Name' );

			// Count Twenty* themes (excluding child themes).
			if ( 0 === strpos( $slug, 'twenty' ) && false === strpos( $slug, '-child' ) ) {
				$default_count++;
			}
		}

		if ( count( $inactive ) > 1 ) {
			$issues[] = $this->create_issue(
				'inactive_themes',
				home_url(),
				array(
					'themes' => array_slice( $inactive, 0, 10 ),
					'count'  => count( $inactive ),
				)
			);
		}

		if ( $default_count > 1 ) {
			$issues[] = $this->create_issue(
				'default_themes_unused',
				home_url(),
				array(
					'count'            => $default_count,
					'wp_default_theme' => $fallback,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check for auto-drafts that the daily cleanup should have removed.
	 *
	 * An auto-draft is created each time someone opens "Add New", and core
	 * deletes those older than 7 days once a day, so a count above zero is
	 * normal. Only auto-drafts older than STALE_AUTO_DRAFT_DAYS are evidence
	 * that the cleanup has stopped.
	 *
	 * @return array Issues found.
	 */
	private function check_auto_drafts() {
		$issues = array();
		global $wpdb;

		// Core compares post_date (local time) to NOW() as well.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$stale = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date < DATE_SUB( NOW(), INTERVAL %d DAY )",
				self::STALE_AUTO_DRAFT_DAYS
			)
		);

		if ( $stale >= 10 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$total = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
			);

			$issues[] = $this->create_issue(
				'auto_drafts_exist',
				home_url(),
				array(
					'count'           => $total,
					'older_than_days' => self::STALE_AUTO_DRAFT_DAYS,
					'stale_count'     => $stale,
				)
			);
		}

		return $issues;
	}
}
