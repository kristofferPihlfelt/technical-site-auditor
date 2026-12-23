<?php
/**
 * WordPress Head Cleanup Fixers.
 *
 * Three independent toggles that remove discovery links from the page head:
 * feed links, the RSD link and the shortlink. Each has its own option.
 *
 * 3.3 removed two toggles from this file:
 * - conditional_block_css: WordPress 6.9+ loads block styles on demand in
 *   classic themes as well, so it was redundant and broke block widgets;
 * - disable_dashicons_frontend: core never loads Dashicons for visitors, so
 *   the issue only appears when a theme or plugin enqueues them on purpose,
 *   and deregistering the style dropped every stylesheet that depends on it.
 *   The dashicons_frontend issue is a guided notice now.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared behaviour of the head-cleanup toggles.
 */
abstract class WTSA_Fixer_Head_Link_Toggle extends WTSA_Fixer_Base {

	/**
	 * The option that switches the runtime hook on.
	 *
	 * @return string
	 */
	abstract protected function option();

	/**
	 * Apply message.
	 *
	 * @return string
	 */
	abstract protected function applied_message();

	/**
	 * Revert message.
	 *
	 * @return string
	 */
	abstract protected function reverted_message();

	/**
	 * The option that stores this fix's state.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return $this->option();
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
			array( 'option_was_set' => (bool) get_option( $this->option() ) ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( $this->option(), true );

		return array(
			'success'   => true,
			'message'   => $this->applied_message(),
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

		delete_option( $this->option() );

		return array(
			'success' => true,
			'message' => $this->reverted_message(),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Feed_Links class.
 */
class WTSA_Fixer_Disable_Feed_Links extends WTSA_Fixer_Head_Link_Toggle {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_feed_links';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Remove Feed Links', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Removes the RSS/Atom feed discovery links from the page head. The feeds themselves (/feed/) keep working for anyone who has the URL; feed readers and some browsers just stop finding them automatically. Only use this if you do not offer RSS.', 'technical-site-auditor' );
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'feed_links_enabled' );
	}

	/**
	 * Slug used before 3.2.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'remove_feed_links' );
	}

	/**
	 * Option.
	 *
	 * @return string
	 */
	protected function option() {
		return 'wtsa_disable_feed_links';
	}

	/**
	 * Apply message.
	 *
	 * @return string
	 */
	protected function applied_message() {
		return __( 'Feed discovery links removed from the page head. Your /feed/ URL still works.', 'technical-site-auditor' );
	}

	/**
	 * Prove the fix on the front page (see WTSA_Fixer_Base::verify_effect()).
	 *
	 * No RSS/Atom discovery link is left in the head.
	 *
	 * @since 3.4.0
	 *
	 * @return bool|null
	 */
	public function verify_effect() {
		$page = $this->fetch_front();

		if ( null === $page || 200 !== $page['status'] || false === stripos( $page['body'], '</head>' ) ) {
			return null;
		}

		return ! preg_match( '/<link[^>]+type=["\']application\/(?:rss|atom)\+xml["\']/i', $page['body'] );
	}

	/**
	 * Revert message.
	 *
	 * @return string
	 */
	protected function reverted_message() {
		return __( 'Feed discovery links restored.', 'technical-site-auditor' );
	}
}

/**
 * WTSA_Fixer_Disable_RSD_Link class.
 */
class WTSA_Fixer_Disable_RSD_Link extends WTSA_Fixer_Head_Link_Toggle {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_rsd_link';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Remove RSD Link', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Removes the RSD (Really Simple Discovery) link, which points remote editing clients at XML-RPC, from the page head. XML-RPC itself is not changed.', 'technical-site-auditor' );
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'rsd_link_enabled' );
	}

	/**
	 * Slug used before 3.2.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'remove_rsd_link' );
	}

	/**
	 * Option.
	 *
	 * @return string
	 */
	protected function option() {
		return 'wtsa_disable_rsd_link';
	}

	/**
	 * Apply message.
	 *
	 * @return string
	 */
	protected function applied_message() {
		return __( 'RSD link removed from the page head.', 'technical-site-auditor' );
	}

	/**
	 * Prove the fix on the front page (see WTSA_Fixer_Base::verify_effect()).
	 *
	 * The EditURI (RSD) link is gone from the head.
	 *
	 * @since 3.4.0
	 *
	 * @return bool|null
	 */
	public function verify_effect() {
		$page = $this->fetch_front();

		if ( null === $page || 200 !== $page['status'] || false === stripos( $page['body'], '</head>' ) ) {
			return null;
		}

		return ! preg_match( '/<link[^>]+rel=["\']EditURI["\']/i', $page['body'] );
	}

	/**
	 * Revert message.
	 *
	 * @return string
	 */
	protected function reverted_message() {
		return __( 'RSD link restored.', 'technical-site-auditor' );
	}
}

/**
 * WTSA_Fixer_Disable_Shortlink class.
 */
class WTSA_Fixer_Disable_Shortlink extends WTSA_Fixer_Head_Link_Toggle {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_shortlink';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Remove Shortlink', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Removes the ?p=123 shortlink from the page head and the HTTP Link header. ?p=123 URLs keep working.', 'technical-site-auditor' );
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'shortlink_enabled' );
	}

	/**
	 * Slug used before 3.2.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'remove_shortlink' );
	}

	/**
	 * Option.
	 *
	 * @return string
	 */
	protected function option() {
		return 'wtsa_disable_shortlink';
	}

	/**
	 * Apply message.
	 *
	 * @return string
	 */
	protected function applied_message() {
		return __( 'Shortlink removed from the page head and HTTP headers. ?p=123 URLs still work.', 'technical-site-auditor' );
	}

	/**
	 * Revert message.
	 *
	 * @return string
	 */
	protected function reverted_message() {
		return __( 'Shortlink restored.', 'technical-site-auditor' );
	}
}

/**
 * Remove the head links whose toggle is on.
 *
 * @return void
 */
function wtsa_wp_head_cleanup_init() {
	if ( get_option( 'wtsa_disable_feed_links' ) ) {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	if ( get_option( 'wtsa_disable_rsd_link' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
	}

	if ( get_option( 'wtsa_disable_shortlink' ) ) {
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	}
}

// This file is required from wtsa_init() on 'init' priority 5; WP_Hook never
// returns to a priority it has passed, so run directly when init is under way.
if ( did_action( 'init' ) ) {
	wtsa_wp_head_cleanup_init();
} else {
	add_action( 'init', 'wtsa_wp_head_cleanup_init', 10 );
}
