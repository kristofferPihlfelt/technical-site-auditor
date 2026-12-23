<?php
/**
 * Add Preconnect Hints Fixer.
 *
 * Adds <link rel="preconnect"> hints for the web-font hosts the site really
 * loads fonts from (Google Fonts, Bunny Fonts, Adobe Fonts/Typekit, ...).
 * The host list is decided when the fix is applied and stored in
 * wtsa_preconnect_hosts; the runtime only reads options, so it works with
 * nothing but this file loaded.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Preconnect class.
 */
class WTSA_Fixer_Add_Preconnect extends WTSA_Fixer_Base {

	/**
	 * On/off option.
	 */
	const OPTION = 'wtsa_preconnect_hints';

	/**
	 * Hosts to preconnect to (configuration of this fix, not a toggle).
	 */
	const HOSTS_OPTION = 'wtsa_preconnect_hosts';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_preconnect_hints';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Add Preconnect Hints for Font Hosts', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Adds preconnect hints for the web-font hosts this site loads fonts from (for example Google Fonts, Bunny Fonts or Adobe Fonts), so browsers open the connection earlier. Privacy note: the hint makes every visitor\'s browser connect to those hosts on every page, even before a font is needed; self-hosting the fonts avoids that connection entirely.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'assets';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'font_preconnect_missing' );
	}

	/**
	 * The option that stores this fix's state.
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Driven by the hosts a scan found, not a site-wide toggle.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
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
	 * Font hosts the fix knows, with whether the hint needs crossorigin.
	 *
	 * Font FILES are fetched with CORS, so their host needs crossorigin; a
	 * host that only serves the stylesheet (fonts.googleapis.com) must not
	 * get it, or the browser opens the wrong kind of connection.
	 *
	 * @return array<string,bool> Host => crossorigin.
	 */
	public static function known_font_hosts() {
		return array(
			'fonts.googleapis.com' => false,
			'fonts.gstatic.com'    => true,
			'fonts.bunny.net'      => true,
			'use.typekit.net'      => true,
			'p.typekit.net'        => false,
			'api.fontshare.com'    => false,
			'cdn.fontshare.com'    => true,
			'fast.fonts.net'       => true,
			'cloud.typography.com' => false,
		);
	}

	/**
	 * Hosts reported by the latest scan's font_preconnect_missing issues.
	 *
	 * @return string[]
	 */
	private function hosts_from_scan() {
		if ( ! class_exists( 'WTSA_Database' ) ) {
			return array();
		}

		$db   = new WTSA_Database();
		$scan = method_exists( $db, 'get_latest_completed_scan' ) ? $db->get_latest_completed_scan() : null;

		if ( empty( $scan['id'] ) || ! method_exists( $db, 'get_scan_issues_by_type' ) ) {
			return array();
		}

		$hosts = array();

		foreach ( $db->get_scan_issues_by_type( (int) $scan['id'], 'font_preconnect_missing', 200 ) as $issue ) {
			$details = isset( $issue['details'] ) && is_array( $issue['details'] ) ? $issue['details'] : array();

			foreach ( array( 'hosts', 'missing' ) as $key ) {
				if ( ! empty( $details[ $key ] ) && is_array( $details[ $key ] ) ) {
					foreach ( $details[ $key ] as $host ) {
						if ( is_string( $host ) ) {
							$hosts[] = $host;
						}
					}
				}
			}
		}

		return $hosts;
	}

	/**
	 * Known font hosts referenced by the home page markup.
	 *
	 * @return string[]|null Hosts, or null when the page could not be fetched.
	 */
	private function hosts_from_home_page() {
		$response = wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 10,
				'redirection' => 3,
			)
		);

		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 400 ) {
			return null;
		}

		$body  = (string) wp_remote_retrieve_body( $response );
		$hosts = array();

		foreach ( array_keys( self::known_font_hosts() ) as $host ) {
			if ( false !== stripos( $body, $host ) ) {
				$hosts[] = $host;
			}
		}

		// The Google stylesheet host always pulls its files from gstatic.
		if ( in_array( 'fonts.googleapis.com', $hosts, true ) && ! in_array( 'fonts.gstatic.com', $hosts, true ) ) {
			$hosts[] = 'fonts.gstatic.com';
		}

		return $hosts;
	}

	/**
	 * Normalise a host list: lower case, valid host names only, no duplicates.
	 *
	 * @param string[] $hosts Hosts or URLs.
	 * @return string[]
	 */
	private static function clean_hosts( array $hosts ) {
		$clean = array();

		foreach ( $hosts as $host ) {
			$host = strtolower( trim( (string) $host ) );

			if ( false !== strpos( $host, '/' ) ) {
				$parsed = wp_parse_url( ( 0 === strpos( $host, '//' ) ? 'https:' : '' ) . $host, PHP_URL_HOST );
				$host   = is_string( $parsed ) ? $parsed : '';
			}

			if ( '' !== $host && preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/', $host ) ) {
				$clean[ $host ] = true;
			}
		}

		return array_keys( $clean );
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$from_page = $this->hosts_from_home_page();
		$hosts     = self::clean_hosts( array_merge( $this->hosts_from_scan(), is_array( $from_page ) ? $from_page : array() ) );

		if ( empty( $hosts ) ) {
			return array(
				'success' => false,
				'message' => null === $from_page
					? __( 'The home page could not be fetched and the latest scan lists no font hosts, so it is unknown which hosts need a preconnect hint. Nothing was changed - run a scan and try again.', 'technical-site-auditor' )
					: __( 'No web fonts from a known font host (Google Fonts, Bunny Fonts, Adobe Fonts, Fontshare, Fonts.com) were found on the home page or in the latest scan, so no preconnect hint is needed. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'previous_hosts' => get_option( self::HOSTS_OPTION, null ),
				'hosts'          => $hosts,
			),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::HOSTS_OPTION, $hosts );
		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %s: comma-separated host names */
				__( 'Preconnect hints added for: %s. Visitors\' browsers now connect to these hosts early on every page. If you later self-host the fonts, switch this fix off.', 'technical-site-auditor' ),
				implode( ', ', $hosts )
			),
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

		if ( is_array( $backup_data ) && isset( $backup_data['previous_hosts'] ) && is_array( $backup_data['previous_hosts'] ) ) {
			update_option( self::HOSTS_OPTION, $backup_data['previous_hosts'] );
		} else {
			delete_option( self::HOSTS_OPTION );
		}

		return array(
			'success' => true,
			'message' => __( 'Preconnect hints removed.', 'technical-site-auditor' ),
		);
	}
}

// Runtime: core's resource-hints API, so a host core or another plugin
// already hints is not printed twice. No init hook involved.
add_filter( 'wp_resource_hints', 'wtsa_preconnect_resource_hints', 10, 2 );

/**
 * Add the stored font hosts to the preconnect hints.
 *
 * @param array  $urls          Hints for this relation type.
 * @param string $relation_type dns-prefetch | preconnect | prefetch | prerender.
 * @return array
 */
function wtsa_preconnect_resource_hints( $urls, $relation_type ) {
	if ( 'preconnect' !== $relation_type || ! get_option( 'wtsa_preconnect_hints' ) || ! is_array( $urls ) ) {
		return $urls;
	}

	$hosts = get_option( 'wtsa_preconnect_hosts', null );

	// Installs that switched the fix on before 3.3 never stored a host list;
	// back then the fix covered Google Fonts only.
	if ( ! is_array( $hosts ) ) {
		$hosts = array( 'fonts.googleapis.com', 'fonts.gstatic.com' );
	}

	$crossorigin_hosts = array( 'fonts.gstatic.com', 'fonts.bunny.net', 'use.typekit.net', 'cdn.fontshare.com', 'fast.fonts.net' );

	/**
	 * Filter the hosts that get a preconnect hint.
	 *
	 * @param string[] $hosts Host names.
	 */
	$hosts = apply_filters( 'wtsa_preconnect_domains', $hosts );

	if ( ! is_array( $hosts ) ) {
		return $urls;
	}

	foreach ( $hosts as $host ) {
		if ( ! is_string( $host ) || '' === $host ) {
			continue;
		}

		// Accept full URLs from the legacy filter as well as bare hosts.
		$host = preg_replace( '#^(https?:)?//#i', '', $host );
		$host = strtolower( (string) strtok( (string) $host, '/' ) );

		if ( '' === $host ) {
			continue;
		}

		$hint = array( 'href' => 'https://' . $host );

		if ( in_array( $host, $crossorigin_hosts, true ) ) {
			$hint['crossorigin'] = 'anonymous';
		}

		$urls[] = $hint;
	}

	return $urls;
}
