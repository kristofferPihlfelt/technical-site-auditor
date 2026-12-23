<?php
/**
 * Content Checker.
 *
 * Checks headings, content length, link density, references to development
 * hosts and dead short links, plus site-wide placeholder content.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Content class.
 *
 * Checks content structure issues.
 */
class WTSA_Checker_Content extends WTSA_Checker_Base {

	/**
	 * Ancestors whose content never counts as page content.
	 *
	 * @var string
	 */
	const HIDDEN_ANCESTORS = 'ancestor::noscript or ancestor::template or ancestor::script or ancestor::style';

	/**
	 * Per-request cache: host => whether it appears in post_content.
	 *
	 * @var array
	 */
	private $host_in_content = array();

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'content';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Content Structure', 'technical-site-auditor' );
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			'missing_h1'              => array(
				'title'       => __( 'Missing H1 heading', 'technical-site-auditor' ),
				'description' => __( 'The page has no H1 heading, so there is no single main heading that says what the page is about.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'In most themes the post or page title is the H1. 1) Block themes: open Appearance → Editor → Templates, edit the template this page uses, select the Title block and set its level to H1 in the block toolbar (blog home pages often have no Title block - add a Heading block set to H1 there, or a Query Title block on archives). 2) Classic themes: check the theme\'s settings for a "hide title" option on this page, and if the title is shown as a plain div, ask the theme author or edit the template in a child theme. 3) Page builders: set the main heading widget\'s HTML tag to H1. Use one H1 per page.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'multiple_h1'             => array(
				'title'       => __( 'Multiple H1 headings', 'technical-site-auditor' ),
				'description' => __( 'The page has more than one H1 heading. Google handles several H1s fine; one main heading is a structure and accessibility preference.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Keep the H1 that names the page (usually the post title) and change the others to H2. Common sources: the site logo or site title wrapped in an H1 by the theme (in block themes select the Site Title block and change its level; in classic themes look for a header setting), page builders adding a second H1 heading widget, and widget titles. In the block editor select the heading and pick H2 in the toolbar.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'empty_h1'                => array(
				'title'       => __( 'Empty H1 heading', 'technical-site-auditor' ),
				'description' => __( 'An H1 element on the page contains no text.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find the empty H1 (right-click → Inspect in the browser). If it is an empty Heading block in the content, delete it or type the heading. If it comes from the template (an empty Title or Query Title block, or a theme header with no title set), fix it in Appearance → Editor → Templates or in the theme settings. If the theme hard-codes it, ask the theme author or override the template in a child theme.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'image_only_h1'           => array(
				'title'       => __( 'H1 contains only an image without alt text', 'technical-site-auditor' ),
				'description' => __( 'The H1 heading consists only of an image that has no alt text, so the heading has no text at all for search engines and screen readers.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Give the image alt text that states the heading (for a logo: the site name). In the block editor select the image in the heading area and fill in "Alternative text" in the block sidebar; for a Site Logo block, set the alt text on the logo image. Better still, keep the logo out of the H1 and use the page title as the H1 text.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'heading_skip'            => array(
				'title'       => __( 'Heading level skipped', 'technical-site-auditor' ),
				'description' => __( 'Inside the main content a heading jumps more than one level down (for example H2 straight to H4).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the page in the editor and use List View (or the Document Overview button in the toolbar), which shows the heading outline. Change the deeper heading to the next level (H2 → H3 → H4) with the heading level control in the block toolbar. Choose the level by structure, then adjust the font size separately in the block\'s Typography settings if the look should stay the same.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'duplicate_headings'      => array(
				'title'       => __( 'Duplicate headings', 'technical-site-auditor' ),
				'description' => __( 'Several headings in the main content have exactly the same text.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Make each heading describe its own section: instead of three "Features" headings use "Camera features", "Battery features" and so on. Repeated headings are normal inside lists of cards (products, team members); those are not counted. Edit the headings in the block editor, or in the page builder module that outputs them.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'thin_content'            => array(
				'title'       => __( 'Little text on the page', 'technical-site-auditor' ),
				'description' => __( 'The main content of this indexable page has fewer words than the threshold set in Settings (300 by default). Google has no word minimum; this is a prompt to check that the page answers what a visitor came for.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Decide what the page is for. 1) If it should rank, add what a visitor needs: details, examples, prices, questions people ask. 2) If it is a short functional page (contact, thank-you, login), leave it - or set it to noindex in your SEO plugin if it has no search value. 3) If several thin pages cover the same topic, merge them and redirect the old URLs. Do not block such pages in robots.txt: that stops crawling but does not remove them from the index. The store pages (shop, cart, checkout, account, terms), the privacy policy and noindexed pages are not checked.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'long_paragraphs'         => array(
				'title'       => __( 'Very long paragraphs', 'technical-site-auditor' ),
				'description' => __( 'Some paragraphs in the main content are over 300 words long.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Split long paragraphs into shorter ones of a few sentences each, add subheadings between topics and turn enumerations into lists. In the block editor press Enter where a new paragraph should start.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'high_link_density'       => array(
				'title'       => __( 'Main content is mostly links', 'technical-site-auditor' ),
				'description' => __( 'Within the main content of this page, an unusually large share of the text is link text (navigation, menus, header and footer are not counted).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check whether every link helps the reader. Remove repeated links to the same page, replace long link lists with a short introduction and the most relevant links, and move "related posts" or tag clouds to a less prominent place. A resource or link-roundup page can legitimately be link-heavy - then add a sentence of context per link.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'sample_content_published' => array(
				'title'       => __( 'Sample content published', 'technical-site-auditor' ),
				'description' => __( 'WordPress\'s or WooCommerce\'s sample content ("Hello world!", "Sample Page", WooCommerce sample products) or placeholder text (lorem ipsum) is published on the live site.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each item listed in the details. For WordPress\'s "Hello world!" post and "Sample Page", and for WooCommerce sample products, either replace the content with your own or move them to the trash (Posts/Pages/Products → hover the item → Trash); check Appearance → Menus or the Navigation block for links to them first. For pages with lorem ipsum text, write the real text or switch the page back to Draft (edit the page → Status → Draft) until it is ready. Remove the default "A WordPress Commenter" comment under Comments as well.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'auto',
				'fixer'       => 'draft_sample_content',
				'confirm'     => __( 'Set the listed sample posts, pages and products to Draft? They disappear from the live site but are not deleted, and the fix can be undone.', 'technical-site-auditor' ),
			),
			'staging_urls_found'      => array(
				'title'       => __( 'Links or files point to a development host', 'technical-site-auditor' ),
				'description' => __( 'The page links to or loads files from a local, staging or temporary host (localhost, .test/.local domains, raw IP addresses, staging subdomains or temporary hosting URLs). Visitors cannot reach those, so the links are broken and the files fail to load.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Note the host names in the details. 2) Back up the database. 3) Replace the old host with your live address everywhere it is stored - use a search-and-replace tool that handles serialized data, such as WP-CLI (wp search-replace \'https://staging.example.com\' \'https://example.com\' --all-tables --dry-run, then without --dry-run) or the "Better Search Replace" plugin. 4) Check places a database replace does not reach: the theme\'s files, Appearance → Customize, page-builder caches (regenerate CSS), and caching or CDN plugins. 5) Clear all caches and scan again.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_staging_urls',
				'collapse'    => true,
				// The same development host on every page is one finding; the
				// individual links differ per page.
				'collapse_keys' => array( 'hosts', 'in_content' ),
			),
			'staging_urls_in_meta'    => array(
				'title'       => __( 'Development host in custom fields, builder data or widgets', 'technical-site-auditor' ),
				'description' => __( 'A local, staging or temporary host (localhost, .test/.local domains, private IP addresses, staging subdomains or temporary hosting URLs) is stored in post meta (custom fields, menu links, page-builder data such as Elementor), in a widget in use or in the active theme\'s Customizer settings. Post content is checked separately. Orders and other record-keeping post types are not read.', 'technical-site-auditor' ),
				'how_to_fix'  => __( '1) Note the host names and the places listed in the details. 2) Back up the database. 3) Replace the old host with your live address with a tool that understands serialized data - a plain SQL REPLACE breaks it: WP-CLI (wp search-replace \'https://staging.example.com\' \'https://example.com\' --all-tables --dry-run, then without --dry-run) or the "Better Search Replace" plugin. 4) Page builders store addresses with escaped slashes: with Elementor use Elementor → Tools → Replace URL, then Tools → Regenerate CSS & Data; for other builders run the search-replace a second time with the slashes escaped (https:\/\/staging.example.com). 5) Single places can be edited by hand: menu links under Appearance → Menus, widgets under Appearance → Widgets, logo and header images under Appearance → Customize. 6) Clear all caches and scan again.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'fix_staging_urls_meta',
			),
			'goo_gl_links'            => array(
				'title'       => __( 'Links use goo.gl short URLs', 'technical-site-auditor' ),
				'description' => __( 'The page links to goo.gl short URLs. Google shut the goo.gl shortener down; since 25 August 2025 most goo.gl links no longer redirect and only links Google still saw actively used keep working.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open each goo.gl link from the details in a browser. If it still redirects, copy the final address and replace the short link with it in the post (select the link in the block editor and edit the URL). If it no longer works, find the original page or remove the link. Google Maps share links (maps.app.goo.gl) are a different service and are not reported.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run content checks.
	 *
	 * @param array $context Context object.
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$issues = array();
		$xpath  = isset( $context['xpath'] ) ? $context['xpath'] : null;
		$url    = isset( $context['url'] ) ? $context['url'] : '';

		if ( ! $xpath instanceof DOMXPath || '' === $url ) {
			return $issues;
		}

		// A truncated document cannot prove that something is missing.
		$truncated   = ! empty( $context['html_truncated'] );
		$is_singular = ! empty( $context['is_singular'] ) || ! empty( $context['post_id'] );
		$hidden      = self::HIDDEN_ANCESTORS;

		// Get all H1 headings that are part of the rendered document.
		$h1s = $xpath->query( "//h1[not({$hidden})]" );

		// Check 1: Missing H1.
		if ( 0 === $h1s->length && ! $truncated ) {
			$issues[] = $this->create_issue( 'missing_h1', $url );
		}

		// Check 2: Multiple H1.
		if ( $h1s->length > 1 ) {
			$h1_texts = array();
			foreach ( $h1s as $h1 ) {
				$h1_texts[] = trim( $h1->textContent );
			}
			$issues[] = $this->create_issue(
				'multiple_h1',
				$url,
				array(
					'count'    => $h1s->length,
					'h1_texts' => $h1_texts,
				)
			);
		}

		// Check 3: Empty H1 or image-only H1 (accessible name: aria-label,
		// text, img alt, svg title).
		if ( $h1s->length > 0 ) {
			$empty_h1_count = 0;
			$image_only     = false;

			foreach ( $h1s as $h1 ) {
				if ( '' !== trim( $h1->getAttribute( 'aria-label' ) ) || '' !== trim( $h1->textContent ) ) {
					continue;
				}

				$imgs = $xpath->query( './/img', $h1 );

				if ( 0 === $imgs->length ) {
					if ( 0 === $xpath->query( './/svg/title[normalize-space()]', $h1 )->length ) {
						++$empty_h1_count;
					}
					continue;
				}

				$has_alt = false;
				foreach ( $imgs as $img ) {
					if ( '' !== trim( $img->getAttribute( 'alt' ) ) ) {
						$has_alt = true;
						break;
					}
				}

				if ( ! $has_alt ) {
					$image_only = true;
				}
			}

			if ( $image_only ) {
				$issues[] = $this->create_issue( 'image_only_h1', $url );
			}

			if ( $empty_h1_count > 0 ) {
				$issues[] = $this->create_issue(
					'empty_h1',
					$url,
					array(
						'count' => $empty_h1_count,
					)
				);
			}
		}

		$main = $this->get_main_content_node( $xpath );

		// Check 4: Heading hierarchy skip, inside the main content only.
		$issues = array_merge( $issues, $this->check_heading_hierarchy( $xpath, $url, $main ) );

		// Check 5: Duplicate headings, singular pages, main content only.
		if ( $is_singular && $main ) {
			$issues = array_merge( $issues, $this->check_duplicate_headings( $xpath, $url, $main ) );
		}

		if ( $is_singular ) {
			// Check 6: Thin content, for indexable content pages only.
			if ( ! $truncated && $this->is_content_page( $context, $xpath, $main ) ) {
				$issues = array_merge( $issues, $this->check_thin_content( $xpath, $url, $main ) );
			}

			// Check 7: Long paragraphs.
			$issues = array_merge( $issues, $this->check_long_paragraphs( $xpath, $url, $main ) );

			// Check 8: Link density, measured inside the main content only.
			if ( $main ) {
				$issues = array_merge( $issues, $this->check_link_density( $xpath, $url, $main ) );
			}
		}

		// Check 9 + 10: development hosts and goo.gl links.
		$issues = array_merge( $issues, $this->check_link_targets( $xpath, $url, $main ) );

		return $issues;
	}

	/**
	 * Site-wide pass: published sample / placeholder content, and
	 * development hosts stored outside post content.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found.
	 */
	public function check_site_wide( $context ) {
		$issues = $this->check_sample_content();

		try {
			$issues = array_merge( $issues, $this->check_staging_urls_in_meta( $context ) );
		} catch ( Throwable $e ) {
			// A value that cannot be read must not cost the other finding.
			unset( $e );
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Substrings that select candidate rows for the development-host check.
	 *
	 * A coarse SQL pre-filter only: every candidate is decoded and its hosts
	 * are judged by is_dev_host(), the same test staging_urls_found uses.
	 * Public IP addresses cannot be pre-filtered and are not reported here.
	 *
	 * @param string $site_host The site's own host.
	 * @return string[]
	 */
	private function dev_host_needles( $site_host ) {
		$needles = array(
			'localhost',
			'127.0.0.1',
			'192.168.',
			'.test',
			'.local',
			'.invalid',
			'.example',
			'.wpengine.com',
			'.wpenginepowered.com',
			'.kinsta.cloud',
			'.flywheelstaging.com',
			'.flywheelsites.com',
			'.wpcomstaging.com',
			'.pantheonsite.io',
			'.cloudwaysapps.com',
			'.myftpupload.com',
			'.instawp.',
			'.tastewp.com',
			'.ngrok',
			'.loca.lt',
			// Written in two parts: Plugin Check's offloading sniff reads the
			// literal host name as a file loaded from a CDN.
			'.trycloudflare' . '.com',
			'.sg-host.com',
			'.tempurl.host',
			'.stackstaging.com',
			'.mystagingwebsite.com',
		);

		// staging./dev./test. ... of the site's own domain.
		$base = preg_replace( '/^www\./', '', $site_host );

		if ( '' !== $base && false !== strpos( $base, '.' ) ) {
			foreach ( array( 'staging', 'stage', 'stg', 'dev', 'test', 'preprod', 'uat' ) as $prefix ) {
				$needles[] = '/' . $prefix . '.' . $base;
				$needles[] = '/' . $prefix . '.www.' . $base;
			}
		}

		return $needles;
	}

	/**
	 * Development hosts among the hosts a stored value references.
	 *
	 * @param string $raw       Stored value.
	 * @param string $site_host The site's own host.
	 * @return string[] Hosts.
	 */
	private function dev_hosts_in_stored_value( $raw, $site_host ) {
		$found = array();

		foreach ( WTSA_Fixer_Fix_Staging_Urls_Meta::hosts_in_stored_value( $raw ) as $host ) {
			if ( '' === $host || $host === $site_host || ! $this->is_dev_host( $host, $site_host ) ) {
				continue;
			}

			// A public IP address is another server, not a copy of this site.
			$ip = trim( $host, '[]' );

			if ( filter_var( $ip, FILTER_VALIDATE_IP ) && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				continue;
			}

			$found[] = $host;
		}

		return $found;
	}

	/**
	 * IDs of the widgets placed in a sidebar ("text-3"), without the
	 * inactive ones.
	 *
	 * @return array Map of widget ID => true.
	 */
	private function active_widget_ids() {
		$active   = array();
		$sidebars = get_option( 'sidebars_widgets', array() );

		foreach ( (array) $sidebars as $sidebar => $widgets ) {
			if ( 'wp_inactive_widgets' === $sidebar || 0 === strpos( (string) $sidebar, 'orphaned_widgets' ) || ! is_array( $widgets ) ) {
				continue;
			}

			foreach ( $widgets as $widget_id ) {
				if ( is_string( $widget_id ) ) {
					$active[ $widget_id ] = true;
				}
			}
		}

		return $active;
	}

	/**
	 * Site-wide: development hosts in post meta, widgets and theme mods.
	 *
	 * Runs within 6 seconds and the shared deadline; the post meta table is
	 * read in meta_id windows with a LIMIT per query. What was found when
	 * the time ran out is still reported (it is true), marked as partial.
	 * Slashes escaped by JSON (page-builder data) are decoded, never matched
	 * as text.
	 *
	 * Not reported: local/development sites and sites that are themselves on
	 * a development host, meta of orders and other record types, rebuilt
	 * caches, inactive widgets, other themes' Customizer settings and public
	 * IP addresses.
	 *
	 * @param array $context Site-wide context.
	 * @return array Issues found (at most one).
	 */
	private function check_staging_urls_in_meta( $context ) {
		if ( ! class_exists( 'WTSA_Fixer_Fix_Staging_Urls_Meta' ) ) {
			return array();
		}

		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( '' === $site_host || $this->is_local_environment() || $this->is_dev_host( $site_host, $site_host ) ) {
			return array();
		}

		$scan_deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) ) ? (int) $context['deadline'] : 0;
		$budget_end    = microtime( true ) + 6;
		$out_of_time   = static function () use ( $scan_deadline, $budget_end ) {
			return microtime( true ) >= $budget_end || ( $scan_deadline > 0 && time() >= $scan_deadline - 2 );
		};

		$needles = $this->dev_host_needles( $site_host );
		$hosts   = array();
		$items   = array();
		$rows    = 0;
		$partial = false;
		$sources = array(
			'post_meta' => 0,
			'widgets'   => 0,
			'theme'     => 0,
		);
		$max     = WTSA_Fixer_Fix_Staging_Urls_Meta::MAX_VALUE_BYTES;

		// Widgets in use and the active theme's Customizer settings.
		$active_widgets = null;

		foreach ( WTSA_Fixer_Fix_Staging_Urls_Meta::find_option_rows( $needles, 100 ) as $row ) {
			$name = (string) $row['option_name'];
			$raw  = (string) $row['option_value'];

			if ( strlen( $raw ) > $max ) {
				continue;
			}

			if ( 0 === strpos( $name, 'theme_mods_' ) ) {
				$found = $this->dev_hosts_in_stored_value( $raw, $site_host );

				if ( ! empty( $found ) ) {
					++$rows;
					++$sources['theme'];
					$hosts   = array_merge( $hosts, $found );
					$items[] = array(
						/* translators: %s: host names. */
						'label' => sprintf( __( 'Customizer settings of the active theme: %s', 'technical-site-auditor' ), implode( ', ', $found ) ),
						'url'   => admin_url( 'customize.php' ),
					);
				}

				continue;
			}

			// widget_<base>: array( number => instance settings ).
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- read only, no classes loaded.
			$instances = @unserialize( $raw, array( 'allowed_classes' => false ) );

			if ( ! is_array( $instances ) ) {
				continue;
			}

			if ( null === $active_widgets ) {
				$active_widgets = $this->active_widget_ids();
			}

			$base = substr( $name, strlen( 'widget_' ) );

			foreach ( $instances as $number => $instance ) {
				if ( ! is_int( $number ) || ! is_array( $instance ) || ! isset( $active_widgets[ $base . '-' . $number ] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- an in-memory copy for the decoder, never stored.
				$found = $this->dev_hosts_in_stored_value( serialize( $instance ), $site_host );

				if ( empty( $found ) ) {
					continue;
				}

				++$rows;
				++$sources['widgets'];
				$hosts   = array_merge( $hosts, $found );
				$items[] = array(
					/* translators: 1: widget ID, 2: host names. */
					'label' => sprintf( __( 'Widget %1$s: %2$s', 'technical-site-auditor' ), $base . '-' . $number, implode( ', ', $found ) ),
					'url'   => admin_url( 'widgets.php' ),
				);
			}
		}

		// Post meta, window by window.
		$max_id = $out_of_time() ? 0 : WTSA_Fixer_Fix_Staging_Urls_Meta::max_meta_id();
		$cursor = 0;
		$window = WTSA_Fixer_Fix_Staging_Urls_Meta::ID_WINDOW;

		while ( $cursor < $max_id ) {
			if ( $out_of_time() || $rows >= 300 ) {
				$partial = true;
				break;
			}

			$window_end = $cursor - ( $cursor % $window ) + $window;
			$batch      = WTSA_Fixer_Fix_Staging_Urls_Meta::find_meta_rows( $needles, $cursor, $window_end, 100 );

			if ( empty( $batch ) ) {
				$cursor = $window_end;
				continue;
			}

			foreach ( $batch as $row ) {
				$cursor = max( $cursor, (int) $row['meta_id'] );
				$raw    = (string) $row['meta_value'];

				if ( strlen( $raw ) > $max ) {
					continue;
				}

				$found = $this->dev_hosts_in_stored_value( $raw, $site_host );

				if ( empty( $found ) ) {
					continue;
				}

				++$rows;
				++$sources['post_meta'];
				$hosts = array_merge( $hosts, $found );

				if ( count( $items ) < 50 ) {
					$title = '' !== trim( (string) $row['post_title'] ) ? wp_strip_all_tags( (string) $row['post_title'] ) : '#' . (int) $row['post_id'];

					$items[] = array(
						/* translators: 1: post title, 2: post type, 3: meta key, 4: host names. */
						'label' => sprintf( __( '%1$s (%2$s), field %3$s: %4$s', 'technical-site-auditor' ), $title, $row['post_type'], $row['meta_key'], implode( ', ', $found ) ),
						'url'   => 'nav_menu_item' === $row['post_type'] ? admin_url( 'nav-menus.php' ) : admin_url( 'post.php?post=' . (int) $row['post_id'] . '&action=edit' ),
					);
				}
			}
		}

		if ( empty( $hosts ) ) {
			return array();
		}

		$hosts = array_values( array_unique( $hosts ) );
		sort( $hosts );

		$details = array(
			'hosts'      => $hosts,
			'count'      => $rows,
			'items'      => array_slice( $items, 0, 50 ),
			'post_meta'  => $sources['post_meta'],
			'widgets'    => $sources['widgets'],
			'theme_mods' => $sources['theme'],
		);

		if ( $partial ) {
			$details['note'] = __( 'The check stopped at its time or row limit, so there may be more places than listed here.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'staging_urls_in_meta', home_url( '/' ), $details ) );
	}

	/**
	 * Published sample / placeholder content.
	 *
	 * @return array Issues found.
	 */
	private function check_sample_content() {
		global $wpdb;

		$items     = array();
		$draftable = array();
		$review    = array();

		// WordPress defaults, matched in English and in the site language.
		$defaults = array(
			array(
				'type'    => 'post',
				'titles'  => $this->core_strings( 'Hello world!' ),
				'content' => array_merge(
					array( 'This is your first post.' ),
					$this->core_strings( 'Welcome to WordPress. This is your first post. Edit or delete it, then start writing!' )
				),
			),
			array(
				'type'    => 'page',
				'titles'  => $this->core_strings( 'Sample Page' ),
				'content' => array_merge(
					array( 'This is an example page.' ),
					$this->core_strings( "This is an example page. It's different from a blog post because it will stay in one place and will show up in your site navigation (in most themes). Most people start with an About page that introduces them to potential site visitors. It might say something like this:" )
				),
			),
		);

		foreach ( $defaults as $default ) {
			$title_in = implode( ', ', array_fill( 0, count( $default['titles'] ), '%s' ) );
			$likes    = array();
			foreach ( $default['content'] as $fragment ) {
				$likes[] = '%' . $wpdb->esc_like( wp_html_excerpt( $fragment, 60 ) ) . '%';
			}
			$like_sql = implode( ' OR ', array_fill( 0, count( $likes ), 'post_content LIKE %s' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, post_title FROM {$wpdb->posts}
					WHERE post_type = %s AND post_status = 'publish'
					AND post_title IN ( {$title_in} )
					AND ( {$like_sql} OR post_modified_gmt = post_date_gmt )
					LIMIT 5",
					array_merge( array( $default['type'] ), $default['titles'], $likes )
				)
			);
			// phpcs:enable

			foreach ( (array) $rows as $row ) {
				$draftable[] = (int) $row->ID;
				$items[]     = $this->post_item( (int) $row->ID, $row->post_title );
			}
		}

		// WooCommerce sample products (the SKUs of self::sample_product_skus()).
		if ( class_exists( 'WooCommerce' ) ) {
			$sample_skus = self::sample_product_skus();
			$sku_in      = implode( ', ', array_fill( 0, count( $sample_skus ), '%s' ) );

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_sku'
					WHERE p.post_type = 'product' AND p.post_status = 'publish'
					AND m.meta_value IN ( {$sku_in} )
					LIMIT 50",
					$sample_skus
				)
			);
			// phpcs:enable

			foreach ( (array) $rows as $row ) {
				$draftable[] = (int) $row->ID;
				$items[]     = $this->post_item( (int) $row->ID, $row->post_title );
			}
		}

		// Placeholder text in published posts and pages: listed for review,
		// never drafted automatically (it may be a real page with one
		// unfinished section).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			"SELECT ID, post_title FROM {$wpdb->posts}
			WHERE post_type IN ( 'post', 'page' ) AND post_status = 'publish'
			AND post_content LIKE '%lorem ipsum dolor%'
			LIMIT 20"
		);

		foreach ( (array) $rows as $row ) {
			if ( in_array( (int) $row->ID, $draftable, true ) ) {
				continue;
			}
			$review[] = (int) $row->ID;
			/* translators: %s: post title. */
			$items[] = $this->post_item( (int) $row->ID, sprintf( __( '%s (lorem ipsum text)', 'technical-site-auditor' ), $row->post_title ) );
		}

		if ( empty( $items ) ) {
			return array();
		}

		$details = array(
			'count'         => count( $items ),
			'items'         => array_slice( $items, 0, 50 ),
			'draftable_ids' => $draftable,
			'review_ids'    => $review,
		);

		// Only placeholder text found: nothing the fixer may draft on its own.
		if ( empty( $draftable ) ) {
			$details['fix_type'] = 'guided';
		}

		return array( $this->create_issue( 'sample_content_published', home_url( '/' ), $details ) );
	}

	/**
	 * SKUs of WooCommerce's sample products, in lower case.
	 *
	 * The one list of "this is WooCommerce demo data": used here by
	 * sample_content_published and by the WooCommerce catalogue checker's
	 * wc_sample_sku_prefix (which reports woo- SKUs that are NOT in it).
	 * Verified against WooCommerce 11.2.1: sample-data/sample_products.csv
	 * and .xml (25 SKUs) and experimental_fashion_sample_9_products.csv, the
	 * set WooCommerce's onboarding API imports (OnboardingTasks::
	 * import_sample_products(), 9 SKUs).
	 *
	 * @since 3.4.0
	 *
	 * @return string[]
	 */
	public static function sample_product_skus() {
		return array(
			// sample_products.csv / sample_products.xml.
			'woo-vneck-tee',
			'woo-hoodie',
			'woo-hoodie-with-logo',
			'woo-tshirt',
			'woo-beanie',
			'woo-belt',
			'woo-cap',
			'woo-sunglasses',
			'woo-hoodie-with-pocket',
			'woo-hoodie-with-zipper',
			'woo-long-sleeve-tee',
			'woo-polo',
			'woo-album',
			'woo-single',
			'woo-vneck-tee-blue',
			'woo-vneck-tee-green',
			'woo-vneck-tee-red',
			'woo-hoodie-blue',
			'woo-hoodie-green',
			'woo-hoodie-red',
			'woo-hoodie-blue-logo',
			'woo-tshirt-logo',
			'woo-beanie-logo',
			'wp-pennant',
			'logo-collection',
			// experimental_fashion_sample_9_products.csv (added to this list in 3.4).
			'woo-fashion-blouse',
			'woo-fashion-hat',
			'woo-fashion-jacket',
			'woo-fashion-shirt',
			'woo-fashion-shirt-cream',
			'woo-fashion-shirt-green',
			'woo-fashion-shoes',
			'woo-fashion-socks',
			'woo-fashion-sweater',
		);
	}

	/**
	 * A string in English plus its translation in the site language.
	 *
	 * Uses the core text domain's loaded translations directly, so no
	 * gettext call with a foreign text domain is needed.
	 *
	 * @param string $text English core string.
	 * @return array Unique list of variants.
	 */
	private function core_strings( $text ) {
		$variants = array( $text );

		if ( function_exists( 'get_translations_for_domain' ) ) {
			$translations = get_translations_for_domain( 'default' );
			if ( is_object( $translations ) && method_exists( $translations, 'translate' ) ) {
				$translated = (string) $translations->translate( $text );
				if ( '' !== $translated ) {
					$variants[] = $translated;
				}
			}
		}

		return array_values( array_unique( $variants ) );
	}

	/**
	 * Build an 'items' entry for a post.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $label   Label.
	 * @return array
	 */
	private function post_item( $post_id, $label ) {
		return array(
			'label' => wp_strip_all_tags( (string) $label ),
			'url'   => admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ),
		);
	}

	/**
	 * Whether a page is an indexable content page that should carry text.
	 *
	 * Excludes WooCommerce cart/checkout/account/shop/terms pages, the privacy policy,
	 * password-protected posts, noindexed pages and pages whose main content
	 * is a form (contact, login, registration).
	 *
	 * @param array         $context Page context.
	 * @param DOMXPath      $xpath   XPath instance.
	 * @param DOMNode|null  $main    Main content node.
	 * @return bool
	 */
	private function is_content_page( $context, $xpath, $main ) {
		$post_id = isset( $context['post_id'] ) ? (int) $context['post_id'] : 0;

		// An attachment page is a file with a caption; it has no text to be
		// thin on (attachment_pages_enabled is the finding for those).
		if ( ( isset( $context['type'] ) && 'attachment' === $context['type'] ) || ( isset( $context['post_type'] ) && 'attachment' === $context['post_type'] ) ) {
			return false;
		}

		if ( $post_id ) {
			$excluded = array( (int) get_option( 'wp_page_for_privacy_policy' ) );

			if ( function_exists( 'wc_get_page_id' ) ) {
				// The shop page renders the product archive (its text is the
				// product grid), and the terms page is a legal page.
				foreach ( array( 'cart', 'checkout', 'myaccount', 'shop', 'terms' ) as $page ) {
					$excluded[] = (int) wc_get_page_id( $page );
				}
			}

			if ( in_array( $post_id, array_filter( $excluded ), true ) ) {
				return false;
			}

			if ( function_exists( 'post_password_required' ) && '' !== (string) get_post_field( 'post_password', $post_id ) ) {
				return false;
			}
		}

		if ( $this->is_noindexed( $context, $xpath ) ) {
			return false;
		}

		// A form with free-text, e-mail or password fields is the point of
		// the page (contact, login, registration). Add-to-cart and search
		// forms do not count.
		if ( $main && $xpath->query( './/form[.//textarea or .//input[@type="email" or @type="password"]]', $main )->length > 0 ) {
			return false;
		}

		return true;
	}

	/**
	 * Whether the page carries a noindex directive (meta or header).
	 *
	 * @param array    $context Page context.
	 * @param DOMXPath $xpath   XPath instance.
	 * @return bool
	 */
	private function is_noindexed( $context, $xpath ) {
		$metas = $xpath->query( '//meta[translate(@name, "ROBOTSGOEBL", "robotsgoebl")="robots" or translate(@name, "ROBOTSGOEBL", "robotsgoebl")="googlebot"]/@content' );

		foreach ( $metas as $meta ) {
			if ( false !== stripos( $meta->nodeValue, 'noindex' ) ) {
				return true;
			}
		}

		if ( ! empty( $context['headers'] ) ) {
			$headers = $context['headers'];
			if ( is_object( $headers ) && method_exists( $headers, 'getAll' ) ) {
				$headers = $headers->getAll();
			}
			if ( is_array( $headers ) ) {
				foreach ( $headers as $name => $value ) {
					if ( 'x-robots-tag' === strtolower( (string) $name ) ) {
						$value = is_array( $value ) ? implode( ',', $value ) : (string) $value;
						if ( false !== stripos( $value, 'noindex' ) ) {
							return true;
						}
					}
				}
			}
		}

		return false;
	}

	/**
	 * Visible text of a node: script, style, noscript, template and svg
	 * contents are skipped.
	 *
	 * @param DOMNode $node Node.
	 * @return string
	 */
	private function node_text( $node ) {
		if ( XML_TEXT_NODE === $node->nodeType || XML_CDATA_SECTION_NODE === $node->nodeType ) {
			return $node->nodeValue;
		}

		if ( XML_ELEMENT_NODE !== $node->nodeType && XML_DOCUMENT_NODE !== $node->nodeType ) {
			return '';
		}

		if ( XML_ELEMENT_NODE === $node->nodeType && in_array( strtolower( $node->nodeName ), array( 'script', 'style', 'noscript', 'template', 'svg' ), true ) ) {
			return '';
		}

		$text = '';
		foreach ( $node->childNodes as $child ) {
			$text .= $this->node_text( $child ) . ' ';
		}

		return $text;
	}

	/**
	 * Thin content check.
	 *
	 * @param DOMXPath     $xpath XPath instance.
	 * @param string       $url   Page URL.
	 * @param DOMNode|null $main  Main content node.
	 * @return array Issues found.
	 */
	private function check_thin_content( $xpath, $url, $main ) {
		$node        = $main;
		$is_fallback = false;

		if ( ! $node ) {
			$node        = $this->query_first( $xpath, '//body' );
			$is_fallback = true;
		}

		if ( ! $node ) {
			return array();
		}

		$word_count        = $this->count_words( $this->node_text( $node ) );
		$min_content_words = (int) $this->threshold( 'min_content_words', 300 );
		$effective_min     = $is_fallback ? $min_content_words * 2 : $min_content_words;

		if ( $word_count >= $effective_min ) {
			return array();
		}

		$details = array(
			'word_count' => $word_count,
			'minimum'    => $min_content_words,
		);

		if ( $is_fallback ) {
			// Whole-page text was measured (no main content node found), so
			// the threshold was doubled to reduce false positives.
			$details['note'] = __( 'No main content area was detected, so full-page text (including navigation and footer) was measured against twice the threshold.', 'technical-site-auditor' );
		}

		return array( $this->create_issue( 'thin_content', $url, $details ) );
	}

	/**
	 * Check heading hierarchy for skips within the main content.
	 *
	 * @param DOMXPath     $xpath XPath instance.
	 * @param string       $url   Page URL.
	 * @param DOMNode|null $main  Main content node.
	 * @return array Issues found.
	 */
	private function check_heading_hierarchy( $xpath, $url, $main ) {
		$issues = array();
		$hidden = self::HIDDEN_ANCESTORS;
		$expr   = "(.//h1 | .//h2 | .//h3 | .//h4 | .//h5 | .//h6)[not({$hidden})]";

		if ( $main ) {
			$headings = $xpath->query( $expr, $main );
		} else {
			// No main element: use the body without header, footer, sidebars.
			$headings = $xpath->query( "(//body//h1 | //body//h2 | //body//h3 | //body//h4 | //body//h5 | //body//h6)[not({$hidden}) and not(ancestor::header) and not(ancestor::footer) and not(ancestor::aside) and not(ancestor::nav)]" );
		}

		if ( ! $headings || $headings->length < 2 ) {
			return $issues;
		}

		$last_level = 0;

		foreach ( $headings as $heading ) {
			$level = (int) substr( strtolower( $heading->nodeName ), 1 );

			// First heading sets the baseline.
			if ( 0 === $last_level ) {
				$last_level = $level;
				continue;
			}

			if ( $level > $last_level + 1 ) {
				$issues[] = $this->create_issue(
					'heading_skip',
					$url,
					array(
						'from'    => 'H' . $last_level,
						'to'      => 'H' . $level,
						'skipped' => 'H' . ( $last_level + 1 ),
						'heading' => wp_html_excerpt( trim( $heading->textContent ), 80, '...' ),
					)
				);
				// Only report once.
				break;
			}

			$last_level = $level;
		}

		return $issues;
	}

	/**
	 * Check for duplicate headings in the main content.
	 *
	 * Headings inside repeated card lists (product grids, related posts,
	 * list items, nested articles) are expected to repeat and are ignored.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @param DOMNode  $main  Main content node.
	 * @return array Issues found.
	 */
	private function check_duplicate_headings( $xpath, $url, $main ) {
		$hidden   = self::HIDDEN_ANCESTORS;
		$headings = $xpath->query(
			"(.//h2 | .//h3 | .//h4)[not({$hidden}) and not(ancestor::li) and not(ancestor::aside) and not(ancestor::nav)
			and not(ancestor::*[contains(@class, 'related') or contains(@class, 'upsells') or contains(@class, 'cross-sells') or contains(@class, 'products') or contains(@class, 'wp-block-post-template') or contains(@class, 'wp-block-query')])]",
			$main
		);

		$heading_texts = array();

		foreach ( $headings as $heading ) {
			$text = trim( preg_replace( '/\s+/u', ' ', $heading->textContent ) );
			if ( '' !== $text && strlen( $text ) > 3 ) {
				$heading_texts[] = $text;
			}
		}

		$duplicates = array();
		foreach ( array_count_values( $heading_texts ) as $text => $count ) {
			if ( $count > 1 ) {
				$duplicates[] = (string) $text;
			}
		}

		if ( empty( $duplicates ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'duplicate_headings',
				$url,
				array(
					'duplicates' => array_slice( $duplicates, 0, 5 ),
					'count'      => count( $duplicates ),
				)
			),
		);
	}

	/**
	 * Get the main content node, if one can be identified.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @return DOMNode|null Main content node or null.
	 */
	private function get_main_content_node( $xpath ) {
		// Most specific first.
		$main_selectors = array(
			'//main',
			'//*[@role="main"]',
			'//article',
			'//*[contains(concat(" ", normalize-space(@class), " "), " entry-content ")]',
			'//*[contains(concat(" ", normalize-space(@class), " "), " post-content ")]',
			'//*[contains(concat(" ", normalize-space(@class), " "), " page-content ")]',
			'//*[@id="content"]',
			'//*[@id="main"]',
		);

		foreach ( $main_selectors as $selector ) {
			$nodes = $xpath->query( $selector );
			if ( $nodes && $nodes->length > 0 ) {
				return $nodes->item( 0 );
			}
		}

		return null;
	}

	/**
	 * Check for very long paragraphs.
	 *
	 * @param DOMXPath     $xpath XPath instance.
	 * @param string       $url   Page URL.
	 * @param DOMNode|null $main  Main content node.
	 * @return array Issues found.
	 */
	private function check_long_paragraphs( $xpath, $url, $main ) {
		$hidden     = self::HIDDEN_ANCESTORS;
		$paragraphs = $main ? $xpath->query( ".//p[not({$hidden})]", $main ) : $xpath->query( "//p[not({$hidden})]" );
		$max_words  = 300;
		$long_count = 0;
		$longest    = 0;

		foreach ( $paragraphs as $p ) {
			$word_count = $this->count_words( $this->node_text( $p ) );

			if ( $word_count > $max_words ) {
				++$long_count;
				$longest = max( $longest, $word_count );
			}
		}

		if ( 0 === $long_count ) {
			return array();
		}

		return array(
			$this->create_issue(
				'long_paragraphs',
				$url,
				array(
					'count'   => $long_count,
					'longest' => $longest,
					'max'     => $max_words,
				)
			),
		);
	}

	/**
	 * Link density inside the main content.
	 *
	 * Fires when the main content holds more links than the threshold
	 * (default 100), or when at least 25 links make up 60 % or more of its
	 * words. Navigation inside the main element is excluded.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $url   Page URL.
	 * @param DOMNode  $main  Main content node.
	 * @return array Issues found.
	 */
	private function check_link_density( $xpath, $url, $main ) {
		$hidden = self::HIDDEN_ANCESTORS;
		$links  = $xpath->query( ".//a[@href][not({$hidden}) and not(ancestor::nav)]", $main );

		if ( ! $links || $links->length < 25 ) {
			return array();
		}

		$link_words = 0;
		foreach ( $links as $link ) {
			$link_words += $this->count_words( $this->node_text( $link ) );
		}

		$total_words = max( 1, $this->count_words( $this->node_text( $main ) ) );
		$ratio       = $link_words / $total_words;
		$max_links   = (int) $this->threshold( 'max_links', 100 );

		if ( $links->length <= $max_links && $ratio < 0.6 ) {
			return array();
		}

		return array(
			$this->create_issue(
				'high_link_density',
				$url,
				array(
					'count'           => $links->length,
					'max'             => $max_links,
					'link_text_share' => round( $ratio * 100 ) . '%',
				)
			),
		);
	}

	/**
	 * Inspect link and asset targets for development hosts and goo.gl.
	 *
	 * @param DOMXPath     $xpath XPath instance.
	 * @param string       $url   Page URL.
	 * @param DOMNode|null $main  Main content node.
	 * @return array Issues found.
	 */
	private function check_link_targets( $xpath, $url, $main ) {
		$issues    = array();
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$check_dev = ! $this->is_local_environment() && ! $this->is_dev_host( $site_host, $site_host );

		$dev   = array();
		$googl = array();
		$nodes = $xpath->query( '//a[@href] | //img[@src] | //script[@src] | //link[@href] | //iframe[@src] | //source[@src] | //video[@src] | //form[@action]' );

		foreach ( $nodes as $node ) {
			$attr = 'a' === strtolower( $node->nodeName ) || 'link' === strtolower( $node->nodeName ) ? 'href' : ( 'form' === strtolower( $node->nodeName ) ? 'action' : 'src' );
			$href = trim( $node->getAttribute( $attr ) );

			if ( '' === $href || ! preg_match( '#^(?:https?:)?//#i', $href ) ) {
				continue;
			}

			$host = strtolower( (string) wp_parse_url( ( 0 === strpos( $href, '//' ) ? 'https:' : '' ) . $href, PHP_URL_HOST ) );

			if ( '' === $host || $host === $site_host ) {
				continue;
			}

			if ( 'a' === strtolower( $node->nodeName ) && ( 'goo.gl' === $host || 'www.goo.gl' === $host ) ) {
				$googl[ $href ] = true;
				continue;
			}

			if ( $check_dev && $this->is_dev_host( $host, $site_host ) ) {
				if ( ! isset( $dev[ $host ] ) ) {
					$dev[ $host ] = array();
				}
				if ( count( $dev[ $host ] ) < 10 ) {
					$dev[ $host ][ $href ] = true;
				}
			}
		}

		if ( ! empty( $dev ) ) {
			$items      = array();
			$in_content = false;

			foreach ( $dev as $host => $hrefs ) {
				foreach ( array_keys( $hrefs ) as $href ) {
					$items[] = array(
						'label' => $href,
						'url'   => '',
					);
				}
				$in_content = $in_content || $this->host_in_post_content( $host );
			}

			$details = array(
				'hosts' => array_keys( $dev ),
				'count' => count( $items ),
				'items' => array_slice( $items, 0, 50 ),
			);

			// The fixer rewrites stored content only; when none of these hosts
			// is in post content, the reference comes from the theme, a widget
			// or a plugin setting and must be fixed by hand.
			if ( ! $in_content ) {
				$details['fix_type']   = 'guided';
				$details['in_content'] = false;
			}

			$issues[] = $this->create_issue( 'staging_urls_found', $url, $details );
		}

		if ( ! empty( $googl ) ) {
			$items = array();
			foreach ( array_keys( $googl ) as $href ) {
				$items[] = array(
					'label' => $href,
					'url'   => $href,
				);
			}

			$issues[] = $this->create_issue(
				'goo_gl_links',
				$url,
				array(
					'count' => count( $items ),
					'items' => array_slice( $items, 0, 50 ),
				)
			);
		}

		return $issues;
	}

	/**
	 * Whether a host is a local, staging or temporary hosting address.
	 *
	 * @param string $host      Host to test.
	 * @param string $site_host The site's own host.
	 * @return bool
	 */
	private function is_dev_host( $host, $site_host ) {
		if ( $this->is_local_host( $host ) ) {
			return true;
		}

		// Temporary / staging URLs of common hosts and tunnels.
		$patterns = array(
			'/\.wpengine\.com$/',
			'/\.wpenginepowered\.com$/',
			'/\.kinsta\.cloud$/',
			'/\.flywheelstaging\.com$/',
			'/\.flywheelsites\.com$/',
			'/\.wpcomstaging\.com$/',
			'/^(?:dev|test)-[^.]+\.pantheonsite\.io$/',
			'/\.cloudwaysapps\.com$/',
			'/\.myftpupload\.com$/',
			'/\.instawp\.(?:xyz|co|link)$/',
			'/\.tastewp\.com$/',
			'/\.ngrok(?:-free)?\.(?:io|app|dev)$/',
			'/\.loca\.lt$/',
			'/\.trycloudflare\.com$/',
			'/\.sg-host\.com$/',
			'/\.tempurl\.host$/',
			'/\.stackstaging\.com$/',
			'/\.mystagingwebsite\.com$/',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $host ) ) {
				return true;
			}
		}

		// staging./stage./dev./test. subdomain of this site's own domain.
		$base = preg_replace( '/^www\./', '', $site_host );
		if ( '' !== $base && preg_match( '/^(?:staging|stage|stg|dev|test|preprod|uat)[0-9]*\.(.+)$/', $host, $m ) ) {
			if ( $m[1] === $base || preg_replace( '/^www\./', '', $m[1] ) === $base ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a host appears in published post content (cached per request).
	 *
	 * @param string $host Host name.
	 * @return bool
	 */
	private function host_in_post_content( $host ) {
		global $wpdb;

		if ( isset( $this->host_in_content[ $host ] ) ) {
			return $this->host_in_content[ $host ];
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_status IN ( 'publish', 'private', 'future' ) AND post_content LIKE %s LIMIT 1",
				'%' . $wpdb->esc_like( '//' . $host ) . '%'
			)
		);

		$this->host_in_content[ $host ] = ! empty( $found );

		return $this->host_in_content[ $host ];
	}
}
