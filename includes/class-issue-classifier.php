<?php
/**
 * Issue Classifier.
 *
 * Classifies issues as site-wide or page-specific.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Issue_Classifier class.
 *
 * Determines if issues are site-wide or page-specific.
 *
 * =============================================================================
 * HOW "SITE-WIDE" IS DECIDED (3.3)
 * =============================================================================
 *
 * Until 3.2 this class held a hand-written list of ~180 slugs, 77 of which no
 * checker emitted any more while dozens of real site-wide slugs (every
 * cleanup, plugin hygiene, AI visibility and WooCommerce check, among others)
 * were missing from it. The list is now DERIVED, so it cannot drift:
 *
 * 1. Every slug defined by a site-wide checker (is_per_url() === false) is
 *    site-wide. Those checkers run once per scan and report at home_url().
 * 2. Every slug whose definition says 'site_wide' => true is site-wide. This
 *    is how a per-URL checker declares a slug it only ever reports from its
 *    check_site_wide() pass.
 * 3. A small explicit list (self::$per_url_site_facts) for per-URL checkers
 *    that report a site fact from their per-page check() without declaring
 *    it - kept only until those definitions carry 'site_wide' => true.
 * 4. Per issue: an issue whose details carry 'site_wide' => true. The scanner
 *    sets that flag on issues that a per-URL checker returned from
 *    check_site_wide() at url === home_url(), and on the one issue that a
 *    'collapse' => true template fact is folded into (see
 *    WTSA_Scanner::collapse_template_issues()).
 *
 * Rules 1-3 are type-level (get_site_wide_types(), used in SQL); rule 4 needs
 * the issue itself, so pass it to is_site_wide() when you have it.
 */
class WTSA_Issue_Classifier {

	/**
	 * Per-URL checkers' slugs that describe the whole site.
	 *
	 * Deliberately small. Prefer 'site_wide' => true in the definition (rule 2)
	 * or 'collapse' => true for template facts that may legitimately differ
	 * between pages.
	 *
	 * @var string[]
	 */
	private static $per_url_site_facts = array(
		// robots: robots.txt and sitemap facts (one file for the whole site).
		'robots_txt_blocking',
		'robots_txt_syntax',
		'missing_sitemap',
		'sitemap_404',
		'sitemap_noindex',
		'sitemap_lastmod_invalid',
		'duplicate_sitemaps',

		// meta: the site icon is one setting for the whole site.
		'missing_favicon',

		// images: media-library facts from the images site-wide pass.
		'orphaned_attachments',
		'unused_image_sizes',

		// assets: version query strings are stripped (or not) site-wide.
		'cache_busting_missing',
	);

	/**
	 * Cached type-level list (rules 1-3), or null before the first build.
	 *
	 * @var array<string,bool>|null
	 */
	private static $types = null;

	/**
	 * Cached checker slug => is_per_url map.
	 *
	 * @var array<string,bool>|null
	 */
	private static $checker_scope = null;

	/**
	 * Build (once) the type-level site-wide map from the registered checkers.
	 *
	 * Only cached once checkers are actually registered, so a call that comes
	 * in before WTSA_Core::load_checkers() does not freeze an empty map.
	 *
	 * @return array<string,bool>
	 */
	private static function get_type_map() {
		if ( null !== self::$types ) {
			return self::$types;
		}

		$types = array_fill_keys( self::$per_url_site_facts, true );
		$scope = array();

		$checkers = ( class_exists( 'WTSA_Core' ) ) ? WTSA_Core::instance()->get_checkers() : array();

		foreach ( (array) $checkers as $slug => $checker ) {
			if ( ! is_object( $checker ) || ! method_exists( $checker, 'get_issue_definitions' ) ) {
				continue;
			}

			$per_url        = method_exists( $checker, 'is_per_url' ) ? (bool) $checker->is_per_url() : true;
			$scope[ $slug ] = $per_url;

			try {
				$definitions = $checker->get_issue_definitions();
			} catch ( Throwable $e ) {
				continue;
			}

			foreach ( (array) $definitions as $issue_type => $definition ) {
				if ( ! $per_url || ( is_array( $definition ) && ! empty( $definition['site_wide'] ) ) ) {
					$types[ $issue_type ] = true;
				}
			}
		}

		if ( ! empty( $checkers ) ) {
			self::$types         = $types;
			self::$checker_scope = $scope;
		}

		return $types;
	}

	/**
	 * Drop the cached map (tests, or after the checker list changed).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$types         = null;
		self::$checker_scope = null;
	}

	/**
	 * Check if an issue is site-wide.
	 *
	 * @param string     $issue_type Issue type slug.
	 * @param array|null $issue      Optional. The issue (as saved or as read
	 *                               back from the database, details decoded or
	 *                               JSON) for the per-issue rule 4.
	 * @return bool
	 */
	public static function is_site_wide( $issue_type, $issue = null ) {
		$types = self::get_type_map();

		if ( isset( $types[ $issue_type ] ) ) {
			return true;
		}

		if ( is_array( $issue ) ) {
			// The emitting checker is site-wide (covers third-party checkers
			// registered under a slug the map does not know yet).
			if ( ! empty( $issue['checker'] ) && is_array( self::$checker_scope )
				&& isset( self::$checker_scope[ $issue['checker'] ] )
				&& false === self::$checker_scope[ $issue['checker'] ] ) {
				return true;
			}

			$details = isset( $issue['details'] ) ? $issue['details'] : array();

			if ( is_string( $details ) && '' !== $details ) {
				$details = json_decode( $details, true );
			}

			if ( is_array( $details ) && ! empty( $details['site_wide'] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get all site-wide issue types (rules 1-3).
	 *
	 * @return array
	 */
	public static function get_site_wide_types() {
		return array_keys( self::get_type_map() );
	}

	/**
	 * Filter issues into site-wide and page-specific.
	 *
	 * @param array $issues List of issues.
	 * @return array {
	 *     @type array $site_wide      Site-wide issues (deduplicated).
	 *     @type array $page_specific  Page-specific issues.
	 * }
	 */
	public static function classify( $issues ) {
		$site_wide     = array();
		$page_specific = array();
		$seen_types    = array();

		foreach ( $issues as $issue ) {
			$type = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';

			if ( self::is_site_wide( $type, $issue ) ) {
				// Only keep first occurrence of each site-wide issue type.
				if ( ! isset( $seen_types[ $type ] ) ) {
					$site_wide[]         = $issue;
					$seen_types[ $type ] = true;
				}
			} else {
				$page_specific[] = $issue;
			}
		}

		return array(
			'site_wide'     => $site_wide,
			'page_specific' => $page_specific,
		);
	}

	/**
	 * Add site-wide type to issues array.
	 *
	 * Adds an 'is_site_wide' key to each issue.
	 *
	 * @param array $issues List of issues.
	 * @return array
	 */
	public static function add_classification( $issues ) {
		foreach ( $issues as &$issue ) {
			$type                  = isset( $issue['issue_type'] ) ? $issue['issue_type'] : '';
			$issue['is_site_wide'] = self::is_site_wide( $type, $issue );
		}

		return $issues;
	}

	/**
	 * Get checkers that produce site-wide issues (is_per_url() === false).
	 *
	 * @return array Checker slugs.
	 */
	public static function get_site_wide_checkers() {
		self::get_type_map();

		if ( ! is_array( self::$checker_scope ) ) {
			return array();
		}

		return array_keys(
			array_filter(
				self::$checker_scope,
				function ( $per_url ) {
					return ! $per_url;
				}
			)
		);
	}
}
