<?php
/**
 * Checker Base class.
 *
 * Abstract base class for all checkers.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_Base abstract class.
 *
 * All checkers must extend this class.
 */
abstract class WTSA_Checker_Base {

	/**
	 * Thresholds from settings.
	 *
	 * @var array
	 */
	protected $thresholds;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->thresholds = get_option( 'wtsa_thresholds', array() );
	}

	/**
	 * Get the checker slug.
	 *
	 * @return string Unique identifier.
	 */
	abstract public function get_slug();

	/**
	 * Get the checker name for display.
	 *
	 * @return string Human-readable name.
	 */
	abstract public function get_name();

	/**
	 * Get issue definitions for this checker.
	 *
	 * Each issue type should have:
	 * - 'severity': 'critical', 'warning', or 'notice'
	 * - 'fix_type': 'auto', 'guided', 'dev', or 'server'
	 * - 'title': Short title
	 * - 'description': Detailed description
	 * - 'fixer': (optional) Fixer class slug
	 *
	 * @return array Issue definitions keyed by issue_type.
	 */
	abstract public function get_issue_definitions();

	/**
	 * Run checks on a context.
	 *
	 * @param array $context Context object (URL context or site-wide context).
	 * @return array Array of issue objects.
	 */
	abstract public function check( $context );

	/**
	 * Whether this checker runs per-URL (true) or site-wide (false).
	 *
	 * @return bool True for per-URL, false for site-wide.
	 */
	public function is_per_url() {
		return true;
	}

	/**
	 * Whether this checker requires premium.
	 *
	 * @return bool True if premium required.
	 */
	public function requires_premium() {
		return false;
	}

	/**
	 * Whether this checker is available (dependencies met).
	 *
	 * Override in subclasses that depend on other plugins.
	 *
	 * @return bool True if available.
	 */
	public function is_available() {
		return true;
	}

	/**
	 * Get required integration slug.
	 *
	 * @return string|null Integration slug or null.
	 */
	public function get_required_integration() {
		return null;
	}

	/**
	 * Whether this checker is enabled in settings.
	 *
	 * @return bool True if enabled.
	 */
	public function is_enabled() {
		return wtsa_is_checker_enabled( $this->get_slug() );
	}

	/**
	 * Create an issue object.
	 *
	 * @param string $type    Issue type from get_issue_definitions().
	 * @param string $url     URL where issue was found.
	 * @param array  $details Optional additional details.
	 * @return array Issue object.
	 */
	protected function create_issue( $type, $url, $details = array() ) {
		$definitions = $this->get_issue_definitions();

		if ( ! isset( $definitions[ $type ] ) ) {
			return array();
		}

		$definition = $definitions[ $type ];

		$issue = array(
			'checker'     => $this->get_slug(),
			'issue_type'  => $type,
			'url'         => $url,
			'severity'    => isset( $definition['severity'] ) ? $definition['severity'] : 'warning',
			'fix_type'    => isset( $definition['fix_type'] ) ? $definition['fix_type'] : 'guided',
			'title'       => isset( $definition['title'] ) ? $definition['title'] : $type,
			'description' => isset( $definition['description'] ) ? $definition['description'] : '',
		);

		// Add post_id if provided.
		if ( isset( $details['post_id'] ) ) {
			$issue['post_id'] = $details['post_id'];
			unset( $details['post_id'] );
		}

		// Add remaining details.
		if ( ! empty( $details ) ) {
			$issue['details'] = $details;
		}

		// Add fixer slug if available.
		if ( isset( $definition['fixer'] ) ) {
			$issue['fixer'] = $definition['fixer'];
		}

		return $issue;
	}

	/**
	 * Get a threshold value.
	 *
	 * @param string $key     Threshold key.
	 * @param mixed  $default Default value.
	 * @return mixed Threshold value.
	 */
	protected function threshold( $key, $default = null ) {
		return isset( $this->thresholds[ $key ] ) ? $this->thresholds[ $key ] : $default;
	}

	/**
	 * Extract text content from HTML.
	 *
	 * @param string $html HTML string.
	 * @return string Plain text.
	 */
	protected function extract_text( $html ) {
		// Remove script and style tags.
		$html = preg_replace( '/<script[^>]*>.*?<\/script>/is', '', $html );
		$html = preg_replace( '/<style[^>]*>.*?<\/style>/is', '', $html );

		// Strip remaining HTML tags.
		$text = wp_strip_all_tags( $html );

		// Normalize whitespace.
		$text = preg_replace( '/\s+/', ' ', $text );

		return trim( $text );
	}

	/**
	 * Count words in text.
	 *
	 * @param string $text Text to count words in.
	 * @return int Word count.
	 */
	protected function count_words( $text ) {
		$text = $this->extract_text( $text );

		if ( empty( $text ) ) {
			return 0;
		}

		return str_word_count( $text );
	}

	/**
	 * Get all elements matching an XPath query.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $query XPath query.
	 * @return DOMNodeList|false Results.
	 */
	protected function query( $xpath, $query ) {
		return $xpath->query( $query );
	}

	/**
	 * Get first element matching an XPath query.
	 *
	 * @param DOMXPath $xpath XPath instance.
	 * @param string   $query XPath query.
	 * @return DOMNode|null First matching element or null.
	 */
	protected function query_first( $xpath, $query ) {
		$result = $xpath->query( $query );
		return $result && $result->length > 0 ? $result->item( 0 ) : null;
	}

	/**
	 * Check if URL is internal.
	 *
	 * @param string $url URL to check.
	 * @return bool True if internal.
	 */
	protected function is_internal_url( $url ) {
		if ( empty( $url ) ) {
			return false;
		}

		// Relative URLs are internal.
		if ( strpos( $url, '/' ) === 0 && strpos( $url, '//' ) !== 0 ) {
			return true;
		}

		// Protocol-relative URLs starting with site domain.
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$url_host  = wp_parse_url( $url, PHP_URL_HOST );

		return $url_host === $site_host;
	}

	/**
	 * Normalize a URL to full form.
	 *
	 * @param string $url     URL to normalize.
	 * @param string $base    Base URL for relative URLs.
	 * @return string Normalized URL.
	 */
	protected function normalize_url( $url, $base = '' ) {
		if ( empty( $url ) ) {
			return '';
		}

		// Already absolute.
		if ( preg_match( '#^https?://#i', $url ) ) {
			return $url;
		}

		// Protocol-relative.
		if ( strpos( $url, '//' ) === 0 ) {
			return 'https:' . $url;
		}

		// Relative to root.
		if ( strpos( $url, '/' ) === 0 ) {
			return home_url( $url );
		}

		// Relative to current page.
		if ( ! empty( $base ) ) {
			return trailingslashit( dirname( $base ) ) . $url;
		}

		return $url;
	}

	/**
	 * Get integrations instance.
	 *
	 * @return WTSA_Integrations Integrations instance.
	 */
	protected function get_integrations() {
		return WTSA_Core::instance()->get_integrations();
	}
}
