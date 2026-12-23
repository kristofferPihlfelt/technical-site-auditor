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
	 * Seconds to wait for the TLS handshake used by the SSL/TLS checks.
	 *
	 * @var int
	 */
	const TLS_PROBE_TIMEOUT = 5;

	/**
	 * Fallback scan budget (seconds) when the scanner passes no deadline.
	 *
	 * @var int
	 */
	const FALLBACK_BUDGET = 45;

	/**
	 * Cached TLS handshake result for this request.
	 *
	 * Null = not attempted, false = attempted and unavailable.
	 *
	 * @var array|false|null
	 */
	private static $tls_probe = null;

	/**
	 * Unix timestamp after which no further network probes are started.
	 *
	 * @var int
	 */
	private $deadline = 0;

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
			'php_version_eol'         => array(
				'title'       => __( 'PHP version end of life', 'technical-site-auditor' ),
				'description' => __( 'The PHP branch this site runs no longer receives security fixes from the PHP project.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Move the site to a PHP branch that is still supported (the details list the branches that currently receive full support). 1. Take a full backup of files and database. 2. If you can, make a staging copy and switch that first. 3. In your hosting control panel open the PHP version selector (cPanel: "MultiPHP Manager" or "Select PHP Version"; Plesk: Websites & Domains - PHP; other panels: PHP settings) and pick the newest supported branch. 4. Browse the front end, log in to the dashboard, and test forms, checkout and any other critical flow. 5. If something breaks, switch back, update or replace the plugin or theme that failed, and try again. Tools - Site Health - Info - Server shows the PHP version actually in use. If your host offers no supported PHP version, ask support to add one or move to a host that does.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'php_version_old'         => array(
				'title'       => __( 'PHP version in security-only support', 'technical-site-auditor' ),
				'description' => __( 'The PHP branch this site runs only receives security fixes now, and that support ends on the date shown in the details.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Plan an upgrade to a fully supported PHP branch (listed in the details) before security support ends. 1. Take a full backup. 2. Ideally switch a staging copy first. 3. In your hosting control panel open the PHP version selector (cPanel: "MultiPHP Manager" or "Select PHP Version"; Plesk: Websites & Domains - PHP) and choose the newer branch. 4. Test the front end, the dashboard, forms and checkout. 5. If a plugin or theme fails, switch back, update it (or find a maintained alternative) and retry. Check the active version afterwards under Tools - Site Health - Info - Server.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'memory_limit_low'        => array(
				'title'       => __( 'PHP memory limit low', 'technical-site-auditor' ),
				'description' => __( 'The PHP memory_limit configured for this site is below the recommended value. Complex pages, imports and page builders can run out of memory.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Raise PHP\'s memory_limit to at least 256M (512M for large WooCommerce stores). 1. In the hosting panel: cPanel "MultiPHP INI Editor" or "Select PHP Version - Options", Plesk "PHP settings", or ask your host. 2. On a server you manage: set memory_limit = 256M in php.ini or in the PHP-FPM pool (php_admin_value[memory_limit] = 256M) and restart PHP-FPM. 3. Adding define( \'WP_MEMORY_LIMIT\', \'256M\' ); to wp-config.php, above the "That\'s all, stop editing!" line, only works when PHP is allowed to raise its own limit; it is ignored when the host pins memory_limit with php_admin_value. WP_MAX_MEMORY_LIMIT applies to admin screens only. 4. Confirm the new value under Tools - Site Health - Info - Server.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'max_execution_low'       => array(
				'title'       => __( 'Max execution time low', 'technical-site-auditor' ),
				'description' => __( 'PHP\'s max_execution_time is short. Long-running tasks such as imports, backups and updates may be cut off.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Raise max_execution_time to 60-120 seconds. 1. In the hosting panel: cPanel "MultiPHP INI Editor" - max_execution_time, Plesk "PHP settings", or ask your host. 2. On a server you manage: set max_execution_time = 120 in php.ini or the PHP-FPM pool and restart PHP-FPM. 3. Check the web server and proxy timeouts as well (Nginx fastcgi_read_timeout, Apache Timeout/ProxyTimeout, CDN timeouts): they end a request regardless of the PHP setting. Plugins that run long jobs usually extend their own time limit, so this matters most when the host disables set_time_limit(). The value shown was read before this scan changed anything.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'opcache_disabled'        => array(
				'title'       => __( 'OPcache disabled', 'technical-site-auditor' ),
				'description' => __( 'PHP\'s OPcache is not active for web requests, so every page load compiles the PHP code again.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Ask your host to enable the Zend OPcache extension for the PHP version this site uses; most panels have a switch for it (cPanel: "Select PHP Version" - Extensions - opcache). On a server you manage: install the OPcache package for your PHP version, set opcache.enable=1, opcache.memory_consumption=128 (or more), opcache.max_accelerated_files=10000 and opcache.validate_timestamps=1 in php.ini, then restart PHP-FPM or the web server. Verify under Tools - Site Health - Info - Server, or with phpinfo().', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'gzip_disabled'           => array(
				'title'       => __( 'Text compression disabled', 'technical-site-auditor' ),
				'description' => __( 'The homepage was served without text compression (no gzip, Brotli, deflate or zstd Content-Encoding).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Turn on compression at the web server or CDN. Apache or LiteSpeed: add this to the .htaccess file in the web root, outside the "# BEGIN WordPress" block: <IfModule mod_deflate.c> AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml application/javascript application/json application/xml image/svg+xml </IfModule> (Apache needs mod_deflate; ask your host if it is not loaded). Nginx: in the http or server block set "gzip on;" and "gzip_types text/plain text/css application/javascript application/json application/xml image/svg+xml;" (text/html is always included), or enable Brotli if the module is installed, then reload Nginx. Behind Cloudflare or another CDN compression is normally done at the edge; check that it is not switched off there. Caching plugins such as WP Rocket, W3 Total Cache or LiteSpeed Cache can also write the Apache rules. Verify that the homepage response carries Content-Encoding: gzip, br or zstd.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'add_gzip_compression',
			),
			'http2_disabled'          => array(
				'title'       => __( 'HTTP/2 not enabled', 'technical-site-auditor' ),
				'description' => __( 'The HTTPS connection to this site negotiated HTTP/1.1. HTTP/2 or HTTP/3 loads pages with many files faster.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'This is a server setting. Ask your host to enable HTTP/2 (and HTTP/3 if offered); most managed hosts can switch it on in the panel. Both need HTTPS with a valid certificate. If the site is behind a CDN or reverse proxy, enable it there, because that is the endpoint visitors connect to. On a server you manage: Apache needs mod_http2 and "Protocols h2 http/1.1" in the SSL virtual host; Nginx needs "http2 on;" (1.25.1+) or "listen 443 ssl http2;" (older versions). Reload the server afterwards.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'server',
			),
			'ssl_expiring'            => array(
				'title'       => __( 'SSL certificate expiring soon', 'technical-site-auditor' ),
				'description' => __( 'The HTTPS certificate is close to its expiry date and has not been renewed at the usual point in its lifetime.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1. Find out who issues the certificate: the SSL/TLS page in your hosting panel, or your CDN dashboard. 2. Free Let\'s Encrypt/ACME certificates renew automatically when about a third of their lifetime is left; if this one is past that point, renewal is failing. Check the panel\'s AutoSSL or Let\'s Encrypt log (or run "certbot renew --dry-run" on your own server), make sure the domain\'s DNS still points at this server, and make sure /.well-known/acme-challenge/ is not redirected or blocked by a security plugin or .htaccess rule. 3. Paid certificates: renew with the certificate authority and install the new certificate in the panel. 4. Behind a CDN or proxy (e.g. Cloudflare) this check sees the edge certificate; renew it there and keep the origin certificate valid as well.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'server',
			),
			'ssl_certificate_invalid' => array(
				'title'       => __( 'SSL certificate invalid', 'technical-site-auditor' ),
				'description' => __( 'The HTTPS certificate served for this site has expired, is not yet valid, is issued for a different hostname, or could not be verified against the trusted root certificates that ship with WordPress.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the site in a browser and click the padlock or warning to see the certificate, or run the SSL Labs server test. Expired or not yet valid: renew or reissue it on your host\'s SSL/TLS page (and fix the automatic renewal, see "SSL certificate expiring soon"). Wrong hostname: issue a certificate that covers every hostname the site uses, normally both example.com and www.example.com. Self-signed or untrusted: replace it with a certificate from a public certificate authority (Let\'s Encrypt is free on most hosts). Could not be verified: install the full chain, meaning the certificate plus its intermediate certificate (Apache SSLCertificateFile and Nginx ssl_certificate must point at the fullchain file); browsers often hide this mistake, but API clients, payment gateways and webhooks fail on it. Behind a CDN or proxy, fix the edge certificate.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'server',
			),
			'tls_version_outdated'    => array(
				'title'       => __( 'Outdated TLS version', 'technical-site-auditor' ),
				'description' => __( 'The HTTPS connection to this site negotiated TLS 1.0 or TLS 1.1. Both versions are deprecated.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'This is a server setting, not a WordPress one: ask your host to enable TLS 1.2 and TLS 1.3 and disable TLS 1.0/1.1. On a server you manage, set the protocol list in the web server configuration (Apache: SSLProtocol -all +TLSv1.2 +TLSv1.3; Nginx: ssl_protocols TLSv1.2 TLSv1.3;) and reload. If the site is behind a CDN or proxy, change the minimum TLS version at the edge, because that is the endpoint visitors and this check connect to. Verify afterwards with the SSL Labs server test.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'server',
			),
			'wordpress_outdated'      => array(
				'title'       => __( 'WordPress outdated', 'technical-site-auditor' ),
				'description' => __( 'A newer version of WordPress is available.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Back up files and database, then go to Dashboard - Updates and click the update button for the version shown. Minor releases (for example 7.1.3 to 7.1.4) contain maintenance and security fixes: install them right away. WordPress installs them on its own unless automatic updates are disabled (see the "Auto-updates disabled" check). For a new major version (for example 7.0 to 7.1), update a staging copy first and check that your theme and important plugins support it. If there is no update button, file changes are blocked (DISALLOW_FILE_MODS in wp-config.php, or a host-managed install): update through your host\'s panel, with WP-CLI (wp core update) or by uploading the new files over SFTP.', 'technical-site-auditor' ),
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

		$this->deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) )
			? (int) $context['deadline']
			: time() + self::FALLBACK_BUDGET;

		$is_https = $this->context_is_https( $context );

		// Check 1: PHP version against the PHP project's lifecycle table.
		$php_issue = $this->check_php_version( phpversion() );
		if ( ! empty( $php_issue ) ) {
			$issues[] = $php_issue;
		}

		// Check 2: Memory limit, as configured before the scanner raised it.
		$memory_limit = $this->get_original_ini( $context, 'memory_limit' );
		$memory_bytes = $this->to_bytes( $memory_limit );
		$min_memory   = (int) $this->threshold( 'min_memory_mb', 256 ) * 1024 * 1024;

		// -1 (unlimited) converts to a negative/zero value and is skipped.
		if ( $memory_bytes > 0 && $memory_bytes < $min_memory ) {
			$details = array(
				'current'     => $memory_limit,
				'recommended' => (int) $this->threshold( 'min_memory_mb', 256 ) . 'M',
			);

			if ( defined( 'WP_MEMORY_LIMIT' ) ) {
				$details['wp_memory_limit'] = WP_MEMORY_LIMIT;
			}

			// Below 128M real pages run out of memory; between 128M and the
			// recommended value it is a recommendation, not a fault.
			if ( $memory_bytes >= 128 * 1024 * 1024 ) {
				$details['severity'] = 'notice';
			}

			$issues[] = $this->create_issue( 'memory_limit_low', home_url(), $details );
		}

		// Check 3: Max execution time, as configured before the scanner's own
		// set_time_limit(). 0 means unlimited (always the case on the CLI).
		$max_execution = (int) $this->get_original_ini( $context, 'max_execution_time' );
		$min_execution = (int) $this->threshold( 'min_execution_time', 60 );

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

		// Check 4: OPcache. The CLI SAPI (system-cron / WP-CLI scans) normally
		// runs without OPcache (opcache.enable_cli defaults to 0), which says
		// nothing about the PHP that serves visitors - skip there.
		if ( 'cli' !== PHP_SAPI ) {
			if ( function_exists( 'opcache_get_status' ) ) {
				$opcache_status = @opcache_get_status( false ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

				// opcache.restrict_api can make this return false even when
				// OPcache is enabled - state unknown, emit nothing.
				if ( is_array( $opcache_status ) && empty( $opcache_status['opcache_enabled'] ) ) {
					$issues[] = $this->create_issue( 'opcache_disabled', home_url() );
				}
			} elseif ( ! extension_loaded( 'Zend OPcache' ) ) {
				// Extension not loaded at all.
				$issues[] = $this->create_issue( 'opcache_disabled', home_url() );
			}
		}

		// Check 5: Text compression.
		if ( ! $this->past_deadline() ) {
			$compression = $this->check_gzip_enabled();

			if ( false === $compression['enabled'] ) {
				$details = array(
					'server' => $compression['server'],
				);

				// The fixer writes mod_deflate rules to .htaccess, which only
				// Apache and LiteSpeed read. Everywhere else it is manual work.
				if ( ! $this->is_htaccess_server( $compression['server'] ) ) {
					$details['fix_type'] = 'guided';
					$details['note']     = __( 'This server does not appear to be Apache or LiteSpeed, so .htaccess rules have no effect. Enable compression in the web server or CDN configuration.', 'technical-site-auditor' );
				}

				$issues[] = $this->create_issue( 'gzip_disabled', home_url(), $details );
			}
		}

		// Check 6: HTTP/2. Only meaningful over HTTPS (browsers speak HTTP/2
		// only over TLS). Decided from the home URL scheme / real request,
		// not is_ssl(), which is false in WP-CLI and behind TLS proxies.
		if ( $is_https && function_exists( 'curl_version' ) && ! $this->past_deadline() ) {
			$http2_enabled = $this->check_http2_enabled();

			if ( false === $http2_enabled ) {
				$issues[] = $this->create_issue( 'http2_disabled', home_url() );
			}
		}

		// Check 7: Certificate validity/expiry and negotiated TLS version. All
		// come from the same (cached) handshake. Local/dev sites with
		// self-signed certificates are skipped - they are expected there.
		if ( $is_https && ! $this->is_local_environment() && ! $this->past_deadline() ) {
			$issues = array_merge( $issues, $this->check_certificate() );
			$issues = array_merge( $issues, $this->check_tls_version() );
		}

		// Check 8: WordPress version.
		global $wp_version;
		$latest = $this->get_latest_wp_version();

		if ( $latest && version_compare( $wp_version, $latest, '<' ) && ! $this->minor_update_is_pending( $wp_version, $latest ) ) {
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
	 * Whether a maintenance release is still inside its automatic-update window.
	 *
	 * WordPress installs maintenance and security releases (7.1.4 to 7.1.5) by
	 * itself, usually within twelve hours. A scan in that window used to report
	 * the site as outdated although nothing was left for its owner to do. For
	 * 24 hours after this site first saw the release, and only while automatic
	 * minor updates are on, the finding is held back.
	 *
	 * @param string $current Running version.
	 * @param string $latest  Latest version offered.
	 * @return bool True when the update is expected to install itself.
	 */
	private function minor_update_is_pending( $current, $latest ) {
		$branch = static function ( $version ) {
			$parts = explode( '.', (string) $version );

			return ( isset( $parts[0] ) ? (int) $parts[0] : 0 ) . '.' . ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
		};

		if ( $branch( $current ) !== $branch( $latest ) ) {
			return false;
		}

		if ( ! self::minor_core_auto_updates_enabled() ) {
			return false;
		}

		$seen = get_option( 'wtsa_wp_latest_seen', array() );

		if ( ! is_array( $seen ) || ! isset( $seen['version'], $seen['time'] ) || $seen['version'] !== $latest ) {
			$seen = array(
				'version' => (string) $latest,
				'time'    => time(),
			);

			update_option( 'wtsa_wp_latest_seen', $seen, false );
		}

		return ( time() - (int) $seen['time'] ) < DAY_IN_SECONDS;
	}

	/**
	 * Whether this site installs minor core releases automatically.
	 *
	 * @return bool
	 */
	public static function minor_core_auto_updates_enabled() {
		if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
			return false;
		}

		if ( defined( 'WP_AUTO_UPDATE_CORE' ) && false === WP_AUTO_UPDATE_CORE ) {
			return false;
		}

		if ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'automatic_updater' ) ) {
			return false;
		}

		/** This filter is documented in wp-admin/includes/class-wp-automatic-updater.php */
		if ( apply_filters( 'automatic_updater_disabled', false ) ) {
			return false;
		}

		$enabled = 'enabled' === get_site_option( 'auto_update_core_minor', 'enabled' );

		/** This filter is documented in wp-admin/includes/class-core-upgrader.php */
		return (bool) apply_filters( 'allow_minor_auto_core_updates', $enabled );
	}

	/**
	 * Whether the scan's time budget is spent.
	 *
	 * @return bool True when no further network probe should be started.
	 */
	private function past_deadline() {
		return $this->deadline > 0 && time() > $this->deadline;
	}

	/**
	 * Whether the site is served over HTTPS.
	 *
	 * Prefers the scanner's verdict (home URL scheme plus a real request);
	 * falls back to the home URL scheme. Never is_ssl(), which describes the
	 * current request (false in WP-CLI/system cron and behind TLS proxies).
	 *
	 * @param array $context Scan context.
	 * @return bool True for HTTPS sites.
	 */
	private function context_is_https( $context ) {
		if ( is_array( $context ) && isset( $context['is_https'] ) ) {
			return (bool) $context['is_https'];
		}

		return 'https' === strtolower( (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) );
	}

	/**
	 * Read a PHP ini value as configured before the scanner changed it.
	 *
	 * Order: the scanner's snapshot ($context['original_ini']), then the
	 * php.ini value (get_cfg_var() is not affected by ini_set() or
	 * set_time_limit()), then the live value.
	 *
	 * @param array  $context Scan context.
	 * @param string $key     Ini key (memory_limit or max_execution_time).
	 * @return string Raw ini value.
	 */
	private function get_original_ini( $context, $key ) {
		if ( is_array( $context ) && isset( $context['original_ini'][ $key ] ) && is_scalar( $context['original_ini'][ $key ] ) ) {
			return (string) $context['original_ini'][ $key ];
		}

		$cfg = function_exists( 'get_cfg_var' ) ? get_cfg_var( $key ) : false;

		if ( false !== $cfg && '' !== $cfg && is_scalar( $cfg ) ) {
			return (string) $cfg;
		}

		return (string) ini_get( $key );
	}

	/**
	 * Convert a shorthand byte value (128M, 1G) to bytes.
	 *
	 * @param string $value Shorthand value.
	 * @return int Bytes; -1 or less for unlimited.
	 */
	private function to_bytes( $value ) {
		if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return (int) wp_convert_hr_to_bytes( $value );
		}

		$value = strtolower( trim( (string) $value ) );
		$bytes = (int) $value;

		if ( false !== strpos( $value, 'g' ) ) {
			$bytes *= 1024 * 1024 * 1024;
		} elseif ( false !== strpos( $value, 'm' ) ) {
			$bytes *= 1024 * 1024;
		} elseif ( false !== strpos( $value, 'k' ) ) {
			$bytes *= 1024;
		}

		return min( $bytes, PHP_INT_MAX );
	}

	/**
	 * PHP release lifecycle, per branch.
	 *
	 * Dates are the LAST day of each support phase, as published on
	 * https://www.php.net/supported-versions.php and
	 * https://www.php.net/eol.php (verified 2026-12-09; 8.6.0 was released 2026-11-19). Each branch gets two
	 * years of active support and two years of security-only support, ending
	 * on 31 December since PHP 8.1 (RFC "Release cycle update", 2024).
	 *
	 * Filterable so a site (or a future release of this plugin) can add a
	 * branch without code changes: add_filter( 'wtsa_php_lifecycle', ... ).
	 *
	 * @return array Map of 'major.minor' => array( 'active_end' => Y-m-d, 'security_end' => Y-m-d ).
	 */
	public function get_php_lifecycle() {
		$table = array(
			'7.4' => array(
				'active_end'   => '2021-11-28',
				'security_end' => '2022-11-28',
			),
			'8.0' => array(
				'active_end'   => '2022-11-26',
				'security_end' => '2023-11-26',
			),
			'8.1' => array(
				'active_end'   => '2023-11-25',
				'security_end' => '2025-12-31',
			),
			'8.2' => array(
				'active_end'   => '2024-12-31',
				'security_end' => '2026-12-31',
			),
			'8.3' => array(
				'active_end'   => '2025-12-31',
				'security_end' => '2027-12-31',
			),
			'8.4' => array(
				'active_end'   => '2026-12-31',
				'security_end' => '2028-12-31',
			),
			'8.5' => array(
				'active_end'   => '2027-12-31',
				'security_end' => '2029-12-31',
			),
			'8.6' => array(
				'active_end'   => '2028-12-31',
				'security_end' => '2030-12-31',
			),
		);

		$filtered = apply_filters( 'wtsa_php_lifecycle', $table );

		return is_array( $filtered ) ? $filtered : $table;
	}

	/**
	 * Classify a PHP version against the lifecycle table.
	 *
	 * @param string   $version PHP version (e.g. 8.3.14).
	 * @param int|null $now     Unix timestamp to evaluate at (default: now).
	 * @return array {
	 *     @type string $status       'active', 'security', 'eol' or 'unknown'.
	 *     @type string $branch       'major.minor'.
	 *     @type string $active_end   Y-m-d or ''.
	 *     @type string $security_end Y-m-d or ''.
	 *     @type array  $supported    Branches in active support at $now.
	 *     @type array  $security     Branches in security-only support at $now.
	 * }
	 */
	public function get_php_support_status( $version, $now = null ) {
		$now   = null === $now ? time() : (int) $now;
		$table = $this->get_php_lifecycle();

		$parts  = explode( '.', (string) $version );
		$branch = ( isset( $parts[0], $parts[1] ) ) ? (int) $parts[0] . '.' . (int) $parts[1] : (string) $version;

		$supported = array();
		$security  = array();
		$oldest    = null;
		$newest    = null;

		foreach ( $table as $row_branch => $row ) {
			$row_branch = (string) $row_branch;

			if ( ! is_array( $row ) || empty( $row['active_end'] ) || empty( $row['security_end'] ) ) {
				continue;
			}

			if ( null === $oldest || version_compare( $row_branch, $oldest, '<' ) ) {
				$oldest = $row_branch;
			}

			if ( null === $newest || version_compare( $row_branch, $newest, '>' ) ) {
				$newest = $row_branch;
			}

			$phase = $this->lifecycle_phase( $row, $now );

			if ( 'active' === $phase ) {
				$supported[] = $row_branch;
			} elseif ( 'security' === $phase ) {
				$security[] = $row_branch;
			}
		}

		usort( $supported, 'version_compare' );
		usort( $security, 'version_compare' );

		$result = array(
			'status'       => 'unknown',
			'branch'       => $branch,
			'active_end'   => '',
			'security_end' => '',
			'supported'    => $supported,
			'security'     => $security,
		);

		if ( isset( $table[ $branch ] ) && is_array( $table[ $branch ] ) && ! empty( $table[ $branch ]['security_end'] ) ) {
			$result['active_end']   = (string) $table[ $branch ]['active_end'];
			$result['security_end'] = (string) $table[ $branch ]['security_end'];
			$result['status']       = $this->lifecycle_phase( $table[ $branch ], $now );

			return $result;
		}

		// Older than anything in the table: certainly end of life.
		if ( null !== $oldest && version_compare( $branch, $oldest, '<' ) ) {
			$result['status'] = 'eol';
		} elseif ( null !== $newest && version_compare( $branch, $newest, '>' ) ) {
			// Newer than the table knows: a fresh release, treat as supported.
			$result['status'] = 'active';
		}

		return $result;
	}

	/**
	 * Lifecycle phase of one table row at a point in time.
	 *
	 * The published dates are inclusive: "security support until 31 Dec 2026"
	 * means fixes are still released on that day.
	 *
	 * @param array $row Lifecycle row.
	 * @param int   $now Unix timestamp.
	 * @return string 'active', 'security' or 'eol'.
	 */
	private function lifecycle_phase( $row, $now ) {
		$active_end   = strtotime( $row['active_end'] . ' 23:59:59 UTC' );
		$security_end = strtotime( $row['security_end'] . ' 23:59:59 UTC' );

		if ( $security_end && $now > $security_end ) {
			return 'eol';
		}

		if ( $active_end && $now > $active_end ) {
			return 'security';
		}

		return 'active';
	}

	/**
	 * Build the PHP version issue, if any.
	 *
	 * @param string $php_version Running PHP version.
	 * @return array Issue or empty array.
	 */
	private function check_php_version( $php_version ) {
		$status = $this->get_php_support_status( $php_version );

		if ( ! in_array( $status['status'], array( 'eol', 'security' ), true ) ) {
			return array();
		}

		$details = array(
			'version'     => $php_version,
			'branch'      => $status['branch'],
			'recommended' => ! empty( $status['supported'] )
				? 'PHP ' . implode( ', ', $status['supported'] )
				: __( 'the newest PHP release', 'technical-site-auditor' ),
		);

		if ( '' !== $status['security_end'] ) {
			$details['security_support_ends'] = $status['security_end'];
		}

		if ( 'eol' === $status['status'] ) {
			return $this->create_issue( 'php_version_eol', home_url(), $details );
		}

		// Security-only: urgent (warning) when security support ends within
		// the next 12 months, otherwise an early notice to plan the move.
		$security_end = strtotime( $status['security_end'] . ' 23:59:59 UTC' );

		if ( $security_end && ( $security_end - time() ) > YEAR_IN_SECONDS ) {
			$details['severity'] = 'notice';
		}

		return $this->create_issue( 'php_version_old', home_url(), $details );
	}

	/**
	 * Identify the web server software.
	 *
	 * $_SERVER is empty for SERVER_SOFTWARE in WP-CLI, so the homepage
	 * response's Server header is used as a second source.
	 *
	 * @param string $header_server Server header from the homepage response.
	 * @return string Server identification (may be empty).
	 */
	private function get_server_software( $header_server = '' ) {
		$software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';

		if ( '' === $software ) {
			$software = (string) $header_server;
		}

		return $software;
	}

	/**
	 * Whether a server reads .htaccess files (Apache, LiteSpeed/OpenLiteSpeed).
	 *
	 * @param string $software Server identification.
	 * @return bool True for .htaccess-capable servers.
	 */
	private function is_htaccess_server( $software ) {
		global $is_apache;

		if ( ! empty( $is_apache ) ) {
			return true;
		}

		return (bool) preg_match( '/apache|litespeed/i', (string) $software );
	}

	/**
	 * Check if text compression is enabled.
	 *
	 * @return array 'enabled' (true|false|null when unknown) and 'server'.
	 */
	private function check_gzip_enabled() {
		// zstd is advertised as well: a server that only compresses with zstd
		// would otherwise answer uncompressed and be reported as having no
		// compression at all. Only the Content-Encoding header is read here, so
		// a body PHP cannot decompress does not matter.
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'headers'             => array( 'Accept-Encoding' => 'gzip, deflate, br, zstd' ),
				'sslverify'           => false,
				'timeout'             => 10,
				'decompress'          => false,
				'limit_response_size' => 8 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'enabled' => null,
				'server'  => $this->get_server_software(),
			);
		}

		$server = $this->header_string( wp_remote_retrieve_header( $response, 'server' ) );
		$result = array(
			'enabled' => null,
			'server'  => $this->get_server_software( $server ),
		);

		// An error page says nothing about how real pages are served.
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 400 ) {
			return $result;
		}

		$encoding = $this->header_string( wp_remote_retrieve_header( $response, 'content-encoding' ) );

		// Content-Encoding is a comma-separated LIST, not a single token. It
		// is legitimately "gzip, gzip" when two layers each compress (PHP's
		// ob_gzhandler plus mod_deflate, or an origin plus a CDN), and it can
		// carry parameters.
		$tokens = preg_split( '/\s*,\s*/', strtolower( trim( $encoding ) ), -1, PREG_SPLIT_NO_EMPTY );

		$result['enabled'] = false;

		foreach ( (array) $tokens as $token ) {
			// Strip any parameter, e.g. "gzip;q=1.0".
			$token = trim( (string) strtok( $token, ';' ) );

			if ( in_array( $token, array( 'gzip', 'x-gzip', 'deflate', 'br', 'zstd', 'compress' ), true ) ) {
				$result['enabled'] = true;
				break;
			}
		}

		return $result;
	}

	/**
	 * Normalise a header value that may be an array (repeated header).
	 *
	 * @param mixed $value Header value.
	 * @return string Header value as a string.
	 */
	private function header_string( $value ) {
		if ( is_array( $value ) ) {
			return implode( ', ', array_map( 'strval', $value ) );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Check if HTTP/2 is enabled.
	 *
	 * @return bool|null True if enabled, false if HTTP/1.x, null if unknown.
	 */
	private function check_http2_enabled() {
		if ( ! function_exists( 'curl_version' ) || ! defined( 'CURL_VERSION_HTTP2' ) || ! defined( 'CURL_HTTP_VERSION_2_0' ) ) {
			return null;
		}

		$curl_info = curl_version();

		// The local cURL must speak HTTP/2 itself, or the result is meaningless.
		if ( ! isset( $curl_info['features'] ) || ! ( $curl_info['features'] & CURL_VERSION_HTTP2 ) ) {
			return null;
		}

		// WordPress's HTTP API (Requests) always asks for HTTP/1.1 and does not
		// report the negotiated protocol, so this probe needs its own handle.
		// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo, WordPress.WP.AlternativeFunctions.curl_curl_close
		$ch = curl_init( home_url( '/' ) );

		if ( false === $ch ) {
			return null;
		}

		curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, false );
		curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 0 );
		curl_setopt( $ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_2_0 );
		curl_setopt( $ch, CURLOPT_NOBODY, true );
		curl_setopt( $ch, CURLOPT_TIMEOUT, 10 );
		curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 5 );
		$ok = curl_exec( $ch );

		$http_version = (int) curl_getinfo( $ch, CURLINFO_HTTP_VERSION );
		curl_close( $ch );
		// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_getinfo, WordPress.WP.AlternativeFunctions.curl_curl_close

		if ( false === $ok || 0 === $http_version ) {
			return null;
		}

		return $http_version >= CURL_HTTP_VERSION_2_0;
	}

	/**
	 * Check certificate validity and expiry.
	 *
	 * The handshake is made WITHOUT peer verification so an expired,
	 * self-signed or mismatched certificate can still be read and reported;
	 * a second, verifying handshake (against WordPress's own CA bundle, so a
	 * PHP without openssl.cafile does not matter) tells whether the chain is
	 * trusted.
	 *
	 * @return array Issues found.
	 */
	private function check_certificate() {
		$issues = array();
		$probe  = $this->probe_tls();

		if ( ! is_array( $probe ) || null === $probe['valid_to'] ) {
			return $issues;
		}

		$now      = time();
		$host     = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$base     = array(
			'endpoint' => $host,
			'expires'  => gmdate( 'Y-m-d', (int) $probe['valid_to'] ),
			'issuer'   => $probe['issuer'],
			'note'     => __( 'Measured by opening a TLS connection to your own hostname. Behind a CDN or proxy this reports the edge certificate, not your origin server.', 'technical-site-auditor' ),
		);
		$problem  = '';
		$severity = 'critical';

		if ( $now > (int) $probe['valid_to'] ) {
			$problem = __( 'The certificate has expired.', 'technical-site-auditor' );
		} elseif ( null !== $probe['valid_from'] && $now < (int) $probe['valid_from'] ) {
			$problem = __( 'The certificate is not valid yet (check the server clock and the certificate dates).', 'technical-site-auditor' );
		} elseif ( ! empty( $probe['names'] ) && ! $this->certificate_matches_host( $probe['names'], $host ) ) {
			$problem = sprintf(
				/* translators: %s: list of host names on the certificate. */
				__( 'The certificate does not cover this hostname. It is issued for: %s', 'technical-site-auditor' ),
				implode( ', ', array_slice( $probe['names'], 0, 10 ) )
			);
		} elseif ( false === $probe['verified'] ) {
			if ( $probe['self_signed'] ) {
				$problem = __( 'The certificate is self-signed. Browsers do not trust it.', 'technical-site-auditor' );
			} else {
				$problem  = __( 'The certificate chain could not be verified against the trusted root certificates. The usual cause is a missing intermediate certificate (the server should send the full chain); an untrusted or private certificate authority is the other possibility.', 'technical-site-auditor' );
				$severity = 'warning';
			}
		}

		if ( '' !== $problem ) {
			$details             = $base;
			$details['problem']  = $problem;
			$details['severity'] = $severity;
			$issues[]            = $this->create_issue( 'ssl_certificate_invalid', home_url(), $details );

			return $issues;
		}

		// Not yet expired: is renewal overdue? ACME clients renew when about a
		// third of the lifetime is left; three days past that point means the
		// renewal is failing. Capped at 30 days so long-lived, manually renewed
		// certificates are not flagged months ahead, and always flagged below
		// 7 days.
		$days_remaining = (int) floor( ( (int) $probe['valid_to'] - $now ) / DAY_IN_SECONDS );
		$threshold      = 30;

		if ( null !== $probe['valid_from'] && (int) $probe['valid_to'] > (int) $probe['valid_from'] ) {
			$lifetime_days = ( (int) $probe['valid_to'] - (int) $probe['valid_from'] ) / DAY_IN_SECONDS;
			$threshold     = (int) floor( min( 30, ( $lifetime_days / 3 ) - 3 ) );
		}

		$threshold = max( 7, $threshold );

		// Short-lived certificates (Let's Encrypt's 6-day profile) would be
		// "expiring" from the day they are issued.
		if ( isset( $lifetime_days ) && $threshold >= $lifetime_days ) {
			$threshold = max( 1, (int) floor( $lifetime_days / 3 ) );
		}

		if ( $days_remaining < $threshold ) {
			$details                   = $base;
			$details['days_remaining'] = $days_remaining;

			if ( $days_remaining < 3 ) {
				$details['severity'] = 'critical';
			}

			$issues[] = $this->create_issue( 'ssl_expiring', home_url(), $details );
		}

		return $issues;
	}

	/**
	 * Whether a host name is covered by a certificate's names.
	 *
	 * Supports a single leading wildcard label (*.example.com covers
	 * www.example.com but not example.com or a.b.example.com).
	 *
	 * @param array  $names Certificate DNS names (SAN, or CN as fallback).
	 * @param string $host  Host name.
	 * @return bool True when covered.
	 */
	private function certificate_matches_host( $names, $host ) {
		$host = strtolower( rtrim( (string) $host, '.' ) );

		foreach ( (array) $names as $name ) {
			$name = strtolower( rtrim( trim( (string) $name ), '.' ) );

			if ( '' === $name ) {
				continue;
			}

			if ( $name === $host ) {
				return true;
			}

			if ( 0 === strpos( $name, '*.' ) ) {
				$suffix = substr( $name, 1 ); // ".example.com".
				$label  = substr( $host, 0, -strlen( $suffix ) );

				if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix && false === strpos( $label, '.' ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Check the TLS version the site's own HTTPS endpoint negotiates.
	 *
	 * The handshake always settles on the newest protocol both sides support,
	 * so a result of TLS 1.0/1.1 means the server offers nothing newer. To keep
	 * that inference honest the check is skipped when the local OpenSSL build is
	 * too old to offer TLS 1.2 itself - otherwise the client, not the server,
	 * would be the limiting factor. Nothing is emitted when the connection
	 * fails or the protocol cannot be read.
	 *
	 * @return array Issues found.
	 */
	private function check_tls_version() {
		$issues = array();

		// An OpenSSL build older than 1.0.1 cannot negotiate TLS 1.2, which
		// would make any "outdated" verdict about this server unprovable.
		if ( ! defined( 'OPENSSL_VERSION_NUMBER' ) || OPENSSL_VERSION_NUMBER < 0x10001000 ) {
			return $issues;
		}

		$probe = $this->probe_tls();

		if ( ! is_array( $probe ) || '' === $probe['protocol'] ) {
			return $issues;
		}

		$protocol = $probe['protocol'];

		// PHP reports "TLSv1", "TLSv1.1", "TLSv1.2", "TLSv1.3" (or SSLv3 on
		// very old endpoints). Only the deprecated ones are reported.
		if ( ! preg_match( '/^(?:SSLv[23]|TLSv1(?:\.1)?)$/i', $protocol ) ) {
			return $issues;
		}

		$issues[] = $this->create_issue(
			'tls_version_outdated',
			home_url(),
			array(
				'negotiated'  => $protocol,
				'recommended' => 'TLS 1.2 or TLS 1.3',
				'endpoint'    => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
				'note'        => __( 'Measured by opening a TLS connection to your own hostname. Behind a CDN or proxy this reports the edge, not your origin server.', 'technical-site-auditor' ),
			)
		);

		return $issues;
	}

	/**
	 * Open a TLS connection to the site's own HTTPS endpoint.
	 *
	 * The first handshake does not verify the peer, so the certificate can be
	 * read even when it is expired, self-signed or for another host. The
	 * result is cached for the request; a failed connection is cached as
	 * false so it is never retried within the same scan batch.
	 *
	 * @return array|false Probe result, or false when no connection was made.
	 */
	private function probe_tls() {
		if ( null !== self::$tls_probe ) {
			return self::$tls_probe;
		}

		self::$tls_probe = false;

		if ( ! function_exists( 'stream_socket_client' ) || ! function_exists( 'openssl_x509_parse' ) ) {
			return false;
		}

		$url = home_url( '/' );

		if ( 'https' !== strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ) ) {
			return false;
		}

		$host = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( '' === $host ) {
			return false;
		}

		$port = (int) wp_parse_url( $url, PHP_URL_PORT );

		if ( $port <= 0 ) {
			$port = 443;
		}

		$context = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'SNI_enabled'       => true,
					'peer_name'         => $host,
					'verify_peer'       => false,
					'verify_peer_name'  => false,
					'allow_self_signed' => true,
				),
			)
		);

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed handshake is a normal outcome here and must not warn.
		$socket = @stream_socket_client(
			"ssl://{$host}:{$port}",
			$errno,
			$errstr,
			self::TLS_PROBE_TIMEOUT,
			STREAM_CLIENT_CONNECT,
			$context
		);

		if ( ! $socket ) {
			return false;
		}

		$params = stream_context_get_params( $socket );
		$meta   = stream_get_meta_data( $socket );
		fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes a TLS socket, not a file.

		$result = array(
			'protocol'    => '',
			'valid_from'  => null,
			'valid_to'    => null,
			'names'       => array(),
			'issuer'      => '',
			'self_signed' => false,
			'verified'    => null,
		);

		if ( isset( $meta['crypto']['protocol'] ) && is_string( $meta['crypto']['protocol'] ) ) {
			$result['protocol'] = trim( $meta['crypto']['protocol'] );
		}

		if ( isset( $params['options']['ssl']['peer_certificate'] ) ) {
			$cert = openssl_x509_parse( $params['options']['ssl']['peer_certificate'] );

			if ( is_array( $cert ) ) {
				if ( isset( $cert['validTo_time_t'] ) ) {
					$result['valid_to'] = (int) $cert['validTo_time_t'];
				}

				if ( isset( $cert['validFrom_time_t'] ) ) {
					$result['valid_from'] = (int) $cert['validFrom_time_t'];
				}

				$result['names']  = $this->get_certificate_names( $cert );
				$result['issuer'] = $this->dn_to_string( isset( $cert['issuer'] ) ? $cert['issuer'] : array() );

				$subject               = $this->dn_to_string( isset( $cert['subject'] ) ? $cert['subject'] : array() );
				$result['self_signed'] = ( '' !== $subject && $subject === $result['issuer'] );
			}
		}

		// Second handshake with verification, unless the deadline is spent.
		if ( null !== $result['valid_to'] && ! $this->past_deadline() ) {
			$result['verified'] = $this->verify_tls( $host, $port );
		}

		self::$tls_probe = $result;

		return $result;
	}

	/**
	 * Make a verifying TLS handshake.
	 *
	 * Uses the CA bundle that ships with WordPress, so a PHP build without a
	 * configured openssl.cafile does not produce a false "untrusted".
	 *
	 * @param string $host Host name.
	 * @param int    $port Port.
	 * @return bool|null True when verified, false when verification failed, null if unknown.
	 */
	private function verify_tls( $host, $port ) {
		$ssl = array(
			'SNI_enabled'      => true,
			'peer_name'        => $host,
			'verify_peer'      => true,
			'verify_peer_name' => false, // Host name is checked separately.
		);

		$bundle = ABSPATH . WPINC . '/certificates/ca-bundle.crt';

		if ( is_readable( $bundle ) ) {
			$ssl['cafile'] = $bundle;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a failed handshake is a normal outcome here and must not warn.
		$socket = @stream_socket_client(
			"ssl://{$host}:{$port}",
			$errno,
			$errstr,
			self::TLS_PROBE_TIMEOUT,
			STREAM_CLIENT_CONNECT,
			stream_context_create( array( 'ssl' => $ssl ) )
		);

		if ( $socket ) {
			fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- closes a TLS socket, not a file.
			return true;
		}

		// errno 0 with an empty message is a TLS-level failure; a numeric
		// errno is a network failure (timeout, refused) and proves nothing.
		return ( 0 === (int) $errno ) ? false : null;
	}

	/**
	 * DNS names on a parsed certificate (subjectAltName, else CN).
	 *
	 * @param array $cert openssl_x509_parse() result.
	 * @return array Names.
	 */
	private function get_certificate_names( $cert ) {
		$names = array();

		if ( ! empty( $cert['extensions']['subjectAltName'] ) && is_string( $cert['extensions']['subjectAltName'] ) ) {
			foreach ( explode( ',', $cert['extensions']['subjectAltName'] ) as $entry ) {
				$entry = trim( $entry );

				if ( 0 === stripos( $entry, 'DNS:' ) ) {
					$names[] = trim( substr( $entry, 4 ) );
				}
			}
		}

		if ( empty( $names ) && isset( $cert['subject']['CN'] ) ) {
			$cn      = $cert['subject']['CN'];
			$names[] = is_array( $cn ) ? (string) reset( $cn ) : (string) $cn;
		}

		return array_values( array_filter( $names ) );
	}

	/**
	 * Flatten a distinguished-name array for comparison and display.
	 *
	 * @param array $dn DN parts.
	 * @return string DN string.
	 */
	private function dn_to_string( $dn ) {
		if ( ! is_array( $dn ) ) {
			return '';
		}

		$parts = array();

		foreach ( $dn as $key => $value ) {
			if ( is_array( $value ) ) {
				$value = implode( '+', array_map( 'strval', $value ) );
			}

			$parts[] = $key . '=' . $value;
		}

		return implode( ', ', $parts );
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

		if ( $this->past_deadline() ) {
			return null;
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
