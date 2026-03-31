<?php
/**
 * Help view (wrapper for Documentation & Support).
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Get all checkers.
$all_checkers = WTSA_Core::instance()->get_checkers();

// Get all fixers.
$fixer_manager = new WTSA_Fixer_Manager();
$all_fixers    = $fixer_manager->get_all();

// Count totals.
$total_issue_types = 0;
$total_fixers      = count( $all_fixers );

foreach ( $all_checkers as $checker ) {
	$definitions = $checker->get_issue_definitions();
	$total_issue_types += count( $definitions );
}

// Get active tab.
$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview';
$base_url   = admin_url( 'admin.php?page=wtsa-help' );
?>

<div class="wrap tsa-wrap tsa-docs-wrap">
	<h1><?php esc_html_e( 'Help & Documentation', 'technical-site-auditor' ); ?></h1>

	<!-- Tabs -->
	<nav class="nav-tab-wrapper tsa-nav-tabs">
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'overview', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'overview' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-info"></span>
			<?php esc_html_e( 'Overview', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'checks', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'checks' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-search"></span>
			<?php esc_html_e( 'All Checks', 'technical-site-auditor' ); ?>
			<span class="tsa-tab-count"><?php echo esc_html( $total_issue_types ); ?></span>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'fixers', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'fixers' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-admin-tools"></span>
			<?php esc_html_e( 'Auto-Fixes', 'technical-site-auditor' ); ?>
			<?php if ( wtsa_is_premium() ) : ?>
				<span class="tsa-tab-count"><?php echo esc_html( $total_fixers ); ?></span>
			<?php else : ?>
				<span class="tsa-tab-badge tsa-badge-premium"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
			<?php endif; ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'modules', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'modules' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-admin-plugins"></span>
			<?php esc_html_e( 'Modules', 'technical-site-auditor' ); ?>
			<?php if ( ! wtsa_is_premium() ) : ?>
				<span class="tsa-tab-badge tsa-badge-premium"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
			<?php endif; ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'integrations', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'integrations' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-admin-generic"></span>
			<?php esc_html_e( 'Integrations', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( add_query_arg( 'tab', 'support', $base_url ) ); ?>"
		   class="nav-tab <?php echo 'support' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<span class="dashicons dashicons-sos"></span>
			<?php esc_html_e( 'Support', 'technical-site-auditor' ); ?>
		</a>
	</nav>

	<!-- Tab Content -->
	<div class="tsa-tab-content">
		<?php
		switch ( $active_tab ) {
			case 'checks':
				include WTSA_PLUGIN_DIR . 'admin/views/docs-checks.php';
				break;
			case 'fixers':
				include WTSA_PLUGIN_DIR . 'admin/views/docs-fixers.php';
				break;
			case 'modules':
				include WTSA_PLUGIN_DIR . 'admin/views/docs-modules.php';
				break;
			case 'integrations':
				include WTSA_PLUGIN_DIR . 'admin/views/docs-integrations.php';
				break;
			case 'support':
				include WTSA_PLUGIN_DIR . 'admin/views/docs-support.php';
				break;
			default:
				include WTSA_PLUGIN_DIR . 'admin/views/docs-overview.php';
				break;
		}
		?>
	</div>
</div>

