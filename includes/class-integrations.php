<?php
/**
 * Integrations class.
 *
 * Detects active plugins and provides integration helpers.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Integrations class.
 *
 * Handles plugin detection and integration.
 */
class WTSA_Integrations {

	/**
	 * Detected plugins cache.
	 *
	 * @var array|null
	 */
	private $detected = null;

	/**
	 * Initialize integrations.
	 *
	 * @return void
	 */
	public function init() {
		// Detect plugins on init.
		$this->detect_plugins();
	}

	/**
	 * Detect active plugins and cache results.
	 *
	 * @return array Detected plugins.
	 */
	public function detect_plugins() {
		if ( null !== $this->detected ) {
			return $this->detected;
		}

		$this->detected = array(
			'seo'          => $this->detect_seo_plugin(),
			'cache'        => $this->detect_cache_plugin(),
			'woocommerce'  => $this->detect_woocommerce(),
			'multilang'    => $this->detect_multilang_plugin(),
			'pagebuilder'  => $this->detect_pagebuilder(),
			'redirect'     => $this->detect_redirect_plugin(),
			'optimization' => $this->detect_optimization_plugin(),
			'image_optim'  => $this->detect_image_optimization_plugin(),
			'security'     => $this->detect_security_plugin(),
			'backup'       => $this->detect_backup_plugin(),
			'forms'        => $this->detect_forms_plugin(),
			'analytics'    => $this->detect_analytics_plugin(),
		);

		// Store in option for use by other functions.
		update_option( 'wtsa_detected_plugins', $this->detected );

		return $this->detected;
	}

	/**
	 * Detect SEO plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_seo_plugin() {
		// Yoast SEO.
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}

		// Rank Math.
		if ( class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}

		// All in One SEO.
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}

		// SEOPress.
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}

		// The SEO Framework.
		if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			return 'seoframework';
		}

		return null;
	}

	/**
	 * Detect cache plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_cache_plugin() {
		// WP Rocket.
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			return 'wp-rocket';
		}

		// LiteSpeed Cache.
		if ( defined( 'LSCWP_V' ) ) {
			return 'litespeed';
		}

		// W3 Total Cache.
		if ( defined( 'W3TC' ) ) {
			return 'w3-total-cache';
		}

		// WP Super Cache.
		if ( defined( 'WPCACHEHOME' ) ) {
			return 'wp-super-cache';
		}

		// WP Fastest Cache.
		if ( class_exists( 'WpFastestCache' ) ) {
			return 'wp-fastest-cache';
		}

		// Autoptimize.
		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) ) {
			return 'autoptimize';
		}

		return null;
	}

	/**
	 * Detect WooCommerce.
	 *
	 * @return bool True if active.
	 */
	private function detect_woocommerce() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * Detect multilingual plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_multilang_plugin() {
		// WPML.
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}

		// Polylang.
		if ( defined( 'POLYLANG_VERSION' ) ) {
			return 'polylang';
		}

		// TranslatePress.
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			return 'translatepress';
		}

		return null;
	}

	/**
	 * Detect page builder.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_pagebuilder() {
		// Elementor.
		if ( defined( 'ELEMENTOR_VERSION' ) ) {
			return 'elementor';
		}

		// Divi.
		if ( defined( 'ET_BUILDER_VERSION' ) ) {
			return 'divi';
		}

		// WPBakery.
		if ( defined( 'WPB_VC_VERSION' ) ) {
			return 'wpbakery';
		}

		return null;
	}

	/**
	 * Detect redirect plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_redirect_plugin() {
		// Redirection plugin.
		if ( class_exists( 'Red_Item' ) ) {
			return 'redirection';
		}

		// Yoast Premium redirects.
		if ( defined( 'WPSEO_PREMIUM_VERSION' ) ) {
			return 'yoast-premium';
		}

		// Rank Math redirects (built into free).
		if ( class_exists( 'RankMath' ) && class_exists( 'RankMath\\Redirections\\Redirections' ) ) {
			return 'rankmath';
		}

		// 301 Redirects.
		if ( class_exists( 'EPS_Redirects' ) ) {
			return '301-redirects';
		}

		return null;
	}

	/**
	 * Detect optimization plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_optimization_plugin() {
		// WP-Optimize.
		if ( defined( 'WPO_VERSION' ) || class_exists( 'WP_Optimize' ) ) {
			return 'wp-optimize';
		}

		// Asset CleanUp.
		if ( defined( 'WPACU_PLUGIN_VERSION' ) ) {
			return 'asset-cleanup';
		}

		return null;
	}

	/**
	 * Detect image optimization plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_image_optimization_plugin() {
		// Imagify.
		if ( defined( 'IMAGIFY_VERSION' ) ) {
			return 'imagify';
		}

		// Smush.
		if ( defined( 'WP_SMUSH_VERSION' ) || class_exists( 'WP_Smush' ) ) {
			return 'smush';
		}

		// EWWW Image Optimizer.
		if ( defined( 'EWWW_IMAGE_OPTIMIZER_VERSION' ) ) {
			return 'ewww';
		}

		return null;
	}

	/**
	 * Detect security plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_security_plugin() {
		// Wordfence.
		if ( defined( 'WORDFENCE_VERSION' ) ) {
			return 'wordfence';
		}

		// Sucuri.
		if ( defined( 'SUCURISCAN_VERSION' ) ) {
			return 'sucuri';
		}

		// All In One Security.
		if ( defined( 'AIO_WP_SECURITY_VERSION' ) ) {
			return 'all-in-one-security';
		}

		return null;
	}

	/**
	 * Detect backup plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_backup_plugin() {
		// UpdraftPlus.
		if ( defined( 'UPDRAFTPLUS_DIR' ) || class_exists( 'UpdraftPlus' ) ) {
			return 'updraftplus';
		}

		// BackupBuddy.
		if ( class_exists( 'pb_backupbuddy' ) ) {
			return 'backupbuddy';
		}

		// Duplicator.
		if ( defined( 'DUPLICATOR_VERSION' ) || defined( 'DUPLICATOR_PRO_VERSION' ) ) {
			return 'duplicator';
		}

		// All-in-One WP Migration.
		if ( defined( 'AI1WM_PLUGIN_NAME' ) ) {
			return 'all-in-one-migration';
		}

		return null;
	}

	/**
	 * Detect forms plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_forms_plugin() {
		// Contact Form 7.
		if ( defined( 'WPCF7_VERSION' ) ) {
			return 'contact-form-7';
		}

		// WPForms.
		if ( defined( 'WPFORMS_VERSION' ) ) {
			return 'wpforms';
		}

		// Gravity Forms.
		if ( class_exists( 'GFForms' ) ) {
			return 'gravity-forms';
		}

		// Formidable Forms.
		if ( class_exists( 'FrmAppHelper' ) ) {
			return 'formidable';
		}

		// Ninja Forms.
		if ( class_exists( 'Ninja_Forms' ) ) {
			return 'ninja-forms';
		}

		// Fluent Forms.
		if ( defined( 'FLUENTFORM_VERSION' ) ) {
			return 'fluent-forms';
		}

		// Elementor Forms (part of Elementor Pro).
		if ( defined( 'ELEMENTOR_PRO_VERSION' ) ) {
			return 'elementor-pro';
		}

		return null;
	}

	/**
	 * Detect analytics plugin.
	 *
	 * @return string|null Plugin slug or null.
	 */
	private function detect_analytics_plugin() {
		// MonsterInsights.
		if ( defined( 'MONSTERINSIGHTS_VERSION' ) || class_exists( 'MonsterInsights_Lite' ) ) {
			return 'monsterinsights';
		}

		// Site Kit by Google.
		if ( defined( 'GOOGLESITEKIT_VERSION' ) ) {
			return 'site-kit';
		}

		// GA Google Analytics.
		if ( class_exists( 'GA_Google_Analytics' ) ) {
			return 'ga-google-analytics';
		}

		// ExactMetrics.
		if ( defined( 'EXACTMETRICS_VERSION' ) ) {
			return 'exactmetrics';
		}

		// WP Statistics.
		if ( defined( 'WP_STATISTICS_VERSION' ) ) {
			return 'wp-statistics';
		}

		// Matomo.
		if ( defined( 'MATOMO_ANALYTICS_FILE' ) ) {
			return 'matomo';
		}

		// Independent Analytics.
		if ( defined( 'JEENG_IAWP_VERSION' ) || class_exists( 'JEENG_IAWP\\Plugin' ) ) {
			return 'independent-analytics';
		}

		return null;
	}

	/**
	 * Check if an SEO plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_seo_plugin() {
		return ! empty( $this->detected['seo'] );
	}

	/**
	 * Check if a cache plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_cache_plugin() {
		return ! empty( $this->detected['cache'] );
	}

	/**
	 * Check if WooCommerce is active.
	 *
	 * @return bool True if active.
	 */
	public function has_woocommerce() {
		return ! empty( $this->detected['woocommerce'] );
	}

	/**
	 * Check if a multilingual plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_multilingual() {
		return ! empty( $this->detected['multilang'] );
	}

	/**
	 * Check if a page builder is active.
	 *
	 * @return bool True if active.
	 */
	public function has_pagebuilder() {
		return ! empty( $this->detected['pagebuilder'] );
	}

	/**
	 * Check if a redirect plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_redirect_plugin() {
		return ! empty( $this->detected['redirect'] );
	}

	/**
	 * Check if an optimization plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_optimization_plugin() {
		return ! empty( $this->detected['optimization'] );
	}

	/**
	 * Check if an image optimization plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_image_optimization_plugin() {
		return ! empty( $this->detected['image_optim'] );
	}

	/**
	 * Check if a security plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_security_plugin() {
		return ! empty( $this->detected['security'] );
	}

	/**
	 * Check if a backup plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_backup_plugin() {
		return ! empty( $this->detected['backup'] );
	}

	/**
	 * Check if a forms plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_forms_plugin() {
		return ! empty( $this->detected['forms'] );
	}

	/**
	 * Check if an analytics plugin is active.
	 *
	 * @return bool True if active.
	 */
	public function has_analytics_plugin() {
		return ! empty( $this->detected['analytics'] );
	}

	/**
	 * Get active integrations.
	 *
	 * @return array Detected plugins.
	 */
	public function get_active_integrations() {
		return $this->detected;
	}

	/**
	 * Get all supported integrations with labels.
	 *
	 * @return array Array of category => plugins.
	 */
	public static function get_all_supported_integrations() {
		return array(
			'seo'          => array(
				'label'   => __( 'SEO', 'technical-site-auditor' ),
				'plugins' => array(
					'yoast'        => 'Yoast SEO',
					'rankmath'     => 'Rank Math',
					'aioseo'       => 'All in One SEO',
					'seopress'     => 'SEOPress',
					'seoframework' => 'The SEO Framework',
				),
			),
			'cache'        => array(
				'label'   => __( 'Cache', 'technical-site-auditor' ),
				'plugins' => array(
					'wp-rocket'       => 'WP Rocket',
					'litespeed'       => 'LiteSpeed Cache',
					'w3-total-cache'  => 'W3 Total Cache',
					'wp-super-cache'  => 'WP Super Cache',
					'wp-fastest-cache' => 'WP Fastest Cache',
					'autoptimize'     => 'Autoptimize',
				),
			),
			'optimization' => array(
				'label'   => __( 'Optimization', 'technical-site-auditor' ),
				'plugins' => array(
					'wp-optimize'  => 'WP-Optimize',
					'asset-cleanup' => 'Asset CleanUp',
				),
			),
			'image_optim'  => array(
				'label'   => __( 'Image Optimization', 'technical-site-auditor' ),
				'plugins' => array(
					'imagify' => 'Imagify',
					'smush'   => 'Smush',
					'ewww'    => 'EWWW Image Optimizer',
				),
			),
			'security'     => array(
				'label'   => __( 'Security', 'technical-site-auditor' ),
				'plugins' => array(
					'wordfence'           => 'Wordfence',
					'sucuri'              => 'Sucuri',
					'all-in-one-security' => 'All In One Security',
				),
			),
			'backup'       => array(
				'label'   => __( 'Backup', 'technical-site-auditor' ),
				'plugins' => array(
					'updraftplus'          => 'UpdraftPlus',
					'backupbuddy'          => 'BackupBuddy',
					'duplicator'           => 'Duplicator',
					'all-in-one-migration' => 'All-in-One WP Migration',
				),
			),
			'forms'        => array(
				'label'   => __( 'Forms', 'technical-site-auditor' ),
				'plugins' => array(
					'contact-form-7' => 'Contact Form 7',
					'wpforms'        => 'WPForms',
					'gravity-forms'  => 'Gravity Forms',
					'formidable'     => 'Formidable Forms',
					'ninja-forms'    => 'Ninja Forms',
					'fluent-forms'   => 'Fluent Forms',
					'elementor-pro'  => 'Elementor Pro Forms',
				),
			),
			'analytics'    => array(
				'label'   => __( 'Analytics', 'technical-site-auditor' ),
				'plugins' => array(
					'monsterinsights'       => 'MonsterInsights',
					'site-kit'              => 'Site Kit by Google',
					'ga-google-analytics'   => 'GA Google Analytics',
					'exactmetrics'          => 'ExactMetrics',
					'wp-statistics'         => 'WP Statistics',
					'matomo'                => 'Matomo Analytics',
					'independent-analytics' => 'Independent Analytics',
				),
			),
			'pagebuilder'  => array(
				'label'   => __( 'Page Builder', 'technical-site-auditor' ),
				'plugins' => array(
					'elementor' => 'Elementor',
					'divi'      => 'Divi',
					'wpbakery'  => 'WPBakery',
				),
			),
			'multilang'    => array(
				'label'   => __( 'Multilingual', 'technical-site-auditor' ),
				'plugins' => array(
					'wpml'          => 'WPML',
					'polylang'      => 'Polylang',
					'translatepress' => 'TranslatePress',
				),
			),
			'redirect'     => array(
				'label'   => __( 'Redirects', 'technical-site-auditor' ),
				'plugins' => array(
					'redirection'    => 'Redirection',
					'yoast-premium'  => 'Yoast SEO Premium',
					'rankmath'       => 'Rank Math',
					'301-redirects'  => '301 Redirects',
				),
			),
			'woocommerce'  => array(
				'label'   => __( 'E-commerce', 'technical-site-auditor' ),
				'plugins' => array(
					'woocommerce' => 'WooCommerce',
				),
			),
		);
	}

	/**
	 * Get human-readable name for a detected plugin.
	 *
	 * @param string $category Category slug.
	 * @param string $plugin   Plugin slug.
	 * @return string Plugin name.
	 */
	public static function get_plugin_name( $category, $plugin ) {
		$all = self::get_all_supported_integrations();

		if ( isset( $all[ $category ]['plugins'][ $plugin ] ) ) {
			return $all[ $category ]['plugins'][ $plugin ];
		}

		// Fallback to ucwords.
		return ucwords( str_replace( array( '-', '_' ), ' ', $plugin ) );
	}

	/**
	 * Get SEO meta title for a post.
	 *
	 * Reads from the active SEO plugin.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Meta title or null.
	 */
	public function get_meta_title( $post_id ) {
		$seo = $this->detected['seo'] ?? null;

		switch ( $seo ) {
			case 'yoast':
				return get_post_meta( $post_id, '_yoast_wpseo_title', true ) ?: null;

			case 'rankmath':
				return get_post_meta( $post_id, 'rank_math_title', true ) ?: null;

			case 'aioseo':
				$aioseo_meta = get_post_meta( $post_id, '_aioseo_title', true );
				return $aioseo_meta ?: null;

			case 'seopress':
				return get_post_meta( $post_id, '_seopress_titles_title', true ) ?: null;

			case 'seoframework':
				return get_post_meta( $post_id, '_genesis_title', true ) ?: null;
		}

		return null;
	}

	/**
	 * Get SEO meta description for a post.
	 *
	 * Reads from the active SEO plugin.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Meta description or null.
	 */
	public function get_meta_description( $post_id ) {
		$seo = $this->detected['seo'] ?? null;

		switch ( $seo ) {
			case 'yoast':
				return get_post_meta( $post_id, '_yoast_wpseo_metadesc', true ) ?: null;

			case 'rankmath':
				return get_post_meta( $post_id, 'rank_math_description', true ) ?: null;

			case 'aioseo':
				return get_post_meta( $post_id, '_aioseo_description', true ) ?: null;

			case 'seopress':
				return get_post_meta( $post_id, '_seopress_titles_desc', true ) ?: null;

			case 'seoframework':
				return get_post_meta( $post_id, '_genesis_description', true ) ?: null;
		}

		return null;
	}

	/**
	 * Get canonical URL for a post.
	 *
	 * Reads from the active SEO plugin.
	 *
	 * @param int $post_id Post ID.
	 * @return string|null Canonical URL or null.
	 */
	public function get_canonical( $post_id ) {
		$seo = $this->detected['seo'] ?? null;

		switch ( $seo ) {
			case 'yoast':
				return get_post_meta( $post_id, '_yoast_wpseo_canonical', true ) ?: null;

			case 'rankmath':
				return get_post_meta( $post_id, 'rank_math_canonical_url', true ) ?: null;

			case 'aioseo':
				return get_post_meta( $post_id, '_aioseo_canonical_url', true ) ?: null;

			case 'seopress':
				return get_post_meta( $post_id, '_seopress_robots_canonical', true ) ?: null;
		}

		return null;
	}

	/**
	 * Get robots meta for a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array Array with 'noindex' and 'nofollow' boolean values.
	 */
	public function get_robots_meta( $post_id ) {
		$seo    = $this->detected['seo'] ?? null;
		$result = array(
			'noindex'  => false,
			'nofollow' => false,
		);

		switch ( $seo ) {
			case 'yoast':
				$robots = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
				$result['noindex'] = '1' === $robots;
				$robots = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true );
				$result['nofollow'] = '1' === $robots;
				break;

			case 'rankmath':
				$robots = get_post_meta( $post_id, 'rank_math_robots', true );
				if ( is_array( $robots ) ) {
					$result['noindex']  = in_array( 'noindex', $robots, true );
					$result['nofollow'] = in_array( 'nofollow', $robots, true );
				}
				break;

			case 'aioseo':
				$result['noindex']  = (bool) get_post_meta( $post_id, '_aioseo_noindex', true );
				$result['nofollow'] = (bool) get_post_meta( $post_id, '_aioseo_nofollow', true );
				break;

			case 'seopress':
				$result['noindex']  = '1' === get_post_meta( $post_id, '_seopress_robots_index', true );
				$result['nofollow'] = '1' === get_post_meta( $post_id, '_seopress_robots_follow', true );
				break;
		}

		return $result;
	}

	/**
	 * Clear cache after a fix is applied.
	 *
	 * @return void
	 */
	public function clear_cache() {
		$cache = $this->detected['cache'] ?? null;

		switch ( $cache ) {
			case 'wp-rocket':
				if ( function_exists( 'rocket_clean_domain' ) ) {
					rocket_clean_domain();
				}
				break;

			case 'litespeed':
				if ( class_exists( 'LiteSpeed_Cache_API' ) ) {
					\LiteSpeed_Cache_API::purge_all();
				}
				break;

			case 'w3-total-cache':
				if ( function_exists( 'w3tc_flush_all' ) ) {
					w3tc_flush_all();
				}
				break;

			case 'wp-super-cache':
				if ( function_exists( 'wp_cache_clear_cache' ) ) {
					wp_cache_clear_cache();
				}
				break;

			case 'wp-fastest-cache':
				if ( function_exists( 'wpfc_clear_all_cache' ) ) {
					wpfc_clear_all_cache();
				}
				break;

			case 'autoptimize':
				if ( class_exists( 'autoptimizeCache' ) ) {
					\autoptimizeCache::clearall();
				}
				break;
		}

		// Also clear WP object cache if available.
		wp_cache_flush();
	}
}
