<?php
/**
 * Fixer: Add GZIP Compression.
 *
 * Enables compression via .htaccess mod_deflate.
 *
 * Unlike the header fixes, this one cannot move to PHP: compression has to
 * cover CSS, JS, fonts and SVG, which the web server hands out without ever
 * invoking PHP. On a server that does not read .htaccess the fixer therefore
 * refuses with a reason and hands the user the equivalent nginx directives
 * instead of writing a file that will be ignored.
 *
 * State is the WTSA section in the root .htaccess, nothing else: the
 * wtsa_add_gzip_compression bookkeeping option of 3.2 is only cleaned up.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Add_GZIP class.
 */
class WTSA_Fixer_Add_GZIP extends WTSA_Fixer_Base {

	/**
	 * .htaccess section name.
	 *
	 * @var string
	 */
	const SECTION = 'Performance - GZIP Compression';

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
		return 'add_gzip_compression';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Enable GZIP Compression', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Add mod_deflate rules to .htaccess so HTML, CSS, JavaScript, JSON, XML, SVG and font files are sent compressed (Apache and LiteSpeed). Images such as JPEG, PNG and WebP are already compressed and are left alone.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Add compression rules to .htaccess for HTML, CSS, JavaScript, SVG and fonts (Apache/LiteSpeed only).', 'technical-site-auditor' );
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
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'gzip_disabled' );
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
		return array( 'wtsa_add_gzip_compression' );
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
	 * Why the fix cannot be applied, or ''.
	 *
	 * @return string
	 */
	private function blocking_reason() {
		if ( $this->is_active() ) {
			return __( 'Already active - the compression rules are in .htaccess.', 'technical-site-auditor' );
		}

		$support = $this->htaccess->check_support();

		if ( empty( $support['supported'] ) ) {
			return $support['reason'] . ' ' . $this->server_config_hint();
		}

		$existing = $this->htaccess->check_existing_rule( 'gzip' );

		if ( ! empty( $existing['exists'] ) ) {
			$source = ! empty( $existing['source'] ) ? $existing['source'] : __( 'another rule', 'technical-site-auditor' );

			return sprintf(
				/* translators: %s: source of existing rule */
				__( 'Compression rules already exist in .htaccess (%s). If responses are still not compressed, mod_deflate is probably not available - ask your host to enable compression.', 'technical-site-auditor' ),
				$source
			);
		}

		return '';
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
	 * The rules written to .htaccess.
	 *
	 * @return string
	 */
	private function rules() {
		$types = array(
			'application/javascript',
			'application/json',
			'application/ld+json',
			'application/manifest+json',
			'application/rss+xml',
			'application/atom+xml',
			'application/vnd.ms-fontobject',
			'application/x-font-opentype',
			'application/x-font-truetype',
			'application/x-font-ttf',
			'application/x-javascript',
			'application/xhtml+xml',
			'application/xml',
			'font/eot',
			'font/opentype',
			'font/otf',
			'font/ttf',
			'image/svg+xml',
			'image/x-icon',
			'text/css',
			'text/html',
			'text/javascript',
			'text/plain',
			'text/xml',
		);

		$rules = "<IfModule mod_deflate.c>\n";

		foreach ( $types as $type ) {
			$rules .= '    AddOutputFilterByType DEFLATE ' . $type . "\n";
		}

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

		$unverified_site = ( 'unverified' === $result );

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

		$message  = __( 'Compression rules were added to .htaccess.', 'technical-site-auditor' );
		$verified = $this->verify_compression();
		$warning  = '';

		if ( is_string( $verified ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: content encoding, e.g. gzip or br */
				__( 'Verified: the homepage is now served compressed (Content-Encoding: %s).', 'technical-site-auditor' ),
				$verified
			);
		} elseif ( false === $verified && ! $unverified_site ) {
			$warning = __( 'The rules were written, but the homepage is still served uncompressed. The server may not read .htaccess (AllowOverride), mod_deflate may be missing, or a cache/CDN serves an old copy. Clear caches and re-scan; if it stays uncompressed, ask your host to enable compression and undo this fix.', 'technical-site-auditor' );
		} else {
			$message .= ' ' . __( 'Compression could not be verified (loopback requests appear to be blocked on this server).', 'technical-site-auditor' );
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
	 * Check whether the homepage is served compressed.
	 *
	 * Any of gzip, x-gzip, deflate, br or zstd counts (Content-Encoding is a
	 * comma-separated list). The body is not decoded, only the header read.
	 *
	 * @return string|false|null The encoding found, false when uncompressed,
	 *                           null when the request failed.
	 */
	private function verify_compression() {
		$url = add_query_arg( 'wtsa-verify', wp_generate_password( 8, false, false ), home_url( '/' ) );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 15,
				'sslverify'   => false,
				'redirection' => 3,
				'decompress'  => false,
				'headers'     => array(
					'Accept-Encoding' => 'gzip, deflate, br, zstd',
					'Cache-Control'   => 'no-cache, max-age=0',
					'Pragma'          => 'no-cache',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$encoding = wp_remote_retrieve_header( $response, 'content-encoding' );

		if ( is_array( $encoding ) ) {
			$encoding = implode( ',', $encoding );
		}

		foreach ( array_map( 'trim', explode( ',', strtolower( (string) $encoding ) ) ) as $token ) {
			if ( in_array( $token, array( 'gzip', 'x-gzip', 'deflate', 'br', 'zstd' ), true ) ) {
				return $token;
			}
		}

		return false;
	}

	/**
	 * The equivalent server configuration for servers that ignore .htaccess.
	 *
	 * @return string
	 */
	private function server_config_hint() {
		return sprintf(
			/* translators: %s: nginx configuration snippet */
			__( 'Compression has to be enabled in the server configuration on this server. On nginx, add this to your server block: %s', 'technical-site-auditor' ),
			WTSA_Htaccess_Manager::nginx_snippet( 'gzip' )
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
			// A user-edited section is reported, never clobbered. The rules
			// are still in force, so this is a failed revert, not a quiet one.
			return array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		}

		delete_option( 'wtsa_add_gzip_compression' );

		if ( 'absent' === $result ) {
			return array(
				'success' => true,
				'message' => __( 'The compression rules were no longer in .htaccess, so nothing had to be removed.', 'technical-site-auditor' ),
			);
		}

		$message = __( 'The compression rules were removed from .htaccess.', 'technical-site-auditor' );

		if ( 'unhashed' === $result ) {
			$message .= ' ' . __( 'The section was written before this plugin started recording block hashes, so it could not be confirmed unmodified before removal.', 'technical-site-auditor' );
		}

		return array(
			'success' => true,
			'message' => $message,
		);
	}
}
