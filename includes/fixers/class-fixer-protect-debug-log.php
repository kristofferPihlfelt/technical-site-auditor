<?php
/**
 * Protect Debug Log Fixer.
 *
 * Denies HTTP access to the PHP debug log with a WTSA section in the
 * .htaccess of the log's directory, written through WTSA_Htaccess_Manager:
 * wp-content/.htaccess for the default wp-content/debug.log, plus the
 * directory of a custom WP_DEBUG_LOG path when that path lies inside the web
 * root (outside it, the file cannot be downloaded anyway).
 *
 * After writing, every log file that exists is requested over HTTP; if one
 * is still served, the rules are removed again and the fix fails with the
 * reason (the server ignores .htaccess there). Section name "Protect
 * debug.log" is the one 3.2 used, so a 3.2 block is recognised and replaced.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Protect_Debug_Log class.
 */
class WTSA_Fixer_Protect_Debug_Log extends WTSA_Fixer_Base {

	/**
	 * Section name.
	 *
	 * @var string
	 */
	const SECTION = 'Protect debug.log';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'protect_debug_log';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Protect Debug Log', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Deny downloads of the PHP debug log (wp-content/debug.log, and a custom WP_DEBUG_LOG file inside the web root) with an .htaccess rule (Apache/LiteSpeed). The log keeps being written. Best practice is still to move the log outside the web root or turn WP_DEBUG_LOG off on a live site.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Deny public downloads of debug.log via .htaccess (Apache/LiteSpeed only); verified after writing.', 'technical-site-auditor' );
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
		return array( 'debug_log_public' );
	}

	/**
	 * No option: the state is the .htaccess section(s).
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
		return array( 'wtsa_protect_debug_log' );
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
	 * Revert only removes our own marked sections.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Directories to protect and the log file names in each.
	 *
	 * @return array<string,string[]> Absolute directory => file names.
	 */
	private function targets() {
		$content = untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$targets = array( $content => array( 'debug.log' ) );

		if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) && '' !== WP_DEBUG_LOG && ! in_array( strtolower( WP_DEBUG_LOG ), array( '1', 'true' ), true ) ) {
			$path = wp_normalize_path( WP_DEBUG_LOG );
			$dir  = untrailingslashit( dirname( $path ) );
			$name = basename( $path );

			if ( $this->is_web_path( $path ) && is_dir( $dir ) && '' !== $name ) {
				if ( ! isset( $targets[ $dir ] ) ) {
					$targets[ $dir ] = array();
				}

				if ( ! in_array( $name, $targets[ $dir ], true ) ) {
					$targets[ $dir ][] = $name;
				}
			}
		}

		return $targets;
	}

	/**
	 * Web-root directories (ABSPATH and the home path).
	 *
	 * @return string[]
	 */
	private function web_roots() {
		return array_values(
			array_unique(
				array(
					trailingslashit( wp_normalize_path( ABSPATH ) ),
					trailingslashit( WTSA_Htaccess_Manager::get_root_dir() ),
				)
			)
		);
	}

	/**
	 * Whether a path lies inside a web root.
	 *
	 * @param string $path Absolute path.
	 * @return bool
	 */
	private function is_web_path( $path ) {
		foreach ( $this->web_roots() as $root ) {
			if ( 0 === strpos( $path, $root ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Public URL of a file inside a web root, or ''.
	 *
	 * @param string $path Absolute path.
	 * @return string
	 */
	private function path_to_url( $path ) {
		$abspath = trailingslashit( wp_normalize_path( ABSPATH ) );
		$home    = trailingslashit( WTSA_Htaccess_Manager::get_root_dir() );

		if ( 0 === strpos( $path, $abspath ) ) {
			return site_url( '/' . ltrim( substr( $path, strlen( $abspath ) ), '/' ) );
		}

		if ( 0 === strpos( $path, $home ) ) {
			return home_url( '/' . ltrim( substr( $path, strlen( $home ) ), '/' ) );
		}

		return '';
	}

	/**
	 * Active = our section in every target directory, on a server that reads it.
	 *
	 * @return bool
	 */
	public function is_active() {
		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			return false;
		}

		foreach ( array_keys( $this->targets() ) as $dir ) {
			if ( ! $htaccess->has_section( self::SECTION, array( 'path' => $dir ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The equivalent server configuration for servers that ignore .htaccess.
	 *
	 * @return string
	 */
	private function server_config_hint() {
		return sprintf(
			/* translators: 1: detected server type, 2: nginx configuration snippet */
			__( 'Denying access to a file is the web server\'s job, not PHP\'s, so this cannot be done from WordPress (detected server: %1$s). On nginx, add this to your server block: %2$s', 'technical-site-auditor' ),
			WTSA_Htaccess_Manager::instance()->detect_server(),
			WTSA_Htaccess_Manager::nginx_snippet( 'debug_log' )
		);
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - the debug log is protected by .htaccess.', 'technical-site-auditor' );
		}

		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			return __( 'Not supported', 'technical-site-auditor' ) . ' - ' . $this->server_config_hint();
		}

		foreach ( array_keys( $this->targets() ) as $dir ) {
			$support = $htaccess->check_support( array( 'path' => $dir ) );

			if ( empty( $support['supported'] ) ) {
				return $support['reason'];
			}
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
	 * Rules for one directory.
	 *
	 * @param string[] $names File names.
	 * @return string
	 */
	private function rules( array $names ) {
		$quoted = array_map(
			static function ( $name ) {
				return preg_quote( $name, '/' );
			},
			$names
		);

		$rules  = '<FilesMatch "^(' . implode( '|', $quoted ) . ')$">' . "\n";
		$rules .= "\t<IfModule mod_authz_core.c>\n";
		$rules .= "\t\tRequire all denied\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "\t<IfModule !mod_authz_core.c>\n";
		$rules .= "\t\tOrder deny,allow\n";
		$rules .= "\t\tDeny from all\n";
		$rules .= "\t</IfModule>\n";
		$rules .= '</FilesMatch>';

		return $rules;
	}

	/**
	 * Remove our section from the given directories.
	 *
	 * @param string[] $dirs Directories.
	 * @return true|WP_Error
	 */
	private function remove_from( array $dirs ) {
		$htaccess = WTSA_Htaccess_Manager::instance();

		foreach ( $dirs as $dir ) {
			$result = $htaccess->remove_rules( self::SECTION, array( 'path' => $dir ) );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		return true;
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
		$targets    = $this->targets();
		$written    = array();
		$unverified = false;

		foreach ( $targets as $dir => $names ) {
			$result = $htaccess->add_rules( $this->rules( $names ), self::SECTION, array( 'path' => $dir ) );

			if ( is_wp_error( $result ) ) {
				$this->remove_from( $written );

				return array(
					'success' => false,
					'message' => $result->get_error_message(),
				);
			}

			$unverified = $unverified || 'unverified' === $result;
			$written[]  = $dir;
		}

		// Request every existing log file: it must no longer be served.
		$checked  = 0;
		$verified = array();

		foreach ( $targets as $dir => $names ) {
			foreach ( $names as $name ) {
				$path = $dir . '/' . $name;
				$url  = $this->path_to_url( $path );

				if ( '' === $url || ! file_exists( $path ) ) {
					continue;
				}

				$response = wp_remote_get(
					$url,
					array(
						'timeout'             => 10,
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
				++$checked;

				// LiteSpeed applies a changed .htaccess a moment later: ask
				// again before deciding that the server ignores the rule.
				if ( 200 === $status || 206 === $status ) {
					$htaccess->retry_until(
						static function () use ( &$status, $url ) {
							$again = wp_remote_get(
								$url,
								array(
									'timeout'             => 10,
									'sslverify'           => false,
									'redirection'         => 0,
									'limit_response_size' => 1024,
									'headers'             => array( 'Range' => 'bytes=0-511' ),
								)
							);

							if ( is_wp_error( $again ) ) {
								return false;
							}

							$status = (int) wp_remote_retrieve_response_code( $again );

							return 200 !== $status && 206 !== $status;
						}
					);
				}

				if ( 200 === $status || 206 === $status ) {
					$this->remove_from( $written );

					return array(
						'success' => false,
						'message' => sprintf(
							/* translators: 1: URL of the log file, 2: nginx configuration snippet */
							__( 'The rule was written, but %1$s could still be downloaded, so this server ignores .htaccess in that directory (typically AllowOverride None). The rule was removed again. Move the log outside the web root (WP_DEBUG_LOG set to an absolute path) or ask your host to deny it in the server configuration. On nginx: %2$s', 'technical-site-auditor' ),
							$url,
							WTSA_Htaccess_Manager::nginx_snippet( 'debug_log' )
						),
					);
				}

				$verified[] = $url . ' (HTTP ' . $status . ')';
			}
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'section' => self::SECTION,
				'dirs'    => $written,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			$this->remove_from( $written );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'The debug log is now protected from downloads by .htaccess.', 'technical-site-auditor' );

		if ( ! empty( $verified ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of URLs with status codes */
				__( 'Verified: %s.', 'technical-site-auditor' ),
				implode( ', ', $verified )
			);
		} elseif ( $unverified ) {
			$message .= ' ' . __( 'The block could not be verified (loopback requests appear to be blocked on this server); open the log URL in a private window and confirm it returns 403.', 'technical-site-auditor' );
		} elseif ( 0 === $checked ) {
			$message .= ' ' . __( 'No log file exists yet, so the block could not be tested; it applies as soon as one is written.', 'technical-site-auditor' );
		}

		$message .= ' ' . __( 'A log that was public may already have been downloaded: delete it if it contains anything sensitive. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * A missing section is success with nothing to do - never a whole-file
	 * restore (that wiped other plugins' rules in 3.2).
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$dirs = ( is_array( $backup_data ) && ! empty( $backup_data['dirs'] ) && is_array( $backup_data['dirs'] ) )
			? $backup_data['dirs']
			: array_keys( $this->targets() );

		$dirs[] = untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) );
		$dirs   = array_values( array_unique( array_map( 'untrailingslashit', array_map( 'wp_normalize_path', $dirs ) ) ) );

		$result = $this->remove_from( $dirs );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		delete_option( 'wtsa_protect_debug_log' );

		return array(
			'success' => true,
			'message' => __( 'The debug log protection was removed from .htaccess; the log can be downloaded again if it exists. Everything else in the file was left as it was.', 'technical-site-auditor' ),
		);
	}
}
