<?php
/**
 * Fixer Manager.
 *
 * Loads and manages all auto-fix implementations.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Manager class.
 *
 * Manages all available fixers.
 */
class WTSA_Fixer_Manager {

	/**
	 * Singleton instance.
	 *
	 * @var WTSA_Fixer_Manager
	 */
	private static $instance = null;

	/**
	 * Registered fixers.
	 *
	 * @var WTSA_Fixer_Base[]
	 */
	private $fixers = array();

	/**
	 * Backup manager instance.
	 *
	 * @var WTSA_Backup_Manager
	 */
	private $backup;

	/**
	 * Logger instance.
	 *
	 * @var WTSA_Logger
	 */
	private $logger;

	/**
	 * Cached free action slugs (get_free_actions()).
	 *
	 * @var string[]|null
	 */
	private $free_cache = null;

	/**
	 * True while the singleton is being constructed.
	 *
	 * @var bool
	 */
	private static $constructing = false;

	/**
	 * Depth of defer_cache_purge() calls (batches purge once at the end).
	 *
	 * @var int
	 */
	private static $purge_deferred = 0;

	/**
	 * Whether a purge was requested while deferred.
	 *
	 * @var bool
	 */
	private static $purge_pending = false;

	/**
	 * Get singleton instance.
	 *
	 * @return WTSA_Fixer_Manager
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$constructing = true;
			self::$instance     = new self();
			self::$constructing = false;
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->backup = new WTSA_Backup_Manager();
		$this->logger = new WTSA_Logger();
		$this->load_fixers();
	}

	/**
	 * Load all fixer classes.
	 */
	private function load_fixers() {
		$fixer_dir = WTSA_PLUGIN_DIR . 'includes/fixers/';

		// Load base class first.
		require_once $fixer_dir . 'class-fixer-base.php';

		// Fixer files and the classes each one declares, in registration order.
		//
		// The rule (3.3): a fixer is free unless its get_category() is in
		// pro_categories(). $free_files lists the files whose classes are all
		// free; build/tools/fixer-map.php derives the same partition from the
		// source (get_category() per class + pro_categories()) and refuses a
		// file that mixes free and Pro classes. The Pro list sits in a
		// PREMIUM block so that the free build never carries a Pro fixer's
		// name - WordPress.org guideline 5.
		$free_files = array(
			'class-fixer-disable-xmlrpc.php' => array( 'WTSA_Fixer_Disable_XMLRPC' ),
			'class-fixer-disable-file-editing.php' => array( 'WTSA_Fixer_Disable_File_Editing' ),
			'class-fixer-hide-versions.php' => array( 'WTSA_Fixer_Hide_Versions' ),
			'class-fixer-block-user-enum.php' => array( 'WTSA_Fixer_Block_User_Enumeration' ),
			'class-fixer-hide-php-errors.php' => array( 'WTSA_Fixer_Hide_PHP_Errors' ),
			'class-fixer-set-default-role.php' => array( 'WTSA_Fixer_Set_Default_Role' ),
			'class-fixer-limit-revisions.php' => array( 'WTSA_Fixer_Limit_Revisions' ),
			'class-fixer-disable-emoji.php' => array( 'WTSA_Fixer_Disable_Emoji' ),
			'class-fixer-disable-oembed.php' => array( 'WTSA_Fixer_Disable_oEmbed' ),
			'class-fixer-lazy-load-iframes.php' => array( 'WTSA_Fixer_Lazy_Load_Iframes' ),
			'class-fixer-disable-self-pingbacks.php' => array( 'WTSA_Fixer_Disable_Self_Pingbacks' ),
			'class-fixer-wp-head-cleanup.php' => array( 'WTSA_Fixer_Disable_Feed_Links', 'WTSA_Fixer_Disable_RSD_Link', 'WTSA_Fixer_Disable_Shortlink' ),
			'class-fixer-font-display.php' => array( 'WTSA_Fixer_Font_Display' ),
			'class-fixer-add-preconnect.php' => array( 'WTSA_Fixer_Add_Preconnect' ),
			'class-fixer-add-noopener.php' => array( 'WTSA_Fixer_Add_Noopener' ),
			'class-fixer-fix-html-lang.php' => array( 'WTSA_Fixer_Fix_Html_Lang' ),
			'class-fixer-hide-php-version.php' => array( 'WTSA_Fixer_Hide_PHP_Version' ),
			'class-fixer-protect-debug-log.php' => array( 'WTSA_Fixer_Protect_Debug_Log' ),
			'class-fixer-delete-readme.php' => array( 'WTSA_Fixer_Delete_Readme' ),
			'class-fixer-enable-auto-updates.php' => array( 'WTSA_Fixer_Enable_Auto_Updates' ),
			'class-fixer-block-install-php.php' => array( 'WTSA_Fixer_Block_Install_Php' ),
			'class-fixer-disable-directory-listing.php' => array( 'WTSA_Fixer_Disable_Directory_Listing' ),
			'class-fixer-security-extras.php' => array( 'WTSA_Fixer_Disable_Application_Passwords' ),
			'class-fixer-block-php-uploads.php' => array( 'WTSA_Fixer_Block_Php_Uploads' ),
			'class-fixer-csp-upgrade-insecure.php' => array( 'WTSA_Fixer_CSP_Upgrade_Insecure' ),
			'class-fixer-block-sensitive-files.php' => array( 'WTSA_Fixer_Block_Sensitive_Files' ),
			'class-fixer-force-https-redirect.php' => array( 'WTSA_Fixer_Force_Https_Redirect' ),
			'class-fixer-remove-deprecated-headers.php' => array( 'WTSA_Fixer_Remove_Deprecated_Headers' ),
			'class-fixer-fix-wp-config-permissions.php' => array( 'WTSA_Fixer_Fix_WP_Config_Permissions' ),
			'class-fixer-convert-myisam.php' => array( 'WTSA_Fixer_Convert_MyISAM' ),
			'class-fixer-clean-transients.php' => array( 'WTSA_Fixer_Clean_Transients' ),
			'class-fixer-clean-revisions.php' => array( 'WTSA_Fixer_Clean_Revisions' ),
			'class-fixer-clean-spam.php' => array( 'WTSA_Fixer_Clean_Spam' ),
			'class-fixer-clean-trash.php' => array( 'WTSA_Fixer_Clean_Trash' ),
			'class-fixer-optimize-autoload.php' => array( 'WTSA_Fixer_Optimize_Autoload' ),
			'class-fixer-clean-orphaned-meta.php' => array( 'WTSA_Fixer_Clean_Orphaned_Meta' ),
			'class-fixer-optimize-tables.php' => array( 'WTSA_Fixer_Optimize_Tables' ),
			'class-fixer-clean-action-scheduler.php' => array( 'WTSA_Fixer_Clean_Action_Scheduler' ),
			'class-fixer-convert-tables-utf8mb4.php' => array( 'WTSA_Fixer_Convert_Tables_Utf8mb4' ),
			'class-fixer-disable-jquery-migrate.php' => array( 'WTSA_Fixer_Disable_jQuery_Migrate' ),
			'class-fixer-hide-welcome-panel.php' => array( 'WTSA_Fixer_Hide_Welcome_Panel' ),
			'class-fixer-enable-webp-output.php' => array( 'WTSA_Fixer_Enable_Webp_Output' ),
			'class-fixer-conditional-comment-reply.php' => array( 'WTSA_Fixer_Conditional_Comment_Reply' ),
			'class-fixer-restore-speculative-loading.php' => array( 'WTSA_Fixer_Restore_Speculative_Loading' ),
			'class-fixer-disable-update-nags.php' => array( 'WTSA_Fixer_Disable_Update_Nags' ),
			'class-fixer-cleanup.php' => array( 'WTSA_Fixer_Disable_Comments', 'WTSA_Fixer_Disable_Pingbacks', 'WTSA_Fixer_Clean_Dashboard_Widgets', 'WTSA_Fixer_Simplify_Admin_Bar', 'WTSA_Fixer_Unregister_Unused_Widgets', 'WTSA_Fixer_Restrict_Rest_API', 'WTSA_Fixer_Clean_Orphaned_Cron', 'WTSA_Fixer_Clean_Auto_Drafts' ),
			'class-fixer-defer-scripts.php' => array( 'WTSA_Fixer_Defer_Scripts' ),
			'class-fixer-elementor-optimize.php' => array( 'WTSA_Fixer_Elementor_Optimize' ),
			'class-fixer-divi-optimize.php' => array( 'WTSA_Fixer_Divi_Optimize' ),
			'class-fixer-add-skip-link.php' => array( 'WTSA_Fixer_Add_Skip_Link' ),
			'class-fixer-add-hsts.php' => array( 'WTSA_Fixer_Add_HSTS' ),
			'class-fixer-add-security-headers.php' => array( 'WTSA_Fixer_Add_Security_Headers' ),
			'class-fixer-add-gzip.php' => array( 'WTSA_Fixer_Add_GZIP' ),
			'class-fixer-add-browser-caching.php' => array( 'WTSA_Fixer_Add_Browser_Caching' ),
			'class-fixer-fix-mixed-content-db.php' => array( 'WTSA_Fixer_Fix_Mixed_Content_In_DB' ),
			'class-fixer-fix-staging-urls.php' => array( 'WTSA_Fixer_Fix_Staging_Urls' ),
			'class-fixer-fix-staging-urls-meta.php' => array( 'WTSA_Fixer_Fix_Staging_Urls_Meta' ),
			'class-fixer-add-security-txt.php' => array( 'WTSA_Fixer_Add_Security_Txt' ),
			'class-fixer-draft-sample-content.php' => array( 'WTSA_Fixer_Draft_Sample_Content' ),
			'class-fixer-fix-mailto-links.php' => array( 'WTSA_Fixer_Fix_Mailto_Links' ),
			'class-fixer-clean-404-log.php' => array( 'WTSA_Fixer_Clean_404_Log' ),
		);

		$premium_files = array();
		

		$this->fixers = array();

		foreach ( array_merge( $free_files, $premium_files ) as $file => $class_names ) {
			$path = $fixer_dir . $file;
			if ( ! file_exists( $path ) ) {
				continue;
			}
			require_once $path;
			foreach ( $class_names as $class_name ) {
				if ( class_exists( $class_name ) ) {
					$this->fixers[] = new $class_name();
				}
			}
		}

		/**
		 * Register additional fixers.
		 *
		 * @param WTSA_Fixer_Base[] $fixers Registered fixers.
		 */
		$this->fixers = apply_filters( 'wtsa_fixers', $this->fixers );
	}

	/**
	 * Fixer categories that stay Pro: search visibility and WooCommerce.
	 *
	 * THE free/Pro dividing line for fixes (3.3): every fixer whose
	 * get_category() is not listed here is a free one-click fix with undo.
	 * build/tools/fixer-map.php reads this list from the source with a regex,
	 * so keep it a single literal array( '...' ) return.
	 *
	 * @since 3.3.0
	 *
	 * @return string[]
	 */
	public static function pro_categories() {
		return array( 'seo', 'woocommerce' );
	}

	/**
	 * Whether a fixer belongs to the free set (its category is not Pro).
	 *
	 * @since 3.3.0
	 *
	 * @param WTSA_Fixer_Base $fixer Fixer instance.
	 * @return bool
	 */
	public static function is_free_fixer( $fixer ) {
		return is_object( $fixer )
			&& method_exists( $fixer, 'get_category' )
			&& ! in_array( (string) $fixer->get_category(), self::pro_categories(), true );
	}

	/**
	 * The free action slugs among this manager's registered fixers.
	 *
	 * @since 3.3.0
	 *
	 * @return string[] Fixer action slugs, in registration order.
	 */
	public function get_free_actions() {
		if ( null === $this->free_cache ) {
			$this->free_cache = array();

			foreach ( $this->fixers as $fixer ) {
				if ( self::is_free_fixer( $fixer ) ) {
					$this->free_cache[] = $fixer->get_action();
				}
			}
		}

		return $this->free_cache;
	}

	/**
	 * The one-click fixes that need no licence (the free set).
	 *
	 * Derived, not listed: every registered fixer whose get_category() is not
	 * in pro_categories(). Both builds read it: the free build's apply/revert
	 * AJAX is restricted to it (and the free build registers nothing else),
	 * and the Pro build lets these through without a licence. Static entry
	 * point over the singleton's registered set.
	 *
	 * @since 3.3.0
	 *
	 * @return string[] Fixer action slugs.
	 */
	public static function free_actions() {
		// Never construct the manager from inside its own constructor (a
		// fixer constructor or a wtsa_fixers callback asking for the set).
		if ( null === self::$instance && self::$constructing ) {
			return array();
		}

		return self::instance()->get_free_actions();
	}

	/**
	 * Every switchable optimization and the wtsa_* option that stores it.
	 *
	 * Derived from the fixer registry, so it can never drift from what the
	 * Optimize page offers. Used by the free build (which has no optimizer) to
	 * list and clear optimizations left behind by a Premium license.
	 *
	 * One-time database cleanups are excluded on purpose: they hold no
	 * "active" state and are undone from the Fixes page, not switched off.
	 * Options belonging to another plugin (WooCommerce's own settings) are
	 * excluded too - clearing those is not this cleanup's business.
	 *
	 * @return array<string,array> Slug => { option, options, name, type }.
	 */
	public function get_optimization_options() {
		$list = array();

		foreach ( $this->fixers as $fixer ) {
			if ( ! $fixer->is_optimizer_item() || $fixer->is_one_time_cleanup() ) {
				continue;
			}

			$options = array_values(
				array_filter(
					$fixer->get_state_option_names(),
					function ( $option ) {
						return 0 === strncmp( $option, 'wtsa_', 5 );
					}
				)
			);

			if ( empty( $options ) ) {
				continue;
			}

			$list[ $fixer->get_action() ] = array(
				'option'  => $options[0],
				'options' => $options,
				'name'    => $fixer->get_label(),
				'type'    => $fixer->get_optimizer_type(),
			);
		}

		return $list;
	}

	/**
	 * Every action slug (canonical and legacy) of a one-time cleanup fixer.
	 *
	 * The single source for "which wtsa_backups.fix_action values are
	 * one-time runs" (WTSA_Fixer_Base::get_one_time_cleanup_actions(),
	 * WTSA_Backup_Manager::cleanup_expired()). Legacy slugs are included
	 * because records written before a slug was canonicalised still carry
	 * the old value.
	 *
	 * @since 3.3.0
	 *
	 * @return string[]
	 */
	public function get_one_time_actions() {
		$actions = array();

		foreach ( $this->fixers as $fixer ) {
			if ( $fixer->is_one_time_cleanup() ) {
				$actions = array_merge( $actions, $fixer->get_all_actions() );
			}
		}

		return array_values( array_unique( $actions ) );
	}

	/**
	 * Get all fixers.
	 *
	 * @return WTSA_Fixer_Base[]
	 */
	public function get_all() {
		return $this->fixers;
	}

	/**
	 * Get all fixers (alias for get_all).
	 *
	 * Used by WTSA_Fix_Registry.
	 *
	 * @return WTSA_Fixer_Base[]
	 */
	public function get_all_fixers() {
		return $this->fixers;
	}

	/**
	 * Get fixer by action slug.
	 *
	 * Legacy slugs resolve too (see WTSA_Fixer_Base::get_legacy_actions()), so
	 * a wtsa_backups row written before a slug was canonicalised still finds
	 * its fixer and stays revertible.
	 *
	 * @param string $action Action slug, canonical or legacy.
	 * @return WTSA_Fixer_Base|null
	 */
	public function get_fixer( $action ) {
		foreach ( $this->fixers as $fixer ) {
			if ( $fixer->get_action() === $action ) {
				return $fixer;
			}
		}

		foreach ( $this->fixers as $fixer ) {
			if ( in_array( $action, $fixer->get_legacy_actions(), true ) ) {
				return $fixer;
			}
		}

		return null;
	}

	/**
	 * Resolve a possibly-legacy slug to its canonical fixer action.
	 *
	 * @param string $action Action slug, canonical or legacy.
	 * @return string Canonical slug, or the input when nothing matches.
	 */
	public function resolve_action( $action ) {
		$fixer = $this->get_fixer( $action );

		return $fixer ? $fixer->get_action() : $action;
	}

	/**
	 * Get every fixer that the Optimize page should show a card for.
	 *
	 * @return WTSA_Fixer_Base[] Keyed by canonical action slug.
	 */
	public function get_optimizer_fixers() {
		$items = array();

		foreach ( $this->fixers as $fixer ) {
			if ( $fixer->is_optimizer_item() ) {
				$items[ $fixer->get_action() ] = $fixer;
			}
		}

		return $items;
	}

	/**
	 * Get fixers by category.
	 *
	 * @param string $category Category name.
	 * @return WTSA_Fixer_Base[]
	 */
	public function get_by_category( $category ) {
		return array_filter(
			$this->fixers,
			function ( $fixer ) use ( $category ) {
				return $fixer->get_category() === $category;
			}
		);
	}

	/**
	 * Get fixers by type.
	 *
	 * @param string $type Fix type.
	 * @return WTSA_Fixer_Base[]
	 */
	public function get_by_type( $type ) {
		return array_filter(
			$this->fixers,
			function ( $fixer ) use ( $type ) {
				return $fixer->get_type() === $type;
			}
		);
	}

	/**
	 * Get fixer for a specific issue type.
	 *
	 * Duplicate claims are resolved deterministically: the FIRST registered
	 * fixer wins, exactly as in WTSA_Fix_Registry (no exceptions since 3.3).
	 * When the registry is available it is used directly so both code paths
	 * always return the same fixer for a given issue type.
	 *
	 * @param string $issue_type Issue type slug.
	 * @return WTSA_Fixer_Base|null
	 */
	public function get_fixer_for_issue( $issue_type ) {
		// Delegate to the registry - single source of truth for the mapping.
		if ( class_exists( 'WTSA_Fix_Registry' ) ) {
			return WTSA_Fix_Registry::instance()->get_fixer_for_issue( $issue_type );
		}

		// Fallback: first registered fixer wins (same iteration order as the
		// registry, which is built from this manager's fixer list).
		$match = null;

		foreach ( $this->fixers as $fixer ) {
			if ( in_array( $issue_type, $fixer->get_related_issues(), true ) ) {
				if ( null === $match ) {
					$match = $fixer;
				} elseif ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
					error_log(
						sprintf(
							'WTSA: Issue type "%s" is claimed by both "%s" and "%s" - using "%s".',
							$issue_type,
							$match->get_action(),
							$fixer->get_action(),
							$match->get_action()
						)
					);
				}
			}
		}

		return $match;
	}

	/**
	 * Apply a fix.
	 *
	 * @param string $action Fix action slug.
	 * @return array Result with success and message.
	 */
	public function apply_fix( $action ) {
		$fixer = $this->get_fixer( $action );

		if ( ! $fixer ) {
			$this->logger->log( "Fix not found: {$action}", 'error' );
			return array(
				'success' => false,
				'message' => __( 'Unknown fix action.', 'technical-site-auditor' ),
			);
		}

		if ( ! $fixer->can_apply() ) {
			// Hand the fixer's own reason to the caller instead of a generic
			// "cannot be applied": the Fixes page shows it, and it is the only
			// thing that tells the user what to change (nginx, a read-only
			// wp-config, a missing plugin, ...).
			$status = $fixer->get_status_info();
			$reason = ( is_array( $status ) && ! empty( $status['reason'] ) )
				? (string) $status['reason']
				: __( 'This fix cannot be applied in the current environment.', 'technical-site-auditor' );

			$this->logger->log( "Fix cannot be applied: {$action}", 'warning', array( 'reason' => $reason ) );

			$result = array(
				'success' => false,
				'message' => $reason,
				'reason'  => $reason,
			);

			if ( is_array( $status ) && ! empty( $status['warning'] ) ) {
				$result['warning'] = (string) $status['warning'];
			}

			return $result;
		}

		$this->logger->log( "Applying fix: {$action}", 'info' );
		$result = $fixer->apply();

		if ( ! is_array( $result ) ) {
			$result = array(
				'success' => false,
				'message' => __( 'The fix returned an invalid result.', 'technical-site-auditor' ),
			);
		}

		$result = wp_parse_args(
			$result,
			array(
				'success' => false,
				'message' => '',
			)
		);

		// The apply may have written a backup row; drop the per-request cache
		// so is_active() reports the new state immediately.
		WTSA_Fixer_Base::flush_active_actions();

		if ( $result['success'] ) {
			$this->logger->log( "Fix applied successfully: {$action}", 'info', array( 'message' => $result['message'] ) );
		} else {
			$this->logger->log( "Fix failed: {$action}", 'error', array( 'message' => $result['message'] ) );
		}

		/**
		 * Fires after a fix is applied.
		 *
		 * @param string $action Fix action slug.
		 * @param array  $result Result array: success, message, optional
		 *                       warning (always shown by the UI) and backup_id.
		 */
		do_action( 'wtsa_fix_applied', $action, $result );

		return self::with_verification( self::with_cache_purge( $result, $fixer ), $fixer );
	}

	/**
	 * Revert a fix.
	 *
	 * @param int $backup_id Backup ID.
	 * @return array Result with success and message.
	 */
	public function revert_fix( $backup_id ) {
		$backup = $this->backup->get_backup( $backup_id );

		if ( ! $backup ) {
			$this->logger->log( "Backup not found: {$backup_id}", 'error' );
			return array(
				'success' => false,
				'message' => __( 'Backup not found.', 'technical-site-auditor' ),
			);
		}

		if ( ! $backup['can_revert'] ) {
			$this->logger->log( "Fix cannot be reverted: {$backup['fix_action']}", 'warning' );
			return array(
				'success' => false,
				'message' => __( 'This fix cannot be reverted.', 'technical-site-auditor' ),
			);
		}

		if ( ! $backup['is_active'] ) {
			return array(
				'success' => false,
				'message' => __( 'This fix has already been reverted.', 'technical-site-auditor' ),
			);
		}

		$fixer = $this->get_fixer( $backup['fix_action'] );

		if ( ! $fixer ) {
			$this->logger->log( "Fixer not found for backup: {$backup['fix_action']}", 'error' );
			return array(
				'success' => false,
				'message' => __( 'Fixer not found for this backup.', 'technical-site-auditor' ),
			);
		}

		$this->logger->log( "Reverting fix: {$backup['fix_action']}", 'info', array( 'backup_id' => $backup_id ) );

		// The backup record ID is passed as a fallback: row-backed fixers store
		// it in original_data too, but a run that died before writing it would
		// otherwise leave its captured rows unreachable.
		$result = $fixer->revert( $backup['original_data'], (int) $backup['id'] );

		if ( ! is_array( $result ) ) {
			$result = array(
				'success' => false,
				'message' => __( 'The fix returned an invalid result.', 'technical-site-auditor' ),
			);
		}

		$result = wp_parse_args(
			$result,
			array(
				'success' => false,
				'message' => '',
			)
		);

		if ( $result['success'] ) {
			$this->backup->mark_reverted( $backup_id );

			// A successful revert must also switch the fix off. Fixers that
			// keep a bookkeeping option next to their real state (caching,
			// gzip, readme, ...) used to leave it behind, so the card kept
			// reading "active" after the undo. Only the fixer's own wtsa_*
			// options are deleted - never a core or third-party option.
			self::delete_fixer_options( $fixer );
			self::forget_verification( (string) $backup['fix_action'] );

			WTSA_Fixer_Base::flush_active_actions();
			$this->logger->log( "Fix reverted successfully: {$backup['fix_action']}", 'info' );
		} else {
			$this->logger->log( "Revert failed: {$backup['fix_action']}", 'error', array( 'message' => $result['message'] ) );
		}

		/**
		 * Fires after a fix is reverted.
		 *
		 * @param string $action    Fix action slug.
		 * @param array  $result    Result array.
		 * @param int    $backup_id Backup ID.
		 */
		do_action( 'wtsa_fix_reverted', $backup['fix_action'], $result, $backup_id );

		return self::with_cache_purge( $result, $fixer );
	}

	// =========================================================================
	// PAGE CACHE PURGE (3.3)
	// =========================================================================

	/**
	 * Whether a successful apply/undo of this fixer can change what visitors
	 * are served. A one-time cleanup of database tables (revisions, spam,
	 * OPTIMIZE TABLE, charset conversion) does not, so it purges nothing.
	 *
	 * @param WTSA_Fixer_Base|null $fixer Fixer, null when unknown (purge).
	 * @return bool
	 */
	public static function needs_cache_purge( $fixer ) {
		if ( ! is_object( $fixer ) || ! method_exists( $fixer, 'is_one_time_cleanup' ) ) {
			return true;
		}

		return ! ( $fixer->is_one_time_cleanup() && in_array( $fixer->get_type(), array( 'table', 'database' ), true ) );
	}

	/**
	 * Option that remembers the last front-end verification per fix:
	 * action => array( 'ok' => bool, 'time' => int ).
	 */
	const VERIFY_OPTION = 'wtsa_fix_verified';

	/**
	 * Actions already verified in this request (the Pro Fixes page reaches
	 * apply through more than one layer).
	 *
	 * @var array<string,bool>
	 */
	private static $verified_now = array();

	/**
	 * Add the fixer's own proof to a successful apply result.
	 *
	 * Runs WTSA_Fixer_Base::verify_effect() after the cache purge. True adds
	 * "Verified on the front end." to the message; false adds a warning
	 * (always shown by the UI) that says the fix is on but its effect was
	 * not seen. Null changes nothing. Batches (presets, maintenance) skip
	 * it: one loopback request per fix would make them crawl.
	 *
	 * @since 3.4.0
	 *
	 * @param array                $result Apply result.
	 * @param WTSA_Fixer_Base|null $fixer  Fixer.
	 * @return array
	 */
	public static function with_verification( $result, $fixer = null ) {
		if ( ! is_array( $result ) || empty( $result['success'] ) || ! $fixer instanceof WTSA_Fixer_Base ) {
			return $result;
		}

		if ( self::$purge_deferred > 0 || $fixer->is_one_time_cleanup() ) {
			return $result;
		}

		$action = (string) $fixer->get_action();

		if ( isset( self::$verified_now[ $action ] ) ) {
			return $result;
		}

		try {
			$verified = $fixer->verify_effect();
		} catch ( Throwable $e ) {
			$verified = null;
		}

		if ( null === $verified ) {
			return $result;
		}

		self::$verified_now[ $action ] = true;

		$stored = get_option( self::VERIFY_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$stored[ $action ] = array(
			'ok'   => (bool) $verified,
			'time' => time(),
		);

		update_option( self::VERIFY_OPTION, $stored, false );

		$result['verified'] = (bool) $verified;

		if ( $verified ) {
			$result['message'] = trim( ( isset( $result['message'] ) ? (string) $result['message'] : '' ) . ' ' . __( 'Verified on the front end.', 'technical-site-auditor' ) );
		} else {
			$note = __( 'The fix is switched on, but its effect was not seen on a logged-out request to the site just now. A page cache or CDN may still be serving the old page, or the theme, the server or another plugin overrides it. Clear caches and scan again: if the issue is still found it is listed under "Fix active, still detected".', 'technical-site-auditor' );

			$result['warning'] = trim( ( ! empty( $result['warning'] ) ? (string) $result['warning'] . ' ' : '' ) . $note );
		}

		return $result;
	}

	/**
	 * The stored front-end verification of a fix, if any.
	 *
	 * @since 3.4.0
	 *
	 * @param string $action Fix action.
	 * @return array|null array( 'ok' => bool, 'time' => int ) or null.
	 */
	public static function get_verification( $action ) {
		$stored = get_option( self::VERIFY_OPTION, array() );

		if ( ! is_array( $stored ) || ! isset( $stored[ $action ]['time'] ) ) {
			return null;
		}

		return array(
			'ok'   => ! empty( $stored[ $action ]['ok'] ),
			'time' => (int) $stored[ $action ]['time'],
		);
	}

	/**
	 * Forget a fix's verification (it was switched off).
	 *
	 * @since 3.4.0
	 *
	 * @param string $action Fix action.
	 * @return void
	 */
	public static function forget_verification( $action ) {
		$stored = get_option( self::VERIFY_OPTION, array() );

		if ( is_array( $stored ) && isset( $stored[ $action ] ) ) {
			unset( $stored[ $action ] );
			update_option( self::VERIFY_OPTION, $stored, false );
		}

		unset( self::$verified_now[ $action ] );
	}

	/**
	 * Purge the page caches after a successful fix result and say so in the
	 * message ("Purged: WP Rocket."). While deferred (a preset, "turn off
	 * all", a maintenance run) the purge is remembered and done once by
	 * flush_deferred_cache_purge().
	 *
	 * @param array                $result Fix result (success, message, ...).
	 * @param WTSA_Fixer_Base|null $fixer  The fixer that produced it.
	 * @return array The result, with 'purged_caches' and the message suffix
	 *               when something was purged.
	 */
	public static function with_cache_purge( $result, $fixer = null ) {
		if ( ! is_array( $result ) || empty( $result['success'] ) || ! self::needs_cache_purge( $fixer ) ) {
			return $result;
		}

		if ( self::$purge_deferred > 0 ) {
			self::$purge_pending = true;

			return $result;
		}

		return self::add_purged_to_result( $result, wtsa_purge_page_caches() );
	}

	/**
	 * Start a batch: purges requested until the matching
	 * flush_deferred_cache_purge() are done once, at the end.
	 *
	 * @return void
	 */
	public static function defer_cache_purge() {
		++self::$purge_deferred;
	}

	/**
	 * End a batch started with defer_cache_purge(); purge once if any fix in
	 * it asked for a purge.
	 *
	 * @param array $result Batch result to report the purge in.
	 * @return array
	 */
	public static function flush_deferred_cache_purge( $result = array() ) {
		self::$purge_deferred = max( 0, self::$purge_deferred - 1 );

		if ( self::$purge_deferred > 0 || ! self::$purge_pending ) {
			return $result;
		}

		self::$purge_pending = false;

		return self::add_purged_to_result( is_array( $result ) ? $result : array(), wtsa_purge_page_caches() );
	}

	/**
	 * Append "Purged: ..." to a result message.
	 *
	 * @param array    $result Result array.
	 * @param string[] $purged Cache names from wtsa_purge_page_caches().
	 * @return array
	 */
	private static function add_purged_to_result( array $result, $purged ) {
		if ( empty( $purged ) || ! is_array( $purged ) ) {
			return $result;
		}

		$result['purged_caches'] = $purged;
		$result['message']       = trim(
			( isset( $result['message'] ) ? (string) $result['message'] : '' ) . ' ' . sprintf(
				/* translators: %s: comma-separated cache plugin names, e.g. "WP Rocket, LiteSpeed Cache" */
				__( 'Purged: %s.', 'technical-site-auditor' ),
				implode( ', ', $purged )
			)
		);

		return $result;
	}

	/**
	 * Delete the wtsa_* state options a fixer owns.
	 *
	 * Canonical plus legacy names (WTSA_Fixer_Base::get_state_option_names()),
	 * filtered to the plugin's own prefix so a fixer whose state is a core or
	 * WooCommerce option can never have that option deleted here.
	 *
	 * @param WTSA_Fixer_Base $fixer Fixer instance.
	 * @return string[] The option names that were deleted.
	 */
	public static function delete_fixer_options( $fixer ) {
		$deleted = array();

		if ( ! is_object( $fixer ) || ! method_exists( $fixer, 'get_state_option_names' ) ) {
			return $deleted;
		}

		foreach ( (array) $fixer->get_state_option_names() as $option ) {
			if ( ! is_string( $option ) || 0 !== strncmp( $option, 'wtsa_', 5 ) ) {
				continue;
			}

			if ( false !== get_option( $option, false ) ) {
				delete_option( $option );
				$deleted[] = $option;
			}
		}

		return $deleted;
	}

	/**
	 * Get all active fixes.
	 *
	 * @return array List of active fixes.
	 */
	public function get_active_fixes() {
		return $this->backup->get_active_fixes();
	}

	/**
	 * Get fix history.
	 *
	 * @param int $limit Number of records.
	 * @return array List of fixes.
	 */
	public function get_history( $limit = 100 ) {
		return $this->backup->get_history( $limit );
	}

	/**
	 * Get available fixes grouped by category.
	 *
	 * @return array Grouped fixers.
	 */
	public function get_available_grouped() {
		$grouped = array(
			'security'    => array(),
			'database'    => array(),
			'performance' => array(),
			'assets'      => array(),
			'pagebuilder' => array(),
			'other'       => array(),
		);

		foreach ( $this->fixers as $fixer ) {
			$category = $fixer->get_category();

			if ( ! isset( $grouped[ $category ] ) ) {
				$category = 'other';
			}

			// Get status info with reason.
			$status_info = $fixer->get_status_info();
			$action      = $fixer->get_action();
			$active_fix  = $this->backup->get_active_fix( $action );

			// The fixer is the authority on its own state: a fix switched on
			// from the Optimize page stores an option and may have no backup
			// row, and it must still read as active here.
			$is_active = $fixer->is_active();

			// Whether the undo button is shown must come from the backup row of
			// this particular run, not from the class-level capability: a run
			// whose backup could not be written has can_revert = 0 and would
			// fail in revert_fix(). Fixers with no active run fall back to the
			// class-level answer so the UI can still explain the capability.
			$can_revert = $is_active
				? ! empty( $active_fix['can_revert'] )
				: $fixer->can_revert();

			$grouped[ $category ][] = array(
				'action'        => $action,
				'description'   => $fixer->get_description(),
				'can_apply'     => $status_info['can_apply'],
				'status_reason' => $status_info['reason'],
				'is_active'     => $is_active,
				'can_revert'    => $can_revert,
			);
		}

		return $grouped;
	}
}
