<?php
/**
 * Disable XML-RPC Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_XMLRPC class.
 */
class WTSA_Fixer_Disable_XMLRPC extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_xmlrpc';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable XML-RPC to prevent brute force attacks', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'security';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'xmlrpc_enabled' );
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
	 * Check if XML-RPC is already disabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_xmlrpc_disabled' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_xmlrpc_disabled';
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
			array( 'was_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_xmlrpc_disabled', true );

		return array(
			'success'   => true,
			'message'   => __( 'XML-RPC disabled successfully.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_xmlrpc_disabled' );

		return array(
			'success' => true,
			'message' => __( 'XML-RPC re-enabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to disable XML-RPC when option is set.
add_filter( 'xmlrpc_enabled', 'wtsa_filter_xmlrpc_enabled' );

/**
 * Filter XML-RPC enabled status.
 *
 * @param bool $enabled Current status.
 * @return bool
 */
function wtsa_filter_xmlrpc_enabled( $enabled ) {
	if ( get_option( 'wtsa_xmlrpc_disabled' ) ) {
		return false;
	}
	return $enabled;
}
