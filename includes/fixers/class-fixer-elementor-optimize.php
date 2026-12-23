<?php
/**
 * Elementor Optimize Fixer.
 *
 * Changes exactly the two Elementor settings the page-builders checker
 * reports, and only when they are off their recommended value:
 *
 * - elementor_css_print_method: 'internal' -> 'external' (CSS in cacheable
 *   files; Elementor's own default) - issue elementor_css_print_inline;
 * - elementor_font_display: anything but swap/optional/fallback -> 'swap'
 *   (Google Fonts show text immediately) - issue
 *   elementor_font_display_not_swap.
 *
 * Not touched: Google Fonts loading (elementor_google_font,
 * elementor_local_google_fonts - visible design/privacy decisions, the
 * elementor_google_fonts_global issue is guided), font icons, and the Font
 * Awesome 4 shim (3.2 removed it, which broke fa fa-* icons in old content
 * and third-party widgets; dropped in 3.3).
 *
 * Option names and values are from Elementor's settings as documented by
 * Elementor 3.x; Elementor is not installed in the test site, so they are
 * not verified against current source.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Elementor_Optimize class.
 */
class WTSA_Fixer_Elementor_Optimize extends WTSA_Fixer_Base {

	/**
	 * Sentinel for "option did not exist" in the backup.
	 */
	const UNSET_SENTINEL = '__WTSA_UNSET__';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'elementor_optimize';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Elementor: External CSS and font-display: swap', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Sets Elementor\'s "CSS Print Method" to External File (Elementor\'s default) and "Google Fonts Load" to Swap, where they are set otherwise, then clears Elementor\'s generated CSS so it is rebuilt. Google Fonts loading, icon settings and everything else are left unchanged.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'pagebuilder';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array(
			'elementor_css_print_inline',
			'elementor_font_display_not_swap',
		);
	}

	/**
	 * No option of its own: the state is Elementor's settings plus this
	 * plugin's undo record (see is_active()).
	 *
	 * @return null
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * Requires Elementor.
	 *
	 * @return string
	 */
	public function get_optimizer_requires() {
		return 'elementor';
	}

	/**
	 * Settings that are off their recommended value: option => target.
	 *
	 * @return array<string,string>
	 */
	private function pending_changes() {
		$changes = array();

		if ( 'internal' === get_option( 'elementor_css_print_method' ) ) {
			$changes['elementor_css_print_method'] = 'external';
		}

		$display = (string) get_option( 'elementor_font_display', 'auto' );

		if ( ! in_array( $display, array( 'swap', 'optional', 'fallback' ), true ) ) {
			$changes['elementor_font_display'] = 'swap';
		}

		return $changes;
	}

	/**
	 * Active = this plugin changed the settings (own undo record) AND they are
	 * still at the recommended values. Elementor's defaults alone are never
	 * reported as active.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) || ! empty( $this->pending_changes() ) ) {
			return false;
		}

		foreach ( $this->get_all_actions() as $action ) {
			if ( $this->has_active_backup( $action ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return defined( 'ELEMENTOR_VERSION' ) && ! empty( $this->pending_changes() );
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! defined( 'ELEMENTOR_VERSION' ) ) {
			return __( 'Elementor is not active on this site.', 'technical-site-auditor' );
		}

		if ( empty( $this->pending_changes() ) ) {
			return __( 'Elementor already uses external CSS files and a font-display value that shows text immediately.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Without an undo record there is nothing this plugin changed; revert()
	 * then answers with an explicit no-op.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Ask Elementor to rebuild its generated CSS.
	 *
	 * @return void
	 */
	private function clear_elementor_css() {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance ) && is_object( \Elementor\Plugin::$instance ) ) {
			$instance = \Elementor\Plugin::$instance;

			if ( isset( $instance->files_manager ) && is_object( $instance->files_manager ) && method_exists( $instance->files_manager, 'clear_cache' ) ) {
				$instance->files_manager->clear_cache();
			}
		}
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->can_apply() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$changes  = $this->pending_changes();
		$original = array();

		foreach ( array_keys( $changes ) as $name ) {
			$original[ $name ] = get_option( $name, self::UNSET_SENTINEL );
		}

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			$original,
			count( $changes ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		foreach ( $changes as $name => $value ) {
			update_option( $name, $value );
		}

		$this->clear_elementor_css();

		$done = array();

		if ( isset( $changes['elementor_css_print_method'] ) ) {
			$done[] = __( 'CSS Print Method set to External File', 'technical-site-auditor' );
		}

		if ( isset( $changes['elementor_font_display'] ) ) {
			$done[] = __( 'Google Fonts Load set to Swap', 'technical-site-auditor' );
		}

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %s: list of changed settings */
				__( 'Elementor updated: %s. Elementor\'s generated CSS was cleared and is rebuilt on the next page view; clear your page cache too.', 'technical-site-auditor' ),
				implode( '; ', $done )
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Restores exactly the options in the backup. A 3.2 backup also holds
	 * elementor_load_fa4_shim, which that version switched off; restoring it
	 * brings the shim back.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		if ( ! is_array( $backup_data ) || empty( $backup_data ) ) {
			return array(
				'success' => true,
				'message' => __( 'There is no record of this plugin changing Elementor\'s settings, so they were left as they are.', 'technical-site-auditor' ),
			);
		}

		$allowed = array( 'elementor_css_print_method', 'elementor_font_display', 'elementor_load_fa4_shim' );

		foreach ( $backup_data as $option_name => $value ) {
			if ( ! in_array( $option_name, $allowed, true ) ) {
				continue;
			}

			// Sentinel (or legacy null) means the option did not exist before.
			if ( self::UNSET_SENTINEL === $value || null === $value ) {
				delete_option( $option_name );
			} else {
				update_option( $option_name, $value );
			}
		}

		$this->clear_elementor_css();

		return array(
			'success' => true,
			'message' => __( 'Elementor settings restored to their previous values. Clear your page cache so visitors get the change.', 'technical-site-auditor' ),
		);
	}
}
