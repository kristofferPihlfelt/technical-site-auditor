<?php
/**
 * Fixer: Save New JPEG Uploads as WebP.
 *
 * Uses WordPress's image_editor_output_format filter (WordPress 5.8+) so the
 * sizes WordPress generates for NEW JPEG uploads - thumbnails, medium, large
 * and the "-scaled" copy of very large images - are written as WebP. The
 * uploaded original file is kept as it is, and existing images are not
 * converted (regenerating thumbnails converts their sizes).
 *
 * The filter is registered at file scope and the file is in
 * WTSA_Runtime::fix_map(): uploads also arrive over REST (the block editor),
 * and REST requests take the lightweight path.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Enable_Webp_Output class.
 */
class WTSA_Fixer_Enable_Webp_Output extends WTSA_Fixer_Base {

	/**
	 * On/off option (the images checker reads this name too).
	 */
	const OPTION = 'wtsa_enable_webp_output';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'enable_webp_output';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Save New JPEG Uploads as WebP', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Makes WordPress save the image sizes it generates for new JPEG uploads (thumbnails, medium, large, scaled) as WebP, which is usually noticeably smaller at the same visual quality. The original upload is kept, existing images are not converted, and PNG and other formats are not changed. Needs WebP support in the server\'s image library.', 'technical-site-auditor' );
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
		return array( 'no_webp_support' );
	}

	/**
	 * The option that stores this fix's state.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Whether the server's image editor can write WebP.
	 *
	 * @return bool
	 */
	private function server_supports_webp() {
		return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active() && $this->server_supports_webp();
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->is_active() && ! $this->server_supports_webp() ) {
			return __( 'The server\'s image library (Imagick or GD) cannot write WebP files, so WordPress would keep saving JPEG. Ask your host to enable WebP support; Tools → Site Health → Info → Media Handling shows what is available.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->server_supports_webp() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'option_was_set' => (bool) get_option( self::OPTION ) ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'New JPEG uploads now get WebP versions of every generated size. Images already in the Media Library are unchanged; regenerate their thumbnails (for example with a Regenerate Thumbnails plugin) to convert them.', 'technical-site-auditor' ),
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
		unset( $backup_data );

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'New JPEG uploads are saved as JPEG again. WebP files created while the fix was on stay in place and keep working.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. Not an init hook. Another plugin's or the theme's own mapping
// for JPEG always wins.
add_filter( 'image_editor_output_format', 'wtsa_enable_webp_output_format', 10, 3 );

/**
 * Map JPEG output to WebP.
 *
 * WordPress itself falls back to the source format when the editor cannot
 * write the mapped type (WP_Image_Editor::get_output_format()).
 *
 * @param array  $formats   Mime type => output mime type.
 * @param string $filename  File name.
 * @param string $mime_type Source mime type.
 * @return array
 */
function wtsa_enable_webp_output_format( $formats, $filename = '', $mime_type = '' ) {
	unset( $filename, $mime_type );

	if ( ! is_array( $formats ) || ! get_option( 'wtsa_enable_webp_output' ) ) {
		return $formats;
	}

	if ( empty( $formats['image/jpeg'] ) ) {
		$formats['image/jpeg'] = 'image/webp';
	}

	return $formats;
}
