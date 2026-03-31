<?php
/**
 * Additional Security Fixers.
 *
 * Extra security fixers for author enumeration and application passwords.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_Author_Enumeration class.
 *
 * Blocks author enumeration via ?author=N URLs.
 */
class WTSA_Fixer_Block_Author_Enumeration extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_author_enumeration';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Block author enumeration via URL parameters', 'technical-site-auditor' );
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
		return array( 'author_enumeration' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_block_author_enumeration' );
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
				'reason'    => __( 'Already active - author enumeration is blocked', 'technical-site-auditor' ),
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
			array( 'author_enum_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_block_author_enumeration', true );

		return array(
			'success'   => true,
			'message'   => __( 'Author enumeration blocked. ?author=N URLs now return 403.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_block_author_enumeration' );

		return array(
			'success' => true,
			'message' => __( 'Author enumeration restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_Disable_Application_Passwords class.
 *
 * Disables WordPress Application Passwords feature.
 */
class WTSA_Fixer_Disable_Application_Passwords extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_application_passwords';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable Application Passwords feature', 'technical-site-auditor' );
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
		return array( 'application_passwords' );
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( 'wtsa_disable_application_passwords' );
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
				'reason'    => __( 'Already active - Application Passwords are disabled', 'technical-site-auditor' ),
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
			array( 'app_passwords_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_application_passwords', true );

		return array(
			'success'   => true,
			'message'   => __( 'Application Passwords feature disabled.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_application_passwords' );

		return array(
			'success' => true,
			'message' => __( 'Application Passwords feature restored.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Apply security extras fixes based on options.
 */
function wtsa_security_extras_init() {
	// Block author enumeration.
	if ( get_option( 'wtsa_block_author_enumeration' ) ) {
		add_action( 'template_redirect', function() {
			if ( is_author() && isset( $_GET['author'] ) ) {
				wp_die(
					esc_html__( 'Access denied.', 'technical-site-auditor' ),
					esc_html__( 'Forbidden', 'technical-site-auditor' ),
					array( 'response' => 403 )
				);
			}
		}, 1 );

		// Also block author enumeration via REST API for logged-out users.
		add_filter( 'rest_request_before_callbacks', function( $response, $handler, $request ) {
			$route = $request->get_route();
			if ( strpos( $route, '/wp/v2/users' ) !== false && ! is_user_logged_in() ) {
				return new WP_Error(
					'rest_forbidden',
					__( 'Access denied.', 'technical-site-auditor' ),
					array( 'status' => 403 )
				);
			}
			return $response;
		}, 10, 3 );
	}

	// Disable Application Passwords.
	if ( get_option( 'wtsa_disable_application_passwords' ) ) {
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
	}
}
add_action( 'init', 'wtsa_security_extras_init', 1 );
