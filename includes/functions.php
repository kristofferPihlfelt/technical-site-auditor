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
 * Check if the plugin is premium (has active license).
 *
 * In free version (WordPress.org), this always returns false.
 * In premium version, this checks the license status.
 *
 * @return bool True if premium, false otherwise.
 */
function wtsa_is_premium() {
	return false;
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
 * Check if a module is enabled.
 *
 * @param string $module_slug Module slug.
 * @return bool True if enabled, false otherwise.
 */
function wtsa_is_module_enabled( $module_slug ) {
	// Modules require premium.
	if ( ! wtsa_is_premium() ) {
		return false;
	}

	$modules = get_option( 'wtsa_modules', array() );

	return ! empty( $modules[ $module_slug ] );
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
 * @param string $fix_type Fix type: 'auto', 'guided', 'dev', 'server'.
 * @return string Translated label.
 */
function wtsa_get_fix_type_label( $fix_type ) {
	$labels = array(
		'auto'   => __( 'Auto-fix', 'technical-site-auditor' ),
		'guided' => __( 'Manual', 'technical-site-auditor' ),
		'dev'    => __( 'Developer', 'technical-site-auditor' ),
		'server' => __( 'Hosting', 'technical-site-auditor' ),
	);

	return isset( $labels[ $fix_type ] ) ? $labels[ $fix_type ] : $fix_type;
}

/**
 * Get fix type description for tooltips/help.
 *
 * @param string $fix_type Fix type.
 * @return string Translated description.
 */
function wtsa_get_fix_type_description( $fix_type ) {
	$descriptions = array(
		'auto'   => __( 'Can be fixed automatically with one click (Premium).', 'technical-site-auditor' ),
		'guided' => __( 'Fix manually in WordPress admin with step-by-step guidance.', 'technical-site-auditor' ),
		'dev'    => __( 'Requires code changes in theme or plugin files.', 'technical-site-auditor' ),
		'server' => __( 'Requires changes in hosting panel or server configuration.', 'technical-site-auditor' ),
	);

	return isset( $descriptions[ $fix_type ] ) ? $descriptions[ $fix_type ] : '';
}

/**
 * Format issue details for display.
 *
 * Takes the raw details array from a checker and formats it
 * into human-readable HTML.
 *
 * @param string $issue_type Issue type identifier.
 * @param array  $details    Raw details from checker.
 * @return string Formatted HTML.
 */
function wtsa_format_issue_details( $issue_type, $details ) {
	if ( empty( $details ) || ! is_array( $details ) ) {
		return '';
	}

	$output = '';

	switch ( $issue_type ) {
		case 'robots_txt_blocking':
			if ( ! empty( $details['patterns'] ) && is_array( $details['patterns'] ) ) {
				$output = sprintf(
					'<span class="wtsa-detail-highlight">%s</span><br>',
					esc_html__( 'Problematic rules found:', 'technical-site-auditor' )
				);
				foreach ( $details['patterns'] as $pattern ) {
					$output .= '<code>' . esc_html( $pattern ) . '</code><br>';
				}
			} elseif ( ! empty( $details['pattern'] ) ) {
				$output = sprintf(
					'<span class="wtsa-detail-highlight">%s</span> <code>%s</code>',
					esc_html__( 'Rule:', 'technical-site-auditor' ),
					esc_html( $details['pattern'] )
				);
			}
			break;

		case 'robots_txt_syntax':
			if ( ! empty( $details['line'] ) ) {
				$output = sprintf(
					/* translators: %d: line number */
					esc_html__( 'Syntax error on line %d', 'technical-site-auditor' ),
					absint( $details['line'] )
				);
			}
			break;

		case 'noindex_important':
			$parts = array();
			if ( ! empty( $details['robots'] ) ) {
				$parts[] = sprintf(
					'<code>&lt;meta name="robots" content="%s"&gt;</code>',
					esc_html( $details['robots'] )
				);
			}
			if ( ! empty( $details['source'] ) ) {
				$parts[] = sprintf(
					'%s: <code>%s</code>',
					esc_html__( 'Source', 'technical-site-auditor' ),
					esc_html( $details['source'] )
				);
				if ( ! empty( $details['content'] ) ) {
					$parts[] = '<code>' . esc_html( $details['content'] ) . '</code>';
				}
			}
			if ( ! empty( $details['type'] ) ) {
				$parts[] = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Content type: %s', 'technical-site-auditor' ),
					'<strong>' . esc_html( $details['type'] ) . '</strong>'
				);
			}
			$output = implode( '<br>', $parts );
			break;

		case 'canonical_mismatch':
			if ( ! empty( $details['canonical'] ) && ! empty( $details['current'] ) ) {
				$output = sprintf(
					'%s: <code>%s</code><br>%s: <code>%s</code>',
					esc_html__( 'Canonical', 'technical-site-auditor' ),
					esc_html( $details['canonical'] ),
					esc_html__( 'Current URL', 'technical-site-auditor' ),
					esc_html( $details['current'] )
				);
			}
			break;

		case 'redirect_chain':
			if ( ! empty( $details['chain'] ) && is_array( $details['chain'] ) ) {
				$hops = ! empty( $details['hops'] ) ? absint( $details['hops'] ) : count( $details['chain'] ) - 1;
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d redirect hop:', '%d redirect hops:', $hops, 'technical-site-auditor' ) ),
					$hops
				) . '<br>';
				$output .= '<code>' . esc_html( implode( ' → ', $details['chain'] ) ) . '</code>';
				if ( ! empty( $details['origin'] ) ) {
					$output .= '<br><em>(' . esc_html__( 'via', 'technical-site-auditor' ) . ' ' . esc_html( $details['origin'] ) . ')</em>';
				}
			}
			break;

		case 'broken_link':
			$parts = array();
			if ( ! empty( $details['status'] ) ) {
				$parts[] = sprintf(
					'%s: <strong>%d</strong>',
					esc_html__( 'HTTP Status', 'technical-site-auditor' ),
					absint( $details['status'] )
				);
			}
			if ( ! empty( $details['link'] ) ) {
				$parts[] = sprintf(
					'%s: <code>%s</code>',
					esc_html__( 'Link', 'technical-site-auditor' ),
					esc_html( $details['link'] )
				);
			}
			$output = implode( '<br>', $parts );
			break;

		case 'large_image':
			$parts = array();
			if ( ! empty( $details['size'] ) ) {
				$parts[] = sprintf(
					'%s: <strong>%s</strong>',
					esc_html__( 'Size', 'technical-site-auditor' ),
					esc_html( wtsa_format_size( $details['size'] ) )
				);
			}
			if ( ! empty( $details['src'] ) ) {
				$filename = basename( wp_parse_url( $details['src'], PHP_URL_PATH ) );
				$parts[] = sprintf(
					'%s: <code>%s</code>',
					esc_html__( 'File', 'technical-site-auditor' ),
					esc_html( $filename )
				);
			}
			$output = implode( '<br>', $parts );
			break;

		case 'missing_alt_text':
			if ( ! empty( $details['src'] ) ) {
				$filename = basename( wp_parse_url( $details['src'], PHP_URL_PATH ) );
				$output = sprintf(
					'%s: <code>%s</code>',
					esc_html__( 'Image', 'technical-site-auditor' ),
					esc_html( $filename )
				);
			}
			break;

		case 'high_autoload':
			if ( ! empty( $details['size'] ) ) {
				$output = sprintf(
					'%s: <strong>%s</strong> (%s: %s)',
					esc_html__( 'Current size', 'technical-site-auditor' ),
					esc_html( wtsa_format_size( $details['size'] ) ),
					esc_html__( 'recommended', 'technical-site-auditor' ),
					'< 1 MB'
				);
			}
			break;

		case 'excessive_revisions':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %d: number of revisions */
					esc_html__( '%d post revisions can be cleaned up', 'technical-site-auditor' ),
					absint( $details['count'] )
				);
			}
			break;

		case 'thin_content':
			if ( ! empty( $details['word_count'] ) ) {
				$threshold = ! empty( $details['minimum'] ) ? absint( $details['minimum'] ) : 300;
				$output = sprintf(
					/* translators: 1: actual word count, 2: minimum recommended */
					esc_html__( '%1$d words (minimum recommended: %2$d)', 'technical-site-auditor' ),
					absint( $details['word_count'] ),
					$threshold
				);
			}
			break;

		case 'multiple_h1':
			if ( ! empty( $details['h1_texts'] ) && is_array( $details['h1_texts'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['h1_texts'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d H1 heading found:', '%d H1 headings found:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( $details['h1_texts'] as $h1 ) {
					$display_text = mb_strlen( $h1 ) > 80 ? mb_substr( $h1, 0, 77 ) . '...' : $h1;
					$output .= '<li>"<code>' . esc_html( $display_text ) . '</code>"</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'heading_skip':
			if ( ! empty( $details['from'] ) && ! empty( $details['to'] ) ) {
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Jumped from %1$s to %2$s (skipped %3$s)', 'technical-site-auditor' ),
					'<strong>' . esc_html( $details['from'] ) . '</strong>',
					'<strong>' . esc_html( $details['to'] ) . '</strong>',
					'<strong>' . esc_html( $details['skipped'] ) . '</strong>'
				);
			}
			break;

		case 'duplicate_headings':
			if ( ! empty( $details['duplicates'] ) && is_array( $details['duplicates'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['duplicates'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d duplicate heading:', '%d duplicate headings:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['duplicates'], 0, 5 ) as $heading ) {
					$display_text = mb_strlen( $heading ) > 60 ? mb_substr( $heading, 0, 57 ) . '...' : $heading;
					$output .= '<li>"<code>' . esc_html( $display_text ) . '</code>"</li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'long_paragraphs':
			if ( ! empty( $details['count'] ) ) {
				$longest = ! empty( $details['longest'] ) ? absint( $details['longest'] ) : 0;
				$max     = ! empty( $details['max'] ) ? absint( $details['max'] ) : 300;
				$output = sprintf(
					/* translators: 1: paragraph count, 2: word limit, 3: longest count */
					esc_html( _n(
						'%1$d paragraph with more than %2$d words (longest: %3$d words)',
						'%1$d paragraphs with more than %2$d words (longest: %3$d words)',
						absint( $details['count'] ),
						'technical-site-auditor'
					) ),
					absint( $details['count'] ),
					$max,
					$longest
				);
			}
			break;

		case 'high_link_density':
			if ( ! empty( $details['count'] ) ) {
				$max = ! empty( $details['max'] ) ? absint( $details['max'] ) : 100;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( '%1$d links on page (recommended max: %2$d)', 'technical-site-auditor' ),
					absint( $details['count'] ),
					$max
				);
			}
			break;

		case 'fragmented_tables':
			$parts = array();
			if ( ! empty( $details['count'] ) ) {
				$parts[] = sprintf(
					/* translators: %d: number of tables */
					esc_html( _n( '%d table needs optimization', '%d tables need optimization', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			if ( ! empty( $details['wasted_mb'] ) ) {
				$parts[] = sprintf(
					/* translators: %d: size in MB */
					esc_html__( '%d MB can be reclaimed', 'technical-site-auditor' ),
					absint( $details['wasted_mb'] )
				);
			}
			$output = implode( ' — ', $parts );
			break;

		case 'php_version_old':
		case 'php_version_eol':
			$parts = array();
			if ( ! empty( $details['version'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: current PHP version */
					esc_html__( 'Current: PHP %s', 'technical-site-auditor' ),
					esc_html( $details['version'] )
				);
			}
			if ( ! empty( $details['recommended'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: recommended PHP version */
					esc_html__( 'Recommended: PHP %s+', 'technical-site-auditor' ),
					esc_html( $details['recommended'] )
				);
			}
			$output = implode( ' — ', $parts );
			break;

		case 'high_autoload':
			if ( ! empty( $details['size'] ) ) {
				$output = sprintf(
					/* translators: %s: current autoload size */
					esc_html__( 'Autoload data: %s (recommended: under 1 MB)', 'technical-site-auditor' ),
					esc_html( wtsa_format_size( $details['size'] ) )
				);
			}
			break;

		case 'spam_comments':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %d: number of spam comments */
					esc_html( _n( '%d spam comment to delete', '%d spam comments to delete', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'trash_comments':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %d: number of trashed comments */
					esc_html( _n( '%d trashed comment to delete', '%d trashed comments to delete', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'expired_transients':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %d: number of expired transients */
					esc_html( _n( '%d expired transient to clean', '%d expired transients to clean', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'orphaned_postmeta':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %d: number of orphaned rows */
					esc_html( _n( '%d orphaned meta row', '%d orphaned meta rows', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'too_many_css':
		case 'too_many_js':
			if ( ! empty( $details['count'] ) ) {
				$threshold = ! empty( $details['threshold'] ) ? absint( $details['threshold'] ) : 10;
				$output = sprintf(
					/* translators: 1: actual count, 2: recommended maximum */
					esc_html__( '%1$d files loaded (recommended max: %2$d)', 'technical-site-auditor' ),
					absint( $details['count'] ),
					$threshold
				);
			}
			break;

		case 'render_blocking':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %d: number of blocking resources */
					esc_html( _n( '%d render-blocking resource', '%d render-blocking resources', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		// =====================================================================
		// Issues with lists - show what was found
		// =====================================================================

		case 'inactive_plugins':
			if ( ! empty( $details['plugins'] ) && is_array( $details['plugins'] ) ) {
				$count = count( $details['plugins'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d inactive plugin:', '%d inactive plugins:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['plugins'], 0, 10 ) as $plugin ) {
					$output .= '<li><code>' . esc_html( $plugin ) . '</code></li>';
				}
				if ( $count > 10 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 10 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'missing_alt':
			if ( ! empty( $details['images'] ) && is_array( $details['images'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['images'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing alt text:', '%d images missing alt text:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['images'], 0, 5 ) as $img ) {
					$filename = basename( wp_parse_url( $img, PHP_URL_PATH ) );
					$output .= '<li><code>' . esc_html( $filename ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			} elseif ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing alt text', '%d images missing alt text', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'missing_dimensions':
			if ( ! empty( $details['images'] ) && is_array( $details['images'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['images'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing width/height:', '%d images missing width/height:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['images'], 0, 5 ) as $img ) {
					$filename = basename( wp_parse_url( $img, PHP_URL_PATH ) );
					$output .= '<li><code>' . esc_html( $filename ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			} elseif ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing width/height', '%d images missing width/height', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'click_here_anchor':
			if ( ! empty( $details['anchors'] ) && is_array( $details['anchors'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['anchors'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d link with generic anchor text:', '%d links with generic anchor text:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['anchors'], 0, 5 ) as $anchor ) {
					$text = isset( $anchor['anchor'] ) ? $anchor['anchor'] : '';
					$href = isset( $anchor['href'] ) ? $anchor['href'] : '';
					$output .= '<li>"<code>' . esc_html( $text ) . '</code>" → <code>' . esc_html( $href ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'empty_anchor':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d link with empty anchor text', '%d links with empty anchor text', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'broken_internal_link':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d broken link:', '%d broken links:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$href = isset( $link['href'] ) ? $link['href'] : $link;
					$status = isset( $link['status'] ) ? ' (HTTP ' . absint( $link['status'] ) . ')' : '';
					$output .= '<li><code>' . esc_html( $href ) . '</code>' . esc_html( $status ) . '</li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'link_via_redirect':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d link via redirect:', '%d links via redirect:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$output .= '<li><code>' . esc_html( $link ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'render_blocking_js':
			if ( ! empty( $details['scripts'] ) && is_array( $details['scripts'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['scripts'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d render-blocking script:', '%d render-blocking scripts:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['scripts'], 0, 5 ) as $script ) {
					$output .= '<li><code>' . esc_html( $script ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'render_blocking_css':
			if ( ! empty( $details['stylesheets'] ) && is_array( $details['stylesheets'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['stylesheets'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d render-blocking stylesheet:', '%d render-blocking stylesheets:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['stylesheets'], 0, 5 ) as $stylesheet ) {
					$output .= '<li><code>' . esc_html( $stylesheet ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'too_many_css_files':
			if ( ! empty( $details['count'] ) ) {
				$max = ! empty( $details['max'] ) ? absint( $details['max'] ) : 10;
				$output = sprintf(
					/* translators: 1: number of CSS files, 2: recommended maximum */
					esc_html__( '%1$d CSS files loaded (recommended max: %2$d)', 'technical-site-auditor' ),
					absint( $details['count'] ),
					$max
				);
			}
			break;

		case 'too_many_js_files':
			if ( ! empty( $details['count'] ) ) {
				$max = ! empty( $details['max'] ) ? absint( $details['max'] ) : 15;
				$output = sprintf(
					/* translators: 1: number of JavaScript files, 2: recommended maximum */
					esc_html__( '%1$d JavaScript files loaded (recommended max: %2$d)', 'technical-site-auditor' ),
					absint( $details['count'] ),
					$max
				);
			}
			break;

		case 'schema_validation_error':
			if ( ! empty( $details['errors'] ) && is_array( $details['errors'] ) ) {
				// Show source if detected.
				$source = ! empty( $details['source'] ) && 'unknown' !== $details['source'] ? $details['source'] : '';
				if ( $source ) {
					$output = sprintf(
						/* translators: %s/%d are placeholders for dynamic values */
						esc_html__( 'Schema issues found (generated by %s):', 'technical-site-auditor' ),
						'<strong>' . esc_html( $source ) . '</strong>'
					);
				} else {
					$output = esc_html__( 'Schema issues found:', 'technical-site-auditor' );
				}
				$output .= '<ul>';
				foreach ( array_slice( $details['errors'], 0, 5 ) as $error ) {
					$type        = isset( $error['type'] ) ? $error['type'] : 'Unknown';
					$missing     = isset( $error['missing'] ) ? implode( ', ', $error['missing'] ) : '';
					$item_source = isset( $error['source'] ) ? $error['source'] : '';

					$output .= '<li><strong>' . esc_html( $type ) . '</strong>: ';
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= sprintf( esc_html__( 'missing %s', 'technical-site-auditor' ), '<code>' . esc_html( $missing ) . '</code>' );

					// Add how to fix hint based on source.
					if ( $item_source && 'unknown' !== $item_source ) {
						$output .= ' <em>(' . esc_html( $item_source ) . ')</em>';
					}
					$output .= '</li>';
				}
				$output .= '</ul>';

				// Add fix hint for known plugins.
				if ( $source ) {
					$fix_hint = '';
					switch ( $source ) {
						case 'Yoast SEO':
							$fix_hint = __( 'Configure in Yoast SEO → Search Appearance → Organization tab', 'technical-site-auditor' );
							break;
						case 'Rank Math':
							$fix_hint = __( 'Configure in Rank Math → Titles & Meta → Local SEO', 'technical-site-auditor' );
							break;
						case 'WooCommerce':
							$fix_hint = __( 'Check product data completeness in product editor', 'technical-site-auditor' );
							break;
					}
					if ( $fix_hint ) {
						$output .= '<p><em>' . esc_html( $fix_hint ) . '</em></p>';
					}
				}
			}
			break;

		case 'schema_syntax_error':
			if ( ! empty( $details['errors'] ) && is_array( $details['errors'] ) ) {
				$output = esc_html__( 'JSON-LD syntax errors:', 'technical-site-auditor' );
				$output .= '<ul>';
				foreach ( array_slice( $details['errors'], 0, 3 ) as $error ) {
					$output .= '<li><code>' . esc_html( $error ) . '</code></li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'no_preconnect':
			if ( ! empty( $details['missing'] ) && is_array( $details['missing'] ) ) {
				$resource = ! empty( $details['resource'] ) ? $details['resource'] : '';
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Missing preconnect for %s:', 'technical-site-auditor' ),
					esc_html( $resource )
				);
				$output .= '<ul>';
				foreach ( $details['missing'] as $domain ) {
					$output .= '<li><code>' . esc_html( $domain ) . '</code></li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'large_inline_css':
			if ( ! empty( $details['size_kb'] ) ) {
				$max = ! empty( $details['max_kb'] ) ? $details['max_kb'] : 100;
				$output = sprintf(
					/* translators: 1: inline CSS size in KB, 2: recommended maximum */
					esc_html__( 'Inline CSS: %1$s KB (recommended max: %2$s KB)', 'technical-site-auditor' ),
					esc_html( $details['size_kb'] ),
					esc_html( $max )
				);
			}
			break;

		case 'alt_is_filename':
			if ( ! empty( $details['src'] ) && ! empty( $details['alt'] ) ) {
				$filename = basename( wp_parse_url( $details['src'], PHP_URL_PATH ) );
				$output = sprintf(
					/* translators: 1: image filename, 2: alt text value */
					esc_html__( 'Image "%1$s" has alt text "%2$s" which looks like a filename', 'technical-site-auditor' ),
					esc_html( $filename ),
					esc_html( $details['alt'] )
				);
			}
			break;

		case 'alt_too_long':
			if ( ! empty( $details['src'] ) && ! empty( $details['length'] ) ) {
				$filename = basename( wp_parse_url( $details['src'], PHP_URL_PATH ) );
				$max = ! empty( $details['max'] ) ? $details['max'] : 125;
				$output = sprintf(
					/* translators: 1: image filename, 2: character count, 3: max recommended count */
					esc_html__( 'Image "%1$s" has %2$d character alt text (max recommended: %3$d)', 'technical-site-auditor' ),
					esc_html( $filename ),
					absint( $details['length'] ),
					absint( $max )
				);
			}
			break;

		case 'missing_lazy_loading':
			if ( ! empty( $details['images'] ) && is_array( $details['images'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['images'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing lazy loading:', '%d images missing lazy loading:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['images'], 0, 5 ) as $img ) {
					$filename = basename( wp_parse_url( $img, PHP_URL_PATH ) );
					$output .= '<li><code>' . esc_html( $filename ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			} elseif ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing lazy loading', '%d images missing lazy loading', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'missing_srcset':
			if ( ! empty( $details['images'] ) && is_array( $details['images'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['images'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing srcset:', '%d images missing srcset:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['images'], 0, 5 ) as $img ) {
					$filename = basename( wp_parse_url( $img, PHP_URL_PATH ) );
					$output .= '<li><code>' . esc_html( $filename ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			} elseif ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image missing srcset', '%d images missing srcset', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		// =====================================================================
		// Accessibility issues
		// =====================================================================

		case 'missing_form_labels':
			if ( ! empty( $details['inputs'] ) && is_array( $details['inputs'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['inputs'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d form input missing label:', '%d form inputs missing labels:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['inputs'], 0, 5 ) as $input ) {
					$output .= '<li><code>' . esc_html( $input ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			} elseif ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d form input missing label', '%d form inputs missing labels', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'empty_button':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d button with no accessible text', '%d buttons with no accessible text', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'image_link_no_alt':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d image link missing alt text:', '%d image links missing alt text:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$output .= '<li><code>' . esc_html( $link ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'tabindex_positive':
			if ( ! empty( $details['elements'] ) && is_array( $details['elements'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['elements'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d element with positive tabindex:', '%d elements with positive tabindex:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['elements'], 0, 5 ) as $el ) {
					$tag      = isset( $el['tag'] ) ? $el['tag'] : 'unknown';
					$tabindex = isset( $el['tabindex'] ) ? $el['tabindex'] : '?';
					$output .= '<li><code>&lt;' . esc_html( $tag ) . ' tabindex="' . esc_html( $tabindex ) . '"&gt;</code></li>';
				}
				$output .= '</ul>';
			}
			break;

		// =====================================================================
		// Meta tag issues
		// =====================================================================

		case 'title_too_short':
			if ( ! empty( $details['length'] ) ) {
				$min = ! empty( $details['minimum'] ) ? absint( $details['minimum'] ) : 30;
				$title = ! empty( $details['title'] ) ? $details['title'] : '';
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Title is %1$d characters (minimum: %2$d)', 'technical-site-auditor' ),
					absint( $details['length'] ),
					$min
				);
				if ( $title ) {
					$display_title = mb_strlen( $title ) > 60 ? mb_substr( $title, 0, 57 ) . '...' : $title;
					$output .= '<br><code>' . esc_html( $display_title ) . '</code>';
				}
			}
			break;

		case 'title_too_long':
			if ( ! empty( $details['length'] ) ) {
				$max = ! empty( $details['maximum'] ) ? absint( $details['maximum'] ) : 60;
				$title = ! empty( $details['title'] ) ? $details['title'] : '';
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Title is %1$d characters (maximum: %2$d)', 'technical-site-auditor' ),
					absint( $details['length'] ),
					$max
				);
				if ( $title ) {
					$display_title = mb_strlen( $title ) > 80 ? mb_substr( $title, 0, 77 ) . '...' : $title;
					$output .= '<br><code>' . esc_html( $display_title ) . '</code>';
				}
			}
			break;

		case 'meta_desc_too_short':
			if ( ! empty( $details['length'] ) ) {
				$min = ! empty( $details['minimum'] ) ? absint( $details['minimum'] ) : 120;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Meta description is %1$d characters (minimum: %2$d)', 'technical-site-auditor' ),
					absint( $details['length'] ),
					$min
				);
			}
			break;

		case 'meta_desc_too_long':
			if ( ! empty( $details['length'] ) ) {
				$max = ! empty( $details['maximum'] ) ? absint( $details['maximum'] ) : 160;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Meta description is %1$d characters (maximum: %2$d)', 'technical-site-auditor' ),
					absint( $details['length'] ),
					$max
				);
			}
			break;

		// =====================================================================
		// External link issues
		// =====================================================================

		case 'external_link_404':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d broken external link:', '%d broken external links:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$href   = isset( $link['href'] ) ? $link['href'] : $link;
					$status = isset( $link['status'] ) ? ' (' . esc_html( $link['status'] ) . ')' : '';
					$output .= '<li><code>' . esc_html( $href ) . '</code>' . $status . '</li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'external_link_timeout':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d external link timed out:', '%d external links timed out:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$href = isset( $link['href'] ) ? $link['href'] : $link;
					$output .= '<li><code>' . esc_html( $href ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'external_no_noopener':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d external link missing rel="noopener":', '%d external links missing rel="noopener":', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$output .= '<li><code>' . esc_html( $link ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'nofollow_internal':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d internal link with nofollow:', '%d internal links with nofollow:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					$href = isset( $link['href'] ) ? $link['href'] : $link;
					$output .= '<li><code>' . esc_html( $href ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		// =====================================================================
		// Performance issues
		// =====================================================================

		case 'too_many_plugins':
			if ( ! empty( $details['count'] ) ) {
				$max = ! empty( $details['max'] ) ? absint( $details['max'] ) : 30;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( '%1$d active plugins (recommended max: %2$d)', 'technical-site-auditor' ),
					absint( $details['count'] ),
					$max
				);
			}
			break;

		case 'duplicate_functionality':
			if ( ! empty( $details['type'] ) && ! empty( $details['plugins'] ) && is_array( $details['plugins'] ) ) {
				$type_labels = array(
					'seo'          => __( 'SEO', 'technical-site-auditor' ),
					'cache'        => __( 'Caching', 'technical-site-auditor' ),
					'security'     => __( 'Security', 'technical-site-auditor' ),
					'backup'       => __( 'Backup', 'technical-site-auditor' ),
					'optimization' => __( 'Optimization', 'technical-site-auditor' ),
				);
				$type_label = isset( $type_labels[ $details['type'] ] ) ? $type_labels[ $details['type'] ] : $details['type'];
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Multiple %s plugins active:', 'technical-site-auditor' ),
					$type_label
				);
				$output .= '<ul>';
				foreach ( $details['plugins'] as $plugin ) {
					// Extract plugin name from path.
					$plugin_name = basename( dirname( $plugin ) );
					$output .= '<li><code>' . esc_html( $plugin_name ) . '</code></li>';
				}
				$output .= '</ul>';
			}
			break;

		// =====================================================================
		// Security issues
		// =====================================================================

		case 'wordpress_version_exposed':
			$output = esc_html__( 'WordPress version visible in page source', 'technical-site-auditor' );
			if ( ! empty( $details['source'] ) ) {
				$output .= ' (' . esc_html__( 'via', 'technical-site-auditor' ) . ' ' . esc_html( $details['source'] ) . ')';
			}
			break;

		case 'php_version_exposed':
			if ( ! empty( $details['header'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'PHP version exposed in header: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['header'] ) . '</code>'
				);
			}
			break;

		case 'hsts_missing':
			$output = esc_html__( 'Strict-Transport-Security header not set', 'technical-site-auditor' );
			if ( ! empty( $details['recommended'] ) ) {
				$output .= '<br>' . esc_html__( 'Recommended:', 'technical-site-auditor' ) . ' <code>' . esc_html( $details['recommended'] ) . '</code>';
			}
			break;

		case 'missing_x_content_type':
			$output = esc_html__( 'X-Content-Type-Options header not set', 'technical-site-auditor' );
			if ( ! empty( $details['recommended'] ) ) {
				$output .= '<br>' . esc_html__( 'Recommended:', 'technical-site-auditor' ) . ' <code>' . esc_html( $details['recommended'] ) . '</code>';
			}
			break;

		case 'missing_x_frame_options':
			$output = esc_html__( 'X-Frame-Options header not set', 'technical-site-auditor' );
			if ( ! empty( $details['recommended'] ) ) {
				$output .= '<br>' . esc_html__( 'Recommended:', 'technical-site-auditor' ) . ' <code>' . esc_html( $details['recommended'] ) . '</code>';
			}
			break;

		case 'missing_referrer_policy':
			$output = esc_html__( 'Referrer-Policy header not set', 'technical-site-auditor' );
			if ( ! empty( $details['recommended'] ) ) {
				$output .= '<br>' . esc_html__( 'Recommended:', 'technical-site-auditor' ) . ' <code>' . esc_html( $details['recommended'] ) . '</code>';
			}
			break;

		// =====================================================================
		// Database issues
		// =====================================================================

		case 'myisam_tables':
			if ( ! empty( $details['tables'] ) && is_array( $details['tables'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['tables'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d table using MyISAM engine:', '%d tables using MyISAM engine:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['tables'], 0, 5 ) as $table ) {
					$output .= '<li><code>' . esc_html( $table ) . '</code></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'large_autoload':
			if ( ! empty( $details['size_mb'] ) ) {
				$max = ! empty( $details['max_mb'] ) ? $details['max_mb'] : 1;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Autoload data: %1$s MB (recommended max: %2$s MB)', 'technical-site-auditor' ),
					esc_html( $details['size_mb'] ),
					esc_html( $max )
				);
				if ( ! empty( $details['largest'] ) && is_array( $details['largest'] ) ) {
					$output .= '<br>' . esc_html__( 'Largest options:', 'technical-site-auditor' );
					$output .= '<ul>';
					foreach ( array_slice( $details['largest'], 0, 5 ) as $opt ) {
						$name = isset( $opt['option_name'] ) ? $opt['option_name'] : '';
						$size = isset( $opt['size'] ) ? round( $opt['size'] / 1024, 1 ) : 0;
						$output .= '<li><code>' . esc_html( $name ) . '</code> (' . esc_html( $size ) . ' KB)</li>';
					}
					$output .= '</ul>';
				}
			}
			break;

		case 'excessive_spam':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d spam comment to delete', '%d spam comments to delete', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'excessive_trash':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d trashed post to delete', '%d trashed posts to delete', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'orphaned_usermeta':
			if ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d orphaned user meta row', '%d orphaned user meta rows', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		// =====================================================================
		// Server issues
		// =====================================================================

		case 'memory_limit_low':
			if ( ! empty( $details['current'] ) ) {
				$recommended = ! empty( $details['recommended'] ) ? $details['recommended'] : '256M';
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Memory limit: %1$s (recommended: %2$s)', 'technical-site-auditor' ),
					esc_html( $details['current'] ),
					esc_html( $recommended )
				);
			}
			break;

		case 'max_execution_low':
			if ( ! empty( $details['current'] ) ) {
				$recommended = ! empty( $details['recommended'] ) ? $details['recommended'] : 60;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Max execution time: %1$d seconds (recommended: %2$d)', 'technical-site-auditor' ),
					absint( $details['current'] ),
					absint( $recommended )
				);
			}
			break;

		case 'ssl_expiring':
			if ( ! empty( $details['days_remaining'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'SSL certificate expires in %d days', 'technical-site-auditor' ),
					absint( $details['days_remaining'] )
				);
				if ( ! empty( $details['expires'] ) ) {
					$output .= ' (' . esc_html( $details['expires'] ) . ')';
				}
			}
			break;

		case 'wordpress_outdated':
			if ( ! empty( $details['current'] ) && ! empty( $details['latest'] ) ) {
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Current: WordPress %1$s — Latest: WordPress %2$s', 'technical-site-auditor' ),
					esc_html( $details['current'] ),
					esc_html( $details['latest'] )
				);
			}
			break;

		// =====================================================================
		// Robots & Indexing issues
		// =====================================================================

		case 'empty_category_indexed':
			$taxonomy = ! empty( $details['taxonomy'] ) ? $details['taxonomy'] : 'category';
			$output = sprintf(
				/* translators: %s/%d are placeholders for dynamic values */
				esc_html__( 'Empty %s archive is indexed (no posts found)', 'technical-site-auditor' ),
				'<strong>' . esc_html( $taxonomy ) . '</strong>'
			);
			break;

		case 'author_page_thin':
			if ( ! empty( $details['post_count'] ) ) {
				$minimum = ! empty( $details['minimum'] ) ? absint( $details['minimum'] ) : 3;
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html( _n( 'Author archive has only %1$d post (minimum recommended: %2$d)', 'Author archive has only %1$d posts (minimum recommended: %2$d)', absint( $details['post_count'] ), 'technical-site-auditor' ) ),
					absint( $details['post_count'] ),
					$minimum
				);
			}
			break;

		// =====================================================================
		// Redirect issues
		// =====================================================================

		case 'redirect_loop':
			if ( ! empty( $details['source'] ) && ! empty( $details['destination'] ) ) {
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Redirect loop: %1$s → %2$s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['source'] ) . '</code>',
					'<code>' . esc_html( $details['destination'] ) . '</code>'
				);
				if ( ! empty( $details['origin'] ) ) {
					$output .= ' <em>(' . esc_html__( 'via', 'technical-site-auditor' ) . ' ' . esc_html( $details['origin'] ) . ')</em>';
				}
			}
			break;

		case 'redirect_to_404':
			if ( ! empty( $details['source'] ) && ! empty( $details['destination'] ) ) {
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( 'Redirect points to 404: %1$s → %2$s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['source'] ) . '</code>',
					'<code>' . esc_html( $details['destination'] ) . '</code>'
				);
				if ( ! empty( $details['origin'] ) ) {
					$output .= ' <em>(' . esc_html__( 'via', 'technical-site-auditor' ) . ' ' . esc_html( $details['origin'] ) . ')</em>';
				}
			}
			break;

		case 'should_be_301':
			if ( ! empty( $details['source'] ) && ! empty( $details['current_status'] ) ) {
				$output = sprintf(
					/* translators: This string contains placeholders for dynamic values */
					esc_html__( '%1$s uses %2$d redirect (should be 301)', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['source'] ) . '</code>',
					absint( $details['current_status'] )
				);
				if ( ! empty( $details['note'] ) ) {
					$output .= '<br><em>' . esc_html( $details['note'] ) . '</em>';
				}
			}
			break;

		// =====================================================================
		// System Health issues
		// =====================================================================

		case 'core_files_modified':
			if ( ! empty( $details['modified'] ) && is_array( $details['modified'] ) ) {
				$count = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['modified'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d core file has been modified:', '%d core files have been modified:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['modified'], 0, 10 ) as $file ) {
					$output .= '<li><code>' . esc_html( $file ) . '</code></li>';
				}
				if ( $count > 10 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 10 ) . '</li>';
				}
				$output .= '</ul>';
				$output .= '<p><em>' . esc_html__( 'Compare these files with the originals at wordpress.org to identify changes.', 'technical-site-auditor' ) . '</em></p>';
			} elseif ( ! empty( $details['count'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d core file has been modified', '%d core files have been modified', absint( $details['count'] ), 'technical-site-auditor' ) ),
					absint( $details['count'] )
				);
			}
			break;

		case 'loopback_failed':
			if ( ! empty( $details['error'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Loopback test failed: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['error'] ) . '</code>'
				);
			}
			break;

		case 'rest_api_disabled':
			if ( ! empty( $details['error'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'REST API error: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['error'] ) . '</code>'
				);
			}
			break;

		case 'php_modules_missing':
			$parts = array();
			if ( ! empty( $details['missing'] ) && is_array( $details['missing'] ) ) {
				$parts[] = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Required modules missing: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( implode( ', ', $details['missing'] ) ) . '</code>'
				);
			}
			if ( ! empty( $details['recommended'] ) && is_array( $details['recommended'] ) ) {
				$parts[] = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Recommended modules missing: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( implode( ', ', $details['recommended'] ) ) . '</code>'
				);
			}
			$output = implode( '<br>', $parts );
			break;

		case 'cron_overdue':
			$parts = array();
			if ( ! empty( $details['overdue_count'] ) ) {
				$parts[] = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d scheduled task is overdue', '%d scheduled tasks are overdue', absint( $details['overdue_count'] ), 'technical-site-auditor' ) ),
					absint( $details['overdue_count'] )
				);
			}
			if ( ! empty( $details['oldest_overdue'] ) ) {
				$parts[] = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Oldest task: %s', 'technical-site-auditor' ),
					esc_html( $details['oldest_overdue'] )
				);
			}
			$output = implode( '<br>', $parts );
			break;

		case 'no_default_theme':
			if ( ! empty( $details['suggested'] ) ) {
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html__( 'Recommended: Install %s for troubleshooting purposes.', 'technical-site-auditor' ),
					'<strong>' . esc_html( $details['suggested'] ) . '</strong>'
				);
			}
			break;

		default:
			// Generic formatting for unknown types.
			$parts = array();
			foreach ( $details as $key => $value ) {
				if ( is_scalar( $value ) && ! empty( $value ) ) {
					$label = ucfirst( str_replace( '_', ' ', $key ) );
					$parts[] = sprintf( '%s: <code>%s</code>', esc_html( $label ), esc_html( $value ) );
				}
			}
			if ( ! empty( $parts ) ) {
				$output = implode( '<br>', $parts );
			}
			break;
	}

	return $output;
}

/**
 * Get fix guidance for an issue type.
 *
 * Returns step-by-step instructions for fixing the issue.
 *
 * @param string $issue_type Issue type identifier.
 * @param string $fix_type   Fix type (guided, dev, server).
 * @return string Fix guidance HTML.
 */
function wtsa_get_fix_guidance( $issue_type, $fix_type ) {
	$guidance = array(
		// =================================================================
		// Robots & Indexing
		// =================================================================
		'robots_txt_blocking' => __( '<strong>1.</strong> Go to <em>Settings → Reading</em> and check "Search engine visibility".<br><strong>2.</strong> If using an SEO plugin, check robots.txt settings.<br><strong>3.</strong> Edit robots.txt to remove overly broad Disallow rules blocking /, /wp-content/, /wp-includes/, or CSS/JS files.', 'technical-site-auditor' ),
		'robots_txt_syntax' => __( '<strong>1.</strong> Edit your robots.txt file.<br><strong>2.</strong> Valid directives: User-agent, Disallow, Allow, Sitemap.<br><strong>3.</strong> Each directive must be on its own line.', 'technical-site-auditor' ),
		'noindex_important' => __( '<strong>1.</strong> Go to <em>Settings → Reading</em> and uncheck "Discourage search engines".<br><strong>2.</strong> If using an SEO plugin, edit the page and set to "Index".<br><strong>3.</strong> Check for noindex in theme or plugin code.', 'technical-site-auditor' ),
		'missing_canonical' => __( '<strong>1.</strong> Install an SEO plugin (Yoast, Rank Math) if not present.<br><strong>2.</strong> The plugin should add canonical tags automatically.<br><strong>3.</strong> Check SEO plugin settings for canonical options.', 'technical-site-auditor' ),
		'canonical_mismatch' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> In your SEO plugin settings, check the canonical URL field.<br><strong>3.</strong> Either clear it (to auto-detect) or set the correct URL.', 'technical-site-auditor' ),
		'missing_sitemap' => __( '<strong>1.</strong> Enable XML sitemap in your SEO plugin (Yoast, Rank Math, etc.).<br><strong>2.</strong> Or use the built-in WordPress sitemap at <code>/wp-sitemap.xml</code>.<br><strong>3.</strong> Submit your sitemap to Google Search Console.', 'technical-site-auditor' ),
		'sitemap_404' => __( '<strong>1.</strong> Check your SEO plugin settings to ensure sitemap is enabled.<br><strong>2.</strong> Go to <em>Settings → Permalinks</em> and click Save (flush permalinks).<br><strong>3.</strong> Test sitemap URL directly in your browser.', 'technical-site-auditor' ),
		'sitemap_noindex' => __( '<strong>1.</strong> Review the URLs in your sitemap.<br><strong>2.</strong> Either remove noindex from pages that should be indexed.<br><strong>3.</strong> Or exclude noindex pages from your sitemap in SEO plugin settings.', 'technical-site-auditor' ),
		'empty_category_indexed' => __( '<strong>1.</strong> Add posts to this category to give it value.<br><strong>2.</strong> Or delete the category if unused.<br><strong>3.</strong> Or set empty taxonomies to noindex in your SEO plugin settings.', 'technical-site-auditor' ),
		'author_page_thin' => __( '<strong>1.</strong> Add more content by this author.<br><strong>2.</strong> Or add a bio/description to author pages via theme settings.<br><strong>3.</strong> Or noindex author archives in your SEO plugin settings.', 'technical-site-auditor' ),
		'attachment_indexed' => __( '<strong>1.</strong> In your SEO plugin, find attachment/media settings.<br><strong>2.</strong> Enable "Redirect attachment URLs to parent post".<br><strong>3.</strong> Or set attachment pages to noindex.', 'technical-site-auditor' ),

		// =================================================================
		// Content
		// =================================================================
		'thin_content' => __( '<strong>1.</strong> Edit the page and expand the content.<br><strong>2.</strong> Aim for at least 300 words of valuable, relevant information.<br><strong>3.</strong> Or consider consolidating with similar pages if appropriate.', 'technical-site-auditor' ),
		'duplicate_title' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> In your SEO plugin, set a unique, descriptive SEO title.<br><strong>3.</strong> Include your primary keyword naturally.', 'technical-site-auditor' ),
		'missing_h1' => __( '<strong>1.</strong> Edit the page content.<br><strong>2.</strong> Add an H1 heading at the top that describes the page.<br><strong>3.</strong> Note: Many themes use the page title as H1 automatically.', 'technical-site-auditor' ),
		'multiple_h1' => __( '<strong>1.</strong> Edit the page and find additional H1 headings.<br><strong>2.</strong> Change them to H2 or other appropriate heading levels.<br><strong>3.</strong> Keep only one H1 per page.', 'technical-site-auditor' ),
		'empty_h1' => __( '<strong>1.</strong> Edit the page and find the empty H1 tag.<br><strong>2.</strong> Add descriptive text content inside it.<br><strong>3.</strong> Or remove the empty H1 if not needed.', 'technical-site-auditor' ),
		'image_only_h1' => __( '<strong>1.</strong> Edit the page and find the H1 containing only an image.<br><strong>2.</strong> Add text content alongside the image.<br><strong>3.</strong> Or ensure the image has descriptive alt text.', 'technical-site-auditor' ),
		'heading_skip' => __( '<strong>1.</strong> Edit the page and review heading structure.<br><strong>2.</strong> Ensure headings follow proper hierarchy: H1 → H2 → H3.<br><strong>3.</strong> Don\'t skip levels (e.g., no H1 directly to H3).', 'technical-site-auditor' ),
		'duplicate_headings' => __( '<strong>1.</strong> Edit the page and review headings.<br><strong>2.</strong> Make each heading unique and descriptive.<br><strong>3.</strong> Differentiate similar sections with more specific headings.', 'technical-site-auditor' ),
		'long_paragraphs' => __( '<strong>1.</strong> Edit the page and find long paragraphs.<br><strong>2.</strong> Break them into shorter paragraphs (3-5 sentences each).<br><strong>3.</strong> Use subheadings and bullet points to improve readability.', 'technical-site-auditor' ),
		'high_link_density' => __( '<strong>1.</strong> Edit the page and review all links.<br><strong>2.</strong> Remove unnecessary or redundant links.<br><strong>3.</strong> Consider moving excessive links to a separate resources page.', 'technical-site-auditor' ),

		// =================================================================
		// Meta Tags
		// =================================================================
		'missing_title' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> In your SEO plugin, add a unique SEO title.<br><strong>3.</strong> Keep it under 60 characters and include your keyword.', 'technical-site-auditor' ),
		'title_too_short' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> Expand the SEO title to 30-60 characters.<br><strong>3.</strong> Make it descriptive and include your keyword.', 'technical-site-auditor' ),
		'title_too_long' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> Shorten the SEO title to under 60 characters.<br><strong>3.</strong> Front-load important keywords.', 'technical-site-auditor' ),
		'missing_meta_desc' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> In your SEO plugin, add a meta description.<br><strong>3.</strong> Write 120-160 characters summarizing the page with a call to action.', 'technical-site-auditor' ),
		'missing_meta_description' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> In your SEO plugin, add a meta description.<br><strong>3.</strong> Write 120-160 characters summarizing the page with a call to action.', 'technical-site-auditor' ),
		'meta_desc_too_short' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> Expand your meta description to 120-160 characters.<br><strong>3.</strong> Include a compelling summary and call to action.', 'technical-site-auditor' ),
		'meta_desc_too_long' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> Shorten your meta description to 120-160 characters.<br><strong>3.</strong> Front-load the most important information.', 'technical-site-auditor' ),
		'missing_viewport' => __( '<strong>1.</strong> Edit your theme\'s header.php file.<br><strong>2.</strong> Add in <head>: <code>&lt;meta name="viewport" content="width=device-width, initial-scale=1"&gt;</code><br><strong>3.</strong> Modern themes should include this automatically.', 'technical-site-auditor' ),
		'missing_favicon' => __( '<strong>1.</strong> Go to <em>Appearance → Customize → Site Identity</em>.<br><strong>2.</strong> Click "Select site icon".<br><strong>3.</strong> Upload a square image (512x512px recommended).', 'technical-site-auditor' ),
		'missing_og_tags' => __( '<strong>1.</strong> In your SEO plugin, go to Social or Facebook settings.<br><strong>2.</strong> Enable Open Graph meta tags.<br><strong>3.</strong> Set default og:image and configure per-page if needed.', 'technical-site-auditor' ),
		'missing_og_image' => __( '<strong>1.</strong> Edit the page and set a Featured Image.<br><strong>2.</strong> Or set og:image in your SEO plugin social settings.<br><strong>3.</strong> Recommended size: 1200x630 pixels.', 'technical-site-auditor' ),
		'missing_language_meta' => __( '<strong>1.</strong> Go to <em>Settings → General</em>.<br><strong>2.</strong> Set the correct Site Language.<br><strong>3.</strong> WordPress should add the HTML lang attribute automatically.', 'technical-site-auditor' ),
		'missing_twitter_card' => __( '<strong>1.</strong> In your SEO plugin, go to Twitter/X settings.<br><strong>2.</strong> Enable Twitter Cards.<br><strong>3.</strong> Set default card type (summary_large_image recommended).', 'technical-site-auditor' ),
		'missing_twitter_title' => __( '<strong>1.</strong> Edit the page in WordPress.<br><strong>2.</strong> In your SEO plugin, set a Twitter title.<br><strong>3.</strong> Or ensure og:title is set as a fallback.', 'technical-site-auditor' ),
		'missing_twitter_image' => __( '<strong>1.</strong> Edit the page and set a Featured Image.<br><strong>2.</strong> Or set twitter:image in your SEO plugin.<br><strong>3.</strong> Minimum size: 300x157 pixels.', 'technical-site-auditor' ),

		// =================================================================
		// Images
		// =================================================================
		'missing_alt' => __( '<strong>1.</strong> Go to <em>Media Library</em>.<br><strong>2.</strong> Find each image and click Edit.<br><strong>3.</strong> Add descriptive alt text explaining what the image shows.', 'technical-site-auditor' ),
		'missing_alt_text' => __( '<strong>1.</strong> Go to <em>Media Library</em>.<br><strong>2.</strong> Find each image and click Edit.<br><strong>3.</strong> Add descriptive alt text explaining what the image shows.', 'technical-site-auditor' ),
		'alt_is_filename' => __( '<strong>1.</strong> Go to <em>Media Library</em>.<br><strong>2.</strong> Find the image and click Edit.<br><strong>3.</strong> Replace the filename-style alt with a description of what the image shows.', 'technical-site-auditor' ),
		'alt_too_long' => __( '<strong>1.</strong> Go to <em>Media Library</em>.<br><strong>2.</strong> Find the image and click Edit.<br><strong>3.</strong> Shorten the alt text to under 125 characters while keeping it descriptive.', 'technical-site-auditor' ),
		'missing_dimensions' => __( '<strong>1.</strong> WordPress usually adds width/height automatically.<br><strong>2.</strong> Regenerate thumbnails using a plugin like Regenerate Thumbnails.<br><strong>3.</strong> Check your theme isn\'t stripping these attributes.', 'technical-site-auditor' ),
		'large_image' => __( '<strong>1.</strong> Use an image compression tool (TinyPNG, ShortPixel, Imagify).<br><strong>2.</strong> Resize to the maximum display dimensions needed.<br><strong>3.</strong> Consider converting to WebP format for better compression.', 'technical-site-auditor' ),
		'missing_lazy_loading' => __( '<strong>1.</strong> WordPress 5.5+ adds loading="lazy" automatically.<br><strong>2.</strong> Check your theme or optimization plugin isn\'t disabling it.<br><strong>3.</strong> You can also use a lazy loading plugin.', 'technical-site-auditor' ),
		'missing_lazy_load' => __( '<strong>1.</strong> WordPress 5.5+ adds loading="lazy" automatically.<br><strong>2.</strong> Check your theme or optimization plugin isn\'t disabling it.<br><strong>3.</strong> You can also use a lazy loading plugin.', 'technical-site-auditor' ),
		'missing_srcset' => __( '<strong>1.</strong> WordPress generates srcset automatically for uploaded images.<br><strong>2.</strong> Try regenerating thumbnails using Regenerate Thumbnails plugin.<br><strong>3.</strong> Ensure your theme uses wp_get_attachment_image().', 'technical-site-auditor' ),

		// =================================================================
		// Links
		// =================================================================
		'broken_link' => __( '<strong>1.</strong> Edit the page containing the broken link.<br><strong>2.</strong> Find the link and update to the correct URL.<br><strong>3.</strong> Or remove the link if the target no longer exists.', 'technical-site-auditor' ),
		'broken_internal_link' => __( '<strong>1.</strong> Edit the page containing the broken link.<br><strong>2.</strong> Update the URL or remove the link.<br><strong>3.</strong> Consider setting up a redirect if the page moved.', 'technical-site-auditor' ),
		'link_via_redirect' => __( '<strong>1.</strong> Edit the page containing the link.<br><strong>2.</strong> Update the link to point directly to the final destination URL.<br><strong>3.</strong> Skip any intermediate redirects.', 'technical-site-auditor' ),
		'click_here_anchor' => __( '<strong>1.</strong> Edit the page and find the generic anchor text.<br><strong>2.</strong> Replace "click here" with descriptive text about the destination.<br><strong>3.</strong> Example: "View our pricing plans" instead of "click here".', 'technical-site-auditor' ),
		'empty_anchor' => __( '<strong>1.</strong> Edit the page and find the empty link.<br><strong>2.</strong> Add text content, aria-label, or title attribute.<br><strong>3.</strong> For image links, ensure the image has alt text.', 'technical-site-auditor' ),
		'orphan_page' => __( '<strong>1.</strong> Add internal links from related content to this page.<br><strong>2.</strong> Add the page to navigation menus if appropriate.<br><strong>3.</strong> Link from category/archive pages.', 'technical-site-auditor' ),
		'redirect_chain' => __( '<strong>1.</strong> Identify the redirect chain in your redirect plugin or .htaccess.<br><strong>2.</strong> Update to point directly to the final destination.<br><strong>3.</strong> Example: Change A→B→C to A→C.', 'technical-site-auditor' ),
		'redirect_loop' => __( '<strong>1.</strong> Check your redirect rules in your plugin or .htaccess.<br><strong>2.</strong> Find the circular reference and remove it.<br><strong>3.</strong> Ensure A doesn\'t redirect to B while B redirects to A.', 'technical-site-auditor' ),
		'redirect_to_404' => __( '<strong>1.</strong> Find the redirect in your redirect plugin.<br><strong>2.</strong> Update the destination to a valid, existing page.<br><strong>3.</strong> Or remove the redirect if the content is gone.', 'technical-site-auditor' ),
		'should_be_301' => __( '<strong>1.</strong> Find the redirect in your redirect plugin or .htaccess.<br><strong>2.</strong> Change from 302 (temporary) to 301 (permanent).<br><strong>3.</strong> 301 passes more link equity to the destination.', 'technical-site-auditor' ),
		'missing_noopener' => __( '<strong>1.</strong> Modern WordPress adds rel="noopener" automatically.<br><strong>2.</strong> For older content, edit the page and add rel="noopener" to external links with target="_blank".<br><strong>3.</strong> Or use a plugin to add it automatically.', 'technical-site-auditor' ),

		// =================================================================
		// External Links
		// =================================================================
		'external_link_404' => __( '<strong>1.</strong> Edit the page containing the broken external link.<br><strong>2.</strong> Check if the external site has a new URL.<br><strong>3.</strong> Update or remove the link as appropriate.', 'technical-site-auditor' ),
		'external_link_timeout' => __( '<strong>1.</strong> Check if the external site is still online.<br><strong>2.</strong> If temporarily down, monitor and check later.<br><strong>3.</strong> If permanently gone, remove or update the link.', 'technical-site-auditor' ),
		'external_no_noopener' => __( '<strong>1.</strong> Edit the page and find external links with target="_blank".<br><strong>2.</strong> Add rel="noopener" or rel="noopener noreferrer".<br><strong>3.</strong> Modern WordPress does this automatically for new links.', 'technical-site-auditor' ),
		'nofollow_internal' => __( '<strong>1.</strong> Edit the page and find the internal link with rel="nofollow".<br><strong>2.</strong> Remove the nofollow attribute.<br><strong>3.</strong> Only use nofollow for external/sponsored/user-generated links.', 'technical-site-auditor' ),

		// =================================================================
		// Schema
		// =================================================================
		'missing_organization_schema' => __( '<strong>1.</strong> In your SEO plugin, go to schema/structured data settings.<br><strong>2.</strong> Configure your Organization information (name, logo, contact).<br><strong>3.</strong> Or add Organization JSON-LD manually.', 'technical-site-auditor' ),
		'missing_breadcrumb_schema' => __( '<strong>1.</strong> Enable breadcrumbs in your SEO plugin (Yoast, Rank Math).<br><strong>2.</strong> Add breadcrumb code to your theme if needed.<br><strong>3.</strong> This enables breadcrumb-style navigation in search results.', 'technical-site-auditor' ),
		'schema_syntax_error' => __( '<strong>1.</strong> Test your page at <a href="https://search.google.com/test/rich-results" target="_blank">Google\'s Rich Results Test</a>.<br><strong>2.</strong> Fix any JSON syntax errors shown.<br><strong>3.</strong> Common issues: missing quotes, trailing commas, invalid characters.', 'technical-site-auditor' ),
		'schema_validation_error' => __( '<strong>1.</strong> Test your page at <a href="https://search.google.com/test/rich-results" target="_blank">Google\'s Rich Results Test</a>.<br><strong>2.</strong> Add any missing required properties.<br><strong>3.</strong> Each schema type has specific required fields.', 'technical-site-auditor' ),
		'missing_article_schema' => __( '<strong>1.</strong> Your SEO plugin should add Article schema to blog posts automatically.<br><strong>2.</strong> Check schema settings in your SEO plugin.<br><strong>3.</strong> Verify it\'s enabled for the post type.', 'technical-site-auditor' ),
		'missing_faq_schema' => __( '<strong>1.</strong> Use an FAQ block with schema support (Yoast FAQ blocks).<br><strong>2.</strong> Or add FAQPage JSON-LD manually.<br><strong>3.</strong> This enables FAQ dropdowns in search results.', 'technical-site-auditor' ),
		'missing_local_business' => __( '<strong>1.</strong> In your SEO plugin, configure LocalBusiness schema.<br><strong>2.</strong> Add your NAP (Name, Address, Phone) information.<br><strong>3.</strong> Include opening hours if applicable.', 'technical-site-auditor' ),
		'missing_schema' => __( '<strong>1.</strong> Install and configure an SEO plugin with schema support.<br><strong>2.</strong> Configure Organization, WebSite, and page-specific schemas.<br><strong>3.</strong> Test at Google\'s Rich Results Test.', 'technical-site-auditor' ),
		'invalid_schema' => __( '<strong>1.</strong> Test at <a href="https://search.google.com/test/rich-results" target="_blank">Google\'s Rich Results Test</a>.<br><strong>2.</strong> Fix all errors and warnings shown.<br><strong>3.</strong> Ensure all required properties are present.', 'technical-site-auditor' ),

		// =================================================================
		// Security
		// =================================================================
		'xmlrpc_enabled' => __( '<strong>1.</strong> Use a security plugin (Wordfence, Sucuri) to disable XML-RPC.<br><strong>2.</strong> Or add to .htaccess: <code>&lt;Files xmlrpc.php&gt; Require all denied &lt;/Files&gt;</code><br><strong>3.</strong> Note: Jetpack and some mobile apps require XML-RPC.', 'technical-site-auditor' ),
		'file_editing_enabled' => __( '<strong>1.</strong> Open wp-config.php in your site root.<br><strong>2.</strong> Add: <code>define(\'DISALLOW_FILE_EDIT\', true);</code><br><strong>3.</strong> This removes the theme/plugin editor from admin.', 'technical-site-auditor' ),
		'mixed_content' => __( '<strong>1.</strong> Update all URLs in content from http:// to https://.<br><strong>2.</strong> Use Better Search Replace plugin for database URLs.<br><strong>3.</strong> Update hardcoded URLs in theme files.', 'technical-site-auditor' ),
		'ssl_error' => __( '<strong>1.</strong> Install SSL certificate via your hosting provider (many offer free Let\'s Encrypt).<br><strong>2.</strong> Update WordPress URLs in Settings → General to use https://.<br><strong>3.</strong> Set up redirects from HTTP to HTTPS.', 'technical-site-auditor' ),
		'missing_ssl' => __( '<strong>1.</strong> Install SSL certificate via your hosting provider (many offer free Let\'s Encrypt).<br><strong>2.</strong> Update WordPress URLs in Settings → General to use https://.<br><strong>3.</strong> Set up redirects from HTTP to HTTPS.', 'technical-site-auditor' ),
		'wordpress_version_exposed' => __( '<strong>1.</strong> Use a security plugin to remove the generator meta tag.<br><strong>2.</strong> Or add to functions.php: <code>remove_action(\'wp_head\', \'wp_generator\');</code><br><strong>3.</strong> This hides your WordPress version.', 'technical-site-auditor' ),
		'php_version_exposed' => __( '<strong>1.</strong> In your hosting control panel, find PHP settings.<br><strong>2.</strong> Set expose_php = Off.<br><strong>3.</strong> Or ask your host to disable the X-Powered-By header.', 'technical-site-auditor' ),
		'rest_api_user_enum' => __( '<strong>1.</strong> Use a security plugin to restrict REST API access.<br><strong>2.</strong> Or add code to disable /wp/v2/users for unauthenticated users.<br><strong>3.</strong> This prevents username enumeration.', 'technical-site-auditor' ),
		'debug_log_public' => __( '<strong>1.</strong> Add to wp-content/.htaccess: <code>&lt;Files debug.log&gt; Require all denied &lt;/Files&gt;</code><br><strong>2.</strong> Or move debug.log outside the web root.<br><strong>3.</strong> Or disable WP_DEBUG_LOG in wp-config.php.', 'technical-site-auditor' ),
		'readme_exists' => __( '<strong>1.</strong> Delete readme.html from your WordPress root via FTP/SFTP.<br><strong>2.</strong> Note: It may return after WordPress updates.<br><strong>3.</strong> Or block access via .htaccess.', 'technical-site-auditor' ),
		'hsts_missing' => __( '<strong>1.</strong> Add to .htaccess: <code>Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains"</code><br><strong>2.</strong> Or configure in your hosting panel.<br><strong>3.</strong> Or use a security plugin.', 'technical-site-auditor' ),
		'security_headers_missing' => __( '<strong>1.</strong> Use a security plugin to add headers.<br><strong>2.</strong> Or add headers in .htaccess or nginx configuration.<br><strong>3.</strong> Key headers: X-Content-Type-Options, X-Frame-Options, Referrer-Policy.', 'technical-site-auditor' ),
		'missing_security_headers' => __( '<strong>1.</strong> Use a security plugin to add headers.<br><strong>2.</strong> Or add headers in .htaccess or nginx configuration.<br><strong>3.</strong> Key headers: X-Content-Type-Options, X-Frame-Options, Referrer-Policy.', 'technical-site-auditor' ),
		'missing_x_content_type' => __( '<strong>1.</strong> Add to .htaccess: <code>Header always set X-Content-Type-Options "nosniff"</code><br><strong>2.</strong> Or configure in hosting panel/nginx.<br><strong>3.</strong> This prevents MIME sniffing attacks.', 'technical-site-auditor' ),
		'missing_x_frame_options' => __( '<strong>1.</strong> Add to .htaccess: <code>Header always set X-Frame-Options "SAMEORIGIN"</code><br><strong>2.</strong> Or configure in hosting panel/nginx.<br><strong>3.</strong> This prevents clickjacking attacks.', 'technical-site-auditor' ),
		'missing_referrer_policy' => __( '<strong>1.</strong> Add to .htaccess: <code>Header always set Referrer-Policy "strict-origin-when-cross-origin"</code><br><strong>2.</strong> Or configure in hosting panel/nginx.<br><strong>3.</strong> This controls how much referrer info is sent.', 'technical-site-auditor' ),
		'missing_permissions_policy' => __( '<strong>1.</strong> Add Permissions-Policy header in .htaccess or nginx.<br><strong>2.</strong> Restrict features you don\'t use: camera, microphone, geolocation.<br><strong>3.</strong> Example: <code>Permissions-Policy: camera=(), microphone=()</code>', 'technical-site-auditor' ),

		// =================================================================
		// System Health
		// =================================================================
		'core_files_modified' => __( '<strong>1.</strong> Compare the modified files with originals from wordpress.org.<br><strong>2.</strong> If hacked: restore from backup, change all passwords, scan for malware.<br><strong>3.</strong> If intentional changes: move customizations to a plugin or child theme to survive updates.', 'technical-site-auditor' ),
		'loopback_failed' => __( '<strong>1.</strong> Check if your site can access itself (often blocked by firewalls or SSL issues).<br><strong>2.</strong> Try whitelisting your server IP in security plugins.<br><strong>3.</strong> Contact your host if the issue persists - they may need to adjust firewall rules.', 'technical-site-auditor' ),
		'rest_api_disabled' => __( '<strong>1.</strong> Check security plugins that might be blocking the REST API.<br><strong>2.</strong> Review .htaccess for rules blocking /wp-json/.<br><strong>3.</strong> The REST API is required by Gutenberg editor and many plugins.', 'technical-site-auditor' ),
		'cron_overdue' => __( '<strong>1.</strong> If DISABLE_WP_CRON is set, ensure your server cron job is running correctly.<br><strong>2.</strong> Visit wp-cron.php manually to trigger overdue tasks.<br><strong>3.</strong> Check for plugins blocking or interfering with cron.', 'technical-site-auditor' ),
		'no_default_theme' => __( '<strong>1.</strong> Go to <em>Appearance → Themes</em>.<br><strong>2.</strong> Click "Add New" and search for "Twenty Twenty-Five".<br><strong>3.</strong> Install a default theme to use for troubleshooting when needed.', 'technical-site-auditor' ),
		'email_not_working' => __( '<strong>1.</strong> Install an SMTP plugin like WP Mail SMTP.<br><strong>2.</strong> Configure SMTP settings using your email provider\'s credentials.<br><strong>3.</strong> Test by sending a test email from the plugin settings.', 'technical-site-auditor' ),
		'no_smtp_configured' => __( '<strong>1.</strong> Install WP Mail SMTP or similar SMTP plugin.<br><strong>2.</strong> Configure with your email service (Gmail, SendGrid, Mailgun, etc.).<br><strong>3.</strong> SMTP is more reliable than PHP mail() function.', 'technical-site-auditor' ),
		'php_modules_missing' => __( '<strong>1.</strong> Contact your hosting provider to install missing PHP modules.<br><strong>2.</strong> Some modules may need to be enabled in php.ini.<br><strong>3.</strong> Consider upgrading to a host with better PHP support if needed.', 'technical-site-auditor' ),
		'wporg_not_reachable' => __( '<strong>1.</strong> Check if api.wordpress.org is blocked by your firewall.<br><strong>2.</strong> Verify your server can make outbound HTTPS connections.<br><strong>3.</strong> Contact your host if wordpress.org connections are blocked.', 'technical-site-auditor' ),

		// =================================================================
		// Database
		// =================================================================
		'high_autoload' => __( '<strong>1.</strong> Install WP-Optimize or similar database plugin.<br><strong>2.</strong> Review autoloaded options and disable autoload for large ones.<br><strong>3.</strong> Remove leftover data from deactivated plugins.', 'technical-site-auditor' ),
		'large_autoload' => __( '<strong>1.</strong> Install WP-Optimize or similar database plugin.<br><strong>2.</strong> Review autoloaded options and disable autoload for large ones.<br><strong>3.</strong> Remove leftover data from deactivated plugins.', 'technical-site-auditor' ),
		'excessive_revisions' => __( '<strong>1.</strong> Delete old revisions with WP-Optimize or WP-Sweep.<br><strong>2.</strong> Limit future revisions by adding to wp-config.php:<br><code>define(\'WP_POST_REVISIONS\', 5);</code>', 'technical-site-auditor' ),
		'expired_transients' => __( '<strong>1.</strong> Use WP-Optimize to clean expired transients.<br><strong>2.</strong> Or run WP-CLI: <code>wp transient delete --expired</code><br><strong>3.</strong> Most hosts clean these automatically, but not all.', 'technical-site-auditor' ),
		'myisam_tables' => __( '<strong>1.</strong> Back up your database first!<br><strong>2.</strong> In phpMyAdmin, select the table and choose "Change table storage engine to InnoDB".<br><strong>3.</strong> Or use a database plugin to convert automatically.', 'technical-site-auditor' ),
		'orphaned_postmeta' => __( '<strong>1.</strong> Use WP-Optimize or Advanced Database Cleaner.<br><strong>2.</strong> Run orphaned postmeta cleanup.<br><strong>3.</strong> This removes metadata for deleted posts.', 'technical-site-auditor' ),
		'orphaned_usermeta' => __( '<strong>1.</strong> Use WP-Optimize or Advanced Database Cleaner.<br><strong>2.</strong> Run orphaned usermeta cleanup.<br><strong>3.</strong> This removes metadata for deleted users.', 'technical-site-auditor' ),
		'excessive_spam' => __( '<strong>1.</strong> Go to <em>Comments → Spam</em>.<br><strong>2.</strong> Click "Empty Spam" to delete all spam comments.<br><strong>3.</strong> Install Akismet for automatic spam filtering.', 'technical-site-auditor' ),
		'excessive_trash' => __( '<strong>1.</strong> Go to <em>Posts → Trash</em> (or Pages → Trash).<br><strong>2.</strong> Click "Empty Trash" to permanently delete.<br><strong>3.</strong> WordPress auto-deletes trash after 30 days.', 'technical-site-auditor' ),
		'fragmented_tables' => __( '<strong>1.</strong> Use WP-Optimize or phpMyAdmin.<br><strong>2.</strong> Select tables and choose "Optimize table".<br><strong>3.</strong> This reclaims wasted space and improves performance.', 'technical-site-auditor' ),

		// =================================================================
		// Performance
		// =================================================================
		'render_blocking_css' => __( '<strong>1.</strong> Use an optimization plugin (WP Rocket, Autoptimize, Perfmatters).<br><strong>2.</strong> Enable "Defer non-critical CSS" or similar option.<br><strong>3.</strong> Consider inlining critical CSS above the fold.', 'technical-site-auditor' ),
		'render_blocking_js' => __( '<strong>1.</strong> Use an optimization plugin (WP Rocket, Autoptimize).<br><strong>2.</strong> Enable "Defer JavaScript" or "Load JS deferred".<br><strong>3.</strong> Test thoroughly after making changes.', 'technical-site-auditor' ),
		'too_many_css_files' => __( '<strong>1.</strong> Use an optimization plugin to combine CSS files.<br><strong>2.</strong> Remove unused CSS with PurgeCSS or similar.<br><strong>3.</strong> Consider using fewer plugins or a lighter theme.', 'technical-site-auditor' ),
		'too_many_js_files' => __( '<strong>1.</strong> Use an optimization plugin to combine JS files.<br><strong>2.</strong> Remove unused JavaScript.<br><strong>3.</strong> Consider disabling scripts on pages that don\'t need them.', 'technical-site-auditor' ),
		'large_inline_css' => __( '<strong>1.</strong> Move large inline styles to external CSS files.<br><strong>2.</strong> Keep only critical above-the-fold CSS inline.<br><strong>3.</strong> Check page builder settings for inline CSS options.', 'technical-site-auditor' ),
		'font_display_missing' => __( '<strong>1.</strong> For Google Fonts, add &display=swap to the URL.<br><strong>2.</strong> For custom fonts, add font-display: swap to @font-face rules.<br><strong>3.</strong> Use an optimization plugin that handles this automatically.', 'technical-site-auditor' ),
		'no_preconnect' => __( '<strong>1.</strong> Add in your theme\'s header: <code>&lt;link rel="preconnect" href="https://fonts.googleapis.com" crossorigin&gt;</code><br><strong>2.</strong> Use Perfmatters or similar plugin to manage preconnects.<br><strong>3.</strong> Add preconnect for any external domains loading resources.', 'technical-site-auditor' ),
		'missing_preconnect' => __( '<strong>1.</strong> Add in your theme\'s header: <code>&lt;link rel="preconnect" href="https://fonts.googleapis.com" crossorigin&gt;</code><br><strong>2.</strong> Use Perfmatters or similar plugin to manage preconnects.<br><strong>3.</strong> Add preconnect for any external domains loading resources.', 'technical-site-auditor' ),
		'too_many_plugins' => __( '<strong>1.</strong> Review your plugins at <em>Plugins → Installed Plugins</em>.<br><strong>2.</strong> Deactivate and delete plugins you don\'t need.<br><strong>3.</strong> Consolidate functionality where possible (e.g., one SEO plugin instead of multiple).', 'technical-site-auditor' ),
		'inactive_plugins' => __( '<strong>1.</strong> Go to <em>Plugins → Inactive</em>.<br><strong>2.</strong> Delete any plugins you\'re not using.<br><strong>3.</strong> Inactive plugins can still be security risks.', 'technical-site-auditor' ),
		'heartbeat_default' => __( '<strong>1.</strong> Install Heartbeat Control plugin.<br><strong>2.</strong> Reduce heartbeat frequency or disable on frontend.<br><strong>3.</strong> Or add code to functions.php to modify interval.', 'technical-site-auditor' ),
		'jquery_migrate_loaded' => __( '<strong>1.</strong> Test your site without jQuery Migrate.<br><strong>2.</strong> If no issues, use a plugin like "Remove jQuery Migrate".<br><strong>3.</strong> Keep it if old plugins/themes require it.', 'technical-site-auditor' ),
		'no_object_cache' => __( '<strong>1.</strong> Contact your host about Redis or Memcached availability.<br><strong>2.</strong> Install Redis Object Cache or similar plugin.<br><strong>3.</strong> This caches database queries in memory for faster access.', 'technical-site-auditor' ),
		'wp_cron_on_request' => __( '<strong>1.</strong> Add to wp-config.php: <code>define(\'DISABLE_WP_CRON\', true);</code><br><strong>2.</strong> Set up a real server cron job to run wp-cron.php.<br><strong>3.</strong> Your host may have a cron job manager in the control panel.', 'technical-site-auditor' ),
		'duplicate_functionality' => __( '<strong>1.</strong> Review the duplicate plugins listed.<br><strong>2.</strong> Choose one to keep and deactivate the others.<br><strong>3.</strong> Example: Keep only one SEO plugin, one caching plugin, etc.', 'technical-site-auditor' ),

		// =================================================================
		// Server
		// =================================================================
		'php_version_eol' => __( '<strong>1.</strong> Log into your hosting control panel.<br><strong>2.</strong> Find PHP version settings (usually under "Software" or "PHP").<br><strong>3.</strong> Select PHP 8.1 or 8.2. Test on staging first!', 'technical-site-auditor' ),
		'php_version_old' => __( '<strong>1.</strong> Log into your hosting control panel.<br><strong>2.</strong> Find PHP version settings.<br><strong>3.</strong> Upgrade to PHP 8.2 or later for better performance. Test on staging first.', 'technical-site-auditor' ),
		'php_version_outdated' => __( '<strong>1.</strong> Log into your hosting control panel.<br><strong>2.</strong> Find PHP version settings.<br><strong>3.</strong> Upgrade to PHP 8.2 or later. Test on staging first.', 'technical-site-auditor' ),
		'memory_limit_low' => __( '<strong>1.</strong> Add to wp-config.php: <code>define(\'WP_MEMORY_LIMIT\', \'256M\');</code><br><strong>2.</strong> Or increase memory_limit in php.ini via hosting panel.<br><strong>3.</strong> Contact your host if you cannot increase it.', 'technical-site-auditor' ),
		'max_execution_low' => __( '<strong>1.</strong> In your hosting control panel, find PHP settings.<br><strong>2.</strong> Increase max_execution_time to 60-300 seconds.<br><strong>3.</strong> Or add to .htaccess: <code>php_value max_execution_time 300</code>', 'technical-site-auditor' ),
		'opcache_disabled' => __( '<strong>1.</strong> In your hosting control panel, find PHP settings.<br><strong>2.</strong> Look for OPcache and enable it.<br><strong>3.</strong> Or contact your host to enable OPcache on your account.', 'technical-site-auditor' ),
		'gzip_disabled' => __( '<strong>1.</strong> Check your hosting control panel for compression settings.<br><strong>2.</strong> Or add GZIP rules to .htaccess (Apache).<br><strong>3.</strong> Most managed hosts enable this by default.', 'technical-site-auditor' ),
		'missing_gzip' => __( '<strong>1.</strong> Check your hosting control panel for compression settings.<br><strong>2.</strong> Or add GZIP rules to .htaccess (Apache).<br><strong>3.</strong> Most managed hosts enable this by default.', 'technical-site-auditor' ),
		'http2_disabled' => __( '<strong>1.</strong> Contact your hosting provider about HTTP/2 support.<br><strong>2.</strong> HTTP/2 requires HTTPS, so ensure SSL is configured.<br><strong>3.</strong> Most modern hosts support HTTP/2 by default.', 'technical-site-auditor' ),
		'ssl_expiring' => __( '<strong>1.</strong> Contact your hosting provider to renew SSL certificate.<br><strong>2.</strong> If using Let\'s Encrypt, check auto-renewal settings.<br><strong>3.</strong> Set a reminder to check before expiry.', 'technical-site-auditor' ),
		'wordpress_outdated' => __( '<strong>1.</strong> Back up your site first!<br><strong>2.</strong> Go to <em>Dashboard → Updates</em>.<br><strong>3.</strong> Click "Update Now" to update WordPress.', 'technical-site-auditor' ),

		// =================================================================
		// URL Structure
		// =================================================================
		'url_too_long' => __( '<strong>1.</strong> Edit the page and click "Edit" next to the permalink.<br><strong>2.</strong> Shorten the slug to key words only.<br><strong>3.</strong> Set up a redirect from the old URL.', 'technical-site-auditor' ),
		'url_has_uppercase' => __( '<strong>1.</strong> Edit the page and change the permalink to lowercase.<br><strong>2.</strong> Set up a 301 redirect from the old uppercase URL.<br><strong>3.</strong> Use a redirect plugin if needed.', 'technical-site-auditor' ),
		'url_has_special_chars' => __( '<strong>1.</strong> Edit the page and change the permalink.<br><strong>2.</strong> Use only lowercase letters, numbers, and hyphens.<br><strong>3.</strong> Set up a redirect from the old URL.', 'technical-site-auditor' ),
		'url_too_deep' => __( '<strong>1.</strong> Consider restructuring your URL hierarchy.<br><strong>2.</strong> Move the page closer to the root level.<br><strong>3.</strong> Important pages should be accessible in 3 clicks from homepage.', 'technical-site-auditor' ),
		'inconsistent_trailing_slash' => __( '<strong>1.</strong> Check your permalink settings at <em>Settings → Permalinks</em>.<br><strong>2.</strong> WordPress defaults to trailing slashes - keep this consistent.<br><strong>3.</strong> Use a redirect to normalize URLs.', 'technical-site-auditor' ),

		// =================================================================
		// Accessibility
		// =================================================================
		'html_no_lang' => __( '<strong>1.</strong> Go to <em>Settings → General</em> and set your Site Language.<br><strong>2.</strong> WordPress should add the HTML lang attribute automatically.<br><strong>3.</strong> If using a custom theme, add lang attribute to &lt;html&gt; tag.', 'technical-site-auditor' ),
		'missing_form_labels' => __( '<strong>1.</strong> Edit the page or template containing the form.<br><strong>2.</strong> Add &lt;label for="input-id"&gt; for each input field.<br><strong>3.</strong> Or add aria-label attribute to inputs for accessible names.', 'technical-site-auditor' ),
		'empty_button' => __( '<strong>1.</strong> Find buttons with icons only (no text).<br><strong>2.</strong> Add aria-label="Description" to describe the button action.<br><strong>3.</strong> Or add visually-hidden text inside the button.', 'technical-site-auditor' ),
		'image_link_no_alt' => __( '<strong>1.</strong> Find links that contain only images.<br><strong>2.</strong> Add alt text to the image describing the link destination.<br><strong>3.</strong> Or add aria-label to the link element.', 'technical-site-auditor' ),
		'missing_skip_link' => __( '<strong>1.</strong> Add a skip link as the first focusable element: <code>&lt;a href="#content"&gt;Skip to content&lt;/a&gt;</code><br><strong>2.</strong> Add id="content" to your main content area.<br><strong>3.</strong> Most modern WordPress themes include this by default.', 'technical-site-auditor' ),
		'tabindex_positive' => __( '<strong>1.</strong> Find elements with positive tabindex values.<br><strong>2.</strong> Remove tabindex or set to 0 (natural order) or -1 (programmatic focus only).<br><strong>3.</strong> Let the natural DOM order determine tab order.', 'technical-site-auditor' ),
	);

	// Return guidance if exists, otherwise return a generic message based on fix type.
	if ( isset( $guidance[ $issue_type ] ) ) {
		return $guidance[ $issue_type ];
	}

	// Generic guidance based on fix type.
	switch ( $fix_type ) {
		case 'guided':
			return __( '<strong>1.</strong> Review the issue details above.<br><strong>2.</strong> Follow the recommendations in the description.<br><strong>3.</strong> Rescan after making changes to verify the fix.', 'technical-site-auditor' );
		case 'dev':
			return __( '<strong>1.</strong> This requires code changes in your theme or plugin files.<br><strong>2.</strong> Consult a developer if you\'re not comfortable editing code.<br><strong>3.</strong> Make changes in a child theme to preserve them after updates.', 'technical-site-auditor' );
		case 'server':
			return __( '<strong>1.</strong> Log into your hosting control panel.<br><strong>2.</strong> Look for the relevant setting or contact your host.<br><strong>3.</strong> Some hosts may need to make changes for you.', 'technical-site-auditor' );
		default:
			return '';
	}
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
