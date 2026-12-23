<?php
/**
 * Fixer: Force HTTPS / canonical host redirect.
 *
 * Redirects frontend requests with a 301 to the scheme and host of the site
 * address (home_url()):
 *
 * - scheme: http:// -> https:// when the site address is https://;
 * - host: the www / non-www variant of the site's host -> the site's host.
 *   Other host names (IP addresses, alias domains, mapped domains) are left
 *   alone, so staging copies and domain mapping keep working.
 *
 * HTTPS terminated at a proxy or CDN is recognised (X-Forwarded-Proto,
 * X-Forwarded-SSL, CF-Visitor), and X-Forwarded-Host is used to read the
 * requested host. The redirect target is always built from home_url(), never
 * from a request header.
 *
 * It runs on template_redirect at priority 0 (before redirect_canonical), so
 * only for page requests that reach WordPress: wp-admin, wp-login.php, REST,
 * AJAX, cron and POST requests are untouched, and a page cache that serves
 * http:// copies before PHP runs is not covered (the apply test detects
 * that).
 *
 * Applying is tested with loopback requests before it is kept: the canonical
 * address must not redirect back to a non-canonical one (a redirect loop,
 * e.g. HTTPS behind a proxy that hides it), and the http:// address must now
 * answer with a 301 to https://. Otherwise the fix is switched off again.
 *
 * Claims https_redirect_missing (both dedupe variants: 'http' and 'host').
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Force_Https_Redirect class.
 */
class WTSA_Fixer_Force_Https_Redirect extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_force_https_redirect';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'force_https_redirect';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Redirect to HTTPS and the Main Host', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Answer frontend page requests on http:// and on the www / non-www variant of your domain with a 301 redirect to the site address in Settings → General, so only one copy of the site is live. Works behind proxies and CDNs that terminate HTTPS. Other host names, wp-admin, the login page and REST/AJAX requests are not redirected. A server- or CDN-level redirect is faster; this is the WordPress-level fallback.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( '301-redirect http:// and the www / non-www variant to the site address (frontend pages only). Tested for redirect loops before it is kept.', 'technical-site-auditor' );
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
		return array( 'https_redirect_missing' );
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
	 * Deleting the option is the complete undo.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - http:// and the www / non-www variant are redirected to the site address.', 'technical-site-auditor' );
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		if ( '' === $host || 'localhost' === $host || filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return __( 'The site address uses localhost or an IP address, so there is no canonical host name to redirect to.', 'technical-site-auditor' );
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
	 * Whether two URLs name the same address (scheme, host, port and path;
	 * the query is ignored).
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	private function same_address( $a, $b ) {
		$pa = wp_parse_url( $a );
		$pb = wp_parse_url( $b );

		if ( ! is_array( $pa ) || ! is_array( $pb ) ) {
			return false;
		}

		$key = static function ( $p ) {
			return strtolower( isset( $p['scheme'] ) ? $p['scheme'] : '' ) . '://'
				. strtolower( isset( $p['host'] ) ? $p['host'] : '' )
				. ( isset( $p['port'] ) ? ':' . (int) $p['port'] : '' )
				. untrailingslashit( isset( $p['path'] ) ? $p['path'] : '/' );
		};

		return $key( $pa ) === $key( $pb );
	}

	/**
	 * GET a URL without following redirects.
	 *
	 * @param string $url        URL.
	 * @param bool   $ssl_verify Verify the certificate.
	 * @return array|WP_Error
	 */
	private function probe( $url, $ssl_verify = false ) {
		return wp_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'sslverify'           => $ssl_verify,
				'redirection'         => 0,
				'limit_response_size' => 65536,
				'headers'             => array(
					'Cache-Control' => 'no-cache',
					'Pragma'        => 'no-cache',
				),
			)
		);
	}

	/**
	 * Whether a response redirects away from the canonical address.
	 *
	 * @param array|WP_Error $response  Response.
	 * @param array          $canonical Parsed home_url().
	 * @param string         $probed    The URL that was requested ('' = unknown).
	 * @return bool
	 */
	private function redirects_away( $response, $canonical, $probed = '' ) {
		if ( is_wp_error( $response ) ) {
			return false;
		}

		$status = (int) wp_remote_retrieve_response_code( $response );

		if ( $status < 300 || $status >= 400 ) {
			return false;
		}

		$location = (string) wp_remote_retrieve_header( $response, 'location' );

		if ( '' === $location ) {
			return false;
		}

		$target = wp_parse_url( $location );

		if ( empty( $target['host'] ) ) {
			return false;
		}

		// A redirect back to the very URL that was requested is a loop: the
		// site answers https:// but PHP does not see it as SSL (TLS ended at
		// a proxy that sends no forwarding header), so the redirect fires on
		// every request.
		if ( '' !== $probed && $this->same_address( $location, $probed ) ) {
			return true;
		}

		return strtolower( $target['host'] ) !== strtolower( $canonical['host'] )
			|| ( isset( $target['scheme'] ) && strtolower( $target['scheme'] ) !== strtolower( $canonical['scheme'] ) );
	}

	/**
	 * The other host variant (www. added or removed).
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private function alternate_host( $host ) {
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host;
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

		$canonical = wp_parse_url( home_url( '/' ) );
		$scheme    = isset( $canonical['scheme'] ) ? strtolower( $canonical['scheme'] ) : 'http';
		$canonical['scheme'] = $scheme;
		$home      = home_url( '/' );

		// HTTPS must work with a valid certificate before visitors are forced
		// onto it.
		if ( 'https' === $scheme ) {
			$plain = $this->probe( $home, false );

			if ( ! is_wp_error( $plain ) ) {
				$strict = $this->probe( $home, true );

				if ( is_wp_error( $strict ) ) {
					return array(
						'success' => false,
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'The HTTPS address answers, but its certificate could not be verified (%s). Fix the certificate first; forcing visitors onto HTTPS now would show them a browser warning. Nothing was changed.', 'technical-site-auditor' ),
							$strict->get_error_message()
						),
					);
				}
			}
		}

		update_option( self::OPTION, 1 );

		// 1. The canonical address must not now redirect to a non-canonical
		// one: that is a loop (typically HTTPS hidden behind a proxy that
		// sends no forwarding header).
		$check_url = add_query_arg( 'wtsa-verify', wp_generate_password( 8, false, false ), $home );
		$check     = $this->probe( $check_url, false );

		if ( $this->redirects_away( $check, $canonical, $check_url ) ) {
			delete_option( self::OPTION );

			return array(
				'success' => false,
				'message' => __( 'The test request to the site address was redirected away from it, which would cause a redirect loop (usually HTTPS terminated by a proxy or CDN that does not send X-Forwarded-Proto). The redirect was switched off again. Configure the redirect at your host or CDN instead.', 'technical-site-auditor' ),
			);
		}

		// 2. The http:// address must now answer with a 301 to the site.
		$verified = null;
		$detail   = '';

		if ( 'https' === $scheme ) {
			$http = $this->probe( 'http://' . $canonical['host'] . ( isset( $canonical['path'] ) ? $canonical['path'] : '/' ), false );

			if ( ! is_wp_error( $http ) ) {
				$status   = (int) wp_remote_retrieve_response_code( $http );
				$location = (string) wp_remote_retrieve_header( $http, 'location' );

				if ( $status >= 300 && $status < 400 && 0 === stripos( $location, 'https://' ) ) {
					$verified = true;
				} elseif ( 200 === $status ) {
					$verified = false;
					$detail   = __( 'The http:// address still answered 200, so the request never reaches WordPress\'s redirect - a page cache or the server serves it first.', 'technical-site-auditor' );
				}
			}
		}

		if ( false === $verified ) {
			delete_option( self::OPTION );

			return array(
				'success' => false,
				'message' => $detail . ' ' . __( 'The redirect was switched off again. Set up the redirect in your host\'s panel, the CDN ("Always Use HTTPS") or .htaccess instead (see the issue\'s instructions).', 'technical-site-auditor' ),
			);
		}

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'option' => self::OPTION ),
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

		if ( 'https' === $scheme ) {
			$message = sprintf(
				/* translators: 1: site address, 2: alternate host */
				__( 'Frontend page requests on http:// and on %2$s are now redirected with a 301 to %1$s.', 'technical-site-auditor' ),
				$home,
				$this->alternate_host( $canonical['host'] )
			);

			if ( true === $verified ) {
				$message .= ' ' . __( 'Verified: the http:// address answers with a 301 to https://.', 'technical-site-auditor' );
			} else {
				$message .= ' ' . __( 'The http:// redirect could not be verified (loopback requests appear to be blocked); open the http:// address in a private window and confirm it redirects.', 'technical-site-auditor' );
			}
		} else {
			// An http:// site address: only the host twin is redirected.
			$message = sprintf(
				/* translators: 1: site address, 2: alternate host */
				__( 'Frontend page requests on %2$s are now redirected with a 301 to %1$s. The site address uses http://, so nothing is redirected to HTTPS: move the site to HTTPS first (Settings → General) if you want that.', 'technical-site-auditor' ),
				$home,
				$this->alternate_host( $canonical['host'] )
			);
		}

		$message .= ' ' . __( 'wp-admin, wp-login.php and REST/AJAX requests are not redirected by this fix. Clear page caches so cached http:// copies stop being served. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'WordPress no longer redirects http:// and the www / non-www variant. Browsers may have cached the 301 redirects for a while.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Whether the visitor's request arrived over HTTPS (proxy-aware).
 *
 * @return bool
 */
function wtsa_force_https_request_is_https() {
	if ( is_ssl() ) {
		return true;
	}

	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ) {
		$parts = explode( ',', (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_PROTO'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( 'https' === strtolower( trim( $parts[0] ) ) ) {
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

/**
 * The host the visitor requested (X-Forwarded-Host aware), lowercased, no port.
 *
 * @return string
 */
function wtsa_force_https_request_host() {
	$host = '';

	if ( ! empty( $_SERVER['HTTP_X_FORWARDED_HOST'] ) ) {
		$parts = explode( ',', (string) wp_unslash( $_SERVER['HTTP_X_FORWARDED_HOST'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$host  = trim( $parts[0] );
	} elseif ( ! empty( $_SERVER['HTTP_HOST'] ) ) {
		$host = (string) wp_unslash( $_SERVER['HTTP_HOST'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}

	$host = strtolower( preg_replace( '/:\d+$/', '', $host ) );

	return $host;
}

/**
 * Redirect to the canonical scheme and host.
 *
 * @return void
 */
function wtsa_force_https_redirect() {
	if ( ! get_option( 'wtsa_force_https_redirect' ) ) {
		return;
	}

	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	if ( ! in_array( $method, array( 'GET', 'HEAD' ), true ) || is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}

	$canonical = wp_parse_url( home_url( '/' ) );

	if ( empty( $canonical['host'] ) ) {
		return;
	}

	$canonical_host   = strtolower( $canonical['host'] );
	$canonical_scheme = isset( $canonical['scheme'] ) ? strtolower( $canonical['scheme'] ) : 'http';
	$request_host     = wtsa_force_https_request_host();

	// Only the www / non-www twin of the canonical host is redirected; any
	// other host name (IP, alias, mapped domain) is left alone.
	$is_twin    = '' !== $request_host && ( 'www.' . $canonical_host === $request_host || 'www.' . $request_host === $canonical_host );
	$is_same    = $request_host === $canonical_host;
	$want_https = 'https' === $canonical_scheme && ! wtsa_force_https_request_is_https();

	if ( ! $is_twin && ! ( $is_same && $want_https ) ) {
		return;
	}

	$uri    = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	$port   = isset( $canonical['port'] ) ? ':' . (int) $canonical['port'] : '';
	$target = $canonical_scheme . '://' . $canonical_host . $port . '/' . ltrim( $uri, '/' );

	wp_safe_redirect( $target, 301, 'Technical Site Auditor' );
	exit;
}

add_action( 'template_redirect', 'wtsa_force_https_redirect', 0 );
