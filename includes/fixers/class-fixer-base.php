<?php
/**
 * Fixer Base Class.
 *
 * Abstract base class for all auto-fix implementations.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Base abstract class.
 *
 * All fixers must extend this class.
 */
abstract class WTSA_Fixer_Base {

	/**
	 * Backup manager instance.
	 *
	 * @var WTSA_Backup_Manager
	 */
	protected $backup;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->backup = new WTSA_Backup_Manager();
	}

	/**
	 * Get the unique action slug.
	 *
	 * @return string
	 */
	abstract public function get_action();

	/**
	 * Get user-friendly name.
	 *
	 * Override in subclasses for custom names.
	 *
	 * @return string
	 */
	public function get_name() {
		// Generate a human-readable name from the action slug.
		$action = $this->get_action();
		$name   = str_replace( '_', ' ', $action );
		$name   = ucwords( $name );
		return $name;
	}

	/**
	 * Get user-friendly description.
	 *
	 * @return string
	 */
	abstract public function get_description();

	/**
	 * Check if this fix can be applied.
	 *
	 * @return bool
	 */
	abstract public function can_apply();

	/**
	 * Apply the fix.
	 *
	 * @return array {
	 *     @type bool   $success   Whether the fix was applied.
	 *     @type string $message   Status message.
	 *     @type int    $backup_id Optional backup ID.
	 * }
	 */
	abstract public function apply();

	/**
	 * Revert the fix using backup data.
	 *
	 * @param array $backup_data Original data from backup.
	 * @return array {
	 *     @type bool   $success Whether the revert was successful.
	 *     @type string $message Status message.
	 * }
	 */
	abstract public function revert( $backup_data );

	/**
	 * Whether this fix can be reverted.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Check if fix is currently active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->backup->is_fix_active( $this->get_action() );
	}

	/**
	 * Get the fix type (for categorization).
	 *
	 * @return string One of: option, table, file, meta, cron, redirect.
	 */
	public function get_type() {
		return 'option';
	}

	/**
	 * Get the fix category for UI grouping.
	 *
	 * @return string One of: security, database, performance, assets, pagebuilder.
	 */
	public function get_category() {
		return 'general';
	}

	/**
	 * Get the related issue type(s) this fixer addresses.
	 *
	 * @return array List of issue types.
	 */
	public function get_related_issues() {
		return array();
	}

	/**
	 * Get status info including reason why fix can/cannot be applied.
	 *
	 * Override this in subclasses to provide specific reasons.
	 *
	 * @return array {
	 *     @type bool   $can_apply Whether the fix can be applied.
	 *     @type string $reason    Human-readable reason for the status.
	 * }
	 */
	public function get_status_info() {
		$can_apply = $this->can_apply();

		return array(
			'can_apply' => $can_apply,
			'reason'    => $can_apply
				? __( 'Ready to apply', 'technical-site-auditor' )
				: __( 'No issues found to fix', 'technical-site-auditor' ),
		);
	}
}
