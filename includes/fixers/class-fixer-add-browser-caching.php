<?php
/**
 * Fixer: Add Browser Caching.
 *
 * Adds per-type Expires / Cache-Control rules for static files via .htaccess
 * (mod_expires + mod_headers).
 *
 * Unlike the header fixes, this one cannot move to PHP: the headers have to
 * be attached to CSS, JS, fonts and images, which the web server hands out
 * without ever invoking PHP. On a server that does not read .htaccess the
 * fixer refuses with a reason and the equivalent nginx directives.
 *
 * 3.3 rules: only static file types get a lifetime. There is no
 * ExpiresDefault (it also applied to RSS feeds, robots.txt and exports), no
 * rule for HTML/JSON/XML (WordPress and page caches decide those), and the
 * Cache-Control header is set per FilesMatch group with the same lifetime as
 * the Expires rule, without "always", so 404 responses are not cached.
 *
 * No issue maps to it (no check measures browser caching), so it is an
 * Optimize page card only. State is the .htaccess section.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_Browser_Caching class.
 */
class WTSA_Fixer_Add_Browser_Caching extends WTSA_Fixer_Base {

	/**
	 * .htaccess section name.
	 *
	 * @var string
	 */
	const SECTION = 'Performance - Browser Caching';

	/**
	 * Htaccess manager instance.
	 *
	 * @var WTSA_Htaccess_Manager
	 */
	private $htaccess;

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct();
		$this->htaccess = WTSA_Htaccess_Manager::instance();
	}

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'add_browser_caching';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Add Browser Caching', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add .htaccess rules that let browsers keep static files: images (including WebP and AVIF), icons and fonts for one year; CSS, JavaScript, PDF, audio and video for one month. Pages, feeds and other dynamic responses are not touched. A changed file keeps its old copy in a visitor\'s browser until it expires, unless its URL changes (WordPress adds ?ver= to scripts and styles).', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Let browsers cache images and fonts for a year and CSS/JS for a month via .htaccess (Apache/LiteSpeed). Pages and feeds are not affected.', 'technical-site-auditor' );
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
		return 'performance';
	}

	/**
	 * No check measures browser caching, so no issue maps to this fix.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array();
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
	 * The 3.2 bookkeeping option, deleted when the fix is undone.
	 *
	 * @return string[]
	 */
	public function get_legacy_option_names() {
		return array( 'wtsa_add_browser_caching' );
	}

	/**
	 * Active = our section is in an .htaccess this server reads.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->htaccess->is_apache() && $this->htaccess->has_section( self::SECTION );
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
	 * Revert only removes our own marked section.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}

	/**
	 * Check if fix can be applied.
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
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - the browser caching rules are in .htaccess.', 'technical-site-auditor' );
		}

		$support = $this->htaccess->check_support();

		if ( empty( $support['supported'] ) ) {
			return $support['reason'] . ' ' . $this->server_config_hint();
		}

		$existing = $this->htaccess->check_existing_rule( 'browser_caching' );

		if ( ! empty( $existing['exists'] ) ) {
			$source = ! empty( $existing['source'] ) ? $existing['source'] : __( 'another rule', 'technical-site-auditor' );

			return sprintf(
				/* translators: %s: source of existing rule */
				__( 'Browser caching rules (mod_expires) already exist in .htaccess (%s). Adding a second set would conflict with them.', 'technical-site-auditor' ),
				$source
			);
		}

		return '';
	}

	/**
	 * The rules written to .htaccess.
	 *
	 * @return string
	 */
	private function rules() {
		$year  = array(
			'image/avif',
			'image/gif',
			'image/jpeg',
			'image/png',
			'image/webp',
			'image/svg+xml',
			'image/x-icon',
			'image/vnd.microsoft.icon',
			'font/ttf',
			'font/otf',
			'font/woff',
			'font/woff2',
			'application/font-woff',
			'application/font-woff2',
			'application/vnd.ms-fontobject',
		);
		$month = array(
			'text/css',
			'application/javascript',
			'application/x-javascript',
			'text/javascript',
			'application/pdf',
			'audio/mpeg',
			'audio/ogg',
			'video/mp4',
			'video/ogg',
			'video/webm',
		);

		$rules  = "<IfModule mod_expires.c>\n";
		$rules .= "    ExpiresActive On\n";

		foreach ( $year as $type ) {
			$rules .= '    ExpiresByType ' . $type . ' "access plus 1 year"' . "\n";
		}

		foreach ( $month as $type ) {
			$rules .= '    ExpiresByType ' . $type . ' "access plus 1 month"' . "\n";
		}

		$rules .= "</IfModule>\n";
		$rules .= "<IfModule mod_headers.c>\n";
		$rules .= '    <FilesMatch "\.(avif|gif|ico|jpe?g|png|svg|webp|eot|otf|ttf|woff2?)$">' . "\n";
		$rules .= '        Header set Cache-Control "public, max-age=31536000"' . "\n";
		$rules .= "    </FilesMatch>\n";
		$rules .= '    <FilesMatch "\.(css|js|mjs|pdf|mp3|mp4|ogg|ogv|webm)$">' . "\n";
		$rules .= '        Header set Cache-Control "public, max-age=2592000"' . "\n";
		$rules .= "    </FilesMatch>\n";
		$rules .= '</IfModule>';

		return $rules;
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

		$rules  = $this->rules();
		$result = $this->htaccess->add_rules( $rules, self::SECTION, array() );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		// The undo record is only written after the rules are on disk and the
		// health check passed, so a failed apply never leaves an active row.
		$backup_id = $this->backup->create_backup(
			'file',
			$this->get_action(),
			$this->get_description(),
			array(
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

		$message = __( 'Browser caching rules for static files were added to .htaccess.', 'technical-site-auditor' );

		if ( 'unverified' === $result ) {
			$message .= ' ' . __( 'The site could not be checked afterwards (loopback requests appear to be blocked); open a page to confirm it still loads.', 'technical-site-auditor' );
		}

		$message .= ' ' . __( 'This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		return array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * The equivalent server configuration for servers that ignore .htaccess.
	 *
	 * @return string
	 */
	private function server_config_hint() {
		return sprintf(
			/* translators: %s: nginx configuration snippet */
			__( 'Caching headers for static files have to be set in the server configuration on this server. On nginx, add this to your server block: %s', 'technical-site-auditor' ),
			WTSA_Htaccess_Manager::nginx_snippet( 'browser_caching' )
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

		$result = $this->htaccess->remove_rules( $section );

		if ( is_wp_error( $result ) ) {
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		delete_option( 'wtsa_add_browser_caching' );

		if ( 'absent' === $result ) {
			return array(
				'success' => true,
				'message' => __( 'The browser caching rules were no longer in .htaccess, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'The browser caching rules were removed from .htaccess. Visitors\' browsers keep files they already cached until those expire.', 'technical-site-auditor' );

		if ( 'unhashed' === $result ) {
			$message .= ' ' . __( 'The section was written before this plugin started recording block hashes, so it could not be confirmed unmodified before removal.', 'technical-site-auditor' );
		}

		return array(
			'success' => true,
			'message' => $message,
		);
	}
}
