<?php
/**
 * Fixer: Add Security Headers.
 *
 * Sends X-Content-Type-Options, X-Frame-Options, Referrer-Policy and
 * Permissions-Policy.
 *
 * By default WordPress sends them itself on `send_headers`, which behaves
 * identically on Apache, nginx, IIS, Caddy and every managed host. The
 * .htaccess variant remains available as an opt-in optimisation (see
 * WTSA_Htaccess_Manager::header_method()) and an .htaccess block written by an
 * earlier version keeps being used, so the headers can never be sent twice.
 *
 * Two of the four can change behaviour, and every result says so in its
 * 'warning': X-Frame-Options SAMEORIGIN stops other sites from embedding
 * pages in a frame, and the Permissions-Policy switches off camera,
 * microphone and USB access (geolocation and payment are deliberately left
 * alone: store locators, maps and express-checkout buttons need them).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Security_Headers class.
 */
class WTSA_Fixer_Add_Security_Headers extends WTSA_Fixer_Base {

	/**
	 * Option enabling the PHP (send_headers) path.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_security_headers_php';

	/**
	 * .htaccess section name used by the opt-in .htaccess variant.
	 *
	 * @var string
	 */
	const SECTION = 'Security Headers';

	/**
	 * Htaccess manager instance.
	 *
	 * @var WTSA_Htaccess_Manager
	 */
	private $htaccess;

	/**
	 * Forced delivery method ('php', 'htaccess' or '' for automatic).
	 *
	 * @var string
	 */
	private $method = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->htaccess = WTSA_Htaccess_Manager::instance();
	}

	/**
	 * Force a delivery method for the next apply().
	 *
	 * @param string $method 'php' or 'htaccess'.
	 * @return void
	 */
	public function set_method( $method ) {
		$this->method = in_array( $method, array( 'php', 'htaccess' ), true ) ? $method : '';
	}

	/**
	 * The headers this fix is responsible for.
	 *
	 * @return array Rule key => array( name, value ).
	 */
	public static function headers() {
		return array(
			'x_content_type'     => array(
				'name'  => 'X-Content-Type-Options',
				'value' => 'nosniff',
			),
			'x_frame_options'    => array(
				'name'  => 'X-Frame-Options',
				'value' => 'SAMEORIGIN',
			),
			'referrer_policy'    => array(
				'name'  => 'Referrer-Policy',
				'value' => 'strict-origin-when-cross-origin',
			),
			'permissions_policy' => array(
				'name'  => 'Permissions-Policy',
				'value' => 'camera=(), microphone=(), usb=()',
			),
		);
	}

	/**
	 * Whether our own .htaccess block is present AND meaningful.
	 *
	 * A block left behind after a migration to nginx is inert: the file is
	 * never read, so it must not count as active.
	 *
	 * @return bool
	 */
	private function has_live_htaccess_block() {
		if ( ! $this->htaccess->is_apache() ) {
			return false;
		}

		$inspection = $this->htaccess->inspect_section( self::SECTION );

		return 'absent' !== $inspection['state'];
	}

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_security_headers';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Add Security Headers', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Send X-Content-Type-Options: nosniff, X-Frame-Options: SAMEORIGIN, Referrer-Policy: strict-origin-when-cross-origin and Permissions-Policy: camera=(), microphone=(), usb=() on WordPress page responses. A header that the server, a theme or another plugin already sends is left as it is.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Send X-Content-Type-Options, X-Frame-Options, Referrer-Policy and Permissions-Policy. Note: other sites can no longer show your pages in a frame, and camera, microphone and USB access is switched off for embedded widgets.', 'technical-site-auditor' );
	}

	/**
	 * The warning every apply result carries.
	 *
	 * @return string
	 */
	public static function behaviour_warning() {
		return __( 'Check two things after enabling: X-Frame-Options SAMEORIGIN stops other domains from showing your pages in a frame (partner portals, booking widgets, a page builder previewing from another domain), and Permissions-Policy switches off camera, microphone and USB access for the page and its embeds (video-call widgets, QR-code scanners). Geolocation and payment stay allowed, so maps, store locators and express-checkout buttons keep working. To change a value, use the wtsa_security_headers filter or undo the fix.', 'technical-site-auditor' );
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
	 * Only the .htaccess variant leaves state outside the database.
	 *
	 * @return bool
	 */
	public function has_file_state() {
		$inspection = $this->htaccess->inspect_section( self::SECTION );

		return 'absent' !== $inspection['state'];
	}

	/**
	 * Revert only removes our own marked section and option.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Check if fix can be applied.
	 *
	 * No .htaccess support check: the default path is PHP, which works on
	 * every server.
	 *
	 * @return bool
	 */
	public function can_apply() {
		if ( $this->is_active() ) {
			return false;
		}

		// On Apache, a header already configured by someone else (another
		// plugin, the host) counts. On other servers .htaccess says nothing.
		if ( ! $this->htaccess->is_apache() ) {
			return true;
		}

		foreach ( array_keys( self::headers() ) as $header ) {
			$existing = $this->htaccess->check_existing_rule( $header );

			if ( empty( $existing['exists'] ) ) {
				return true; // At least one header is missing.
			}
		}

		return false; // All headers already exist.
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$method = $this->htaccess->header_method( $this->get_action(), self::SECTION, $this->method );

		if ( 'htaccess' === $method ) {
			$htaccess_result = $this->apply_htaccess_headers();

			if ( $htaccess_result['success'] ) {
				return $htaccess_result;
			}

			// .htaccess was opted into but did not work out. PHP always can.
			if ( class_exists( 'WTSA_Logger' ) ) {
				$logger = new WTSA_Logger();
				$logger->warning(
					'security_headers_htaccess_failed: ' . $htaccess_result['message'],
					array( 'fallback' => 'php' )
				);
			}

			$php_result = $this->apply_php_headers();

			if ( $php_result['success'] ) {
				$php_result['message'] .= ' ' . __( '(The .htaccess method was tried first and failed, so the PHP method was used instead.)', 'technical-site-auditor' );
			}

			return $php_result;
		}

		return $this->apply_php_headers();
	}

	/**
	 * Apply security headers via .htaccess.
	 *
	 * @return array
	 */
	private function apply_htaccess_headers() {
		$rules   = array();
		$added   = array();
		$skipped = array();

		foreach ( self::headers() as $key => $header ) {
			$existing = $this->htaccess->check_existing_rule( $key );

			if ( empty( $existing['exists'] ) ) {
				$rules[] = 'Header always set ' . $header['name'] . ' "' . $header['value'] . '"';
				$added[] = $header['name'];
				continue;
			}

			$skipped[] = $header['name'] . ' (' . ( $existing['source'] ? $existing['source'] : __( 'existing', 'technical-site-auditor' ) ) . ')';
		}

		if ( empty( $rules ) ) {
			return array(
				'success' => false,
				'message' => __( 'All security headers are already configured.', 'technical-site-auditor' ),
			);
		}

		$rules_content = implode( "\n", $rules );

		// Marker note: this fixer writes the section "WTSA Security Headers".
		// Historically that name collided with the HSTS fixer's section
		// "WTSA Security Headers - HSTS" because marker matching was
		// prefix-based. The htaccess manager now matches markers exactly
		// (the marker line must end right after the section name), so the
		// two sections can no longer clash and no marker rename/migration
		// is needed — existing sections written under this name by previous
		// versions keep working for update and revert.
		$result = $this->htaccess->add_rules(
			$rules_content,
			self::SECTION,
			array( 'require_module' => 'mod_headers' )
		);

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		$unverified_site = ( 'unverified' === $result );

		// Store backup reference. If this fails we would have no revert
		// handle, so treat the whole apply as failed and roll back.
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'section' => self::SECTION,
				'rules'   => $rules_content,
				'added'   => $added,
				'skipped' => $skipped,
				'method'  => 'htaccess',
			),
			count( $added ),
			true
		);

		if ( ! $backup_id ) {
			$this->htaccess->remove_rules( self::SECTION );
			return array(
				'success' => false,
				'message' => __( 'Could not record revert information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = sprintf(
			/* translators: %s: list of headers added */
			__( 'Added via .htaccess: %s', 'technical-site-auditor' ),
			implode( ', ', $added )
		);

		if ( ! empty( $skipped ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of headers skipped */
				__( 'Skipped (already exist): %s', 'technical-site-auditor' ),
				implode( ', ', $skipped )
			);
		}

		// Verify one of the headers we just added is actually being sent.
		$verified = $this->htaccess->verify_header( $added[0] );

		if ( $unverified_site && true !== $verified ) {
			$verified = null;
		}

		$message .= ' ' . $this->htaccess->verification_note( $verified, 'htaccess' );

		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'warning'   => self::behaviour_warning(),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$section = ( is_array( $backup_data ) && ! empty( $backup_data['section'] ) ) ? $backup_data['section'] : self::SECTION;

		$removed = array();
		$notes   = array();

		// .htaccess FIRST, the PHP option only after that succeeded, so a
		// failed revert never leaves the headers gone while the undo record
		// still says the fix is applied (plan 2.4).
		// Also off Apache when our block is there (see the HSTS fixer).
		if ( $this->htaccess->is_apache() || $this->htaccess->has_section( $section ) ) {
			$result = $this->htaccess->remove_rules( $section );

			if ( 'inert' === $result ) {
				$notes[] = __( 'An inactive "# BEGIN WTSA Security Headers" block is still in .htaccess; this server does not read it, so it was left alone.', 'technical-site-auditor' );
			}
		} else {
			$result = 'absent';

			if ( $this->has_file_state() ) {
				$notes[] = __( 'An inactive "# BEGIN WTSA Security Headers" block is still in .htaccess; this server does not read it, so it was left alone.', 'technical-site-auditor' );
			}
		}

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message() . ' ' . __( 'Nothing was changed, so the security headers are still sent.', 'technical-site-auditor' ),
			);
		}

		if ( 'absent' !== $result ) {
			$removed[] = __( 'the .htaccess rules', 'technical-site-auditor' );

			if ( 'unhashed' === $result ) {
				$notes[] = __( 'The .htaccess section was written before this plugin started recording block hashes, so it could not be confirmed unmodified before removal.', 'technical-site-auditor' );
			}
		}

		if ( false !== get_option( self::OPTION, false ) ) {
			delete_option( self::OPTION );
			$removed[] = __( 'the PHP headers', 'technical-site-auditor' );
		}

		if ( empty( $removed ) ) {
			return array(
				'success' => true,
				'message' => trim( __( 'The security headers were not active, so nothing had to be removed.', 'technical-site-auditor' ) . ' ' . implode( ' ', $notes ) ),
			);
		}

		$message = sprintf(
			/* translators: %s: list of what was removed */
			__( 'Security headers removed (%s).', 'technical-site-auditor' ),
			implode( ', ', $removed )
		);

		if ( ! empty( $notes ) ) {
			$message .= ' ' . implode( ' ', $notes );
		}

		return array(
			'success' => true,
			'message' => $message,
		);
	}

	/**
	 * Get fix type.
	 *
	 * 'option' because the default path stores a wtsa_* option; the opt-in
	 * .htaccess path records its own backup with type 'file'.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'option';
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
		return array(
			'missing_x_content_type',
			'missing_x_frame_options',
			'missing_referrer_policy',
			'missing_permissions_policy',
		);
	}

	/**
	 * Apply security headers via WordPress `send_headers` (the default path).
	 *
	 * @return array
	 */
	private function apply_php_headers() {
		update_option( self::OPTION, true );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'method' => 'php',
				'option' => self::OPTION,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			delete_option( self::OPTION );

			return array(
				'success' => false,
				'message' => __( 'Could not record revert information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'X-Content-Type-Options, X-Frame-Options, Referrer-Policy and Permissions-Policy are now sent by WordPress on page responses, on any web server. Headers that were already set elsewhere were left unchanged. Static files served without WordPress (images, CSS) do not carry them.', 'technical-site-auditor' );

		$verified = $this->htaccess->verify_header( 'X-Content-Type-Options', 'nosniff' );

		$message .= ' ' . $this->htaccess->verification_note( $verified, 'php' );
		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'warning'   => self::behaviour_warning(),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Check if already active: our option or our own .htaccess section.
	 *
	 * Never "these header names appear somewhere in .htaccess": that also
	 * matched Header unset lines and rules scoped to other files.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( self::OPTION ) || $this->has_live_htaccess_block();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( get_option( self::OPTION ) ) {
			return __( 'Already active - the security headers are sent by WordPress.', 'technical-site-auditor' );
		}

		if ( $this->has_live_htaccess_block() ) {
			return __( 'Already active - the security headers are set in this plugin\'s .htaccess section.', 'technical-site-auditor' );
		}

		return __( 'All four headers are already set in .htaccess by another rule, so there is nothing to add.', 'technical-site-auditor' );
	}
}

/**
 * Send the security headers on every response.
 *
 * This is the default delivery path for this fix - it behaves the same on
 * Apache, nginx, IIS and Caddy. The option is only ever set when there is no
 * live WTSA .htaccess block, so the two paths cannot both be in force.
 *
 * @return void
 */
function wtsa_send_security_headers() {
	if ( ! get_option( 'wtsa_security_headers_php' ) ) {
		return;
	}

	// Only send headers if not already sent.
	if ( headers_sent() ) {
		return;
	}

	/**
	 * Filter the security headers sent by this fix.
	 *
	 * @since 3.2.0
	 *
	 * @param array $headers Rule key => array( 'name' => ..., 'value' => ... ).
	 */
	$headers = apply_filters( 'wtsa_security_headers', WTSA_Fixer_Add_Security_Headers::headers() );

	foreach ( $headers as $header ) {
		if ( empty( $header['name'] ) || ! isset( $header['value'] ) || '' === $header['value'] ) {
			continue;
		}

		// Never overwrite a header a theme, plugin or the server already set:
		// their value is likely stricter or deliberately different.
		if ( wtsa_headers_list_contains( $header['name'] ) ) {
			continue;
		}

		header( $header['name'] . ': ' . $header['value'] );
	}
}

if ( ! function_exists( 'wtsa_headers_list_contains' ) ) {
	/**
	 * Check if a header is already in the headers list.
	 *
	 * Defined identically (and guarded) in every fixer file that sends
	 * headers, because WTSA_Runtime loads only the files whose fix is on -
	 * any one of them may be the only one present on a given request.
	 *
	 * @param string $header_name Header name to check.
	 * @return bool
	 */
	function wtsa_headers_list_contains( $header_name ) {
		$headers           = headers_list();
		$header_name_lower = strtolower( $header_name );

		foreach ( $headers as $header ) {
			if ( stripos( $header, $header_name_lower . ':' ) === 0 ) {
				return true;
			}
		}

		return false;
	}
}

// Hook the security headers early.
add_action( 'send_headers', 'wtsa_send_security_headers', 1 );
