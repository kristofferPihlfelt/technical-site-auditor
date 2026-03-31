<?php
/**
 * Fixer: Add Security Headers.
 *
 * Adds multiple HTTP security headers via .htaccess.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Security_Headers class.
 */
class WTSA_Fixer_Add_Security_Headers extends WTSA_Fixer_Base {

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
		return 'add_security_headers';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add all recommended security headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy).', 'technical-site-auditor' );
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

		// Check if any header is missing.
		$headers = array( 'x_content_type', 'x_frame_options', 'referrer_policy', 'permissions_policy' );

		foreach ( $headers as $header ) {
			$existing = $this->htaccess->check_existing_rule( $header );
			if ( ! $existing['exists'] ) {
				return true; // At least one header is missing.
			}
		}

		return false; // All headers already exist.
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		// Check support.
		$support = $this->htaccess->check_support();

		// Check if mod_headers is available.
		$mod_available = false;
		if ( $support['supported'] ) {
			$mod_available = $this->htaccess->is_module_loaded( 'mod_headers' );
		}

		// If htaccess not supported, or mod_headers is FALSE or NULL (unknown),
		// use PHP-based headers instead. This is safer since PHP headers always work.
		// null means we can't detect module status (CGI/FastCGI), so play it safe.
		if ( ! $support['supported'] || true !== $mod_available ) {
			return $this->apply_php_headers();
		}

		// Try htaccess method first.
		$htaccess_result = $this->apply_htaccess_headers();

		// If htaccess failed (e.g., 500 error), automatically fall back to PHP headers.
		if ( ! $htaccess_result['success'] ) {
			// Log the htaccess failure.
			if ( class_exists( 'WTSA_Logger' ) ) {
				$logger = new WTSA_Logger();
				$logger->warning(
					'security_headers_htaccess_failed: ' . $htaccess_result['message'],
					array( 'fallback' => 'php' )
				);
			}

			// Try PHP headers as fallback.
			$php_result = $this->apply_php_headers();

			if ( $php_result['success'] ) {
				$php_result['message'] .= ' ' . __( '(htaccess method failed, using PHP fallback)', 'technical-site-auditor' );
			}

			return $php_result;
		}

		return $htaccess_result;
	}

	/**
	 * Apply security headers via .htaccess.
	 *
	 * @return array
	 */
	private function apply_htaccess_headers() {
		// Build all security headers.
		$rules     = array();
		$added     = array();
		$skipped   = array();

		// X-Content-Type-Options.
		$existing = $this->htaccess->check_existing_rule( 'x_content_type' );
		if ( ! $existing['exists'] ) {
			$rules[] = 'Header set X-Content-Type-Options "nosniff"';
			$added[] = 'X-Content-Type-Options';
		} else {
			$skipped[] = 'X-Content-Type-Options (' . ( $existing['source'] ?: __( 'existing', 'technical-site-auditor' ) ) . ')';
		}

		// X-Frame-Options.
		$existing = $this->htaccess->check_existing_rule( 'x_frame_options' );
		if ( ! $existing['exists'] ) {
			$rules[] = 'Header set X-Frame-Options "SAMEORIGIN"';
			$added[] = 'X-Frame-Options';
		} else {
			$skipped[] = 'X-Frame-Options (' . ( $existing['source'] ?: __( 'existing', 'technical-site-auditor' ) ) . ')';
		}

		// Referrer-Policy.
		$existing = $this->htaccess->check_existing_rule( 'referrer_policy' );
		if ( ! $existing['exists'] ) {
			$rules[] = 'Header set Referrer-Policy "strict-origin-when-cross-origin"';
			$added[] = 'Referrer-Policy';
		} else {
			$skipped[] = 'Referrer-Policy (' . ( $existing['source'] ?: __( 'existing', 'technical-site-auditor' ) ) . ')';
		}

		// Permissions-Policy - use simpler syntax for better compatibility.
		$existing = $this->htaccess->check_existing_rule( 'permissions_policy' );
		if ( ! $existing['exists'] ) {
			// Simplified Permissions-Policy for maximum compatibility.
			$rules[] = 'Header set Permissions-Policy "geolocation=(), microphone=(), camera=()"';
			$added[] = 'Permissions-Policy';
		} else {
			$skipped[] = 'Permissions-Policy (' . ( $existing['source'] ?: __( 'existing', 'technical-site-auditor' ) ) . ')';
		}

		if ( empty( $rules ) ) {
			return array(
				'success' => false,
				'message' => __( 'All security headers are already configured.', 'technical-site-auditor' ),
			);
		}

		$rules_content = implode( "\n", $rules );

		// Add rules.
		$result = $this->htaccess->add_rules(
			$rules_content,
			'Security Headers',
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
				'section' => 'Security Headers',
				'rules'   => $rules_content,
				'added'   => $added,
				'skipped' => $skipped,
				'method'  => 'htaccess',
			),
			count( $added ),
			true
		);

		$message = sprintf(
			/* translators: %s: list of headers added */
			__( 'Added via .htaccess: %s', 'technical-site-auditor' ),
			implode( ', ', $added )
		);

		if ( ! empty( $skipped ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of headers skipped */
				__( 'Skipped (already exist): %s', 'technical-site-auditor' ),
				implode( ', ', $skipped )
			);
		}

		return array(
			'success'   => true,
			'message'   => $message,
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
		// Check if this was a PHP-based fix.
		if ( isset( $backup_data['method'] ) && 'php' === $backup_data['method'] ) {
			delete_option( 'wtsa_security_headers_php' );
			return array(
				'success' => true,
				'message' => __( 'PHP-based security headers disabled.', 'technical-site-auditor' ),
			);
		}

		// Otherwise, remove from htaccess.
		$section = isset( $backup_data['section'] ) ? $backup_data['section'] : 'Security Headers';

		$result = $this->htaccess->remove_rules( $section );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'Security headers removed from .htaccess.', 'technical-site-auditor' ),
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
		return array(
			// Match checker issue types.
			'missing_x_content_type',
			'missing_x_frame_options',
			'missing_referrer_policy',
			'missing_permissions_policy',
			'security_headers_missing',
			// Legacy/alternate names.
			'x_content_type_missing',
			'x_frame_options_missing',
			'referrer_policy_missing',
			'permissions_policy_missing',
			'missing_security_headers',
			'no_x_content_type_header',
			'no_x_frame_options_header',
			'clickjacking_vulnerable',
		);
	}

	/**
	 * Apply security headers via PHP (fallback when htaccess/mod_headers unavailable).
	 *
	 * @return array
	 */
	private function apply_php_headers() {
		// Enable PHP-based headers via option.
		update_option( 'wtsa_security_headers_php', true );

		// Store backup.
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'method' => 'php' ),
			1,
			true
		);

		return array(
			'success'   => true,
			'message'   => __( 'Security headers enabled via PHP. Headers will be sent on every page load: X-Content-Type-Options, X-Frame-Options, Referrer-Policy, Permissions-Policy.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Check if already active.
	 *
	 * @return bool
	 */
	public function is_active() {
		// Check if PHP-based headers are enabled.
		if ( get_option( 'wtsa_security_headers_php' ) ) {
			return true;
		}

		// Check if all headers exist in htaccess.
		$headers = array( 'x_content_type', 'x_frame_options', 'referrer_policy', 'permissions_policy' );
		$all_exist = true;

		foreach ( $headers as $header ) {
			$existing = $this->htaccess->check_existing_rule( $header );
			if ( ! $existing['exists'] ) {
				$all_exist = false;
				break;
			}
		}

		return $all_exist;
	}

	/**
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( get_option( 'wtsa_security_headers_php' ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - security headers are sent via PHP', 'technical-site-auditor' ),
			);
		}

		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - security headers configured in .htaccess', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}
}

/**
 * Send security headers via PHP on every page load.
 */
function wtsa_send_security_headers() {
	if ( ! get_option( 'wtsa_security_headers_php' ) ) {
		return;
	}

	// Only send headers if not already sent.
	if ( headers_sent() ) {
		return;
	}

	// X-Content-Type-Options - prevent MIME sniffing.
	if ( ! headers_list_contains( 'X-Content-Type-Options' ) ) {
		header( 'X-Content-Type-Options: nosniff' );
	}

	// X-Frame-Options - prevent clickjacking.
	if ( ! headers_list_contains( 'X-Frame-Options' ) ) {
		header( 'X-Frame-Options: SAMEORIGIN' );
	}

	// Referrer-Policy - control referrer information.
	if ( ! headers_list_contains( 'Referrer-Policy' ) ) {
		header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	}

	// Permissions-Policy - restrict browser features.
	if ( ! headers_list_contains( 'Permissions-Policy' ) ) {
		header( 'Permissions-Policy: geolocation=(), microphone=(), camera=()' );
	}
}

/**
 * Check if a header is already in the headers list.
 *
 * @param string $header_name Header name to check.
 * @return bool
 */
function headers_list_contains( $header_name ) {
	$headers = headers_list();
	$header_name_lower = strtolower( $header_name );

	foreach ( $headers as $header ) {
		if ( stripos( $header, $header_name_lower . ':' ) === 0 ) {
			return true;
		}
	}

	return false;
}

// Hook the security headers early.
add_action( 'send_headers', 'wtsa_send_security_headers', 1 );
