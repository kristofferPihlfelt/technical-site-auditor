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
	 * Get description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Disable autoload for large options that are not needed on every page', 'technical-site-auditor' );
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
					__( '%1$d large options found (%2$s KB total)', 'technical-site-auditor' ),
					$count,
					number_format( $total_size / 1024, 0 )
				),
			);
		}

		return array(
			'can_apply' => false,
			'reason'    => __( 'No large autoloaded options (>100KB) found', 'technical-site-auditor' ),
		);
	}

	/**
	 * Get large autoloaded options.
	 *
	 * @return array
	 */
	public function get_large_autoload_options() {
		global $wpdb;

		// Get options larger than 100KB that are autoloaded.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$options = $wpdb->get_results(
			"SELECT option_name, LENGTH(option_value) as size
			FROM {$wpdb->options}
			WHERE autoload = 'yes'
			AND LENGTH(option_value) > 102400
			ORDER BY size DESC
			LIMIT 50",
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

		$backup_id = $this->backup->create_backup(
			'option',
			$this->get_action(),
			sprintf(
				/* translators: %d: number of options */
				__( 'Disabled autoload for %d large options', 'technical-site-auditor' ),
				count( $option_names )
			),
			array( 'options' => $option_names ),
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
			}
		}

		// Clear alloptions cache.
		wp_cache_delete( 'alloptions', 'options' );

		return array(
			'success'   => true,
			'message'   => sprintf(
				/* translators: %d: number of options */
				__( 'Disabled autoload for %d large options.', 'technical-site-auditor' ),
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

		$updated = 0;

		foreach ( $options as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$result = $wpdb->update(
				$wpdb->options,
				array( 'autoload' => 'yes' ),
				array( 'option_name' => $name ),
				array( '%s' ),
				array( '%s' )
			);

			if ( false !== $result ) {
				++$updated;
			}
		}

		// Clear alloptions cache.
		wp_cache_delete( 'alloptions', 'options' );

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
