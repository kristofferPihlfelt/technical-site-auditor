<?php
/**
 * CSP Upgrade Insecure Requests Fixer.
 *
 * Sends Content-Security-Policy: upgrade-insecure-requests on the frontend of
 * HTTPS sites so browsers request http:// subresources (images, scripts,
 * styles, iframes) over https:// instead.
 *
 * It claims no issue. It is not a Content-Security-Policy in the protective
 * sense - it restricts no script source - so it must not resolve csp_missing
 * (the security check treats a policy made only of this directive as
 * missing), and no check reports mixed content as an issue of its own.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_CSP_Upgrade_Insecure class.
 */
class WTSA_Fixer_CSP_Upgrade_Insecure extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_csp_upgrade_insecure';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'csp_upgrade_insecure';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Upgrade Insecure Requests (CSP)', 'technical-site-auditor' );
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
		return __( 'Send Content-Security-Policy: upgrade-insecure-requests on frontend pages, so browsers load http:// images, scripts and styles over https:// and mixed-content warnings disappear. A resource on a host that has no HTTPS stops loading instead. This header does not protect against injected scripts - it is not a substitute for a real Content-Security-Policy, and the http:// links in your content stay as they are.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Make browsers load http:// subresources over https:// (fixes mixed-content warnings). Resources on hosts without HTTPS stop loading; gives no XSS protection.', 'technical-site-auditor' );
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
	 * No issue maps to this fix (see the file header).
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array();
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
	 * Whether the site runs on HTTPS.
	 *
	 * @return bool
	 */
	private function site_is_https() {
		return 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active() && $this->site_is_https();
	}

	/**
	 * Reason when can_apply() is false.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - the upgrade-insecure-requests header is sent.', 'technical-site-auditor' );
		}

		if ( ! $this->site_is_https() ) {
			return __( 'Not applicable - the site address uses http://. This header only makes sense on an HTTPS site; move the site to HTTPS first.', 'technical-site-auditor' );
		}

		return '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		if ( ! $this->site_is_https() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		update_option( self::OPTION, 1 );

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

		return array(
			'success'   => true,
			'message'   => __( 'Frontend pages now send Content-Security-Policy: upgrade-insecure-requests, so browsers fetch http:// images, scripts and styles over https://. The http:// URLs in your content are unchanged - replace them for a lasting fix. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' ),
			'warning'   => __( 'Anything loaded from a host that has no working HTTPS (an old CDN, a http-only subdomain or partner site) now fails to load. Browse a few pages and check the browser console for blocked requests.', 'technical-site-auditor' ),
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
			'message' => __( 'The upgrade-insecure-requests header is no longer sent.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Deleting the option is the complete undo.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}
}

/**
 * Send the CSP upgrade-insecure-requests header on frontend requests.
 *
 * The header is appended (second argument false) so an existing
 * Content-Security-Policy header from another plugin or the server is never
 * replaced - browsers enforce all delivered policies, and a policy that
 * contains only upgrade-insecure-requests restricts nothing else.
 *
 * @return void
 */
function wtsa_csp_upgrade_insecure_send_header() {
	if ( ! get_option( 'wtsa_csp_upgrade_insecure' ) || headers_sent() ) {
		return;
	}

	// The site address decides (behind a TLS-terminating proxy is_ssl() is
	// false although visitors use HTTPS).
	if ( 'https' !== wp_parse_url( home_url(), PHP_URL_SCHEME ) ) {
		return;
	}

	header( 'Content-Security-Policy: upgrade-insecure-requests', false );
}

add_action( 'send_headers', 'wtsa_csp_upgrade_insecure_send_header' );
