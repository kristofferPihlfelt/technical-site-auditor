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
	 * Get singleton instance.
	 *
	 * @return WTSA_Fixer_Manager
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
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

		// Security fixers.
		$security_fixers = array(
			'class-fixer-disable-xmlrpc.php',
			'class-fixer-disable-file-editing.php',
			'class-fixer-hide-versions.php',
			'class-fixer-hide-php-version.php',
			'class-fixer-block-user-enum.php',
			'class-fixer-protect-debug-log.php',
			'class-fixer-delete-readme.php',
			'class-fixer-enable-auto-updates.php',
			'class-fixer-block-install-php.php',
			'class-fixer-disable-directory-listing.php',
			'class-fixer-security-extras.php',
		);

		// Database fixers.
		$database_fixers = array(
			'class-fixer-convert-myisam.php',
			'class-fixer-clean-transients.php',
			'class-fixer-clean-revisions.php',
			'class-fixer-clean-spam.php',
			'class-fixer-clean-trash.php',
			'class-fixer-optimize-autoload.php',
			'class-fixer-clean-orphaned-meta.php',
			'class-fixer-optimize-tables.php',
		);

		// Performance fixers.
		$performance_fixers = array(
			'class-fixer-heartbeat.php',
			'class-fixer-disable-jquery-migrate.php',
			'class-fixer-disable-emoji.php',
			'class-fixer-disable-oembed.php',
			'class-fixer-remove-query-strings.php',
			'class-fixer-lazy-load-iframes.php',
			'class-fixer-hide-welcome-panel.php',
			'class-fixer-optimize-global-styles.php',
			'class-fixer-wp-head-cleanup.php',
			'class-fixer-cleanup.php',
		);

		// Asset fixers.
		$asset_fixers = array(
			'class-fixer-defer-scripts.php',
			'class-fixer-font-display.php',
			'class-fixer-add-preconnect.php',
		);

		// Page builder fixers.
		$pagebuilder_fixers = array(
			'class-fixer-elementor-optimize.php',
			'class-fixer-divi-optimize.php',
		);

		// Other fixers.
		$other_fixers = array(
			'class-fixer-mixed-content.php',
			'class-fixer-add-noopener.php',
			'class-fixer-add-html-lang.php',
			'class-fixer-redirect-chain.php',
		);

		// Htaccess fixers.
		$htaccess_fixers = array(
			'class-fixer-add-hsts.php',
			'class-fixer-add-security-headers.php',
			'class-fixer-add-gzip.php',
			'class-fixer-add-browser-caching.php',
		);

		// WooCommerce fixers.
		$woocommerce_fixers = array(
			'class-fixer-woocommerce-settings.php',
			'class-fixer-woocommerce-performance.php',
		);

		// Content fixers.
		$content_fixers = array(
			'class-fixer-content-links.php',
		);

		// SEO fixers.
		$seo_fixers = array(
			'class-fixer-seo-noindex.php',
		);

		$all_fixers = array_merge(
			$security_fixers,
			$database_fixers,
			$performance_fixers,
			$asset_fixers,
			$pagebuilder_fixers,
			$other_fixers,
			$htaccess_fixers,
			$woocommerce_fixers,
			$content_fixers,
			$seo_fixers
		);

		// Load and instantiate fixers.
		foreach ( $all_fixers as $file ) {
			$path = $fixer_dir . $file;
			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}

		// Register all fixers.
		$this->fixers = array();

		// Security.
		if ( class_exists( 'WTSA_Fixer_Disable_XMLRPC' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_XMLRPC();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_File_Editing' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_File_Editing();
		}
		if ( class_exists( 'WTSA_Fixer_Hide_Versions' ) ) {
			$this->fixers[] = new WTSA_Fixer_Hide_Versions();
		}
		if ( class_exists( 'WTSA_Fixer_Hide_PHP_Version' ) ) {
			$this->fixers[] = new WTSA_Fixer_Hide_PHP_Version();
		}
		if ( class_exists( 'WTSA_Fixer_Block_User_Enum' ) ) {
			$this->fixers[] = new WTSA_Fixer_Block_User_Enum();
		}
		if ( class_exists( 'WTSA_Fixer_Protect_Debug_Log' ) ) {
			$this->fixers[] = new WTSA_Fixer_Protect_Debug_Log();
		}
		if ( class_exists( 'WTSA_Fixer_Delete_Readme' ) ) {
			$this->fixers[] = new WTSA_Fixer_Delete_Readme();
		}
		if ( class_exists( 'WTSA_Fixer_Enable_Auto_Updates' ) ) {
			$this->fixers[] = new WTSA_Fixer_Enable_Auto_Updates();
		}
		if ( class_exists( 'WTSA_Fixer_Block_Install_Php' ) ) {
			$this->fixers[] = new WTSA_Fixer_Block_Install_Php();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Directory_Listing' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Directory_Listing();
		}
		if ( class_exists( 'WTSA_Fixer_Block_Author_Enumeration' ) ) {
			$this->fixers[] = new WTSA_Fixer_Block_Author_Enumeration();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Application_Passwords' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Application_Passwords();
		}

		// Database.
		if ( class_exists( 'WTSA_Fixer_Convert_MyISAM' ) ) {
			$this->fixers[] = new WTSA_Fixer_Convert_MyISAM();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Transients' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Transients();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Revisions' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Revisions();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Spam' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Spam();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Trash' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Trash();
		}
		if ( class_exists( 'WTSA_Fixer_Optimize_Autoload' ) ) {
			$this->fixers[] = new WTSA_Fixer_Optimize_Autoload();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Orphaned_Meta' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Orphaned_Meta();
		}
		if ( class_exists( 'WTSA_Fixer_Optimize_Tables' ) ) {
			$this->fixers[] = new WTSA_Fixer_Optimize_Tables();
		}

		// Performance.
		if ( class_exists( 'WTSA_Fixer_Heartbeat' ) ) {
			$this->fixers[] = new WTSA_Fixer_Heartbeat();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_jQuery_Migrate' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_jQuery_Migrate();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Emoji' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Emoji();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_oEmbed' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_oEmbed();
		}
		if ( class_exists( 'WTSA_Fixer_Remove_Query_Strings' ) ) {
			$this->fixers[] = new WTSA_Fixer_Remove_Query_Strings();
		}
		if ( class_exists( 'WTSA_Fixer_Lazy_Load_Iframes' ) ) {
			$this->fixers[] = new WTSA_Fixer_Lazy_Load_Iframes();
		}
		if ( class_exists( 'WTSA_Fixer_Hide_Welcome_Panel' ) ) {
			$this->fixers[] = new WTSA_Fixer_Hide_Welcome_Panel();
		}
		if ( class_exists( 'WTSA_Fixer_Optimize_Global_Styles' ) ) {
			$this->fixers[] = new WTSA_Fixer_Optimize_Global_Styles();
		}

		// WP Head Cleanup fixers.
		if ( class_exists( 'WTSA_Fixer_Disable_Dashicons_Frontend' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Dashicons_Frontend();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Feed_Links' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Feed_Links();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_RSD_Link' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_RSD_Link();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_WLW_Manifest' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_WLW_Manifest();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Shortlink' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Shortlink();
		}
		if ( class_exists( 'WTSA_Fixer_Conditional_Block_CSS' ) ) {
			$this->fixers[] = new WTSA_Fixer_Conditional_Block_CSS();
		}

		// Cleanup fixers.
		if ( class_exists( 'WTSA_Fixer_Disable_Comments' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Comments();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Pingbacks' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Pingbacks();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Dashboard_Widgets' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Dashboard_Widgets();
		}
		if ( class_exists( 'WTSA_Fixer_Simplify_Admin_Bar' ) ) {
			$this->fixers[] = new WTSA_Fixer_Simplify_Admin_Bar();
		}
		if ( class_exists( 'WTSA_Fixer_Unregister_Unused_Widgets' ) ) {
			$this->fixers[] = new WTSA_Fixer_Unregister_Unused_Widgets();
		}
		if ( class_exists( 'WTSA_Fixer_Restrict_Rest_API' ) ) {
			$this->fixers[] = new WTSA_Fixer_Restrict_Rest_API();
		}
		if ( class_exists( 'WTSA_Fixer_Disable_Rest_Users' ) ) {
			$this->fixers[] = new WTSA_Fixer_Disable_Rest_Users();
		}
		if ( class_exists( 'WTSA_Fixer_Remove_Generator' ) ) {
			$this->fixers[] = new WTSA_Fixer_Remove_Generator();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Orphaned_Cron' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Orphaned_Cron();
		}
		if ( class_exists( 'WTSA_Fixer_Clean_Auto_Drafts' ) ) {
			$this->fixers[] = new WTSA_Fixer_Clean_Auto_Drafts();
		}

		// Assets.
		if ( class_exists( 'WTSA_Fixer_Defer_Scripts' ) ) {
			$this->fixers[] = new WTSA_Fixer_Defer_Scripts();
		}
		if ( class_exists( 'WTSA_Fixer_Font_Display' ) ) {
			$this->fixers[] = new WTSA_Fixer_Font_Display();
		}
		if ( class_exists( 'WTSA_Fixer_Add_Preconnect' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_Preconnect();
		}

		// Page builders.
		if ( class_exists( 'WTSA_Fixer_Elementor_Optimize' ) ) {
			$this->fixers[] = new WTSA_Fixer_Elementor_Optimize();
		}
		if ( class_exists( 'WTSA_Fixer_Divi_Optimize' ) ) {
			$this->fixers[] = new WTSA_Fixer_Divi_Optimize();
		}

		// Other.
		if ( class_exists( 'WTSA_Fixer_Mixed_Content' ) ) {
			$this->fixers[] = new WTSA_Fixer_Mixed_Content();
		}
		if ( class_exists( 'WTSA_Fixer_Add_Noopener' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_Noopener();
		}
		if ( class_exists( 'WTSA_Fixer_Add_Html_Lang' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_Html_Lang();
		}
		if ( class_exists( 'WTSA_Fixer_Redirect_Chain' ) ) {
			$this->fixers[] = new WTSA_Fixer_Redirect_Chain();
		}

		// Htaccess fixers.
		if ( class_exists( 'WTSA_Fixer_Add_HSTS' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_HSTS();
		}
		if ( class_exists( 'WTSA_Fixer_Add_Security_Headers' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_Security_Headers();
		}
		if ( class_exists( 'WTSA_Fixer_Add_GZIP' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_GZIP();
		}
		if ( class_exists( 'WTSA_Fixer_Add_Browser_Caching' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_Browser_Caching();
		}

		// WooCommerce settings fixers.
		if ( class_exists( 'WTSA_Fixer_WC_Hide_Out_Of_Stock' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Hide_Out_Of_Stock();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Enable_Low_Stock_Notify' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Enable_Low_Stock_Notify();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Enable_Reviews' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Enable_Reviews();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Enable_Ajax_Cart' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Enable_Ajax_Cart();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Disable_Marketplace_Suggestions' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Disable_Marketplace_Suggestions();
		}

		// WooCommerce performance fixers.
		if ( class_exists( 'WTSA_Fixer_WC_Disable_Cart_Fragments' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Disable_Cart_Fragments();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Conditional_Assets' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Conditional_Assets();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Disable_Password_Meter' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Disable_Password_Meter();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Disable_Marketing_Hub' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Disable_Marketing_Hub();
		}
		if ( class_exists( 'WTSA_Fixer_WC_Clean_Transients' ) ) {
			$this->fixers[] = new WTSA_Fixer_WC_Clean_Transients();
		}

		// Content link fixers.
		if ( class_exists( 'WTSA_Fixer_Update_Redirect_Links' ) ) {
			$this->fixers[] = new WTSA_Fixer_Update_Redirect_Links();
		}
		if ( class_exists( 'WTSA_Fixer_Fix_Mixed_Content_In_DB' ) ) {
			$this->fixers[] = new WTSA_Fixer_Fix_Mixed_Content_In_DB();
		}

		// SEO noindex fixers.
		if ( class_exists( 'WTSA_Fixer_Noindex_Empty_Taxonomy' ) ) {
			$this->fixers[] = new WTSA_Fixer_Noindex_Empty_Taxonomy();
		}
		if ( class_exists( 'WTSA_Fixer_Noindex_Attachments' ) ) {
			$this->fixers[] = new WTSA_Fixer_Noindex_Attachments();
		}
		if ( class_exists( 'WTSA_Fixer_Noindex_Empty_Product_Cat' ) ) {
			$this->fixers[] = new WTSA_Fixer_Noindex_Empty_Product_Cat();
		}
		if ( class_exists( 'WTSA_Fixer_Add_Canonical' ) ) {
			$this->fixers[] = new WTSA_Fixer_Add_Canonical();
		}

		/**
		 * Filter registered fixers.
		 *
		 * @param WTSA_Fixer_Base[] $fixers List of fixer instances.
		 */
		$this->fixers = apply_filters( 'wtsa_fixers', $this->fixers );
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
	 * @param string $action Action slug.
	 * @return WTSA_Fixer_Base|null
	 */
	public function get_fixer( $action ) {
		foreach ( $this->fixers as $fixer ) {
			if ( $fixer->get_action() === $action ) {
				return $fixer;
			}
		}
		return null;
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
	 * @param string $issue_type Issue type slug.
	 * @return WTSA_Fixer_Base|null
	 */
	public function get_fixer_for_issue( $issue_type ) {
		foreach ( $this->fixers as $fixer ) {
			if ( in_array( $issue_type, $fixer->get_related_issues(), true ) ) {
				return $fixer;
			}
		}
		return null;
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
			$status = $fixer->get_status_info();
			$this->logger->log( "Fix cannot be applied: {$action}", 'warning', array( 'reason' => $status['reason'] ?? 'Unknown' ) );
			return array(
				'success' => false,
				'message' => __( 'This fix cannot be applied.', 'technical-site-auditor' ),
			);
		}

		$this->logger->log( "Applying fix: {$action}", 'info' );
		$result = $fixer->apply();

		if ( $result['success'] ) {
			$this->logger->log( "Fix applied successfully: {$action}", 'info', array( 'message' => $result['message'] ) );
		} else {
			$this->logger->log( "Fix failed: {$action}", 'error', array( 'message' => $result['message'] ) );
		}

		/**
		 * Fires after a fix is applied.
		 *
		 * @param string $action Fix action slug.
		 * @param array  $result Result array.
		 */
		do_action( 'wtsa_fix_applied', $action, $result );

		return $result;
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
		$result = $fixer->revert( $backup['original_data'] );

		if ( $result['success'] ) {
			$this->backup->mark_reverted( $backup_id );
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

		return $result;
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

			$grouped[ $category ][] = array(
				'action'        => $fixer->get_action(),
				'description'   => $fixer->get_description(),
				'can_apply'     => $status_info['can_apply'],
				'status_reason' => $status_info['reason'],
				'is_active'     => $fixer->is_active(),
				'can_revert'    => $fixer->can_revert(),
			);
		}

		return $grouped;
	}
}
