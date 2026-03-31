<?php
/**
 * Fixer: Optimize Global Styles.
 *
 * Optimizes WordPress global styles output to reduce inline CSS.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Optimize_Global_Styles class.
 */
class WTSA_Fixer_Optimize_Global_Styles extends WTSA_Fixer_Base {

	/**
	 * Get the unique action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'optimize_global_styles';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Optimize Global Styles', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Reduces inline global styles CSS by deferring or removing unnecessary style output.', 'technical-site-auditor' );
	}

	/**
	 * Get the fix category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * Get related issue types.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'global_styles_inline' );
	}

	/**
	 * Check if this fix can be applied.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Can apply if not already optimized.
		return ! get_option( 'wtsa_optimize_global_styles', false );
	}

	/**
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		$is_optimized = get_option( 'wtsa_optimize_global_styles', false );

		if ( $is_optimized ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Global styles are already optimized.', 'technical-site-auditor' ),
			);
		}

		// Check WordPress version.
		global $wp_version;
		if ( version_compare( $wp_version, '5.9', '<' ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Requires WordPress 5.9 or higher (global styles feature).', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to optimize global styles.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		// Save backup data (current state).
		$backup_data = array(
			'was_optimized' => get_option( 'wtsa_optimize_global_styles', false ),
		);

		// Create backup.
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			$backup_data,
			1,
			true
		);

		// Apply the fix by setting the option.
		update_option( 'wtsa_optimize_global_styles', true );

		return array(
			'success'     => true,
			'message'     => __( 'Global styles optimized successfully.', 'technical-site-auditor' ),
			'backup_id'   => $backup_id,
			'backup_data' => $backup_data,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		// Restore original state.
		if ( isset( $backup_data['was_optimized'] ) && ! $backup_data['was_optimized'] ) {
			delete_option( 'wtsa_optimize_global_styles' );
		}

		return array(
			'success' => true,
			'message' => __( 'Global styles optimization reverted.', 'technical-site-auditor' ),
		);
	}
}
