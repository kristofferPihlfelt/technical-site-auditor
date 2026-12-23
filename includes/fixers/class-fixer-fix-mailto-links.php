<?php
/**
 * Fix mailto: Links Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Fix_Mailto_Links class.
 *
 * Adds the missing "mailto:" to links whose destination is a bare email
 * address (href="info@example.com"), in post and page content.
 *
 * - Works from the open email_missing_mailto issues of the latest completed
 *   scan with details['location'] = 'content' and per-issue fix_type
 *   'auto', using each issue's post_id column. Template regions (menus,
 *   widgets, footers) are out of reach and are guided in the checker.
 * - Only addresses listed in details['emails'] that pass is_email(), and only
 *   inside an href attribute whose whole value is that address.
 * - One backup record per run, one row backup (object type 'post_content')
 *   per changed post: the original content, an md5 of the written content
 *   and the addresses changed.
 * - Revert restores a post while it still holds exactly what this fix wrote;
 *   a post edited since only gets the "mailto:" removed again from those
 *   addresses, so later edits are kept.
 */
class WTSA_Fixer_Fix_Mailto_Links extends WTSA_Fixer_Base {

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private $work = null;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_mailto_links';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Add mailto: to Email Links', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add the missing "mailto:" to links in post and page content whose destination is a bare email address, so clicking them opens an email program instead of a broken page. Links in menus, widgets and templates are not changed. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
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
		return array( 'email_missing_mailto' );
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
	 * No Optimize page card: driven by the detected links.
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
	 * Post ID => email addresses to fix, from the latest completed scan.
	 *
	 * @return array<int,string[]>
	 */
	private function get_work() {
		global $wpdb;

		if ( null !== $this->work ) {
			return $this->work;
		}

		$this->work = array();

		$issues_table = $wpdb->prefix . 'wtsa_issues';
		$scans_table  = $wpdb->prefix . 'wtsa_scans';

		foreach ( array( $issues_table, $scans_table ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return $this->work;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$scan_id = (int) $wpdb->get_var( "SELECT id FROM {$scans_table} WHERE status = 'completed' ORDER BY id DESC LIMIT 1" );

		if ( $scan_id <= 0 ) {
			return $this->work;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, fix_type, details FROM {$issues_table}
				WHERE scan_id = %d AND issue_type = %s AND is_fixed = 0 AND ignored = 0 AND post_id > 0
				LIMIT 2000",
				$scan_id,
				'email_missing_mailto'
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $row ) {
			if ( isset( $row['fix_type'] ) && 'auto' !== $row['fix_type'] ) {
				continue;
			}

			$details = json_decode( (string) $row['details'], true );

			if ( ! is_array( $details ) || ( isset( $details['location'] ) && 'content' !== $details['location'] ) || empty( $details['emails'] ) || ! is_array( $details['emails'] ) ) {
				continue;
			}

			$emails = array();

			foreach ( $details['emails'] as $email ) {
				$email = trim( (string) $email );

				if ( '' !== $email && is_email( $email ) ) {
					$emails[] = $email;
				}
			}

			if ( ! empty( $emails ) ) {
				$post_id                = (int) $row['post_id'];
				$existing               = isset( $this->work[ $post_id ] ) ? $this->work[ $post_id ] : array();
				$this->work[ $post_id ] = array_values( array_unique( array_merge( $existing, $emails ) ) );
			}
		}

		return $this->work;
	}

	/**
	 * Add mailto: to href attributes whose whole value is the address.
	 *
	 * @param string $content Content.
	 * @param string $email   Address.
	 * @return string
	 */
	public static function add_mailto( $content, $email ) {
		$pattern = '~((?<![\w-])href\s*=\s*)(["\'])\s*' . preg_quote( $email, '~' ) . '\s*\2~i';

		$result = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $email ) {
				return $m[1] . $m[2] . 'mailto:' . $email . $m[2];
			},
			(string) $content
		);

		return null === $result ? (string) $content : $result;
	}

	/**
	 * Remove the mailto: this fix added (revert of an edited post).
	 *
	 * @param string $content Content.
	 * @param string $email   Address.
	 * @return string
	 */
	public static function remove_mailto( $content, $email ) {
		$pattern = '~((?<![\w-])href\s*=\s*)(["\'])mailto:' . preg_quote( $email, '~' ) . '\2~i';

		$result = preg_replace_callback(
			$pattern,
			function ( $m ) use ( $email ) {
				return $m[1] . $m[2] . $email . $m[2];
			},
			(string) $content
		);

		return null === $result ? (string) $content : $result;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && ! empty( $this->get_work() );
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

		return __( 'The latest scan found no email link without mailto: in post or page content. Links in menus, widgets and templates have to be changed by hand.', 'technical-site-auditor' );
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

		$work = $this->get_work();

		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			$this->get_name(),
			array( 'count' => 0 ),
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
				'count'     => 0,
			)
		);

		$links      = 0;
		$posts      = 0;
		$capture_ok = true;

		foreach ( $work as $post_id => $emails ) {
			$post = get_post( $post_id );

			if ( ! $post ) {
				continue;
			}

			$content = (string) $post->post_content;
			$changed = array();

			foreach ( $emails as $email ) {
				$new = self::add_mailto( $content, $email );

				if ( $new !== $content ) {
					$content   = $new;
					$changed[] = $email;
				}
			}

			if ( empty( $changed ) ) {
				continue;
			}

			$stored = $this->backup->store_rows(
				$backup_id,
				'post_content',
				array(
					array(
						'ID'           => (int) $post_id,
						'post_content' => (string) $post->post_content,
						'fixed_md5'    => md5( $content ),
						'emails'       => $changed,
					),
				)
			);

			if ( is_wp_error( $stored ) ) {
				$capture_ok = false;
				break;
			}

			// Direct write: wp_update_post() would run kses for users without
			// unfiltered_html and could strip unrelated markup.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $content ),
				array( 'ID' => (int) $post_id ),
				array( '%s' ),
				array( '%d' )
			);

			if ( false !== $result ) {
				clean_post_cache( (int) $post_id );
				$links += count( $changed );
				++$posts;
			}
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id' => $backup_id,
				'count'     => $links,
				'posts'     => $posts,
			)
		);

		$this->work = null;

		if ( 0 === $posts ) {
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => $capture_ok
					? __( 'No link was changed: the listed addresses are no longer used as bare link destinations in the content (it may have been edited since the scan).', 'technical-site-auditor' )
					: __( 'No link was changed: the content could not be backed up first. No data was lost.', 'technical-site-auditor' ),
			);
		}

		$message = sprintf(
			/* translators: 1: number of addresses, 2: number of posts */
			__( 'Added mailto: to %1$d email links in %2$d posts. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			$links,
			$posts
		);

		if ( ! $capture_ok ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the remaining posts were left untouched. Run this fix again to continue.', 'technical-site-auditor' );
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
		$reversed = 0;
		$skipped  = 0;
		$failed   = 0;
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'post_content', $after_id, 200 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$data     = $row['data'];
				$post_id  = isset( $data['ID'] ) ? (int) $data['ID'] : 0;
				$current  = $post_id > 0 && get_post( $post_id ) ? (string) get_post_field( 'post_content', $post_id, 'raw' ) : null;

				if ( null === $current ) {
					++$skipped;
					continue;
				}

				if ( isset( $data['fixed_md5'] ) && md5( $current ) === $data['fixed_md5'] ) {
					$new     = (string) $data['post_content'];
					$counter = 'restored';
				} else {
					$new = $current;

					foreach ( (array) ( isset( $data['emails'] ) ? $data['emails'] : array() ) as $email ) {
						$new = self::remove_mailto( $new, (string) $email );
					}

					if ( $new === $current ) {
						++$skipped;
						continue;
					}

					$counter = 'reversed';
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->update(
					$wpdb->posts,
					array( 'post_content' => $new ),
					array( 'ID' => $post_id ),
					array( '%s' ),
					array( '%d' )
				);

				if ( false === $result ) {
					++$failed;
					continue;
				}

				clean_post_cache( $post_id );

				if ( 'restored' === $counter ) {
					++$restored;
				} else {
					++$reversed;
				}
			}
		} while ( ! empty( $rows ) );

		$message = sprintf(
			/* translators: 1: restored posts, 2: reversed posts, 3: skipped posts */
			__( 'Restored the original content of %1$d posts; in %2$d posts edited since, only the added mailto: was removed again; %3$d skipped (deleted, or nothing left to undo).', 'technical-site-auditor' ),
			$restored,
			$reversed,
			$skipped
		);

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
