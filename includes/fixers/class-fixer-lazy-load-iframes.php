<?php
/**
 * Lazy Load Iframes Fixer.
 *
 * Adds loading="lazy" attribute to iframes for better performance.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Lazy_Load_Iframes class.
 */
class WTSA_Fixer_Lazy_Load_Iframes extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'lazy_load_iframes';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add native lazy loading to iframes (YouTube, maps, etc.)', 'technical-site-auditor' );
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
		return array( 'iframe_no_lazy', 'iframe_not_lazy', 'youtube_blocking', 'offscreen_images' );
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
	 * Check if iframe lazy loading is already enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_lazy_load_iframes' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_lazy_load_iframes';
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
			array( 'lazy_iframes_disabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_lazy_load_iframes', true );

		return array(
			'success'   => true,
			'message'   => __( 'Lazy loading enabled for iframes. Embedded videos and maps will load only when scrolled into view.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_lazy_load_iframes' );

		return array(
			'success' => true,
			'message' => __( 'Iframe lazy loading disabled.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Add lazy loading to iframes via output buffering.
 */
function wtsa_lazy_load_iframes_init() {
	if ( ! get_option( 'wtsa_lazy_load_iframes' ) ) {
		return;
	}

	// Don't modify in admin.
	if ( is_admin() ) {
		return;
	}

	// Use the_content filter for post content iframes.
	add_filter( 'the_content', 'wtsa_lazy_load_iframes_content', 99 );

	// Use embed_oembed_html for oEmbed iframes.
	add_filter( 'embed_oembed_html', 'wtsa_lazy_load_iframes_content', 99 );
}
add_action( 'init', 'wtsa_lazy_load_iframes_init' );

/**
 * Add loading="lazy" to iframes in content.
 *
 * @param string $content Content with iframes.
 * @return string
 */
function wtsa_lazy_load_iframes_content( $content ) {
	if ( empty( $content ) || strpos( $content, '<iframe' ) === false ) {
		return $content;
	}

	// Match iframes that don't already have loading attribute.
	$pattern = '/<iframe([^>]*?)(?<!\bloading=["\'][^"\']*["\'])>/i';

	$content = preg_replace_callback( $pattern, function( $matches ) {
		$attributes = $matches[1];

		// Skip if already has loading attribute.
		if ( stripos( $attributes, 'loading=' ) !== false ) {
			return $matches[0];
		}

		// Add loading="lazy" attribute.
		return '<iframe' . $attributes . ' loading="lazy">';
	}, $content );

	return $content;
}
