<?php
/**
 * Documentation - Integrations Tab.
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
?>

<div class="tsa-card" style="margin-bottom: 20px;">
	<p>
		<?php esc_html_e( 'WP Technical Site Auditor integrates with popular WordPress plugins to provide better recommendations and avoid conflicts. When an integration is detected, the plugin adjusts its checks accordingly.', 'technical-site-auditor' ); ?>
	</p>
</div>

<?php
$total_plugins = 0;
foreach ( $all_integrations as $cat ) {
	$total_plugins += count( $cat['plugins'] );
}
?>

<div class="tsa-stat-cards" style="margin-bottom: 20px;">
	<div class="tsa-stat-card">
		<span class="tsa-stat-number"><?php echo esc_html( count( $all_integrations ) ); ?></span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Categories', 'technical-site-auditor' ); ?></span>
	</div>
	<div class="tsa-stat-card">
		<span class="tsa-stat-number"><?php echo esc_html( $total_plugins ); ?></span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Supported Plugins', 'technical-site-auditor' ); ?></span>
	</div>
	<div class="tsa-stat-card">
		<span class="tsa-stat-number">
			<?php
			$detected_count = 0;
			foreach ( $detected as $value ) {
				if ( ! empty( $value ) ) {
					++$detected_count;
				}
			}
			echo esc_html( $detected_count );
			?>
		</span>
		<span class="tsa-stat-label"><?php esc_html_e( 'Detected on Your Site', 'technical-site-auditor' ); ?></span>
	</div>
</div>

<?php foreach ( $all_integrations as $category_slug => $category ) : ?>
	<div class="tsa-integration-category">
		<div class="tsa-integration-header">
			<h3><?php echo esc_html( $category['label'] ); ?></h3>
		</div>
		<div class="tsa-integration-plugins">
			<?php foreach ( $category['plugins'] as $plugin_slug => $plugin_name ) : ?>
				<?php
				$is_detected = false;
				if ( isset( $detected[ $category_slug ] ) ) {
					// Handle WooCommerce which is boolean.
					if ( 'woocommerce' === $category_slug ) {
						$is_detected = true === $detected[ $category_slug ];
					} else {
						$is_detected = $detected[ $category_slug ] === $plugin_slug;
					}
				}
				?>
				<span class="tsa-integration-plugin <?php echo $is_detected ? 'tsa-detected' : ''; ?>">
					<?php if ( $is_detected ) : ?>
						<span class="dashicons dashicons-yes" style="font-size: 14px; width: 14px; height: 14px; line-height: 14px;"></span>
					<?php endif; ?>
					<?php echo esc_html( $plugin_name ); ?>
				</span>
			<?php endforeach; ?>
		</div>
	</div>
<?php endforeach; ?>

<div class="tsa-card" style="margin-top: 20px;">
	<h3><?php esc_html_e( 'Missing a Plugin?', 'technical-site-auditor' ); ?></h3>
	<p>
		<?php esc_html_e( 'If you use a plugin that should be integrated but is not listed here, let us know! We are constantly adding support for more plugins.', 'technical-site-auditor' ); ?>
	</p>
	<p>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-docs&tab=support' ) ); ?>" class="button">
			<?php esc_html_e( 'Request Integration', 'technical-site-auditor' ); ?>
		</a>
	</p>
</div>
