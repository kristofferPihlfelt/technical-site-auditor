<?php
/**
 * Health score.
 *
 * A single 0-100 number for the Overview page, computed from the issues of
 * one scan. The Pro regression monitoring adds
 * the trend on top of it and may refine the weights.
 *
 * Model (documented so the number can be explained to a user):
 *
 * - Only issues the scan still detects count: open, and "fix active, still
 *   detected". Ignored and resolved issues do not.
 * - Every distinct issue TYPE costs points by severity: critical 12,
 *   warning 4, notice 1. A check that fails on many pages is worse than one
 *   that fails on one page, but not linearly - the cost is multiplied by
 *   1 + log10(affected pages) / 2, capped at 2 (reached at 100 pages).
 * - The costs are added up to a penalty P, and the score follows a curve of
 *   diminishing returns instead of a straight subtraction:
 *
 *       score = round( 100 * exp( -P / K ) ),  K = 120 / ln 2 (about 173)
 *
 *   K is chosen so that 10 critical checks on one page each (P = 120) give
 *   50. One critical check costs about 7 points on a clean site; on a site
 *   that already has many problems each further one costs less, so the
 *   number keeps moving (and fixing something always shows) instead of
 *   sitting at 0 once the penalty passes 100. A linear "100 - P" floored at
 *   0 with about 30 failing checks of mixed severity.
 *
 *   Examples (one page each): 1 notice 99, 1 warning 98, 1 critical 93,
 *   5 criticals 71, 10 criticals 50, 20 criticals 25.
 *
 * @package WTSA
 * @since   3.3.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WTSA_Health_Score' ) ) {

	/**
	 * WTSA_Health_Score class.
	 */
	class WTSA_Health_Score {

		/**
		 * Curve constant K (see the model above).
		 *
		 * @return float
		 */
		public static function curve_constant() {
			/**
			 * Filter the curve constant K of score = 100 * exp( -penalty / K ).
			 *
			 * @since 3.3.0
			 *
			 * @param float $k Penalty at which the score falls to 100/e (about 37).
			 */
			$k = (float) apply_filters( 'wtsa_health_score_curve', 120.0 / log( 2.0 ) );

			return $k > 0 ? $k : 120.0 / log( 2.0 );
		}

		/**
		 * Points one failing check costs, by severity.
		 *
		 * @return array<string,float>
		 */
		public static function weights() {
			/**
			 * Filter the health score weights.
			 *
			 * @since 3.3.0
			 *
			 * @param array $weights severity => points per failing check.
			 */
			return (array) apply_filters(
				'wtsa_health_score_weights',
				array(
					'critical' => 12.0,
					'warning'  => 4.0,
					'notice'   => 1.0,
				)
			);
		}

		/**
		 * Compute the score for a scan.
		 *
		 * @param int $scan_id Scan ID.
		 * @return array|null {
		 *     @type int    $score Score 0-100.
		 *     @type string $grade good|fair|poor|bad.
		 *     @type string $label Translated grade label.
		 *     @type array  $cost    severity => penalty points.
		 *     @type int    $penalty Total penalty P.
		 *     @type int    $types   Failing checks counted.
		 * } Null when the scan has no data.
		 */
		public static function compute( $scan_id ) {
			global $wpdb;

			$scan_id = (int) $scan_id;

			if ( $scan_id <= 0 ) {
				return null;
			}

			static $cache = array();

			if ( isset( $cache[ $scan_id ] ) ) {
				return $cache[ $scan_id ];
			}

			$table = $wpdb->prefix . 'wtsa_issues';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT issue_type, MAX(CASE severity WHEN 'critical' THEN 3 WHEN 'warning' THEN 2 ELSE 1 END) AS sev, COUNT(DISTINCT url_hash) AS pages
					FROM {$table}
					WHERE scan_id = %d AND is_fixed = 0 AND ignored = 0
					GROUP BY issue_type",
					$scan_id
				),
				ARRAY_A
			);

			$weights = self::weights();
			$map     = array( 3 => 'critical', 2 => 'warning', 1 => 'notice' );
			$cost    = array( 'critical' => 0.0, 'warning' => 0.0, 'notice' => 0.0 );

			foreach ( (array) $rows as $row ) {
				$severity = $map[ (int) $row['sev'] ];
				$pages    = max( 1, (int) $row['pages'] );
				$factor   = min( 2.0, 1.0 + log10( $pages ) / 2.0 );

				$cost[ $severity ] += ( isset( $weights[ $severity ] ) ? (float) $weights[ $severity ] : 1.0 ) * $factor;
			}

			$penalty = array_sum( $cost );
			$score   = (int) max( 0, min( 100, round( 100 * exp( -$penalty / self::curve_constant() ) ) ) );

			/**
			 * Filter the computed health score.
			 *
			 * @since 3.3.0
			 *
			 * @param int   $score   Score 0-100.
			 * @param int   $scan_id Scan ID.
			 * @param array $cost    severity => penalty points.
			 */
			$score = (int) max( 0, min( 100, (int) apply_filters( 'wtsa_health_score', $score, $scan_id, $cost ) ) );

			$cache[ $scan_id ] = array(
				'score' => $score,
				'grade' => self::grade( $score ),
				'label' => self::label( $score ),
				'cost'    => array_map( 'round', $cost ),
				'penalty' => (int) round( $penalty ),
				'types'   => count( (array) $rows ),
			);

			return $cache[ $scan_id ];
		}

		/**
		 * Grade slug for a score.
		 *
		 * @param int $score Score.
		 * @return string good|fair|poor|bad
		 */
		public static function grade( $score ) {
			if ( $score >= 90 ) {
				return 'good';
			}

			if ( $score >= 70 ) {
				return 'fair';
			}

			return $score >= 50 ? 'poor' : 'bad';
		}

		/**
		 * Translated label for a score.
		 *
		 * @param int $score Score.
		 * @return string
		 */
		public static function label( $score ) {
			$labels = array(
				'good' => __( 'Good', 'technical-site-auditor' ),
				'fair' => __( 'Fair', 'technical-site-auditor' ),
				'poor' => __( 'Needs work', 'technical-site-auditor' ),
				'bad'  => __( 'Poor', 'technical-site-auditor' ),
			);

			return $labels[ self::grade( $score ) ];
		}
	}
}

if ( ! function_exists( 'wtsa_health_score' ) ) {
	/**
	 * Health score (0-100) of a scan, or null when there is no data.
	 *
	 * See WTSA_Health_Score for the model.
	 *
	 * @since 3.3.0
	 *
	 * @param int $scan_id Scan ID.
	 * @return int|null
	 */
	function wtsa_health_score( $scan_id ) {
		$result = WTSA_Health_Score::compute( $scan_id );

		return $result ? (int) $result['score'] : null;
	}
}
