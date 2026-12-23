<?php
/**
 * Issue presentation helpers.
 *
 * Detail formatting and fix guidance for the Issues screen. They live in
 * their own file so that a frontend request, which never renders an issue,
 * does not have to parse them.
 *
 * - wtsa_format_issue_details(): per-type headline where one adds value,
 *   otherwise a generic renderer; the shared details['items'] list and the
 *   collapse summary (details['pages'] / details['sample_urls']) are
 *   appended for every type.
 * - wtsa_get_fix_guidance(): the owning checker definition's how_to_fix,
 *   which is the single manual instruction for an issue type.
 *
 * Loaded from WTSA_Core on the full-load path only (admin, AJAX, cron, WP-CLI).
 *
 * @package WTSA
 * @since 3.2.0
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Format issue details for display.
 *
 * Takes the raw details array from a checker and formats it into
 * human-readable HTML (safe for wp_kses_post()).
 *
 * @param string $issue_type Issue type identifier.
 * @param array  $details    Raw details from checker.
 * @return string Formatted HTML, or '' when there is nothing to show.
 */
function wtsa_format_issue_details( $issue_type, $details ) {
	if ( empty( $details ) || ! is_array( $details ) ) {
		return '';
	}

	$specific = wtsa_format_issue_details_by_type( $issue_type, $details );
	$body     = '' !== $specific ? $specific : wtsa_format_generic_details( $details );
	$parts    = array( $body );

	// Types whose own case already lists the same entries skip the items list.
	$own_list = array( 'external_link_parked' );
	if ( '' === $specific || ! in_array( $issue_type, $own_list, true ) ) {
		$parts[] = wtsa_format_detail_items( $issue_type, $details );
	}

	$parts[] = wtsa_format_detail_pages( $details );

	if ( ! empty( $details['note'] ) && is_string( $details['note'] ) && false === strpos( $body, esc_html( $details['note'] ) ) ) {
		$parts[] = '<small>' . esc_html( $details['note'] ) . '</small>';
	}

	$output = '';
	foreach ( $parts as $part ) {
		if ( '' !== $part ) {
			$output .= '<div class="tsa-detail-part">' . $part . '</div>';
		}
	}

	return $output;
}

/**
 * Detail keys that are bookkeeping, never shown as "Label: value".
 *
 * @return array Key names.
 */
function wtsa_get_internal_detail_keys() {
	return array(
		'fix_type',
		'severity',
		'dedupe_key',
		'fingerprint',
		'problem_set',
		'fix_active',
		'fix_action',
		'fixer_action',
		'collapsed',
		'site_wide',
		'url',
		'page_url',
		'final_url',
		'post_id',
		'items',
		'pages',
		'sample_urls',
		'note',
		'confirm',
		'rule_id',
		'suggested_slug',
		'cause',
	);
}

/**
 * Human labels for detail keys rendered by the generic renderer.
 *
 * @param string $key Detail key.
 * @return string Label.
 */
function wtsa_get_detail_label( $key ) {
	static $labels = null;

	if ( null === $labels ) {
		$labels = array(
			'count'                 => __( 'Found', 'technical-site-auditor' ),
			'total'                 => __( 'Total', 'technical-site-auditor' ),
			'max'                   => __( 'Limit', 'technical-site-auditor' ),
			'maximum'               => __( 'Maximum', 'technical-site-auditor' ),
			'minimum'               => __( 'Minimum', 'technical-site-auditor' ),
			'threshold'             => __( 'Threshold', 'technical-site-auditor' ),
			'current'               => __( 'Current value', 'technical-site-auditor' ),
			'recommended'           => __( 'Recommended', 'technical-site-auditor' ),
			'version'               => __( 'Version', 'technical-site-auditor' ),
			'branch'                => __( 'Branch', 'technical-site-auditor' ),
			'latest'                => __( 'Latest version', 'technical-site-auditor' ),
			'source'                => __( 'Source', 'technical-site-auditor' ),
			'sources'               => __( 'Sources', 'technical-site-auditor' ),
			'destination'           => __( 'Destination', 'technical-site-auditor' ),
			'final'                 => __( 'Final URL', 'technical-site-auditor' ),
			'origin'                => __( 'Rule source', 'technical-site-auditor' ),
			'status'                => __( 'HTTP status', 'technical-site-auditor' ),
			'final_status'          => __( 'Final HTTP status', 'technical-site-auditor' ),
			'location'              => __( 'Found in', 'technical-site-auditor' ),
			'header'                => __( 'Header', 'technical-site-auditor' ),
			'headers'               => __( 'Headers', 'technical-site-auditor' ),
			'reason'                => __( 'Reason', 'technical-site-auditor' ),
			'reasons'               => __( 'Reasons', 'technical-site-auditor' ),
			'problem'               => __( 'Problem', 'technical-site-auditor' ),
			'findings'              => __( 'Findings', 'technical-site-auditor' ),
			'missing'               => __( 'Missing', 'technical-site-auditor' ),
			'hosts'                 => __( 'Hosts', 'technical-site-auditor' ),
			'families'              => __( 'Font families', 'technical-site-auditor' ),
			'tables'                => __( 'Tables', 'technical-site-auditor' ),
			'utf8_tables'           => __( 'utf8 / utf8mb3 tables', 'technical-site-auditor' ),
			'other_charset'         => __( 'Tables in other character sets', 'technical-site-auditor' ),
			'cause_label'           => __( 'Cause', 'technical-site-auditor' ),
			'sitemap'               => __( 'Sitemap', 'technical-site-auditor' ),
			'size_kb'               => __( 'Size (KB)', 'technical-site-auditor' ),
			'size_mb'               => __( 'Size (MB)', 'technical-site-auditor' ),
			'expires'               => __( 'Expires', 'technical-site-auditor' ),
			'days_remaining'        => __( 'Days remaining', 'technical-site-auditor' ),
			'error'                 => __( 'Error', 'technical-site-auditor' ),
			'errors'                => __( 'Errors', 'technical-site-auditor' ),
			'lang'                  => __( 'Language', 'technical-site-auditor' ),
			'type'                  => __( 'Type', 'technical-site-auditor' ),
			'taxonomy'              => __( 'Taxonomy', 'technical-site-auditor' ),
			'term'                  => __( 'Term', 'technical-site-auditor' ),
			'label'                 => __( 'Label', 'technical-site-auditor' ),
			'plugin'                => __( 'Plugin', 'technical-site-auditor' ),
			'theme'                 => __( 'Theme', 'technical-site-auditor' ),
			'overdue_events'        => __( 'Overdue events', 'technical-site-auditor' ),
			'overdue_by'            => __( 'Overdue by', 'technical-site-auditor' ),
			'security_support_ends' => __( 'Security support ends', 'technical-site-auditor' ),
			'suggested'             => __( 'Suggested', 'technical-site-auditor' ),
			'post_type'             => __( 'Post type', 'technical-site-auditor' ),
			'post_count'            => __( 'Published posts', 'technical-site-auditor' ),
			'link_text_share'       => __( 'Share of text that is links', 'technical-site-auditor' ),
			'heading'               => __( 'Heading', 'technical-site-auditor' ),
			'canonical'             => __( 'Canonical', 'technical-site-auditor' ),
			'robots'                => __( 'Robots directive', 'technical-site-auditor' ),
			'sampled'               => __( 'URLs sampled', 'technical-site-auditor' ),
			'total_entries'         => __( 'Entries in sitemap', 'technical-site-auditor' ),
			'pages_checked'         => __( 'Pages checked', 'technical-site-auditor' ),
			'installed_version'     => __( 'Installed version', 'technical-site-auditor' ),
			'plugin_state'          => __( 'Plugin state', 'technical-site-auditor' ),
			'fixed_in'              => __( 'Fixed in', 'technical-site-auditor' ),
			'highest_cvss'          => __( 'Highest CVSS score', 'technical-site-auditor' ),
			'directory_status'      => __( 'Directory status', 'technical-site-auditor' ),
		);
	}

	if ( isset( $labels[ $key ] ) ) {
		return $labels[ $key ];
	}

	// Unknown key: make it readable rather than hiding the value.
	return ucfirst( str_replace( '_', ' ', (string) $key ) );
}

/**
 * Turn one detail value into display text (not escaped).
 *
 * @param string $key   Detail key.
 * @param mixed  $value Scalar value.
 * @return string Text.
 */
function wtsa_format_detail_scalar( $key, $value ) {
	if ( is_bool( $value ) ) {
		return $value ? __( 'Yes', 'technical-site-auditor' ) : __( 'No', 'technical-site-auditor' );
	}

	if ( is_int( $value ) || is_float( $value ) ) {
		return number_format_i18n( $value, is_float( $value ) && floor( $value ) !== $value ? 2 : 0 );
	}

	if ( 'location' === $key ) {
		$locations = array(
			'content'  => __( 'Page content', 'technical-site-auditor' ),
			'template' => __( 'Site template (header, footer, menus or widgets)', 'technical-site-auditor' ),
		);
		if ( isset( $locations[ $value ] ) ) {
			return $locations[ $value ];
		}
	}

	return (string) $value;
}

/**
 * Generic renderer for details without a dedicated per-type case.
 *
 * Scalars render as "Label: value"; lists render as a short comma list of the
 * first 5 entries. Bookkeeping keys, ID lists and the legacy list keys that
 * mirror details['items'] are skipped (the items list is rendered separately).
 *
 * @param array $details Raw details.
 * @return string HTML.
 */
function wtsa_format_generic_details( $details ) {
	$skip  = wtsa_get_internal_detail_keys();
	$items = ! empty( $details['items'] ) && is_array( $details['items'] );

	if ( $items ) {
		// Legacy list keys that carry the same entries as details['items'].
		$skip = array_merge(
			$skip,
			array( 'count', 'links', 'anchors', 'emails', 'images', 'iframes', 'scripts', 'stylesheets', 'urls', 'products', 'skus', 'titles', 'keys', 'webhooks', 'disabled_webhooks', 'categories', 'detected', 'exposed_fields', 'plugins', 'families', 'sources', 'inputs', 'elements' )
		);
	}

	$lines = array();

	foreach ( $details as $key => $value ) {
		if ( ! is_string( $key ) || in_array( $key, $skip, true ) || preg_match( '/(^|_)ids?$/', $key ) ) {
			continue;
		}

		if ( null === $value || '' === $value || array() === $value ) {
			continue;
		}

		$label = wtsa_get_detail_label( $key );

		if ( is_scalar( $value ) ) {
			$text = wtsa_format_detail_scalar( $key, $value );

			if ( preg_match( '#^(https?:)?//#i', $text ) || preg_match( '/^[\w.\-]+\.(php|txt|xml|css|js)$/i', $text ) ) {
				$lines[] = sprintf( '%s: <code>%s</code>', esc_html( $label ), esc_html( $text ) );
			} elseif ( mb_strlen( $text ) > 120 ) {
				$lines[] = sprintf( '%s: %s', esc_html( $label ), esc_html( $text ) );
			} else {
				$lines[] = sprintf( '%s: <strong>%s</strong>', esc_html( $label ), esc_html( $text ) );
			}
			continue;
		}

		if ( ! is_array( $value ) ) {
			continue;
		}

		$entries = array();
		foreach ( $value as $sub_key => $entry ) {
			if ( is_scalar( $entry ) ) {
				$entries[] = is_string( $sub_key ) ? $sub_key . ': ' . wtsa_format_detail_scalar( $sub_key, $entry ) : wtsa_format_detail_scalar( $key, $entry );
			} elseif ( is_array( $entry ) ) {
				foreach ( array( 'label', 'name', 'title', 'url', 'href', 'src', 'file', 'option_name', 'table' ) as $field ) {
					if ( isset( $entry[ $field ] ) && is_scalar( $entry[ $field ] ) && '' !== (string) $entry[ $field ] ) {
						$entries[] = (string) $entry[ $field ];
						break;
					}
				}
			}
		}

		if ( empty( $entries ) ) {
			continue;
		}

		$total = count( $entries );
		$shown = array_map( 'esc_html', array_slice( $entries, 0, 5 ) );
		$text  = implode( ', ', $shown );

		if ( $total > 5 ) {
			/* translators: %d: number of further entries not shown */
			$text .= ' ' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $total - 5 );
		}

		$lines[] = sprintf( '%s: %s', esc_html( $label ), $text );
	}

	return implode( '<br>', array_slice( $lines, 0, 10 ) );
}

/**
 * Render the shared details['items'] list (first 5, with links).
 *
 * Items follow the checker convention: array( 'label' => string, 'url' => string ),
 * with details['count'] holding the true total.
 *
 * @param string $issue_type Issue type identifier.
 * @param array  $details    Raw details.
 * @return string HTML.
 */
function wtsa_format_detail_items( $issue_type, $details ) {
	if ( empty( $details['items'] ) || ! is_array( $details['items'] ) ) {
		return '';
	}

	$items = array_values( $details['items'] );
	$total = isset( $details['count'] ) && is_numeric( $details['count'] ) ? max( (int) $details['count'], count( $items ) ) : count( $items );

	$list = '';
	foreach ( array_slice( $items, 0, 5 ) as $item ) {
		if ( is_scalar( $item ) ) {
			$label = (string) $item;
			$url   = '';
		} elseif ( is_array( $item ) ) {
			$label = isset( $item['label'] ) && is_scalar( $item['label'] ) ? (string) $item['label'] : '';
			$url   = isset( $item['url'] ) && is_string( $item['url'] ) ? $item['url'] : '';
			if ( '' === $label ) {
				$label = $url;
			}
		} else {
			continue;
		}

		if ( '' === $label ) {
			continue;
		}

		if ( mb_strlen( $label ) > 120 ) {
			$label = mb_substr( $label, 0, 117 ) . '...';
		}

		if ( '' !== $url && preg_match( '#^https?://#i', $url ) ) {
			$list .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a></li>';
		} else {
			$list .= '<li><code>' . esc_html( $label ) . '</code></li>';
		}
	}

	if ( '' === $list ) {
		return '';
	}

	if ( $total > 5 ) {
		/* translators: %d: number of further entries not shown */
		$list .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $total - 5 ) . '</li>';
	}

	$heading = wtsa_get_detail_items_heading( $issue_type, $total );

	return ( '' !== $heading ? esc_html( $heading ) : '' ) . '<ul class="tsa-detail-items">' . $list . '</ul>';
}

/**
 * Optional heading above the items list for list-shaped issue types.
 *
 * @param string $issue_type Issue type identifier.
 * @param int    $count      Total number of entries.
 * @return string Heading text (not escaped), or ''.
 */
function wtsa_get_detail_items_heading( $issue_type, $count ) {
	$count = (int) $count;

	switch ( $issue_type ) {
		case 'inactive_plugins':
			/* translators: %d: number of plugins */
			return sprintf( _n( '%d inactive plugin:', '%d inactive plugins:', $count, 'technical-site-auditor' ), $count );
		case 'duplicate_functionality':
			/* translators: %d: number of plugin categories */
			return sprintf( _n( '%d kind of plugin is installed more than once:', '%d kinds of plugin are installed more than once:', $count, 'technical-site-auditor' ), $count );
		case 'missing_alt':
			/* translators: %d: number of images */
			return sprintf( _n( '%d image missing alt text:', '%d images missing alt text:', $count, 'technical-site-auditor' ), $count );
		case 'missing_dimensions':
			/* translators: %d: number of images */
			return sprintf( _n( '%d image missing width/height:', '%d images missing width/height:', $count, 'technical-site-auditor' ), $count );
		case 'missing_lazy_loading':
			/* translators: %d: number of images */
			return sprintf( _n( '%d image missing lazy loading:', '%d images missing lazy loading:', $count, 'technical-site-auditor' ), $count );
		case 'missing_srcset':
			/* translators: %d: number of images */
			return sprintf( _n( '%d image missing srcset:', '%d images missing srcset:', $count, 'technical-site-auditor' ), $count );
		case 'render_blocking_js':
			/* translators: %d: number of scripts */
			return sprintf( _n( '%d render-blocking script:', '%d render-blocking scripts:', $count, 'technical-site-auditor' ), $count );
		case 'render_blocking_css':
			/* translators: %d: number of stylesheets */
			return sprintf( _n( '%d render-blocking stylesheet:', '%d render-blocking stylesheets:', $count, 'technical-site-auditor' ), $count );
		case 'click_here_anchor':
			/* translators: %d: number of links */
			return sprintf( _n( '%d link with generic anchor text:', '%d links with generic anchor text:', $count, 'technical-site-auditor' ), $count );
		case 'empty_anchor':
			/* translators: %d: number of links */
			return sprintf( _n( '%d link without an accessible name:', '%d links without an accessible name:', $count, 'technical-site-auditor' ), $count );
		case 'broken_internal_link':
			/* translators: %d: number of links */
			return sprintf( _n( '%d broken link:', '%d broken links:', $count, 'technical-site-auditor' ), $count );
		case 'four_oh_four_hits':
			/* translators: %d: number of addresses */
			return sprintf( _n( '%d address answered 404 to visitors:', '%d addresses answered 404 to visitors:', $count, 'technical-site-auditor' ), $count );
		case 'link_via_redirect':
			/* translators: %d: number of links */
			return sprintf( _n( '%d link via redirect:', '%d links via redirect:', $count, 'technical-site-auditor' ), $count );
		case 'email_missing_mailto':
			/* translators: %d: number of links */
			return sprintf( _n( '%d email link without mailto:', '%d email links without mailto:', $count, 'technical-site-auditor' ), $count );
		case 'image_link_no_alt':
			/* translators: %d: number of links */
			return sprintf( _n( '%d image link missing alt text:', '%d image links missing alt text:', $count, 'technical-site-auditor' ), $count );
		case 'external_link_404':
			/* translators: %d: number of links */
			return sprintf( _n( '%d broken external link:', '%d broken external links:', $count, 'technical-site-auditor' ), $count );
		case 'external_link_timeout':
			/* translators: %d: number of links */
			return sprintf( _n( '%d external link timed out:', '%d external links timed out:', $count, 'technical-site-auditor' ), $count );
		case 'external_link_unverified':
			/* translators: %d: number of links */
			return sprintf( _n( '%d external link could not be verified:', '%d external links could not be verified:', $count, 'technical-site-auditor' ), $count );
		case 'external_no_noopener':
			/* translators: %d: number of links */
			return sprintf( _n( '%d new-tab link without rel="noopener":', '%d new-tab links without rel="noopener":', $count, 'technical-site-auditor' ), $count );
		case 'plugin_vulnerable':
		case 'theme_vulnerable':
			/* translators: %d: number of vulnerabilities */
			return sprintf( _n( '%d known vulnerability affects the installed version:', '%d known vulnerabilities affect the installed version:', $count, 'technical-site-auditor' ), $count );
		case 'nofollow_internal':
			/* translators: %d: number of links */
			return sprintf( _n( '%d internal link with nofollow:', '%d internal links with nofollow:', $count, 'technical-site-auditor' ), $count );
		case 'google_fonts_remote':
			/* translators: %d: number of font requests */
			return sprintf( _n( '%d remote font request:', '%d remote font requests:', $count, 'technical-site-auditor' ), $count );
		case 'iframe_no_lazy':
		case 'iframe_no_title':
		case 'iframe_no_dimensions':
		case 'iframe_youtube_facade':
			/* translators: %d: number of iframes */
			return sprintf( _n( '%d iframe:', '%d iframes:', $count, 'technical-site-auditor' ), $count );
	}

	return '';
}

/**
 * Render the collapse summary: "Found on N pages, for example: ...".
 *
 * Set by the scanner when a template-level issue was merged from many pages
 * into one site-wide issue (details['pages'], details['sample_urls']).
 *
 * @param array $details Raw details.
 * @return string HTML.
 */
function wtsa_format_detail_pages( $details ) {
	$pages   = isset( $details['pages'] ) && is_numeric( $details['pages'] ) ? (int) $details['pages'] : 0;
	$samples = ! empty( $details['sample_urls'] ) && is_array( $details['sample_urls'] ) ? array_slice( array_values( $details['sample_urls'] ), 0, 5 ) : array();

	if ( $pages < 1 && empty( $samples ) ) {
		return '';
	}

	if ( $pages > 0 ) {
		$output = empty( $samples )
			/* translators: %d: number of pages */
			? esc_html( sprintf( _n( 'Found on %d page.', 'Found on %d pages.', $pages, 'technical-site-auditor' ), $pages ) )
			/* translators: %d: number of pages */
			: esc_html( sprintf( _n( 'Found on %d page, for example:', 'Found on %d pages, for example:', $pages, 'technical-site-auditor' ), $pages ) );
	} else {
		$output = esc_html__( 'For example:', 'technical-site-auditor' );
	}

	if ( ! empty( $samples ) ) {
		$output .= '<ul class="tsa-detail-items">';
		foreach ( $samples as $sample ) {
			if ( ! is_string( $sample ) || '' === $sample ) {
				continue;
			}
			$path    = wp_parse_url( $sample, PHP_URL_PATH );
			$display = ( is_string( $path ) && '' !== $path ) ? $path : $sample;
			$output .= '<li><a href="' . esc_url( $sample ) . '">' . esc_html( $display ) . '</a></li>';
		}
		$output .= '</ul>';
	}

	return $output;
}

/**
 * Per-type headline for issue types where a sentence reads better than the
 * generic "Label: value" list.
 *
 * @param string $issue_type Issue type identifier.
 * @param array  $details    Raw details.
 * @return string HTML, or '' to let the generic renderer handle the details.
 */
function wtsa_format_issue_details_by_type( $issue_type, $details ) {
	$output = '';

	switch ( $issue_type ) {
		case 'robots_txt_blocking':
			if ( ! empty( $details['findings'] ) && is_array( $details['findings'] ) ) {
				$output = '<span class="wtsa-detail-highlight">' . esc_html__( 'Problematic rules found:', 'technical-site-auditor' ) . '</span><ul>';
				foreach ( array_slice( $details['findings'], 0, 5 ) as $finding ) {
					$output .= '<li><code>' . esc_html( $finding ) . '</code></li>';
				}
				$output .= '</ul>';
			} elseif ( ! empty( $details['patterns'] ) && is_array( $details['patterns'] ) ) {
				$output = '<span class="wtsa-detail-highlight">' . esc_html__( 'Problematic rules found:', 'technical-site-auditor' ) . '</span><br>';
				foreach ( $details['patterns'] as $pattern ) {
					$output .= '<code>' . esc_html( $pattern ) . '</code><br>';
				}
			}
			break;

		case 'robots_txt_syntax':
			foreach ( array( 'errors', 'informational' ) as $bucket ) {
				if ( empty( $details[ $bucket ] ) || ! is_array( $details[ $bucket ] ) ) {
					continue;
				}
				$output .= '<span class="wtsa-detail-highlight">';
				$output .= ( 'errors' === $bucket )
					? esc_html__( 'Lines crawlers cannot read:', 'technical-site-auditor' )
					: esc_html__( 'Fields crawlers ignore:', 'technical-site-auditor' );
				$output .= '</span><ul>';
				foreach ( array_slice( $details[ $bucket ], 0, 5 ) as $error ) {
					if ( ! is_array( $error ) ) {
						$output .= '<li><code>' . esc_html( $error ) . '</code></li>';
						continue;
					}
					$output .= '<li>';
					if ( isset( $error['line'] ) ) {
						/* translators: %d: line number in robots.txt */
						$output .= sprintf( esc_html__( 'Line %d:', 'technical-site-auditor' ), absint( $error['line'] ) ) . ' ';
					}
					if ( isset( $error['content'] ) && '' !== $error['content'] ) {
						$output .= '<code>' . esc_html( $error['content'] ) . '</code>';
					}
					if ( ! empty( $error['reason'] ) ) {
						$output .= ' - ' . esc_html( $error['reason'] );
					}
					$output .= '</li>';
				}
				$output .= '</ul>';
			}
			if ( '' === $output && ! empty( $details['line'] ) ) {
				$output = sprintf(
					/* translators: %d: line number */
					esc_html__( 'Syntax error on line %d', 'technical-site-auditor' ),
					absint( $details['line'] )
				);
			}
			break;

		case 'noindex_important':
			$parts   = array();
			$sources = ! empty( $details['sources'] ) && is_array( $details['sources'] ) ? $details['sources'] : array();
			if ( empty( $sources ) && ! empty( $details['source'] ) ) {
				$sources = array(
					array(
						'source'  => $details['source'],
						'content' => isset( $details['robots'] ) ? $details['robots'] : '',
					),
				);
			}
			foreach ( array_slice( $sources, 0, 3 ) as $source ) {
				if ( ! is_array( $source ) || empty( $source['source'] ) ) {
					continue;
				}
				$parts[] = sprintf(
					'%s: <code>%s</code>%s',
					esc_html__( 'Source', 'technical-site-auditor' ),
					esc_html( $source['source'] ),
					! empty( $source['content'] ) ? ' <code>' . esc_html( $source['content'] ) . '</code>' : ''
				);
			}
			if ( ! empty( $details['type'] ) ) {
				$type    = 'front_page' === $details['type'] ? __( 'Front page', 'technical-site-auditor' ) : $details['type'];
				$parts[] = sprintf(
					/* translators: %s: content type, e.g. "Front page" or a post type name */
					esc_html__( 'Content type: %s', 'technical-site-auditor' ),
					'<strong>' . esc_html( $type ) . '</strong>'
				);
			}
			$output = implode( '<br>', $parts );
			break;

		case 'excessive_revisions':
			if ( ! empty( $details['total'] ) ) {
				$output = sprintf(
					/* translators: 1: number of revisions, 2: threshold */
					esc_html__( '%1$s post revisions stored (threshold: %2$s)', 'technical-site-auditor' ),
					esc_html( number_format_i18n( (int) $details['total'] ) ),
					esc_html( number_format_i18n( isset( $details['threshold'] ) ? (int) $details['threshold'] : 0 ) )
				);
			}
			break;

		case 'heading_skip':
			if ( ! empty( $details['from'] ) && ! empty( $details['to'] ) ) {
				$output = sprintf(
					/* translators: 1: previous heading level, 2: next heading level, 3: skipped level */
					esc_html__( 'Jumped from %1$s to %2$s (skipped %3$s)', 'technical-site-auditor' ),
					'<strong>' . esc_html( $details['from'] ) . '</strong>',
					'<strong>' . esc_html( $details['to'] ) . '</strong>',
					'<strong>' . esc_html( isset( $details['skipped'] ) ? $details['skipped'] : '' ) . '</strong>'
				);
				if ( ! empty( $details['heading'] ) ) {
					$output .= '<br><code>' . esc_html( $details['heading'] ) . '</code>';
				}
			}
			break;

		case 'high_link_density':
			if ( ! empty( $details['count'] ) ) {
				$max    = ! empty( $details['max'] ) ? absint( $details['max'] ) : 100;
				$output = sprintf(
					/* translators: 1: number of links, 2: threshold */
					esc_html__( '%1$d links in the main content (threshold: %2$d)', 'technical-site-auditor' ),
					absint( $details['count'] ),
					$max
				);
				if ( ! empty( $details['link_text_share'] ) ) {
					/* translators: %s: percentage of the text that is link text */
					$output .= '<br>' . sprintf( esc_html__( 'Link text makes up %s of the text.', 'technical-site-auditor' ), esc_html( $details['link_text_share'] ) );
				}
			}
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
			if ( ! empty( $details['security_support_ends'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: date */
					esc_html__( 'Security support ends: %s', 'technical-site-auditor' ),
					esc_html( $details['security_support_ends'] )
				);
			}
			if ( ! empty( $details['recommended'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: list of supported PHP branches, e.g. "PHP 8.4, 8.5" */
					esc_html__( 'Fully supported: %s', 'technical-site-auditor' ),
					esc_html( $details['recommended'] )
				);
			}
			$output = implode( ' — ', $parts );
			break;

		case 'schema_validation_error':
			if ( ! empty( $details['errors'] ) && is_array( $details['errors'] ) ) {
				$source = ! empty( $details['source'] ) && 'unknown' !== $details['source'] ? $details['source'] : '';
				if ( $source ) {
					$output = sprintf(
						/* translators: %s: plugin that generated the schema */
						esc_html__( 'Schema issues found (generated by %s):', 'technical-site-auditor' ),
						'<strong>' . esc_html( $source ) . '</strong>'
					);
				} else {
					$output = esc_html__( 'Schema issues found:', 'technical-site-auditor' );
				}
				$output .= '<ul>';
				foreach ( array_slice( $details['errors'], 0, 5 ) as $error ) {
					if ( ! is_array( $error ) ) {
						$output .= '<li>' . esc_html( $error ) . '</li>';
						continue;
					}
					$type        = isset( $error['type'] ) ? $error['type'] : __( 'Unknown type', 'technical-site-auditor' );
					$missing     = isset( $error['missing'] ) ? implode( ', ', (array) $error['missing'] ) : '';
					$item_source = isset( $error['source'] ) ? $error['source'] : '';

					$output .= '<li><strong>' . esc_html( $type ) . '</strong>: ';
					/* translators: %s: list of missing schema properties */
					$output .= sprintf( esc_html__( 'missing %s', 'technical-site-auditor' ), '<code>' . esc_html( $missing ) . '</code>' );
					if ( $item_source && 'unknown' !== $item_source ) {
						$output .= ' <em>(' . esc_html( $item_source ) . ')</em>';
					}
					$output .= '</li>';
				}
				$output .= '</ul>';

				$fix_hint = '';
				switch ( $source ) {
					case 'Yoast SEO':
						$fix_hint = __( 'Configure in Yoast SEO -> Settings -> Site representation.', 'technical-site-auditor' );
						break;
					case 'Rank Math':
						$fix_hint = __( 'Configure in Rank Math -> Titles & Meta -> Local SEO.', 'technical-site-auditor' );
						break;
					case 'WooCommerce':
						$fix_hint = __( 'Check that the product data is complete in the product editor.', 'technical-site-auditor' );
						break;
				}
				if ( $fix_hint ) {
					$output .= '<p><em>' . esc_html( $fix_hint ) . '</em></p>';
				}
			}
			break;

		case 'wordpress_version_exposed':
			if ( ! empty( $details['sources'] ) && is_array( $details['sources'] ) ) {
				$output = empty( $details['version'] )
					? esc_html__( 'The WordPress version is visible in the page source:', 'technical-site-auditor' )
					/* translators: %s: WordPress version */
					: sprintf( esc_html__( 'WordPress %s is visible in the page source:', 'technical-site-auditor' ), esc_html( $details['version'] ) );
				$output .= '<ul>';
				foreach ( array_slice( $details['sources'], 0, 5 ) as $source ) {
					$output .= '<li>' . esc_html( $source ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'empty_category_indexed':
			if ( ! empty( $details['term'] ) ) {
				$output = sprintf(
					/* translators: 1: taxonomy label (e.g. Category), 2: term name */
					esc_html__( 'Empty %1$s archive is indexable: %2$s', 'technical-site-auditor' ),
					esc_html( ! empty( $details['label'] ) ? $details['label'] : ( ! empty( $details['taxonomy'] ) ? $details['taxonomy'] : __( 'term', 'technical-site-auditor' ) ) ),
					'<strong>' . esc_html( $details['term'] ) . '</strong>'
				);
			}
			break;

		case 'no_default_theme':
			if ( ! empty( $details['suggested'] ) ) {
				$output = sprintf(
					/* translators: %s: theme name */
					esc_html__( 'Suggested fallback theme: %s', 'technical-site-auditor' ),
					'<strong>' . esc_html( $details['suggested'] ) . '</strong>'
				);
			}
			break;

		case 'google_fonts_remote':
			if ( ! empty( $details['families'] ) && is_array( $details['families'] ) ) {
				$output = sprintf(
					/* translators: %s: comma-separated font family names */
					esc_html__( 'Families: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( implode( ', ', array_slice( $details['families'], 0, 10 ) ) ) . '</code>'
				);
			}
			break;

		case 'iframe_youtube_facade':
			if ( ! empty( $details['count'] ) ) {
				$count  = absint( $details['count'] );
				$lazy   = isset( $details['lazy_count'] ) ? absint( $details['lazy_count'] ) : 0;
				$output = sprintf(
					/* translators: %d: number of video embeds */
					esc_html( _n( '%d video embed on this page.', '%d video embeds on this page.', $count, 'technical-site-auditor' ) ),
					$count
				);

				if ( ! empty( $details['all_lazy'] ) ) {
					$output .= ' ' . esc_html__( 'All of them already lazy-load, which delays the player but does not avoid it.', 'technical-site-auditor' );
				} elseif ( $lazy > 0 ) {
					$output .= ' ' . sprintf(
						/* translators: 1: number of lazy-loaded embeds, 2: total embeds */
						esc_html__( '%1$d of %2$d already lazy-load.', 'technical-site-auditor' ),
						$lazy,
						$count
					);
				} else {
					$output .= ' ' . esc_html__( 'None of them lazy-load.', 'technical-site-auditor' );
				}
			}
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

		case 'external_link_parked':
			if ( ! empty( $details['links'] ) && is_array( $details['links'] ) ) {
				$count  = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['links'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d external link looks like a parked domain:', '%d external links look like parked domains:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['links'], 0, 5 ) as $link ) {
					if ( ! is_array( $link ) ) {
						$output .= '<li><code>' . esc_html( $link ) . '</code></li>';
						continue;
					}
					$href    = isset( $link['href'] ) ? $link['href'] : ( isset( $link['host'] ) ? $link['host'] : '' );
					$signals = isset( $link['signals'] ) ? trim( (string) $link['signals'] ) : '';
					$output .= '<li><code>' . esc_html( $href ) . '</code>';
					if ( '' !== $signals ) {
						$output .= '<br><small>' . sprintf(
							/* translators: %s: comma-separated list of detection signals */
							esc_html__( 'Signals: %s', 'technical-site-auditor' ),
							esc_html( $signals )
						) . '</small>';
					}
					$output .= '</li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
				$output .= '<small>' . esc_html__( 'Detection is heuristic - open each link and confirm before changing it.', 'technical-site-auditor' ) . '</small>';
			}
			break;

		case 'sitemap_noindex':
			if ( ! empty( $details['urls'] ) && is_array( $details['urls'] ) ) {
				$count  = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['urls'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d sampled URL carries a noindex directive:', '%d sampled URLs carry a noindex directive:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['urls'], 0, 10 ) as $entry ) {
					if ( ! is_array( $entry ) ) {
						$output .= '<li><code>' . esc_html( $entry ) . '</code></li>';
						continue;
					}
					$source  = isset( $entry['source'] ) ? ' <small>(' . esc_html( $entry['source'] ) . ')</small>' : '';
					$output .= '<li><code>' . esc_html( isset( $entry['url'] ) ? $entry['url'] : '' ) . '</code>' . $source . '</li>';
				}
				if ( $count > 10 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 10 ) . '</li>';
				}
				$output .= '</ul>';
				if ( ! empty( $details['note'] ) ) {
					$output .= '<small>' . esc_html( $details['note'] ) . '</small>';
				}
			}
			break;

		case 'sitemap_lastmod_invalid':
			if ( ! empty( $details['findings'] ) && is_array( $details['findings'] ) ) {
				$output = '<span class="wtsa-detail-highlight">' . esc_html__( 'What was found:', 'technical-site-auditor' ) . '</span><ul>';
				foreach ( $details['findings'] as $finding ) {
					$output .= '<li>' . esc_html( $finding ) . '</li>';
				}
				$output .= '</ul>';
			}

			foreach ( array( 'future_examples', 'malformed_examples' ) as $bucket ) {
				if ( empty( $details[ $bucket ] ) || ! is_array( $details[ $bucket ] ) ) {
					continue;
				}

				$output .= '<span class="wtsa-detail-highlight">';
				$output .= ( 'future_examples' === $bucket )
					? esc_html__( 'Dated in the future:', 'technical-site-auditor' )
					: esc_html__( 'Unreadable dates:', 'technical-site-auditor' );
				$output .= '</span><ul>';

				foreach ( array_slice( $details[ $bucket ], 0, 5 ) as $example ) {
					if ( ! is_array( $example ) ) {
						$output .= '<li><code>' . esc_html( $example ) . '</code></li>';
						continue;
					}
					$output .= '<li><code>' . esc_html( isset( $example['url'] ) ? $example['url'] : '' ) . '</code>';
					if ( isset( $example['lastmod'] ) ) {
						$output .= ' → <code>' . esc_html( $example['lastmod'] ) . '</code>';
					}
					$output .= '</li>';
				}

				$output .= '</ul>';
			}

			if ( ! empty( $details['shared_lastmod'] ) ) {
				$output .= sprintf(
					/* translators: 1: number of entries, 2: the repeated timestamp */
					esc_html__( '%1$d entries share the timestamp %2$s.', 'technical-site-auditor' ),
					absint( isset( $details['shared_lastmod_count'] ) ? $details['shared_lastmod_count'] : 0 ),
					'<code>' . esc_html( $details['shared_lastmod'] ) . '</code>'
				) . '<br>';
			}

			if ( ! empty( $details['note'] ) ) {
				$output .= '<small>' . esc_html( $details['note'] ) . '</small>';
			}
			break;

		case 'deprecated_security_headers':
			if ( ! empty( $details['headers'] ) && is_array( $details['headers'] ) ) {
				$output = '<span class="wtsa-detail-highlight">' . esc_html__( 'Headers still being sent:', 'technical-site-auditor' ) . '</span><ul>';
				foreach ( $details['headers'] as $name => $value ) {
					if ( is_int( $name ) ) {
						$output .= '<li><code>' . esc_html( $value ) . '</code></li>';
						continue;
					}
					$output .= '<li><code>' . esc_html( $name ) . ': ' . esc_html( $value ) . '</code></li>';
				}
				$output .= '</ul>';
				if ( ! empty( $details['note'] ) ) {
					$output .= '<small>' . esc_html( $details['note'] ) . '</small>';
				}
			}
			break;

		case 'aria_hidden_focusable':
			if ( ! empty( $details['elements'] ) && is_array( $details['elements'] ) ) {
				$count  = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['elements'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d focusable element inside aria-hidden="true":', '%d focusable elements inside aria-hidden="true":', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['elements'], 0, 5 ) as $element ) {
					if ( ! is_array( $element ) ) {
						$output .= '<li><code>' . esc_html( $element ) . '</code></li>';
						continue;
					}
					$output .= '<li><code>' . esc_html( isset( $element['focusable'] ) ? $element['focusable'] : '' ) . '</code>';
					if ( ! empty( $element['container'] ) ) {
						$output .= '<br><small>' . sprintf(
							/* translators: %s: CSS-like description of the aria-hidden container */
							esc_html__( 'inside %s', 'technical-site-auditor' ),
							'<code>' . esc_html( $element['container'] ) . '</code>'
						) . '</small>';
					}
					$output .= '</li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
			}
			break;

		case 'inline_style_low_contrast':
			if ( ! empty( $details['elements'] ) && is_array( $details['elements'] ) ) {
				$count  = ! empty( $details['count'] ) ? absint( $details['count'] ) : count( $details['elements'] );
				$output = sprintf(
					/* translators: %s/%d are placeholders for dynamic values */
					esc_html( _n( '%d element with low contrast in its inline style:', '%d elements with low contrast in their inline styles:', $count, 'technical-site-auditor' ) ),
					$count
				);
				$output .= '<ul>';
				foreach ( array_slice( $details['elements'], 0, 5 ) as $element ) {
					if ( ! is_array( $element ) ) {
						$output .= '<li><code>' . esc_html( $element ) . '</code></li>';
						continue;
					}
					$output .= '<li><code>' . esc_html( isset( $element['element'] ) ? $element['element'] : '' ) . '</code><br><small>';
					$output .= sprintf(
						/* translators: 1: text colour, 2: background colour */
						esc_html__( 'text %1$s on %2$s', 'technical-site-auditor' ),
						'<code>' . esc_html( isset( $element['color'] ) ? $element['color'] : '' ) . '</code>',
						'<code>' . esc_html( isset( $element['background'] ) ? $element['background'] : '' ) . '</code>'
					);
					if ( isset( $element['ratio'] ) ) {
						$output .= ' — ' . sprintf(
							/* translators: 1: measured contrast ratio, 2: required contrast ratio */
							esc_html__( 'ratio %1$s:1, needs %2$s:1', 'technical-site-auditor' ),
							esc_html( $element['ratio'] ),
							esc_html( isset( $element['required'] ) ? $element['required'] : '4.5' )
						);
					}
					$output .= '</small></li>';
				}
				if ( $count > 5 ) {
					/* translators: %s/%d are placeholders for dynamic values */
					$output .= '<li>…' . sprintf( esc_html__( 'and %d more', 'technical-site-auditor' ), $count - 5 ) . '</li>';
				}
				$output .= '</ul>';
				$output .= '<small>' . esc_html__( 'Only colours written directly in a style attribute are checked - stylesheet, theme and hover colours are not visible here.', 'technical-site-auditor' ) . '</small>';
			}
			break;

		case 'html_lang_invalid':
			if ( ! empty( $details['lang'] ) ) {
				$output = sprintf(
					/* translators: %s: the invalid lang attribute value */
					esc_html__( 'Current value: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['lang'] ) . '</code>'
				);
				if ( ! empty( $details['reason'] ) ) {
					$output .= '<br>' . esc_html( $details['reason'] );
				}
			}
			break;

		case 'orphan_page':
			$parts = array();
			if ( ! empty( $details['post_type'] ) ) {
				$parts[] = sprintf(
					/* translators: %s: post type name */
					esc_html__( 'Post type: %s', 'technical-site-auditor' ),
					'<code>' . esc_html( $details['post_type'] ) . '</code>'
				);
			}
			if ( ! empty( $details['pages_checked'] ) ) {
				$parts[] = sprintf(
					/* translators: %d: number of pages whose links were indexed */
					esc_html( _n( 'No link found on the %d page included in this scan.', 'No link found on any of the %d pages included in this scan.', absint( $details['pages_checked'] ), 'technical-site-auditor' ) ),
					absint( $details['pages_checked'] )
				);
			}
			if ( ! empty( $parts ) ) {
				$output = implode( '<br>', $parts );
			}
			if ( ! empty( $details['note'] ) ) {
				$output .= ( '' === $output ? '' : '<br>' ) . '<small>' . esc_html( $details['note'] ) . '</small>';
			}
			break;

	}

	return $output;
}

/**
 * Get the checker definitions of every registered checker, keyed by issue slug.
 *
 * Cached for the request once at least one checker answered. Checkers that are
 * not registered (for example the WooCommerce checks in the free build) simply
 * have no entry.
 *
 * @return array Slug => definition array (title, description, how_to_fix, ...).
 */
function wtsa_get_issue_definition_map() {
	static $map = null;

	if ( null !== $map ) {
		return $map;
	}

	$found = array();

	if ( class_exists( 'WTSA_Core' ) ) {
		foreach ( (array) WTSA_Core::instance()->get_checkers() as $checker ) {
			if ( ! is_object( $checker ) || ! method_exists( $checker, 'get_issue_definitions' ) ) {
				continue;
			}

			try {
				$definitions = $checker->get_issue_definitions();
			} catch ( Throwable $e ) {
				continue;
			}

			foreach ( (array) $definitions as $slug => $definition ) {
				if ( is_array( $definition ) && ! isset( $found[ $slug ] ) ) {
					$found[ $slug ] = $definition;
				}
			}
		}
	}

	if ( ! empty( $found ) ) {
		$map = $found;
	}

	return $found;
}

/**
 * Get fix guidance for an issue type.
 *
 * Returns the owning checker definition's how_to_fix - the single manual
 * instruction for the issue type. The UI decides separately whether a fix
 * button is shown above it. When the owning checker is not registered, the
 * stored issue description is used as a fallback (pass the issue row).
 *
 * @param string       $issue_type Issue type identifier.
 * @param array|string $issue      Optional issue row (array with 'description'). A fix_type
 *                                 string is accepted for backward compatibility and ignored.
 * @return string Escaped HTML-safe text, or '' when there is none.
 */
function wtsa_get_fix_guidance( $issue_type, $issue = null ) {
	$definitions = wtsa_get_issue_definition_map();
	$text        = isset( $definitions[ $issue_type ]['how_to_fix'] ) ? trim( (string) $definitions[ $issue_type ]['how_to_fix'] ) : '';

	if ( '' === $text && is_array( $issue ) && ! empty( $issue['description'] ) ) {
		$text = trim( (string) $issue['description'] );
	}

	if ( '' === $text ) {
		return '';
	}

	return nl2br( esc_html( $text ) );
}
