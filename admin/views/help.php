<?php
/**
 * Help page: Getting started | Check reference | Fix reference |
 * Integrations | Support.
 *
 * Every count is generated from the checker definitions and the fixer
 * registry of this build.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$all_checkers = WTSA_Core::instance()->get_checkers();
$tsa_counts   = WTSA_Admin::count_checks();


$tsa_fix_total = count( WTSA_Admin::get_free_fixers() );

$help_tabs = array(
	'start'        => array( __( 'Getting started', 'technical-site-auditor' ), 'info', null ),
	'checks'       => array( __( 'Check reference', 'technical-site-auditor' ), 'search', $tsa_counts['total'] ),
	'fixes'        => array( __( 'Fix reference', 'technical-site-auditor' ), 'admin-tools', $tsa_fix_total ),
	'integrations' => array( __( 'Integrations', 'technical-site-auditor' ), 'admin-plugins', null ),
	'support'      => array( __( 'Support', 'technical-site-auditor' ), 'sos', null ),
);

$help_tab = WTSA_Admin::current_tab( array_keys( $help_tabs ), 'start' );
?>
<div class="wrap tsa-wrap tsa-page-help">
	<h1><?php esc_html_e( 'Help', 'technical-site-auditor' ); ?></h1>

	<?php WTSA_Admin::tab_bar( 'help', $help_tabs, $help_tab ); ?>

	<div class="tsa-notices" id="wtsa-notices" aria-live="polite"></div>

	<?php
	switch ( $help_tab ) {
		case 'checks':
			include WTSA_PLUGIN_DIR . 'admin/views/docs-checks.php';
			break;
		case 'fixes':
			
			include WTSA_PLUGIN_DIR . 'admin/views/docs-free-fixes.php';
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
