<?php
/**
 * Limit Revisions Fixer.
 *
 * Caps post revisions at 5 per post via the wp_revisions_to_keep filter on
 * sites where WP_POST_REVISIONS is unlimited.
 *
 * What WordPress does with the limit - and what the messages therefore have
 * to say: wp_save_post_revision() deletes every revision beyond the limit
 * the next time a post is saved (core revision.php). Those deletions happen
 * outside this plugin's backups and cannot be undone, and reverting this fix
 * does not bring them back. The companion cleanup (clean_revisions) deletes
 * the same excess revisions WITH a 30-day backup, so the messages offer it
 * first.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Limit_Revisions class.
 */
class WTSA_Fixer_Limit_Revisions extends WTSA_Fixer_Base {

	/**
	 * Number of revisions to keep per post.
	 *
	 * @var int
	 */
	const REVISIONS_TO_KEEP = 5;

	/**
	 * State option (moved here from WTSA_Fixer_Base::option_name_map()).
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_limit_revisions';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'limit_revisions';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Limit Post Revisions', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Keep at most 5 revisions per post when WP_POST_REVISIONS is unlimited. WordPress applies the limit to existing posts too: the next time a post is saved, its revisions beyond the 5 newest are deleted permanently, without a backup. Run Clean Revisions first if you want an undo for those.', 'technical-site-auditor' );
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
		return array( 'revisions_unlimited' );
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
	 * Whether WP_POST_REVISIONS leaves revisions unlimited.
	 *
	 * Core always defines the constant (default true = unlimited). A number,
	 * including one above 5, is a choice the site made in wp-config.php and is
	 * respected: the fix only applies to the unlimited case (true or -1),
	 * which is also the only case the checker reports.
	 *
	 * @return bool
	 */
	public static function constant_is_unlimited() {
		if ( ! defined( 'WP_POST_REVISIONS' ) ) {
			return true;
		}

		$value = WP_POST_REVISIONS;

		if ( true === $value ) {
			return true;
		}

		if ( is_numeric( $value ) ) {
			return (int) $value < 0;
		}

		return false;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active() && self::constant_is_unlimited();
	}

	/**
	 * Why the fix cannot be applied.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active: revisions are limited to 5 per post.', 'technical-site-auditor' );
		}

		if ( ! self::constant_is_unlimited() ) {
			return __( 'Not needed: WP_POST_REVISIONS in wp-config.php already sets a revision limit, and this fix never overrides it.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * The excess revisions WordPress would delete on the next saves.
	 *
	 * @return int
	 */
	private function count_revisions_over_limit() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(excess), 0) FROM (
					SELECT COUNT(*) - %d AS excess
					FROM {$wpdb->posts}
					WHERE post_type = 'revision' AND post_parent > 0 AND post_name NOT LIKE %s
					GROUP BY post_parent
					HAVING COUNT(*) > %d
				) AS t",
				self::REVISIONS_TO_KEEP,
				'%' . $wpdb->esc_like( '-autosave-v1' ),
				self::REVISIONS_TO_KEEP
			)
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! self::constant_is_unlimited() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$over_limit = $this->count_revisions_over_limit();

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_name(),
			array(
				'revisions_unlimited' => true,
				'over_limit'          => $over_limit,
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

		update_option( self::OPTION, true );

		$message = __( 'Revisions are now limited to 5 per post. You can switch the limit off again from Fixes → Applied & history.', 'technical-site-auditor' );

		$result = array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);

		if ( $over_limit > 0 ) {
			$result['warning'] = sprintf(
				/* translators: %d: number of revisions beyond the limit */
				__( '%d existing revisions are beyond the new limit. WordPress deletes them permanently the next time each of those posts is saved, without a backup, and switching the limit off later does not bring them back. To keep an undo for them, run Clean Revisions now: it deletes the same old revisions with a backup that can be restored from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
				$over_limit
			);
		}

		return $result;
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
			'message' => __( 'Revision limit removed: WordPress keeps unlimited revisions again (unless wp-config.php sets a limit). Revisions WordPress deleted while the limit was on are not restored.', 'technical-site-auditor' ),
		);
	}
}

// Limit revisions when the option is set. Registered unconditionally at file
// scope (the option is checked inside the callback): the file is loaded on
// the frontend by WTSA_Runtime::fix_map() and in admin/AJAX/cron by the fixer
// manager, so the limit applies wherever a post is saved. No init hook is
// involved, so the init-priority rule does not apply here.
add_filter( 'wp_revisions_to_keep', 'wtsa_limit_revisions_filter', 10, 2 );

/**
 * Limit the number of revisions kept per post.
 *
 * Only replaces "unlimited": an explicit WP_POST_REVISIONS number (higher or
 * lower than 5) and a limit set by another plugin's filter are left alone,
 * so this never re-enables, raises or overrides a deliberate limit.
 *
 * @param int          $num  Number of revisions to keep (-1 = unlimited).
 * @param WP_Post|null $post The post object.
 * @return int
 */
function wtsa_limit_revisions_filter( $num, $post = null ) {
	if ( ! get_option( 'wtsa_limit_revisions' ) ) {
		return $num;
	}

	$num = (int) $num;

	if ( $num < 0 ) {
		return WTSA_Fixer_Limit_Revisions::REVISIONS_TO_KEEP;
	}

	return $num;
}
