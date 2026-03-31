<?php
/**
 * Mixed Content Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Mixed_Content class.
 */
class WTSA_Fixer_Mixed_Content extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_mixed_content';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Update http:// links to https:// in post content', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'meta';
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
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'mixed_content' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Only if site uses HTTPS.
		if ( ! is_ssl() ) {
			return false;
		}

		return $this->get_affected_count() > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		// Check HTTPS first.
		if ( ! is_ssl() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Site is not using HTTPS', 'technical-site-auditor' ),
			);
		}

		$count = $this->get_affected_count();

		if ( $count > 0 ) {
			return array(
				'can_apply' => true,
				'reason'    => sprintf(
					/* translators: %d: number of posts */
					_n(
						'%d post contains http:// links',
						'%d posts contain http:// links',
						$count,
						'technical-site-auditor'
					),
					$count
				),
			);
		}

		return array(
			'can_apply' => false,
			'reason'    => __( 'No http:// links found in content', 'technical-site-auditor' ),
		);
	}

	/**
	 * Get count of affected posts.
	 *
	 * @return int
	 */
	public function get_affected_count() {
		global $wpdb;

		$site_url_http = str_replace( 'https://', 'http://', home_url() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->posts}
				WHERE post_content LIKE %s
				AND post_status IN ('publish', 'draft', 'pending', 'private')",
				'%' . $wpdb->esc_like( $site_url_http ) . '%'
			)
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$site_url_http  = str_replace( 'https://', 'http://', home_url() );
		$site_url_https = home_url();

		// Get all affected posts for backup.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$affected_posts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ID, post_content FROM {$wpdb->posts}
				WHERE post_content LIKE %s
				AND post_status IN ('publish', 'draft', 'pending', 'private')",
				'%' . $wpdb->esc_like( $site_url_http ) . '%'
			),
			ARRAY_A
		);

		if ( empty( $affected_posts ) ) {
			return array(
				'success' => true,
				'message' => __( 'No mixed content found.', 'technical-site-auditor' ),
				'count'   => 0,
			);
		}

		// Create backup with original content.
		$backup_data = array();
		foreach ( $affected_posts as $post ) {
			$backup_data[ $post['ID'] ] = $post['post_content'];
		}

		$backup_id = $this->backup->create_backup(
			$this->get_type(),
			$this->get_action(),
			sprintf(
				/* translators: %d: number of posts */
				__( 'Fixed mixed content in %d posts', 'technical-site-auditor' ),
				count( $affected_posts )
			),
			$backup_data,
			count( $affected_posts ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Perform update.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts}
				SET post_content = REPLACE(post_content, %s, %s)
				WHERE post_content LIKE %s
				AND post_status IN ('publish', 'draft', 'pending', 'private')",
				$site_url_http,
				$site_url_https,
				'%' . $wpdb->esc_like( $site_url_http ) . '%'
			)
		);

		// Clear cache.
		wp_cache_flush();

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of posts */
				__( 'Fixed mixed content in %d posts.', 'technical-site-auditor' ),
				count( $affected_posts )
			),
			'count'     => count( $affected_posts ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data (post_id => original_content).
	 * @return array
	 */
	public function revert( $backup_data ) {
		global $wpdb;

		$reverted = 0;

		foreach ( $backup_data as $post_id => $original_content ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $original_content ),
				array( 'ID' => $post_id ),
				array( '%s' ),
				array( '%d' )
			);

			if ( false !== $result ) {
				++$reverted;
				clean_post_cache( $post_id );
			}
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: number of posts */
				__( 'Reverted mixed content fix for %d posts.', 'technical-site-auditor' ),
				$reverted
			),
		);
	}
}
