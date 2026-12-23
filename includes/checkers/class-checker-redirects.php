<?php
/**
 * Redirects Checker.
 *
 * Checks for redirect issues like chains, loops, and incorrect status codes.
 *
 * Rule sources read: TSA's own Redirects module (table {prefix}wtsa_redirects),
 * the Redirection plugin, Yoast SEO Premium, Rank Math and Safe Redirect
 * Manager. Only literal URL rules are checked; regex/pattern rules are skipped
 * because their source and destination are patterns, not URLs.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Redirects class.
 *
 * Checks redirect issues (site-wide).
 */
class WTSA_Checker_Redirects extends WTSA_Checker_Base {

	/**
	 * Max number of rules to check per source per scan.
	 *
	 * @var int
	 */
	const MAX_REDIRECTION_RULES = 200;

	/**
	 * Runtime cache of follow_redirects() results per destination URL.
	 *
	 * @var array
	 */
	private $chain_cache = array();

	/**
	 * Sources whose rule list was capped at the limit (origin => true).
	 *
	 * @var array
	 */
	private $capped_origins = array();

	/**
	 * Unix timestamp after which no more HTTP probes are made.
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
		return 'redirects';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Redirects', 'technical-site-auditor' );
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
			'redirect_loop'   => array(
				'title'       => __( 'Redirect loop detected', 'technical-site-auditor' ),
				'description' => __( 'Following this redirect rule leads back to a URL already visited, so browsers stop with "too many redirects".', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the rule in the tool named under "origin" (Site Auditor → Tools → Redirects, Tools → Redirection, Yoast SEO → Redirects, Rank Math → Redirections or Tools → Safe Redirect Manager) and look at the chain in the details: one of the URLs in it redirects back to an earlier one. Change or delete the rule that points backwards. If the loop goes through http/https or www/non-www, also check the server rules (.htaccess, nginx config, CDN page rules) and that Settings → General → WordPress Address and Site Address use the same scheme and host.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'redirect_chain'  => array(
				'title'       => __( 'Redirect chain detected', 'technical-site-auditor' ),
				'description' => __( 'The rule\'s destination redirects again before the final page is reached.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the rule in the tool named under "origin" and change its destination to the final URL shown in the details, so visitors get there in one step. If the extra hop only adds a trailing slash or switches to https, enter the destination exactly as the final URL (with slash and https). Check that the final page really is the one you want before saving.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_redirect_chain',
			),
			'redirect_to_404' => array(
				'title'       => __( 'Redirect leads to a missing page', 'technical-site-auditor' ),
				'description' => __( 'The rule\'s final destination returns 404 Not Found or 410 Gone.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the rule in the tool named under "origin": point it at an existing page that replaces the old content, or delete the rule so the old URL returns its own 404 or 410. If the destination page was removed by mistake, restore it from the trash or a backup.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				// One click only for rules in this plugin's Redirects module;
				// rules from other tools are downgraded to guided per issue.
				'fix_type'    => 'auto',
				'fixer'       => 'fix_module_redirect',
				'confirm'     => __( 'Switches off the redirect rule, so the old address answers with its own "not found" page instead of redirecting to a missing one. Point the rule at a replacement page instead if one exists. The rule is kept (inactive) and this can be undone from Fixes → Applied & history. Continue?', 'technical-site-auditor' ),
			),
			'should_be_301'   => array(
				'title'       => __( 'Temporary redirect should be permanent', 'technical-site-auditor' ),
				'description' => __( 'A temporary redirect (302/307) is used where the move looks permanent, so search engines may keep the old URL indexed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'If the move is permanent, change the rule\'s HTTP code from 302 or 307 to 301 in the tool named under "origin". For the http → https redirect, change it where it is configured: in .htaccess use R=301 (for example RewriteRule ^(.*)$ https://%{HTTP_HOST}/$1 [R=301,L]), in nginx use return 301, or set the redirect type in your host or CDN panel. Keep 302/307 only for redirects that really are temporary, such as maintenance pages or A/B tests.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				// One click only for rules in this plugin's Redirects module;
				// other tools and the server are downgraded to guided per issue.
				'fix_type'    => 'auto',
				'fixer'       => 'fix_module_redirect',
			),
		);
	}

	/**
	 * Run redirect checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		$this->deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) ) ? (int) $context['deadline'] : time() + 45;

		// Get redirects from the redirect module and supported plugins.
		$redirects = $this->get_redirects();

		foreach ( $redirects as $redirect ) {
			if ( $this->past_deadline() ) {
				break;
			}

			$redirect_issues = $this->check_redirect( $redirect );
			$issues          = array_merge( $issues, $redirect_issues );
		}

		// Also check common redirect scenarios.
		if ( ! $this->past_deadline() ) {
			$common_issues = $this->check_common_redirects( $context );
			$issues        = array_merge( $issues, $common_issues );
		}

		return $issues;
	}

	/**
	 * Whether the shared site-wide time budget is used up.
	 *
	 * @return bool
	 */
	private function past_deadline() {
		return $this->deadline > 0 && time() > $this->deadline;
	}

	/**
	 * Whether a table exists in the current database.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * Get list of redirects from various sources.
	 *
	 * @return array List of redirects (source, destination, status, origin).
	 */
	private function get_redirects() {
		global $wpdb;

		$redirects = array();
		$limit     = self::MAX_REDIRECTION_RULES;

		// TSA's own Redirects module. Its rules live in a table; only exact
		// rules are literal URLs (prefix and regex rules are patterns).
		$wtsa_table = $wpdb->prefix . 'wtsa_redirects';
		if ( class_exists( 'WTSA_Module_Redirects' ) && $this->table_exists( $wtsa_table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT id, source_url, target_url, redirect_type FROM {$wtsa_table} WHERE is_active = 1 AND match_type = 'exact' LIMIT %d", (int) ( $limit + 1 ) ),
				ARRAY_A
			);

			$rows = $this->cap_rows( (array) $rows, 'WTSA' );

			foreach ( $rows as $row ) {
				$this->add_redirect( $redirects, $row['source_url'] ?? '', $row['target_url'] ?? '', $row['redirect_type'] ?? 301, 'WTSA', (int) ( $row['id'] ?? 0 ) );
			}
		}

		// Redirection plugin: only enabled, URL-matched, URL-action rules.
		// Other action types (error/410, pass, random, nothing) have no
		// literal destination, and other match types store serialized data.
		$red_table = $wpdb->prefix . 'redirection_items';
		if ( class_exists( 'Red_Item' ) && $this->table_exists( $red_table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$items = $wpdb->get_results(
				$wpdb->prepare( "SELECT url, action_data, action_code, regex FROM {$red_table} WHERE status = 'enabled' AND action_type = 'url' AND match_type = 'url' AND regex = 0 LIMIT %d", (int) ( $limit + 1 ) ),
				ARRAY_A
			);

			$items = $this->cap_rows( (array) $items, 'Redirection' );

			foreach ( $items as $item ) {
				$this->add_redirect( $redirects, $item['url'] ?? '', $item['action_data'] ?? '', $item['action_code'] ?? 301, 'Redirection' );
			}
		}

		// Yoast SEO Premium: plain redirects only (format "regex" is a pattern).
		$yoast_redirects = get_option( 'wpseo-premium-redirects-base', array() );
		if ( is_array( $yoast_redirects ) ) {
			$yoast_redirects = $this->cap_rows( $yoast_redirects, 'Yoast SEO' );

			foreach ( $yoast_redirects as $redirect ) {
				if ( ! is_array( $redirect ) || ! isset( $redirect['origin'], $redirect['url'] ) ) {
					continue;
				}

				if ( isset( $redirect['format'] ) && 'regex' === $redirect['format'] ) {
					continue;
				}

				$this->add_redirect( $redirects, $redirect['origin'], $redirect['url'], isset( $redirect['type'] ) ? $redirect['type'] : 301, 'Yoast SEO' );
			}
		}

		// Rank Math: sources are a serialized list of {pattern, comparison};
		// only "exact" comparisons are literal URLs.
		$rm_table = $wpdb->prefix . 'rank_math_redirections';
		if ( defined( 'RANK_MATH_VERSION' ) && $this->table_exists( $rm_table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT sources, url_to, header_code FROM {$rm_table} WHERE status = 'active' LIMIT %d", (int) ( $limit + 1 ) ),
				ARRAY_A
			);

			$rows = $this->cap_rows( (array) $rows, 'Rank Math' );

			foreach ( $rows as $row ) {
				$sources = isset( $row['sources'] ) ? wtsa_unserialize_array( $row['sources'] ) : array();
				if ( ! is_array( $sources ) ) {
					continue;
				}

				foreach ( $sources as $source ) {
					if ( ! is_array( $source ) || empty( $source['pattern'] ) || ( isset( $source['comparison'] ) && 'exact' !== $source['comparison'] ) ) {
						continue;
					}

					$this->add_redirect( $redirects, '/' . ltrim( (string) $source['pattern'], '/' ), $row['url_to'] ?? '', $row['header_code'] ?? 301, 'Rank Math' );
				}
			}
		}

		// Safe Redirect Manager: published redirect_rule posts.
		if ( post_type_exists( 'redirect_rule' ) ) {
			$rule_ids = get_posts(
				array(
					'post_type'      => 'redirect_rule',
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);

			foreach ( (array) $rule_ids as $rule_id ) {
				if ( get_post_meta( $rule_id, '_redirect_rule_from_regex', true ) ) {
					continue;
				}

				$this->add_redirect(
					$redirects,
					(string) get_post_meta( $rule_id, '_redirect_rule_from', true ),
					(string) get_post_meta( $rule_id, '_redirect_rule_to', true ),
					get_post_meta( $rule_id, '_redirect_rule_status_code', true ),
					'Safe Redirect Manager'
				);
			}
		}

		return $redirects;
	}

	/**
	 * Cap a rule list at MAX_REDIRECTION_RULES and remember that it was capped.
	 *
	 * @param array  $rows   Rows.
	 * @param string $origin Origin label.
	 * @return array Capped rows.
	 */
	private function cap_rows( $rows, $origin ) {
		if ( count( $rows ) > self::MAX_REDIRECTION_RULES ) {
			$this->capped_origins[ $origin ] = true;
			$rows                             = array_slice( $rows, 0, self::MAX_REDIRECTION_RULES );
		}

		return $rows;
	}

	/**
	 * Add one literal redirect rule to the list, skipping pattern rules.
	 *
	 * @param array  $redirects   List to add to (by reference).
	 * @param mixed  $source      Rule source.
	 * @param mixed  $destination Rule destination.
	 * @param mixed  $status      HTTP status code.
	 * @param string $origin      Origin label.
	 * @param int    $rule_id     Rule ID in the origin's table (Redirects module only).
	 * @return void
	 */
	private function add_redirect( &$redirects, $source, $destination, $status, $origin, $rule_id = 0 ) {
		$source      = is_scalar( $source ) ? trim( (string) $source ) : '';
		$destination = is_scalar( $destination ) ? trim( (string) $destination ) : '';
		$status      = (int) $status;

		if ( '' === $source || '' === $destination ) {
			return;
		}

		// Rows using '$' backreferences or wildcards are patterns, not URLs.
		if ( false !== strpos( $source, '$' ) || false !== strpos( $destination, '$' ) || false !== strpos( $source, '*' ) ) {
			return;
		}

		// Only real redirect codes have a destination to follow.
		if ( $status < 300 || $status > 308 ) {
			$status = 301;
		}

		$redirects[] = array(
			'source'      => $source,
			'destination' => $destination,
			'status'      => $status,
			'origin'      => $origin,
			'rule_id'     => (int) $rule_id,
		);
	}

	/**
	 * Turn a rule source or destination into an absolute URL.
	 *
	 * @param string $url Rule URL (absolute, root-relative or bare path).
	 * @return string Absolute URL.
	 */
	private function absolute_rule_url( $url ) {
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}

		if ( 0 === strpos( $url, '//' ) ) {
			return $this->normalize_url( $url );
		}

		return home_url( '/' . ltrim( $url, '/' ) );
	}

	/**
	 * Compare two URLs by host, path and query (scheme, a "www." prefix and the
	 * case of the host ignored). A trailing slash is significant: "/old" →
	 * "/old/" is a normal redirect, not a loop.
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool True when they point to the same resource.
	 */
	private function same_url( $a, $b ) {
		$pa = wp_parse_url( $a );
		$pb = wp_parse_url( $b );

		if ( ! is_array( $pa ) || ! is_array( $pb ) ) {
			return false;
		}

		$host_a = strtolower( preg_replace( '/^www\./i', '', (string) ( $pa['host'] ?? '' ) ) );
		$host_b = strtolower( preg_replace( '/^www\./i', '', (string) ( $pb['host'] ?? '' ) ) );
		$path_a = (string) ( $pa['path'] ?? '' );
		$path_b = (string) ( $pb['path'] ?? '' );
		$path_a = '' === $path_a ? '/' : $path_a;
		$path_b = '' === $path_b ? '/' : $path_b;

		return $host_a === $host_b && $path_a === $path_b && (string) ( $pa['query'] ?? '' ) === (string) ( $pb['query'] ?? '' );
	}

	/**
	 * Check a single redirect for issues.
	 *
	 * @param array $redirect Redirect data.
	 * @return array Issues found.
	 */
	private function check_redirect( $redirect ) {
		$issues     = array();
		$source_url = $this->absolute_rule_url( $redirect['source'] );
		$dest       = $this->absolute_rule_url( $redirect['destination'] );
		$status     = (int) $redirect['status'];
		$origin     = $redirect['origin'];
		$dedupe     = $origin . '|' . $redirect['source'];

		// Only TSA's own rules can be rewritten by the chain fixer; chains in
		// other tools' rules are fixed in those tools. The same holds for the
		// module-rule fixer (should_be_301, redirect_to_404), which also needs
		// the rule's ID.
		$chain_fix_type  = 'WTSA' === $origin ? 'auto' : 'guided';
		$rule_id         = isset( $redirect['rule_id'] ) ? (int) $redirect['rule_id'] : 0;
		$module_fix_type = ( 'WTSA' === $origin && $rule_id > 0 ) ? 'auto' : 'guided';

		// Check 1: Redirect loop (source === destination). Compare host+path -
		// a cross-domain redirect to the same path is NOT a loop.
		if ( $this->same_url( $source_url, $dest ) && strtolower( (string) wp_parse_url( $source_url, PHP_URL_SCHEME ) ) === strtolower( (string) wp_parse_url( $dest, PHP_URL_SCHEME ) ) ) {
			$issues[] = $this->create_issue(
				'redirect_loop',
				$source_url,
				array(
					'source'      => $redirect['source'],
					'destination' => $dest,
					'origin'      => $origin,
					'dedupe_key'  => $dedupe,
				)
			);
			return $issues; // No need to check further.
		}

		// Check 2: Redirect chain - the stored destination itself redirects.
		$chain = $this->follow_redirects( $dest );

		// A chain that comes back to the rule's own source, or revisits any
		// URL, is a loop for visitors, not merely a slow chain.
		$loops_back = false;
		foreach ( $chain['chain'] as $hop_url ) {
			if ( $this->same_url( $hop_url, $source_url ) && strtolower( (string) wp_parse_url( $hop_url, PHP_URL_SCHEME ) ) === strtolower( (string) wp_parse_url( $source_url, PHP_URL_SCHEME ) ) ) {
				$loops_back = true;
				break;
			}
		}

		if ( 'loop' === $chain['final_status'] || $loops_back ) {
			$issues[] = $this->create_issue(
				'redirect_loop',
				$source_url,
				array(
					'source'      => $redirect['source'],
					'destination' => $dest,
					'chain'       => $chain['chain'],
					'origin'      => $origin,
					'dedupe_key'  => $dedupe,
				)
			);
			return $issues;
		}

		if ( $chain['hops'] >= 1 ) {
			$details = array(
				'source'     => $redirect['source'],
				'hops'       => $chain['hops'],
				'chain'      => $chain['chain'],
				'final'      => $chain['final'],
				'origin'     => $origin,
				'fix_type'   => ! empty( $chain['temporary'] ) ? 'guided' : $chain_fix_type,
				'dedupe_key' => $dedupe,
			);

			if ( ! empty( $chain['temporary'] ) ) {
				$details['note'] = __( 'One of the hops is a temporary redirect (302/303/307), for example a language or login redirect, so the final address may differ per visitor. Shorten the chain by hand.', 'technical-site-auditor' );
			}

			if ( ! empty( $this->capped_origins[ $origin ] ) ) {
				/* translators: %d: maximum number of checked redirect rules. */
				$details['note'] = sprintf( __( 'Only the first %d rules from this source were checked.', 'technical-site-auditor' ), self::MAX_REDIRECTION_RULES );
			}

			$issues[] = $this->create_issue( 'redirect_chain', $source_url, $details );
		}

		// Check 3: Redirect to a missing page.
		if ( 404 === $chain['final_status'] || 410 === $chain['final_status'] ) {
			$issues[] = $this->create_issue(
				'redirect_to_404',
				$source_url,
				array(
					'source'       => $redirect['source'],
					'destination'  => $chain['final'],
					'final_status' => $chain['final_status'],
					'origin'       => $origin,
					'rule_id'      => $rule_id,
					'fix_type'     => $module_fix_type,
					'dedupe_key'   => $dedupe,
				)
			);
		}

		// Check 4: Should be 301.
		if ( 302 === $status || 307 === $status ) {
			$issues[] = $this->create_issue(
				'should_be_301',
				$source_url,
				array(
					'source'         => $redirect['source'],
					'current_status' => $status,
					'origin'         => $origin,
					'rule_id'        => $rule_id,
					'fix_type'       => $module_fix_type,
					'dedupe_key'     => $dedupe,
				)
			);
		}

		return $issues;
	}

	/**
	 * Read a response header as a single string.
	 *
	 * A response can carry the same header twice (WordPress then returns an
	 * array); for Location the last value is the one clients follow.
	 *
	 * @param array|WP_Error $response HTTP response.
	 * @param string         $name     Header name.
	 * @return string Header value, '' when absent.
	 */
	private function header_string( $response, $name ) {
		$value = wp_remote_retrieve_header( $response, $name );

		if ( is_array( $value ) ) {
			$value = end( $value );
		}

		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Follow redirects to find chain and final destination.
	 *
	 * @param string $url URL to follow.
	 * @return array Chain info: hops, chain, final, final_status (int, or
	 *               'loop' when a URL repeats).
	 */
	private function follow_redirects( $url ) {
		// Runtime cache: many rules often share the same destination.
		if ( isset( $this->chain_cache[ $url ] ) ) {
			return $this->chain_cache[ $url ];
		}

		$chain        = array( $url );
		$hops         = 0;
		$max_hops     = 5;
		$final        = $url;
		$final_status = 0;
		$temporary    = false;

		while ( $hops < $max_hops && ! $this->past_deadline() ) {
			$response = wp_remote_head(
				$final,
				array(
					'timeout'     => 5,
					'redirection' => 0,
					'sslverify'   => false,
				)
			);

			if ( is_wp_error( $response ) ) {
				break;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( $status >= 301 && $status <= 308 && 304 !== $status ) {
				$location = $this->header_string( $response, 'location' );

				if ( '' === $location ) {
					break;
				}

				// Make absolute URL - resolve relative Location headers
				// against the CURRENT hop, not the home URL.
				if ( ! preg_match( '#^https?://#i', $location ) ) {
					$location = $this->normalize_url( $location, $final );
				}

				// Check for loop.
				if ( in_array( $location, $chain, true ) ) {
					$chain[]      = $location;
					$final_status = 'loop';
					break;
				}

				$chain[] = $location;
				$final   = $location;
				++$hops;

				if ( in_array( $status, array( 302, 303, 307 ), true ) ) {
					$temporary = true;
				}
			} else {
				$final_status = $status;
				break;
			}
		}

		$result = array(
			'hops'         => $hops,
			'chain'        => $chain,
			'final'        => $final,
			'final_status' => $final_status,
			'temporary'    => $temporary,
		);

		$this->chain_cache[ $url ] = $result;

		return $result;
	}

	/**
	 * Check common redirect scenarios.
	 *
	 * Only the "http → https uses a temporary redirect" case is reported here.
	 * A missing http → https or www/non-www redirect (the alternate address
	 * serving 200) is reported by the security checker as
	 * https_redirect_missing.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	private function check_common_redirects( $context ) {
		$issues = array();

		$site_url = home_url( '/' );

		// Decide HTTPS from the site address (and the scanner's real request
		// when available), never from is_ssl(): that is false in WP-CLI and
		// system-cron scans and behind TLS-terminating proxies.
		if ( is_array( $context ) && isset( $context['is_https'] ) ) {
			$is_https = (bool) $context['is_https'];
		} else {
			$is_https = 'https' === strtolower( (string) wp_parse_url( $site_url, PHP_URL_SCHEME ) );
		}

		if ( ! $is_https ) {
			return $issues;
		}

		$http_url = preg_replace( '#^https://#i', 'http://', $site_url );

		$response = wp_remote_head(
			$http_url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'sslverify'   => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $issues;
		}

		$status   = (int) wp_remote_retrieve_response_code( $response );
		$location = $this->header_string( $response, 'location' );

		if ( ( 302 === $status || 307 === $status ) && 0 === stripos( $location, 'https://' ) ) {
			$issues[] = $this->create_issue(
				'should_be_301',
				$http_url,
				array(
					'source'         => __( 'HTTP to HTTPS redirect', 'technical-site-auditor' ),
					'current_status' => $status,
					'origin'         => __( 'Server or hosting configuration', 'technical-site-auditor' ),
					'note'           => __( 'HTTP to HTTPS should use a 301 permanent redirect.', 'technical-site-auditor' ),
					'fix_type'       => 'guided',
					'dedupe_key'     => 'http_to_https',
				)
			);
		}

		return $issues;
	}
}
