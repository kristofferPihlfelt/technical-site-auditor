<?php
/**
 * Fixer: Remove Deprecated Security Headers.
 *
 * Removes X-XSS-Protection and Expect-CT, two headers that browsers no longer
 * use (X-XSS-Protection's auditor even introduced information leaks):
 *
 * - from PHP: wp_headers filter + header_remove() at the end of send_headers,
 *   which covers headers set by WordPress, themes and plugins;
 * - on Apache/LiteSpeed additionally a WTSA .htaccess section with
 *   Header unset / Header always unset, which covers headers added by other
 *   .htaccess rules (written through WTSA_Htaccess_Manager; skipped with a
 *   note when .htaccess cannot be written).
 *
 * A header added by nginx, the host or a CDN after the response left the
 * server cannot be removed from here; the apply result says so.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Remove_Deprecated_Headers class.
 */
class WTSA_Fixer_Remove_Deprecated_Headers extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix (PHP removal).
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_remove_deprecated_headers';

	/**
	 * .htaccess section name.
	 *
	 * @var string
	 */
	const SECTION = 'Remove Deprecated Headers';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'remove_deprecated_headers';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Remove Deprecated Security Headers', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Stop sending X-XSS-Protection and Expect-CT. Browsers no longer use either header, so nothing loses protection; XSS protection comes from escaping output and a Content-Security-Policy. Removed from WordPress responses, and on Apache/LiteSpeed also from responses that other .htaccess rules decorate. Headers added by nginx, the host or a CDN have to be removed there.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Stop sending the obsolete X-XSS-Protection and Expect-CT headers.', 'technical-site-auditor' );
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
		return array( 'deprecated_security_headers' );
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
	 * State outside the database only when the .htaccess section was written.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		$inspection = WTSA_Htaccess_Manager::instance()->inspect_section( self::SECTION );

		return 'absent' !== $inspection['state'];
	}

	/**
	 * Revert only removes our own section and option.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return $this->is_active()
			? __( 'Already active - X-XSS-Protection and Expect-CT are removed.', 'technical-site-auditor' )
			: '';
	}

	/**
	 * Headers still present on a fresh homepage response.
	 *
	 * @return string[]|null Names still sent (X-XSS-Protection only when not
	 *                       "0"), or null when the request failed.
	 */
	private function remaining_headers() {
		$response = wp_remote_get(
			add_query_arg( 'wtsa-verify', wp_generate_password( 8, false, false ), home_url( '/' ) ),
			array(
				'timeout'     => 15,
				'sslverify'   => false,
				'redirection' => 3,
				'headers'     => array(
					'Cache-Control' => 'no-cache, max-age=0',
					'Pragma'        => 'no-cache',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$left = array();
		$xss  = wp_remote_retrieve_header( $response, 'x-xss-protection' );
		$xss  = is_array( $xss ) ? implode( ', ', $xss ) : (string) $xss;

		if ( '' !== trim( $xss ) && '0' !== trim( $xss ) ) {
			$left[] = 'X-XSS-Protection';
		}

		$ct = wp_remote_retrieve_header( $response, 'expect-ct' );

		if ( '' !== ( is_array( $ct ) ? implode( '', $ct ) : (string) $ct ) ) {
			$left[] = 'Expect-CT';
		}

		return $left;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		update_option( self::OPTION, 1 );

		$htaccess = WTSA_Htaccess_Manager::instance();
		$method   = 'php';
		$notes    = array();

		if ( $htaccess->is_apache() ) {
			$support = $htaccess->check_support();

			if ( ! empty( $support['supported'] ) ) {
				$rules  = "Header unset X-XSS-Protection\n";
				$rules .= "Header always unset X-XSS-Protection\n";
				$rules .= "Header unset Expect-CT\n";
				$rules .= 'Header always unset Expect-CT';

				$result = $htaccess->add_rules( $rules, self::SECTION, array( 'require_module' => 'mod_headers' ) );

				if ( is_wp_error( $result ) ) {
					$notes[] = sprintf(
						/* translators: %s: error message */
						__( 'The .htaccess part could not be added (%s), so only headers sent through WordPress are removed.', 'technical-site-auditor' ),
						$result->get_error_message()
					);
				} else {
					$method = 'htaccess';
				}
			}
		}

		$backup_id = $this->backup->create_backup(
			'htaccess' === $method ? 'file' : 'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'option'  => self::OPTION,
				'method'  => $method,
				'section' => self::SECTION,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			if ( 'htaccess' === $method ) {
				$htaccess->remove_rules( self::SECTION );
			}

			delete_option( self::OPTION );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = 'htaccess' === $method
			? __( 'X-XSS-Protection and Expect-CT are now removed from WordPress responses and, via .htaccess, from other responses Apache sends.', 'technical-site-auditor' )
			: __( 'X-XSS-Protection and Expect-CT are now removed from responses WordPress sends.', 'technical-site-auditor' );

		$left    = $this->remaining_headers();
		$warning = '';

		if ( null === $left ) {
			$notes[] = __( 'The result could not be verified (loopback requests appear to be blocked on this server).', 'technical-site-auditor' );
		} elseif ( empty( $left ) ) {
			$notes[] = __( 'Verified: neither header is sent on the homepage any more.', 'technical-site-auditor' );
		} else {
			$warning = sprintf(
				/* translators: %s: header names */
				__( '%s is still sent. It is added outside WordPress - by nginx, the host or a CDN, or by server configuration that runs after .htaccess - and has to be removed there. A page cache may also still serve an old copy; clear it and re-scan.', 'technical-site-auditor' ),
				implode( ', ', $left )
			);
		}

		if ( ! empty( $notes ) ) {
			$message .= ' ' . implode( ' ', $notes );
		}

		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		$response = array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);

		if ( '' !== $warning ) {
			$response['warning'] = $warning;
		}

		return $response;
	}

	/**
	 * Revert the fix: .htaccess first, then the option.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$htaccess = WTSA_Htaccess_Manager::instance();

		// Also off Apache: a block left in .htaccess after a move to another
		// server would come back to life, untracked, on a move back. The
		// manager removes an unmodified block on any server.
		if ( $htaccess->is_apache() || $htaccess->has_section( self::SECTION ) ) {
			$result = $htaccess->remove_rules( self::SECTION );

			if ( is_wp_error( $result ) ) {
				return array(
					'success' => false,
					'message' => $result->get_error_message() . ' ' . __( 'Nothing was changed.', 'technical-site-auditor' ),
				);
			}
		}

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'X-XSS-Protection and Expect-CT are no longer removed; whatever sets them sends them again.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Drop the two headers from WordPress's header array.
 *
 * @param array $headers Response headers.
 * @return array
 */
function wtsa_filter_deprecated_headers( $headers ) {
	if ( get_option( 'wtsa_remove_deprecated_headers' ) && is_array( $headers ) ) {
		foreach ( array_keys( $headers ) as $name ) {
			if ( in_array( strtolower( (string) $name ), array( 'x-xss-protection', 'expect-ct' ), true ) ) {
				unset( $headers[ $name ] );
			}
		}
	}

	return $headers;
}

/**
 * Remove the two headers after everything on send_headers has run.
 *
 * @return void
 */
function wtsa_remove_deprecated_headers() {
	if ( ! get_option( 'wtsa_remove_deprecated_headers' ) || headers_sent() ) {
		return;
	}

	header_remove( 'X-XSS-Protection' );
	header_remove( 'Expect-CT' );
}

add_filter( 'wp_headers', 'wtsa_filter_deprecated_headers', 999 );
add_action( 'send_headers', 'wtsa_remove_deprecated_headers', PHP_INT_MAX );
