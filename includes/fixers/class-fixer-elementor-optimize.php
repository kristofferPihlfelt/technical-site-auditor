<?php
/**
 * Elementor Optimize Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Elementor_Optimize class.
 */
class WTSA_Fixer_Elementor_Optimize extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'elementor_optimize';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Enable Elementor performance optimizations', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'pagebuilder';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array(
			'elementor_assets_not_optimized',
			'elementor_google_fonts_global',
			'elementor_fa_global',
		);
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Only if Elementor is active.
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return false;
		}

		return ! $this->is_active();
	}

	/**
	 * Check if Elementor is already optimized.
	 *
	 * Overrides base class to check actual Elementor settings,
	 * not just the backup system.
	 *
	 * @return bool
	 */
	public function is_active() {
		// First check backup system.
		if ( parent::is_active() ) {
			return true;
		}

		// Also check if Elementor settings are already optimized.
		// Consider it active if most optimizations are already in place.
		$optimized_count = 0;

		if ( get_option( 'elementor_optimized_dom_output' ) === 'enabled' ) {
			$optimized_count++;
		}
		if ( get_option( 'elementor_google_font' ) === '0' ) {
			$optimized_count++;
		}
		if ( get_option( 'elementor_font_display' ) === 'swap' ) {
			$optimized_count++;
		}
		if ( get_option( 'elementor_experiment-e_font_icon_svg' ) === 'active' ) {
			$optimized_count++;
		}

		// If 3 or more optimizations are already active, consider it optimized.
		return $optimized_count >= 3;
	}

	/**
	 * Get detailed status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Elementor is not active on this site.', 'technical-site-auditor' ),
			);
		}

		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Elementor is already optimized.', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to optimize Elementor settings.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Elementor is not active.', 'technical-site-auditor' ),
			);
		}

		// Get current Elementor settings.
		$original = array(
			'elementor_optimized_dom_output'          => get_option( 'elementor_optimized_dom_output' ),
			'elementor_experiment-e_swiper_latest'    => get_option( 'elementor_experiment-e_swiper_latest' ),
			'elementor_google_font'                   => get_option( 'elementor_google_font' ),
			'elementor_font_display'                  => get_option( 'elementor_font_display' ),
			'elementor_load_fa4_shim'                 => get_option( 'elementor_load_fa4_shim' ),
			'elementor_experiment-e_font_icon_svg'    => get_option( 'elementor_experiment-e_font_icon_svg' ),
		);

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			$original,
			6,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Apply optimizations.
		update_option( 'elementor_optimized_dom_output', 'enabled' );
		update_option( 'elementor_experiment-e_swiper_latest', 'active' );
		update_option( 'elementor_google_font', '0' ); // Disable Google Fonts loading.
		update_option( 'elementor_font_display', 'swap' );
		update_option( 'elementor_load_fa4_shim', '' ); // Disable FA4 shim.
		update_option( 'elementor_experiment-e_font_icon_svg', 'active' ); // Use SVG icons.

		return array(
			'success'   => true,
			'message'   => __( 'Elementor performance settings optimized.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		foreach ( $backup_data as $option_name => $value ) {
			if ( null === $value ) {
				delete_option( $option_name );
			} else {
				update_option( $option_name, $value );
			}
		}

		return array(
			'success' => true,
			'message' => __( 'Elementor settings restored.', 'technical-site-auditor' ),
		);
	}
}
