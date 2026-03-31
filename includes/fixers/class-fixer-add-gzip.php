<?php
/**
 * Fixer: Add GZIP Compression.
 *
 * Enables GZIP compression via .htaccess mod_deflate.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_GZIP class.
 */
class WTSA_Fixer_Add_GZIP extends WTSA_Fixer_Base {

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
		return 'add_gzip_compression';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Enable GZIP compression to reduce file sizes and improve page load speed.', 'technical-site-auditor' );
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
		$existing = $this->htaccess->check_existing_rule( 'gzip' );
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
		// Check htaccess support.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return array(
				'can_apply' => false,
				'reason'    => $support['reason'],
			);
		}

		// Check if already exists.
		$existing = $this->htaccess->check_existing_rule( 'gzip' );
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
		// Check support.
		$support = $this->htaccess->check_support();
		if ( ! $support['supported'] ) {
			return array(
				'success' => false,
				'message' => $support['reason'],
			);
		}

		// Check existing.
		$existing = $this->htaccess->check_existing_rule( 'gzip' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: source of existing rule */
					__( 'GZIP compression is already configured by %s.', 'technical-site-auditor' ),
					$source
				),
			);
		}

		// Build GZIP rules - properly wrapped for compatibility.
		$rules = '<IfModule mod_deflate.c>' . "\n";
		$rules .= '    # Compress HTML, CSS, JavaScript, Text, XML and fonts' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/javascript' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/json' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/rss+xml' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/vnd.ms-fontobject' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/x-font-opentype' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/x-font-truetype' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/x-font-ttf' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/x-javascript' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/xhtml+xml' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE application/xml' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE font/eot' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE font/opentype' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE font/otf' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE font/ttf' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE image/svg+xml' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE image/x-icon' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE text/css' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE text/html' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE text/javascript' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE text/plain' . "\n";
		$rules .= '    AddOutputFilterByType DEFLATE text/xml' . "\n";
		$rules .= "\n";
		$rules .= '    # Remove browser bugs' . "\n";
		$rules .= '    BrowserMatch ^Mozilla/4 gzip-only-text/html' . "\n";
		$rules .= '    BrowserMatch ^Mozilla/4\.0[678] no-gzip' . "\n";
		$rules .= '    BrowserMatch \bMSIE !no-gzip !gzip-only-text/html' . "\n";
		$rules .= '    <IfModule mod_headers.c>' . "\n";
		$rules .= '        Header append Vary User-Agent' . "\n";
		$rules .= '    </IfModule>' . "\n";
		$rules .= '</IfModule>';

		// Add rules (no additional IfModule wrapper needed).
		$result = $this->htaccess->add_rules(
			$rules,
			'Performance - GZIP Compression',
			array()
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
				'section' => 'Performance - GZIP Compression',
				'rules'   => $rules,
			),
			1,
			true
		);

		return array(
			'success'   => true,
			'message'   => __( 'GZIP compression enabled successfully.', 'technical-site-auditor' ),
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
		$section = isset( $backup_data['section'] ) ? $backup_data['section'] : 'Performance - GZIP Compression';

		$result = $this->htaccess->remove_rules( $section );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'GZIP compression disabled.', 'technical-site-auditor' ),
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
		return 'performance';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'no_gzip', 'gzip_not_enabled', 'compression_missing', 'no_compression' );
	}
}
