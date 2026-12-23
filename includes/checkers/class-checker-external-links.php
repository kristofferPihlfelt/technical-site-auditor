<?php
/**
 * External Links Checker.
 *
 * Checks for broken external links, links that could not be verified,
 * parked/expired destination domains, missing noopener, and nofollow on
 * internal links.
 *
 * Request budget (3.3): every page gets at most EXTERNAL_BUDGET_SECONDS for
 * all its external requests together (HEAD, GET retry and parked-domain
 * fetch), so one page full of slow links can no longer outlast the scanner's
 * batch time limit and lose every issue on the page.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_External_Links class.
 *
 * Checks external link issues with caching for performance.
 */
class WTSA_Checker_External_Links extends WTSA_Checker_Base {

	/**
	 * Runtime cache for link checks.
	 *
	 * @var array
	 */
	private static $link_cache = array();

	/**
	 * Runtime cache for parked-domain verdicts, keyed by host.
	 *
	 * @var array
	 */
	private static $parked_cache = array();

	/**
	 * Persistent status cache loaded for this request (md5 => array( 'r' => result, 'e' => expires )).
	 *
	 * @var array|null
	 */
	private static $status_cache = null;

	/**
	 * Entries added during this request.
	 *
	 * @var array
	 */
	private static $status_dirty = array();

	/**
	 * Whether the shutdown flush is registered.
	 *
	 * @var bool
	 */
	private static $flush_registered = false;

	/**
	 * Max number of uncached external links checked per page.
	 *
	 * @var int
	 */
	const MAX_LINKS_PER_PAGE = 10;

	/**
	 * Max number of uncached parked-domain body fetches per page.
	 *
	 * Deliberately much lower than MAX_LINKS_PER_PAGE: this is a GET with a
	 * body, on top of the HEAD the link already cost. Cached host verdicts are
	 * free and do not count against this budget.
	 *
	 * @var int
	 */
	const MAX_PARKED_CHECKS_PER_PAGE = 3;

	/**
	 * Total seconds one page may spend on external requests.
	 *
	 * @var int
	 */
	const EXTERNAL_BUDGET_SECONDS = 20;

	/**
	 * Default timeout of a single external request (the
	 * external_link_timeout threshold overrides it, capped at 10 s).
	 *
	 * @var int
	 */
	const DEFAULT_TIMEOUT = 5;

	/**
	 * Maximum list entries stored in an issue's details.
	 *
	 * @var int
	 */
	const MAX_LIST_ITEMS = 50;

	/**
	 * Cache duration for working links (24 hours).
	 *
	 * @var int
	 */
	const CACHE_DURATION = 86400;

	/**
	 * Cache duration for errors and unverified answers (1 hour).
	 *
	 * @var int
	 */
	const ERROR_CACHE_DURATION = 3600;

	/**
	 * Option holding the status cache (one row instead of a transient pair
	 * per URL as in 3.2).
	 *
	 * @var string
	 */
	const STATUS_CACHE_OPTION = 'wtsa_extlink_cache';

	/**
	 * Maximum number of URLs kept in the status cache.
	 *
	 * @var int
	 */
	const STATUS_CACHE_MAX = 2000;

	/**
	 * Object-cache group used instead of the option on sites with a
	 * persistent object cache.
	 *
	 * @var string
	 */
	const STATUS_CACHE_GROUP = 'wtsa_extlink';

	/**
	 * User agent for external requests.
	 *
	 * @var string
	 */
	const USER_AGENT = 'Mozilla/5.0 (compatible; WTSA Link Checker/1.0)';

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'external_links';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'External Links', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'external_link_404'        => array(
				'title'       => __( 'Broken external link', 'technical-site-auditor' ),
				'description' => __( 'An external link returns 404 Not Found or 410 Gone, or its domain no longer resolves. Up to 10 new external links are checked per page on each scan (results are cached for 24 hours); answers that only mean "blocked" or "busy" are reported separately as unverified.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each listed link in your browser to confirm it is gone. Then edit the post or page (or the menu/widget for header and footer links), select the link and either: 1) change it to the resource\'s new address (search the site or the web for the page title), 2) point it to an archived copy on web.archive.org, or 3) remove the link and keep the surrounding text. Rescan to confirm.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'external_link_unverified' => array(
				'title'       => __( 'External link could not be verified', 'technical-site-auditor' ),
				'description' => __( 'The destination refused the automated check instead of answering it: rate limiting (429), temporarily unavailable (503), access denied (401/403), LinkedIn\'s 999 or a 400 from a social network. Many sites (LinkedIn, Instagram, Facebook, X, TikTok and sites behind bot protection) answer every checker this way, so this does not mean the link is broken.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each listed link in a normal browser. If it loads, nothing needs to change - you can ignore this issue for links to sites that always block checkers. If it really is gone, update or remove the link in the post, menu or widget that contains it.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'external_link_timeout'    => array(
				'title'       => __( 'External link timeout', 'technical-site-auditor' ),
				'description' => __( 'An external link did not answer within the request timeout (5 seconds by default).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the link in your browser. If the site is down or consistently very slow, replace the link with a more reliable source or an archived copy (web.archive.org), or remove it. If it loads normally, the destination was probably busy during the scan - rescan later before changing anything.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'external_link_parked'     => array(
				'title'       => __( 'External link points to a parked domain', 'technical-site-auditor' ),
				'description' => __( 'The link still returns HTTP 200, but the destination looks like a parked or for-sale domain rather than the site you linked to. Only links that already responded 200 are examined, and only a few per page.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each listed link yourself first, since detection is heuristic and a live site can occasionally look like a parked one. If the destination really is a parking or for-sale page: replace the link with the current home of the resource, link to an archived copy (web.archive.org), or remove the link and keep the surrounding text intact.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'external_no_noopener'     => array(
				'title'       => __( 'External link missing rel="noopener"', 'technical-site-auditor' ),
				'description' => __( 'An external link opens in a new tab (target="_blank") without rel="noopener" or rel="noreferrer". Current browsers already treat such links as noopener, so this is a hardening recommendation for older browsers. The automatic fix covers links inside post and page content only.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit the link and add rel="noopener" (WordPress\'s block editor does this automatically when you tick "Open in new tab" - re-saving the link is often enough). For links in custom HTML blocks, widgets or theme templates, add rel="noopener" to the <a> tag by hand. rel="noreferrer" alone also counts, but it hides the referrer from the destination\'s analytics.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_noopener',
			),
			'nofollow_internal'        => array(
				'title'       => __( 'Internal link has nofollow', 'technical-site-auditor' ),
				'description' => __( 'An internal link carries rel="nofollow". Links that WordPress and WooCommerce mark nofollow on purpose (comment reply links, add-to-cart buttons, login/logout and feed links, user-generated content) are not reported.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find where the link is created and remove nofollow from its rel attribute: in the block editor, select the link, open "Advanced" in the link popover (or switch the block to "Edit as HTML") and delete nofollow; in menus, check the "Link Relationship (XFN)" field (enable it under Screen Options in Appearance → Menus); in page builders, look for a "nofollow" toggle on the button or link module; SEO plugins (Yoast, Rank Math) also have per-link nofollow checkboxes. Keep nofollow only where you deliberately do not vouch for the target.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'affiliate_links_unsponsored' => array(
				'title'       => __( 'Affiliate link without rel="sponsored"', 'technical-site-auditor' ),
				'description' => __( 'A link to one of the affiliate hosts you listed under Settings → Checks & thresholds has neither rel="sponsored" nor rel="nofollow". Search engines ask for paid and affiliate links to be marked that way. The check only runs when that list has entries.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Mark each listed link as sponsored. Block editor: select the link, open its settings (the pencil or the "Advanced" section of the link popover) and switch on "Mark as sponsored" or "Add nofollow" where your WordPress version or SEO plugin offers it; otherwise choose "Edit as HTML" on the block and add rel="sponsored" to the <a> tag (keep any existing values, for example rel="sponsored noopener"). Affiliate plugins such as ThirstyAffiliates or Pretty Links have a global setting for this. Links in menus (Appearance → Menus → enable "Link Relationship (XFN)" under Screen Options), widgets and theme templates are changed where they are defined. If a listed host is not an affiliate network after all, remove it from the list under Settings → Checks & thresholds.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'add_sponsored_rel',
				'collapse'    => true,
			),
		);
	}

	/**
	 * The user's affiliate host list (Settings → Checks & thresholds).
	 *
	 * Empty by default, which switches affiliate_links_unsponsored off.
	 *
	 * @return string[] Lower-case host names.
	 */
	public static function affiliate_hosts() {
		$stored = get_option( 'wtsa_affiliate_hosts', array() );

		return self::sanitize_affiliate_hosts( is_array( $stored ) ? implode( "\n", array_filter( $stored, 'is_string' ) ) : '' );
	}

	/**
	 * Turn the textarea value into a list of host names.
	 *
	 * One host per line. A pasted URL is reduced to its host, a leading
	 * "www." and "*." are dropped (a listed host always covers its
	 * subdomains) and anything that is not a host name with a dot is
	 * discarded. At most 200 entries.
	 *
	 * @param string $raw Textarea value.
	 * @return string[] Unique lower-case host names.
	 */
	public static function sanitize_affiliate_hosts( $raw ) {
		$hosts = array();

		foreach ( preg_split( '/[\r\n,]+/', (string) $raw ) as $line ) {
			$line = strtolower( trim( $line ) );

			if ( '' === $line ) {
				continue;
			}

			// A URL or host/path: keep the host.
			$line = preg_replace( '#^[a-z][a-z0-9+.-]*://#', '', $line );
			$line = preg_replace( '#^//#', '', $line );
			$line = preg_replace( '#[/?\#].*$#', '', $line );
			$line = preg_replace( '#:\d+$#', '', $line );
			$line = preg_replace( '#^(?:\*\.)?(?:www\.)?#', '', $line );
			$line = rtrim( $line, '.' );

			if ( '' === $line || strlen( $line ) > 253 || false === strpos( $line, '.' ) ) {
				continue;
			}

			if ( ! preg_match( '/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/', $line ) || false !== strpos( $line, '..' ) ) {
				continue;
			}

			$hosts[ $line ] = true;

			if ( count( $hosts ) >= 200 ) {
				break;
			}
		}

		return array_keys( $hosts );
	}

	/**
	 * Whether a host is a listed host or a subdomain of one.
	 *
	 * @param string   $host  Host name.
	 * @param string[] $hosts Listed hosts (lower-case).
	 * @return bool
	 */
	public static function host_in_list( $host, array $hosts ) {
		$host = strtolower( rtrim( trim( (string) $host ), '.' ) );

		if ( '' === $host ) {
			return false;
		}

		foreach ( $hosts as $listed ) {
			$listed = (string) $listed;

			if ( '' !== $listed && ( $host === $listed || '.' . $listed === substr( $host, -strlen( $listed ) - 1 ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Run external link checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();

		if ( empty( $context['xpath'] ) || ! ( $context['xpath'] instanceof DOMXPath ) ) {
			return $issues;
		}

		$xpath = $context['xpath'];
		$url   = $context['url'];
		$base  = ( ! empty( $context['final_url'] ) && is_string( $context['final_url'] ) ) ? $context['final_url'] : $url;

		$is_singular = ! empty( $context['is_singular'] ) || ! empty( $context['post_id'] );
		$post_id     = ! empty( $context['post_id'] ) ? (int) $context['post_id'] : 0;

		$budget = array(
			'start'    => microtime( true ),
			'seconds'  => self::EXTERNAL_BUDGET_SECONDS,
			'deadline' => isset( $context['deadline'] ) ? (int) $context['deadline'] : 0,
		);

		$timeout = (int) $this->threshold( 'external_link_timeout', self::DEFAULT_TIMEOUT );
		$timeout = max( 2, min( 10, $timeout ) );

		$links = $xpath->query( '//a[@href]' );

		if ( ! $links ) {
			return $issues;
		}

		$external_links  = array();
		$noopener_issues = array(
			'content'  => array(),
			'template' => array(),
		);
		$nofollow_issues = array(
			'content'  => array(),
			'template' => array(),
		);
		$affiliate_hosts  = self::affiliate_hosts();
		$affiliate_issues = array(
			'content'  => array(),
			'template' => array(),
		);

		foreach ( $links as $link ) {
			$href = trim( (string) $link->getAttribute( 'href' ) );

			if ( '' === $href || 0 === strpos( $href, '#' ) || preg_match( '#^(javascript|mailto|tel|sms|data|callto|fax):#i', $href ) ) {
				continue;
			}

			// Naked email addresses are handled by the links checker.
			if ( preg_match( '/^[^@\s\/:]+@[^@\s\/]+\.[^@\s\/]+$/', $href ) ) {
				continue;
			}

			if ( $this->has_ancestor_tag( $link, array( 'template' ) ) ) {
				continue;
			}

			$rel        = strtolower( (string) $link->getAttribute( 'rel' ) );
			$target     = strtolower( trim( (string) $link->getAttribute( 'target' ) ) );
			$normalized = $this->normalize_url( $href, $base );

			if ( ! preg_match( '#^https?://#i', $normalized ) ) {
				continue;
			}

			$region = $this->is_template_region( $link ) ? 'template' : 'content';

			if ( ! $this->is_internal_url( $normalized ) ) {
				// noopener: rel="noreferrer" implies noopener in every browser.
				if ( '_blank' === $target && ! $this->rel_has( $rel, 'noopener' ) && ! $this->rel_has( $rel, 'noreferrer' ) ) {
					$noopener_issues[ $region ][ $href ] = true;
				}

				// Affiliate hosts from the user's list (empty = check off).
				if ( ! empty( $affiliate_hosts )
					&& ! $this->rel_has( $rel, 'sponsored' )
					&& ! $this->rel_has( $rel, 'nofollow' )
					&& self::host_in_list( (string) wp_parse_url( $normalized, PHP_URL_HOST ), $affiliate_hosts ) ) {
					$affiliate_issues[ $region ][ $href ] = true;
				}

				// Share/intent URLs are unique per page and say nothing about
				// a destination worth verifying.
				if ( ! $this->is_share_url( $normalized ) ) {
					// Content wins when the same link is in both regions.
					if ( ! isset( $external_links[ $normalized ] ) || 'content' === $region ) {
						$external_links[ $normalized ] = $region;
					}
				}

				continue;
			}

			if ( $this->rel_has( $rel, 'nofollow' ) && ! $this->is_expected_nofollow( $link, $normalized, $rel ) ) {
				$nofollow_issues[ $region ][ $href ] = array(
					'href' => $this->truncate_url( $href ),
					'rel'  => $rel,
				);
			}
		}

		// noopener. The add_noopener fixer filters post content only, so
		// template links and pages without a post are guided.
		foreach ( $noopener_issues as $region => $hrefs ) {
			if ( empty( $hrefs ) ) {
				continue;
			}

			$list    = array_slice( array_keys( $hrefs ), 0, self::MAX_LIST_ITEMS );
			$details = array(
				'count'      => count( $hrefs ),
				'links'      => array_map(
					function ( $href ) {
						return $this->truncate_url( $href );
					},
					$list
				),
				'items'      => $this->items_from_urls( $list ),
				'location'   => $region,
				'dedupe_key' => $region,
			);

			if ( 'template' === $region || ! $is_singular ) {
				$details['fix_type'] = 'guided';
			} elseif ( $post_id > 0 ) {
				$details['post_id'] = $post_id;
			}

			$issues[] = $this->create_issue( 'external_no_noopener', $url, $details );
		}

		foreach ( $nofollow_issues as $region => $entries ) {
			if ( empty( $entries ) ) {
				continue;
			}

			$list = array_slice( array_values( $entries ), 0, self::MAX_LIST_ITEMS );

			$issues[] = $this->create_issue(
				'nofollow_internal',
				$url,
				array(
					'count'      => count( $entries ),
					'links'      => $list,
					'items'      => $this->items_from_urls( array_slice( array_keys( $entries ), 0, self::MAX_LIST_ITEMS ) ),
					'location'   => $region,
					'dedupe_key' => $region,
				)
			);
		}

		// Affiliate links. The add_sponsored_rel fixer filters post content
		// only, so template links and pages without a post are guided.
		foreach ( $affiliate_issues as $region => $hrefs ) {
			if ( empty( $hrefs ) ) {
				continue;
			}

			$list    = array_slice( array_keys( $hrefs ), 0, self::MAX_LIST_ITEMS );
			$details = array(
				'count'      => count( $hrefs ),
				'items'      => $this->items_from_urls( $list ),
				'location'   => $region,
				'dedupe_key' => $region,
			);

			if ( 'template' === $region || ! $is_singular ) {
				$details['fix_type'] = 'guided';
			} elseif ( $post_id > 0 ) {
				$details['post_id'] = $post_id;
			}

			$issues[] = $this->create_issue( 'affiliate_links_unsponsored', $url, $details );
		}

		// Status checks. Cached links are free and always included; uncached
		// links are limited per page and by the time budget.
		$links_to_check = array();
		$uncached_count = 0;

		foreach ( $external_links as $external_url => $region ) {
			if ( null !== $this->get_cached_result( $external_url ) ) {
				$links_to_check[ $external_url ] = $region;
			} elseif ( $uncached_count < self::MAX_LINKS_PER_PAGE ) {
				$links_to_check[ $external_url ] = $region;
				++$uncached_count;
			}
		}

		$empty_regions = array(
			'content'  => array(),
			'template' => array(),
		);
		$broken        = $empty_regions;
		$unverified    = $empty_regions;
		$timeouts      = $empty_regions;
		$ok_links      = array();

		foreach ( $links_to_check as $external_url => $region ) {
			$status = $this->check_external_link( $external_url, $timeout, $budget );

			if ( null === $status ) {
				// Budget exhausted before this link: unknown, not reported.
				continue;
			}

			if ( 'timeout' === $status ) {
				$timeouts[ $region ][] = array(
					'href'    => $this->truncate_url( $external_url ),
					'url'     => $external_url,
					'timeout' => $timeout,
				);
				continue;
			}

			if ( 'dns' === $status ) {
				$broken[ $region ][] = array(
					'href'   => $this->truncate_url( $external_url ),
					'url'    => $external_url,
					'status' => __( 'Domain does not resolve', 'technical-site-auditor' ),
				);
				continue;
			}

			// A TLS handshake failure, a refused connection, an egress
			// firewall or WP_HTTP_BLOCK_EXTERNAL say nothing about the link.
			if ( 'error' === $status ) {
				$unverified[ $region ][] = array(
					'href'   => $this->truncate_url( $external_url ),
					'url'    => $external_url,
					'status' => __( 'Connection error', 'technical-site-auditor' ),
				);
				continue;
			}

			$code = (int) $status;

			if ( $code >= 200 && $code < 400 ) {
				// Only links that answered 200 are candidates for the
				// parked-domain check further down.
				if ( 200 === $code ) {
					$ok_links[] = $external_url;
				}
				continue;
			}

			if ( 404 === $code || 410 === $code ) {
				$broken[ $region ][] = array(
					'href'   => $this->truncate_url( $external_url ),
					'url'    => $external_url,
					'status' => $code,
				);
				continue;
			}

			// Everything else (401/403/429/503/999, 400 from social networks,
			// other 4xx/5xx after the GET retry) cannot tell "broken" from
			// "blocked" or "busy".
			$unverified[ $region ][] = array(
				'href'   => $this->truncate_url( $external_url ),
				'url'    => $external_url,
				'status' => $code,
			);
		}

		$issues = array_merge( $issues, $this->build_status_issues( 'external_link_404', $url, $broken ) );
		$issues = array_merge( $issues, $this->build_status_issues( 'external_link_unverified', $url, $unverified ) );
		$issues = array_merge( $issues, $this->build_status_issues( 'external_link_timeout', $url, $timeouts ) );

		// Parked / expired domains among the links that answered 200.
		$parked_links = $this->find_parked_links( $ok_links, $timeout, $budget );

		if ( ! empty( $parked_links ) ) {
			$items = array();

			foreach ( $parked_links as $parked ) {
				$items[] = array(
					'label' => $parked['href'] . ( '' !== $parked['signals'] ? ' (' . $parked['signals'] . ')' : '' ),
					'url'   => $parked['url'],
				);
			}

			$issues[] = $this->create_issue(
				'external_link_parked',
				$url,
				array(
					'count' => count( $parked_links ),
					'links' => array_map(
						static function ( $entry ) {
							unset( $entry['url'] );
							return $entry;
						},
						$parked_links
					),
					'items' => $items,
				)
			);
		}

		$this->register_flush();

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Build one issue per region for a status list.
	 *
	 * Split by region so header/footer findings carry the same fingerprint on
	 * every page and can be collapsed into one site-wide issue.
	 *
	 * @param string $slug    Issue type.
	 * @param string $url     Page URL.
	 * @param array  $regions Region => list of entries (href, url, status|timeout).
	 * @return array Issues.
	 */
	private function build_status_issues( $slug, $url, $regions ) {
		$issues = array();

		foreach ( $regions as $region => $entries ) {
			if ( empty( $entries ) ) {
				continue;
			}

			$entries = array_slice( $entries, 0, self::MAX_LIST_ITEMS );
			$links   = array();
			$items   = array();

			foreach ( $entries as $entry ) {
				$item_url = $entry['url'];
				unset( $entry['url'] );

				$links[] = $entry;

				if ( isset( $entry['status'] ) ) {
					$label = is_numeric( $entry['status'] )
						/* translators: 1: link URL, 2: HTTP status code */
						? sprintf( __( '%1$s (HTTP %2$d)', 'technical-site-auditor' ), $entry['href'], (int) $entry['status'] )
						: $entry['href'] . ' (' . $entry['status'] . ')';
				} else {
					$label = $entry['href'];
				}

				$items[] = array(
					'label' => $label,
					'url'   => $item_url,
				);
			}

			$issues[] = $this->create_issue(
				$slug,
				$url,
				array(
					'count'      => count( $entries ),
					'links'      => $links,
					'items'      => $items,
					'location'   => $region,
					'dedupe_key' => $region,
				)
			);
		}

		return $issues;
	}

	/**
	 * Whether a rel attribute contains a token.
	 *
	 * @param string $rel   Lowercased rel value.
	 * @param string $token Token.
	 * @return bool
	 */
	private function rel_has( $rel, $token ) {
		return '' !== $rel && in_array( $token, preg_split( '/\s+/', trim( $rel ) ), true );
	}

	/**
	 * Internal nofollow links that WordPress, WooCommerce or the site owner
	 * add on purpose.
	 *
	 * - core comment reply / cancel-reply / "log in to reply" links (#respond,
	 *   replytocom, comment-reply-link);
	 * - WooCommerce add-to-cart buttons (?add-to-cart=, add_to_cart_button);
	 * - login, logout, register, admin and feed links;
	 * - rel="ugc" / rel="sponsored" (user-generated or paid, by definition).
	 *
	 * @param DOMElement $link       Link element.
	 * @param string     $normalized Normalized URL.
	 * @param string     $rel        Lowercased rel.
	 * @return bool
	 */
	private function is_expected_nofollow( $link, $normalized, $rel ) {
		if ( $this->rel_has( $rel, 'ugc' ) || $this->rel_has( $rel, 'sponsored' ) ) {
			return true;
		}

		$class = ' ' . strtolower( (string) $link->getAttribute( 'class' ) ) . ' ';
		$id    = strtolower( (string) $link->getAttribute( 'id' ) );

		foreach ( array( 'comment-reply-link', 'comment-reply-login', 'add_to_cart_button', 'ajax_add_to_cart', 'product_type_variable', 'product_type_grouped' ) as $known_class ) {
			if ( false !== strpos( $class, ' ' . $known_class . ' ' ) ) {
				return true;
			}
		}

		if ( 'cancel-comment-reply-link' === $id ) {
			return true;
		}

		$lower = strtolower( $normalized );

		$patterns = array(
			'#respond',
			'replytocom=',
			'add-to-cart=',
			'wp-login.php',
			'/wp-admin',
			'action=logout',
			'/customer-logout',
			'/feed',
			'?feed=',
			'?s=',
			'&s=',
			'?share=',
		);

		foreach ( $patterns as $pattern ) {
			if ( false !== strpos( $lower, $pattern ) ) {
				return true;
			}
		}

		// Links inside the comments area are user-generated.
		for ( $parent = $link->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode ) {
			$parent_class = ' ' . strtolower( (string) $parent->getAttribute( 'class' ) ) . ' ';

			if ( false !== strpos( $parent_class, ' comment-content ' ) || false !== strpos( $parent_class, ' comment-body ' ) || false !== strpos( $parent_class, ' wp-block-comment-content ' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Share / intent URLs: per-page generated, never worth a request.
	 *
	 * @param string $url Normalized URL.
	 * @return bool
	 */
	private function is_share_url( $url ) {
		$host = strtolower( preg_replace( '/^www\./i', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );

		$rules = array(
			'facebook.com'         => array( '/sharer', '/share.php', '/dialog/share', '/dialog/feed' ),
			'm.facebook.com'       => array( '/sharer' ),
			'twitter.com'          => array( '/intent', '/share', '/home' ),
			'x.com'                => array( '/intent', '/share' ),
			'linkedin.com'         => array( '/sharing', '/sharearticle', '/cws/share' ),
			'pinterest.com'        => array( '/pin/create' ),
			'reddit.com'           => array( '/submit' ),
			'tumblr.com'           => array( '/widgets/share', '/share' ),
			'api.whatsapp.com'     => array( '/send' ),
			'web.whatsapp.com'     => array( '/send' ),
			't.me'                 => array( '/share' ),
			'telegram.me'          => array( '/share' ),
			'bsky.app'             => array( '/intent' ),
			'threads.net'          => array( '/intent' ),
			'mastodonshare.com'    => array( '' ),
			'getpocket.com'        => array( '/save', '/edit' ),
			'news.ycombinator.com' => array( '/submitlink' ),
		);

		if ( 'wa.me' === $host ) {
			return true;
		}

		if ( ! isset( $rules[ $host ] ) ) {
			return false;
		}

		foreach ( $rules[ $host ] as $prefix ) {
			if ( '' === $prefix || 0 === strpos( $path, strtolower( $prefix ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Hosts that answer automated requests with 999/403/400/429 regardless of
	 * whether the page exists.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private function is_bot_hostile_host( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );

		foreach ( array( 'linkedin.com', 'instagram.com', 'facebook.com', 'fb.com', 'x.com', 'twitter.com', 'tiktok.com', 'lnkd.in' ) as $hostile ) {
			if ( $host === $hostile || substr( $host, -strlen( '.' . $hostile ) ) === '.' . $hostile ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a link sits in a site-wide template region (header, footer,
	 * menu, sidebar) rather than in the main content.
	 *
	 * @param DOMNode $node Link element.
	 * @return bool
	 */
	private function is_template_region( $node ) {
		$in_landmark = false;

		for ( $parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode ) {
			$tag  = strtolower( $parent->nodeName );
			$role = strtolower( trim( (string) $parent->getAttribute( 'role' ) ) );

			if ( 'main' === $tag || 'article' === $tag || 'main' === $role || 'article' === $role ) {
				return false;
			}

			if ( in_array( $tag, array( 'nav', 'header', 'footer', 'aside' ), true )
				|| in_array( $role, array( 'navigation', 'banner', 'contentinfo', 'complementary' ), true ) ) {
				$in_landmark = true;
			}
		}

		return $in_landmark;
	}

	/**
	 * Whether a node has an ancestor with one of the given tag names.
	 *
	 * @param DOMNode $node Node.
	 * @param array   $tags Lowercase tag names.
	 * @return bool
	 */
	private function has_ancestor_tag( $node, $tags ) {
		for ( $parent = $node->parentNode; $parent instanceof DOMElement; $parent = $parent->parentNode ) {
			if ( in_array( strtolower( $parent->nodeName ), $tags, true ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build an 'items' list from plain URLs.
	 *
	 * @param array $urls URLs.
	 * @return array List of array( 'label' => ..., 'url' => ... ).
	 */
	private function items_from_urls( $urls ) {
		$items = array();

		foreach ( $urls as $item_url ) {
			$items[] = array(
				'label' => (string) $item_url,
				'url'   => (string) $item_url,
			);
		}

		return $items;
	}

	/**
	 * Seconds left in the page's external-request budget (0 when exhausted).
	 *
	 * @param array $budget Budget.
	 * @return int
	 */
	private function remaining_time( $budget ) {
		$left = (int) floor( $budget['seconds'] - ( microtime( true ) - $budget['start'] ) );

		if ( ! empty( $budget['deadline'] ) ) {
			$left = min( $left, (int) $budget['deadline'] - time() );
		}

		return max( 0, $left );
	}

	/**
	 * Find links whose destination looks like a parked / for-sale domain.
	 *
	 * Runs only on links that already returned HTTP 200, because a parked
	 * domain is precisely the case the status check waves through: the domain
	 * resolves, the server answers 200, and the page is an ad.
	 *
	 * Budget: at most self::MAX_PARKED_CHECKS_PER_PAGE uncached hosts per page,
	 * one GET each, capped at 64 KB of body, and only while the page's time
	 * budget lasts. Verdicts are cached per HOST for 24 hours.
	 *
	 * @param array $ok_links Links that responded 200.
	 * @param int   $timeout  Request timeout in seconds.
	 * @param array $budget   Page time budget.
	 * @return array List of array( 'href', 'url', 'host', 'signals' ).
	 */
	private function find_parked_links( $ok_links, $timeout, $budget ) {
		// On a laptop or a development box the outbound requests this makes
		// are usually blocked or answered by a captive portal / ISP search
		// page, which looks exactly like a parked domain. Skip entirely.
		if ( $this->is_local_environment() ) {
			return array();
		}

		$parked         = array();
		$seen_hosts     = array();
		$uncached_count = 0;

		foreach ( $ok_links as $external_url ) {
			$host = strtolower( (string) wp_parse_url( $external_url, PHP_URL_HOST ) );

			if ( '' === $host || isset( $seen_hosts[ $host ] ) ) {
				continue;
			}

			$seen_hosts[ $host ] = true;

			$cached = $this->get_cached_parked_verdict( $host );

			if ( false === $cached ) {
				$left = $this->remaining_time( $budget );

				// Uncached hosts consume the small per-page request budget.
				if ( $uncached_count >= self::MAX_PARKED_CHECKS_PER_PAGE || $left < 1 ) {
					continue;
				}

				++$uncached_count;

				$cached = $this->check_parked_domain( $external_url, $host, min( $timeout, $left ) );
			}

			if ( ! is_array( $cached ) || empty( $cached['parked'] ) ) {
				continue;
			}

			$parked[] = array(
				'href'    => $this->truncate_url( $external_url ),
				'url'     => $external_url,
				'host'    => $host,
				'signals' => ( isset( $cached['signals'] ) && is_array( $cached['signals'] ) ) ? implode( ', ', $cached['signals'] ) : '',
			);

			if ( count( $parked ) >= 10 ) {
				break;
			}
		}

		return $parked;
	}

	/**
	 * Read a cached parked-domain verdict for a host.
	 *
	 * @param string $host Host name.
	 * @return array|false Verdict array, or false when not cached.
	 */
	private function get_cached_parked_verdict( $host ) {
		if ( isset( self::$parked_cache[ $host ] ) ) {
			return self::$parked_cache[ $host ];
		}

		$cached = get_transient( 'wtsa_parked_' . md5( $host ) );

		if ( false !== $cached && is_array( $cached ) ) {
			self::$parked_cache[ $host ] = $cached;
			return $cached;
		}

		return false;
	}

	/**
	 * Fetch a page and decide whether the domain is parked.
	 *
	 * Detection is heuristic, and a false accusation against a live site is
	 * worse than missing a parked one, so the threshold is deliberately strict:
	 *
	 *   FLAG when one HIGH-CONFIDENCE signal is present:
	 *     - a known parking service loaded as an asset (script/iframe/link src
	 *       or form action pointing at sedoparking, bodis, parkingcrew, dan.com,
	 *       afternic, hugedomains, cashparking, ...);
	 *     - a meta refresh redirecting to one of those known parking hosts.
	 *
	 *   OTHERWISE flag only when at least TWO independent weak signals agree:
	 *     - a sale phrase ("this domain is for sale", "buy this domain", ...);
	 *     - a <title> that is just the bare domain, optionally followed by a
	 *       sale phrase;
	 *     - a parking-service brand name appearing anywhere in the markup.
	 *
	 *   And weak signals are ignored entirely on pages with real content
	 *   (200+ words or 20+ links in the first 64 KB). Parked pages are thin;
	 *   an article that merely writes about domain parking is not.
	 *
	 * Verdicts are cached per host for 24 hours; a failed fetch is cached for
	 * one hour as "not parked" so the scan does not retry it constantly.
	 *
	 * @param string $url     URL that already returned 200.
	 * @param string $host    Host name (cache key).
	 * @param int    $timeout Request timeout in seconds.
	 * @return array Verdict array with 'parked' (bool) and 'signals' (array).
	 */
	private function check_parked_domain( $url, $host, $timeout ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => $timeout,
				'redirection'         => 3,
				'reject_unsafe_urls'  => true,
				'sslverify'           => false,
				'user-agent'          => 'Mozilla/5.0 (compatible; WTSA Link Checker/1.0)',
				'limit_response_size' => 64 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			// Inconclusive - never flag, and retry in an hour rather than daily.
			$verdict = array(
				'parked'  => false,
				'signals' => array(),
			);

			self::$parked_cache[ $host ] = $verdict;
			set_transient( 'wtsa_parked_' . md5( $host ), $verdict, HOUR_IN_SECONDS );

			return $verdict;
		}

		$body    = (string) wp_remote_retrieve_body( $response );
		$verdict = $this->analyze_parked_html( $body, $host );

		self::$parked_cache[ $host ] = $verdict;
		set_transient( 'wtsa_parked_' . md5( $host ), $verdict, self::CACHE_DURATION );

		return $verdict;
	}

	/**
	 * Apply the parking heuristics to an HTML body.
	 *
	 * Separated from the HTTP call so the thresholds are testable in isolation.
	 *
	 * @param string $body HTML body (may be truncated at 64 KB).
	 * @param string $host Host the body came from.
	 * @return array Verdict array with 'parked' (bool) and 'signals' (array).
	 */
	private function analyze_parked_html( $body, $host ) {
		$verdict = array(
			'parked'  => false,
			'signals' => array(),
		);

		if ( '' === trim( $body ) ) {
			return $verdict;
		}

		$lower = strtolower( $body );

		// Guard: a page with real content is not a parked page, whatever
		// strings happen to appear in its markup. This runs BEFORE every
		// signal, high-confidence ones included - a page that is 800 words of
		// article and 60 links is a live site even if it embeds something from
		// a domain marketplace, and being wrong here means publicly calling a
		// customer's partner site expired.
		$text  = $this->extract_text( $body );
		$words = $this->count_words( $text );
		$links = preg_match_all( '#<a\s[^>]*href#i', $body );

		if ( $words >= 200 || $links >= 20 ) {
			return $verdict;
		}

		// Known parking / domain-marketplace hosts. These are compared as
		// HOSTS parsed out of the markup's URLs - never as substrings of the
		// body. Several of them (dan.com, sav.com, above.com) are short enough
		// to occur inside ordinary text and filenames: "brendan.compton.jpg"
		// contains "dan.com", and substring matching turned that single image
		// into a "high-confidence" parked verdict.
		$parking_hosts = array(
			'sedoparking.com',
			'sedo.com',
			'bodis.com',
			'parkingcrew.net',
			'parkingcrew.com',
			'above.com',
			'dan.com',
			'undeveloped.com',
			'afternic.com',
			'hugedomains.com',
			'cashparking.com',
			'domainmarket.com',
			'brandbucket.com',
			'sav.com',
			'uniregistry.com',
			'skenzo.com',
			'parklogic.com',
			'namedrive.com',
			'fabulous.com',
		);

		// Brand names distinctive enough to be safe as a plain substring.
		// Deliberately excludes every ambiguous entry above - "sedo", "dan",
		// "sav", "above", "voodoo" and "fabulous" all appear in ordinary
		// English text, filenames and unrelated brand names.
		$parking_brands = array(
			'parkingcrew',
			'sedoparking',
			'hugedomains',
			'afternic',
			'brandbucket',
			'cashparking',
			'domainmarket.com',
			'undeveloped.com',
			'uniregistry',
			'namedrive',
			'parklogic',
			'skenzo',
		);

		// HIGH CONFIDENCE 1: a parking service loaded as an asset. A live site
		// does not pull scripts, frames or forms from a parking provider.
		$asset_hosts   = $this->extract_attribute_hosts( $body, array( 'src', 'action' ) );
		$matched_asset = $this->match_parking_host( $asset_hosts, $parking_hosts );

		if ( false !== $matched_asset ) {
			$verdict['parked']    = true;
			$verdict['signals'][] = 'parking-service asset (' . $matched_asset . ')';

			return $verdict;
		}

		// HIGH CONFIDENCE 2: meta refresh to a known parking host.
		$refresh_hosts   = $this->extract_meta_refresh_hosts( $body );
		$matched_refresh = $this->match_parking_host( $refresh_hosts, $parking_hosts );

		if ( false !== $matched_refresh ) {
			$verdict['parked']    = true;
			$verdict['signals'][] = 'meta refresh to parking host (' . $matched_refresh . ')';

			return $verdict;
		}

		$signals = array();

		// WEAK 1: an explicit sale phrase.
		$sale_phrases = array(
			'domain is for sale',
			'domain name is for sale',
			'this domain may be for sale',
			'may be for sale',
			'buy this domain',
			'purchase this domain',
			'inquire about this domain',
			'the owner of this domain',
			'this domain is parked',
			'domain parked',
			'parked free, courtesy of',
			'this webpage was generated by the domain owner',
			'domain for sale',
			'make an offer',
		);

		foreach ( $sale_phrases as $phrase ) {
			if ( strpos( $lower, $phrase ) !== false ) {
				$signals[] = 'sale phrase';
				break;
			}
		}

		// WEAK 2: a <title> that is just the bare domain (optionally followed by
		// a sale phrase). Parked pages title themselves after the domain.
		if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $body, $title_match ) ) {
			$title      = strtolower( trim( wp_strip_all_tags( $title_match[1] ) ) );
			$bare_host  = preg_replace( '/^www\./', '', $host );
			$title_bare = preg_replace( '/^www\./', '', $title );

			if ( $title_bare === $bare_host ) {
				$signals[] = 'title is the bare domain';
			} elseif ( preg_match( '/^' . preg_quote( $bare_host, '/' ) . '\s*[-|–:]\s*(.{0,60})$/u', $title_bare, $suffix ) ) {
				if ( preg_match( '/(for sale|is available|buy|domain|parked|offer)/i', $suffix[1] ) ) {
					$signals[] = 'title is the bare domain plus a sale phrase';
				}
			}
		}

		// WEAK 3: a parking service appears as the HOST of a link on the page,
		// or one of the unambiguous brand names appears in the markup.
		$link_hosts   = $this->extract_attribute_hosts( $body, array( 'href' ) );
		$matched_link = $this->match_parking_host( array_merge( $asset_hosts, $refresh_hosts, $link_hosts ), $parking_hosts );

		if ( false !== $matched_link ) {
			$signals[] = 'links to parking service (' . $matched_link . ')';
		} else {
			foreach ( $parking_brands as $brand ) {
				if ( strpos( $lower, $brand ) !== false ) {
					$signals[] = 'parking-service name in markup';
					break;
				}
			}
		}

		// THRESHOLD: two independent weak signals.
		if ( count( $signals ) >= 2 ) {
			$verdict['parked']  = true;
			$verdict['signals'] = $signals;
		}

		return $verdict;
	}

	/**
	 * Collect the hosts of the URLs held by the given HTML attributes.
	 *
	 * Values are parsed as URLs and reduced to their host component, so a
	 * parking service can be recognised by its domain without a substring
	 * match against the whole document ever taking place.
	 *
	 * @param string $body       HTML body.
	 * @param array  $attributes Attribute names to read, e.g. array( 'src' ).
	 * @return array Unique lowercase hosts, without ports.
	 */
	private function extract_attribute_hosts( $body, $attributes ) {
		$hosts = array();

		$names   = implode( '|', array_map( 'preg_quote', $attributes ) );
		$pattern = '#(?:^|[\s/])(?:' . $names . ')\s*=\s*("[^"]*"|\'[^\']*\'|[^\s"\'>]+)#i';

		if ( ! preg_match_all( $pattern, $body, $matches ) ) {
			return array();
		}

		foreach ( $matches[1] as $raw ) {
			$host = $this->url_host( trim( $raw, "\"'" ) );

			if ( '' !== $host ) {
				$hosts[ $host ] = true;
			}
		}

		return array_keys( $hosts );
	}

	/**
	 * Collect the hosts a meta refresh redirects to.
	 *
	 * @param string $body HTML body.
	 * @return array Unique lowercase hosts.
	 */
	private function extract_meta_refresh_hosts( $body ) {
		$hosts = array();

		if ( ! preg_match_all( '#<meta[^>]+http-equiv\s*=\s*["\']?refresh["\']?[^>]*>#i', $body, $tags ) ) {
			return array();
		}

		foreach ( $tags[0] as $tag ) {
			if ( ! preg_match( '#content\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', $tag, $content_match ) ) {
				continue;
			}

			$content = trim( $content_match[1], "\"'" );

			if ( ! preg_match( '#url\s*=\s*(.+)$#is', $content, $url_match ) ) {
				continue;
			}

			$host = $this->url_host( trim( $url_match[1], " \t\r\n\"';" ) );

			if ( '' !== $host ) {
				$hosts[ $host ] = true;
			}
		}

		return array_keys( $hosts );
	}

	/**
	 * Reduce a URL to a normalised host, or an empty string.
	 *
	 * @param string $url URL or URL-ish attribute value.
	 * @return string Lowercase host without port or trailing dot.
	 */
	private function url_host( $url ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES ) );

		if ( '' === $url ) {
			return '';
		}

		// Protocol-relative URLs have a host but no scheme for the parser.
		if ( 0 === strpos( $url, '//' ) ) {
			$url = 'https:' . $url;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( empty( $host ) ) {
			return '';
		}

		return rtrim( strtolower( (string) $host ), '.' );
	}

	/**
	 * Find the first parking service among a list of hosts.
	 *
	 * Matches the host exactly, or as a proper subdomain of it - "dan.com" and
	 * "www.dan.com" match, "brendan.com" and "notdan.com" do not.
	 *
	 * @param array $hosts         Hosts found in the markup.
	 * @param array $parking_hosts Known parking service hosts.
	 * @return string|false The matched parking host, or false.
	 */
	private function match_parking_host( $hosts, $parking_hosts ) {
		foreach ( $hosts as $host ) {
			foreach ( $parking_hosts as $parking ) {
				if ( $host === $parking ) {
					return $parking;
				}

				$suffix = '.' . $parking;

				if ( strlen( $host ) > strlen( $suffix ) && substr( $host, -strlen( $suffix ) ) === $suffix ) {
					return $parking;
				}
			}
		}

		return false;
	}


	/**
	 * Check external link status.
	 *
	 * HEAD first (GET straight away for hosts that reject HEAD from bots);
	 * one GET retry for 400/401/403/405/429/501/503/999. Each request is
	 * capped by the remaining page budget.
	 *
	 * Cached in two levels: runtime and one persistent option row (24 h for
	 * working links, 1 h for errors and unverified answers).
	 *
	 * @param string $url     URL to check.
	 * @param int    $timeout Timeout in seconds.
	 * @param array  $budget  Page time budget.
	 * @return string|int|null Status code, 'timeout', 'dns', 'error', or null when the budget ran out.
	 */
	private function check_external_link( $url, $timeout, $budget ) {
		$cached = $this->get_cached_result( $url );

		if ( null !== $cached ) {
			return $cached;
		}

		$left = $this->remaining_time( $budget );

		if ( $left < 1 ) {
			return null;
		}

		$args = array(
			'timeout'            => min( $timeout, $left ),
			'redirection'        => 3,
			'reject_unsafe_urls' => true,
			'sslverify'          => false,
			'user-agent'         => self::USER_AGENT,
			'headers'     => array(
				'Accept' => 'text/html,application/xhtml+xml,*/*;q=0.8',
			),
		);

		$hostile = $this->is_bot_hostile_host( $url );

		if ( $hostile ) {
			$args['limit_response_size'] = 64 * KB_IN_BYTES;
			$response                    = wp_remote_get( $url, $args );
		} else {
			$response = wp_remote_head( $url, $args );
		}

		$result = $this->response_result( $response );

		if ( ! $hostile && is_int( $result ) && in_array( $result, array( 400, 401, 403, 405, 429, 501, 503, 999 ), true ) ) {
			$left = $this->remaining_time( $budget );

			if ( $left >= 1 ) {
				$args['timeout']             = min( $timeout, $left );
				$args['limit_response_size'] = 64 * KB_IN_BYTES;

				$retry = $this->response_result( wp_remote_get( $url, $args ) );

				if ( 'timeout' !== $retry && 'error' !== $retry ) {
					$result = $retry;
				}
			}
		}

		$ok = is_int( $result ) && $result >= 200 && $result < 400;

		$this->set_cached_result( $url, $result, ( $ok || 404 === $result || 410 === $result ) ? self::CACHE_DURATION : self::ERROR_CACHE_DURATION );

		return $result;
	}

	/**
	 * Reduce an HTTP response to a status code or an error class.
	 *
	 * @param array|WP_Error $response Response.
	 * @return int|string Status code, 'timeout', 'dns' or 'error'.
	 */
	private function response_result( $response ) {
		if ( is_wp_error( $response ) ) {
			$error = strtolower( $response->get_error_message() );

			if ( false !== strpos( $error, 'timed out' ) || false !== strpos( $error, 'timeout' ) ) {
				return 'timeout';
			}

			if ( false !== strpos( $error, 'resolve host' ) || false !== strpos( $error, 'could not resolve' ) || false !== strpos( $error, 'name or service not known' ) ) {
				return 'dns';
			}

			return 'error';
		}

		return (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Read a cached result.
	 *
	 * @param string $url URL.
	 * @return string|int|null
	 */
	private function get_cached_result( $url ) {
		if ( array_key_exists( $url, self::$link_cache ) ) {
			return self::$link_cache[ $url ];
		}

		$hash = md5( $url );

		if ( wp_using_ext_object_cache() ) {
			$value = wp_cache_get( $hash, self::STATUS_CACHE_GROUP );

			if ( is_array( $value ) && array_key_exists( 'r', $value ) ) {
				self::$link_cache[ $url ] = $value['r'];
				return $value['r'];
			}

			return null;
		}

		$this->load_status_cache();

		$entry = isset( self::$status_dirty[ $hash ] ) ? self::$status_dirty[ $hash ] : ( isset( self::$status_cache[ $hash ] ) ? self::$status_cache[ $hash ] : null );

		if ( is_array( $entry ) && isset( $entry['e'] ) && (int) $entry['e'] > time() && array_key_exists( 'r', $entry ) ) {
			self::$link_cache[ $url ] = $entry['r'];
			return $entry['r'];
		}

		return null;
	}

	/**
	 * Store a result.
	 *
	 * @param string     $url    URL.
	 * @param string|int $result Result.
	 * @param int        $ttl    Lifetime in seconds.
	 * @return void
	 */
	private function set_cached_result( $url, $result, $ttl ) {
		self::$link_cache[ $url ] = $result;

		$hash = md5( $url );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $hash, array( 'r' => $result ), self::STATUS_CACHE_GROUP, $ttl );
			return;
		}

		$this->load_status_cache();

		self::$status_dirty[ $hash ] = array(
			'r' => $result,
			'e' => time() + (int) $ttl,
		);

		$this->register_flush();
	}

	/**
	 * Load the persistent status cache once per request.
	 *
	 * @return void
	 */
	private function load_status_cache() {
		if ( null !== self::$status_cache ) {
			return;
		}

		$stored = get_option( self::STATUS_CACHE_OPTION, array() );

		self::$status_cache = is_array( $stored ) ? $stored : array();
	}

	/**
	 * Register the shutdown flush once.
	 *
	 * @return void
	 */
	private function register_flush() {
		if ( self::$flush_registered ) {
			return;
		}

		self::$flush_registered = true;

		register_shutdown_function( array( $this, 'flush_status_cache' ) );
	}

	/**
	 * Write this request's additions to the status cache: one option row,
	 * merged with concurrent writers, expired entries pruned, size capped.
	 *
	 * Public because it is the shutdown callback.
	 *
	 * @return void
	 */
	public function flush_status_cache() {
		if ( empty( self::$status_dirty ) ) {
			return;
		}

		$dirty = self::$status_dirty;

		self::$status_dirty = array();

		wp_cache_delete( self::STATUS_CACHE_OPTION, 'options' );
		$stored = get_option( self::STATUS_CACHE_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$now    = time();

		foreach ( $stored as $hash => $entry ) {
			if ( ! is_array( $entry ) || ! isset( $entry['e'] ) || (int) $entry['e'] <= $now ) {
				unset( $stored[ $hash ] );
			}
		}

		$stored = array_merge( $stored, $dirty );

		if ( count( $stored ) > self::STATUS_CACHE_MAX ) {
			$stored = array_slice( $stored, -self::STATUS_CACHE_MAX, null, true );
		}

		update_option( self::STATUS_CACHE_OPTION, $stored, false );

		self::$status_cache = $stored;
	}

	/**
	 * Truncate URL for display.
	 *
	 * @param string $url URL to truncate.
	 * @return string Truncated URL.
	 */
	private function truncate_url( $url ) {
		if ( strlen( $url ) > 70 ) {
			return substr( $url, 0, 35 ) . '...' . substr( $url, -30 );
		}
		return $url;
	}

	/**
	 * Clear cache.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$link_cache   = array();
		self::$parked_cache = array();
	}
}
