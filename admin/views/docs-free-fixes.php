<?php
/**
 * Help → Fix reference (free build): every one-click fix this version has
 * (all fixers outside WTSA_Fixer_Manager::pro_categories()), grouped by
 * category, with a search box.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$tsa_fixers = WTSA_Admin::get_free_fixers();
?>
<p class="tsa-intro">
	<?php
	printf(
		/* translators: %d: number of fixes */
		esc_html__( '%d one-click fixes. Each stores what it changes before changing it; undo them under Fixes → Applied & history. Every other issue has manual instructions under "How to fix".', 'technical-site-auditor' ),
		count( $tsa_fixers )
	);
	?>
</p>
<div class="tsa-fix-filters" role="search">
	<label for="wtsa-fixref-search"><?php esc_html_e( 'Search fixes', 'technical-site-auditor' ); ?></label>
	<input type="search" id="wtsa-fixref-search" class="tsa-js-ref-search" data-target="#wtsa-fix-reference">
	<span class="tsa-muted tsa-js-ref-count" aria-live="polite"></span>
</div>
<div id="wtsa-fix-reference">
	<?php WTSA_Admin::partial( 'fix-reference', array( 'fixers' => $tsa_fixers, 'mark_free' => false ) ); ?>
	<p class="tsa-muted tsa-js-ref-none" hidden><?php esc_html_e( 'Nothing matches your search.', 'technical-site-auditor' ); ?></p>
</div>
