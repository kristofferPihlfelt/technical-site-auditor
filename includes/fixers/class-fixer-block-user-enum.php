<?php
/**
 * Block User Enumeration Fixer.
 *
 * 3.3 merged three fixes that each closed part of the same hole into this
 * one: block_user_enum (REST + ?author=N redirect), disable_rest_users (REST
 * only, in class-fixer-cleanup.php) and block_author_enumeration (?author=N
 * 403 + REST, in class-fixer-security-extras.php). Their options are read as
 * legacy names until is_active()/apply() migrates them, and their slugs stay
 * resolvable through get_legacy_actions(), so old undo records still revert.
 *
 * What it does for logged-out visitors:
 * - /wp-json/wp/v2/users (and every /wp/v2/users/... route) is removed;
 * - /?author=N is answered with 403 on template_redirect priority 0, before
 *   redirect_canonical() could redirect to /author/<slug>/;
 * - the core users sitemap (wp-sitemap-users-1.xml) is not registered;
 * - the oEmbed response no longer carries author_url (the archive URL that
 *   contains the slug).
 *
 * What it does NOT do: /author/<slug>/ archives and the author links in
 * themes keep working and keep showing the slug, because that is how
 * WordPress builds author URLs. On plain permalinks the only author archive
 * URL is ?author=N, so author archives are unavailable to logged-out
 * visitors there.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Block_User_Enumeration class.
 */
class WTSA_Fixer_Block_User_Enumeration extends WTSA_Fixer_Base {

	/**
	 * The one option of this fix.
	 *
	 * @var string
	 */
	const OPTION = 'wtsa_block_user_enumeration';

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'block_user_enumeration';
	}

	/**
	 * Card label.
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Block User Enumeration', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'For logged-out visitors: removes the REST API users endpoint, answers /?author=N with 403 instead of redirecting to the author archive, and removes the users sitemap. Author archives at /author/name/ keep working; on plain permalinks, where ?author=N is the only author archive URL, they become unavailable to logged-out visitors.', 'technical-site-auditor' );
	}

	/**
	 * Optimize page description.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return __( 'Hide user names from logged-out visitors: blocks the REST API users endpoint, ?author=N lookups (403) and the users sitemap. /author/name/ archives are not removed.', 'technical-site-auditor' );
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
		return array( 'rest_api_user_enum', 'author_enumeration' );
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
	 * Options the three pre-3.3 fixes wrote.
	 *
	 * @return string[]
	 */
	public function get_legacy_option_names() {
		return self::legacy_options();
	}

	/**
	 * Slugs of the three pre-3.3 fixes, so their undo records resolve.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array( 'block_user_enum', 'disable_rest_users', 'block_author_enumeration' );
	}

	/**
	 * Legacy option names (static so the runtime helper can share them).
	 *
	 * @return string[]
	 */
	public static function legacy_options() {
		return array( 'wtsa_block_user_enum', 'wtsa_disable_rest_users', 'wtsa_block_author_enumeration' );
	}

	/**
	 * Whether the fix is on. Migrates the pre-3.3 options once.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( get_option( self::OPTION ) ) {
			return true;
		}

		return $this->migrate_legacy_options();
	}

	/**
	 * Move any of the three legacy options to the merged option.
	 *
	 * @return bool True when a legacy option was on (and is now migrated).
	 */
	private function migrate_legacy_options() {
		$found = false;

		foreach ( self::legacy_options() as $legacy ) {
			if ( false === get_option( $legacy, false ) ) {
				continue;
			}

			if ( get_option( $legacy ) ) {
				$found = true;
			}

			delete_option( $legacy );
		}

		if ( $found ) {
			update_option( self::OPTION, 1 );
		}

		return $found;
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
			? __( 'Already active - user enumeration is blocked for logged-out visitors.', 'technical-site-auditor' )
			: '';
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		$this->migrate_legacy_options();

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

		$message = __( 'User enumeration is now blocked for logged-out visitors: the REST API users endpoint is gone, /?author=N answers 403 and the users sitemap is no longer published. Author archives at /author/name/ still work and still show the name in their URL - give authors a display name that differs from their login name. This can be undone from Fixes → Applied & history.', 'technical-site-auditor' );

		$result = array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			$result['warning'] = __( 'This site uses plain permalinks, where ?author=N is the only author archive URL. Author archives are therefore no longer reachable for logged-out visitors.', 'technical-site-auditor' );
		}

		return $result;
	}

	/**
	 * Revert the fix (also undo records of the three pre-3.3 fixes).
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		delete_option( self::OPTION );

		foreach ( self::legacy_options() as $legacy ) {
			delete_option( $legacy );
		}

		return array(
			'success' => true,
			'message' => __( 'User enumeration protection removed. The REST API users endpoint, ?author=N lookups and the users sitemap are public again.', 'technical-site-auditor' ),
		);
	}

	/**
	 * Deleting the option is the complete undo, with or without a record.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return true;
	}
}

/**
 * Whether the merged fix (or one of its pre-3.3 options) is on.
 *
 * Reads the legacy names too, so a site upgraded from 3.2 stays protected on
 * visitor requests before an admin screen has migrated the options.
 *
 * @return bool
 */
function wtsa_block_user_enumeration_enabled() {
	foreach ( array( 'wtsa_block_user_enumeration', 'wtsa_block_user_enum', 'wtsa_disable_rest_users', 'wtsa_block_author_enumeration' ) as $option ) {
		if ( get_option( $option ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Register the hooks of the fix.
 *
 * @return void
 */
function wtsa_init_block_user_enumeration() {
	if ( ! wtsa_block_user_enumeration_enabled() ) {
		return;
	}

	// Priority 0: core's redirect_canonical() runs on template_redirect at
	// priority 10 and would redirect ?author=N to /author/<slug>/, which is
	// exactly the leak.
	add_action( 'template_redirect', 'wtsa_block_author_query', 0 );

	add_filter( 'rest_endpoints', 'wtsa_remove_rest_user_endpoints' );
	add_filter( 'wp_sitemaps_add_provider', 'wtsa_remove_users_sitemap', 10, 2 );
	add_filter( 'oembed_response_data', 'wtsa_remove_oembed_author_url', 20 );
}

/**
 * Answer ?author=N with 403 for logged-out visitors.
 *
 * @return void
 */
function wtsa_block_author_query() {
	if ( is_admin() || is_user_logged_in() || ! isset( $_GET['author'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return;
	}

	$author = is_scalar( $_GET['author'] ) ? (string) wp_unslash( $_GET['author'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

	// Only numeric lookups (?author=1, ?author=1,2) enumerate; leave any
	// unrelated "author" form field alone.
	if ( ! preg_match( '/\d/', $author ) ) {
		return;
	}

	wp_die(
		esc_html__( 'Author lookups by ID are not available.', 'technical-site-auditor' ),
		esc_html__( 'Forbidden', 'technical-site-auditor' ),
		array( 'response' => 403 )
	);
}

/**
 * Remove every /wp/v2/users route for logged-out requests.
 *
 * @param array $endpoints REST API endpoints.
 * @return array
 */
function wtsa_remove_rest_user_endpoints( $endpoints ) {
	if ( is_user_logged_in() || ! is_array( $endpoints ) ) {
		return $endpoints;
	}

	foreach ( array_keys( $endpoints ) as $route ) {
		if ( 0 === strpos( (string) $route, '/wp/v2/users' ) ) {
			unset( $endpoints[ $route ] );
		}
	}

	return $endpoints;
}

/**
 * Do not register the core users sitemap.
 *
 * @param WP_Sitemaps_Provider|false $provider Provider instance.
 * @param string                     $name     Provider name.
 * @return WP_Sitemaps_Provider|false
 */
function wtsa_remove_users_sitemap( $provider, $name ) {
	return 'users' === $name ? false : $provider;
}

/**
 * Drop author_url (it contains the user slug) from oEmbed responses.
 *
 * @param array $data oEmbed response data.
 * @return array
 */
function wtsa_remove_oembed_author_url( $data ) {
	if ( is_array( $data ) && ! is_user_logged_in() ) {
		unset( $data['author_url'] );
	}

	return $data;
}

// This file is required from wtsa_init() on 'init' priority 5, and WP_Hook
// never returns to a priority it has already passed, so run now when init is
// under way (every hook registered above fires later than init).
if ( did_action( 'init' ) ) {
	wtsa_init_block_user_enumeration();
} else {
	add_action( 'init', 'wtsa_init_block_user_enumeration', 1 );
}
