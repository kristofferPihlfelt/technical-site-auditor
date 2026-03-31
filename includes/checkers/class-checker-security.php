<?php
/**
 * Security Checker.
 *
 * Checks for security issues like exposed versions, XMLRPC, debug logs, HTTP headers, etc.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Security class.
 *
 * Checks security issues (site-wide).
 */
class WTSA_Checker_Security extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'security';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Security', 'technical-site-auditor' );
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
			'mixed_content'               => array(
				'title'       => __( 'Mixed content detected', 'technical-site-auditor' ),
				'description' => __( 'HTTP resources loaded on HTTPS page.', 'technical-site-auditor' ),
				'why_matters' => __( 'Mixed content breaks the secure connection and shows a "Not Secure" warning in browsers. Visitors may leave your site, and Google penalizes insecure sites in search rankings.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to update all http:// URLs to https:// in your content. Or manually update image URLs, scripts, and stylesheets to use https://.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_mixed_content',
			),
			'ssl_error'                   => array(
				'title'       => __( 'SSL/HTTPS not configured', 'technical-site-auditor' ),
				'description' => __( 'Site should use HTTPS for security.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without HTTPS, all data between your visitors and your site is sent unencrypted. Hackers can steal passwords, Google marks your site as "Not Secure", and you lose SEO ranking.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Get an SSL certificate from your hosting provider (many offer free Let\'s Encrypt). 2. Install the certificate. 3. Update WordPress Address and Site Address in Settings > General to use https://. 4. Set up 301 redirects from http to https.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'wordpress_version_exposed'   => array(
				'title'       => __( 'WordPress version exposed', 'technical-site-auditor' ),
				'description' => __( 'WordPress version visible in source code.', 'technical-site-auditor' ),
				'why_matters' => __( 'Hackers scan for sites running outdated WordPress versions with known vulnerabilities. Exposing your version makes it easier for them to target your site with specific exploits.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the WordPress version from your site\'s HTML. This removes the generator meta tag from your head section.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'hide_versions',
			),
			'php_version_exposed'         => array(
				'title'       => __( 'PHP version exposed', 'technical-site-auditor' ),
				'description' => __( 'PHP version visible in HTTP headers.', 'technical-site-auditor' ),
				'why_matters' => __( 'The X-Powered-By header reveals your PHP version. Attackers use this to find servers with outdated PHP versions that have security holes.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to remove the X-Powered-By header. Alternatively, add "expose_php = Off" to your php.ini file.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'hide_php_version_header',
			),
			'file_editing_enabled'        => array(
				'title'       => __( 'File editing enabled', 'technical-site-auditor' ),
				'description' => __( 'Theme/plugin editor is enabled in admin.', 'technical-site-auditor' ),
				'why_matters' => __( 'If a hacker gains admin access, they can use the built-in editor to inject malware directly into your theme or plugin files. This is one of the most common ways sites get hacked.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable the file editor. This adds DISALLOW_FILE_EDIT to your wp-config.php. You can still edit files via FTP/SFTP.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_file_editing',
			),
			'xmlrpc_enabled'              => array(
				'title'       => __( 'XML-RPC enabled', 'technical-site-auditor' ),
				'description' => __( 'XML-RPC can be used for brute force attacks.', 'technical-site-auditor' ),
				'why_matters' => __( 'XML-RPC allows attackers to try hundreds of passwords in a single request, bypassing login rate limits. It\'s also used in DDoS amplification attacks. Most sites don\'t need it.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable XML-RPC. Note: This may break Jetpack, WordPress mobile apps, or pingbacks if you use them.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_xmlrpc',
			),
			'rest_api_user_enum'          => array(
				'title'       => __( 'User enumeration via REST API', 'technical-site-auditor' ),
				'description' => __( 'User data exposed via REST API.', 'technical-site-auditor' ),
				'why_matters' => __( 'Anyone can access /wp-json/wp/v2/users and see all your usernames. Attackers use this to find admin usernames for brute force attacks.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to block the users endpoint for non-logged-in visitors. Your usernames will no longer be publicly visible.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'block_user_enum',
			),
			'debug_log_public'            => array(
				'title'       => __( 'Debug log publicly accessible', 'technical-site-auditor' ),
				'description' => __( 'wp-content/debug.log can be accessed publicly.', 'technical-site-auditor' ),
				'why_matters' => __( 'CRITICAL: Your debug.log may contain database credentials, API keys, file paths, and other sensitive information. Anyone can download it right now!', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to protect your debug.log file immediately. Or manually add rules to .htaccess to block access, or move the log outside the web root.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'auto',
				'fixer'       => 'protect_debug_log',
			),
			'readme_exists'               => array(
				'title'       => __( 'readme.html accessible', 'technical-site-auditor' ),
				'description' => __( 'WordPress readme.html exposes version information.', 'technical-site-auditor' ),
				'why_matters' => __( 'The readme.html file shows your exact WordPress version. Hackers use automated tools to find sites with vulnerable versions.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to delete the readme.html file. It will be recreated on WordPress updates, so you may want to delete it periodically.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'delete_readme',
			),
			'hsts_missing'                => array(
				'title'       => __( 'HSTS header missing', 'technical-site-auditor' ),
				'description' => __( 'Strict-Transport-Security header not set.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without HSTS, visitors can be tricked into using HTTP instead of HTTPS through man-in-the-middle attacks. HSTS tells browsers to always use HTTPS.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add the HSTS header. Make sure your SSL certificate is working correctly first, as this forces all connections to HTTPS.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_hsts_header',
			),
			'security_headers_missing'    => array(
				'title'       => __( 'Security headers missing', 'technical-site-auditor' ),
				'description' => __( 'Important security headers are not set.', 'technical-site-auditor' ),
				'why_matters' => __( 'Security headers protect against clickjacking, XSS attacks, and MIME-type sniffing. Without them, your site is more vulnerable to common web attacks.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add X-Content-Type-Options, X-Frame-Options, and Referrer-Policy headers to your site.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'missing_x_content_type'      => array(
				'title'       => __( 'Missing X-Content-Type-Options header', 'technical-site-auditor' ),
				'description' => __( 'Add X-Content-Type-Options: nosniff to prevent MIME sniffing.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without this header, browsers may "sniff" file types and execute malicious files disguised as harmless ones (like an image that\'s actually JavaScript).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add the X-Content-Type-Options: nosniff header to all responses.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'missing_x_frame_options'     => array(
				'title'       => __( 'Missing X-Frame-Options header', 'technical-site-auditor' ),
				'description' => __( 'Add X-Frame-Options to prevent clickjacking attacks.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without this header, attackers can embed your site in an invisible iframe and trick users into clicking hidden buttons (clickjacking). This can lead to unauthorized actions.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add X-Frame-Options: SAMEORIGIN, which prevents your site from being embedded on other domains.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'missing_referrer_policy'     => array(
				'title'       => __( 'Missing Referrer-Policy header', 'technical-site-auditor' ),
				'description' => __( 'Add Referrer-Policy to control referrer information.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without this header, your site sends the full URL (including sensitive parameters) to external sites when visitors click links. This can leak private data.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add Referrer-Policy: strict-origin-when-cross-origin, which limits referrer info to the domain only when linking externally.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'missing_permissions_policy'  => array(
				'title'       => __( 'Missing Permissions-Policy header', 'technical-site-auditor' ),
				'description' => __( 'Add Permissions-Policy to control browser features.', 'technical-site-auditor' ),
				'why_matters' => __( 'Permissions-Policy controls which browser features your site can use (camera, microphone, geolocation). Without it, malicious scripts could access these features if injected.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add a Permissions-Policy header that restricts sensitive browser features to same-origin only.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_security_headers',
			),
			'pingback_enabled'            => array(
				'title'       => __( 'Pingbacks enabled', 'technical-site-auditor' ),
				'description' => __( 'Pingbacks can be used for DDoS attacks and spam.', 'technical-site-auditor' ),
				'why_matters' => __( 'Pingbacks allow your site to be used as part of a DDoS attack against other sites. Attackers also use them to flood your comments with spam. Most sites gain nothing from pingbacks.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable pingbacks. Or go to Settings > Discussion and uncheck "Allow link notifications from other blogs".', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_pingbacks',
			),
			'author_enumeration'          => array(
				'title'       => __( 'Author enumeration possible', 'technical-site-auditor' ),
				'description' => __( '?author=1 URLs reveal usernames, aiding brute force attacks.', 'technical-site-auditor' ),
				'why_matters' => __( 'Visiting yoursite.com/?author=1 redirects to /author/username/, revealing your admin username. Hackers use this to target brute force attacks with known usernames.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to block author enumeration via URL parameters. Users will see a 403 error instead of being redirected to author archives.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'block_author_enumeration',
			),
			'application_passwords'       => array(
				'title'       => __( 'Application Passwords enabled', 'technical-site-auditor' ),
				'description' => __( 'Application Passwords add attack surface if not used.', 'technical-site-auditor' ),
				'why_matters' => __( 'Application Passwords (added in WordPress 5.6) let apps access your site via REST API. If you don\'t use any apps that need them, they\'re just another way for attackers to gain access.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to disable Application Passwords. Note: This will break any apps (like Zapier integrations) that use them. Only disable if you\'re certain you don\'t need them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_application_passwords',
			),
			'login_no_rate_limit'         => array(
				'title'       => __( 'No login rate limiting', 'technical-site-auditor' ),
				'description' => __( 'Login page has no protection against brute force attacks.', 'technical-site-auditor' ),
				'why_matters' => __( 'Without rate limiting, attackers can try thousands of password combinations per minute. Brute force attacks are extremely common and often successful against weak passwords.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Install a security plugin like "Limit Login Attempts Reloaded", "Wordfence", or "Loginizer". These plugins block IP addresses after multiple failed login attempts.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'wp_json_exposed'             => array(
				'title'       => __( 'REST API fully exposed', 'technical-site-auditor' ),
				'description' => __( 'REST API is accessible without authentication.', 'technical-site-auditor' ),
				'why_matters' => __( 'The REST API exposes information about your site structure, posts, and potentially users. While useful for apps, full public access may reveal more than necessary.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add code to your theme\'s functions.php to require authentication for REST API access: add_filter(\'rest_authentication_errors\', function(){return is_user_logged_in() ? null : new WP_Error();});', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'directory_listing'           => array(
				'title'       => __( 'Directory listing enabled', 'technical-site-auditor' ),
				'description' => __( 'Some directories are browsable, exposing file structure.', 'technical-site-auditor' ),
				'why_matters' => __( 'Directory listing lets anyone browse your folders and see every file. This exposes your site structure, backup files, and potentially sensitive information.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to add "Options -Indexes" to your .htaccess file. This prevents directory browsing across your entire site.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'disable_directory_listing',
			),
			'install_php_accessible'      => array(
				'title'       => __( 'wp-admin/install.php accessible', 'technical-site-auditor' ),
				'description' => __( 'Install script should be blocked after installation.', 'technical-site-auditor' ),
				'why_matters' => __( 'If your wp-config.php gets deleted or corrupted, attackers could access install.php and take over your site by creating a new admin account.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Click Auto-Fix to block access to install.php via .htaccess rules. The file remains for legitimate reinstallation but cannot be accessed publicly.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'block_install_php',
			),
			'database_prefix_default'     => array(
				'title'       => __( 'Default database prefix', 'technical-site-auditor' ),
				'description' => __( 'Using wp_ prefix makes SQL injection attacks easier.', 'technical-site-auditor' ),
				'why_matters' => __( 'The default "wp_" prefix is used by automated SQL injection attacks. Changing it makes attackers guess your table names, adding another layer of security.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Changing the prefix on an existing site requires: 1. Backing up your database. 2. Changing $table_prefix in wp-config.php. 3. Renaming all tables in the database. 4. Updating user meta values. Consider using a plugin like "Brozzme DB Prefix" or doing this during a fresh install.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'admin_user_exists'           => array(
				'title'       => __( '"admin" username exists', 'technical-site-auditor' ),
				'description' => __( 'The "admin" username is the first target for brute force attacks.', 'technical-site-auditor' ),
				'why_matters' => __( 'The username "admin" is tried first in every brute force attack. Using it means attackers only need to guess your password, not your username.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Create a new administrator account with a unique username. 2. Log in with the new account. 3. Transfer all content from "admin" to your new account. 4. Delete the "admin" user. Never use "admin", "administrator", or your domain name as a username.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run security checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Check 1: SSL/HTTPS.
		if ( ! is_ssl() ) {
			$issues[] = $this->create_issue( 'ssl_error', home_url() );
		}

		// Check 2: File editing.
		if ( ! defined( 'DISALLOW_FILE_EDIT' ) || ! DISALLOW_FILE_EDIT ) {
			$issues[] = $this->create_issue( 'file_editing_enabled', home_url() );
		}

		// Check 3: XML-RPC.
		$xmlrpc_response = wp_remote_get(
			home_url( '/xmlrpc.php' ),
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);

		if ( ! is_wp_error( $xmlrpc_response ) ) {
			$status = wp_remote_retrieve_response_code( $xmlrpc_response );
			if ( 200 === $status || 405 === $status ) {
				$issues[] = $this->create_issue( 'xmlrpc_enabled', home_url() );
			}
		}

		// Check 4: Debug log.
		$debug_log = wp_remote_head(
			content_url( '/debug.log' ),
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);

		if ( ! is_wp_error( $debug_log ) && 200 === wp_remote_retrieve_response_code( $debug_log ) ) {
			$issues[] = $this->create_issue( 'debug_log_public', home_url() );
		}

		// Check 5: readme.html.
		$readme = wp_remote_head(
			home_url( '/readme.html' ),
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);

		if ( ! is_wp_error( $readme ) && 200 === wp_remote_retrieve_response_code( $readme ) ) {
			$issues[] = $this->create_issue( 'readme_exists', home_url() );
		}

		// Check 6: User enumeration via REST API.
		$users_response = wp_remote_get(
			rest_url( 'wp/v2/users' ),
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);

		if ( ! is_wp_error( $users_response ) && 200 === wp_remote_retrieve_response_code( $users_response ) ) {
			$issues[] = $this->create_issue( 'rest_api_user_enum', home_url() );
		}

		// Check 7: HTTP Headers.
		$header_issues = $this->check_http_headers();
		$issues        = array_merge( $issues, $header_issues );

		// Check 8: WordPress version exposed.
		$wp_version_issues = $this->check_wp_version_exposed();
		$issues            = array_merge( $issues, $wp_version_issues );

		// Check 9: Pingbacks enabled.
		if ( get_option( 'default_pingback_flag' ) || get_option( 'default_ping_status' ) === 'open' ) {
			if ( ! get_option( 'wtsa_disable_pingbacks' ) ) {
				$issues[] = $this->create_issue( 'pingback_enabled', home_url() );
			}
		}

		// Check 10: Author enumeration.
		if ( ! get_option( 'wtsa_block_author_enumeration' ) ) {
			$issues[] = $this->create_issue(
				'author_enumeration',
				home_url(),
				array(
					'test_url' => home_url( '/?author=1' ),
				)
			);
		}

		// Check 11: Application Passwords.
		if ( function_exists( 'wp_is_application_passwords_available' ) && wp_is_application_passwords_available() ) {
			if ( ! get_option( 'wtsa_disable_application_passwords' ) ) {
				$issues[] = $this->create_issue( 'application_passwords', home_url() );
			}
		}

		// Check 12: Login rate limiting (check for common plugins).
		$rate_limit_plugins = array(
			'limit-login-attempts-reloaded/limit-login-attempts-reloaded.php',
			'loginizer/loginizer.php',
			'wordfence/wordfence.php',
			'better-wp-security/better-wp-security.php',
			'wp-cerber/wp-cerber.php',
			'all-in-one-wp-security-and-firewall/wp-security.php',
		);

		$active_plugins   = get_option( 'active_plugins', array() );
		$has_rate_limiter = false;

		foreach ( $rate_limit_plugins as $plugin ) {
			if ( in_array( $plugin, $active_plugins, true ) ) {
				$has_rate_limiter = true;
				break;
			}
		}

		if ( ! $has_rate_limiter ) {
			$issues[] = $this->create_issue(
				'login_no_rate_limit',
				home_url(),
				array(
					'recommendation' => __( 'Install Limit Login Attempts or similar plugin', 'technical-site-auditor' ),
				)
			);
		}

		// Check 13: Directory listing.
		$issues = array_merge( $issues, $this->check_directory_listing() );

		// Check 14: wp-admin/install.php accessible.
		$issues = array_merge( $issues, $this->check_install_php() );

		// Check 15: Default database prefix.
		global $wpdb;
		if ( 'wp_' === $wpdb->prefix ) {
			$issues[] = $this->create_issue(
				'database_prefix_default',
				home_url(),
				array(
					'current' => $wpdb->prefix,
				)
			);
		}

		// Check 16: "admin" user exists.
		$admin_user = get_user_by( 'login', 'admin' );
		if ( $admin_user ) {
			$issues[] = $this->create_issue(
				'admin_user_exists',
				home_url(),
				array(
					'user_id' => $admin_user->ID,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check HTTP security headers.
	 *
	 * @return array Issues found.
	 */
	private function check_http_headers() {
		$issues = array();

		// If PHP-based security headers are enabled, skip these checks.
		// The headers will be sent but may not appear in wp_remote_head from same server.
		if ( get_option( 'wtsa_security_headers_php' ) ) {
			return $issues;
		}

		$response = wp_remote_head(
			home_url(),
			array(
				'timeout'   => 10,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$headers = wp_remote_retrieve_headers( $response );

		// Check HSTS (only for HTTPS sites).
		if ( is_ssl() ) {
			if ( empty( $headers['strict-transport-security'] ) ) {
				$issues[] = $this->create_issue(
					'hsts_missing',
					home_url(),
					array(
						'recommended' => 'max-age=31536000; includeSubDomains',
					)
				);
			}
		}

		// Check X-Content-Type-Options.
		if ( empty( $headers['x-content-type-options'] ) ) {
			$issues[] = $this->create_issue(
				'missing_x_content_type',
				home_url(),
				array(
					'recommended' => 'nosniff',
				)
			);
		}

		// Check X-Frame-Options.
		if ( empty( $headers['x-frame-options'] ) ) {
			$issues[] = $this->create_issue(
				'missing_x_frame_options',
				home_url(),
				array(
					'recommended' => 'SAMEORIGIN',
				)
			);
		}

		// Check Referrer-Policy.
		if ( empty( $headers['referrer-policy'] ) ) {
			$issues[] = $this->create_issue(
				'missing_referrer_policy',
				home_url(),
				array(
					'recommended' => 'strict-origin-when-cross-origin',
				)
			);
		}

		// Check Permissions-Policy (or legacy Feature-Policy).
		if ( empty( $headers['permissions-policy'] ) && empty( $headers['feature-policy'] ) ) {
			$issues[] = $this->create_issue( 'missing_permissions_policy', home_url() );
		}

		// Check X-Powered-By for PHP version.
		if ( ! empty( $headers['x-powered-by'] ) && stripos( $headers['x-powered-by'], 'php' ) !== false ) {
			$issues[] = $this->create_issue(
				'php_version_exposed',
				home_url(),
				array(
					'header' => $headers['x-powered-by'],
				)
			);
		}

		return $issues;
	}

	/**
	 * Check if WordPress version is exposed.
	 *
	 * @return array Issues found.
	 */
	private function check_wp_version_exposed() {
		$issues = array();

		// Fetch front page.
		$response = wp_remote_get(
			home_url(),
			array(
				'timeout'   => 10,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$body = wp_remote_retrieve_body( $response );

		// Check for generator meta tag.
		if ( preg_match( '/<meta[^>]+name=["\']generator["\'][^>]+content=["\']WordPress\s+[\d.]+["\']/', $body ) ) {
			$issues[] = $this->create_issue( 'wordpress_version_exposed', home_url() );
		}

		// Check for version in script/style URLs.
		global $wp_version;
		if ( strpos( $body, 'ver=' . $wp_version ) !== false ) {
			if ( empty( $issues ) ) {
				$issues[] = $this->create_issue(
					'wordpress_version_exposed',
					home_url(),
					array(
						'source' => 'Asset URLs',
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Check for directory listing vulnerability.
	 *
	 * @return array Issues found.
	 */
	private function check_directory_listing() {
		$issues = array();

		// Check common directories.
		$directories = array(
			content_url( '/uploads/' ),
			content_url( '/plugins/' ),
		);

		foreach ( $directories as $dir_url ) {
			$response = wp_remote_get(
				$dir_url,
				array(
					'timeout'   => 5,
					'sslverify' => false,
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$body = wp_remote_retrieve_body( $response );
			$code = wp_remote_retrieve_response_code( $response );

			// Check if directory listing is enabled.
			if ( 200 === $code && ( strpos( $body, 'Index of' ) !== false || strpos( $body, '<title>Index' ) !== false ) ) {
				$issues[] = $this->create_issue(
					'directory_listing',
					home_url(),
					array(
						'directory' => $dir_url,
					)
				);
				break; // One issue is enough.
			}
		}

		return $issues;
	}

	/**
	 * Check if wp-admin/install.php is accessible.
	 *
	 * @return array Issues found.
	 */
	private function check_install_php() {
		$issues = array();

		$response = wp_remote_get(
			admin_url( 'install.php' ),
			array(
				'timeout'   => 5,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$code = wp_remote_retrieve_response_code( $response );

		// Should return 403 or redirect, not 200.
		if ( 200 === $code ) {
			$issues[] = $this->create_issue(
				'install_php_accessible',
				home_url(),
				array(
					'url' => admin_url( 'install.php' ),
				)
			);
		}

		return $issues;
	}
}
