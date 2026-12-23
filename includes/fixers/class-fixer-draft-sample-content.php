<?php
/**
 * Draft Sample Content Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Draft_Sample_Content class.
 *
 * Moves the published sample content the content checker found back to
 * draft: WordPress's "Hello world!" post and "Sample Page" and WooCommerce's
 * sample products - exactly the IDs in the sample_content_published issue's
 * details['draftable_ids']. Pages that merely contain lorem ipsum text
 * (details['review_ids']) are never touched: they may be real pages with one
 * unfinished section.
 *
 * Nothing is deleted. The backup record stores every post's previous status
 * and revert puts it back, for posts that are still drafts.
 */
class WTSA_Fixer_Draft_Sample_Content extends WTSA_Fixer_Base {

	/**
	 * Per-request cache of the IDs.
	 *
	 * @var int[]|null
	 */
	private $ids = null;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'draft_sample_content';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Unpublish Sample Content', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Switch WordPress\'s "Hello world!" post and "Sample Page", and WooCommerce\'s sample products, from published to draft, so visitors and search engines no longer see them. Nothing is deleted, and pages that only contain placeholder text are not touched. Check your menus for links to these items afterwards. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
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
		return array( 'sample_content_published' );
	}

	/**
	 * One-time change; never "active".
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card: driven by the detected items.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Revertible.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Draftable IDs from the latest completed scan, still published.
	 *
	 * @return int[]
	 */
	public function get_draftable_ids() {
		global $wpdb;

		if ( null !== $this->ids ) {
			return $this->ids;
		}

		$this->ids = array();

		$issues_table = $wpdb->prefix . 'wtsa_issues';
		$scans_table  = $wpdb->prefix . 'wtsa_scans';

		foreach ( array( $issues_table, $scans_table ) as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
				return $this->ids;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$scan_id = (int) $wpdb->get_var( "SELECT id FROM {$scans_table} WHERE status = 'completed' ORDER BY id DESC LIMIT 1" );

		if ( $scan_id <= 0 ) {
			return $this->ids;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT details FROM {$issues_table} WHERE scan_id = %d AND issue_type = %s AND is_fixed = 0 AND ignored = 0",
				$scan_id,
				'sample_content_published'
			)
		);

		$ids = array();

		foreach ( (array) $rows as $raw ) {
			$details = json_decode( (string) $raw, true );

			if ( is_array( $details ) && ! empty( $details['draftable_ids'] ) && is_array( $details['draftable_ids'] ) ) {
				foreach ( $details['draftable_ids'] as $id ) {
					$ids[ (int) $id ] = true;
				}
			}
		}

		foreach ( array_keys( $ids ) as $id ) {
			$post = $id > 0 ? get_post( $id ) : null;

			// Only the default content types, and only while still published.
			if ( $post && 'publish' === $post->post_status && in_array( $post->post_type, array( 'post', 'page', 'product' ), true ) ) {
				$this->ids[] = (int) $id;
			}
		}

		return $this->ids;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! empty( $this->get_draftable_ids() );
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return __( 'The latest scan found no published WordPress or WooCommerce sample content that is still published. Pages with placeholder text are listed for review only and are never unpublished automatically.', 'technical-site-auditor' );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$ids = $this->get_draftable_ids();

		if ( empty( $ids ) ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$items = array();

		foreach ( $ids as $id ) {
			$items[] = array(
				'ID'          => $id,
				'post_status' => get_post_status( $id ),
				'title'       => get_the_title( $id ),
			);
		}

		// Record first, with every previous status.
		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of items */
				__( 'Moved %d sample items to draft', 'technical-site-auditor' ),
				count( $items )
			),
			array( 'posts' => $items ),
			count( $items ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$done   = array();
		$titles = array();

		foreach ( $items as $item ) {
			$result = wp_update_post(
				array(
					'ID'          => $item['ID'],
					'post_status' => 'draft',
				),
				true
			);

			if ( ! is_wp_error( $result ) && $result ) {
				$done[]   = $item;
				$titles[] = $item['title'];
			}
		}

		$this->backup->update_backup_data( $backup_id, array( 'posts' => $done ) );

		$this->ids = null;

		if ( empty( $done ) ) {
			$this->backup->delete_backup( $backup_id );

			return array(
				'success' => false,
				'message' => __( 'No item could be switched to draft. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: number of items, 2: titles */
				__( 'Moved %1$d sample items to draft: %2$s. Nothing was deleted. Remove any menu links to them under Appearance → Menus or in the Navigation block. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
				count( $done ),
				implode( ', ', array_slice( $titles, 0, 10 ) ) . ( count( $titles ) > 10 ? ', …' : '' )
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Restores the previous status of every item that is still a draft; an
	 * item edited, published or deleted since is left alone.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$items = isset( $backup_data['posts'] ) && is_array( $backup_data['posts'] ) ? $backup_data['posts'] : array();

		if ( empty( $items ) ) {
			return array(
				'success' => false,
				'message' => __( 'No items were stored for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		$restored = 0;
		$skipped  = 0;
		$failed   = 0;

		foreach ( $items as $item ) {
			$id     = isset( $item['ID'] ) ? (int) $item['ID'] : 0;
			$status = isset( $item['post_status'] ) ? (string) $item['post_status'] : 'publish';

			if ( $id <= 0 || 'draft' !== get_post_status( $id ) ) {
				++$skipped;
				continue;
			}

			$result = wp_update_post(
				array(
					'ID'          => $id,
					'post_status' => $status,
				),
				true
			);

			if ( is_wp_error( $result ) || ! $result ) {
				++$failed;
				continue;
			}

			++$restored;
		}

		$message = sprintf(
			/* translators: 1: restored items, 2: skipped items */
			__( 'Published %1$d sample items again (%2$d skipped because they are no longer drafts or were deleted).', 'technical-site-auditor' ),
			$restored,
			$skipped
		);

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of items */
				__( '%d could not be restored — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => 0 === $failed,
			'message' => $message,
		);
	}
}
