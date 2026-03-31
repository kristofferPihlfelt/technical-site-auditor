<?php
/**
 * Add Preconnect Hints Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Preconnect class.
 */
class WTSA_Fixer_Add_Preconnect extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_preconnect_hints';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add preconnect hints for Google Fonts domains', 'technical-site-auditor' );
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
		return array( 'no_preconnect', 'font_preconnect_missing' );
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
	 * Check if preconnect hints are already added.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_preconnect_hints' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_preconnect_hints';
	}

	/**
	 * Get status info.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - preconnect hints are already added', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to add preconnect hints', 'technical-site-auditor' ),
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
			array( 'was_missing' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_preconnect_hints', true );

		return array(
			'success'   => true,
			'message'   => __( 'Preconnect hints added for Google Fonts.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_preconnect_hints' );

		return array(
			'success' => true,
			'message' => __( 'Preconnect hints removed.', 'technical-site-auditor' ),
		);
	}
}

// Add preconnect hints to head.
add_action( 'wp_head', 'wtsa_output_preconnect_hints', 1 );

/**
 * Output preconnect hints.
 */
function wtsa_output_preconnect_hints() {
	if ( ! get_option( 'wtsa_preconnect_hints' ) ) {
		return;
	}

	// Google Fonts domains.
	$domains = array(
		'https://fonts.googleapis.com',
		'https://fonts.gstatic.com',
	);

	/**
	 * Filter preconnect domains.
	 *
	 * @param array $domains Domains to preconnect.
	 */
	$domains = apply_filters( 'wtsa_preconnect_domains', $domains );

	foreach ( $domains as $domain ) {
		printf(
			'<link rel="preconnect" href="%s" crossorigin>' . "\n",
			esc_url( $domain )
		);
	}
}
