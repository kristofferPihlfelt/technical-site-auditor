<?php
/**
 * Enable Auto Updates Fixer.
 *
 * Turns automatic MINOR (maintenance and security) core updates back on.
 * Major releases are never touched in either direction.
 *
 * How (3.3):
 * - the option wtsa_enable_auto_updates switches on the
 *   allow_minor_auto_core_updates => true filter, registered at the bottom of
 *   this file (wtsa_enable_auto_updates_init(); until 3.3 it lived in the
 *   premium-only WTSA_Unified_Optimizer::runtime_enable_auto_updates(), so the
 *   free build could not deliver it). That filter runs after the
 *   WP_AUTO_UPDATE_CORE constant and the Dashboard setting, so it wins over
 *   both. The updater only runs on full-load requests (cron, wp-admin), where
 *   WTSA_Fixer_Manager loads this file - so it is not in WTSA_Runtime::fix_map();
 * - when the Dashboard → Updates setting (site option auto_update_core_minor)
 *   is 'disabled', it is set back to 'enabled' as well, with its old value in
 *   the undo record, so the Updates screen tells the truth.
 *
 * wp-config.php is no longer edited. 3.2 inserted (or rewrote)
 * define( 'WP_AUTO_UPDATE_CORE', 'minor' ); on undo only the marked 3.2 line
 * is removed, atomically; an unmarked rewrite is reported, never restored by
 * overwriting the whole file.
 *
 * It refuses with a reason when the updater is off as a whole
 * (DISALLOW_FILE_MODS / file_mod_allowed, AUTOMATIC_UPDATER_DISABLED, the
 * automatic_updater_disabled filter) or another plugin returns false from
 * allow_minor_auto_core_updates - the same cases in which the
 * system-health check sends the issue as guided.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Enable_Auto_Updates class.
 */
class WTSA_Fixer_Enable_Auto_Updates extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_enable_auto_updates';

	/**
	 * The marked line 3.2 inserted into wp-config.php.
	 *
	 * @var string
	 */
	const LEGACY_LINE = "// WTSA: Enable automatic security updates.\ndefine( 'WP_AUTO_UPDATE_CORE', 'minor' );";

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'enable_auto_updates';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Enable Minor Core Auto-Updates', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Turn automatic installation of WordPress maintenance and security releases (for example 7.1.3 to 7.1.4) back on. Major releases are not changed - they stay as configured on Dashboard → Updates. wp-config.php is not edited.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Let WordPress install minor (security and maintenance) core releases automatically. Major releases are not affected.', 'technical-site-auditor' );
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
		return array( 'auto_updates_disabled' );
	}

	/**
	 * The canonical option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * State outside the database only while a 3.2 wp-config.php line exists.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		$file = $this->wp_config_path();

		if ( '' === $file ) {
			return false;
		}

		$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		return is_string( $content ) && false !== strpos( $content, self::LEGACY_LINE );
	}

	/**
	 * Without an undo record the option (and a marked 3.2 line) can still be
	 * removed safely; the Dashboard setting is then left as it is.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * wp-config.php, found the way wp-load.php finds it.
	 *
	 * @return string Path, or '' when not found.
	 */
	private function wp_config_path() {
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			return ABSPATH . 'wp-config.php';
		}

		$up = dirname( ABSPATH ) . '/wp-config.php';

		if ( file_exists( $up ) && ! file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) {
			return $up;
		}

		return '';
	}

	/**
	 * Why minor updates are off and whether this fix may change that.
	 *
	 * @return array{state:string,reason:string} state: 'enabled', 'fixable'
	 *               or 'blocked'.
	 */
	private function diagnose() {
		if ( function_exists( 'wp_is_file_mod_allowed' ) ? ! wp_is_file_mod_allowed( 'automatic_updater' ) : ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) ) {
			return array(
				'state'  => 'blocked',
				'reason' => __( 'File modifications are disallowed (DISALLOW_FILE_MODS in wp-config.php or the file_mod_allowed filter), which switches off every automatic update. This is usually deliberate on deployment-managed sites; change it there if updates should run.', 'technical-site-auditor' ),
			);
		}

		if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
			return array(
				'state'  => 'blocked',
				'reason' => __( 'AUTOMATIC_UPDATER_DISABLED is set to true in wp-config.php, which switches off the automatic updater entirely. No filter can override it: remove that line (or set it to false) to allow automatic updates.', 'technical-site-auditor' ),
			);
		}

		if ( apply_filters( 'automatic_updater_disabled', false ) ) {
			return array(
				'state'  => 'blocked',
				'reason' => __( 'A plugin or custom code switches off the automatic updater (automatic_updater_disabled filter). Find and change that setting; this fix cannot override it.', 'technical-site-auditor' ),
			);
		}

		$minor = 'enabled' === get_site_option( 'auto_update_core_minor', 'enabled' );

		if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
			if ( false === WP_AUTO_UPDATE_CORE ) {
				$minor = false;
			} elseif ( true === WP_AUTO_UPDATE_CORE || in_array( WP_AUTO_UPDATE_CORE, array( 'minor', 'beta', 'rc', 'development', 'branch-development' ), true ) ) {
				$minor = true;
			}
		}

		$filtered = (bool) apply_filters( 'allow_minor_auto_core_updates', $minor );

		if ( $filtered ) {
			return array(
				'state'  => 'enabled',
				'reason' => __( 'Automatic minor core updates are already enabled, so there is nothing to change.', 'technical-site-auditor' ),
			);
		}

		if ( $minor ) {
			return array(
				'state'  => 'blocked',
				'reason' => __( 'A plugin or custom code returns false from the allow_minor_auto_core_updates filter. That is a deliberate choice somewhere else on the site; change it there rather than overriding it from here.', 'technical-site-auditor' ),
			);
		}

		return array(
			'state'  => 'fixable',
			'reason' => '',
		);
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - automatic minor core updates are enabled by this plugin.', 'technical-site-auditor' );
		}

		$diagnosis = $this->diagnose();

		if ( 'fixable' !== $diagnosis['state'] ) {
			return $diagnosis['reason'];
		}

		if ( 'disabled' === get_site_option( 'auto_update_core_minor', 'enabled' ) && class_exists( 'WTSA_Core' ) && method_exists( 'WTSA_Core', 'can_change_server_files' ) && ! WTSA_Core::can_change_server_files() ) {
			return __( 'On a multisite network only a super admin can change the core update setting, because it applies to every site.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return '' === $this->blocking_reason();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return $this->blocking_reason();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$reason = $this->blocking_reason();

		if ( '' !== $reason ) {
			return array(
				'success' => false,
				'message' => $reason,
			);
		}

		$previous_setting = get_site_option( 'auto_update_core_minor', null );
		$changed_setting  = false;

		if ( 'disabled' === $previous_setting ) {
			update_site_option( 'auto_update_core_minor', 'enabled' );
			$changed_setting = true;
		}

		update_option( self::OPTION, 1 );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'option'           => self::OPTION,
				'changed_setting'  => $changed_setting,
				'previous_setting' => $previous_setting,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			delete_option( self::OPTION );

			if ( $changed_setting ) {
				update_site_option( 'auto_update_core_minor', $previous_setting );
			}

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so nothing was changed. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'Automatic minor core updates are enabled: WordPress installs maintenance and security releases by itself. Major releases are unchanged.', 'technical-site-auditor' );

		if ( $changed_setting ) {
			$message .= ' ' . __( 'The setting on Dashboard → Updates was switched back to "Automatic updates for maintenance and security releases only".', 'technical-site-auditor' );
		}

		if ( defined( 'WP_AUTO_UPDATE_CORE' ) && false === WP_AUTO_UPDATE_CORE ) {
			$message .= ' ' . __( 'wp-config.php sets WP_AUTO_UPDATE_CORE to false; this plugin overrides that for minor releases while it is active. Remove that line for a permanent setting.', 'technical-site-auditor' );
		}

		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Deletes the option, puts the Dashboard setting back when this fix changed
	 * it (and nobody changed it since), and removes the marked 3.2 wp-config.php
	 * line if one is there. Never restores a whole-file snapshot.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$backup_data = is_array( $backup_data ) ? $backup_data : array();
		$notes       = array();

		$legacy = $this->remove_legacy_define();

		if ( is_wp_error( $legacy ) ) {
			return array(
				'success' => false,
				'message' => $legacy->get_error_message(),
			);
		}

		if ( true === $legacy ) {
			$notes[] = __( 'The WP_AUTO_UPDATE_CORE line that an earlier version of this plugin added to wp-config.php was removed; nothing else in the file was changed.', 'technical-site-auditor' );
		} elseif ( isset( $backup_data['content'] ) && ! isset( $backup_data['changed_setting'] ) ) {
			// A 3.2 record whose define was rewritten without the marker.
			$notes[] = __( 'An earlier version of this plugin may have changed an existing WP_AUTO_UPDATE_CORE line in wp-config.php to \'minor\'. That line was left as it is; edit it by hand if you want a different value.', 'technical-site-auditor' );
		}

		if ( ! empty( $backup_data['changed_setting'] ) && 'enabled' === get_site_option( 'auto_update_core_minor', 'enabled' ) ) {
			if ( null === $backup_data['previous_setting'] ) {
				delete_site_option( 'auto_update_core_minor' );
			} else {
				update_site_option( 'auto_update_core_minor', $backup_data['previous_setting'] );
			}

			$notes[] = __( 'The setting on Dashboard → Updates was put back as it was.', 'technical-site-auditor' );
		}

		delete_option( self::OPTION );

		$message = __( 'This plugin no longer enables automatic minor core updates.', 'technical-site-auditor' );

		if ( ! empty( $notes ) ) {
			$message .= ' ' . implode( ' ', $notes );
		}

		return array(
			'success' => true,
			'message' => $message,
		);
	}

	/**
	 * Remove the marked define 3.2 inserted, atomically.
	 *
	 * @return true|string|WP_Error True when removed, 'absent' when not there.
	 */
	private function remove_legacy_define() {
		$file = $this->wp_config_path();

		if ( '' === $file ) {
			return 'absent';
		}

		$content = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( ! is_string( $content ) || false === strpos( $content, self::LEGACY_LINE ) ) {
			return 'absent';
		}

		if ( class_exists( 'WTSA_Core' ) && method_exists( 'WTSA_Core', 'can_change_server_files' ) && ! WTSA_Core::can_change_server_files() ) {
			return new WP_Error( 'not_allowed', __( 'On a multisite network only a super admin can change wp-config.php.', 'technical-site-auditor' ) );
		}

		$new = str_replace( array( self::LEGACY_LINE . "\n\n", self::LEGACY_LINE . "\n", self::LEGACY_LINE ), '', $content );
		$dir = dirname( $file );

		if ( ! wp_is_writable( $dir ) || ! wp_is_writable( $file ) ) {
			return new WP_Error(
				'not_writable',
				__( 'wp-config.php is not writable, so the WP_AUTO_UPDATE_CORE line an earlier version added could not be removed. Delete the two lines starting with "// WTSA: Enable automatic security updates." by hand; nothing was changed.', 'technical-site-auditor' )
			);
		}

		$tmp   = $dir . '/.wp-config.wtsa-tmp-' . wp_generate_password( 8, false, false );
		$perms = fileperms( $file );

		if ( false === file_put_contents( $tmp, $new, LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			wp_delete_file( $tmp );

			return new WP_Error( 'write_failed', __( 'wp-config.php could not be written; nothing was changed.', 'technical-site-auditor' ) );
		}

		if ( false !== $perms ) {
			chmod( $tmp, $perms & 0777 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		}

		if ( ! rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp );

			return new WP_Error( 'write_failed', __( 'wp-config.php could not be written; nothing was changed.', 'technical-site-auditor' ) );
		}

		return true;
	}
}

/**
 * Allow minor core auto-updates while the fix is on.
 *
 * ONLY minor (security) releases. 3.2 also returned true from
 * auto_update_core, which turns on MAJOR core updates as well - the opposite
 * of every text that describes this fix. Major updates are not touched in
 * either direction.
 *
 * @return void
 */
function wtsa_enable_auto_updates_init() {
	if ( get_option( 'wtsa_enable_auto_updates' ) ) {
		add_filter( 'allow_minor_auto_core_updates', '__return_true' );
	}
}

// This file is required from wtsa_init() on init priority 5; WP_Hook never
// goes back to a priority it has already passed.
if ( did_action( 'init' ) ) {
	wtsa_enable_auto_updates_init();
} else {
	add_action( 'init', 'wtsa_enable_auto_updates_init', 1 );
}
