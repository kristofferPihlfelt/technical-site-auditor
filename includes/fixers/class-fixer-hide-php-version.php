<?php
/**
 * Fixer: Hide PHP Version Header.
 *
 * Removes the X-Powered-By response header.
 *
 * By default this happens in PHP (header_remove() on `send_headers`), which
 * works on every server: X-Powered-By is emitted by PHP itself via the
 * expose_php ini setting, so PHP is also the right place to take it away
 * again. The .htaccess variant ("Header always unset X-Powered-By") remains
 * available as an opt-in optimisation - it also strips the header from static
 * files and error responses that never reach PHP.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Hide_PHP_Version class.
 */
class WTSA_Fixer_Hide_PHP_Version extends WTSA_Fixer_Base {

	/**
	 * Option enabling the PHP (send_headers) path.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_hide_php_version';

	/**
	 * .htaccess section name used by the opt-in .htaccess variant.
	 *
	 * @var string
	 */
	const SECTION = 'Hide PHP Version';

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
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'hide_php_version_header';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Hide PHP Version', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Remove the X-Powered-By header that reveals the PHP version (sent by WordPress on any server).', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Hide PHP version from HTTP headers (X-Powered-By)', 'technical-site-auditor' );
	}

	/**
	 * Whether our own .htaccess block is present AND meaningful.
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
	 * Whether some other source already unsets the header.
	 *
	 * @return array{exists:bool,source:string}
	 */
	private function foreign_rule() {
		if ( ! $this->htaccess->is_apache() ) {
			return array(
				'exists' => false,
				'source' => '',
			);
		}

		$existing = $this->htaccess->check_existing_rule( 'php_version' );

		if ( empty( $existing['exists'] ) || $this->has_live_htaccess_block() ) {
			return array(
				'exists' => false,
				'source' => '',
			);
		}

		return array(
			'exists' => true,
			'source' => isset( $existing['source'] ) ? $existing['source'] : '',
		);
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
	 * The canonical option (PHP delivery).
	 *
	 * @return string
	 */
	public function get_option_name() {
		return self::OPTION;
	}

	/**
	 * Slug used before 3.2 canonicalised it.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'hide_php_version' );
	}

	/**
	 * State outside the database only when the .htaccess variant was used.
	 *
	 * The default PHP delivery is just an option: deleting it is a complete
	 * undo, so a missing undo record must not block deactivation.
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

		$foreign = $this->foreign_rule();

		return ! $foreign['exists'];
	}

	/**
	 * Get status info with specific reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( get_option( self::OPTION ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - WordPress removes the X-Powered-By header from every response', 'technical-site-auditor' ),
			);
		}

		if ( $this->has_live_htaccess_block() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - the header is unset in .htaccess', 'technical-site-auditor' ),
			);
		}

		$foreign = $this->foreign_rule();

		if ( $foreign['exists'] ) {
			$source = $foreign['source'] ? $foreign['source'] : __( 'another source', 'technical-site-auditor' );

			return array(
				'can_apply' => false,
				'reason'    => sprintf(
					/* translators: %s: source of existing rule */
					__( 'Already configured by %s', 'technical-site-auditor' ),
					$source
				),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$foreign = $this->foreign_rule();

		if ( $foreign['exists'] ) {
			$source = $foreign['source'] ? $foreign['source'] : __( 'another source', 'technical-site-auditor' );

			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: source of existing rule */
					__( 'PHP version header is already hidden by %s.', 'technical-site-auditor' ),
					$source
				),
			);
		}

		$method = $this->htaccess->header_method( $this->get_action(), self::SECTION, $this->method );

		if ( 'htaccess' === $method ) {
			$result = $this->apply_htaccess();

			if ( $result['success'] ) {
				return $result;
			}

			if ( class_exists( 'WTSA_Logger' ) ) {
				$logger = new WTSA_Logger();
				$logger->warning( 'hide_php_version_htaccess_failed: ' . $result['message'], array( 'fallback' => 'php' ) );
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
	 * Apply via WordPress `send_headers` (the default path).
	 *
	 * @return array
	 */
	private function apply_php() {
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

		$message = __( 'WordPress now removes the X-Powered-By header from every response it generates, on any web server.', 'technical-site-auditor' );

		$message .= ' ' . $this->absence_note( $this->htaccess->verify_header( 'X-Powered-By' ), 'php' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Apply via .htaccess (opt-in).
	 *
	 * @return array
	 */
	private function apply_htaccess() {
		// 'always' also covers error responses; the plain variant is kept as
		// well because some SAPIs only apply one table.
		$rules  = 'Header always unset X-Powered-By' . "\n";
		$rules .= 'Header unset X-Powered-By';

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
				'message' => __( 'Could not record revert information, so the change was rolled back. Please try again.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'Rules to unset the X-Powered-By header were added to .htaccess.', 'technical-site-auditor' );

		$verified = $this->htaccess->verify_header( 'X-Powered-By' );

		if ( $unverified_site && null !== $verified ) {
			$verified = null;
		}

		$message .= ' ' . $this->absence_note( $verified, 'htaccess' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Verification note for a fix whose success means the header is GONE.
	 *
	 * The generic note in the htaccess manager reads the other way round, so
	 * this fix phrases its own three outcomes.
	 *
	 * @param bool|null $present Whether the header was still detected.
	 * @param string    $method  'php' or 'htaccess'.
	 * @return string
	 */
	private function absence_note( $present, $method ) {
		if ( false === $present ) {
			return __( 'Verified: the X-Powered-By header is no longer present in server responses.', 'technical-site-auditor' );
		}

		if ( true === $present ) {
			if ( 'php' === $method ) {
				return __( 'Note: X-Powered-By is still being sent. It is coming from something in front of WordPress — a proxy, load balancer or CDN — rather than from PHP, so it has to be removed there.', 'technical-site-auditor' );
			}

			return __( 'Note: rules were written but X-Powered-By is still being sent — your server may not process .htaccess directives, or the header is added by a proxy in front of it. Reverting and re-applying will use the PHP method, which works on any server.', 'technical-site-auditor' );
		}

		return __( 'Note: the change was applied but could not be verified (loopback requests appear to be blocked on this server).', 'technical-site-auditor' );
	}

	/**
	 * Revert the fix.
	 *
	 * Removes whichever variant is in place, so a site that applied the
	 * .htaccess version under an older release reverts cleanly.
	 *
	 * @param array $backup_data Original data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		$section = ( is_array( $backup_data ) && ! empty( $backup_data['section'] ) ) ? $backup_data['section'] : self::SECTION;

		$removed  = array();
		$warnings = array();

		// .htaccess FIRST, the option only after that succeeded, so a failed
		// revert never leaves a half-undone fix behind an active undo record.
		// Also off Apache when our block is there: left behind, it would come
		// back to life (untracked) on a move back to Apache.
		if ( $this->htaccess->is_apache() || $this->htaccess->has_section( $section ) ) {
			$result = $this->htaccess->remove_rules( $section );

			if ( is_wp_error( $result ) ) {
				return array(
					'success' => false,
					'message' => $result->get_error_message() . ' ' . __( 'Nothing was changed, so the X-Powered-By header is still hidden.', 'technical-site-auditor' ),
				);
			}

			if ( 'absent' !== $result ) {
				$removed[] = __( 'the .htaccess rules', 'technical-site-auditor' );

				if ( 'unhashed' === $result ) {
					$warnings[] = __( 'The .htaccess section was written before this plugin started recording block hashes, so it could not be confirmed unmodified before removal.', 'technical-site-auditor' );
				}
			}
		}

		if ( false !== get_option( self::OPTION, false ) ) {
			delete_option( self::OPTION );
			$removed[] = __( 'the PHP header removal', 'technical-site-auditor' );
		}

		if ( empty( $removed ) ) {
			return array(
				'success' => true,
				'message' => __( 'The X-Powered-By header was not being hidden, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'The X-Powered-By header (PHP version) is sent again if PHP is configured to send it.', 'technical-site-auditor' );

		if ( ! empty( $warnings ) ) {
			$message .= ' ' . implode( ' ', $warnings );
		}

		return array(
			'success' => true,
			'message' => $message,
		);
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
		return array( 'php_version_exposed' );
	}
}

/**
 * Remove the X-Powered-By header from the response.
 *
 * PHP adds this header itself when expose_php=On, and header_remove() takes it
 * off again before anything is flushed. Also runs on `init` so requests that
 * never reach `send_headers` (REST, admin-ajax, feeds) are covered too.
 *
 * @return void
 */
function wtsa_hide_php_version_header() {
	if ( ! get_option( 'wtsa_hide_php_version' ) ) {
		return;
	}

	if ( headers_sent() ) {
		return;
	}

	header_remove( 'X-Powered-By' );
}

add_action( 'send_headers', 'wtsa_hide_php_version_header', 1 );

// The init leg is a belt-and-braces removal for requests that never reach
// send_headers. It cannot be registered at priority 1 from here: this file is
// required from wtsa_init() on 'init' priority 5, and WP_Hook never returns to
// a priority it has already passed, so the callback would never run.
if ( did_action( 'init' ) ) {
	wtsa_hide_php_version_header();
} else {
	add_action( 'init', 'wtsa_hide_php_version_header', 1 );
}
