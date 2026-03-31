<?php
/**
 * WordPress Head Cleanup Fixers.
 *
 * Removes unnecessary items from wp_head output.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Dashicons_Frontend class.
 *
 * Removes Dashicons CSS for non-logged-in users.
 */
class WTSA_Fixer_Disable_Dashicons_Frontend extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_dashicons_frontend';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable Dashicons CSS for non-logged-in users (~46KB saved)', 'technical-site-auditor' );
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
		return array( 'dashicons_frontend' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_dashicons_frontend' );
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
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - Dashicons disabled for guests', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'dashicons_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_dashicons_frontend', true );

		return array(
			'success'   => true,
			'message'   => __( 'Dashicons disabled for non-logged-in users. Saves ~46KB per page load.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_dashicons_frontend' );

		return array(
			'success' => true,
			'message' => __( 'Dashicons re-enabled for all users.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Feed_Links class.
 *
 * Removes RSS feed links from wp_head.
 */
class WTSA_Fixer_Disable_Feed_Links extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_feed_links';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove RSS feed auto-discovery links from header', 'technical-site-auditor' );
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
		return array( 'feed_links_enabled' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_feed_links' );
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
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - feed links removed', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'feed_links_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_feed_links', true );

		return array(
			'success'   => true,
			'message'   => __( 'RSS feed auto-discovery links removed. Your /feed/ URL still works.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_feed_links' );

		return array(
			'success' => true,
			'message' => __( 'RSS feed auto-discovery links restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_RSD_Link class.
 *
 * Removes Really Simple Discovery link from wp_head.
 */
class WTSA_Fixer_Disable_RSD_Link extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_rsd_link';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove RSD (Really Simple Discovery) link from header', 'technical-site-auditor' );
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
		return array( 'rsd_link_enabled' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_rsd_link' );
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
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - RSD link removed', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'rsd_link_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_rsd_link', true );

		return array(
			'success'   => true,
			'message'   => __( 'RSD link removed from header.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_rsd_link' );

		return array(
			'success' => true,
			'message' => __( 'RSD link restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_WLW_Manifest class.
 *
 * Removes Windows Live Writer manifest link from wp_head.
 */
class WTSA_Fixer_Disable_WLW_Manifest extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_wlw_manifest';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove Windows Live Writer manifest link from header', 'technical-site-auditor' );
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
		return array( 'wlw_manifest_enabled' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_wlw_manifest' );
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
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - WLW manifest link removed', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'wlw_manifest_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_wlw_manifest', true );

		return array(
			'success'   => true,
			'message'   => __( 'Windows Live Writer manifest link removed.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_wlw_manifest' );

		return array(
			'success' => true,
			'message' => __( 'Windows Live Writer manifest link restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Shortlink class.
 *
 * Removes shortlink from wp_head.
 */
class WTSA_Fixer_Disable_Shortlink extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_shortlink';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove shortlink from header', 'technical-site-auditor' );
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
		return array( 'shortlink_enabled' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_shortlink' );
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
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - shortlink removed', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'shortlink_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_shortlink', true );

		return array(
			'success'   => true,
			'message'   => __( 'Shortlink removed from header. ?p=123 URLs still work.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_shortlink' );

		return array(
			'success' => true,
			'message' => __( 'Shortlink restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Conditional_Block_CSS class.
 *
 * Only loads block editor CSS on pages that use blocks.
 */
class WTSA_Fixer_Conditional_Block_CSS extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'conditional_block_css';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Only load block CSS on pages using blocks (~50KB saved)', 'technical-site-auditor' );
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
		return array( 'block_editor_css_frontend' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_conditional_block_css' );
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
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - block CSS conditionally loaded', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'block_css_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_conditional_block_css', true );

		return array(
			'success'   => true,
			'message'   => __( 'Block CSS now only loads on pages using blocks. Saves ~50KB on classic pages.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_conditional_block_css' );

		return array(
			'success' => true,
			'message' => __( 'Block CSS now loads on all pages.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Apply wp_head cleanup based on options.
 */
function wtsa_wp_head_cleanup_init() {
	// Disable Dashicons for non-logged-in users.
	if ( get_option( 'wtsa_disable_dashicons_frontend' ) ) {
		add_action( 'wp_enqueue_scripts', 'wtsa_disable_dashicons_frontend', 100 );
	}

	// Disable feed links.
	if ( get_option( 'wtsa_disable_feed_links' ) ) {
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
	}

	// Disable RSD link.
	if ( get_option( 'wtsa_disable_rsd_link' ) ) {
		remove_action( 'wp_head', 'rsd_link' );
	}

	// Disable WLW manifest.
	if ( get_option( 'wtsa_disable_wlw_manifest' ) ) {
		remove_action( 'wp_head', 'wlwmanifest_link' );
	}

	// Disable shortlink.
	if ( get_option( 'wtsa_disable_shortlink' ) ) {
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
	}

	// Conditional block CSS.
	if ( get_option( 'wtsa_conditional_block_css' ) ) {
		add_action( 'wp_enqueue_scripts', 'wtsa_conditional_block_css', 100 );
	}
}
add_action( 'init', 'wtsa_wp_head_cleanup_init' );

/**
 * Disable Dashicons for non-logged-in users.
 */
function wtsa_disable_dashicons_frontend() {
	if ( ! is_user_logged_in() ) {
		wp_deregister_style( 'dashicons' );
	}
}

/**
 * Conditionally load block CSS.
 */
function wtsa_conditional_block_css() {
	// Skip in admin.
	if ( is_admin() ) {
		return;
	}

	global $post;

	// Check if post uses blocks.
	$has_blocks = false;

	if ( $post && isset( $post->post_content ) ) {
		$has_blocks = has_blocks( $post->post_content );
	}

	// If no blocks, dequeue block styles.
	if ( ! $has_blocks ) {
		wp_dequeue_style( 'wp-block-library' );
		wp_dequeue_style( 'wp-block-library-theme' );
		wp_dequeue_style( 'wc-blocks-style' ); // WooCommerce blocks.
		wp_dequeue_style( 'global-styles' );
	}
}
