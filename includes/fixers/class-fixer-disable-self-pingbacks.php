<?php
/**
 * Fixer: Disable Self-Pingbacks.
 *
 * When a post links to another post on the same site, WordPress sends that
 * post a pingback and a "Pingback: ..." comment appears under it. This fix
 * removes links to this site's own host from the list WordPress is about to
 * ping (the pre_ping action). Pingbacks to other sites are unchanged.
 *
 * Works with nothing but this file loaded: the runtime reads one option.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Disable_Self_Pingbacks class.
 */
class WTSA_Fixer_Disable_Self_Pingbacks extends WTSA_Fixer_Base {

	/**
	 * On/off option (the performance checker reads this name too).
	 */
	const OPTION = 'wtsa_disable_self_pingbacks';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'disable_self_pingbacks';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Disable Self-Pingbacks', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Stops WordPress from sending pingbacks to your own posts when you link between them, so no "Pingback:" comments appear under your own articles. Pingbacks to other sites keep working. Self-pingbacks that already exist are not deleted.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'content';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'self_pingbacks_enabled' );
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
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return ! $this->is_active();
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
			array( 'option_was_set' => (bool) get_option( self::OPTION ) ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( self::OPTION, true );

		return array(
			'success'   => true,
			'message'   => __( 'Links to your own posts no longer trigger pingbacks. Existing pingback comments stay; delete them under Comments if you want.', 'technical-site-auditor' ),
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
		unset( $backup_data );

		delete_option( self::OPTION );

		return array(
			'success' => true,
			'message' => __( 'Self-pingbacks are sent again when you link between your own posts.', 'technical-site-auditor' ),
		);
	}
}

// Runtime. pre_ping passes the link list by reference. Not an init hook.
add_action( 'pre_ping', 'wtsa_disable_self_pingbacks', 10, 1 );

/**
 * Remove links to this site from the pingback list.
 *
 * @param array $links Links about to be pinged (by reference).
 * @return void
 */
function wtsa_disable_self_pingbacks( &$links ) {
	if ( ! is_array( $links ) || ! get_option( 'wtsa_disable_self_pingbacks' ) ) {
		return;
	}

	$own_hosts = array();

	foreach ( array( home_url(), site_url() ) as $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );

		if ( is_string( $host ) && '' !== $host ) {
			$host                     = strtolower( $host );
			$own_hosts[ $host ]       = true;
			$own_hosts[ 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : 'www.' . $host ] = true;
		}
	}

	foreach ( $links as $key => $link ) {
		$link = is_string( $link ) ? trim( $link ) : '';
		$host = '' !== $link ? wp_parse_url( ( 0 === strpos( $link, '//' ) ? 'https:' : '' ) . $link, PHP_URL_HOST ) : null;

		if ( is_string( $host ) && isset( $own_hosts[ strtolower( $host ) ] ) ) {
			unset( $links[ $key ] );
		}
	}
}
