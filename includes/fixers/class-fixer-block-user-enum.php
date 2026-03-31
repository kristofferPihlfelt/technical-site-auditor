<?php
/**
 * Block User Enumeration Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_User_Enum class.
 */
class WTSA_Fixer_Block_User_Enum extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_user_enum';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Block user enumeration via REST API and author archives', 'technical-site-auditor' );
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
		return array( 'rest_api_user_enum' );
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
			array( 'was_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_block_user_enum', true );

		return array(
			'success'   => true,
			'message'   => __( 'User enumeration blocked.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_block_user_enum' );

		return array(
			'success' => true,
			'message' => __( 'User enumeration protection removed.', 'technical-site-auditor' ),
		);
	}
}

// Apply hooks when option is set.
add_action( 'init', 'wtsa_init_block_user_enum' );

/**
 * Initialize user enumeration blocking.
 */
function wtsa_init_block_user_enum() {
	if ( get_option( 'wtsa_block_user_enum' ) ) {
		// Block ?author=N requests.
		add_action( 'template_redirect', 'wtsa_block_author_scans' );

		// Disable REST API user endpoint for non-authenticated users.
		add_filter( 'rest_endpoints', 'wtsa_disable_user_rest_endpoint' );
	}
}

/**
 * Block author scan requests.
 */
function wtsa_block_author_scans() {
	if ( ! is_admin() && isset( $_GET['author'] ) && ! is_user_logged_in() ) {
		wp_safe_redirect( home_url(), 301 );
		exit;
	}
}

/**
 * Disable users REST endpoint for non-authenticated users.
 *
 * @param array $endpoints REST API endpoints.
 * @return array
 */
function wtsa_disable_user_rest_endpoint( $endpoints ) {
	if ( ! is_user_logged_in() ) {
		if ( isset( $endpoints['/wp/v2/users'] ) ) {
			unset( $endpoints['/wp/v2/users'] );
		}
		if ( isset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] ) ) {
			unset( $endpoints['/wp/v2/users/(?P<id>[\d]+)'] );
		}
	}
	return $endpoints;
}
