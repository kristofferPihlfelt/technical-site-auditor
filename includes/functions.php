<?php
/**
 * Global helper functions.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}



/**
 * Get a plugin setting with optional default.
 *
 * @param string $key     Setting key.
 * @param mixed  $default Default value if not found.
 * @return mixed Setting value or default.
 */
function wtsa_get_option( $key, $default = null ) {
	$settings = get_option( 'wtsa_settings', array() );

	if ( isset( $settings[ $key ] ) ) {
		return $settings[ $key ];
	}

	return $default;
}

/**
 * Get a threshold value with optional default.
 *
 * @param string $key     Threshold key.
 * @param mixed  $default Default value if not found.
 * @return mixed Threshold value or default.
 */
function wtsa_get_threshold( $key, $default = null ) {
	$thresholds = get_option( 'wtsa_thresholds', array() );

	if ( isset( $thresholds[ $key ] ) ) {
		return $thresholds[ $key ];
	}

	return $default;
}

/**
 * Check if a specific integration/plugin is active.
 *
 * @param string $type Type of integration: 'seo', 'cache', 'woocommerce', 'multilang', 'pagebuilder'.
 * @param string $slug Optional specific plugin slug to check.
 * @return bool|string True/false if checking existence, or plugin slug if found.
 */
function wtsa_has_integration( $type, $slug = null ) {
	$detected = get_option( 'wtsa_detected_plugins', array() );

	if ( empty( $detected ) || ! is_array( $detected ) ) {
		return false;
	}

	// If checking specific slug.
	if ( null !== $slug ) {
		return isset( $detected[ $type ] ) && $detected[ $type ] === $slug;
	}

	// Check if type exists and has a value.
	if ( isset( $detected[ $type ] ) ) {
		$value = $detected[ $type ];

		// Handle boolean values (like woocommerce).
		if ( is_bool( $value ) ) {
			return $value;
		}

		// Handle string values (plugin slugs).
		if ( is_string( $value ) && ! empty( $value ) ) {
			return $value;
		}
	}

	return false;
}

/**
 * Check if a checker is enabled.
 *
 * @param string $checker_slug Checker slug.
 * @return bool True if enabled, false otherwise.
 */
function wtsa_is_checker_enabled( $checker_slug ) {
	$active = get_option( 'wtsa_active_checkers', array() );

	return ! empty( $active[ $checker_slug ] );
}



/**
 * Get the maximum number of URLs for scanning.
 *
 * Both free and premium versions have unlimited scanning.
 * Premium features are auto-fix, modules, and scheduled scans.
 *
 * @return int Maximum number of URLs.
 */
function wtsa_get_max_urls() {
	// No URL limit - both free and premium can scan unlimited URLs.
	// Premium value is in auto-fix, modules, and scheduled scans.
	return PHP_INT_MAX;
}

/**
 * Sanitize and validate a URL.
 *
 * @param string $url URL to sanitize.
 * @return string|false Sanitized URL or false if invalid.
 */
function wtsa_sanitize_url( $url ) {
	$url = trim( $url );

	if ( empty( $url ) ) {
		return false;
	}

	// Use WordPress sanitization.
	$url = esc_url_raw( $url );

	if ( empty( $url ) ) {
		return false;
	}

	return $url;
}

/**
 * Generate MD5 hash for a URL (for database indexing).
 *
 * Normalizes URLs before hashing to prevent duplicates:
 * - Adds trailing slash to paths (except files)
 * - Removes default ports
 * - Lowercases host
 *
 * @param string $url URL to hash.
 * @return string MD5 hash.
 */
function wtsa_url_hash( $url ) {
	$url = wtsa_normalize_url( $url );
	return md5( $url );
}

/**
 * Normalize a URL for consistent comparison and hashing.
 *
 * @param string $url URL to normalize.
 * @return string Normalized URL.
 */
function wtsa_normalize_url( $url ) {
	$url = trim( $url );

	// Parse URL components.
	$parts = wp_parse_url( $url );

	if ( ! $parts || empty( $parts['host'] ) ) {
		return $url;
	}

	// Build normalized URL.
	$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : 'https';
	$host   = strtolower( $parts['host'] );
	$port   = isset( $parts['port'] ) ? $parts['port'] : '';
	$path   = isset( $parts['path'] ) ? $parts['path'] : '/';
	$query  = isset( $parts['query'] ) ? $parts['query'] : '';

	// Remove default ports.
	if ( ( 'http' === $scheme && 80 === (int) $port ) || ( 'https' === $scheme && 443 === (int) $port ) ) {
		$port = '';
	}

	// Ensure path has trailing slash (unless it's a file).
	if ( '/' !== $path && ! preg_match( '/\.[a-zA-Z0-9]{2,5}$/', $path ) ) {
		$path = trailingslashit( $path );
	}

	// If path is empty, set to /.
	if ( empty( $path ) ) {
		$path = '/';
	}

	// Build URL.
	$normalized = $scheme . '://' . $host;

	if ( $port ) {
		$normalized .= ':' . $port;
	}

	$normalized .= $path;

	if ( $query ) {
		// Sort query parameters for consistency.
		parse_str( $query, $query_parts );
		ksort( $query_parts );
		$normalized .= '?' . http_build_query( $query_parts );
	}

	return $normalized;
}

/**
 * Get severity label for display.
 *
 * @param string $severity Severity level: 'critical', 'warning', 'notice'.
 * @return string Translated label.
 */
function wtsa_get_severity_label( $severity ) {
	$labels = array(
		'critical' => __( 'Critical', 'technical-site-auditor' ),
		'warning'  => __( 'Warning', 'technical-site-auditor' ),
		'notice'   => __( 'Notice', 'technical-site-auditor' ),
	);

	return isset( $labels[ $severity ] ) ? $labels[ $severity ] : $severity;
}

/**
 * Get fix type label for display.
 *
 * 'auto' means a one-click fix exists for the issue type. Whether this build
 * offers the button (and so whether to show this label or "Manual") is
 * decided by the view, not here.
 *
 * @param string $fix_type Fix type: 'auto', 'guided', 'dev', 'server'.
 * @return string Translated label.
 */
function wtsa_get_fix_type_label( $fix_type ) {
	$labels = array(
		'auto'   => __( 'One-click fix', 'technical-site-auditor' ),
		'guided' => __( 'Manual', 'technical-site-auditor' ),
		'dev'    => __( 'Developer', 'technical-site-auditor' ),
		'server' => __( 'Hosting', 'technical-site-auditor' ),
	);

	return isset( $labels[ $fix_type ] ) ? $labels[ $fix_type ] : $fix_type;
}

/**
 * Format a file size for display.
 *
 * @param int $bytes Size in bytes.
 * @return string Formatted size string.
 */
function wtsa_format_size( $bytes ) {
	$units = array( 'B', 'KB', 'MB', 'GB', 'TB' );

	$bytes = max( $bytes, 0 );
	$pow   = floor( ( $bytes ? log( $bytes ) : 0 ) / log( 1024 ) );
	$pow   = min( $pow, count( $units ) - 1 );

	$bytes /= pow( 1024, $pow );

	return round( $bytes, 2 ) . ' ' . $units[ $pow ];
}

/**
 * Get current datetime in MySQL format.
 *
 * @return string MySQL datetime string.
 */
function wtsa_current_time() {
	return current_time( 'mysql' );
}

/**
 * Check if current user can manage the plugin.
 *
 * @return bool True if user can manage, false otherwise.
 */
function wtsa_current_user_can_manage() {
	return current_user_can( 'manage_options' );
}

/**
 * Get the admin page URL for a specific page.
 *
 * @param string $page Page slug (without tsa- prefix).
 * @param array  $args Optional query arguments.
 * @return string Admin page URL.
 */
function wtsa_admin_url( $page = 'dashboard', $args = array() ) {
	$args['page'] = 'wtsa-' . $page;

	return add_query_arg( $args, admin_url( 'admin.php' ) );
}

/**
 * Display breadcrumbs.
 *
 * @param array $args Optional arguments.
 * @return void
 */
function wtsa_the_breadcrumbs( $args = array() ) {
	$module = WTSA_Core::instance()->get_module( 'breadcrumbs' );
	if ( $module && $module->is_enabled() ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() returns trusted HTML
		echo $module->render( $args );
	}
}

/**
 * Get breadcrumb items.
 *
 * @return array Breadcrumb items array.
 */
function wtsa_get_breadcrumbs() {
	$module = WTSA_Core::instance()->get_module( 'breadcrumbs' );
	if ( $module && $module->is_enabled() ) {
		return $module->get_items();
	}
	return array();
}

/**
 * Neutralize spreadsheet formula injection for a single CSV cell.
 *
 * Cells starting with =, +, -, @ (also after leading whitespace/tab/CR)
 * are interpreted as formulas by Excel/LibreOffice. Prefix them with a
 * single quote so they are treated as plain text.
 *
 * Shared helper - used by the redirects module CSV export (the admin
 * issues CSV export has its own private equivalent and can reuse this).
 *
 * @param mixed $value Cell value.
 * @return mixed Safe cell value.
 */
function wtsa_csv_safe_cell( $value ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return $value;
	}

	$trimmed = ltrim( $value, "\t\r\n " );

	if ( '' !== $trimmed && in_array( $trimmed[0], array( '=', '+', '-', '@' ), true ) ) {
		return "'" . $value;
	}

	return $value;
}

/**
 * Unserialize a value written by another plugin without instantiating objects.
 *
 * Third-party tables (Rank Math and Redirection rules) store PHP-serialised
 * arrays. maybe_unserialize() would revive any class named in the string;
 * this only ever returns arrays, and the raw value when it is not serialised.
 *
 * @param mixed $raw Stored value.
 * @return mixed Array for serialised arrays, the raw value otherwise.
 */
function wtsa_unserialize_array( $raw ) {
	if ( ! is_string( $raw ) || ! is_serialized( $raw ) ) {
		return $raw;
	}

	$value = @unserialize( $raw, array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged

	return is_array( $value ) ? $value : $raw;
}

/**
 * Purge the page caches of the caching plugins and hosts that are present.
 *
 * Called after a fix is applied or undone (WTSA_Fixer_Manager::apply_fix()
 * and revert_fix(), and the Pro Fixes page), so visitors get the changed
 * headers, robots.txt or markup instead of a cached copy. Each purge API is
 * only called when it exists, and inside try/catch: a third-party plugin
 * that throws must never turn a successful fix into a failed request.
 *
 * Not covered: the Cloudflare plugin (no stable public purge function).
 * Other caches hook into `wtsa_after_purge_caches`.
 *
 * @since 3.3.0
 *
 * @return string[] Names of the caches that were purged, in call order.
 */
function wtsa_purge_page_caches() {
	$purgers = array(
		'WP Rocket'             => static function () {
			if ( ! function_exists( 'rocket_clean_domain' ) ) {
				return false;
			}
			rocket_clean_domain();
			return true;
		},
		'LiteSpeed Cache'       => static function () {
			if ( ! defined( 'LSCWP_V' ) && ! class_exists( '\LiteSpeed\Core' ) ) {
				return false;
			}
			do_action( 'litespeed_purge_all' );
			return true;
		},
		'W3 Total Cache'        => static function () {
			if ( ! function_exists( 'w3tc_flush_all' ) ) {
				return false;
			}
			w3tc_flush_all();
			return true;
		},
		'WP Super Cache'        => static function () {
			if ( ! function_exists( 'wp_cache_clear_cache' ) ) {
				return false;
			}
			wp_cache_clear_cache();
			return true;
		},
		'WP Fastest Cache'      => static function () {
			if ( empty( $GLOBALS['wp_fastest_cache'] ) || ! is_object( $GLOBALS['wp_fastest_cache'] ) || ! method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
				return false;
			}
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
			return true;
		},
		'Cache Enabler'         => static function () {
			if ( ! class_exists( 'Cache_Enabler' ) ) {
				return false;
			}
			do_action( 'cache_enabler_clear_complete_cache' );
			return true;
		},
		'Autoptimize'           => static function () {
			if ( function_exists( 'autoptimize_flush_pagecache' ) ) {
				autoptimize_flush_pagecache();
				return true;
			}
			if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
				autoptimizeCache::clearall();
				return true;
			}
			return false;
		},
		'SiteGround Optimizer'  => static function () {
			if ( ! function_exists( 'sg_cachepress_purge_cache' ) ) {
				return false;
			}
			sg_cachepress_purge_cache();
			return true;
		},
		'WP Engine'             => static function () {
			if ( ! class_exists( 'WpeCommon' ) ) {
				return false;
			}
			$done = false;
			if ( method_exists( 'WpeCommon', 'purge_memcached' ) ) {
				WpeCommon::purge_memcached();
				$done = true;
			}
			if ( method_exists( 'WpeCommon', 'purge_varnish_cache' ) ) {
				WpeCommon::purge_varnish_cache();
				$done = true;
			}
			return $done;
		},
		'Kinsta'                => static function () {
			$kinsta = isset( $GLOBALS['kinsta_cache'] ) ? $GLOBALS['kinsta_cache'] : null;
			if ( ! is_object( $kinsta ) || empty( $kinsta->kinsta_cache_purge ) || ! is_object( $kinsta->kinsta_cache_purge ) || ! method_exists( $kinsta->kinsta_cache_purge, 'purge_complete_caches' ) ) {
				return false;
			}
			$kinsta->kinsta_cache_purge->purge_complete_caches();
			return true;
		},
		'Breeze'                => static function () {
			if ( ! defined( 'BREEZE_VERSION' ) && ! class_exists( 'Breeze_Admin' ) ) {
				return false;
			}
			do_action( 'breeze_clear_all_cache' );
			return true;
		},
		'Hummingbird'           => static function () {
			if ( ! defined( 'WPHB_VERSION' ) && ! class_exists( '\Hummingbird\WP_Hummingbird' ) ) {
				return false;
			}
			do_action( 'wphb_clear_page_cache' );
			return true;
		},
	);

	$purged = array();

	foreach ( $purgers as $name => $purge ) {
		try {
			if ( true === $purge() ) {
				$purged[] = $name;
			}
		} catch ( Throwable $e ) {
			if ( class_exists( 'WTSA_Core' ) ) {
				$logger = WTSA_Core::instance()->get_logger();

				if ( $logger ) {
					$logger->log( 'Cache purge failed', 'warning', array( 'cache' => $name, 'error' => $e->getMessage() ) );
				}
			}
		}
	}

	/**
	 * Fires after the plugin purged the page caches it knows about.
	 *
	 * Hook a cache that is not covered (a CDN, a host cache) here.
	 *
	 * @since 3.3.0
	 *
	 * @param string[] $purged Names of the caches that were purged.
	 */
	try {
		do_action( 'wtsa_after_purge_caches', $purged );
	} catch ( Throwable $e ) {
		// A listener's failure must not fail the fix that triggered the purge.
		unset( $e );
	}

	return $purged;
}
