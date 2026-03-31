<?php
/**
 * Fixer: Add HSTS Header.
 *
 * Adds HTTP Strict Transport Security header via .htaccess.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_HSTS class.
 */
class WTSA_Fixer_Add_HSTS extends WTSA_Fixer_Base {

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
		return 'add_hsts_header';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add HSTS (HTTP Strict Transport Security) header to enforce HTTPS connections.', 'technical-site-auditor' );
	}

	/**
	 * Check if fix can be applied.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Must have SSL.
		if ( ! is_ssl() ) {
			return false;
		}

		// Check htaccess support.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return false;
		}

		// Check if already exists.
		$existing = $this->htaccess->check_existing_rule( 'hsts' );
		if ( $existing['exists'] ) {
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
		// Check SSL first.
		if ( ! is_ssl() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'HSTS requires HTTPS. Enable SSL first.', 'technical-site-auditor' ),
			);
		}

		// Check htaccess support.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return array(
				'can_apply' => false,
				'reason'    => $support['reason'],
			);
		}

		// Check if already exists.
		$existing = $this->htaccess->check_existing_rule( 'hsts' );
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
		// Double-check SSL.
		if ( ! is_ssl() ) {
			return array(
				'success' => false,
				'message' => __( 'HSTS requires HTTPS. Please enable SSL first.', 'technical-site-auditor' ),
			);
		}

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
		$existing = $this->htaccess->check_existing_rule( 'hsts' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: source of existing rule */
					__( 'HSTS header is already configured by %s.', 'technical-site-auditor' ),
					$source
				),
			);
		}

		// Build HSTS header value - use 'Header set' for better compatibility.
		$max_age = 31536000; // 1 year.
		$value   = "max-age={$max_age}; includeSubDomains";
		$rules   = 'Header set Strict-Transport-Security "' . $value . '"';

		// Add rules.
		$result = $this->htaccess->add_rules(
			$rules,
			'Security Headers - HSTS',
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
				'section' => 'Security Headers - HSTS',
				'rules'   => $rules,
			),
			1,
			true
		);

		return array(
			'success'   => true,
			'message'   => __( 'HSTS header added successfully.', 'technical-site-auditor' ),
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
		$section = isset( $backup_data['section'] ) ? $backup_data['section'] : 'Security Headers - HSTS';

		$result = $this->htaccess->remove_rules( $section );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'HSTS header removed.', 'technical-site-auditor' ),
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
		return array( 'hsts_missing', 'no_hsts_header', 'missing_hsts' );
	}
}
