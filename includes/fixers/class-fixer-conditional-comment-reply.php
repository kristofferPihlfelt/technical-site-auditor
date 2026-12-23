<?php
/**
 * Fixer: Load comment-reply.js Only Where Replies Are Possible.
 *
 * WordPress's comment-reply script moves the comment form under the comment
 * being answered. It is only needed on a single post or page whose comments
 * are open, with threaded comments switched on (Settings → Discussion). Some
 * themes enqueue it on every page; this fix dequeues it everywhere else.
 *
 * A comment template rendered later in the page (block themes' Comments
 * block) enqueues the script again when it is really needed, and WordPress
 * then prints it in the footer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Conditional_Comment_Reply class.
 */
class WTSA_Fixer_Conditional_Comment_Reply extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_conditional_comment_reply';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'conditional_comment_reply';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Load comment-reply.js Only Where Needed', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Removes WordPress\'s comment-reply script from pages where nobody can reply to a comment: everything except single posts and pages with open comments while threaded comments are on (Settings → Discussion). Replying keeps working where comments are open.', 'technical-site-auditor' );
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
		return array( 'comment_reply_js_loaded' );
	}

	/**
	 * The option that stores this fix's state.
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
			$this->get_description(),
			array( 'option_was_set' => (bool) get_option( self::OPTION ) ),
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
			'message'   => __( 'comment-reply.js now loads only on single posts and pages where comments are open and threaded comments are on. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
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
		unset( $backup_data );

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'comment-reply.js loads wherever the theme enqueues it again.', 'technical-site-auditor' ),
		);
	}
}

// Runtime: after themes enqueue (default priority 10). Not an init hook.
add_action( 'wp_enqueue_scripts', 'wtsa_conditional_comment_reply', 100 );

/**
 * Dequeue comment-reply where replying is impossible.
 *
 * @return void
 */
function wtsa_conditional_comment_reply() {
	if ( ! get_option( 'wtsa_conditional_comment_reply' ) || ! wp_script_is( 'comment-reply', 'enqueued' ) ) {
		return;
	}

	if ( is_singular() && comments_open() && get_option( 'thread_comments' ) ) {
		return;
	}

	wp_dequeue_script( 'comment-reply' );
}
