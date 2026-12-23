<?php
/**
 * Help → Integrations.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$all_integrations     = WTSA_Integrations::get_all_supported_integrations();
$integrations_manager = WTSA_Core::instance()->get_integrations();
$detected             = $integrations_manager ? $integrations_manager->get_active_integrations() : array();

$tsa_plugins  = 0;
$tsa_detected = 0;

foreach ( $all_integrations as $tsa_cat ) {
	$tsa_plugins += count( $tsa_cat['plugins'] );
}

foreach ( $detected as $tsa_value ) {
	if ( ! empty( $tsa_value ) ) {
		++$tsa_detected;
	}
}
?>
<p class="tsa-intro"><?php esc_html_e( 'Technical Site Auditor recognises popular plugins and adjusts its checks: it reads your SEO plugin\'s titles and sitemaps, knows what your cache plugin already does, and does not report problems another plugin already handles.', 'technical-site-auditor' ); ?></p>

<div class="tsa-stat-cards">
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( count( $all_integrations ) ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'Categories', 'technical-site-auditor' ); ?></span></div>
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( $tsa_plugins ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'Recognised plugins', 'technical-site-auditor' ); ?></span></div>
	<div class="tsa-stat-card"><span class="tsa-stat-card__number"><?php echo esc_html( $tsa_detected ); ?></span> <span class="tsa-stat-card__label"><?php esc_html_e( 'Detected on this site', 'technical-site-auditor' ); ?></span></div>
</div>

<?php foreach ( $all_integrations as $category_slug => $category ) : ?>
	<section class="tsa-card tsa-integration">
		<h2><?php echo esc_html( $category['label'] ); ?></h2>
		<ul class="tsa-integration__plugins">
			<?php foreach ( $category['plugins'] as $plugin_slug => $plugin_name ) : ?>
				<?php
				$is_detected = false;
				if ( isset( $detected[ $category_slug ] ) ) {
					$is_detected = 'woocommerce' === $category_slug ? true === $detected[ $category_slug ] : $detected[ $category_slug ] === $plugin_slug;
				}
				?>
				<li class="<?php echo $is_detected ? 'is-detected' : ''; ?>">
					<?php if ( $is_detected ) : ?>
						<span class="dashicons dashicons-yes" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Detected:', 'technical-site-auditor' ); ?></span>
					<?php endif; ?>
					<?php echo esc_html( $plugin_name ); ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endforeach; ?>

<section class="tsa-card">
	<h2><?php esc_html_e( 'Missing a plugin?', 'technical-site-auditor' ); ?></h2>
	<p><?php esc_html_e( 'If a plugin you use should be recognised, tell us.', 'technical-site-auditor' ); ?> <a href="<?php echo esc_url( wtsa_admin_url( 'help', array( 'tab' => 'support' ) ) ); ?>"><?php esc_html_e( 'Contact support', 'technical-site-auditor' ); ?></a></p>
</section>
