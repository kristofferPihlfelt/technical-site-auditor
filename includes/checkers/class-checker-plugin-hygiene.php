<?php
/**
 * Plugin Hygiene Checker.
 *
 * Audits installed plugins (active and inactive) against the WordPress.org
 * plugin directory: closed/removed plugins, abandoned plugins, plugins
 * untested with the running WordPress version, overdue updates, PHP/WP
 * requirement conflicts and plugins that cannot be verified against the
 * directory.
 *
 * External service: api.wordpress.org (plugin_information endpoint). Only
 * plugins that WordPress.org actually serves on this install (per the
 * update_plugins site transient), that declare a wordpress.org plugin page in
 * their own headers, or that a previous evaluation already confirmed against
 * the directory are looked up, so a private plugin whose folder name collides
 * with a wp.org slug is never judged against a stranger's
 * directory entry. Results are cached per plugin slug in transients for 24h
 * (12h for negative results, 8h for transport failures), and neither
 * MAX_REQUESTS_PER_SCAN uncached lookups nor MAX_LOOKUP_SECONDS of wall-clock
 * time are exceeded in a single scan - remaining plugins are picked up on the
 * next scan.
 *
 * Second external service (3.4): the vulnerability database behind
 * WTSA_Vulnerability_Source, for plugin_vulnerable. It is asked only about
 * slugs that pass the same identity rule, receives the slug and nothing else,
 * and has its own cache and request cap - see class-vulnerability-source.php.
 *
 * Every evaluation also hands a compact per-plugin verdict to
 * WTSA_Hygiene_Monitor, which persists it and compares it with the previous
 * one. The check itself is free; being told that a plugin CHANGED status
 * (closed, removed from the directory, crossed the two-year line) is the
 * premium half and lives entirely in that class.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Plugin_Hygiene class.
 *
 * Checks plugin hygiene issues (site-wide).
 */
class WTSA_Checker_Plugin_Hygiene extends WTSA_Checker_Base {

	/**
	 * Transient key prefix for cached wp.org API lookups.
	 *
	 * @var string
	 */
	const TRANSIENT_PREFIX = 'wtsa_hygiene_';

	/**
	 * Cache lifetime for successful API lookups.
	 *
	 * @var int
	 */
	const CACHE_TTL_OK = DAY_IN_SECONDS;

	/**
	 * Cache lifetime for negative results (closed / not found).
	 *
	 * @var int
	 */
	const CACHE_TTL_NEGATIVE = 43200; // 12 hours.

	/**
	 * Cache lifetime for transport errors (host blocks api.wordpress.org,
	 * DNS failure, timeout). Long on purpose: on a host that cannot reach
	 * api.wordpress.org every lookup costs a full timeout, so retrying every
	 * hour would make every scan slow, every hour.
	 *
	 * @var int
	 */
	const CACHE_TTL_ERROR = 8 * HOUR_IN_SECONDS;

	/**
	 * Cache lifetime for API-side errors (rate limiting, maintenance, 5xx).
	 *
	 * These are cheap to retry - the connection itself works - so they are
	 * re-checked much sooner than transport failures.
	 *
	 * @var int
	 */
	const CACHE_TTL_API_ERROR = HOUR_IN_SECONDS;

	/**
	 * Maximum number of uncached API requests per scan.
	 *
	 * Plugins beyond this limit are skipped this scan and processed on the
	 * next scan (their earlier results remain cached, so coverage grows).
	 *
	 * @var int
	 */
	const MAX_REQUESTS_PER_SCAN = 30;

	/**
	 * Total wall-clock budget (seconds) for uncached wp.org lookups per scan.
	 *
	 * Once the budget is spent the remaining plugins are deferred to the next
	 * scan, so a slow or blocking network can never stall the scan request for
	 * MAX_REQUESTS_PER_SCAN x timeout seconds.
	 *
	 * @var int
	 */
	const MAX_LOOKUP_SECONDS = 20;

	/**
	 * Per-request timeout for a single wp.org lookup, in seconds.
	 *
	 * @var int
	 */
	const REQUEST_TIMEOUT = 8;

	/**
	 * Wall-clock deadline (microtime) after which no further uncached
	 * lookups are performed in this scan.
	 *
	 * @var float
	 */
	private $lookup_deadline = 0.0;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'plugin_hygiene';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Plugin Hygiene', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan (site-wide).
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
			'plugin_closed_on_wporg'       => array(
				'title'       => __( 'Plugin closed on WordPress.org', 'technical-site-auditor' ),
				'description' => __( 'One or more installed plugins have been closed in the WordPress.org plugin directory and no longer receive updates from it. The closure reason is shown per plugin when the directory discloses it; a closure for a security issue is critical.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Open the plugin\'s page on wordpress.org/plugins/ to read the closure notice and reason. For a security closure, act now: deactivate the plugin (Plugins → Installed Plugins → Deactivate) unless the site cannot work without it, find a maintained replacement, migrate your settings and data, and delete the closed plugin. For other reasons (author request, guideline issue), plan the replacement: the plugin will not receive fixes for future WordPress or PHP changes. If it is business-critical, ask the author whether a supported version is distributed elsewhere.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'plugin_abandoned'             => array(
				'title'       => __( 'Plugin appears abandoned', 'technical-site-auditor' ),
				'description' => __( 'One or more installed plugins have not been updated on WordPress.org for over 2 years.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check the plugin\'s support forum and changelog on wordpress.org for signs of life, and test that it still works with your WordPress and PHP versions (ideally on a staging copy). Search the directory for a maintained alternative and plan the switch, starting with plugins that handle forms, logins, uploads, payments or user data. If an inactive plugin is listed, delete it under Plugins → Installed Plugins.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'plugin_untested_wp'           => array(
				'title'       => __( 'Plugin not tested with your WordPress version', 'technical-site-auditor' ),
				'description' => __( 'One or more plugins are marked as tested only up to a WordPress version that is 3 or more major releases behind the version this site runs.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Check the plugin\'s support forum for recent compatibility reports and test its main functions on a staging copy with your current WordPress version. Watch the PHP error log (wp-content/debug.log with WP_DEBUG_LOG) for deprecation notices from the plugin. If the author does not respond and the plugin matters, plan a move to a maintained alternative.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			'plugin_update_overdue'        => array(
				'title'       => __( 'Plugin update available', 'technical-site-auditor' ),
				'description' => __( 'One or more plugins have an update available that has not been installed.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a backup, then go to Dashboard → Updates (or Plugins → Installed Plugins) and update the listed plugins; on stores and business-critical sites test major updates on a staging copy first. A plugin marked "update blocked" needs a newer PHP or WordPress version before it can update: ask your host to upgrade PHP or update WordPress first. For well-maintained plugins you can turn on automatic updates with the "Enable auto-updates" link in the plugin list.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'plugin_requirements_conflict' => array(
				'title'       => __( 'Plugin requirements not met', 'technical-site-auditor' ),
				'description' => __( 'The installed version of one or more plugins declares a minimum PHP or WordPress version that this site does not meet.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Preferably upgrade the environment: ask your host (or use the hosting panel) to switch to a supported PHP version, and keep WordPress updated under Dashboard → Updates. Until then, check whether the plugin still works correctly, look for an older plugin version that supports your environment in the plugin\'s Advanced View on wordpress.org, or deactivate the plugin.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'plugin_not_in_directory'      => array(
				'title'       => __( 'Plugin cannot be verified against the directory', 'technical-site-auditor' ),
				'description' => __( 'One or more plugins could not be matched to the WordPress.org plugin directory, so their update status and maintenance cannot be checked there. Premium and custom plugins are normal here; a plugin that was closed on WordPress.org before this site was first checked can also end up in this list.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'For each listed plugin, confirm where it comes from. Premium plugins: make sure the license is active so you receive updates from the vendor. Custom plugins: make sure someone maintains them. If a listed plugin was originally installed from wordpress.org, search for it there: if its page says it has been closed, treat it like a closed plugin and replace it. No action is needed for plugins you know are maintained.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),
			// One issue per plugin (dedupe_key = slug). Severity is set per
			// issue: see WTSA_Vulnerability_Source::issue_severity().
			'plugin_vulnerable'            => array(
				'title'       => __( 'Plugin with a known vulnerability', 'technical-site-auditor' ),
				'description' => __( 'The installed version of this plugin is inside the affected range of one or more publicly known security vulnerabilities. Inactive plugins are checked too: their files are still on the server.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Take a backup, then update the plugin to the fixed version named in the details (or newer) under Dashboard → Updates. If no update is offered there, the plugin may need a newer PHP or WordPress version, or a licence for its paid edition. If the details say that no fixed version exists, or the plugin is closed on WordPress.org, updating cannot help: deactivate and delete it under Plugins → Installed Plugins and replace it with a maintained alternative. Delete an inactive plugin you do not use instead of updating it. Follow the links in the details to read what each vulnerability allows and whether it applies to how you use the plugin.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
		);
	}

	/**
	 * Run checks (scanner entry point).
	 *
	 * Does not override WTSA_Checker_Base::check_site_wide(): the scanner
	 * calls that for every checker, and this site-wide checker already does
	 * all of its work here, once per scan.
	 *
	 * @param array $context Site-wide context object (only 'deadline' is used).
	 * @return array Array of issues.
	 */
	public function check( $context ) {
		$deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) ) ? (int) $context['deadline'] : 0;

		return $this->run_checks( $deadline );
	}

	/**
	 * Run all plugin hygiene checks site-wide.
	 *
	 * Iterates every installed plugin (active and inactive), looks up each
	 * one against the wp.org plugin directory (with 24h/12h transient
	 * caching), and aggregates findings into one issue per category.
	 *
	 * @param int $deadline Optional unix timestamp of the scanner's shared
	 *                      site-wide deadline; lookups stop at the earlier of
	 *                      that and MAX_LOOKUP_SECONDS.
	 * @return array Array of issues.
	 */
	public function run_checks( $deadline = 0 ) {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = get_plugins();

		if ( empty( $all_plugins ) ) {
			return array();
		}

		global $wp_version;

		// Findings per category: issue_type => array of per-plugin detail rows.
		$findings = array(
			'plugin_closed_on_wporg'       => array(),
			'plugin_abandoned'             => array(),
			'plugin_untested_wp'           => array(),
			'plugin_update_overdue'        => array(),
			'plugin_requirements_conflict' => array(),
			'plugin_not_in_directory'      => array(),
		);

		$update_data = get_site_transient( 'update_plugins' );

		// Map of plugin_file => wp.org slug for every plugin WordPress.org
		// actually serves on THIS install. Null when the update data is not
		// usable yet (never populated / cleared), in which case no plugin can
		// be classified either way and all directory work is skipped.
		$wporg_plugins = $this->get_wporg_plugin_map( $update_data );

		// Per-plugin verdict about the WordPress.org directory, fed to
		// WTSA_Hygiene_Monitor so the NEXT evaluation can tell what changed.
		// A verdict is only recorded when the directory was actually consulted
		// for that plugin in this run; every other path records 'unknown',
		// which never overwrites an earlier verdict. See class-hygiene-monitor.php.
		$verdicts = array();

		// Last stored verdicts. Used for one purpose only: a plugin that the
		// directory confirmed at an earlier evaluation and that has now dropped
		// out of the update data must not be declared "gone from the directory"
		// on the strength of that absence alone - the update data is routinely
		// filtered by license/update managers and by hosts. See
		// get_verified_slug().
		$previous_verdicts = $this->get_previous_verdicts();

		$uncached_used         = 0;
		$deferred_plugins      = 0;
		$this->lookup_deadline = microtime( true ) + self::MAX_LOOKUP_SECONDS;

		if ( $deadline > 0 ) {
			$this->lookup_deadline = min( $this->lookup_deadline, (float) $deadline );
		}

		foreach ( $all_plugins as $plugin_file => $plugin_data ) {
			// Skip our own plugin.
			if ( defined( 'WTSA_PLUGIN_BASENAME' ) && WTSA_PLUGIN_BASENAME === $plugin_file ) {
				continue;
			}

			$slug = $this->get_wporg_slug( $plugin_file );

			// Prefer the slug WordPress.org itself reported for this plugin
			// file over the folder name.
			if ( is_array( $wporg_plugins ) && ! empty( $wporg_plugins[ $plugin_file ] ) ) {
				$slug = $wporg_plugins[ $plugin_file ];
			}

			$name = isset( $plugin_data['Name'] ) ? $plugin_data['Name'] : $slug;

			// Machine-readable status: stored data, never translated.
			$status = is_plugin_active( $plugin_file ) ? 'active' : 'inactive';

			// Base detail row shared by all findings for this plugin.
			$row = array(
				'plugin'       => $plugin_file,
				'name'         => $name,
				'version'      => isset( $plugin_data['Version'] ) ? $plugin_data['Version'] : '',
				'status'       => $status,
				'status_label' => 'active' === $status
					? __( 'active', 'technical-site-auditor' )
					: __( 'inactive', 'technical-site-auditor' ),
			);

			// Check 4: update overdue - purely local data, always runs.
			$has_update = $this->check_update_overdue( $plugin_file, $slug, $row, $update_data, $findings );

			// Self-hosted updaters (Update URI pointing at a non-wordpress.org
			// host) are intentionally outside the directory - skip lookups.
			// An Update URI of https://wordpress.org/plugins/{slug}/ is the
			// documented value for directory-hosted plugins and must NOT skip.
			if ( $this->has_foreign_update_uri( $plugin_file, $plugin_data ) ) {
				// Still validate locally declared requirements.
				$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
				$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
				continue;
			}

			if ( null === $wporg_plugins ) {
				// No usable update data: a private plugin cannot be told apart
				// from a directory plugin, so make no directory claims at all.
				$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
				$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
				continue;
			}

			$in_wporg_map = isset( $wporg_plugins[ $plugin_file ] );

			if ( ! $in_wporg_map ) {
				// Not served by WordPress.org for this install. A closed plugin
				// also disappears from the update data, so one narrow extra path
				// remains: the plugin's own headers declaring a wordpress.org
				// plugin page (Update URI / Plugin URI). Only that self-declared
				// slug is looked up - a folder name colliding with a wp.org slug
				// (members/, seo/, analytics/) never triggers an API call.
				$lookup_slug = $this->get_declared_wporg_slug( $plugin_data );

				if ( '' === $lookup_slug ) {
					// Second path: WordPress.org itself confirmed this plugin at
					// an earlier evaluation. Dropping out of the update data is
					// then not evidence of anything - a license manager that
					// unsets its own entries from the update-plugins transient,
					// or a host that filters them, produces exactly the same
					// absence. Corroborate with the directory under the slug it
					// was confirmed as; if the lookup cannot be made (budget
					// spent, transport error) the code below records 'unknown',
					// which never becomes a status change.
					$lookup_slug = $this->get_verified_slug( $previous_verdicts, $plugin_file );
				}

				if ( '' === $lookup_slug ) {
					// Premium, custom or privately distributed: informational only.
					if ( ! $this->is_known_external( $slug, $plugin_file ) ) {
						$nf_row         = $row;
						$nf_row['note'] = __( 'Cannot be verified against the wp.org directory (premium or custom plugins are normal).', 'technical-site-auditor' );

						$findings['plugin_not_in_directory'][] = $nf_row;

						// WordPress.org does not serve this plugin and never has
						// as far as this install knows (a plugin with an earlier
						// directory verdict took the lookup path above), so this
						// is a steady state, not a disappearance.
						$this->record_verdict( $verdicts, $row, $slug, 'not_in_directory' );
					} else {
						// A known premium plugin is expected to be absent; say
						// nothing about the directory rather than record a
						// verdict that would look like a disappearance.
						$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
					}

					$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
					continue;
				}

				$slug = $lookup_slug;
			}

			// Directory lookup (cached).
			$api = $this->get_plugin_info( $slug, $uncached_used );

			if ( 'deferred' === $api['result'] ) {
				$deferred_plugins++;
				// Requirements can still be checked from local headers.
				$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
				$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
				continue;
			}

			if ( 'error' === $api['result'] ) {
				// Transport failure - can't say anything about the directory.
				$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
				$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
				continue;
			}

			if ( 'closed' === $api['result'] ) {
				// Second guard against a slug collision: if the directory
				// reports a name for the closed entry and it does not resemble
				// the installed plugin's name, this is a different plugin.
				if ( ! empty( $api['name'] ) && ! $this->plugin_names_match( $name, $api['name'] ) ) {
					$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
					$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
					continue;
				}

				$closed_row         = $row;
				$closed_row['slug'] = $slug;
				if ( ! empty( $api['closed_date'] ) ) {
					$closed_row['closed_date'] = $api['closed_date'];
				}

				$closed_row['reason'] = isset( $api['reason'] ) ? (string) $api['reason'] : '';

				if ( ! empty( $api['reason_text'] ) ) {
					$closed_row['reason_text'] = $api['reason_text'];
					$closed_row['note']        = sprintf(
						/* translators: %s: closure reason as given by WordPress.org, e.g. "Security Issue". */
						__( 'Closure reason given by WordPress.org: %s.', 'technical-site-auditor' ),
						$api['reason_text']
					);
				} else {
					$closed_row['note'] = __( 'WordPress.org did not disclose the reason for this closure.', 'technical-site-auditor' );
				}

				$findings['plugin_closed_on_wporg'][] = $closed_row;

				$this->record_verdict(
					$verdicts,
					$row,
					$slug,
					'closed',
					isset( $api['closed_date'] ) ? array( 'closed_date' => $api['closed_date'] ) : array()
				);
				continue;
			}

			if ( 'not_found' === $api['result'] ) {
				if ( $in_wporg_map ) {
					// WordPress.org serves this plugin (it is in the update data)
					// yet the info endpoint does not know the slug - inconclusive,
					// so nothing is reported about the directory.
					$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
					$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
					continue;
				}

				// The plugin points at a wordpress.org plugin page that does not
				// exist - informational, same as any unverifiable plugin.
				if ( ! $this->is_known_external( $slug, $plugin_file ) ) {
					$nf_row         = $row;
					$nf_row['note'] = __( 'Cannot be verified against the wp.org directory (premium or custom plugins are normal).', 'technical-site-auditor' );

					$findings['plugin_not_in_directory'][] = $nf_row;

					$this->record_verdict( $verdicts, $row, $slug, 'not_in_directory' );
				} else {
					$this->record_verdict( $verdicts, $row, $slug, 'unknown' );
				}

				$this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );
				continue;
			}

			// From here on: result 'ok' with directory data.
			$info = $api['data'];

			$row['last_updated'] = isset( $info['last_updated'] ) ? $info['last_updated'] : '';
			$row['tested']       = isset( $info['tested'] ) ? $info['tested'] : '';

			$is_abandoned = false;
			$is_untested  = false;
			$years_stale  = null;

			// Check 2: abandoned (last update older than 2 years).
			if ( ! empty( $info['last_updated'] ) ) {
				$last_updated_ts = strtotime( $info['last_updated'] );

				if ( $last_updated_ts && $last_updated_ts < ( time() - 2 * YEAR_IN_SECONDS ) ) {
					$is_abandoned                  = true;
					$years_stale                   = round( ( time() - $last_updated_ts ) / YEAR_IN_SECONDS, 1 );
					$abandoned_row                 = $row;
					$abandoned_row['years_stale']  = $years_stale;
					$findings['plugin_abandoned'][] = $abandoned_row;
				}
			}

			// Check 3: tested version 3+ WP major releases behind.
			if ( ! empty( $info['tested'] ) ) {
				$gap = $this->wp_major_gap( $wp_version, $info['tested'] );

				if ( null !== $gap && $gap >= 3 ) {
					$is_untested                     = true;
					$untested_row                 = $row;
					$untested_row['versions_behind'] = $gap;
					$untested_row['current_wp']      = $wp_version;
					$findings['plugin_untested_wp'][] = $untested_row;
				}
			}

			// Check 5: requirements conflict - judged on the INSTALLED version's
			// own headers. The directory's requires/requires_php describe the
			// newest release, which only matters for updating (see
			// check_update_overdue()).
			$has_conflict = $this->check_requirements_conflict( $row, $plugin_data, null, $wp_version, $findings );

			// One verdict per plugin, most severe wins. "abandoned" must
			// outrank the noisier states or a plugin that has been sitting on
			// a pending update for a year would never be seen crossing the
			// two-year line.
			if ( $is_abandoned ) {
				$verdict = 'abandoned';
			} elseif ( $has_conflict ) {
				$verdict = 'requirements';
			} elseif ( $has_update ) {
				$verdict = 'update_overdue';
			} elseif ( $is_untested ) {
				$verdict = 'untested';
			} else {
				$verdict = 'ok';
			}

			$this->record_verdict(
				$verdicts,
				$row,
				$slug,
				$verdict,
				array(
					'last_updated' => isset( $info['last_updated'] ) ? $info['last_updated'] : '',
					'years_stale'  => $years_stale,
				)
			);
		}

		// Known vulnerabilities (3.4). After the directory pass, with what is
		// left of the scan deadline; its own cache, request cap and time budget
		// live in WTSA_Vulnerability_Source.
		$vulnerable = $this->find_vulnerable_plugins( $all_plugins, $wporg_plugins, $previous_verdicts, $deadline );

		

		// Persist the verdicts and let the monitor decide whether anything
		// changed in a way that deserves an alert. Runs in free and premium -
		// only the email inside the monitor is premium.
		if ( class_exists( 'WTSA_Hygiene_Monitor' ) ) {
			WTSA_Hygiene_Monitor::record( $verdicts );
		}

		

		return array_merge(
			$this->build_issues( $findings, $deferred_plugins, count( $all_plugins ) ),
			$this->build_vulnerability_issues( $vulnerable )
		);
	}

	/**
	 * Installed plugins whose version has a known vulnerability.
	 *
	 * Public entry point for callers outside a scan (the Pro daily alert):
	 * gathers the same local data as run_checks() and applies the same rules.
	 *
	 * @param int $deadline Optional unix timestamp after which no lookup starts.
	 * @return array See find_vulnerable_plugins().
	 */
	public function get_vulnerable_plugins( $deadline = 0 ) {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$all_plugins = get_plugins();

		return $this->find_vulnerable_plugins(
			is_array( $all_plugins ) ? $all_plugins : array(),
			$this->get_wporg_plugin_map( get_site_transient( 'update_plugins' ) ),
			$this->get_previous_verdicts(),
			(int) $deadline
		);
	}

	/**
	 * Match every installed plugin (active and inactive) that WordPress.org
	 * serves against the vulnerability database.
	 *
	 * Which plugins are asked about - the identity rule of this checker:
	 *
	 * - in the update data with a WordPress.org identity: looked up under the
	 *   slug WordPress.org reported;
	 * - not in the update data: only under a slug the plugin's own headers
	 *   declare (wordpress.org plugin page) or that the directory confirmed at
	 *   an earlier evaluation, and then only when the database's name for
	 *   that slug resembles the installed plugin's name. This is the path for
	 *   plugins closed on WordPress.org, which is where unfixed
	 *   vulnerabilities live;
	 * - anything else (premium, custom, a self-hosted updater, no usable
	 *   update data at all) is never sent anywhere and never judged.
	 *
	 * False positives this excludes:
	 *
	 * - the patched version is installed: the installed version is compared
	 *   with each affected range, "1.2" equals "1.2.0", and the answer is
	 *   re-evaluated on every scan from the cached record, so an update
	 *   clears the issue at the next scan;
	 * - a premium plugin whose folder name collides with a WordPress.org
	 *   slug (members/, seo/): a bare folder name is never a lookup key;
	 * - a version that is not a version number ("", "trunk"): not judged;
	 * - the service did not answer, or the request/time budget ran out: no
	 *   finding, and the plugin is counted as not checked - never as safe.
	 *
	 * @param array      $all_plugins       get_plugins().
	 * @param array|null $wporg_plugins     get_wporg_plugin_map().
	 * @param array      $previous_verdicts get_previous_verdicts().
	 * @param int        $deadline          Unix timestamp, 0 for none.
	 * @return array array(
	 *               'enabled'     => bool, lookups switched on,
	 *               'plugins'     => plugin file => array( plugin, name, slug,
	 *                                version, status, closed, match ),
	 *               'checked'     => int, plugins the database answered for,
	 *               'not_checked' => int, eligible plugins without an answer,
	 *               ).
	 */
	private function find_vulnerable_plugins( $all_plugins, $wporg_plugins, $previous_verdicts, $deadline ) {
		$found = array(
			'enabled'     => false,
			'plugins'     => array(),
			'checked'     => 0,
			'not_checked' => 0,
		);

		if ( ! class_exists( 'WTSA_Vulnerability_Source' ) || ! WTSA_Vulnerability_Source::is_enabled() ) {
			return $found;
		}

		$found['enabled'] = true;

		// No usable update data: a private plugin cannot be told apart from a
		// directory plugin, so nothing is looked up.
		if ( ! is_array( $wporg_plugins ) || empty( $all_plugins ) ) {
			return $found;
		}

		// Active plugins first, so they get the lookups when the cap is hit.
		$ordered = array(
			'active'   => array(),
			'inactive' => array(),
		);

		foreach ( $all_plugins as $plugin_file => $plugin_data ) {
			$ordered[ is_plugin_active( $plugin_file ) ? 'active' : 'inactive' ][ $plugin_file ] = $plugin_data;
		}

		foreach ( $ordered as $status => $plugins ) {
			foreach ( $plugins as $plugin_file => $plugin_data ) {
				if ( defined( 'WTSA_PLUGIN_BASENAME' ) && WTSA_PLUGIN_BASENAME === $plugin_file ) {
					continue;
				}

				$version = isset( $plugin_data['Version'] ) ? (string) $plugin_data['Version'] : '';

				if ( '' === WTSA_Vulnerability_Source::normalize_version( $version ) || $this->has_foreign_update_uri( $plugin_file, $plugin_data ) ) {
					continue;
				}

				$confirmed = ! empty( $wporg_plugins[ $plugin_file ] );
				$slug      = $confirmed ? (string) $wporg_plugins[ $plugin_file ] : $this->get_declared_wporg_slug( $plugin_data );

				if ( '' === $slug ) {
					$slug = $this->get_verified_slug( $previous_verdicts, $plugin_file );
				}

				if ( '' === $slug ) {
					continue;
				}

				$result = WTSA_Vulnerability_Source::lookup( 'plugin', $slug, $deadline );

				if ( ! isset( $result['result'] ) || 'ok' !== $result['result'] ) {
					++$found['not_checked'];
					continue;
				}

				++$found['checked'];

				$name = isset( $plugin_data['Name'] ) && '' !== (string) $plugin_data['Name'] ? (string) $plugin_data['Name'] : $slug;

				// WordPress.org does not vouch for this slug right now: the
				// database must know it under a name like the installed one.
				if ( ! $confirmed && ( empty( $result['name'] ) || ! $this->plugin_names_match( $name, $result['name'] ) ) ) {
					continue;
				}

				$match = WTSA_Vulnerability_Source::match( $result, $version );

				if ( null === $match ) {
					continue;
				}

				$found['plugins'][ $plugin_file ] = array(
					'plugin'  => $plugin_file,
					'name'    => $name,
					'slug'    => $slug,
					'version' => $version,
					'status'  => $status,
					'closed'  => ! empty( $result['closed'] ),
					'match'   => $match,
				);
			}
		}

		return $found;
	}

	/**
	 * One plugin_vulnerable issue per affected plugin.
	 *
	 * @param array $vulnerable Result of find_vulnerable_plugins().
	 * @return array Issues.
	 */
	private function build_vulnerability_issues( $vulnerable ) {
		$issues = array();

		if ( empty( $vulnerable['plugins'] ) || ! is_array( $vulnerable['plugins'] ) ) {
			return $issues;
		}

		$not_checked = isset( $vulnerable['not_checked'] ) ? (int) $vulnerable['not_checked'] : 0;

		foreach ( $vulnerable['plugins'] as $row ) {
			$is_active = 'active' === $row['status'];
			$shared    = WTSA_Vulnerability_Source::issue_details( $row['match'] );
			$note      = $shared['note'];

			unset( $shared['note'] );

			$details = array(
				'dedupe_key'        => $row['slug'],
				'plugin'            => $row['name'],
				'installed_version' => $row['version'],
				'plugin_state'      => $is_active
					? __( 'active', 'technical-site-auditor' )
					: __( 'inactive', 'technical-site-auditor' ),
			) + $shared;

			if ( ! empty( $row['closed'] ) ) {
				$details['directory_status'] = __( 'Closed on WordPress.org: it will not receive an update from there', 'technical-site-auditor' );
			}

			if ( $not_checked > 0 ) {
				$note .= ' ' . sprintf(
					/* translators: %d: number of plugins not checked. */
					_n(
						'%d other plugin could not be checked for vulnerabilities this scan (request or time limit, or the service did not answer); it will be checked on the next scan.',
						'%d other plugins could not be checked for vulnerabilities this scan (request or time limit, or the service did not answer); they will be checked on the next scan.',
						$not_checked,
						'technical-site-auditor'
					),
					$not_checked
				);
			}

			$details['note']     = $note;
			$details['severity'] = WTSA_Vulnerability_Source::issue_severity( $row['match'], $is_active );

			$issues[] = $this->create_issue( 'plugin_vulnerable', home_url(), $details );
		}

		return array_values( array_filter( $issues ) );
	}

	/**
	 * Record this run's directory verdict for one plugin.
	 *
	 * @param array  $verdicts    Verdict accumulator (by reference).
	 * @param array  $row         Base detail row for the plugin.
	 * @param string $slug        Slug the plugin was evaluated under.
	 * @param string $verdict     One of the WTSA_Hygiene_Monitor verdicts.
	 * @param array  $extra       Optional extra fields (closed_date, last_updated, years_stale).
	 * @return void
	 */
	private function record_verdict( &$verdicts, $row, $slug, $verdict, $extra = array() ) {
		$entry = array(
			'verdict' => $verdict,
			'name'    => isset( $row['name'] ) ? $row['name'] : $row['plugin'],
			'slug'    => $slug,
			'version' => isset( $row['version'] ) ? $row['version'] : '',
			'status'  => isset( $row['status'] ) ? $row['status'] : '',
		);

		foreach ( array( 'closed_date', 'last_updated', 'years_stale' ) as $key ) {
			if ( isset( $extra[ $key ] ) && null !== $extra[ $key ] && '' !== $extra[ $key ] ) {
				$entry[ $key ] = $extra[ $key ];
			}
		}

		$verdicts[ $row['plugin'] ] = $entry;
	}

	/**
	 * Read the per-plugin verdicts stored by the previous evaluation.
	 *
	 * @return array Map of plugin file => stored entry (may be empty).
	 */
	private function get_previous_verdicts() {
		if ( ! class_exists( 'WTSA_Hygiene_Monitor' ) ) {
			return array();
		}

		$snapshot = WTSA_Hygiene_Monitor::get_snapshot();

		if ( ! is_array( $snapshot ) || empty( $snapshot['plugins'] ) || ! is_array( $snapshot['plugins'] ) ) {
			return array();
		}

		return $snapshot['plugins'];
	}

	/**
	 * The slug a plugin was last confirmed under in the WordPress.org directory.
	 *
	 * Returns a slug only when the stored verdict is one that can only have
	 * been produced by an actual directory answer (see
	 * WTSA_Hygiene_Monitor::DIRECTORY_VERDICTS). That makes the slug as
	 * trustworthy as the source it came from - the update data WordPress.org
	 * itself returned, or the plugin's own wordpress.org header - and never a
	 * bare folder name, so corroborating with it cannot resurrect the
	 * slug-collision problem this checker goes to such lengths to avoid.
	 *
	 * @param array  $previous    Stored verdict map from the previous evaluation.
	 * @param string $plugin_file Plugin basename.
	 * @return string Slug, or an empty string when there is no directory verdict.
	 */
	private function get_verified_slug( $previous, $plugin_file ) {
		if ( empty( $previous[ $plugin_file ] ) || ! is_array( $previous[ $plugin_file ] ) ) {
			return '';
		}

		$entry   = $previous[ $plugin_file ];
		$verdict = isset( $entry['verdict'] ) ? (string) $entry['verdict'] : '';

		$directory_verdicts = class_exists( 'WTSA_Hygiene_Monitor' )
			? WTSA_Hygiene_Monitor::DIRECTORY_VERDICTS
			: array( 'ok', 'closed', 'abandoned', 'untested', 'update_overdue', 'requirements' );

		if ( ! in_array( $verdict, $directory_verdicts, true ) ) {
			return '';
		}

		if ( empty( $entry['slug'] ) || ! is_string( $entry['slug'] ) ) {
			return '';
		}

		return sanitize_key( $entry['slug'] );
	}

	/**
	 * Run the checks manually (e.g. from a future AJAX button).
	 *
	 * Deliberately reuses the transient cache - it does NOT clear cached
	 * wp.org lookups, so repeated manual runs stay cheap and fast. Fresh
	 * data arrives naturally as the 24h/12h caches expire.
	 *
	 * @return array Array of issue objects, same shape as check().
	 */
	public static function run_manual_check() {
		$checker = new self();

		return $checker->run_checks();
	}

	/**
	 * Build one aggregated issue per finding category.
	 *
	 * @param array $findings         Findings keyed by issue type.
	 * @param int   $deferred_plugins Number of plugins skipped this scan (request cap).
	 * @param int   $total_plugins    Total installed plugins.
	 * @return array Issues.
	 */
	private function build_issues( $findings, $deferred_plugins, $total_plugins ) {
		$issues = array();

		foreach ( $findings as $issue_type => $rows ) {
			if ( empty( $rows ) ) {
				continue;
			}

			$details = array(
				'count'         => count( $rows ),
				'total_plugins' => $total_plugins,
				'plugins'       => $rows,
			);

			if ( $deferred_plugins > 0 ) {
				$details['unchecked_plugins'] = $deferred_plugins;
				$details['truncation_note']   = sprintf(
					/* translators: %d: number of plugins not yet checked. */
					_n(
						'%d plugin could not be checked against WordPress.org this scan (request or time limit); it will be checked on the next scan.',
						'%d plugins could not be checked against WordPress.org this scan (request or time limit); they will be checked on the next scan.',
						$deferred_plugins,
						'technical-site-auditor'
					),
					$deferred_plugins
				);
			}

			// A security closure is critical; closures for other or undisclosed
			// reasons stay at the definition's warning.
			if ( 'plugin_closed_on_wporg' === $issue_type ) {
				foreach ( $rows as $closed ) {
					if ( isset( $closed['reason'] ) && 'security-issue' === $closed['reason'] ) {
						$details['severity'] = 'critical';
						break;
					}
				}
			}

			// Pending updates that WordPress will install on its own (auto-
			// updates on for every listed plugin) are not overdue yet.
			if ( 'plugin_update_overdue' === $issue_type ) {
				$all_auto = true;
				foreach ( $rows as $pending ) {
					if ( empty( $pending['auto_update'] ) ) {
						$all_auto = false;
						break;
					}
				}

				if ( $all_auto ) {
					$details['severity'] = 'notice';
				}
			}

			$issues[] = $this->create_issue( $issue_type, home_url(), $details );
		}

		return $issues;
	}

	/**
	 * Check 4: is an update available for this plugin?
	 *
	 * Uses the update_plugins site transient. Mentions how long the update
	 * has been available when determinable from the directory's
	 * last_updated date (cached lookups only - this check never triggers
	 * an HTTP request by itself). Marks plugins whose automatic updates are
	 * on, and updates that cannot be installed because the new version needs
	 * a newer PHP or WordPress.
	 *
	 * @param string       $plugin_file Plugin basename.
	 * @param string       $slug        WordPress.org slug for this plugin.
	 * @param array        $row         Base detail row.
	 * @param object|false $update_data update_plugins transient.
	 * @param array        $findings    Findings accumulator (by reference).
	 * @return bool True if an update is pending for this plugin.
	 */
	private function check_update_overdue( $plugin_file, $slug, $row, $update_data, &$findings ) {
		if ( ! is_object( $update_data ) || empty( $update_data->response[ $plugin_file ] ) ) {
			return false;
		}

		$update = (object) $update_data->response[ $plugin_file ];

		$row['new_version'] = isset( $update->new_version ) ? (string) $update->new_version : '';

		// Try to say how old the installed version is: the directory's
		// last_updated is when the newest version was released, so the
		// installed (older) version predates it. Cached data only, under the
		// slug WordPress.org knows the plugin by.
		$cached = get_transient( self::TRANSIENT_PREFIX . md5( (string) $slug ) );

		if ( is_array( $cached ) && isset( $cached['result'] ) && 'ok' === $cached['result'] && ! empty( $cached['data']['last_updated'] ) ) {
			$released_ts = strtotime( $cached['data']['last_updated'] );

			if ( $released_ts && $released_ts < time() ) {
				$days = (int) floor( ( time() - $released_ts ) / DAY_IN_SECONDS );

				if ( $days > 0 ) {
					$row['update_available_for'] = sprintf(
						/* translators: %d: number of days. */
						_n(
							'at least %d day - your installed version is older than that',
							'at least %d days - your installed version is older than that',
							$days,
							'technical-site-auditor'
						),
						$days
					);
				}
			}
		}

		// The new version's requirements come with the update entry.
		global $wp_version;

		$blocked = array();

		if ( ! empty( $update->requires_php ) && version_compare( PHP_VERSION, (string) $update->requires_php, '<' ) ) {
			$blocked[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'the new version requires PHP %1$s, site runs PHP %2$s', 'technical-site-auditor' ),
				(string) $update->requires_php,
				PHP_VERSION
			);
		}

		if ( ! empty( $update->requires ) && version_compare( (string) $wp_version, (string) $update->requires, '<' ) ) {
			$blocked[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'the new version requires WordPress %1$s, site runs WordPress %2$s', 'technical-site-auditor' ),
				(string) $update->requires,
				(string) $wp_version
			);
		}

		if ( ! empty( $blocked ) ) {
			$row['update_blocked'] = $blocked;
		}

		// Automatic updates switched on for this plugin: WordPress will
		// install the update itself within about 12 hours.
		$auto_updates = (array) get_site_option( 'auto_update_plugins', array() );
		$auto_on      = in_array( $plugin_file, $auto_updates, true );

		if ( function_exists( 'wp_is_auto_update_enabled_for_type' ) && ! wp_is_auto_update_enabled_for_type( 'plugin' ) ) {
			$auto_on = false;
		}

		if ( $auto_on && empty( $blocked ) ) {
			$row['auto_update'] = true;
		}

		$findings['plugin_update_overdue'][] = $row;

		return true;
	}

	/**
	 * Check 5: declared PHP/WP requirements vs the running environment.
	 *
	 * Callers pass $info = null so the verdict is based on the installed
	 * version's own RequiresPHP / RequiresWP headers. Directory data describes
	 * the newest release and is used only for "update blocked" (Check 4).
	 *
	 * @param array      $row         Base detail row.
	 * @param array      $plugin_data Local plugin headers from get_plugins().
	 * @param array|null $info        Directory API data or null.
	 * @param string     $wp_version  Running WordPress version.
	 * @param array      $findings    Findings accumulator (by reference).
	 * @return bool True if the plugin's declared requirements are not met.
	 */
	private function check_requirements_conflict( $row, $plugin_data, $info, $wp_version, &$findings ) {
		$requires_php = '';
		$requires_wp  = '';

		if ( is_array( $info ) ) {
			$requires_php = isset( $info['requires_php'] ) ? (string) $info['requires_php'] : '';
			$requires_wp  = isset( $info['requires'] ) ? (string) $info['requires'] : '';
		}

		if ( '' === $requires_php && ! empty( $plugin_data['RequiresPHP'] ) ) {
			$requires_php = (string) $plugin_data['RequiresPHP'];
		}

		if ( '' === $requires_wp && ! empty( $plugin_data['RequiresWP'] ) ) {
			$requires_wp = (string) $plugin_data['RequiresWP'];
		}

		$conflicts = array();

		if ( '' !== $requires_php && version_compare( PHP_VERSION, $requires_php, '<' ) ) {
			$conflicts[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version. */
				__( 'requires PHP %1$s, site runs PHP %2$s', 'technical-site-auditor' ),
				$requires_php,
				PHP_VERSION
			);
		}

		if ( '' !== $requires_wp && version_compare( $wp_version, $requires_wp, '<' ) ) {
			$conflicts[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version. */
				__( 'requires WordPress %1$s, site runs WordPress %2$s', 'technical-site-auditor' ),
				$requires_wp,
				$wp_version
			);
		}

		if ( empty( $conflicts ) ) {
			return false;
		}

		$row['conflicts'] = $conflicts;

		$findings['plugin_requirements_conflict'][] = $row;

		return true;
	}

	/**
	 * Look up a plugin in the wp.org directory, with transient caching.
	 *
	 * Cached results (including negative ones) are reused; at most
	 * MAX_REQUESTS_PER_SCAN uncached HTTP requests are made per scan.
	 *
	 * Return shape: array(
	 *   'result' => 'ok'|'closed'|'not_found'|'error'|'deferred',
	 *   'data'   => array (subset of API fields, for 'ok'),
	 * )
	 *
	 * @param string $slug          Plugin directory slug.
	 * @param int    $uncached_used Uncached request counter (by reference).
	 * @return array Result array.
	 */
	private function get_plugin_info( $slug, &$uncached_used ) {
		$transient_key = self::TRANSIENT_PREFIX . md5( $slug );
		$cached        = get_transient( $transient_key );

		if ( is_array( $cached ) && isset( $cached['result'] ) ) {
			return $cached;
		}

		if ( $uncached_used >= self::MAX_REQUESTS_PER_SCAN ) {
			return array( 'result' => 'deferred' );
		}

		// Total time budget for this scan: once spent, remaining plugins are
		// deferred to the next scan instead of stalling the request.
		if ( $this->lookup_deadline > 0.0 && microtime( true ) >= $this->lookup_deadline ) {
			return array( 'result' => 'deferred' );
		}

		$uncached_used++;

		$url = 'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=' . rawurlencode( $slug )
			. '&request%5Bfields%5D%5Bsections%5D=0&request%5Bfields%5D%5Bdescription%5D=0';

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::REQUEST_TIMEOUT,
				'limit_response_size' => 256 * 1024,
			)
		);

		if ( is_wp_error( $response ) ) {
			// Transport failure (blocked outbound HTTP, DNS, timeout). Cache
			// for a long time: the next lookup would cost another full timeout.
			$result = array( 'result' => 'error' );
			set_transient( $transient_key, $result, self::CACHE_TTL_ERROR );

			return $result;
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		// Closed plugin: {"error":"closed", ..., "closed":true, "closed_date":...}.
		if ( is_array( $body ) && ( ( isset( $body['error'] ) && 'closed' === $body['error'] ) || ! empty( $body['closed'] ) ) ) {
			$result = array( 'result' => 'closed' );

			if ( ! empty( $body['name'] ) ) {
				$result['name'] = sanitize_text_field( (string) $body['name'] );
			}

			if ( ! empty( $body['closed_date'] ) ) {
				$result['closed_date'] = sanitize_text_field( (string) $body['closed_date'] );
			}

			// Closure reason, e.g. "reason":"security-issue",
			// "reason_text":"Security Issue" (verified against the live API).
			if ( ! empty( $body['reason'] ) && is_string( $body['reason'] ) ) {
				$result['reason'] = sanitize_key( $body['reason'] );
			}

			if ( ! empty( $body['reason_text'] ) && is_string( $body['reason_text'] ) ) {
				$result['reason_text'] = sanitize_text_field( $body['reason_text'] );
			}

			set_transient( $transient_key, $result, self::CACHE_TTL_NEGATIVE );

			return $result;
		}

		// Not in the directory: HTTP 404, or an explicit "not found" error body.
		// Any other error-coded body (rate limiting, maintenance, temporary API
		// failures) is an error, not a verdict about the plugin.
		if ( 404 === $code || ( is_array( $body ) && $this->is_not_found_error( $body ) ) ) {
			$result = array( 'result' => 'not_found' );
			set_transient( $transient_key, $result, self::CACHE_TTL_NEGATIVE );

			return $result;
		}

		if ( 200 !== $code || ! is_array( $body ) || isset( $body['error'] ) || empty( $body['slug'] ) ) {
			// API-side problem (429, 5xx, unexpected payload) - retry soon.
			$result = array( 'result' => 'error' );
			set_transient( $transient_key, $result, self::CACHE_TTL_API_ERROR );

			return $result;
		}

		// Success - keep only the fields we need.
		$result = array(
			'result' => 'ok',
			'data'   => array(
				'name'         => isset( $body['name'] ) ? sanitize_text_field( $body['name'] ) : '',
				'version'      => isset( $body['version'] ) ? sanitize_text_field( $body['version'] ) : '',
				'last_updated' => isset( $body['last_updated'] ) ? sanitize_text_field( $body['last_updated'] ) : '',
				'tested'       => isset( $body['tested'] ) ? sanitize_text_field( $body['tested'] ) : '',
				'requires'     => isset( $body['requires'] ) ? sanitize_text_field( (string) $body['requires'] ) : '',
				'requires_php' => isset( $body['requires_php'] ) ? sanitize_text_field( (string) $body['requires_php'] ) : '',
			),
		);

		set_transient( $transient_key, $result, self::CACHE_TTL_OK );

		return $result;
	}

	/**
	 * Derive the wp.org slug from a plugin basename.
	 *
	 * Standard plugins: the directory name. Single-file plugins: the file
	 * basename without the .php extension.
	 *
	 * @param string $plugin_file Plugin basename (e.g. "akismet/akismet.php").
	 * @return string Slug.
	 */
	private function get_wporg_slug( $plugin_file ) {
		if ( false !== strpos( $plugin_file, '/' ) ) {
			return dirname( $plugin_file );
		}

		return basename( $plugin_file, '.php' );
	}

	/**
	 * Whether an API error body means "this slug is not in the directory".
	 *
	 * The info endpoint answers a missing slug with an error body such as
	 * {"error":"Plugin not found."}. Rate limiting, maintenance and other
	 * temporary failures also produce error bodies, and those must never be
	 * turned into a "not in the directory" verdict.
	 *
	 * @param array $body Decoded response body.
	 * @return bool True if the body says the plugin does not exist.
	 */
	private function is_not_found_error( $body ) {
		if ( ! isset( $body['error'] ) || ! is_string( $body['error'] ) ) {
			return false;
		}

		if ( isset( $body['error_code'] ) && is_string( $body['error_code'] ) ) {
			return false !== stripos( $body['error_code'], 'not_found' );
		}

		return false !== stripos( $body['error'], 'not found' );
	}

	/**
	 * Build a map of plugin_file => wp.org slug for plugins that WordPress.org
	 * actually serves on this install.
	 *
	 * Source is the update_plugins site transient: WordPress sends the full
	 * plugin list to api.wordpress.org and the answer lists every recognised
	 * plugin under `response` (update available) or `no_update`. Entries
	 * injected by third-party updaters (Update URI / site_transient filters)
	 * are excluded by requiring a WordPress.org identity on the entry.
	 *
	 * A plugin absent from the map is not on WordPress.org for this install,
	 * so no directory lookup is performed for it - which is what stops a
	 * folder name colliding with a wp.org slug (members/, seo/, analytics/)
	 * from being reported as "closed on WordPress.org".
	 *
	 * @param object|false $update_data The update_plugins site transient.
	 * @return array|null Map of plugin file => slug, or null if unusable.
	 */
	private function get_wporg_plugin_map( $update_data ) {
		if ( ! is_object( $update_data ) ) {
			return null;
		}

		$lists = array();

		if ( isset( $update_data->no_update ) && is_array( $update_data->no_update ) ) {
			$lists[] = $update_data->no_update;
		}

		if ( isset( $update_data->response ) && is_array( $update_data->response ) ) {
			$lists[] = $update_data->response;
		}

		if ( empty( $lists ) ) {
			return null;
		}

		$map         = array();
		$entry_count = 0;

		foreach ( $lists as $list ) {
			foreach ( $list as $plugin_file => $entry ) {
				++$entry_count;

				if ( ! $this->is_wporg_update_entry( $entry ) ) {
					continue;
				}

				$slug = '';

				if ( is_object( $entry ) && ! empty( $entry->slug ) ) {
					$slug = (string) $entry->slug;
				} elseif ( is_array( $entry ) && ! empty( $entry['slug'] ) ) {
					$slug = (string) $entry['slug'];
				}

				$map[ $plugin_file ] = sanitize_key( $slug );
			}
		}

		// An update check that produced no entries at all (never run, or the
		// request failed) tells us nothing - do not treat every plugin as
		// missing from the directory.
		if ( 0 === $entry_count ) {
			return null;
		}

		return $map;
	}

	/**
	 * Whether an update_plugins entry was served by WordPress.org.
	 *
	 * WordPress.org entries carry an id of "w.org/plugins/{slug}" and link to
	 * wordpress.org / downloads.wordpress.org. Entries added by self-hosted
	 * updaters use their own host and are rejected here.
	 *
	 * @param object|array $entry Update entry.
	 * @return bool True if the entry comes from WordPress.org.
	 */
	private function is_wporg_update_entry( $entry ) {
		$entry = (array) $entry;

		if ( ! empty( $entry['id'] ) && is_string( $entry['id'] ) && 0 === strpos( $entry['id'], 'w.org/' ) ) {
			return true;
		}

		foreach ( array( 'url', 'package' ) as $field ) {
			if ( empty( $entry[ $field ] ) || ! is_string( $entry[ $field ] ) ) {
				continue;
			}

			if ( $this->is_wporg_host( wp_parse_url( $entry[ $field ], PHP_URL_HOST ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a hostname belongs to WordPress.org.
	 *
	 * @param string|null $host Hostname.
	 * @return bool True for wordpress.org / w.org and their subdomains.
	 */
	private function is_wporg_host( $host ) {
		if ( empty( $host ) || ! is_string( $host ) ) {
			return false;
		}

		$host = strtolower( ltrim( $host, '.' ) );

		foreach ( array( 'wordpress.org', 'w.org' ) as $wporg ) {
			if ( $host === $wporg || substr( $host, -( strlen( $wporg ) + 1 ) ) === '.' . $wporg ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the plugin declares an Update URI pointing at a host other than
	 * WordPress.org (self-hosted updater).
	 *
	 * Directory-hosted plugins are documented to use
	 * https://wordpress.org/plugins/{slug}/ (or w.org/plugins/{slug}) as their
	 * Update URI, so those must still be looked up - only foreign hosts and
	 * the explicit "false" opt-out skip the directory checks.
	 *
	 * @param string $plugin_file Plugin basename.
	 * @param array  $plugin_data Headers from get_plugins().
	 * @return bool True if the plugin updates from somewhere other than wp.org.
	 */
	private function has_foreign_update_uri( $plugin_file, $plugin_data ) {
		$uri = null;

		if ( isset( $plugin_data['UpdateURI'] ) ) {
			$uri = trim( (string) $plugin_data['UpdateURI'] );
		} elseif ( function_exists( 'get_plugin_data' ) ) {
			// Fallback for environments where get_plugins() lacks the header
			// (WP < 5.8): read it via get_plugin_data().
			$full_path = WP_PLUGIN_DIR . '/' . $plugin_file;

			if ( file_exists( $full_path ) ) {
				$data = get_plugin_data( $full_path, false, false );

				if ( isset( $data['UpdateURI'] ) ) {
					$uri = trim( (string) $data['UpdateURI'] );
				}
			}
		}

		if ( empty( $uri ) ) {
			return false;
		}

		// "false" is the documented way to opt out of all update checks.
		if ( 'false' === strtolower( $uri ) ) {
			return true;
		}

		$host = wp_parse_url( $uri, PHP_URL_HOST );

		if ( empty( $host ) ) {
			// Hostless values such as "w.org/plugins/my-plugin" are wp.org.
			return ! preg_match( '#^(?:https?://)?(?:w\.org|wordpress\.org)/#i', $uri );
		}

		return ! $this->is_wporg_host( $host );
	}

	/**
	 * Read the wp.org slug a plugin declares about itself in its headers.
	 *
	 * Only an Update URI or Plugin URI pointing at a wordpress.org plugin page
	 * counts, e.g. "https://wordpress.org/plugins/my-plugin/". This is the one
	 * signal that survives a closure (a closed plugin drops out of the update
	 * data), and because the plugin itself authored the header it cannot be
	 * produced by an accidental folder-name collision.
	 *
	 * @param array $plugin_data Headers from get_plugins().
	 * @return string Slug, or an empty string when nothing is declared.
	 */
	private function get_declared_wporg_slug( $plugin_data ) {
		foreach ( array( 'UpdateURI', 'PluginURI' ) as $header ) {
			if ( empty( $plugin_data[ $header ] ) || ! is_string( $plugin_data[ $header ] ) ) {
				continue;
			}

			$uri = trim( $plugin_data[ $header ] );

			if ( preg_match( '#^(?:https?://)?(?:www\.)?(?:wordpress\.org|w\.org)/plugins/([a-z0-9][a-z0-9-]*)#i', $uri, $matches ) ) {
				return sanitize_key( $matches[1] );
			}
		}

		return '';
	}

	/**
	 * Loose comparison of an installed plugin's name with a directory name.
	 *
	 * Used only as a second guard before reporting a plugin as closed on
	 * WordPress.org, so it errs towards "matching" (a mismatch suppresses the
	 * finding).
	 *
	 * @param string $local  Name from the plugin header.
	 * @param string $remote Name reported by the directory.
	 * @return bool True if the two names plausibly describe the same plugin.
	 */
	private function plugin_names_match( $local, $remote ) {
		$normalize = static function ( $value ) {
			$value = wp_strip_all_tags( (string) $value );
			$value = strtolower( $value );

			return preg_replace( '/[^a-z0-9]+/', '', $value );
		};

		$a = $normalize( $local );
		$b = $normalize( $remote );

		if ( '' === $a || '' === $b ) {
			return true;
		}

		if ( $a === $b || false !== strpos( $a, $b ) || false !== strpos( $b, $a ) ) {
			return true;
		}

		$percent = 0.0;
		similar_text( $a, $b, $percent );

		return $percent >= 70.0;
	}

	/**
	 * Whether a plugin is a known premium/external plugin (or one of ours)
	 * that is legitimately absent from the wp.org directory.
	 *
	 * @param string $slug        Derived slug.
	 * @param string $plugin_file Plugin basename.
	 * @return bool True if known external.
	 */
	private function is_known_external( $slug, $plugin_file ) {
		$known = array(
			// Our own plugins.
			'technical-site-auditor-pro',
			// Well-known premium plugins commonly installed.
			'advanced-custom-fields-pro',
			'elementor-pro',
			'wp-rocket',
			'gravityforms',
			'perfmatters',
			'searchwp',
			'wp-all-import-pro',
			'wp-all-export-pro',
			'seo-by-rank-math-pro',
			'wordpress-seo-premium',
			'js_composer',
			'revslider',
			'admin-columns-pro',
			'sitepress-multilingual-cms',
			'oxygen',
			'bricks',
		);

		/**
		 * Filter the list of slugs that should never be reported as
		 * "not in the wp.org directory".
		 *
		 * @param array  $known       Known external slugs.
		 * @param string $slug        Slug being evaluated.
		 * @param string $plugin_file Plugin basename.
		 */
		$known = apply_filters( 'wtsa_hygiene_known_external', $known, $slug, $plugin_file );

		return in_array( $slug, (array) $known, true );
	}

	/**
	 * Compute the WP major-release gap between the running version and a
	 * plugin's "tested up to" version.
	 *
	 * WordPress majors are the X.Y steps, so the gap is computed as:
	 * (current_major * 10 + current_minor) - (tested_major * 10 + tested_minor).
	 * Example: tested 6.5 on WP 7.0 -> (70 - 65) = 5 majors behind.
	 *
	 * @param string $current WP version the site runs (e.g. "6.8.2").
	 * @param string $tested  Plugin's tested-up-to version (e.g. "6.4").
	 * @return int|null Gap in major releases, or null if unparseable.
	 */
	private function wp_major_gap( $current, $tested ) {
		if ( ! preg_match( '/^(\d+)\.(\d+)/', (string) $current, $cur ) ) {
			return null;
		}

		if ( ! preg_match( '/^(\d+)\.(\d+)/', (string) $tested, $tst ) ) {
			return null;
		}

		$current_score = (int) $cur[1] * 10 + (int) $cur[2];
		$tested_score  = (int) $tst[1] * 10 + (int) $tst[2];

		return $current_score - $tested_score;
	}
}
