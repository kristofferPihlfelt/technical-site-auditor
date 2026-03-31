<?php
/**
 * Divi Optimize Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Divi_Optimize class.
 */
class WTSA_Fixer_Divi_Optimize extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'divi_optimize';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Enable Divi performance optimizations', 'technical-site-auditor' );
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
			'divi_static_css_disabled',
			'divi_critical_css_disabled',
		);
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// Only if Divi is active.
		$theme = wp_get_theme();

		if ( 'Divi' !== $theme->name && 'Divi' !== $theme->parent_theme ) {
			return false;
		}

		return ! $this->is_active();
	}

	/**
	 * Check if Divi is already optimized.
	 *
	 * Overrides base class to check actual Divi settings,
	 * not just the backup system.
	 *
	 * @return bool
	 */
	public function is_active() {
		// First check backup system.
		if ( parent::is_active() ) {
			return true;
		}

		// Check if Divi settings are already optimized.
		$et_options = get_option( 'et_divi', array() );

		$optimized_count = 0;

		if ( isset( $et_options['et_pb_static_css_file'] ) && 'on' === $et_options['et_pb_static_css_file'] ) {
			$optimized_count++;
		}
		if ( isset( $et_options['divi_critical_css'] ) && 'on' === $et_options['divi_critical_css'] ) {
			$optimized_count++;
		}
		if ( isset( $et_options['divi_defer_render_blocking_js'] ) && 'on' === $et_options['divi_defer_render_blocking_js'] ) {
			$optimized_count++;
		}

		// If 2 or more optimizations are already active, consider it optimized.
		return $optimized_count >= 2;
	}

	/**
	 * Get detailed status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		$theme = wp_get_theme();

		if ( 'Divi' !== $theme->name && 'Divi' !== $theme->parent_theme ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Divi theme is not active.', 'technical-site-auditor' ),
			);
		}

		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Divi is already optimized.', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to optimize Divi settings.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$theme = wp_get_theme();

		if ( 'Divi' !== $theme->name && 'Divi' !== $theme->parent_theme ) {
			return array(
				'success' => false,
				'message' => __( 'Divi theme is not active.', 'technical-site-auditor' ),
			);
		}

		// Get current Divi options.
		$et_options = get_option( 'et_divi', array() );

		$original = array(
			'et_pb_static_css_file'         => isset( $et_options['et_pb_static_css_file'] ) ? $et_options['et_pb_static_css_file'] : '',
			'et_pb_css_in_footer'           => isset( $et_options['et_pb_css_in_footer'] ) ? $et_options['et_pb_css_in_footer'] : '',
			'divi_critical_css'             => isset( $et_options['divi_critical_css'] ) ? $et_options['divi_critical_css'] : '',
			'divi_defer_render_blocking_js' => isset( $et_options['divi_defer_render_blocking_js'] ) ? $et_options['divi_defer_render_blocking_js'] : '',
		);

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'et_divi_original' => $original,
				'et_divi_full'     => $et_options,
			),
			4,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		// Apply optimizations.
		$et_options['et_pb_static_css_file']         = 'on';
		$et_options['et_pb_css_in_footer']           = 'off';
		$et_options['divi_critical_css']             = 'on';
		$et_options['divi_defer_render_blocking_js'] = 'on';

		update_option( 'et_divi', $et_options );

		return array(
			'success'   => true,
			'message'   => __( 'Divi performance settings optimized.', 'technical-site-auditor' ),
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
		if ( isset( $backup_data['et_divi_full'] ) ) {
			// Restore original et_divi options.
			$et_options = $backup_data['et_divi_full'];

			if ( isset( $backup_data['et_divi_original'] ) ) {
				foreach ( $backup_data['et_divi_original'] as $key => $value ) {
					if ( '' === $value ) {
						unset( $et_options[ $key ] );
					} else {
						$et_options[ $key ] = $value;
					}
				}
			}

			update_option( 'et_divi', $et_options );
		}

		return array(
			'success' => true,
			'message' => __( 'Divi settings restored.', 'technical-site-auditor' ),
		);
	}
}
