<?php
/**
 * Htaccess Manager.
 *
 * Safely manages .htaccess modifications with backup, restore, and rollback.
 * Integrates with known plugins to avoid conflicts.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Htaccess_Manager class.
 *
 * Handles safe .htaccess modifications for auto-fix features.
 */
class WTSA_Htaccess_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var WTSA_Htaccess_Manager
	 */
	private static $instance = null;

	/**
	 * Path to .htaccess file.
	 *
	 * @var string
	 */
	private $htaccess_path;

	/**
	 * Marker prefix for WTSA rules.
	 *
	 * @var string
	 */
	const MARKER_PREFIX = 'WTSA';

	/**
	 * Maximum number of backups to keep.
	 *
	 * @var int
	 */
	const MAX_BACKUPS = 10;

	/**
	 * Known plugin markers in .htaccess.
	 *
	 * @var array
	 */
	private $known_plugin_markers = array(
		// Cache plugins.
		'WP Rocket'           => 'WP Rocket',
		'W3TC'                => 'W3 Total Cache',
		'LiteSpeed'           => 'LiteSpeed Cache',
		'WP Super Cache'      => 'WP Super Cache',
		'WP Fastest Cache'    => 'WP Fastest Cache',
		'Autoptimize'         => 'Autoptimize',
		'Cache Enabler'       => 'Cache Enabler',
		'Comet Cache'         => 'Comet Cache',
		'Hummingbird'         => 'Hummingbird',

		// Security plugins.
		'Wordfence'           => 'Wordfence',
		'iThemes Security'    => 'iThemes Security',
		'All In One WP Security' => 'All In One WP Security',
		'Sucuri'              => 'Sucuri',
		'BulletProof'         => 'BulletProof Security',
		'Shield Security'     => 'Shield Security',
		'SecuPress'           => 'SecuPress',
		'NinjaFirewall'       => 'NinjaFirewall',

		// SEO plugins.
		'Yoast SEO'           => 'Yoast SEO',
		'Rank Math'           => 'Rank Math',
		'JEJTFWF'             => 'Really Simple SSL',

		// Other.
		'WordPress'           => 'WordPress Core',
		'WPO'                 => 'WP-Optimize',
		'Starter Templates'   => 'Starter Templates',
	);

	/**
	 * Get singleton instance.
	 *
	 * @return WTSA_Htaccess_Manager
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->htaccess_path = $this->get_htaccess_path();
	}

	/**
	 * Get .htaccess path.
	 *
	 * @return string
	 */
	private function get_htaccess_path() {
		return ABSPATH . '.htaccess';
	}

	/**
	 * Check if .htaccess modifications are supported.
	 *
	 * @return array Status with 'supported' bool and 'reason' string.
	 */
	public function check_support() {
		// Check if Apache.
		$is_apache = $this->is_apache();
		if ( ! $is_apache ) {
			return array(
				'supported' => false,
				'reason'    => __( 'Server is not Apache. Nginx and other servers use different configuration methods.', 'technical-site-auditor' ),
				'server'    => $this->detect_server(),
			);
		}

		// Check if .htaccess exists.
		if ( ! file_exists( $this->htaccess_path ) ) {
			return array(
				'supported' => false,
				'reason'    => __( '.htaccess file does not exist. Go to Settings → Permalinks and save to create it.', 'technical-site-auditor' ),
			);
		}

		// Check if writable.
		if ( ! is_writable( $this->htaccess_path ) ) {
			return array(
				'supported' => false,
				'reason'    => __( '.htaccess file is not writable. Check file permissions (should be 644).', 'technical-site-auditor' ),
			);
		}

		// Check if we can create backups.
		$backup_dir = $this->get_backup_dir();
		if ( ! wp_mkdir_p( $backup_dir ) ) {
			return array(
				'supported' => false,
				'reason'    => __( 'Cannot create backup directory. Check wp-content permissions.', 'technical-site-auditor' ),
			);
		}

		return array(
			'supported' => true,
			'reason'    => '',
		);
	}

	/**
	 * Check if server is Apache.
	 *
	 * @return bool
	 */
	public function is_apache() {
		// Check SERVER_SOFTWARE.
		if ( isset( $_SERVER['SERVER_SOFTWARE'] ) ) {
			if ( stripos( $_SERVER['SERVER_SOFTWARE'], 'apache' ) !== false ) {
				return true;
			}
			if ( stripos( $_SERVER['SERVER_SOFTWARE'], 'litespeed' ) !== false ) {
				// LiteSpeed is Apache-compatible.
				return true;
			}
		}

		// Check for Apache functions.
		if ( function_exists( 'apache_get_modules' ) ) {
			return true;
		}

		// Check if .htaccess exists and has WordPress rules (indicates Apache).
		if ( file_exists( $this->htaccess_path ) ) {
			$content = file_get_contents( $this->htaccess_path );
			if ( strpos( $content, 'BEGIN WordPress' ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Detect server type.
	 *
	 * @return string Server name.
	 */
	public function detect_server() {
		if ( isset( $_SERVER['SERVER_SOFTWARE'] ) ) {
			$software = $_SERVER['SERVER_SOFTWARE'];

			if ( stripos( $software, 'nginx' ) !== false ) {
				return 'nginx';
			}
			if ( stripos( $software, 'apache' ) !== false ) {
				return 'Apache';
			}
			if ( stripos( $software, 'litespeed' ) !== false ) {
				return 'LiteSpeed';
			}
			if ( stripos( $software, 'iis' ) !== false ) {
				return 'IIS';
			}

			return $software;
		}

		return __( 'Unknown', 'technical-site-auditor' );
	}

	/**
	 * Get backup directory path.
	 *
	 * @return string
	 */
	private function get_backup_dir() {
		return WP_CONTENT_DIR . '/tsa-backups/htaccess';
	}

	/**
	 * Create a backup of .htaccess.
	 *
	 * @param string $reason Reason for the backup.
	 * @return string|WP_Error Backup filename or error.
	 */
	public function create_backup( $reason = '' ) {
		$backup_dir = $this->get_backup_dir();

		// Ensure directory exists.
		if ( ! wp_mkdir_p( $backup_dir ) ) {
			return new WP_Error(
				'backup_dir_failed',
				__( 'Could not create backup directory.', 'technical-site-auditor' )
			);
		}

		// Protect backup directory.
		$index_file = $backup_dir . '/index.php';
		if ( ! file_exists( $index_file ) ) {
			file_put_contents( $index_file, '<?php // Silence is golden.' );
		}

		$htaccess_protect = $backup_dir . '/.htaccess';
		if ( ! file_exists( $htaccess_protect ) ) {
			file_put_contents( $htaccess_protect, 'Deny from all' );
		}

		// Create backup filename.
		$timestamp     = current_time( 'Y-m-d_H-i-s' );
		$backup_name   = "htaccess_{$timestamp}.backup";
		$backup_path   = $backup_dir . '/' . $backup_name;

		// Copy .htaccess to backup.
		if ( ! copy( $this->htaccess_path, $backup_path ) ) {
			return new WP_Error(
				'backup_copy_failed',
				__( 'Could not create backup copy.', 'technical-site-auditor' )
			);
		}

		// Store backup metadata.
		$backups   = get_option( 'wtsa_htaccess_backups', array() );
		$backups[] = array(
			'file'      => $backup_name,
			'path'      => $backup_path,
			'timestamp' => current_time( 'mysql' ),
			'reason'    => $reason,
			'size'      => filesize( $this->htaccess_path ),
		);

		// Keep only last X backups.
		if ( count( $backups ) > self::MAX_BACKUPS ) {
			$old_backups = array_splice( $backups, 0, count( $backups ) - self::MAX_BACKUPS );

			// Delete old backup files.
			foreach ( $old_backups as $old ) {
				if ( file_exists( $old['path'] ) ) {
					unlink( $old['path'] );
				}
			}
		}

		update_option( 'wtsa_htaccess_backups', $backups );

		return $backup_name;
	}

	/**
	 * Get list of backups.
	 *
	 * @return array
	 */
	public function get_backups() {
		$backups = get_option( 'wtsa_htaccess_backups', array() );

		// Filter out backups where file no longer exists.
		$valid_backups = array();
		foreach ( $backups as $backup ) {
			if ( file_exists( $backup['path'] ) ) {
				$valid_backups[] = $backup;
			}
		}

		// Update if changed.
		if ( count( $valid_backups ) !== count( $backups ) ) {
			update_option( 'wtsa_htaccess_backups', $valid_backups );
		}

		return array_reverse( $valid_backups ); // Most recent first.
	}

	/**
	 * Restore from a backup.
	 *
	 * @param string $backup_file Backup filename.
	 * @return true|WP_Error
	 */
	public function restore_backup( $backup_file ) {
		$backup_dir  = $this->get_backup_dir();
		$backup_path = $backup_dir . '/' . $backup_file;

		// Validate backup file.
		if ( ! file_exists( $backup_path ) ) {
			return new WP_Error(
				'backup_not_found',
				__( 'Backup file not found.', 'technical-site-auditor' )
			);
		}

		// Create a backup of current state before restoring.
		$this->create_backup( __( 'Before restore', 'technical-site-auditor' ) );

		// Restore.
		if ( ! copy( $backup_path, $this->htaccess_path ) ) {
			return new WP_Error(
				'restore_failed',
				__( 'Could not restore backup.', 'technical-site-auditor' )
			);
		}

		// Test site.
		$test = $this->test_site();
		if ( is_wp_error( $test ) ) {
			return $test;
		}

		return true;
	}

	/**
	 * Test if the site is still working.
	 *
	 * @return true|WP_Error
	 */
	public function test_site() {
		$response = wp_remote_get(
			home_url(),
			array(
				'timeout'   => 15,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'site_unreachable',
				sprintf(
					/* translators: %s: error message */
					__( 'Site unreachable after change: %s', 'technical-site-auditor' ),
					$response->get_error_message()
				)
			);
		}

		$status = wp_remote_retrieve_response_code( $response );

		if ( $status >= 500 ) {
			return new WP_Error(
				'site_error',
				sprintf(
					/* translators: %d: HTTP status code */
					__( 'Site returned error %d after change.', 'technical-site-auditor' ),
					$status
				)
			);
		}

		return true;
	}

	/**
	 * Get current .htaccess content.
	 *
	 * @return string|WP_Error
	 */
	public function get_content() {
		if ( ! file_exists( $this->htaccess_path ) ) {
			return new WP_Error(
				'file_not_found',
				__( '.htaccess file not found.', 'technical-site-auditor' )
			);
		}

		return file_get_contents( $this->htaccess_path );
	}

	/**
	 * Detect which plugins have rules in .htaccess.
	 *
	 * @return array List of detected plugins.
	 */
	public function detect_plugin_rules() {
		$content = $this->get_content();
		if ( is_wp_error( $content ) ) {
			return array();
		}

		$detected = array();

		foreach ( $this->known_plugin_markers as $marker => $plugin_name ) {
			if ( stripos( $content, "BEGIN {$marker}" ) !== false ||
				stripos( $content, "# {$marker}" ) !== false ) {
				$detected[] = $plugin_name;
			}
		}

		return array_unique( $detected );
	}

	/**
	 * Check if a specific rule type already exists.
	 *
	 * @param string $rule_type Type of rule to check.
	 * @return array Info about existing rule.
	 */
	public function check_existing_rule( $rule_type ) {
		$content = $this->get_content();
		if ( is_wp_error( $content ) ) {
			return array( 'exists' => false );
		}

		$patterns = array(
			'hsts'                  => array(
				'pattern' => '/Strict-Transport-Security/i',
				'name'    => 'HSTS',
			),
			'x_content_type'        => array(
				'pattern' => '/X-Content-Type-Options/i',
				'name'    => 'X-Content-Type-Options',
			),
			'x_frame_options'       => array(
				'pattern' => '/X-Frame-Options/i',
				'name'    => 'X-Frame-Options',
			),
			'referrer_policy'       => array(
				'pattern' => '/Referrer-Policy/i',
				'name'    => 'Referrer-Policy',
			),
			'permissions_policy'    => array(
				'pattern' => '/Permissions-Policy/i',
				'name'    => 'Permissions-Policy',
			),
			'php_version'           => array(
				'pattern' => '/Header\s+(unset|always\s+unset)\s+X-Powered-By/i',
				'name'    => 'Hide PHP Version',
			),
			'gzip'                  => array(
				'pattern' => '/mod_deflate|AddOutputFilterByType\s+DEFLATE/i',
				'name'    => 'GZIP Compression',
			),
			'browser_caching'       => array(
				'pattern' => '/mod_expires|ExpiresActive|ExpiresByType/i',
				'name'    => 'Browser Caching',
			),
			'etag'                  => array(
				'pattern' => '/FileETag|ETag/i',
				'name'    => 'ETag',
			),
		);

		if ( ! isset( $patterns[ $rule_type ] ) ) {
			return array( 'exists' => false );
		}

		$pattern = $patterns[ $rule_type ];
		$exists  = preg_match( $pattern['pattern'], $content );

		$source = '';
		if ( $exists ) {
			// Try to find which plugin added it.
			foreach ( $this->known_plugin_markers as $marker => $plugin_name ) {
				// Look for the rule within plugin markers.
				$marker_pattern = "/# BEGIN {$marker}.*?" . preg_quote( $pattern['pattern'], '/' ) . ".*?# END {$marker}/si";
				if ( preg_match( $marker_pattern, $content ) ) {
					$source = $plugin_name;
					break;
				}
			}

			// Check WTSA marker.
			if ( empty( $source ) && stripos( $content, '# BEGIN ' . self::MARKER_PREFIX ) !== false ) {
				if ( preg_match( "/# BEGIN " . self::MARKER_PREFIX . ".*?{$pattern['pattern']}.*?# END " . self::MARKER_PREFIX . "/si", $content ) ) {
					$source = 'WP Technical Site Auditor';
				}
			}
		}

		return array(
			'exists' => (bool) $exists,
			'name'   => $pattern['name'],
			'source' => $source,
		);
	}

	/**
	 * Add rules to .htaccess safely.
	 *
	 * @param string $rules   The rules to add.
	 * @param string $section Section name (used in marker).
	 * @param array  $options Options for the operation.
	 * @return true|WP_Error
	 */
	public function add_rules( $rules, $section, $options = array() ) {
		$defaults = array(
			'require_module' => '',      // e.g., 'mod_headers'.
			'position'       => 'after_wp', // 'top', 'after_wp', or 'bottom'.
			'skip_test'      => false,   // Skip site test (dangerous!).
		);

		$options = wp_parse_args( $options, $defaults );

		// Check support.
		$support = $this->check_support();
		if ( ! $support['supported'] ) {
			return new WP_Error( 'not_supported', $support['reason'] );
		}

		// Create backup.
		$backup = $this->create_backup(
			sprintf(
				/* translators: %s: section name */
				__( 'Before adding %s', 'technical-site-auditor' ),
				$section
			)
		);

		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Get current content.
		$content = $this->get_content();
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// Check if our section already exists.
		$marker = self::MARKER_PREFIX . ' ' . $section;
		if ( strpos( $content, "# BEGIN {$marker}" ) !== false ) {
			// Update existing section.
			$pattern    = "/# BEGIN {$marker}.*?# END {$marker}\n?/s";
			$new_block  = $this->build_rule_block( $rules, $marker, $options['require_module'] );
			$content    = preg_replace( $pattern, $new_block, $content );
		} else {
			// Add new section.
			$new_block = $this->build_rule_block( $rules, $marker, $options['require_module'] );

			if ( 'top' === $options['position'] ) {
				$content = $new_block . $content;
			} elseif ( 'after_wp' === $options['position'] ) {
				// Place after WordPress block for safer compatibility.
				$content = $this->insert_after_wordpress_block( $content, $new_block );
			} else {
				$content = $content . "\n" . $new_block;
			}
		}

		// Write new content.
		$result = file_put_contents( $this->htaccess_path, $content );
		if ( false === $result ) {
			// Restore backup.
			$this->restore_backup( $backup );
			return new WP_Error(
				'write_failed',
				__( 'Could not write to .htaccess file.', 'technical-site-auditor' )
			);
		}

		// Test site unless skipped.
		if ( ! $options['skip_test'] ) {
			$test = $this->test_site();
			if ( is_wp_error( $test ) ) {
				// Restore backup immediately.
				$backup_dir  = $this->get_backup_dir();
				$backup_path = $backup_dir . '/' . $backup;
				copy( $backup_path, $this->htaccess_path );

				return new WP_Error(
					'site_broken',
					sprintf(
						/* translators: %s: error message */
						__( 'Change broke the site and was automatically reverted: %s', 'technical-site-auditor' ),
						$test->get_error_message()
					)
				);
			}
		}

		return true;
	}

	/**
	 * Insert content after the WordPress block in .htaccess.
	 *
	 * This is the safest position as it avoids conflicts with RewriteBase
	 * and other core directives that must come before custom rules.
	 *
	 * @param string $content   Current .htaccess content.
	 * @param string $new_block Block to insert.
	 * @return string Modified content.
	 */
	private function insert_after_wordpress_block( $content, $new_block ) {
		// Look for the END WordPress marker.
		$end_wp_pattern = '/# END WordPress\s*\n/';

		if ( preg_match( $end_wp_pattern, $content, $matches, PREG_OFFSET_MATCH ) ) {
			// Found WordPress block - insert after it.
			$insert_pos = $matches[0][1] + strlen( $matches[0][0] );
			$content    = substr( $content, 0, $insert_pos ) . "\n" . $new_block . substr( $content, $insert_pos );
		} else {
			// No WordPress block found - append at the end.
			$content = $content . "\n" . $new_block;
		}

		return $content;
	}

	/**
	 * Check if a specific Apache module is loaded.
	 *
	 * @param string $module Module name (e.g., 'mod_headers').
	 * @return bool|null True if loaded, false if not, null if cannot determine.
	 */
	public function is_module_loaded( $module ) {
		// Try apache_get_modules() if available (mod_php).
		if ( function_exists( 'apache_get_modules' ) ) {
			$modules = apache_get_modules();
			// Check with and without 'mod_' prefix.
			$mod_name = strpos( $module, 'mod_' ) === 0 ? $module : 'mod_' . $module;
			$short_name = str_replace( 'mod_', '', $module );

			return in_array( $mod_name, $modules, true ) || in_array( $short_name, $modules, true );
		}

		// For CGI/FastCGI, we can't reliably detect modules.
		// Return null to indicate unknown.
		return null;
	}

	/**
	 * Build a rule block with markers and optional IfModule wrapper.
	 *
	 * @param string $rules          The rules.
	 * @param string $marker         The marker name.
	 * @param string $require_module Module requirement.
	 * @return string
	 */
	private function build_rule_block( $rules, $marker, $require_module = '' ) {
		$block = "# BEGIN {$marker}\n";
		$block .= "# Added by WP Technical Site Auditor on " . current_time( 'Y-m-d H:i:s' ) . "\n";

		if ( ! empty( $require_module ) ) {
			// Use both .c and without for maximum compatibility.
			// Some servers (LiteSpeed, certain Apache configs) prefer one over the other.
			$mod_name = $require_module;
			// Remove .c if already present to normalize.
			$mod_name = preg_replace( '/\.c$/', '', $mod_name );

			// Try with .c first (most common).
			$block .= "<IfModule {$mod_name}.c>\n";
			$block .= $rules . "\n";
			$block .= "</IfModule>\n";
		} else {
			$block .= $rules . "\n";
		}

		$block .= "# END {$marker}\n";

		return $block;
	}

	/**
	 * Remove rules from .htaccess.
	 *
	 * @param string $section Section name to remove.
	 * @return true|WP_Error
	 */
	public function remove_rules( $section ) {
		// Check support.
		$support = $this->check_support();
		if ( ! $support['supported'] ) {
			return new WP_Error( 'not_supported', $support['reason'] );
		}

		// Create backup.
		$backup = $this->create_backup(
			sprintf(
				/* translators: %s: section name */
				__( 'Before removing %s', 'technical-site-auditor' ),
				$section
			)
		);

		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Get current content.
		$content = $this->get_content();
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// Remove section.
		$marker  = self::MARKER_PREFIX . ' ' . $section;
		$pattern = "/# BEGIN {$marker}.*?# END {$marker}\n?/s";
		$content = preg_replace( $pattern, '', $content );

		// Write new content.
		$result = file_put_contents( $this->htaccess_path, $content );
		if ( false === $result ) {
			return new WP_Error(
				'write_failed',
				__( 'Could not write to .htaccess file.', 'technical-site-auditor' )
			);
		}

		// Test site.
		$test = $this->test_site();
		if ( is_wp_error( $test ) ) {
			// Restore backup.
			$backup_dir  = $this->get_backup_dir();
			$backup_path = $backup_dir . '/' . $backup;
			copy( $backup_path, $this->htaccess_path );

			return $test;
		}

		return true;
	}

	/**
	 * Get all WTSA sections in .htaccess.
	 *
	 * @return array List of section names.
	 */
	public function get_wtsa_sections() {
		$content = $this->get_content();
		if ( is_wp_error( $content ) ) {
			return array();
		}

		$sections = array();
		$pattern  = '/# BEGIN ' . self::MARKER_PREFIX . ' ([^\n]+)/';

		if ( preg_match_all( $pattern, $content, $matches ) ) {
			$sections = $matches[1];
		}

		return $sections;
	}

	/**
	 * Remove all WTSA rules from .htaccess.
	 *
	 * @return true|WP_Error
	 */
	public function remove_all_wtsa_rules() {
		$sections = $this->get_wtsa_sections();

		if ( empty( $sections ) ) {
			return true;
		}

		// Create backup.
		$backup = $this->create_backup( __( 'Before removing all WTSA rules', 'technical-site-auditor' ) );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Get content and remove all WTSA sections.
		$content = $this->get_content();
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		foreach ( $sections as $section ) {
			$marker  = self::MARKER_PREFIX . ' ' . $section;
			$pattern = "/# BEGIN {$marker}.*?# END {$marker}\n?/s";
			$content = preg_replace( $pattern, '', $content );
		}

		// Write.
		$result = file_put_contents( $this->htaccess_path, $content );
		if ( false === $result ) {
			return new WP_Error(
				'write_failed',
				__( 'Could not write to .htaccess file.', 'technical-site-auditor' )
			);
		}

		// Test.
		$test = $this->test_site();
		if ( is_wp_error( $test ) ) {
			$backup_dir  = $this->get_backup_dir();
			$backup_path = $backup_dir . '/' . $backup;
			copy( $backup_path, $this->htaccess_path );
			return $test;
		}

		return true;
	}
}
