<?php
/**
 * Fix Mixed Content in DB Fixer.
 *
 * Rewrites this site's own http:// URLs to https:// in the database.
 * Split from class-fixer-content-links.php in 3.3 (free; the redirect-link
 * fixer is Pro and lives in class-fixer-update-redirect-links.php).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Fix_Mixed_Content_In_DB class.
 *
 * Rewrites this site's own http:// URLs to https:// in the database.
 *
 * Covers three places:
 *
 *  - wp_posts.post_content / post_excerpt - plain text, replaced as text.
 *  - wp_postmeta.meta_value               - serialization aware.
 *  - wp_options.option_value              - serialization aware, with an
 *                                           exclusion list (see
 *                                           get_protected_option_names()).
 *
 * Serialization awareness is the whole point of this class. A blind SQL
 * REPLACE() of "http://" with "https://" grows every match by one byte while
 * leaving the s:<length>: prefixes of a PHP-serialized value untouched, so the
 * value stops unserializing and WordPress silently reads it as empty - which
 * is how widgets and theme_mods used to disappear. Here each candidate row is
 * read, unserialized, walked, and re-serialized by PHP, so the length prefixes
 * are always recomputed.
 *
 * Host-boundary safe: "http://example.com" is only replaced where the host
 * ends - followed by / ? # :, by a character that cannot continue a host
 * name (a quote, whitespace, <, ...) or by the end of the value - so
 * http://example.com.au and http://example.com-shop.net are never touched
 * (see replace_url()).
 *
 * Revert puts a row back only while it still holds exactly what this fix
 * wrote; a row edited since is reverse-replaced (https -> http for this
 * site's host) instead, so later edits are kept.
 *
 * (Until 3.3 a second class, WTSA_Fixer_Mixed_Content / fix_mixed_content,
 * did the same for post content only. It was removed; this is the one fix.)
 */
class WTSA_Fixer_Fix_Mixed_Content_In_DB extends WTSA_Fixer_Base {

	/**
	 * Rows processed per invocation (posts + post meta + options combined).
	 *
	 * @var int
	 */
	const BATCH_SIZE = 100;

	/**
	 * Rows read from the database in a single SELECT.
	 *
	 * @var int
	 */
	const READ_CHUNK = 50;

	/**
	 * Option holding the batching cursor.
	 *
	 * Progress has to survive between invocations: rows this fix refuses to
	 * rewrite (PHP objects, JSON) keep matching the LIKE query forever, so
	 * "how much is left" cannot be answered by counting matches alone without
	 * telling the user to run the fix again for eternity.
	 *
	 * @var string
	 */
	const PROGRESS_OPTION = 'wtsa_mixed_content_db_progress';

	/**
	 * Maximum nesting depth the value walker will descend.
	 *
	 * @var int
	 */
	const MAX_DEPTH = 20;

	/**
	 * Per-request cache of the remaining-row counts.
	 *
	 * @var array|null
	 */
	private $remaining_cache = null;

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'fix_mixed_content_db';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Fix HTTP URLs In The Database', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Rewrite this site\'s own http:// URLs to https:// in post content and excerpts, post meta and options. Only exact matches of this site\'s address are changed (http://example.com is not mistaken for http://example.com.au). Serialized values are unserialized, rewritten and re-serialized so their length prefixes stay correct. Rows holding PHP objects or JSON are left untouched, and siteurl, home, cron, transients and this plugin\'s own options are never rewritten. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
	}

	/**
	 * Get category.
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
		// The assets checker reports http:// resources on https:// pages
		// (3.3). It downgrades the issue to guided when none of them are on
		// this site or the site address is still http://, so the Fix button
		// only appears where this rewrite can help.
		return array( 'mixed_content' );
	}

	/**
	 * A one-time content rewrite, not a toggle (never "active").
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card (moved here from the base class table).
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * This can be reverted (row-level backup, 30-day window).
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Replace this site's http:// URL, but only where the host ends.
	 *
	 * The match must be followed by "/", "?", "#", ":", a character that
	 * cannot continue a host name or path segment, or the end of the string.
	 * A "." only counts as the end when no host character follows it (the
	 * full stop after a URL in a sentence). Case-insensitive, like the LIKE
	 * pre-filter.
	 *
	 * @param string $subject Text.
	 * @param string $search  URL to replace (http://host[/path]).
	 * @param string $replace Replacement URL.
	 * @return string
	 */
	public static function replace_url( $subject, $search, $replace ) {
		if ( ! is_string( $subject ) || '' === $subject || '' === $search || false === stripos( $subject, $search ) ) {
			return $subject;
		}

		$pattern = '~' . preg_quote( $search, '~' ) . '(?![A-Za-z0-9_\-:]|\.[A-Za-z0-9])~i';
		$result  = preg_replace_callback(
			$pattern,
			function () use ( $replace ) {
				return $replace;
			},
			$subject
		);

		return null === $result ? $subject : $result;
	}

	// =====================================================================
	// Scope
	// =====================================================================

	/**
	 * Post statuses that are rewritten.
	 *
	 * 'inherit' is deliberately absent: it would pull in revisions and
	 * attachment posts, and rewriting a revision changes history.
	 *
	 * @return array
	 */
	private static function get_post_statuses() {
		return array( 'publish', 'future', 'draft', 'pending', 'private' );
	}

	/**
	 * Options that must never be rewritten (exact names).
	 *
	 * @return array
	 */
	private static function get_protected_option_names() {
		return array(
			// The WordPress and site addresses. Rewriting them here would move
			// the entire site to https:// behind the administrator's back,
			// skipping every check Settings -> General performs - and locking
			// everyone out if the certificate is not actually working yet.
			// Switching the site to HTTPS is a decision, not a side effect of
			// a content fix.
			'siteurl',
			'home',

			// The WP-Cron event array. Its second-level keys are md5 hashes of
			// the serialized event arguments. Changing a URL inside those
			// arguments does not change the hash, so the event ends up filed
			// under a key that no longer describes it: WordPress then either
			// re-schedules a duplicate or can never unschedule the original.
			'cron',

			// Generated rewrite rules - regular expressions, not URLs. The
			// array is rebuilt from the permalink settings whenever it is
			// flushed, so rewriting it buys nothing and a mangled pattern
			// would break routing.
			'rewrite_rules',
		);
	}

	/**
	 * Option name prefixes that must never be rewritten.
	 *
	 * @return array
	 */
	private static function get_protected_option_prefixes() {
		return array(
			// Transients are caches. Each one is stored as a pair of rows
			// (_transient_x and _transient_timeout_x) that are written and
			// expired together; rewriting the value row alone is both
			// pointless - the cache regenerates on its own - and a way to
			// leave a stale pair behind. The timeout rows are covered by the
			// same prefix.
			'_transient_',
			'_site_transient_',

			// This plugin's own options: settings, optimizer state, scan
			// bookkeeping and the progress cursor this very run is writing.
			// Rewriting them mid-run could corrupt the fix's own undo record.
			'wtsa_',
		);
	}

	/**
	 * Whether an option name is on the protected list.
	 *
	 * The SQL queries already filter these out; this is the belt-and-braces
	 * check performed again immediately before a row is written.
	 *
	 * @param string $option_name Option name.
	 * @return bool True when the option must not be touched.
	 */
	private static function is_protected_option( $option_name ) {
		if ( in_array( $option_name, self::get_protected_option_names(), true ) ) {
			return true;
		}

		foreach ( self::get_protected_option_prefixes() as $prefix ) {
			if ( 0 === strpos( $option_name, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * SQL fragment excluding the protected options.
	 *
	 * Returns placeholders plus their arguments rather than a pre-prepared
	 * string: the fragment is embedded in a larger query, and feeding an
	 * already-prepared LIKE pattern (which contains a literal '%') back into
	 * $wpdb->prepare() is exactly the kind of double-preparation wpdb warns
	 * about.
	 *
	 * @return array { @type string $sql SQL starting with ' AND '. @type array $args Arguments. }
	 */
	private function get_option_exclusion_clause() {
		global $wpdb;

		$names = self::get_protected_option_names();

		$sql  = ' AND option_name NOT IN (' . implode( ', ', array_fill( 0, count( $names ), '%s' ) ) . ')';
		$args = $names;

		foreach ( self::get_protected_option_prefixes() as $prefix ) {
			$sql   .= ' AND option_name NOT LIKE %s';
			$args[] = $wpdb->esc_like( $prefix ) . '%';
		}

		return array(
			'sql'  => $sql,
			'args' => $args,
		);
	}

	/**
	 * The URL pair this fix rewrites.
	 *
	 * Only the plain form is handled. Escaped forms (http:\/\/ inside JSON,
	 * or percent-encoded URLs inside query strings) are deliberately not
	 * matched, because rewriting half of an encoded document is worse than
	 * rewriting none of it.
	 *
	 * @return array { @type string $search, @type string $replace }
	 */
	private function get_url_pair() {
		$https = home_url();
		$http  = preg_replace( '#^https://#i', 'http://', $https );

		return array(
			'search'  => $http,
			'replace' => $https,
		);
	}

	/**
	 * Whether the stored site address is itself https://.
	 *
	 * is_ssl() only describes the CURRENT request. Under FORCE_SSL_ADMIN or
	 * behind a TLS-terminating proxy the admin runs over https while
	 * home_url() is still http://, and then get_url_pair() returns a search
	 * and a replacement that are the same string: the sweep would walk every
	 * matching row, change nothing, advance the cursor and still report a
	 * result. The address in Settings -> General is what has to change first.
	 *
	 * @return bool
	 */
	private function site_address_is_https() {
		$pair = $this->get_url_pair();

		return $pair['search'] !== $pair['replace'];
	}

	// =====================================================================
	// Progress cursor
	// =====================================================================

	/**
	 * Read the batching cursor.
	 *
	 * Two sets of skip counters are kept, and the difference matters:
	 *
	 *  - skip_*      count the rows refused by the sweep CURRENTLY in
	 *                progress. They are reset when that sweep finishes.
	 *  - last_skip_* are what the last COMPLETED sweep refused. They survive
	 *                the cursor reset, and they are what tells a fresh sweep
	 *                how many of the rows still matching the search are ones
	 *                already known to be unrewritable - without that count the
	 *                fix would offer itself forever over the same rows.
	 *
	 * @return array
	 */
	private function get_progress() {
		$defaults = array(
			'post'             => 0,
			'post_meta'        => 0,
			'option'           => 0,
			'skip_object'      => 0,
			'skip_json'        => 0,
			'skip_other'       => 0,
			'skip_nomatch'     => 0,
			'last_skip_object' => 0,
			'last_skip_json'   => 0,
			'last_skip_other'  => 0,
			'last_skip_nomatch' => 0,
		);

		$progress = get_option( self::PROGRESS_OPTION, array() );

		if ( ! is_array( $progress ) ) {
			return $defaults;
		}

		$progress = array_merge( $defaults, $progress );

		foreach ( $progress as $key => $value ) {
			$progress[ $key ] = max( 0, (int) $value );
		}

		return $progress;
	}

	/**
	 * Persist the batching cursor.
	 *
	 * @param array $progress Progress data.
	 * @return void
	 */
	private function save_progress( array $progress ) {
		update_option( self::PROGRESS_OPTION, $progress, false );
	}

	/**
	 * Count the rows still ahead of the cursor.
	 *
	 * @param array $progress Progress data.
	 * @return array { @type int $post, @type int $post_meta, @type int $option, @type int $total }
	 */
	private function count_remaining( array $progress ) {
		global $wpdb;

		$pair = $this->get_url_pair();
		$like = '%' . $wpdb->esc_like( $pair['search'] ) . '%';

		$statuses     = self::get_post_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$wpdb->posts}
				WHERE ID > %d
				AND post_status IN ({$placeholders})
				AND ( post_content LIKE %s OR post_excerpt LIKE %s )",
				array_merge( array( $progress['post'] ), $statuses, array( $like, $like ) )
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_id > %d AND meta_value LIKE %s",
				$progress['post_meta'],
				$like
			)
		);

		$exclusion = $this->get_option_exclusion_clause();

		// $exclusion['sql'] holds placeholders only; its values are $exclusion['args'].
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$options = (int) $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM {$wpdb->options}
				WHERE option_id > %d AND option_value LIKE %s" . $exclusion['sql'],
				array_merge( array( $progress['option'], $like ), $exclusion['args'] )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

		$total = $posts + $meta + $options;

		// 'total' is every row still matching ahead of the cursor. 'actionable'
		// is how many of those are worth another pass.
		//
		// Mid-sweep the cursor is past the refused rows, so everything ahead is
		// unexamined and the two are equal. Once a sweep completes the cursor
		// goes back to 0 and the rows it refused match again - subtracting the
		// completed sweep's skip count is what stops the fix from offering
		// itself forever over rows it has already decided it cannot touch,
		// while still noticing content added later.
		$actionable = $total;

		if ( 0 === $progress['post'] && 0 === $progress['post_meta'] && 0 === $progress['option'] ) {
			// last_skip_nomatch: rows the LIKE pre-filter matches but that only
			// hold look-alike hosts (http://example.com.au) - nothing to do.
			$known_unrewritable = $progress['last_skip_object'] + $progress['last_skip_json'] + $progress['last_skip_other'] + $progress['last_skip_nomatch'];
			$actionable         = max( 0, $total - $known_unrewritable );
		}

		return array(
			'post'       => $posts,
			'post_meta'  => $meta,
			'option'     => $options,
			'total'      => $total,
			'actionable' => $actionable,
		);
	}

	/**
	 * Remaining counts, cached for this request.
	 *
	 * @return array
	 */
	private function get_remaining() {
		if ( null === $this->remaining_cache ) {
			$this->remaining_cache = $this->count_remaining( $this->get_progress() );
		}

		return $this->remaining_cache;
	}

	// =====================================================================
	// Status
	// =====================================================================

	/**
	 * Check if the fix can be applied.
	 *
	 * @return bool
	 */
	public function can_apply() {
		// No is_ssl() here: it describes the current request only (false in
		// WP-CLI and cron, and behind a TLS-terminating proxy without the
		// right header). The stored site address is what decides it.
		if ( ! $this->site_address_is_https() ) {
			return false;
		}

		// Without the row-backup table nothing written here could be undone,
		// and this fix rewrites live content. Refuse rather than discover it
		// after the fact.
		if ( ! $this->backup->rows_table_exists() ) {
			return false;
		}

		$remaining = $this->get_remaining();

		return $remaining['actionable'] > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		if ( ! $this->site_address_is_https() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'The site address is still http:// under Settings → General, so there is nothing for this fix to rewrite. Change the WordPress Address and Site Address to https:// first, then run this fix.', 'technical-site-auditor' ),
			);
		}

		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'can_apply' => false,
				'reason'    => __( 'The backup table is missing, so this fix could not be undone — it is disabled until the table can be created.', 'technical-site-auditor' ),
			);
		}

		$remaining = $this->get_remaining();

		if ( $remaining['actionable'] < 1 ) {
			$progress = $this->get_progress();
			$skipped  = $progress['last_skip_object'] + $progress['last_skip_json'] + $progress['last_skip_other']
				+ $progress['skip_object'] + $progress['skip_json'] + $progress['skip_other'];

			if ( $skipped > 0 ) {
				return array(
					'can_apply' => false,
					'reason'    => sprintf(
						/* translators: %d: number of rows that were left untouched */
						_n(
							'Everything that can be rewritten safely has been; %d row was left untouched and needs a manual review',
							'Everything that can be rewritten safely has been; %d rows were left untouched and need a manual review',
							$skipped,
							'technical-site-auditor'
						),
						$skipped
					),
				);
			}

			return array(
				'can_apply' => false,
				'reason'    => __( 'No http:// addresses of this site were found in posts, post meta or options. Mixed content that is still reported comes from other sites, or from theme or plugin files: change those where they are set (see the instructions under the issue).', 'technical-site-auditor' ),
			);
		}

		return array(
			'can_apply' => true,
			'reason'    => sprintf(
				/* translators: 1: number of post rows, 2: number of post meta rows, 3: number of option rows */
				__( '%1$d posts, %2$d post meta values and %3$d options contain http:// URLs of this site', 'technical-site-auditor' ),
				$remaining['post'],
				$remaining['post_meta'],
				$remaining['option']
			),
		);
	}

	// =====================================================================
	// The serialization-aware walker
	// =====================================================================

	/**
	 * Rewrite a single stored database value.
	 *
	 * The value is the exact bytes of the column. When it is serialized it is
	 * unserialized, walked and serialized again, so PHP recomputes every
	 * s:<length>: prefix. When it is not serialized it is replaced as plain
	 * text. Nothing is written when the row is skipped.
	 *
	 * @param string $raw     Raw column value.
	 * @param string $search  URL to replace.
	 * @param string $replace Replacement URL.
	 * @return array {
	 *     @type bool   $changed Whether the returned value differs from the input.
	 *     @type string $value   Value to write back (the input when unchanged).
	 *     @type bool   $skipped Whether the row was refused.
	 *     @type string $reason  One of the reasons listed by get_skip_reasons(),
	 *                           or '' when not skipped.
	 * }
	 */
	public static function rewrite_value( $raw, $search, $replace ) {
		$out = array(
			'changed' => false,
			'value'   => $raw,
			'skipped' => false,
			'reason'  => '',
		);

		if ( ! is_string( $raw ) || '' === $raw || '' === $search ) {
			return $out;
		}

		// Cheap gate: a row that does not contain the URL at all is never
		// unserialized, so it can never be damaged.
		if ( false === stripos( $raw, $search ) ) {
			return $out;
		}

		$state = array(
			'skip'   => false,
			'reason' => '',
		);

		$value = self::replace_in_value( $raw, $search, $replace, 0, $state );

		if ( $state['skip'] ) {
			$out['skipped'] = true;
			$out['reason']  = $state['reason'];

			return $out;
		}

		if ( ! is_string( $value ) ) {
			// A string input always walks back out as a string; anything else
			// means the walk went wrong, so the row is left alone.
			$out['skipped'] = true;
			$out['reason']  = 'unserialize';

			return $out;
		}

		// Post-condition. A value that was stored serialized must still be
		// serialized, must still unserialize, and must still have the same
		// shape after the rewrite. Anything else is discarded: the row is left
		// byte-identical and reported as skipped, so a broken rewrite surfaces
		// in the report instead of being written to the database.
		if ( $value !== $raw && is_serialized( $raw ) && ! self::verify_serialized_rewrite( $raw, $value ) ) {
			$out['skipped'] = true;
			$out['reason']  = 'roundtrip';

			return $out;
		}

		$out['value']   = $value;
		$out['changed'] = ( $value !== $raw );

		return $out;
	}

	/**
	 * Skip reasons this fix can record, in the order they are reported.
	 *
	 * @return array
	 */
	public static function get_skip_reasons() {
		return array(
			// A PHP object that cannot be rebuilt from a property walk.
			'object',
			// A JSON document, where the same URL may also appear escaped.
			'json',
			// R:/r: back references into the same structure.
			'reference',
			// Nested deeper than MAX_DEPTH.
			'depth',
			// unserialize() failed: the stored value is already damaged.
			'unserialize',
			// Serialized payload carrying whitespace padding, which a plain
			// byte replace would corrupt and is_serialized_value() does not
			// catch on its own.
			'padded',
			// The rewritten value failed the pre-write round-trip check.
			'roundtrip',
			// A PCRE error stopped the safety scan (fail closed).
			'scan',
			// Buckets recorded by earlier versions of this fix.
			'other',
		);
	}

	/**
	 * Verify a rewritten serialized value before it is allowed to be written.
	 *
	 * Checks, in order: the surrounding whitespace is unchanged, the rewritten
	 * core is still serialized, both sides unserialize, and the two structures
	 * have the same shape (same type, same keys, same count, recursively -
	 * including through nested double-serialized layers).
	 *
	 * @param string $original  Original stored value.
	 * @param mixed  $rewritten Candidate replacement.
	 * @return bool True when the rewrite is safe to write.
	 */
	public static function verify_serialized_rewrite( $original, $rewritten ) {
		if ( ! is_string( $original ) || ! is_string( $rewritten ) ) {
			return false;
		}

		if ( $original === $rewritten ) {
			return true;
		}

		$before = self::split_surrounding_whitespace( $original );
		$after  = self::split_surrounding_whitespace( $rewritten );

		if ( $before['prefix'] !== $after['prefix'] || $before['suffix'] !== $after['suffix'] ) {
			return false;
		}

		if ( ! is_serialized( $after['core'] ) ) {
			return false;
		}

		$old = @unserialize( $before['core'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $old && 'b:0;' !== $before['core'] ) {
			return false;
		}

		$new = @unserialize( $after['core'] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $new && 'b:0;' !== $after['core'] ) {
			return false;
		}

		return self::same_shape( $old, $new, 0 );
	}

	/**
	 * Whether two unserialized structures have the same shape.
	 *
	 * Only string *contents* are allowed to differ - that is the whole point of
	 * the rewrite. Types, array keys, key order, counts, object classes and
	 * every non-string scalar must be identical, and a string that was itself
	 * serialized must still be serialized to the same shape.
	 *
	 * @param mixed $before Structure before the rewrite.
	 * @param mixed $after  Structure after the rewrite.
	 * @param int   $depth  Current recursion depth.
	 * @return bool True when the shapes match.
	 */
	private static function same_shape( $before, $after, $depth ) {
		if ( $depth > ( self::MAX_DEPTH + 2 ) ) {
			// Deeper than the walker is allowed to go, so this cannot be a
			// structure the walker produced. Fail closed.
			return false;
		}

		if ( is_array( $before ) ) {
			if ( ! is_array( $after ) || count( $before ) !== count( $after ) ) {
				return false;
			}

			if ( array_keys( $before ) !== array_keys( $after ) ) {
				return false;
			}

			foreach ( $before as $key => $item ) {
				if ( ! self::same_shape( $item, $after[ $key ], $depth + 1 ) ) {
					return false;
				}
			}

			return true;
		}

		if ( is_object( $before ) ) {
			if ( ! is_object( $after ) || get_class( $before ) !== get_class( $after ) ) {
				return false;
			}

			$old_vars = get_object_vars( $before );
			$new_vars = get_object_vars( $after );

			if ( count( $old_vars ) !== count( $new_vars ) || array_keys( $old_vars ) !== array_keys( $new_vars ) ) {
				return false;
			}

			foreach ( $old_vars as $key => $item ) {
				if ( ! self::same_shape( $item, $new_vars[ $key ], $depth + 1 ) ) {
					return false;
				}
			}

			return true;
		}

		if ( is_string( $before ) ) {
			if ( ! is_string( $after ) ) {
				return false;
			}

			if ( ! is_serialized( $before ) ) {
				// A plain string must not have turned into a serialized one.
				return ! is_serialized( $after );
			}

			if ( ! is_serialized( $after ) ) {
				return false;
			}

			$old_core = trim( $before );
			$new_core = trim( $after );

			$old = @unserialize( $old_core ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged
			$new = @unserialize( $new_core ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged

			if ( false === $old && 'b:0;' !== $old_core ) {
				return false;
			}

			if ( false === $new && 'b:0;' !== $new_core ) {
				return false;
			}

			return self::same_shape( $old, $new, $depth + 1 );
		}

		if ( null === $before ) {
			return null === $after;
		}

		if ( is_bool( $before ) ) {
			return is_bool( $after ) && $before === $after;
		}

		if ( is_int( $before ) ) {
			return is_int( $after ) && $before === $after;
		}

		if ( is_float( $before ) ) {
			if ( ! is_float( $after ) ) {
				return false;
			}

			if ( is_nan( $before ) || is_nan( $after ) ) {
				return is_nan( $before ) && is_nan( $after );
			}

			return $before === $after;
		}

		// Resources and anything else unexpected: fail closed.
		return false;
	}

	/**
	 * Split a stored value into leading whitespace, core, and trailing whitespace.
	 *
	 * A value that survived a mysqldump round trip or a migration tool can carry
	 * padding around the serialized payload. is_serialized() trims internally and
	 * accepts it, so the padding has to be separated before the core can be
	 * unserialized - and preserved, so the round-trip check can prove the rewrite
	 * did not silently move or drop it.
	 *
	 * @param string $value Stored value.
	 * @return array {
	 *     @type string $prefix Leading whitespace ('' when none).
	 *     @type string $core   The value with surrounding whitespace removed.
	 *     @type string $suffix Trailing whitespace ('' when none).
	 * }
	 */
	private static function split_surrounding_whitespace( $value ) {
		if ( ! is_string( $value ) ) {
			return array(
				'prefix' => '',
				'core'   => '',
				'suffix' => '',
			);
		}

		$core = trim( $value );

		if ( '' === $core ) {
			// All whitespace: treat the whole value as the prefix so that a
			// rewrite which changed it cannot pass the comparison.
			return array(
				'prefix' => $value,
				'core'   => '',
				'suffix' => '',
			);
		}

		$start = strpos( $value, $core );

		if ( false === $start ) {
			// Cannot happen for a trimmed substring, but fail closed rather
			// than hand back a split that does not reassemble.
			return array(
				'prefix' => $value,
				'core'   => '',
				'suffix' => '',
			);
		}

		return array(
			'prefix' => substr( $value, 0, $start ),
			'core'   => $core,
			'suffix' => substr( $value, $start + strlen( $core ) ),
		);
	}

	/**
	 * Reason a serialized string must not be walked, or '' when it is safe.
	 *
	 * The serialized *string* is inspected instead of unserializing it first,
	 * because unserializing is itself the dangerous step: an unknown class
	 * comes back as __PHP_Incomplete_Class and re-serializes into garbage, and
	 * a known one runs its __wakeup()/__unserialize() hook.
	 *
	 * The patterns can also match a URL-like substring inside a string value,
	 * which only ever causes a false *skip* - the conservative direction.
	 *
	 * @param string $raw Serialized string.
	 * @return string Skip reason, or '' when safe.
	 */
	public static function unsafe_reason( $raw ) {
		// Objects. Only stdClass is walked: any other class may carry
		// private/protected properties (which get_object_vars() cannot reach
		// from outside), a __wakeup()/__unserialize() hook, or a custom
		// __serialize() payload - none of which survive being rebuilt from a
		// property walk.
		//
		// Every preg_* result below is tested against false separately from 0.
		// A PCRE failure (backtrack limit on a very large payload, for
		// instance) returns false, and reading that as "no match" would call
		// an unscanned value safe - the one direction this function must
		// never fail in. It fails closed instead: an unscannable value is
		// unsafe.
		$found = preg_match_all( '/(?:^|[;{])O:\d+:"([^"]*)":/', $raw, $matches );

		if ( false === $found ) {
			return 'scan';
		}

		if ( $found ) {
			foreach ( $matches[1] as $class_name ) {
				if ( 'stdClass' !== $class_name ) {
					return 'object';
				}
			}
		}

		// C: is the legacy Serializable payload format and E: is a backed
		// enum. Neither can be reconstructed from a property walk.
		$found = preg_match( '/(?:^|[;{])[CE]:\d+:"/', $raw );

		if ( false === $found ) {
			return 'scan';
		}

		if ( $found ) {
			return 'object';
		}

		// R:/r: are back references into the same structure. unserialize()
		// turns them into shared PHP references and serialize() would write a
		// structurally different (if equivalent) value - a change this fix has
		// no business making.
		$found = preg_match( '/(?:^|[;{])[Rr]:\d+;/', $raw );

		if ( false === $found ) {
			return 'scan';
		}

		if ( $found ) {
			return 'reference';
		}

		return '';
	}

	/**
	 * Recursively replace a URL in every string leaf of a value.
	 *
	 * Rules:
	 *  - arrays        : every value is walked; keys are left alone, because
	 *                    changing a key changes what the entry means.
	 *  - stdClass      : every property is walked.
	 *  - other objects : the whole row is skipped.
	 *  - int/float/    : returned untouched, so the type survives the round
	 *    bool/null       trip.
	 *  - serialized    : unserialized, walked, serialized again (this is what
	 *    strings         keeps the length prefixes correct, and what makes
	 *                    double-serialized values work).
	 *  - JSON strings  : the whole row is skipped when the URL appears inside
	 *                    one, because the same URL may also be present in an
	 *                    escaped form the plain replacement would miss.
	 *  - other strings : host-boundary safe replace_url().
	 *
	 * @param mixed  $value   Value to walk.
	 * @param string $search  URL to replace.
	 * @param string $replace Replacement URL.
	 * @param int    $depth   Current recursion depth.
	 * @param array  $state   Walk state, by reference: 'skip' and 'reason'.
	 * @return mixed Rewritten value (unchanged when the walk was aborted).
	 */
	public static function replace_in_value( $value, $search, $replace, $depth, &$state ) {
		if ( ! empty( $state['skip'] ) ) {
			return $value;
		}

		if ( $depth > self::MAX_DEPTH ) {
			$state['skip']   = true;
			$state['reason'] = 'depth';

			return $value;
		}

		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::replace_in_value( $item, $search, $replace, $depth + 1, $state );

				if ( $state['skip'] ) {
					return $value;
				}
			}

			return $value;
		}

		if ( $value instanceof stdClass ) {
			foreach ( get_object_vars( $value ) as $key => $item ) {
				$value->{$key} = self::replace_in_value( $item, $search, $replace, $depth + 1, $state );

				if ( $state['skip'] ) {
					return $value;
				}
			}

			return $value;
		}

		if ( is_object( $value ) ) {
			// unsafe_reason() screens these out before unserializing; this arm
			// only fires if something slipped past it.
			$state['skip']   = true;
			$state['reason'] = 'object';

			return $value;
		}

		if ( ! is_string( $value ) ) {
			// Integers, floats, booleans and null pass through untouched, so
			// their type is preserved exactly.
			return $value;
		}

		if ( self::is_serialized_value( $value ) ) {
			$reason = self::unsafe_reason( $value );

			if ( '' !== $reason ) {
				$state['skip']   = true;
				$state['reason'] = $reason;

				return $value;
			}

			$inner = maybe_unserialize( $value );

			// maybe_unserialize() returns false when unserialize() fails, so a
			// false that is not the serialized form of false means the value
			// is damaged already. Refuse rather than guess.
			if ( false === $inner && 'b:0;' !== $value ) {
				$state['skip']   = true;
				$state['reason'] = 'unserialize';

				return $value;
			}

			$inner = self::replace_in_value( $inner, $search, $replace, $depth + 1, $state );

			if ( $state['skip'] ) {
				return $value;
			}

			// serialize(), not maybe_serialize(): a value that was stored
			// serialized must come back serialized even when it unserializes
			// to a plain scalar, or the round trip would silently rewrite
			// s:5:"hello"; into hello.
			return serialize( $inner ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		}

		if ( false === stripos( $value, $search ) ) {
			return $value;
		}

		// A serialized payload carrying surrounding whitespace (a mysqldump
		// round trip or a migration tool is enough) fails the strict
		// is_serialized_value() test above, because that one demands the value
		// equal its own trimmed form. is_serialized() does not: it trims
		// internally. Without this guard such a value would reach the plain
		// str_replace() below and get its length prefixes rewritten - exactly
		// the corruption this whole fix exists to prevent. Refuse it instead.
		if ( is_serialized( $value ) ) {
			$state['skip']   = true;
			$state['reason'] = 'padded';

			return $value;
		}

		if ( self::looks_like_json( $value ) ) {
			$state['skip']   = true;
			$state['reason'] = 'json';

			return $value;
		}

		return self::replace_url( $value, $search, $replace );
	}

	/**
	 * Whether a string is a serialized value this fix is willing to unpack.
	 *
	 * maybe_unserialize() trims its input, which would silently drop
	 * surrounding whitespace on the way back out, so a value that is not equal
	 * to its own trimmed form is treated as plain text.
	 *
	 * @param mixed $value Value to test.
	 * @return bool True when the value is serialized.
	 */
	private static function is_serialized_value( $value ) {
		return is_string( $value ) && trim( $value ) === $value && is_serialized( $value );
	}

	/**
	 * Whether a string is a JSON object or array.
	 *
	 * Serialized PHP never starts with '{' or '[', so this can never
	 * misclassify a serialized value.
	 *
	 * @param string $value Value to test.
	 * @return bool True when the string parses as JSON.
	 */
	private static function looks_like_json( $value ) {
		$trimmed = ltrim( $value );

		if ( '' === $trimmed || ( '{' !== $trimmed[0] && '[' !== $trimmed[0] ) ) {
			return false;
		}

		json_decode( $trimmed );

		return JSON_ERROR_NONE === json_last_error();
	}

	// =====================================================================
	// Apply
	// =====================================================================

	/**
	 * Apply the fix.
	 *
	 * Processes at most BATCH_SIZE rows per invocation, in a stable order
	 * (posts, then post meta, then options, each by ascending primary key).
	 * Every batch is captured into the row-level backup BEFORE it is written,
	 * so nothing is ever modified that could not be restored.
	 *
	 * Capture state lives in the backup record's original_data: 'backup_id'
	 * (written immediately after the record is created), 'capture_complete'
	 * and 'captured_through'. When a capture fails mid-run the rows already
	 * captured are kept - they are the only backup of what was already
	 * written - and the run stops before touching anything unbacked.
	 *
	 * @return array
	 */
	public function apply() {
		wp_raise_memory_limit( 'admin' );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}

		if ( ! $this->backup->rows_table_exists() ) {
			return array(
				'success' => false,
				'message' => __( 'The backup table is missing, so these changes could not be undone. Nothing was rewritten.', 'technical-site-auditor' ),
			);
		}

		// Refuse before anything is created. With an http:// site address the
		// search and the replacement are the same string, so the sweep would
		// change nothing while still creating a backup record and moving the
		// cursor forward past rows it never actually examined.
		if ( ! $this->site_address_is_https() ) {
			return array(
				'success' => false,
				'message' => __( 'The site address under Settings → General is still http://, so there is nothing to rewrite yet. Change the WordPress Address and Site Address to https:// first, then run this fix. Nothing was changed.', 'technical-site-auditor' ),
			);
		}

		$pair     = $this->get_url_pair();
		$progress = $this->get_progress();
		$before   = $this->count_remaining( $progress );

		if ( $before['total'] < 1 ) {
			return array(
				'success' => true,
				'message' => __( 'No http:// URLs of this site were found in the database.', 'technical-site-auditor' ),
			);
		}

		$backup_id = $this->backup->create_backup(
			'content',
			$this->get_action(),
			sprintf(
				/* translators: %s: the http:// URL being rewritten */
				__( 'Rewrote %s to https:// in the database', 'technical-site-auditor' ),
				$pair['search']
			),
			array( 'count' => 0 ),
			0,
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup. Nothing was rewritten.', 'technical-site-auditor' ),
			);
		}

		// Persist the backup ID immediately: if this request dies before the
		// final update, the captured rows can still be found and restored.
		// capture_complete stays false until the run finishes, so an
		// interrupted run is never reported as a complete capture.
		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => 0,
				'capture_complete' => false,
				'captured_through' => array(),
				'search'           => $pair['search'],
				'replace'          => $pair['replace'],
			)
		);

		$run = array(
			'budget'           => self::BATCH_SIZE,
			'updated'          => array(
				'post'      => 0,
				'post_meta' => 0,
				'option'    => 0,
			),
			'skipped'          => array(
				'object'  => 0,
				'json'    => 0,
				'other'   => 0,
				'nomatch' => 0,
			),
			'capture_complete' => true,
		);

		$this->process_posts( $backup_id, $pair, $progress, $run );

		if ( $run['capture_complete'] ) {
			$this->process_post_meta( $backup_id, $pair, $progress, $run );
		}

		if ( $run['capture_complete'] ) {
			$this->process_options( $backup_id, $pair, $progress, $run );
		}

		$progress['skip_object']  += $run['skipped']['object'];
		$progress['skip_json']    += $run['skipped']['json'];
		$progress['skip_other']   += $run['skipped']['other'];
		$progress['skip_nomatch'] += $run['skipped']['nomatch'];

		$updated = array_sum( $run['updated'] );

		$this->save_progress( $progress );
		$this->remaining_cache = null;

		$after = $this->count_remaining( $progress );

		$this->backup->update_backup_data(
			$backup_id,
			array(
				'backup_id'        => $backup_id,
				'count'            => $updated,
				'capture_complete' => $run['capture_complete'],
				'captured_through' => array(
					'post'      => $progress['post'],
					'post_meta' => $progress['post_meta'],
					'option'    => $progress['option'],
				),
				'search'           => $pair['search'],
				'replace'          => $pair['replace'],
			)
		);

		// A completed sweep always rewinds the cursor, whether or not it
		// refused rows. Keeping it pinned - which is what happened before -
		// meant one JSON row anywhere stopped every later sweep, so content
		// added afterwards at a lower ID was never rewritten while the status
		// still claimed everything safe had been done.
		//
		// Rewinding is safe because this sweep's skip counts move into
		// last_skip_*, and count_remaining() subtracts those at cursor 0. The
		// refused rows therefore stop counting as work while any genuinely new
		// row still does.
		if ( $after['total'] < 1 ) {
			$progress['post']             = 0;
			$progress['post_meta']        = 0;
			$progress['option']           = 0;
			$progress['last_skip_object'] = $progress['skip_object'];
			$progress['last_skip_json']   = $progress['skip_json'];
			$progress['last_skip_other']  = $progress['skip_other'];
			$progress['last_skip_nomatch'] = $progress['skip_nomatch'];
			$progress['skip_object']      = 0;
			$progress['skip_json']        = 0;
			$progress['skip_other']       = 0;
			$progress['skip_nomatch']     = 0;

			$this->save_progress( $progress );
			$this->remaining_cache = null;
		}

		if ( 0 === $updated ) {
			$this->backup->set_can_revert( $backup_id, false );
			$this->backup->mark_reverted( $backup_id );

			$message = $run['capture_complete']
				? __( 'Nothing was rewritten: every matching row holds data this fix will not touch (PHP objects or JSON).', 'technical-site-auditor' )
				: __( 'Nothing was rewritten: the rows could not be backed up first, so they were left in place. No data was lost — try again later.', 'technical-site-auditor' );

			return array(
				'success'   => false,
				'message'   => $message,
				'backup_id' => $backup_id,
			);
		}

		$message = sprintf(
			/* translators: 1: total rows, 2: post rows, 3: post meta rows, 4: option rows */
			__( 'Rewrote this site\'s http:// URLs to https:// in %1$d rows (%2$d posts, %3$d post meta values, %4$d options). Serialized values were re-serialized, so their length prefixes are correct. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' ),
			$updated,
			$run['updated']['post'],
			$run['updated']['post_meta'],
			$run['updated']['option']
		);

		$run_skipped = $run['skipped']['object'] + $run['skipped']['json'] + $run['skipped']['other'];

		if ( $run_skipped > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: 1: rows left untouched, 2: rows holding PHP objects, 3: rows holding JSON, 4: rows skipped for other safety reasons */
				__( '%1$d rows were left untouched because rewriting them could not be guaranteed safe (%2$d hold PHP objects, %3$d hold JSON, %4$d failed another safety check) — review those by hand.', 'technical-site-auditor' ),
				$run_skipped,
				$run['skipped']['object'],
				$run['skipped']['json'],
				$run['skipped']['other']
			);
		}

		if ( ! $run['capture_complete'] ) {
			$message .= ' ' . __( 'The backup reached its size limit, so the rest was left in place untouched. Run this fix again to continue.', 'technical-site-auditor' );
		} elseif ( $after['total'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of rows still to process */
				__( '%d rows remaining — run this fix again to continue.', 'technical-site-auditor' ),
				$after['total']
			);
		}

		return array(
			'success'   => true,
			'message'   => $message,
			'count'     => $updated,
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Rewrite post_content / post_excerpt.
	 *
	 * Plain text columns: no serialization is involved, so the plain
	 * host-boundary safe replace_url() is correct here.
	 *
	 * @param int   $backup_id Parent backup ID.
	 * @param array $pair      Search/replace pair.
	 * @param array $progress  Progress cursor, by reference.
	 * @param array $run       Run state, by reference.
	 * @return void
	 */
	private function process_posts( $backup_id, array $pair, array &$progress, array &$run ) {
		global $wpdb;

		$like         = '%' . $wpdb->esc_like( $pair['search'] ) . '%';
		$statuses     = self::get_post_statuses();
		$placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		while ( $run['budget'] > 0 ) {
			$limit = min( $run['budget'], self::READ_CHUNK );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT ID, post_content, post_excerpt FROM {$wpdb->posts}
					WHERE ID > %d
					AND post_status IN ({$placeholders})
					AND ( post_content LIKE %s OR post_excerpt LIKE %s )
					ORDER BY ID ASC
					LIMIT %d",
					array_merge( array( $progress['post'] ), $statuses, array( $like, $like, $limit ) )
				),
				ARRAY_A
			);

			if ( empty( $rows ) ) {
				return;
			}

			$changes  = array();
			$originals = array();
			$last_id  = $progress['post'];

			foreach ( $rows as $row ) {
				$last_id = max( $last_id, (int) $row['ID'] );

				$content = self::replace_url( (string) $row['post_content'], $pair['search'], $pair['replace'] );
				$excerpt = self::replace_url( (string) $row['post_excerpt'], $pair['search'], $pair['replace'] );

				if ( $content === $row['post_content'] && $excerpt === $row['post_excerpt'] ) {
					++$run['skipped']['nomatch'];
					continue;
				}

				$originals[]              = $row;
				$changes[ (int) $row['ID'] ] = array(
					'post_content' => $content,
					'post_excerpt' => $excerpt,
				);
			}

			$run['budget'] -= count( $rows );

			if ( empty( $changes ) ) {
				$progress['post'] = $last_id;
				continue;
			}

			// Capture the untouched rows BEFORE anything is written.
			$stored = $this->backup->store_rows( $backup_id, 'post', $originals );

			if ( is_wp_error( $stored ) ) {
				$run['capture_complete'] = false;
				return;
			}

			foreach ( $changes as $post_id => $fields ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->update(
					$wpdb->posts,
					$fields,
					array( 'ID' => $post_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				if ( false !== $result ) {
					++$run['updated']['post'];
					clean_post_cache( $post_id );
				}
			}

			$progress['post'] = $last_id;
		}
	}

	/**
	 * Rewrite wp_postmeta.meta_value (serialization aware).
	 *
	 * @param int   $backup_id Parent backup ID.
	 * @param array $pair      Search/replace pair.
	 * @param array $progress  Progress cursor, by reference.
	 * @param array $run       Run state, by reference.
	 * @return void
	 */
	private function process_post_meta( $backup_id, array $pair, array &$progress, array &$run ) {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $pair['search'] ) . '%';

		while ( $run['budget'] > 0 ) {
			$limit = min( $run['budget'], self::READ_CHUNK );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta}
					WHERE meta_id > %d AND meta_value LIKE %s
					ORDER BY meta_id ASC
					LIMIT %d",
					$progress['post_meta'],
					$like,
					$limit
				),
				ARRAY_A
			);

			if ( empty( $rows ) ) {
				return;
			}

			$changes   = array();
			$originals = array();
			$last_id   = $progress['post_meta'];

			foreach ( $rows as $row ) {
				$last_id = max( $last_id, (int) $row['meta_id'] );

				$result = self::rewrite_value( (string) $row['meta_value'], $pair['search'], $pair['replace'] );

				if ( $result['skipped'] ) {
					$this->count_skip( $run, $result['reason'] );
					continue;
				}

				if ( ! $result['changed'] ) {
					++$run['skipped']['nomatch'];
					continue;
				}

				$originals[] = $row;

				$changes[] = array(
					'meta_id' => (int) $row['meta_id'],
					'post_id' => (int) $row['post_id'],
					'value'   => $result['value'],
				);
			}

			$run['budget'] -= count( $rows );

			if ( empty( $changes ) ) {
				$progress['post_meta'] = $last_id;
				continue;
			}

			$stored = $this->backup->store_rows( $backup_id, 'post_meta', $originals );

			if ( is_wp_error( $stored ) ) {
				$run['capture_complete'] = false;
				return;
			}

			foreach ( $changes as $change ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->update(
					$wpdb->postmeta,
					array( 'meta_value' => $change['value'] ),
					array( 'meta_id' => $change['meta_id'] ),
					array( '%s' ),
					array( '%d' )
				);

				if ( false !== $result ) {
					++$run['updated']['post_meta'];
					wp_cache_delete( $change['post_id'], 'post_meta' );
				}
			}

			$progress['post_meta'] = $last_id;
		}
	}

	/**
	 * Rewrite wp_options.option_value (serialization aware).
	 *
	 * @param int   $backup_id Parent backup ID.
	 * @param array $pair      Search/replace pair.
	 * @param array $progress  Progress cursor, by reference.
	 * @param array $run       Run state, by reference.
	 * @return void
	 */
	private function process_options( $backup_id, array $pair, array &$progress, array &$run ) {
		global $wpdb;

		$like      = '%' . $wpdb->esc_like( $pair['search'] ) . '%';
		$exclusion = $this->get_option_exclusion_clause();

		while ( $run['budget'] > 0 ) {
			$limit = min( $run['budget'], self::READ_CHUNK );

			// $exclusion['sql'] holds placeholders only; its values are $exclusion['args'].
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					"SELECT option_id, option_name, option_value, autoload FROM {$wpdb->options}
					WHERE option_id > %d AND option_value LIKE %s" . $exclusion['sql'] . '
					ORDER BY option_id ASC
					LIMIT %d',
					array_merge( array( $progress['option'], $like ), $exclusion['args'], array( $limit ) )
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

			if ( empty( $rows ) ) {
				return;
			}

			$changes   = array();
			$originals = array();
			$last_id   = $progress['option'];

			foreach ( $rows as $row ) {
				$last_id = max( $last_id, (int) $row['option_id'] );

				// Second guard, in case the SQL exclusion ever drifts from the
				// PHP list: a protected option is never written.
				if ( self::is_protected_option( (string) $row['option_name'] ) ) {
					continue;
				}

				$result = self::rewrite_value( (string) $row['option_value'], $pair['search'], $pair['replace'] );

				if ( $result['skipped'] ) {
					$this->count_skip( $run, $result['reason'] );
					continue;
				}

				if ( ! $result['changed'] ) {
					++$run['skipped']['nomatch'];
					continue;
				}

				$originals[] = $row;

				$changes[] = array(
					'option_id'   => (int) $row['option_id'],
					'option_name' => (string) $row['option_name'],
					'value'       => $result['value'],
				);
			}

			$run['budget'] -= count( $rows );

			if ( empty( $changes ) ) {
				$progress['option'] = $last_id;
				continue;
			}

			$stored = $this->backup->store_rows( $backup_id, 'option', $originals );

			if ( is_wp_error( $stored ) ) {
				$run['capture_complete'] = false;
				return;
			}

			foreach ( $changes as $change ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$result = $wpdb->update(
					$wpdb->options,
					array( 'option_value' => $change['value'] ),
					array( 'option_id' => $change['option_id'] ),
					array( '%s' ),
					array( '%d' )
				);

				if ( false !== $result ) {
					++$run['updated']['option'];
					$this->flush_option_cache( $change['option_name'] );
				}
			}

			$progress['option'] = $last_id;
		}
	}

	/**
	 * Record a skipped row against the right bucket.
	 *
	 * @param array  $run    Run state, by reference.
	 * @param string $reason Skip reason from rewrite_value().
	 * @return void
	 */
	private function count_skip( array &$run, $reason ) {
		if ( 'object' === $reason ) {
			++$run['skipped']['object'];
			return;
		}

		if ( 'json' === $reason ) {
			++$run['skipped']['json'];
			return;
		}

		++$run['skipped']['other'];
	}

	/**
	 * Drop the object cache entries for a directly written option.
	 *
	 * The row is written with $wpdb->update() rather than update_option(),
	 * because update_option() would run the value through maybe_serialize()
	 * again and fire the update filters. That bypasses the cache invalidation
	 * update_option() normally performs, so it is done here.
	 *
	 * @param string $option_name Option name.
	 * @return void
	 */
	private function flush_option_cache( $option_name ) {
		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}

	// =====================================================================
	// Revert
	// =====================================================================

	/**
	 * Revert the fix.
	 *
	 * Each row is matched on its primary key AND on an identity column
	 * (post_id + meta_key for meta, option_name for options), so a primary key
	 * that now belongs to something else is never overwritten.
	 *
	 * The captured original is written back only while the row still holds
	 * exactly what this fix wrote. A row edited since the fix ran is
	 * reverse-replaced instead (this site's https:// address back to
	 * http://), so the later edit is not lost.
	 *
	 * Re-running a revert is safe: a row already back to its original is
	 * skipped.
	 *
	 * @param array $backup_data        Backup data.
	 * @param int   $fallback_backup_id Backup record ID, used when the stored
	 *                                  data has no 'backup_id'.
	 * @return array
	 */
	public function revert( $backup_data, $fallback_backup_id = 0 ) {
		global $wpdb;

		$backup_id = isset( $backup_data['backup_id'] ) ? (int) $backup_data['backup_id'] : 0;

		if ( $backup_id <= 0 ) {
			$backup_id = (int) $fallback_backup_id;
		}

		if ( $backup_id <= 0 ) {
			return array(
				'success' => false,
				'message' => __( 'No row-level backup exists for this run — it cannot be undone.', 'technical-site-auditor' ),
			);
		}

		$expected = $this->backup->count_rows( $backup_id );

		if ( 0 === $expected ) {
			// Older records of this fixer stored the original post content
			// inline instead of using the row backup; restore those directly.
			$legacy = $this->revert_legacy( $backup_data );

			if ( null !== $legacy ) {
				return $legacy;
			}

			return array(
				'success' => false,
				'message' => __( 'The undo window (30 days) has passed — the backed-up data has been removed and this fix can no longer be reverted.', 'technical-site-auditor' ),
			);
		}

		// The pair this run rewrote. Records written before 3.3 may lack it;
		// then the current site address is the best answer.
		$pair = $this->get_url_pair();

		if ( ! empty( $backup_data['search'] ) && ! empty( $backup_data['replace'] ) ) {
			$pair = array(
				'search'  => (string) $backup_data['search'],
				'replace' => (string) $backup_data['replace'],
			);
		}

		$tally    = array(
			'restored' => 0,
			'reversed' => 0,
			'failed'   => 0,
			'skipped'  => 0,
		);
		$after_id = 0;

		do {
			$rows = $this->backup->get_rows( $backup_id, null, $after_id, 200 );

			foreach ( $rows as $row ) {
				$after_id = $row['id'];
				$data     = $row['data'];

				switch ( $row['object_type'] ) {
					case 'post':
						$outcome = $this->restore_post_row( $data, $pair );
						break;

					case 'post_meta':
						$outcome = $this->restore_post_meta_row( $data, $pair );
						break;

					case 'option':
						$outcome = $this->restore_option_row( $data, $pair );
						break;

					default:
						$outcome = 'skipped';
						break;
				}

				if ( isset( $tally[ $outcome ] ) ) {
					++$tally[ $outcome ];
				} else {
					++$tally['skipped'];
				}
			}
		} while ( ! empty( $rows ) );

		$restored = $tally['restored'] + $tally['reversed'];
		$failed   = $tally['failed'];
		$skipped  = $tally['skipped'];

		// A partial restore must not be reported as success: the caller marks
		// the backup as reverted on success, which would block a retry. Rows
		// that no longer exist or no longer hold any https:// URL of this
		// site leave nothing to undo, so they do not block success.
		$success = 0 === $failed;

		$message = sprintf(
			/* translators: 1: restored rows, 2: backed-up rows, 3: skipped rows */
			__( 'Undid the rewrite in %1$d of %2$d rows (%3$d skipped because the row no longer exists or has nothing left to undo).', 'technical-site-auditor' ),
			$restored,
			$expected,
			$skipped
		);

		if ( $tally['reversed'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: number of rows */
				__( '%d of them had been edited since the fix ran, so instead of restoring the old copy (which would undo those edits) this site\'s https:// address was changed back to http:// in them.', 'technical-site-auditor' ),
				$tally['reversed']
			);
		}

		if ( $failed > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: rows that could not be restored */
				__( '%d could not be restored because of a database error — the fix is kept as active so you can try again.', 'technical-site-auditor' ),
				$failed
			);
		} elseif ( isset( $backup_data['capture_complete'] ) && ! $backup_data['capture_complete'] ) {
			$message .= ' ' . __( 'The backup for this run was incomplete, but everything that was rewritten has been restored.', 'technical-site-auditor' );
		}

		if ( $success ) {
			// The rewritten rows are the originals again, so the cursor has to
			// go back too - otherwise the fix would report "nothing left to
			// do" while the http:// URLs are back in the database.
			delete_option( self::PROGRESS_OPTION );
			$this->remaining_cache = null;
		}

		return array(
			'success' => $success,
			'message' => $message,
		);
	}

	/**
	 * Restore one captured wp_posts row.
	 *
	 * The captured original is written back only while the post still holds
	 * exactly what this fix wrote. When it was edited since, this site's
	 * https:// address is replaced back to http:// in the CURRENT content
	 * instead, so the later edits survive.
	 *
	 * @param array $data Captured row.
	 * @param array $pair { search, replace } of the run.
	 * @return string 'restored', 'reversed', 'skipped' or 'failed'.
	 */
	private function restore_post_row( array $data, array $pair ) {
		global $wpdb;

		$post_id = isset( $data['ID'] ) ? (int) $data['ID'] : 0;

		if ( $post_id <= 0 || ! isset( $data['post_content'] ) ) {
			return 'skipped';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$current = $wpdb->get_row(
			$wpdb->prepare( "SELECT post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d", $post_id ),
			ARRAY_A
		);

		if ( ! $current ) {
			return 'skipped';
		}

		$original_excerpt = isset( $data['post_excerpt'] ) ? (string) $data['post_excerpt'] : '';
		$fixed_content    = self::replace_url( (string) $data['post_content'], $pair['search'], $pair['replace'] );
		$fixed_excerpt    = self::replace_url( $original_excerpt, $pair['search'], $pair['replace'] );
		$outcome          = 'restored';

		// Already the original (a retried revert): nothing to do, and a
		// reverse replace would downgrade links that were https:// before.
		if ( (string) $current['post_content'] === (string) $data['post_content'] && (string) $current['post_excerpt'] === $original_excerpt ) {
			return 'skipped';
		}

		if ( (string) $current['post_content'] === $fixed_content && (string) $current['post_excerpt'] === $fixed_excerpt ) {
			$fields = array(
				'post_content' => $data['post_content'],
				'post_excerpt' => $original_excerpt,
			);
		} else {
			$fields = array(
				'post_content' => self::replace_url( (string) $current['post_content'], $pair['replace'], $pair['search'] ),
				'post_excerpt' => self::replace_url( (string) $current['post_excerpt'], $pair['replace'], $pair['search'] ),
			);
			$outcome = 'reversed';

			if ( $fields['post_content'] === $current['post_content'] && $fields['post_excerpt'] === $current['post_excerpt'] ) {
				return 'skipped';
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$wpdb->posts,
			$fields,
			array( 'ID' => $post_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return 'failed';
		}

		clean_post_cache( $post_id );

		return $outcome;
	}

	/**
	 * The value to write back for a serialized-aware row.
	 *
	 * @param string $original Captured original value.
	 * @param string $current  Current value.
	 * @param array  $pair     { search, replace } of the run.
	 * @return array { value: string|null, outcome: string } value null = nothing to write.
	 */
	private static function undo_value( $original, $current, array $pair ) {
		if ( (string) $current === (string) $original ) {
			// Already the original (a retried revert).
			return array(
				'value'   => null,
				'outcome' => 'skipped',
			);
		}

		$fixed = self::rewrite_value( (string) $original, $pair['search'], $pair['replace'] );

		if ( (string) $current === (string) $fixed['value'] ) {
			return array(
				'value'   => (string) $original,
				'outcome' => 'restored',
			);
		}

		// Edited since: reverse the rewrite in the current value (the same
		// serialization-aware walk, in the other direction).
		$reverse = self::rewrite_value( (string) $current, $pair['replace'], $pair['search'] );

		if ( $reverse['skipped'] || ! $reverse['changed'] ) {
			return array(
				'value'   => null,
				'outcome' => 'skipped',
			);
		}

		return array(
			'value'   => (string) $reverse['value'],
			'outcome' => 'reversed',
		);
	}

	/**
	 * Restore one captured wp_postmeta row.
	 *
	 * @param array $data Captured row.
	 * @param array $pair { search, replace } of the run.
	 * @return string 'restored', 'reversed', 'skipped' or 'failed'.
	 */
	private function restore_post_meta_row( array $data, array $pair ) {
		global $wpdb;

		$meta_id = isset( $data['meta_id'] ) ? (int) $data['meta_id'] : 0;
		$post_id = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
		$key     = isset( $data['meta_key'] ) ? (string) $data['meta_key'] : '';

		if ( $meta_id <= 0 || ! isset( $data['meta_value'] ) ) {
			return 'skipped';
		}

		// Identity check: an auto-increment ID can be reused, so the row is
		// only written when it is still the same meta entry.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$current = $wpdb->get_row(
			$wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d", $meta_id ),
			ARRAY_A
		);

		if ( ! $current || (int) $current['post_id'] !== $post_id || (string) $current['meta_key'] !== $key ) {
			return 'skipped';
		}

		$undo = self::undo_value( $data['meta_value'], $current['meta_value'], $pair );

		if ( null === $undo['value'] ) {
			return 'skipped';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$wpdb->postmeta,
			array( 'meta_value' => $undo['value'] ),
			array( 'meta_id' => $meta_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return 'failed';
		}

		wp_cache_delete( $post_id, 'post_meta' );

		return $undo['outcome'];
	}

	/**
	 * Restore one captured wp_options row.
	 *
	 * @param array $data Captured row.
	 * @param array $pair { search, replace } of the run.
	 * @return string 'restored', 'reversed', 'skipped' or 'failed'.
	 */
	private function restore_option_row( array $data, array $pair ) {
		global $wpdb;

		$option_id = isset( $data['option_id'] ) ? (int) $data['option_id'] : 0;
		$name      = isset( $data['option_name'] ) ? (string) $data['option_name'] : '';

		if ( $option_id <= 0 || '' === $name || ! isset( $data['option_value'] ) ) {
			return 'skipped';
		}

		if ( self::is_protected_option( $name ) ) {
			// Cannot happen for rows this fixer captured, but a protected
			// option is never written, not even on the way back.
			return 'skipped';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$current = $wpdb->get_row(
			$wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_id = %d", $option_id ),
			ARRAY_A
		);

		if ( ! $current || (string) $current['option_name'] !== $name ) {
			return 'skipped';
		}

		$undo = self::undo_value( $data['option_value'], $current['option_value'], $pair );

		if ( null === $undo['value'] ) {
			return 'skipped';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $wpdb->update(
			$wpdb->options,
			array( 'option_value' => $undo['value'] ),
			array( 'option_id' => $option_id ),
			array( '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			return 'failed';
		}

		$this->flush_option_cache( $name );

		return $undo['outcome'];
	}

	/**
	 * Restore a pre-3.2 backup, which stored post content inline.
	 *
	 * @param array $backup_data Backup data.
	 * @return array|null Result array, or null when this is not a legacy record.
	 */
	private function revert_legacy( $backup_data ) {
		global $wpdb;

		if ( empty( $backup_data['posts'] ) || ! is_array( $backup_data['posts'] ) ) {
			return null;
		}

		$restored = 0;

		foreach ( $backup_data['posts'] as $post_id => $original ) {
			if ( is_array( $original ) ) {
				$fields  = array( 'post_content' => $original['post_content'] );
				$formats = array( '%s' );

				if ( isset( $original['post_excerpt'] ) ) {
					$fields['post_excerpt'] = $original['post_excerpt'];
					$formats[]              = '%s';
				}
			} else {
				$fields  = array( 'post_content' => $original );
				$formats = array( '%s' );
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$wpdb->posts,
				$fields,
				array( 'ID' => (int) $post_id ),
				$formats,
				array( '%d' )
			);

			if ( false !== $result ) {
				++$restored;
				clean_post_cache( (int) $post_id );
			}
		}

		return array(
			'success' => $restored > 0,
			'message' => sprintf(
				/* translators: %d: number of posts */
				__( 'Restored the original content of %d posts.', 'technical-site-auditor' ),
				$restored
			),
		);
	}
}
