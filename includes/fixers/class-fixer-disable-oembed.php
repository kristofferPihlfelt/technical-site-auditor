<?php
/**
 * Disable oEmbed Fixer.
 *
 * Disables WordPress oEmbed discovery and embedding features.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_oEmbed class.
 */
class WTSA_Fixer_Disable_oEmbed extends WTSA_Fixer_Base {

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_oembed';
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable oEmbed discovery (prevents others from embedding your content)', 'technical-site-auditor' );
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
		return array( 'oembed_enabled', 'unnecessary_scripts' );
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
	 * Check if oEmbed is already disabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return parent::is_active() || get_option( 'wtsa_disable_oembed' );
	}

	/**
	 * Get legacy option name.
	 *
	 * @return string
	 */
	public function get_legacy_option_name() {
		return 'wtsa_disable_oembed';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'oembed_enabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_disable_oembed', true );

		return array(
			'success'   => true,
			'message'   => __( 'oEmbed discovery disabled. Other sites can no longer auto-embed your posts. You can still embed content from other sites.', 'technical-site-auditor' ),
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
		delete_option( 'wtsa_disable_oembed' );

		return array(
			'success' => true,
			'message' => __( 'oEmbed discovery re-enabled.', 'technical-site-auditor' ),
		);
	}
}

/**
 * Disable oEmbed when option is set.
 */
function wtsa_disable_oembed_init() {
	if ( ! get_option( 'wtsa_disable_oembed' ) ) {
		return;
	}

	// Remove oEmbed discovery links from head.
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );

	// Remove oEmbed-specific JavaScript from the front-end.
	remove_action( 'wp_head', 'wp_oembed_add_host_js' );

	// Remove the REST API oEmbed route.
	remove_action( 'rest_api_init', 'wp_oembed_register_route' );

	// Disable oEmbed auto-discovery.
	add_filter( 'embed_oembed_discover', '__return_false' );

	// Remove oEmbed response headers.
	remove_filter( 'oembed_response_data', 'get_oembed_response_data_rich', 10 );

	// Remove oEmbed link rel.
	remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );

	// Disable XML-RPC oEmbed methods.
	add_filter( 'xmlrpc_methods', 'wtsa_disable_xmlrpc_oembed' );
}
add_action( 'init', 'wtsa_disable_oembed_init', 9999 );

/**
 * Remove XML-RPC oEmbed methods.
 *
 * @param array $methods XML-RPC methods.
 * @return array
 */
function wtsa_disable_xmlrpc_oembed( $methods ) {
	unset( $methods['wp.oembed'] );
	return $methods;
}
