<?php
/**
 * Fixer: Add HSTS Header.
 *
 * Sends the HTTP Strict Transport Security header.
 *
 * By default the header is sent by WordPress itself on `send_headers`, which
 * behaves identically on Apache, nginx, IIS, Caddy and every managed host.
 * The .htaccess variant is still available as an opt-in optimisation (see
 * WTSA_Htaccess_Manager::header_method()) and any .htaccess block written by
 * an earlier version keeps being used, so nobody ends up with two copies of
 * the header.
 *
 * Policy (3.3): max-age is a setting (wtsa_hsts_max_age, one day by default,
 * selectable up to one year) and includeSubDomains is an opt-in setting
 * (wtsa_hsts_include_subdomains). preload is never sent. The header is only
 * sent on HTTPS responses, including HTTPS terminated at a proxy or CDN
 * (X-Forwarded-Proto / X-Forwarded-SSL / CF-Visitor).
 *
 * Claims hsts_missing and hsts_weak. For hsts_weak the fix can raise the
 * max-age of a header it sends itself; a weak header set elsewhere (server,
 * CDN, another plugin) is refused with a reason.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_HSTS class.
 */
class WTSA_Fixer_Add_HSTS extends WTSA_Fixer_Base {

	/**
	 * State option. Set (to the header value) when the PHP path is used.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_add_hsts_header';

	/**
	 * Setting: max-age in seconds (one of get_max_age_choices()).
	 *
	 * @var string
	 */
	const MAX_AGE_OPTION = 'wtsa_hsts_max_age';

	/**
	 * Setting: whether to add includeSubDomains (opt-in).
	 *
	 * @var string
	 */
	const SUBDOMAINS_OPTION = 'wtsa_hsts_include_subdomains';

	/**
	 * .htaccess section name used by the opt-in .htaccess variant.
	 *
	 * @var string
	 */
	const SECTION = 'Security Headers - HSTS';

	/**
	 * Default max-age: one day.
	 *
	 * Deliberately conservative: browsers CACHE the HSTS policy for the full
	 * max-age, so a premature policy can lock visitors out for that long with
	 * no way for the site owner to undo it remotely.
	 *
	 * @var int
	 */
	const DEFAULT_MAX_AGE = 86400;

	/**
	 * The max-age below which the security check reports "HSTS is weak".
	 *
	 * @var int
	 */
	const STRONG_MAX_AGE = 15552000;

	/**
	 * Default header value (kept for code that referenced it in 3.2).
	 *
	 * @var string
	 */
	const DEFAULT_VALUE = 'max-age=86400';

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
	 * Selectable max-age values for the settings UI.
	 *
	 * @return array<int,string> Seconds => label.
	 */
	public static function get_max_age_choices() {
		return array(
			86400    => __( '1 day (recommended to start)', 'technical-site-auditor' ),
			604800   => __( '1 week', 'technical-site-auditor' ),
			2592000  => __( '30 days', 'technical-site-auditor' ),
			15552000 => __( '180 days', 'technical-site-auditor' ),
			31536000 => __( '1 year', 'technical-site-auditor' ),
		);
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
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_hsts_header';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Add HSTS Header', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Send Strict-Transport-Security on HTTPS responses, so browsers that have visited once refuse plain http:// for the max-age period. Starts with a max-age of one day; raise it in the settings (up to one year) once the site has run without HTTPS problems. includeSubDomains is only added when you switch it on, after checking that every subdomain has a valid certificate.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Send Strict-Transport-Security on HTTPS responses. One day by default; raise max-age (up to one year) once HTTPS works everywhere.', 'technical-site-auditor' );
	}

	/**
	 * Get fix type.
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
		return array( 'hsts_missing', 'hsts_weak' );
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
	 * Whether the site address is HTTPS.
	 *
	 * The home URL decides, not is_ssl(): behind a TLS-terminating proxy
	 * is_ssl() is false on every request although visitors use HTTPS.
	 *
	 * @return bool
	 */
	private function site_is_https() {
		return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	}

	/**
	 * Whether our own .htaccess block is present AND meaningful.
	 *
	 * A block left behind after a migration to nginx is inert: the file is
	 * never read, so it protects nothing and must not count as active.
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
	 * Whether some other .htaccess rule already sends the header.
	 *
	 * @return array{exists:bool,source:string}
	 */
	private function foreign_rule() {
		$none = array(
			'exists' => false,
			'source' => '',
		);

		if ( ! $this->htaccess->is_apache() || $this->has_live_htaccess_block() ) {
			return $none;
		}

		$existing = $this->htaccess->check_existing_rule( 'hsts' );

		if ( empty( $existing['exists'] ) ) {
			return $none;
		}

		return array(
			'exists' => true,
			'source' => isset( $existing['source'] ) ? $existing['source'] : '',
		);
	}

	/**
	 * The max-age the fix sends (from the setting).
	 *
	 * @return int
	 */
	public static function get_max_age() {
		return wtsa_hsts_max_age();
	}

	/**
	 * Whether our own active header is weaker than the check accepts.
	 *
	 * @return bool
	 */
	private function own_header_is_weak() {
		return $this->is_active() && self::get_max_age() < self::STRONG_MAX_AGE;
	}

	/**
	 * Check if fix is currently active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) get_option( self::OPTION ) || $this->has_live_htaccess_block();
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
	 * True for a fresh apply, and for an active fix whose own max-age is
	 * below 180 days (the hsts_weak fix raises it).
	 *
	 * @return bool
	 */
	public function can_apply() {
		if ( ! $this->site_is_https() ) {
			return false;
		}

		if ( $this->is_active() ) {
			return $this->own_header_is_weak();
		}

		$foreign = $this->foreign_rule();

		return ! $foreign['exists'];
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->site_is_https() ) {
			return __( 'HSTS needs HTTPS: the site address in Settings → General starts with http://. Move the site to HTTPS first.', 'technical-site-auditor' );
		}

		if ( $this->is_active() ) {
			return __( 'Already active - this plugin sends the HSTS header with a max-age of at least 180 days.', 'technical-site-auditor' );
		}

		$foreign = $this->foreign_rule();

		if ( $foreign['exists'] ) {
			$source = $foreign['source'] ? $foreign['source'] : __( 'another rule in .htaccess', 'technical-site-auditor' );

			return sprintf(
				/* translators: %s: source of existing rule */
				__( 'The HSTS header is already set by %s. Change its value there; adding a second header would make browsers use only the first one.', 'technical-site-auditor' ),
				$source
			);
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$reason = $this->can_apply() ? '' : $this->get_cannot_apply_reason();

		if ( '' !== $reason ) {
			return array(
				'success' => false,
				'message' => $reason,
			);
		}

		if ( $this->is_active() ) {
			return $this->strengthen();
		}

		// Something we cannot see in .htaccess (the server configuration, a
		// CDN, another plugin) may already send the header. A second copy
		// would be reported as a duplicate, and browsers use only the first.
		if ( true === $this->htaccess->verify_header( 'Strict-Transport-Security', 'max-age' ) ) {
			return array(
				'success' => false,
				'message' => __( 'The site already sends a Strict-Transport-Security header from the server configuration, a CDN or another plugin. Change its value where it is set (see the issue\'s instructions); this fix did not add a second header.', 'technical-site-auditor' ),
			);
		}

		$method = $this->htaccess->header_method( $this->get_action(), self::SECTION, $this->method );

		if ( 'htaccess' === $method ) {
			$result = $this->apply_htaccess();

			if ( $result['success'] ) {
				return $result;
			}

			// .htaccess was opted into but did not work out. PHP always can.
			if ( class_exists( 'WTSA_Logger' ) ) {
				$logger = new WTSA_Logger();
				$logger->warning( 'hsts_htaccess_failed: ' . $result['message'], array( 'fallback' => 'php' ) );
			}

			$php = $this->apply_php();

			if ( $php['success'] ) {
				$php['message'] .= ' ' . __( '(The .htaccess method was tried first and failed, so the PHP method was used instead.)', 'technical-site-auditor' );
			}

			return $php;
		}

		return $this->apply_php();
	}

	/**
	 * Message part describing the policy that is now sent.
	 *
	 * @return string
	 */
	private function policy_note() {
		$value = wtsa_hsts_build_value();
		$note  = sprintf(
			/* translators: %s: header value */
			__( 'Header value: %s.', 'technical-site-auditor' ),
			$value
		);

		if ( self::get_max_age() < self::STRONG_MAX_AGE ) {
			$note .= ' ' . __( 'This short max-age is a safe start, and the security check keeps reporting "HSTS policy is weak" until it is at least 180 days: after a week without HTTPS problems, raise it in the HSTS setting (one year is the common value).', 'technical-site-auditor' );
		}

		return $note;
	}

	/**
	 * Raise the max-age of the header this fix already sends.
	 *
	 * The undo record of the original apply stays the undo record: reverting
	 * removes the header altogether.
	 *
	 * @return array
	 */
	private function strengthen() {
		$current = self::get_max_age();
		$target  = 31536000;

		update_option( self::MAX_AGE_OPTION, $target );

		if ( $this->has_live_htaccess_block() ) {
			$result = $this->htaccess->add_rules(
				self::htaccess_rule(),
				self::SECTION,
				array( 'require_module' => 'mod_headers' )
			);

			if ( is_wp_error( $result ) ) {
				update_option( self::MAX_AGE_OPTION, $current, false );

				return array(
					'success' => false,
					'message' => $result->get_error_message(),
				);
			}
		} else {
			update_option( self::OPTION, wtsa_hsts_build_value() );
		}

		$backup    = $this->backup->get_active_fix( $this->get_action() );
		$backup_id = ( $backup && ! empty( $backup['id'] ) ) ? (int) $backup['id'] : 0;

		if ( ! $backup_id ) {
			$backup_id = $this->backup->create_backup(
				'option',
				$this->get_action(),
				$this->get_description(),
				array(
					'method' => $this->has_live_htaccess_block() ? 'htaccess' : 'php',
					'option' => self::OPTION,
				),
				1,
				true
			);
		}

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %s: header value */
				__( 'The HSTS max-age was raised to one year (header value: %s). includeSubDomains is unchanged. Undoing this fix from Fixes → Applied & history removes the header altogether; to go back to a shorter max-age, change the HSTS setting instead.', 'technical-site-auditor' ),
				wtsa_hsts_build_value()
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Apply via WordPress `send_headers` (the default path).
	 *
	 * @return array
	 */
	private function apply_php() {
		update_option( self::OPTION, wtsa_hsts_build_value() );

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
				'message' => __( 'Could not record the undo information, so the change was not made. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'HSTS is now sent by WordPress on HTTPS responses (also behind a proxy or CDN that terminates HTTPS), so it works on any web server. Static files served without WordPress do not carry it; that is fine, browsers apply the policy to the whole host.', 'technical-site-auditor' );

		$message .= ' ' . $this->policy_note();
		$message .= ' ' . $this->htaccess->verification_note( $this->htaccess->verify_header( 'Strict-Transport-Security', 'max-age' ), 'php' );
		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history; browsers that already received the header keep it until max-age expires.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * The .htaccess rule (HTTPS responses only, proxy-aware).
	 *
	 * @return string
	 */
	private static function htaccess_rule() {
		return 'Header always set Strict-Transport-Security "' . wtsa_hsts_build_value() . '" "expr=%{HTTPS} == \'on\' || %{HTTP:X-Forwarded-Proto} == \'https\'"';
	}

	/**
	 * Apply via .htaccess (opt-in).
	 *
	 * @return array
	 */
	private function apply_htaccess() {
		$rules = self::htaccess_rule();

		$result = $this->htaccess->add_rules(
			$rules,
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

		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
				'method'  => 'htaccess',
				'section' => self::SECTION,
				'rules'   => $rules,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			$this->htaccess->remove_rules( self::SECTION );

			return array(
				'success' => false,
				'message' => __( 'Could not record the undo information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'HSTS is now sent from .htaccess on HTTPS responses.', 'technical-site-auditor' ) . ' ' . $this->policy_note();

		$verified = $this->htaccess->verify_header( 'Strict-Transport-Security', 'max-age' );

		// A site health check that could not run means "unknown", not "absent".
		if ( $unverified_site && true !== $verified ) {
			$verified = null;
		}

		$message .= ' ' . $this->htaccess->verification_note( $verified, 'htaccess' );
		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history; browsers that already received the header keep it until max-age expires.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * The .htaccess block is removed FIRST and the PHP option only after
	 * that succeeded, so a failed revert never leaves the header gone while
	 * the undo record still says it is applied (plan 2.4).
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$section = ( is_array( $backup_data ) && ! empty( $backup_data['section'] ) ) ? $backup_data['section'] : self::SECTION;

		$removed = array();
		$notes   = array();

		// Also off Apache when our block is there: left behind, it would come
		// back to life (untracked) if the site moves back to Apache. The
		// manager removes an unmodified block on any server ('inert' = an
		// edited block on a server that does not read the file, left alone).
		if ( $this->htaccess->is_apache() || $this->htaccess->has_section( $section ) ) {
			$result = $this->htaccess->remove_rules( $section );

			if ( 'inert' === $result ) {
				$notes[] = __( 'An inactive "# BEGIN WTSA Security Headers - HSTS" block is still in .htaccess; this server does not read it, so it was left alone.', 'technical-site-auditor' );
			}
		} else {
			$result = 'absent';

			if ( $this->has_file_state() ) {
				$notes[] = __( 'An inactive "# BEGIN WTSA Security Headers - HSTS" block is still in .htaccess; this server does not read it, so it was left alone.', 'technical-site-auditor' );
			}
		}

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message() . ' ' . __( 'Nothing was changed, so HSTS is still sent.', 'technical-site-auditor' ),
			);
		}

		if ( 'absent' !== $result ) {
			$removed[] = __( 'the .htaccess rule', 'technical-site-auditor' );

			if ( 'unhashed' === $result ) {
				$notes[] = __( 'The .htaccess section was written before this plugin started recording block hashes, so it could not be confirmed unmodified before removal.', 'technical-site-auditor' );
			}
		}

		if ( false !== get_option( self::OPTION, false ) ) {
			delete_option( self::OPTION );
			$removed[] = __( 'the PHP header', 'technical-site-auditor' );
		}

		if ( empty( $removed ) ) {
			return array(
				'success' => true,
				'message' => __( 'HSTS was not active, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		$message = sprintf(
			/* translators: %s: list of what was removed */
			__( 'HSTS header removed (%s). Browsers that already received it keep enforcing HTTPS until its max-age expires.', 'technical-site-auditor' ),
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
}

/**
 * The configured max-age (one of the allowed values; default one day).
 *
 * @return int
 */
function wtsa_hsts_max_age() {
	$allowed = array( 86400, 604800, 2592000, 15552000, 31536000 );
	$value   = (int) get_option( 'wtsa_hsts_max_age', 86400 );

	return in_array( $value, $allowed, true ) ? $value : 86400;
}

/**
 * Build the Strict-Transport-Security value from the settings.
 *
 * @return string
 */
function wtsa_hsts_build_value() {
	$value = 'max-age=' . wtsa_hsts_max_age();

	if ( get_option( 'wtsa_hsts_include_subdomains' ) ) {
		$value .= '; includeSubDomains';
	}

	return $value;
}

/**
 * Whether the current request reached the visitor over HTTPS.
 *
 * is_ssl() only sees the connection to PHP; behind a proxy or CDN that
 * terminates TLS the forwarding headers tell. Trusting them is harmless here:
 * browsers ignore an HSTS header received over plain HTTP.
 *
 * @return bool
 */
function wtsa_hsts_request_is_https() {
	if ( is_ssl() ) {
		return true;
	}

	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
		$proto = strtolower( trim( explode( ',', (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) )[0] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( 'https' === $proto ) {
			return true;
		}
	}

	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_SSL'] ) && 'on' === strtolower( (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_SSL'] ) ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return true;
	}

	if ( ! empty( $_SERVER['HTTP_CF_VISITOR'] ) && false !== stripos( (string) wp_unslash( $_SERVER['HTTP_CF_VISITOR'] ), '"https"' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return true;
	}

	return false;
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

/**
 * Send the HSTS header on HTTPS responses.
 *
 * Never over plain HTTP: browsers ignore it there and the security check
 * reports it as misconfigured.
 *
 * @return void
 */
function wtsa_send_hsts_header() {
	if ( ! get_option( 'wtsa_add_hsts_header' ) ) {
		return;
	}

	if ( headers_sent() || ! wtsa_hsts_request_is_https() ) {
		return;
	}

	/**
	 * Filter the Strict-Transport-Security header value.
	 *
	 * @since 3.2.0
	 *
	 * @param string $value Header value built from the HSTS settings.
	 */
	$value = apply_filters( 'wtsa_hsts_header_value', wtsa_hsts_build_value() );

	if ( '' === trim( (string) $value ) ) {
		return;
	}

	// Never add a second copy from PHP. (An Apache "Header always set" runs
	// after PHP and is invisible here - that overlap is prevented up front by
	// WTSA_Htaccess_Manager::header_method(), which keeps using an existing
	// .htaccess block instead of enabling this option.)
	if ( wtsa_headers_list_contains( 'Strict-Transport-Security' ) ) {
		return;
	}

	header( 'Strict-Transport-Security: ' . $value );
}

add_action( 'send_headers', 'wtsa_send_hsts_header', 1 );
