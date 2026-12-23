<?php
/**
 * Cleanup & Optimization Fixers.
 *
 * Fixers for various WordPress cleanup and optimization issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Comments class.
 *
 * Closes comments site-wide and hides the comment UI.
 *
 * What it does (and the messages say no more than this): closes comments and
 * pings on every post through comments_open / pings_open, hides existing
 * comments from post pages (comments_array), sets "Allow comments on new
 * posts" to off, removes the Comments admin menu and comment support from
 * every post type.
 *
 * What it does not do: remove Latest Comments blocks or widgets, comment
 * feeds, the wp/v2/comments REST route, or comment counts a theme prints.
 *
 * Backup keys are its own (comment_status_original). Until 3.3 it also backed
 * up and restored default_ping_status, the option disable_pingbacks owns, so
 * reverting the two in the "wrong" order ended with pings closed on a site
 * where they had been open.
 */
class WTSA_Fixer_Disable_Comments extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_disable_comments';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_comments';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Close comments and pingbacks on all posts, new and existing, hide existing comments from post pages, and remove the Comments admin menu. Existing comments stay in the database. Latest Comments blocks or widgets, comment feeds and the comments REST route are not removed.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'comments_enabled' );
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			array(
				'comment_status_original' => get_option( 'default_comment_status' ),
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'default_comment_status', 'closed' );
		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'Comments are now closed on all posts and existing comments are hidden from post pages; they stay in the database. Latest Comments blocks or widgets, comment feeds and the comments REST route are not affected. You can undo this from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Restores only the option this fix changed. Backups written before 3.3
	 * also hold default_ping_status; it is restored only when Disable
	 * Pingbacks is not active (that fix owns the option now) and the value is
	 * still the 'closed' this fix wrote.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$backup_data = is_array( $backup_data ) ? $backup_data : array();

		if ( array_key_exists( 'comment_status_original', $backup_data ) ) {
			update_option( 'default_comment_status', $backup_data['comment_status_original'] );
		} elseif ( array_key_exists( 'default_comment_status', $backup_data ) ) {
			// Pre-3.3 backup.
			update_option( 'default_comment_status', $backup_data['default_comment_status'] );
		}

		if ( array_key_exists( 'default_ping_status', $backup_data )
			&& ! get_option( 'wtsa_disable_pingbacks' )
			&& 'closed' === get_option( 'default_ping_status' )
		) {
			update_option( 'default_ping_status', $backup_data['default_ping_status'] );
		}

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Comments restored: posts that allowed comments before accept them again, and existing comments are shown again.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Pingbacks class.
 *
 * Disables pingbacks and trackbacks.
 *
 * Owns default_ping_status and default_pingback_flag; its backup keys
 * (pingbacks_*) are separate from Disable Comments'.
 */
class WTSA_Fixer_Disable_Pingbacks extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_disable_pingbacks';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_pingbacks';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Stop sending and accepting pingbacks and trackbacks: no post accepts them while the fix is on (each post\'s own setting is kept), WordPress stops notifying sites you link to, the XML-RPC pingback methods are removed and the X-Pingback header is no longer sent.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'security';
	}

	/**
	 * Get related issues.
	 *
	 * pingbacks_enabled (cleanup checker) was removed in 3.3 as a duplicate,
	 * and disable_pingback was never emitted by any checker.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'pingback_enabled' );
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$original = array(
			'pingbacks_default_ping_status'   => get_option( 'default_ping_status' ),
			'pingbacks_default_pingback_flag' => get_option( 'default_pingback_flag' ),
		);

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			$original,
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'default_ping_status', 'closed' );
		update_option( 'default_pingback_flag', '' );
		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'Pingbacks and trackbacks disabled. New posts no longer accept them, and while this fix is on, posts that still have link notifications switched on refuse them too (the XML-RPC pingback method is gone and wp-trackback.php answers with an error). Their own setting is not changed. You can undo this from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Reads its own keys, and the pre-3.3 key names for older backups.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$backup_data = is_array( $backup_data ) ? $backup_data : array();

		$map = array(
			'default_ping_status'   => array( 'pingbacks_default_ping_status', 'default_ping_status' ),
			'default_pingback_flag' => array( 'pingbacks_default_pingback_flag', 'default_pingback_flag' ),
		);

		foreach ( $map as $option => $keys ) {
			foreach ( $keys as $key ) {
				if ( array_key_exists( $key, $backup_data ) ) {
					update_option( $option, $backup_data[ $key ] );
					break;
				}
			}
		}

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Pingbacks and trackbacks restored to their previous settings.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Clean_Dashboard_Widgets class.
 *
 * Removes four default dashboard boxes. An admin preference: since 3.3 no
 * issue maps to it (dashboard_widgets_default was removed), so it is a plain
 * Optimize page card.
 */
class WTSA_Fixer_Clean_Dashboard_Widgets extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_clean_dashboard_widgets';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_dashboard_widgets';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Hide the Quick Draft, WordPress Events and News, Activity and At a Glance boxes on the Dashboard for every user.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Slug older versions used.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'disable_dashboard_widgets' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			array( 'widgets_removed' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'The four Dashboard boxes are hidden from the next admin page load. You can undo this from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Dashboard widgets restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Simplify_Admin_Bar class.
 *
 * Removes three admin bar items. An admin preference: since 3.3 no issue maps
 * to it (admin_bar_bloated was removed), so it is a plain Optimize page card.
 */
class WTSA_Fixer_Simplify_Admin_Bar extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_simplify_admin_bar';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'simplify_admin_bar';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove the WordPress logo, Comments and "+ New" items from the admin bar for every user.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			array( 'admin_bar_simplified' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'Admin bar simplified. You can undo this from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Admin bar restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Unregister_Unused_Widgets class.
 *
 * Unregisters six default widgets - but only the ones that are not placed in
 * any widget area (wp_get_sidebars_widgets(), the inactive area included) and
 * not embedded through a Legacy Widget block. Until 3.3 it removed them
 * unconditionally, so an Archives or Tag Cloud widget in a sidebar vanished
 * from the live site. Since 3.3 no issue maps to it
 * (unused_widgets_registered was removed); it is a plain Optimize page card.
 */
class WTSA_Fixer_Unregister_Unused_Widgets extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_unregister_unused_widgets';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'unregister_unused_widgets';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove the Pages, Calendar, Meta, RSS, Tag Cloud and Archives widgets from the widget list when they are not placed in any widget area. A widget that is in use (including one inside a Legacy Widget block) is left alone.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Slug older versions used.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'disable_unused_widgets' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			array( 'widgets_unregistered' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		$in_use = function_exists( 'wtsa_unused_widgets_in_use' ) ? wtsa_unused_widgets_in_use() : array();

		$message = __( 'Unused default widgets are removed from the widget list. You can undo this from Fixes → Applied & history.', 'technical-site-auditor' );

		if ( ! empty( $in_use ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: comma-separated widget names */
				__( 'Kept because they are placed in a widget area: %s.', 'technical-site-auditor' ),
				implode( ', ', $in_use )
			);
		}

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Widgets restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Restrict_Rest_API class.
 *
 * Restricts the REST API to logged-in users, with an allowlist of routes
 * logged-out visitors legitimately need (see wtsa_rest_api_allowlist()).
 */
class WTSA_Fixer_Restrict_Rest_API extends WTSA_Fixer_Base {

	/**
	 * State option.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_restrict_rest_api';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'restrict_rest_api';
	}

	/**
	 * Get display name (the derived default would read "Restrict Rest Api").
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Restrict REST API', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Require a login for the REST API, except for routes logged-out visitors need: oEmbed, search (/wp/v2/search, used by live search), Contact Form 7, Gravity Forms, Yoast SEO, the WooCommerce Store API (cart and checkout blocks), Jetpack and Site Health. Other plugins that call the REST API for visitors may stop working; developers can extend the list with the wtsa_rest_allowlist filter.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'security';
	}

	/**
	 * The fix's own state option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			array( 'rest_api_restricted' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'The REST API now requires a login, except for oEmbed, search, Contact Form 7, Gravity Forms, Yoast SEO, the WooCommerce Store API, Jetpack and Site Health. You can undo this from Fixes → Applied & history.', 'technical-site-auditor' ),
			'warning'   => __( 'Test your contact forms, live search, cart and checkout while logged out. Plugins not on the list that call the REST API for visitors will get a 401 error until you undo this fix or extend the list (wtsa_rest_allowlist filter).', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'REST API public access restored.', 'technical-site-auditor' ),
		);
	}
}

// (3.3: WTSA_Fixer_Disable_Rest_Users and WTSA_Fixer_Remove_Generator were
// merged into block_user_enumeration and hide_versions - see
// class-fixer-block-user-enum.php and class-fixer-hide-versions.php.)

/**
 * WTSA_Fixer_Clean_Orphaned_Cron class.
 *
 * Removes cron events that look orphaned, using the SAME heuristic as the
 * cleanup checker's orphaned_cron_events (core hooks, a registered handler,
 * and loose name matches against active plugins, network-activated plugins,
 * must-use plugins and the active theme and its parent), plus a list of
 * well-known plugin prefixes as an extra safety net. It can therefore only
 * remove hooks the checker would list, never more.
 *
 * The issue is guided (the checker says "verify first"), so this is not an
 * Optimize page card: it is reached from the issue and the Fixes page, after
 * the user has checked the list.
 *
 * The backup record (with every event's hook, timestamp, args and schedule)
 * is written BEFORE anything is unscheduled. Until 3.3 the events were
 * removed first and the record written afterwards.
 */
class WTSA_Fixer_Clean_Orphaned_Cron extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_orphaned_cron';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Clean Orphaned Cron Events', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Unschedule cron events that have no registered handler and whose name matches no active plugin, must-use plugin or theme (the same rule the scan uses). Check the list in the issue first: a plugin that registers its handler only while cron runs can look orphaned. The removed events can be re-scheduled from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'database';
	}

	/**
	 * Get related issues.
	 *
	 * The issue is guided; the claim only links the issue to this fixer.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'orphaned_cron_events' );
	}

	/**
	 * A one-time cleanup: it runs, finishes and leaves an undo record.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card: deleting cron events needs a human check first.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! empty( $this->find_orphaned_events() );
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return __( 'No cron event looks orphaned.', 'technical-site-auditor' );
	}

	/**
	 * Check if can revert.
	 *
	 * The captured event metadata (hook, timestamp, args, schedule) is enough
	 * to re-schedule the events, so this fix is revertible.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * WordPress core cron hooks - identical to the checker's list.
	 *
	 * @return string[]
	 */
	private function get_core_hooks() {
		return array(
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
	}

	/**
	 * Well-known plugin cron prefixes that are never removed.
	 *
	 * An extra safety net on top of the checker's rule: plugins often
	 * register their cron callbacks conditionally.
	 *
	 * @return string[]
	 */
	private function get_protected_hook_prefixes() {
		return array(
			'wpseo',
			'wp_rocket',
			'jetpack',
			'woocommerce',
			'wc_',
			'action_scheduler',
			'wpsc',
			'litespeed',
			'wordfence',
			'aiowps',
			'updraft',
			'backwpup',
			'duplicator',
			'mc4wp',
			'rank_math',
			'seopress',
		);
	}

	/**
	 * Name candidates of everything that is active - the checker's logic.
	 *
	 * @return string[]
	 */
	private function get_active_candidates() {
		$plugins = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$network = get_site_option( 'active_sitewide_plugins', array() );
			if ( is_array( $network ) ) {
				$plugins = array_merge( $plugins, array_keys( $network ) );
			}
		}

		$names = array();

		foreach ( array_filter( $plugins, 'is_string' ) as $plugin ) {
			$dir = dirname( $plugin );
			if ( '.' !== $dir && '' !== $dir ) {
				$names[] = $dir;
			}
			$names[] = basename( $plugin, '.php' );
		}

		if ( ! function_exists( 'get_mu_plugins' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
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

			foreach ( preg_split( '/[-_]/', $part ) as $segment ) {
				if ( strlen( $segment ) >= 3 ) {
					$candidates[] = $segment;
				}
			}
		}

		return array_values( array_unique( array_filter( $candidates ) ) );
	}

	/**
	 * Whether a hook looks orphaned (checker rule + protected prefixes).
	 *
	 * @param string $hook       Hook name.
	 * @param array  $candidates Active name candidates.
	 * @return bool
	 */
	private function is_orphaned_hook( $hook, array $candidates ) {
		$hook = (string) $hook;

		if ( in_array( $hook, $this->get_core_hooks(), true ) || has_action( $hook ) ) {
			return false;
		}

		$hook_lower     = strtolower( $hook );
		$hook_collapsed = str_replace( array( '-', '_' ), '', $hook_lower );

		foreach ( $this->get_protected_hook_prefixes() as $prefix ) {
			if ( false !== strpos( $hook_lower, $prefix ) ) {
				return false;
			}
		}

		foreach ( $candidates as $candidate ) {
			$candidate_collapsed = str_replace( array( '-', '_' ), '', $candidate );

			if ( '' === $candidate_collapsed ) {
				continue;
			}

			if ( false !== strpos( $hook_lower, $candidate ) || false !== strpos( $hook_collapsed, $candidate_collapsed ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Every scheduled event of every hook that looks orphaned.
	 *
	 * @return array[] Each { hook, timestamp, args, schedule, interval }.
	 */
	private function find_orphaned_events() {
		if ( ! function_exists( '_get_cron_array' ) ) {
			return array();
		}

		$crons = _get_cron_array();

		if ( empty( $crons ) || ! is_array( $crons ) ) {
			return array();
		}

		$candidates = $this->get_active_candidates();
		$verdicts   = array();
		$events     = array();

		foreach ( $crons as $timestamp => $cronhooks ) {
			if ( ! is_array( $cronhooks ) ) {
				continue;
			}

			foreach ( $cronhooks as $hook => $instances ) {
				if ( ! isset( $verdicts[ $hook ] ) ) {
					$verdicts[ $hook ] = $this->is_orphaned_hook( $hook, $candidates );
				}

				if ( ! $verdicts[ $hook ] || ! is_array( $instances ) ) {
					continue;
				}

				foreach ( $instances as $event ) {
					$events[] = array(
						'hook'      => (string) $hook,
						'timestamp' => (int) $timestamp,
						'args'      => isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array(),
						'schedule'  => isset( $event['schedule'] ) ? $event['schedule'] : false,
						'interval'  => isset( $event['interval'] ) ? (int) $event['interval'] : 0,
					);
				}
			}
		}

		return $events;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$events = $this->find_orphaned_events();

		if ( empty( $events ) ) {
			return array(
				'success' => true,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		// Backup FIRST: the record holds everything needed to re-schedule.
		$backup_id = $this->backup->create_backup(
			'cron',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of cron events */
				__( 'Removed %d orphaned cron events', 'technical-site-auditor' ),
				count( $events )
			),
			array(
				'deleted_events' => $events,
				'complete'       => false,
			),
			count( $events ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup, so no cron event was removed.', 'technical-site-auditor' ),
			);
		}

		$removed = array();
		$hooks   = array();

		foreach ( $events as $event ) {
			$result = wp_unschedule_event( $event['timestamp'], $event['hook'], $event['args'] );

			if ( false !== $result && ! is_wp_error( $result ) ) {
				$removed[]                = $event;
				$hooks[ $event['hook'] ] = true;
			}
		}

		// Keep only what was really removed, so a revert never schedules an
		// event that was never taken away.
		$this->backup->update_backup_data(
			$backup_id,
			array(
				'deleted_events' => $removed,
				'complete'       => true,
			)
		);

		if ( empty( $removed ) ) {
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => __( 'No cron event could be removed. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: number of events, 2: number of hooks, 3: hook names */
				__( 'Removed %1$d scheduled events of %2$d hooks that look orphaned (%3$s). It can be undone from Fixes → Applied & history for 30 days. Check that your plugins still run their scheduled tasks.', 'technical-site-auditor' ),
				count( $removed ),
				count( $hooks ),
				implode( ', ', array_slice( array_keys( $hooks ), 0, 10 ) ) . ( count( $hooks ) > 10 ? ', …' : '' )
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Re-schedules the captured events. Events whose original timestamp is in
	 * the past are re-scheduled: single events at now + 5 minutes, recurring
	 * events at now + 5 minutes on their original schedule. Events already
	 * scheduled again (same hook and args) are skipped.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$events = isset( $backup_data['deleted_events'] ) && is_array( $backup_data['deleted_events'] )
			? $backup_data['deleted_events']
			: array();

		if ( empty( $events ) ) {
			return array(
				'success' => false,
				'message' => __( 'No event data was stored for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		$restored    = 0;
		$skipped     = 0;
		$no_schedule = 0;
		$failed      = 0;
		$schedules   = function_exists( 'wp_get_schedules' ) ? wp_get_schedules() : array();

		foreach ( $events as $event ) {
			if ( empty( $event['hook'] ) ) {
				++$skipped;
				continue;
			}

			$hook     = $event['hook'];
			$args     = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
			$schedule = isset( $event['schedule'] ) ? $event['schedule'] : false;
			$ts       = isset( $event['timestamp'] ) ? (int) $event['timestamp'] : 0;

			// Skip events that are already scheduled again with the same args.
			if ( false !== wp_next_scheduled( $hook, $args ) ) {
				++$skipped;
				continue;
			}

			// Past timestamps are moved to now + 5 minutes.
			if ( $ts <= time() ) {
				$ts = time() + ( 5 * MINUTE_IN_SECONDS );
			}

			// A recurrence that no longer exists (its plugin is gone) cannot
			// be re-created; that is reported, not retried forever.
			if ( ! empty( $schedule ) && is_string( $schedule ) && ! isset( $schedules[ $schedule ] ) ) {
				++$no_schedule;
				continue;
			}

			if ( ! empty( $schedule ) && is_string( $schedule ) ) {
				$result = wp_schedule_event( $ts, $schedule, $hook, $args );
			} else {
				$result = wp_schedule_single_event( $ts, $hook, $args );
			}

			if ( false === $result || is_wp_error( $result ) ) {
				++$failed;
				continue;
			}

			++$restored;
		}

		$message = sprintf(
			/* translators: 1: re-scheduled events, 2: skipped events */
			__( 'Re-scheduled %1$d cron events (%2$d skipped because they are already scheduled again).', 'technical-site-auditor' ),
			$restored,
			$skipped
		);

		if ( $no_schedule > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of events */
				__( '%d recurring events were not re-scheduled because their recurrence interval is no longer registered by any active plugin.', 'technical-site-auditor' ),
				$no_schedule
			);
		}

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of events */
				__( '%d could not be re-scheduled — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => 0 === $failed,
			'message' => $message,
		);
	}
}

/**
 * WTSA_Fixer_Clean_Auto_Drafts class.
 *
 * Removes auto-draft posts.
 */
class WTSA_Fixer_Clean_Auto_Drafts extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_auto_drafts';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Delete auto-drafts (the empty placeholders WordPress creates when "Add New" is opened) that are older than 7 days. WordPress normally deletes these itself once a day; this catches up when that cleanup has not been running. Newer auto-drafts belong to editor screens that may still be open and are never touched. The deleted drafts are backed up and can be restored from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'database';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'auto_drafts_exist' );
	}

	/**
	 * A one-time cleanup: it runs, finishes and leaves an undo record.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * Cutoff in site-local time (post_date is local time).
	 *
	 * Until 3.3 this compared post_date with MySQL's NOW(), which is the
	 * database server's clock and time zone, not the site's.
	 *
	 * @return string MySQL datetime.
	 */
	private function get_cutoff() {
		// wp_date() formats in the site's time zone, like post_date.
		return wp_date( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
	}

	/**
	 * Count auto-drafts older than the cutoff.
	 *
	 * @return int
	 */
	private function count_stale() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date < %s",
				$this->get_cutoff()
			)
		);
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && $this->count_stale() > 0;
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->backup->rows_table_exists() ) {
			return __( 'The backup table is missing, so the deleted drafts could not be restored. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
		}

		return __( 'No auto-drafts older than 7 days.', 'technical-site-auditor' );
	}

	/**
	 * Check if can revert.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Apply the fix.
	 *
	 * Captures each batch of auto-draft rows (plus their post meta) into the
	 * row-level backup immediately before deleting that batch, so the fix can
	 * be reverted within the 30-day undo window.
	 *
	 * Capture state is recorded in the backup record's original_data:
	 * 'backup_id' (written right after the record is created), 'capture_complete'
	 * and 'captured_through'. When a capture fails mid-run the already captured
	 * rows are kept - they are the only backup of the batches that were already
	 * deleted - and the run stops before deleting anything that is not backed up.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		// Only delete auto-drafts older than 7 days (matches core behavior),
		// so drafts from currently open editor sessions are never removed.
		$cutoff = $this->get_cutoff();
		$total  = $this->count_stale();

		if ( 0 === $total ) {
			return array(
				'success' => true,
				'message' => __( 'No auto-draft posts older than 7 days found.', 'technical-site-auditor' ),
			);
		}

		// Create the parent backup record first so captured rows can reference it.
		$backup_id = $this->backup->create_backup(
			'database',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of auto-drafts */
				__( 'Deleted %d auto-draft posts', 'technical-site-auditor' ),
				$total
			),
			array( 'count' => $total ),
			$total,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Persist the backup ID immediately: if this request dies before the
		// final update, the stored rows can still be found and restored.
		// capture_complete stays false until the run finishes, so an
		// interrupted run is never reported as a complete capture.
		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => 0,
				'capture_complete' => false,
				'captured_through' => 0,
			)
		);

		$deleted          = 0;
		$capture_complete = true;
		$captured_through = 0;

		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$drafts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->posts}
					WHERE post_status = 'auto-draft'
					AND post_date < %s
					ORDER BY ID ASC
					LIMIT 200",
					$cutoff
				),
				ARRAY_A
			);

			if ( empty( $drafts ) ) {
				break;
			}

			$post_ids     = array_map( 'absint', wp_list_pluck( $drafts, 'ID' ) );
			$placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$meta_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->postmeta} WHERE post_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$post_ids
				),
				ARRAY_A
			);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$term_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->term_relationships} WHERE object_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$post_ids
				),
				ARRAY_A
			);

			$stored = $this->backup->store_rows( $backup_id, 'post', $drafts );

			if ( ! is_wp_error( $stored ) && ! empty( $meta_rows ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'post_meta', $meta_rows );
			}

			if ( ! is_wp_error( $stored ) && ! empty( $term_rows ) ) {
				$stored = $this->backup->store_rows( $backup_id, 'term_relationship', $term_rows );
			}

			if ( is_wp_error( $stored ) ) {
				// The size guard tripped (or storage failed). Everything captured
				// so far is the only backup of the batches that are already
				// deleted, so it is kept; this batch is left in place because it
				// could not be backed up.
				$capture_complete = false;
				break;
			}

			// Delete through the WordPress API (what core's own
			// wp_delete_auto_drafts() does), so meta, term relationships,
			// caches and hooks stay correct.
			$batch_deleted = 0;

			foreach ( $post_ids as $post_id ) {
				if ( wp_delete_post( $post_id, true ) ) {
					++$batch_deleted;
				}
			}

			if ( 0 === $batch_deleted ) {
				break;
			}

			$deleted         += $batch_deleted;
			$captured_through = max( $captured_through, max( $post_ids ) );
		} while ( true );

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => $deleted,
				'capture_complete' => $capture_complete,
				'captured_through' => $captured_through,
			)
		);

		$message = sprintf(
			/* translators: %d: number of auto-drafts deleted */
			__( 'Deleted %d auto-drafts older than 7 days. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			$deleted
		);

		if ( ! $capture_complete ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the remaining auto-drafts were left in place untouched. Run this fix again to continue.', 'technical-site-auditor' );
		}

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Re-inserts the captured auto-draft rows (post_status 'auto-draft' as
	 * captured) and their post meta with the original IDs, skipping any that
	 * already exist (AUTO_INCREMENT values can be reused: MariaDB and MySQL
	 * < 8.0 recompute the counter to MAX(id)+1 on restart). Post meta is only
	 * restored for the drafts this run actually re-inserted, so it can never be
	 * attached to a different live post that reused the ID.
	 *
	 * @param array $backup_data        Backup data.
	 * @param int   $fallback_backup_id Backup record ID, used when the stored
	 *                                  data has no 'backup_id' (older records).
	 * @return array
	 */
	public function revert( $backup_data, $fallback_backup_id = 0 ) {
		global $wpdb;

		$backup_id = isset( $backup_data['backup_id'] ) ? (int) $backup_data['backup_id'] : 0;

		if ( $backup_id <= 0 ) {
			$backup_id = (int) $fallback_backup_id;
		}

		if ( $backup_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		$expected = $this->backup->count_rows( $backup_id, 'post' );

		if ( 0 === $this->backup->count_rows( $backup_id ) ) {
			return array(
				'success' => false,
				'message' => ! empty( $backup_data['too_large'] )
					? __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' )
					: __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$restored          = 0;
		$skipped           = 0;
		$failed            = 0;
		$restored_post_ids = array();

		// Restore auto-draft post rows (batched).
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'post', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$draft    = $row['data'];
				$post_id  = isset( $draft['ID'] ) ? (int) $draft['ID'] : 0;

				if ( $post_id <= 0 ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $post_id )
				);

				if ( $exists ) {
					++$skipped;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				if ( false === $wpdb->insert( $wpdb->posts, $draft ) ) {
					// A real database error, not a benign skip: the revert is
					// reported as failed so it is not marked as done.
					++$failed;
					continue;
				}

				++$restored;
				$restored_post_ids[ $post_id ] = true;
				clean_post_cache( $post_id );
			}
		} while ( ! empty( $rows ) );

		// Restore post meta rows (batched) for restored drafts only, keeping
		// original meta_ids where still free.
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'post_meta', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$meta     = $row['data'];
				$meta_id  = isset( $meta['meta_id'] ) ? (int) $meta['meta_id'] : 0;
				$post_id  = isset( $meta['post_id'] ) ? (int) $meta['post_id'] : 0;

				if ( $meta_id <= 0 || ! isset( $restored_post_ids[ $post_id ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_id = %d", $meta_id )
				);

				if ( $exists ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
				$wpdb->insert( $wpdb->postmeta, $meta );
			}
		} while ( ! empty( $rows ) );

		// Term relationships of restored drafts (rare, but captured).
		$after_id = 0;
		do {
			$rows = $this->backup->get_rows( $backup_id, 'term_relationship', $after_id, 500 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$rel      = $row['data'];

				if ( empty( $rel['object_id'] ) || ! isset( $rel['term_taxonomy_id'] ) || ! isset( $restored_post_ids[ (int) $rel['object_id'] ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$exists = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT object_id FROM {$wpdb->term_relationships} WHERE object_id = %d AND term_taxonomy_id = %d",
						(int) $rel['object_id'],
						(int) $rel['term_taxonomy_id']
					)
				);

				if ( ! $exists ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$wpdb->insert( $wpdb->term_relationships, $rel );
				}
			}
		} while ( ! empty( $rows ) );

		// A partial restore (a database error halfway) must not be reported as a
		// success: the caller marks the backup as reverted on success, which
		// would block any retry. Re-running the revert is safe - every insert
		// checks the primary key first. Everything skipped = nothing left to do.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: restored auto-drafts, 2: backed-up auto-drafts, 3: skipped auto-drafts */
			__( 'Restored %1$d of %2$d auto-draft posts (%3$d skipped because they already exist).', 'technical-site-auditor' ),
			$restored,
			$expected,
			$skipped
		);

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of auto-drafts that could not be restored */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => $success,
			'message' => $message,
		);
	}
}

/**
 * Apply cleanup fixes based on options.
 */
function wtsa_cleanup_init() {
	// Disable comments.
	if ( get_option( 'wtsa_disable_comments' ) ) {
		add_filter( 'comments_open', '__return_false', 20, 2 );
		add_filter( 'pings_open', '__return_false', 20, 2 );
		add_filter( 'comments_array', '__return_empty_array', 10, 2 );

		// Hide the comment admin UI too. Until 3.3 these two lived in
		// WTSA_Unified_Optimizer::runtime_map() (premium only), so they
		// silently stopped on a downgrade and the two runtime maps overlapped.
		add_action( 'admin_menu', 'wtsa_disable_comments_admin_menu' );
		add_action( 'init', 'wtsa_disable_comments_post_type_support', 100 );
	}

	// Disable pingbacks.
	if ( get_option( 'wtsa_disable_pingbacks' ) ) {
		// Posts that still have "Allow link notifications" on would keep
		// accepting trackbacks through wp-trackback.php (it only asks
		// pings_open()); removing the XML-RPC method stops pingbacks only.
		add_filter( 'pings_open', '__return_false', 20, 2 );
		add_filter( 'xmlrpc_methods', function( $methods ) {
			unset( $methods['pingback.ping'] );
			unset( $methods['pingback.extensions.getPingbacks'] );
			return $methods;
		} );
		add_filter( 'wp_headers', function( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		} );
	}

	// Clean dashboard widgets.
	if ( get_option( 'wtsa_clean_dashboard_widgets' ) ) {
		add_action( 'wp_dashboard_setup', function() {
			remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
			remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
			remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
			// At a Glance - moved here from the optimizer's runtime_map() in 3.3.
			remove_meta_box( 'dashboard_right_now', 'dashboard', 'normal' );
		}, 20 );
	}

	// Simplify admin bar.
	if ( get_option( 'wtsa_simplify_admin_bar' ) ) {
		add_action( 'wp_before_admin_bar_render', function() {
			global $wp_admin_bar;
			$wp_admin_bar->remove_menu( 'wp-logo' );
			$wp_admin_bar->remove_menu( 'comments' );
			$wp_admin_bar->remove_menu( 'new-content' );
		} );
	}

	// Unregister unused widgets.
	if ( get_option( 'wtsa_unregister_unused_widgets' ) ) {
		// Core fires widgets_init from 'init' priority 1, so by the time this
		// runs it has normally already passed and hooking it would be too
		// late. Unregistering directly works just as well: the widgets are
		// registered by then, and nothing has rendered yet.
		if ( did_action( 'widgets_init' ) ) {
			wtsa_do_unregister_unused_widgets();
		} else {
			add_action( 'widgets_init', 'wtsa_do_unregister_unused_widgets', 20 );
		}
	}

	// Restrict REST API.
	if ( get_option( 'wtsa_restrict_rest_api' ) ) {
		add_filter( 'rest_authentication_errors', function( $result ) {
			if ( true === $result || is_wp_error( $result ) ) {
				return $result;
			}
			if ( is_user_logged_in() ) {
				return $result;
			}

			// Route prefixes that stay available to logged-out visitors so
			// common integrations keep working (see wtsa_rest_api_allowlist()).
			$allowlist = wtsa_rest_api_allowlist();

			// Determine the requested REST route.
			$route = '';
			if ( ! empty( $GLOBALS['wp']->query_vars['rest_route'] ) ) {
				$route = $GLOBALS['wp']->query_vars['rest_route'];
			} elseif ( isset( $_GET['rest_route'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$route = sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			$route = '/' . ltrim( (string) $route, '/' );

			foreach ( (array) $allowlist as $prefix ) {
				if ( '' !== $prefix && 0 === strpos( $route, $prefix ) ) {
					return $result;
				}
			}

			return new WP_Error(
				'rest_not_logged_in',
				__( 'You are not currently logged in.', 'technical-site-auditor' ),
				array( 'status' => 401 )
			);
		} );
	}

	// (3.3: the disable_rest_users and remove_generator hooks moved to
	// class-fixer-block-user-enum.php and class-fixer-hide-versions.php.)
}
/**
 * Unregister the default widgets the "Disable Unused Widgets" fix removes.
 *
 * Named rather than inline so it can be called directly when widgets_init has
 * already fired, which is the normal case - see the caller for why.
 *
 * @return void
 */
function wtsa_do_unregister_unused_widgets() {
	foreach ( wtsa_unused_widget_candidates() as $class => $id_base ) {
		if ( ! wtsa_widget_is_placed( $id_base ) ) {
			unregister_widget( $class );
		}
	}
}

/**
 * The default widgets the "Unregister Unused Widgets" fix may remove.
 *
 * @return array<string,string> Widget class => id_base.
 */
function wtsa_unused_widget_candidates() {
	return array(
		'WP_Widget_Pages'     => 'pages',
		'WP_Widget_Calendar'  => 'calendar',
		'WP_Widget_Meta'      => 'meta',
		'WP_Widget_RSS'       => 'rss',
		'WP_Widget_Tag_Cloud' => 'tag_cloud',
		'WP_Widget_Archives'  => 'archives',
	);
}

/**
 * Whether a widget type is placed anywhere.
 *
 * Checks every widget area from wp_get_sidebars_widgets() - the inactive
 * area too, so a widget parked there can still be dragged back - plus Legacy
 * Widget blocks (block widgets store "idBase":"<id_base>" in widget_block).
 *
 * @param string $id_base Widget id_base.
 * @return bool
 */
function wtsa_widget_is_placed( $id_base ) {
	static $placed = null;

	if ( null === $placed ) {
		$placed = array();

		// The stored assignment (wp_get_sidebars_widgets() is a private core
		// function; outside a Customizer preview it returns this same option).
		$areas = get_option( 'sidebars_widgets', array() );

		foreach ( (array) $areas as $area => $widgets ) {
			if ( 'array_version' === $area || ! is_array( $widgets ) ) {
				continue;
			}

			foreach ( $widgets as $widget_id ) {
				// Widget IDs are "<id_base>-<number>".
				$base            = preg_replace( '/-\d+$/', '', (string) $widget_id );
				$placed[ $base ] = true;
			}
		}

		foreach ( (array) get_option( 'widget_block', array() ) as $instance ) {
			if ( is_array( $instance ) && ! empty( $instance['content'] ) && is_string( $instance['content'] )
				&& preg_match_all( '/"idBase":"([a-z0-9_\-]+)"/i', $instance['content'], $m )
			) {
				foreach ( $m[1] as $base ) {
					$placed[ $base ] = true;
				}
			}
		}
	}

	return isset( $placed[ $id_base ] );
}

/**
 * Human-readable names of candidate widgets that are in use (for messages).
 *
 * @return string[]
 */
function wtsa_unused_widgets_in_use() {
	$names = array(
		'pages'     => __( 'Pages', 'technical-site-auditor' ),
		'calendar'  => __( 'Calendar', 'technical-site-auditor' ),
		'meta'      => __( 'Meta', 'technical-site-auditor' ),
		'rss'       => __( 'RSS', 'technical-site-auditor' ),
		'tag_cloud' => __( 'Tag Cloud', 'technical-site-auditor' ),
		'archives'  => __( 'Archives', 'technical-site-auditor' ),
	);

	$in_use = array();

	foreach ( wtsa_unused_widget_candidates() as $id_base ) {
		if ( wtsa_widget_is_placed( $id_base ) ) {
			$in_use[] = $names[ $id_base ];
		}
	}

	return $in_use;
}

/**
 * REST route prefixes that stay public while Restrict REST API is on.
 *
 * Each entry is a route prefix (the part after /wp-json):
 *
 * - /oembed/1.0      oEmbed discovery for embeds of this site elsewhere.
 *                    (The /oembed/1.0/proxy route core uses inside the editor
 *                    needs a logged-in user anyway, and logged-in requests
 *                    are never restricted.)
 * - /wp/v2/search    the search endpoint used by live-search themes and the
 *                    Search block's suggestions.
 * - /contact-form-7  Contact Form 7 submissions.
 * - /gf/v2           Gravity Forms REST submissions.
 * - /yoast/v1        Yoast SEO public endpoints (head data for headless).
 * - /wc/store        WooCommerce Store API (cart/checkout blocks, Mini-Cart).
 * - /jetpack         Jetpack connection callbacks.
 * - /wp-site-health  Site Health loopback tests.
 *
 * Filterable via 'wtsa_rest_allowlist'.
 *
 * @return string[]
 */
function wtsa_rest_api_allowlist() {
	return (array) apply_filters(
		'wtsa_rest_allowlist',
		array(
			'/oembed/1.0',
			'/wp/v2/search',
			'/contact-form-7',
			'/gf/v2',
			'/yoast/v1',
			'/wc/store',
			'/jetpack',
			'/wp-site-health',
		)
	);
}

/**
 * Remove the Comments admin menu (Disable Comments fix).
 *
 * @return void
 */
function wtsa_disable_comments_admin_menu() {
	remove_menu_page( 'edit-comments.php' );
}

/**
 * Remove comment and trackback support from every post type (Disable
 * Comments fix). Runs late on init so post types registered by plugins and
 * themes are covered.
 *
 * @return void
 */
function wtsa_disable_comments_post_type_support() {
	foreach ( get_post_types() as $post_type ) {
		if ( post_type_supports( $post_type, 'comments' ) ) {
			remove_post_type_support( $post_type, 'comments' );
			remove_post_type_support( $post_type, 'trackbacks' );
		}
	}
}

// This file is required from wtsa_init(), which itself runs on 'init' at
// priority 5. A callback registered here at priority 1 would therefore never
// run at all: WP_Hook never goes back to a priority it has already passed, so
// every fix below was silently dead while both admin screens reported it
// active. Run it immediately when init is already under way - that is the same
// moment it would have run - and keep the hook for any context that loads this
// file before init.
if ( did_action( 'init' ) ) {
	wtsa_cleanup_init();
} else {
	add_action( 'init', 'wtsa_cleanup_init', 1 );
}
