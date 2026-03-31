<?php
/**
 * Audit view (combined Scan + Issues).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get current tab.
$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'scan';
$valid_tabs  = array( 'scan', 'issues' );

if ( ! in_array( $current_tab, $valid_tabs, true ) ) {
	$current_tab = 'scan';
}

// Get issue counts for badge.
$latest_completed = $database->get_latest_completed_scan();
$issue_count      = 0;
if ( $latest_completed ) {
	$counts      = $database->get_issue_counts( $latest_completed['id'] );
	$issue_count = isset( $counts['total'] ) ? (int) $counts['total'] : 0;
}

$base_url = admin_url( 'admin.php?page=wtsa-audit' );
?>

<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Audit', 'technical-site-auditor' ); ?></h1>

	<nav class="nav-tab-wrapper tsa-nav-tabs">
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'scan', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'scan' === $current_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-search"></span>
			<?php esc_html_e( 'Run Scan', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'issues', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'issues' === $current_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-warning"></span>
			<?php esc_html_e( 'Issues', 'technical-site-auditor' ); ?>
			<?php if ( $issue_count > 0 ) : ?>
				<span class="tsa-tab-badge"><?php echo esc_html( $issue_count ); ?></span>
			<?php endif; ?>
		</a>
	</nav>

	<div class="tsa-tab-content">
		<?php
		if ( 'scan' === $current_tab ) {
			include WTSA_PLUGIN_DIR . 'admin/views/partials/audit-scan.php';
		} else {
			include WTSA_PLUGIN_DIR . 'admin/views/partials/audit-issues.php';
		}
		?>
	</div>
</div>
