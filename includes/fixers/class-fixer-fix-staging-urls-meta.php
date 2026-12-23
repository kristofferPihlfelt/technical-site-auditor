<?php
/**
 * Fix Staging URLs in Meta and Settings Fixer (3.4).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Fix_Staging_Urls_Meta class.
 *
 * The counterpart of fix_staging_urls for everything that is not post
 * content: post meta (custom fields, menu item URLs, page-builder data such
 * as Elementor's _elementor_data), widget settings and the active theme's
 * Customizer settings. Replaces the development / staging hosts the content
 * checker found (staging_urls_in_meta, details['hosts']) with this site's
 * own address.
 *
 * How a stored value is rewritten - never with a search-and-replace over the
 * raw database string:
 *
 * - PHP-serialized data is walked token by token; only string VALUES are
 *   changed and every changed string gets its byte length written back.
 *   Nothing is unserialized into objects, so no class is loaded and no
 *   __wakeup() runs. Array keys, property names, numbers, references and
 *   custom-serialized (C:) payloads are copied as they are.
 * - JSON (page-builder data, where slashes are stored as \/) is decoded,
 *   its string values are changed and it is encoded again - but only when
 *   decoding and encoding the untouched value gives back exactly the stored
 *   bytes. A value that does not survive that round trip is skipped and
 *   reported, never guessed at.
 * - Strings inside either structure that are themselves serialized or JSON
 *   are handled the same way (up to four levels).
 * - In plain text only exact host matches change: "//staging.example.com"
 *   where that host ends, so staging.example.com.au is never touched. The
 *   path is kept; the scheme becomes this site's scheme.
 *
 * One backup record per run; every changed row is captured as a row backup
 * (object types 'post_meta' and 'option') immediately before it is written.
 * Revert restores a row only while it still holds exactly what this fix
 * wrote; rows changed since are left as they are and listed.
 *
 * Which rows count is defined here (meta_sources(), option_sources()) and
 * used by the checker too, so the check and the fix never disagree.
 */
class WTSA_Fixer_Fix_Staging_Urls_Meta extends WTSA_Fixer_Base {

	/**
	 * Rows read per query.
	 *
	 * @var int
	 */
	const READ_CHUNK = 100;

	/**
	 * meta_id span scanned per query, so no single query walks a huge table.
	 *
	 * @var int
	 */
	const ID_WINDOW = 20000;

	/**
	 * Seconds one run may spend.
	 *
	 * @var int
	 */
	const TIME_BUDGET = 20;

	/**
	 * Largest stored value (bytes) that is parsed; larger ones are skipped
	 * and reported.
	 *
	 * @var int
	 */
	const MAX_VALUE_BYTES = 4194304;

	/**
	 * Nesting levels of "a string that is itself serialized / JSON".
	 *
	 * @var int
	 */
	const MAX_NESTED_DOCUMENTS = 4;

	/**
	 * Per-request cache of the hosts to rewrite.
	 *
	 * @var string[]|null
	 */
	private $hosts = null;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_staging_urls_meta';
	}

	/**
	 * Get name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Replace Staging URLs in Custom Fields, Builder Data and Widgets', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Replaces the development or staging hosts found by the scan with this site\'s address in post meta (custom fields, menu links, page-builder data such as Elementor), widget settings and the active theme\'s Customizer settings. Serialized and JSON data is rewritten structurally, so it stays valid; a value that cannot be rewritten safely is skipped and listed. Only exact host matches change and paths are kept. Post content is handled by "Replace Staging URLs in Content"; theme files are not changed. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
	}

	/**
	 * Get category: content, so the fix is in the free set.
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
		return array( 'staging_urls_in_meta' );
	}

	/**
	 * One-time rewrite; never "active".
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Fixes page card: driven by the detected hosts.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Revertible (row backups, 30 days).
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Stored settings change: ask first.
	 *
	 * @return string
	 */
	public function get_confirm_text() {
		$hosts = $this->get_hosts();

		return sprintf(
			/* translators: 1: host names, 2: site address. */
			__( 'This rewrites stored data: every reference to %1$s in custom fields, menu links, page-builder data, widgets and the active theme\'s Customizer settings is replaced with %2$s. Visitors see the changed links and images at once. Each changed row is backed up and the run can be undone from Fixes → Applied & history for 30 days. Continue?', 'technical-site-auditor' ),
			empty( $hosts ) ? __( 'the development hosts found by the scan', 'technical-site-auditor' ) : implode( ', ', $hosts ),
			home_url()
		);
	}

	// =====================================================================
	// What is scanned (shared with WTSA_Checker_Content)
	// =====================================================================

	/**
	 * Post statuses whose meta counts (revisions and trash are history).
	 *
	 * @return string[]
	 */
	public static function post_statuses() {
		return array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/**
	 * Post types whose meta ends up on the site: everything public, plus the
	 * types that hold menus, templates and builder layouts.
	 *
	 * Orders, subscriptions, logs and other record-keeping types are left
	 * out on purpose: a URL stored with an order is history, not a link.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = function_exists( 'get_post_types' ) ? array_values( (array) get_post_types( array( 'public' => true ) ) ) : array( 'post', 'page' );

		$types = array_merge(
			$types,
			array( 'nav_menu_item', 'wp_block', 'wp_template', 'wp_template_part', 'wp_navigation', 'elementor_library', 'et_pb_layout', 'et_template', 'et_header_layout', 'et_body_layout', 'et_footer_layout', 'fl-builder-template', 'ct_template', 'brizy_template', 'custom_css' )
		);

		$types = array_diff( array_unique( array_map( 'strval', $types ) ), array( 'shop_order', 'shop_order_refund', 'shop_subscription', 'shop_coupon', 'revision' ) );

		/**
		 * Filter the post types whose meta is checked for development hosts.
		 *
		 * @since 3.4.0
		 *
		 * @param string[] $types Post types.
		 */
		$types = apply_filters( 'wtsa_staging_meta_post_types', array_values( $types ) );

		return array_values( array_filter( array_map( 'sanitize_key', (array) $types ) ) );
	}

	/**
	 * Meta keys that are never read or changed: caches that are rebuilt and
	 * bookkeeping that is not output.
	 *
	 * @return string[] Exact keys; a trailing % is a prefix match.
	 */
	public static function skipped_meta_keys() {
		return array(
			'_edit_lock',
			'_edit_last',
			'_wp_old_slug',
			'_wp_old_date',
			'_wp_attachment_metadata',
			'_wp_attachment_backup_sizes',
			'_elementor_css',
			'_elementor_element_cache',
			'_elementor_page_assets',
			'_elementor_inline_svg',
			'_et_builder_module_features_cache',
			'_et_dynamic_cached_shortcodes',
			'_et_dynamic_cached_attributes',
			'_oembed_%',
			'_transient_%',
			'_wp_trash_%',
		);
	}

	/**
	 * Option names that are checked: every widget_* option and the active
	 * theme's theme_mods (a child theme's mods live under its own name).
	 *
	 * @return array array( 'like' => string[] LIKE patterns, 'exact' => string[] ).
	 */
	public static function option_sources() {
		$exact = array();

		if ( function_exists( 'get_stylesheet' ) ) {
			$exact[] = 'theme_mods_' . get_stylesheet();
		}

		return array(
			'like'  => array( 'widget\\_%' ),
			'exact' => $exact,
		);
	}

	/**
	 * Post meta rows whose value matches one of the LIKE needles.
	 *
	 * Keyset pagination inside a meta_id window, so a call never scans more
	 * than ID_WINDOW ids. The caller walks the windows (see next_window()).
	 *
	 * @param string[] $needles  Raw substrings (not yet LIKE-escaped).
	 * @param int      $after_id Rows with meta_id above this.
	 * @param int      $up_to_id Rows with meta_id up to and including this.
	 * @param int      $limit    Maximum rows.
	 * @return array Rows: meta_id, post_id, meta_key, meta_value, post_type, post_title.
	 */
	public static function find_meta_rows( array $needles, $after_id, $up_to_id, $limit ) {
		global $wpdb;

		$needles = array_values( array_unique( array_filter( array_map( 'strval', $needles ), 'strlen' ) ) );
		$types   = self::post_types();

		if ( empty( $needles ) || empty( $types ) ) {
			return array();
		}

		$statuses = self::post_statuses();
		$args     = array( (int) $after_id, (int) $up_to_id );
		$args     = array_merge( $args, $statuses, $types );

		$skip_sql = array();

		foreach ( self::skipped_meta_keys() as $key ) {
			if ( '%' === substr( $key, -1 ) ) {
				$skip_sql[] = 'pm.meta_key NOT LIKE %s';
				$args[]     = $wpdb->esc_like( substr( $key, 0, -1 ) ) . '%';
			} else {
				$skip_sql[] = 'pm.meta_key <> %s';
				$args[]     = $key;
			}
		}

		$like_sql = array();

		foreach ( $needles as $needle ) {
			$like_sql[] = 'pm.meta_value LIKE %s';
			$args[]     = '%' . $wpdb->esc_like( $needle ) . '%';
		}

		$args[] = max( 1, (int) $limit );

		$status_in = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
		$type_in   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

		// The interpolated parts are placeholder lists only; every value is passed to prepare().
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_id, pm.post_id, pm.meta_key, pm.meta_value, p.post_type, p.post_title
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_id > %d AND pm.meta_id <= %d
				AND p.post_status IN ({$status_in}) AND p.post_type IN ({$type_in})
				AND " . implode( ' AND ', $skip_sql ) . '
				AND ( ' . implode( ' OR ', $like_sql ) . ' )
				ORDER BY pm.meta_id ASC LIMIT %d',
				$args
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Highest meta_id in the post meta table.
	 *
	 * @return int
	 */
	public static function max_meta_id() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( "SELECT MAX(meta_id) FROM {$wpdb->postmeta}" );
	}

	/**
	 * Option rows (see option_sources()) whose value matches a needle.
	 *
	 * @param string[] $needles Raw substrings.
	 * @param int      $limit   Maximum rows.
	 * @return array Rows: option_name, option_value.
	 */
	public static function find_option_rows( array $needles, $limit = 200 ) {
		global $wpdb;

		$needles = array_values( array_unique( array_filter( array_map( 'strval', $needles ), 'strlen' ) ) );
		$sources = self::option_sources();

		if ( empty( $needles ) ) {
			return array();
		}

		$name_sql = array();
		$args     = array();

		foreach ( $sources['like'] as $pattern ) {
			$name_sql[] = 'option_name LIKE %s';
			$args[]     = $pattern;
		}

		foreach ( $sources['exact'] as $name ) {
			$name_sql[] = 'option_name = %s';
			$args[]     = $name;
		}

		if ( empty( $name_sql ) ) {
			return array();
		}

		$like_sql = array();

		foreach ( $needles as $needle ) {
			$like_sql[] = 'option_value LIKE %s';
			$args[]     = '%' . $wpdb->esc_like( $needle ) . '%';
		}

		$args[] = max( 1, (int) $limit );

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options}
				WHERE ( " . implode( ' OR ', $name_sql ) . ' )
				AND ( ' . implode( ' OR ', $like_sql ) . ' )
				ORDER BY option_id ASC LIMIT %d',
				$args
			),
			ARRAY_A
		);
		// phpcs:enable

		return is_array( $rows ) ? $rows : array();
	}

	// =====================================================================
	// Pure value handling (no WordPress, no database - unit tested)
	// =====================================================================

	/**
	 * Replace every reference to the given hosts in a plain text.
	 *
	 * Same boundary rule as fix_staging_urls: "//host" only where the host
	 * ends (":port", "/", "?", "#", a quote, whitespace, the end), with
	 * http://, https:// and protocol-relative forms. The port goes with the
	 * host; the path stays.
	 *
	 * @param string   $text   Text.
	 * @param string[] $hosts  Hosts to replace.
	 * @param string   $scheme Scheme of the live site (http|https).
	 * @param string   $target Host[:port] of the live site.
	 * @return string
	 */
	public static function replace_hosts_in_text( $text, array $hosts, $scheme, $target ) {
		if ( ! is_string( $text ) || '' === $text || empty( $hosts ) || '' === (string) $target ) {
			return $text;
		}

		foreach ( $hosts as $host ) {
			$host = (string) $host;

			if ( '' === $host || false === stripos( $text, '//' . $host ) ) {
				continue;
			}

			$pattern = '~(https?:)?//' . preg_quote( $host, '~' ) . '(?::\d+)?(?![A-Za-z0-9_\-]|\.[A-Za-z0-9])~i';

			$result = preg_replace_callback(
				$pattern,
				static function ( $m ) use ( $scheme, $target ) {
					// Group 1 is empty when the URL is protocol-relative.
					return ( ! empty( $m[1] ) ? $scheme . ':' : '' ) . '//' . $target;
				},
				$text
			);

			if ( null !== $result ) {
				$text = $result;
			}
		}

		return $text;
	}

	/**
	 * Host names referenced as //host in a plain text.
	 *
	 * @param string $text Text.
	 * @return string[] Lower-case hosts (IPv6 literals in brackets), unique.
	 */
	public static function hosts_in_text( $text ) {
		if ( ! is_string( $text ) || false === strpos( $text, '//' ) ) {
			return array();
		}

		if ( ! preg_match_all( '~(?:https?:)?//(\[[0-9A-Fa-f:]+\]|[A-Za-z0-9](?:[A-Za-z0-9.\-]*[A-Za-z0-9])?)(?![A-Za-z0-9_\-])~', $text, $m ) ) {
			return array();
		}

		return array_values( array_unique( array_map( 'strtolower', $m[1] ) ) );
	}

	/**
	 * Every plain string held by a stored value, with serialized and JSON
	 * layers decoded (so https:\/\/host in builder JSON arrives as
	 * https://host).
	 *
	 * A layer that cannot be parsed is returned as the raw string it is: an
	 * escaped URL in it then simply does not match, which errs on the side
	 * of not reporting.
	 *
	 * @param string $raw Stored value.
	 * @return string[]
	 */
	public static function collect_strings( $raw ) {
		$found = array();

		if ( ! is_string( $raw ) || '' === $raw ) {
			return $found;
		}

		$context = array(
			'cb'      => static function ( $text ) use ( &$found ) {
				$found[] = $text;

				return $text;
			},
			'needles' => null,
			'ok'      => true,
			'reason'  => '',
		);

		self::transform_leaf( $raw, $context, 0 );

		return $found;
	}

	/**
	 * Hosts referenced anywhere inside a stored value.
	 *
	 * @param string $raw Stored value.
	 * @return string[] Lower-case hosts.
	 */
	public static function hosts_in_stored_value( $raw ) {
		$hosts = array();

		foreach ( self::collect_strings( $raw ) as $text ) {
			foreach ( self::hosts_in_text( $text ) as $host ) {
				$hosts[ $host ] = true;
			}
		}

		return array_keys( $hosts );
	}

	/**
	 * Replace hosts inside a stored value (plain, serialized or JSON).
	 *
	 * @param string   $raw    Stored value, exactly as in the database.
	 * @param string[] $hosts  Hosts to replace (lower-case).
	 * @param string   $scheme Scheme of the live site.
	 * @param string   $target Host[:port] of the live site.
	 * @return array array( 'value' => string, 'changed' => bool, 'ok' => bool,
	 *               'reason' => string ). When 'ok' is false the value could
	 *               not be rewritten safely and 'value' is the input.
	 */
	public static function replace_in_stored_value( $raw, array $hosts, $scheme, $target ) {
		$result = array(
			'value'   => $raw,
			'changed' => false,
			'ok'      => true,
			'reason'  => '',
		);

		if ( ! is_string( $raw ) || '' === $raw || empty( $hosts ) || '' === (string) $target ) {
			return $result;
		}

		$context = array(
			'cb'      => static function ( $text ) use ( $hosts, $scheme, $target ) {
				return self::replace_hosts_in_text( $text, $hosts, $scheme, $target );
			},
			'needles' => array_values( $hosts ),
			'ok'      => true,
			'reason'  => '',
		);

		$new = self::transform_leaf( $raw, $context, 0 );

		if ( ! $context['ok'] || ! is_string( $new ) ) {
			$result['ok']     = false;
			$result['reason'] = '' !== $context['reason'] ? $context['reason'] : 'unparsed';

			return $result;
		}

		// A rewritten serialized value must still unserialize (no classes loaded).
		if ( $new !== $raw && self::looks_serialized( $raw ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- validation only, allowed_classes is false.
			$check = @unserialize( $new, array( 'allowed_classes' => false ) );

			if ( false === $check && 'b:0;' !== $new ) {
				$result['ok']     = false;
				$result['reason'] = 'serialized_invalid_after';

				return $result;
			}
		}

		$result['value']   = $new;
		$result['changed'] = $new !== $raw;

		return $result;
	}

	/**
	 * Whether a leaf mentions one of the needles at all (any encoding).
	 *
	 * @param string        $text    Raw leaf.
	 * @param string[]|null $needles Hosts, or null in collect mode.
	 * @return bool
	 */
	private static function mentions( $text, $needles ) {
		if ( null === $needles ) {
			return false;
		}

		foreach ( $needles as $needle ) {
			if ( '' !== (string) $needle && false !== stripos( $text, (string) $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Transform one string: as a serialized document, a JSON document or
	 * plain text.
	 *
	 * @param string $text    The string.
	 * @param array  $context Shared context (by reference): cb, needles, ok, reason.
	 * @param int    $level   Nesting level of documents inside documents.
	 * @return string
	 */
	private static function transform_leaf( $text, &$context, $level ) {
		if ( ! is_string( $text ) || '' === $text ) {
			return $text;
		}

		if ( $level < self::MAX_NESTED_DOCUMENTS && strlen( $text ) >= 4 ) {
			if ( self::looks_serialized( $text ) ) {
				$pos = 0;
				$out = self::rewrite_serialized_value( $text, $pos, $context, $level, false, 0 );

				if ( null !== $out && strlen( $text ) === $pos ) {
					return $out;
				}

				// Looked serialized, did not parse. With a host in it the
				// row cannot be rewritten safely; without one it is left
				// alone (and in collect mode it is read as plain text).
				if ( self::mentions( $text, $context['needles'] ) ) {
					$context['ok']     = false;
					$context['reason'] = 'serialized_unparsed';

					return $text;
				}

				return null === $context['needles'] ? call_user_func( $context['cb'], $text ) : $text;
			}

			if ( self::looks_like_json( $text ) ) {
				$json = self::rewrite_json( $text, $context, $level );

				if ( null !== $json ) {
					return $json;
				}

				// Not JSON after all (or JSON that does not round-trip and
				// has no host in it): fall through to plain text.
				if ( ! $context['ok'] ) {
					return $text;
				}
			}
		}

		$new = call_user_func( $context['cb'], $text );

		return is_string( $new ) ? $new : $text;
	}

	/**
	 * Whether a string has the outline of PHP-serialized array, object or
	 * string data (scalars hold no URLs and are not worth parsing).
	 *
	 * @param string $text String.
	 * @return bool
	 */
	public static function looks_serialized( $text ) {
		if ( ! is_string( $text ) || strlen( $text ) < 4 || ':' !== $text[1] ) {
			return false;
		}

		$last = substr( $text, -1 );

		switch ( $text[0] ) {
			case 'a':
			case 'O':
			case 'C':
				return '}' === $last && (bool) preg_match( '/^(?:a:\d+:\{|[OC]:\d+:"[^"]+":\d+:\{)/', $text );
			case 's':
				return ';' === $last && (bool) preg_match( '/^s:\d+:"/', $text );
		}

		return false;
	}

	/**
	 * Parse one serialized value at $pos and return it rewritten.
	 *
	 * @param string $data    Serialized data.
	 * @param int    $pos     Position (by reference; advanced past the value).
	 * @param array  $context Shared context (by reference).
	 * @param int    $level   Document nesting level.
	 * @param bool   $is_key  Whether the value is an array key / property name.
	 * @param int    $depth   Structure depth (recursion guard).
	 * @return string|null Rewritten token, null when the data is not valid.
	 */
	private static function rewrite_serialized_value( $data, &$pos, &$context, $level, $is_key, $depth ) {
		if ( $depth > 256 || ! isset( $data[ $pos ] ) ) {
			return null;
		}

		$type = $data[ $pos ];

		// Scalars, references and enums: copied byte for byte.
		if ( 'N' === $type ) {
			if ( 'N;' !== substr( $data, $pos, 2 ) ) {
				return null;
			}

			$pos += 2;

			return 'N;';
		}

		if ( in_array( $type, array( 'b', 'i', 'd', 'r', 'R' ), true ) ) {
			if ( ! preg_match( '/\G[bidrR]:[0-9A-Za-z+\-.]+;/', $data, $m, 0, $pos ) ) {
				return null;
			}

			$pos += strlen( $m[0] );

			return $m[0];
		}

		if ( 's' === $type ) {
			if ( ! preg_match( '/\Gs:(\d+):"/', $data, $m, 0, $pos ) ) {
				return null;
			}

			$length = (int) $m[1];
			$start  = $pos + strlen( $m[0] );

			if ( '";' !== substr( $data, $start + $length, 2 ) ) {
				return null;
			}

			$value = (string) substr( $data, $start, $length );

			if ( strlen( $value ) !== $length ) {
				return null;
			}

			$pos = $start + $length + 2;

			if ( ! $is_key ) {
				$value = self::transform_leaf( $value, $context, $level + 1 );
			}

			// The byte length is what unserialize() reads: recomputed here.
			return 's:' . strlen( $value ) . ':"' . $value . '";';
		}

		if ( 'a' === $type ) {
			if ( ! preg_match( '/\Ga:(\d+):\{/', $data, $m, 0, $pos ) ) {
				return null;
			}

			$count = (int) $m[1];
			$out   = $m[0];
			$pos  += strlen( $m[0] );

			for ( $i = 0; $i < $count; $i++ ) {
				$key = self::rewrite_serialized_value( $data, $pos, $context, $level, true, $depth + 1 );

				if ( null === $key || ! in_array( $key[0], array( 'i', 's' ), true ) ) {
					return null;
				}

				$value = self::rewrite_serialized_value( $data, $pos, $context, $level, false, $depth + 1 );

				if ( null === $value ) {
					return null;
				}

				$out .= $key . $value;
			}

			if ( ! isset( $data[ $pos ] ) || '}' !== $data[ $pos ] ) {
				return null;
			}

			++$pos;

			return $out . '}';
		}

		if ( 'O' === $type ) {
			if ( ! preg_match( '/\GO:(\d+):"([^"]*)":(\d+):\{/', $data, $m, 0, $pos ) || strlen( $m[2] ) !== (int) $m[1] ) {
				return null;
			}

			$count = (int) $m[3];
			$out   = $m[0];
			$pos  += strlen( $m[0] );

			for ( $i = 0; $i < $count; $i++ ) {
				// Property names (private and protected ones carry NUL bytes).
				$key = self::rewrite_serialized_value( $data, $pos, $context, $level, true, $depth + 1 );

				if ( null === $key || ! in_array( $key[0], array( 'i', 's' ), true ) ) {
					return null;
				}

				$value = self::rewrite_serialized_value( $data, $pos, $context, $level, false, $depth + 1 );

				if ( null === $value ) {
					return null;
				}

				$out .= $key . $value;
			}

			if ( ! isset( $data[ $pos ] ) || '}' !== $data[ $pos ] ) {
				return null;
			}

			++$pos;

			return $out . '}';
		}

		if ( 'C' === $type ) {
			// Custom-serialized object: an opaque payload, copied as it is.
			if ( ! preg_match( '/\GC:(\d+):"([^"]*)":(\d+):\{/', $data, $m, 0, $pos ) || strlen( $m[2] ) !== (int) $m[1] ) {
				return null;
			}

			$length = (int) $m[3];
			$start  = $pos + strlen( $m[0] );

			if ( ! isset( $data[ $start + $length ] ) || '}' !== $data[ $start + $length ] ) {
				return null;
			}

			$payload = (string) substr( $data, $start, $length );

			if ( self::mentions( $payload, $context['needles'] ) ) {
				$context['ok']     = false;
				$context['reason'] = 'custom_serialized_object';
			}

			$pos = $start + $length + 1;

			return $m[0] . $payload . '}';
		}

		if ( 'E' === $type ) {
			if ( ! preg_match( '/\GE:(\d+):"([^"]*)";/', $data, $m, 0, $pos ) || strlen( $m[2] ) !== (int) $m[1] ) {
				return null;
			}

			$pos += strlen( $m[0] );

			return $m[0];
		}

		return null;
	}

	/**
	 * Whether a string has the outline of a JSON object or array.
	 *
	 * @param string $text String.
	 * @return bool
	 */
	private static function looks_like_json( $text ) {
		$first = $text[0];
		$last  = substr( $text, -1 );

		return ( '{' === $first && '}' === $last ) || ( '[' === $first && ']' === $last );
	}

	/**
	 * Rewrite the string values of a JSON document.
	 *
	 * The document is only touched when decoding and re-encoding it
	 * unchanged reproduces the stored bytes exactly; that proves the
	 * encoder settings (escaped slashes, escaped Unicode) are the ones the
	 * value was written with, so the rewrite changes the hosts and nothing
	 * else.
	 *
	 * @param string $text    JSON text.
	 * @param array  $context Shared context (by reference).
	 * @param int    $level   Document nesting level.
	 * @return string|null New JSON text; null when the text is not handled
	 *                     as JSON (the caller then treats it as plain text,
	 *                     unless $context['ok'] was set to false).
	 */
	private static function rewrite_json( $text, &$context, $level ) {
		$decoded = json_decode( $text, false, 512 );

		if ( JSON_ERROR_NONE !== json_last_error() || ( ! is_array( $decoded ) && ! is_object( $decoded ) ) ) {
			return null;
		}

		$flags = JSON_PRESERVE_ZERO_FRACTION;

		if ( false === strpos( $text, '\\/' ) ) {
			$flags |= JSON_UNESCAPED_SLASHES;
		}

		if ( preg_match( '/[\x80-\xff]/', $text ) ) {
			$flags |= JSON_UNESCAPED_UNICODE;
		}

		$same = json_encode( $decoded, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- exact flags needed; wp_json_encode() would alter the data.

		if ( ! is_string( $same ) || $same !== $text ) {
			// Hand-formatted or differently encoded JSON. In collect mode
			// the decoded strings are still read; in replace mode a value
			// with a host in it is refused.
			if ( null === $context['needles'] ) {
				self::walk_json( $decoded, $context, $level );

				return $text;
			}

			if ( self::mentions( $text, $context['needles'] ) ) {
				$context['ok']     = false;
				$context['reason'] = 'json_round_trip';
			}

			return null;
		}

		$walked = self::walk_json( $decoded, $context, $level );

		if ( ! $context['ok'] ) {
			return null;
		}

		$encoded = json_encode( $walked, $flags ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- see above.

		if ( ! is_string( $encoded ) ) {
			$context['ok']     = false;
			$context['reason'] = 'json_encode_failed';

			return null;
		}

		return $encoded;
	}

	/**
	 * Apply the transformation to every string value of decoded JSON.
	 *
	 * @param mixed $node    Decoded node.
	 * @param array $context Shared context (by reference).
	 * @param int   $level   Document nesting level.
	 * @return mixed
	 */
	private static function walk_json( $node, &$context, $level ) {
		if ( is_string( $node ) ) {
			return self::transform_leaf( $node, $context, $level + 1 );
		}

		if ( is_array( $node ) ) {
			foreach ( $node as $key => $value ) {
				$node[ $key ] = self::walk_json( $value, $context, $level );
			}

			return $node;
		}

		if ( is_object( $node ) ) {
			foreach ( get_object_vars( $node ) as $key => $value ) {
				$node->{$key} = self::walk_json( $value, $context, $level );
			}
		}

		return $node;
	}

	// =====================================================================
	// The fix
	// =====================================================================

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private function table_exists( $table ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Development hosts from the latest completed scan's open
	 * staging_urls_in_meta issue.
	 *
	 * @return string[] Lower-case host names.
	 */
	public function get_hosts() {
		global $wpdb;

		if ( null !== $this->hosts ) {
			return $this->hosts;
		}

		$this->hosts = array();

		$issues_table = $wpdb->prefix . 'wtsa_issues';
		$scans_table  = $wpdb->prefix . 'wtsa_scans';

		if ( ! $this->table_exists( $issues_table ) || ! $this->table_exists( $scans_table ) ) {
			return $this->hosts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$scan_id = (int) $wpdb->get_var( "SELECT id FROM {$scans_table} WHERE status = 'completed' ORDER BY id DESC LIMIT 1" );

		if ( $scan_id <= 0 ) {
			return $this->hosts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT fix_type, details FROM {$issues_table} WHERE scan_id = %d AND issue_type = %s AND is_fixed = 0 AND ignored = 0 LIMIT 50",
				$scan_id,
				'staging_urls_in_meta'
			),
			ARRAY_A
		);

		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$hosts     = array();

		foreach ( (array) $rows as $row ) {
			if ( isset( $row['fix_type'] ) && 'auto' !== $row['fix_type'] ) {
				continue;
			}

			$details = json_decode( (string) $row['details'], true );

			if ( ! is_array( $details ) || empty( $details['hosts'] ) || ! is_array( $details['hosts'] ) ) {
				continue;
			}

			foreach ( $details['hosts'] as $host ) {
				$host = strtolower( trim( (string) $host ) );

				if ( '' === $host || $host === $site_host || ! preg_match( '/^[a-z0-9.\-]+$|^\[[0-9a-f:]+\]$/', $host ) ) {
					continue;
				}

				// A public IP address is another server, not a copy of this site.
				$ip = trim( $host, '[]' );
				if ( filter_var( $ip, FILTER_VALIDATE_IP ) && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					continue;
				}

				$hosts[ $host ] = true;
			}
		}

		$this->hosts = array_keys( $hosts );

		return $this->hosts;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return $this->backup->rows_table_exists() && ! empty( $this->get_hosts() );
	}

	/**
	 * Why the fix cannot run.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		if ( ! $this->backup->rows_table_exists() ) {
			return __( 'The backup table is missing, so these changes could not be undone. This fix stays disabled until the table can be created (deactivate and reactivate the plugin).', 'technical-site-auditor' );
		}

		return __( 'The latest scan found no development host in custom fields, page-builder data, widgets or the Customizer settings. Run a scan first; references in theme files have to be changed by hand.', 'technical-site-auditor' );
	}

	/**
	 * Scheme and host[:port] of the live site.
	 *
	 * @return array array( scheme, target ); target '' when unknown.
	 */
	private function live_address() {
		$home = wp_parse_url( home_url() );

		return array(
			isset( $home['scheme'] ) ? $home['scheme'] : 'https',
			( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ),
		);
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		if ( ! $this->can_apply() ) {
			return array(
				'success' => false,
				'message' => $this->get_cannot_apply_reason(),
			);
		}

		$hosts                  = $this->get_hosts();
		list( $scheme, $target ) = $this->live_address();

		if ( '' === $target ) {
			return array(
				'success' => false,
				'message' => __( 'The site address could not be read. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			sprintf(
				/* translators: %s: host names */
				__( 'Replaced staging hosts in custom fields, builder data and widgets: %s', 'technical-site-auditor' ),
				implode( ', ', $hosts )
			),
			array(
				'hosts' => $hosts,
				'count' => 0,
			),
			0,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id' => $backup_id,
				'hosts'     => $hosts,
				'count'     => 0,
			)
		);

		$deadline   = microtime( true ) + self::TIME_BUDGET;
		$updated    = 0;
		$skipped    = array();
		$capture_ok = true;
		$timed_out  = false;
		$post_ids   = array();

		// ------------------------------------------------------------ options
		foreach ( self::find_option_rows( $hosts, 200 ) as $row ) {
			if ( microtime( true ) >= $deadline ) {
				$timed_out = true;
				break;
			}

			$name = (string) $row['option_name'];
			$raw  = (string) $row['option_value'];

			if ( strlen( $raw ) > self::MAX_VALUE_BYTES ) {
				$skipped[] = $name;
				continue;
			}

			$result = self::replace_in_stored_value( $raw, $hosts, $scheme, $target );

			if ( ! $result['ok'] ) {
				$skipped[] = $name;
				continue;
			}

			if ( ! $result['changed'] ) {
				continue;
			}

			$stored = $this->backup->store_rows(
				$backup_id,
				'option',
				array(
					array(
						'option_name'  => $name,
						'option_value' => $raw,
						'fixed_md5'    => md5( $result['value'] ),
					),
				)
			);

			if ( is_wp_error( $stored ) ) {
				$capture_ok = false;
				break;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$written = $wpdb->update( $wpdb->options, array( 'option_value' => $result['value'] ), array( 'option_name' => $name ), array( '%s' ), array( '%s' ) );

			if ( false !== $written ) {
				self::flush_option_cache( $name );
				++$updated;
			}
		}

		// ---------------------------------------------------------- post meta
		$max_id = ( $capture_ok && ! $timed_out ) ? self::max_meta_id() : 0;
		$cursor = 0;

		while ( $capture_ok && ! $timed_out && $cursor < $max_id ) {
			if ( microtime( true ) >= $deadline ) {
				$timed_out = true;
				break;
			}

			$window_end = $cursor - ( $cursor % self::ID_WINDOW ) + self::ID_WINDOW;
			$rows       = self::find_meta_rows( $hosts, $cursor, $window_end, self::READ_CHUNK );

			if ( empty( $rows ) ) {
				$cursor = $window_end;
				continue;
			}

			foreach ( $rows as $row ) {
				$cursor = max( $cursor, (int) $row['meta_id'] );
				$raw    = (string) $row['meta_value'];
				$label  = (int) $row['post_id'] . ':' . $row['meta_key'];

				if ( strlen( $raw ) > self::MAX_VALUE_BYTES ) {
					$skipped[] = $label;
					continue;
				}

				$result = self::replace_in_stored_value( $raw, $hosts, $scheme, $target );

				if ( ! $result['ok'] ) {
					$skipped[] = $label;
					continue;
				}

				if ( ! $result['changed'] ) {
					continue;
				}

				$stored = $this->backup->store_rows(
					$backup_id,
					'post_meta',
					array(
						array(
							'meta_id'    => (int) $row['meta_id'],
							'post_id'    => (int) $row['post_id'],
							'meta_key'   => (string) $row['meta_key'],
							'meta_value' => $raw,
							'fixed_md5'  => md5( $result['value'] ),
						),
					)
				);

				if ( is_wp_error( $stored ) ) {
					$capture_ok = false;
					break 2;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$written = $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $result['value'] ), array( 'meta_id' => (int) $row['meta_id'] ), array( '%s' ), array( '%d' ) );

				if ( false !== $written ) {
					$post_ids[ (int) $row['post_id'] ] = true;
					++$updated;
				}

				if ( microtime( true ) >= $deadline ) {
					$timed_out = true;
					break 2;
				}
			}
		}

		foreach ( array_keys( $post_ids ) as $post_id ) {
			wp_cache_delete( $post_id, 'post_meta' );
			clean_post_cache( $post_id );
		}

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'hosts'            => $hosts,
				'count'            => $updated,
				'capture_complete' => $capture_ok,
			)
		);

		$skipped_text = '';

		if ( ! empty( $skipped ) ) {
			$skipped_text = ' ' . sprintf(
				/* translators: 1: number of rows, 2: list of rows (option names, or post ID:meta key). */
				__( '%1$d stored values were skipped because they could not be rewritten safely (unusual serialized or JSON data, or larger than 4 MB) and must be changed by hand: %2$s.', 'technical-site-auditor' ),
				count( $skipped ),
				implode( ', ', array_slice( $skipped, 0, 15 ) ) . ( count( $skipped ) > 15 ? ', …' : '' )
			);
		}

		if ( 0 === $updated ) {
			$this->backup->delete_backup( $backup_id );

			if ( ! $capture_ok ) {
				$message = __( 'Nothing was changed: the data could not be backed up first. No data was lost.', 'technical-site-auditor' );
			} else {
				$message = __( 'No custom field, builder data, widget or Customizer setting was changed.', 'technical-site-auditor' );
			}

			return array(
				'success' => false,
				'message' => $message . $skipped_text,
			);
		}

		$this->clear_builder_caches();

		$message = sprintf(
			/* translators: 1: number of rows, 2: host names, 3: site address */
			__( 'Replaced %2$s with %3$s in %1$d stored values (custom fields, menu links, builder data, widgets, Customizer settings). It can be undone from Fixes → Applied & history for 30 days. Regenerate your page builder\'s CSS, clear your caches and scan again.', 'technical-site-auditor' ),
			$updated,
			implode( ', ', $hosts ),
			home_url()
		);

		if ( ! $capture_ok ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the remaining values were left untouched. Run this fix again to continue.', 'technical-site-auditor' );
		} elseif ( $timed_out ) {
			$message .= ' ' . __( 'More values may contain these hosts; run this fix again to continue.', 'technical-site-auditor' );
		}

		$result = array(
			'success'   => true,
			'message'   => $message,
			'backup_id' => $backup_id,
		);

		// More work is left: the finding must stay open, or the next run is
		// refused with "the latest scan found no development host".
		if ( ! $capture_ok || $timed_out ) {
			$result['incomplete'] = true;
		}

		if ( '' !== $skipped_text ) {
			$result['warning'] = trim( $skipped_text );
		}

		return $result;
	}

	/**
	 * Drop the object-cache copies of an option written with a direct query.
	 *
	 * @param string $name Option name.
	 * @return void
	 */
	private static function flush_option_cache( $name ) {
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	/**
	 * Ask Elementor to rebuild its generated CSS (it holds image URLs).
	 *
	 * @return void
	 */
	private function clear_builder_caches() {
		try {
			if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) && method_exists( \Elementor\Plugin::$instance->files_manager, 'clear_cache' ) ) {
				\Elementor\Plugin::$instance->files_manager->clear_cache();
			}
		} catch ( Throwable $e ) {
			unset( $e );
		}
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data        Backup data.
	 * @param int   $fallback_backup_id Backup record ID.
	 * @return array
	 */
	public function revert( $backup_data, $fallback_backup_id = 0 ) {
		global $wpdb;

		$backup_id = isset( $backup_data['backup_id'] ) ? (int) $backup_data['backup_id'] : (int) $fallback_backup_id;

		if ( $backup_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		if ( 0 === $this->backup->count_rows( $backup_id ) ) {
			return array(
				'success' => false,
				'message' => __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		$restored = 0;
		$edited   = array();
		$failed   = 0;
		$post_ids = array();

		// Options.
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'option', $after_id, 200 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$data     = $row['data'];
				$name     = isset( $data['option_name'] ) ? (string) $data['option_name'] : '';

				if ( '' === $name || ! isset( $data['option_value'] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$current = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );

				if ( null === $current || (string) $current === (string) $data['option_value'] ) {
					continue; // Gone, or already the original.
				}

				if ( empty( $data['fixed_md5'] ) || md5( (string) $current ) !== $data['fixed_md5'] ) {
					// Changed since the fix: the old copy would wipe that.
					$edited[] = $name;
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$written = $wpdb->update( $wpdb->options, array( 'option_value' => (string) $data['option_value'] ), array( 'option_name' => $name ), array( '%s' ), array( '%s' ) );

				if ( false === $written ) {
					++$failed;
					continue;
				}

				self::flush_option_cache( $name );
				++$restored;
			}
		} while ( ! empty( $rows ) );

		// Post meta.
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, 'post_meta', $after_id, 200 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$data     = $row['data'];
				$meta_id  = isset( $data['meta_id'] ) ? (int) $data['meta_id'] : 0;

				if ( $meta_id <= 0 || ! isset( $data['meta_value'] ) ) {
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$current = $wpdb->get_row( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", $meta_id ), ARRAY_A );

				// The row is gone, or the ID now belongs to another field.
				if ( ! $current || (string) $current['meta_key'] !== (string) $data['meta_key'] || (int) $current['post_id'] !== (int) $data['post_id'] ) {
					continue;
				}

				if ( (string) $current['meta_value'] === (string) $data['meta_value'] ) {
					continue; // Already the original.
				}

				if ( empty( $data['fixed_md5'] ) || md5( (string) $current['meta_value'] ) !== $data['fixed_md5'] ) {
					$edited[] = (int) $data['post_id'] . ':' . $data['meta_key'];
					continue;
				}

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$written = $wpdb->update( $wpdb->postmeta, array( 'meta_value' => (string) $data['meta_value'] ), array( 'meta_id' => $meta_id ), array( '%s' ), array( '%d' ) );

				if ( false === $written ) {
					++$failed;
					continue;
				}

				$post_ids[ (int) $data['post_id'] ] = true;
				++$restored;
			}
		} while ( ! empty( $rows ) );

		foreach ( array_keys( $post_ids ) as $post_id ) {
			wp_cache_delete( $post_id, 'post_meta' );
			clean_post_cache( $post_id );
		}

		if ( $restored > 0 ) {
			$this->clear_builder_caches();
		}

		$message = sprintf(
			/* translators: %d: number of stored values */
			__( 'Restored the previous value of %d custom fields and settings.', 'technical-site-auditor' ),
			$restored
		);

		if ( ! empty( $edited ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: list of rows (option names, or post ID:meta key). */
				__( 'These were changed after the fix and were left as they are, so those changes are kept: %s.', 'technical-site-auditor' ),
				implode( ', ', array_slice( $edited, 0, 20 ) ) . ( count( $edited ) > 20 ? ', …' : '' )
			);
		}

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of stored values */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		}

		return array(
			'success' => 0 === $failed,
			'message' => $message,
		);
	}
}
