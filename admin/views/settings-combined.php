<?php
/**
 * Settings page: Scanning | Checks & thresholds | Notifications (Pro) |
 * Advanced. The licence (Pro) / upgrade page (free) is its own menu entry,
 * wtsa-pro (admin/views/pro.php); the old ?tab=license redirects there.
 *
 * Each tab is its own form; saving one never touches another tab's keys.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings_tabs = array(
	'scanning' => array( __( 'Scanning', 'technical-site-auditor' ), 'search' ),
	'checks'   => array( __( 'Checks & thresholds', 'technical-site-auditor' ), 'yes-alt' ),
);



$settings_tabs['advanced'] = array( __( 'Advanced', 'technical-site-auditor' ), 'admin-settings' );

$settings_tab = WTSA_Admin::current_tab( array_keys( $settings_tabs ), 'scanning' );
?>
<div class="wrap tsa-wrap tsa-page-settings">
	<h1><?php esc_html_e( 'Settings', 'technical-site-auditor' ); ?></h1>

	<?php WTSA_Admin::tab_bar( 'settings', $settings_tabs, $settings_tab ); ?>

	<div class="tsa-notices" id="wtsa-notices" aria-live="polite"></div>

	<?php
	if ( in_array( $settings_tab, array( 'scanning', 'checks', 'notifications', 'advanced' ), true ) ) {
		include WTSA_PLUGIN_DIR . 'admin/views/settings.php';
	} else {
		
	}
	?>
</div>
