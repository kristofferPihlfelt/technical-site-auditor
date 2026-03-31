<?php
/**
 * Server Checker.
 *
 * Checks server configuration like PHP version, memory, SSL, etc.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Server class.
 *
 * Checks server and hosting issues (site-wide).
 */
class WTSA_Checker_Server extends WTSA_Checker_Base {

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'server';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Server & Hosting', 'technical-site-auditor' );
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
			'php_version_eol'    => array(
				'title'       => __( 'PHP version end of life', 'technical-site-auditor' ),
				'description' => __( 'Your PHP version is no longer supported.', 'technical-site-auditor' ),
				'why_matters' => __( 'EOL PHP versions receive no security patches. Known vulnerabilities remain unpatched, making your site a target. PHP 7.4 has had critical vulnerabilities discovered since EOL. Many plugins are dropping support for old versions, causing compatibility issues.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Upgrade PHP through your hosting control panel (cPanel, Plesk, etc.). Most hosts offer PHP version switching. Test on staging first. Common issues: deprecated functions (create_function, each), changed behavior (e.g., array keys). Aim for PHP 8.2 or newer.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'php_version_old'    => array(
				'title'       => __( 'PHP version outdated', 'technical-site-auditor' ),
				'description' => __( 'Consider upgrading to a newer PHP version.', 'technical-site-auditor' ),
				'why_matters' => __( 'Older PHP versions are slower and will reach EOL soon. PHP 8.2+ offers 10-30% performance improvements through JIT compilation. Newer versions also have better type safety, cleaner syntax, and more features that improve code quality.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Upgrade PHP through your hosting control panel. Switch to PHP 8.2 or 8.3 for best performance. Test thoroughly on staging. Most plugins and themes are PHP 8.x compatible now. Check compatibility before upgrading using tools like PHPCompatibility.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'memory_limit_low'   => array(
				'title'       => __( 'PHP memory limit low', 'technical-site-auditor' ),
				'description' => __( 'Low memory limit can cause errors on complex pages.', 'technical-site-auditor' ),
				'why_matters' => __( 'WordPress with WooCommerce, page builders, or large media can easily exceed 128MB. Low memory causes "Allowed memory size exhausted" fatal errors, crashes during imports/exports, and white screens on complex pages.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add to wp-config.php: define(\'WP_MEMORY_LIMIT\', \'256M\'); For multisite: define(\'WP_MAX_MEMORY_LIMIT\', \'512M\'); If hosting limits apply, ask your host to increase php.ini memory_limit. 256MB is recommended minimum, 512MB for WooCommerce.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'max_execution_low'  => array(
				'title'       => __( 'Max execution time low', 'technical-site-auditor' ),
				'description' => __( 'May cause timeout errors during imports or backups.', 'technical-site-auditor' ),
				'why_matters' => __( 'Scripts running longer than max_execution_time get killed. This breaks backups, plugin updates, large imports, image processing, and WooCommerce operations. 30 seconds is often insufficient for real-world operations.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add to wp-config.php: set_time_limit(120); Or in php.ini: max_execution_time = 120. Some hosts don\'t allow changes - contact support. 60-120 seconds is recommended. Backup plugins may need 300+ seconds for large sites.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'opcache_disabled'   => array(
				'title'       => __( 'OPcache disabled', 'technical-site-auditor' ),
				'description' => __( 'OPcache significantly improves PHP performance.', 'technical-site-auditor' ),
				'why_matters' => __( 'OPcache stores precompiled PHP bytecode in memory, eliminating the need to parse scripts on each request. This typically provides 2-3x performance improvement. Without it, PHP re-compiles every file on every page load.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Contact your host to enable OPcache - most quality hosts have it on by default. For self-managed servers, add to php.ini: opcache.enable=1, opcache.memory_consumption=128, opcache.max_accelerated_files=10000. Restart PHP after changes.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'gzip_disabled'      => array(
				'title'       => __( 'GZIP compression disabled', 'technical-site-auditor' ),
				'description' => __( 'Enable GZIP to reduce page size.', 'technical-site-auditor' ),
				'why_matters' => __( 'GZIP compression reduces HTML/CSS/JS file sizes by 70-80%. A 100KB page becomes 25KB. This dramatically speeds up load times, especially on mobile networks. It\'s a basic performance optimization that every site should have.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Add to .htaccess: <IfModule mod_deflate.c> AddOutputFilterByType DEFLATE text/html text/css application/javascript </IfModule>. Or enable in your caching plugin (WP Rocket, W3 Total Cache). Nginx users: add gzip on; to nginx.conf.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'http2_disabled'     => array(
				'title'       => __( 'HTTP/2 not enabled', 'technical-site-auditor' ),
				'description' => __( 'HTTP/2 improves loading speed for multiple resources.', 'technical-site-auditor' ),
				'why_matters' => __( 'HTTP/2 allows multiple files to download simultaneously over a single connection (multiplexing). HTTP/1.1 limits browsers to 6 parallel connections. Sites with many assets (images, CSS, JS) load 20-40% faster with HTTP/2.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'HTTP/2 requires HTTPS and server support. Most modern hosts enable it automatically. Check your hosting control panel or contact support. For self-managed servers: Apache needs mod_http2, Nginx 1.9.5+ supports it natively with http2 directive.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'ssl_expiring'       => array(
				'title'       => __( 'SSL certificate expiring soon', 'technical-site-auditor' ),
				'description' => __( 'SSL certificate will expire within 30 days.', 'technical-site-auditor' ),
				'why_matters' => __( 'Expired SSL certificates cause browser security warnings that scare away visitors. Chrome shows "Your connection is not private" with no easy bypass. Search rankings drop immediately. E-commerce sites become unusable as payments fail.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'If using Let\'s Encrypt (free), auto-renewal should handle this - check if cron/certbot is working. For paid certificates, renew through your certificate authority. Most hosts handle renewal automatically - contact them if renewal isn\'t happening.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'wordpress_outdated' => array(
				'title'       => __( 'WordPress outdated', 'technical-site-auditor' ),
				'description' => __( 'A newer version of WordPress is available.', 'technical-site-auditor' ),
				'why_matters' => __( 'Outdated WordPress versions have known security vulnerabilities that are actively exploited. WordPress powers 40%+ of the web, making it a prime target. Security releases patch critical vulnerabilities - staying current is essential.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Dashboard → Updates and click "Update Now". Always backup first. For major versions (6.4 → 6.5), test on staging. Enable auto-updates for minor/security releases: add define(\'WP_AUTO_UPDATE_CORE\', \'minor\'); to wp-config.php.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run server checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		// Check 1: PHP Version.
		$php_version     = phpversion();
		$php_parts       = explode( '.', $php_version );
		$php_major_minor = $php_parts[0] . '.' . ( isset( $php_parts[1] ) ? $php_parts[1] : '0' );

		// EOL versions as of 2024-2025.
		$eol_versions = array( '7.4', '8.0' );
		$old_versions = array( '8.1' );

		if ( in_array( $php_major_minor, $eol_versions, true ) ) {
			$issues[] = $this->create_issue(
				'php_version_eol',
				home_url(),
				array(
					'version'     => $php_version,
					'recommended' => '8.2',
				)
			);
		} elseif ( in_array( $php_major_minor, $old_versions, true ) ) {
			$issues[] = $this->create_issue(
				'php_version_old',
				home_url(),
				array(
					'version'     => $php_version,
					'recommended' => '8.2',
				)
			);
		}

		// Check 2: Memory limit.
		$memory_limit = ini_get( 'memory_limit' );
		$memory_bytes = wp_convert_hr_to_bytes( $memory_limit );
		$min_memory   = $this->threshold( 'min_memory_mb', 256 ) * 1024 * 1024;

		if ( $memory_bytes > 0 && $memory_bytes < $min_memory ) {
			$issues[] = $this->create_issue(
				'memory_limit_low',
				home_url(),
				array(
					'current'     => $memory_limit,
					'recommended' => '256M',
				)
			);
		}

		// Check 3: Max execution time.
		$max_execution = (int) ini_get( 'max_execution_time' );
		$min_execution = $this->threshold( 'min_execution_time', 60 );

		if ( $max_execution > 0 && $max_execution < $min_execution ) {
			$issues[] = $this->create_issue(
				'max_execution_low',
				home_url(),
				array(
					'current'     => $max_execution,
					'recommended' => $min_execution,
				)
			);
		}

		// Check 4: OPcache.
		$opcache_enabled = false;
		if ( function_exists( 'opcache_get_status' ) ) {
			$opcache_status  = @opcache_get_status( false );
			$opcache_enabled = $opcache_status && isset( $opcache_status['opcache_enabled'] ) && $opcache_status['opcache_enabled'];
		}

		if ( ! $opcache_enabled ) {
			$issues[] = $this->create_issue( 'opcache_disabled', home_url() );
		}

		// Check 5: GZIP compression.
		$gzip_enabled = $this->check_gzip_enabled();

		if ( ! $gzip_enabled ) {
			$issues[] = $this->create_issue( 'gzip_disabled', home_url() );
		}

		// Check 6: HTTP/2 (only if curl available).
		if ( function_exists( 'curl_version' ) ) {
			$http2_enabled = $this->check_http2_enabled();

			if ( ! $http2_enabled ) {
				$issues[] = $this->create_issue( 'http2_disabled', home_url() );
			}
		}

		// Check 7: SSL expiry.
		if ( is_ssl() ) {
			$ssl_info = $this->get_ssl_info();

			if ( $ssl_info && $ssl_info['days_remaining'] < 30 ) {
				$issues[] = $this->create_issue(
					'ssl_expiring',
					home_url(),
					array(
						'expires'        => $ssl_info['expires'],
						'days_remaining' => $ssl_info['days_remaining'],
					)
				);
			}
		}

		// Check 8: WordPress version.
		global $wp_version;
		$latest = $this->get_latest_wp_version();

		if ( $latest && version_compare( $wp_version, $latest, '<' ) ) {
			$issues[] = $this->create_issue(
				'wordpress_outdated',
				home_url(),
				array(
					'current' => $wp_version,
					'latest'  => $latest,
				)
			);
		}

		return $issues;
	}

	/**
	 * Check if GZIP compression is enabled.
	 *
	 * @return bool True if enabled.
	 */
	private function check_gzip_enabled() {
		$response = wp_remote_get(
			home_url(),
			array(
				'headers'   => array( 'Accept-Encoding' => 'gzip, deflate, br' ),
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return true; // Assume enabled if we can't check.
		}

		$encoding = wp_remote_retrieve_header( $response, 'content-encoding' );

		return in_array( $encoding, array( 'gzip', 'deflate', 'br' ), true );
	}

	/**
	 * Check if HTTP/2 is enabled.
	 *
	 * @return bool True if enabled.
	 */
	private function check_http2_enabled() {
		if ( ! function_exists( 'curl_version' ) ) {
			return true; // Assume enabled.
		}

		$curl_info = curl_version();

		// Check if curl supports HTTP/2.
		if ( ! isset( $curl_info['features'] ) || ! ( $curl_info['features'] & CURL_VERSION_HTTP2 ) ) {
			return true; // Can't check.
		}

		$ch = curl_init( home_url() );
		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
		curl_setopt( $ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_2_0 );
		curl_exec( $ch );

		$http_version = curl_getinfo( $ch, CURLINFO_HTTP_VERSION );
		curl_close( $ch );

		return $http_version >= CURL_HTTP_VERSION_2_0;
	}

	/**
	 * Get SSL certificate info.
	 *
	 * @return array|null SSL info or null.
	 */
	private function get_ssl_info() {
		$url = home_url();

		if ( strpos( $url, 'https' ) !== 0 ) {
			return null;
		}

		$host    = wp_parse_url( $url, PHP_URL_HOST );
		$context = stream_context_create(
			array(
				'ssl' => array( 'capture_peer_cert' => true ),
			)
		);

		$socket = @stream_socket_client(
			"ssl://{$host}:443",
			$errno,
			$errstr,
			10,
			STREAM_CLIENT_CONNECT,
			$context
		);

		if ( ! $socket ) {
			return null;
		}

		$params = stream_context_get_params( $socket );
		fclose( $socket );

		if ( ! isset( $params['options']['ssl']['peer_certificate'] ) ) {
			return null;
		}

		$cert = openssl_x509_parse( $params['options']['ssl']['peer_certificate'] );

		if ( ! $cert || ! isset( $cert['validTo_time_t'] ) ) {
			return null;
		}

		$expires        = $cert['validTo_time_t'];
		$days_remaining = floor( ( $expires - time() ) / 86400 );

		return array(
			'expires'        => gmdate( 'Y-m-d', $expires ),
			'days_remaining' => $days_remaining,
		);
	}

	/**
	 * Get latest WordPress version.
	 *
	 * @return string|null Version or null.
	 */
	private function get_latest_wp_version() {
		// Use cached version check.
		$update_data = get_site_transient( 'update_core' );

		if ( isset( $update_data->updates[0]->version ) ) {
			return $update_data->updates[0]->version;
		}

		// Fallback to API.
		$response = wp_remote_get(
			'https://api.wordpress.org/core/version-check/1.7/',
			array( 'timeout' => 5 )
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $body['offers'][0]['version'] ) ? $body['offers'][0]['version'] : null;
	}
}
