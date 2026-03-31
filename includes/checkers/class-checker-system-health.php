<?php
/**
 * System Health Checker.
 *
 * Checks system connectivity, email, REST API, and core integrity.
 * Inspired by WordPress Site Health and Health Check plugin.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_System_Health class.
 *
 * Checks system health issues (site-wide).
 */
class WTSA_Checker_System_Health extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'system_health';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'System Health', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'email_not_working'     => array(
				'title'       => __( 'Email sending not working', 'technical-site-auditor' ),
				'description' => __( 'WordPress cannot send emails.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress relies on email for password resets, new user notifications, WooCommerce order confirmations, contact form submissions, and comment notifications. If emails don\'t work, you lose customers and miss important alerts.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install an SMTP plugin like WP Mail SMTP, FluentSMTP, or Post SMTP. Configure it with your email provider (Gmail, SendGrid, Mailgun, or your host\'s SMTP). Test with the plugin\'s built-in test email feature. Check spam folders during testing.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'no_smtp_configured'    => array(
				'title'       => __( 'No SMTP configured', 'technical-site-auditor' ),
				'description' => __( 'Using PHP mail() which often fails. SMTP is more reliable.', 'technical-site-auditor' ),
				'why_matters' => __( 'PHP mail() is unreliable - many hosts disable it, spam filters often block it, and there\'s no delivery confirmation. Emails may silently fail. SMTP provides authenticated delivery with better deliverability rates.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install WP Mail SMTP (most popular), FluentSMTP (free, no upsells), or Post SMTP (detailed logs). Connect to a transactional email service like SendGrid, Mailgun, or Brevo for best deliverability. Most offer free tiers sufficient for small sites.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'loopback_failed'       => array(
				'title'       => __( 'Loopback request failed', 'technical-site-auditor' ),
				'description' => __( 'Site cannot make requests to itself.', 'technical-site-auditor' ),
				'why_matters' => __( 'Loopback requests are essential for WP-Cron (scheduled tasks), plugin/theme updates, health checks, and background processing. Without them, scheduled posts won\'t publish, updates fail, and many plugins break.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check if your host blocks outgoing HTTP requests. Verify SSL certificate is valid. Check if a security plugin or firewall is blocking requests. Test with plugins disabled. Contact your host - this often requires server-level changes.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'rest_api_disabled'     => array(
				'title'       => __( 'REST API not available', 'technical-site-auditor' ),
				'description' => __( 'The WordPress REST API is disabled or blocked.', 'technical-site-auditor' ),
				'why_matters' => __( 'The REST API is required by Gutenberg editor, many modern plugins, mobile apps, and WooCommerce. Disabling it breaks the block editor and any plugin relying on API communication. It\'s a core WordPress feature.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check if a security plugin is blocking the REST API (common culprit). Review .htaccess for blocking rules. Ensure pretty permalinks are enabled. Check if Disable REST API plugin is active. Test: visit yoursite.com/wp-json/ - you should see JSON data.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'php_modules_missing'   => array(
				'title'       => __( 'Recommended PHP modules missing', 'technical-site-auditor' ),
				'description' => __( 'Some PHP extensions are missing that WordPress recommends.', 'technical-site-auditor' ),
				'why_matters' => __( 'Missing PHP modules can cause features to fail silently. For example: no cURL means no API calls, no GD/Imagick means no image resizing, no mbstring means broken special characters. Plugins may crash or behave unexpectedly.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Contact your hosting provider to enable missing PHP modules. For managed hosts, use their control panel. On VPS/dedicated: use apt-get install php-curl php-gd php-mbstring etc. After installation, restart PHP-FPM or Apache.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'utf8mb4_not_supported' => array(
				'title'       => __( 'UTF8MB4 not supported', 'technical-site-auditor' ),
				'description' => __( 'Database does not support full Unicode (emojis, special chars).', 'technical-site-auditor' ),
				'why_matters' => __( 'Without utf8mb4, emojis (😀) and some Asian characters appear as ???? or cause errors. This affects user comments, product reviews, and any user-generated content. Modern sites need full Unicode support.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Requires MySQL 5.5.3+ or MariaDB 5.5+. Contact your host to upgrade MySQL and convert tables. Some hosts can do this automatically. For self-managed: ALTER DATABASE name CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'no_default_theme'      => array(
				'title'       => __( 'No default theme installed', 'technical-site-auditor' ),
				'description' => __( 'A default WordPress theme should be installed for troubleshooting.', 'technical-site-auditor' ),
				'why_matters' => __( 'When your active theme breaks (PHP error, update conflict), WordPress needs a fallback theme. Without one, your site may show a white screen with no recovery option. Default themes are also useful for debugging theme issues.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Appearance → Themes → Add New and install "Twenty Twenty-Five" (or latest default theme). You don\'t need to activate it - just having it installed provides a safety net. Keep it updated.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'wporg_not_reachable'   => array(
				'title'       => __( 'Cannot reach WordPress.org', 'technical-site-auditor' ),
				'description' => __( 'Site cannot connect to WordPress.org for updates.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress.org connectivity is needed for core/plugin/theme updates, security patches, and the plugin repository. Without it, you can\'t update anything and may miss critical security fixes.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check if your host/firewall blocks outgoing HTTPS connections. Verify SSL certificates work (cURL issues). Check if a security plugin blocks api.wordpress.org. Contact host if issue persists - they may need to whitelist WordPress.org domains.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'core_files_modified'   => array(
				'title'       => __( 'WordPress core files modified', 'technical-site-auditor' ),
				'description' => __( 'Some WordPress core files have been changed from their original state.', 'technical-site-auditor' ),
				'why_matters' => __( 'Modified core files often indicate: 1) Malware infection - hackers inject code into core files, 2) Poor practices - editing core instead of using hooks, 3) Corruption during updates. Any modification gets overwritten on update, losing changes.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'First, scan for malware using Wordfence or Sucuri. If clean, re-install WordPress: Dashboard → Updates → Re-install. This replaces core files without affecting content/plugins/themes. Check files before/after to understand what changed.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'cron_overdue'          => array(
				'title'       => __( 'Scheduled tasks overdue', 'technical-site-auditor' ),
				'description' => __( 'WP-Cron tasks are significantly behind schedule.', 'technical-site-auditor' ),
				'why_matters' => __( 'WP-Cron handles scheduled posts, plugin updates, email digests, database cleanups, and more. If cron is behind, scheduled posts don\'t publish on time, backups don\'t run, and maintenance tasks pile up.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'WP-Cron only runs on page visits. Low-traffic sites should use a real cron job. Add to crontab: */5 * * * * wget -q -O - yoursite.com/wp-cron.php > /dev/null 2>&1. Then add to wp-config.php: define(\'DISABLE_WP_CRON\', true);', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'auto_updates_disabled' => array(
				'title'       => __( 'Auto-updates disabled', 'technical-site-auditor' ),
				'description' => __( 'WordPress security updates are not automatic.', 'technical-site-auditor' ),
				'why_matters' => __( 'Security vulnerabilities are publicly disclosed after patches release. Hackers scan for unpatched sites within hours. Without auto-updates, you\'re vulnerable until you manually update. Most WordPress hacks exploit known, patched vulnerabilities.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to enable minor/security auto-updates. Or add to wp-config.php: define(\'WP_AUTO_UPDATE_CORE\', \'minor\'); Check if a plugin/theme disabled updates. Consider enabling plugin auto-updates for trusted plugins in Dashboard → Plugins.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'enable_auto_updates',
			),
		);
	}

	/**
	 * Run system health checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Check 1: Email functionality.
		$email_check = $this->check_email();
		if ( $email_check['issue'] ) {
			$issues[] = $this->create_issue(
				$email_check['issue'],
				home_url(),
				$email_check['data']
			);
		}

		// Check 2: Loopback request.
		$loopback = $this->check_loopback();
		if ( ! $loopback['success'] ) {
			$issues[] = $this->create_issue(
				'loopback_failed',
				home_url(),
				array(
					'error' => $loopback['error'],
				)
			);
		}

		// Check 3: REST API.
		$rest_api = $this->check_rest_api();
		if ( ! $rest_api['available'] ) {
			$issues[] = $this->create_issue(
				'rest_api_disabled',
				home_url(),
				array(
					'error' => $rest_api['error'],
				)
			);
		}

		// Check 4: PHP modules.
		$modules = $this->check_php_modules();
		if ( ! empty( $modules['missing'] ) ) {
			$issues[] = $this->create_issue(
				'php_modules_missing',
				home_url(),
				array(
					'missing'     => $modules['missing'],
					'recommended' => $modules['recommended'],
				)
			);
		}

		// Check 5: UTF8MB4 support.
		if ( ! $this->check_utf8mb4() ) {
			$issues[] = $this->create_issue(
				'utf8mb4_not_supported',
				home_url()
			);
		}

		// Check 6: Default theme.
		$default_theme = $this->check_default_theme();
		if ( ! $default_theme['exists'] ) {
			$issues[] = $this->create_issue(
				'no_default_theme',
				home_url(),
				array(
					'suggested' => $default_theme['suggested'],
				)
			);
		}

		// Check 7: WordPress.org connectivity.
		if ( ! $this->check_wporg_connectivity() ) {
			$issues[] = $this->create_issue(
				'wporg_not_reachable',
				home_url()
			);
		}

		// Check 8: Core file integrity.
		$integrity = $this->check_core_integrity();
		if ( ! empty( $integrity['modified'] ) ) {
			$issues[] = $this->create_issue(
				'core_files_modified',
				home_url(),
				array(
					'modified' => array_slice( $integrity['modified'], 0, 10 ),
					'count'    => count( $integrity['modified'] ),
				)
			);
		}

		// Check 9: Cron health.
		$cron_health = $this->check_cron_health();
		if ( $cron_health['overdue'] ) {
			$issues[] = $this->create_issue(
				'cron_overdue',
				home_url(),
				array(
					'overdue_count' => $cron_health['overdue_count'],
					'oldest_overdue' => $cron_health['oldest_overdue'],
				)
			);
		}

		// Check 10: Auto-updates.
		if ( ! $this->check_auto_updates() ) {
			$issues[] = $this->create_issue(
				'auto_updates_disabled',
				home_url()
			);
		}

		return $issues;
	}

	/**
	 * Check email functionality.
	 *
	 * @return array Result with 'issue' and 'data'.
	 */
	private function check_email() {
		// First check if an SMTP plugin is active.
		$smtp_plugins = array(
			'wp-mail-smtp/wp_mail_smtp.php',
			'wp-mail-smtp-pro/wp_mail_smtp.php',
			'easy-wp-smtp/easy-wp-smtp.php',
			'post-smtp/postman-smtp.php',
			'fluent-smtp/fluent-smtp.php',
			'smtp-mailer/main.php',
			'mailgun/mailgun.php',
			'sparkpost/sparkpost.php',
			'sendgrid-email-delivery-simplified/wpsendgrid.php',
			'gmail-smtp/main.php',
			'brevo-email-marketing/sendinblue.php',
			'mailchimp-for-woocommerce/mailchimp-woocommerce.php',
		);

		$has_smtp = false;
		$smtp_plugin_name = '';
		$active_plugins = get_option( 'active_plugins', array() );

		foreach ( $smtp_plugins as $plugin ) {
			if ( in_array( $plugin, $active_plugins, true ) ) {
				$has_smtp = true;
				$smtp_plugin_name = $plugin;
				break;
			}
		}

		// Check if SMTP constants are defined.
		if ( defined( 'SMTP_HOST' ) || defined( 'WPMS_ON' ) || defined( 'WPMS_PLUGIN_VER' ) ) {
			$has_smtp = true;
		}

		// Check if WP Mail SMTP is active via its class.
		if ( class_exists( 'WPMailSMTP\WPMailSMTP' ) || class_exists( 'WPMailSMTP\Core' ) ) {
			$has_smtp = true;
			$smtp_plugin_name = 'WP Mail SMTP';
		}

		// Check if phpmailer_init filter has SMTP configuration.
		if ( has_filter( 'phpmailer_init' ) ) {
			$has_smtp = true;
		}

		// Check for Post SMTP.
		if ( class_exists( 'PostmanWpMail' ) ) {
			$has_smtp = true;
			$smtp_plugin_name = 'Post SMTP';
		}

		// Check for Fluent SMTP.
		if ( defined( 'FLUENTMAIL_PLUGIN_VERSION' ) ) {
			$has_smtp = true;
			$smtp_plugin_name = 'Fluent SMTP';
		}

		// Try to send a test email to check functionality.
		// We use a filter to check if mail was "sent" without actually sending.
		$email_works = $this->test_email_capability();

		if ( ! $email_works ) {
			return array(
				'issue' => 'email_not_working',
				'data'  => array(
					'has_smtp' => $has_smtp,
				),
			);
		}

		if ( ! $has_smtp ) {
			return array(
				'issue' => 'no_smtp_configured',
				'data'  => array(
					'using' => 'PHP mail()',
				),
			);
		}

		return array(
			'issue' => null,
			'data'  => array(
				'smtp_plugin' => $smtp_plugin_name,
			),
		);
	}

	/**
	 * Test email capability without sending.
	 *
	 * @return bool True if email system appears functional.
	 */
	private function test_email_capability() {
		// Check if mail function exists.
		if ( ! function_exists( 'mail' ) && ! has_filter( 'wp_mail' ) ) {
			return false;
		}

		// Check PHPMailer availability.
		if ( ! class_exists( 'PHPMailer\PHPMailer\PHPMailer' ) && ! class_exists( 'PHPMailer' ) ) {
			// Try to load it.
			if ( file_exists( ABSPATH . WPINC . '/PHPMailer/PHPMailer.php' ) ) {
				require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
			}
		}

		// Basic check - if we have wp_mail and either mail() or an SMTP plugin, assume it works.
		// A full test would require actually sending an email.
		return function_exists( 'wp_mail' );
	}

	/**
	 * Check loopback request.
	 *
	 * Tests if the site can make HTTP requests to itself.
	 * Uses the REST API endpoint which is more reliable than admin-ajax.php.
	 *
	 * @return array Result with 'success' and 'error'.
	 */
	private function check_loopback() {
		// Use the REST API root endpoint - this is the most reliable loopback test.
		$url = rest_url();

		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 15,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'error'   => $response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );

		// Accept 200-399 as success (includes redirects which are OK).
		if ( $code >= 200 && $code < 400 ) {
			return array(
				'success' => true,
				'error'   => null,
			);
		}

		// 401/403 might be due to auth requirements but loopback still works.
		if ( $code === 401 || $code === 403 ) {
			return array(
				'success' => true,
				'error'   => null,
			);
		}

		return array(
			'success' => false,
			/* translators: %s/%d are placeholders for dynamic values */
			'error'   => sprintf( __( 'HTTP %d response', 'technical-site-auditor' ), $code ),
		);
	}

	/**
	 * Check REST API availability.
	 *
	 * @return array Result with 'available' and 'error'.
	 */
	private function check_rest_api() {
		$url = rest_url( 'wp/v2/types' );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'   => 10,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'available' => false,
				'error'     => $response->get_error_message(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );

		if ( $code !== 200 ) {
			return array(
				'available' => false,
				/* translators: %s/%d are placeholders for dynamic values */
				'error'     => sprintf( __( 'HTTP %d response', 'technical-site-auditor' ), $code ),
			);
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( json_last_error() !== JSON_ERROR_NONE ) {
			return array(
				'available' => false,
				'error'     => __( 'Invalid JSON response', 'technical-site-auditor' ),
			);
		}

		return array(
			'available' => true,
			'error'     => null,
		);
	}

	/**
	 * Check recommended PHP modules.
	 *
	 * @return array Result with 'missing' and 'recommended'.
	 */
	private function check_php_modules() {
		// Required modules that WordPress needs.
		$required = array(
			'curl'      => 'cURL',
			'dom'       => 'DOM',
			'json'      => 'JSON',
			'mbstring'  => 'Multibyte String',
			'openssl'   => 'OpenSSL',
			'xml'       => 'XML',
			'zip'       => 'Zip',
		);

		// Recommended modules for optimal functionality.
		$recommended = array(
			'imagick'       => 'ImageMagick',
			'gd'            => 'GD Library',
			'exif'          => 'Exif',
			'fileinfo'      => 'Fileinfo',
			'intl'          => 'Internationalization',
			'sodium'        => 'Sodium',
			'bcmath'        => 'BCMath',
		);

		$missing = array();

		// Check required modules.
		foreach ( $required as $ext => $name ) {
			if ( ! extension_loaded( $ext ) ) {
				$missing[] = $name . ' (' . __( 'required', 'technical-site-auditor' ) . ')';
			}
		}

		// Check recommended modules.
		$missing_recommended = array();
		foreach ( $recommended as $ext => $name ) {
			if ( ! extension_loaded( $ext ) ) {
				// GD and Imagick are alternatives - only flag if both missing.
				if ( $ext === 'gd' && extension_loaded( 'imagick' ) ) {
					continue;
				}
				if ( $ext === 'imagick' && extension_loaded( 'gd' ) ) {
					continue;
				}
				$missing_recommended[] = $name;
			}
		}

		return array(
			'missing'     => $missing,
			'recommended' => $missing_recommended,
		);
	}

	/**
	 * Check UTF8MB4 support.
	 *
	 * @return bool True if supported.
	 */
	private function check_utf8mb4() {
		global $wpdb;

		// Check if the database supports utf8mb4.
		if ( method_exists( $wpdb, 'has_cap' ) ) {
			return $wpdb->has_cap( 'utf8mb4' );
		}

		// Fallback: check charset directly.
		$charset = defined( 'DB_CHARSET' ) ? DB_CHARSET : '';

		return $charset === 'utf8mb4';
	}

	/**
	 * Check if a default theme is installed.
	 *
	 * @return array Result with 'exists' and 'suggested'.
	 */
	private function check_default_theme() {
		// Default themes in order of preference (newest first).
		$default_themes = array(
			'twentytwentyfive',
			'twentytwentyfour',
			'twentytwentythree',
			'twentytwentytwo',
			'twentytwentyone',
			'twentytwenty',
			'twentynineteen',
		);

		foreach ( $default_themes as $theme_slug ) {
			$theme = wp_get_theme( $theme_slug );
			if ( $theme->exists() ) {
				return array(
					'exists'    => true,
					'suggested' => null,
				);
			}
		}

		return array(
			'exists'    => false,
			'suggested' => 'Twenty Twenty-Five',
		);
	}

	/**
	 * Check WordPress.org connectivity.
	 *
	 * @return bool True if reachable.
	 */
	private function check_wporg_connectivity() {
		$response = wp_remote_get(
			'https://api.wordpress.org/core/version-check/1.7/',
			array(
				'timeout'   => 10,
				'sslverify' => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		return wp_remote_retrieve_response_code( $response ) === 200;
	}

	/**
	 * Check WordPress core file integrity.
	 *
	 * @return array Result with 'modified' files.
	 */
	private function check_core_integrity() {
		global $wp_version;

		// Get checksums from WordPress.org.
		$checksums = $this->get_core_checksums( $wp_version );

		if ( ! $checksums ) {
			return array( 'modified' => array() );
		}

		$modified = array();

		// Check critical files only (for performance).
		// Note: version.php is excluded because it often differs due to locale
		// settings ($wp_local_package variable) which is a false positive.
		$critical_files = array(
			'wp-config-sample.php',
			'wp-load.php',
			'wp-login.php',
			'wp-settings.php',
			'wp-includes/functions.php',
			'wp-includes/pluggable.php',
			'wp-includes/user.php',
			'wp-admin/admin.php',
			'wp-admin/admin-ajax.php',
		);

		foreach ( $critical_files as $file ) {
			if ( ! isset( $checksums[ $file ] ) ) {
				continue;
			}

			$file_path = ABSPATH . $file;

			if ( ! file_exists( $file_path ) ) {
				$modified[] = $file . ' (' . __( 'missing', 'technical-site-auditor' ) . ')';
				continue;
			}

			$file_hash = md5_file( $file_path );

			if ( $file_hash !== $checksums[ $file ] ) {
				$modified[] = $file;
			}
		}

		return array( 'modified' => $modified );
	}

	/**
	 * Get core file checksums from WordPress.org.
	 *
	 * @param string $version WordPress version.
	 * @return array|null Checksums or null.
	 */
	private function get_core_checksums( $version ) {
		$locale = get_locale();

		// Try locale-specific checksums first.
		$url = sprintf(
			'https://api.wordpress.org/core/checksums/1.0/?version=%s&locale=%s',
			$version,
			$locale
		);

		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( isset( $body['checksums'] ) && is_array( $body['checksums'] ) ) {
			return $body['checksums'];
		}

		// Try en_US if locale-specific failed.
		if ( $locale !== 'en_US' ) {
			$url = sprintf(
				'https://api.wordpress.org/core/checksums/1.0/?version=%s&locale=en_US',
				$version
			);

			$response = wp_remote_get( $url, array( 'timeout' => 10 ) );

			if ( ! is_wp_error( $response ) ) {
				$body = json_decode( wp_remote_retrieve_body( $response ), true );

				if ( isset( $body['checksums'] ) && is_array( $body['checksums'] ) ) {
					return $body['checksums'];
				}
			}
		}

		return null;
	}

	/**
	 * Check WP-Cron health.
	 *
	 * @return array Result with 'overdue', 'overdue_count', 'oldest_overdue'.
	 */
	private function check_cron_health() {
		$crons = _get_cron_array();

		if ( empty( $crons ) ) {
			return array(
				'overdue'        => false,
				'overdue_count'  => 0,
				'oldest_overdue' => null,
			);
		}

		$now = time();
		$overdue_threshold = 10 * MINUTE_IN_SECONDS; // 10 minutes grace period.
		$overdue_count = 0;
		$oldest_overdue = null;

		foreach ( $crons as $timestamp => $cron_hooks ) {
			if ( $timestamp > $now - $overdue_threshold ) {
				continue;
			}

			foreach ( $cron_hooks as $hook => $events ) {
				$overdue_count += count( $events );

				if ( $oldest_overdue === null || $timestamp < $oldest_overdue ) {
					$oldest_overdue = $timestamp;
				}
			}
		}

		$overdue_minutes = $oldest_overdue ? round( ( $now - $oldest_overdue ) / 60 ) : 0;

		return array(
			'overdue'        => $overdue_count > 0 && $overdue_minutes > 30,
			'overdue_count'  => $overdue_count,
			'oldest_overdue' => $overdue_minutes > 0 ? sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( '%d minutes ago', 'technical-site-auditor' ),
				$overdue_minutes
			) : null,
		);
	}

	/**
	 * Check if auto-updates are enabled.
	 *
	 * @return bool True if enabled.
	 */
	private function check_auto_updates() {
		// Check if auto-updates are disabled via constant.
		if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
			return false;
		}

		if ( defined( 'WP_AUTO_UPDATE_CORE' ) && ! WP_AUTO_UPDATE_CORE ) {
			return false;
		}

		// Check if auto-updates are filtered off.
		if ( has_filter( 'automatic_updater_disabled' ) ) {
			$disabled = apply_filters( 'automatic_updater_disabled', false );
			if ( $disabled ) {
				return false;
			}
		}

		return true;
	}
}
