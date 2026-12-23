<?php
/**
 * Plugin hygiene status monitor.
 *
 * =============================================================================
 * WHAT THIS IS FOR
 * =============================================================================
 *
 * WTSA_Checker_Plugin_Hygiene answers "what is the state of your plugins right
 * now" and runs in every scan, free and premium. That is a snapshot, and a
 * snapshot cannot tell you the one thing that actually needs a decision today:
 * that something CHANGED. "The plugin you have been running for three years was
 * closed on WordPress.org yesterday" is a different message from "this plugin
 * is closed", and it is the premium half of the feature.
 *
 * This class keeps a compact per-plugin verdict snapshot between evaluations,
 * diffs the new evaluation against it, and turns the transitions that matter
 * into a single throttled email.
 *
 * =============================================================================
 * WHAT A VERDICT MEANS
 * =============================================================================
 *
 * A verdict is a statement about the WordPress.org plugin directory, and it is
 * only recorded when the directory was actually consulted for that plugin in
 * that run. Everything else - a self-hosted updater, an unusable update_plugins
 * transient, a deferred lookup (request/time budget), a transport error, a
 * suppressed slug collision - is reported as 'unknown', which never overwrites
 * an earlier verdict and never produces a transition. The alternative (guessing
 * 'ok' when we simply did not look) would email people about closures and
 * recoveries that never happened.
 *
 * Verdict vocabulary, most severe first:
 *
 *   closed ............. the directory answered "closed"
 *   abandoned .......... directory data, last release older than 2 years
 *   requirements ....... directory data, declared PHP/WP requirement not met
 *   update_overdue ..... directory data, an update is pending
 *   untested ........... directory data, tested-up-to 3+ WP majors behind
 *   ok ................. directory data, nothing wrong
 *   not_in_directory ... WordPress.org does not list this plugin
 *   unknown ............ no directory answer this run (see above)
 *
 * =============================================================================
 * WHAT IS WORTH AN EMAIL
 * =============================================================================
 *
 * Three transitions, and only when the plugin already had a known verdict in
 * the previous snapshot:
 *
 *   -> closed ............ a plugin you run was closed on WordPress.org
 *   -> not_in_directory .. it vanished from the directory entirely
 *   -> abandoned ......... it crossed the two-year line
 *
 * Deliberately NOT emailed:
 *
 *   - a plugin that was already in a bad state when it was installed. There is
 *     no "before" to compare against, so it is a scan finding, not news.
 *   - version bumps and update_overdue churn. Every plugin does that weekly.
 *   - improvements (closed -> ok, abandoned -> ok). Recorded in the snapshot,
 *     never mailed.
 *
 * =============================================================================
 * VULNERABILITY ALERTS (3.4, premium)
 * =============================================================================
 *
 * The plugin_vulnerable check (free) finds installed plugins whose version has
 * a known vulnerability. The premium half is the e-mail when a NEW one turns
 * up: a vulnerability record (uuid) that has not been alerted for before. It
 * travels through the same queue, the same 24-hour throttle and the same
 * recipient as the status changes, as one more entry type ('vulnerable'), so
 * a closure and a vulnerability found on the same day are one e-mail. It has
 * its own switch (schedule['notify_vulnerabilities']) and is evaluated after
 * every scan and once a day from the wtsa_cleanup_logs cron event, so a site
 * that never scans still hears about it.
 *
 * @package WTSA
 * @since 3.3.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Hygiene_Monitor class.
 *
 * Persists plugin hygiene verdicts between evaluations and alerts on the
 * status changes that need a decision (premium).
 */
class WTSA_Hygiene_Monitor {

	/**
	 * Option holding the last per-plugin verdict snapshot.
	 *
	 * Non-autoloaded: it is only read during a hygiene evaluation, never on a
	 * normal page load.
	 *
	 * @var string
	 */
	const SNAPSHOT_OPTION = 'wtsa_hygiene_snapshot';

	/**
	 * Option holding alert bookkeeping: last send time and queued transitions.
	 *
	 * Non-autoloaded, same reason.
	 *
	 * @var string
	 */
	const ALERT_STATE_OPTION = 'wtsa_hygiene_alert_state';

	/**
	 * Snapshot format version, so a later format change can be detected
	 * instead of being misread as a pile of transitions.
	 *
	 * @var int
	 */
	const SNAPSHOT_VERSION = 1;

	/**
	 * Minimum time between two alert emails, regardless of how many scans run.
	 *
	 * Transitions found while throttled are queued and included in the next
	 * email, so throttling delays an alert - it never drops one.
	 *
	 * @var int
	 */
	const ALERT_INTERVAL = DAY_IN_SECONDS;

	/**
	 * How many times a write of the alert state is retried after losing a
	 * race with a concurrent evaluation.
	 *
	 * Each attempt re-reads the state, so a retry is a fresh decision rather
	 * than a repeat of a stale one. Two overlapping scans need one retry at
	 * most; the rest of the budget is there so the loop cannot become the
	 * thing that drops a transition.
	 *
	 * @var int
	 */
	const STATE_WRITE_ATTEMPTS = 5;

	/**
	 * Maximum number of "vanished from the directory" transitions accepted in
	 * a single run.
	 *
	 * One plugin dropping out of the update data is news. Ten at once is not
	 * ten closures - it is an update-blocking plugin, a filtered
	 * the update-plugins transient, or a host that firewalls api.wordpress.org
	 * in a new way. Those are environment changes and must not be mailed as
	 * plugin closures. Over the cap the removals are recorded in the snapshot
	 * and dropped from the alert.
	 *
	 * @var int
	 */
	const MAX_REMOVED_PER_RUN = 3;

	/**
	 * Verdicts that mean "WordPress.org listed this plugin at the time".
	 *
	 * Used to decide whether a move to not_in_directory is a disappearance
	 * (it was listed before) or just the steady state of a premium plugin.
	 *
	 * @var string[]
	 */
	const DIRECTORY_VERDICTS = array( 'ok', 'closed', 'abandoned', 'untested', 'update_overdue', 'requirements' );

	/**
	 * Record a hygiene evaluation and act on what changed.
	 *
	 * Called at the end of every hygiene evaluation - free and premium. The
	 * snapshot itself is free (it costs one option write and is what makes any
	 * later change detectable at all); only the email is premium.
	 *
	 * @param array $verdicts Map of plugin file => array( verdict, name, slug,
	 *                        version, last_updated, closed_date, years_stale ).
	 * @return array The qualifying transitions found (may be empty).
	 */
	public static function record( $verdicts ) {
		if ( ! is_array( $verdicts ) || empty( $verdicts ) ) {
			return array();
		}

		$stored = get_option( self::SNAPSHOT_OPTION, array() );

		$old = ( is_array( $stored ) && isset( $stored['plugins'] ) && is_array( $stored['plugins'] ) )
			? $stored['plugins']
			: array();

		// A snapshot written by a different format is not comparable. Rebuild
		// it and treat this run as "first knowledge" for every plugin.
		if ( is_array( $stored ) && isset( $stored['version'] ) && self::SNAPSHOT_VERSION !== (int) $stored['version'] ) {
			$old = array();
		}

		$now = time();
		$new = self::merge_snapshot( $old, $verdicts, $now );

		$transitions = self::diff_snapshots( $old, $new );

		update_option(
			self::SNAPSHOT_OPTION,
			array(
				'version' => self::SNAPSHOT_VERSION,
				'updated' => $now,
				'plugins' => $new,
			),
			false
		);

		/**
		 * Fires after a plugin hygiene snapshot has been written.
		 *
		 * @since 3.3.0
		 *
		 * @param array $transitions Qualifying status transitions.
		 * @param array $new         The snapshot that was just stored.
		 * @param array $old         The snapshot it replaced.
		 */
		do_action( 'wtsa_hygiene_snapshot_recorded', $transitions, $new, $old );

		

		return $transitions;
	}

	/**
	 * Build the new snapshot from the previous one plus this run's verdicts.
	 *
	 * Pure function - no WordPress calls, no side effects - so the diff
	 * behaviour can be exercised directly.
	 *
	 * A verdict of 'unknown' means "the directory was not consulted for this
	 * plugin in this run". It never overwrites a stored verdict; the entry is
	 * carried forward and marked stale, so a deferred lookup or a temporarily
	 * empty update_plugins transient cannot manufacture a transition.
	 *
	 * @param array $old      Previous plugin map (plugin file => entry).
	 * @param array $verdicts This run's verdicts (plugin file => data).
	 * @param int   $now      Current unix timestamp.
	 * @return array New plugin map.
	 */
	public static function merge_snapshot( $old, $verdicts, $now ) {
		$old = is_array( $old ) ? $old : array();
		$new = array();

		foreach ( $verdicts as $file => $data ) {
			$data     = is_array( $data ) ? $data : array();
			$previous = ( isset( $old[ $file ] ) && is_array( $old[ $file ] ) ) ? $old[ $file ] : array();

			$verdict = isset( $data['verdict'] ) ? (string) $data['verdict'] : 'unknown';

			$entry = array(
				'verdict'      => $verdict,
				'name'         => isset( $data['name'] ) ? (string) $data['name'] : (string) $file,
				'slug'         => isset( $data['slug'] ) ? (string) $data['slug'] : '',
				'version'      => isset( $data['version'] ) ? (string) $data['version'] : '',
				'status'       => isset( $data['status'] ) ? (string) $data['status'] : '',
				'last_updated' => isset( $data['last_updated'] ) ? (string) $data['last_updated'] : '',
				'first_seen'   => isset( $previous['first_seen'] ) ? (int) $previous['first_seen'] : (int) $now,
				'checked'      => (int) $now,
			);

			if ( ! empty( $data['closed_date'] ) ) {
				$entry['closed_date'] = (string) $data['closed_date'];
			}

			if ( isset( $data['years_stale'] ) && '' !== $data['years_stale'] ) {
				$entry['years_stale'] = (float) $data['years_stale'];
			}

			if ( 'unknown' === $verdict && ! empty( $previous ) ) {
				// Carry the last known directory answer forward untouched; only
				// the local facts (name, installed version, active state) are
				// refreshed, and the entry is flagged as not re-verified.
				$entry['verdict']      = isset( $previous['verdict'] ) ? (string) $previous['verdict'] : 'unknown';
				$entry['last_updated'] = isset( $previous['last_updated'] ) ? (string) $previous['last_updated'] : '';
				$entry['stale']        = 1;

				// The slug belongs to the directory answer, not to this run: a
				// run that could not consult the directory usually only has the
				// folder name to offer, and overwriting a confirmed slug with it
				// would degrade the one identifier a later run can safely look
				// the plugin up by.
				if ( ! empty( $previous['slug'] ) ) {
					$entry['slug'] = (string) $previous['slug'];
				}

				unset( $entry['closed_date'], $entry['years_stale'] );

				if ( isset( $previous['closed_date'] ) ) {
					$entry['closed_date'] = (string) $previous['closed_date'];
				}

				if ( isset( $previous['years_stale'] ) ) {
					$entry['years_stale'] = (float) $previous['years_stale'];
				}
			}

			$new[ $file ] = $entry;
		}

		return $new;
	}

	/**
	 * Diff two plugin maps and return the transitions worth an email.
	 *
	 * Pure function - no WordPress calls, no side effects.
	 *
	 * @param array $old Previous plugin map.
	 * @param array $new New plugin map.
	 * @return array List of transitions, most severe first.
	 */
	public static function diff_snapshots( $old, $new ) {
		$transitions = array();

		if ( ! is_array( $old ) || ! is_array( $new ) || empty( $old ) ) {
			return $transitions;
		}

		foreach ( $new as $file => $entry ) {
			if ( ! isset( $old[ $file ] ) || ! is_array( $old[ $file ] ) ) {
				// Newly installed. Whatever state it arrived in is a scan
				// finding, not a change - the user chose to install it today.
				continue;
			}

			$before = isset( $old[ $file ]['verdict'] ) ? (string) $old[ $file ]['verdict'] : 'unknown';
			$after  = isset( $entry['verdict'] ) ? (string) $entry['verdict'] : 'unknown';

			// No prior knowledge, or no answer now: nothing can be claimed.
			if ( 'unknown' === $before || 'unknown' === $after || $before === $after ) {
				continue;
			}

			$type = '';

			if ( 'closed' === $after ) {
				$type = 'closed';
			} elseif ( 'not_in_directory' === $after && in_array( $before, self::DIRECTORY_VERDICTS, true ) ) {
				$type = 'removed';
			} elseif ( 'abandoned' === $after ) {
				$type = 'abandoned';
			}

			// Everything else is churn (version bumps, update_overdue coming
			// and going) or an improvement. Recorded, never mailed.
			if ( '' === $type ) {
				continue;
			}

			$transition = array(
				'plugin'       => (string) $file,
				'name'         => isset( $entry['name'] ) ? (string) $entry['name'] : (string) $file,
				'slug'         => isset( $entry['slug'] ) ? (string) $entry['slug'] : '',
				'version'      => isset( $entry['version'] ) ? (string) $entry['version'] : '',
				'status'       => isset( $entry['status'] ) ? (string) $entry['status'] : '',
				'type'         => $type,
				'from'         => $before,
				'to'           => $after,
				'last_updated' => isset( $entry['last_updated'] ) ? (string) $entry['last_updated'] : '',
			);

			if ( isset( $entry['closed_date'] ) ) {
				$transition['closed_date'] = (string) $entry['closed_date'];
			}

			if ( isset( $entry['years_stale'] ) ) {
				$transition['years_stale'] = (float) $entry['years_stale'];
			}

			$transitions[] = $transition;
		}

		$transitions = self::guard_mass_removal( $transitions );

		$rank = self::severity_rank();

		usort(
			$transitions,
			static function ( $a, $b ) use ( $rank ) {
				$a_rank = isset( $rank[ $a['type'] ] ) ? $rank[ $a['type'] ] : 99;
				$b_rank = isset( $rank[ $b['type'] ] ) ? $rank[ $b['type'] ] : 99;

				if ( $a_rank !== $b_rank ) {
					return $a_rank < $b_rank ? -1 : 1;
				}

				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $transitions;
	}

	/**
	 * Transition severity ranking (lower is more urgent).
	 *
	 * A plugin that vanished from the directory is, from the site owner's
	 * point of view, the same event as a closure - WordPress.org stopped
	 * serving it - so it ranks above the slow-burn "abandoned".
	 *
	 * @return array<string,int> Transition type => rank.
	 */
	public static function severity_rank() {
		return array(
			// A known vulnerability in the installed version (3.4) is the
			// one entry that can be acted on today, so it leads.
			'vulnerable' => 0,
			'closed'     => 1,
			'removed'    => 2,
			'abandoned'  => 3,
		);
	}

	/**
	 * Drop "vanished from the directory" transitions when there are too many
	 * of them to be credible as individual plugin events.
	 *
	 * @param array $transitions Transitions.
	 * @return array Filtered transitions.
	 */
	private static function guard_mass_removal( $transitions ) {
		$removed = 0;

		foreach ( $transitions as $transition ) {
			if ( 'removed' === $transition['type'] ) {
				++$removed;
			}
		}

		if ( $removed <= self::MAX_REMOVED_PER_RUN ) {
			return $transitions;
		}

		$kept = array();

		foreach ( $transitions as $transition ) {
			if ( 'removed' !== $transition['type'] ) {
				$kept[] = $transition;
			}
		}

		return $kept;
	}

	/**
	 * Read the stored snapshot.
	 *
	 * @return array Snapshot array (may be empty).
	 */
	public static function get_snapshot() {
		$stored = get_option( self::SNAPSHOT_OPTION, array() );

		return is_array( $stored ) ? $stored : array();
	}

	
}


