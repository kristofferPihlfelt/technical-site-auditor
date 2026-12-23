<?php
/**
 * Checker Base class.
 *
 * Abstract base class for all checkers.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Base abstract class.
 *
 * All checkers must extend this class.
 */
abstract class WTSA_Checker_Base {

	/**
	 * Thresholds from settings.
	 *
	 * @var array
	 */
	protected $thresholds;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->thresholds = get_option( 'wtsa_thresholds', array() );
	}

	/**
	 * Get the checker slug.
	 *
	 * @return string Unique identifier.
	 */
	abstract public function get_slug();

	/**
	 * Get the checker name for display.
	 *
	 * @return string Human-readable name.
	 */
	abstract public function get_name();

	/**
	 * Get issue definitions for this checker.
	 *
	 * Each issue type should have:
	 * - 'severity': 'critical', 'warning', or 'notice'
	 * - 'fix_type': 'auto', 'guided', 'dev', or 'server'
	 * - 'title': Short title
	 * - 'description': Detailed description
	 * - 'fixer': (optional) Fixer class slug
	 * - 'confirm': (optional, auto fixes) the question the Fix button asks
	 *   before applying - see create_issue()
	 *
	 * Optional keys the scanner acts on (3.3, docs/PLAN-3.3.md Appendix A3):
	 * - 'collapse' => true: a template fact. When the same type with the same
	 *   details fingerprint is found on >= 80 % of the scanned pages (at least
	 *   5), the scanner folds those issues into ONE site-wide issue at
	 *   home_url() with details['pages'] (count) and details['sample_urls']
	 *   (first 5). See WTSA_Scanner::collapse_template_issues() for the
	 *   fingerprint.
	 * - 'collapse_keys' => array( ... ): with 'collapse', fingerprint only
	 *   these detail keys instead of all non-volatile ones.
	 * - 'site_wide' => true: a per-URL checker declares that it only reports
	 *   this slug as a site fact (typically from check_site_wide()), so
	 *   WTSA_Issue_Classifier treats every occurrence as site-wide.
	 *
	 * @return array Issue definitions keyed by issue_type.
	 */
	abstract public function get_issue_definitions();

	/**
	 * Every definition this checker can report in ANY environment.
	 *
	 * get_issue_definitions() may leave out slugs that cannot occur on this
	 * site (the page-builder checker only defines Elementor slugs when
	 * Elementor is installed, so a Divi-only site does not list them as
	 * "passed"). Catalogue-level consumers - WTSA_Fix_Registry's
	 * validate_mappings(), the build-time catalogue cross-reference - need
	 * the complete set, or every claim on such a slug reads as dead.
	 *
	 * Default: get_issue_definitions(). Override only when that method is
	 * environment-dependent.
	 *
	 * @since 3.3.0
	 *
	 * @return array Issue definitions keyed by issue_type.
	 */
	public function get_all_issue_definitions() {
		return $this->get_issue_definitions();
	}

	/**
	 * Run checks on a context.
	 *
	 * Per-URL checkers (is_per_url() true) get one call per scanned page with
	 * the per-URL context built by WTSA_Scanner::create_context():
	 *
	 *     scan_id, url, final_url (after redirects), redirected (bool),
	 *     html (capped at 2 MB), html_size (bytes in 'html'),
	 *     html_size_actual (bytes as downloaded, before the cap),
	 *     html_truncated (bool), is_large, is_too_large, dom, xpath (both
	 *     null when parsing failed - always check), headers, status_code,
	 *     post_id, post_type, term_id, taxonomy, is_front, is_archive,
	 *     is_singular, type ('home', 'singular', 'archive', 'paged',
	 *     'attachment', 'author'), original_ini, deadline (unix timestamp
	 *     the batch should finish by), parse_error / parse_reason (minimal
	 *     context only).
	 *
	 * Site-wide checkers (is_per_url() false) get ONE call per scan with the
	 * site-wide context described on check_site_wide().
	 *
	 * @param array $context Context object (URL context or site-wide context).
	 * @return array Array of issue objects.
	 */
	abstract public function check( $context );

	/**
	 * Report site facts once per scan.
	 *
	 * Called by WTSA_Scanner exactly once per scan, in the scan's first
	 * request(s), for EVERY active checker - per-URL and site-wide alike -
	 * each call wrapped in try/catch ( Throwable ). Use it for everything
	 * that is a property of the site rather than of one page: robots.txt,
	 * sitemaps, the site icon, head links read from the home page HTML,
	 * empty terms, attachment pages, author archives, database queries.
	 * Per-URL checkers keep check() for page-specific findings; site-wide
	 * checkers may keep doing all their work in check().
	 *
	 * Issues returned here at url === home_url() by a per-URL checker are
	 * flagged site-wide (details['site_wide']); issues at other URLs (one
	 * empty term archive, one author page) stay page-specific.
	 *
	 * The pass shares ONE time budget across all checkers: honour
	 * $context['deadline'] and stop starting new network requests once it
	 * has passed. A checker the scanner could not start before the deadline
	 * is run in the next request; one that throws is logged and recorded as
	 * failed for this scan.
	 *
	 * @since 3.3.0
	 *
	 * @param array $context {
	 *     Site-wide context.
	 *
	 *     @type string   $type           Always 'site-wide'.
	 *     @type int      $scan_id        Scan ID.
	 *     @type string   $site_url       home_url( '/' ) (legacy key).
	 *     @type string   $home_url       home_url( '/' ).
	 *     @type string   $home_html      Home page HTML ('' when the fetch failed;
	 *                                    capped at 2 MB).
	 *     @type array    $home_headers   Home page response headers (values may
	 *                                    be arrays for repeated headers).
	 *     @type int      $home_status    Home page HTTP status (0 when the fetch
	 *                                    failed).
	 *     @type string   $home_final_url Home URL after redirects.
	 *     @type string   $home_error     Fetch error message, '' on success.
	 *     @type bool     $is_https       home_url() uses https AND a real HTTPS
	 *                                    request to it got an answer. Never
	 *                                    is_ssl(), which is false in WP-CLI,
	 *                                    system cron and behind TLS proxies.
	 *     @type bool|null $https_verified The HTTPS answer passed certificate
	 *                                    verification (null: not tested).
	 *     @type array    $original_ini   'memory_limit' and 'max_execution_time'
	 *                                    as raw strings, read before the scanner
	 *                                    raised its own limits (plus
	 *                                    'wp_memory_limit', 'wp_max_memory_limit').
	 *     @type int      $deadline       Unix timestamp shared by the whole pass.
	 * }
	 * @return array Array of issue objects (create_issue() shape).
	 */
	public function check_site_wide( $context ) {
		return array();
	}

	/**
	 * Run the end-of-scan pass.
	 *
	 * Called exactly ONCE per scan, by WTSA_Scanner, after the last URL has
	 * been processed and the scan has been marked completed - and only then.
	 * A cancelled or failed scan never reaches this point.
	 *
	 * This is the hook for checks that cannot be decided from a single page and
	 * need the complete picture of the scan (orphan pages, duplicate titles,
	 * link graph analysis, ...). A checker that works page by page has nothing
	 * to do here: the default implementation returns no issues, so every
	 * existing checker keeps working without changes.
	 *
	 * Issues returned here go through exactly the same path as per-URL issues:
	 * "fix active" marking (WTSA_Scanner::filter_fixed_issues()), in-batch
	 * deduplication and the site-wide dedupe in WTSA_Issue_Classifier /
	 * WTSA_Database::save_issues(). Return them in the same shape
	 * create_issue() produces.
	 *
	 * Anything thrown here is caught and logged by the scanner - a broken
	 * finalizer can never break scan completion - but it also means the
	 * checker's own issues are silently lost, so handle your own errors.
	 *
	 * @since 3.2.1
	 *
	 * @param int   $scan_id Scan ID that just completed.
	 * @param array $context {
	 *     End-of-scan context.
	 *
	 *     @type string $type         Always 'finalize'.
	 *     @type int    $scan_id      Scan ID (same as the $scan_id argument).
	 *     @type string $site_url     home_url( '/' ).
	 *     @type array  $urls         The scan's URL list, as discovered: a list of
	 *                                arrays with 'url' and, where applicable,
	 *                                'post_id', 'post_type' and 'type'.
	 *     @type int    $url_count    Number of entries in 'urls'.
	 *     @type int    $scanned_urls URLs the scanner counted as processed.
	 *     @type int    $total_urls   URLs the scan set out to process.
	 *     @type array  $failed_urls  Map of URL => reason for URLs that produced
	 *                                no page data (fetch error, HTTP >= 400,
	 *                                repeated crashes). Capped in size; use
	 *                                'failed_count' for the true number.
	 *     @type int    $failed_count Number of URLs that produced no page data.
	 *     @type bool   $truncated    True when URL discovery hit the cap and the
	 *                                scan therefore never saw the whole site.
	 *     @type bool   $complete     True ONLY when the scan really covered its
	 *                                full list: nothing truncated, nothing
	 *                                failed, and scanned_urls >= total_urls.
	 *                                Any "nothing on the site does X" conclusion
	 *                                must respect this.
	 *     @type array  $settings     The scan's settings array (without 'urls').
	 *     @type array  $original_ini See check_site_wide() (3.3).
	 * }
	 * @return array Array of issue objects, empty when there is nothing to report.
	 */
	public function finalize( $scan_id, $context = array() ) {
		return array();
	}

	/**
	 * Whether this checker runs per-URL (true) or site-wide (false).
	 *
	 * @return bool True for per-URL, false for site-wide.
	 */
	public function is_per_url() {
		return true;
	}

	/**
	 * Whether this checker requires premium.
	 *
	 * @return bool True if premium required.
	 */
	public function requires_premium() {
		return false;
	}

	/**
	 * Whether this checker is available (dependencies met).
	 *
	 * Override in subclasses that depend on other plugins.
	 *
	 * @return bool True if available.
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Get required integration slug.
	 *
	 * @return string|null Integration slug or null.
	 */
	public function get_required_integration() {
		return null;
	}

	/**
	 * Whether this checker is enabled in settings.
	 *
	 * @return bool True if enabled.
	 */
	public function is_enabled() {
		return wtsa_is_checker_enabled( $this->get_slug() );
	}

	/**
	 * Create an issue object.
	 *
	 * Reserved keys in $details (taken out of the details and applied to the
	 * issue itself):
	 *
	 * - 'post_id'  => int: the post the issue belongs to.
	 * - 'fix_type' => 'auto'|'guided'|'dev'|'server': overrides the
	 *   definition for THIS issue - e.g. downgrade auto -> guided where the
	 *   fixer cannot work (nginx, staging, an external redirect source).
	 * - 'severity' => 'critical'|'warning'|'notice': overrides the definition
	 *   for this issue.
	 * - 'confirm'  => string: the question the Fix button asks before the
	 *   one-click fix runs (3.3). Overrides the definition's 'confirm' for
	 *   THIS issue; '' removes it. Used where the fix is reversible but a
	 *   judgement call (a staging site, a business decision, every URL
	 *   changing). Stored as details['confirm'] (the issues table has no
	 *   column for it) and only while the issue is still an auto fix; the
	 *   apply AJAX refuses such a fix without confirmed=1.
	 *
	 * 'dedupe_key' stays in the details: when set, the scanner and the
	 * database dedupe on url + type + dedupe_key instead of url + type, so
	 * one page can carry several issues of the same type (one per image, one
	 * per broken link kind, ...).
	 *
	 * Returns an EMPTY ARRAY for a slug the checker does not define. The
	 * scanner drops (and logs) those, so a typo loses the issue instead of
	 * breaking the scan - check the log after adding a slug.
	 *
	 * @param string $type    Issue type from get_issue_definitions().
	 * @param string $url     URL where issue was found.
	 * @param array  $details Optional additional details.
	 * @return array Issue object, or array() for an undefined type.
	 */
	protected function create_issue( $type, $url, $details = array() ) {
		$definitions = $this->get_issue_definitions();

		if ( ! isset( $definitions[ $type ] ) ) {
			return array();
		}

		$definition = $definitions[ $type ];
		$details    = is_array( $details ) ? $details : array();

		$issue = array(
			'checker'     => $this->get_slug(),
			'issue_type'  => $type,
			'url'         => $url,
			'severity'    => isset( $definition['severity'] ) ? $definition['severity'] : 'warning',
			'fix_type'    => isset( $definition['fix_type'] ) ? $definition['fix_type'] : 'guided',
			'title'       => isset( $definition['title'] ) ? $definition['title'] : $type,
			'description' => isset( $definition['description'] ) ? $definition['description'] : '',
		);

		// Per-issue overrides of the definition.
		if ( isset( $details['fix_type'] ) ) {
			if ( in_array( $details['fix_type'], array( 'auto', 'guided', 'dev', 'server' ), true ) ) {
				$issue['fix_type'] = $details['fix_type'];
			}
			unset( $details['fix_type'] );
		}

		if ( isset( $details['severity'] ) ) {
			if ( in_array( $details['severity'], array( 'critical', 'warning', 'notice' ), true ) ) {
				$issue['severity'] = $details['severity'];
			}
			unset( $details['severity'] );
		}

		// Confirmation text of the one-click fix: definition default, per-issue
		// override (an empty string switches it off for this issue).
		$confirm = isset( $definition['confirm'] ) ? $definition['confirm'] : '';

		if ( array_key_exists( 'confirm', $details ) ) {
			$confirm = $details['confirm'];
			unset( $details['confirm'] );
		}

		// Add post_id if provided.
		if ( isset( $details['post_id'] ) ) {
			$issue['post_id'] = $details['post_id'];
			unset( $details['post_id'] );
		}

		// Only an auto fix has a button that could ask.
		if ( 'auto' === $issue['fix_type'] && is_string( $confirm ) && '' !== trim( $confirm ) ) {
			$details['confirm'] = $confirm;
		}

		// Add remaining details.
		if ( ! empty( $details ) ) {
			$issue['details'] = $details;
		}

		// Add fixer slug if available - only while the issue is still an auto
		// fix (a per-issue downgrade to guided has no Fix button).
		if ( isset( $definition['fixer'] ) && 'auto' === $issue['fix_type'] ) {
			$issue['fixer'] = $definition['fixer'];
		}

		return $issue;
	}

	/**
	 * Get a threshold value.
	 *
	 * @param string $key     Threshold key.
	 * @param mixed  $default Default value.
	 * @return mixed Threshold value.
	 */
	protected function threshold( $key, $default = null ) {
		return isset( $this->thresholds[ $key ] ) ? $this->thresholds[ $key ] : $default;
	}

	/**
	 * Extract text content from HTML.
	 *
	 * @param string $html HTML string.
	 * @return string Plain text.
	 */
	protected function extract_text( $html ) {
		// Remove script and style tags.
		$html = preg_replace( '/<script[^>]*>.*?<\/script>/is', '', $html );
		$html = preg_replace( '/<style[^>]*>.*?<\/style>/is', '', $html );

		// Strip remaining HTML tags.
		$text = wp_strip_all_tags( $html );

		// Normalize whitespace.
		$text = preg_replace( '/\s+/', ' ', $text );

		return trim( $text );
	}

	/**
	 * Count words in text.
	 *
	 * @param string $text Text to count words in.
	 * @return int Word count.
	 */
	protected function count_words( $text ) {
		$text = $this->extract_text( $text );

		if ( empty( $text ) ) {
			return 0;
		}

		// Unicode-aware word count (str_word_count is ASCII-only and splits
		// words containing accented characters such as å/ä/ö).
		$count = preg_match_all( '/[\p{L}\p{N}\']+/u', $text, $matches );

		if ( false === $count ) {
			// Fallback if the regex fails (e.g. invalid UTF-8).
			return str_word_count( $text );
		}

		return $count;
	}

	/**
	 * Get all elements matching an XPath query.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $query XPath query.
	 * @return DOMNodeList|false Results.
	 */
	protected function query( $xpath, $query ) {
		return $xpath->query( $query );
	}

	/**
	 * Get first element matching an XPath query.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $query XPath query.
	 * @return DOMNode|null First matching element or null.
	 */
	protected function query_first( $xpath, $query ) {
		$result = $xpath->query( $query );
		return $result && $result->length > 0 ? $result->item( 0 ) : null;
	}

	/**
	 * Check if URL is internal.
	 *
	 * @param string $url URL to check.
	 * @return bool True if internal.
	 */
	protected function is_internal_url( $url ) {
		if ( empty( $url ) ) {
			return false;
		}

		// Relative URLs are internal.
		if ( strpos( $url, '/' ) === 0 && strpos( $url, '//' ) !== 0 ) {
			return true;
		}

		// Protocol-relative URLs starting with site domain.
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = wp_parse_url( $url, PHP_URL_HOST );

		// Relative URLs without a scheme or host (e.g. "page/", "?p=1") are internal.
		if ( empty( $url_host ) && ! wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return true;
		}

		// Compare hosts, ignoring a "www." prefix difference.
		$site_host = preg_replace( '/^www\./i', '', (string) $site_host );
		$url_host  = preg_replace( '/^www\./i', '', (string) $url_host );

		return strtolower( (string) $url_host ) === strtolower( (string) $site_host );
	}

	/**
	 * Normalize a URL to full form.
	 *
	 * @param string $url     URL to normalize.
	 * @param string $base    Base URL for relative URLs.
	 * @return string Normalized URL.
	 */
	protected function normalize_url( $url, $base = '' ) {
		if ( empty( $url ) ) {
			return '';
		}

		// Already absolute.
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}

		// Protocol-relative: use the site's own scheme.
		if ( strpos( $url, '//' ) === 0 ) {
			$scheme = wp_parse_url( home_url(), PHP_URL_SCHEME );
			$scheme = $scheme ? $scheme : 'https';
			return $scheme . ':' . $url;
		}

		// Relative to root.
		if ( strpos( $url, '/' ) === 0 ) {
			return home_url( $url );
		}

		// Relative to current page.
		if ( ! empty( $base ) ) {
			// Strip query string and fragment from the base URL.
			$base = preg_replace( '/[?#].*$/', '', $base );

			// Query-only or fragment-only hrefs resolve to the base document.
			if ( strpos( $url, '?' ) === 0 || strpos( $url, '#' ) === 0 ) {
				return $base . $url;
			}

			$parts = wp_parse_url( $base );

			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return $url;
			}

			$origin = $parts['scheme'] . '://' . $parts['host'];
			if ( ! empty( $parts['port'] ) ) {
				$origin .= ':' . $parts['port'];
			}

			$path = isset( $parts['path'] ) ? $parts['path'] : '/';

			// Determine the base directory: a path ending in '/' is itself the
			// directory; otherwise use the parent directory of the path.
			if ( '/' === substr( $path, -1 ) ) {
				$directory = $path;
			} else {
				$slash_pos = strrpos( $path, '/' );
				$directory = ( false !== $slash_pos ) ? substr( $path, 0, $slash_pos + 1 ) : '/';
			}

			// Split off the relative URL's own query string / fragment so it
			// is not treated as part of the path.
			$suffix = '';
			if ( preg_match( '/[?#].*$/', $url, $matches ) ) {
				$suffix = $matches[0];
				$url    = substr( $url, 0, -strlen( $suffix ) );
			}

			// Resolve './' and '../' segments.
			$segments = explode( '/', $directory . $url );
			$resolved = array();

			foreach ( $segments as $segment ) {
				if ( '.' === $segment || '' === $segment ) {
					continue;
				}
				if ( '..' === $segment ) {
					array_pop( $resolved );
					continue;
				}
				$resolved[] = $segment;
			}

			$resolved_path = '/' . implode( '/', $resolved );

			// Preserve a trailing slash from the original URL.
			if ( '/' === substr( $url, -1 ) && '/' !== substr( $resolved_path, -1 ) ) {
				$resolved_path .= '/';
			}

			return $origin . $resolved_path . $suffix;
		}

		return $url;
	}

	/**
	 * Whether the site is running as a local / development environment.
	 *
	 * Several checks describe a real fault on a public production site but say
	 * nothing useful about a laptop or a staging box: an unencrypted checkout,
	 * a noindex header injected by a staging host, an image CDN that is simply
	 * not in front of the site yet. Those checks call this before reporting.
	 *
	 * Contract - true is returned when EITHER of these holds:
	 *
	 * 1. wp_get_environment_type() is 'local' or 'development'. This is the
	 *    authoritative answer when the site sets WP_ENVIRONMENT_TYPE, and it is
	 *    checked first. 'staging' is deliberately NOT included: a staging site
	 *    is usually a public host where HTTPS and headers still matter, and
	 *    'production' is WordPress's default for sites that set nothing.
	 * 2. The host in $url (or home_url() when $url is empty) is one that cannot
	 *    be a public site: localhost / 127.0.0.1 / ::1 / [::1], any host under
	 *    the reserved development TLDs .test, .local, .localhost, .invalid,
	 *    .example, .localdomain, or a bare IP literal (a public site is reached
	 *    by name, and a private IP is by definition not routable).
	 *
	 * The two halves are independent on purpose: a site with
	 * WP_ENVIRONMENT_TYPE left at its default still gets recognised at
	 * mysite.test, and a site that declares itself 'local' is believed even on
	 * a normal-looking hostname.
	 *
	 * False is returned for everything else, including any error - the safe
	 * direction is to treat an unknown environment as production and report.
	 *
	 * @since 3.2.1
	 *
	 * @param string $url Optional URL whose host should be tested. Defaults to
	 *                    the site's own home_url().
	 * @return bool True when this is a local or development environment.
	 */
	protected function is_local_environment( $url = '' ) {
		if ( function_exists( 'wp_get_environment_type' ) ) {
			$type = wp_get_environment_type();

			if ( in_array( $type, array( 'local', 'development' ), true ) ) {
				return true;
			}
		}

		$host = '';

		if ( ! empty( $url ) ) {
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		}

		if ( '' === $host ) {
			$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		}

		return $this->is_local_host( $host );
	}

	/**
	 * Whether a hostname can only belong to a local / non-public site.
	 *
	 * Split out from is_local_environment() so the hostname rules can be
	 * applied to a host that is already in hand.
	 *
	 * @since 3.2.1
	 *
	 * @param string $host Hostname, with or without a port.
	 * @return bool True when the host is local, reserved or a bare IP literal.
	 */
	protected function is_local_host( $host ) {
		$host = strtolower( trim( (string) $host ) );

		if ( '' === $host ) {
			return false;
		}

		// Drop a port and normalise an IPv6 literal's brackets.
		$host = preg_replace( '/:\d+$/', '', $host );
		$host = trim( $host, '[]' );
		$host = rtrim( $host, '.' );

		if ( '' === $host ) {
			return false;
		}

		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1', '0.0.0.0' ), true ) ) {
			return true;
		}

		// Reserved / development TLDs that can never resolve publicly.
		if ( preg_match( '/\.(test|local|localhost|invalid|example|localdomain)$/', $host ) ) {
			return true;
		}

		// A bare IP literal is never how a public site is reached.
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Get integrations instance.
	 *
	 * @return WTSA_Integrations Integrations instance.
	 */
	protected function get_integrations() {
		return WTSA_Core::instance()->get_integrations();
	}
}
