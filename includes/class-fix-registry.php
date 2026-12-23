<?php
/**
 * Fix Registry - Maps issue types to fixers bidirectionally.
 *
 * This is the central registry that connects:
 * - Issue types (from checkers) to Fixers
 * - Fixers to the issue types they can fix
 *
 * @package WTSA
 * @since 2.0.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fix_Registry class.
 *
 * Singleton class that maintains the mapping between issue types and fixers.
 */
class WTSA_Fix_Registry {

	/**
	 * Singleton instance.
	 *
	 * @var WTSA_Fix_Registry
	 */
	private static $instance = null;

	/**
	 * Issue type to fixer slug mapping.
	 * Key: issue_type slug
	 * Value: fixer action slug
	 *
	 * @var array
	 */
	private $issue_to_fixer = array();

	/**
	 * Fixer slug to issue types mapping.
	 * Key: fixer action slug
	 * Value: array of issue_type slugs
	 *
	 * @var array
	 */
	private $fixer_to_issues = array();

	/**
	 * Fixer instances cache.
	 * Key: fixer action slug
	 * Value: fixer instance
	 *
	 * @var array
	 */
	private $fixer_instances = array();

	/**
	 * Whether the registry has been built.
	 *
	 * @var bool
	 */
	private $is_built = false;

	/**
	 * Validation errors found during build.
	 *
	 * @var array
	 */
	private $validation_errors = array();

	/**
	 * Get singleton instance.
	 *
	 * @return WTSA_Fix_Registry
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {
		// Build will be called lazily when needed.
	}

	/**
	 * Build the registry from all registered fixers.
	 *
	 * This should be called after all fixers are registered.
	 */
	public function build() {
		if ( $this->is_built ) {
			return;
		}

		$this->issue_to_fixer   = array();
		$this->fixer_to_issues  = array();
		$this->fixer_instances  = array();
		$this->validation_errors = array();

		// Get fixer manager.
		if ( ! class_exists( 'WTSA_Fixer_Manager' ) ) {
			return;
		}

		$fixer_manager = WTSA_Fixer_Manager::instance();
		$fixers        = $fixer_manager->get_all_fixers();

		foreach ( $fixers as $fixer ) {
			$action_slug   = $fixer->get_action();
			$related_issues = $fixer->get_related_issues();

			// Store fixer instance.
			$this->fixer_instances[ $action_slug ] = $fixer;

			// Build fixer → issues mapping.
			$this->fixer_to_issues[ $action_slug ] = $related_issues;

			// Build issues → fixer mapping.
			// Duplicate claims are resolved deterministically and without
			// exceptions: the FIRST registered fixer wins (matching
			// WTSA_Fixer_Manager). The duplicate is recorded so
			// validate_mappings() reports it. (3.2 had one override -
			// noindex_empty_product_cat taking empty_category_indexed when
			// WooCommerce was active. It handed blog categories to the product
			// fixer; since 3.3 the WooCommerce checker emits its own
			// wc_empty_category_indexed instead.)
			foreach ( (array) $related_issues as $issue_type ) {
				if ( isset( $this->issue_to_fixer[ $issue_type ] ) ) {
					$this->validation_errors[] = sprintf(
						'Duplicate claim: issue type "%s" is claimed by both "%s" and "%s" ("%s" wins, first registered)',
						$issue_type,
						$this->issue_to_fixer[ $issue_type ],
						$action_slug,
						$this->issue_to_fixer[ $issue_type ]
					);
					continue;
				}
				$this->issue_to_fixer[ $issue_type ] = $action_slug;
			}
		}

		$this->is_built = true;

		// Log validation errors if debug mode.
		if ( ! empty( $this->validation_errors ) && ( ( defined( 'WTSA_DEBUG' ) && WTSA_DEBUG ) || ( defined( 'WP_DEBUG' ) && WP_DEBUG ) ) ) {
			foreach ( $this->validation_errors as $error ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				error_log( 'WTSA Fix Registry Warning: ' . $error );
			}
		}
	}

	/**
	 * Ensure the registry is built.
	 */
	private function ensure_built() {
		if ( ! $this->is_built ) {
			$this->build();
		}
	}

	/**
	 * Get the fixer that handles a specific issue type.
	 *
	 * @param string $issue_type Issue type slug.
	 * @return WTSA_Fixer_Base|null Fixer instance or null if none found.
	 */
	public function get_fixer_for_issue( $issue_type ) {
		$this->ensure_built();

		if ( ! isset( $this->issue_to_fixer[ $issue_type ] ) ) {
			return null;
		}

		$action_slug = $this->issue_to_fixer[ $issue_type ];

		if ( ! isset( $this->fixer_instances[ $action_slug ] ) ) {
			return null;
		}

		return $this->fixer_instances[ $action_slug ];
	}

	/**
	 * Get the fixer action slug for an issue type.
	 *
	 * @param string $issue_type Issue type slug.
	 * @return string|null Fixer action slug or null.
	 */
	public function get_fixer_slug_for_issue( $issue_type ) {
		$this->ensure_built();

		return isset( $this->issue_to_fixer[ $issue_type ] )
			? $this->issue_to_fixer[ $issue_type ]
			: null;
	}

	/**
	 * Get a fixer by its action slug.
	 *
	 * Legacy slugs resolve too, so a stored reference written before a slug was
	 * canonicalised still finds its fixer.
	 *
	 * @param string $action_slug Fixer action slug, canonical or legacy.
	 * @return WTSA_Fixer_Base|null Fixer instance or null.
	 */
	public function get_fixer( $action_slug ) {
		$this->ensure_built();

		if ( isset( $this->fixer_instances[ $action_slug ] ) ) {
			return $this->fixer_instances[ $action_slug ];
		}

		foreach ( $this->fixer_instances as $fixer ) {
			if ( in_array( $action_slug, $fixer->get_legacy_actions(), true ) ) {
				return $fixer;
			}
		}

		return null;
	}

	/**
	 * Get all issue types that a fixer handles.
	 *
	 * @param string $action_slug Fixer action slug.
	 * @return array Array of issue type slugs.
	 */
	public function get_issues_for_fixer( $action_slug ) {
		$this->ensure_built();

		return isset( $this->fixer_to_issues[ $action_slug ] )
			? $this->fixer_to_issues[ $action_slug ]
			: array();
	}

	/**
	 * Check if an issue type has an auto-fixer.
	 *
	 * @param string $issue_type Issue type slug.
	 * @return bool
	 */
	public function has_fixer( $issue_type ) {
		$this->ensure_built();

		return isset( $this->issue_to_fixer[ $issue_type ] );
	}

	/**
	 * Get all registered fixers.
	 *
	 * @return array Array of fixer instances keyed by action slug.
	 */
	public function get_all_fixers() {
		$this->ensure_built();

		return $this->fixer_instances;
	}

	/**
	 * Get all fixers grouped by category.
	 *
	 * @return array Grouped fixers.
	 */
	public function get_fixers_by_category() {
		$this->ensure_built();

		$grouped = array();

		foreach ( $this->fixer_instances as $action_slug => $fixer ) {
			$category = $fixer->get_category();

			if ( ! isset( $grouped[ $category ] ) ) {
				$grouped[ $category ] = array();
			}

			$grouped[ $category ][ $action_slug ] = $fixer;
		}

		return $grouped;
	}

	/**
	 * Get the complete issue → fixer mapping.
	 *
	 * @return array
	 */
	public function get_issue_to_fixer_map() {
		$this->ensure_built();

		return $this->issue_to_fixer;
	}

	/**
	 * Get the complete fixer → issues mapping.
	 *
	 * @return array
	 */
	public function get_fixer_to_issues_map() {
		$this->ensure_built();

		return $this->fixer_to_issues;
	}

	/**
	 * Validate all mappings and return any errors.
	 *
	 * Reports, as human-readable strings:
	 *
	 * - duplicate claims (two fixers claim the same issue slug; the first
	 *   registered one wins - recorded during build()),
	 * - claims on slugs that no registered checker defines (dead claims:
	 *   the fixer can never be offered for them),
	 * - auto definitions that no fixer claims (the Fix button can never
	 *   resolve, whatever the definition's 'fixer' key says),
	 * - auto definitions without a 'fixer' reference, or with one that does
	 *   not exist or does not claim the slug back.
	 *
	 * The checker side comes from WTSA_Core::get_checkers() (all registered
	 * checkers, enabled or not), so a checker that is switched off still
	 * counts as defining its slugs.
	 *
	 * @return array Array of validation error messages.
	 */
	public function validate_mappings() {
		$this->ensure_built();

		$errors = $this->validation_errors;

		// Checkers live on the core singleton (there is no separate checker
		// manager class - referencing one here silently disabled this whole
		// validation until 3.2).
		if ( ! class_exists( 'WTSA_Core' ) ) {
			return $errors;
		}

		$checkers = WTSA_Core::instance()->get_checkers();
		$defined  = array();

		foreach ( $checkers as $checker ) {
			if ( ! is_object( $checker ) || ! method_exists( $checker, 'get_issue_definitions' ) ) {
				continue;
			}

			// The complete catalogue, not just what this environment can
			// report: environment-dependent checkers (page builders) would
			// otherwise make every claim on their slugs look dead.
			$issue_types = method_exists( $checker, 'get_all_issue_definitions' )
				? $checker->get_all_issue_definitions()
				: $checker->get_issue_definitions();

			if ( ! is_array( $issue_types ) ) {
				continue;
			}

			foreach ( $issue_types as $issue_slug => $issue_config ) {
				$defined[ $issue_slug ] = true;

				// Only check auto-fixable issues.
				if ( ! isset( $issue_config['fix_type'] ) || 'auto' !== $issue_config['fix_type'] ) {
					continue;
				}

				if ( ! isset( $this->issue_to_fixer[ $issue_slug ] ) ) {
					$errors[] = sprintf(
						'Unclaimed auto issue: "%s" in checker "%s" has fix_type=auto but no fixer claims it in get_related_issues()',
						$issue_slug,
						$checker->get_slug()
					);
				}

				// Check if fixer reference is set.
				if ( ! isset( $issue_config['fixer'] ) || empty( $issue_config['fixer'] ) ) {
					$errors[] = sprintf(
						'Issue "%s" in checker "%s" has fix_type=auto but no fixer reference',
						$issue_slug,
						$checker->get_slug()
					);
					continue;
				}

				$fixer_slug = $issue_config['fixer'];

				// Check if fixer exists.
				if ( ! isset( $this->fixer_instances[ $fixer_slug ] ) ) {
					$errors[] = sprintf(
						'Issue "%s" references fixer "%s" which does not exist',
						$issue_slug,
						$fixer_slug
					);
					continue;
				}

				// Check if fixer claims this issue.
				$fixer   = $this->fixer_instances[ $fixer_slug ];
				$related = (array) $fixer->get_related_issues();

				if ( ! in_array( $issue_slug, $related, true ) ) {
					$errors[] = sprintf(
						'Issue "%s" references fixer "%s" but fixer does not include it in get_related_issues()',
						$issue_slug,
						$fixer_slug
					);
				}
			}
		}

		// Claims on slugs nothing defines. Only meaningful when at least one
		// checker was loaded - an empty checker list would flag every claim.
		if ( ! empty( $defined ) ) {
			foreach ( $this->fixer_to_issues as $action_slug => $claims ) {
				foreach ( (array) $claims as $issue_slug ) {
					if ( ! isset( $defined[ $issue_slug ] ) ) {
						$errors[] = sprintf(
							'Dead claim: fixer "%s" claims issue "%s", which no registered checker defines',
							$action_slug,
							$issue_slug
						);
					}
				}
			}
		}

		return $errors;
	}

	/**
	 * Get a summary of the registry for debugging.
	 *
	 * @return array
	 */
	public function get_debug_summary() {
		$this->ensure_built();

		return array(
			'total_fixers'        => count( $this->fixer_instances ),
			'total_issue_types'   => count( $this->issue_to_fixer ),
			'validation_errors'   => count( $this->validation_errors ),
			'issue_to_fixer_map'  => $this->issue_to_fixer,
			'fixer_to_issues_map' => $this->fixer_to_issues,
			'errors'              => $this->validation_errors,
		);
	}

	/**
	 * Reset the registry (mainly for testing).
	 */
	public function reset() {
		$this->issue_to_fixer    = array();
		$this->fixer_to_issues   = array();
		$this->fixer_instances   = array();
		$this->validation_errors = array();
		$this->is_built          = false;
	}
}
