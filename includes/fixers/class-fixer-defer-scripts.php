<?php
/**
 * Defer Scripts Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Defer_Scripts class.
 */
class WTSA_Fixer_Defer_Scripts extends WTSA_Fixer_Base {

	/**
	 * Scripts that should not be deferred.
	 *
	 * @var array
	 */
	private $exclude = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
	);

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'defer_render_blocking_js';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add defer attribute to render-blocking JavaScript', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'assets';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'render_blocking_js' );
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
	 * Check if scripts are already being deferred.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_defer_scripts' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_defer_scripts';
	}

	/**
	 * Get status info with specific reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - scripts are already being deferred', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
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
			array( 'was_blocking' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_defer_scripts', true );

		return array(
			'success'   => true,
			'message'   => __( 'Defer attribute added to scripts. If you notice JavaScript issues, revert this change.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_defer_scripts' );

		return array(
			'success' => true,
			'message' => __( 'Script defer removed.', 'technical-site-auditor' ),
		);
	}
}

// Add defer attribute when option is set.
add_filter( 'script_loader_tag', 'wtsa_add_defer_attribute', 10, 2 );

/**
 * Add defer attribute to script tags.
 *
 * @param string $tag    Script tag.
 * @param string $handle Script handle.
 * @return string
 */
function wtsa_add_defer_attribute( $tag, $handle ) {
	if ( ! get_option( 'wtsa_defer_scripts' ) ) {
		return $tag;
	}

	// Don't defer in admin.
	if ( is_admin() ) {
		return $tag;
	}

	// Excluded scripts.
	$exclude = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
	);

	/**
	 * Filter excluded scripts from defer.
	 *
	 * @param array $exclude Excluded handles.
	 */
	$exclude = apply_filters( 'wtsa_defer_scripts_exclude', $exclude );

	if ( in_array( $handle, $exclude, true ) ) {
		return $tag;
	}

	// Don't add defer if already present or if async is present.
	if ( strpos( $tag, ' defer' ) !== false || strpos( $tag, ' async' ) !== false ) {
		return $tag;
	}

	// Add defer attribute.
	return str_replace( ' src=', ' defer src=', $tag );
}
