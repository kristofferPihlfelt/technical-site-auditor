<?php
/**
 * Documentation & Support Admin View.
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
?>

<div class="wrap tsa-wrap tsa-docs-wrap">
	<h1><?php esc_html_e( 'Documentation & Support', 'technical-site-auditor' ); ?></h1>

	<!-- Tabs -->
	<nav class="nav-tab-wrapper tsa-nav-tabs">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=overview' ) ); ?>"
		   class="nav-tab <?php echo 'overview' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Overview', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=checks' ) ); ?>"
		   class="nav-tab <?php echo 'checks' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'All Checks', 'technical-site-auditor' ); ?>
			<span class="tsa-tab-count"><?php echo esc_html( $total_issue_types ); ?></span>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=fixers' ) ); ?>"
		   class="nav-tab <?php echo 'fixers' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Auto-Fixes', 'technical-site-auditor' ); ?>
			<span class="tsa-tab-count"><?php echo esc_html( $total_fixers ); ?></span>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=integrations' ) ); ?>"
		   class="nav-tab <?php echo 'integrations' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Integrations', 'technical-site-auditor' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=support' ) ); ?>"
		   class="nav-tab <?php echo 'support' === $active_tab ? 'nav-tab-active' : ''; ?>">
			<?php esc_html_e( 'Support', 'technical-site-auditor' ); ?>
		</a>
	</nav>

	<div class="tsa-tab-content">
		<?php
		switch ( $active_tab ) {
			case 'checks':
				include __DIR__ . '/docs-checks.php';
				break;

			case 'fixers':
				include __DIR__ . '/docs-fixers.php';
				break;

			case 'integrations':
				include __DIR__ . '/docs-integrations.php';
				break;

			case 'support':
				include __DIR__ . '/docs-support.php';
				break;

			default:
				include __DIR__ . '/docs-overview.php';
				break;
		}
		?>
	</div>
</div>
