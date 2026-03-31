<?php
/**
 * Settings view (combined Settings + License + Modules).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get current tab.
$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'settings';
$valid_tabs  = array( 'settings', 'modules', 'license' );

if ( ! in_array( $current_tab, $valid_tabs, true ) ) {
	$current_tab = 'settings';
}

$base_url = admin_url( 'admin.php?page=wtsa-settings' );

// Count enabled modules.
$enabled_modules = get_option( 'wtsa_modules', array() );
$enabled_count   = count( array_filter( $enabled_modules ) );
?>

<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Settings', 'technical-site-auditor' ); ?></h1>

	<nav class="nav-tab-wrapper tsa-nav-tabs">
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'settings', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'settings' === $current_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-admin-settings"></span>
			<?php esc_html_e( 'General', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'modules', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'modules' === $current_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-admin-plugins"></span>
			<?php esc_html_e( 'Modules', 'technical-site-auditor' ); ?>
			<?php if ( $enabled_count > 0 ) : ?>
				<span class="tsa-tab-count"><?php echo esc_html( $enabled_count ); ?></span>
			<?php elseif ( ! wtsa_is_premium() ) : ?>
				<span class="tsa-tab-badge tsa-badge-premium"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
			<?php endif; ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'license', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'license' === $current_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-admin-network"></span>
			<?php esc_html_e( 'License', 'technical-site-auditor' ); ?>
			<?php if ( wtsa_is_premium() ) : ?>
				<span class="tsa-tab-badge tsa-badge-success"><?php esc_html_e( 'Active', 'technical-site-auditor' ); ?></span>
			<?php else : ?>
				<span class="tsa-tab-badge tsa-badge-free"><?php esc_html_e( 'Free', 'technical-site-auditor' ); ?></span>
			<?php endif; ?>
		</a>
	</nav>

	<div class="tsa-tab-content">
		<?php
		// Set flag to indicate we're in a combined view.
		$is_partial = true;

		switch ( $current_tab ) {
			case 'modules':
				include WTSA_PLUGIN_DIR . 'admin/views/modules.php';
				break;
			case 'license':
				include WTSA_PLUGIN_DIR . 'admin/views/license.php';
				break;
			default:
				include WTSA_PLUGIN_DIR . 'admin/views/settings.php';
				break;
		}
		?>
	</div>
</div>
