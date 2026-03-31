<?php
/**
 * Htaccess Fixers.
 *
 * Auto-fix implementations for .htaccess-based issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Htaccess class.
 *
 * Provides auto-fix methods for issues that require .htaccess modifications.
 */
class WTSA_Fixer_Htaccess {

	/**
	 * Htaccess manager instance.
	 *
	 * @var WTSA_Htaccess_Manager
	 */
	private $manager;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->manager = WTSA_Htaccess_Manager::instance();
	}

	/**
	 * Check if htaccess fixes are available.
	 *
	 * @return array Support status.
	 */
	public function check_availability() {
		return $this->manager->check_support();
	}

	/**
	 * Add HSTS header.
	 *
	 * @param array $options Options.
	 * @return true|WP_Error
	 */
	public function add_hsts_header( $options = array() ) {
		$defaults = array(
			'max_age'            => 31536000, // 1 year.
			'include_subdomains' => true,
			'preload'            => false,
		);

		$options = wp_parse_args( $options, $defaults );

		// Check if site is using HTTPS.
		if ( ! is_ssl() ) {
			return new WP_Error(
				'https_required',
				__( 'HSTS requires HTTPS. Please enable SSL first.', 'technical-site-auditor' )
			);
		}

		// Check if already exists (possibly from another plugin).
		$existing = $this->manager->check_existing_rule( 'hsts' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'HSTS header is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

		// Build the header value.
		$value = 'max-age=' . absint( $options['max_age'] );

		if ( $options['include_subdomains'] ) {
			$value .= '; includeSubDomains';
		}

		if ( $options['preload'] ) {
			$value .= '; preload';
		}

		$rules = 'Header always set Strict-Transport-Security "' . $value . '"';

		return $this->manager->add_rules(
			$rules,
			'Security Headers - HSTS',
			array( 'require_module' => 'mod_headers' )
		);
	}

	/**
	 * Add X-Content-Type-Options header.
	 *
	 * @return true|WP_Error
	 */
	public function add_x_content_type_options() {
		// Check if already exists.
		$existing = $this->manager->check_existing_rule( 'x_content_type' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'X-Content-Type-Options header is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

		$rules = 'Header always set X-Content-Type-Options "nosniff"';

		return $this->manager->add_rules(
			$rules,
			'Security Headers - X-Content-Type',
			array( 'require_module' => 'mod_headers' )
		);
	}

	/**
	 * Add X-Frame-Options header.
	 *
	 * @param string $value Header value: 'DENY', 'SAMEORIGIN', or 'ALLOW-FROM uri'.
	 * @return true|WP_Error
	 */
	public function add_x_frame_options( $value = 'SAMEORIGIN' ) {
		// Validate value.
		$valid_values = array( 'DENY', 'SAMEORIGIN' );
		if ( ! in_array( strtoupper( $value ), $valid_values, true ) && strpos( strtoupper( $value ), 'ALLOW-FROM' ) !== 0 ) {
			$value = 'SAMEORIGIN';
		}

		// Check if already exists.
		$existing = $this->manager->check_existing_rule( 'x_frame_options' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'X-Frame-Options header is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

		$rules = 'Header always set X-Frame-Options "' . strtoupper( $value ) . '"';

		return $this->manager->add_rules(
			$rules,
			'Security Headers - X-Frame-Options',
			array( 'require_module' => 'mod_headers' )
		);
	}

	/**
	 * Add Referrer-Policy header.
	 *
	 * @param string $policy The referrer policy.
	 * @return true|WP_Error
	 */
	public function add_referrer_policy( $policy = 'strict-origin-when-cross-origin' ) {
		// Validate policy.
		$valid_policies = array(
			'no-referrer',
			'no-referrer-when-downgrade',
			'origin',
			'origin-when-cross-origin',
			'same-origin',
			'strict-origin',
			'strict-origin-when-cross-origin',
			'unsafe-url',
		);

		if ( ! in_array( strtolower( $policy ), $valid_policies, true ) ) {
			$policy = 'strict-origin-when-cross-origin';
		}

		// Check if already exists.
		$existing = $this->manager->check_existing_rule( 'referrer_policy' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'Referrer-Policy header is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

		$rules = 'Header always set Referrer-Policy "' . strtolower( $policy ) . '"';

		return $this->manager->add_rules(
			$rules,
			'Security Headers - Referrer-Policy',
			array( 'require_module' => 'mod_headers' )
		);
	}

	/**
	 * Add Permissions-Policy header.
	 *
	 * @param array $permissions Permissions configuration.
	 * @return true|WP_Error
	 */
	public function add_permissions_policy( $permissions = array() ) {
		$defaults = array(
			'camera'            => array(), // Empty = disabled.
			'microphone'        => array(),
			'geolocation'       => array(),
			'payment'           => array( 'self' ),
			'usb'               => array(),
			'fullscreen'        => array( 'self' ),
			'accelerometer'     => array(),
			'gyroscope'         => array(),
			'magnetometer'      => array(),
		);

		$permissions = wp_parse_args( $permissions, $defaults );

		// Check if already exists.
		$existing = $this->manager->check_existing_rule( 'permissions_policy' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'Permissions-Policy header is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

		// Build policy string.
		$parts = array();
		foreach ( $permissions as $feature => $origins ) {
			if ( empty( $origins ) ) {
				$parts[] = "{$feature}=()";
			} else {
				$origins_str = implode( ' ', $origins );
				$parts[]     = "{$feature}=({$origins_str})";
			}
		}

		$policy = implode( ', ', $parts );
		$rules  = 'Header always set Permissions-Policy "' . $policy . '"';

		return $this->manager->add_rules(
			$rules,
			'Security Headers - Permissions-Policy',
			array( 'require_module' => 'mod_headers' )
		);
	}

	/**
	 * Add all recommended security headers at once.
	 *
	 * @param array $options Options for each header.
	 * @return array Results for each header.
	 */
	public function add_all_security_headers( $options = array() ) {
		$results = array();

		// Only add HSTS if using HTTPS.
		if ( is_ssl() ) {
			$results['hsts'] = $this->add_hsts_header(
				isset( $options['hsts'] ) ? $options['hsts'] : array()
			);
		} else {
			$results['hsts'] = new WP_Error( 'skipped', __( 'Skipped - requires HTTPS', 'technical-site-auditor' ) );
		}

		$results['x_content_type'] = $this->add_x_content_type_options();

		$results['x_frame_options'] = $this->add_x_frame_options(
			isset( $options['x_frame_options'] ) ? $options['x_frame_options'] : 'SAMEORIGIN'
		);

		$results['referrer_policy'] = $this->add_referrer_policy(
			isset( $options['referrer_policy'] ) ? $options['referrer_policy'] : 'strict-origin-when-cross-origin'
		);

		$results['permissions_policy'] = $this->add_permissions_policy(
			isset( $options['permissions_policy'] ) ? $options['permissions_policy'] : array()
		);

		return $results;
	}

	/**
	 * Add GZIP compression rules.
	 *
	 * @return true|WP_Error
	 */
	public function add_gzip_compression() {
		// Check if already exists.
		$existing = $this->manager->check_existing_rule( 'gzip' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'GZIP compression is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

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
		$rules .= '    Header append Vary User-Agent' . "\n";
		$rules .= '</IfModule>';

		return $this->manager->add_rules(
			$rules,
			'Performance - GZIP Compression',
			array()
		);
	}

	/**
	 * Add browser caching rules.
	 *
	 * @param array $options Expiration options.
	 * @return true|WP_Error
	 */
	public function add_browser_caching( $options = array() ) {
		$defaults = array(
			'html'   => '0',          // Don't cache HTML.
			'css'    => '1 month',
			'js'     => '1 month',
			'images' => '1 year',
			'fonts'  => '1 year',
			'media'  => '1 month',
		);

		$options = wp_parse_args( $options, $defaults );

		// Check if already exists.
		$existing = $this->manager->check_existing_rule( 'browser_caching' );
		if ( $existing['exists'] ) {
			$source = $existing['source'] ? $existing['source'] : __( 'another source', 'technical-site-auditor' );
			return new WP_Error(
				'already_exists',
				sprintf(
					/* translators: %s: source of existing rule */
					__( 'Browser caching is already configured by %s.', 'technical-site-auditor' ),
					$source
				)
			);
		}

		$rules = '<IfModule mod_expires.c>' . "\n";
		$rules .= '    ExpiresActive On' . "\n";
		$rules .= "\n";
		$rules .= '    # Default expiration' . "\n";
		$rules .= '    ExpiresDefault "access plus 1 month"' . "\n";
		$rules .= "\n";
		$rules .= '    # HTML' . "\n";
		$rules .= '    ExpiresByType text/html "access plus ' . $options['html'] . '"' . "\n";
		$rules .= "\n";
		$rules .= '    # CSS' . "\n";
		$rules .= '    ExpiresByType text/css "access plus ' . $options['css'] . '"' . "\n";
		$rules .= "\n";
		$rules .= '    # JavaScript' . "\n";
		$rules .= '    ExpiresByType application/javascript "access plus ' . $options['js'] . '"' . "\n";
		$rules .= '    ExpiresByType application/x-javascript "access plus ' . $options['js'] . '"' . "\n";
		$rules .= '    ExpiresByType text/javascript "access plus ' . $options['js'] . '"' . "\n";
		$rules .= "\n";
		$rules .= '    # Images' . "\n";
		$rules .= '    ExpiresByType image/gif "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/jpeg "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/png "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/webp "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/svg+xml "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/x-icon "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/ico "access plus ' . $options['images'] . '"' . "\n";
		$rules .= '    ExpiresByType image/icon "access plus ' . $options['images'] . '"' . "\n";
		$rules .= "\n";
		$rules .= '    # Fonts' . "\n";
		$rules .= '    ExpiresByType font/ttf "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= '    ExpiresByType font/otf "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= '    ExpiresByType font/woff "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= '    ExpiresByType font/woff2 "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= '    ExpiresByType application/font-woff "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= '    ExpiresByType application/font-woff2 "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= '    ExpiresByType application/vnd.ms-fontobject "access plus ' . $options['fonts'] . '"' . "\n";
		$rules .= "\n";
		$rules .= '    # Media' . "\n";
		$rules .= '    ExpiresByType audio/ogg "access plus ' . $options['media'] . '"' . "\n";
		$rules .= '    ExpiresByType video/mp4 "access plus ' . $options['media'] . '"' . "\n";
		$rules .= '    ExpiresByType video/ogg "access plus ' . $options['media'] . '"' . "\n";
		$rules .= '    ExpiresByType video/webm "access plus ' . $options['media'] . '"' . "\n";
		$rules .= "\n";
		$rules .= '    # Data interchange' . "\n";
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

		return $this->manager->add_rules(
			$rules,
			'Performance - Browser Caching',
			array()
		);
	}

	/**
	 * Remove a specific WTSA htaccess fix.
	 *
	 * @param string $section Section name.
	 * @return true|WP_Error
	 */
	public function remove_fix( $section ) {
		return $this->manager->remove_rules( $section );
	}

	/**
	 * Remove all WTSA htaccess fixes.
	 *
	 * @return true|WP_Error
	 */
	public function remove_all_fixes() {
		return $this->manager->remove_all_wtsa_rules();
	}

	/**
	 * Get status of all fixable issues.
	 *
	 * @return array Status information.
	 */
	public function get_status() {
		$support = $this->manager->check_support();

		if ( ! $support['supported'] ) {
			return array(
				'available'       => false,
				'reason'          => $support['reason'],
				'server'          => isset( $support['server'] ) ? $support['server'] : '',
				'fixes'           => array(),
				'existing_rules'  => array(),
				'detected_plugins' => array(),
			);
		}

		$status = array(
			'available'        => true,
			'server'           => $this->manager->detect_server(),
			'detected_plugins' => $this->manager->detect_plugin_rules(),
			'wtsa_sections'     => $this->manager->get_wtsa_sections(),
			'backups'          => $this->manager->get_backups(),
		);

		// Check each rule type.
		$rules = array( 'hsts', 'x_content_type', 'x_frame_options', 'referrer_policy', 'permissions_policy', 'gzip', 'browser_caching' );

		$status['existing_rules'] = array();
		foreach ( $rules as $rule ) {
			$status['existing_rules'][ $rule ] = $this->manager->check_existing_rule( $rule );
		}

		return $status;
	}
}
