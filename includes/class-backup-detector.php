<?php
/**
 * Backup Plugin Detector.
 *
 * Detects installed backup plugins and provides backup recommendations.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Backup_Detector class.
 *
 * Detects backup plugins and manages full site backup recommendations.
 */
class WTSA_Backup_Detector {

	/**
	 * Singleton instance.
	 *
	 * @var WTSA_Backup_Detector
	 */
	private static $instance = null;

	/**
	 * Known backup plugins.
	 *
	 * @var array
	 */
	private $known_plugins = array(
		'updraftplus/updraftplus.php' => array(
			'name'        => 'UpdraftPlus',
			'backup_url'  => 'admin.php?page=updraftplus',
			'description' => 'Go to UpdraftPlus and click "Backup Now"',
		),
		'backwpup/backwpup.php' => array(
			'name'        => 'BackWPup',
			'backup_url'  => 'admin.php?page=backwpupjobs',
			'description' => 'Go to BackWPup Jobs and run a backup',
		),
		'duplicator/duplicator.php' => array(
			'name'        => 'Duplicator',
			'backup_url'  => 'admin.php?page=duplicator',
			'description' => 'Go to Duplicator and create a new package',
		),
		'duplicator-pro/duplicator-pro.php' => array(
			'name'        => 'Duplicator Pro',
			'backup_url'  => 'admin.php?page=duplicator-pro',
			'description' => 'Go to Duplicator Pro and create a new package',
		),
		'all-in-one-wp-migration/all-in-one-wp-migration.php' => array(
			'name'        => 'All-in-One WP Migration',
			'backup_url'  => 'admin.php?page=ai1wm_export',
			'description' => 'Go to All-in-One WP Migration → Export',
		),
		'blogvault-real-time-backup/blogvault.php' => array(
			'name'        => 'BlogVault',
			'backup_url'  => 'admin.php?page=blogvault',
			'description' => 'Go to BlogVault dashboard to create a backup',
		),
		'wpvivid-backuprestore/wpvivid-backuprestore.php' => array(
			'name'        => 'WPvivid',
			'backup_url'  => 'admin.php?page=wpvivid-dashboard',
			'description' => 'Go to WPvivid and click "Backup Now"',
		),
		'jetpack/jetpack.php' => array(
			'name'        => 'Jetpack (VaultPress)',
			'backup_url'  => 'admin.php?page=jetpack#/backup',
			'description' => 'Go to Jetpack → Backup (requires paid plan)',
			'check_feature' => 'backup', // Jetpack needs specific feature check
		),
		'backupwordpress/backupwordpress.php' => array(
			'name'        => 'BackUpWordPress',
			'backup_url'  => 'admin.php?page=backupwordpress',
			'description' => 'Go to BackUpWordPress and run a backup',
		),
		'backup-backup/backup-backup-pro.php' => array(
			'name'        => 'Backup Migration',
			'backup_url'  => 'admin.php?page=backup-migration',
			'description' => 'Go to Backup Migration and create a backup',
		),
		'boldgrid-backup/boldgrid-backup.php' => array(
			'name'        => 'Total Upkeep',
			'backup_url'  => 'admin.php?page=boldgrid-backup',
			'description' => 'Go to Total Upkeep and create a backup',
		),
	);

	/**
	 * Cached detection result.
	 *
	 * @var array|null
	 */
	private $detected = null;

	/**
	 * Get singleton instance.
	 *
	 * @return WTSA_Backup_Detector
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor.
	 */
	private function __construct() {}

	/**
	 * Detect installed backup plugins.
	 *
	 * @return array {
	 *     @type bool   $has_backup_plugin Whether a backup plugin is installed.
	 *     @type array  $plugins           List of detected backup plugins.
	 *     @type string $recommended       Slug of recommended plugin to use.
	 * }
	 */
	public function detect() {
		if ( null !== $this->detected ) {
			return $this->detected;
		}

		$active_plugins = get_option( 'active_plugins', array() );
		$detected       = array();

		foreach ( $this->known_plugins as $plugin_file => $plugin_info ) {
			if ( in_array( $plugin_file, $active_plugins, true ) ) {
				// Special check for Jetpack - needs backup feature.
				if ( isset( $plugin_info['check_feature'] ) && 'backup' === $plugin_info['check_feature'] ) {
					if ( ! $this->jetpack_has_backup() ) {
						continue;
					}
				}

				$detected[ $plugin_file ] = $plugin_info;
			}
		}

		// Also check multisite network-activated plugins.
		if ( is_multisite() ) {
			$network_plugins = get_site_option( 'active_sitewide_plugins', array() );
			foreach ( $this->known_plugins as $plugin_file => $plugin_info ) {
				if ( isset( $network_plugins[ $plugin_file ] ) && ! isset( $detected[ $plugin_file ] ) ) {
					$detected[ $plugin_file ] = $plugin_info;
				}
			}
		}

		$this->detected = array(
			'has_backup_plugin' => ! empty( $detected ),
			'plugins'           => $detected,
			'recommended'       => ! empty( $detected ) ? array_key_first( $detected ) : '',
		);

		return $this->detected;
	}

	/**
	 * Check if Jetpack has backup feature available.
	 *
	 * @return bool
	 */
	private function jetpack_has_backup() {
		if ( ! class_exists( 'Jetpack' ) ) {
			return false;
		}

		// Check if backup/rewind is available.
		if ( method_exists( 'Jetpack', 'is_module_active' ) ) {
			return Jetpack::is_module_active( 'vaultpress' );
		}

		return false;
	}

	/**
	 * Get backup recommendation message.
	 *
	 * @return array {
	 *     @type string $type    Message type: 'has_plugin', 'no_plugin'.
	 *     @type string $title   Message title.
	 *     @type string $message Full message.
	 *     @type string $action  Action button text.
	 *     @type string $url     Action URL.
	 * }
	 */
	public function get_recommendation() {
		$detection = $this->detect();

		if ( $detection['has_backup_plugin'] ) {
			$plugin = $detection['plugins'][ $detection['recommended'] ];

			return array(
				'type'    => 'has_plugin',
				'title'   => __( 'All changes are reversible', 'technical-site-auditor' ),
				'message' => sprintf(
					/* translators: %s: plugin name */
					__( 'Every auto-fix creates a backup that you can revert with one click. We also detected %s for full site backups.', 'technical-site-auditor' ),
					'<strong>' . esc_html( $plugin['name'] ) . '</strong>'
				),
				'action'  => sprintf(
					/* translators: %s: plugin name */
					__( 'Open %s', 'technical-site-auditor' ),
					$plugin['name']
				),
				'url'     => admin_url( $plugin['backup_url'] ),
				'secondary_action' => __( 'Create Quick Backup', 'technical-site-auditor' ),
				'secondary_url'    => '#tsa-quick-backup',
			);
		}

		return array(
			'type'    => 'no_plugin',
			'title'   => __( 'All changes are reversible', 'technical-site-auditor' ),
			'message' => __( 'Every auto-fix creates a backup that you can revert with one click. For extra safety, you can create a full site backup below. For scheduled offsite backups, consider a dedicated backup plugin.', 'technical-site-auditor' ),
			'action'  => __( 'Create Full Backup Now', 'technical-site-auditor' ),
			'url'     => '#tsa-quick-backup',
			'is_internal_action' => true, // Flag to handle with JS instead of link.
			'secondary_action' => __( 'Install UpdraftPlus (Optional)', 'technical-site-auditor' ),
			'secondary_url'    => admin_url( 'plugin-install.php?s=updraftplus&tab=search&type=term' ),
		);
	}

	/**
	 * Check if user has acknowledged backup warning.
	 *
	 * @return bool
	 */
	public function is_warning_dismissed() {
		$dismissed = get_user_meta( get_current_user_id(), 'wtsa_backup_warning_dismissed', true );

		// Dismiss expires after 24 hours.
		if ( $dismissed && ( time() - (int) $dismissed ) < DAY_IN_SECONDS ) {
			return true;
		}

		return false;
	}

	/**
	 * Dismiss backup warning for current user.
	 *
	 * @return void
	 */
	public function dismiss_warning() {
		update_user_meta( get_current_user_id(), 'wtsa_backup_warning_dismissed', time() );
	}

	/**
	 * Create a quick backup of critical files.
	 *
	 * This is a lightweight backup of:
	 * - Database (SQL export)
	 * - wp-config.php
	 * - .htaccess
	 * - Active theme's functions.php
	 *
	 * NOT a full backup - for full backup, use a dedicated plugin.
	 *
	 * @return array|WP_Error Result with backup path or error.
	 */
	public function create_quick_backup() {
		$backup_dir = WP_CONTENT_DIR . '/tsa-backups/full';

		// Create directory.
		if ( ! wp_mkdir_p( $backup_dir ) ) {
			return new WP_Error( 'dir_failed', __( 'Could not create backup directory.', 'technical-site-auditor' ) );
		}

		// Protect directory.
		$this->protect_directory( $backup_dir );

		// Create timestamped folder.
		$timestamp  = current_time( 'Y-m-d_H-i-s' );
		$backup_name = 'wtsa-backup-' . $timestamp;
		$backup_path = $backup_dir . '/' . $backup_name;

		if ( ! wp_mkdir_p( $backup_path ) ) {
			return new WP_Error( 'dir_failed', __( 'Could not create backup folder.', 'technical-site-auditor' ) );
		}

		$files_backed_up = array();
		$errors          = array();

		// 1. Backup database.
		$db_result = $this->backup_database( $backup_path . '/database.sql' );
		if ( is_wp_error( $db_result ) ) {
			$errors[] = $db_result->get_error_message();
		} else {
			$files_backed_up[] = 'database.sql';
		}

		// 2. Backup wp-config.php.
		$wpconfig_path = ABSPATH . 'wp-config.php';
		if ( ! file_exists( $wpconfig_path ) ) {
			$wpconfig_path = dirname( ABSPATH ) . '/wp-config.php';
		}
		if ( file_exists( $wpconfig_path ) && copy( $wpconfig_path, $backup_path . '/wp-config.php' ) ) {
			$files_backed_up[] = 'wp-config.php';
		}

		// 3. Backup .htaccess.
		$htaccess_path = ABSPATH . '.htaccess';
		if ( file_exists( $htaccess_path ) && copy( $htaccess_path, $backup_path . '/.htaccess' ) ) {
			$files_backed_up[] = '.htaccess';
		}

		// 4. Backup active theme's style.css and functions.php.
		$theme_dir = get_stylesheet_directory();
		if ( is_dir( $theme_dir ) ) {
			wp_mkdir_p( $backup_path . '/theme' );

			if ( file_exists( $theme_dir . '/style.css' ) ) {
				copy( $theme_dir . '/style.css', $backup_path . '/theme/style.css' );
				$files_backed_up[] = 'theme/style.css';
			}
			if ( file_exists( $theme_dir . '/functions.php' ) ) {
				copy( $theme_dir . '/functions.php', $backup_path . '/theme/functions.php' );
				$files_backed_up[] = 'theme/functions.php';
			}
		}

		// 5. Save backup info.
		$info = array(
			'created_at'     => current_time( 'mysql' ),
			'created_by'     => get_current_user_id(),
			'wordpress_ver'  => get_bloginfo( 'version' ),
			'php_ver'        => phpversion(),
			'site_url'       => site_url(),
			'files'          => $files_backed_up,
			'errors'         => $errors,
			'is_quick_backup' => true,
		);

		file_put_contents( $backup_path . '/backup-info.json', wp_json_encode( $info, JSON_PRETTY_PRINT ) );

		// Store in options.
		$backups   = get_option( 'wtsa_full_backups', array() );
		$backups[] = array(
			'name'       => $backup_name,
			'path'       => $backup_path,
			'created_at' => current_time( 'mysql' ),
			'files'      => $files_backed_up,
			'type'       => 'quick',
		);

		// Keep max 5 full backups.
		if ( count( $backups ) > 5 ) {
			$old = array_shift( $backups );
			$this->delete_backup_folder( $old['path'] );
		}

		update_option( 'wtsa_full_backups', $backups );

		return array(
			'success' => true,
			'name'    => $backup_name,
			'path'    => $backup_path,
			'files'   => $files_backed_up,
			'errors'  => $errors,
		);
	}

	/**
	 * Backup database to SQL file.
	 *
	 * @param string $file_path Path to save SQL file.
	 * @return true|WP_Error
	 */
	private function backup_database( $file_path ) {
		global $wpdb;

		$handle = fopen( $file_path, 'w' );
		if ( ! $handle ) {
			return new WP_Error( 'file_failed', __( 'Could not create database backup file.', 'technical-site-auditor' ) );
		}

		// Header.
		fwrite( $handle, "-- WTSA Database Backup\n" );
		fwrite( $handle, "-- Created: " . current_time( 'mysql' ) . "\n" );
		fwrite( $handle, "-- Site: " . site_url() . "\n\n" );
		fwrite( $handle, "SET NAMES utf8mb4;\n" );
		fwrite( $handle, "SET SQL_MODE = '';\n\n" );

		// Get all tables with WP prefix.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$tables = $wpdb->get_results( "SHOW TABLES LIKE '{$wpdb->prefix}%'", ARRAY_N );

		foreach ( $tables as $table_row ) {
			$table = $table_row[0];

			// Skip large tables that are typically not critical.
			$skip_tables = array(
				$wpdb->prefix . 'actionscheduler_actions',
				$wpdb->prefix . 'actionscheduler_logs',
				$wpdb->prefix . 'wc_webhooks_logs',
			);

			if ( in_array( $table, $skip_tables, true ) ) {
				continue;
			}

			// Table structure.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$create = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
			if ( $create ) {
				fwrite( $handle, "DROP TABLE IF EXISTS `{$table}`;\n" );
				fwrite( $handle, $create[1] . ";\n\n" );
			}

			// Table data (in chunks to handle large tables).
			$offset = 0;
			$limit  = 1000;

			do {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				$rows = $wpdb->get_results( "SELECT * FROM `{$table}` LIMIT {$offset}, {$limit}", ARRAY_A );

				if ( $rows ) {
					foreach ( $rows as $row ) {
						$values = array_map( function( $v ) use ( $wpdb ) {
							if ( null === $v ) {
								return 'NULL';
							}
							return "'" . $wpdb->_real_escape( $v ) . "'";
						}, array_values( $row ) );

						fwrite( $handle, "INSERT INTO `{$table}` VALUES (" . implode( ', ', $values ) . ");\n" );
					}

					$offset += $limit;
				}
			} while ( count( $rows ) === $limit );

			fwrite( $handle, "\n" );
		}

		fclose( $handle );

		return true;
	}

	/**
	 * Delete a backup folder recursively.
	 *
	 * @param string $path Folder path.
	 * @return void
	 */
	private function delete_backup_folder( $path ) {
		if ( ! is_dir( $path ) ) {
			return;
		}

		$files = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $path, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $files as $file ) {
			if ( $file->isDir() ) {
				rmdir( $file->getRealPath() );
			} else {
				unlink( $file->getRealPath() );
			}
		}

		rmdir( $path );
	}

	/**
	 * Protect backup directory.
	 *
	 * @param string $dir Directory path.
	 * @return void
	 */
	private function protect_directory( $dir ) {
		// index.php.
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, '<?php // Silence is golden.' );
		}

		// .htaccess.
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Deny from all\n" );
		}
	}

	/**
	 * Get list of available full backups.
	 *
	 * @return array
	 */
	public function get_backups() {
		$backups = get_option( 'wtsa_full_backups', array() );

		// Validate that paths still exist.
		$valid = array();
		foreach ( $backups as $backup ) {
			if ( is_dir( $backup['path'] ) ) {
				$valid[] = $backup;
			}
		}

		if ( count( $valid ) !== count( $backups ) ) {
			update_option( 'wtsa_full_backups', $valid );
		}

		return array_reverse( $valid );
	}

	/**
	 * Restore from a quick backup.
	 *
	 * @param string $backup_name Backup folder name.
	 * @return array|WP_Error
	 */
	public function restore_backup( $backup_name ) {
		$backup_dir  = WP_CONTENT_DIR . '/tsa-backups/full';
		$backup_path = $backup_dir . '/' . sanitize_file_name( $backup_name );

		if ( ! is_dir( $backup_path ) ) {
			return new WP_Error( 'not_found', __( 'Backup not found.', 'technical-site-auditor' ) );
		}

		$restored = array();
		$errors   = array();

		// Restore .htaccess.
		$htaccess_backup = $backup_path . '/.htaccess';
		$htaccess_live   = ABSPATH . '.htaccess';
		if ( file_exists( $htaccess_backup ) ) {
			if ( copy( $htaccess_backup, $htaccess_live ) ) {
				$restored[] = '.htaccess';
			} else {
				$errors[] = __( 'Could not restore .htaccess', 'technical-site-auditor' );
			}
		}

		// Note: We don't auto-restore wp-config.php or database - too risky.
		// User needs to do that manually if needed.

		return array(
			'success'  => empty( $errors ),
			'restored' => $restored,
			'errors'   => $errors,
			'message'  => empty( $errors )
				? __( 'Backup restored successfully.', 'technical-site-auditor' )
				: __( 'Some files could not be restored.', 'technical-site-auditor' ),
			'note'     => __( 'Note: Database and wp-config.php must be restored manually for safety.', 'technical-site-auditor' ),
		);
	}
}
