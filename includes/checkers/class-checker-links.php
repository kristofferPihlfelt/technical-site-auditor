<?php
/**
 * Links Checker.
 *
 * Checks for broken internal links, redirect links, anchor text issues and
 * orphan pages.
 *
 * Safety rules for the HTTP probes this checker sends (3.3):
 *
 * - It never requests a URL that DOES something: add-to-cart, cart item
 *   removal, logout, comment reply, nonce-carrying, wp-admin, wp-login.php,
 *   feeds, search results, WooCommerce AJAX/API endpoints. WooCommerce ignores
 *   the HTTP method, so a HEAD to ?add-to-cart=ID used to create a cart and a
 *   session and fire woocommerce_add_to_cart for analytics/ad pixels.
 * - It never requests a link marked rel="nofollow": that is how WordPress and
 *   WooCommerce themselves mark action links.
 * - Probes have a per-page time budget and honour the scanner's deadline.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Links class.
 *
 * Checks internal link issues.
 */
class WTSA_Checker_Links extends WTSA_Checker_Base {

	/**
	 * Runtime cache of checked URLs: url => array( 'status' => int, 'location' => string ).
	 *
	 * @var array
	 */
	private static $url_cache = array();

	/**
	 * Option holding the scan-scoped status cache (one row for the whole scan,
	 * replacing the 3.2 wtsa_intlink_<md5> transient per URL).
	 *
	 * @var string
	 */
	const STATUS_CACHE_OPTION = 'wtsa_intlink_cache';

	/**
	 * Maximum number of URLs kept in the status cache.
	 *
	 * @var int
	 */
	const STATUS_CACHE_MAX = 3000;

	/**
	 * Object-cache group used instead of the option on sites with a
	 * persistent object cache.
	 *
	 * @var string
	 */
	const STATUS_CACHE_GROUP = 'wtsa_intlink';

	/**
	 * Lifetime of an object-cache entry (a scan never runs this long).
	 *
	 * @var int
	 */
	const STATUS_CACHE_TTL = 43200;

	/**
	 * Seconds one page may spend probing internal links. Links not probed
	 * when the budget runs out stay unknown on this page and are picked up by
	 * later pages from the shared cache.
	 *
	 * @var int
	 */
	const PROBE_BUDGET_SECONDS = 20;

	/**
	 * Timeout for a single internal probe.
	 *
	 * @var int
	 */
	const PROBE_TIMEOUT = 3;

	/**
	 * Prefix of the append-only link-graph chunks. One option row per scan
	 * batch request: wtsa_lgc_<scan_id>_<random>. Overlapping batches never
	 * read-modify-write the same row, so none can overwrite another's edges.
	 *
	 * @var string
	 */
	const GRAPH_CHUNK_PREFIX = 'wtsa_lgc_';

	/**
	 * Maximum list entries stored in an issue's details.
	 *
	 * @var int
	 */
	const MAX_LIST_ITEMS = 50;

	/**
	 * Sample source pages kept for an aggregated menu/footer link.
	 *
	 * @var int
	 */
	const MAX_SAMPLE_URLS = 5;

	/**
	 * Maximum number of orphan pages reported from a single scan.
	 *
	 * @var int
	 */
	const MAX_ORPHAN_ISSUES = 50;

	/**
	 * Share of a scan's URLs that may go uninspected and the orphan report
	 * still be trusted.
	 *
	 * Deliberately small. Every page the scan could not read is a page that
	 * might hold the one inbound link that keeps some other page off this
	 * list, and the user has no way to check that from the report.
	 *
	 * @var float
	 */
	const ORPHAN_FAILURE_TOLERANCE = 0.02;

	/**
	 * Hard ceiling on that tolerance, in pages.
	 *
	 * 2% of a 5000-URL scan is 100 unread pages, which is not a rounding error
	 * however small the share looks.
	 *
	 * @var int
	 */
	const ORPHAN_MAX_UNINSPECTED = 10;

	/**
	 * Published entries in unscanned post types that still allow a report.
	 *
	 * Below this the scan is only blind to a handful of pages and the report
	 * goes out with a caveat naming them; at or above it, the blind spot is
	 * large enough that "nothing links here" cannot be claimed at all.
	 *
	 * @var int
	 */
	const ORPHAN_MAX_UNSCANNED_CONTENT = 5;

	/**
	 * link_depth_deep: scans with fewer URLs than this are not judged (on a
	 * small site every page is close to everything).
	 *
	 * @var int
	 */
	const DEPTH_MIN_PAGES = 20;

	/**
	 * link_depth_deep: scans with more URLs than this store no link edges
	 * (keeps the chunks and the end-of-scan pass small), so nothing is
	 * reported for them.
	 *
	 * @var int
	 */
	const DEPTH_MAX_PAGES = 3000;

	/**
	 * link_depth_deep: link targets stored per page. A page with more is
	 * marked as partly read, which is counted against the whole report.
	 *
	 * @var int
	 */
	const DEPTH_MAX_EDGES_PER_PAGE = 500;

	/**
	 * link_depth_deep: a page is reported when it is more than this many
	 * clicks from the front page.
	 *
	 * @var int
	 */
	const DEPTH_LIMIT = 3;

	/**
	 * link_depth_deep: most pages reported per scan (deepest first).
	 *
	 * @var int
	 */
	const MAX_DEPTH_ISSUES = 30;

	/**
	 * Link-graph data accumulated during this request, keyed by scan ID.
	 *
	 * Each entry: array( 'total' => int, 'seen' => array( index => true ),
	 * 'linked' => array( index => true ), 'nav' => array( key => entry ) ).
	 * Written once per request as a new chunk (see flush_request_state()).
	 *
	 * @var array
	 */
	private static $pending_chunks = array();

	/**
	 * Status cache loaded from the option for this request.
	 *
	 * @var array|null array( 'scan_id' => int, 'map' => array( md5 => array( 's' => int, 'l' => string ) ) )
	 */
	private static $status_cache = null;

	/**
	 * Status cache entries added during this request (md5 => entry).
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
	 * Per-request cache of scan states, keyed by the scan ID looked up.
	 *
	 * Value is false when there is no usable scan. Keyed rather than a single
	 * slot so a request that touches two scans cannot reuse the wrong one.
	 *
	 * @var array
	 */
	private static $scan_state = array();

	/**
	 * Scan ID the current page belongs to (for the status cache).
	 *
	 * @var int
	 */
	private $current_scan_id = 0;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'links';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Internal Links', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'broken_internal_link' => array(
				'title'       => __( 'Broken internal link', 'technical-site-auditor' ),
				'description' => __( 'An internal link points to a page that returns an error (404, 410 or a server error). Links in the site header, footer, menus and sidebars are reported once for the whole site, with the number of pages they appear on.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'For each listed link: 1) Open the target URL in a private browser window to confirm the error. 2) If the page moved, edit the linking content (Pages/Posts → Edit, select the link and change its URL) to the new address. For links in the header, footer or menus, edit them in Appearance → Menus (classic themes) or Appearance → Editor → Navigation / Patterns (block themes), or in the widget or page-builder template that holds them. 3) If the page was deleted on purpose, remove the link, or restore the page from the trash (Posts/Pages → Trash → Restore). 4) If old links exist elsewhere on the web, also add a 301 redirect from the old URL to the closest replacement with your SEO or redirect plugin. Rescan to confirm.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'link_via_redirect'    => array(
				'title'       => __( 'Link via redirect', 'technical-site-auditor' ),
				'description' => __( 'An internal link points to a URL that redirects (301/302/307/308) instead of to the final address. The automatic fix rewrites links inside post and page content only; links in menus, widgets and templates are reported once for the whole site and must be changed by hand.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each listed URL and note the address it ends up on (the "redirects to" value). Then edit the linking post or page, select the link and replace its URL with the final address, keeping the same anchor text. For links in menus, edit them in Appearance → Menus or Appearance → Editor → Navigation; for widgets and page-builder headers/footers, edit the template that holds them. Common causes are an http:// link on an https site, a missing trailing slash, or a page whose slug was changed. Keep the redirect itself in place for visitors arriving from outside.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'update_redirect_link',
			),
			'click_here_anchor'    => array(
				'title'       => __( 'Generic anchor text', 'technical-site-auditor' ),
				'description' => __( 'A link\'s accessible name is generic, such as "click here", "read more" or "here". The accessible name is what screen readers announce: aria-labelledby, then aria-label, then the visible text (including image alt text), then the title attribute.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Rewrite the link text so it says where the link goes, for example "View our pricing plans" instead of "Click here". In the block editor, select the link text and type the new wording. If the design needs a short visible label such as "Read more" (theme archive buttons, WooCommerce product buttons), keep it and add an aria-label that names the destination, e.g. aria-label="Read more about Winter boots" - most themes and WooCommerce already do this, and those links are not reported.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'empty_anchor'         => array(
				'title'       => __( 'Link without an accessible name', 'technical-site-auditor' ),
				'description' => __( 'A link has no visible text, no image alt text, no aria-label, no aria-labelledby and no title, so screen readers announce it only as "link" (WCAG 2.4.4). Links hidden from assistive technology (aria-hidden="true") are not reported.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give every link a name. For an image link, select the image in the editor and fill in "Alternative text" with the destination (e.g. "Home" for a logo link). For an icon-only link (social icons, cart icon), add visually hidden text or an aria-label such as aria-label="Our Instagram"; in the Social Icons block, set each icon\'s label. If the link duplicates a neighbouring text link (e.g. a thumbnail next to the post title), either merge them into one link or add aria-hidden="true" and tabindex="-1" to the duplicate.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
				'collapse'    => true,
			),
			'orphan_page'          => array(
				'title'       => __( 'Orphan page', 'technical-site-auditor' ),
				'description' => __( 'No link to this page was found on any of the pages included in this scan. Blog posts listed in the paginated blog index are not reported.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'First decide whether the page should exist at all - if it is obsolete, delete it or redirect it to the page that replaced it. If it should stay, link to it from where visitors would look for it: the relevant hub or category page, related posts, or a navigation menu (Appearance → Menus, or Appearance → Editor → Navigation on block themes). One link from a well-connected page is enough for discovery, but links from genuinely related content help more. If the page is deliberately unlinked (a campaign landing page, a thank-you page), set it to noindex in your SEO plugin or ignore this issue.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'email_missing_mailto' => array(
				'title'       => __( 'Email link missing mailto:', 'technical-site-auditor' ),
				'description' => __( 'An email address is used as a link destination without the mailto: prefix, so the browser treats it as a page address. The automatic fix rewrites these links inside post and page content; links in widgets, menus and templates must be changed by hand.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Edit each link and change its URL from "you@example.com" to "mailto:you@example.com". In the block editor, select the linked text, open the link settings and add mailto: in front of the address. For links in menus, use Appearance → Menus (or the Navigation block in Appearance → Editor) and change the custom link URL; also check text widgets, footer patterns and page-builder modules.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_mailto_links',
			),
			'link_depth_deep'      => array(
				'title'       => __( 'Page is more than three clicks from the front page', 'technical-site-auditor' ),
				'description' => __( 'Following the links in the HTML of the scanned pages, starting at the front page, this page takes four or more clicks to reach. Deep pages are found late by visitors and crawled less often by search engines. Pages in a navigation menu count as one click away. The check only reports when the scan read every page in full and could account for every internal link on the front page and the pages one click from it; otherwise it stays silent. Links that only exist after JavaScript runs are not seen.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Shorten the path to the page: 1) Link it from a page that is close to the front page - its parent or hub page, a related page that is in the menu, or the front page itself. 2) If it is an important page, add it to a menu under Appearance → Menus (or the Navigation block in Appearance → Editor), for example the footer menu. 3) For a group of deep pages, create or extend an overview page that lists them and link that overview from the menu. The details show the path the scan followed, so you can see where a shortcut link helps most. If the page is deep on purpose, ignore this notice.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run link checks.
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

		// Relative links resolve against the document that was actually
		// served, which differs from the scan URL after a redirect.
		$base = ( ! empty( $context['final_url'] ) && is_string( $context['final_url'] ) ) ? $context['final_url'] : $url;

		$this->current_scan_id = isset( $context['scan_id'] ) ? (int) $context['scan_id'] : 0;

		$budget = array(
			'start'    => microtime( true ),
			'seconds'  => self::PROBE_BUDGET_SECONDS,
			'deadline' => isset( $context['deadline'] ) ? (int) $context['deadline'] : 0,
		);

		$is_singular = ! empty( $context['is_singular'] ) || ! empty( $context['post_id'] );
		$post_id     = ! empty( $context['post_id'] ) ? (int) $context['post_id'] : 0;

		$links = $xpath->query( '//a[@href]' );

		if ( ! $links ) {
			return $issues;
		}

		$generic_patterns = $this->get_generic_patterns();

		// link_depth_deep: besides the targets themselves, note whether the
		// page links somewhere the scan cannot follow (see record_links()).
		$graph_scan  = $this->get_running_scan_state( $context );
		$track_depth = false !== $graph_scan && $this->tracks_link_depth( $graph_scan );
		$depth_info  = array(
			'dangling' => false,
			'partial'  => ! empty( $context['html_truncated'] ),
			'extra'    => array(),
		);

		$broken_links     = array();
		$redirect_links   = array();
		$internal_targets = array();
		$nav_hits         = array();
		$generic_anchors  = array(
			'content'  => array(),
			'template' => array(),
		);
		$empty_anchors    = array(
			'content'  => array(),
			'template' => array(),
		);
		$naked_emails     = array(
			'content'  => array(),
			'template' => array(),
		);

		foreach ( $links as $link ) {
			$href = trim( (string) $link->getAttribute( 'href' ) );

			if ( '' === $href || $this->is_non_navigational_href( $href ) ) {
				continue;
			}

			// Content inside <template> is never rendered.
			if ( $this->has_ancestor_tag( $link, array( 'template' ) ) ) {
				continue;
			}

			$region = $this->is_template_region( $link ) ? 'template' : 'content';

			// Email addresses without mailto: prefix. is_email() weeds out
			// lookalikes such as "image@2x.png".
			if ( preg_match( '/^[^@\s\/:]+@[^@\s\/]+\.[^@\s\/]+$/', $href ) && is_email( $href ) ) {
				$naked_emails[ $region ][ $href ] = true;
				continue;
			}

			$normalized = $this->normalize_url( $href, $base );

			// Only real web links from here on (skips whatsapp:, skype: ...).
			if ( ! preg_match( '#^https?://#i', $normalized ) ) {
				continue;
			}

			// Anchor quality applies to every link a visitor can reach,
			// internal or external - icon-only social links are external.
			// Links hidden from assistive technology and <noscript> copies
			// are skipped: nobody hears them.
			if ( ! $this->is_hidden_from_assistive_tech( $link ) && ! $this->has_ancestor_tag( $link, array( 'noscript' ) ) ) {
				$name = $this->get_accessible_name( $link, $xpath );

				if ( '' === $name ) {
					$empty_anchors[ $region ][ $href ] = true;
				} elseif ( $this->is_generic_name( $name, $generic_patterns ) ) {
					$generic_anchors[ $region ][ $href . '|' . $name ] = array(
						'href'   => $href,
						'anchor' => $name,
					);
				}
			}

			if ( ! $this->is_internal_url( $normalized ) ) {
				continue;
			}

			// Every internal link on this page is an inbound link for its
			// target (nofollow included - visitors still follow it).
			$internal_targets[ $normalized ] = true;

			// A target the scan does not hold (or a query-string view of one
			// it does) may link anywhere: "loose" until proven a dead end.
			$loose   = false;
			$in_scan = true;

			if ( $track_depth && ! $this->is_dead_end_url( $normalized ) ) {
				$in_scan = null !== $this->find_scan_index( $graph_scan, $normalized );
				$loose   = ! $in_scan || false !== strpos( $normalized, '?' );
			}

			$rel = strtolower( (string) $link->getAttribute( 'rel' ) );

			if ( ! $this->should_probe_internal( $normalized, $rel ) ) {
				if ( $loose ) {
					$depth_info['dangling'] = true;
				}

				continue;
			}

			$result = $this->check_internal_link( $normalized, $budget );
			$status = (int) $result['status'];

			if ( $loose ) {
				$landing = null;

				if ( ! $in_scan && $this->is_redirect_status( $status ) && ! $this->is_login_redirect( $result['location'] ) && false === strpos( (string) $result['location'], '?' ) ) {
					$landing = $this->find_scan_index( $graph_scan, (string) $result['location'] );
				}

				if ( null !== $landing ) {
					// Redirects to a scanned page: that page is the target.
					$depth_info['extra'][ $landing ] = true;
				} elseif ( $in_scan || ( ! $this->is_broken_status( $status ) && ! ( $this->is_redirect_status( $status ) && $this->is_login_redirect( $result['location'] ) ) ) ) {
					$depth_info['dangling'] = true;
				}
			}

			if ( $this->is_broken_status( $status ) ) {
				$kind = 'broken';
			} elseif ( $this->is_redirect_status( $status ) && ! $this->is_login_redirect( $result['location'] ) ) {
				$kind = 'redirect';
			} else {
				continue;
			}

			// Menu, header, footer and sidebar links repeat on every page:
			// accumulate them per target and report once from finalize().
			if ( 'template' === $region ) {
				$nav_hits[ $kind . '|' . $normalized ] = array(
					'kind'     => $kind,
					'target'   => $normalized,
					'href'     => $href,
					'status'   => $status,
					'location' => $result['location'],
				);
				continue;
			}

			if ( 'broken' === $kind ) {
				$broken_links[ $normalized ] = array(
					'href'   => $href,
					'status' => $status,
					'target' => $normalized,
				);
			} else {
				$redirect_links[ $href ] = array(
					'href'     => $href,
					'status'   => $status,
					'location' => $result['location'],
				);
			}
		}

		// Broken content links.
		if ( ! empty( $broken_links ) ) {
			$list  = array_slice( array_values( $broken_links ), 0, self::MAX_LIST_ITEMS );
			$items = array();
			$out   = array();

			foreach ( $list as $entry ) {
				$out[]   = array(
					'href'   => $entry['href'],
					'status' => $entry['status'],
				);
				$items[] = array(
					/* translators: 1: link URL, 2: HTTP status code */
					'label' => sprintf( __( '%1$s (HTTP %2$d)', 'technical-site-auditor' ), $entry['href'], $entry['status'] ),
					'url'   => $entry['target'],
				);
			}

			$issues[] = $this->create_issue(
				'broken_internal_link',
				$url,
				array(
					'count'      => count( $broken_links ),
					'links'      => $out,
					'items'      => $items,
					'location'   => 'content',
					'dedupe_key' => 'content',
				)
			);
		}

		// Redirecting content links. 'links' stays a list of raw hrefs: the
		// update_redirect_link fixer replaces exactly those strings.
		if ( ! empty( $redirect_links ) ) {
			$list  = array_slice( array_values( $redirect_links ), 0, self::MAX_LIST_ITEMS );
			$hrefs = array();
			$items = array();

			foreach ( $list as $entry ) {
				$hrefs[] = $entry['href'];
				$items[] = array(
					'label' => '' !== $entry['location']
						/* translators: 1: link URL, 2: HTTP status code, 3: redirect destination */
						? sprintf( __( '%1$s (HTTP %2$d, redirects to %3$s)', 'technical-site-auditor' ), $entry['href'], $entry['status'], $entry['location'] )
						/* translators: 1: link URL, 2: HTTP status code */
						: sprintf( __( '%1$s (HTTP %2$d)', 'technical-site-auditor' ), $entry['href'], $entry['status'] ),
					'url'   => $entry['href'],
				);
			}

			$details = array(
				'count'      => count( $redirect_links ),
				'links'      => $hrefs,
				'items'      => $items,
				'location'   => 'content',
				'dedupe_key' => 'content',
			);

			// The fixer maps the issue URL to a post and rewrites its content;
			// on archives and other non-singular pages there is no such post.
			if ( ! $is_singular || $post_id <= 0 ) {
				$details['fix_type'] = 'guided';
			} else {
				$details['post_id'] = $post_id;
			}

			// The fixer rewrites only 301/308 links; a page whose redirecting
			// links are all temporary would stay "fix active, still detected".
			$permanent = false;

			foreach ( $redirect_links as $entry ) {
				if ( in_array( (int) $entry['status'], array( 301, 308 ), true ) ) {
					$permanent = true;
					break;
				}
			}

			if ( ! $permanent ) {
				$details['fix_type'] = 'guided';
			}

			$issues[] = $this->create_issue( 'link_via_redirect', $url, $details );
		}

		// Generic anchors, split by region so template-level findings carry an
		// identical fingerprint on every page and can be collapsed site-wide.
		foreach ( $generic_anchors as $region => $anchors ) {
			if ( empty( $anchors ) ) {
				continue;
			}

			$list  = array_slice( array_values( $anchors ), 0, self::MAX_LIST_ITEMS );
			$items = array();

			foreach ( $list as $anchor ) {
				$items[] = array(
					/* translators: 1: link text, 2: link URL */
					'label' => sprintf( __( '"%1$s" → %2$s', 'technical-site-auditor' ), $anchor['anchor'], $anchor['href'] ),
					'url'   => $anchor['href'],
				);
			}

			$issues[] = $this->create_issue(
				'click_here_anchor',
				$url,
				array(
					'count'      => count( $anchors ),
					'anchors'    => $list,
					'items'      => $items,
					'location'   => $region,
					'dedupe_key' => $region,
				)
			);
		}

		foreach ( $empty_anchors as $region => $hrefs ) {
			if ( empty( $hrefs ) ) {
				continue;
			}

			$list = array_slice( array_keys( $hrefs ), 0, self::MAX_LIST_ITEMS );

			$issues[] = $this->create_issue(
				'empty_anchor',
				$url,
				array(
					'count'      => count( $hrefs ),
					'links'      => $list,
					'items'      => $this->items_from_urls( $list ),
					'location'   => $region,
					'dedupe_key' => $region,
				)
			);
		}

		foreach ( $naked_emails as $region => $emails ) {
			if ( empty( $emails ) ) {
				continue;
			}

			$list    = array_slice( array_keys( $emails ), 0, self::MAX_LIST_ITEMS );
			$items   = array();

			foreach ( $list as $email ) {
				$items[] = array(
					'label' => $email,
					'url'   => '',
				);
			}

			$details = array(
				'count'      => count( $emails ),
				'emails'     => $list,
				'items'      => $items,
				'location'   => $region,
				'dedupe_key' => $region,
			);

			// The fixer rewrites post content; template links and links on
			// pages without a post are out of its reach.
			if ( 'template' === $region || ! $is_singular || $post_id <= 0 ) {
				$details['fix_type'] = 'guided';
			} else {
				$details['post_id'] = $post_id;
			}

			$issues[] = $this->create_issue( 'email_missing_mailto', $url, $details );
		}

		// Feed this page's internal links (and its template-level link
		// findings) into the scan-wide state read by finalize().
		$this->record_links( $context, array_keys( $internal_targets ), $nav_hits, $track_depth ? $depth_info : null );

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Generic anchor texts (lowercase, without surrounding punctuation).
	 *
	 * @return array
	 */
	private function get_generic_patterns() {
		$generic_patterns = array(
			'click here',
			'click',
			'here',
			'read more',
			'more',
			'learn more',
			'continue',
			'continue reading',
			'this',
			'this link',
			'link',
			'more info',
			'more information',
			'details',
			'läs mer',
			'mer',
			'klicka här',
			'här',
		);

		/**
		 * Filter the list of generic anchor text patterns.
		 *
		 * @param array $generic_patterns Lowercase anchor texts considered generic.
		 */
		$generic_patterns = apply_filters( 'wtsa_generic_anchor_texts', $generic_patterns );

		return is_array( $generic_patterns ) ? $generic_patterns : array();
	}

	/**
	 * Whether an accessible name is one of the generic patterns.
	 *
	 * Surrounding punctuation and arrows ("Read more »", "Läs mer →") are
	 * ignored.
	 *
	 * @param string $name     Accessible name.
	 * @param array  $patterns Generic patterns.
	 * @return bool
	 */
	private function is_generic_name( $name, $patterns ) {
		$clean = function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
		$clean = preg_replace( '/^[^\p{L}\p{N}]+|[^\p{L}\p{N}]+$/u', '', $clean );
		$clean = preg_replace( '/\s+/u', ' ', (string) $clean );

		if ( '' === (string) $clean ) {
			return false;
		}

		return in_array( $clean, array_map( 'strval', $patterns ), true );
	}

	/**
	 * Hrefs that never lead to a page: fragments, scripts, mail/phone links.
	 *
	 * @param string $href Raw href.
	 * @return bool
	 */
	private function is_non_navigational_href( $href ) {
		if ( 0 === strpos( $href, '#' ) ) {
			return true;
		}

		return (bool) preg_match( '#^(javascript|mailto|tel|sms|data|callto|fax):#i', $href );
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
	 * Whether the page itself says noindex (robots meta tag or X-Robots-Tag).
	 *
	 * @param array $context Per-URL context from the scanner.
	 * @return bool
	 */
	private function page_is_noindexed( $context ) {
		if ( isset( $context['xpath'] ) && $context['xpath'] instanceof DOMXPath ) {
			$nodes = $context['xpath']->query( '//meta[translate(@name, "ROBTSGLE", "robtsgle")="robots" or translate(@name, "ROBTSGLE", "robtsgle")="googlebot"]/@content' );

			if ( $nodes ) {
				foreach ( $nodes as $node ) {
					if ( preg_match( '/\b(noindex|none)\b/i', (string) $node->nodeValue ) ) {
						return true;
					}
				}
			}
		}

		$headers = ( isset( $context['headers'] ) && is_array( $context['headers'] ) ) ? $context['headers'] : array();

		foreach ( $headers as $name => $value ) {
			if ( 'x-robots-tag' !== strtolower( (string) $name ) ) {
				continue;
			}

			// A doubled header arrives as an array.
			$value = is_array( $value ) ? implode( ', ', $value ) : (string) $value;

			if ( preg_match( '/\b(noindex|none)\b/i', $value ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Record one page's internal links and template-level link findings.
	 *
	 * Held in memory and written once per request as a NEW option row (an
	 * append-only chunk), never as a read-modify-write of a shared row: two
	 * batch requests that overlap would otherwise overwrite each other's edges
	 * and invent orphans. finalize() merges and deletes the chunks.
	 *
	 * @param array $context  Per-URL context from the scanner.
	 * @param array $targets  Normalized internal link targets found on the page.
	 * @param array $nav_hits Broken/redirecting links found in template regions.
	 * @param array|null $depth_info link_depth_deep data for this page, null
	 *                               when the scan stores no edges: 'dangling'
	 *                               (links somewhere the scan cannot follow),
	 *                               'partial' (not all links were read) and
	 *                               'extra' (set of scan indices reached
	 *                               through a redirect).
	 * @return void
	 */
	private function record_links( $context, $targets, $nav_hits = array(), $depth_info = null ) {
		$scan = $this->get_running_scan_state( $context );

		if ( false === $scan ) {
			return;
		}

		$scan_id = (int) $scan['scan_id'];

		if ( ! isset( self::$pending_chunks[ $scan_id ] ) ) {
			self::$pending_chunks[ $scan_id ] = array(
				'total'  => (int) $scan['total'],
				'seen'   => array(),
				'linked' => array(),
				'nav'    => array(),
			);
		}

		$this->register_flush();

		$current = $this->find_scan_index( $scan, $context['url'] );
		$edges   = array();

		if ( null !== $current ) {
			self::$pending_chunks[ $scan_id ]['seen'][ $current ] = true;

			// 'linked' is read by the orphan report only. A page that asks
			// not to be indexed (a thank-you page, a campaign landing page)
			// is unlinked on purpose, so it is taken out of that report here
			// rather than carried as a third set through every chunk.
			// 'noidx' keeps the fact itself for link_depth_deep (3.4).
			if ( $this->page_is_noindexed( $context ) ) {
				self::$pending_chunks[ $scan_id ]['linked'][ $current ] = true;
				self::$pending_chunks[ $scan_id ]['noidx'][ $current ]  = true;
			}
		}

		foreach ( $targets as $target ) {
			$index = $this->find_scan_index( $scan, $target );

			// A page linking to itself does not make it non-orphan.
			if ( null === $index || $index === $current ) {
				continue;
			}

			self::$pending_chunks[ $scan_id ]['linked'][ $index ] = true;
			$edges[ $index ]                                      = true;
		}

		// link_depth_deep: this page's outgoing edges. An entry is written
		// for every page that was read (an empty one included), so a page
		// without an entry is known to be unread at the end of the scan.
		if ( null !== $current && is_array( $depth_info ) ) {
			if ( ! empty( $depth_info['extra'] ) && is_array( $depth_info['extra'] ) ) {
				foreach ( array_keys( $depth_info['extra'] ) as $index ) {
					if ( (int) $index !== $current ) {
						$edges[ (int) $index ] = true;
					}
				}
			}

			$partial = ! empty( $depth_info['partial'] );

			if ( count( $edges ) > self::DEPTH_MAX_EDGES_PER_PAGE ) {
				$edges   = array_slice( $edges, 0, self::DEPTH_MAX_EDGES_PER_PAGE, true );
				$partial = true;
			}

			self::$pending_chunks[ $scan_id ]['edges'][ $current ] = implode( ',', array_keys( $edges ) );

			if ( $partial ) {
				self::$pending_chunks[ $scan_id ]['partial'][ $current ] = true;
			}

			if ( ! empty( $depth_info['dangling'] ) ) {
				self::$pending_chunks[ $scan_id ]['dangling'][ $current ] = true;
			}
		}

		foreach ( $nav_hits as $key => $hit ) {
			$hash = md5( $key );

			if ( ! isset( self::$pending_chunks[ $scan_id ]['nav'][ $hash ] ) ) {
				$hit['pages'] = array();
				$hit['count'] = 0;

				self::$pending_chunks[ $scan_id ]['nav'][ $hash ] = $hit;
			}

			$entry = &self::$pending_chunks[ $scan_id ]['nav'][ $hash ];

			if ( ! in_array( $context['url'], $entry['pages'], true ) ) {
				++$entry['count'];

				if ( count( $entry['pages'] ) < self::MAX_SAMPLE_URLS ) {
					$entry['pages'][] = (string) $context['url'];
				}
			}

			unset( $entry );
		}
	}

	/**
	 * Make sure the request's state is stored before the request ends.
	 *
	 * A shutdown callback rather than a call at the end of the batch: it also
	 * runs when a page takes the request down with it, so a batch that dies on
	 * its last URL still stores what the URLs before it found.
	 *
	 * @return void
	 */
	private function register_flush() {
		if ( self::$flush_registered ) {
			return;
		}

		self::$flush_registered = true;

		register_shutdown_function( array( $this, 'flush_request_state' ) );
	}

	/**
	 * Write this request's link-graph chunks and status-cache additions.
	 *
	 * Public because it is also the shutdown callback.
	 *
	 * @param int $scan_id Scan to flush, or 0 for all of them.
	 * @return void
	 */
	public function flush_request_state( $scan_id = 0 ) {
		$this->flush_link_graph( $scan_id );
		$this->flush_status_cache();
	}

	/**
	 * Write accumulated link-graph chunks, one new option row per scan.
	 *
	 * @param int $scan_id Scan to flush, or 0 for all of them.
	 * @return void
	 */
	public function flush_link_graph( $scan_id = 0 ) {
		if ( empty( self::$pending_chunks ) ) {
			return;
		}

		$scan_id = (int) $scan_id;

		foreach ( self::$pending_chunks as $id => $chunk ) {
			if ( $scan_id > 0 && (int) $id !== $scan_id ) {
				continue;
			}

			// Dropped before the write, so a failing write is not retried on
			// every later flush of the same request.
			unset( self::$pending_chunks[ $id ] );

			if ( ! is_array( $chunk ) || ( empty( $chunk['seen'] ) && empty( $chunk['linked'] ) && empty( $chunk['nav'] ) ) ) {
				continue;
			}

			$value = array(
				'scan_id' => (int) $id,
				'total'   => (int) $chunk['total'],
				'time'    => time(),
				'seen'    => implode( ',', array_map( 'intval', array_keys( $chunk['seen'] ) ) ),
				'linked'  => implode( ',', array_map( 'intval', array_keys( $chunk['linked'] ) ) ),
				'nav'     => $chunk['nav'],
			);

			// link_depth_deep (3.4). Only present when the scan stores edges.
			if ( isset( $chunk['edges'] ) && is_array( $chunk['edges'] ) ) {
				$value['edges'] = $chunk['edges'];

				foreach ( array( 'dangling', 'partial' ) as $set ) {
					$value[ $set ] = ! empty( $chunk[ $set ] ) ? implode( ',', array_map( 'intval', array_keys( $chunk[ $set ] ) ) ) : '';
				}
			}

			if ( ! empty( $chunk['noidx'] ) ) {
				$value['noidx'] = implode( ',', array_map( 'intval', array_keys( $chunk['noidx'] ) ) );
			}

			$name = self::GRAPH_CHUNK_PREFIX . (int) $id . '_' . substr( md5( uniqid( (string) wp_rand(), true ) ), 0, 12 );

			add_option( $name, $value, '', false );
		}
	}

	/**
	 * End-of-scan pass: report orphan pages and template-level link faults.
	 *
	 * Orphans can only be judged once every page of the scan has been seen, so
	 * this is where the merged link graph is compared against the scan's URL
	 * list. Broken and redirecting links found in menus, headers, footers and
	 * sidebars are reported here too - once per target instead of once per
	 * page they appear on.
	 *
	 * @param int   $scan_id Scan ID.
	 * @param array $context End-of-scan context, see WTSA_Checker_Base::finalize().
	 * @return array Issues found.
	 */
	public function finalize( $scan_id, $context = array() ) {
		$scan_id = (int) $scan_id;

		// The last batch runs finalize() in its own request, before the
		// shutdown flush - store what it accumulated first.
		$this->flush_request_state( $scan_id );

		// Nothing may accumulate for this scan afterwards.
		foreach ( self::$scan_state as $cache_key => $cached ) {
			if ( is_array( $cached ) && isset( $cached['scan_id'] ) && (int) $cached['scan_id'] === $scan_id ) {
				self::$scan_state[ $cache_key ] = false;
			}
		}

		// The state is consumed here and nowhere else. Read and delete it
		// before evaluating, so it cannot survive into a later scan even if
		// the evaluation below bails out or throws.
		$chunks = $this->consume_graph_chunks( $scan_id );

		// 3.2 stored the whole graph in one transient; drop any leftover.
		delete_transient( 'wtsa_link_graph_' . $scan_id );

		// The status cache belongs to this scan and is no longer needed.
		$this->drop_status_cache( $scan_id );

		$urls = ( isset( $context['urls'] ) && is_array( $context['urls'] ) ) ? $context['urls'] : array();
		$scan = $this->build_scan_state( $scan_id, $urls, ! empty( $context['truncated'] ) );

		if ( false === $scan ) {
			return array();
		}

		$merged = $this->merge_graph_chunks( $chunks, $scan );

		$issues = $this->build_template_link_issues( $merged['nav'] );

		if ( ! empty( $merged['seen'] ) ) {
			$issues = array_merge( $issues, $this->build_orphan_issues( $scan, $merged, count( $merged['seen'] ), $context ) );
			$issues = array_merge( $issues, $this->build_depth_issues( $scan, $merged, $context ) );
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Read and delete every link-graph chunk of a scan.
	 *
	 * Chunks of OLDER scans (cancelled scans never reach finalize()) are
	 * deleted along the way, so nothing piles up in wp_options.
	 *
	 * @param int $scan_id Scan ID.
	 * @return array List of chunk values.
	 */
	private function consume_graph_chunks( $scan_id ) {
		global $wpdb;

		$chunks = array();

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) ) {
			return $chunks;
		}

		// Read straight from the table: chunks were written by other
		// requests, so this request's options cache knows nothing of them.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( self::GRAPH_CHUNK_PREFIX ) . '%'
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return $chunks;
		}

		foreach ( $rows as $row ) {
			if ( ! preg_match( '/^' . preg_quote( self::GRAPH_CHUNK_PREFIX, '/' ) . '(\d+)_/', $row['option_name'], $m ) ) {
				continue;
			}

			$chunk_scan = (int) $m[1];

			if ( $chunk_scan > $scan_id ) {
				// A newer scan's state: not ours to touch.
				continue;
			}

			if ( $chunk_scan === $scan_id ) {
				$value = maybe_unserialize( $row['option_value'] );

				if ( is_array( $value ) ) {
					$chunks[] = $value;
				}
			}

			delete_option( $row['option_name'] );
		}

		return $chunks;
	}

	/**
	 * Merge link-graph chunks into one graph.
	 *
	 * @param array $chunks Chunk values.
	 * @param array $scan   Scan state.
	 * @return array array( 'seen' => set, 'linked' => set, 'nav' => array,
	 *               'edges' => array( index => "i,j,k" ), 'dangling' => set,
	 *               'partial' => set, 'noidx' => set ).
	 */
	private function merge_graph_chunks( $chunks, $scan ) {
		$merged = array(
			'seen'     => array(),
			'linked'   => array(),
			'nav'      => array(),
			'edges'    => array(),
			'dangling' => array(),
			'partial'  => array(),
			'noidx'    => array(),
		);

		foreach ( $chunks as $chunk ) {
			// The scan ID and URL count are stored inside the chunk as well as
			// in its name: a re-created scans table restarts the
			// auto-increment, and inheriting a previous scan's graph would
			// invent orphans out of thin air.
			if ( ! isset( $chunk['scan_id'], $chunk['total'] )
				|| (int) $chunk['scan_id'] !== (int) $scan['scan_id']
				|| (int) $chunk['total'] !== (int) $scan['total'] ) {
				continue;
			}

			// link_depth_deep. A batch that ran twice yields two entries for
			// a page: both lists are kept (a duplicate target costs nothing).
			if ( isset( $chunk['edges'] ) && is_array( $chunk['edges'] ) ) {
				foreach ( $chunk['edges'] as $source => $targets ) {
					if ( ! is_numeric( $source ) || ! is_string( $targets ) ) {
						continue;
					}

					$source = (int) $source;

					$merged['edges'][ $source ] = isset( $merged['edges'][ $source ] ) && '' !== $merged['edges'][ $source ]
						? $merged['edges'][ $source ] . ( '' !== $targets ? ',' . $targets : '' )
						: $targets;
				}
			}

			foreach ( array( 'seen', 'linked', 'dangling', 'partial', 'noidx' ) as $set ) {
				if ( empty( $chunk[ $set ] ) || ! is_string( $chunk[ $set ] ) ) {
					continue;
				}

				foreach ( explode( ',', $chunk[ $set ] ) as $index ) {
					if ( '' !== $index && is_numeric( $index ) ) {
						$merged[ $set ][ (int) $index ] = true;
					}
				}
			}

			if ( ! empty( $chunk['nav'] ) && is_array( $chunk['nav'] ) ) {
				foreach ( $chunk['nav'] as $hash => $hit ) {
					if ( ! is_array( $hit ) || empty( $hit['target'] ) || empty( $hit['kind'] ) ) {
						continue;
					}

					$pages = ( isset( $hit['pages'] ) && is_array( $hit['pages'] ) ) ? $hit['pages'] : array();
					$count = isset( $hit['count'] ) ? (int) $hit['count'] : count( $pages );

					if ( ! isset( $merged['nav'][ $hash ] ) ) {
						$hit['pages']            = array();
						$hit['count']            = 0;
						$merged['nav'][ $hash ] = $hit;
					}

					// A batch that was retried after a crash produces the
					// same pages twice; count each sample page once.
					$new_pages = array_diff( $pages, $merged['nav'][ $hash ]['pages'] );
					$overlap   = count( $pages ) - count( $new_pages );

					$merged['nav'][ $hash ]['count'] += max( 0, $count - $overlap );
					$merged['nav'][ $hash ]['pages']  = array_slice(
						array_merge( $merged['nav'][ $hash ]['pages'], array_values( $new_pages ) ),
						0,
						self::MAX_SAMPLE_URLS
					);
				}
			}
		}

		return $merged;
	}

	/**
	 * Report broken/redirecting menu, header, footer and sidebar links once
	 * per target.
	 *
	 * @param array $nav Merged template-level hits.
	 * @return array Issues.
	 */
	private function build_template_link_issues( $nav ) {
		$issues   = array();
		$home_url = home_url( '/' );

		foreach ( $nav as $hash => $hit ) {
			$pages  = ( isset( $hit['pages'] ) && is_array( $hit['pages'] ) ) ? array_values( $hit['pages'] ) : array();
			$count  = max( 1, isset( $hit['count'] ) ? (int) $hit['count'] : count( $pages ) );
			$href   = isset( $hit['href'] ) ? (string) $hit['href'] : (string) $hit['target'];
			$status = isset( $hit['status'] ) ? (int) $hit['status'] : 0;

			$common = array(
				'count'       => 1,
				'location'    => 'template',
				'site_wide'   => true,
				'target'      => (string) $hit['target'],
				'pages'       => $count,
				'sample_urls' => $pages,
				'dedupe_key'  => 'template:' . $hash,
				'note'        => sprintf(
					/* translators: %d: number of pages */
					_n(
						'This link sits in the site header, footer, a menu or a sidebar and was found on %d scanned page. Change it once where the menu, widget or template is edited.',
						'This link sits in the site header, footer, a menu or a sidebar and was found on %d scanned pages. Change it once where the menu, widget or template is edited.',
						$count,
						'technical-site-auditor'
					),
					$count
				),
			);

			if ( 'broken' === $hit['kind'] ) {
				$issues[] = $this->create_issue(
					'broken_internal_link',
					$home_url,
					array_merge(
						$common,
						array(
							'links' => array(
								array(
									'href'   => $href,
									'status' => $status,
								),
							),
							'items' => array(
								array(
									/* translators: 1: link URL, 2: HTTP status code */
									'label' => sprintf( __( '%1$s (HTTP %2$d)', 'technical-site-auditor' ), $href, $status ),
									'url'   => (string) $hit['target'],
								),
							),
						)
					)
				);
			} elseif ( 'redirect' === $hit['kind'] ) {
				$location = isset( $hit['location'] ) ? (string) $hit['location'] : '';

				$issues[] = $this->create_issue(
					'link_via_redirect',
					$home_url,
					array_merge(
						$common,
						array(
							'links'    => array( $href ),
							'items'    => array(
								array(
									'label' => '' !== $location
										/* translators: 1: link URL, 2: HTTP status code, 3: redirect destination */
										? sprintf( __( '%1$s (HTTP %2$d, redirects to %3$s)', 'technical-site-auditor' ), $href, $status, $location )
										/* translators: 1: link URL, 2: HTTP status code */
										: sprintf( __( '%1$s (HTTP %2$d)', 'technical-site-auditor' ), $href, $status ),
									'url'   => $href,
								),
							),
							// Menus and templates are not post content: the
							// content fixer cannot change these.
							'fix_type' => 'guided',
						)
					)
				);
			}
		}

		return $issues;
	}

	/**
	 * Compare the link graph against the scanned URLs and report orphans.
	 *
	 * @param array $scan       Scan state.
	 * @param array $state      Merged link graph (sets 'seen' and 'linked').
	 * @param int   $seen_count Number of URLs this checker actually inspected.
	 * @param array $context    End-of-scan context.
	 * @return array Issues found.
	 */
	private function build_orphan_issues( $scan, $state, $seen_count, $context = array() ) {
		$issues = array();

		// -------------------------------------------------------------------
		// DO NOT "SIMPLIFY" THE GUARDS BELOW AWAY.
		//
		// "Orphan" is a claim about the whole site: nothing anywhere links
		// here. It can only be made from a scan that actually saw the whole
		// site. If discovery was cut short by the max-URLs cap, a chunk of the
		// pages never loaded, or whole post types were never in the scan at
		// all, then the page's one inbound link may sit on exactly one of the
		// pages that was never looked at - and reporting it would be a false
		// accusation on a page the user cannot verify.
		// Staying silent costs a report; reporting costs trust.
		// -------------------------------------------------------------------

		// Discovery hit the cap: pages exist that were never fetched.
		if ( ! empty( $scan['truncated'] ) || ! empty( $context['truncated'] ) ) {
			return $issues;
		}

		// Tolerate a very small number of pages the scan could not inspect - a
		// single timed-out page must not throw the whole report away - but no
		// more than that. Both measures matter: 'seen' covers pages this
		// checker never got (fetch error, unparseable HTML) and failed_count is
		// the scanner's own honest count.
		$tolerance    = min(
			self::ORPHAN_MAX_UNINSPECTED,
			(int) ceil( $scan['total'] * self::ORPHAN_FAILURE_TOLERANCE )
		);
		$unseen       = $scan['total'] - $seen_count;
		$failed_count = isset( $context['failed_count'] ) ? (int) $context['failed_count'] : 0;

		if ( $unseen > $tolerance || $failed_count > $tolerance ) {
			return $issues;
		}

		// The scanner's own verdict on whether the scan covered its list. It
		// decides whether every issue has to carry the caveat that pages went
		// uninspected.
		$complete = array_key_exists( 'complete', $context )
			? ! empty( $context['complete'] )
			: ( 0 === $failed_count && 0 === $unseen );

		// Content in post types the scan never looked at is the blind spot
		// neither guard above can see.
		$unscanned = $this->get_unscanned_content( $scan, $context );

		if ( $unscanned['count'] >= self::ORPHAN_MAX_UNSCANNED_CONTENT ) {
			return $issues;
		}

		$front_page_id = (int) get_option( 'page_on_front' );
		$blog_page_id  = (int) get_option( 'page_for_posts' );

		// Every published post is reachable through the paginated blog index
		// (/page/2/, /page/3/ ...) whenever the site has one. The scan only
		// reads the first pages of that index, so judging posts would accuse
		// every post older than the first two pages of being an orphan.
		$has_posts_index = 'posts' === get_option( 'show_on_front' ) || $blog_page_id > 0;

		$note = $this->build_orphan_note( $scan, $context, $unscanned, $complete, $failed_count );

		$reported = 0;

		foreach ( $scan['list'] as $index => $entry ) {
			if ( $reported >= self::MAX_ORPHAN_ISSUES ) {
				break;
			}

			// Something linked here, or the page itself was never inspected.
			if ( isset( $state['linked'][ $index ] ) || ! isset( $state['seen'][ $index ] ) ) {
				continue;
			}

			// Archives, paged archives and the home entry are navigation
			// surfaces, not content.
			if ( 'singular' !== $entry['type'] ) {
				continue;
			}

			// Posts and pages only - custom post types are often deliberately
			// unlinked (e.g. landing pages, popups, builder templates).
			if ( ! in_array( $entry['post_type'], array( 'post', 'page' ), true ) ) {
				continue;
			}

			if ( 'post' === $entry['post_type'] && $has_posts_index ) {
				continue;
			}

			$post_id = (int) $entry['post_id'];

			if ( $post_id <= 0 ) {
				continue;
			}

			// The front page and the posts page are reachable by definition.
			if ( $post_id === $front_page_id || ( $blog_page_id && $post_id === $blog_page_id ) ) {
				continue;
			}

			// The privacy policy is linked from the login screen, consent
			// banners and forms that the scan does not read as page links.
			if ( $post_id === (int) get_option( 'wp_page_for_privacy_policy' ) ) {
				continue;
			}

			$post = get_post( $post_id );

			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}

			$issues[] = $this->create_issue(
				'orphan_page',
				$entry['url'],
				array(
					'post_id'       => $post_id,
					'post_type'     => $entry['post_type'],
					'pages_checked' => $seen_count,
					'pages_failed'  => $failed_count,
					'scan_complete' => (bool) $complete,
					'note'          => $note,
				)
			);

			++$reported;
		}

		return $issues;
	}

	/**
	 * Whether a scan stores link edges for link_depth_deep.
	 *
	 * Not on small sites (nothing is deep there), not on very large ones
	 * (storage) and not with plain permalinks, where the query string is the
	 * page and "a query-string view of a scanned page" cannot be told apart.
	 *
	 * @param array $scan Scan state.
	 * @return bool
	 */
	private function tracks_link_depth( $scan ) {
		$total = isset( $scan['total'] ) ? (int) $scan['total'] : 0;

		return $total >= self::DEPTH_MIN_PAGES
			&& $total <= self::DEPTH_MAX_PAGES
			&& empty( $scan['truncated'] )
			&& '' !== (string) get_option( 'permalink_structure' );
	}

	/**
	 * Whether an internal URL cannot lead a visitor on to other pages of
	 * the site: a file, a feed, the REST API, the login and admin screens, a
	 * "reply to comment" view of the same page.
	 *
	 * Deliberately a short list. Anything not on it that the scan does not
	 * hold counts as "may link anywhere" for link_depth_deep.
	 *
	 * @param string $url Normalized absolute URL.
	 * @return bool
	 */
	private function is_dead_end_url( $url ) {
		$path = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );

		// XML is not on the list: a sitemap opened in a browser is a page
		// full of links.
		if ( preg_match( '#\.(?:pdf|jpe?g|png|gif|webp|avif|svg|ico|bmp|tiff?|zip|rar|7z|gz|tar|docx?|xlsx?|pptx?|od[tsp]|csv|mp3|mp4|m4a|m4v|mov|webm|ogg|ogv|wav|avi|epub|css|js|woff2?|ttf|eot)$#', $path ) ) {
			return true;
		}

		$dead_paths = array(
			'#/wp-admin(/|$)#',
			'#/wp-login\.php#',
			'#/xmlrpc\.php#',
			'#/wp-cron\.php#',
			'#/wp-json(/|$)#',
			'#/feed(/|$)#',
			'#/(rss2?|rdf|atom)/?$#',
			'#/trackback/?$#',
		);

		foreach ( $dead_paths as $pattern ) {
			if ( preg_match( $pattern, $path ) ) {
				return true;
			}
		}

		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );

		if ( '' !== $query ) {
			$args = array();
			wp_parse_str( $query, $args );

			if ( array_intersect_key( $args, array_flip( array( 'replytocom', 'feed', 'rest_route', 'doing_wp_cron', 'download_file' ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Click depth of every node that can be reached.
	 *
	 * Breadth-first from several starting points at once, each with its own
	 * starting depth (the front page at 0, menu pages at 1). Pure: no
	 * WordPress, no I/O.
	 *
	 * @param array $seeds Map of node => starting depth (int >= 0).
	 * @param array $edges Map of node => targets, as a comma-separated string
	 *                     of nodes or an array of nodes.
	 * @return array array( 'depth' => array( node => int ), 'via' => array(
	 *               node => previous node, -1 for a starting point ) ).
	 *               Nodes that cannot be reached are absent.
	 */
	public static function link_depths( array $seeds, array $edges ) {
		$depth   = array();
		$via     = array();
		$pending = array();

		foreach ( $seeds as $node => $start ) {
			$pending[ max( 0, (int) $start ) ][] = (int) $node;
		}

		$frontier = array();

		for ( $level = 0; ; $level++ ) {
			if ( isset( $pending[ $level ] ) ) {
				foreach ( $pending[ $level ] as $node ) {
					if ( ! isset( $depth[ $node ] ) ) {
						$depth[ $node ] = $level;
						$via[ $node ]   = -1;
						$frontier[]     = $node;
					}
				}

				unset( $pending[ $level ] );
			}

			if ( empty( $frontier ) ) {
				if ( empty( $pending ) ) {
					break;
				}

				continue;
			}

			$next = array();

			foreach ( $frontier as $node ) {
				if ( ! isset( $edges[ $node ] ) ) {
					continue;
				}

				$targets = is_array( $edges[ $node ] ) ? $edges[ $node ] : explode( ',', (string) $edges[ $node ] );

				foreach ( $targets as $target ) {
					if ( '' === $target || ! is_numeric( $target ) ) {
						continue;
					}

					$target = (int) $target;

					if ( ! isset( $depth[ $target ] ) ) {
						$depth[ $target ] = $level + 1;
						$via[ $target ]   = $node;
						$next[]           = $target;
					}
				}
			}

			$frontier = $next;
		}

		return array(
			'depth' => $depth,
			'via'   => $via,
		);
	}

	/**
	 * Smallest depth at which the link graph has a hole, i.e. at which a
	 * page may exist whose links the scan does not know.
	 *
	 * - A page that links somewhere the scan cannot follow ('dangling')
	 *   puts an unknown page one click below itself.
	 * - A page that was not read in full ('partial'), a page without a
	 *   stored edge list and a page of the scan that was never inspected
	 *   ARE the unknown: their own depth counts.
	 *
	 * Everything the unknown page links to is one click further. Pure.
	 *
	 * @param array $depth    Map of node => depth (reachable nodes only).
	 * @param array $seen     Set of inspected nodes.
	 * @param array $edges    Map of node => stored edge list.
	 * @param array $dangling Set of nodes.
	 * @param array $partial  Set of nodes.
	 * @return int Depth of the shallowest hole, PHP_INT_MAX when there is none.
	 */
	public static function shallowest_unknown( array $depth, array $seen, array $edges, array $dangling, array $partial ) {
		$hole = PHP_INT_MAX;

		foreach ( $depth as $node => $level ) {
			if ( ! isset( $seen[ $node ] ) || ! isset( $edges[ $node ] ) || isset( $partial[ $node ] ) ) {
				$hole = min( $hole, (int) $level );
			} elseif ( isset( $dangling[ $node ] ) ) {
				$hole = min( $hole, (int) $level + 1 );
			}
		}

		return $hole;
	}

	/**
	 * Report pages that are more than DEPTH_LIMIT clicks from the front page.
	 *
	 * The depth found by following stored links is an upper bound: a link
	 * the scan did not record can only make a page closer. So the report is
	 * made only when no such link can exist within the first clicks - when
	 * the shallowest hole in the graph (see shallowest_unknown()) is itself
	 * at DEPTH_LIMIT or deeper. Then every page the unknown could link to
	 * is beyond the limit anyway, and "more than three clicks" is true for
	 * each reported page whatever the unread pages contain.
	 *
	 * In practice that means the front page and every page one click from
	 * it were read in full and link only to scanned pages or dead ends. A
	 * blog index on the front page that links to /page/3/, a shop that
	 * links to unscanned product categories or a language switcher keep the
	 * check silent.
	 *
	 * @param array $scan    Scan state.
	 * @param array $state   Merged link graph.
	 * @param array $context End-of-scan context.
	 * @return array Issues found.
	 */
	private function build_depth_issues( $scan, $state, $context = array() ) {
		$issues = array();

		if ( ! $this->tracks_link_depth( $scan ) || ! empty( $context['truncated'] ) || empty( $state['edges'] ) ) {
			return $issues;
		}

		// Every batch must have run: the scanner's own verdict, nothing less.
		if ( ! array_key_exists( 'complete', $context ) || empty( $context['complete'] ) ) {
			return $issues;
		}

		$home = $this->find_scan_index( $scan, home_url( '/' ) );

		if ( null === $home || ! isset( $state['seen'][ $home ] ) ) {
			return $issues;
		}

		$seeds = array( $home => 0 );

		// Pages in a menu that is assigned to a theme location: one click.
		if ( function_exists( 'get_nav_menu_locations' ) && function_exists( 'wp_get_nav_menu_items' ) ) {
			foreach ( array_filter( array_map( 'intval', (array) get_nav_menu_locations() ) ) as $menu_id ) {
				$menu_items = wp_get_nav_menu_items( $menu_id );

				foreach ( is_array( $menu_items ) ? $menu_items : array() as $menu_item ) {
					$index = ( isset( $menu_item->url ) && is_string( $menu_item->url ) ) ? $this->find_scan_index( $scan, $menu_item->url ) : null;

					if ( null !== $index && ! isset( $seeds[ $index ] ) ) {
						$seeds[ $index ] = 1;
					}
				}
			}
		}

		$graph = self::link_depths( $seeds, $state['edges'] );
		$depth = $graph['depth'];

		if ( self::shallowest_unknown( $depth, $state['seen'], $state['edges'], $state['dangling'], $state['partial'] ) < self::DEPTH_LIMIT ) {
			return $issues;
		}

		$front_page_id   = (int) get_option( 'page_on_front' );
		$blog_page_id    = (int) get_option( 'page_for_posts' );
		$privacy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$has_posts_index = 'posts' === get_option( 'show_on_front' ) || $blog_page_id > 0;

		// Deepest first; the scan order breaks ties.
		$deep = array();

		foreach ( $depth as $index => $level ) {
			if ( $level > self::DEPTH_LIMIT && isset( $state['seen'][ $index ], $scan['list'][ $index ] ) && ! isset( $state['noidx'][ $index ] ) ) {
				$deep[ $index ] = $level;
			}
		}

		if ( empty( $deep ) ) {
			return $issues;
		}

		$order = array_keys( $deep );

		usort(
			$order,
			static function ( $a, $b ) use ( $deep ) {
				return $deep[ $a ] === $deep[ $b ] ? $a - $b : $deep[ $b ] - $deep[ $a ];
			}
		);

		foreach ( $order as $index ) {
			if ( count( $issues ) >= self::MAX_DEPTH_ISSUES ) {
				break;
			}

			$entry = $scan['list'][ $index ];

			// The same selection as orphan_page: published posts and pages,
			// and posts only on a site without a paginated posts index.
			if ( 'singular' !== $entry['type'] || ! in_array( $entry['post_type'], array( 'post', 'page' ), true ) ) {
				continue;
			}

			if ( 'post' === $entry['post_type'] && $has_posts_index ) {
				continue;
			}

			$post_id = (int) $entry['post_id'];

			if ( $post_id <= 0 || $post_id === $front_page_id || $post_id === $blog_page_id || $post_id === $privacy_page_id ) {
				continue;
			}

			$post = get_post( $post_id );

			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}

			// The path the scan followed, front page first.
			$path  = array();
			$node  = $index;
			$guard = 0;

			while ( isset( $graph['via'][ $node ] ) && $guard++ < 50 ) {
				array_unshift( $path, $node );

				if ( $graph['via'][ $node ] < 0 ) {
					break;
				}

				$node = $graph['via'][ $node ];
			}

			$items = array();

			foreach ( $path as $step ) {
				if ( isset( $scan['list'][ $step ] ) ) {
					$items[] = array(
						/* translators: 1: number of clicks from the front page, 2: URL */
						'label' => sprintf( __( 'Click %1$d: %2$s', 'technical-site-auditor' ), (int) $depth[ $step ], $scan['list'][ $step ]['url'] ),
						'url'   => $scan['list'][ $step ]['url'],
					);
				}
			}

			$issues[] = $this->create_issue(
				'link_depth_deep',
				$entry['url'],
				array(
					'post_id'       => $post_id,
					'post_type'     => $entry['post_type'],
					'depth'         => (int) $deep[ $index ],
					'limit'         => self::DEPTH_LIMIT,
					'items'         => $items,
					'pages_checked' => count( $state['seen'] ),
					'note'          => sprintf(
						/* translators: %d: number of clicks */
						__( 'The shortest path the scan found takes %d clicks (listed above). Links added by JavaScript are not counted, so check the page in a browser before restructuring.', 'technical-site-auditor' ),
						(int) $deep[ $index ]
					),
				)
			);
		}

		return $issues;
	}

	/**
	 * Post types the scan actually covered.
	 *
	 * Reads the scan's own settings and falls back to what the URL list turned
	 * out to contain, so a scan started with explicit post types and one
	 * started from the saved defaults are both handled.
	 *
	 * @param array $scan    Scan state.
	 * @param array $context End-of-scan context.
	 * @return array Post type slugs.
	 */
	private function get_scanned_post_types( $scan, $context = array() ) {
		$types = array();

		if ( isset( $context['settings']['post_types'] ) && is_array( $context['settings']['post_types'] ) ) {
			foreach ( $context['settings']['post_types'] as $type ) {
				if ( is_string( $type ) && '' !== $type ) {
					$types[ $type ] = true;
				}
			}
		}

		if ( isset( $scan['list'] ) && is_array( $scan['list'] ) ) {
			foreach ( $scan['list'] as $entry ) {
				if ( ! empty( $entry['post_type'] ) ) {
					$types[ $entry['post_type'] ] = true;
				}
			}
		}

		return array_keys( $types );
	}

	/**
	 * Published content the scan never had a chance to see.
	 *
	 * Only pages that were fetched can contribute links, so published entries
	 * in a post type outside the scan are a hole in the link graph that the
	 * graph itself cannot reveal: on a WooCommerce site scanned as posts and
	 * pages, every link that only exists in a product template is missing.
	 *
	 * Attachments are deliberately ignored - their pages are generated, carry
	 * no editorial links, and are numerous enough on an ordinary site to
	 * disable this check for everyone.
	 *
	 * @param array $scan    Scan state.
	 * @param array $context End-of-scan context.
	 * @return array {
	 *     @type int   $count  Published entries outside the scanned post types.
	 *     @type array $labels Human readable names of those post types.
	 * }
	 */
	private function get_unscanned_content( $scan, $context = array() ) {
		$result = array(
			'count'  => 0,
			'labels' => array(),
		);

		if ( ! function_exists( 'get_post_types' ) || ! function_exists( 'wp_count_posts' ) ) {
			return $result;
		}

		$scanned    = array_flip( $this->get_scanned_post_types( $scan, $context ) );
		$post_types = get_post_types( array( 'public' => true ), 'objects' );

		if ( ! is_array( $post_types ) ) {
			return $result;
		}

		foreach ( $post_types as $slug => $object ) {
			if ( 'attachment' === $slug || isset( $scanned[ $slug ] ) ) {
				continue;
			}

			if ( function_exists( 'is_post_type_viewable' ) && ! is_post_type_viewable( $object ) ) {
				continue;
			}

			$counts    = wp_count_posts( $slug );
			$published = ( is_object( $counts ) && isset( $counts->publish ) ) ? (int) $counts->publish : 0;

			if ( $published < 1 ) {
				continue;
			}

			$result['count'] += $published;

			$label = '';

			if ( is_object( $object ) && isset( $object->labels->name ) && '' !== $object->labels->name ) {
				$label = (string) $object->labels->name;
			} elseif ( is_object( $object ) && isset( $object->label ) && '' !== $object->label ) {
				$label = (string) $object->label;
			}

			$result['labels'][] = ( '' !== $label ) ? $label : $slug;
		}

		return $result;
	}

	/**
	 * Build the explanatory note attached to every orphan issue.
	 *
	 * The note is where the limits of the check are spelled out. A user cannot
	 * verify "nothing links here" by hand, so anything the scan could not see
	 * has to be stated instead of quietly assumed away.
	 *
	 * @param array $scan         Scan state.
	 * @param array $context      End-of-scan context.
	 * @param array $unscanned    Result of get_unscanned_content().
	 * @param bool  $complete     Whether the scan covered its whole list.
	 * @param int   $failed_count Pages that produced no data.
	 * @return string
	 */
	private function build_orphan_note( $scan, $context, $unscanned, $complete, $failed_count ) {
		$parts = array();

		$scanned_types  = $this->get_scanned_post_types( $scan, $context );
		$scanned_labels = array();

		foreach ( $scanned_types as $slug ) {
			$object = function_exists( 'get_post_type_object' ) ? get_post_type_object( $slug ) : null;

			if ( is_object( $object ) && isset( $object->labels->name ) && '' !== $object->labels->name ) {
				$scanned_labels[] = (string) $object->labels->name;
			} else {
				$scanned_labels[] = $slug;
			}
		}

		if ( ! empty( $scanned_labels ) ) {
			$parts[] = sprintf(
				/* translators: %s: comma separated list of post type names included in the scan */
				__( 'This scan looked for links on the following content only: %s (plus the front page and any archives included in the scan).', 'technical-site-auditor' ),
				implode( ', ', $scanned_labels )
			);
		} else {
			$parts[] = __( 'Only the pages included in this scan were inspected for links.', 'technical-site-auditor' );
		}

		$parts[] = __( 'Links that only exist in JavaScript-rendered menus, on excluded URLs, or on archive pages beyond the first two are invisible to this check, which is why blog posts listed in the paginated blog index are never reported. Being listed in your XML sitemap does not count as an internal link either - a sitemap helps discovery, but it passes no link value and gives visitors no way to reach the page.', 'technical-site-auditor' );

		if ( ! empty( $unscanned['labels'] ) ) {
			$parts[] = sprintf(
				/* translators: 1: comma separated list of post type names, 2: number of published entries */
				__( 'Your site also has published content in types this scan did not include (%1$s: %2$d published). If one of those is the only place linking to this page, it is not really an orphan - add those types to the scan to be sure.', 'technical-site-auditor' ),
				implode( ', ', $unscanned['labels'] ),
				(int) $unscanned['count']
			);
		}

		if ( ! $complete && $failed_count > 0 ) {
			$parts[] = sprintf(
				/* translators: %d: number of pages that could not be inspected */
				_n(
					'%d page in this scan could not be inspected (it did not load, or its HTML could not be read), so this result may be incomplete.',
					'%d pages in this scan could not be inspected (they did not load, or their HTML could not be read), so this result may be incomplete.',
					$failed_count,
					'technical-site-auditor'
				),
				$failed_count
			);
		} elseif ( ! $complete ) {
			$parts[] = __( 'This scan did not cover its full URL list, so this result may be incomplete.', 'technical-site-auditor' );
		}

		return implode( ' ', $parts );
	}

	/**
	 * Get the scan currently being processed and an index of its URLs.
	 *
	 * Cached per scan ID for the request: every batch re-reads it once, not
	 * once per URL.
	 *
	 * @param array $context Per-URL context from the scanner.
	 * @return array|false Scan state, or false when no usable scan is running.
	 */
	private function get_running_scan_state( $context ) {
		// The scanner puts the scan ID in the context. Older callers (and third
		// party code) may not, in which case fall back to the newest scan.
		$scan_id = ( isset( $context['scan_id'] ) && $context['scan_id'] > 0 ) ? (int) $context['scan_id'] : 0;

		if ( array_key_exists( $scan_id, self::$scan_state ) ) {
			return self::$scan_state[ $scan_id ];
		}

		self::$scan_state[ $scan_id ] = false;

		if ( ! class_exists( 'WTSA_Core' ) ) {
			return false;
		}

		$core = WTSA_Core::instance();

		if ( ! $core || ! method_exists( $core, 'get_database' ) ) {
			return false;
		}

		$database = $core->get_database();

		if ( ! $database ) {
			return false;
		}

		if ( $scan_id > 0 && method_exists( $database, 'get_scan' ) ) {
			$scan = $database->get_scan( $scan_id );
		} elseif ( method_exists( $database, 'get_latest_scan' ) ) {
			$scan = $database->get_latest_scan();
		} else {
			return false;
		}

		// Only accumulate for a scan that is still running: a finished scan's
		// graph has already been consumed by finalize().
		if ( empty( $scan ) || 'running' !== $scan['status'] ) {
			return false;
		}

		$urls = isset( $scan['settings']['urls'] ) ? $scan['settings']['urls'] : array();

		$state = $this->build_scan_state(
			(int) $scan['id'],
			is_array( $urls ) ? $urls : array(),
			! empty( $scan['settings']['urls_truncated'] )
		);

		self::$scan_state[ $scan_id ] = $state;

		if ( false !== $state ) {
			self::$scan_state[ $state['scan_id'] ] = $state;
		}

		return $state;
	}

	/**
	 * Build the URL index a link graph is compared against.
	 *
	 * @param int   $scan_id   Scan ID.
	 * @param array $urls      The scan's URL list, as discovered.
	 * @param bool  $truncated Whether discovery hit the max-URLs cap.
	 * @return array|false Scan state, or false when the list is unusable.
	 */
	private function build_scan_state( $scan_id, $urls, $truncated = false ) {
		if ( empty( $urls ) || ! is_array( $urls ) ) {
			return false;
		}

		$map  = array();
		$list = array();

		foreach ( array_values( $urls ) as $index => $data ) {
			$entry_url = is_array( $data )
				? ( isset( $data['url'] ) ? $data['url'] : '' )
				: $data;

			if ( empty( $entry_url ) ) {
				continue;
			}

			$key = $this->normalize_graph_url( $entry_url );

			if ( '' === $key ) {
				continue;
			}

			// First occurrence wins, so a duplicate never shadows the entry
			// that carries the post data.
			if ( ! isset( $map[ $key ] ) ) {
				$map[ $key ] = $index;
			}

			$list[ $index ] = array(
				'url'       => $entry_url,
				'post_id'   => ( is_array( $data ) && isset( $data['post_id'] ) ) ? (int) $data['post_id'] : 0,
				'post_type' => ( is_array( $data ) && isset( $data['post_type'] ) ) ? (string) $data['post_type'] : '',
				'type'      => ( is_array( $data ) && isset( $data['type'] ) ) ? (string) $data['type'] : '',
			);
		}

		if ( empty( $list ) ) {
			return false;
		}

		return array(
			'scan_id'   => (int) $scan_id,
			'total'     => count( $urls ),
			'map'       => $map,
			'list'      => $list,
			'truncated' => (bool) $truncated,
		);
	}

	/**
	 * Look up a URL's position in the scan's URL list.
	 *
	 * @param array  $scan Scan state.
	 * @param string $url  URL to look up.
	 * @return int|null Index, or null when the URL is not part of the scan.
	 */
	private function find_scan_index( $scan, $url ) {
		$key = $this->normalize_graph_url( $url );

		if ( '' === $key || ! isset( $scan['map'][ $key ] ) ) {
			return null;
		}

		return (int) $scan['map'][ $key ];
	}

	/**
	 * Reduce a URL to a comparable key for the link graph.
	 *
	 * Scheme, "www.", trailing slash, query string, fragment and percent
	 * encoding are all normalized away. The comparison is deliberately
	 * forgiving: merging two spellings of the same page only ever removes an
	 * orphan report, while missing a match would invent one.
	 *
	 * @param string $url URL to normalize.
	 * @return string Comparison key ('' when the URL is unusable).
	 */
	private function normalize_graph_url( $url ) {
		$url = trim( (string) $url );

		if ( '' === $url ) {
			return '';
		}

		// Query strings and fragments usually address a view of a page, not a
		// different page: /shop/?filter=x still links to /shop/.
		//
		// The exception is a site with plain permalinks, where the query string
		// IS the page identity (/?p=12). Stripping it there would collapse every
		// URL onto the site root and silently disable this check, so on those
		// sites the identifying parameters are kept (and only those - tracking
		// parameters and pagination still describe the same page).
		$identity = '';

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$query = wp_parse_url( $url, PHP_URL_QUERY );

			if ( ! empty( $query ) ) {
				$args = array();
				wp_parse_str( $query, $args );

				$identity_keys = array( 'p', 'page_id', 'attachment_id', 'cat', 'tag', 'tag_id', 'author', 'post_type', 'name', 'pagename', 'term', 'taxonomy', 'product', 'product_cat' );
				$identity_args = array_intersect_key( $args, array_flip( $identity_keys ) );

				if ( ! empty( $identity_args ) ) {
					ksort( $identity_args );
					$identity = '?' . http_build_query( $identity_args );
				}
			}
		}

		$url = preg_replace( '/[?#].*$/', '', $url );

		$parts = wp_parse_url( $url );

		if ( empty( $parts['host'] ) ) {
			return '';
		}

		$host = strtolower( preg_replace( '/^www\./i', '', $parts['host'] ) );
		$path = isset( $parts['path'] ) ? rawurldecode( $parts['path'] ) : '/';
		$path = untrailingslashit( $path );

		if ( '' === $path ) {
			$path = '/';
		}

		// $identity is empty unless the site uses plain permalinks, where it
		// carries the parameters that actually identify the page.
		return $host . strtolower( $path ) . $identity;
	}


	/**
	 * Whether an internal URL may be requested at all.
	 *
	 * A HEAD request is not harmless: WooCommerce's form handler and
	 * WordPress's own action endpoints ignore the HTTP method. Anything that
	 * changes state (cart, session, login, comments) or is not a page (feeds,
	 * search, admin, APIs) is never probed. Links marked rel="nofollow" are
	 * skipped too - that is how core and WooCommerce mark action links.
	 *
	 * @param string $url Normalized absolute URL.
	 * @param string $rel Lowercased rel attribute.
	 * @return bool
	 */
	private function should_probe_internal( $url, $rel = '' ) {
		if ( '' !== $rel && preg_match( '/(^|\s)nofollow(\s|$)/', $rel ) ) {
			return false;
		}

		$path  = strtolower( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );

		$path_patterns = array(
			'#/wp-admin(/|$)#',
			'#/wp-login\.php#',
			'#/xmlrpc\.php#',
			'#/wp-cron\.php#',
			'#/wp-json(/|$)#',
			'#/feed(/|$)#',
			'#/(rss2?|rdf|atom)/?$#',
			'#/trackback/?$#',
			'#/customer-logout/?$#',
			'#/wc-api(/|$)#',
			'#/order-received(/|$)#',
			'#/order-pay(/|$)#',
			'#/embed/?$#',
		);

		foreach ( $path_patterns as $pattern ) {
			if ( preg_match( $pattern, $path ) ) {
				return false;
			}
		}

		if ( '' !== $query ) {
			$args = array();
			wp_parse_str( $query, $args );

			$unsafe_keys = array(
				'add-to-cart',
				'add_to_cart',
				'remove_item',
				'undo_item',
				'removed_item',
				'wc-ajax',
				'wc-api',
				'download_file',
				'_wpnonce',
				'nonce',
				'replytocom',
				'unapproved',
				'moderation-hash',
				's',
				'feed',
				'action',
				'logout',
				'customer-logout',
				'loggedout',
				'redirect_to',
				'share',
				'preview',
				'preview_id',
				'key',
				'pay_for_order',
				'add_to_wishlist',
				'remove_from_wishlist',
				'add_to_compare',
				'doing_wp_cron',
				'rest_route',
			);

			if ( array_intersect_key( $args, array_flip( $unsafe_keys ) ) ) {
				return false;
			}
		}

		/**
		 * Filter whether the links checker may send a request to an internal URL.
		 *
		 * @since 3.3.0
		 *
		 * @param bool   $probe Whether to probe.
		 * @param string $url   Normalized URL.
		 */
		return (bool) apply_filters( 'wtsa_links_probe_internal_url', true, $url );
	}

	/**
	 * Whether a status means the link is broken.
	 *
	 * 503 and 429 are "try again later", not "gone": they are resolved to
	 * unknown (0) before this is called.
	 *
	 * @param int $status HTTP status.
	 * @return bool
	 */
	private function is_broken_status( $status ) {
		// 502/504 and Cloudflare's 52x are the gateway, not the page.
		return in_array( $status, array( 404, 410, 500, 501 ), true );
	}

	/**
	 * Whether a status is a redirect.
	 *
	 * @param int $status HTTP status.
	 * @return bool
	 */
	private function is_redirect_status( $status ) {
		return in_array( $status, array( 301, 302, 303, 307, 308 ), true );
	}

	/**
	 * Whether a redirect only sends a visitor to the login screen (protected
	 * content): that is access control, not an outdated link.
	 *
	 * @param string $location Redirect target.
	 * @return bool
	 */
	private function is_login_redirect( $location ) {
		return '' !== $location && false !== stripos( $location, 'wp-login.php' );
	}

	/**
	 * Check internal link status.
	 *
	 * Order: runtime cache → published/trashed post lookup (no request) →
	 * scan-scoped persistent cache → HEAD (GET retry for 405/501/429/503).
	 * 429/503 after the retry are unknown (status 0), never "broken".
	 *
	 * @param string $url    URL to check.
	 * @param array  $budget Probe budget for the current page.
	 * @return array array( 'status' => int, 'location' => string ). Status 0 = unknown.
	 */
	private function check_internal_link( $url, $budget ) {
		$unknown = array(
			'status'   => 0,
			'location' => '',
		);

		// Level 1: runtime cache.
		if ( isset( self::$url_cache[ $url ] ) ) {
			return self::$url_cache[ $url ];
		}

		// Level 2: the URL is a post WordPress can answer for without a request.
		$post_id = url_to_postid( $url );

		if ( $post_id > 0 ) {
			$post = get_post( $post_id );

			if ( $post && 'trash' === $post->post_status ) {
				// WordPress serves a plain 404 for trashed content.
				$result = array(
					'status'   => 404,
					'location' => '',
				);

				self::$url_cache[ $url ] = $result;
				return $result;
			}

			// Published and linked with its exact permalink: 200. Any other
			// spelling (http on an https site, missing trailing slash, old
			// host) is redirected by WordPress and needs a real request.
			if ( $post && 'publish' === $post->post_status && $this->is_exact_permalink( $url, $post_id ) ) {
				$result = array(
					'status'   => 200,
					'location' => '',
				);

				self::$url_cache[ $url ] = $result;
				return $result;
			}
		}

		// Level 3: scan-scoped persistent cache, so repeated links across
		// pages and batches are fetched once per scan.
		$cached = $this->get_cached_status( $url );

		if ( null !== $cached ) {
			self::$url_cache[ $url ] = $cached;
			return $cached;
		}

		// Out of time for this page: leave it unknown (not cached), a later
		// page will pick it up.
		$timeout = $this->remaining_probe_time( $budget );

		if ( $timeout <= 0 ) {
			return $unknown;
		}

		$args = array(
			'timeout'            => min( self::PROBE_TIMEOUT, $timeout ),
			'redirection'        => 0,
			'reject_unsafe_urls' => true,
			'sslverify'          => false,
		);

		$response = wp_remote_head( $url, $args );

		if ( is_wp_error( $response ) ) {
			// Errors/timeouts are not reported, but remembered for this scan
			// so they are not re-fetched on every page.
			$this->set_cached_status( $url, $unknown );
			self::$url_cache[ $url ] = $unknown;
			return $unknown;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		// HEAD not supported, or "busy, try later": one GET retry.
		if ( in_array( $status, array( 405, 501, 429, 503 ), true ) ) {
			$timeout = $this->remaining_probe_time( $budget );

			if ( $timeout > 0 ) {
				$args['timeout']             = min( self::PROBE_TIMEOUT, $timeout );
				$args['limit_response_size'] = 4096;

				$retry = wp_remote_get( $url, $args );

				if ( ! is_wp_error( $retry ) ) {
					$response = $retry;
					$status   = (int) wp_remote_retrieve_response_code( $retry );
				}
			}
		}

		if ( in_array( $status, array( 429, 502, 503, 504 ), true ) || ( $status >= 520 && $status <= 530 ) ) {
			$status = 0;
		}

		$location = '';

		if ( $this->is_redirect_status( $status ) ) {
			$header = wp_remote_retrieve_header( $response, 'location' );

			if ( is_array( $header ) ) {
				$header = end( $header );
			}

			$location = is_string( $header ) ? $this->normalize_url( trim( $header ), $url ) : '';
		}

		$result = array(
			'status'   => $status,
			'location' => $location,
		);

		self::$url_cache[ $url ] = $result;
		$this->set_cached_status( $url, $result );

		return $result;
	}

	/**
	 * Whether a URL is exactly the post's permalink (ignoring query string,
	 * fragment and a "www." difference already handled by is_internal_url()).
	 *
	 * @param string $url     Normalized URL.
	 * @param int    $post_id Post ID.
	 * @return bool
	 */
	private function is_exact_permalink( $url, $post_id ) {
		$permalink = get_permalink( $post_id );

		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return false;
		}

		$strip = static function ( $value ) {
			$value = preg_replace( '/#.*$/', '', (string) $value );

			// Plain permalinks: the query string IS the identity.
			if ( false !== strpos( $value, '?p=' ) || false !== strpos( $value, '?page_id=' ) ) {
				return strtolower( $value );
			}

			return strtolower( (string) preg_replace( '/\?.*$/', '', $value ) );
		};

		return $strip( $url ) === $strip( $permalink );
	}

	/**
	 * Seconds left for probing on this page (0 when exhausted).
	 *
	 * @param array $budget Probe budget.
	 * @return int
	 */
	private function remaining_probe_time( $budget ) {
		$left = (int) floor( $budget['seconds'] - ( microtime( true ) - $budget['start'] ) );

		if ( ! empty( $budget['deadline'] ) ) {
			$left = min( $left, (int) $budget['deadline'] - time() );
		}

		return max( 0, $left );
	}

	/**
	 * Whether a link sits in a site-wide template region: header, footer,
	 * a navigation menu or a sidebar, outside the main content.
	 *
	 * Uses landmark semantics: <header>/<footer>/<aside> inside <article> or
	 * <main> belong to that content (an entry header is not the site header).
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
	 * Whether an element (or an ancestor) is hidden from assistive technology.
	 *
	 * @param DOMElement $node Element.
	 * @return bool
	 */
	private function is_hidden_from_assistive_tech( $node ) {
		for ( $el = $node; $el instanceof DOMElement; $el = $el->parentNode ) {
			if ( $this->is_element_hidden( $el ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether one element hides itself (aria-hidden, hidden, display:none).
	 *
	 * @param DOMElement $el Element.
	 * @return bool
	 */
	private function is_element_hidden( $el ) {
		if ( 'true' === strtolower( trim( (string) $el->getAttribute( 'aria-hidden' ) ) ) ) {
			return true;
		}

		if ( $el->hasAttribute( 'hidden' ) ) {
			return true;
		}

		$style = strtolower( (string) $el->getAttribute( 'style' ) );

		return '' !== $style && (bool) preg_match( '/(^|;)\s*(display\s*:\s*none|visibility\s*:\s*hidden)/', $style );
	}

	/**
	 * Compute a link's accessible name (simplified accname order).
	 *
	 * 1. aria-labelledby (text of the referenced elements)
	 * 2. aria-label
	 * 3. content: text, image alt, svg <title>, child aria-label
	 * 4. title attribute
	 *
	 * @param DOMElement $link  Link element.
	 * @param DOMXPath   $xpath XPath for the document.
	 * @return string Name ('' when none).
	 */
	private function get_accessible_name( $link, $xpath ) {
		$labelledby = trim( (string) $link->getAttribute( 'aria-labelledby' ) );

		if ( '' !== $labelledby ) {
			$parts = array();

			foreach ( preg_split( '/\s+/', $labelledby ) as $id ) {
				if ( '' === $id || false !== strpbrk( $id, '"\'' ) ) {
					continue;
				}

				$target = $xpath->query( '//*[@id="' . $id . '"]' );

				if ( $target && $target->length > 0 ) {
					$parts[] = trim( (string) $target->item( 0 )->textContent );
				}
			}

			$name = $this->clean_name( implode( ' ', $parts ) );

			if ( '' !== $name ) {
				return $name;
			}
		}

		$name = $this->clean_name( (string) $link->getAttribute( 'aria-label' ) );

		if ( '' !== $name ) {
			return $name;
		}

		$name = $this->clean_name( $this->name_from_content( $link ) );

		if ( '' !== $name ) {
			return $name;
		}

		return $this->clean_name( (string) $link->getAttribute( 'title' ) );
	}

	/**
	 * Name from content: text nodes, image alt text, SVG titles and child
	 * aria-labels, skipping hidden subtrees and non-rendered elements.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function name_from_content( $node ) {
		$parts = array();

		foreach ( $node->childNodes as $child ) {
			if ( XML_TEXT_NODE === $child->nodeType || XML_CDATA_SECTION_NODE === $child->nodeType ) {
				$parts[] = $child->nodeValue;
				continue;
			}

			if ( ! ( $child instanceof DOMElement ) ) {
				continue;
			}

			$tag = strtolower( $child->nodeName );

			if ( in_array( $tag, array( 'script', 'style', 'template', 'noscript' ), true ) || $this->is_element_hidden( $child ) ) {
				continue;
			}

			$label = trim( (string) $child->getAttribute( 'aria-label' ) );

			if ( '' !== $label ) {
				$parts[] = $label;
				continue;
			}

			if ( 'img' === $tag || 'area' === $tag || ( 'input' === $tag && 'image' === strtolower( (string) $child->getAttribute( 'type' ) ) ) ) {
				$parts[] = (string) $child->getAttribute( 'alt' );
				continue;
			}

			if ( 'svg' === $tag ) {
				foreach ( $child->childNodes as $svg_child ) {
					if ( $svg_child instanceof DOMElement && 'title' === strtolower( $svg_child->nodeName ) ) {
						$parts[] = (string) $svg_child->textContent;
						break;
					}
				}
				continue;
			}

			$parts[] = $this->name_from_content( $child );
		}

		return implode( ' ', $parts );
	}

	/**
	 * Collapse whitespace in a name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private function clean_name( $name ) {
		return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', (string) $name ) );
	}

	/**
	 * Read a status from the scan-scoped persistent cache.
	 *
	 * @param string $url URL.
	 * @return array|null Result array, or null when not cached.
	 */
	private function get_cached_status( $url ) {
		$hash = md5( $url );

		if ( wp_using_ext_object_cache() ) {
			$value = wp_cache_get( $this->current_scan_id . ':' . $hash, self::STATUS_CACHE_GROUP );

			return is_array( $value ) && isset( $value['s'] ) ? $this->expand_cache_entry( $value ) : null;
		}

		$this->load_status_cache();

		if ( isset( self::$status_dirty[ $hash ] ) ) {
			return $this->expand_cache_entry( self::$status_dirty[ $hash ] );
		}

		if ( isset( self::$status_cache['map'][ $hash ] ) && is_array( self::$status_cache['map'][ $hash ] ) ) {
			return $this->expand_cache_entry( self::$status_cache['map'][ $hash ] );
		}

		return null;
	}

	/**
	 * Store a status in the scan-scoped persistent cache.
	 *
	 * @param string $url    URL.
	 * @param array  $result Result array.
	 * @return void
	 */
	private function set_cached_status( $url, $result ) {
		$hash  = md5( $url );
		$entry = array(
			's' => (int) $result['status'],
			'l' => (string) $result['location'],
		);

		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $this->current_scan_id . ':' . $hash, $entry, self::STATUS_CACHE_GROUP, self::STATUS_CACHE_TTL );
			return;
		}

		$this->load_status_cache();

		self::$status_dirty[ $hash ] = $entry;

		$this->register_flush();
	}

	/**
	 * Turn a compact cache entry back into a result array.
	 *
	 * @param array $entry Cache entry.
	 * @return array
	 */
	private function expand_cache_entry( $entry ) {
		return array(
			'status'   => isset( $entry['s'] ) ? (int) $entry['s'] : 0,
			'location' => isset( $entry['l'] ) ? (string) $entry['l'] : '',
		);
	}

	/**
	 * Load the status cache option once per request. A cache that belongs to
	 * another scan is ignored (and replaced on the next flush).
	 *
	 * @return void
	 */
	private function load_status_cache() {
		if ( null !== self::$status_cache && (int) self::$status_cache['scan_id'] === $this->current_scan_id ) {
			return;
		}

		$stored = get_option( self::STATUS_CACHE_OPTION, array() );

		if ( ! is_array( $stored ) || ! isset( $stored['scan_id'], $stored['map'] ) || (int) $stored['scan_id'] !== $this->current_scan_id || ! is_array( $stored['map'] ) ) {
			$stored = array(
				'scan_id' => $this->current_scan_id,
				'map'     => array(),
			);
		}

		// Switching scans inside one request: unsaved entries of the old one
		// are dropped rather than written under the wrong scan.
		self::$status_dirty = array();
		self::$status_cache = $stored;
	}

	/**
	 * Write this request's status-cache additions: one option row, merged
	 * with what other requests stored in the meantime.
	 *
	 * @return void
	 */
	private function flush_status_cache() {
		if ( empty( self::$status_dirty ) || null === self::$status_cache ) {
			return;
		}

		$scan_id = (int) self::$status_cache['scan_id'];
		$dirty   = self::$status_dirty;

		self::$status_dirty = array();

		// Re-read so a concurrent batch's entries are kept.
		wp_cache_delete( self::STATUS_CACHE_OPTION, 'options' );
		$stored = get_option( self::STATUS_CACHE_OPTION, array() );

		if ( ! is_array( $stored ) || ! isset( $stored['scan_id'], $stored['map'] ) || (int) $stored['scan_id'] !== $scan_id || ! is_array( $stored['map'] ) ) {
			$stored = array(
				'scan_id' => $scan_id,
				'map'     => array(),
			);
		}

		$stored['map'] = array_merge( $stored['map'], $dirty );

		if ( count( $stored['map'] ) > self::STATUS_CACHE_MAX ) {
			$stored['map'] = array_slice( $stored['map'], -self::STATUS_CACHE_MAX, null, true );
		}

		update_option( self::STATUS_CACHE_OPTION, $stored, false );

		self::$status_cache = $stored;
	}

	/**
	 * Delete the status cache when it belongs to the given scan.
	 *
	 * @param int $scan_id Scan ID.
	 * @return void
	 */
	private function drop_status_cache( $scan_id ) {
		self::$status_cache = null;
		self::$status_dirty = array();

		if ( wp_using_ext_object_cache() ) {
			// Entries expire on their own (STATUS_CACHE_TTL).
			return;
		}

		$stored = get_option( self::STATUS_CACHE_OPTION, false );

		if ( is_array( $stored ) && isset( $stored['scan_id'] ) && (int) $stored['scan_id'] <= (int) $scan_id ) {
			delete_option( self::STATUS_CACHE_OPTION );
		}
	}

	/**
	 * Clear per-request caches.
	 *
	 * @return void
	 */
	public static function clear_cache() {
		self::$url_cache  = array();
		self::$scan_state = array();

		// Not flushed here: this only clears per-request lookups. Pending
		// graph chunks and status-cache additions are still written by the
		// shutdown flush.
	}
}
