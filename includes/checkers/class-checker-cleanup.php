<?php
/**
 * Cleanup Checker.
 *
 * Checks for optimization opportunities and bloat removal.
 * These are not "issues" per se, but opportunities to optimize.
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
			'comments_enabled'           => array(
				'title'       => __( 'Comments system enabled', 'technical-site-auditor' ),
				'description' => __( 'If you don\'t use comments, disabling saves database queries and removes spam vectors.', 'technical-site-auditor' ),
				'why_matters' => __( 'The comments system runs database queries on every page, processes comment forms, and attracts spam bots. If you never use comments, all this overhead serves no purpose.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to completely disable comments site-wide. This removes comment forms, closes existing comments, and prevents spam. If you want comments on some posts, do this manually in Settings → Discussion.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_comments',
				'category'    => 'comments',
			),
			'pingbacks_enabled'          => array(
				'title'       => __( 'Pingbacks/trackbacks enabled', 'technical-site-auditor' ),
				'description' => __( 'Pingbacks are rarely used and can be exploited for DDoS attacks.', 'technical-site-auditor' ),
				'why_matters' => __( 'Pingbacks notify other blogs when you link to them (and vice versa). This 2000s-era feature is now mostly used by spammers and for DDoS amplification attacks. Legitimate use is extremely rare.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable pingbacks and trackbacks. Or manually: Settings → Discussion → uncheck both pingback options. This stops spam and prevents your site from being used in DDoS attacks.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_pingbacks',
				'category'    => 'comments',
			),
			'spam_comments_exist'        => array(
				'title'       => __( 'Spam comments in database', 'technical-site-auditor' ),
				'description' => __( 'Spam comments waste database space and slow down queries.', 'technical-site-auditor' ),
				'why_matters' => __( 'Spam comments accumulate in your database, slowing down comment queries and increasing backup sizes. Thousands of spam entries can make the Comments admin page unusable.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to permanently delete all spam comments. Or manually: Comments → Spam → Empty Spam. Install Akismet for automatic spam filtering to prevent future buildup.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_spam_comments',
				'category'    => 'comments',
			),
			'welcome_panel_shown'        => array(
				'title'       => __( 'Welcome panel visible', 'technical-site-auditor' ),
				'description' => __( 'The "Welcome to WordPress" dashboard panel can be hidden.', 'technical-site-auditor' ),
				'why_matters' => __( 'The welcome panel takes up dashboard space with information you\'ve likely already seen. On established sites, it\'s just visual clutter that pushes more useful widgets down.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to hide the welcome panel for all users. Or manually: click "Dismiss" on the panel, or use Screen Options → uncheck "Welcome".', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'hide_welcome_panel',
				'category'    => 'admin',
			),
			'dashboard_widgets_default'  => array(
				'title'       => __( 'Default dashboard widgets', 'technical-site-auditor' ),
				'description' => __( 'Default dashboard widgets like Quick Draft and Events can be removed.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress\'s default dashboard includes widgets for quick drafts, news, and events that most people never use. They add visual clutter and can make page loads slightly slower.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove rarely-used dashboard widgets. This creates a cleaner, faster-loading dashboard. You can always re-enable widgets via Screen Options if needed.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_dashboard_widgets',
				'category'    => 'admin',
			),
			'admin_bar_bloated'          => array(
				'title'       => __( 'Admin bar has unused items', 'technical-site-auditor' ),
				'description' => __( 'Admin bar contains items like WP logo and comments that can be removed.', 'technical-site-auditor' ),
				'why_matters' => __( 'The admin bar includes items like the WordPress logo menu (links to wordpress.org) and comment counts that many users never click. Simplifying it improves focus and reduces clutter.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the WordPress logo, New Content dropdown, and comments icon from the admin bar. Core functionality remains - just less visual noise.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'simplify_admin_bar',
				'category'    => 'admin',
			),
			'unused_widgets_registered'  => array(
				'title'       => __( 'Unused widgets registered', 'technical-site-auditor' ),
				'description' => __( 'WordPress registers widgets you may never use (Calendar, Meta, RSS, Tag Cloud).', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress registers 15+ widget types by default. Most sites use 3-5. The unused ones clutter the Widgets screen and add tiny amounts of overhead. No one uses the Calendar or Meta widgets anymore.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to unregister commonly unused widgets: Calendar, Meta, RSS, Tag Cloud, Archives. If you need any of these later, you can re-enable them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'unregister_unused_widgets',
				'category'    => 'widgets',
			),
			'rest_api_public'            => array(
				'title'       => __( 'REST API publicly accessible', 'technical-site-auditor' ),
				'description' => __( 'REST API is open to unauthenticated requests.', 'technical-site-auditor' ),
				'why_matters' => __( 'The REST API exposes site data (posts, users, comments) to any unauthenticated request. While necessary for some plugins, full public access exposes more information than most sites need to share.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to require authentication for REST API access. Note: This may break some plugins that rely on public REST access. Test after enabling, especially forms and interactive features.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'restrict_rest_api',
				'category'    => 'api',
			),
			'rest_users_exposed'         => array(
				'title'       => __( 'User data exposed via REST API', 'technical-site-auditor' ),
				'description' => __( '/wp-json/wp/v2/users endpoint reveals usernames.', 'technical-site-auditor' ),
				'why_matters' => __( 'Anyone can visit /wp-json/wp/v2/users and see all your usernames, IDs, and profile URLs. Attackers use this to find admin usernames for brute force attacks.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable the users endpoint for non-logged-in visitors. The endpoint will return an error for guests but work normally for logged-in users and authenticated API calls.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_rest_users',
				'category'    => 'api',
			),
			'generator_meta_visible'     => array(
				'title'       => __( 'WordPress version exposed', 'technical-site-auditor' ),
				'description' => __( 'Generator meta tag reveals WordPress version.', 'technical-site-auditor' ),
				'why_matters' => __( 'The generator tag shows your exact WordPress version (e.g., "WordPress 6.4.2"). Hackers use automated tools to find sites running outdated versions with known vulnerabilities.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the generator meta tag from your HTML. Your WordPress version will no longer be visible in the source code. Keep WordPress updated regardless.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'remove_generator',
				'category'    => 'header',
			),
			'orphaned_cron_events'       => array(
				'title'       => __( 'Orphaned cron events', 'technical-site-auditor' ),
				'description' => __( 'Cron events from deactivated plugins still exist.', 'technical-site-auditor' ),
				'why_matters' => __( 'When plugins are deactivated, their scheduled cron events often remain. WordPress still tries to run these events, finding no handler, wasting cycles. Over time, orphaned events accumulate.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove cron events that no longer have handlers (orphaned events). This cleans up leftover scheduled tasks from plugins you no longer use.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_orphaned_cron',
				'category'    => 'cron',
			),
			'media_unused'               => array(
				'title'       => __( 'Unused media files', 'technical-site-auditor' ),
				'description' => __( 'Media files not attached to any content.', 'technical-site-auditor' ),
				'why_matters' => __( 'Orphaned media files waste storage space and make your Media Library cluttered. Large sites can accumulate gigabytes of unused images, increasing backup sizes and hosting costs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Use a plugin like "Media Cleaner" to identify unused media. Review carefully before deleting - some images may be used in CSS, page builders, or widgets that aren\'t detected. Always backup first.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'category'    => 'media',
			),
			'inactive_themes'            => array(
				'title'       => __( 'Inactive themes installed', 'technical-site-auditor' ),
				'description' => __( 'Inactive themes should be deleted for security.', 'technical-site-auditor' ),
				'why_matters' => __( 'Inactive themes can have security vulnerabilities that hackers exploit - the code exists even if not active. They also waste disk space and clutter the Themes screen.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep only your active theme, its parent theme (if using a child), and one fallback theme (latest Twenty* theme). Delete all others via Appearance → Themes → click theme → Delete.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'category'    => 'themes',
			),
			'default_themes_unused'      => array(
				'title'       => __( 'Default themes not needed', 'technical-site-auditor' ),
				'description' => __( 'Keep only one fallback theme (latest Twenty* theme).', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress ships with multiple Twenty* themes (2021, 2022, 2023, 2024). You only need one as a fallback if your theme breaks. The others are just wasting 5-10MB each.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep only the latest Twenty* theme (e.g., Twenty Twenty-Four) and delete older ones. This one theme serves as your emergency fallback. Delete via Appearance → Themes.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'category'    => 'themes',
			),
			'post_revisions_excessive'   => array(
				'title'       => __( 'Excessive post revisions', 'technical-site-auditor' ),
				'description' => __( 'Old post revisions are using database space.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress stores every revision indefinitely. Posts edited frequently can have 50-100+ revisions, each a complete copy. This bloats your database exponentially.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to delete old revisions, keeping only the 5 most recent per post. Then add define(\'WP_POST_REVISIONS\', 5); to wp-config.php to limit future revisions.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_revisions',
				'category'    => 'database',
			),
			'auto_drafts_exist'          => array(
				'title'       => __( 'Auto-draft posts exist', 'technical-site-auditor' ),
				'description' => __( 'Abandoned auto-drafts are cluttering the database.', 'technical-site-auditor' ),
				'why_matters' => __( 'When you click "Add New Post" then navigate away, WordPress creates an auto-draft. These abandoned entries accumulate over time, cluttering the database with empty content.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to delete all auto-draft posts. These are empty placeholder posts that were never published or saved. Safe to delete.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_auto_drafts',
				'category'    => 'database',
			),
			'trashed_posts_exist'        => array(
				'title'       => __( 'Trashed posts exist', 'technical-site-auditor' ),
				'description' => __( 'Posts in trash are using database space.', 'technical-site-auditor' ),
				'why_matters' => __( 'Trashed posts remain in your database until you empty the trash. WordPress should auto-delete after 30 days but this doesn\'t always work. Old trash piles up wasting space.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to permanently delete all trashed posts. Review your trash first to ensure nothing important is there - this action cannot be undone.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_trash',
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

		// Admin checks.
		$issues = array_merge( $issues, $this->check_admin_bloat() );

		// Widgets checks.
		$issues = array_merge( $issues, $this->check_unused_widgets() );

		// REST API checks.
		$issues = array_merge( $issues, $this->check_rest_api() );

		// Header bloat checks.
		$issues = array_merge( $issues, $this->check_header_bloat() );

		// Cron checks.
		$issues = array_merge( $issues, $this->check_cron_events() );

		// Theme checks.
		$issues = array_merge( $issues, $this->check_themes() );

		// Database cleanup checks.
		$issues = array_merge( $issues, $this->check_database_bloat() );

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
			$comment_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = '1'" );

			if ( $comment_count == 0 ) {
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

		// Check pingbacks.
		$pingbacks_open = get_option( 'default_pingback_flag' ) || get_option( 'default_ping_status' ) === 'open';

		if ( $pingbacks_open && ! get_option( 'wtsa_disable_pingbacks' ) ) {
			$issues[] = $this->create_issue( 'pingbacks_enabled', home_url() );
		}

		// Check spam comments.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$spam_count = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'" );

		if ( $spam_count > 0 ) {
			$issues[] = $this->create_issue(
				'spam_comments_exist',
				home_url(),
				array(
					'count' => (int) $spam_count,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check admin bloat.
	 *
	 * @return array Issues found.
	 */
	private function check_admin_bloat() {
		$issues = array();

		// Check welcome panel.
		if ( ! get_option( 'wtsa_hide_welcome_panel' ) ) {
			$issues[] = $this->create_issue( 'welcome_panel_shown', home_url() );
		}

		// Check dashboard widgets.
		if ( ! get_option( 'wtsa_clean_dashboard_widgets' ) ) {
			$issues[] = $this->create_issue( 'dashboard_widgets_default', home_url() );
		}

		// Check admin bar.
		if ( ! get_option( 'wtsa_simplify_admin_bar' ) ) {
			$issues[] = $this->create_issue( 'admin_bar_bloated', home_url() );
		}

		return $issues;
	}

	/**
	 * Check for unused widgets.
	 *
	 * @return array Issues found.
	 */
	private function check_unused_widgets() {
		$issues = array();

		// List of commonly unused default widgets.
		$unused_widgets = array(
			'WP_Widget_Calendar',
			'WP_Widget_Meta',
			'WP_Widget_RSS',
			'WP_Widget_Tag_Cloud',
			'WP_Widget_Archives',
		);

		$registered_widgets = array();
		global $wp_widget_factory;

		if ( isset( $wp_widget_factory->widgets ) ) {
			$registered_widgets = array_keys( $wp_widget_factory->widgets );
		}

		$unused_registered = array_intersect( $unused_widgets, $registered_widgets );

		if ( ! empty( $unused_registered ) && ! get_option( 'wtsa_unregister_unused_widgets' ) ) {
			$issues[] = $this->create_issue(
				'unused_widgets_registered',
				home_url(),
				array(
					'widgets' => $unused_registered,
					'count'   => count( $unused_registered ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Check REST API exposure.
	 *
	 * @return array Issues found.
	 */
	private function check_rest_api() {
		$issues = array();

		// Check if REST API users endpoint is accessible.
		if ( ! get_option( 'wtsa_disable_rest_users' ) ) {
			$issues[] = $this->create_issue( 'rest_users_exposed', home_url() );
		}

		return $issues;
	}

	/**
	 * Check header bloat.
	 *
	 * @return array Issues found.
	 */
	private function check_header_bloat() {
		$issues = array();

		// Generator meta.
		if ( has_action( 'wp_head', 'wp_generator' ) && ! get_option( 'wtsa_remove_generator' ) ) {
			$issues[] = $this->create_issue( 'generator_meta_visible', home_url() );
		}

		return $issues;
	}

	/**
	 * Check cron events.
	 *
	 * @return array Issues found.
	 */
	private function check_cron_events() {
		$issues = array();

		$cron = _get_cron_array();
		if ( empty( $cron ) ) {
			return $issues;
		}

		$active_plugins = get_option( 'active_plugins', array() );
		$orphaned       = array();

		foreach ( $cron as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $events ) {
				// Check if this looks like a plugin hook and plugin is not active.
				$plugin_prefixes = array( 'wp_rocket_', 'wpseo_', 'wpsc_', 'litespeed_', 'updraftplus_' );

				foreach ( $plugin_prefixes as $prefix ) {
					if ( strpos( $hook, $prefix ) === 0 ) {
						// Check if plugin is active.
						$plugin_active = false;
						foreach ( $active_plugins as $plugin ) {
							if ( strpos( $plugin, str_replace( '_', '-', rtrim( $prefix, '_' ) ) ) !== false ) {
								$plugin_active = true;
								break;
							}
						}

						if ( ! $plugin_active ) {
							$orphaned[] = $hook;
						}
					}
				}
			}
		}

		$orphaned = array_unique( $orphaned );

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
	 * @return array Issues found.
	 */
	private function check_themes() {
		$issues = array();

		$all_themes    = wp_get_themes();
		$active_theme  = get_stylesheet();
		$parent_theme  = get_template();
		$inactive      = array();
		$default_count = 0;

		foreach ( $all_themes as $slug => $theme ) {
			if ( $slug !== $active_theme && $slug !== $parent_theme ) {
				$inactive[] = $theme->get( 'Name' );

				// Count Twenty* themes.
				if ( strpos( $slug, 'twenty' ) === 0 ) {
					$default_count++;
				}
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
					'count' => $default_count,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check database bloat.
	 *
	 * @return array Issues found.
	 */
	private function check_database_bloat() {
		$issues = array();
		global $wpdb;

		// Check revisions.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$revision_count = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'"
		);

		if ( $revision_count > 100 ) {
			$issues[] = $this->create_issue(
				'post_revisions_excessive',
				home_url(),
				array(
					'count' => (int) $revision_count,
				)
			);
		}

		// Check auto-drafts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$auto_draft_count = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
		);

		if ( $auto_draft_count > 0 ) {
			$issues[] = $this->create_issue(
				'auto_drafts_exist',
				home_url(),
				array(
					'count' => (int) $auto_draft_count,
				)
			);
		}

		// Check trash.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$trash_count = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);

		if ( $trash_count > 0 ) {
			$issues[] = $this->create_issue(
				'trashed_posts_exist',
				home_url(),
				array(
					'count' => (int) $trash_count,
				)
			);
		}

		return $issues;
	}
}
