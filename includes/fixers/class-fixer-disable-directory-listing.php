<?php
/**
 * Disable Directory Listing Fixer.
 *
 * Writes "Options -Indexes" in a WTSA section of the root .htaccess through
 * WTSA_Htaccess_Manager (atomic write, section hash, file backup, health
 * check against the status before the change - a server that does not allow
 * Options in .htaccess answers 500 and the manager rolls the change back).
 *
 * This cannot become a PHP fix: whether the server generates an index
 * listing for a directory is decided by the server itself, before (and often
 * entirely without) any PHP.
 *
 * State is our own section, never "an Options -Indexes line exists somewhere"
 * (that hid listings the security check had just seen). A block written by
 * 3.2 with its own markers ("# WTSA Disable Directory Listing" ... "# End
 * WTSA Disable Directory Listing") still counts and is removed on undo.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Directory_Listing class.
 */
class WTSA_Fixer_Disable_Directory_Listing extends WTSA_Fixer_Base {

	/**
	 * Section name in the root .htaccess.
	 *
	 * @var string
	 */
	const SECTION = 'Disable Directory Listing';

	/**
	 * Begin line of the pre-3.3 block.
	 *
	 * @var string
	 */
	const LEGACY_BEGIN = '# WTSA Disable Directory Listing';

	/**
	 * End line of the pre-3.3 block.
	 *
	 * @var string
	 */
	const LEGACY_END = '# End WTSA Disable Directory Listing';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_directory_listing';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Disable Directory Listing', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add Options -Indexes to the site\'s .htaccess so Apache and LiteSpeed answer 403 instead of listing the files of a directory without an index file (for example wp-content/uploads/2026/11/).', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Stop the server from listing the files of folders such as wp-content/uploads (Options -Indexes in .htaccess; Apache/LiteSpeed only).', 'technical-site-auditor' );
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
		return array( 'directory_listing' );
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
		return array( 'wtsa_disable_directory_listing' );
	}

	/**
	 * The fix lives in .htaccess.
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
	 * Directories a pre-3.3 block may be in (it used ABSPATH, not the home path).
	 *
	 * @return string[]
	 */
	private function legacy_dirs() {
		return array_values(
			array_unique(
				array(
					untrailingslashit( WTSA_Htaccess_Manager::get_root_dir() ),
					untrailingslashit( wp_normalize_path( ABSPATH ) ),
				)
			)
		);
	}

	/**
	 * Whether a pre-3.3 block is present.
	 *
	 * @return bool
	 */
	private function has_legacy_block() {
		foreach ( $this->legacy_dirs() as $dir ) {
			$content = WTSA_Htaccess_Manager::instance()->get_content( array( 'path' => $dir ) );

			if ( is_string( $content ) && preg_match( '/^' . preg_quote( self::LEGACY_BEGIN, '/' ) . '[ \t]*$/m', $content ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Active = our own section (or the pre-3.3 block) in an .htaccess this
	 * server reads.
	 *
	 * @return bool
	 */
	public function is_active() {
		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			return false;
		}

		$inspection = $htaccess->inspect_section( self::SECTION );

		return 'absent' !== $inspection['state'] || $this->has_legacy_block();
	}

	/**
	 * The equivalent server configuration for servers that ignore .htaccess.
	 *
	 * @return string
	 */
	private function server_config_hint() {
		return sprintf(
			/* translators: 1: detected server type, 2: nginx configuration snippet */
			__( 'Directory listing is controlled by the web server, so it cannot be turned off from PHP (detected server: %1$s). On nginx, make sure no server or location block contains "autoindex on;" - the default is: %2$s', 'technical-site-auditor' ),
			WTSA_Htaccess_Manager::instance()->detect_server(),
			WTSA_Htaccess_Manager::nginx_snippet( 'directory_listing' )
		);
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - directory listing is turned off in .htaccess.', 'technical-site-auditor' );
		}

		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			return __( 'Not supported', 'technical-site-auditor' ) . ' - ' . $this->server_config_hint();
		}

		$support = $htaccess->check_support();

		return empty( $support['supported'] ) ? $support['reason'] : '';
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
	 * An uploads directory without an index file, to test the listing on.
	 *
	 * @return string URL, or '' when none qualifies.
	 */
	private function find_listable_dir_url() {
		$uploads = wp_get_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}

		$base = untrailingslashit( $uploads['basedir'] );
		$url  = untrailingslashit( $uploads['baseurl'] );
		$now  = time();

		$candidates = array(
			gmdate( 'Y/m', $now ),
			gmdate( 'Y', $now ),
			gmdate( 'Y', $now - YEAR_IN_SECONDS ),
			'',
		);

		foreach ( $candidates as $relative ) {
			$dir = '' === $relative ? $base : $base . '/' . $relative;

			if ( is_dir( $dir ) && ! file_exists( $dir . '/index.php' ) && ! file_exists( $dir . '/index.html' ) ) {
				return ( '' === $relative ? $url : $url . '/' . $relative ) . '/';
			}
		}

		return '';
	}

	/**
	 * Whether the given directory URL still shows a file list.
	 *
	 * @param string $url Directory URL.
	 * @return bool|null True when listed, false when not, null when unknown.
	 */
	private function is_listed( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'sslverify'           => false,
				'redirection'         => 0,
				'limit_response_size' => 65536,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		if ( 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}

		$body = (string) wp_remote_retrieve_body( $response );

		return false !== stripos( $body, 'Index of /' ) || false !== stripos( $body, '[To Parent Directory]' );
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

		$htaccess = WTSA_Htaccess_Manager::instance();
		$result   = $htaccess->add_rules( 'Options -Indexes', self::SECTION, array() );

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();

			if ( 'site_broken' === $result->get_error_code() ) {
				$message .= ' ' . __( 'This usually means the server does not allow the Options directive in .htaccess (AllowOverride). Ask your host to turn off directory indexes in the server configuration.', 'technical-site-auditor' );
			}

			return array(
				'success' => false,
				'message' => $message,
			);
		}

		$message = __( 'Directory listing is now turned off in .htaccess.', 'technical-site-auditor' );
		$test    = $this->find_listable_dir_url();
		$listed  = '' === $test ? null : $this->is_listed( $test );

		// LiteSpeed applies a changed .htaccess a moment later: ask again
		// before deciding that the server ignores the rule.
		if ( true === $listed ) {
			$htaccess->retry_until(
				function () use ( &$listed, $test ) {
					$listed = $this->is_listed( $test );

					return true !== $listed;
				}
			);
		}

		if ( true === $listed ) {
			$htaccess->remove_rules( self::SECTION );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: directory URL */
					__( 'The rule was written, but %s still lists its files, so this server ignores it (or another configuration turns indexes back on). The rule was removed again. Ask your host to turn off directory indexes in the server configuration.', 'technical-site-auditor' ),
					$test
				),
			);
		}

		if ( false === $listed ) {
			$message .= ' ' . sprintf(
				/* translators: %s: directory URL */
				__( 'Verified: %s no longer lists its files.', 'technical-site-auditor' ),
				$test
			);
		} else {
			$message .= ' ' . __( 'The result could not be verified; open an uploads folder such as /wp-content/uploads/ in a private window and confirm it returns 403.', 'technical-site-auditor' );
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array( 'section' => self::SECTION ),
			1,
			true
		);

		if ( ! $backup_id ) {
			$htaccess->remove_rules( self::SECTION );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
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
	 * Removes our section and any pre-3.3 block. A missing block is success
	 * with nothing to do - never a whole-file restore.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$result = WTSA_Htaccess_Manager::instance()->remove_rules( self::SECTION );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		$legacy_removed = false;

		foreach ( $this->legacy_dirs() as $dir ) {
			$legacy = WTSA_Htaccess_Manager::instance()->remove_legacy_block( self::LEGACY_BEGIN, self::LEGACY_END, array( 'path' => $dir ) );

			if ( is_wp_error( $legacy ) ) {
				return array(
					'success' => false,
					'message' => $legacy->get_error_message(),
				);
			}

			$legacy_removed = $legacy_removed || true === $legacy;
		}

		delete_option( 'wtsa_disable_directory_listing' );

		if ( 'absent' === $result && ! $legacy_removed ) {
			return array(
				'success' => true,
				'message' => __( 'The directory listing rule was no longer in .htaccess, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'The Options -Indexes rule was removed from .htaccess; the server default applies again. Everything else in the file was left as it was.', 'technical-site-auditor' ),
		);
	}
}
