<?php
/**
 * Content Link Fixers.
 *
 * Auto-fixes for link issues in post content.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Update_Redirect_Links class.
 *
 * Updates internal links that redirect to point directly to the final URL.
 */
class WTSA_Fixer_Update_Redirect_Links extends WTSA_Fixer_Base {

	public function get_action() {
		return 'update_redirect_link';
	}

	public function get_description() {
		return __( 'Update internal links that redirect to use final URLs', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'content';
	}

	public function get_related_issues() {
		return array( 'link_via_redirect' );
	}

	public function is_active() {
		return false; // This is a one-time fix per scan.
	}

	public function can_apply() {
		// Check if we have redirect link issues from the last scan.
		return $this->get_redirect_links_count() > 0;
	}

	public function get_status_info() {
		$count = $this->get_redirect_links_count();
		if ( $count === 0 ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'No redirect links found in recent scan', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( 'Ready to fix %d redirect links', 'technical-site-auditor' ),
				$count
			),
		);
	}

	/**
	 * Get count of redirect link issues.
	 *
	 * @return int
	 */
	private function get_redirect_links_count() {
		global $wpdb;

		$table = $wpdb->prefix . 'wtsa_issues';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		if ( $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) !== $table ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE issue_type = %s AND status = 'open'",
				'link_via_redirect'
			)
		);
	}

	/**
	 * Get redirect link issues with details.
	 *
	 * @return array
	 */
	private function get_redirect_issues() {
		global $wpdb;

		$table = $wpdb->prefix . 'wtsa_issues';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE issue_type = %s AND status = 'open'",
				'link_via_redirect'
			),
			ARRAY_A
		);
	}

	public function apply() {
		$issues = $this->get_redirect_issues();

		if ( empty( $issues ) ) {
			return array(
				'success' => false,
				'message' => __( 'No redirect link issues found.', 'technical-site-auditor' ),
			);
		}

		$fixed_count   = 0;
		$posts_updated = array();
		$backup_data   = array();

		foreach ( $issues as $issue ) {
			$url     = $issue['url'];
			$details = maybe_unserialize( $issue['details'] );

			if ( empty( $details['links'] ) ) {
				continue;
			}

			// Find the post ID from the URL.
			$post_id = url_to_postid( $url );

			if ( ! $post_id ) {
				continue;
			}

			$post = get_post( $post_id );

			if ( ! $post ) {
				continue;
			}

			// Store original content for backup.
			if ( ! isset( $backup_data[ $post_id ] ) ) {
				$backup_data[ $post_id ] = $post->post_content;
			}

			$content = $post->post_content;
			$changed = false;

			foreach ( $details['links'] as $redirect_url ) {
				// Get final URL.
				$final_url = $this->get_final_url( $redirect_url );

				if ( $final_url && $final_url !== $redirect_url ) {
					$content = str_replace(
						'href="' . esc_attr( $redirect_url ) . '"',
						'href="' . esc_attr( $final_url ) . '"',
						$content
					);
					$content = str_replace(
						"href='" . esc_attr( $redirect_url ) . "'",
						"href='" . esc_attr( $final_url ) . "'",
						$content
					);
					$changed = true;
					++$fixed_count;
				}
			}

			if ( $changed ) {
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_content' => $content,
					)
				);
				$posts_updated[] = $post_id;
			}
		}

		if ( $fixed_count === 0 ) {
			return array(
				'success' => false,
				'message' => __( 'Could not determine final URLs for redirect links.', 'technical-site-auditor' ),
			);
		}

		// Create backup.
		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			$this->get_description(),
			array(
				'posts'    => $backup_data,
				'post_ids' => $posts_updated,
			),
			$fixed_count,
			true
		);

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: number of links updated, 2: number of posts */
				__( 'Updated %1$d links in %2$d posts to use final URLs.', 'technical-site-auditor' ),
				$fixed_count,
				count( $posts_updated )
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Get the final URL after following redirects.
	 *
	 * @param string $url URL to follow.
	 * @return string|false Final URL or false on error.
	 */
	private function get_final_url( $url ) {
		$response = wp_remote_head(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 5,
				'sslverify'   => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		// Get the final URL from response.
		$http_response = $response['http_response'];
		if ( $http_response && method_exists( $http_response, 'get_response_object' ) ) {
			$response_obj = $http_response->get_response_object();
			if ( $response_obj && isset( $response_obj->url ) ) {
				return $response_obj->url;
			}
		}

		// Fallback: check Location header.
		$location = wp_remote_retrieve_header( $response, 'location' );
		if ( ! empty( $location ) ) {
			return $location;
		}

		return false;
	}

	public function revert( $backup_data ) {
		if ( empty( $backup_data['posts'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'No backup data found.', 'technical-site-auditor' ),
			);
		}

		foreach ( $backup_data['posts'] as $post_id => $original_content ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $original_content,
				)
			);
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( 'Restored original content in %d posts.', 'technical-site-auditor' ),
				count( $backup_data['posts'] )
			),
		);
	}
}

/**
 * WTSA_Fixer_Fix_Mixed_Content_Links class.
 *
 * Updates http:// links to https:// in post content.
 * Note: This supplements the existing mixed_content fixer which handles output filtering.
 */
class WTSA_Fixer_Fix_Mixed_Content_In_DB extends WTSA_Fixer_Base {

	public function get_action() {
		return 'fix_mixed_content_db';
	}

	public function get_description() {
		return __( 'Update http:// URLs to https:// in database content', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'content';
	}

	public function get_related_issues() {
		return array( 'mixed_content', 'http_links_in_content' );
	}

	public function is_active() {
		return false; // One-time fix.
	}

	public function can_apply() {
		return is_ssl() && $this->get_http_links_count() > 0;
	}

	public function get_status_info() {
		if ( ! is_ssl() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Site is not using HTTPS', 'technical-site-auditor' ),
			);
		}

		$count = $this->get_http_links_count();
		if ( $count === 0 ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'No HTTP links found in content', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( 'Ready to update ~%d HTTP references', 'technical-site-auditor' ),
				$count
			),
		);
	}

	/**
	 * Get count of posts with http:// links to our domain.
	 *
	 * @return int
	 */
	private function get_http_links_count() {
		global $wpdb;

		$site_url    = home_url();
		$http_domain = str_replace( 'https://', 'http://', $site_url );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts}
				WHERE post_status = 'publish'
				AND (post_content LIKE %s OR post_content LIKE %s)",
				'%' . $wpdb->esc_like( $http_domain ) . '%',
				'%src="http://%'
			)
		);
	}

	public function apply() {
		global $wpdb;

		$site_url     = home_url();
		$http_domain  = str_replace( 'https://', 'http://', $site_url );
		$https_domain = $site_url;

		// Get posts with HTTP links.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE post_status = 'publish'
				AND post_content LIKE %s
				LIMIT 500",
				'%' . $wpdb->esc_like( $http_domain ) . '%'
			),
			ARRAY_A
		);

		if ( empty( $posts ) ) {
			return array(
				'success' => false,
				'message' => __( 'No HTTP links found to fix.', 'technical-site-auditor' ),
			);
		}

		$backup_data   = array();
		$updated_count = 0;

		foreach ( $posts as $post ) {
			$backup_data[ $post['ID'] ] = $post['post_content'];

			$new_content = str_replace( $http_domain, $https_domain, $post['post_content'] );

			if ( $new_content !== $post['post_content'] ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$wpdb->posts,
					array( 'post_content' => $new_content ),
					array( 'ID' => $post['ID'] ),
					array( '%s' ),
					array( '%d' )
				);
				++$updated_count;
			}
		}

		// Also update post meta (for page builders, etc.).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->postmeta}
				SET meta_value = REPLACE(meta_value, %s, %s)
				WHERE meta_value LIKE %s",
				$http_domain,
				$https_domain,
				'%' . $wpdb->esc_like( $http_domain ) . '%'
			)
		);

		// Update options (widgets, etc.).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options}
				SET option_value = REPLACE(option_value, %s, %s)
				WHERE option_value LIKE %s
				AND option_name NOT LIKE '_transient%'",
				$http_domain,
				$https_domain,
				'%' . $wpdb->esc_like( $http_domain ) . '%'
			)
		);

		// Clear caches.
		wp_cache_flush();

		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			$this->get_description(),
			array(
				'posts'       => $backup_data,
				'http_domain' => $http_domain,
			),
			$updated_count,
			true
		);

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( 'Updated HTTP to HTTPS in %d posts and across post meta/options.', 'technical-site-auditor' ),
				$updated_count
			),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		global $wpdb;

		if ( empty( $backup_data['posts'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'No backup data found.', 'technical-site-auditor' ),
			);
		}

		foreach ( $backup_data['posts'] as $post_id => $original_content ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $original_content ),
				array( 'ID' => $post_id ),
				array( '%s' ),
				array( '%d' )
			);
		}

		// Note: We can't easily revert postmeta/options changes.
		// The backup only stores post content.

		wp_cache_flush();

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( 'Restored original content in %d posts. Note: post meta and options changes were not reverted.', 'technical-site-auditor' ),
				count( $backup_data['posts'] )
			),
		);
	}
}
