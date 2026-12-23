<?php
/**
 * Debug Logger
 *
 * Opt-in debug logging for troubleshooting.
 * Logs are stored securely and automatically cleaned up.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Logger class.
 *
 * Debug logger for WTSA.
 * Logs only if debug_logging is enabled in settings.
 * Stores logs securely in wp-content/uploads/tsa-logs/
 */
class WTSA_Logger {

	/**
	 * Log directory path.
	 *
	 * @var string
	 */
	private $log_dir;

	/**
	 * Log file path.
	 *
	 * @var string
	 */
	private $log_file;

	/**
	 * Whether logging is enabled.
	 *
	 * @var bool
	 */
	private $enabled;

	/**
	 * Max log file size in bytes.
	 *
	 * @var int
	 */
	private $max_size;

	/**
	 * Number of days to retain logs.
	 *
	 * @var int
	 */
	private $retention_days;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$settings = get_option( 'wtsa_settings', array() );

		$this->enabled        = ! empty( $settings['debug_logging'] );
		$this->max_size       = ( isset( $settings['debug_log_max_size'] ) ? absint( $settings['debug_log_max_size'] ) : 5 ) * 1024 * 1024;
		$this->retention_days = isset( $settings['debug_log_days'] ) ? absint( $settings['debug_log_days'] ) : 7;

		$upload_dir     = wp_upload_dir();
		$this->log_dir  = $upload_dir['basedir'] . '/tsa-logs';
		$this->log_file = $this->log_dir . '/tsa-debug-' . $this->get_log_suffix() . '.log';
	}

	/**
	 * Get the random, unguessable log filename suffix.
	 *
	 * Stored in an option so the filename stays stable but cannot be derived
	 * by an outside visitor (defense in depth for servers - e.g. nginx - that
	 * ignore the .htaccess protection on the log directory).
	 *
	 * @return string Suffix.
	 */
	private function get_log_suffix() {
		$suffix = get_option( 'wtsa_log_suffix', '' );

		if ( is_string( $suffix ) && '' !== $suffix ) {
			return sanitize_file_name( $suffix );
		}

		$suffix = strtolower( wp_generate_password( 16, false ) );
		add_option( 'wtsa_log_suffix', $suffix, '', false );

		return $suffix;
	}

	/**
	 * Write to the log.
	 *
	 * @param string $message Message to log.
	 * @param string $level   Log level: 'info', 'warning', 'error', 'debug'.
	 * @param array  $context Extra data to include.
	 * @return void
	 */
	public function log( $message, $level = 'info', $context = array() ) {
		if ( ! $this->enabled ) {
			return;
		}

		$this->ensure_log_dir();
		$this->maybe_rotate();

		$timestamp = current_time( 'Y-m-d H:i:s' );
		$level     = strtoupper( $level );

		// Format context if present.
		$context_str = '';
		if ( ! empty( $context ) ) {
			// Sanitize context - remove sensitive data.
			$context     = $this->sanitize_context( $context );
			$context_str = ' | ' . wp_json_encode( $context, JSON_UNESCAPED_UNICODE );
		}

		$entry = sprintf(
			"[%s] [%s] %s%s\n",
			$timestamp,
			$level,
			$message,
			$context_str
		);

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		file_put_contents( $this->log_file, $entry, FILE_APPEND | LOCK_EX );
	}

	/**
	 * Log info message.
	 *
	 * @param string $message Message to log.
	 * @param array  $context Extra data to include.
	 * @return void
	 */
	public function info( $message, $context = array() ) {
		$this->log( $message, 'info', $context );
	}

	/**
	 * Log warning message.
	 *
	 * @param string $message Message to log.
	 * @param array  $context Extra data to include.
	 * @return void
	 */
	public function warning( $message, $context = array() ) {
		$this->log( $message, 'warning', $context );
	}

	/**
	 * Log error message.
	 *
	 * @param string $message Message to log.
	 * @param array  $context Extra data to include.
	 * @return void
	 */
	public function error( $message, $context = array() ) {
		$this->log( $message, 'error', $context );
	}

	/**
	 * Log debug message (extra verbose, only in development mode).
	 *
	 * @param string $message Message to log.
	 * @param array  $context Extra data to include.
	 * @return void
	 */
	public function debug( $message, $context = array() ) {
		// Debug is only logged if WP_DEBUG is also enabled.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$this->log( $message, 'debug', $context );
		}
	}

	/**
	 * Ensure log directory exists and is protected.
	 *
	 * @return void
	 */
	private function ensure_log_dir() {
		if ( ! is_dir( $this->log_dir ) ) {
			wp_mkdir_p( $this->log_dir );
		}

		if ( ! is_dir( $this->log_dir ) ) {
			return;
		}

		// .htaccess with dual syntax (Apache 2.4 mod_authz_core + Apache 2.2).
		// Existing legacy single-syntax files are upgraded in place.
		// Note for nginx users: nginx ignores .htaccess - deny this directory
		// in the server config. As server-side mitigation the log filename
		// carries a random suffix (stored in the wtsa_log_suffix option) so it
		// cannot be guessed from outside.
		$htaccess_content  = "<IfModule mod_authz_core.c>\n";
		$htaccess_content .= "Require all denied\n";
		$htaccess_content .= "</IfModule>\n";
		$htaccess_content .= "<IfModule !mod_authz_core.c>\n";
		$htaccess_content .= "Order deny,allow\n";
		$htaccess_content .= "Deny from all\n";
		$htaccess_content .= "</IfModule>\n";

		$htaccess = $this->log_dir . '/.htaccess';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
		if ( ! file_exists( $htaccess ) || false === strpos( (string) file_get_contents( $htaccess ), 'mod_authz_core' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $htaccess, $htaccess_content );
		}

		// Create index.php for extra security.
		$index = $this->log_dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}

		// web.config for IIS.
		$web_config = $this->log_dir . '/web.config';
		if ( ! file_exists( $web_config ) ) {
			$web_config_content  = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
			$web_config_content .= "<configuration>\n";
			$web_config_content .= "\t<system.webServer>\n";
			$web_config_content .= "\t\t<security>\n";
			$web_config_content .= "\t\t\t<authorization>\n";
			$web_config_content .= "\t\t\t\t<remove users=\"*\" roles=\"\" verbs=\"\" />\n";
			$web_config_content .= "\t\t\t\t<deny users=\"*\" />\n";
			$web_config_content .= "\t\t\t</authorization>\n";
			$web_config_content .= "\t\t</security>\n";
			$web_config_content .= "\t</system.webServer>\n";
			$web_config_content .= "</configuration>\n";
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $web_config, $web_config_content );
		}
	}

	/**
	 * Rotate log file if it's too large.
	 *
	 * @return void
	 */
	private function maybe_rotate() {
		if ( ! file_exists( $this->log_file ) ) {
			return;
		}

		$size = filesize( $this->log_file );

		if ( $size > $this->max_size ) {
			// Rename current file.
			$rotated = $this->log_file . '.' . time();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			rename( $this->log_file, $rotated );

			// Delete old rotated files.
			$this->cleanup_old_logs();
		}
	}

	/**
	 * Clean up old log files.
	 *
	 * @return void
	 */
	public function cleanup_old_logs() {
		if ( ! is_dir( $this->log_dir ) ) {
			return;
		}

		$files   = glob( $this->log_dir . '/tsa-debug-*.log*' );
		$max_age = $this->retention_days * DAY_IN_SECONDS;
		$now     = time();

		if ( $files ) {
			foreach ( $files as $file ) {
				if ( $now - filemtime( $file ) > $max_age ) {
					wp_delete_file( $file );
				}
			}
		}
	}

	/**
	 * Sanitize context data - remove sensitive information.
	 *
	 * @param array $context Context data.
	 * @return array Sanitized context.
	 */
	private function sanitize_context( $context ) {
		$sensitive_keys = array(
			'password',
			'pass',
			'pwd',
			'secret',
			'token',
			'api_key',
			'apikey',
			'credit_card',
			'card_number',
			'email',
			'phone',
			'license_key',
			'key',
		);

		foreach ( $context as $key => $value ) {
			// Check if key contains sensitive words.
			foreach ( $sensitive_keys as $sensitive ) {
				if ( stripos( $key, $sensitive ) !== false ) {
					$context[ $key ] = '[REDACTED]';
					continue 2;
				}
			}

			// Recursively sanitize arrays.
			if ( is_array( $value ) ) {
				$context[ $key ] = $this->sanitize_context( $value );
			}
		}

		return $context;
	}

	/**
	 * Get log file path (for admin display).
	 *
	 * @return string Log file path.
	 */
	public function get_log_path() {
		return $this->log_file;
	}

	/**
	 * Get recent log entries (for admin).
	 *
	 * @param int $lines Number of lines to retrieve.
	 * @return array Log entries.
	 */
	public function get_recent_entries( $lines = 100 ) {
		if ( ! file_exists( $this->log_file ) ) {
			return array();
		}

		// Read last X lines efficiently.
		$file = new SplFileObject( $this->log_file, 'r' );
		$file->seek( PHP_INT_MAX );
		$total = $file->key();

		$start   = max( 0, $total - $lines );
		$entries = array();

		$file->seek( $start );
		while ( ! $file->eof() ) {
			$line = trim( $file->fgets() );
			if ( $line ) {
				$entries[] = $line;
			}
		}

		return $entries;
	}

	/**
	 * Clear the entire log.
	 *
	 * @return void
	 */
	public function clear() {
		if ( file_exists( $this->log_file ) ) {
			// Try wp_delete_file first.
			wp_delete_file( $this->log_file );

			// If that didn't work, try unlink directly.
			if ( file_exists( $this->log_file ) ) {
				@unlink( $this->log_file ); // phpcs:ignore
			}
		}

		// Return true if file is gone or never existed.
		return ! file_exists( $this->log_file );
	}

	/**
	 * Check if logging is enabled.
	 *
	 * @return bool Whether logging is enabled.
	 */
	public function is_enabled() {
		return $this->enabled;
	}

	/**
	 * Get log file size in bytes.
	 *
	 * @return int File size or 0 if not exists.
	 */
	public function get_log_size() {
		if ( ! file_exists( $this->log_file ) ) {
			return 0;
		}

		return filesize( $this->log_file );
	}

	/**
	 * Get log file size formatted.
	 *
	 * @return string Formatted file size.
	 */
	public function get_log_size_formatted() {
		$size = $this->get_log_size();

		if ( $size === 0 ) {
			return '0 B';
		}

		return size_format( $size );
	}
}
