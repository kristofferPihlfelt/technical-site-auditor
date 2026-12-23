<?php
/**
 * WooCommerce Store Setup & Security Checker.
 *
 * The free part of the WooCommerce checks: whether the store can take an
 * order at all (pages, payment, tax, terms, privacy) and whether it leaks
 * data or serves the wrong thing to visitors (REST/Store API exposure, the
 * Legacy API, plain-HTTP webhooks and checkout, cached or indexable
 * cart/checkout/account pages).
 *
 * The catalogue, performance and REST-key checks live in the premium
 * WTSA_Checker_WooCommerce.
 *
 * @package WTSA
 * @since   3.3.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Checker_WooCommerce_Setup class.
 */
class WTSA_Checker_WooCommerce_Setup extends WTSA_Checker_Base {

	/**
	 * Most entries put in details['items'] (details['count'] holds the total).
	 */
	const ITEMS_CAP = 50;

	/**
	 * Unix timestamp after which no further HTTP probes are started.
	 *
	 * @var int
	 */
	private $deadline = 0;

	/**
	 * Get the checker slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'woocommerce_setup';
	}

	/**
	 * Get the checker name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'WooCommerce store setup & security', 'technical-site-auditor' );
	}

	/**
	 * This checker runs once per scan.
	 *
	 * @return bool
	 */
	public function is_per_url() {
		return false;
	}

	/**
	 * Only available when WooCommerce is active.
	 *
	 * @return bool
	 */
	public function is_available() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Get required integration.
	 *
	 * @return string
	 */
	public function get_required_integration() {
		return 'woocommerce';
	}

	/**
	 * Get issue definitions.
	 *
	 * @return array
	 */
	public function get_issue_definitions() {
		return array(
			// Store setup.
			'wc_pages_missing'            => array(
				'title'       => __( 'Cart, checkout or account page not set up', 'technical-site-auditor' ),
				'description' => __( 'One or more of the WooCommerce Cart, Checkout and My account pages is not selected, or the selected page is not published. The details list which page and why.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to WooCommerce → Settings → Advanced → Page setup and check the Cart page, Checkout page and My account page fields against the details. If the selected page is in Pages → Trash, restore it; if it is a draft or private, publish it. If the page no longer exists, the quickest repair is WooCommerce → Status → Tools → "Create default WooCommerce pages", which creates only the missing pages. To build one by hand instead, create a page with the Cart block or the Checkout block (or the [woocommerce_cart] / [woocommerce_checkout] shortcode in a Shortcode block); the My account page uses the [woocommerce_my_account] shortcode. Select the page under Page setup, save, then add a product to the cart in a private window and go through to checkout to confirm.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'wc_terms_page_missing'       => array(
				'title'       => __( 'Terms and conditions page not set', 'technical-site-auditor' ),
				'description' => __( 'No published page is selected as the store\'s terms and conditions, so checkout shows no terms for the customer to accept.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Write or obtain terms of sale that cover delivery, returns, refunds and liability for your market (take legal advice where required), and publish them as a page. Then go to WooCommerce → Settings → Advanced → Page setup → Terms and conditions, select that page and save. The classic checkout then shows an acceptance checkbox linking to it. On the block checkout, open the Checkout page in the editor and check the Terms and Conditions block inside it: it links to the page selected here, and its "Require checkbox" setting controls whether acceptance is mandatory.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'privacy_page_missing'        => array(
				'title'       => __( 'Privacy policy page not set or not published', 'technical-site-auditor' ),
				'description' => __( 'WordPress has no published page selected as the privacy policy. WooCommerce links to it from checkout and from its account and registration forms.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to Settings → Privacy. Either select an existing page and click "Use This Page", or click "Create" to start from the WordPress template, which includes a suggested WooCommerce section. Complete the text for what your store actually collects and shares (payment providers, shipping carriers, analytics), then publish the page - a draft or private page does not count. Finally check WooCommerce → Settings → Accounts & Privacy, where the privacy policy texts shown on the registration and checkout forms reference this page.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'no_payment_gateway'          => array(
				'title'       => __( 'No payment method enabled', 'technical-site-auditor' ),
				'description' => __( 'None of the payment methods registered on this store is switched on, so customers who reach checkout have no way to pay.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to WooCommerce → Settings → Payments. Enable at least one method: an online provider (WooPayments, Stripe, PayPal or another installed gateway, connected to your account and tested in its test/sandbox mode first) or an offline method such as Direct bank transfer, Check payments or Cash on delivery. Save, then place a test order in a private window to confirm the method appears on both the cart and checkout pages.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'tax_not_configured'          => array(
				'title'       => __( 'Tax not configured', 'technical-site-auditor' ),
				'description' => __( 'Either tax calculation is switched off, or it is switched on but no tax rates exist, so orders are processed without tax. The details say which.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'First confirm with your accountant whether and where you must charge tax. If you must: go to WooCommerce → Settings → General, tick "Enable tax rates and calculations" and save; a Tax tab appears. Under WooCommerce → Settings → Tax set "Prices entered with tax" and "Calculate tax based on", then open Standard rates (and any other classes you use) and add a rate for each country or region you sell to - or install an automated tax service and let it supply the rates. If tax is enabled but no rates exist, adding the rates is all that is missing. If you are not required to charge tax (for example under a small-business exemption), no change is needed.', 'technical-site-auditor' ),
				'severity'    => 'notice',
				'fix_type'    => 'guided',
			),

			// Visitor-facing pages.
			'wc_pages_cached'             => array(
				'title'       => __( 'Cart, checkout or account page served from a page cache', 'technical-site-auditor' ),
				'description' => __( 'A cookieless request for a WooCommerce cart, checkout or My account page came back marked as a cache hit. Those pages are different for every customer and must never be cached.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Exclude the cart, checkout and My account pages (and every URL under them, such as /checkout/order-received/ and /my-account/orders/) from every cache layer named in the details: in your caching plugin\'s "never cache these URLs" list (WP Rocket, LiteSpeed Cache, W3 Total Cache and WP Super Cache all have one, and most add the WooCommerce pages automatically once they detect the store), in the host\'s server cache (Varnish, nginx FastCGI cache, the host\'s own cache panel), and in the CDN (a Cloudflare Cache Rule set to "Bypass cache" for those paths). Also make sure no layer ignores the woocommerce_items_in_cart, woocommerce_cart_hash and wp_woocommerce_session_ cookies. Purge all caches afterwards, then reload each page twice in a private window and confirm the cache header in the browser\'s network panel reads MISS, BYPASS or DYNAMIC rather than HIT.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'wc_pages_indexable'          => array(
				'title'       => __( 'Cart, checkout or account page can be indexed', 'technical-site-auditor' ),
				'description' => __( 'A WooCommerce cart, checkout or My account page was served without a noindex robots directive. WooCommerce marks these pages noindex itself, so something on the site has removed or overridden that.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find what replaced WooCommerce\'s noindex: in your SEO plugin, open the Cart, Checkout and My account pages and make sure the page-level "Allow search engines to show this page" / robots setting is not forced to index (Yoast SEO: Advanced tab of the page; Rank Math: Advanced → Robots Meta), and check the plugin\'s global setting for pages. A theme that prints its own robots meta tag in header.php, or a plugin that removes the wp_robots filter, has the same effect. When fixed, view the page source of each page logged out and confirm it contains <meta name=\'robots\' content=\'noindex, ...\'>. Then remove any of these URLs that already appear in Google with Search Console → Indexing → Pages, or let them drop out after the next crawl.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'auto',
				'fixer'       => 'noindex_wc_pages',
			),

			// REST API & integration security.
			'wc_rest_api_unauthenticated' => array(
				'title'       => __( 'WooCommerce REST API readable without authentication', 'technical-site-auditor' ),
				'description' => __( 'An unauthenticated request to the wc/v3/products endpoint returned product data (HTTP 200). The WooCommerce management API should require authentication.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Find what is bypassing authentication: look for plugins or custom code hooking woocommerce_rest_check_permissions or rest_authentication_errors and returning true, and review recently added REST, CORS or "headless" plugins by deactivating them one at a time. Verify by opening /wp-json/wc/v3/products in a private browser window: it must return a 401 error (woocommerce_rest_cannot_view), not product data. Then review the keys issued under WooCommerce → Settings → Advanced → REST API and revoke any you do not recognise. The public Store API (/wp-json/wc/store/) is meant to be public and needs no change.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),
			'wc_legacy_api_enabled'       => array(
				'title'       => __( 'WooCommerce Legacy REST API in use', 'technical-site-auditor' ),
				'description' => __( 'The Legacy REST API is enabled via the legacy setting or the separate Legacy REST API feature plugin.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Identify which integrations still call the legacy API: check their documentation, or your server access logs for requests to /wc-api/v1/, /wc-api/v2/ or /wc-api/v3/. Move them to the current wc/v3 REST API (most vendors have done so; update or reconfigure the integration). Then, under WooCommerce → Settings → Advanced → Legacy API, untick "Enable the legacy REST API" and save, and deactivate and delete the "WooCommerce Legacy REST API" plugin under Plugins. Watch the integrations for a day to confirm nothing broke.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'wc_insecure_webhooks'        => array(
				'title'       => __( 'Webhooks delivering over unencrypted HTTP', 'technical-site-auditor' ),
				'description' => __( 'Active WooCommerce webhooks deliver payloads to plain http:// URLs on the public internet.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Go to WooCommerce → Settings → Advanced → Webhooks and open each webhook listed in the details. Change its Delivery URL from http:// to https:// and save. The receiving service must accept HTTPS on that address - if it does not, ask its provider for an HTTPS endpoint, or pause the webhook until one exists. Use "Save webhook" and check the delivery log at the bottom of the webhook screen after the next event to confirm a 2xx response.', 'technical-site-auditor' ),
				'severity'    => 'warning',
				'fix_type'    => 'guided',
			),
			'wc_store_api_exposed'        => array(
				'title'       => __( 'Store API returns customer data to anonymous requests', 'technical-site-auditor' ),
				'description' => __( 'An unauthenticated request to wc/store/v1/cart, sent without any cookies or cart session, came back with a billing or shipping address containing personal data (a name, email or phone number).', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Verify first, from outside the server: open /wp-json/wc/store/v1/cart in a private browser window with no session - billing_address and shipping_address must have empty name, email and phone fields. If they do not, exclude /wp-json/wc/store/ (ideally all of /wp-json/) from every cache layer: the caching plugin, the host\'s server cache and the CDN, then purge all caches. This check reaches the origin directly, so start with the caching plugin and the host\'s cache, then test the CDN separately in a browser. Make sure no layer strips the wp_woocommerce_session_ cookie or ignores Cache-Control: no-store. If no cache is involved, deactivate recently added cart, session or "headless" plugins one at a time to find the one reusing sessions. Treat a confirmed leak as a personal-data incident under your privacy obligations.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'guided',
			),

			// Checkout security.
			'wc_checkout_not_https'       => array(
				'title'       => __( 'Checkout not served over HTTPS', 'technical-site-auditor' ),
				'description' => __( 'The store\'s checkout page is reachable over plain http://, or the site address is not https at all, so payment and customer data can be submitted unencrypted.', 'technical-site-auditor' ),
				'how_to_fix'  => __( 'Get a TLS certificate first - most hosts include free Let\'s Encrypt certificates and enable one from the hosting panel. Then move the whole site to https, not just the checkout: change WordPress Address and Site Address under Settings → General to https://, redirect all http traffic to https at the server or host level, and replace remaining http:// references in content, theme settings and widgets so pages are not flagged as mixed content. Do not rely on WooCommerce\'s old "Force secure checkout" option - it only covers the checkout and leaves the cart, account pages and session cookies unencrypted.', 'technical-site-auditor' ),
				'severity'    => 'critical',
				'fix_type'    => 'server',
			),
		);
	}

	/**
	 * Run the store setup and security checks.
	 *
	 * @param array $context Site-wide context. 'deadline' (unix timestamp) is
	 *                       honoured before any HTTP probe.
	 * @return array Issues found.
	 */
	public function check( $context ) {
		$issues = array();

		if ( ! class_exists( 'WooCommerce' ) ) {
			return $issues;
		}

		$this->deadline = ( is_array( $context ) && ! empty( $context['deadline'] ) ) ? (int) $context['deadline'] : 0;

		// Settings and database checks (no HTTP).
		$issues = array_merge( $issues, $this->check_shop_pages() );
		$issues = array_merge( $issues, $this->check_terms_page() );
		$issues = array_merge( $issues, $this->check_privacy_page() );
		$issues = array_merge( $issues, $this->check_payment_gateways() );
		$issues = array_merge( $issues, $this->check_tax_configuration() );
		$issues = array_merge( $issues, $this->check_wc_legacy_api_enabled() );
		$issues = array_merge( $issues, $this->check_wc_insecure_webhooks() );
		$issues = array_merge( $issues, $this->check_wc_checkout_https() );

		// HTTP probes, each guarded by the deadline.
		$issues = array_merge( $issues, $this->check_wc_pages_response() );
		$issues = array_merge( $issues, $this->check_wc_rest_api_unauthenticated() );
		$issues = array_merge( $issues, $this->check_wc_store_api_exposed() );

		// create_issue() returns an empty array for an undefined slug.
		return array_values( array_filter( $issues ) );
	}

	// =====================================================================
	// Helpers
	// =====================================================================

	/**
	 * Whether the scan deadline has passed.
	 *
	 * @return bool
	 */
	private function past_deadline() {
		return $this->deadline > 0 && time() > $this->deadline;
	}

	/**
	 * Build one entry of details['items'].
	 *
	 * @param string $label Human-readable label.
	 * @param string $url   Link target, or '' when there is none.
	 * @return array
	 */
	private function item( $label, $url = '' ) {
		return array(
			'label' => (string) $label,
			'url'   => (string) $url,
		);
	}

	/**
	 * Admin edit URL for a post (get_edit_post_link() is null in cron).
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private function edit_url( $post_id ) {
		return admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' );
	}

	/**
	 * Whether a database table exists.
	 *
	 * @param string $table Full table name including prefix.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * Number of published products.
	 *
	 * @return int
	 */
	private function published_product_count() {
		static $count = null;

		if ( null === $count ) {
			$counts = wp_count_posts( 'product' );
			$count  = ( $counts && isset( $counts->publish ) ) ? (int) $counts->publish : 0;
		}

		return $count;
	}

	/**
	 * The three WooCommerce pages that must never be cached or indexed.
	 *
	 * @return array Key => array( 'label', 'option' ).
	 */
	private function core_pages() {
		return array(
			'cart'      => array(
				'label'  => __( 'Cart page', 'technical-site-auditor' ),
				'option' => 'woocommerce_cart_page_id',
			),
			'checkout'  => array(
				'label'  => __( 'Checkout page', 'technical-site-auditor' ),
				'option' => 'woocommerce_checkout_page_id',
			),
			'myaccount' => array(
				'label'  => __( 'My account page', 'technical-site-auditor' ),
				'option' => 'woocommerce_myaccount_page_id',
			),
		);
	}

	/**
	 * Why a page setting is unusable, or '' when it points at a published page.
	 *
	 * @param int $page_id Page ID from the option.
	 * @return string
	 */
	private function page_problem( $page_id ) {
		$page_id = (int) $page_id;

		if ( $page_id <= 0 ) {
			return __( 'no page selected', 'technical-site-auditor' );
		}

		$status = get_post_status( $page_id );

		if ( false === $status ) {
			return __( 'the selected page no longer exists', 'technical-site-auditor' );
		}

		if ( 'publish' === $status ) {
			return '';
		}

		if ( 'trash' === $status ) {
			return __( 'the selected page is in the trash', 'technical-site-auditor' );
		}

		/* translators: %s: post status such as draft, private or pending. */
		return sprintf( __( 'the selected page is not published (status: %s)', 'technical-site-auditor' ), $status );
	}

	// =====================================================================
	// Store setup
	// =====================================================================

	/**
	 * Cart, checkout and My account pages: selected and published.
	 *
	 * @return array Issues found.
	 */
	private function check_shop_pages() {
		$items    = array();
		$critical = false;

		foreach ( $this->core_pages() as $key => $page ) {
			$page_id = (int) get_option( $page['option'] );
			$problem = $this->page_problem( $page_id );

			if ( '' === $problem ) {
				continue;
			}

			if ( 'myaccount' !== $key ) {
				$critical = true;
			}

			$url = ( $page_id > 0 && false !== get_post_status( $page_id ) )
				? $this->edit_url( $page_id )
				: admin_url( 'admin.php?page=wc-settings&tab=advanced' );

			/* translators: 1: page name (Cart page, Checkout page, My account page), 2: reason. */
			$items[] = $this->item( sprintf( __( '%1$s: %2$s', 'technical-site-auditor' ), $page['label'], $problem ), $url );
		}

		if ( empty( $items ) ) {
			return array();
		}

		$details = array(
			'count' => count( $items ),
			'items' => $items,
		);

		// A store with nothing published to sell is not losing orders yet.
		if ( $critical ) {
			$products = wp_count_posts( 'product' );

			if ( ! is_object( $products ) || empty( $products->publish ) ) {
				$critical = false;
			}
		}

		// Only My account missing: customers can still buy, so not critical.
		if ( ! $critical ) {
			$details['severity'] = 'warning';
		}

		$issue = $this->create_issue( 'wc_pages_missing', home_url(), $details );

		if ( ! $critical && ! empty( $issue ) ) {
			$issue['severity'] = 'warning';
		}

		return array( $issue );
	}

	/**
	 * Terms and conditions page: selected and published.
	 *
	 * @return array Issues found.
	 */
	private function check_terms_page() {
		$page_id = (int) get_option( 'woocommerce_terms_page_id' );
		$problem = $this->page_problem( $page_id );

		if ( '' === $problem ) {
			return array();
		}

		$url = ( $page_id > 0 && false !== get_post_status( $page_id ) )
			? $this->edit_url( $page_id )
			: admin_url( 'admin.php?page=wc-settings&tab=advanced' );

		return array(
			$this->create_issue(
				'wc_terms_page_missing',
				home_url(),
				array(
					'count' => 1,
					/* translators: %s: reason the terms page is unusable. */
					'items' => array( $this->item( sprintf( __( 'Terms and conditions: %s', 'technical-site-auditor' ), $problem ), $url ) ),
				)
			),
		);
	}

	/**
	 * Privacy policy page: selected and published.
	 *
	 * @return array Issues found.
	 */
	private function check_privacy_page() {
		$page_id = (int) get_option( 'wp_page_for_privacy_policy' );
		$problem = $this->page_problem( $page_id );

		if ( '' === $problem ) {
			return array();
		}

		$url = ( $page_id > 0 && false !== get_post_status( $page_id ) )
			? $this->edit_url( $page_id )
			: admin_url( 'options-privacy.php' );

		return array(
			$this->create_issue(
				'privacy_page_missing',
				home_url(),
				array(
					'count' => 1,
					/* translators: %s: reason the privacy page is unusable. */
					'items' => array( $this->item( sprintf( __( 'Privacy policy: %s', 'technical-site-auditor' ), $problem ), $url ) ),
				)
			),
		);
	}

	/**
	 * At least one payment method enabled.
	 *
	 * @return array Issues found.
	 */
	private function check_payment_gateways() {
		if ( ! class_exists( 'WC_Payment_Gateways' ) ) {
			return array();
		}

		$gateways = \WC_Payment_Gateways::instance();

		// payment_gateways() rather than get_available_payment_gateways():
		// "available" depends on the cart, currency and customer.
		foreach ( (array) $gateways->payment_gateways() as $gateway ) {
			if ( is_object( $gateway ) && isset( $gateway->enabled ) && 'yes' === $gateway->enabled ) {
				return array();
			}
		}

		$details = array(
			'items' => array( $this->item( __( 'Payment settings', 'technical-site-auditor' ), admin_url( 'admin.php?page=wc-settings&tab=checkout' ) ) ),
			'count' => 0,
		);

		// A store without a single published product is still being set up:
		// nobody can reach checkout yet, so this is not yet losing sales.
		$no_products = 0 === $this->published_product_count();

		if ( $no_products ) {
			$details['severity'] = 'warning';
			$details['note']     = __( 'The store has no published products yet, so this is reported as a warning. It becomes critical as soon as products go live.', 'technical-site-auditor' );
		}

		$issue = $this->create_issue( 'no_payment_gateway', home_url(), $details );

		if ( $no_products && ! empty( $issue ) ) {
			$issue['severity'] = 'warning';
		}

		return array( $issue );
	}

	/**
	 * Tax: disabled on a store with products, or enabled without any rates.
	 *
	 * @return array Issues found.
	 */
	private function check_tax_configuration() {
		global $wpdb;

		if ( 0 === $this->published_product_count() ) {
			return array();
		}

		$settings_url = admin_url( 'admin.php?page=wc-settings&tab=general' );

		if ( 'yes' !== get_option( 'woocommerce_calc_taxes' ) ) {
			return array(
				$this->create_issue(
					'tax_not_configured',
					home_url(),
					array(
						'reason' => __( '"Enable tax rates and calculations" is off, so no order is charged tax. Whether that is correct depends on your business, which is why this is a notice.', 'technical-site-auditor' ),
						'count'  => 1,
						'items'  => array( $this->item( __( 'WooCommerce → Settings → General → Enable taxes', 'technical-site-auditor' ), $settings_url ) ),
					)
				),
			);
		}

		// Taxes are on: they only work when rates exist, unless an automated
		// tax service supplies them at runtime.
		if ( $this->has_automated_tax() ) {
			return array();
		}

		$table = $wpdb->prefix . 'woocommerce_tax_rates';

		if ( ! $this->table_exists( $table ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rates = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );

		if ( $rates > 0 ) {
			return array();
		}

		$issue = $this->create_issue(
			'tax_not_configured',
			home_url(),
			array(
				'reason'   => __( 'Tax calculation is switched on, but no tax rate exists in any tax class, so every order is still charged zero tax.', 'technical-site-auditor' ),
				'severity' => 'warning',
				'count'    => 1,
				'items'    => array( $this->item( __( 'WooCommerce → Settings → Tax → Standard rates', 'technical-site-auditor' ), admin_url( 'admin.php?page=wc-settings&tab=tax&section=standard' ) ) ),
			)
		);

		if ( ! empty( $issue ) ) {
			$issue['severity'] = 'warning';
		}

		return array( $issue );
	}

	/**
	 * Whether an automated tax service supplies rates at runtime.
	 *
	 * Such services keep the local rate table empty on purpose. Detection is
	 * by the rate-lookup filters they hook plus WooCommerce Tax's own option.
	 *
	 * @return bool
	 */
	private function has_automated_tax() {
		if ( 'yes' === get_option( 'wc_connect_taxes_enabled' ) ) {
			return true;
		}

		foreach ( array( 'woocommerce_find_rates', 'woocommerce_matched_tax_rates', 'woocommerce_rate_code', 'woocommerce_calc_tax' ) as $hook ) {
			if ( has_filter( $hook ) ) {
				return true;
			}
		}

		return false;
	}

	// =====================================================================
	// Visitor-facing pages: cache and robots
	// =====================================================================

	/**
	 * Fetch the cart, checkout and My account pages the way an anonymous
	 * visitor would and report cache hits and missing noindex.
	 *
	 * The request carries no cookies and no cache-busting query string - the
	 * point is to see exactly what a first-time visitor gets. A cookieless GET
	 * of these pages does not create a WooCommerce session: the session cookie
	 * is only set once something is added to the cart, on login, or on the
	 * order-pay endpoint (WC_Session_Handler::set_customer_session_cookie()),
	 * and session data is only saved when has_session() is true.
	 *
	 * Redirects are not followed: with an empty cart WooCommerce answers the
	 * checkout with a 302 to the cart (wc_template_redirect()), so the checkout
	 * response is judged on its own headers and skipped for robots.
	 *
	 * @return array Issues found.
	 */
	private function check_wc_pages_response() {
		$issues        = array();
		$cached        = array();
		$indexable     = array();
		$check_cache   = ! $this->is_local_environment();
		$check_robots  = '0' !== (string) get_option( 'blog_public', '1' );
		$probed        = 0;
		$redirect_note = '';

		if ( ! $check_cache && ! $check_robots ) {
			return $issues;
		}

		foreach ( $this->core_pages() as $key => $page ) {
			$page_id = (int) get_option( $page['option'] );

			if ( '' !== $this->page_problem( $page_id ) ) {
				continue; // wc_pages_missing reports it.
			}

			if ( $this->past_deadline() ) {
				break;
			}

			$url = get_permalink( $page_id );

			if ( empty( $url ) ) {
				continue;
			}

			$response = $this->fetch_as_visitor( $url );

			if ( is_wp_error( $response ) ) {
				continue;
			}

			++$probed;

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = (string) wp_remote_retrieve_body( $response );

			if ( $check_cache ) {
				$evidence = $this->cache_hit_evidence( $response, $body );

				// A cache that reports MISS would store this response: ask again
				// once and see whether the second copy comes from the cache.
				if ( empty( $evidence ) && $this->cache_reports_miss( $response ) && ! $this->past_deadline() ) {
					$second = $this->fetch_as_visitor( $url );

					if ( ! is_wp_error( $second ) ) {
						$evidence = $this->cache_hit_evidence( $second, (string) wp_remote_retrieve_body( $second ) );
					}
				}

				if ( ! empty( $evidence ) ) {
					/* translators: 1: page name, 2: cache evidence such as "cf-cache-status: HIT". */
					$cached[] = $this->item( sprintf( __( '%1$s: %2$s', 'technical-site-auditor' ), $page['label'], implode( '; ', $evidence ) ), $url );
				}
			}

			if ( ! $check_robots ) {
				continue;
			}

			if ( $code >= 300 && $code < 400 ) {
				if ( 'checkout' === $key ) {
					$redirect_note = __( 'The checkout page redirected to the cart, as WooCommerce does for a visitor with an empty cart, so its robots directives could not be read. It is normally covered by the same setting as the cart page.', 'technical-site-auditor' );
				}
				continue;
			}

			if ( 200 !== $code || '' === $body ) {
				continue;
			}

			if ( ! $this->has_noindex( $response, $body ) ) {
				/* translators: %s: page name. */
				$indexable[] = $this->item( sprintf( __( '%s: no noindex in the robots meta tag or X-Robots-Tag header', 'technical-site-auditor' ), $page['label'] ), $url );
			}
		}

		if ( ! empty( $cached ) ) {
			$issues[] = $this->create_issue(
				'wc_pages_cached',
				home_url(),
				array(
					'count' => count( $cached ),
					'items' => array_slice( $cached, 0, self::ITEMS_CAP ),
					'note'  => __( 'Each page was requested without cookies, as a first-time visitor. The request goes from this server to its own address, so a CDN in front of the site may not have been tested - check the response headers in a browser as well.', 'technical-site-auditor' ),
				)
			);
		}

		if ( ! empty( $indexable ) ) {
			$details = array(
				'count' => count( $indexable ),
				'items' => array_slice( $indexable, 0, self::ITEMS_CAP ),
			);

			if ( '' !== $redirect_note ) {
				$details['note'] = $redirect_note;
			}

			$issues[] = $this->create_issue( 'wc_pages_indexable', home_url(), $details );
		}

		return $issues;
	}

	/**
	 * GET a URL as an anonymous first-time visitor.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error
	 */
	private function fetch_as_visitor( $url ) {
		$user_agent = function_exists( 'wtsa_get_option' )
			? wtsa_get_option( 'user_agent', 'WTSA Bot/' . ( defined( 'WTSA_VERSION' ) ? WTSA_VERSION : '3' ) )
			: 'WTSA Bot';

		return wp_remote_get(
			$url,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'sslverify'           => false,
				'cookies'             => array(),
				'user-agent'          => $user_agent,
				'limit_response_size' => 512 * KB_IN_BYTES,
			)
		);
	}

	/**
	 * A response header as a single string (arrays are joined).
	 *
	 * @param array  $response HTTP response.
	 * @param string $name     Header name.
	 * @return string
	 */
	private function header_string( $response, $name ) {
		$value = wp_remote_retrieve_header( $response, $name );

		if ( is_array( $value ) ) {
			$value = implode( ', ', $value );
		}

		return trim( (string) $value );
	}

	/**
	 * Evidence that a response was served from a cache.
	 *
	 * Only well-known, unambiguous signals count: an explicit HIT from a CDN
	 * or server cache, a Varnish hit (two transaction IDs), a positive Age
	 * header, or the footprint WP Super Cache and WP Rocket write into the
	 * cached copy only.
	 *
	 * @param array  $response HTTP response.
	 * @param string $body     Response body.
	 * @return string[] Evidence, empty when the response looks uncached.
	 */
	private function cache_hit_evidence( $response, $body ) {
		$evidence = array();

		$cf = strtoupper( $this->header_string( $response, 'cf-cache-status' ) );
		if ( in_array( $cf, array( 'HIT', 'STALE', 'UPDATING', 'REVALIDATED' ), true ) ) {
			$evidence[] = 'cf-cache-status: ' . $cf;
		}

		foreach ( array( 'x-litespeed-cache', 'x-cache', 'x-cache-status', 'x-proxy-cache', 'x-fastcgi-cache', 'x-srcache-fetch-status', 'x-nginx-cache', 'x-kinsta-cache', 'x-sucuri-cache' ) as $header ) {
			$value = $this->header_string( $response, $header );

			if ( '' !== $value && preg_match( '/\bhit\b/i', $value ) ) {
				$evidence[] = $header . ': ' . $value;
			}
		}

		$varnish = $this->header_string( $response, 'x-varnish' );
		if ( '' !== $varnish && preg_match( '/^\d+\s+\d+$/', $varnish ) ) {
			$evidence[] = 'x-varnish: ' . $varnish;
		}

		$age = $this->header_string( $response, 'age' );
		if ( '' !== $age && ctype_digit( $age ) && (int) $age > 0 ) {
			$evidence[] = 'age: ' . $age;
		}

		if ( '' !== $body ) {
			if ( false !== stripos( $body, 'Cached page generated by WP-Super-Cache' ) ) {
				$evidence[] = __( 'WP Super Cache "Cached page generated" comment in the HTML', 'technical-site-auditor' );
			}

			if ( false !== stripos( $body, 'This website is like a Rocket' ) ) {
				$evidence[] = __( 'WP Rocket cache footprint in the HTML', 'technical-site-auditor' );
			}
		}

		return array_values( array_unique( $evidence ) );
	}

	/**
	 * Whether a cache layer reported MISS (it may store the response).
	 *
	 * @param array $response HTTP response.
	 * @return bool
	 */
	private function cache_reports_miss( $response ) {
		$cf = strtoupper( $this->header_string( $response, 'cf-cache-status' ) );

		if ( in_array( $cf, array( 'MISS', 'EXPIRED' ), true ) ) {
			return true;
		}

		foreach ( array( 'x-litespeed-cache', 'x-cache', 'x-cache-status', 'x-proxy-cache', 'x-fastcgi-cache' ) as $header ) {
			if ( preg_match( '/\bmiss\b/i', $this->header_string( $response, $header ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether a response carries a noindex directive (meta or header).
	 *
	 * @param array  $response HTTP response.
	 * @param string $body     Response body.
	 * @return bool
	 */
	private function has_noindex( $response, $body ) {
		$header = strtolower( $this->header_string( $response, 'x-robots-tag' ) );

		if ( false !== strpos( $header, 'noindex' ) || false !== strpos( $header, 'none' ) ) {
			return true;
		}

		if ( preg_match_all( '/<meta\b[^>]*>/i', $body, $tags ) ) {
			foreach ( $tags[0] as $tag ) {
				if ( ! preg_match( '/\bname\s*=\s*["\']?(robots|googlebot)["\'\s>\/]/i', $tag ) ) {
					continue;
				}

				if ( preg_match( '/\bcontent\s*=\s*(["\'])(.*?)\1/is', $tag, $content ) ) {
					$directives = strtolower( $content[2] );

					if ( false !== strpos( $directives, 'noindex' ) || preg_match( '/\bnone\b/', $directives ) ) {
						return true;
					}
				}
			}
		}

		return false;
	}

	// =====================================================================
	// REST API & integration security
	// =====================================================================

	/**
	 * Whether the wc/v3 management REST API is readable without authentication.
	 *
	 * Probes wc/v3/products?per_page=1&_fields=id with NO credentials:
	 * 401/403 = closed; 200 + JSON list of objects with an id = open (flagged);
	 * anything else = unknown. The Store API is public by design and is not
	 * probed here. Definitive results are cached 12 hours, inconclusive 1 hour.
	 *
	 * @return array Issues found.
	 */
	private function check_wc_rest_api_unauthenticated() {
		$endpoint = add_query_arg(
			array(
				'per_page' => 1,
				'_fields'  => 'id',
			),
			rest_url( 'wc/v3/products' )
		);

		$cache_key = 'wtsa_wc_rest_api_probe';
		$result    = get_transient( $cache_key );

		if ( false === $result ) {
			if ( $this->past_deadline() ) {
				return array();
			}

			$result = $this->probe_wc_rest_products( $endpoint );

			set_transient( $cache_key, $result, 'unknown' === $result ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		}

		if ( 'open' !== $result ) {
			return array();
		}

		return array(
			$this->create_issue(
				'wc_rest_api_unauthenticated',
				home_url(),
				array(
					'tested_endpoint' => $endpoint,
					'count'           => 1,
					'items'           => array( $this->item( $endpoint, $endpoint ) ),
					'note'            => __( 'An unauthenticated GET request to this endpoint returned HTTP 200 with a list of product objects. Only wc/v3/products was tested, but the same misconfiguration usually exposes orders and customers as well.', 'technical-site-auditor' ),
				)
			),
		);
	}

	/**
	 * Perform the unauthenticated wc/v3/products probe.
	 *
	 * @param string $endpoint Endpoint URL to probe.
	 * @return string 'open', 'closed' or 'unknown'.
	 */
	private function probe_wc_rest_products( $endpoint ) {
		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout'             => 8,
				'sslverify'           => false,
				'cookies'             => array(),
				'limit_response_size' => 128 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return 'unknown';
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( 401 === $code || 403 === $code ) {
			return 'closed';
		}

		if ( 200 !== $code ) {
			return 'unknown';
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $body ) || empty( $body ) ) {
			return 'unknown';
		}

		if ( array_keys( $body ) !== range( 0, count( $body ) - 1 ) ) {
			return 'unknown';
		}

		$first = reset( $body );

		if ( is_array( $first ) && isset( $first['id'] ) && is_numeric( $first['id'] ) ) {
			return 'open';
		}

		return 'unknown';
	}

	/**
	 * Whether the public Store API hands customer data to anonymous requests.
	 *
	 * The Store API (/wc/store/v1/) is public by design and its existence is
	 * never flagged. Only a cookieless GET of wc/store/v1/cart that comes back
	 * with a populated name, email or phone is reported - with no session,
	 * WooCommerce builds an empty guest customer, so personal data there means
	 * another visitor's cart was served (a cache storing /wp-json/wc/store/
	 * despite no-store, or a plugin reusing sessions). Only field NAMES are
	 * recorded; values are never stored.
	 *
	 * @return array Issues found.
	 */
	private function check_wc_store_api_exposed() {
		$cache_key = 'wtsa_wc_store_api_probe';
		$result    = get_transient( $cache_key );

		if ( false === $result ) {
			if ( $this->past_deadline() ) {
				return array();
			}

			$result = $this->probe_wc_store_api();

			set_transient( $cache_key, $result, 'unknown' === $result['verdict'] ? HOUR_IN_SECONDS : 12 * HOUR_IN_SECONDS );
		}

		if ( ! is_array( $result ) || ! isset( $result['verdict'] ) || 'leaking' !== $result['verdict'] ) {
			return array();
		}

		$fields = isset( $result['fields'] ) ? (array) $result['fields'] : array();
		$items  = array();

		foreach ( $fields as $field ) {
			$items[] = $this->item( $field );
		}

		$details = array(
			'tested_endpoint' => isset( $result['endpoint'] ) ? $result['endpoint'] : rest_url( 'wc/store/v1/cart' ),
			'count'           => count( $items ),
			'items'           => $items,
			'note'            => __( 'A GET request with no cookies and no cart session returned these populated address fields. Only the field names are listed - the values are not stored by this plugin. Country, state and postcode are ignored because WooCommerce may prefill them from geolocation or the store base address. The request was sent from this server to its own site address, so it was answered by the origin and may not have passed through a CDN - check the endpoint from a browser as well.', 'technical-site-auditor' ),
		);

		if ( isset( $result['items_count'] ) ) {
			$details['items_in_cart'] = (int) $result['items_count'];
		}

		if ( ! empty( $result['cache_headers'] ) ) {
			$details['cache_headers'] = $result['cache_headers'];
		}

		return array( $this->create_issue( 'wc_store_api_exposed', home_url(), $details ) );
	}

	/**
	 * Probe the Store API for anonymous customer-data exposure.
	 *
	 * 1. wc/store/v1/products?per_page=1&_fields=id - reachability gate.
	 * 2. wc/store/v1/cart - must be a 200 with 'items' and 'totals'; only then
	 *    are the address fields inspected.
	 *
	 * @return array Verdict ('leaking', 'clean' or 'unknown'), endpoint,
	 *               populated field names, item count and cache headers.
	 */
	private function probe_wc_store_api() {
		$products_endpoint = add_query_arg(
			array(
				'per_page' => 1,
				'_fields'  => 'id',
			),
			rest_url( 'wc/store/v1/products' )
		);

		$cart_endpoint = rest_url( 'wc/store/v1/cart' );

		$unknown = array(
			'verdict'  => 'unknown',
			'endpoint' => $cart_endpoint,
		);

		$args = array(
			'timeout'             => 8,
			'sslverify'           => false,
			'cookies'             => array(),
			'limit_response_size' => 128 * KB_IN_BYTES,
		);

		$response = wp_remote_get( $products_endpoint, $args );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $unknown;
		}

		$products = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $products ) ) {
			return $unknown;
		}

		if ( ! empty( $products ) && array_keys( $products ) !== range( 0, count( $products ) - 1 ) ) {
			return $unknown;
		}

		if ( $this->past_deadline() ) {
			return $unknown;
		}

		$response = wp_remote_get( $cart_endpoint, $args );

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $unknown;
		}

		$cart = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $cart ) || ! isset( $cart['items'] ) || ! isset( $cart['totals'] ) ) {
			return $unknown;
		}

		$personal_fields = array( 'first_name', 'last_name', 'email', 'phone' );
		$exposed         = array();

		foreach ( array( 'billing_address', 'shipping_address' ) as $group ) {
			if ( empty( $cart[ $group ] ) || ! is_array( $cart[ $group ] ) ) {
				continue;
			}

			foreach ( $personal_fields as $field ) {
				if ( isset( $cart[ $group ][ $field ] ) && is_string( $cart[ $group ][ $field ] ) && '' !== trim( $cart[ $group ][ $field ] ) ) {
					$exposed[] = $group . '.' . $field;
				}
			}
		}

		if ( empty( $exposed ) ) {
			return array(
				'verdict'  => 'clean',
				'endpoint' => $cart_endpoint,
			);
		}

		$cache_headers = array();

		foreach ( array( 'x-cache', 'x-cache-status', 'cf-cache-status', 'x-litespeed-cache', 'x-proxy-cache', 'age', 'cache-control' ) as $header ) {
			$value = $this->header_string( $response, $header );

			if ( '' !== $value ) {
				$cache_headers[ $header ] = $value;
			}
		}

		return array(
			'verdict'       => 'leaking',
			'endpoint'      => $cart_endpoint,
			'fields'        => $exposed,
			'items_count'   => isset( $cart['items_count'] ) ? (int) $cart['items_count'] : count( (array) $cart['items'] ),
			'cache_headers' => $cache_headers,
		);
	}

	/**
	 * Whether the Legacy REST API is enabled.
	 *
	 * Removed from WooCommerce core in 9.0 into a separate feature plugin.
	 * Flags the old option as well as the feature plugin being active.
	 *
	 * @return array Issues found.
	 */
	private function check_wc_legacy_api_enabled() {
		$items = array();

		// WooCommerce 9.0 moved the legacy API into its own plugin; the old
		// setting can still be 'yes' in the database there, but it switches
		// nothing on and used to be listed next to the plugin as a second item.
		$setting_applies = ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, '9.0', '<' );

		if ( $setting_applies && 'yes' === get_option( 'woocommerce_api_enabled' ) ) {
			$items[] = $this->item(
				__( 'The "Enable the legacy REST API" setting (woocommerce_api_enabled) is on.', 'technical-site-auditor' ),
				admin_url( 'admin.php?page=wc-settings&tab=advanced&section=legacy_api' )
			);
		}

		$legacy_plugin_active = class_exists( 'WC_Legacy_REST_API_Plugin' ) || defined( 'WC_LEGACY_REST_API_PLUGIN_FILE' );

		if ( ! $legacy_plugin_active ) {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$legacy_plugin_active = is_plugin_active( 'woocommerce-legacy-rest-api/woocommerce-legacy-rest-api.php' );
		}

		if ( $legacy_plugin_active ) {
			$items[] = $this->item( __( 'The "WooCommerce Legacy REST API" plugin is active.', 'technical-site-auditor' ), admin_url( 'plugins.php' ) );
		}

		if ( empty( $items ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'wc_legacy_api_enabled',
				home_url(),
				array(
					'count' => count( $items ),
					'items' => $items,
				)
			),
		);
	}

	/**
	 * Whether a webhook delivery URL targets the local machine or a private
	 * network (plain HTTP there never crosses an untrusted network).
	 *
	 * @param string $url Delivery URL.
	 * @return bool True for loopback / private / non-routable targets.
	 */
	private function is_local_delivery_url( $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );

		if ( empty( $host ) ) {
			return true;
		}

		$host = strtolower( trim( $host, '[]' ) );

		if ( 'localhost' === $host || '::1' === $host ) {
			return true;
		}

		if ( false === strpos( $host, '.' ) ) {
			return true;
		}

		if ( preg_match( '/\.(local|localhost|localdomain|test|internal|intranet|lan|home|corp|invalid|example)$/', $host ) ) {
			return true;
		}

		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return ! filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		}

		return false;
	}

	/**
	 * Active webhooks delivering to public http:// URLs.
	 *
	 * Auto-disabled webhooks are reported separately by the premium
	 * wc_webhooks_auto_disabled check.
	 *
	 * @return array Issues found.
	 */
	private function check_wc_insecure_webhooks() {
		global $wpdb;

		$table = $wpdb->prefix . 'wc_webhooks';

		if ( ! $this->table_exists( $table ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$candidates = $wpdb->get_results( "SELECT webhook_id, name, delivery_url FROM {$table} WHERE status = 'active' AND delivery_url LIKE 'http://%' LIMIT 500" );

		$items = array();

		foreach ( (array) $candidates as $webhook ) {
			if ( $this->is_local_delivery_url( $webhook->delivery_url ) ) {
				continue;
			}

			$items[] = $this->item(
				$webhook->name . ' → ' . $webhook->delivery_url,
				admin_url( 'admin.php?page=wc-settings&tab=advanced&section=webhooks&edit-webhook=' . (int) $webhook->webhook_id )
			);
		}

		if ( empty( $items ) ) {
			return array();
		}

		return array(
			$this->create_issue(
				'wc_insecure_webhooks',
				home_url(),
				array(
					'count' => count( $items ),
					'items' => array_slice( $items, 0, self::ITEMS_CAP ),
				)
			),
		);
	}

	// =====================================================================
	// Checkout security
	// =====================================================================

	/**
	 * Whether the checkout is served over HTTPS.
	 *
	 * Settings only: the checkout permalink's scheme is compared with the site
	 * address. A missing or unpublished checkout is left to wc_pages_missing.
	 * On a local/development site the finding is kept but downgraded to a
	 * notice (severity override in the details).
	 *
	 * @return array Issues found.
	 */
	private function check_wc_checkout_https() {
		$home_url    = home_url();
		$home_scheme = strtolower( (string) wp_parse_url( $home_url, PHP_URL_SCHEME ) );

		$checkout_page_id = (int) get_option( 'woocommerce_checkout_page_id' );

		if ( '' !== $this->page_problem( $checkout_page_id ) ) {
			return array();
		}

		$checkout_url = function_exists( 'wc_get_page_permalink' )
			? wc_get_page_permalink( 'checkout' )
			: get_permalink( $checkout_page_id );

		if ( empty( $checkout_url ) || ! is_string( $checkout_url ) ) {
			return array();
		}

		$checkout_scheme = strtolower( (string) wp_parse_url( $checkout_url, PHP_URL_SCHEME ) );

		if ( '' === $checkout_scheme ) {
			return array();
		}

		if ( 'https' === $home_scheme && 'https' === $checkout_scheme ) {
			return array();
		}

		$reasons = array();

		if ( 'https' !== $checkout_scheme ) {
			/* translators: %s: checkout page URL */
			$reasons[] = sprintf( __( 'The checkout page resolves to a plain http:// URL: %s', 'technical-site-auditor' ), $checkout_url );
		}

		if ( 'https' !== $home_scheme ) {
			/* translators: %s: site address (home URL) */
			$reasons[] = sprintf( __( 'The site address (Settings → General) is not https: %s', 'technical-site-auditor' ), $home_url );

			if ( 'yes' === get_option( 'woocommerce_force_ssl_checkout' ) ) {
				$reasons[] = __( 'The legacy "Force secure checkout" option (woocommerce_force_ssl_checkout) is on, so WooCommerce tries to redirect the checkout to https - but the rest of the site still runs over http, so session cookies and the pages leading into the checkout remain unencrypted, and a certificate must exist for the redirect to work at all.', 'technical-site-auditor' );
			} else {
				$reasons[] = __( 'The legacy "Force secure checkout" option (woocommerce_force_ssl_checkout) is off, so nothing forces the checkout onto https.', 'technical-site-auditor' );
			}
		}

		$items = array();
		foreach ( $reasons as $reason ) {
			$items[] = $this->item( $reason );
		}

		$details = array(
			'checkout_url' => $checkout_url,
			'home_url'     => $home_url,
			'count'        => count( $items ),
			'items'        => $items,
		);

		$site_url    = site_url();
		$site_scheme = strtolower( (string) wp_parse_url( $site_url, PHP_URL_SCHEME ) );

		if ( '' !== $site_scheme && $site_scheme !== $home_scheme ) {
			$details['site_url'] = $site_url;
		}

		// A local or development box has no certificate and no customers: keep
		// the finding (it must be fixed before launch) but as a notice.
		$is_local = $this->is_local_environment( $home_url );

		if ( $is_local ) {
			array_unshift(
				$details['items'],
				$this->item( __( 'Local environment detected, so this is reported as information rather than a fault: the site is not reachable by customers and cannot hold a public certificate. It does need fixing before the store goes live.', 'technical-site-auditor' ) )
			);

			$details['environment'] = 'local';
			$details['severity']    = 'notice';
		}

		$issue = $this->create_issue( 'wc_checkout_not_https', $checkout_url, $details );

		if ( $is_local && ! empty( $issue ) ) {
			$issue['severity']    = 'notice';
			$issue['title']       = __( 'Checkout not served over HTTPS (local environment)', 'technical-site-auditor' );
			$issue['description'] = __( 'The store\'s checkout page is reachable over plain http://. This site was detected as a local or development environment, where that is expected - it is reported so it is not forgotten before launch, not as a live risk.', 'technical-site-auditor' );
		}

		return array( $issue );
	}
}
