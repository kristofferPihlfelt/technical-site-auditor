<?php
/**
 * Fixer Base Class.
 *
 * Abstract base class for all auto-fix implementations.
 *
 * =============================================================================
 * ONE REGISTRY: THE FIXERS
 * =============================================================================
 *
 * A fixer class is the ONLY definition of a fix. It owns:
 *
 *   - behaviour ....... apply() / revert() / can_apply() / is_active()
 *   - identity ........ get_action() (the canonical slug) and its aliases
 *   - state ........... get_option_name() (the canonical wtsa_* option, if any)
 *   - presentation .... get_label() / get_optimizer_description() /
 *                       get_optimizer_category() / get_optimizer_type()
 *   - placement ....... is_optimizer_item() decides whether the Optimize page
 *                       shows a card for it
 *
 * WTSA_Unified_Optimizer derives its whole item list from this metadata, and
 * WTSA_Fix_Registry derives the issue -> fixer map from get_related_issues().
 * Neither keeps a second list. Adding a fix therefore means adding ONE fixer
 * class and registering it in WTSA_Fixer_Manager.
 *
 * Every method below has a working default, so a new fixer only overrides what
 * it actually needs.
 *
 * =============================================================================
 * NO TRANSITIONAL TABLES ANY MORE (3.3)
 * =============================================================================
 *
 * Until 3.2 the irregular option names, legacy slugs, one-time / file-state /
 * non-card flags and plugin requirements lived in static tables at the bottom
 * of this class. In 3.3 every row moved into its fixer class (docs/PLAN-3.3.md
 * section 3.4) and the tables were deleted. The methods below are now plain
 * defaults; a fixer that differs overrides the method. Do not reintroduce a
 * table - declare the value on the fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Base abstract class.
 *
 * All fixers must extend this class.
 */
abstract class WTSA_Fixer_Base {

	/**
	 * Backup manager instance.
	 *
	 * @var WTSA_Backup_Manager
	 */
	protected $backup;

	/**
	 * Per-request cache of the fix_action values with an active backup row.
	 *
	 * The Optimize page asks ~70 fixers whether they are active; without this
	 * that is one query each. Invalidated by flush_active_actions() from every
	 * apply/revert path.
	 *
	 * @var array<string,bool>|null
	 */
	private static $active_actions = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->backup = new WTSA_Backup_Manager();
	}

	/**
	 * Drop the cached list of active backup rows.
	 *
	 * Called after any apply or revert so the next is_active() call sees the
	 * new state within the same request.
	 *
	 * @return void
	 */
	public static function flush_active_actions() {
		self::$active_actions = null;
	}

	/**
	 * Whether an active backup row exists for a fix action.
	 *
	 * @param string $action Fix action slug.
	 * @return bool
	 */
	protected function has_active_backup( $action ) {
		if ( null === self::$active_actions ) {
			$limit = 500;
			$rows  = (array) $this->backup->get_active_fixes( array( 'per_page' => $limit ) );

			// If the page limit was reached the list may be incomplete, so the
			// cache is skipped entirely rather than answering "no" wrongly.
			if ( count( $rows ) >= $limit ) {
				return (bool) $this->backup->is_fix_active( $action );
			}

			self::$active_actions = array();

			foreach ( $rows as $row ) {
				if ( ! empty( $row['fix_action'] ) ) {
					self::$active_actions[ $row['fix_action'] ] = true;
				}
			}
		}

		return isset( self::$active_actions[ $action ] );
	}

	// =========================================================================
	// IDENTITY AND BEHAVIOUR (implemented by every fixer)
	// =========================================================================

	/**
	 * Get the unique action slug.
	 *
	 * This is the CANONICAL slug of the fix. It is what gets stored in
	 * wtsa_backups.fix_action, what the Optimize page uses as its item key and
	 * what checkers reference in their 'fixer' key.
	 *
	 * @return string
	 */
	abstract public function get_action();

	/**
	 * Get user-friendly name.
	 *
	 * Override in subclasses for custom names.
	 *
	 * @return string
	 */
	public function get_name() {
		// Generate a human-readable name from the action slug.
		$action = $this->get_action();
		$name   = str_replace( '_', ' ', $action );
		$name   = ucwords( $name );
		return $name;
	}

	/**
	 * Get user-friendly description.
	 *
	 * @return string
	 */
	abstract public function get_description();

	/**
	 * Check if this fix can be applied.
	 *
	 * @return bool
	 */
	abstract public function can_apply();

	/**
	 * Apply the fix.
	 *
	 * @return array {
	 *     @type bool   $success   Whether the fix was applied.
	 *     @type string $message   Status message.
	 *     @type int    $backup_id Optional backup ID.
	 * }
	 */
	abstract public function apply();

	/**
	 * Revert the fix using backup data.
	 *
	 * @param array $backup_data Original data from backup.
	 * @return array {
	 *     @type bool   $success Whether the revert was successful.
	 *     @type string $message Status message.
	 * }
	 */
	abstract public function revert( $backup_data );

	/**
	 * Whether this fix can be reverted.
	 *
	 * @return bool
	 */
	public function can_revert() {
		return true;
	}

	/**
	 * Check if fix is currently active.
	 *
	 * Default (3.3): reads ONLY the fixer's own option - the canonical
	 * get_option_name() plus the legacy names older versions wrote for the
	 * very same option (get_legacy_option_names()). Nothing else:
	 *
	 * - It never reads a core or third-party setting. A WooCommerce setting
	 *   that happens to equal the "fixed" value was not changed by this
	 *   plugin, and reading it as active state is what made Deactivate/Reset
	 *   switch off a store's own settings.
	 * - It never falls back to "an active backup row exists". A backup row is
	 *   an undo record, not proof that the change is still in place (the site
	 *   may have changed the setting back since).
	 *
	 * FIXERS WITHOUT AN OPTION OF THEIR OWN MUST OVERRIDE THIS. When
	 * get_option_name() returns null the default answers false. The override
	 * must verify the actual state:
	 *
	 * - file-state fixes: the marker is in the file, the header is sent, the
	 *   file is gone;
	 * - core-option fixes (blog_public, wp_attachment_pages_enabled): read the
	 *   core option;
	 * - third-party fixes (WooCommerce, Divi, Elementor): require their own
	 *   backup row (has_active_backup()) AND the setting at the fixed value.
	 *
	 * A one-time cleanup is never "active". It runs once and finishes; the
	 * backup row it leaves behind is the undo record, not a switch.
	 *
	 * The scanner no longer hides issues of active fixes (see
	 * WTSA_Scanner::filter_fixed_issues()): it flags them "fix active, still
	 * detected", so a wrong answer here shows up instead of hiding a problem.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( $this->is_one_time_cleanup() ) {
			return false;
		}

		$option = $this->get_option_name();

		if ( null === $option || '' === $option ) {
			return false;
		}

		foreach ( $this->get_state_option_names() as $name ) {
			if ( get_option( $name ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get the fix type (for categorization).
	 *
	 * @return string One of: option, table, file, meta, cron, redirect.
	 */
	public function get_type() {
		return 'option';
	}

	/**
	 * Get the fix category for UI grouping.
	 *
	 * @return string One of: security, database, performance, assets, pagebuilder.
	 */
	public function get_category() {
		return 'general';
	}

	/**
	 * Get the related issue type(s) this fixer addresses.
	 *
	 * @return array List of issue types.
	 */
	public function get_related_issues() {
		return array();
	}

	/**
	 * Get status info including reason why fix can/cannot be applied.
	 *
	 * The reason must be TRUE. When can_apply() is false the reason comes, in
	 * this order, from:
	 *
	 * 1. get_cannot_apply_reason() - override it to say what is missing
	 *    (nginx, a read-only wp-config.php, a plugin that is not active, ...);
	 * 2. "This fix is already active." when is_active() says so - most
	 *    can_apply() implementations are just ! is_active();
	 * 3. a generic "This fix cannot be applied in the current environment."
	 *
	 * "No issues found to fix" is only used by fixers that explicitly say so
	 * by returning self::reason_nothing_to_fix() from
	 * get_cannot_apply_reason() - it used to be the default and was shown for
	 * read-only wp-config files and missing Apache modules.
	 *
	 * Fixers may still override this method entirely; they then own the
	 * whole answer and should keep the same rule.
	 *
	 * @return array {
	 *     @type bool   $can_apply Whether the fix can be applied.
	 *     @type string $reason    Human-readable reason for the status.
	 * }
	 */
	public function get_status_info() {
		$can_apply = $this->can_apply();

		if ( $can_apply ) {
			return array(
				'can_apply' => true,
				'reason'    => __( 'Ready to apply', 'technical-site-auditor' ),
			);
		}

		$reason = (string) $this->get_cannot_apply_reason();

		if ( '' === $reason ) {
			$reason = $this->is_active()
				? __( 'This fix is already active.', 'technical-site-auditor' )
				: __( 'This fix cannot be applied in the current environment.', 'technical-site-auditor' );
		}

		return array(
			'can_apply' => false,
			'reason'    => $reason,
		);
	}

	/**
	 * Why can_apply() is false, in words the user can act on.
	 *
	 * Default: '' (no specific reason known), which get_status_info() turns
	 * into a generic but truthful message. Override in fixers that know what
	 * blocks them.
	 *
	 * @since 3.3.0
	 *
	 * @return string Reason, or '' when the fixer has nothing specific to say.
	 */
	protected function get_cannot_apply_reason() {
		return '';
	}

	/**
	 * The "No issues found to fix" reason, for fixers that really know.
	 *
	 * Return this from get_cannot_apply_reason() only when the fixer checked
	 * and there is genuinely nothing to fix (no spam, no orphaned rows).
	 *
	 * @since 3.3.0
	 *
	 * @return string
	 */
	protected static function reason_nothing_to_fix() {
		return __( 'No issues found to fix', 'technical-site-auditor' );
	}

	// =========================================================================
	// STATE
	// =========================================================================

	/**
	 * The canonical option that stores this fix's on/off state.
	 *
	 * Return null when the fix has no option of its own - its state then lives
	 * in a file, in a core/third-party option the fixer inspects in a custom
	 * is_active(), or purely in the wtsa_backups table.
	 *
	 * @return string|null Option name, or null.
	 */
	public function get_option_name() {
		return null;
	}

	/**
	 * Option names older versions used for this fix.
	 *
	 * They are honoured by the is_active() below and are deleted alongside the
	 * canonical option when the fix is switched off.
	 *
	 * Note the limit: many fixers override is_active() and read one hard-coded
	 * option, so the legacy fallback only applies where the base implementation
	 * is actually used. That is not a gap in practice - the option-name
	 * migration in WTSA_Unified_Optimizer runs on upgrade and renames the
	 * stored value - but do not rely on this as a safety net that covers every
	 * fix.
	 *
	 * @return string[]
	 */
	public function get_legacy_option_names() {
		return array();
	}

	/**
	 * Canonical option plus every legacy option, for state checks.
	 *
	 * @return string[]
	 */
	public function get_state_option_names() {
		$options = $this->get_legacy_option_names();
		$option  = $this->get_option_name();

		if ( $option ) {
			array_unshift( $options, $option );
		}

		return $options;
	}

	/**
	 * Slugs older versions used for this fix.
	 *
	 * Stored wtsa_backups.fix_action values and issue -> fixer references keep
	 * resolving through these, so a fix applied before the slug was
	 * canonicalised stays revertible.
	 *
	 * @return string[]
	 */
	public function get_legacy_actions() {
		return array();
	}

	/**
	 * Canonical action plus every legacy action.
	 *
	 * @return string[]
	 */
	public function get_all_actions() {
		return array_merge( array( $this->get_action() ), $this->get_legacy_actions() );
	}

	// =========================================================================
	// OPTIMIZE PAGE METADATA
	//
	// WTSA_Unified_Optimizer builds its item list from these. Overriding them
	// in a fixer is all it takes to change how the Optimize page presents it.
	// =========================================================================

	/**
	 * Short display label for the Optimize page card.
	 *
	 * @return string
	 */
	public function get_label() {
		return $this->get_name();
	}

	/**
	 * One-line description for the Optimize page card.
	 *
	 * @return string
	 */
	public function get_optimizer_description() {
		return $this->get_description();
	}

	/**
	 * Optimize page category.
	 *
	 * The fixer categories are finer-grained than the Optimize page's six
	 * sections, so they are folded together here.
	 *
	 * @return string One of: cleanup, performance, security, database, seo, woocommerce.
	 */
	public function get_optimizer_category() {
		$folded = array(
			'assets'      => 'performance',
			'pagebuilder' => 'performance',
			'content'     => 'cleanup',
			'other'       => 'cleanup',
			'general'     => 'cleanup',
		);

		$category = $this->get_category();

		return isset( $folded[ $category ] ) ? $folded[ $category ] : $category;
	}

	/**
	 * Whether the fix is re-applied on every request or persisted once.
	 *
	 * Derived, not declared: a fix is 'runtime' exactly when something has to
	 * register a hook for it on every page load, which is the case when its
	 * option appears in WTSA_Runtime::fix_map(). Everything else changes a
	 * file, a table or a third-party setting once, and is 'permanent'.
	 *
	 * @return string 'runtime' or 'permanent'.
	 */
	public function get_optimizer_type() {
		return $this->has_runtime_hook() ? 'runtime' : 'permanent';
	}

	/**
	 * Whether a fixer file registers a frontend runtime hook for this fix.
	 *
	 * @return bool
	 */
	public function has_runtime_hook() {
		if ( ! class_exists( 'WTSA_Runtime' ) ) {
			return false;
		}

		$map = WTSA_Runtime::fix_map();

		foreach ( $this->get_state_option_names() as $option ) {
			if ( isset( $map[ $option ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the Optimize page should show a card for this fix.
	 *
	 * False for fixes that only make sense against a specific detected issue
	 * (rewriting one link, converting one table) rather than as a site-wide
	 * toggle. Those stay available on the Issues / Auto-Fix path.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return true;
	}

	/**
	 * Whether this is a one-time database cleanup.
	 *
	 * Cleanups run on demand and never hold a persistent "active" state - that
	 * would suppress issues the next scan re-detects. Each run records a
	 * wtsa_last_<action>_run timestamp instead, and is undone (within the
	 * backup retention window) from Fixes → Applied & history, not with a toggle.
	 *
	 * Default false; every cleanup fixer overrides it. The list of one-time
	 * actions used elsewhere (WTSA_Backup_Manager::cleanup_expired()) is
	 * derived from this method via get_one_time_cleanup_actions().
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return false;
	}

	/**
	 * Whether the Optimize page may offer a Deactivate button.
	 *
	 * @return bool
	 */
	public function is_optimizer_revertible() {
		return ! $this->is_one_time_cleanup() && $this->can_revert();
	}

	/**
	 * Whether this fix leaves state outside the database.
	 *
	 * An .htaccess block, a wp-config constant, a deleted or generated file.
	 * Deleting their options does NOT undo them, which is what tells the
	 * Optimize page it must not report a clean deactivation when the undo
	 * record is missing - see WTSA_Unified_Optimizer::revert_via_fixer().
	 *
	 * Default false; fixers override it and answer from the actual delivery
	 * (a PHP-sent header is not file state, an .htaccess section is).
	 *
	 * @return bool
	 */
	public function has_file_state() {
		return false;
	}

	/**
	 * Whether revert() is safe to call with empty backup data.
	 *
	 * Default since 3.3: FALSE. Until 3.2 every fixer without an option of
	 * its own and of type 'option' answered true - which is exactly the five
	 * WooCommerce settings fixers and enable_search_indexing. A blind
	 * revert( array() ) then wrote the "unfixed" default (reviews off,
	 * blog_public = 0) over a setting the plugin had never touched, and
	 * "Reset all" switched off store features. Without a backup row there is
	 * nothing this plugin changed that it could undo, so deactivating is a
	 * no-op (WTSA_Unified_Optimizer::revert_via_fixer()).
	 *
	 * Override only for a fix whose revert is provably harmless without the
	 * original.
	 *
	 * @return bool
	 */
	public function can_revert_without_backup() {
		return false;
	}

	/**
	 * Plugin/theme this fix requires before it can be activated.
	 *
	 * Default: 'woocommerce' for fixes in the WooCommerce category, otherwise
	 * none. Page-builder fixers override it.
	 *
	 * @return string '' when there is no requirement, otherwise one of
	 *                'woocommerce', 'elementor', 'divi'.
	 */
	public function get_optimizer_requires() {
		return 'woocommerce' === $this->get_optimizer_category() ? 'woocommerce' : '';
	}

	// =========================================================================
	// CONFIRMATION (3.3)
	// =========================================================================

	/**
	 * The question to ask before this fix is applied, or '' for none.
	 *
	 * A fix gets a one-click button when it is reversible and verifiable.
	 * When the only obstacle is a judgement call - the site is a staging
	 * copy, the change is a business decision, every URL changes - the
	 * button stays, but the apply flow shows this text in a confirmation
	 * dialog (title: get_label()) and the apply AJAX handlers refuse the
	 * request without confirmed=1. Issues may carry their own text in
	 * details['confirm'] (WTSA_Checker_Base::create_issue()); this method
	 * is what the Fixes page card asks, and what the server checks.
	 *
	 * Called after set_issue_scope() on the Issues path.
	 *
	 * @since 3.3.0
	 *
	 * @return string Plain text, '' when no confirmation is needed.
	 */
	public function get_confirm_text() {
		return '';
	}

	/**
	 * Prove the fix on the live site (3.4).
	 *
	 * Called right after a successful apply(), once page caches were purged.
	 * A fixer that can tell from one logged-out request whether it works
	 * (a header that must be gone, a tag that must be in the head) answers
	 * true or false; everything else keeps the default null ("cannot be
	 * checked this way"). The answer is shown with the result and on the
	 * fix card. It never changes whether the fix is on: only the next scan
	 * decides whether the issue is gone.
	 *
	 * Use fetch_front() for the request; return null, not false, when the
	 * request itself failed or the page is not the place to look.
	 *
	 * @since 3.4.0
	 *
	 * @return bool|null True = effect seen, false = fix is on but the effect
	 *                   is missing, null = not verifiable.
	 */
	public function verify_effect() {
		return null;
	}

	/**
	 * One logged-out request to the front end, for verify_effect().
	 *
	 * No cookies, an own User-Agent and a throwaway query argument, so
	 * neither a login nor (most) page caches answer for the site.
	 *
	 * @since 3.4.0
	 *
	 * @param string $url     URL to fetch (default: the front page).
	 * @param array  $headers Extra request headers.
	 * @return array|null array( 'status' => int, 'headers' => array of
	 *                    lower-case name => string, 'body' => string ),
	 *                    null when the request failed.
	 */
	protected function fetch_front( $url = '', $headers = array() ) {
		$url = '' !== $url ? $url : home_url( '/' );
		$url = add_query_arg( 'wtsa-verify', wp_generate_password( 8, false ), $url );

		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 3,
				'sslverify'           => false,
				'cookies'             => array(),
				'user-agent'          => 'Mozilla/5.0 (compatible; WTSA-Verify; +' . home_url( '/' ) . ')',
				'headers'             => array_merge( array( 'Cache-Control' => 'no-cache' ), (array) $headers ),
				'limit_response_size' => 512 * KB_IN_BYTES,
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}

		$out = array(
			'status'  => (int) wp_remote_retrieve_response_code( $response ),
			'headers' => array(),
			'body'    => (string) wp_remote_retrieve_body( $response ),
		);

		$raw = wp_remote_retrieve_headers( $response );
		$raw = is_object( $raw ) && method_exists( $raw, 'getAll' ) ? $raw->getAll() : (array) $raw;

		foreach ( $raw as $name => $value ) {
			// A doubled header arrives as an array.
			$out['headers'][ strtolower( (string) $name ) ] = is_array( $value ) ? implode( ', ', $value ) : (string) $value;
		}

		return $out;
	}

	/**
	 * Narrow the next apply() to one issue type it claims.
	 *
	 * The Issues screen's Fix button applies the fix for ONE issue type;
	 * a fixer that claims several types with different effects (one type
	 * changes a redirect's status, another switches the rule off) acts
	 * only on that type when told. Default: ignored - most fixers do the
	 * same thing for every type they claim. '' clears the scope.
	 *
	 * @since 3.3.0
	 *
	 * @param string $issue_type Issue type, or '' for every claimed type.
	 * @return void
	 */
	public function set_issue_scope( $issue_type ) {
		unset( $issue_type );
	}

	// =========================================================================
	// DERIVED LISTS
	// =========================================================================

	/**
	 * Every fix action (canonical and legacy) that is a one-time cleanup.
	 *
	 * Derived from the registered fixers' is_one_time_cleanup() through
	 * WTSA_Fixer_Manager::get_one_time_actions(). Returns an empty array when
	 * the fixer manager is not loaded; WTSA_Backup_Manager then uses its own
	 * fallback list (a cron request that loaded only that class).
	 *
	 * @since 3.3.0
	 *
	 * @return string[]
	 */
	public static function get_one_time_cleanup_actions() {
		if ( ! class_exists( 'WTSA_Fixer_Manager', false ) ) {
			return array();
		}

		return WTSA_Fixer_Manager::instance()->get_one_time_actions();
	}
}
