<?php
/**
 * Font Display Swap Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Font_Display class.
 */
class WTSA_Fixer_Font_Display extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_font_display_swap';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add display=swap to Google Fonts URLs to prevent FOIT', 'technical-site-auditor' );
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
		return array( 'font_no_display_swap', 'font_display_missing' );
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

		update_option( 'wtsa_font_display_swap', true );

		return array(
			'success'   => true,
			'message'   => __( 'font-display: swap added to Google Fonts.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_font_display_swap' );

		return array(
			'success' => true,
			'message' => __( 'font-display: swap filter removed.', 'technical-site-auditor' ),
		);
	}
}

// Add display=swap to Google Fonts URLs.
add_filter( 'style_loader_src', 'wtsa_add_font_display_swap', 10, 2 );

/**
 * Add display=swap to Google Fonts URLs.
 *
 * @param string $src    Style URL.
 * @param string $handle Style handle.
 * @return string
 */
function wtsa_add_font_display_swap( $src, $handle ) {
	if ( ! get_option( 'wtsa_font_display_swap' ) ) {
		return $src;
	}

	// Only modify Google Fonts URLs.
	if ( strpos( $src, 'fonts.googleapis.com' ) === false ) {
		return $src;
	}

	// Don't add if already present.
	if ( strpos( $src, 'display=' ) !== false ) {
		return $src;
	}

	// Add display=swap.
	if ( strpos( $src, '?' ) !== false ) {
		$src = $src . '&display=swap';
	} else {
		$src = $src . '?display=swap';
	}

	return $src;
}
