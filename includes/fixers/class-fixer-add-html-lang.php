<?php
/**
 * Add HTML Lang Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Html_Lang class.
 */
class WTSA_Fixer_Add_Html_Lang extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_html_lang';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Ensure HTML lang attribute is always set', 'technical-site-auditor' );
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
		return array( 'html_no_lang', 'missing_language_meta' );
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

		update_option( 'wtsa_ensure_html_lang', true );

		return array(
			'success'   => true,
			'message'   => __( 'HTML lang attribute will be ensured on all pages.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_ensure_html_lang' );

		return array(
			'success' => true,
			'message' => __( 'HTML lang enforcement disabled.', 'technical-site-auditor' ),
		);
	}
}

// Filter language attributes.
add_filter( 'language_attributes', 'wtsa_ensure_html_lang_attribute', 999 );

/**
 * Ensure lang attribute is present.
 *
 * @param string $output Language attributes.
 * @return string
 */
function wtsa_ensure_html_lang_attribute( $output ) {
	if ( ! get_option( 'wtsa_ensure_html_lang' ) ) {
		return $output;
	}

	// Check if lang attribute is present.
	if ( strpos( $output, 'lang=' ) !== false ) {
		return $output;
	}

	// Get site language.
	$lang = get_bloginfo( 'language' );

	if ( empty( $lang ) ) {
		$lang = 'en-US';
	}

	// Add lang attribute.
	$output = 'lang="' . esc_attr( $lang ) . '" ' . $output;

	return $output;
}
