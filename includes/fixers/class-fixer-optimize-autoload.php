<?php
/**
 * Optimize Autoload Fixer.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WTSA_Fixer_Optimize_Autoload class.
 */
class WTSA_Fixer_Optimize_Autoload extends WTSA_Fixer_Base {

	/**
	 * Options that should not be autoloaded.
	 *
	 * @var array
	 */
	private $exclude_patterns = array(
		'_transient_',
		'_site_transient_',
		'cron',
		'dismissed_wp_pointers',
		'action_scheduler_lock_',
	);

	/**
	 * Get action slug.
	 *
	 * @return string
	 */
	public function get_action() {
		return 'optimize_autoload';
	}

	/**
	 * Get user-friendly name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Optimize Autoloaded Options', 'technical-site-auditor' );
	}

	/**
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Stop autoloading options larger than 100 KB (core settings, widgets, theme settings, rewrite rules and user roles are never touched). The choice is based on size only: the plugin cannot see how often an option is used, so a large option that is still needed on every page then costs one extra database query when it is read. It can be undone from Fixes → Applied & history for 30 days.', 'technical-site-auditor' );
	}

	/**
	 * Get type.
	 *
	 * @return string
	 */
	public function get_type() {
		return 'option';
	}

	/**
	 * Get category.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'database';
	}

	/**
	 * Get related issues.
	 *
	 * @return array
	 */
	public function get_related_issues() {
		return array( 'large_autoload' );
	}

	/**
	 * Runs on demand; the undo record is the only state.
	 *
	 * @return bool
	 */
	public function is_one_time_cleanup() {
		return true;
	}

	/**
	 * No Optimize page card: driven by the large_autoload issue.
	 *
	 * @return bool
	 */
	public function is_optimizer_item() {
		return false;
	}

	/**
	 * Check if can apply.
	 *
	 * @return bool
	 */
	public function can_apply() {
		return count( $this->get_large_autoload_options() ) > 0;
	}

	/**
	 * Get status info with reason.
	 *
	 * @return array
	 */
	public function get_status_info() {
		$options = $this->get_large_autoload_options();
		$count   = count( $options );

		if ( $count > 0 ) {
			$total_size = array_sum( array_column( $options, 'size' ) );
			return array(
				'can_apply' => true,
				'reason'    => sprintf(
					/* translators: 1: number of options, 2: size in KB */
					__( '%1$d autoloaded options larger than 100 KB found (%2$s KB in total)', 'technical-site-auditor' ),
					$count,
					number_format( $total_size / 1024, 0 )
				),
			);
		}

		return array(
			'can_apply' => false,
			'reason'    => $this->get_cannot_apply_reason(),
		);
	}

	/**
	 * Why the fix cannot run.
	 *
	 * The autoload total can be over the limit without a single option over
	 * 100 KB: then it is many small options, which this fix does not touch.
	 *
	 * @return string
	 */
	protected function get_cannot_apply_reason() {
		return __( 'No single autoloaded option is larger than 100 KB that this fix may change. If the scan still reports a large autoload total, it comes from many smaller options (often left behind by plugins); review them with a plugin such as Query Monitor or with wp option list --autoload=on and remove the ones of plugins you no longer use.', 'technical-site-auditor' );
	}

	/**
	 * Get large autoloaded options.
	 *
	 * @return array
	 */
	public function get_large_autoload_options() {
		global $wpdb;

		// WP 6.6+ uses additional autoload values ('on', 'auto-on', 'auto').
		$autoload_values = function_exists( 'wp_autoload_values_to_autoload' )
			? wp_autoload_values_to_autoload()
			: array( 'yes', 'on', 'auto-on', 'auto' );

		$placeholders = implode( ',', array_fill( 0, count( $autoload_values ), '%s' ) );

		// Get options larger than 100KB that are autoloaded.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$options = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, autoload, LENGTH(option_value) as size
				FROM {$wpdb->options}
				WHERE autoload IN ({$placeholders})
				AND LENGTH(option_value) > 102400
				ORDER BY size DESC
				LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$autoload_values
			),
			ARRAY_A
		);

		if ( ! $options ) {
			return array();
		}

		// Filter out core WordPress options that should stay autoloaded.
		$core_options = array(
			'siteurl',
			'home',
			'blogname',
			'blogdescription',
			'users_can_register',
			'admin_email',
			'timezone_string',
			'date_format',
			'time_format',
			'permalink_structure',
			'active_plugins',
			'template',
			'stylesheet',
			'sidebars_widgets',
			'widget_',
			'theme_mods_',
			// Read on (nearly) every request: not autoloading them only adds
			// a query per page.
			'rewrite_rules',
			$wpdb->prefix . 'user_roles',
			'wp_user_roles',
		);

		$filtered = array();

		foreach ( $options as $option ) {
			$skip = false;

			// Skip core options.
			foreach ( $core_options as $core ) {
				if ( strpos( $option['option_name'], $core ) === 0 ) {
					$skip = true;
					break;
				}
			}

			// Skip transients (already handled).
			foreach ( $this->exclude_patterns as $pattern ) {
				if ( strpos( $option['option_name'], $pattern ) !== false ) {
					$skip = true;
					break;
				}
			}

			if ( ! $skip ) {
				$filtered[] = $option;
			}
		}

		return $filtered;
	}

	/**
	 * Apply the fix.
	 *
	 * @return array
	 */
	public function apply() {
		global $wpdb;

		$options = $this->get_large_autoload_options();

		if ( empty( $options ) ) {
			return array(
				'success' => true,
				'message' => __( 'No large autoloaded options found.', 'technical-site-auditor' ),
			);
		}

		$option_names = array_column( $options, 'option_name' );

		// Store each option's ORIGINAL autoload value so revert can restore it.
		$original_autoload = array();
		foreach ( $options as $option ) {
			$original_autoload[ $option['option_name'] ] = $option['autoload'];
		}

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of options */
				__( 'Disabled autoload for %d large options', 'technical-site-auditor' ),
				count( $option_names )
			),
			array(
				'options'  => $option_names,
				'autoload' => $original_autoload,
			),
			count( $option_names ),
			true
		);

		if ( ! $backup_id ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to create backup.', 'technical-site-auditor' ),
			);
		}

		$updated = 0;

		foreach ( $option_names as $name ) {
			if ( function_exists( 'wp_set_option_autoload' ) ) {
				if ( wp_set_option_autoload( $name, false ) ) {
					++$updated;
				}
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$wpdb->options,
				array( 'autoload' => 'no' ),
				array( 'option_name' => $name ),
				array( '%s' ),
				array( '%s' )
			);

			if ( false !== $result ) {
				++$updated;
				wp_cache_delete( $name, 'options' );
			}
		}

		// Clear alloptions cache.
		wp_cache_delete( 'alloptions', 'options' );

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of options */
				__( 'Stopped autoloading %d options larger than 100 KB. They are now read from the database only when a page needs them. This is based on size alone; if a page gets slower, undo it from Fixes → Applied & history (possible for 30 days).', 'technical-site-auditor' ),
				$updated
			),
			'backup_id' => $backup_id,
		);
	}

	/**
	 * Revert the fix.
	 *
	 * @param array $backup_data Backup data.
	 * @return array
	 */
	public function revert( $backup_data ) {
		global $wpdb;

		$options = isset( $backup_data['options'] ) ? $backup_data['options'] : array();

		if ( empty( $options ) ) {
			return array(
				'success' => false,
				'message' => __( 'No options in backup data.', 'technical-site-auditor' ),
			);
		}

		$original_autoload = isset( $backup_data['autoload'] ) && is_array( $backup_data['autoload'] )
			? $backup_data['autoload']
			: array();

		$on_values = array( 'yes', 'on', 'auto-on', 'auto' );
		$updated   = 0;

		foreach ( $options as $name ) {
			// Restore the ORIGINAL autoload value verbatim ('yes', 'on',
			// 'auto-on', ...; older backups fall back to 'yes'). Written
			// directly because wp_set_option_autoload() would store 'on'.
			$original = isset( $original_autoload[ $name ] ) && in_array( $original_autoload[ $name ], $on_values, true )
				? $original_autoload[ $name ]
				: 'yes';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$wpdb->options,
				array( 'autoload' => $original ),
				array( 'option_name' => $name ),
				array( '%s' ),
				array( '%s' )
			);

			if ( false !== $result ) {
				++$updated;
				wp_cache_delete( $name, 'options' );
			}
		}

		// Clear alloptions cache.
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %d: number of options */
				__( 'Re-enabled autoload for %d options.', 'technical-site-auditor' ),
				$updated
			),
		);
	}
}
