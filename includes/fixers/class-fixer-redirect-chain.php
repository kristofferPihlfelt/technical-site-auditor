<?php
/**
 * Fix Redirect Chain Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Redirect_Chain class.
 *
 * This fixer works with the WWTSA Redirects module to fix redirect chains
 * by updating redirects to point directly to the final destination.
 */
class WTSA_Fixer_Redirect_Chain extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_redirect_chain';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Update redirect destinations to eliminate chains', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'redirect';
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'other';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'redirect_chain' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Only if WWTSA Redirects module is available.
		if ( ! class_exists( 'WTSA_Module_Redirects' ) ) {
			return false;
		}

		return $this->get_chains_count() > 0;
	}

	/**
	 * Get count of redirect chains.
	 *
	 * @return int
	 */
	public function get_chains_count() {
		$redirects = get_option( 'wtsa_redirects', array() );

		if ( empty( $redirects ) ) {
			return 0;
		}

		$chains = 0;

		foreach ( $redirects as $redirect ) {
			$dest = $redirect['destination'];

			// Check if destination is another redirect.
			foreach ( $redirects as $other ) {
				if ( $dest === $other['source'] || rtrim( $dest, '/' ) === rtrim( $other['source'], '/' ) ) {
					++$chains;
					break;
				}
			}
		}

		return $chains;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$redirects = get_option( 'wtsa_redirects', array() );

		if ( empty( $redirects ) ) {
			return array(
				'success' => true,
				'message' => __( 'No redirects found.', 'technical-site-auditor' ),
			);
		}

		// Build lookup table.
		$lookup = array();
		foreach ( $redirects as $redirect ) {
			$source              = rtrim( $redirect['source'], '/' );
			$lookup[ $source ]   = $redirect['destination'];
		}

		// Backup original redirects.
		$backup_id = $this->backup->create_backup(
			'redirect',
			$this->get_action(),
			$this->get_description(),
			array( 'redirects' => $redirects ),
			count( $redirects ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		$fixed = 0;

		// Fix chains by following to final destination.
		foreach ( $redirects as $key => $redirect ) {
			$original_dest = $redirect['destination'];
			$final_dest    = $this->follow_chain( $original_dest, $lookup, 10 );

			if ( $final_dest !== $original_dest ) {
				$redirects[ $key ]['destination'] = $final_dest;
				++$fixed;
			}
		}

		if ( $fixed > 0 ) {
			update_option( 'wtsa_redirects', $redirects );
		}

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of redirects */
				__( 'Fixed %d redirect chains.', 'technical-site-auditor' ),
				$fixed
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Follow redirect chain to final destination.
	 *
	 * @param string $url    Starting URL.
	 * @param array  $lookup Redirect lookup table.
	 * @param int    $depth  Max depth to follow.
	 * @return string Final destination.
	 */
	private function follow_chain( $url, $lookup, $depth ) {
		$visited = array();
		$current = $url;

		while ( $depth > 0 ) {
			$normalized = rtrim( $current, '/' );

			// Check for loops.
			if ( in_array( $normalized, $visited, true ) ) {
				break;
			}

			$visited[] = $normalized;

			// Check if this URL is in our redirects.
			if ( isset( $lookup[ $normalized ] ) ) {
				$current = $lookup[ $normalized ];
				--$depth;
			} else {
				break;
			}
		}

		return $current;
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		if ( ! isset( $backup_data['redirects'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'No redirects in backup data.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_redirects', $backup_data['redirects'] );

		return array(
			'success' => true,
			'message' => __( 'Redirects restored to original state.', 'technical-site-auditor' ),
		);
	}
}
