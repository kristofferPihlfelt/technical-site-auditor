<?php
/**
 * AI Visibility Checker.
 *
 * Site-wide checks related to how AI assistants and AI crawlers see the site:
 * the optional llms.txt convention and explicit AI crawler policies in
 * robots.txt.
 *
 * Both checks are informational by design. llms.txt is a young,
 * community-proposed convention, and there is no objectively "correct" AI
 * crawler policy - the checker reports facts and presents the options.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_AI_Visibility class.
 *
 * Site-wide checker for AI-assistant visibility signals.
 */
class WTSA_Checker_AI_Visibility extends WTSA_Checker_Base {

	/**
	 * Transient name for the cached AI crawler policy analysis.
	 *
	 * @var string
	 */
	const CRAWLER_CACHE_TRANSIENT = 'wtsa_ai_crawler_policy_analysis';

	/**
	 * How long the AI crawler policy analysis is cached (12 hours).
	 *
	 * @var int
	 */
	const CRAWLER_CACHE_TTL = 43200;

	/**
	 * Transient name for the cached llms.txt probe.
	 *
	 * @var string
	 */
	const LLMS_CACHE_TRANSIENT = 'wtsa_ai_llms_txt_probe';

	/**
	 * How long a conclusive probe result is cached (12 hours).
	 *
	 * @var int
	 */
	const PROBE_CACHE_TTL = 43200;

	/**
	 * How long an inconclusive probe result is cached (1 hour).
	 *
	 * A blocked loopback or a network hiccup must not freeze a wrong verdict
	 * for half a day.
	 *
	 * @var int
	 */
	const PROBE_CACHE_TTL_UNKNOWN = HOUR_IN_SECONDS;

	/**
	 * Scan currently being processed (0 outside a scan).
	 *
	 * @var int
	 */
	private $scan_id = 0;

	/**
	 * Unix time after which no further HTTP probe may start.
	 *
	 * @var int
	 */
	private $deadline = 0;

	/**
	 * Known AI crawler user-agent tokens.
	 *
	 * Canonical robots.txt tokens as documented by the respective vendors.
	 * Only tokens that exist for AI training, AI search or AI assistant
	 * fetching are listed: plain search crawlers (Googlebot, Bingbot,
	 * Applebot) are deliberately absent, because blocking them removes the
	 * site from ordinary search. Extend or trim the list with the
	 * 'wtsa_ai_crawlers' filter.
	 *
	 * @var array
	 */
	private static $ai_crawlers = array(
		// OpenAI.
		'GPTBot',
		'OAI-SearchBot',
		'ChatGPT-User',
		// Anthropic crawlers.
		'ClaudeBot',
		'Claude-SearchBot',
		'Claude-User', // Fetches a page on a user's request (not a training bot).
		'anthropic-ai', // Older robots.txt token for the same crawlers.
		// Google (AI-only tokens; Googlebot itself is not an AI token).
		'Google-Extended',
		'Google-CloudVertexBot',
		// Perplexity.
		'PerplexityBot',
		'Perplexity-User',
		// Apple (Applebot-Extended is the AI opt-out token, not a crawler).
		'Applebot-Extended',
		// Meta.
		'meta-externalagent',
		'meta-externalfetcher',
		// Others.
		'Amazonbot',
		'DuckAssistBot',
		'MistralAI-User',
		'cohere-ai',
		'CCBot',
		'Bytespider',
	);

	/**
	 * Get the list of AI crawler tokens to evaluate.
	 *
	 * @return array List of user-agent tokens.
	 */
	public static function get_ai_crawlers() {
		/**
		 * Filter the AI crawler user-agent tokens TSA evaluates in robots.txt.
		 *
		 * @since 3.3.0
		 *
		 * @param array $crawlers List of robots.txt user-agent tokens.
		 */
		$crawlers = apply_filters( 'wtsa_ai_crawlers', self::$ai_crawlers );

		if ( ! is_array( $crawlers ) ) {
			return self::$ai_crawlers;
		}

		$crawlers = array_values( array_unique( array_filter( array_map( 'strval', $crawlers ), 'strlen' ) ) );

		return empty( $crawlers ) ? self::$ai_crawlers : $crawlers;
	}

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'ai_visibility';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'AI Visibility', 'technical-site-auditor' );
	}

	/**
	 * This checker runs site-wide, not per URL.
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
			'llms_txt_missing'  => array(
				'title'       => __( 'No llms.txt file (optional)', 'technical-site-auditor' ),
				'description' => __( 'The site does not serve an llms.txt file. This is optional: llms.txt is a young, community-proposed convention (llmstxt.org) that offers AI assistants a curated summary of your site, and major search engines have stated they do not use it. Treat it as an option, not a defect.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Nothing has to be done - dismiss this notice if you do not want an llms.txt file. To publish one manually, create a plain-text Markdown file named llms.txt in the site root (the folder that holds wp-config.php, or the folder above it if WordPress lives in a subdirectory). Start with "# " followed by the site name, then a "> " line with a one-sentence summary, then one or more "## " sections listing your most important public pages as Markdown links ("- [Title](https://example.com/page/): short description"). Leave out password-protected, noindexed, cart, checkout and account pages. Check that https://your-site/llms.txt opens as plain text, and update the file when key pages change - it is a static snapshot.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'generate_llms_txt',
			),
			'ai_crawler_policy' => array(
				'title'       => __( 'No explicit AI crawler policy in robots.txt', 'technical-site-auditor' ),
				'description' => __( 'robots.txt does not name any known AI crawler (GPTBot, ClaudeBot, Google-Extended, PerplexityBot and others), so they all follow the global "User-agent: *" group instead. That usually means full access, but it means a full block if that group disallows the whole site; the details show which applies here. This is informational: allowing AI crawlers can increase your visibility in AI assistants, blocking some of them limits use of your content as training data, and neither is objectively right.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Decide per crawler whether you want it, then add one group per crawler to robots.txt, for example "User-agent: GPTBot" followed by "Disallow: /" to block it, or by "Allow: /" to state that it is welcome. A crawler obeys only the most specific group that names it (RFC 9309) and then ignores "User-agent: *" completely, so copy every global Disallow line you rely on (for example /wp-admin/, search or checkout paths) into each new group. If a physical robots.txt file exists in the site root, edit that file over FTP/SFTP or your host\'s file manager. If there is no file, WordPress generates robots.txt virtually: either add the groups with your SEO plugin\'s robots.txt editor (Yoast: Tools -> File editor; Rank Math: General Settings -> Edit robots.txt) or create a physical robots.txt that contains the current output of /robots.txt plus the new groups. Open /robots.txt afterwards to confirm the result.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'manage_ai_crawlers',
			),
		);
	}

	/**
	 * Run AI visibility checks.
	 *
	 * @param array $context Site-wide context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		$this->scan_id  = isset( $context['scan_id'] ) ? (int) $context['scan_id'] : 0;
		$this->deadline = ! empty( $context['deadline'] ) ? (int) $context['deadline'] : time() + 45;

		$llms_issues = $this->check_llms_txt();
		$issues      = array_merge( $issues, $llms_issues );

		$crawler_issues = $this->check_ai_crawler_policy();
		$issues         = array_merge( $issues, $crawler_issues );

		return $issues;
	}

	/**
	 * Transient name, keyed by scan so a rescan never reads the previous
	 * scan's verdict (a fix applied in between must be visible at once).
	 *
	 * @param string $base Base transient name.
	 * @return string Transient name.
	 */
	private function cache_key( $base ) {
		return $this->scan_id > 0 ? $base . '_' . $this->scan_id : $base;
	}

	/**
	 * Whether the shared site-wide deadline has passed.
	 *
	 * @return bool True when no further HTTP probe should start.
	 */
	private function out_of_time() {
		return $this->deadline > 0 && ( time() + 2 ) > $this->deadline;
	}

	/**
	 * URL of the robots.txt crawlers actually read.
	 *
	 * Crawlers only ever request /robots.txt at the root of the host, so for
	 * a WordPress install in a subdirectory (home_url() with a path) the
	 * file at home_url( '/robots.txt' ) is irrelevant.
	 *
	 * @return string robots.txt URL.
	 */
	public static function get_robots_txt_url() {
		$home   = home_url( '/' );
		$scheme = wp_parse_url( $home, PHP_URL_SCHEME );
		$host   = wp_parse_url( $home, PHP_URL_HOST );
		$port   = wp_parse_url( $home, PHP_URL_PORT );

		if ( empty( $host ) ) {
			return home_url( '/robots.txt' );
		}

		return ( $scheme ? $scheme : 'https' ) . '://' . $host . ( $port ? ':' . $port : '' ) . '/robots.txt';
	}

	/**
	 * Whether robots.txt is generated by WordPress (virtual) rather than a file.
	 *
	 * Only a virtual robots.txt can be changed through the robots_txt filter:
	 * WordPress never runs for a request the web server answers from a
	 * physical file, and it does not answer /robots.txt at all when the site
	 * lives in a subdirectory of the host.
	 *
	 * @return bool True when the robots_txt filter controls the output.
	 */
	public static function is_robots_txt_virtual() {
		$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		if ( '' !== trim( $home_path, '/' ) ) {
			return false;
		}

		$roots = array( ABSPATH );

		if ( function_exists( 'get_home_path' ) ) {
			$roots[] = get_home_path();
		}

		foreach ( array_unique( $roots ) as $root ) {
			if ( file_exists( trailingslashit( (string) $root ) . 'robots.txt' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check whether the site serves an llms.txt file.
	 *
	 * A 200 response with plain-text (non-HTML) content counts as pass. A 404
	 * (or a themed HTML fallback page) emits the informational
	 * llms_txt_missing notice.
	 *
	 * A failed request (WP_Error: blocked loopback, DNS, timeout) means the
	 * file was never actually checked, so nothing is reported - the absence of
	 * an answer is not the same as the absence of a file.
	 *
	 * The probe is cached per scan (so a retried first batch does not repeat
	 * it, while the next scan always probes afresh).
	 *
	 * @return array Issues found.
	 */
	private function check_llms_txt() {
		$issues   = array();
		$llms_url = home_url( '/llms.txt' );

		// A physical llms.txt in the web root settles it without an HTTP call
		// (and keeps the answer correct the moment one is created). The web
		// root is not always ABSPATH - in a "WordPress in its own directory"
		// install the file belongs one level up, where get_home_path() points.
		$roots = array( ABSPATH );

		if ( function_exists( 'get_home_path' ) ) {
			$roots[] = get_home_path();
		}

		foreach ( array_unique( $roots ) as $root ) {
			$local_file = trailingslashit( (string) $root ) . 'llms.txt';

			if ( is_readable( $local_file ) && filesize( $local_file ) > 0 ) {
				return $issues;
			}
		}

		$probe = get_transient( $this->cache_key( self::LLMS_CACHE_TRANSIENT ) );

		if ( ! is_array( $probe ) || ! isset( $probe['result'] ) ) {
			if ( $this->out_of_time() ) {
				return $issues;
			}

			$probe = $this->probe_llms_txt( $llms_url );

			set_transient(
				$this->cache_key( self::LLMS_CACHE_TRANSIENT ),
				$probe,
				'unknown' === $probe['result'] ? self::PROBE_CACHE_TTL_UNKNOWN : self::PROBE_CACHE_TTL
			);
		}

		// 'present'  - a real llms.txt is served, nothing to report.
		// 'unknown'  - the request failed, so nothing was tested.
		if ( 'missing' !== $probe['result'] ) {
			return $issues;
		}

		$issues[] = $this->create_issue(
			'llms_txt_missing',
			$llms_url,
			array(
				'status_code' => isset( $probe['status_code'] ) ? $probe['status_code'] : 0,
				'reason'      => ! empty( $probe['html'] )
					? __( 'The URL returned an HTML page, not a plain-text llms.txt file.', 'technical-site-auditor' )
					: __( 'No llms.txt file was found at the site root.', 'technical-site-auditor' ),
			)
		);

		return $issues;
	}

	/**
	 * Fetch /llms.txt and classify the response.
	 *
	 * @param string $llms_url URL to probe.
	 * @return array {
	 *     @type string $result      'present', 'missing' or 'unknown'.
	 *     @type int    $status_code HTTP status code (0 when unknown).
	 *     @type bool   $html        Whether the body looked like an HTML page.
	 * }
	 */
	private function probe_llms_txt( $llms_url ) {
		$response = wp_remote_get(
			$llms_url,
			array(
				'timeout'             => 8,
				'redirection'         => 3,
				'sslverify'           => false,
				'limit_response_size' => 131072, // 128 KB.
			)
		);

		if ( is_wp_error( $response ) ) {
			// Nothing was tested - do not claim the file is missing.
			return array(
				'result'      => 'unknown',
				'status_code' => 0,
				'html'        => false,
				'error'       => $response->get_error_message(),
			);
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		// Strip a UTF-8 BOM before inspecting the content.
		if ( "\xEF\xBB\xBF" === substr( $body, 0, 3 ) ) {
			$body = substr( $body, 3 );
		}

		$content_type = wp_remote_retrieve_header( $response, 'content-type' );
		if ( is_array( $content_type ) ) {
			$content_type = implode( ', ', $content_type );
		}

		// An HTML response is almost certainly a themed 404/fallback page
		// served with status 200 - that is not a real llms.txt.
		$looks_like_html = ( false !== stripos( (string) $content_type, 'html' ) )
			|| ( '<' === substr( ltrim( $body ), 0, 1 ) );

		if ( 200 === $status_code && '' !== trim( $body ) && ! $looks_like_html ) {
			return array(
				'result'      => 'present',
				'status_code' => $status_code,
				'html'        => false,
			);
		}

		// A server error says nothing about whether the file exists.
		if ( $status_code >= 500 || 0 === $status_code ) {
			return array(
				'result'      => 'unknown',
				'status_code' => $status_code,
				'html'        => false,
			);
		}

		return array(
			'result'      => 'missing',
			'status_code' => $status_code,
			'html'        => $looks_like_html,
		);
	}

	/**
	 * Check robots.txt for explicit AI crawler policies.
	 *
	 * Reports informationally which known AI crawlers are explicitly
	 * allowed, blocked, or unmentioned. The (notice-level) issue is only
	 * emitted when no known AI crawler is mentioned at all - i.e. there is
	 * no explicit policy and every bot follows the default rules.
	 *
	 * The analysis is cached per scan.
	 *
	 * @return array Issues found.
	 */
	private function check_ai_crawler_policy() {
		$issues = array();

		$analysis = get_transient( $this->cache_key( self::CRAWLER_CACHE_TRANSIENT ) );

		if ( ! is_array( $analysis ) || ! isset( $analysis['allowed'], $analysis['blocked'], $analysis['unmentioned'] ) ) {
			if ( $this->out_of_time() ) {
				return $issues;
			}

			$analysis = $this->analyze_robots_txt();

			set_transient(
				$this->cache_key( self::CRAWLER_CACHE_TRANSIENT ),
				$analysis,
				! empty( $analysis['fetch_failed'] ) ? self::PROBE_CACHE_TTL_UNKNOWN : self::CRAWLER_CACHE_TTL
			);
		}

		// robots.txt could not be fetched at all - nothing was analysed.
		if ( ! empty( $analysis['fetch_failed'] ) ) {
			return $issues;
		}

		$mentioned = count( $analysis['allowed'] ) + count( $analysis['blocked'] );

		if ( 0 !== $mentioned ) {
			return $issues;
		}

		

		$default_policy = isset( $analysis['default_policy'] ) ? $analysis['default_policy'] : 'allow';

		if ( 'block' === $default_policy ) {
			$note = __( 'No AI crawler is named in robots.txt, and the global "User-agent: *" group disallows the whole site - so every AI crawler that follows robots.txt is blocked, not allowed. If that is not intended, review the "User-agent: *" group in robots.txt. (The "Discourage search engines" setting is not the cause: since WordPress 5.3 it no longer writes Disallow rules to robots.txt.)', 'technical-site-auditor' );
		} elseif ( 'partial' === $default_policy ) {
			$note = __( 'No AI crawler is named in robots.txt, so they all follow the global "User-agent: *" rules, which allow the site except for the paths disallowed there. This is informational - there is no single right policy.', 'technical-site-auditor' );
		} else {
			$note = __( 'No AI crawler is named in robots.txt and no global rules restrict them, so they are all allowed by default. This is informational - there is no single right policy.', 'technical-site-auditor' );
		}

		$details = array(
			'robots_txt_found'   => ! empty( $analysis['robots_txt_found'] ),
				'allowed'            => $analysis['allowed'],
				'blocked'            => $analysis['blocked'],
				'unmentioned'        => $analysis['unmentioned'],
				'default_policy'     => $default_policy,
			'blocked_by_default' => isset( $analysis['blocked_by_default'] ) ? $analysis['blocked_by_default'] : array(),
			'note'               => $note,
		);

		// The one-click policy writes through the robots_txt filter, which
		// only reaches a robots.txt WordPress generates itself.
		if ( ! self::is_robots_txt_virtual() ) {
			$details['fix_type']        = 'guided';
			$details['physical_robots'] = true;
			$details['note']           .= ' ' . __( 'robots.txt is a physical file (or the site lives in a subdirectory), so the policy has to be edited in that file directly.', 'technical-site-auditor' );
		}

		$issues[] = $this->create_issue(
			'ai_crawler_policy',
			self::get_robots_txt_url(),
			$details
		);

		return $issues;
	}

	/**
	 * Fetch robots.txt over HTTP and classify known AI crawlers.
	 *
	 * @return array {
	 *     @type bool  $robots_txt_found   Whether robots.txt was fetched.
	 *     @type bool  $fetch_failed       Whether the request itself failed.
	 *     @type array $allowed            Crawlers with their own allowing group.
	 *     @type array $blocked            Crawlers with their own blocking group.
	 *     @type array $unmentioned        Crawlers without their own group.
	 *     @type array $blocked_by_default Unmentioned crawlers blocked by "User-agent: *".
	 *     @type string $default_policy    'allow', 'partial' or 'block'.
	 * }
	 */
	private function analyze_robots_txt() {
		$analysis = array(
			'robots_txt_found'   => false,
			'fetch_failed'       => false,
			'allowed'            => array(),
			'blocked'            => array(),
			'unmentioned'        => self::get_ai_crawlers(),
			'blocked_by_default' => array(),
			'default_policy'     => 'allow',
		);

		$response = wp_remote_get(
			self::get_robots_txt_url(),
			array(
				'timeout'             => 8,
				'redirection'         => 3,
				'sslverify'           => false,
				'limit_response_size' => 131072, // 128 KB.
			)
		);

		if ( is_wp_error( $response ) ) {
			$analysis['fetch_failed'] = true;

			return $analysis;
		}

		$status_code = (int) wp_remote_retrieve_response_code( $response );
		$body        = wp_remote_retrieve_body( $response );

		if ( $status_code >= 500 ) {
			// Server error - the file was not read, so nothing is known.
			$analysis['fetch_failed'] = true;

			return $analysis;
		}

		if ( 200 !== $status_code || '' === trim( $body ) ) {
			// No robots.txt (or an empty one): every crawler is allowed.
			return $analysis;
		}

		// Strip a UTF-8 BOM so the first directive parses correctly.
		if ( "\xEF\xBB\xBF" === substr( $body, 0, 3 ) ) {
			$body = substr( $body, 3 );
		}

		$analysis['robots_txt_found'] = true;

		$groups = self::parse_robots_groups( $body );

		// Baseline for every crawler without a group of its own: the
		// "User-agent: *" group. Per RFC 9309 a crawler obeys only its most
		// specific matching group, so the wildcard group decides for all
		// crawlers that are not named individually.
		$default_status = self::classify_agent_token( '*', $groups );

		if ( 'blocked' === $default_status['status'] ) {
			$analysis['default_policy'] = 'block';
		} elseif ( $default_status['mentioned'] && $default_status['has_disallow'] ) {
			$analysis['default_policy'] = 'partial';
		} else {
			$analysis['default_policy'] = 'allow';
		}

		$allowed            = array();
		$blocked            = array();
		$unmentioned        = array();
		$blocked_by_default = array();

		foreach ( self::get_ai_crawlers() as $crawler ) {
			$own = self::classify_agent_token( $crawler, $groups );

			if ( ! $own['mentioned'] ) {
				// No group of its own: the wildcard group decides.
				$unmentioned[] = $crawler;

				if ( 'block' === $analysis['default_policy'] ) {
					$blocked_by_default[] = $crawler;
				}

				continue;
			}

			if ( 'blocked' === $own['status'] ) {
				$blocked[] = $crawler;
			} else {
				$allowed[] = $crawler;
			}
		}

		$analysis['allowed']            = $allowed;
		$analysis['blocked']            = $blocked;
		$analysis['unmentioned']        = $unmentioned;
		$analysis['blocked_by_default'] = $blocked_by_default;

		return $analysis;
	}

	/**
	 * Parse robots.txt content into user-agent groups.
	 *
	 * Shared with WTSA_Checker_Robots, so both checkers read robots.txt the
	 * same way. Directive names are case-insensitive (RFC 9309); values keep
	 * their case. Rules that appear before any User-agent line belong to no
	 * group and are dropped, as crawlers do.
	 *
	 * @since 3.3.0 Public and static.
	 *
	 * @param string $body robots.txt content.
	 * @return array List of groups: array( 'agents' => string[], 'rules' => array ).
	 */
	public static function parse_robots_groups( $body ) {
		$groups        = array();
		$current       = null;
		$in_agent_list = false;

		$lines = preg_split( '/\r\n|\r|\n/', (string) $body );

		foreach ( $lines as $line ) {
			// Strip comments and whitespace.
			$line = trim( preg_replace( '/#.*$/', '', $line ) );

			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $directive, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );

			$directive = strtolower( $directive );

			if ( 'user-agent' === $directive ) {
				if ( $in_agent_list && null !== $current ) {
					// Consecutive User-agent lines share one group.
					$current['agents'][] = $value;
				} else {
					// New group starts.
					if ( null !== $current ) {
						$groups[] = $current;
					}
					$current = array(
						'agents' => array( $value ),
						'rules'  => array(),
					);
				}
				$in_agent_list = true;
			} elseif ( in_array( $directive, array( 'allow', 'disallow' ), true ) ) {
				$in_agent_list = false;

				if ( null !== $current ) {
					$current['rules'][] = array(
						'directive' => $directive,
						'value'     => $value,
					);
				}
			} else {
				// Any other directive (Sitemap, Crawl-delay, ...) ends an
				// agent list but does not affect allow/block status.
				$in_agent_list = false;
			}
		}

		if ( null !== $current ) {
			$groups[] = $current;
		}

		return $groups;
	}

	/**
	 * Classify one user-agent token (a crawler name, or "*") against the
	 * parsed robots.txt groups.
	 *
	 * Only groups naming this exact token are considered - per RFC 9309 a
	 * crawler obeys its most specific matching group and ignores the others,
	 * so the wildcard group is evaluated separately by the caller.
	 *
	 * @since 3.3.0 Public and static.
	 *
	 * @param string $token  User-agent token to look for.
	 * @param array  $groups Parsed groups from parse_robots_groups().
	 * @return array {
	 *     @type bool   $mentioned    Whether a group names this token.
	 *     @type string $status       'allowed' or 'blocked' (meaningless if not mentioned).
	 *     @type bool   $has_disallow Whether any Disallow rule with a path exists.
	 * }
	 */
	public static function classify_agent_token( $token, $groups ) {
		$token_lc     = strtolower( trim( $token ) );
		$mentioned    = false;
		$blocked      = false;
		$allow_root   = false;
		$has_disallow = false;

		foreach ( $groups as $group ) {
			$matches = false;

			foreach ( $group['agents'] as $agent ) {
				if ( strtolower( trim( $agent ) ) === $token_lc ) {
					$matches = true;
					break;
				}
			}

			if ( ! $matches ) {
				continue;
			}

			$mentioned = true;

			foreach ( $group['rules'] as $rule ) {
				$value = trim( $rule['value'] );

				if ( 'disallow' === $rule['directive'] ) {
					if ( '' !== $value ) {
						$has_disallow = true;
					}

					if ( '/' === $value || '/*' === $value ) {
						$blocked = true;
					}
				} elseif ( 'allow' === $rule['directive'] && ( '/' === $value || '/*' === $value ) ) {
					// A site-wide Allow of equal specificity wins over
					// Disallow: / - do not report such a group as blocking.
					$allow_root = true;
				}
			}
		}

		return array(
			'mentioned'    => $mentioned,
			'status'       => ( $blocked && ! $allow_root ) ? 'blocked' : 'allowed',
			'has_disallow' => $has_disallow,
		);
	}

	/**
	 * Rules a crawler actually obeys: every group naming its token, combined
	 * (RFC 9309 section 2.2.1), or the "User-agent: *" groups when none does.
	 *
	 * @since 3.3.0
	 *
	 * @param string $token  Crawler token, e.g. 'Googlebot'.
	 * @param array  $groups Parsed groups from parse_robots_groups().
	 * @return array {
	 *     @type string $via   'own' (named group), 'wildcard' ("*") or 'none'.
	 *     @type array  $rules Combined list of array( 'directive', 'value' ).
	 * }
	 */
	public static function rules_for_agent( $token, $groups ) {
		$token_lc = strtolower( trim( (string) $token ) );
		$own      = array();
		$wildcard = array();
		$named    = false;
		$has_star = false;

		foreach ( $groups as $group ) {
			$agents = array_map(
				static function ( $agent ) {
					return strtolower( trim( (string) $agent ) );
				},
				$group['agents']
			);

			if ( in_array( $token_lc, $agents, true ) ) {
				$named = true;
				$own   = array_merge( $own, $group['rules'] );
			}

			if ( in_array( '*', $agents, true ) ) {
				$has_star = true;
				$wildcard = array_merge( $wildcard, $group['rules'] );
			}
		}

		if ( $named ) {
			return array(
				'via'   => 'own',
				'rules' => $own,
			);
		}

		return array(
			'via'   => $has_star ? 'wildcard' : 'none',
			'rules' => $wildcard,
		);
	}
}
