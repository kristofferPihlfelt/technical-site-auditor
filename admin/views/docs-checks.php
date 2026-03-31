<?php
/**
 * Documentation - All Checks Tab.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class="tsa-card" style="margin-bottom: 20px;">
	<p>
		<?php
		printf(
			/* translators: %d: total number of checks */
			esc_html__( 'WP Technical Site Auditor performs %d+ different checks across multiple categories. Each check identifies potential issues that could affect your site\'s SEO, performance, security, or user experience.', 'technical-site-auditor' ),
			absint( $total_issue_types )
		);
		?>
	</p>
</div>

<?php
// Group checkers by category.
$checker_categories = array(
	'security'     => array(
		'name'     => __( 'Security', 'technical-site-auditor' ),
		'icon'     => 'shield',
		'checkers' => array( 'security' ),
	),
	'seo'          => array(
		'name'     => __( 'SEO & Meta', 'technical-site-auditor' ),
		'icon'     => 'search',
		'checkers' => array( 'meta', 'robots', 'content', 'schema', 'urls' ),
	),
	'performance'  => array(
		'name'     => __( 'Performance', 'technical-site-auditor' ),
		'icon'     => 'performance',
		'checkers' => array( 'performance', 'server', 'assets', 'fonts' ),
	),
	'database'     => array(
		'name'     => __( 'Database', 'technical-site-auditor' ),
		'icon'     => 'database',
		'checkers' => array( 'database' ),
	),
	'links'        => array(
		'name'     => __( 'Links', 'technical-site-auditor' ),
		'icon'     => 'admin-links',
		'checkers' => array( 'links', 'redirects' ),
	),
	'images'       => array(
		'name'     => __( 'Images & Media', 'technical-site-auditor' ),
		'icon'     => 'format-image',
		'checkers' => array( 'images', 'iframes' ),
	),
	'accessibility' => array(
		'name'     => __( 'Accessibility', 'technical-site-auditor' ),
		'icon'     => 'universal-access',
		'checkers' => array( 'accessibility' ),
	),
	'pagebuilders' => array(
		'name'     => __( 'Page Builders', 'technical-site-auditor' ),
		'icon'     => 'admin-customizer',
		'checkers' => array( 'pagebuilders' ),
	),
	'woocommerce'  => array(
		'name'     => __( 'WooCommerce', 'technical-site-auditor' ),
		'icon'     => 'cart',
		'checkers' => array( 'woocommerce' ),
		'premium'  => true,
	),
);

foreach ( $all_checkers as $checker ) :
	$slug        = $checker->get_slug();
	$name        = $checker->get_name();
	$definitions = $checker->get_issue_definitions();
	$is_premium  = method_exists( $checker, 'requires_premium' ) && $checker->requires_premium();

	if ( empty( $definitions ) ) {
		continue;
	}
	?>
	<div class="tsa-checker-section">
		<div class="tsa-checker-header">
			<h3>
				<?php echo esc_html( $name ); ?>
				<?php if ( $is_premium ) : ?>
					<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
				<?php endif; ?>
			</h3>
			<span class="tsa-badge"><?php echo esc_html( count( $definitions ) ); ?> <?php esc_html_e( 'checks', 'technical-site-auditor' ); ?></span>
		</div>
		<ul class="tsa-checker-issues">
			<?php foreach ( $definitions as $issue_key => $issue ) : ?>
				<li>
					<div class="tsa-issue-info">
						<div class="tsa-issue-title"><?php echo esc_html( $issue['title'] ); ?></div>
						<div class="tsa-issue-desc"><?php echo esc_html( $issue['description'] ); ?></div>
					</div>
					<span class="tsa-severity tsa-severity-<?php echo esc_attr( $issue['severity'] ); ?>">
						<?php echo esc_html( $issue['severity'] ); ?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
<?php endforeach; ?>
