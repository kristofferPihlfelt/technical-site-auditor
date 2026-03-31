<?php
/**
 * SEO Noindex Fixers.
 *
 * Auto-fixes for adding noindex to thin/empty content.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Noindex_Empty_Taxonomy class.
 *
 * Adds noindex to empty taxonomy archives.
 */
class WTSA_Fixer_Noindex_Empty_Taxonomy extends WTSA_Fixer_Base {

	public function get_action() {
		return 'noindex_empty_taxonomy';
	}

	public function get_description() {
		return __( 'Add noindex to empty category/tag archives', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'seo';
	}

	public function get_related_issues() {
		return array( 'empty_category_indexed', 'empty_taxonomy_indexed' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_noindex_empty_taxonomy' );
	}

	public function can_apply() {
		return ! $this->is_active();
	}

	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - empty taxonomies are noindexed', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'was_disabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_noindex_empty_taxonomy', true );

		return array(
			'success'   => true,
			'message'   => __( 'Empty taxonomy archives will now have noindex meta tag.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_noindex_empty_taxonomy' );

		return array(
			'success' => true,
			'message' => __( 'Noindex for empty taxonomies disabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to add noindex to empty taxonomies.
add_action( 'wp_head', 'wtsa_maybe_noindex_empty_taxonomy', 1 );

/**
 * Add noindex to empty taxonomy archives.
 */
function wtsa_maybe_noindex_empty_taxonomy() {
	if ( ! get_option( 'wtsa_noindex_empty_taxonomy' ) ) {
		return;
	}

	if ( ! is_category() && ! is_tag() && ! is_tax() ) {
		return;
	}

	// Check if the archive has posts.
	global $wp_query;

	if ( $wp_query->post_count === 0 ) {
		echo '<meta name="robots" content="noindex, follow" />' . "\n";
	}
}

/**
 * WTSA_Fixer_Noindex_Attachments class.
 *
 * Adds noindex to attachment pages.
 */
class WTSA_Fixer_Noindex_Attachments extends WTSA_Fixer_Base {

	public function get_action() {
		return 'noindex_attachments';
	}

	public function get_description() {
		return __( 'Add noindex to attachment pages', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'seo';
	}

	public function get_related_issues() {
		return array( 'attachment_indexed' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_noindex_attachments' );
	}

	public function can_apply() {
		return ! $this->is_active();
	}

	public function get_status_info() {
		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - attachments are noindexed', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'was_disabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_noindex_attachments', true );

		return array(
			'success'   => true,
			'message'   => __( 'Attachment pages will now have noindex meta tag.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_noindex_attachments' );

		return array(
			'success' => true,
			'message' => __( 'Noindex for attachments disabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to add noindex to attachments.
add_action( 'wp_head', 'wtsa_maybe_noindex_attachments', 1 );

/**
 * Add noindex to attachment pages.
 */
function wtsa_maybe_noindex_attachments() {
	if ( ! get_option( 'wtsa_noindex_attachments' ) ) {
		return;
	}

	if ( is_attachment() ) {
		echo '<meta name="robots" content="noindex, follow" />' . "\n";
	}
}

/**
 * WTSA_Fixer_Noindex_Empty_Product_Cat class.
 *
 * Adds noindex to empty WooCommerce product categories.
 */
class WTSA_Fixer_Noindex_Empty_Product_Cat extends WTSA_Fixer_Base {

	public function get_action() {
		return 'noindex_empty_product_cat';
	}

	public function get_description() {
		return __( 'Add noindex to empty product categories', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'empty_category_indexed', 'wc_empty_category_indexed' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_noindex_empty_product_cat' );
	}

	public function can_apply() {
		return class_exists( 'WooCommerce' ) && ! $this->is_active();
	}

	public function get_status_info() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'WooCommerce is not installed', 'technical-site-auditor' ),
			);
		}

		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - empty product categories are noindexed', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'was_disabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_noindex_empty_product_cat', true );

		return array(
			'success'   => true,
			'message'   => __( 'Empty product categories will now have noindex meta tag.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_noindex_empty_product_cat' );

		return array(
			'success' => true,
			'message' => __( 'Noindex for empty product categories disabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to add noindex to empty product categories.
add_action( 'wp_head', 'wtsa_maybe_noindex_empty_product_cat', 1 );

/**
 * Add noindex to empty product categories.
 */
function wtsa_maybe_noindex_empty_product_cat() {
	if ( ! get_option( 'wtsa_noindex_empty_product_cat' ) ) {
		return;
	}

	if ( ! function_exists( 'is_product_category' ) ) {
		return;
	}

	if ( ! is_product_category() ) {
		return;
	}

	// Check if the category has products.
	global $wp_query;

	if ( $wp_query->post_count === 0 ) {
		echo '<meta name="robots" content="noindex, follow" />' . "\n";
	}
}

/**
 * WTSA_Fixer_Add_Canonical class.
 *
 * Ensures canonical tags are output on all pages.
 */
class WTSA_Fixer_Add_Canonical extends WTSA_Fixer_Base {

	public function get_action() {
		return 'add_canonical';
	}

	public function get_description() {
		return __( 'Add canonical tags to pages', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'seo';
	}

	public function get_related_issues() {
		return array( 'missing_canonical' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_add_canonical' );
	}

	public function can_apply() {
		// Check if another plugin is handling canonicals.
		if ( $this->has_seo_plugin() ) {
			return false;
		}

		return ! $this->is_active();
	}

	/**
	 * Check if an SEO plugin is active.
	 *
	 * @return bool
	 */
	private function has_seo_plugin() {
		$seo_plugins = array(
			'wordpress-seo/wp-seo.php',           // Yoast SEO.
			'seo-by-rank-math/rank-math.php',     // Rank Math.
			'all-in-one-seo-pack/all_in_one_seo_pack.php', // All in One SEO.
			'autodescription/autodescription.php', // The SEO Framework.
		);

		$active_plugins = get_option( 'active_plugins', array() );

		foreach ( $seo_plugins as $plugin ) {
			if ( in_array( $plugin, $active_plugins, true ) ) {
				return true;
			}
		}

		return false;
	}

	public function get_status_info() {
		if ( $this->has_seo_plugin() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'An SEO plugin is active - it should handle canonical tags', 'technical-site-auditor' ),
			);
		}

		if ( $this->is_active() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'Already active - canonical tags are being added', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'was_disabled' => true ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_add_canonical', true );

		return array(
			'success'   => true,
			'message'   => __( 'Canonical tags will now be added to pages.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_add_canonical' );

		return array(
			'success' => true,
			'message' => __( 'Canonical tag output disabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to add canonical tags.
add_action( 'wp_head', 'wtsa_maybe_add_canonical', 1 );

/**
 * Add canonical tag to pages.
 */
function wtsa_maybe_add_canonical() {
	if ( ! get_option( 'wtsa_add_canonical' ) ) {
		return;
	}

	// Don't add if WordPress core already handles it (WP 5.7+).
	if ( has_action( 'wp_head', 'rel_canonical' ) ) {
		return;
	}

	$canonical_url = '';

	if ( is_singular() ) {
		$canonical_url = get_permalink();
	} elseif ( is_home() || is_front_page() ) {
		$canonical_url = home_url( '/' );
	} elseif ( is_category() || is_tag() || is_tax() ) {
		$canonical_url = get_term_link( get_queried_object() );
	} elseif ( is_author() ) {
		$canonical_url = get_author_posts_url( get_queried_object_id() );
	} elseif ( is_date() ) {
		if ( is_day() ) {
			$canonical_url = get_day_link( get_query_var( 'year' ), get_query_var( 'monthnum' ), get_query_var( 'day' ) );
		} elseif ( is_month() ) {
			$canonical_url = get_month_link( get_query_var( 'year' ), get_query_var( 'monthnum' ) );
		} elseif ( is_year() ) {
			$canonical_url = get_year_link( get_query_var( 'year' ) );
		}
	}

	if ( ! empty( $canonical_url ) && ! is_wp_error( $canonical_url ) ) {
		printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $canonical_url ) );
	}
}
