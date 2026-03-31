<?php
/**
 * Fixer: Hide PHP Version Header.
 *
 * Removes X-Powered-By header via .htaccess.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Hide_PHP_Version class.
 */
class WTSA_Fixer_Hide_PHP_Version extends WTSA_Fixer_Base {

	/**
	 * Htaccess manager instance.
	 *
	 * @var WTSA_Htaccess_Manager
	 */
	private $htaccess;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->htaccess = WTSA_Htaccess_Manager::instance();
	}

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'hide_php_version_header';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Hide PHP version from HTTP headers (X-Powered-By)', 'technical-site-auditor' );
	}

	/**
	 * Check if fix can be applied.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Check htaccess support.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return false;
		}

		// Check if already exists.
		$existing = $this->htaccess->check_existing_rule( 'php_version' );
		if ( $existing['exists'] ) {
			return false;
		}

		// Check if already active.
		if ( $this->is_active() ) {
			return false;
		}

		return true;
	}

	/**
	 * Get status info with specific reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		// Check htaccess support first.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return array(
				'can_apply' => false,
				'reason'    => $support['reason'],
			);
		}

		// Check if already exists.
		$existing = $this->htaccess->check_existing_rule( 'php_version' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return array(
				'can_apply' => false,
				'reason'    => sprintf(
					/* translators: %s: source of existing rule */
					__( 'Already configured by %s', 'technical-site-auditor' ),
					$source
				),
			);
		}

		// Check if already active via our fix.
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active', 'technical-site-auditor' ),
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
		// Check support.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return array(
				'success' => false,
				'message' => $support['reason'],
			);
		}

		// Check if mod_headers is available.
		$mod_available = $this->htaccess->is_module_loaded( 'mod_headers' );
		if ( false === $mod_available ) {
			return array(
				'success' => false,
				'message' => __( 'Apache mod_headers module is not enabled on this server. Please contact your hosting provider to enable it.', 'technical-site-auditor' ),
			);
		}

		// Check existing.
		$existing = $this->htaccess->check_existing_rule( 'php_version' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: source of existing rule */
					__( 'PHP version header is already hidden by %s.', 'technical-site-auditor' ),
					$source
				),
			);
		}

		// Build the rules - simpler syntax for better compatibility.
		$rules = 'Header unset X-Powered-By';

		// Add rules.
		$result = $this->htaccess->add_rules(
			$rules,
			'Hide PHP Version',
			array( 'require_module' => 'mod_headers' )
		);

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		// Store backup reference.
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'section' => 'Hide PHP Version',
				'rules'   => $rules,
			),
			1,
			true
		);

		return array(
			'success'   => true,
			'message'   => __( 'PHP version header hidden successfully.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$section = isset( $backup_data['section'] ) ? $backup_data['section'] : 'Hide PHP Version';

		$result = $this->htaccess->remove_rules( $section );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'PHP version header is now visible again.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Get fix type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'file';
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
		return array( 'php_version_exposed' );
	}
}
