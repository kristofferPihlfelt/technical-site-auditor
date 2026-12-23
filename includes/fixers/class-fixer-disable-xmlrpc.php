<?php
/**
 * Disable XML-RPC Fixer.
 *
 * Two modes, stored in wtsa_xmlrpc_mode:
 *
 * - 'block' (default): every request to xmlrpc.php is answered with 403
 *   before XML-RPC is loaded. Login attempts, system.multicall, pingbacks
 *   and everything else on the endpoint stop.
 * - 'auth': only the methods that need a login are refused (the core
 *   xmlrpc_enabled filter). pingback.ping and system.listMethods keep
 *   working, so pingbacks still arrive.
 *
 * The X-Pingback header is removed in both modes (moved here from
 * WTSA_Unified_Optimizer::runtime_map() in 3.3, so it no longer depends on
 * the premium optimizer).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_XMLRPC class.
 */
class WTSA_Fixer_Disable_XMLRPC extends WTSA_Fixer_Base {

	/**
	 * The one state option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_xmlrpc_disabled';

	/**
	 * Setting: 'block' (whole endpoint, 403) or 'auth' (login methods only).
	 *
	 * @var string
	 */
	const MODE_OPTION = 'wtsa_xmlrpc_mode';

	/**
	 * The selectable modes.
	 *
	 * @return array<string,string> Mode => label.
	 */
	public static function get_modes() {
		return array(
			'block' => __( 'Block xmlrpc.php entirely (403)', 'technical-site-auditor' ),
			'auth'  => __( 'Block only the login methods', 'technical-site-auditor' ),
		);
	}

	/**
	 * The mode in effect.
	 *
	 * @return string 'block' or 'auth'.
	 */
	public static function get_mode() {
		return wtsa_xmlrpc_mode();
	}

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_xmlrpc';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Disable XML-RPC', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Close xmlrpc.php, the old remote-publishing endpoint that password-guessing bots use because one request can try hundreds of passwords. Default: the whole endpoint answers 403, which also stops pingbacks. Alternative setting: refuse only the methods that need a login, which keeps pingbacks working. Jetpack and some older apps and desktop blogging tools use XML-RPC; the current WordPress mobile apps use the REST API.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Answer xmlrpc.php with 403 (or, as a setting, refuse only its login methods). Stops XML-RPC password guessing; blocking the whole endpoint also stops pingbacks.', 'technical-site-auditor' );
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
		return array( 'xmlrpc_enabled' );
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
	 * Whether Jetpack is active.
	 *
	 * @return bool
	 */
	private function jetpack_active() {
		return class_exists( 'Jetpack' ) || defined( 'JETPACK__VERSION' );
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
			? __( 'Already active - XML-RPC is disabled.', 'technical-site-auditor' )
			: '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$stored  = get_option( self::MODE_OPTION, '' );
		$warning = '';

		// No explicit choice yet: with Jetpack active, start with the mode that
		// keeps its signed (non-login) requests working.
		if ( ! in_array( $stored, array( 'block', 'auth' ), true ) ) {
			$stored = $this->jetpack_active() ? 'auth' : 'block';
			update_option( self::MODE_OPTION, $stored, false );
		}

		update_option( self::OPTION, 1 );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array(
				'option' => self::OPTION,
				'mode'   => $stored,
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

		if ( 'block' === $stored ) {
			$message = __( 'xmlrpc.php now answers every request with 403: password guessing, system.multicall and pingbacks through it stop.', 'technical-site-auditor' );

			if ( $this->jetpack_active() ) {
				$warning = __( 'Jetpack is active and uses xmlrpc.php for its WordPress.com connection. If Jetpack features stop working, switch the XML-RPC setting to "Block only the login methods".', 'technical-site-auditor' );
			}
		} else {
			$message = __( 'XML-RPC methods that need a login are now refused, so passwords can no longer be tried through xmlrpc.php. The endpoint itself still answers, and pingbacks still arrive - use "Disable Pingbacks" or the "Block xmlrpc.php entirely" setting to stop those too.', 'technical-site-auditor' );

			if ( $this->jetpack_active() ) {
				$message .= ' ' . __( 'This mode was chosen because Jetpack is active; its signed requests keep working.', 'technical-site-auditor' );
			}
		}

		$message .= ' ' . __( 'Apps or tools that still publish through XML-RPC stop working while this is on. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		$result = array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);

		if ( '' !== $warning ) {
			$result['warning'] = $warning;
		}

		return $result;
	}

	/**
	 * Revert the fix. The mode setting is kept for the next time.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'XML-RPC is enabled again.', 'technical-site-auditor' ),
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
 * The XML-RPC mode in effect ('block' unless 'auth' was chosen).
 *
 * @return string
 */
function wtsa_xmlrpc_mode() {
	return 'auth' === get_option( 'wtsa_xmlrpc_mode', 'block' ) ? 'auth' : 'block';
}

/**
 * Filter XML-RPC enabled status (login methods), in both modes.
 *
 * @param bool $enabled Current status.
 * @return bool
 */
function wtsa_filter_xmlrpc_enabled( $enabled ) {
	if ( get_option( 'wtsa_xmlrpc_disabled' ) ) {
		return false;
	}
	return $enabled;
}

/**
 * Remove the X-Pingback header while XML-RPC is disabled.
 *
 * @param array $headers Response headers.
 * @return array
 */
function wtsa_filter_xmlrpc_pingback_header( $headers ) {
	if ( get_option( 'wtsa_xmlrpc_disabled' ) && is_array( $headers ) ) {
		unset( $headers['X-Pingback'] );
	}
	return $headers;
}

/**
 * In 'block' mode, answer requests to xmlrpc.php with 403.
 *
 * xmlrpc.php defines XMLRPC_REQUEST before it loads WordPress and only
 * builds the XML-RPC server after wp-load.php returns, so exiting here (on
 * init) happens before any method is parsed.
 *
 * @return void
 */
function wtsa_maybe_block_xmlrpc_request() {
	if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) {
		return;
	}

	if ( ! get_option( 'wtsa_xmlrpc_disabled' ) || 'block' !== wtsa_xmlrpc_mode() ) {
		return;
	}

	if ( ! headers_sent() ) {
		status_header( 403 );
		header( 'Content-Type: text/plain; charset=utf-8' );
	}

	echo 'XML-RPC services are disabled on this site.';
	exit;
}

add_filter( 'xmlrpc_enabled', 'wtsa_filter_xmlrpc_enabled' );
add_filter( 'wp_headers', 'wtsa_filter_xmlrpc_pingback_header' );

// This file is required from wtsa_init() on 'init' priority 5; WP_Hook never
// returns to a priority it has already passed, so act now when init is under
// way and hook init otherwise.
if ( did_action( 'init' ) ) {
	wtsa_maybe_block_xmlrpc_request();
} else {
	add_action( 'init', 'wtsa_maybe_block_xmlrpc_request', 1 );
}
