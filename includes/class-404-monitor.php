<?php
/**
 * 404 monitor: a log of "not found" answers given to real visits.
 *
 * Both builds. Loaded on the light visitor path (WTSA_Core::init_frontend())
 * with nothing else from the plugin present, so this file uses WordPress and
 * PHP only - no scanner, no database layer, no checker.
 *
 * What it does on a visitor request: one callback on template_redirect, late
 * (HOOK_PRIORITY, so a redirect plugin, redirect_canonical(),
 * wp_old_slug_redirect() and core's /login and /admin redirects have all
 * had their turn), that returns at once
 * unless is_404(). For a 404 it filters probe junk without touching the
 * database, then writes ONE row per path to {prefix}wtsa_404_log
 * (INSERT ... ON DUPLICATE KEY UPDATE).
 *
 * Privacy: no IP address and no user agent is ever stored. See visitor_hash()
 * and the comment on log_hit() for how "at least 2 distinct visitors" is
 * counted without keeping either.
 *
 * Times are stored in UTC (gmdate()), unlike the scan tables which use site
 * time; convert with get_gmt_from_date() before comparing the two.
 *
 * @package WTSA
 * @since   3.4.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_404_Monitor class.
 */
class WTSA_404_Monitor {

	/**
	 * Priority on template_redirect: after everything that may still answer
	 * the request with a redirect - a redirect plugin, redirect_canonical()
	 * and wp_old_slug_redirect() (10), and core's
	 * wp_redirect_admin_locations() (1000: /login, /admin, /dashboard).
	 * What reaches this callback is a 404 the visitor is about to see.
	 */
	const HOOK_PRIORITY = 9999;

	/**
	 * First database schema version that has the log table.
	 */
	const MIN_DB_VERSION = '7';

	/**
	 * Most rows the log keeps; the least-hit, oldest rows go first.
	 */
	const MAX_ROWS = 5000;

	/**
	 * Rows not seen for this many days are pruned by the daily cron.
	 */
	const RETENTION_DAYS = 30;

	/**
	 * Ignored rows are a choice, not log data: they are kept longer so the
	 * choice survives a quiet month, but not for ever.
	 */
	const IGNORED_RETENTION_DAYS = 180;

	/**
	 * Longest normalised path (bytes, percent-encoded) that is logged.
	 */
	const MAX_PATH_LENGTH = 512;

	/**
	 * Most path segments a logged path may have.
	 */
	const MAX_SEGMENTS = 10;

	/**
	 * Logged 404s per visitor hash inside RATE_WINDOW seconds.
	 */
	const RATE_LIMIT = 10;

	/**
	 * Rate-limit window in seconds.
	 */
	const RATE_WINDOW = 300;

	/**
	 * Visitors counted per window when the counters share one transient
	 * (no persistent object cache).
	 */
	const RATE_MAX_VISITORS = 300;

	/**
	 * Thresholds of the four_oh_four_hits check: hits classified human, and
	 * distinct visitors.
	 */
	const MIN_HUMAN_HITS = 3;
	const MIN_VISITORS   = 2;

	/**
	 * Row states.
	 */
	const STATUS_OPEN       = 0;
	const STATUS_IGNORED    = 1;
	const STATUS_REDIRECTED = 2;

	/**
	 * Option holding today's random salt for the visitor hash.
	 */
	const SALT_OPTION = 'wtsa_404_salt';

	/**
	 * Whether init() already ran.
	 *
	 * @var bool
	 */
	private static $initialized = false;

	/**
	 * Register the hooks. Safe to call from both load paths.
	 *
	 * @return void
	 */
	public static function init() {
		if ( self::$initialized ) {
			return;
		}

		self::$initialized = true;

		add_action( 'template_redirect', array( __CLASS__, 'maybe_log' ), self::HOOK_PRIORITY );

		// Retention, on the plugin's existing daily cron event.
		add_action( 'wtsa_cleanup_logs', array( __CLASS__, 'prune' ) );
	}

	// =========================================================================
	// PURE HELPERS (no WordPress, unit-tested standalone)
	// =========================================================================

	/**
	 * Normalise a request URI to the one form a path is stored and compared in.
	 *
	 * Query string and fragment are dropped, the path is percent-DECODED once
	 * and then re-encoded per segment with rawurlencode(). Browsers send
	 * /%C3%A5%C3%A4%C3%B6-sida/, WordPress stores /%c3%a5%c3%a4%c3%b6-sida/
	 * and a hand-typed link says /åäö-sida/: all three become
	 * /%C3%A5%C3%A4%C3%B6-sida. The stored form is plain ASCII, so the hash
	 * and the unique key do not depend on the table's collation.
	 *
	 * Repeated slashes are collapsed and the trailing slash is dropped (/a and
	 * /a/ are one address to a visitor). Case is kept.
	 *
	 * @param string $request_uri REQUEST_URI, a path or a full URL.
	 * @return string Normalised path starting with "/", or '' when the input
	 *                is not a usable path (invalid UTF-8, control characters).
	 */
	public static function normalize_path( $request_uri ) {
		$uri = (string) $request_uri;

		// A proxy may hand over the absolute form ("GET http://host/path").
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*://[^/?\#]*#i', $uri, $m ) ) {
			$uri = (string) substr( $uri, strlen( $m[0] ) );
		}

		$path = (string) substr( $uri, 0, strcspn( $uri, '?#' ) );

		if ( '' === $path || '/' !== $path[0] ) {
			$path = '/' . $path;
		}

		$decoded = rawurldecode( $path );

		// Not UTF-8, or control characters (a NUL, a line break): never a page.
		if ( 1 !== preg_match( '//u', $decoded ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $decoded ) ) {
			return '';
		}

		$decoded = (string) preg_replace( '#/{2,}#', '/', $decoded );

		if ( strlen( $decoded ) > 1 ) {
			$decoded = rtrim( $decoded, '/' );
		}

		if ( '' === $decoded ) {
			$decoded = '/';
		}

		return implode( '/', array_map( 'rawurlencode', explode( '/', $decoded ) ) );
	}

	/**
	 * A stored path in readable form (/åäö-sida instead of /%C3%A5...).
	 *
	 * @param string $path Normalised path.
	 * @return string
	 */
	public static function display_path( $path ) {
		return rawurldecode( (string) $path );
	}

	/**
	 * Whether a normalised path is probe junk rather than a page someone
	 * meant to visit: script and backup-file probes, dotfiles, WordPress
	 * system paths, login variants, well-known scanner targets, files that
	 * browsers and crawlers request on their own, injection attempts, and
	 * paths too long or too deep to be a real address.
	 *
	 * "Query-only" requests (/?p=123, /?author=9) normalise to the site root;
	 * the root itself is junk here, and maybe_log() also drops the home path
	 * of a sub-directory install.
	 *
	 * @param string $path Normalised path (normalize_path()).
	 * @return bool
	 */
	public static function is_junk_path( $path ) {
		$path = (string) $path;

		if ( '' === $path || '/' === $path || strlen( $path ) > self::MAX_PATH_LENGTH ) {
			return true;
		}

		$decoded  = strtolower( rawurldecode( $path ) );
		$segments = explode( '/', trim( $decoded, '/' ) );

		if ( count( $segments ) > self::MAX_SEGMENTS ) {
			return true;
		}

		// Injection and traversal attempts; none of these is part of a slug.
		if ( false !== strpos( $decoded, '..' ) || 1 === preg_match( '/[<>"\'{}$|;\\\\^`*=()\[\]]/', $decoded ) ) {
			return true;
		}

		// WordPress system paths and login variants, wherever they sit in the
		// path (/blog/wp-login.php, /old/wp-admin/, /wp-content/plugins/x/...).
		if ( 1 === preg_match( '#(^|/)(wp-admin|wp-content|wp-includes|wp-json|wp-login|wp-signup|wp-register|wp-config|wp-cron|wp-activate|wp-trackback|wp-comments-post|wp-links-opml|wp-mail|wp-load|wp-settings|wp-blog-header|xmlrpc|wlwmanifest)#', $decoded ) ) {
			return true;
		}

		// This plugin's own 404 probe (WTSA_Checker_404).
		if ( false !== strpos( $decoded, 'tsa-nonexistent-page-test-' ) ) {
			return true;
		}

		// Whole segments only, and only names no page would carry: ordinary
		// words that scanners also try (backup, manager, console, shell,
		// vendor) are left out on purpose - they are plausible slugs.
		$scanner_segments = array(
			'cgi-bin', 'phpmyadmin', 'pma', 'myadmin', 'mysqladmin', 'dbadmin', 'adminer', 'phpinfo', 'phpunit',
			'node_modules', 'autodiscover', 'actuator', 'solr', 'boaform', 'hnap1', 'owa', 'ecp',
			'telescope', '_ignition', '_profiler', 'server-status', 'server-info', 'cdn-cgi', 'administrator',
			'webdav', 'jenkins', 'wso', 'c99', 'r57', 'filemanager', 'fckeditor', 'kcfinder', 'elfinder',
			'mifs', 'geoserver', 'struts', 'jmx-console', 'web-inf', 'meta-inf', 'id_rsa', 'passwd',
		);

		$own_requests = array(
			'favicon.ico', 'robots.txt', 'ads.txt', 'app-ads.txt', 'humans.txt', 'security.txt', 'llms.txt',
			'browserconfig.xml', 'crossdomain.xml', 'manifest.json', 'site.webmanifest', 'sw.js',
			'service-worker.js', 'serviceworker.js', 'apple-app-site-association', 'assetlinks.json',
		);

		foreach ( $segments as $segment ) {
			// Dotfiles and dot-directories: .env, .git, .well-known, .DS_Store.
			if ( '' === $segment || '.' === $segment[0] ) {
				return true;
			}

			if ( in_array( $segment, $scanner_segments, true ) ) {
				return true;
			}
		}

		$last = (string) end( $segments );

		if ( in_array( $last, $own_requests, true )
			|| 0 === strpos( $last, 'apple-touch-icon' )
			|| 0 === strpos( $last, 'favicon' )
			|| 1 === preg_match( '/^(wp-)?sitemap[a-z0-9_\-]*\.(xml|xsl|xml\.gz)$/', $last )
		) {
			return true;
		}

		// Script, configuration, key, database and archive files. No page has
		// such an extension, and a missing one is never worth a redirect.
		if ( 1 === preg_match( '/\.(php\d?|phtml|phar|asp|aspx|ashx|asmx|jsp|jspx|jspa|do|action|cgi|pl|py|rb|sh|bash|exe|dll|bat|cmd|env|ini|conf|config|cfg|yml|yaml|toml|lock|sql|sqlite|sqlite3|db|mdb|bak|backup|old|orig|save|swp|tmp|temp|log|pem|key|crt|cer|p12|pfx|ppk|zip|tar|gz|tgz|bz2|rar|7z|map|inc|tpl|git|svn|htaccess|htpasswd)$/', $last ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Classify a user agent as 'human' or 'bot'.
	 *
	 * A small heuristic, not a bot database: a browser says "Mozilla/" plus
	 * an engine and names no crawler, library or monitoring word. Anything
	 * else - an empty string included - is a bot. A wrong "human" only
	 * matters together with the visit thresholds of the check.
	 *
	 * @param string $user_agent User-Agent header.
	 * @return string 'human' or 'bot'.
	 */
	public static function classify_ua( $user_agent ) {
		$ua = strtolower( trim( (string) $user_agent ) );

		if ( '' === $ua || 0 !== strpos( $ua, 'mozilla/' ) ) {
			return 'bot';
		}

		// Cubot is a phone brand; its user agent would trip the word "bot".
		$probe = str_replace( 'cubot', '', $ua );

		if ( 1 === preg_match( '/bot|crawl|spider|slurp|scan|fetch|monitor|check|curl|wget|python|java\/|go-http|okhttp|libwww|httpclient|http_request|axios|node-fetch|undici|guzzle|headless|phantom|puppeteer|playwright|selenium|lighthouse|pagespeed|pingdom|uptime|gtmetrix|statuscake|site24x7|datadog|newrelic|facebookexternalhit|facebookcatalog|meta-external|whatsapp|telegram|skypeuripreview|preview|embedly|feedly|feedfetcher|validator|archive|scrapy|semrush|ahrefs|google-|googleother|apis-google|mediapartners|bingpreview|yandex|baidu|duckduck|bytespider|gptbot|chatgpt|claude|anthropic|perplexity|ccbot|wordpress\/|postman|insomnia|nmap|nikto|sqlmap|zgrab|masscan|nuclei|censys|expanse|wtsa/', $probe ) ) {
			return 'bot';
		}

		if ( 1 !== preg_match( '/applewebkit|gecko|chrome|safari|firefox|edg|opr\/|trident/', $ua ) ) {
			return 'bot';
		}

		return 'human';
	}

	/**
	 * The host of a referer, and nothing else of it.
	 *
	 * The path and query of a referer can carry personal data (search terms,
	 * tokens, e-mail addresses); the host is enough to tell where a broken
	 * link lives.
	 *
	 * @param string $referer Referer header.
	 * @return string Lower-case host without port, or ''.
	 */
	public static function referer_host( $referer ) {
		$referer = trim( (string) $referer );

		if ( '' === $referer || 1 !== preg_match( '#^https?://#i', $referer ) ) {
			return '';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper, must run without WordPress; PHP 7.4+ parses this consistently.
		$host = parse_url( $referer, PHP_URL_HOST );
		$host = is_string( $host ) ? strtolower( $host ) : '';

		if ( '' === $host || strlen( $host ) > 191 || 1 !== preg_match( '/^[a-z0-9.\-]+$/', $host ) ) {
			return '';
		}

		return $host;
	}

	/**
	 * The pseudonym a visitor is counted under.
	 *
	 * A keyed hash (HMAC-SHA-256, cut to 16 hex characters) of IP address and
	 * user agent. The key is a random salt that exists for one UTC day only
	 * (daily_salt()): once it is replaced, yesterday's hashes cannot be
	 * recomputed from an IP address by anyone, this plugin included.
	 *
	 * @param string $ip         IP address.
	 * @param string $user_agent User-Agent header.
	 * @param string $salt       Today's salt.
	 * @return string 16 hex characters.
	 */
	public static function visitor_hash( $ip, $user_agent, $salt ) {
		return substr( hash_hmac( 'sha256', (string) $ip . '|' . (string) $user_agent, (string) $salt ), 0, 16 );
	}

	// =========================================================================
	// STATE
	// =========================================================================

	/**
	 * The log table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;

		return $wpdb->prefix . 'wtsa_404_log';
	}

	/**
	 * Whether the schema that has the table was installed.
	 *
	 * One autoloaded option, no query: the visitor path asks this before it
	 * writes, so a site that updated the plugin files but has not loaded
	 * wp-admin (which runs the migration) yet never queries a missing table.
	 *
	 * @return bool
	 */
	public static function table_ready() {
		return version_compare( (string) get_option( 'wtsa_db_version', '0' ), self::MIN_DB_VERSION, '>=' );
	}

	/**
	 * Whether the log is switched on (Settings → Advanced, default on).
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( 'wtsa_settings', array() );
		$enabled  = ! is_array( $settings ) || ! isset( $settings['monitor_404'] ) || ! empty( $settings['monitor_404'] );

		/**
		 * Filter whether 404 answers to visitors are logged.
		 *
		 * @since 3.4.0
		 *
		 * @param bool $enabled Whether the 404 log is on.
		 */
		return (bool) apply_filters( 'wtsa_404_log_enabled', $enabled );
	}

	/**
	 * Today's salt for visitor_hash(): random, stored for one UTC day, then
	 * overwritten. Not derived from anything, so it cannot be rebuilt later.
	 *
	 * @return string
	 */
	private static function daily_salt() {
		$today  = gmdate( 'Y-m-d' );
		$stored = get_option( self::SALT_OPTION );

		if ( is_array( $stored ) && isset( $stored['day'], $stored['salt'] ) && $today === $stored['day'] && is_string( $stored['salt'] ) && '' !== $stored['salt'] ) {
			return $stored['salt'];
		}

		$salt = function_exists( 'wp_generate_password' ) ? wp_generate_password( 32, false ) : md5( uniqid( (string) wp_rand(), true ) );

		update_option(
			self::SALT_OPTION,
			array(
				'day'  => $today,
				'salt' => $salt,
			),
			false
		);

		return $salt;
	}

	/**
	 * Whether the request comes from this plugin or from WordPress itself
	 * rather than from a visitor: the scanner (its user agent is the
	 * 'user_agent' setting, default "WTSA Bot/<version>"), the external link
	 * checker, and every loopback made through the WordPress HTTP API
	 * ("WordPress/<version>; <url>" - the 404 checker's own probe, cron
	 * spawns, pingbacks).
	 *
	 * @param string $user_agent User-Agent header.
	 * @return bool
	 */
	private static function is_own_request( $user_agent ) {
		$user_agent = (string) $user_agent;

		if ( false !== stripos( $user_agent, 'WTSA Bot' ) || false !== stripos( $user_agent, 'WTSA Link Checker' ) || 0 === stripos( $user_agent, 'WordPress/' ) ) {
			return true;
		}

		$settings = get_option( 'wtsa_settings', array() );

		return is_array( $settings ) && ! empty( $settings['user_agent'] ) && is_string( $settings['user_agent'] ) && $user_agent === $settings['user_agent'];
	}

	// =========================================================================
	// LOGGING (visitor requests)
	// =========================================================================

	/**
	 * template_redirect: log this request when it is a 404 worth knowing about.
	 *
	 * @return void
	 */
	public static function maybe_log() {
		if ( ! is_404() ) {
			return;
		}

		// Only page views. template_redirect does not fire for admin, AJAX,
		// cron or REST requests; the checks are here so that stays true if a
		// plugin runs the template loader from one of them.
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST )
			|| ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST )
			|| is_feed() || is_robots() || is_trackback() || is_preview()
			|| ( function_exists( 'is_favicon' ) && is_favicon() )
			|| ( function_exists( 'is_customize_preview' ) && is_customize_preview() )
		) {
			return;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'GET' !== $method && 'HEAD' !== $method ) {
			return;
		}

		// A browser prefetching a link is not a visit.
		foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ' ) as $header ) {
			if ( isset( $_SERVER[ $header ] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ), 'pre' ) ) {
				return;
			}
		}

		if ( ! self::is_enabled() || ! self::table_ready() ) {
			return;
		}

		// Not sanitize_text_field(): it strips every %xx sequence, and the
		// encoded form is exactly what has to survive (/om-%C3%B6ss/).
		// normalize_path() validates and re-encodes; the result is only ever
		// stored through $wpdb->prepare() and printed through esc_html().
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$path        = self::normalize_path( $request_uri );

		if ( self::is_junk_path( $path ) ) {
			return;
		}

		// The home path of a sub-directory install: a "query-only" request.
		$home_path = self::normalize_path( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) );

		if ( $path === $home_path ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared and hashed, never stored or printed.
		$user_agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( (string) wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 512 ) : '';

		if ( self::is_own_request( $user_agent ) ) {
			return;
		}

		// Editors and administrators looking at drafts, trashed pages and
		// previews are not visitors.
		if ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			return;
		}

		/**
		 * Filter whether this 404 is left out of the log.
		 *
		 * @since 3.4.0
		 *
		 * @param bool   $skip Whether to skip the request. Default false.
		 * @param string $path Normalised path (percent-encoded, no trailing slash).
		 */
		if ( apply_filters( 'wtsa_404_log_skip', false, $path ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- reduced to a validated host name by referer_host().
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? (string) wp_unslash( $_SERVER['HTTP_REFERER'] ) : '';

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- hashed with today's salt, never stored or printed.
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';

		/**
		 * Filter the IP address the visitor hash is built from.
		 *
		 * Default REMOTE_ADDR. A site behind a proxy or CDN that does not
		 * restore the visitor address sees one address for everybody; it can
		 * return the forwarded address here. The value is hashed, not stored.
		 *
		 * @since 3.4.0
		 *
		 * @param string $ip IP address.
		 */
		$ip = (string) apply_filters( 'wtsa_404_visitor_ip', $ip );

		self::log_hit(
			$path,
			self::referer_host( $referer ),
			self::classify_ua( $user_agent ),
			self::visitor_hash( $ip, $user_agent, self::daily_salt() )
		);
	}

	/**
	 * Count this hit against the visitor's limit (RATE_LIMIT logged 404s per
	 * RATE_WINDOW seconds) and say whether it may be logged.
	 *
	 * With a persistent object cache the counter lives there, per visitor.
	 * Without one it would be a database write per visitor, and a probe from
	 * tens of thousands of addresses would leave as many rows behind - so
	 * all counters of the current window share ONE transient, limited to
	 * RATE_MAX_VISITORS visitors. Past that number nothing more is logged
	 * until the window ends: a site under that kind of probing has nothing
	 * to learn from the log anyway. Two requests at the same moment can lose
	 * a count; for a rate limit that is good enough.
	 *
	 * @param string $visitor Visitor hash.
	 * @return bool
	 */
	private static function within_rate_limit( $visitor ) {
		if ( wp_using_ext_object_cache() ) {
			$count = (int) wp_cache_get( $visitor, 'wtsa_404_rl' );

			if ( $count >= self::RATE_LIMIT ) {
				return false;
			}

			if ( 0 === $count ) {
				wp_cache_set( $visitor, 1, 'wtsa_404_rl', self::RATE_WINDOW );
			} else {
				wp_cache_incr( $visitor, 1, 'wtsa_404_rl' );
			}

			return true;
		}

		$now    = time();
		$window = get_transient( 'wtsa_404_rate' );

		if ( ! is_array( $window ) || ! isset( $window['t'], $window['v'] ) || ! is_array( $window['v'] ) || ( $now - (int) $window['t'] ) >= self::RATE_WINDOW ) {
			$window = array(
				't' => $now,
				'v' => array(),
			);
		}

		$key   = substr( (string) $visitor, 0, 16 );
		$count = isset( $window['v'][ $key ] ) ? (int) $window['v'][ $key ] : 0;

		if ( $count >= self::RATE_LIMIT || ( 0 === $count && count( $window['v'] ) >= self::RATE_MAX_VISITORS ) ) {
			return false;
		}

		$window['v'][ $key ] = $count + 1;

		set_transient( 'wtsa_404_rate', $window, max( 1, self::RATE_WINDOW - ( $now - (int) $window['t'] ) ) );

		return true;
	}

	/**
	 * Count one 404 hit.
	 *
	 * How distinct visitors are counted without storing who they were:
	 *
	 * - The row keeps ONE visitor hash (visitor_hash), the hash of the first
	 *   human visitor, and a counter (visitors) that only knows 0, 1 and
	 *   2 ("two or more").
	 * - A human hit with a different hash moves the counter from 1 to 2, and
	 *   in the same statement the stored hash is erased: from then on the
	 *   row holds no visitor data at all. That is all the check needs
	 *   ("at least 2 distinct visitors"), so nothing more is kept.
	 * - The hash is keyed with a random salt that lives for one UTC day
	 *   (daily_salt()). A hash left over from an earlier day can therefore
	 *   never match again: the same person coming back on another day counts
	 *   as a second visitor. That over-count is the price of not being able
	 *   to recognise anyone across days, and it is deliberate.
	 * - Bot hits never touch the visitor columns.
	 *
	 * The per-visitor rate limit is a transient keyed by the same hash, so it
	 * expires with the window and never outlives the day's salt.
	 *
	 * @param string $path         Normalised path.
	 * @param string $referer_host Referer host or ''.
	 * @param string $ua_class     'human' or 'bot'.
	 * @param string $visitor      Visitor hash.
	 * @return bool Whether the hit was written.
	 */
	private static function log_hit( $path, $referer_host, $ua_class, $visitor ) {
		global $wpdb;

		if ( ! self::within_rate_limit( $visitor ) ) {
			return false;
		}

		$table = self::table();
		$now   = gmdate( 'Y-m-d H:i:s' );
		$human = 'human' === $ua_class ? 1 : 0;

		// A missing table (dropped out of band) must not print a database
		// error into a visitor's 404 page.
		$suppress = $wpdb->suppress_errors( true );

		// MySQL and MariaDB evaluate the assignments of ON DUPLICATE KEY
		// UPDATE left to right, each one seeing the values already assigned:
		// "visitors" is decided from the OLD visitor_hash, then visitor_hash
		// is decided from the NEW visitors.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				"INSERT INTO {$table}
					(path_hash, path, referer_host, ua_class, first_seen, last_seen, hits, human_hits, visitors, visitor_hash, status)
				VALUES (%s, %s, %s, %s, %s, %s, 1, %d, %d, %s, 0)
				ON DUPLICATE KEY UPDATE
					hits = hits + 1,
					human_hits = human_hits + %d,
					visitors = CASE
						WHEN %d = 0 THEN visitors
						WHEN visitors = 0 THEN 1
						WHEN visitors = 1 AND visitor_hash <> %s THEN 2
						ELSE visitors END,
					visitor_hash = CASE
						WHEN %d = 0 THEN visitor_hash
						WHEN visitors >= 2 THEN ''
						WHEN visitor_hash = '' THEN %s
						ELSE visitor_hash END,
					ua_class = CASE WHEN %d = 1 THEN 'human' ELSE ua_class END,
					referer_host = CASE WHEN %s <> '' THEN %s ELSE referer_host END,
					last_seen = %s,
					status = CASE WHEN status = %d THEN %d ELSE status END",
				md5( $path ),
				$path,
				$referer_host,
				$ua_class,
				$now,
				$now,
				$human,
				$human,
				$human ? $visitor : '',
				$human,
				$human,
				$visitor,
				$human,
				$visitor,
				$human,
				$referer_host,
				$referer_host,
				$now,
				// Still a 404 although a redirect was created for it: the
				// rule was deleted or does not match, so the row is open again.
				self::STATUS_REDIRECTED,
				self::STATUS_OPEN
			)
		);

		// 1 = a new row was inserted (2 = an existing one was updated).
		if ( 1 === $result ) {
			self::enforce_cap();
		}

		$wpdb->suppress_errors( $suppress );

		return false !== $result;
	}

	/**
	 * Keep the table at MAX_ROWS: when a new row pushes it over, the rows
	 * with the fewest human hits, then the fewest hits, then the oldest, are
	 * dropped - a few more than needed, so the count is not checked against
	 * the limit on every single insert that follows. Ignored rows stay.
	 *
	 * @return void
	 */
	private static function enforce_cap() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		if ( $count <= self::MAX_ROWS ) {
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE status <> %d ORDER BY human_hits ASC, hits ASC, last_seen ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::STATUS_IGNORED,
				$count - self::MAX_ROWS + 50
			)
		);
	}

	/**
	 * Daily cron: drop rows not seen for RETENTION_DAYS (ignored rows:
	 * IGNORED_RETENTION_DAYS), and erase visitor hashes of earlier days -
	 * their salt is gone, so they can no longer be compared with anything.
	 *
	 * @return void
	 */
	public static function prune() {
		global $wpdb;

		if ( ! self::table_ready() ) {
			return;
		}

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$table} WHERE ( status <> %d AND last_seen < %s ) OR ( status = %d AND last_seen < %s )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::STATUS_IGNORED,
				gmdate( 'Y-m-d H:i:s', time() - self::RETENTION_DAYS * DAY_IN_SECONDS ),
				self::STATUS_IGNORED,
				gmdate( 'Y-m-d H:i:s', time() - self::IGNORED_RETENTION_DAYS * DAY_IN_SECONDS )
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET visitor_hash = '' WHERE visitor_hash <> '' AND last_seen < %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				gmdate( 'Y-m-d 00:00:00' )
			)
		);
	}

	// =========================================================================
	// READING AND EDITING (admin, scanner, fixers)
	// =========================================================================

	/**
	 * Whether the table really exists (a query; admin and scan side only).
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The full URL of a logged path.
	 *
	 * Paths are logged as requested (REQUEST_URI), so on a sub-directory
	 * install they already start with the directory: the URL is the site's
	 * origin plus the path, not home_url( $path ).
	 *
	 * @param string $path Normalised path.
	 * @return string
	 */
	public static function url_for( $path ) {
		$home   = wp_parse_url( home_url( '/' ) );
		$scheme = isset( $home['scheme'] ) ? $home['scheme'] : 'https';
		$host   = isset( $home['host'] ) ? $home['host'] : '';
		$port   = isset( $home['port'] ) ? ':' . (int) $home['port'] : '';

		return $scheme . '://' . $host . $port . (string) $path;
	}

	/**
	 * WHERE clause (already prepared) and its parts for a row query.
	 *
	 * @param array $args {
	 *     @type int|null $status   Row state, null for every state. Default open.
	 *     @type bool     $reported Only rows that meet the thresholds of the check.
	 *     @type string   $since    Only rows seen after this UTC datetime.
	 * }
	 * @return string SQL starting with "WHERE".
	 */
	private static function where_sql( $args ) {
		global $wpdb;

		$where = array( '1=1' );

		if ( ! array_key_exists( 'status', $args ) ) {
			$args['status'] = self::STATUS_OPEN;
		}

		if ( null !== $args['status'] ) {
			$where[] = $wpdb->prepare( 'status = %d', (int) $args['status'] );
		}

		if ( ! empty( $args['reported'] ) ) {
			$where[] = $wpdb->prepare( 'human_hits >= %d AND visitors >= %d', self::MIN_HUMAN_HITS, self::MIN_VISITORS );
		}

		if ( ! empty( $args['since'] ) ) {
			$where[] = $wpdb->prepare( 'last_seen > %s', (string) $args['since'] );
		}

		return 'WHERE ' . implode( ' AND ', $where );
	}

	/**
	 * Logged 404s, most human hits first.
	 *
	 * @param array $args where_sql() arguments plus 'limit' (default 20) and 'offset'.
	 * @return array[] Rows.
	 */
	public static function get_rows( $args = array() ) {
		global $wpdb;

		$table  = self::table();
		$where  = self::where_sql( $args );
		$limit  = isset( $args['limit'] ) ? max( 1, (int) $args['limit'] ) : 20;
		$offset = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, path, referer_host, ua_class, first_seen, last_seen, hits, human_hits, visitors, status FROM {$table} {$where} ORDER BY human_hits DESC, hits DESC, last_seen DESC, id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$limit,
				$offset
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Number of logged 404s.
	 *
	 * @param array $args where_sql() arguments.
	 * @return int
	 */
	public static function count_rows( $args = array() ) {
		global $wpdb;

		$table = self::table();
		$where = self::where_sql( $args );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $where is built from $wpdb->prepare() fragments.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
	}

	/**
	 * One logged 404.
	 *
	 * @param int $id Row ID.
	 * @return array|null
	 */
	public static function get_row( $id ) {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, path, referer_host, ua_class, first_seen, last_seen, hits, human_hits, visitors, status FROM {$table} WHERE id = %d", (int) $id ), ARRAY_A );

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Change the state of a logged 404 (open, ignored, redirected).
	 *
	 * @param int      $id     Row ID.
	 * @param int      $status New state.
	 * @param int|null $only   Change the row only while it has this state.
	 * @return bool Whether a row was changed.
	 */
	public static function set_status( $id, $status, $only = null ) {
		global $wpdb;

		if ( ! in_array( (int) $status, array( self::STATUS_OPEN, self::STATUS_IGNORED, self::STATUS_REDIRECTED ), true ) ) {
			return false;
		}

		$where  = array( 'id' => (int) $id );
		$format = array( '%d' );

		if ( null !== $only ) {
			$where['status'] = (int) $only;
			$format[]        = '%d';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update( self::table(), array( 'status' => (int) $status ), $where, array( '%d' ), $format );

		return false !== $result && $result > 0;
	}

	/**
	 * Empty the log. Ignored rows are kept: they record a choice ("do not
	 * show me this address again"), and deleting them would bring every
	 * ignored address back with its next hit.
	 *
	 * @return int Rows deleted.
	 */
	public static function clear() {
		global $wpdb;

		$table = self::table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status <> %d", self::STATUS_IGNORED ) );

		return max( 0, (int) $deleted );
	}
}
