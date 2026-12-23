<?php
/**
 * Fixer: Add security.txt (3.4).
 *
 * Writes /.well-known/security.txt (RFC 9116) under the web root: a Contact
 * line with the address from Settings → Advanced (the admin e-mail when the
 * field is empty), an Expires date one year ahead (required by the RFC) and
 * Preferred-Languages from the site language.
 *
 * - An existing file is never overwritten: the file is created with an
 *   exclusive open, and the fix refuses when one is already there.
 * - The undo record stores the SHA-256 of what was written. The fix counts
 *   as active only while the file still has exactly that content, and undo
 *   deletes the file only then - a file edited since is left alone.
 * - The file publishes an e-mail address, so the fix always asks first
 *   (get_confirm_text()).
 * - No option of its own and no runtime hook: the state is the file. This
 *   file is not in WTSA_Runtime::fix_map().
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Security_Txt class.
 */
class WTSA_Fixer_Add_Security_Txt extends WTSA_Fixer_Base {

	/**
	 * Setting: the contact address (Settings → Advanced). Configuration,
	 * not a switch; saved without autoload.
	 */
	const CONTACT_OPTION = 'wtsa_security_txt_contact';

	/**
	 * Path of the file below the web root.
	 */
	const RELATIVE_PATH = '.well-known/security.txt';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_security_txt';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Add security.txt', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Creates /.well-known/security.txt (RFC 9116) so security researchers know where to report a vulnerability: a Contact line with the address from Settings → Advanced (the admin e-mail when that field is empty), an expiry date one year ahead and the site language. An existing security.txt is never overwritten. The address becomes public. The file expires after a year: undo and apply the fix again to renew it.', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'file';
	}

	/**
	 * Get category: security, so the fix is in the free set.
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
		return array( 'security_txt_missing' );
	}

	/**
	 * No option: the state is the file.
	 *
	 * @return null
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * The state lives in a file.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		return true;
	}

	/**
	 * The address the file will publish.
	 *
	 * @return string Valid e-mail address, or '' when there is none.
	 */
	public static function contact_address() {
		$address = sanitize_email( (string) get_option( self::CONTACT_OPTION, '' ) );

		if ( '' === $address || ! is_email( $address ) ) {
			$address = sanitize_email( (string) get_option( 'admin_email', '' ) );
		}

		return is_email( $address ) ? $address : '';
	}

	/**
	 * Whether the address comes from the Settings field (not the admin e-mail).
	 *
	 * @return bool
	 */
	private static function contact_is_configured() {
		$address = sanitize_email( (string) get_option( self::CONTACT_OPTION, '' ) );

		return '' !== $address && (bool) is_email( $address );
	}

	/**
	 * The file publishes an address: always ask, and name it.
	 *
	 * @return string
	 */
	public function get_confirm_text() {
		$address = self::contact_address();

		if ( '' === $address ) {
			return '';
		}

		if ( self::contact_is_configured() ) {
			return sprintf(
				/* translators: %s: e-mail address. */
				__( 'This creates /.well-known/security.txt and publishes the address %s in it as the contact for security reports. Anyone, including spam harvesters, can read the file. Continue?', 'technical-site-auditor' ),
				$address
			);
		}

		return sprintf(
			/* translators: %s: e-mail address. */
			__( 'No security contact is set under Settings → Advanced, so this publishes the site\'s admin e-mail address %s in /.well-known/security.txt as the contact for security reports. Anyone, including spam harvesters, can read the file. Set another address under Settings → Advanced first if you prefer. Continue?', 'technical-site-auditor' ),
			$address
		);
	}

	/**
	 * Build the file.
	 *
	 * Pure: no WordPress calls, so it can be tested on its own.
	 *
	 * @param string $email   Contact e-mail address (validated by the caller).
	 * @param int    $expires Unix timestamp of the Expires field.
	 * @param string $locale  Site locale, e.g. sv_SE.
	 * @return string File content, '' when the address is unusable.
	 */
	public static function build_content( $email, $expires, $locale = '' ) {
		$email = trim( (string) $email );

		// One line, no whitespace or control characters: nothing may add a field.
		if ( '' === $email || preg_match( '/[\s\x00-\x1f\x7f]/', $email ) || false === strpos( $email, '@' ) ) {
			return '';
		}

		$lines   = array();
		$lines[] = '# security.txt (RFC 9116), written by the Technical Site Auditor plugin.';
		$lines[] = 'Contact: mailto:' . $email;
		$lines[] = 'Expires: ' . gmdate( 'Y-m-d\TH:i:s\Z', (int) $expires );

		$language = self::language_tag( $locale );

		if ( '' !== $language ) {
			$lines[] = 'Preferred-Languages: ' . $language;
		}

		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * Language subtag of a WordPress locale (sv_SE → sv, de_DE_formal → de).
	 *
	 * @param string $locale Locale.
	 * @return string Lower-case subtag, '' when the locale has none.
	 */
	public static function language_tag( $locale ) {
		if ( preg_match( '/^([A-Za-z]{2,3})(?:[_-]|$)/', trim( (string) $locale ), $m ) ) {
			return strtolower( $m[1] );
		}

		return '';
	}

	/**
	 * The directory security.txt must live in, or '' when this site cannot
	 * place one.
	 *
	 * RFC 9116 looks at the root of the host. A site in a sub-directory
	 * (example.com/blog/) has its web root below that, and a network sub-site
	 * shares the main site's root: neither may write the file.
	 *
	 * @return string Absolute directory with trailing slash, or ''.
	 */
	private function get_root_dir() {
		$path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );

		if ( '' !== trim( $path, '/' ) ) {
			return '';
		}

		if ( is_multisite() && ! is_main_site() ) {
			return '';
		}

		$dir     = class_exists( 'WTSA_Htaccess_Manager' ) ? (string) WTSA_Htaccess_Manager::get_root_dir() : '';
		$abspath = trailingslashit( wp_normalize_path( ABSPATH ) );

		// get_home_path() can degrade to "/" with an unusual SCRIPT_FILENAME
		// (WP-CLI): never write to the filesystem root because of that.
		if ( '' === $dir || '/' === $dir || ! is_dir( $dir ) || 0 !== strpos( $abspath, $dir ) ) {
			$dir = $abspath;
		}

		return $dir;
	}

	/**
	 * Absolute path of the file, '' when this site cannot place one.
	 *
	 * @return string
	 */
	private function get_file_path() {
		$dir = $this->get_root_dir();

		return '' === $dir ? '' : $dir . self::RELATIVE_PATH;
	}

	/**
	 * The active undo record's data, or null.
	 *
	 * @return array|null
	 */
	private function get_record() {
		if ( ! $this->has_active_backup( $this->get_action() ) ) {
			return null;
		}

		$record = $this->backup->get_active_fix( $this->get_action() );

		if ( ! is_array( $record ) || empty( $record['original_data'] ) || ! is_array( $record['original_data'] ) ) {
			return null;
		}

		return $record['original_data'];
	}

	/**
	 * Active = the file this fix wrote is still there, unchanged.
	 *
	 * @return bool
	 */
	public function is_active() {
		$data = $this->get_record();

		if ( null === $data || empty( $data['hash'] ) || empty( $data['path'] ) ) {
			return false;
		}

		$path = (string) $data['path'];

		if ( ! self::is_security_txt_path( $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}

		return hash_equals( (string) $data['hash'], (string) hash_file( 'sha256', $path ) );
	}

	/**
	 * Whether a path is a .well-known/security.txt file (guards revert()
	 * against a tampered or stale record).
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	private static function is_security_txt_path( $path ) {
		$path = wp_normalize_path( (string) $path );

		return '' !== $path
			&& false === strpos( $path, '../' )
			&& '/' . self::RELATIVE_PATH === substr( $path, -strlen( '/' . self::RELATIVE_PATH ) );
	}

	/**
	 * Why the fix cannot run, '' when it can.
	 *
	 * @return string
	 */
	private function blocker() {
		$path = $this->get_file_path();

		if ( '' === $path ) {
			if ( is_multisite() && ! is_main_site() ) {
				return __( 'security.txt belongs at the root of the host, which this network site shares with the main site. Create it from the network\'s main site.', 'technical-site-auditor' );
			}

			return __( 'This site lives in a sub-directory, but security.txt must be at the root of the host (/.well-known/security.txt), outside this WordPress installation. Create the file there by hand.', 'technical-site-auditor' );
		}

		if ( '' === self::contact_address() ) {
			return __( 'No valid contact address: set a security contact under Settings → Advanced (or a valid admin e-mail under Settings → General).', 'technical-site-auditor' );
		}

		if ( file_exists( $path ) ) {
			return sprintf(
				/* translators: %s: file path. */
				__( 'A security.txt file already exists (%s). It is never overwritten; edit it by hand.', 'technical-site-auditor' ),
				$path
			);
		}

		$dir = dirname( $path );

		if ( is_dir( $dir ) ? ! wp_is_writable( $dir ) : ! wp_is_writable( dirname( $dir ) ) ) {
			return sprintf(
				/* translators: %s: directory path. */
				__( 'The web root is not writable, so the file could not be created (%s). Create .well-known/security.txt by hand (see the issue\'s How to fix).', 'technical-site-auditor' ),
				is_dir( $dir ) ? $dir : dirname( $dir )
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
		return '' === $this->blocker();
	}

	/**
	 * Why can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return $this->blocker();
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$blocker = $this->blocker();

		if ( '' !== $blocker ) {
			return array(
				'success' => false,
				'message' => $blocker,
			);
		}

		$path    = $this->get_file_path();
		$dir     = dirname( $path );
		$address = self::contact_address();
		$content = self::build_content( $address, time() + YEAR_IN_SECONDS, get_locale() );

		if ( '' === $content ) {
			return array(
				'success' => false,
				'message' => __( 'The contact address cannot be written to security.txt. Set a plain e-mail address under Settings → Advanced.', 'technical-site-auditor' ),
			);
		}

		$created_dir = false;

		if ( ! is_dir( $dir ) ) {
			if ( ! wp_mkdir_p( $dir ) ) {
				return array(
					'success' => false,
					'message' => sprintf(
						/* translators: %s: directory path. */
						__( 'Could not create the directory %s.', 'technical-site-auditor' ),
						$dir
					),
				);
			}

			$created_dir = true;
		}

		// Exclusive create: fails when a file appeared in the meantime, so an
		// existing security.txt can never be overwritten.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- needs mode "x"; WP_Filesystem has no exclusive create.
		$handle = @fopen( $path, 'x' );

		if ( false === $handle ) {
			if ( $created_dir ) {
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- only removes the empty directory created above.
			}

			return array(
				'success' => false,
				'message' => __( 'security.txt could not be created (the file already exists or the directory is not writable). Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$written = fwrite( $handle, $content );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $handle );

		if ( strlen( $content ) !== $written ) {
			$this->remove_file( $path, $created_dir );

			return array(
				'success' => false,
				'message' => __( 'security.txt could not be written completely, so it was removed again.', 'technical-site-auditor' ),
			);
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_name(),
			array(
				'path'        => $path,
				'hash'        => hash( 'sha256', $content ),
				'created_dir' => $created_dir,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			$this->remove_file( $path, $created_dir );

			return array(
				'success' => false,
				'message' => __( 'Failed to create the undo record, so security.txt was removed again.', 'technical-site-auditor' ),
			);
		}

		self::flush_active_actions();

		$result = array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: 1: e-mail address, 2: date. */
				__( 'security.txt created with the contact %1$s. It is valid until %2$s: undo and apply this fix again before then to renew it. It can be removed from Fixes → Applied & history as long as the file is not edited.', 'technical-site-auditor' ),
				$address,
				wp_date( get_option( 'date_format' ), time() + YEAR_IN_SECONDS )
			),
			'backup_id' => $backup_id,
		);

		// One probe per apply: the fixer manager asks verify_effect() again
		// right after this, and gets the answer remembered here.
		$this->verified_once = array( $this->verify_effect() );

		if ( false === $this->verified_once[0] ) {
			$result['warning'] = __( 'The file was written, but the server does not serve it at /.well-known/security.txt. Many nginx configurations block paths that start with a dot: allow /.well-known/ in the server configuration (location ^~ /.well-known/ { allow all; }), or ask your host.', 'technical-site-auditor' );
		}

		return $result;
	}

	/**
	 * The probe apply() just made, as array( result ), for the one
	 * verify_effect() call that follows it. Null otherwise.
	 *
	 * @var array|null
	 */
	private $verified_once = null;

	/**
	 * Whether the server serves the file this fix wrote.
	 *
	 * @return bool|null True/false, null when the request failed.
	 */
	public function verify_effect() {
		if ( is_array( $this->verified_once ) ) {
			$answer              = $this->verified_once[0];
			$this->verified_once = null;

			return $answer;
		}

		$path = $this->get_file_path();

		if ( '' === $path || ! is_file( $path ) ) {
			return null;
		}

		$page = $this->fetch_front( home_url( '/' . self::RELATIVE_PATH ) );

		if ( null === $page || in_array( (int) $page['status'], array( 0, 401, 429, 500, 502, 503, 504 ), true ) ) {
			return null;
		}

		return 200 === (int) $page['status'] && (bool) preg_match( '/^Contact:\s*\S/mi', (string) $page['body'] );
	}

	/**
	 * Delete the file (and the directory this fix created, when empty).
	 *
	 * @param string $path        File path.
	 * @param bool   $created_dir Whether apply() created .well-known/.
	 * @return bool Whether the file is gone.
	 */
	private function remove_file( $path, $created_dir ) {
		if ( file_exists( $path ) ) {
			wp_delete_file( $path );
		}

		if ( file_exists( $path ) ) {
			return false;
		}

		$dir = dirname( $path );

		if ( $created_dir && is_dir( $dir ) ) {
			$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( is_array( $entries ) && array() === array_diff( $entries, array( '.', '..' ) ) ) {
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- empty directory created by this fix.
			}
		}

		return true;
	}

	/**
	 * Revert the fix: delete the file, but only while it is exactly what
	 * this fix wrote.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$path = ( is_array( $backup_data ) && isset( $backup_data['path'] ) ) ? (string) $backup_data['path'] : '';
		$hash = ( is_array( $backup_data ) && isset( $backup_data['hash'] ) ) ? (string) $backup_data['hash'] : '';

		// No undo record: nothing proves a file is ours, so nothing is touched.
		if ( '' === $path || '' === $hash || ! self::is_security_txt_path( $path ) ) {
			return array(
				'success' => false,
				'message' => __( 'There is no undo record for security.txt, so nothing was changed. If you want the file gone, delete .well-known/security.txt by hand.', 'technical-site-auditor' ),
			);
		}

		self::flush_active_actions();

		if ( ! file_exists( $path ) ) {
			return array(
				'success' => true,
				'message' => __( 'security.txt no longer exists. Nothing to remove.', 'technical-site-auditor' ),
			);
		}

		if ( ! is_file( $path ) || ! is_readable( $path ) || ! hash_equals( $hash, (string) hash_file( 'sha256', $path ) ) ) {
			return array(
				'success' => false,
				'message' => __( 'security.txt has been edited since this fix wrote it, so it was left untouched. Delete it by hand if you no longer want it.', 'technical-site-auditor' ),
			);
		}

		if ( ! $this->remove_file( $path, ! empty( $backup_data['created_dir'] ) ) ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to delete security.txt.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'The security.txt file this fix created was removed.', 'technical-site-auditor' ),
		);
	}
}
