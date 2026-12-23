<?php
/**
 * Fix Staging URLs Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Fix_Staging_Urls class.
 *
 * Replaces references to the development / staging hosts the content checker
 * found (staging_urls_found, details['hosts']) with this site's own address,
 * in post content and excerpts.
 *
 * - Only hosts from open issues of the latest completed scan whose per-issue
 *   fix_type is still 'auto' (the checker downgrades issues whose host is not
 *   in post content - theme, widget or plugin settings - to guided). Public
 *   IP addresses are never rewritten: they are more likely another service
 *   than a copy of this site.
 * - Host-boundary safe: "//staging.example.com" matches only where that host
 *   ends (followed by ":port", "/", "?", "#", a quote, whitespace, ... or the
 *   end), so staging.example.com.au or sub.staging.example.com are never
 *   touched. http://, https:// and protocol-relative //host are handled; the
 *   scheme becomes this site's scheme.
 * - Only the host (and port) is replaced; paths are kept.
 * - One backup record per run; every changed post is captured as a row
 *   backup (object type 'post_content') immediately before it is written.
 * - Revert restores a post only while it still holds exactly what this fix
 *   wrote; posts edited since are left as they are and listed.
 */
class WTSA_Fixer_Fix_Staging_Urls extends WTSA_Fixer_Base {

	/**
	 * Posts read per query.
	 *
	 * @var int
	 */
	const READ_CHUNK = 100;

	/**
	 * Seconds one run may spend.
	 *
	 * @var int
	 */
	const TIME_BUDGET = 20;

	/**
	 * Per-request cache of the hosts to rewrite.
	 *
	 * @var string[]|null
	 */
	private $hosts = null;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_staging_urls';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Replace Staging URLs in Content', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Replace links and file references to the development or staging hosts found by the scan (localhost, .test/.local domains, staging subdomains, temporary hosting URLs) with this site\'s address, in post and page content and excerpts. Only exact host matches are changed and paths are kept. Theme files, widgets, the Customizer and page-builder data are not changed. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'content';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'staging_urls_found' );
	}

	/**
	 * One-time content rewrite; never "active".
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card: driven by the detected hosts.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Revertible (row backups, 30 days).
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Post statuses that are rewritten (revisions are history and stay).
	 *
	 * @return string[]
	 */
	private static function statuses() {
		return array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Development hosts from the latest completed scan.
	 *
	 * @return string[] Lower-case host names.
	 */
	public function get_hosts() {
		global $wpdb;

		if ( null !== $this->hosts ) {
			return $this->hosts;
		}

		$this->hosts = array();

		$issues_table = $wpdb->prefix . 'wtsa_issues';
		$scans_table  = $wpdb->prefix . 'wtsa_scans';

		if ( ! $this->table_exists( $issues_table ) || ! $this->table_exists( $scans_table ) ) {
			return $this->hosts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$scan_id = (int) $wpdb->get_var( "SELECT id FROM {$scans_table} WHERE status = 'completed' ORDER BY id DESC LIMIT 1" );

		if ( $scan_id <= 0 ) {
			return $this->hosts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT fix_type, details FROM {$issues_table} WHERE scan_id = %d AND issue_type = %s AND is_fixed = 0 AND ignored = 0 LIMIT 2000",
				$scan_id,
				'staging_urls_found'
			),
			ARRAY_A
		);

		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$hosts     = array();

		foreach ( (array) $rows as $row ) {
			if ( isset( $row['fix_type'] ) && 'auto' !== $row['fix_type'] ) {
				continue;
			}

			$details = json_decode( (string) $row['details'], true );

			if ( ! is_array( $details ) || empty( $details['hosts'] ) || ! is_array( $details['hosts'] ) ) {
				continue;
			}

			foreach ( $details['hosts'] as $host ) {
				$host = strtolower( trim( (string) $host ) );

				if ( '' === $host || $host === $site_host || ! preg_match( '/^[a-z0-9.\-]+$|^\[[0-9a-f:]+\]$/', $host ) ) {
					continue;
				}

				// A public IP address is another server, not a copy of this site.
				$ip = trim( $host, '[]' );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					continue;
				}

				$hosts[ $host ] = true;
			}
		}

		$this->hosts = array_keys( $hosts );

		return $this->hosts;
	}

	/**
	 * Replace every reference to the given hosts in a text.
	 *
	 * @param string   $text  Text.
	 * @param string[] $hosts Hosts.
	 * @return string
	 */
	public static function replace_hosts( $text, array $hosts ) {
		if ( ! is_string( $text ) || '' === $text || empty( $hosts ) ) {
			return $text;
		}

		$home   = wp_parse_url( home_url() );
		$scheme = isset( $home['scheme'] ) ? $home['scheme'] : 'https';
		$target = ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		if ( '' === $target ) {
			return $text;
		}

		foreach ( $hosts as $host ) {
			if ( false === stripos( $text, '//' . $host ) ) {
				continue;
			}

			$pattern = '~(https?:)?//' . preg_quote( $host, '~' ) . '(?::\d+)?(?![A-Za-z0-9_\-]|\.[A-Za-z0-9])~i';

			$result = preg_replace_callback(
				$pattern,
				function ( $m ) use ( $scheme, $target ) {
					// Group 1 is absent from $m when the URL is protocol-relative.
					return ( ! empty( $m[1] ) ? $scheme . ':' : '' ) . '//' . $target;
				},
				$text
			);

			if ( null !== $result ) {
				$text = $result;
			}
		}

		return $text;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && ! empty( $this->get_hosts() );
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->backup->rows_table_exists() ) {
			return __( 'The backup table is missing, so these changes could not be undone. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
		}

		return __( 'The latest scan found no development host in post content. References in theme files, widgets, menus or plugin settings have to be changed by hand (see the issue\'s instructions).', 'technical-site-auditor' );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		if ( ! $this->can_apply() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$hosts = $this->get_hosts();

		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			sprintf(
				/* translators: %s: host names */
				__( 'Replaced staging hosts in content: %s', 'technical-site-auditor' ),
				implode( ', ', $hosts )
			),
			array(
				'hosts' => $hosts,
				'count' => 0,
			),
			0,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id' => $backup_id,
				'hosts'     => $hosts,
				'count'     => 0,
			)
		);

		$statuses     = self::statuses();
		$status_in    = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$likes        = array();
		$like_sql     = array();

		foreach ( $hosts as $host ) {
			$like       = '%' . $wpdb->esc_like( '//' . $host ) . '%';
			$likes[]    = $like;
			$likes[]    = $like;
			$like_sql[] = 'post_content LIKE %s OR post_excerpt LIKE %s';
		}

		$deadline   = microtime( true ) + self::TIME_BUDGET;
		$cursor     = 0;
		$updated    = 0;
		$capture_ok = true;
		$timed_out  = false;

		while ( true ) {
			if ( microtime( true ) >= $deadline ) {
				$timed_out = true;
				break;
			}

			// $status_in and $like_sql are placeholder lists only; the values are passed below.
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT ID, post_content, post_excerpt FROM {$wpdb->posts}
					WHERE ID > %d AND post_status IN ({$status_in}) AND ( " . implode( ' OR ', $like_sql ) . ' )
					ORDER BY ID ASC LIMIT %d',
					array_merge( array( $cursor ), $statuses, $likes, array( self::READ_CHUNK ) )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

			if ( empty( $rows ) ) {
				break;
			}

			foreach ( $rows as $row ) {
				$cursor  = max( $cursor, (int) $row['ID'] );
				$content = self::replace_hosts( (string) $row['post_content'], $hosts );
				$excerpt = self::replace_hosts( (string) $row['post_excerpt'], $hosts );

				if ( $content === $row['post_content'] && $excerpt === $row['post_excerpt'] ) {
					continue;
				}

				$stored = $this->backup->store_rows(
					$backup_id,
					'post_content',
					array(
						array(
							'ID'           => (int) $row['ID'],
							'post_content' => (string) $row['post_content'],
							'post_excerpt' => (string) $row['post_excerpt'],
							'fixed_md5'    => md5( $content . "\0" . $excerpt ),
						),
					)
				);

				if ( is_wp_error( $stored ) ) {
					$capture_ok = false;
					break 2;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->update(
					$wpdb->posts,
					array(
						'post_content' => $content,
						'post_excerpt' => $excerpt,
					),
					array( 'ID' => (int) $row['ID'] ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				if ( false !== $result ) {
					clean_post_cache( (int) $row['ID'] );
					++$updated;
				}
			}
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id' => $backup_id,
				'hosts'     => $hosts,
				'count'     => $updated,
			)
		);

		if ( 0 === $updated ) {
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => $capture_ok
					? __( 'No post content references these hosts any more. Theme files, widgets, menus or plugin settings have to be changed by hand.', 'technical-site-auditor' )
					: __( 'Nothing was changed: the content could not be backed up first. No data was lost.', 'technical-site-auditor' ),
			);
		}

		$message = sprintf(
			/* translators: 1: number of posts, 2: host names, 3: site address */
			__( 'Replaced %2$s with %3$s in %1$d posts. It can be undone from Fixes → Applied & history for 30 days. Theme files, widgets, menus, the Customizer and page-builder data were not changed; clear your caches and scan again.', 'technical-site-auditor' ),
			$updated,
			implode( ', ', $hosts ),
			home_url()
		);

		if ( ! $capture_ok ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the remaining posts were left untouched. Run this fix again to continue.', 'technical-site-auditor' );
		} elseif ( $timed_out ) {
			$message .= ' ' . __( 'More posts may contain these hosts; run this fix again to continue.', 'technical-site-auditor' );
		}

		$result = array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);

		// More work is left: the finding must stay open, or the next run is
		// refused because no open finding names a host any more.
		if ( ! $capture_ok || $timed_out ) {
			$result['incomplete'] = true;
		}

		return $result;
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data        Backup data.
	 * @param int   $fallback_backup_id Backup record ID.
	 * @return array
	 */
	public function revert( $backup_data, $fallback_backup_id = 0 ) {
		global $wpdb;

		$backup_id = isset( $backup_data['backup_id'] ) ? (int) $backup_data['backup_id'] : (int) $fallback_backup_id;

		if ( $backup_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		if ( 0 === $this->backup->count_rows( $backup_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$restored = 0;
		$edited   = array();
		$failed   = 0;
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'post_content', $after_id, 200 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$data     = $row['data'];
				$post_id  = isset( $data['ID'] ) ? (int) $data['ID'] : 0;

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$current = $post_id > 0 ? $wpdb->get_row( $wpdb->prepare( "SELECT post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d", $post_id ), ARRAY_A ) : null;

				if ( ! $current ) {
					continue;
				}

				if ( (string) $current['post_content'] === (string) $data['post_content'] && (string) $current['post_excerpt'] === (string) $data['post_excerpt'] ) {
					continue; // Already the original.
				}

				if ( empty( $data['fixed_md5'] ) || md5( $current['post_content'] . "\0" . $current['post_excerpt'] ) !== $data['fixed_md5'] ) {
					// Edited since the fix: the old copy would wipe those edits.
					$edited[] = $post_id;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->update(
					$wpdb->posts,
					array(
						'post_content' => (string) $data['post_content'],
						'post_excerpt' => (string) $data['post_excerpt'],
					),
					array( 'ID' => $post_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				if ( false === $result ) {
					++$failed;
					continue;
				}

				clean_post_cache( $post_id );
				++$restored;
			}
		} while ( ! empty( $rows ) );

		$message = sprintf(
			/* translators: %d: number of posts */
			__( 'Restored the previous content of %d posts.', 'technical-site-auditor' ),
			$restored
		);

		if ( ! empty( $edited ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: post IDs */
				__( 'These posts were edited after the fix and were left as they are, so those edits are kept (post IDs): %s.', 'technical-site-auditor' ),
				implode( ', ', array_slice( $edited, 0, 20 ) ) . ( count( $edited ) > 20 ? ', …' : '' )
			);
		}

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of posts */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => 0 === $failed,
			'message' => $message,
		);
	}
}
