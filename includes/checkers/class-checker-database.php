<?php
/**
 * Database Checker.
 *
 * Checks for database health issues like MyISAM tables, orphaned data, etc.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Database class.
 *
 * Checks database health issues (site-wide).
 *
 * Every check here describes a state that WordPress or a plugin may heal on
 * its own (core deletes expired transients daily, empties the trash after
 * EMPTY_TRASH_DAYS, Action Scheduler purges completed actions after 30 days).
 * A count above zero is therefore never a finding by itself: each check uses
 * a threshold, or an age that proves the self-healing has stopped working.
 */
class WTSA_Checker_Database extends WTSA_Checker_Base {

	/**
	 * Expired transients older than this many seconds mean core's daily
	 * delete_expired_transients event has not run.
	 *
	 * @var int
	 */
	const STALE_TRANSIENT_AGE = 604800; // 7 days.

	/**
	 * Cached list of this site's own tables (see get_own_tables()).
	 *
	 * @var array|null
	 */
	private $own_tables = null;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'database';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Database Health', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan, not per URL.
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
			'myisam_tables'          => array(
				'title'       => __( 'MyISAM tables detected', 'technical-site-auditor' ),
				'description' => __( 'Some of this site\'s tables use the legacy MyISAM storage engine instead of InnoDB.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a database backup first. Then convert each listed table to InnoDB: in phpMyAdmin select the table, open Operations and set Storage Engine to InnoDB, or run ALTER TABLE table_name ENGINE=InnoDB; for each table (with WP-CLI: wp db query "ALTER TABLE table_name ENGINE=InnoDB;"). Large tables are locked while they convert, so do it outside busy hours. FULLTEXT indexes are supported by InnoDB on MySQL 5.6+ and MariaDB 10.0.5+.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'convert_myisam_to_innodb',
			),
			'large_autoload'         => array(
				'title'       => __( 'Autoload options too large', 'technical-site-auditor' ),
				'description' => __( 'The options WordPress loads on every request add up to more than the configured limit (WordPress\'s own Site Health warns from 800 KB).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Look at the largest autoloaded options listed in the details. For options that belong to plugins you have removed, delete them (wp option delete option_name). For large options that are only needed on a few screens, switch autoloading off: wp option set-autoload option_name off (WP-CLI 2.10+), or change the autoload column to "off" in phpMyAdmin. Tools → Site Health → Info also lists the autoload total. Do not switch off options you cannot identify; ask the plugin author instead.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'optimize_autoload',
			),
			'expired_transients'     => array(
				'title'       => __( 'Expired transients are piling up', 'technical-site-auditor' ),
				'description' => __( 'Many expired transients remain in the options table, or some have been expired for over a week, which means WordPress\'s daily cleanup is not running.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Delete the expired transients with WP-CLI (wp transient delete --expired) or a database cleanup plugin. Then find out why WordPress\'s daily delete_expired_transients event did not remove them: check that WP-Cron runs (Tools → Site Health, or wp cron event list) and, if DISABLE_WP_CRON is set, that a real server cron job calls wp-cron.php. If the Cron Overdue issue is also reported, fix that first.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_expired_transients',
			),
			'orphaned_postmeta'      => array(
				'title'       => __( 'Orphaned post meta', 'technical-site-auditor' ),
				'description' => __( 'A large number of post meta rows point to posts that no longer exist.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a database backup, then remove the orphaned rows with a cleanup plugin such as WP-Optimize or Advanced Database Cleaner, or run: DELETE pm FROM wp_postmeta pm LEFT JOIN wp_posts p ON pm.post_id = p.ID WHERE p.ID IS NULL; (replace wp_ with your table prefix). A small number of orphaned rows after imports or deletions is normal and harmless.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_orphaned_meta',
			),
			'orphaned_usermeta'      => array(
				'title'       => __( 'Orphaned user meta', 'technical-site-auditor' ),
				'description' => __( 'A large number of user meta rows point to users that no longer exist.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a database backup, then remove the orphaned rows with a cleanup plugin such as WP-Optimize or Advanced Database Cleaner, or run: DELETE um FROM wp_usermeta um LEFT JOIN wp_users u ON um.user_id = u.ID WHERE u.ID IS NULL; (replace wp_ with your table prefix). On multisite the users and usermeta tables are shared by the whole network, so run this only as network administrator.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_orphaned_meta',
			),
			'excessive_spam'         => array(
				'title'       => __( 'Many spam comments stored', 'technical-site-auditor' ),
				'description' => __( 'More spam comments are stored than the configured threshold.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Comments → Spam and click Empty Spam (or run wp comment delete $(wp comment list --status=spam --format=ids) --force). To stop them building up, use an anti-spam plugin such as Akismet or Antispam Bee; Akismet deletes spam older than 15 days automatically. If you do not use comments at all, close them under Settings → Discussion.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_spam_comments',
			),
			'excessive_trash'        => array(
				'title'       => __( 'Many trashed posts stored', 'technical-site-auditor' ),
				'description' => __( 'More posts are in the trash than the configured threshold. WordPress empties the trash after 30 days (EMPTY_TRASH_DAYS) only while WP-Cron runs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check the trash of each content type (Posts → Trash, Pages → Trash, Products → Trash) for anything you still need, restore it, then click Empty Trash. If items older than 30 days are still there, WP-Cron is not running the daily wp_scheduled_delete event: check Tools → Site Health, and if DISABLE_WP_CRON is set make sure a server cron job calls wp-cron.php.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_trash',
			),
			'excessive_revisions'    => array(
				'title'       => __( 'Excessive post revisions', 'technical-site-auditor' ),
				'description' => __( 'More post revisions are stored than the configured threshold (autosaves not counted).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a database backup. Delete old revisions with a cleanup plugin such as WP-Optimize, or with WP-CLI: wp post delete $(wp post list --post_type=revision --format=ids) --force (this removes all of them). To limit future revisions, add define( \'WP_POST_REVISIONS\', 5 ); to wp-config.php above the "That\'s all, stop editing!" line. Note that with a limit set, WordPress trims each post\'s older revisions the next time the post is saved.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_revisions',
			),
			'fragmented_tables'      => array(
				'title'       => __( 'Fragmented database tables', 'technical-site-auditor' ),
				'description' => __( 'Some tables hold a disproportionate amount of unused space after rows were deleted.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a database backup, then run OPTIMIZE TABLE on the listed tables: in phpMyAdmin tick the tables and choose "Optimize table", or run wp db optimize with WP-CLI (that optimizes every table). On InnoDB this rebuilds the table, which locks it briefly, so do it outside busy hours. Some free space in InnoDB tables is normal; only the listed tables exceed both 5 MB and 20% of their size.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'optimize_tables',
			),
			'action_scheduler_bloat' => array(
				'title'       => __( 'Action Scheduler table bloated', 'technical-site-auditor' ),
				'description' => __( 'The Action Scheduler table (used by WooCommerce and many other plugins) holds a very large number of finished actions.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Tools → Scheduled Actions (WooCommerce → Status → Scheduled Actions on stores), filter by Complete, Failed and Canceled and bulk-delete old entries, or run wp action-scheduler clean --status=complete,failed,canceled --before="7 days ago" with WP-CLI. To keep less history from now on, add a snippet that returns a shorter period from the action_scheduler_retention_period filter, for example add_filter( \'action_scheduler_retention_period\', function () { return WEEK_IN_SECONDS; } );. Look into recurring failed actions: they usually point at a misbehaving plugin.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_action_scheduler',
			),
			'tables_not_utf8mb4'     => array(
				'title'       => __( 'Tables not using utf8mb4', 'technical-site-auditor' ),
				'description' => __( 'Some of this site\'s tables still use an older character set (utf8/utf8mb3 or latin1) that cannot store emoji and some other characters.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a full database backup first. For tables listed as utf8/utf8mb3, convert each one with ALTER TABLE table_name CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci; (use the collation shown for DB_COLLATE or your other tables), in phpMyAdmin or with wp db query. Tables listed as latin1 or another character set may hold double-encoded text: convert those only after testing on a copy, or ask your host. Afterwards make sure wp-config.php has define( \'DB_CHARSET\', \'utf8mb4\' );.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'convert_tables_utf8mb4',
			),
		);
	}

	/**
	 * Run database checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		global $wpdb;

		$own_tables = $this->get_own_tables();

		// Check 1: MyISAM tables.
		$myisam = array();
		foreach ( $own_tables as $table ) {
			if ( 'MYISAM' === $table['engine'] ) {
				$myisam[] = $table['name'];
			}
		}

		if ( ! empty( $myisam ) ) {
			$issues[] = $this->create_issue(
				'myisam_tables',
				home_url(),
				array(
					'tables' => $myisam,
					'count'  => count( $myisam ),
				)
			);
		}

		// Check 2: Autoload size. Since WP 6.6 autoload values can be
		// yes/on/auto-on/auto, so match all values that mean "autoloaded".
		$autoload_values = function_exists( 'wp_autoload_values_to_autoload' )
			? wp_autoload_values_to_autoload()
			: array( 'yes', 'on', 'auto-on', 'auto' );

		$placeholders = implode( ',', array_fill( 0, count( $autoload_values ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$autoload_size = (float) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(LENGTH(option_value))
				FROM {$wpdb->options}
				WHERE autoload IN ({$placeholders})",
				$autoload_values
			)
		);

		$max_autoload = (float) $this->threshold( 'max_autoload_mb', 1 ) * 1024 * 1024;

		if ( $max_autoload > 0 && $autoload_size > $max_autoload ) {
			// Get largest autoload options.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$largest = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, LENGTH(option_value) as size
					FROM {$wpdb->options}
					WHERE autoload IN ({$placeholders})
					ORDER BY size DESC
					LIMIT 10",
					$autoload_values
				),
				ARRAY_A
			);

			$issues[] = $this->create_issue(
				'large_autoload',
				home_url(),
				array(
					'size_mb' => round( $autoload_size / 1024 / 1024, 2 ),
					'max_mb'  => round( $max_autoload / 1024 / 1024, 2 ),
					'largest' => $largest,
				)
			);
		}

		// Check 3: Expired transients. Core deletes them once a day, so a
		// handful at any moment is normal. Report a large pile, or any that
		// have been expired for over a week (the daily cleanup is not running).
		$transient_issue = $this->check_expired_transients();
		if ( ! empty( $transient_issue ) ) {
			$issues[] = $transient_issue;
		}

		// Checks 4 and 5: Orphaned post meta / user meta. Small numbers are
		// normal after imports and deletions, so only a pile is reported. The
		// count is capped so the LEFT JOIN cannot run away on huge tables.
		$orphan_threshold = max( 1, (int) $this->threshold( 'orphaned_meta_threshold', 500 ) );
		$orphan_cap       = 100000;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$orphaned_postmeta = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM (
				SELECT pm.meta_id FROM {$wpdb->postmeta} pm
				LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
				WHERE p.ID IS NULL
				LIMIT {$orphan_cap}
			) AS orphans"
		);

		if ( $orphaned_postmeta > $orphan_threshold ) {
			$issues[] = $this->create_issue(
				'orphaned_postmeta',
				home_url(),
				array(
					'count'     => $orphaned_postmeta,
					'capped'    => $orphaned_postmeta >= $orphan_cap,
					'threshold' => $orphan_threshold,
				)
			);
		}

		// The users tables are network-wide on multisite: only report them
		// on the main site, so every subsite scan does not repeat the issue.
		if ( ! is_multisite() || ( function_exists( 'is_main_site' ) && is_main_site() ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$orphaned_usermeta = (int) $wpdb->get_var(
				"SELECT COUNT(*) FROM (
					SELECT um.umeta_id FROM {$wpdb->usermeta} um
					LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID
					WHERE u.ID IS NULL
					LIMIT {$orphan_cap}
				) AS orphans"
			);

			if ( $orphaned_usermeta > $orphan_threshold ) {
				$issues[] = $this->create_issue(
					'orphaned_usermeta',
					home_url(),
					array(
						'count'     => $orphaned_usermeta,
						'capped'    => $orphaned_usermeta >= $orphan_cap,
						'threshold' => $orphan_threshold,
					)
				);
			}
		}

		// Check 6: Spam comments.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$spam_count     = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);
		$spam_threshold = (int) $this->threshold( 'spam_threshold', 100 );

		if ( $spam_count > $spam_threshold ) {
			$issues[] = $this->create_issue(
				'excessive_spam',
				home_url(),
				array(
					'count'     => $spam_count,
					'threshold' => $spam_threshold,
				)
			);
		}

		// Check 7: Trashed posts. Items older than EMPTY_TRASH_DAYS (+2 days of
		// slack for the daily event) mean the scheduled delete is not running.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$trash_count     = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);
		$trash_threshold = (int) $this->threshold( 'trash_threshold', 50 );

		if ( $trash_count > $trash_threshold ) {
			$trash_days = defined( 'EMPTY_TRASH_DAYS' ) ? (int) EMPTY_TRASH_DAYS : 30;
			$stale      = 0;

			if ( $trash_days > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$stale = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->posts} p
						INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_wp_trash_meta_time'
						WHERE p.post_status = 'trash' AND CAST(pm.meta_value AS UNSIGNED) < %d",
						time() - ( ( $trash_days + 2 ) * DAY_IN_SECONDS )
					)
				);
			}

			$issues[] = $this->create_issue(
				'excessive_trash',
				home_url(),
				array(
					'count'             => $trash_count,
					'threshold'         => $trash_threshold,
					'empty_trash_days'  => $trash_days,
					'older_than_window' => $stale,
				)
			);
		}

		// Check 8: Revisions. Autosaves are excluded: they are per-user
		// unsaved work, the cleanup fixer never removes them, and counting
		// them would keep the issue open after the fix.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_revisions = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_name NOT LIKE %s",
				'%' . $wpdb->esc_like( '-autosave-v1' )
			)
		);
		$max_revisions   = (int) $this->threshold( 'max_total_revisions', 500 );

		if ( $total_revisions > $max_revisions ) {
			$issues[] = $this->create_issue(
				'excessive_revisions',
				home_url(),
				array(
					'total'             => $total_revisions,
					'threshold'         => $max_revisions,
					'wp_post_revisions' => defined( 'WP_POST_REVISIONS' ) ? ( is_bool( WP_POST_REVISIONS ) ? ( WP_POST_REVISIONS ? 'true' : 'false' ) : (string) WP_POST_REVISIONS ) : 'true',
				)
			);
		}

		// Check 9: Fragmented tables. DATA_FREE is unreliable for InnoDB
		// tables (shared tablespace overhead is often normal), so only flag
		// MyISAM tables with >1MB free, or tables of any engine where free
		// space exceeds both 20% of the table size and 5MB.
		$fragmented = array();
		$total_free = 0;

		// With innodb_file_per_table off every InnoDB table reports the
		// shared tablespace's free space, and OPTIMIZE cannot reclaim it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$per_table        = $wpdb->get_var( 'SELECT @@innodb_file_per_table' );
		$innodb_reclaimable = null === $per_table || in_array( strtoupper( (string) $per_table ), array( '1', 'ON' ), true );

		foreach ( $own_tables as $table ) {
			$data_free  = $table['data_free'];
			$table_size = $table['data_length'] + $table['index_length'];

			if ( 'MYISAM' === $table['engine'] && $data_free > 1048576 ) {
				$fragmented[] = $table['name'];
				$total_free  += $data_free;
			} elseif ( ( $innodb_reclaimable || 'INNODB' !== strtoupper( (string) $table['engine'] ) ) && $data_free > 5 * 1048576 && $table_size > 0 && $data_free > 0.2 * $table_size ) {
				$fragmented[] = $table['name'];
				$total_free  += $data_free;
			}
		}

		if ( ! empty( $fragmented ) ) {
			$issues[] = $this->create_issue(
				'fragmented_tables',
				home_url(),
				array(
					'tables'    => $fragmented,
					'count'     => count( $fragmented ),
					'wasted_mb' => round( $total_free / 1024 / 1024, 2 ),
				)
			);
		}

		// Check 10: Action Scheduler bloat. Guarded by SHOW TABLES because the
		// table only exists when a plugin bundles Action Scheduler.
		$as_issue = $this->check_action_scheduler();
		if ( ! empty( $as_issue ) ) {
			$issues[] = $as_issue;
		}

		// Check 11: Tables still on an older character set.
		$charset_issue = $this->check_table_charsets( $own_tables );
		if ( ! empty( $charset_issue ) ) {
			$issues[] = $charset_issue;
		}

		return $issues;
	}

	/**
	 * Check for a pile of expired transients.
	 *
	 * Counts both _transient_timeout_* and _site_transient_timeout_* rows in
	 * the options table (on multisite, site transients live in sitemeta and
	 * are counted from there on the main site). Nothing is reported when an
	 * external object cache is in use, because transients then do not live in
	 * the database at all.
	 *
	 * @return array Issue or empty array.
	 */
	private function check_expired_transients() {
		global $wpdb;

		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			return array();
		}

		$now       = time();
		$stale_cut = $now - self::STALE_TRANSIENT_AGE;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS expired, SUM( CASE WHEN CAST(option_value AS UNSIGNED) < %d THEN 1 ELSE 0 END ) AS stale
				FROM {$wpdb->options}
				WHERE ( option_name LIKE %s OR option_name LIKE %s )
				AND CAST(option_value AS UNSIGNED) < %d",
				$stale_cut,
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
				$now
			),
			ARRAY_A
		);

		$expired = is_array( $row ) ? (int) $row['expired'] : 0;
		$stale   = is_array( $row ) ? (int) $row['stale'] : 0;

		if ( is_multisite() && function_exists( 'is_main_site' ) && is_main_site() && ! empty( $wpdb->sitemeta ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$site_row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS expired, SUM( CASE WHEN CAST(meta_value AS UNSIGNED) < %d THEN 1 ELSE 0 END ) AS stale
					FROM {$wpdb->sitemeta}
					WHERE meta_key LIKE %s
					AND CAST(meta_value AS UNSIGNED) < %d",
					$stale_cut,
					$wpdb->esc_like( '_site_transient_timeout_' ) . '%',
					$now
				),
				ARRAY_A
			);

			if ( is_array( $site_row ) ) {
				$expired += (int) $site_row['expired'];
				$stale   += (int) $site_row['stale'];
			}
		}

		$threshold       = max( 1, (int) $this->threshold( 'expired_transients_threshold', 500 ) );
		$stale_threshold = 25;

		if ( $expired <= $threshold && $stale < $stale_threshold ) {
			return array();
		}

		return $this->create_issue(
			'expired_transients',
			home_url(),
			array(
				'count'                => $expired,
				'expired_over_7_days'  => $stale,
				'threshold'            => $threshold,
				'cleanup_cron_stalled' => $stale >= $stale_threshold,
			)
		);
	}

	/**
	 * Check the Action Scheduler actions table size.
	 *
	 * @return array Issue or empty array.
	 */
	private function check_action_scheduler() {
		global $wpdb;

		$as_table = $wpdb->prefix . 'actionscheduler_actions';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$as_table_exists = $wpdb->get_var(
			$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $as_table ) )
		);

		if ( ! $as_table_exists ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = $wpdb->get_results(
			"SELECT status, COUNT(*) AS total FROM {$as_table} WHERE status IN ('complete','failed','canceled') GROUP BY status",
			ARRAY_A
		);

		$by_status = array(
			'complete' => 0,
			'failed'   => 0,
			'canceled' => 0,
		);

		foreach ( (array) $counts as $row ) {
			if ( isset( $row['status'], $by_status[ $row['status'] ] ) ) {
				$by_status[ $row['status'] ] = (int) $row['total'];
			}
		}

		$finished_actions = array_sum( $by_status );
		$as_threshold     = (int) $this->threshold( 'action_scheduler_threshold', 50000 );

		if ( $finished_actions <= $as_threshold ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$as_table_bytes = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT DATA_LENGTH + INDEX_LENGTH
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME = %s',
				$this->get_db_name(),
				$as_table
			)
		);

		return $this->create_issue(
			'action_scheduler_bloat',
			home_url(),
			array(
				'count'         => $finished_actions,
				'complete'      => $by_status['complete'],
				'failed'        => $by_status['failed'],
				'canceled'      => $by_status['canceled'],
				'threshold'     => $as_threshold,
				'table'         => $as_table,
				'table_size_mb' => round( (float) $as_table_bytes / 1024 / 1024, 2 ),
			)
		);
	}

	/**
	 * Check for tables that are not on utf8mb4.
	 *
	 * Replaces the 3.2 utf8mb4_not_supported check, which tested a server
	 * capability that every supported MySQL/MariaDB has. The real-world
	 * problem is tables created long ago that were never converted.
	 *
	 * Only utf8/utf8mb3 tables can be converted safely in place (this is what
	 * core's maybe_convert_table_to_utf8mb4() handles); latin1 and other
	 * character sets are listed separately and make the issue guided when
	 * nothing convertible remains.
	 *
	 * @param array $own_tables Tables from get_own_tables().
	 * @return array Issue or empty array.
	 */
	private function check_table_charsets( $own_tables ) {
		global $wpdb;

		// The server must support utf8mb4 for a conversion to be possible.
		if ( method_exists( $wpdb, 'has_cap' ) && ! $wpdb->has_cap( 'utf8mb4' ) ) {
			return array();
		}

		$convertible = array();
		$other       = array();

		foreach ( $own_tables as $table ) {
			$collation = strtolower( $table['collation'] );

			// Views and some engines report no collation.
			if ( '' === $collation || 0 === strpos( $collation, 'utf8mb4' ) ) {
				continue;
			}

			if ( 0 === strpos( $collation, 'utf8_' ) || 0 === strpos( $collation, 'utf8mb3' ) ) {
				$convertible[] = $table['name'];
			} else {
				$other[] = $table['name'] . ' (' . $table['collation'] . ')';
			}
		}

		if ( empty( $convertible ) && empty( $other ) ) {
			return array();
		}

		$details = array(
			'tables'          => array_merge( $convertible, $other ),
			'count'           => count( $convertible ) + count( $other ),
			'utf8_tables'     => $convertible,
			'other_charset'   => $other,
			'db_charset'      => isset( $wpdb->charset ) ? (string) $wpdb->charset : '',
		);

		// Nothing the fixer can convert safely: manual work only.
		if ( empty( $convertible ) ) {
			$details['fix_type'] = 'guided';
		}

		return $this->create_issue( 'tables_not_utf8mb4', home_url(), $details );
	}

	/**
	 * Get this site's own tables with engine, size and collation data.
	 *
	 * information_schema is filtered on the table prefix. A plain LIKE on the
	 * prefix also matches other installs that share the database with a
	 * longer prefix (wp_ vs wp_staging_), so prefixes of other installs are
	 * detected from their options tables and excluded. On multisite, subsite
	 * tables (wp_2_options ...) are kept: they belong to this network.
	 *
	 * @return array List of arrays with name, engine, collation, data_free,
	 *               data_length, index_length.
	 */
	private function get_own_tables() {
		if ( null !== $this->own_tables ) {
			return $this->own_tables;
		}

		global $wpdb;

		$this->own_tables = array();
		$prefix           = is_multisite() && isset( $wpdb->base_prefix ) ? $wpdb->base_prefix : $wpdb->prefix;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME, ENGINE, TABLE_COLLATION, DATA_FREE, DATA_LENGTH, INDEX_LENGTH, TABLE_TYPE
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME LIKE %s",
				$this->get_db_name(),
				$wpdb->esc_like( $prefix ) . '%'
			),
			ARRAY_A
		);

		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return $this->own_tables;
		}

		// Find prefixes of other installs: "<longer prefix>options" tables that
		// are neither this site's options table nor a multisite subsite's.
		$foreign_prefixes = array();
		foreach ( $rows as $row ) {
			$name = isset( $row['TABLE_NAME'] ) ? (string) $row['TABLE_NAME'] : '';
			if ( '' === $name || substr( $name, -7 ) !== 'options' ) {
				continue;
			}

			$candidate = substr( $name, 0, -7 );
			if ( $candidate === $prefix || $candidate === $wpdb->prefix ) {
				continue;
			}

			if ( is_multisite() && preg_match( '/^' . preg_quote( $prefix, '/' ) . '\d+_$/', $candidate ) ) {
				continue;
			}

			// A plugin table such as wp_foo_options is not an install unless
			// the same prefix also has a posts table.
			foreach ( $rows as $other ) {
				if ( isset( $other['TABLE_NAME'] ) && $candidate . 'posts' === $other['TABLE_NAME'] ) {
					$foreign_prefixes[] = $candidate;
					break;
				}
			}
		}

		foreach ( $rows as $row ) {
			$name = isset( $row['TABLE_NAME'] ) ? (string) $row['TABLE_NAME'] : '';
			if ( '' === $name ) {
				continue;
			}

			if ( isset( $row['TABLE_TYPE'] ) && 'VIEW' === strtoupper( (string) $row['TABLE_TYPE'] ) ) {
				continue;
			}

			foreach ( $foreign_prefixes as $foreign ) {
				if ( 0 === strpos( $name, $foreign ) ) {
					continue 2;
				}
			}

			$this->own_tables[] = array(
				'name'         => $name,
				'engine'       => strtoupper( (string) ( isset( $row['ENGINE'] ) ? $row['ENGINE'] : '' ) ),
				'collation'    => (string) ( isset( $row['TABLE_COLLATION'] ) ? $row['TABLE_COLLATION'] : '' ),
				'data_free'    => (float) ( isset( $row['DATA_FREE'] ) ? $row['DATA_FREE'] : 0 ),
				'data_length'  => (float) ( isset( $row['DATA_LENGTH'] ) ? $row['DATA_LENGTH'] : 0 ),
				'index_length' => (float) ( isset( $row['INDEX_LENGTH'] ) ? $row['INDEX_LENGTH'] : 0 ),
			);
		}

		return $this->own_tables;
	}

	/**
	 * Name of the database WordPress is connected to.
	 *
	 * $wpdb->dbname reflects what the connection really uses (database
	 * drop-ins such as HyperDB/LudicrousDB may not use DB_NAME).
	 *
	 * @return string
	 */
	private function get_db_name() {
		global $wpdb;

		if ( ! empty( $wpdb->dbname ) && is_string( $wpdb->dbname ) ) {
			return $wpdb->dbname;
		}

		return defined( 'DB_NAME' ) ? (string) DB_NAME : '';
	}
}
