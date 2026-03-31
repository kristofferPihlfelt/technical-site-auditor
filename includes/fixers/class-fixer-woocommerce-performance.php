<?php
/**
 * WooCommerce Performance Fixers.
 *
 * Auto-fixes for WooCommerce performance issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_WC_Disable_Cart_Fragments class.
 *
 * Disables cart fragments for guests to improve performance.
 */
class WTSA_Fixer_WC_Disable_Cart_Fragments extends WTSA_Fixer_Base {

	public function get_action() {
		return 'disable_cart_fragments_guests';
	}

	public function get_description() {
		return __( 'Disable cart fragments AJAX for non-logged-in users', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'cart_fragments_all_pages' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_wc_disable_cart_fragments_guests' );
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
				'reason'    => __( 'Already active - cart fragments disabled for guests', 'technical-site-auditor' ),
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
			array( 'was_disabled' => false ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_wc_disable_cart_fragments_guests', true );

		return array(
			'success'   => true,
			'message'   => __( 'Cart fragments disabled for guests. This significantly improves page load performance.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_wc_disable_cart_fragments_guests' );

		return array(
			'success' => true,
			'message' => __( 'Cart fragments re-enabled for guests.', 'technical-site-auditor' ),
		);
	}
}

// Hook to disable cart fragments for guests.
add_action( 'wp_enqueue_scripts', 'wtsa_wc_maybe_disable_cart_fragments', 99 );

/**
 * Disable cart fragments for non-logged-in users.
 */
function wtsa_wc_maybe_disable_cart_fragments() {
	if ( ! get_option( 'wtsa_wc_disable_cart_fragments_guests' ) ) {
		return;
	}

	if ( ! is_user_logged_in() ) {
		wp_dequeue_script( 'wc-cart-fragments' );
	}
}

/**
 * WTSA_Fixer_WC_Conditional_Assets class.
 *
 * Only load WooCommerce assets on shop pages.
 */
class WTSA_Fixer_WC_Conditional_Assets extends WTSA_Fixer_Base {

	public function get_action() {
		return 'conditional_wc_assets';
	}

	public function get_description() {
		return __( 'Only load WooCommerce CSS/JS on shop pages', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'wc_assets_everywhere' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_wc_conditional_assets' );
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
				'reason'    => __( 'Already active - WC assets load conditionally', 'technical-site-auditor' ),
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
			array( 'was_disabled' => false ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_wc_conditional_assets', true );

		return array(
			'success'   => true,
			'message'   => __( 'WooCommerce assets will now only load on shop pages. If you notice issues on pages with products, revert this change.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_wc_conditional_assets' );

		return array(
			'success' => true,
			'message' => __( 'WooCommerce assets now load on all pages.', 'technical-site-auditor' ),
		);
	}
}

// Hook to conditionally load WC assets.
add_action( 'wp_enqueue_scripts', 'wtsa_wc_conditional_assets', 99 );

/**
 * Only load WooCommerce assets on shop pages.
 */
function wtsa_wc_conditional_assets() {
	if ( ! get_option( 'wtsa_wc_conditional_assets' ) ) {
		return;
	}

	if ( ! function_exists( 'is_woocommerce' ) ) {
		return;
	}

	// Keep assets on WooCommerce pages.
	if ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) {
		return;
	}

	// Check if page has WooCommerce shortcodes.
	global $post;
	if ( $post && is_a( $post, 'WP_Post' ) ) {
		$wc_shortcodes = array( 'woocommerce_cart', 'woocommerce_checkout', 'woocommerce_my_account', 'products', 'product', 'product_page', 'product_category', 'product_categories', 'add_to_cart', 'add_to_cart_url' );
		foreach ( $wc_shortcodes as $shortcode ) {
			if ( has_shortcode( $post->post_content, $shortcode ) ) {
				return;
			}
		}
	}

	// Remove WC styles.
	wp_dequeue_style( 'woocommerce-general' );
	wp_dequeue_style( 'woocommerce-layout' );
	wp_dequeue_style( 'woocommerce-smallscreen' );
	wp_dequeue_style( 'wc-blocks-style' );
	wp_dequeue_style( 'wc-blocks-vendors-style' );

	// Remove WC scripts.
	wp_dequeue_script( 'woocommerce' );
	wp_dequeue_script( 'wc-cart-fragments' );
	wp_dequeue_script( 'wc-add-to-cart' );
	wp_dequeue_script( 'wc-add-to-cart-variation' );
}

/**
 * WTSA_Fixer_WC_Disable_Password_Meter class.
 */
class WTSA_Fixer_WC_Disable_Password_Meter extends WTSA_Fixer_Base {

	public function get_action() {
		return 'disable_password_meter';
	}

	public function get_description() {
		return __( 'Disable password strength meter scripts', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'wc_password_meter' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_wc_disable_password_meter' );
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
				'reason'    => __( 'Already active - password meter disabled', 'technical-site-auditor' ),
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
			array( 'was_disabled' => false ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_wc_disable_password_meter', true );

		return array(
			'success'   => true,
			'message'   => __( 'Password strength meter disabled. Saves ~50KB on checkout/account pages.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_wc_disable_password_meter' );

		return array(
			'success' => true,
			'message' => __( 'Password strength meter re-enabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to disable password meter.
add_action( 'wp_enqueue_scripts', 'wtsa_wc_disable_password_meter', 99 );

/**
 * Disable password strength meter.
 */
function wtsa_wc_disable_password_meter() {
	if ( ! get_option( 'wtsa_wc_disable_password_meter' ) ) {
		return;
	}

	wp_dequeue_script( 'wc-password-strength-meter' );
	wp_dequeue_script( 'password-strength-meter' );
}

/**
 * WTSA_Fixer_WC_Disable_Marketing_Hub class.
 */
class WTSA_Fixer_WC_Disable_Marketing_Hub extends WTSA_Fixer_Base {

	public function get_action() {
		return 'disable_marketing_hub';
	}

	public function get_description() {
		return __( 'Disable WooCommerce Marketing Hub', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'wc_marketing_hub' );
	}

	public function is_active() {
		return (bool) get_option( 'wtsa_wc_disable_marketing_hub' );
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
				'reason'    => __( 'Already active - Marketing Hub disabled', 'technical-site-auditor' ),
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
			array( 'was_disabled' => false ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'wtsa_wc_disable_marketing_hub', true );

		return array(
			'success'   => true,
			'message'   => __( 'Marketing Hub disabled. Reduces admin overhead.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		delete_option( 'wtsa_wc_disable_marketing_hub' );

		return array(
			'success' => true,
			'message' => __( 'Marketing Hub re-enabled.', 'technical-site-auditor' ),
		);
	}
}

// Hook to disable marketing hub.
add_filter( 'woocommerce_marketing_menu_items', '__return_empty_array' );
add_filter( 'woocommerce_admin_features', 'wtsa_wc_disable_marketing_features' );

/**
 * Disable marketing features.
 *
 * @param array $features Features array.
 * @return array
 */
function wtsa_wc_disable_marketing_features( $features ) {
	if ( ! get_option( 'wtsa_wc_disable_marketing_hub' ) ) {
		return $features;
	}

	$features_to_disable = array(
		'marketing',
		'multichannel-marketing',
	);

	return array_diff( $features, $features_to_disable );
}

/**
 * WTSA_Fixer_WC_Clean_Transients class.
 */
class WTSA_Fixer_WC_Clean_Transients extends WTSA_Fixer_Base {

	public function get_action() {
		return 'clean_wc_transients';
	}

	public function get_description() {
		return __( 'Clean WooCommerce transients from database', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'wc_transients_bloat' );
	}

	public function is_active() {
		return false; // This is a one-time action.
	}

	public function can_apply() {
		return class_exists( 'WooCommerce' ) && $this->get_transient_count() > 100;
	}

	public function get_status_info() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'WooCommerce is not installed', 'technical-site-auditor' ),
			);
		}

		$count = $this->get_transient_count();
		if ( $count <= 100 ) {
			return array(
				'can_apply' => false,
				/* translators: %s/%d are placeholders for dynamic values */
				'reason'    => sprintf( __( 'Only %d WC transients found (threshold: 100)', 'technical-site-auditor' ), $count ),
			);
		}

		return array(
			'can_apply' => true,
			/* translators: %s/%d are placeholders for dynamic values */
			'reason'    => sprintf( __( 'Ready to clean %d WC transients', 'technical-site-auditor' ), $count ),
		);
	}

	/**
	 * Get count of WC transients.
	 *
	 * @return int
	 */
	private function get_transient_count() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->options}
			WHERE option_name LIKE '_transient_wc_%'
			OR option_name LIKE '_transient_timeout_wc_%'"
		);
	}

	public function apply() {
		global $wpdb;

		$count_before = $this->get_transient_count();

		// Use WC's built-in function if available.
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients();
		}

		// Also clean expired transients.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->options}
			WHERE option_name LIKE '_transient_wc_%'
			OR option_name LIKE '_transient_timeout_wc_%'"
		);

		$count_after = $this->get_transient_count();
		$cleaned     = $count_before - $count_after;

		// Clear object cache if available.
		wp_cache_flush();

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				__( 'Cleaned %d WooCommerce transients.', 'technical-site-auditor' ),
				$cleaned
			),
		);
	}

	public function revert( $backup_data ) {
		return array(
			'success' => false,
			'message' => __( 'Transient cleanup cannot be reverted.', 'technical-site-auditor' ),
		);
	}

	public function can_revert() {
		return false;
	}
}
