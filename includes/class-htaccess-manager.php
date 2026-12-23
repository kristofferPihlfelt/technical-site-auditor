<?php
/**
 * Htaccess Manager.
 *
 * Safely manages .htaccess modifications with backup, restore, and rollback.
 * Integrates with known plugins to avoid conflicts.
 *
 * Since 3.3 every .htaccess write in the plugin goes through this class, also
 * the ones in sub-directories (wp-admin/, wp-content/, uploads/). Pass the
 * directory as $opts['path'] (absolute; default: the WordPress root from
 * get_home_path()) to check_support(), add_rules(), remove_rules(),
 * has_section(), inspect_section(), get_section_block(), get_content(),
 * check_existing_rule(), get_wtsa_sections() and remove_all_wtsa_rules().
 *
 * Contract for fixers (docs/PLAN-3.3.md Appendix A6):
 * - add_rules() writes atomically, records a hash per section, keeps a file
 *   backup, and runs a loopback health check that compares against the
 *   status observed BEFORE the change (a site that already answered
 *   401/403/503 is not "broken" by it).
 * - remove_rules() with the marker missing is a success with nothing to do
 *   ('absent'); it never restores a whole-file snapshot.
 * - On a server that does not read .htaccess (moved to nginx) removal still
 *   succeeds: the inert block is deleted when the file can be written, and
 *   left alone with the result 'inert' when it cannot.
 * - remove_legacy_block() removes a pre-3.3 block with markers of its own
 *   ("# WTSA X" ... "# End WTSA X") the same safe way.
 * - Adding and removing sections never leaves more than one blank line at
 *   the place that changed, however often a fix is toggled.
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
	 * Option holding the hash bookkeeping for every WTSA .htaccess section.
	 *
	 * Shape:
	 *
	 *     array(
	 *         'Security Headers' => array(
	 *             'hash'       => 'sha256 of the normalised block we wrote',
	 *             'bytes'      => 412,
	 *             'file'       => '/abs/path/.htaccess',
	 *             'written_at' => '2026-08-18 09:12:44',
	 *             'version'    => '3.2.0',
	 *         ),
	 *         ...
	 *     )
	 *
	 * @var string
	 */
	const SECTION_HASH_OPTION = 'wtsa_htaccess_sections';

	/**
	 * Sections that remove_all_wtsa_rules() refused to touch on its last run.
	 *
	 * @var array
	 */
	private $last_skipped_sections = array();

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
	 * Get the root .htaccess path.
	 *
	 * @return string
	 */
	private function get_htaccess_path() {
		return self::get_root_dir() . '.htaccess';
	}

	/**
	 * The WordPress root directory (where the main .htaccess lives).
	 *
	 * get_home_path(), not ABSPATH: with WordPress in a sub-directory
	 * ("Giving WordPress its own directory") the .htaccess that Apache reads
	 * for the site is in the home directory, not next to wp-config.php.
	 * Falls back to ABSPATH where get_home_path() is unavailable or gives
	 * something unusable (some CLI contexts).
	 *
	 * @since 3.3.0
	 *
	 * @return string Absolute directory with a trailing slash.
	 */
	public static function get_root_dir() {
		if ( ! function_exists( 'get_home_path' ) && defined( 'ABSPATH' ) && file_exists( ABSPATH . 'wp-admin/includes/file.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$dir = function_exists( 'get_home_path' ) ? (string) get_home_path() : '';

		if ( '' === $dir || ! is_dir( $dir ) ) {
			$dir = ABSPATH;
		}

		return trailingslashit( wp_normalize_path( $dir ) );
	}

	/**
	 * Resolve the .htaccess file an operation targets.
	 *
	 * @param array $opts Options; 'path' = absolute directory (default root).
	 * @return string Absolute file path.
	 */
	private function resolve_file( $opts = array() ) {
		if ( is_array( $opts ) && ! empty( $opts['path'] ) && is_string( $opts['path'] ) ) {
			return trailingslashit( wp_normalize_path( $opts['path'] ) ) . '.htaccess';
		}

		return wp_normalize_path( $this->htaccess_path );
	}

	/**
	 * Whether a file is the root .htaccess.
	 *
	 * @param string $file Absolute file path.
	 * @return bool
	 */
	private function is_root_file( $file ) {
		return wp_normalize_path( $file ) === wp_normalize_path( $this->htaccess_path );
	}

	/**
	 * Key under which a section's hash record is stored.
	 *
	 * The root file keeps the bare section name (unchanged from 3.2, so
	 * existing records stay valid); other files are prefixed with their path
	 * so the same section name in two directories never collides.
	 *
	 * @param string $section Section name.
	 * @param string $file    Absolute file path.
	 * @return string
	 */
	private function record_key( $section, $file ) {
		return $this->is_root_file( $file ) ? $section : wp_normalize_path( $file ) . '::' . $section;
	}

	/**
	 * Check if .htaccess modifications are supported.
	 *
	 * Checks, in order: multisite permission (only a super admin may change
	 * a file that serves the whole network), Apache/LiteSpeed, the directory
	 * (exists and is writable - the atomic write creates a temp file next to
	 * the target), the file itself, and the backup directory.
	 *
	 * The root .htaccess must already exist (WordPress creates it when the
	 * permalinks are saved). A file in a sub-directory ($opts['path']) is
	 * created on the first write.
	 *
	 * @param array $opts Optional. 'path' => absolute directory.
	 * @return array Status with 'supported' bool and 'reason' string.
	 */
	public function check_support( $opts = array() ) {
		$file = $this->resolve_file( $opts );
		$dir  = dirname( $file );

		// Multisite: the files are shared by every site in the network.
		if ( class_exists( 'WTSA_Core' ) && method_exists( 'WTSA_Core', 'can_change_server_files' ) && ! WTSA_Core::can_change_server_files() ) {
			return array(
				'supported' => false,
				'reason'    => __( 'On a multisite network only a super admin can change server files, because they apply to every site in the network.', 'technical-site-auditor' ),
			);
		}

		// Check if Apache.
		$is_apache = $this->is_apache();
		if ( ! $is_apache ) {
			return array(
				'supported' => false,
				'reason'    => __( 'Server is not Apache. Nginx and other servers use different configuration methods.', 'technical-site-auditor' ),
				'server'    => $this->detect_server(),
			);
		}

		if ( ! is_dir( $dir ) ) {
			return array(
				'supported' => false,
				'reason'    => sprintf(
					/* translators: %s: directory path */
					__( 'The directory %s does not exist.', 'technical-site-auditor' ),
					$dir
				),
			);
		}

		// Check if .htaccess exists (the root one only - see above).
		if ( ! file_exists( $file ) && $this->is_root_file( $file ) ) {
			return array(
				'supported' => false,
				'reason'    => __( '.htaccess file does not exist. Go to Settings → Permalinks and save to create it.', 'technical-site-auditor' ),
			);
		}

		// Check if writable.
		if ( file_exists( $file ) && ! wp_is_writable( $file ) ) {
			return array(
				'supported' => false,
				'reason'    => __( '.htaccess file is not writable. Check file permissions (should be 644).', 'technical-site-auditor' ),
			);
		}

		// The atomic write puts a temporary file next to the target and
		// renames it over, so the DIRECTORY must be writable as well.
		if ( ! wp_is_writable( $dir ) ) {
			return array(
				'supported' => false,
				'reason'    => sprintf(
					/* translators: %s: directory path */
					__( 'The directory %s is not writable, so .htaccess cannot be updated safely. Check the directory permissions (usually 755).', 'technical-site-auditor' ),
					$dir
				),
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
			$software = sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) );

			if ( stripos( $software, 'apache' ) !== false ) {
				return true;
			}
			if ( stripos( $software, 'litespeed' ) !== false ) {
				// LiteSpeed is Apache-compatible.
				return true;
			}
		}

		// Check for Apache functions.
		if ( function_exists( 'apache_get_modules' ) ) {
			return true;
		}

		// Server type unknown: return false so callers take their
		// not-supported path instead of guessing. (The old heuristic of
		// looking for "BEGIN WordPress" in .htaccess was unreliable —
		// nginx sites often carry a leftover .htaccess file.)
		return false;
	}

	/**
	 * Detect server type.
	 *
	 * @return string Server name.
	 */
	public function detect_server() {
		// WP-CLI and cron runs have no (or an empty) SERVER_SOFTWARE; say so
		// instead of printing "(detected server: )".
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) ) : '';

		if ( '' !== $software ) {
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

		return __( 'unknown server', 'technical-site-auditor' );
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
	 * A target that does not exist yet (first write into a sub-directory) is
	 * recorded as 'missing', and rolling back to that backup deletes the file.
	 *
	 * @param string $reason Reason for the backup.
	 * @param array  $opts   Optional. 'path' => absolute directory.
	 * @return string|WP_Error Backup filename or error.
	 */
	public function create_backup( $reason = '', $opts = array() ) {
		$file       = $this->resolve_file( $opts );
		$missing    = ! file_exists( $file );
		$backup_dir = $this->get_backup_dir();

		// Ensure directory exists.
		if ( ! wp_mkdir_p( $backup_dir ) ) {
			return new WP_Error(
				'backup_dir_failed',
				__( 'Could not create backup directory.', 'technical-site-auditor' )
			);
		}

		// Protect backup directory.
		$this->protect_backup_dir( $backup_dir );

		// Create backup filename. Append a random suffix because the
		// timestamp only has 1-second resolution and multiple backups can
		// be created within the same second.
		$timestamp     = current_time( 'Y-m-d_H-i-s' );
		// Long random suffix: the copy holds the site's rewrite rules and
		// must not be guessable on servers that ignore the directory's
		// .htaccess (nginx).
		$suffix        = wp_generate_password( 24, false, false );
		$backup_name   = "htaccess_{$timestamp}_{$suffix}.backup";
		$backup_path   = $backup_dir . '/' . $backup_name;

		// Copy .htaccess to backup (an empty file stands in for a target
		// that does not exist yet).
		$copied = $missing
			? ( false !== file_put_contents( $backup_path, '', LOCK_EX ) )
			: copy( $file, $backup_path );

		if ( ! $copied ) {
			return new WP_Error(
				'backup_copy_failed',
				__( 'Could not create backup copy.', 'technical-site-auditor' )
			);
		}

		// Store backup metadata.
		$backups   = get_option( 'wtsa_htaccess_backups', array() );
		$backups   = is_array( $backups ) ? $backups : array();
		$backups[] = array(
			'file'      => $backup_name,
			'path'      => $backup_path,
			'target'    => $file,
			'missing'   => $missing,
			'timestamp' => current_time( 'mysql' ),
			'reason'    => $reason,
			'size'      => $missing ? 0 : filesize( $file ),
		);

		// Keep only last X backups.
		if ( count( $backups ) > self::MAX_BACKUPS ) {
			$old_backups = array_splice( $backups, 0, count( $backups ) - self::MAX_BACKUPS );

			// Delete old backup files.
			foreach ( $old_backups as $old ) {
				if ( file_exists( $old['path'] ) ) {
					wp_delete_file( $old['path'] );
				}
			}
		}

		update_option( 'wtsa_htaccess_backups', $backups, false );

		return $backup_name;
	}

	/**
	 * Metadata of one backup by file name.
	 *
	 * @param string $backup_file Backup filename.
	 * @return array|null
	 */
	private function get_backup_meta( $backup_file ) {
		$backups = get_option( 'wtsa_htaccess_backups', array() );

		foreach ( (array) $backups as $backup ) {
			if ( is_array( $backup ) && isset( $backup['file'] ) && $backup['file'] === $backup_file ) {
				return $backup;
			}
		}

		return null;
	}

	/**
	 * The file a backup was taken of (root .htaccess for pre-3.3 backups).
	 *
	 * @param string $backup_file Backup filename.
	 * @return string
	 */
	private function get_backup_target( $backup_file ) {
		$meta = $this->get_backup_meta( $backup_file );

		return ( $meta && ! empty( $meta['target'] ) ) ? (string) $meta['target'] : $this->htaccess_path;
	}

	/**
	 * Protect the backup directory from web access.
	 *
	 * Writes both Apache 2.4 (mod_authz_core) and Apache 2.2 access-control
	 * syntaxes, each properly guarded, plus an empty index.php.
	 *
	 * @param string $backup_dir Backup directory path.
	 * @return void
	 */
	private function protect_backup_dir( $backup_dir ) {
		$index_file = $backup_dir . '/index.php';
		if ( ! file_exists( $index_file ) ) {
			file_put_contents( $index_file, '<?php // Silence is golden.', LOCK_EX );
		}

		$protection  = "<IfModule mod_authz_core.c>\n";
		$protection .= "Require all denied\n";
		$protection .= "</IfModule>\n";
		$protection .= "<IfModule !mod_authz_core.c>\n";
		$protection .= "Order deny,allow\n";
		$protection .= "Deny from all\n";
		$protection .= "</IfModule>\n";

		$htaccess_protect = $backup_dir . '/.htaccess';

		// (Re)write if missing, or if it still contains the old 2.2-only
		// 'Deny from all' file without the guarded dual syntax.
		if ( ! file_exists( $htaccess_protect )
			|| strpos( (string) file_get_contents( $htaccess_protect ), 'mod_authz_core' ) === false ) {
			file_put_contents( $htaccess_protect, $protection, LOCK_EX );
		}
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
		$this->create_backup(
			__( 'Before restore', 'technical-site-auditor' ),
			array( 'path' => dirname( $this->get_backup_target( $backup_file ) ) )
		);

		// Restore (atomic write).
		$backup_content = file_get_contents( $backup_path );
		if ( false === $backup_content ) {
			return new WP_Error(
				'restore_failed',
				__( 'Could not read backup file.', 'technical-site-auditor' )
			);
		}

		$target = $this->get_backup_target( $backup_file );
		$before = $this->probe_status();

		$written = $this->write_file_atomic( $target, $backup_content );
		if ( is_wp_error( $written ) ) {
			return new WP_Error(
				'restore_failed',
				__( 'Could not restore backup.', 'technical-site-auditor' )
			);
		}

		// Test site. 'unverified' (blocked loopback) still counts as restored.
		$test = $this->test_site( $before );
		if ( is_wp_error( $test ) ) {
			return $test;
		}

		return true;
	}

	/**
	 * Give the server a moment to start enforcing a rule that was just written.
	 *
	 * LiteSpeed keeps the parsed .htaccess of a directory for a short while:
	 * measured on a live LiteSpeed host, a changed file took up to three
	 * seconds to apply, while Apache reads it on the next request. A fixer
	 * that probes its own rule right after the write therefore sees "still
	 * allowed" on LiteSpeed, concludes that the server ignores .htaccess and
	 * removes a rule that works. Call this before drawing that conclusion.
	 *
	 * Costs nothing when the first probe already showed the rule in force;
	 * on a server that really ignores the file it adds about four seconds.
	 *
	 * @param callable $enforced Returns true once the rule is in force.
	 * @param int      $attempts Further probes to make.
	 * @param int      $pause_ms Pause before each of them, in milliseconds.
	 * @return bool True when the rule came into force.
	 */
	public function retry_until( $enforced, $attempts = 4, $pause_ms = 1000 ) {
		$pause_ms = (int) apply_filters( 'wtsa_htaccess_settle_pause_ms', $pause_ms );

		for ( $i = 0; $i < $attempts; $i++ ) {
			if ( $pause_ms > 0 ) {
				usleep( $pause_ms * 1000 );
			}

			if ( call_user_func( $enforced ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Status code of a loopback GET of the home page, or null.
	 *
	 * Taken BEFORE a change so test_site() can tell "the change broke the
	 * site" from "the site already answered with an error" (Basic Auth on a
	 * staging site, a WAF, maintenance mode).
	 *
	 * @since 3.3.0
	 *
	 * @return int|null HTTP status, or null when the loopback itself failed.
	 */
	public function probe_status() {
		$response = wp_remote_get(
			home_url(),
			array(
				'timeout'   => 15,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		return (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Test if the site is still working.
	 *
	 * With a $before status (from probe_status(), taken before the change)
	 * the verdict is relative: an error status counts as "broken by the
	 * change" only when the site answered without error before, or when it
	 * now answers with a DIFFERENT 5xx than before (a 503 maintenance page
	 * that turns into a 500 is a syntax error). A site that already answered
	 * 401/403/503 and still does is not broken by the change.
	 *
	 * Without $before (callers from before 3.3) any status >= 400 counts.
	 *
	 * @param int|null $before Optional. Status observed before the change.
	 * @return true|string|WP_Error True if the site responds as well as before,
	 *                              the string 'unverified' when the loopback
	 *                              request itself failed (blocked loopbacks -
	 *                              the change may be fine but cannot be
	 *                              verified), or WP_Error when the change
	 *                              made the site answer with an error.
	 */
	public function test_site( $before = null ) {
		$status = $this->probe_status();

		if ( null === $status ) {
			// The loopback request itself failed. This usually means loopback
			// requests are blocked on this host, NOT that the site is broken.
			// Do not treat this as a failure (which would trigger an
			// auto-revert) - report it as unverifiable instead.
			return 'unverified';
		}

		$before = ( null === $before ) ? null : (int) $before;
		$broken = false;

		if ( $status >= 400 ) {
			if ( null === $before || $before < 400 ) {
				$broken = true;
			} elseif ( $status >= 500 && $status !== $before ) {
				$broken = true;
			}
		}

		if ( $broken ) {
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
	 * Verify that a response header is present on the home page.
	 *
	 * Performs a loopback GET of home_url() and checks the response headers.
	 * Header fixers call this after applying and report honestly when the
	 * header is not detected.
	 *
	 * A unique cache-busting query argument and no-cache request headers are
	 * used so a full-page cache (or a CDN in front of it) cannot answer with a
	 * copy generated before the fix was applied — that would make a working
	 * PHP header path look like a failure.
	 *
	 * @param string $header_name Header name (case-insensitive).
	 * @param string $expected    Optional substring the value must contain.
	 * @return bool|null True if the header is present (and contains $expected),
	 *                   false if it is absent, null if it could not be checked
	 *                   (loopback blocked).
	 */
	public function verify_header( $header_name, $expected = '' ) {
		$url = add_query_arg( 'wtsa-verify', wp_generate_password( 8, false, false ), home_url( '/' ) );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'sslverify'   => false,
				'redirection' => 3,
				'headers'     => array(
					'Cache-Control' => 'no-cache, max-age=0',
					'Pragma'        => 'no-cache',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$value = wp_remote_retrieve_header( $response, strtolower( $header_name ) );

		if ( is_array( $value ) ) {
			$value = implode( ', ', $value );
		}

		$value = (string) $value;

		if ( '' === $value ) {
			return false;
		}

		if ( '' !== $expected ) {
			return false !== stripos( $value, $expected );
		}

		return true;
	}

	/**
	 * Build the honest "did it work?" note for a header fix.
	 *
	 * Keeps the three possible outcomes phrased correctly for the delivery
	 * method that was actually used, so a PHP-path fix is never blamed on
	 * .htaccess and vice versa.
	 *
	 * @param bool|null $verified Result of verify_header().
	 * @param string    $method   'php' or 'htaccess'.
	 * @return string Note to append to the fixer message (may be empty).
	 */
	public function verification_note( $verified, $method ) {
		if ( true === $verified ) {
			return __( 'Verified: the header is present in server responses.', 'technical-site-auditor' );
		}

		if ( false === $verified ) {
			if ( 'php' === $method ) {
				return __( 'Note: the header was enabled but not detected in the response. A full-page cache or a proxy/CDN in front of WordPress may be stripping or serving cached responses — clear your caches and re-scan.', 'technical-site-auditor' );
			}

			return __( 'Note: rules were written to .htaccess but the header was not detected — your server may not process .htaccess directives. Reverting and re-applying will use the PHP method, which works on any server.', 'technical-site-auditor' );
		}

		return __( 'Note: the change was applied but could not be verified (loopback requests appear to be blocked on this server).', 'technical-site-auditor' );
	}

	/**
	 * Write a file atomically with locking.
	 *
	 * Writes to a temporary file in the same directory (with LOCK_EX) and
	 * then rename()s it over the target, so a crash mid-write can never
	 * leave a half-written .htaccess behind.
	 *
	 * @param string $path    Target file path.
	 * @param string $content File content.
	 * @return true|WP_Error
	 */
	private function write_file_atomic( $path, $content ) {
		$tmp_path = $path . '.wtsa-tmp-' . wp_generate_password( 8, false, false );

		$written = file_put_contents( $tmp_path, $content, LOCK_EX );
		if ( false === $written || $written !== strlen( $content ) ) {
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return new WP_Error(
				'write_failed',
				__( 'Could not write temporary file.', 'technical-site-auditor' )
			);
		}

		// Preserve permissions of the existing file (default 0644).
		$perms = file_exists( $path ) ? ( fileperms( $path ) & 0777 ) : 0644;
		// Atomic replace: WP_Filesystem::move() copies and deletes on some
		// transports, which is not atomic - a crash in between would leave a
		// truncated .htaccess and take the site down. The temp file sits in
		// the same directory, so rename() is a single atomic step.
		chmod( $tmp_path, $perms ? $perms : 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- keeps the original file's mode on the atomic replacement (see above).

		if ( ! rename( $tmp_path, $path ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace (see above).
			if ( file_exists( $tmp_path ) ) {
				wp_delete_file( $tmp_path );
			}
			return new WP_Error(
				'write_failed',
				__( 'Could not replace target file.', 'technical-site-auditor' )
			);
		}

		return true;
	}

	/**
	 * Get current .htaccess content.
	 *
	 * @param array $opts Optional. 'path' => absolute directory.
	 * @return string|WP_Error
	 */
	public function get_content( $opts = array() ) {
		$file = $this->resolve_file( $opts );

		if ( ! file_exists( $file ) ) {
			return new WP_Error(
				'file_not_found',
				__( '.htaccess file not found.', 'technical-site-auditor' )
			);
		}

		$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $content ) {
			return new WP_Error(
				'file_not_readable',
				__( '.htaccess file could not be read.', 'technical-site-auditor' )
			);
		}

		return $content;
	}

	/**
	 * Content of a target, or '' when the file does not exist yet.
	 *
	 * @param string $file Absolute file path.
	 * @return string|WP_Error
	 */
	private function read_or_empty( $file ) {
		if ( ! file_exists( $file ) ) {
			return '';
		}

		$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $content ) {
			return new WP_Error(
				'file_not_readable',
				__( '.htaccess file could not be read.', 'technical-site-auditor' )
			);
		}

		return $content;
	}

	/**
	 * Detect which plugins have rules in .htaccess.
	 *
	 * @param array $opts Optional. 'path' => absolute directory.
	 * @return array List of detected plugins.
	 */
	public function detect_plugin_rules( $opts = array() ) {
		$content = $this->get_content( $opts );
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
	 * @param array  $opts      Optional. 'path' => absolute directory.
	 * @return array Info about existing rule.
	 */
	public function check_existing_rule( $rule_type, $opts = array() ) {
		$content = $this->get_content( $opts );
		if ( is_wp_error( $content ) ) {
			return array( 'exists' => false );
		}

		// Detection patterns are stored as plain pattern BODIES (no
		// delimiters, no modifiers). The final regex is built exactly once
		// below with a single set of delimiters + the 'i' modifier, so a
		// body can safely be embedded inside larger patterns too.
		$patterns = array(
			'hsts'                  => array(
				'pattern' => 'Strict-Transport-Security',
				'name'    => 'HSTS',
			),
			'x_content_type'        => array(
				'pattern' => 'X-Content-Type-Options',
				'name'    => 'X-Content-Type-Options',
			),
			'x_frame_options'       => array(
				'pattern' => 'X-Frame-Options',
				'name'    => 'X-Frame-Options',
			),
			'referrer_policy'       => array(
				'pattern' => 'Referrer-Policy',
				'name'    => 'Referrer-Policy',
			),
			'permissions_policy'    => array(
				'pattern' => 'Permissions-Policy',
				'name'    => 'Permissions-Policy',
			),
			'php_version'           => array(
				'pattern' => 'Header\s+(?:unset|always\s+unset)\s+X-Powered-By',
				'name'    => 'Hide PHP Version',
			),
			'gzip'                  => array(
				'pattern' => 'mod_deflate|AddOutputFilterByType\s+DEFLATE',
				'name'    => 'GZIP Compression',
			),
			'browser_caching'       => array(
				'pattern' => 'mod_expires|ExpiresActive|ExpiresByType',
				'name'    => 'Browser Caching',
			),
			'etag'                  => array(
				'pattern' => 'FileETag|ETag',
				'name'    => 'ETag',
			),
		);

		if ( ! isset( $patterns[ $rule_type ] ) ) {
			return array( 'exists' => false );
		}

		$pattern = $patterns[ $rule_type ];
		$body    = '(?:' . $pattern['pattern'] . ')';

		// Ignore commented-out lines when checking whether the rule is
		// active (e.g. "# ExpiresActive On" must not count as existing).
		$active_content = preg_replace( '/^[ \t]*#.*$/m', '', $content );

		$exists = preg_match( '/' . $body . '/i', $active_content );

		$source = '';
		if ( $exists ) {
			// Try to find which plugin added it.
			foreach ( $this->known_plugin_markers as $marker => $plugin_name ) {
				// Look for the rule within plugin markers.
				$marker_quoted  = preg_quote( $marker, '/' );
				$marker_pattern = '/# BEGIN ' . $marker_quoted . '\b.*?' . $body . '.*?# END ' . $marker_quoted . '/is';
				if ( preg_match( $marker_pattern, $content ) ) {
					$source = $plugin_name;
					break;
				}
			}

			// Check WTSA marker.
			if ( empty( $source ) && stripos( $content, '# BEGIN ' . self::MARKER_PREFIX ) !== false ) {
				$prefix_quoted = preg_quote( self::MARKER_PREFIX, '/' );
				if ( preg_match( '/# BEGIN ' . $prefix_quoted . '\b.*?' . $body . '.*?# END ' . $prefix_quoted . '\b/is', $content ) ) {
					$source = 'Technical Site Auditor';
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
	 * @param array  $options Options for the operation: 'require_module',
	 *                        'position' ('top', 'after_wp', 'bottom'),
	 *                        'skip_test', and 'path' (absolute directory of
	 *                        the .htaccess to write; default the WordPress
	 *                        root). A sub-directory file is created when it
	 *                        does not exist yet.
	 * @return true|string|WP_Error True on verified success, the string
	 *                              'unverified' when rules were written but
	 *                              the loopback health check could not run
	 *                              (callers should tell the user "written but
	 *                              could not verify"), or WP_Error on failure.
	 */
	public function add_rules( $rules, $section, $options = array() ) {
		$defaults = array(
			'require_module' => '',      // e.g., 'mod_headers'.
			'position'       => 'after_wp', // 'top', 'after_wp', or 'bottom'.
			'skip_test'      => false,   // Skip site test (dangerous!).
			'path'           => '',      // Absolute directory; '' = WordPress root.
		);

		$options = wp_parse_args( $options, $defaults );
		$file    = $this->resolve_file( $options );

		// Check support.
		$support = $this->check_support( $options );
		if ( ! $support['supported'] ) {
			return new WP_Error( 'not_supported', $support['reason'] );
		}

		// The health check compares against how the site answered BEFORE the
		// change, so take that reading first.
		$before = $options['skip_test'] ? null : $this->probe_status();

		// Create backup.
		$backup = $this->create_backup(
			sprintf(
				/* translators: %s: section name */
				__( 'Before adding %s', 'technical-site-auditor' ),
				$section
			),
			$options
		);

		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Get current content ('' for a sub-directory file not created yet).
		$content = $this->read_or_empty( $file );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// Check if our section already exists (exact marker match).
		$marker    = self::MARKER_PREFIX . ' ' . $section;
		$new_block = $this->build_rule_block( $rules, $marker, $options['require_module'] );

		if ( $this->section_exists( $content, $marker ) ) {
			// Update existing section.
			//
			// A callback is used rather than a plain replacement string because
			// preg_replace() would interpret "$1"/"\1" sequences inside the rule
			// block as backreferences. Rule bodies legitimately contain "$"
			// (FilesMatch patterns, for one), and a mangled replacement would
			// also make the stored hash disagree with what landed in the file.
			$replaced = preg_replace_callback(
				$this->get_section_pattern( $marker ),
				static function () use ( $new_block ) {
					return $new_block;
				},
				$content
			);

			if ( null === $replaced ) {
				// PCRE bailed out; writing null would truncate the file.
				return new WP_Error(
					'write_failed',
					__( 'The existing section could not be updated safely, so the file was left untouched.', 'technical-site-auditor' )
				);
			}

			$content = $replaced;
		} elseif ( '' === $content ) {
			$content = $new_block;
		} else {
			// Add new section.
			if ( 'top' === $options['position'] ) {
				$content = $new_block . $content;
			} elseif ( 'after_wp' === $options['position'] ) {
				// Place after WordPress block for safer compatibility.
				$content = $this->insert_after_wordpress_block( $content, $new_block );
			} else {
				$content = self::join_parts( $content, $new_block, 2 );
			}
		}

		// Remember what the section record looked like before this write, so a
		// rollback can put the bookkeeping back exactly as it was.
		$previous_record = $this->get_section_record( $section, $options );

		// Write new content atomically. write_file_atomic() renames a temp
		// file over the target, so a failed write leaves the original file
		// untouched - there is nothing to restore.
		$result = $this->write_file_atomic( $file, $content );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'write_failed', __( 'Could not write to .htaccess file.', 'technical-site-auditor' ) );
		}

		// The block is now on disk byte for byte as built above, so record its
		// hash. Revert compares against this to tell "our section, untouched"
		// from "our section, since edited by someone else".
		$this->store_section_record( $section, $new_block, $file );

		// Test site unless skipped.
		if ( ! $options['skip_test'] ) {
			$test = $this->test_site( $before );
			if ( is_wp_error( $test ) ) {
				// Roll back immediately - but only if the file still holds
				// exactly what we wrote, so a concurrent edit is never
				// overwritten - and undo the bookkeeping so the stored hash
				// never describes a block that is no longer there.
				$this->rollback_if_unchanged( $backup, $file, $content );
				$this->restore_section_record( $section, $previous_record, $file );

				return new WP_Error(
					'site_broken',
					sprintf(
						/* translators: %s: error message */
						__( 'Change broke the site and was automatically reverted: %s', 'technical-site-auditor' ),
						$test->get_error_message()
					)
				);
			}

			if ( 'unverified' === $test ) {
				// Rules were written, but loopback requests are blocked so we
				// could not verify the site still works. Do NOT auto-revert;
				// return a distinct status so callers can tell the user.
				return 'unverified';
			}
		}

		return true;
	}

	/**
	 * Hash a rule block.
	 *
	 * Line endings are normalised first so an editor that rewrites the file
	 * with CRLF (or a transfer that does) does not make an otherwise identical
	 * block look edited. Everything else - indentation, comments, the
	 * "Added by" timestamp line - is significant.
	 *
	 * @param string $block Rule block including its BEGIN/END marker lines.
	 * @return string Hex sha256 digest.
	 */
	public static function hash_block( $block ) {
		$normalised = str_replace( array( "\r\n", "\r" ), "\n", (string) $block );

		// A trailing newline is an artefact of where the block sits in the
		// file, not of the block itself.
		$normalised = rtrim( $normalised, "\n" );

		return hash( 'sha256', $normalised );
	}

	/**
	 * Get all stored section records.
	 *
	 * @return array Section name => record.
	 */
	public function get_section_records() {
		$records = get_option( self::SECTION_HASH_OPTION, array() );

		return is_array( $records ) ? $records : array();
	}

	/**
	 * Get the stored record for one section.
	 *
	 * @param string $section Section name (without the WTSA prefix).
	 * @param array  $opts    Optional. 'path' => absolute directory.
	 * @return array|null Record, or null when no hash was ever stored.
	 */
	public function get_section_record( $section, $opts = array() ) {
		$records = $this->get_section_records();
		$key     = $this->record_key( $section, $this->resolve_file( $opts ) );

		return isset( $records[ $key ] ) && is_array( $records[ $key ] )
			? $records[ $key ]
			: null;
	}

	/**
	 * Store the hash of a block we just wrote.
	 *
	 * @param string $section Section name.
	 * @param string $block   Exact block written to the file.
	 * @param string $file    Absolute file path (default root).
	 * @return void
	 */
	private function store_section_record( $section, $block, $file = '' ) {
		$file    = '' !== $file ? $file : $this->htaccess_path;
		$records = $this->get_section_records();

		$records[ $this->record_key( $section, $file ) ] = array(
			'hash'       => self::hash_block( $block ),
			'bytes'      => strlen( $block ),
			'file'       => $file,
			'section'    => $section,
			'written_at' => current_time( 'mysql' ),
			'version'    => defined( 'WTSA_VERSION' ) ? WTSA_VERSION : '',
		);

		update_option( self::SECTION_HASH_OPTION, $records, false );
	}

	/**
	 * Drop the stored record for a section.
	 *
	 * @param string $section Section name.
	 * @param string $file    Absolute file path (default root).
	 * @return void
	 */
	private function forget_section_record( $section, $file = '' ) {
		$file    = '' !== $file ? $file : $this->htaccess_path;
		$records = $this->get_section_records();
		$key     = $this->record_key( $section, $file );

		if ( ! array_key_exists( $key, $records ) ) {
			return;
		}

		unset( $records[ $key ] );

		if ( empty( $records ) ) {
			delete_option( self::SECTION_HASH_OPTION );
			return;
		}

		update_option( self::SECTION_HASH_OPTION, $records, false );
	}

	/**
	 * Put a section record back to a previous value (used on rollback).
	 *
	 * @param string     $section  Section name.
	 * @param array|null $previous Record captured before the write, or null.
	 * @param string     $file     Absolute file path (default root).
	 * @return void
	 */
	private function restore_section_record( $section, $previous, $file = '' ) {
		$file = '' !== $file ? $file : $this->htaccess_path;

		if ( null === $previous ) {
			$this->forget_section_record( $section, $file );
			return;
		}

		$records = $this->get_section_records();

		$records[ $this->record_key( $section, $file ) ] = $previous;

		update_option( self::SECTION_HASH_OPTION, $records, false );
	}

	/**
	 * Extract the current on-disk block for a section.
	 *
	 * @param string $section Section name.
	 * @param array  $opts    Optional. 'path' => absolute directory.
	 * @return string|null The block including its marker lines, or null when
	 *                     the section is not present.
	 */
	public function get_section_block( $section, $opts = array() ) {
		$content = $this->get_content( $opts );

		if ( is_wp_error( $content ) ) {
			return null;
		}

		$marker = self::MARKER_PREFIX . ' ' . $section;

		if ( ! preg_match( $this->get_section_pattern( $marker ), $content, $matches ) ) {
			return null;
		}

		return $matches[0];
	}

	/**
	 * Compare the on-disk section against the hash we stored when writing it.
	 *
	 * This is what lets revert distinguish "our section, untouched" from "our
	 * section, since edited by the user or another plugin".
	 *
	 * @param string $section Section name.
	 * @param array  $opts    Optional. 'path' => absolute directory.
	 * @return array {
	 *     @type string $state    'absent', 'unchanged', 'modified' or 'unknown'.
	 *     @type string $section  The section name.
	 *     @type string $marker   The BEGIN marker line for the section.
	 *     @type string $file     Absolute path of the .htaccess file.
	 *     @type string $stored   Stored hash ('' when none).
	 *     @type string $current  Hash of the block currently on disk ('' when absent).
	 * }
	 */
	public function inspect_section( $section, $opts = array() ) {
		$marker = self::MARKER_PREFIX . ' ' . $section;
		$record = $this->get_section_record( $section, $opts );
		$stored = ( $record && ! empty( $record['hash'] ) ) ? (string) $record['hash'] : '';

		$result = array(
			'state'   => 'absent',
			'section' => $section,
			'marker'  => '# BEGIN ' . $marker,
			'file'    => $this->resolve_file( $opts ),
			'stored'  => $stored,
			'current' => '',
		);

		$block = $this->get_section_block( $section, $opts );

		if ( null === $block ) {
			return $result;
		}

		$result['current'] = self::hash_block( $block );

		if ( '' === $stored ) {
			// Written by a plugin version from before hashes were recorded, or
			// the bookkeeping option was wiped. We cannot prove anything about
			// it either way.
			$result['state'] = 'unknown';
			return $result;
		}

		$result['state'] = hash_equals( $stored, $result['current'] ) ? 'unchanged' : 'modified';

		return $result;
	}

	/**
	 * Whether a WTSA section is present in a .htaccess file.
	 *
	 * Marker-based: the exact "# BEGIN WTSA <Section>" line must exist. A
	 * mention of the rule in a comment elsewhere does not count.
	 *
	 * @since 3.3.0
	 *
	 * @param string $section Section name (without the WTSA prefix).
	 * @param array  $opts    Optional. 'path' => absolute directory.
	 * @return bool
	 */
	public function has_section( $section, $opts = array() ) {
		$content = $this->get_content( $opts );

		if ( is_wp_error( $content ) ) {
			return false;
		}

		return $this->section_exists( $content, self::MARKER_PREFIX . ' ' . $section );
	}

	/**
	 * Sections skipped by the last remove_all_wtsa_rules() call.
	 *
	 * @return array List of section names left in place because they had been
	 *               edited since we wrote them.
	 */
	public function get_last_skipped_sections() {
		return $this->last_skipped_sections;
	}

	/**
	 * Check whether an exact WTSA section marker exists in content.
	 *
	 * Requires the marker line to end immediately after the section name so
	 * that e.g. "WTSA Security Headers" never matches inside
	 * "WTSA Security Headers - HSTS".
	 *
	 * @param string $content .htaccess content.
	 * @param string $marker  Full marker name (including prefix).
	 * @return bool
	 */
	private function section_exists( $content, $marker ) {
		$quoted = preg_quote( $marker, '/' );
		return (bool) preg_match( '/^# BEGIN ' . $quoted . '[ \t]*(?=\r?\n|$)/m', $content );
	}

	/**
	 * Build the removal/replace regex for an exact WTSA section marker.
	 *
	 * Both the BEGIN and END lines are anchored with an end-of-line
	 * lookahead so marker names that are prefixes of other marker names can
	 * never match the wrong section.
	 *
	 * @param string $marker Full marker name (including prefix).
	 * @return string Regex pattern.
	 */
	private function get_section_pattern( $marker ) {
		$quoted = preg_quote( $marker, '/' );
		return '/^# BEGIN ' . $quoted . '[ \t]*\r?\n.*?^# END ' . $quoted . '[ \t]*(?=\r?\n|$)(?:\r?\n)?/ms';
	}

	/**
	 * Restore a backup file over .htaccess without side effects.
	 *
	 * Unlike restore_backup(), this does not create another backup or run a
	 * site test — it is used for immediate rollback after a failed change.
	 *
	 * @param string $backup_file Backup filename.
	 * @return bool True on success.
	 */
	private function restore_backup_file_only( $backup_file ) {
		$backup_path = $this->get_backup_dir() . '/' . $backup_file;
		$meta        = $this->get_backup_meta( $backup_file );
		$target      = $this->get_backup_target( $backup_file );

		// The target did not exist before the change: rolling back means
		// removing the file we created, not leaving an empty one behind.
		if ( $meta && ! empty( $meta['missing'] ) ) {
			return ! file_exists( $target ) || wp_delete_file( $target ) || ! file_exists( $target );
		}

		if ( ! file_exists( $backup_path ) ) {
			return false;
		}

		$content = file_get_contents( $backup_path );
		if ( false === $content ) {
			return false;
		}

		return ! is_wp_error( $this->write_file_atomic( $target, $content ) );
	}

	/**
	 * Roll back to the pre-change backup, but only over our own write.
	 *
	 * Restoring a whole-file snapshot is only safe while the file still holds
	 * exactly what this request wrote. If anything else changed it in the
	 * seconds since (another plugin, a cache flush rewriting its block),
	 * the snapshot would erase that change, so the rollback is skipped.
	 *
	 * @param string $backup_file Backup filename.
	 * @param string $file        Target file.
	 * @param string $written     Content this request wrote.
	 * @return bool Whether the rollback ran.
	 */
	private function rollback_if_unchanged( $backup_file, $file, $written ) {
		$current = $this->read_or_empty( $file );

		if ( is_wp_error( $current ) || $current !== $written ) {
			return false;
		}

		return $this->restore_backup_file_only( $backup_file );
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

		if ( preg_match( $end_wp_pattern, $content, $matches, PREG_OFFSET_CAPTURE ) ) {
			// Found WordPress block - insert after it, separated by exactly
			// one blank line (join_parts() also absorbs the blank lines the
			// \s* above swallowed, so repeated add/remove cannot pile them up).
			$insert_pos = $matches[0][1] + strlen( $matches[0][0] );
			$after      = substr( $content, $insert_pos );
			$block      = '' === trim( $after ) ? $new_block : self::join_parts( $new_block, $after, 2 );
			$content    = self::join_parts( substr( $content, 0, $insert_pos ), $block, 2 );
		} else {
			// No WordPress block found - append at the end.
			$content = self::join_parts( $content, $new_block, 2 );
		}

		return $content;
	}

	/**
	 * Join two pieces of a file with a bounded run of line breaks.
	 *
	 * The run where they meet becomes at least $min_breaks and at most two
	 * line breaks (one blank line). Only that junction is touched; blank
	 * lines elsewhere in the file (other plugins' sections) stay as they are.
	 *
	 * @since 3.3.0
	 *
	 * @param string $before     Content before the junction.
	 * @param string $after      Content after the junction.
	 * @param int    $min_breaks 1 = keep pieces on adjacent lines when they
	 *                           were; 2 = always one blank line between.
	 * @return string
	 */
	private static function join_parts( $before, $after, $min_breaks = 1 ) {
		if ( '' === trim( $before ) ) {
			return ltrim( $after, "\r\n" );
		}

		if ( '' === trim( $after ) ) {
			return rtrim( $before, "\r\n" ) . "\n";
		}

		preg_match( '/(?:\r?\n)*$/', $before, $tail );
		preg_match( '/^(?:\r?\n)*/', $after, $head );

		$breaks = substr_count( $tail[0] . $head[0], "\n" );
		$breaks = max( (int) $min_breaks, min( 2, $breaks ) );

		return rtrim( $before, "\r\n" ) . str_repeat( "\n", $breaks ) . ltrim( $after, "\r\n" );
	}

	/**
	 * Cut the first match of a pattern out of a file's content.
	 *
	 * @since 3.3.0
	 *
	 * @param string $content File content.
	 * @param string $pattern Regex matching the whole block.
	 * @return string|null|false New content; false when there is no match;
	 *                           null when PCRE bailed out.
	 */
	private static function cut_block( $content, $pattern ) {
		$found = preg_match( $pattern, $content, $match, PREG_OFFSET_CAPTURE );

		if ( false === $found ) {
			return null;
		}

		if ( 0 === $found ) {
			return false;
		}

		$start = $match[0][1];
		$end   = $start + strlen( $match[0][0] );

		return self::join_parts( substr( $content, 0, $start ), substr( $content, $end ), 1 );
	}

	/**
	 * Whether a removal may write the file, and how.
	 *
	 * Removal is allowed in two situations: the normal one (check_support()
	 * passes) and a server that no longer reads .htaccess at all (the site
	 * moved to nginx). In the second case our block does nothing any more,
	 * so the change cannot break the site and there is no health check to
	 * run - it is deleted when the file can be written ('inert_write'), and
	 * left in place with success when it cannot ('inert'). A multisite
	 * permission problem is always an error.
	 *
	 * @since 3.3.0
	 *
	 * @param array  $args Operation args ('path').
	 * @param string $file Target file.
	 * @return string|WP_Error 'apache', 'inert_write', 'inert' or WP_Error.
	 */
	private function removal_mode( $args, $file ) {
		$support = $this->check_support( $args );

		if ( $support['supported'] ) {
			return 'apache';
		}

		$may_change = ! class_exists( 'WTSA_Core' ) || ! method_exists( 'WTSA_Core', 'can_change_server_files' ) || WTSA_Core::can_change_server_files();

		if ( $this->is_apache() || ! $may_change ) {
			return new WP_Error( 'not_supported', $support['reason'] );
		}

		$dir      = dirname( $file );
		$writable = is_dir( $dir ) && wp_is_writable( $dir ) && ( ! file_exists( $file ) || wp_is_writable( $file ) );

		return $writable ? 'inert_write' : 'inert';
	}

	/**
	 * Remove a pre-3.3 block that used markers of its own.
	 *
	 * Before 3.3, block_install_php and disable_directory_listing wrote their
	 * blocks directly with markers like "# WTSA Block install.php" ...
	 * "# End WTSA Block install.php", which do not match this class's
	 * "# BEGIN WTSA X" sections. This removes exactly that block and nothing
	 * else, the same way remove_rules() removes a section: file backup first,
	 * atomic write, health check against the status before the change (with
	 * rollback over our own write only), and 'absent' when the block is not
	 * there - never a whole-file restore.
	 *
	 * @since 3.3.0
	 *
	 * @param string $begin Exact begin marker line (without line break).
	 * @param string $end   Exact end marker line (without line break).
	 * @param array  $opts  Optional. 'path' => absolute directory (default
	 *                      the WordPress root).
	 * @return true|string|WP_Error True when removed, 'absent' when not there,
	 *                              'inert' when left on a server that does
	 *                              not read .htaccess, or WP_Error.
	 */
	public function remove_legacy_block( $begin, $end, $opts = array() ) {
		$opts = is_array( $opts ) ? $opts : array();
		$file = $this->resolve_file( $opts );

		if ( ! is_file( $file ) ) {
			return 'absent';
		}

		$content = $this->read_or_empty( $file );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		$pattern = '/^' . preg_quote( $begin, '/' ) . '[ \t]*\r?\n.*?^' . preg_quote( $end, '/' ) . '[ \t]*(?:\r?\n|$)/ms';
		$updated = self::cut_block( $content, $pattern );

		if ( false === $updated ) {
			return 'absent';
		}

		if ( null === $updated ) {
			return new WP_Error(
				'remove_failed',
				sprintf(
					/* translators: %s: marker line */
					__( 'The old rules could not be removed safely, so the file was left untouched. Delete the lines from "%s" to its end marker by hand.', 'technical-site-auditor' ),
					$begin
				)
			);
		}

		$mode = $this->removal_mode( $opts, $file );
		if ( is_wp_error( $mode ) || 'inert' === $mode ) {
			return $mode;
		}

		$before = 'apache' === $mode ? $this->probe_status() : null;

		$backup = $this->create_backup( __( 'Before removing a pre-3.3 WTSA block', 'technical-site-auditor' ), $opts );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		$result = $this->write_file_atomic( $file, $updated );
		if ( is_wp_error( $result ) ) {
			return new WP_Error( 'write_failed', __( 'Could not write to .htaccess file.', 'technical-site-auditor' ) );
		}

		if ( 'apache' === $mode ) {
			$test = $this->test_site( $before );
			if ( is_wp_error( $test ) ) {
				$this->rollback_if_unchanged( $backup, $file, $updated );

				return $test;
			}
		}

		return true;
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
		$block .= '# Added by Technical Site Auditor on ' . current_time( 'Y-m-d H:i:s' ) . "\n";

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
	 * The block is compared against the hash recorded when it was written:
	 *
	 * | On-disk state                            | Result                        |
	 * |------------------------------------------|-------------------------------|
	 * | Section not present                      | 'absent' (nothing to do)      |
	 * | Present, hash matches                    | true (removed silently)       |
	 * | Present, no hash recorded (legacy write) | 'unhashed' (removed, flagged) |
	 * | Present, hash differs                    | WP_Error 'section_modified'   |
	 * | Present, hash differs, 'force' => true   | 'forced' (removed anyway)     |
	 *
	 * The point of the WP_Error case is that a user (or another plugin) may
	 * have edited inside our markers. Silently deleting that edit is worse
	 * than leaving the block in place and saying exactly which section needs
	 * a human look.
	 *
	 * A missing marker is decided FIRST, before the support check: there is
	 * nothing to remove, so the call succeeds with 'absent' even on a server
	 * that can no longer write the file (moved to nginx, read-only file), and
	 * it never falls back to restoring a whole-file snapshot.
	 *
	 * On a server that does not read .htaccess at all (moved to nginx) the
	 * block is inert: it is removed without a health check when the file can
	 * be written, and left with the success result 'inert' when it cannot
	 * (or when it was edited and 'force' is not set) - see removal_mode().
	 *
	 * @param string $section Section name to remove.
	 * @param array  $args    Optional. 'force' => bool to remove an edited
	 *                        section anyway; 'path' => absolute directory
	 *                        (default the WordPress root).
	 * @return true|string|WP_Error True, or one of 'absent'/'unhashed'/'forced'/
	 *                              'inert' (all successes), or WP_Error.
	 */
	public function remove_rules( $section, $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'force' => false,
				'path'  => '',
			)
		);
		$file = $this->resolve_file( $args );

		$inspection = $this->inspect_section( $section, $args );

		// Kept so a failed removal can put the bookkeeping back untouched.
		$previous_record = $this->get_section_record( $section, $args );

		if ( 'absent' === $inspection['state'] ) {
			// Nothing of ours in the file. Drop any stale bookkeeping and
			// report success - the desired end state already holds.
			$this->forget_section_record( $section, $file );
			return 'absent';
		}

		// Check support (a server that ignores .htaccess is not an error).
		$mode = $this->removal_mode( $args, $file );
		if ( is_wp_error( $mode ) || 'inert' === $mode ) {
			return $mode;
		}

		if ( 'modified' === $inspection['state'] && ! $args['force'] ) {
			if ( 'inert_write' === $mode ) {
				// Someone's edit inside our markers, on a server that does
				// not read the file: leave it, it has no effect.
				return 'inert';
			}

			return new WP_Error(
				'section_modified',
				sprintf(
					/* translators: 1: .htaccess marker line, 2: absolute file path */
					__( 'The "%1$s" section in %2$s no longer matches what this plugin wrote — it has been edited since, by you or by another plugin. It was left untouched so your edit is not lost. Review that section and delete it by hand if you still want the rules gone.', 'technical-site-auditor' ),
					$inspection['marker'],
					$inspection['file']
				),
				$inspection
			);
		}

		$before = 'apache' === $mode ? $this->probe_status() : null;

		// Create backup.
		$backup = $this->create_backup(
			sprintf(
				/* translators: %s: section name */
				__( 'Before removing %s', 'technical-site-auditor' ),
				$section
			),
			$args
		);

		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Get current content.
		$content = $this->get_content( $args );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		// Remove section (exact marker match), collapsing the blank lines
		// around it so repeated add/remove does not accumulate them.
		$marker  = self::MARKER_PREFIX . ' ' . $section;
		$content = self::cut_block( $content, $this->get_section_pattern( $marker ) );

		if ( false === $content ) {
			// Gone between the inspection and now - the end state holds.
			$this->forget_section_record( $section, $file );
			return 'absent';
		}

		if ( null === $content ) {
			// PCRE bailed out (backtrack limit on a huge file). Writing null
			// would truncate the whole .htaccess.
			return new WP_Error(
				'remove_failed',
				sprintf(
					/* translators: %s: .htaccess marker line */
					__( 'The rules could not be removed safely, so the file was left untouched. Delete the "%s" section manually.', 'technical-site-auditor' ),
					'# BEGIN ' . $marker
				)
			);
		}

		// A sub-directory .htaccess (wp-admin/, wp-content/, uploads/) that
		// held nothing but our block was created by add_rules(): removing the
		// block removes the file, instead of leaving an empty one behind (an
		// apply that failed its verification rolls back through here).
		if ( '' === trim( $content ) && ! $this->is_root_file( $file ) && file_exists( $file ) ) {
			wp_delete_file( $file );

			if ( ! file_exists( $file ) ) {
				$this->forget_section_record( $section, $file );

				return 'unknown' === $inspection['state'] ? 'unhashed' : true;
			}
		}

		// Write new content atomically.
		$result = $this->write_file_atomic( $file, $content );
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'write_failed',
				__( 'Could not write to .htaccess file.', 'technical-site-auditor' )
			);
		}

		$this->forget_section_record( $section, $file );

		// Test site. 'unverified' (blocked loopback) is not treated as failure.
		// Skipped where the server does not read .htaccess.
		$test = 'apache' === $mode ? $this->test_site( $before ) : true;
		if ( is_wp_error( $test ) ) {
			// Put our own block back (only over our own write) and the
			// bookkeeping with it - the block is on disk again, so its hash
			// must be too.
			if ( $this->rollback_if_unchanged( $backup, $file, $content ) ) {
				$this->restore_section_record( $section, $previous_record, $file );
			}

			return $test;
		}

		if ( 'modified' === $inspection['state'] ) {
			return 'forced';
		}

		return 'unknown' === $inspection['state'] ? 'unhashed' : true;
	}

	/**
	 * Get all WTSA sections in .htaccess.
	 *
	 * @param array $opts Optional. 'path' => absolute directory.
	 * @return array List of section names.
	 */
	public function get_wtsa_sections( $opts = array() ) {
		$content = $this->get_content( $opts );
		if ( is_wp_error( $content ) ) {
			return array();
		}

		$sections = array();
		$pattern  = '/^# BEGIN ' . preg_quote( self::MARKER_PREFIX, '/' ) . ' ([^\r\n]+?)[ \t]*$/m';

		if ( preg_match_all( $pattern, $content, $matches ) ) {
			$sections = $matches[1];
		}

		return $sections;
	}

	/**
	 * Directories of every .htaccess this plugin has a section record for.
	 *
	 * Always includes the WordPress root.
	 *
	 * @since 3.3.0
	 *
	 * @return string[] Absolute directories.
	 */
	public function get_known_dirs() {
		$dirs = array( dirname( $this->htaccess_path ) );

		foreach ( $this->get_section_records() as $record ) {
			if ( is_array( $record ) && ! empty( $record['file'] ) && is_string( $record['file'] ) ) {
				$dirs[] = dirname( wp_normalize_path( $record['file'] ) );
			}
		}

		return array_values( array_unique( array_map( 'wp_normalize_path', $dirs ) ) );
	}

	/**
	 * Remove all WTSA rules from .htaccess.
	 *
	 * Sections that have been edited since we wrote them are left in place -
	 * see remove_rules() for the reasoning. Their names are available from
	 * get_last_skipped_sections() so the caller can list them for the user.
	 *
	 * Without 'path' every file the plugin has written a section to is
	 * processed (the root plus any sub-directory recorded in
	 * SECTION_HASH_OPTION) - that is what uninstall.php relies on. With
	 * 'path' only that directory's .htaccess is touched.
	 *
	 * @param array $args Optional. 'force' => bool to remove edited sections
	 *                    too; 'path' => absolute directory.
	 * @return true|WP_Error True, or the first error encountered.
	 */
	public function remove_all_wtsa_rules( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'force' => false,
				'path'  => '',
			)
		);

		$this->last_skipped_sections = array();

		$dirs  = '' !== $args['path'] ? array( $args['path'] ) : $this->get_known_dirs();
		$error = null;

		foreach ( $dirs as $dir ) {
			$skipped = $this->last_skipped_sections;
			$result  = $this->remove_all_in_file( array_merge( $args, array( 'path' => $dir ) ) );

			$this->last_skipped_sections = array_merge( $skipped, $this->last_skipped_sections );

			if ( is_wp_error( $result ) && null === $error ) {
				$error = $result;
			}
		}

		return null === $error ? true : $error;
	}

	/**
	 * remove_all_wtsa_rules() for one file.
	 *
	 * @param array $args 'force' and 'path'.
	 * @return true|WP_Error
	 */
	private function remove_all_in_file( $args ) {
		$this->last_skipped_sections = array();

		$file     = $this->resolve_file( $args );
		$sections = $this->get_wtsa_sections( $args );

		if ( empty( $sections ) ) {
			return true;
		}

		// Decide per section before touching the file.
		$removable = array();
		$records   = array();

		foreach ( $sections as $section ) {
			$inspection = $this->inspect_section( $section, $args );

			if ( 'modified' === $inspection['state'] && ! $args['force'] ) {
				$this->last_skipped_sections[] = $section;
				continue;
			}

			$removable[]         = $section;
			$records[ $section ] = $this->get_section_record( $section, $args );
		}

		if ( empty( $removable ) ) {
			// Everything left is user-edited; nothing to do here.
			return true;
		}

		$mode = $this->removal_mode( $args, $file );
		if ( is_wp_error( $mode ) ) {
			return $mode;
		}

		if ( 'inert' === $mode ) {
			// The server does not read this file and it cannot be written:
			// the blocks do nothing, so there is nothing to fail on.
			return true;
		}

		$before = 'apache' === $mode ? $this->probe_status() : null;

		// Create backup.
		$backup = $this->create_backup( __( 'Before removing all WTSA rules', 'technical-site-auditor' ), $args );
		if ( is_wp_error( $backup ) ) {
			return $backup;
		}

		// Get content and remove the removable WTSA sections.
		$content = $this->get_content( $args );
		if ( is_wp_error( $content ) ) {
			return $content;
		}

		foreach ( $removable as $section ) {
			$marker  = self::MARKER_PREFIX . ' ' . $section;
			$updated = self::cut_block( $content, $this->get_section_pattern( $marker ) );

			// A PCRE bail-out returns null (no match: false); keep the
			// previous content rather than blanking the file.
			if ( is_string( $updated ) ) {
				$content = $updated;
			}
		}

		// Write atomically.
		$result = $this->write_file_atomic( $file, $content );
		if ( is_wp_error( $result ) ) {
			return new WP_Error(
				'write_failed',
				__( 'Could not write to .htaccess file.', 'technical-site-auditor' )
			);
		}

		foreach ( $removable as $section ) {
			$this->forget_section_record( $section, $file );
		}

		// Test. 'unverified' (blocked loopback) is not treated as failure.
		$test = 'apache' === $mode ? $this->test_site( $before ) : true;
		if ( is_wp_error( $test ) ) {
			if ( $this->rollback_if_unchanged( $backup, $file, $content ) ) {
				foreach ( $removable as $section ) {
					$this->restore_section_record( $section, $records[ $section ], $file );
				}
			}

			return $test;
		}

		return true;
	}

	/**
	 * Decide how a header fix should be delivered on this site.
	 *
	 * PHP (`send_headers`) is the default because it behaves identically on
	 * Apache, nginx, IIS, Caddy and every managed host - .htaccess only works
	 * on Apache/LiteSpeed and silently does nothing everywhere else.
	 *
	 * .htaccess remains available as an opt-in optimisation (it sends the
	 * header on static assets and error responses too, which PHP cannot):
	 *
	 *   add_filter( 'wtsa_header_fix_method', function ( $method, $fix ) {
	 *       return 'add_hsts_header' === $fix ? 'htaccess' : $method;
	 *   }, 10, 2 );
	 *
	 * An existing WTSA .htaccess section always wins, so a site that already
	 * has the .htaccess variant applied keeps using it and can never end up
	 * sending the same header twice.
	 *
	 * @param string $fix_slug Fixer action slug.
	 * @param string $section  WTSA section name used by the .htaccess variant.
	 * @param string $explicit Optional. 'php' or 'htaccess' to force a method.
	 * @return string 'php' or 'htaccess'.
	 */
	public function header_method( $fix_slug, $section = '', $explicit = '' ) {
		// An .htaccess block we previously wrote is only meaningful on a server
		// that reads .htaccess. After a migration to nginx the block is inert,
		// so it must not pin us to a method that does nothing.
		if ( '' !== $section && $this->is_apache() ) {
			$inspection = $this->inspect_section( $section );

			if ( 'absent' !== $inspection['state'] ) {
				return 'htaccess';
			}
		}

		$method = 'php';

		if ( in_array( $explicit, array( 'php', 'htaccess' ), true ) ) {
			$method = $explicit;
		}

		/**
		 * Filter the delivery method for a header fix.
		 *
		 * @since 3.2.0
		 *
		 * @param string $method   'php' (default) or 'htaccess'.
		 * @param string $fix_slug Fixer action slug.
		 */
		$method = apply_filters( 'wtsa_header_fix_method', $method, $fix_slug );

		if ( 'htaccess' !== $method ) {
			return 'php';
		}

		// Opt-in to .htaccess only holds if .htaccess can actually work here.
		$support = $this->check_support();

		if ( ! $support['supported'] ) {
			return 'php';
		}

		if ( false === $this->is_module_loaded( 'mod_headers' ) ) {
			return 'php';
		}

		return 'htaccess';
	}

	/**
	 * Server-config snippets for things that cannot be done from PHP.
	 *
	 * File-access rules (denying PHP under uploads, turning off directory
	 * listing, hiding debug.log) are decided by the web server before any PHP
	 * runs, so on nginx/IIS they have to go into the server configuration.
	 * Fixers include the relevant snippet in their message instead of leaving
	 * the user with "not supported".
	 *
	 * nginx picks the FIRST matching regex location, so every `location ~`
	 * snippet must be placed BEFORE the PHP location block
	 * (`location ~ \.php$ { ... }`), or PHP files are handed to PHP-FPM
	 * before the deny rule is ever considered. The snippets carry that note
	 * as a comment so it travels with the copied text.
	 *
	 * @param string $key One of: uploads_php, directory_listing, install_php,
	 *                    debug_log, gzip, browser_caching.
	 * @return string Snippet, or '' for an unknown key.
	 */
	public static function nginx_snippet( $key ) {
		$order_note = '# Place this location block BEFORE the PHP location block (location ~ \.php$).' . "\n";

		$snippets = array(
			'uploads_php'       => $order_note . 'location ~* /wp-content/uploads/.*\.ph(p[0-9]?|tml|ps|t|ar)(\.|$) { deny all; }',
			'directory_listing' => 'autoindex off;',
			// Covers setup-config.php too (the same block_install_php rule).
			'install_php'       => $order_note . 'location ~* ^/wp-admin/(install|setup-config)\.php$ { deny all; }',
			'debug_log'         => $order_note . 'location ~* /wp-content/debug\.log$ { deny all; }',
			'gzip'              => "gzip on;\ngzip_vary on;\ngzip_min_length 256;\ngzip_types text/plain text/css text/xml text/javascript application/javascript application/json application/xml application/rss+xml image/svg+xml font/woff font/woff2;",
			'browser_caching'   => $order_note . "location ~* \\.(css|js|jpg|jpeg|png|gif|webp|svg|ico|woff|woff2|ttf|otf|eot)$ {\n    expires 1y;\n    add_header Cache-Control \"public, max-age=31536000\";\n}",
		);

		return isset( $snippets[ $key ] ) ? $snippets[ $key ] : '';
	}
}
