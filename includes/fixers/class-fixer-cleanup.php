<?php
/**
 * Cleanup & Optimization Fixers.
 *
 * Fixers for various WordPress cleanup and optimization issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Comments class.
 *
 * Disables the WordPress comment system entirely.
 */
class WTSA_Fixer_Disable_Comments extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_comments';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable WordPress comment system entirely', 'technical-site-auditor' );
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
		return array( 'comments_enabled' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_comments' );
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
				'reason'    => __( 'Already active - comments are disabled', 'technical-site-auditor' ),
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
		// Store original settings.
		$original = array(
			'default_comment_status' => get_option( 'default_comment_status' ),
			'default_ping_status'    => get_option( 'default_ping_status' ),
		);

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			$original,
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Disable comments.
		update_option( 'default_comment_status', 'closed' );
		update_option( 'default_ping_status', 'closed' );
		update_option( 'wtsa_disable_comments', true );

		return array(
			'success'   => true,
			'message'   => __( 'Comments system disabled. All new posts will have comments closed by default.', 'technical-site-auditor' ),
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
		if ( isset( $backup_data['default_comment_status'] ) ) {
			update_option( 'default_comment_status', $backup_data['default_comment_status'] );
		}
		if ( isset( $backup_data['default_ping_status'] ) ) {
			update_option( 'default_ping_status', $backup_data['default_ping_status'] );
		}
		delete_option( 'wtsa_disable_comments' );

		return array(
			'success' => true,
			'message' => __( 'Comments system restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Pingbacks class.
 *
 * Disables pingbacks and trackbacks.
 */
class WTSA_Fixer_Disable_Pingbacks extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_pingbacks';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable pingbacks and trackbacks', 'technical-site-auditor' );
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
		return array( 'pingbacks_enabled', 'pingback_enabled', 'disable_pingback' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_pingbacks' );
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
				'reason'    => __( 'Already active - pingbacks are disabled', 'technical-site-auditor' ),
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
		$original = array(
			'default_ping_status'    => get_option( 'default_ping_status' ),
			'default_pingback_flag'  => get_option( 'default_pingback_flag' ),
		);

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			$original,
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'default_ping_status', 'closed' );
		update_option( 'default_pingback_flag', '' );
		update_option( 'wtsa_disable_pingbacks', true );

		return array(
			'success'   => true,
			'message'   => __( 'Pingbacks and trackbacks disabled.', 'technical-site-auditor' ),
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
		if ( isset( $backup_data['default_ping_status'] ) ) {
			update_option( 'default_ping_status', $backup_data['default_ping_status'] );
		}
		if ( isset( $backup_data['default_pingback_flag'] ) ) {
			update_option( 'default_pingback_flag', $backup_data['default_pingback_flag'] );
		}
		delete_option( 'wtsa_disable_pingbacks' );

		return array(
			'success' => true,
			'message' => __( 'Pingbacks and trackbacks restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Clean_Dashboard_Widgets class.
 *
 * Removes unused dashboard widgets.
 */
class WTSA_Fixer_Clean_Dashboard_Widgets extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_dashboard_widgets';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove unused dashboard widgets', 'technical-site-auditor' );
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
		return array( 'dashboard_widgets_default' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_clean_dashboard_widgets' );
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
			array( 'widgets_removed' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_clean_dashboard_widgets', true );

		return array(
			'success'   => true,
			'message'   => __( 'Dashboard widgets will be cleaned on next admin page load.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_clean_dashboard_widgets' );

		return array(
			'success' => true,
			'message' => __( 'Dashboard widgets restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Simplify_Admin_Bar class.
 *
 * Removes unnecessary admin bar items.
 */
class WTSA_Fixer_Simplify_Admin_Bar extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'simplify_admin_bar';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove unnecessary admin bar items', 'technical-site-auditor' );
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
		return array( 'admin_bar_bloated' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_simplify_admin_bar' );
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
			array( 'admin_bar_simplified' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_simplify_admin_bar', true );

		return array(
			'success'   => true,
			'message'   => __( 'Admin bar simplified.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_simplify_admin_bar' );

		return array(
			'success' => true,
			'message' => __( 'Admin bar restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Unregister_Unused_Widgets class.
 *
 * Unregisters commonly unused widgets.
 */
class WTSA_Fixer_Unregister_Unused_Widgets extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'unregister_unused_widgets';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Unregister commonly unused widgets', 'technical-site-auditor' );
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
		return array( 'unused_widgets_registered' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_unregister_unused_widgets' );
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
			array( 'widgets_unregistered' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_unregister_unused_widgets', true );

		return array(
			'success'   => true,
			'message'   => __( 'Unused widgets unregistered.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_unregister_unused_widgets' );

		return array(
			'success' => true,
			'message' => __( 'Widgets restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Restrict_Rest_API class.
 *
 * Restricts REST API to authenticated users only.
 */
class WTSA_Fixer_Restrict_Rest_API extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'restrict_rest_api';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Restrict REST API to authenticated users', 'technical-site-auditor' );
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
		return array( 'rest_api_public' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_restrict_rest_api' );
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
			array( 'rest_api_restricted' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_restrict_rest_api', true );

		return array(
			'success'   => true,
			'message'   => __( 'REST API now requires authentication.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_restrict_rest_api' );

		return array(
			'success' => true,
			'message' => __( 'REST API public access restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Rest_Users class.
 *
 * Disables the users endpoint in REST API.
 */
class WTSA_Fixer_Disable_Rest_Users extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_rest_users';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable user enumeration via REST API', 'technical-site-auditor' );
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
		return array( 'rest_users_exposed' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_rest_users' );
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
			array( 'rest_users_disabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_rest_users', true );

		return array(
			'success'   => true,
			'message'   => __( 'User enumeration via REST API disabled.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_rest_users' );

		return array(
			'success' => true,
			'message' => __( 'User enumeration via REST API restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Remove_Generator class.
 *
 * Removes the WordPress generator meta tag.
 */
class WTSA_Fixer_Remove_Generator extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'remove_generator';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove WordPress generator meta tag', 'technical-site-auditor' );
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
		return array( 'generator_meta_visible' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_remove_generator' );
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
			array( 'generator_removed' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_remove_generator', true );

		return array(
			'success'   => true,
			'message'   => __( 'Generator meta tag removed.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_remove_generator' );

		return array(
			'success' => true,
			'message' => __( 'Generator meta tag restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Clean_Orphaned_Cron class.
 *
 * Removes orphaned cron events.
 */
class WTSA_Fixer_Clean_Orphaned_Cron extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_orphaned_cron';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove orphaned cron events', 'technical-site-auditor' );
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
		return array( 'orphaned_cron_events' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return true;
	}

	/**
	 * Check if can revert.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return false;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$crons   = _get_cron_array();
		$removed = 0;

		if ( empty( $crons ) ) {
			return array(
				'success' => true,
				'message' => __( 'No cron events to clean.', 'technical-site-auditor' ),
			);
		}

		foreach ( $crons as $timestamp => $cronhooks ) {
			foreach ( $cronhooks as $hook => $args ) {
				// Check if the hook has any registered callbacks.
				if ( ! has_action( $hook ) ) {
					// Remove this orphaned cron event.
					foreach ( $args as $key => $event ) {
						wp_unschedule_event( $timestamp, $hook, $event['args'] );
						$removed++;
					}
				}
			}
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: number of cron events removed */
				__( 'Removed %d orphaned cron events.', 'technical-site-auditor' ),
				$removed
			),
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		return array(
			'success' => false,
			'message' => __( 'Orphaned cron cleanup cannot be reverted.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Clean_Auto_Drafts class.
 *
 * Removes auto-draft posts.
 */
class WTSA_Fixer_Clean_Auto_Drafts extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'clean_auto_drafts';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Remove auto-draft posts', 'technical-site-auditor' );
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
		return array( 'auto_drafts_exist' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return true;
	}

	/**
	 * Check if can revert.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return false;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->query(
			"DELETE FROM {$wpdb->posts} WHERE post_status = 'auto-draft'"
		);

		// Clean up orphaned postmeta.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE pm FROM {$wpdb->postmeta} pm
			LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
			WHERE p.ID IS NULL"
		);

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: number of auto-drafts deleted */
				__( 'Deleted %d auto-draft posts.', 'technical-site-auditor' ),
				$deleted
			),
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		return array(
			'success' => false,
			'message' => __( 'Auto-draft deletion cannot be reverted.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Apply cleanup fixes based on options.
 */
function wtsa_cleanup_init() {
	// Disable comments.
	if ( get_option( 'wtsa_disable_comments' ) ) {
		add_filter( 'comments_open', '__return_false', 20, 2 );
		add_filter( 'pings_open', '__return_false', 20, 2 );
		add_filter( 'comments_array', '__return_empty_array', 10, 2 );
	}

	// Disable pingbacks.
	if ( get_option( 'wtsa_disable_pingbacks' ) ) {
		add_filter( 'xmlrpc_methods', function( $methods ) {
			unset( $methods['pingback.ping'] );
			unset( $methods['pingback.extensions.getPingbacks'] );
			return $methods;
		} );
		add_filter( 'wp_headers', function( $headers ) {
			unset( $headers['X-Pingback'] );
			return $headers;
		} );
	}

	// Clean dashboard widgets.
	if ( get_option( 'wtsa_clean_dashboard_widgets' ) ) {
		add_action( 'wp_dashboard_setup', function() {
			remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
			remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
			remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
		}, 20 );
	}

	// Simplify admin bar.
	if ( get_option( 'wtsa_simplify_admin_bar' ) ) {
		add_action( 'wp_before_admin_bar_render', function() {
			global $wp_admin_bar;
			$wp_admin_bar->remove_menu( 'wp-logo' );
			$wp_admin_bar->remove_menu( 'comments' );
			$wp_admin_bar->remove_menu( 'new-content' );
		} );
	}

	// Unregister unused widgets.
	if ( get_option( 'wtsa_unregister_unused_widgets' ) ) {
		add_action( 'widgets_init', function() {
			unregister_widget( 'WP_Widget_Calendar' );
			unregister_widget( 'WP_Widget_Meta' );
			unregister_widget( 'WP_Widget_RSS' );
			unregister_widget( 'WP_Widget_Tag_Cloud' );
			unregister_widget( 'WP_Widget_Archives' );
		}, 20 );
	}

	// Restrict REST API.
	if ( get_option( 'wtsa_restrict_rest_api' ) ) {
		add_filter( 'rest_authentication_errors', function( $result ) {
			if ( true === $result || is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! is_user_logged_in() ) {
				return new WP_Error(
					'rest_not_logged_in',
					__( 'You are not currently logged in.', 'technical-site-auditor' ),
					array( 'status' => 401 )
				);
			}
			return $result;
		} );
	}

	// Disable REST users endpoint.
	if ( get_option( 'wtsa_disable_rest_users' ) ) {
		add_filter( 'rest_endpoints', function( $endpoints ) {
			if ( ! is_user_logged_in() ) {
				if ( isset( $endpoints['/wp/v2/users'] ) ) {
					unset( $endpoints['/wp/v2/users'] );
				}
				if ( isset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] ) ) {
					unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
				}
			}
			return $endpoints;
		} );
	}

	// Remove generator.
	if ( get_option( 'wtsa_remove_generator' ) ) {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );
	}
}
add_action( 'init', 'wtsa_cleanup_init', 1 );
