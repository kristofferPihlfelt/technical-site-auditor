<?php
/**
 * Divi Optimize Fixer.
 *
 * Switches Divi's "Static CSS File Generation" back on when it has been
 * turned off. That is the only setting this fix changes:
 *
 * - Critical CSS is NOT touched. Its option key could not be verified
 *   against current Divi 4/5 source (the checker looks at both et_critical_css
 *   and et_pb_critical_css), so the divi_critical_css_disabled issue stays a
 *   guided, manual fix.
 * - The 3.2 version also wrote et_pb_css_in_footer = 'off', which is Divi's
 *   default anyway; that is gone.
 *
 * All reads and writes go through Divi's own et_get_option() /
 * et_update_option(), which pick the option store of the active product (the
 * Divi theme's et_divi, the Extra theme's et_extra, the Divi Builder plugin's
 * store). Without those functions the fix refuses instead of guessing.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Divi_Optimize class.
 */
class WTSA_Fixer_Divi_Optimize extends WTSA_Fixer_Base {

	/**
	 * The Divi setting this fix manages.
	 */
	const STATIC_CSS_KEY = 'et_pb_static_css_file';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'divi_optimize';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Divi: Enable Static CSS File Generation', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Switches Divi\'s "Static CSS File Generation" back on (Divi\'s default), so page CSS is written to cached files instead of being built on every request. Critical CSS and other Divi settings are not changed.', 'technical-site-auditor' );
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
		return array( 'divi_static_css_disabled' );
	}

	/**
	 * No option of its own: the state is Divi's setting plus this plugin's
	 * undo record (see is_active()).
	 *
	 * @return null
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * Requires Divi.
	 *
	 * @return string
	 */
	public function get_optimizer_requires() {
		return 'divi';
	}

	/**
	 * Whether Divi's option API is available.
	 *
	 * @return bool
	 */
	private function has_divi_api() {
		return defined( 'ET_BUILDER_VERSION' ) && function_exists( 'et_get_option' ) && function_exists( 'et_update_option' );
	}

	/**
	 * Current value of the static CSS setting ('on' when unset - Divi's default).
	 *
	 * @return string
	 */
	private function static_css_value() {
		return (string) et_get_option( self::STATIC_CSS_KEY, 'on' );
	}

	/**
	 * Active = this plugin switched static CSS on (own undo record) AND it is
	 * still on. A stock Divi site has static CSS on by default; that alone is
	 * never reported as active.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( ! $this->has_divi_api() || 'on' !== $this->static_css_value() ) {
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
		return $this->has_divi_api() && 'on' !== $this->static_css_value();
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! defined( 'ET_BUILDER_VERSION' ) ) {
			return __( 'Neither the Divi or Extra theme nor the Divi Builder plugin is active.', 'technical-site-auditor' );
		}

		if ( ! $this->has_divi_api() ) {
			return __( 'Divi\'s settings API (et_get_option / et_update_option) is not available in this Divi version, so the setting is not changed blindly. Switch "Static CSS File Generation" on under Divi → Theme Options → Builder → Advanced.', 'technical-site-auditor' );
		}

		if ( 'on' === $this->static_css_value() ) {
			return __( 'Static CSS file generation is already on.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Without an undo record there is nothing this plugin changed; revert()
	 * then answers with an explicit no-op instead of writing a default.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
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

		$original = $this->static_css_value();

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'divi_key'       => self::STATIC_CSS_KEY,
				'original_value' => $original,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		et_update_option( self::STATIC_CSS_KEY, 'on' );

		if ( 'on' !== $this->static_css_value() ) {
			$this->backup->mark_reverted( $backup_id );

			return array(
				'success' => false,
				'message' => __( 'Divi did not accept the change (the setting still reads off). Nothing else was changed. Switch "Static CSS File Generation" on under Divi → Theme Options → Builder → Advanced.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success'   => true,
			'message'   => __( 'Divi\'s Static CSS File Generation is on. Divi writes the files to wp-content/et-cache/ (it must be writable). Clear your page cache afterwards.', 'technical-site-auditor' ),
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
		if ( ! is_array( $backup_data ) || empty( $backup_data ) ) {
			return array(
				'success' => true,
				'message' => __( 'There is no record of this plugin changing Divi\'s settings, so they were left as they are.', 'technical-site-auditor' ),
			);
		}

		if ( ! function_exists( 'et_update_option' ) ) {
			return array(
				'success' => false,
				'message' => __( 'Divi is not active, so its setting cannot be restored right now. Activate Divi and try again.', 'technical-site-auditor' ),
			);
		}

		// 3.3 backups.
		if ( isset( $backup_data['original_value'] ) && is_string( $backup_data['original_value'] ) ) {
			et_update_option( self::STATIC_CSS_KEY, $backup_data['original_value'] );

			return array(
				'success' => true,
				'message' => __( 'Divi\'s Static CSS File Generation setting restored to its previous value.', 'technical-site-auditor' ),
			);
		}

		// 3.2 backups: et_divi_original held both keys that version wrote.
		if ( isset( $backup_data['et_divi_original'] ) && is_array( $backup_data['et_divi_original'] ) ) {
			foreach ( $backup_data['et_divi_original'] as $key => $value ) {
				if ( in_array( $key, array( 'et_pb_static_css_file', 'et_pb_css_in_footer' ), true ) && '' !== $value ) {
					et_update_option( $key, $value );
				}
			}

			return array(
				'success' => true,
				'message' => __( 'Divi settings changed by an earlier version of this plugin restored.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'There is no record of this plugin changing Divi\'s settings, so they were left as they are.', 'technical-site-auditor' ),
		);
	}
}
