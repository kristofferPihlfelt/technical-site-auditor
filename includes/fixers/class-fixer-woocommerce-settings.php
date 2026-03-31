<?php
/**
 * WooCommerce Settings Fixers.
 *
 * Auto-fixes for WooCommerce configuration issues.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_WC_Hide_Out_Of_Stock class.
 */
class WTSA_Fixer_WC_Hide_Out_Of_Stock extends WTSA_Fixer_Base {

	public function get_action() {
		return 'hide_out_of_stock';
	}

	public function get_description() {
		return __( 'Hide out of stock products from catalog', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'out_of_stock_visible' );
	}

	public function is_active() {
		return 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' );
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
				'reason'    => __( 'Already active - out of stock products are hidden', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$original = get_option( 'woocommerce_hide_out_of_stock_items' );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'original_value' => $original ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'woocommerce_hide_out_of_stock_items', 'yes' );

		return array(
			'success'   => true,
			'message'   => __( 'Out of stock products are now hidden from the catalog.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		$original = isset( $backup_data['original_value'] ) ? $backup_data['original_value'] : 'no';
		update_option( 'woocommerce_hide_out_of_stock_items', $original );

		return array(
			'success' => true,
			'message' => __( 'Setting reverted.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_WC_Enable_Low_Stock_Notify class.
 */
class WTSA_Fixer_WC_Enable_Low_Stock_Notify extends WTSA_Fixer_Base {

	public function get_action() {
		return 'enable_low_stock_notify';
	}

	public function get_description() {
		return __( 'Enable low stock email notifications', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'low_stock_no_notification' );
	}

	public function is_active() {
		return 'yes' === get_option( 'woocommerce_notify_low_stock' );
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
				'reason'    => __( 'Already active - low stock notifications enabled', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$original = get_option( 'woocommerce_notify_low_stock' );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'original_value' => $original ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'woocommerce_notify_low_stock', 'yes' );

		return array(
			'success'   => true,
			'message'   => __( 'Low stock notifications are now enabled.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		$original = isset( $backup_data['original_value'] ) ? $backup_data['original_value'] : 'no';
		update_option( 'woocommerce_notify_low_stock', $original );

		return array(
			'success' => true,
			'message' => __( 'Setting reverted.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_WC_Enable_Reviews class.
 */
class WTSA_Fixer_WC_Enable_Reviews extends WTSA_Fixer_Base {

	public function get_action() {
		return 'enable_reviews';
	}

	public function get_description() {
		return __( 'Enable product reviews', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'reviews_disabled' );
	}

	public function is_active() {
		return 'yes' === get_option( 'woocommerce_enable_reviews' );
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
				'reason'    => __( 'Already active - reviews are enabled', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$original = get_option( 'woocommerce_enable_reviews' );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'original_value' => $original ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'woocommerce_enable_reviews', 'yes' );

		return array(
			'success'   => true,
			'message'   => __( 'Product reviews are now enabled.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		$original = isset( $backup_data['original_value'] ) ? $backup_data['original_value'] : 'no';
		update_option( 'woocommerce_enable_reviews', $original );

		return array(
			'success' => true,
			'message' => __( 'Setting reverted.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_WC_Enable_Ajax_Cart class.
 */
class WTSA_Fixer_WC_Enable_Ajax_Cart extends WTSA_Fixer_Base {

	public function get_action() {
		return 'enable_ajax_cart';
	}

	public function get_description() {
		return __( 'Enable AJAX add to cart on archives', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'ajax_cart_disabled' );
	}

	public function is_active() {
		return 'yes' === get_option( 'woocommerce_enable_ajax_add_to_cart' );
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
				'reason'    => __( 'Already active - AJAX cart is enabled', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$original = get_option( 'woocommerce_enable_ajax_add_to_cart' );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'original_value' => $original ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'woocommerce_enable_ajax_add_to_cart', 'yes' );

		return array(
			'success'   => true,
			'message'   => __( 'AJAX add to cart is now enabled.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		$original = isset( $backup_data['original_value'] ) ? $backup_data['original_value'] : 'no';
		update_option( 'woocommerce_enable_ajax_add_to_cart', $original );

		return array(
			'success' => true,
			'message' => __( 'Setting reverted.', 'technical-site-auditor' ),
		);
	}
}

/**
 * WTSA_Fixer_WC_Disable_Marketplace_Suggestions class.
 */
class WTSA_Fixer_WC_Disable_Marketplace_Suggestions extends WTSA_Fixer_Base {

	public function get_action() {
		return 'disable_marketplace_suggestions';
	}

	public function get_description() {
		return __( 'Disable WooCommerce marketplace suggestions', 'technical-site-auditor' );
	}

	public function get_category() {
		return 'woocommerce';
	}

	public function get_related_issues() {
		return array( 'wc_marketplace_suggestions' );
	}

	public function is_active() {
		return 'no' === get_option( 'woocommerce_show_marketplace_suggestions', 'yes' );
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
				'reason'    => __( 'Already active - marketplace suggestions disabled', 'technical-site-auditor' ),
			);
		}
		return array(
			'can_apply' => true,
			'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
		);
	}

	public function apply() {
		$original = get_option( 'woocommerce_show_marketplace_suggestions' );

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			$this->get_description(),
			array( 'original_value' => $original ),
			1,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		update_option( 'woocommerce_show_marketplace_suggestions', 'no' );

		return array(
			'success'   => true,
			'message'   => __( 'Marketplace suggestions are now disabled.', 'technical-site-auditor' ),
			'backup_id' => $backup_id,
		);
	}

	public function revert( $backup_data ) {
		$original = isset( $backup_data['original_value'] ) ? $backup_data['original_value'] : 'yes';
		update_option( 'woocommerce_show_marketplace_suggestions', $original );

		return array(
			'success' => true,
			'message' => __( 'Setting reverted.', 'technical-site-auditor' ),
		);
	}
}
