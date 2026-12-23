<?php
/**
 * Fixer: Block Sensitive Files.
 *
 * Adds a WTSA section to the root .htaccess (through WTSA_Htaccess_Manager)
 * that refuses files which must never be public:
 *
 * - by pattern, anywhere below the root: .env*, .git* files, database dumps
 *   (.sql, .sql.gz), backup copies (.bak .old .orig .save .swp, names ending
 *   in ~) and wp-config copies (wp-config.php.*, wp-config.bak/.old);
 * - the .git directory (RedirectMatch 404, because <FilesMatch> only sees
 *   file names such as HEAD);
 * - by exact URL, only at the web root: phpinfo.php, info.php,
 *   php_info.php and adminer*.php files that exist there when the fix is
 *   applied. They are not matched by pattern, because a plugin may
 *   legitimately ship a file called info.php.
 *
 * After writing, every candidate file that exists on disk is requested; if
 * one is still served, the section is removed again and the fix fails with
 * the reason. Blocking is a safety net: the message tells the user to delete
 * the files and rotate exposed secrets.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_Sensitive_Files class.
 */
class WTSA_Fixer_Block_Sensitive_Files extends WTSA_Fixer_Base {

	/**
	 * Section name in the root .htaccess.
	 *
	 * @var string
	 */
	const SECTION = 'Block Sensitive Files';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_sensitive_files';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Block Sensitive Files', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add .htaccess rules (Apache/LiteSpeed) that refuse .env files, Git metadata, database dumps (.sql), backup copies (.bak, .old, .orig, .save, .swp, ~) and wp-config.php copies, plus phpinfo and Adminer files found in the web root. This is a safety net: delete such files from the server, and change any password or key they contained.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Refuse downloads of .env, .git, .sql dumps, backup copies and wp-config copies via .htaccess (Apache/LiteSpeed only).', 'technical-site-auditor' );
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
		return array( 'sensitive_files_exposed' );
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
	 * The fix lives in .htaccess.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		return true;
	}

	/**
	 * Revert only removes our own marked section.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Active = our section is in an .htaccess this server reads.
	 *
	 * @return bool
	 */
	public function is_active() {
		$htaccess = WTSA_Htaccess_Manager::instance();

		return $htaccess->is_apache() && $htaccess->has_section( self::SECTION );
	}

	/**
	 * Web roots: directory => base URL (ABSPATH and, if different, the home path).
	 *
	 * @return array<string,string>
	 */
	private function roots() {
		$roots = array(
			trailingslashit( wp_normalize_path( ABSPATH ) ) => trailingslashit( site_url( '/' ) ),
		);

		$home = trailingslashit( WTSA_Htaccess_Manager::get_root_dir() );

		if ( ! isset( $roots[ $home ] ) ) {
			$roots[ $home ] = trailingslashit( home_url( '/' ) );
		}

		return $roots;
	}

	/**
	 * Sensitive files present in a web root.
	 *
	 * @return array<int,array{path:string,url:string,name:string,exact:bool}>
	 *               'exact' = blocked by exact URL (phpinfo/adminer).
	 */
	private function find_candidates() {
		$fixed = array(
			'.env',
			'.git/HEAD',
			'.git/config',
			'wp-config.php.bak',
			'wp-config.php.save',
			'wp-config.php.old',
			'wp-config.php.orig',
			'wp-config.php~',
			'wp-config.php.txt',
			'wp-config.bak',
			'wp-config.old',
			'.wp-config.php.swp',
		);
		$exact = array( 'phpinfo.php', 'info.php', 'php_info.php' );
		$found = array();

		foreach ( $this->roots() as $dir => $base_url ) {
			foreach ( array_merge( $fixed, $exact ) as $relative ) {
				if ( @file_exists( $dir . $relative ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir.
					$found[] = array(
						'path'  => $dir . $relative,
						'url'   => $base_url . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) ),
						'name'  => $relative,
						'exact' => in_array( $relative, $exact, true ),
					);
				}
			}

			foreach ( array( '*.sql', '*.sql.gz', 'adminer*.php' ) as $pattern ) {
				$matches = @glob( $dir . $pattern ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

				if ( ! is_array( $matches ) ) {
					continue;
				}

				foreach ( array_slice( $matches, 0, 10 ) as $path ) {
					if ( ! is_file( $path ) ) {
						continue;
					}

					$name    = basename( $path );
					$found[] = array(
						'path'  => wp_normalize_path( $path ),
						'url'   => $base_url . rawurlencode( $name ),
						'name'  => $name,
						'exact' => 'adminer*.php' === $pattern,
					);
				}
			}
		}

		return $found;
	}

	/**
	 * The rules written to .htaccess.
	 *
	 * @param array $candidates Result of find_candidates().
	 * @return string
	 */
	private function rules( array $candidates ) {
		$rules  = '<FilesMatch "(^\.env|^\.git|^\.wp-config\.php\.swp$|\.(sql|sql\.gz|bak|old|orig|save|swp)$|~$|^wp-config\.php\..+$|^wp-config\.(bak|old)$)">' . "\n";
		$rules .= "\t<IfModule mod_authz_core.c>\n";
		$rules .= "\t\tRequire all denied\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "\t<IfModule !mod_authz_core.c>\n";
		$rules .= "\t\tOrder deny,allow\n";
		$rules .= "\t\tDeny from all\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "</FilesMatch>\n";
		$rules .= "<IfModule mod_alias.c>\n";
		$rules .= "\tRedirectMatch 404 /\\.git(/|$)\n";

		$paths = array();

		foreach ( $candidates as $candidate ) {
			if ( empty( $candidate['exact'] ) ) {
				continue;
			}

			$path = (string) wp_parse_url( $candidate['url'], PHP_URL_PATH );

			if ( '' !== $path && ! isset( $paths[ $path ] ) ) {
				$paths[ $path ] = true;
				$rules         .= "\tRedirectMatch 404 ^" . preg_quote( $path, '/' ) . "$\n";
			}
		}

		$rules .= '</IfModule>';

		return $rules;
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - sensitive file types are blocked in .htaccess.', 'technical-site-auditor' );
		}

		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			return sprintf(
				/* translators: %s: detected server type */
				__( 'Not supported - .htaccess rules need Apache or LiteSpeed (detected server: %s). Delete the files from the web root, and block the patterns in the server configuration. On nginx: location ~ /\.(env|git) { deny all; } and location ~* \.(sql|bak|old|orig|save|swp)$ { deny all; } (before the PHP location block).', 'technical-site-auditor' ),
				$htaccess->detect_server()
			);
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

		$htaccess   = WTSA_Htaccess_Manager::instance();
		$candidates = $this->find_candidates();
		$rules      = $this->rules( $candidates );

		// Top of the file: the rules must be seen before any rewrite that
		// would hand the request to WordPress.
		$result = $htaccess->add_rules( $rules, self::SECTION, array( 'position' => 'top' ) );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		$blocked    = array();
		$still      = array();
		$unverified = 'unverified' === $result;
		$probe_list = array_slice( $candidates, 0, 12 );

		// LiteSpeed applies a changed .htaccess a moment later, so a file
		// that is still served is asked for again before the rules are
		// judged ineffective (up to four more rounds, one second apart).
		for ( $round = 0; $round < 5; $round++ ) {
			if ( $round > 0 ) {
				if ( empty( $still ) ) {
					break;
				}

				usleep( 1000000 );

				$probe_list = array_values(
					array_filter(
						$probe_list,
						static function ( $candidate ) use ( $still ) {
							return in_array( $candidate['name'], $still, true );
						}
					)
				);
				$still      = array();
			}

		foreach ( $probe_list as $candidate ) {
			$response = wp_remote_get(
				$candidate['url'],
				array(
					'timeout'             => 5,
					'sslverify'           => false,
					'redirection'         => 0,
					'limit_response_size' => 1024,
					'headers'             => array( 'Range' => 'bytes=0-511' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				$unverified = true;
				continue;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( 200 === $status || 206 === $status ) {
				$still[] = $candidate['name'];
			} else {
				$blocked[] = $candidate['name'];
			}
		}
		}

		if ( ! empty( $still ) && empty( $blocked ) ) {
			$htaccess->remove_rules( self::SECTION );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: list of file names */
					__( 'The rules were written, but %s could still be downloaded, so this server does not apply them (AllowOverride, or a CDN serving the file). The rules were removed again. Delete the files from the web root over SFTP and ask your host to block these patterns.', 'technical-site-auditor' ),
					implode( ', ', $still )
				),
			);
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'section' => self::SECTION,
				'rules'   => $rules,
			),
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

		$message = __( 'Requests for sensitive file types are now refused by .htaccess.', 'technical-site-auditor' );

		if ( ! empty( $blocked ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of file names */
				__( 'Verified as no longer downloadable: %s.', 'technical-site-auditor' ),
				implode( ', ', $blocked )
			);
		} elseif ( $unverified ) {
			$message .= ' ' . __( 'The block could not be verified (loopback requests appear to be blocked on this server).', 'technical-site-auditor' );
		}

		$response = array(
			'success'   => true,
			'message'   => $message . ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);

		$warning = '';

		if ( ! empty( $still ) ) {
			$warning = sprintf(
				/* translators: %s: list of file names */
				__( 'Still downloadable: %s. Delete these files from the server.', 'technical-site-auditor' ),
				implode( ', ', $still )
			) . ' ';
		}

		if ( ! empty( $candidates ) ) {
			$warning .= __( 'Blocking does not undo an exposure that already happened: delete the files from the web root, and if a .env file, wp-config.php copy or database dump was public, change the database password, regenerate the keys and salts and rotate any API keys it contained.', 'technical-site-auditor' );
		}

		if ( '' !== trim( $warning ) ) {
			$response['warning'] = trim( $warning );
		}

		return $response;
	}

	/**
	 * Revert the fix.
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

		if ( 'absent' === $result ) {
			return array(
				'success' => true,
				'message' => __( 'The sensitive-file rules were no longer in .htaccess, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'The sensitive-file rules were removed from .htaccess. Everything else in the file was left as it was.', 'technical-site-auditor' ),
		);
	}
}
