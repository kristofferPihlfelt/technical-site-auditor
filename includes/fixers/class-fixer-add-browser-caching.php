<?php
/**
 * Fixer: Add Browser Caching.
 *
 * Enables browser caching via .htaccess mod_expires.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Browser_Caching class.
 */
class WTSA_Fixer_Add_Browser_Caching extends WTSA_Fixer_Base {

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
		return 'add_browser_caching';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Enable browser caching to reduce server load and speed up repeat visits.', 'technical-site-auditor' );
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
		$existing = $this->htaccess->check_existing_rule( 'browser_caching' );
		if ( $existing['exists'] ) {
			return false;
		}

		return true;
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
		$existing = $this->htaccess->check_existing_rule( 'browser_caching' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: source of existing rule */
					__( 'Browser caching is already configured by %s.', 'technical-site-auditor' ),
					$source
				),
			);
		}

		// Build browser caching rules.
		$rules = '<IfModule mod_expires.c>' . "\n";
		$rules .= '    ExpiresActive On' . "\n";
		$rules .= "\n";
		$rules .= '    # Default expiration' . "\n";
		$rules .= '    ExpiresDefault "access plus 1 month"' . "\n";
		$rules .= "\n";
		$rules .= '    # HTML - don\'t cache' . "\n";
		$rules .= '    ExpiresByType text/html "access plus 0 seconds"' . "\n";
		$rules .= "\n";
		$rules .= '    # CSS' . "\n";
		$rules .= '    ExpiresByType text/css "access plus 1 month"' . "\n";
		$rules .= "\n";
		$rules .= '    # JavaScript' . "\n";
		$rules .= '    ExpiresByType application/javascript "access plus 1 month"' . "\n";
		$rules .= '    ExpiresByType application/x-javascript "access plus 1 month"' . "\n";
		$rules .= '    ExpiresByType text/javascript "access plus 1 month"' . "\n";
		$rules .= "\n";
		$rules .= '    # Images' . "\n";
		$rules .= '    ExpiresByType image/gif "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/jpeg "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/png "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/webp "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/svg+xml "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/x-icon "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/ico "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType image/icon "access plus 1 year"' . "\n";
		$rules .= "\n";
		$rules .= '    # Fonts' . "\n";
		$rules .= '    ExpiresByType font/ttf "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType font/otf "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType font/woff "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType font/woff2 "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType application/font-woff "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType application/font-woff2 "access plus 1 year"' . "\n";
		$rules .= '    ExpiresByType application/vnd.ms-fontobject "access plus 1 year"' . "\n";
		$rules .= "\n";
		$rules .= '    # Media' . "\n";
		$rules .= '    ExpiresByType audio/ogg "access plus 1 month"' . "\n";
		$rules .= '    ExpiresByType video/mp4 "access plus 1 month"' . "\n";
		$rules .= '    ExpiresByType video/ogg "access plus 1 month"' . "\n";
		$rules .= '    ExpiresByType video/webm "access plus 1 month"' . "\n";
		$rules .= "\n";
		$rules .= '    # Data interchange - no cache' . "\n";
		$rules .= '    ExpiresByType application/json "access plus 0 seconds"' . "\n";
		$rules .= '    ExpiresByType application/xml "access plus 0 seconds"' . "\n";
		$rules .= '    ExpiresByType text/xml "access plus 0 seconds"' . "\n";
		$rules .= "\n";
		$rules .= '    # Manifest files' . "\n";
		$rules .= '    ExpiresByType application/manifest+json "access plus 1 week"' . "\n";
		$rules .= '    ExpiresByType text/cache-manifest "access plus 0 seconds"' . "\n";
		$rules .= '</IfModule>' . "\n";
		$rules .= "\n";
		$rules .= '# Cache-Control headers' . "\n";
		$rules .= '<IfModule mod_headers.c>' . "\n";
		$rules .= '    <FilesMatch "\.(ico|pdf|flv|jpg|jpeg|png|gif|webp|svg|js|css|swf|woff|woff2|ttf|otf|eot)$">' . "\n";
		$rules .= '        Header set Cache-Control "max-age=2592000, public"' . "\n";
		$rules .= '    </FilesMatch>' . "\n";
		$rules .= "\n";
		$rules .= '    <FilesMatch "\.(html|htm)$">' . "\n";
		$rules .= '        Header set Cache-Control "max-age=0, private, must-revalidate"' . "\n";
		$rules .= '    </FilesMatch>' . "\n";
		$rules .= '</IfModule>';

		// Add rules.
		$result = $this->htaccess->add_rules(
			$rules,
			'Performance - Browser Caching',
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
				'section' => 'Performance - Browser Caching',
				'rules'   => $rules,
			),
			1,
			true
		);

		return array(
			'success'   => true,
			'message'   => __( 'Browser caching enabled successfully.', 'technical-site-auditor' ),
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
		$section = isset( $backup_data['section'] ) ? $backup_data['section'] : 'Performance - Browser Caching';

		$result = $this->htaccess->remove_rules( $section );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'Browser caching disabled.', 'technical-site-auditor' ),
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
		return array( 'no_browser_caching', 'leverage_browser_caching', 'missing_cache_headers', 'no_expires_headers' );
	}
}
