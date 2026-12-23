<?php
/**
 * Block PHP Uploads Fixer.
 *
 * Denies PHP execution in the uploads directory with a WTSA section in
 * uploads/.htaccess, written through WTSA_Htaccess_Manager (atomic write,
 * section hash, file backup). On multisite, a super admin writes it to the
 * main site's uploads directory, which contains every sub-site's
 * sites/<id>/ folder, so one rule covers the network.
 *
 * After writing, a uniquely named harmless .php file is placed in uploads and
 * requested: it must be refused (or served as source), and an existing image
 * must still load. Otherwise the section is removed again and the fix fails
 * with the reason. The undo record is only written for a change that stayed.
 *
 * The section name is the one 3.2 used ("# BEGIN WTSA Block PHP Uploads"), so
 * a 3.2 block is recognised, replaced on re-apply and removed on undo.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_Php_Uploads class.
 */
class WTSA_Fixer_Block_Php_Uploads extends WTSA_Fixer_Base {

	/**
	 * Section name in uploads/.htaccess.
	 *
	 * @var string
	 */
	const SECTION = 'Block PHP Uploads';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_php_uploads';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Block PHP in Uploads', 'technical-site-auditor' );
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return $this->get_name();
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Deny execution of PHP files in the uploads folder with an .htaccess rule (Apache/LiteSpeed), including disguised names such as file.php.jpg. Images and documents are not affected. This limits the damage if a malicious file is ever uploaded; it does not replace keeping plugins updated.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Deny PHP execution in the uploads folder via .htaccess (Apache/LiteSpeed only); tested with a temporary file after writing.', 'technical-site-auditor' );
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
		return array( 'uploads_php_execution' );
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
	 * The fix lives in uploads/.htaccess.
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
	 * The uploads base directory and URL the rule goes into.
	 *
	 * Multisite: the main site's uploads directory (it contains sites/<id>/).
	 *
	 * @return array{dir:string,url:string,error:string}
	 */
	private function uploads() {
		$switched = false;

		if ( is_multisite() && function_exists( 'get_main_site_id' ) && get_current_blog_id() !== get_main_site_id() ) {
			switch_to_blog( get_main_site_id() );
			$switched = true;
		}

		$uploads = wp_get_upload_dir();

		if ( $switched ) {
			restore_current_blog();
		}

		return array(
			'dir'   => empty( $uploads['basedir'] ) ? '' : untrailingslashit( wp_normalize_path( $uploads['basedir'] ) ),
			'url'   => empty( $uploads['baseurl'] ) ? '' : untrailingslashit( $uploads['baseurl'] ),
			'error' => empty( $uploads['error'] ) ? '' : (string) $uploads['error'],
		);
	}

	/**
	 * Manager options for uploads/.htaccess.
	 *
	 * @return array
	 */
	private function opts() {
		$uploads = $this->uploads();

		return array( 'path' => $uploads['dir'] );
	}

	/**
	 * Whether our section is present (says nothing about effect).
	 *
	 * @return bool
	 */
	private function has_marker() {
		$opts = $this->opts();

		return '' !== $opts['path'] && WTSA_Htaccess_Manager::instance()->has_section( self::SECTION, $opts );
	}

	/**
	 * Check if fix is currently active.
	 *
	 * The marker alone is not enough: .htaccess is only read by Apache and
	 * LiteSpeed. After a migration to nginx the marker survives while the
	 * uploads directory is wide open again.
	 *
	 * @return bool
	 */
	public function is_active() {
		return WTSA_Htaccess_Manager::instance()->is_apache() && $this->has_marker();
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - PHP execution is blocked in the uploads folder.', 'technical-site-auditor' );
		}

		$htaccess = WTSA_Htaccess_Manager::instance();

		if ( ! $htaccess->is_apache() ) {
			if ( $this->has_marker() ) {
				return sprintf(
					/* translators: 1: detected server type, 2: nginx configuration snippet */
					__( 'Not protected - an .htaccess block from this plugin is still in the uploads folder, but this server (%1$s) does not read .htaccess files, so PHP execution is NOT blocked. The server decides whether to run an uploaded file long before WordPress is reached, so add the rule to the server configuration instead. On nginx: %2$s', 'technical-site-auditor' ),
					$htaccess->detect_server(),
					WTSA_Htaccess_Manager::nginx_snippet( 'uploads_php' )
				);
			}

			return sprintf(
				/* translators: 1: detected server type, 2: nginx configuration snippet */
				__( 'Not supported - .htaccess rules need Apache or LiteSpeed (detected server: %1$s). The server decides whether to run an uploaded file long before WordPress is reached, so this cannot be done from PHP. On nginx, add this to your server block instead: %2$s', 'technical-site-auditor' ),
				$htaccess->detect_server(),
				WTSA_Htaccess_Manager::nginx_snippet( 'uploads_php' )
			);
		}

		$uploads = $this->uploads();

		if ( '' !== $uploads['error'] || '' === $uploads['dir'] ) {
			return __( 'The uploads directory could not be determined.', 'technical-site-auditor' );
		}

		$support = $htaccess->check_support( array( 'path' => $uploads['dir'] ) );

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

		$htaccess = WTSA_Htaccess_Manager::instance();
		$opts     = $this->opts();

		// Both Apache 2.4 (mod_authz_core) and 2.2 syntaxes, each properly
		// guarded, scoped to PHP-family extensions only so images and other
		// uploads are never affected.
		//
		// The extension group is followed by (\.|$) rather than just $: with
		// mod_mime, "evil.php.jpg" is still handed to the PHP handler because
		// Apache matches every extension in the chain, and a $-anchored
		// pattern would let that file straight through.
		$rules  = "<FilesMatch \"\\.ph(p[0-9]?|tml|ps|t|ar)(\\.|$)\">\n";
		$rules .= "\t<IfModule mod_authz_core.c>\n";
		$rules .= "\t\tRequire all denied\n";
		$rules .= "\t</IfModule>\n";
		$rules .= "\t<IfModule !mod_authz_core.c>\n";
		$rules .= "\t\tOrder deny,allow\n";
		$rules .= "\t\tDeny from all\n";
		$rules .= "\t</IfModule>\n";
		$rules .= '</FilesMatch>';

		$result = $htaccess->add_rules( $rules, self::SECTION, $opts );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		// Verify the rules deny PHP execution and that uploads still load.
		$health = $this->run_health_check();

		if ( ! $health['ok'] ) {
			$htaccess->remove_rules( self::SECTION, $opts );

			if ( 'ineffective' === $health['failure'] ) {
				$message = sprintf(
					/* translators: %s: health check detail */
					__( 'The rules were written but this server ignored them, so they were removed again rather than left behind as false protection. Detail: %s', 'technical-site-auditor' ),
					$health['detail']
				);
			} else {
				$message = sprintf(
					/* translators: %s: health check detail */
					__( 'The change appeared to break uploaded file delivery and was removed again. Detail: %s', 'technical-site-auditor' ),
					$health['detail']
				);
			}

			if ( '' !== $health['leftover'] ) {
				$message .= ' ' . sprintf(
					/* translators: %s: absolute path to the leftover probe file */
					__( 'A temporary test file could not be deleted - please remove it manually: %s', 'technical-site-auditor' ),
					$health['leftover']
				);
			}

			return array(
				'success' => false,
				'message' => $message,
			);
		}

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'section' => self::SECTION,
				'path'    => $opts['path'],
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			$htaccess->remove_rules( self::SECTION, $opts );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'PHP execution is now blocked in the uploads folder. Uploaded images and documents are not affected - only files with PHP extensions (.php, .phtml, .phps, .pht, .phar, and disguised names such as file.php.jpg) are denied.', 'technical-site-auditor' );

		if ( is_multisite() ) {
			$message .= ' ' . __( 'The rule is in the main site\'s uploads folder and covers every site of the network.', 'technical-site-auditor' );
		}

		if ( '' !== $health['detail'] && ( ! empty( $health['verified'] ) || ! empty( $health['unverified'] ) ) ) {
			$message .= ' ' . $health['detail'];
		}

		if ( '' !== $health['leftover'] ) {
			$message .= ' ' . sprintf(
				/* translators: %s: absolute path to the leftover probe file */
				__( 'A temporary test file could not be deleted - please remove it manually: %s', 'technical-site-auditor' ),
				$health['leftover']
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
	 * Build a health check result with all keys present.
	 *
	 * @param array $args Values overriding the defaults.
	 * @return array
	 */
	private function health_result( $args = array() ) {
		return array_merge(
			array(
				'ok'         => true,
				'failure'    => '',
				'verified'   => false,
				'unverified' => false,
				'detail'     => '',
				'leftover'   => '',
			),
			$args
		);
	}

	/**
	 * Post-write health check.
	 *
	 * Two questions matter after writing the rules: are PHP files in uploads
	 * really refused, and do normal uploads still get served?
	 *
	 * The first is answered with a real probe. A uniquely named, harmless .php
	 * file is written into the uploads directory and fetched over HTTP:
	 * a 403/401 means the deny rules work; a 200 whose body still contains the
	 * literal "<?php" means the file was handed out as source instead of being
	 * executed, which is equally safe; a 200 without it means the server ran
	 * the file and is ignoring our .htaccess (AllowOverride None, or a server
	 * that never reads .htaccess), so the rules are worthless and get rolled
	 * back instead of being left behind as false protection. Any 5xx means the
	 * rules broke the directory and must be rolled back.
	 *
	 * The probe file is deleted on every path before this method returns - the
	 * deletion sits in a finally block, so it also runs when the response
	 * checks bail out early or throw.
	 *
	 * When the probe cannot be written at all, the old (much weaker) delivery
	 * check is used instead and the result is flagged unverified so apply()
	 * can say so honestly rather than claiming a verified block.
	 *
	 * @return array {
	 *     @type bool   $ok         Whether the check passed.
	 *     @type string $failure    Failure kind when not ok: 'broken' or 'ineffective'.
	 *     @type bool   $verified   True when the probe positively confirmed the block.
	 *     @type bool   $unverified True when the block could not be confirmed.
	 *     @type string $detail     Human-readable detail.
	 *     @type string $leftover   Path of a probe file that could not be deleted.
	 * }
	 */
	private function run_health_check() {
		$probe = $this->write_probe_file();

		if ( false === $probe ) {
			$result = $this->run_delivery_check();

			if ( $result['ok'] ) {
				$result['verified']   = false;
				$result['unverified'] = true;
				$result['detail']     = __( 'Note: the block could not be verified because a temporary test file could not be written to the uploads folder. Please confirm manually that PHP files there are refused.', 'technical-site-auditor' );
			}

			return $result;
		}

		try {
			$result = $this->check_probe_response( $probe['url'] );

			// LiteSpeed applies a new .htaccess a moment later: ask again
			// before deciding that the server ignores the file.
			if ( ! $result['ok'] && isset( $result['failure'] ) && 'ineffective' === $result['failure'] ) {
				WTSA_Htaccess_Manager::instance()->retry_until(
					function () use ( &$result, $probe ) {
						$result = $this->check_probe_response( $probe['url'] );

						return $result['ok'];
					}
				);
			}

			// Only worth checking delivery when the rules are in force: a
			// mis-scoped block would deny images as well as PHP files.
			if ( $result['ok'] && $result['verified'] ) {
				$delivery = $this->run_delivery_check();

				if ( ! $delivery['ok'] ) {
					$result = $delivery;
				}
			}
		} finally {
			// Runs on every path, including early returns and exceptions.
			$leftover = $this->delete_probe_file( $probe['path'] ) ? '' : $probe['path'];
		}

		$result['leftover'] = $leftover;

		return $result;
	}

	/**
	 * Write the temporary PHP probe file into the uploads directory.
	 *
	 * @return array|false Array with 'path' and 'url', or false when the probe
	 *                     could not be written.
	 */
	private function write_probe_file() {
		$uploads = wp_get_upload_dir();

		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) || empty( $uploads['baseurl'] ) ) {
			return false;
		}

		$dir = untrailingslashit( $uploads['basedir'] );

		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return false;
		}

		// Random name so a stale probe can never be mistaken for anything
		// else and two parallel runs cannot collide.
		$name = 'wtsa-probe-' . wp_generate_password( 12, false ) . '.php';
		$path = $dir . '/' . $name;

		// Harmless content: echoes one fixed marker and nothing else.
		$written = file_put_contents( $path, "<?php echo 'WTSA-PROBE-EXECUTED';\n", LOCK_EX );

		if ( false === $written ) {
			$this->delete_probe_file( $path );
			return false;
		}

		return array(
			'path' => $path,
			'url'  => trailingslashit( $uploads['baseurl'] ) . $name,
		);
	}

	/**
	 * Fetch the probe over HTTP and interpret the response.
	 *
	 * @param string $url Probe URL.
	 * @return array Health result.
	 */
	private function check_probe_response( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'sslverify'   => false,
				'redirection' => 0,
			)
		);

		if ( is_wp_error( $response ) ) {
			return $this->health_result(
				array(
					'unverified' => true,
					'detail'     => __( 'Note: the block could not be verified (loopback HTTP requests appear to be blocked on this server). Please confirm manually that PHP files in the uploads folder are refused, and revert this fix if images stop loading.', 'technical-site-auditor' ),
				)
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );

		if ( $status >= 500 ) {
			return $this->health_result(
				array(
					'ok'      => false,
					'failure' => 'broken',
					'detail'  => sprintf(
						/* translators: %d: HTTP status code */
						__( 'The server returned HTTP %d for a file in the uploads folder, so the new .htaccess rules broke it.', 'technical-site-auditor' ),
						$status
					),
				)
			);
		}

		// Denied outright - exactly what the rules are meant to do.
		if ( 403 === $status || 401 === $status ) {
			return $this->health_result(
				array(
					'verified' => true,
					'detail'   => sprintf(
						/* translators: %d: HTTP status code */
						__( 'Verified: a temporary PHP test file placed in the uploads folder was refused by the server (HTTP %d), and the test file was deleted again.', 'technical-site-auditor' ),
						$status
					),
				)
			);
		}

		if ( 200 === $status ) {
			// Source handed out verbatim: PHP never ran, so this is safe too.
			if ( false !== strpos( $body, '<?php' ) ) {
				return $this->health_result(
					array(
						'verified' => true,
						'detail'   => __( 'Verified: a temporary PHP test file placed in the uploads folder was handed out as plain source instead of being executed, and the test file was deleted again.', 'technical-site-auditor' ),
					)
				);
			}

			return $this->health_result(
				array(
					'ok'      => false,
					'failure' => 'ineffective',
					'detail'  => sprintf(
						/* translators: %s: nginx configuration snippet */
						__( 'A temporary PHP test file in the uploads folder was still executed by the server, so the .htaccess rules are being ignored (typically AllowOverride None, or a server that does not read .htaccess at all). Ask your host to deny PHP execution under wp-content/uploads in the server configuration instead. On nginx: %s', 'technical-site-auditor' ),
						WTSA_Htaccess_Manager::nginx_snippet( 'uploads_php' )
					),
				)
			);
		}

		// 404 and everything else: uploads are probably served by a CDN or
		// from outside this document root, so the probe proves nothing.
		return $this->health_result(
			array(
				'unverified' => true,
				'detail'     => sprintf(
					/* translators: %d: HTTP status code */
					__( 'Note: the block could not be verified - a temporary test file in the uploads folder answered with HTTP %d, so uploads may be served by a CDN or from another location. Please confirm manually that PHP files there are refused.', 'technical-site-auditor' ),
					$status
				),
			)
		);
	}

	/**
	 * Delete the probe file.
	 *
	 * @param string $path Absolute path to the probe file.
	 * @return bool True when the file is gone.
	 */
	private function delete_probe_file( $path ) {
		clearstatcache( true, $path );

		if ( ! file_exists( $path ) ) {
			return true;
		}

		wp_delete_file( $path );

		clearstatcache( true, $path );

		return ! file_exists( $path );
	}

	/**
	 * Uploads delivery check.
	 *
	 * Fetches an existing uploaded image when one exists. Our deny rules can
	 * only ever produce 403 responses, so for an existing image both 403 and
	 * any 5xx trigger rollback (404 = file missing on disk, not our doing).
	 * When no attachment exists, the uploads base URL is fetched and 403/404
	 * are acceptable (directory listing is usually denied) - only 5xx fails.
	 *
	 * @return array Health result.
	 */
	private function run_delivery_check() {
		$test_url       = '';
		$image_specific = false;

		$attachments = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'numberposts'    => 1,
				'fields'         => 'ids',
			)
		);

		if ( ! empty( $attachments ) ) {
			$url = wp_get_attachment_url( $attachments[0] );
			if ( $url ) {
				$test_url       = $url;
				$image_specific = true;
			}
		}

		if ( '' === $test_url ) {
			$uploads  = wp_get_upload_dir();
			$test_url = trailingslashit( $uploads['baseurl'] );
		}

		$response = wp_remote_get(
			$test_url,
			array(
				'timeout'   => 15,
				'sslverify' => false,
			)
		);

		if ( is_wp_error( $response ) ) {
			// Loopback blocked - written but unverifiable. Do not roll back.
			return $this->health_result(
				array(
					'unverified' => true,
					'detail'     => __( 'Note: uploaded file delivery could not be verified (loopback HTTP requests appear to be blocked on this server). If images stop loading, revert this fix.', 'technical-site-auditor' ),
				)
			);
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status >= 500 ) {
			return $this->health_result(
				array(
					'ok'      => false,
					'failure' => 'broken',
					'detail'  => sprintf(
						/* translators: %d: HTTP status code */
						__( 'Server returned HTTP %d for an uploads URL.', 'technical-site-auditor' ),
						$status
					),
				)
			);
		}

		if ( $image_specific && 403 === $status ) {
			return $this->health_result(
				array(
					'ok'      => false,
					'failure' => 'broken',
					'detail'  => __( 'An existing uploaded image returned HTTP 403 after the change.', 'technical-site-auditor' ),
				)
			);
		}

		return $this->health_result();
	}

	/**
	 * Revert the fix.
	 *
	 * Removes only our section. A missing section is success with nothing to
	 * do - never a whole-file restore.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$opts = ( is_array( $backup_data ) && ! empty( $backup_data['path'] ) && is_string( $backup_data['path'] ) )
			? array( 'path' => $backup_data['path'] )
			: $this->opts();

		// 3.2 records stored the file, not the directory.
		if ( is_array( $backup_data ) && empty( $backup_data['path'] ) && ! empty( $backup_data['file_path'] ) && is_string( $backup_data['file_path'] ) ) {
			$opts = array( 'path' => dirname( wp_normalize_path( $backup_data['file_path'] ) ) );
		}

		$result = WTSA_Htaccess_Manager::instance()->remove_rules( self::SECTION, $opts );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		if ( 'absent' === $result ) {
			return array(
				'success' => true,
				'message' => __( 'The PHP block was no longer in the uploads .htaccess, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		return array(
			'success' => true,
			'message' => __( 'The PHP execution block was removed from the uploads folder. Everything else in its .htaccess was left as it was.', 'technical-site-auditor' ),
		);
	}
}
