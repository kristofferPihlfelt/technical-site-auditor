<?php
/**
 * Heartbeat Optimization Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Heartbeat class.
 */
class WTSA_Fixer_Heartbeat extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'optimize_heartbeat';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Reduce Heartbeat API frequency to 60 seconds', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'performance';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'heartbeat_default' );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Check if heartbeat is already optimized.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_heartbeat_optimized' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_heartbeat_optimized';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'original_interval' => 15 ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_heartbeat_optimized', true );

		return array(
			'success'   => true,
			'message'   => __( 'Heartbeat interval reduced to 60 seconds.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_heartbeat_optimized' );

		return array(
			'success' => true,
			'message' => __( 'Heartbeat interval restored to default.', 'technical-site-auditor' ),
		);
	}
}

// Apply heartbeat modification when option is set.
add_filter( 'heartbeat_settings', 'wtsa_modify_heartbeat_settings' );

/**
 * Modify heartbeat settings.
 *
 * @param array $settings Heartbeat settings.
 * @return array
 */
function wtsa_modify_heartbeat_settings( $settings ) {
	if ( get_option( 'wtsa_heartbeat_optimized' ) ) {
		$settings['interval'] = 60; // 60 seconds instead of default 15.
	}
	return $settings;
}
