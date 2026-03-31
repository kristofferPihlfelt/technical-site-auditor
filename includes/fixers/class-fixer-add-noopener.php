<?php
/**
 * Add Noopener Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Noopener class.
 */
class WTSA_Fixer_Add_Noopener extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_noopener';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add rel="noopener" to external links with target="_blank"', 'technical-site-auditor' );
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
		return array( 'external_no_noopener' );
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

		update_option( 'wtsa_add_noopener', true );

		return array(
			'success'   => true,
			'message'   => __( 'noopener will be automatically added to external links.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_add_noopener' );

		return array(
			'success' => true,
			'message' => __( 'noopener auto-add disabled.', 'technical-site-auditor' ),
		);
	}
}

// Filter content to add noopener.
add_filter( 'the_content', 'wtsa_add_noopener_to_content', 999 );

/**
 * Add noopener to external links in content.
 *
 * @param string $content Post content.
 * @return string
 */
function wtsa_add_noopener_to_content( $content ) {
	if ( ! get_option( 'wtsa_add_noopener' ) ) {
		return $content;
	}

	// Find all links with target="_blank".
	$pattern = '/<a([^>]*target=["\']_blank["\'][^>]*)>/i';

	$content = preg_replace_callback(
		$pattern,
		function ( $matches ) {
			$tag = $matches[0];

			// Skip if noopener already present.
			if ( preg_match( '/rel=["\'][^"\']*noopener[^"\']*["\']/', $tag ) ) {
				return $tag;
			}

			// Check if rel attribute exists.
			if ( preg_match( '/rel=["\']([^"\']*)["\']/', $tag, $rel_match ) ) {
				// Add noopener to existing rel.
				$new_rel = trim( $rel_match[1] . ' noopener' );
				$tag     = str_replace( $rel_match[0], 'rel="' . $new_rel . '"', $tag );
			} else {
				// Add rel attribute.
				$tag = str_replace( '<a', '<a rel="noopener"', $tag );
			}

			return $tag;
		},
		$content
	);

	return $content;
}
