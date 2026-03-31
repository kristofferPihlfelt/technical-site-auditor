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
 */
class WTSA_Checker_Database extends WTSA_Checker_Base {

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
			'myisam_tables'       => array(
				'title'       => __( 'MyISAM tables detected', 'technical-site-auditor' ),
				'description' => __( 'MyISAM tables are slower and less reliable than InnoDB.', 'technical-site-auditor' ),
				'why_matters' => __( 'MyISAM is an outdated storage engine that doesn\'t support row-level locking or transactions. Under load, MyISAM causes table locks that freeze your entire site. InnoDB is 2-3x faster for most WordPress queries.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to convert tables to InnoDB. This is safe for WordPress. Backup your database first if you want extra safety. Large tables may take a few seconds to convert.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'convert_myisam_to_innodb',
			),
			'large_autoload'      => array(
				'title'       => __( 'Autoload options too large', 'technical-site-auditor' ),
				'description' => __( 'Large autoload options slow down every page load.', 'technical-site-auditor' ),
				'why_matters' => __( 'Autoload options are loaded into memory on EVERY page request. Over 1MB of autoloaded data means 1MB+ transferred from database for every page view, significantly slowing response times.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to set large, rarely-used options to not autoload. Identifies and fixes options from poorly-coded plugins that cache large data with autoload=yes. No functionality is lost.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'optimize_autoload',
			),
			'expired_transients'  => array(
				'title'       => __( 'Expired transients in database', 'technical-site-auditor' ),
				'description' => __( 'Expired transients waste database space.', 'technical-site-auditor' ),
				'why_matters' => __( 'Transients are temporary cached data. When they expire, WordPress doesn\'t automatically delete them. Over time, thousands of expired transients accumulate, bloating your options table and slowing queries.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to delete all expired transients. This is completely safe - transients are designed to be deleted. WordPress and plugins will recreate any needed transients automatically.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_expired_transients',
			),
			'orphaned_postmeta'   => array(
				'title'       => __( 'Orphaned post meta', 'technical-site-auditor' ),
				'description' => __( 'Post meta entries without associated posts.', 'technical-site-auditor' ),
				'why_matters' => __( 'When posts are deleted, their meta data sometimes remains in the database. Over time, this orphaned data accumulates, increasing table size and slowing meta queries.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to delete orphaned post meta. These are "ghost" entries referencing deleted posts - they serve no purpose and can be safely removed.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_orphaned_meta',
			),
			'orphaned_usermeta'   => array(
				'title'       => __( 'Orphaned user meta', 'technical-site-auditor' ),
				'description' => __( 'User meta entries without associated users.', 'technical-site-auditor' ),
				'why_matters' => __( 'When users are deleted, their meta data sometimes remains. This orphaned data serves no purpose and increases the size of your usermeta table unnecessarily.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to delete orphaned user meta. These entries reference deleted users and can be safely removed without affecting any functionality.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_orphaned_meta',
			),
			'excessive_spam'      => array(
				'title'       => __( 'Excessive spam comments', 'technical-site-auditor' ),
				'description' => __( 'Large number of spam comments in database.', 'technical-site-auditor' ),
				'why_matters' => __( 'Spam comments waste database storage and slow down comment queries. With thousands of spam entries, even loading the Comments admin page becomes sluggish. Backups also take longer.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to permanently delete all spam comments. This is safe - spam comments have no value. Consider installing Akismet for automatic spam filtering to prevent future buildup.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_spam_comments',
			),
			'excessive_trash'     => array(
				'title'       => __( 'Excessive trashed posts', 'technical-site-auditor' ),
				'description' => __( 'Large number of trashed posts in database.', 'technical-site-auditor' ),
				'why_matters' => __( 'Trashed posts remain in your database indefinitely by default. Hundreds of trashed posts slow down post queries and waste storage. WordPress should auto-delete after 30 days but doesn\'t always work.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to empty the trash permanently. Make sure you don\'t need any trashed posts before proceeding - this action cannot be undone. Review trash before clicking.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_trash',
			),
			'excessive_revisions' => array(
				'title'       => __( 'Excessive post revisions', 'technical-site-auditor' ),
				'description' => __( 'Posts have too many revisions stored.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress saves a revision every time you click Save. A post edited 100 times has 100 copies in your database. With many posts, revisions can exceed your actual content by 10x or more.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to keep only the latest 5 revisions per post and delete older ones. Then add "define(\'WP_POST_REVISIONS\', 5);" to wp-config.php to limit future revisions.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'clean_revisions',
			),
			'fragmented_tables'   => array(
				'title'       => __( 'Fragmented database tables', 'technical-site-auditor' ),
				'description' => __( 'Tables need optimization to reclaim space.', 'technical-site-auditor' ),
				'why_matters' => __( 'When rows are deleted, the space isn\'t automatically reclaimed. Over time, tables become "fragmented" with wasted space scattered throughout. This slows queries and wastes storage.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to run OPTIMIZE TABLE on fragmented tables. This reclaims wasted space and improves query performance. Large tables may take a few seconds to optimize.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'optimize_tables',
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

		// Check 1: MyISAM tables.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$myisam = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME, TABLE_ROWS, DATA_LENGTH
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND ENGINE = 'MyISAM'
				AND TABLE_NAME LIKE %s",
				DB_NAME,
				$wpdb->esc_like( $wpdb->prefix ) . '%'
			),
			ARRAY_A
		);

		if ( ! empty( $myisam ) ) {
			$issues[] = $this->create_issue(
				'myisam_tables',
				home_url(),
				array(
					'tables' => array_column( $myisam, 'TABLE_NAME' ),
					'count'  => count( $myisam ),
				)
			);
		}

		// Check 2: Autoload size.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$autoload_size = $wpdb->get_var(
			"SELECT SUM(LENGTH(option_value))
			FROM {$wpdb->options}
			WHERE autoload = 'yes'"
		);

		$max_autoload = $this->threshold( 'max_autoload_mb', 1 ) * 1024 * 1024;

		if ( $autoload_size > $max_autoload ) {
			// Get largest autoload options.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$largest = $wpdb->get_results(
				"SELECT option_name, LENGTH(option_value) as size
				FROM {$wpdb->options}
				WHERE autoload = 'yes'
				ORDER BY size DESC
				LIMIT 10",
				ARRAY_A
			);

			$issues[] = $this->create_issue(
				'large_autoload',
				home_url(),
				array(
					'size_mb' => round( $autoload_size / 1024 / 1024, 2 ),
					'max_mb'  => $max_autoload / 1024 / 1024,
					'largest' => $largest,
				)
			);
		}

		// Check 3: Expired transients.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$expired_count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->options}
				WHERE option_name LIKE %s
				AND option_value < %d",
				$wpdb->esc_like( '_transient_timeout_' ) . '%',
				time()
			)
		);

		if ( $expired_count > 0 ) {
			$issues[] = $this->create_issue(
				'expired_transients',
				home_url(),
				array(
					'count' => (int) $expired_count,
				)
			);
		}

		// Check 4: Orphaned postmeta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orphaned_postmeta = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->postmeta} pm
			LEFT JOIN {$wpdb->posts} p ON pm.post_id = p.ID
			WHERE p.ID IS NULL"
		);

		if ( $orphaned_postmeta > 0 ) {
			$issues[] = $this->create_issue(
				'orphaned_postmeta',
				home_url(),
				array(
					'count' => (int) $orphaned_postmeta,
				)
			);
		}

		// Check 5: Orphaned usermeta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orphaned_usermeta = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->usermeta} um
			LEFT JOIN {$wpdb->users} u ON um.user_id = u.ID
			WHERE u.ID IS NULL"
		);

		if ( $orphaned_usermeta > 0 ) {
			$issues[] = $this->create_issue(
				'orphaned_usermeta',
				home_url(),
				array(
					'count' => (int) $orphaned_usermeta,
				)
			);
		}

		// Check 6: Spam comments.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$spam_count     = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'"
		);
		$spam_threshold = $this->threshold( 'spam_threshold', 100 );

		if ( $spam_count > $spam_threshold ) {
			$issues[] = $this->create_issue(
				'excessive_spam',
				home_url(),
				array(
					'count'     => (int) $spam_count,
					'threshold' => $spam_threshold,
				)
			);
		}

		// Check 7: Trashed posts.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$trash_count     = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'"
		);
		$trash_threshold = $this->threshold( 'trash_threshold', 50 );

		if ( $trash_count > $trash_threshold ) {
			$issues[] = $this->create_issue(
				'excessive_trash',
				home_url(),
				array(
					'count'     => (int) $trash_count,
					'threshold' => $trash_threshold,
				)
			);
		}

		// Check 8: Revisions.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total_revisions = $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'"
		);
		$max_revisions   = $this->threshold( 'max_total_revisions', 500 );

		if ( $total_revisions > $max_revisions ) {
			$issues[] = $this->create_issue(
				'excessive_revisions',
				home_url(),
				array(
					'total'     => (int) $total_revisions,
					'threshold' => $max_revisions,
				)
			);
		}

		// Check 9: Fragmented tables.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$fragmented = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT TABLE_NAME, DATA_FREE
				FROM information_schema.TABLES
				WHERE TABLE_SCHEMA = %s
				AND TABLE_NAME LIKE %s
				AND DATA_FREE > 1048576",
				DB_NAME,
				$wpdb->esc_like( $wpdb->prefix ) . '%'
			),
			ARRAY_A
		);

		if ( ! empty( $fragmented ) ) {
			$total_free = array_sum( array_column( $fragmented, 'DATA_FREE' ) );

			$issues[] = $this->create_issue(
				'fragmented_tables',
				home_url(),
				array(
					'tables'       => array_column( $fragmented, 'TABLE_NAME' ),
					'count'        => count( $fragmented ),
					'wasted_mb'    => round( $total_free / 1024 / 1024, 2 ),
				)
			);
		}

		return $issues;
	}
}
