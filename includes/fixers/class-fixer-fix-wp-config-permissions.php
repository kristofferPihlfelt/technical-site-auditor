<?php
/**
 * Fixer: wp-config.php Permissions.
 *
 * Sets wp-config.php to 0640 (owner read/write, group read, nothing for
 * others) when it is world-writable. wp-config.php is found the way
 * wp-load.php finds it: in ABSPATH, or one directory up when that directory
 * is not itself a WordPress install.
 *
 * Safety: after chmod the permissions are read back, PHP must still be able
 * to read the file, and the homepage must answer as it did before. If any of
 * that fails, the original permissions are put back. The original mode is
 * kept in the undo record.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Fix_WP_Config_Permissions class.
 */
class WTSA_Fixer_Fix_WP_Config_Permissions extends WTSA_Fixer_Base {

	/**
	 * Marker option: the mode this fix set (as an octal string).
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_fix_wp_config_permissions';

	/**
	 * Target mode.
	 *
	 * @var int
	 */
	const TARGET_MODE = 0640;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_wp_config_permissions';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Fix wp-config.php Permissions', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Change the permissions of a world-writable wp-config.php to 0640 (owner read/write, group read, no access for other accounts on the server). The change is undone automatically if PHP can no longer read the file or the site stops answering.', 'technical-site-auditor' );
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
	 * Get fix type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'file';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'wp_config_permissions' );
	}

	/**
	 * The marker option.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Driven by one detected file, not a site-wide switch: no Optimize card.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * File permissions are state outside the database.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		return true;
	}

	/**
	 * wp-config.php, found the way wp-load.php finds it.
	 *
	 * @return string Path, or '' when not found.
	 */
	public function get_config_path() {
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
	 * Current permission bits of a file, or null.
	 *
	 * @param string $file Path.
	 * @return int|null
	 */
	private function mode( $file ) {
		clearstatcache( true, $file );
		$perms = @fileperms( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		return false === $perms ? null : ( $perms & 0777 );
	}

	/**
	 * Active = this plugin changed the mode and the file is not world-writable.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( ! get_option( self::OPTION ) ) {
			return false;
		}

		$file = $this->get_config_path();
		$mode = '' === $file ? null : $this->mode( $file );

		return null !== $mode && 0 === ( $mode & 0002 );
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - wp-config.php is no longer world-writable.', 'technical-site-auditor' );
		}

		if ( class_exists( 'WTSA_Core' ) && method_exists( 'WTSA_Core', 'can_change_server_files' ) && ! WTSA_Core::can_change_server_files() ) {
			return __( 'On a multisite network only a super admin can change wp-config.php, because it belongs to every site in the network.', 'technical-site-auditor' );
		}

		$file = $this->get_config_path();

		if ( '' === $file ) {
			return __( 'wp-config.php was not found in the WordPress directory or the directory above it.', 'technical-site-auditor' );
		}

		$mode = $this->mode( $file );

		if ( null === $mode ) {
			return __( 'The permissions of wp-config.php could not be read.', 'technical-site-auditor' );
		}

		if ( 0 === ( $mode & 0002 ) ) {
			return sprintf(
				/* translators: %s: octal file mode */
				__( 'wp-config.php is not world-writable (mode %s), so there is nothing to change.', 'technical-site-auditor' ),
				sprintf( '%04o', $mode )
			);
		}

		if ( function_exists( 'posix_geteuid' ) && fileowner( $file ) !== posix_geteuid() ) {
			return sprintf(
				/* translators: %s: octal file mode */
				__( 'wp-config.php (mode %s) belongs to a different server account than the one PHP runs as, so PHP is not allowed to change its permissions. Run chmod 640 wp-config.php over SSH, or use your SFTP client\'s or file manager\'s Permissions dialog.', 'technical-site-auditor' ),
				sprintf( '%04o', $mode )
			);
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
	 * Homepage status, or null when the loopback failed.
	 *
	 * @return int|null
	 */
	private function probe_home() {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 15,
				'sslverify'   => false,
				'redirection' => 0,
			)
		);

		return is_wp_error( $response ) ? null : (int) wp_remote_retrieve_response_code( $response );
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

		$file     = $this->get_config_path();
		$original = $this->mode( $file );
		$before   = $this->probe_home();

		if ( ! @chmod( $file, self::TARGET_MODE ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- WP_Filesystem may be FTP-based; the permission change must apply to this file as PHP sees it.
			return array(
				'success' => false,
				'message' => __( 'The server did not allow PHP to change the permissions of wp-config.php. Run chmod 640 wp-config.php over SSH, or use your SFTP client\'s Permissions dialog.', 'technical-site-auditor' ),
			);
		}

		$now      = $this->mode( $file );
		$readable = is_readable( $file ) && false !== @file_get_contents( $file, false, null, 0, 64 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$after    = $readable ? $this->probe_home() : null;
		$broken   = null !== $before && null !== $after && $before < 400 && $after >= 500;

		if ( self::TARGET_MODE !== $now || ! $readable || $broken ) {
			@chmod( $file, $original ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod

			if ( ! $readable ) {
				$why = __( 'PHP could no longer read wp-config.php with mode 0640 (it runs as an account outside the file\'s group).', 'technical-site-auditor' );
			} elseif ( $broken ) {
				/* translators: %d: HTTP status code */
				$why = sprintf( __( 'The homepage answered HTTP %d afterwards.', 'technical-site-auditor' ), $after );
			} else {
				$why = __( 'The new permissions did not stick (the file system ignores chmod).', 'technical-site-auditor' );
			}

			return array(
				'success' => false,
				'message' => $why . ' ' . sprintf(
					/* translators: %s: octal file mode */
					__( 'The original permissions (%s) were put back. Ask your host which permissions they recommend; 0644 is the usual alternative to 0640.', 'technical-site-auditor' ),
					sprintf( '%04o', $original )
				),
			);
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'path'     => $file,
				'original' => sprintf( '%04o', $original ),
				'set'      => sprintf( '%04o', self::TARGET_MODE ),
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			@chmod( $file, $original ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the original permissions were put back. Please try again.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, sprintf( '%04o', self::TARGET_MODE ), false );

		$message = sprintf(
			/* translators: 1: old octal mode, 2: new octal mode */
			__( 'wp-config.php permissions changed from %1$s to %2$s: other accounts on the server can no longer change it.', 'technical-site-auditor' ),
			sprintf( '%04o', $original ),
			sprintf( '%04o', self::TARGET_MODE )
		);

		if ( null === $after ) {
			$message .= ' ' . __( 'The site could not be checked afterwards (loopback requests appear to be blocked); open a page to confirm it still loads.', 'technical-site-auditor' );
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
	 * Restores the original mode only while the file still has the mode this
	 * fix set.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$backup_data = is_array( $backup_data ) ? $backup_data : array();
		$file        = ! empty( $backup_data['path'] ) ? (string) $backup_data['path'] : $this->get_config_path();

		if ( empty( $backup_data['original'] ) || '' === $file || ! file_exists( $file ) ) {
			return array(
				'success' => false,
				'message' => __( 'The undo record holds no original permissions (or wp-config.php is gone), so nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$original = octdec( (string) $backup_data['original'] );
		$set      = ! empty( $backup_data['set'] ) ? octdec( (string) $backup_data['set'] ) : self::TARGET_MODE;

		if ( $this->mode( $file ) !== $set ) {
			delete_option( self::OPTION );

			return array(
				'success' => true,
				'message' => __( 'The permissions of wp-config.php have been changed since this fix ran, so they were left as they are.', 'technical-site-auditor' ),
			);
		}

		if ( ! @chmod( $file, $original ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- see apply().
			return array(
				'success' => false,
				'message' => __( 'The original permissions could not be restored.', 'technical-site-auditor' ),
			);
		}

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s: octal file mode */
				__( 'wp-config.php has its original permissions (%s) again - it is world-writable again.', 'technical-site-auditor' ),
				sprintf( '%04o', $original )
			),
		);
	}
}
