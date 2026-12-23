<?php
/**
 * Block Install PHP Fixer.
 *
 * Denies public access to wp-admin/install.php and wp-admin/setup-config.php
 * with a WTSA section in wp-admin/.htaccess, written through
 * WTSA_Htaccess_Manager (atomic write, section hash, file backup, health
 * check against the status before the change).
 *
 * After writing, the fixer checks two things itself, because the manager's
 * health check looks at the homepage only: install.php must now be refused,
 * and wp-admin must answer as it did before. Either failing removes the
 * section again and reports why - no undo record is written for a change
 * that did not stay.
 *
 * Until 3.2 the block was written directly with its own markers
 * ("# WTSA Block install.php" ... "# End WTSA Block install.php"). Such a
 * block still counts as active and is removed (and only that block) on undo.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_Install_Php class.
 */
class WTSA_Fixer_Block_Install_Php extends WTSA_Fixer_Base {

	/**
	 * Section name in wp-admin/.htaccess.
	 *
	 * @var string
	 */
	const SECTION = 'Block install.php';

	/**
	 * Begin line of the pre-3.3 block.
	 *
	 * @var string
	 */
	const LEGACY_BEGIN = '# WTSA Block install.php';

	/**
	 * End line of the pre-3.3 block.
	 *
	 * @var string
	 */
	const LEGACY_END = '# End WTSA Block install.php';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_install_php';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Block install.php Access', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Deny public access to wp-admin/install.php and wp-admin/setup-config.php with a rule in wp-admin/.htaccess (Apache/LiteSpeed). On an installed site these scripts only show "Already installed", but they would become the installer if the database tables were ever lost or wp-config.php went missing.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Deny public access to wp-admin/install.php and setup-config.php via wp-admin/.htaccess (Apache/LiteSpeed only).', 'technical-site-auditor' );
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
		return array( 'install_php_accessible' );
	}

	/**
	 * No option: the state is the .htaccess section.
	 *
	 * @return null
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * The 3.2 bookkeeping option, deleted when the fix is undone.
	 *
	 * @return string[]
	 */
	public function get_legacy_option_names() {
		return array( 'wtsa_block_install_php' );
	}

	/**
	 * The fix lives in wp-admin/.htaccess.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		return true;
	}

	/**
	 * Revert only removes our own marked block.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * The wp-admin directory.
	 *
	 * @return string
	 */
	private function admin_dir() {
		return trailingslashit( wp_normalize_path( ABSPATH ) ) . 'wp-admin';
	}

	/**
	 * Manager options for wp-admin/.htaccess.
	 *
	 * @return array
	 */
	private function opts() {
		return array( 'path' => $this->admin_dir() );
	}

	/**
	 * Whether the pre-3.3 block is in wp-admin/.htaccess.
	 *
	 * @return bool
	 */
	private function has_legacy_block() {
		$content = WTSA_Htaccess_Manager::instance()->get_content( $this->opts() );

		return is_string( $content ) && (bool) preg_match( '/^' . preg_quote( self::LEGACY_BEGIN, '/' ) . '[ \t]*$/m', $content );
	}

	/**
	 * Active = our block is in a wp-admin/.htaccess this server reads.
	 *
	 * @return bool
	 */
	public function is_active() {
		$htaccess = WTSA_Htaccess_Manager::instance();

		// A marker that survived a migration to nginx protects nothing.
		if ( ! $htaccess->is_apache() ) {
			return false;
		}

		return $htaccess->has_section( self::SECTION, $this->opts() ) || $this->has_legacy_block();
	}

	/**
	 * nginx equivalent (the manager's snippet covers setup-config.php too).
	 *
	 * @return string
	 */
	private function nginx_snippet() {
		return WTSA_Htaccess_Manager::nginx_snippet( 'install_php' );
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - install.php and setup-config.php are blocked in wp-admin/.htaccess.', 'technical-site-auditor' );
		}

		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			return sprintf(
				/* translators: 1: detected server type, 2: nginx configuration snippet */
				__( 'Not supported - .htaccess rules need Apache or LiteSpeed (detected server: %1$s). Denying a request outright is the web server\'s job, so add this to the server configuration instead. On nginx: %2$s', 'technical-site-auditor' ),
				$htaccess->detect_server(),
				$this->nginx_snippet()
			);
		}

		$support = $htaccess->check_support( $this->opts() );

		if ( empty( $support['supported'] ) ) {
			return $support['reason'];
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
	 * Status of a URL without following redirects, or null on failure.
	 *
	 * @param string $url URL.
	 * @return int|null
	 */
	private function probe( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'sslverify'   => false,
				'redirection' => 0,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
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

		$htaccess    = WTSA_Htaccess_Manager::instance();
		$admin_url   = admin_url( '/' );
		$install_url = admin_url( 'install.php' );

		$admin_before = $this->probe( $admin_url );

		$rules  = "<FilesMatch \"^(install|setup-config)\\.php$\">\n";
		$rules .= "\t<IfModule mod_authz_core.c>\n";
		$rules .= "\t\tRequire all denied\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "\t<IfModule !mod_authz_core.c>\n";
		$rules .= "\t\tOrder deny,allow\n";
		$rules .= "\t\tDeny from all\n";
		$rules .= "\t</IfModule>\n";
		$rules .= '</FilesMatch>';

		$result = $htaccess->add_rules( $rules, self::SECTION, $this->opts() );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		// wp-admin must answer as before (normally a 302 to the login page).
		$admin_after = $this->probe( $admin_url );

		if ( null !== $admin_before && null !== $admin_after && $admin_before < 400 && $admin_after >= 400 ) {
			$htaccess->remove_rules( self::SECTION, $this->opts() );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %d: HTTP status code */
					__( 'wp-admin answered with HTTP %d after the rule was added, so it was removed again. Nothing was changed.', 'technical-site-auditor' ),
					$admin_after
				),
			);
		}

		$install_status = $this->probe( $install_url );

		// LiteSpeed applies a new .htaccess a moment later: ask again before
		// deciding that the server ignores the file.
		if ( 200 === $install_status ) {
			$htaccess->retry_until(
				function () use ( &$install_status, $install_url ) {
					$install_status = $this->probe( $install_url );

					return 200 !== $install_status;
				}
			);
		}

		$message        = __( 'Public access to wp-admin/install.php and wp-admin/setup-config.php is now denied.', 'technical-site-auditor' );

		if ( 200 === $install_status ) {
			$htaccess->remove_rules( self::SECTION, $this->opts() );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: nginx configuration snippet */
					__( 'The rule was written, but install.php still answered 200, so this server ignores wp-admin/.htaccess (typically AllowOverride None). The rule was removed again. Ask your host to deny these files in the server configuration. On nginx: %s', 'technical-site-auditor' ),
					$this->nginx_snippet()
				),
			);
		}

		if ( null === $install_status || 'unverified' === $result ) {
			$message .= ' ' . __( 'The change could not be verified (loopback requests appear to be blocked on this server); open /wp-admin/install.php in a private window and confirm it returns 403.', 'technical-site-auditor' );
		} else {
			$message .= ' ' . sprintf(
				/* translators: %d: HTTP status code */
				__( 'Verified: install.php now answers HTTP %d.', 'technical-site-auditor' ),
				$install_status
			);
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'section' => self::SECTION,
				'path'    => $this->admin_dir(),
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			$htaccess->remove_rules( self::SECTION, $this->opts() );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message .= ' ' . __( 'Do not delete the files themselves - core updates restore them. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * Removes our section (and a pre-3.3 block, if one is there). A missing
	 * block is success with nothing to do - never a whole-file restore.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$htaccess = WTSA_Htaccess_Manager::instance();
		$result   = $htaccess->remove_rules( self::SECTION, $this->opts() );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		$legacy = $htaccess->remove_legacy_block( self::LEGACY_BEGIN, self::LEGACY_END, array( 'path' => $this->admin_dir() ) );

		if ( is_wp_error( $legacy ) ) {
			return array(
				'success' => false,
				'message' => $legacy->get_error_message(),
			);
		}

		delete_option( 'wtsa_block_install_php' );

		if ( 'absent' === $result && 'absent' === $legacy ) {
			return array(
				'success' => true,
				'message' => __( 'The install.php rule was no longer in wp-admin/.htaccess, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'The install.php / setup-config.php rule was removed from wp-admin/.htaccess. Everything else in the file was left as it was.', 'technical-site-auditor' ),
		);
	}
}
