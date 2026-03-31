<?php
/**
 * Modules Admin View.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$enabled_modules = get_option( 'wtsa_modules', array() );

// Define available modules.
$available_modules = array(
	'redirects'   => array(
		'name'        => __( 'Redirect Manager', 'technical-site-auditor' ),
		'description' => __( 'Create and manage 301/302 redirects with hit tracking.', 'technical-site-auditor' ),
		'icon'        => 'dashicons-randomize',
		'conflicts'   => array(
			'redirection/redirection.php'                     => 'Redirection',
			'safe-redirect-manager/safe-redirect-manager.php' => 'Safe Redirect Manager',
			'eps-301-redirects/eps-301-redirects.php'         => '301 Redirects',
		),
	),
	'meta'        => array(
		'name'        => __( 'Meta Manager', 'technical-site-auditor' ),
		'description' => __( 'Manage SEO meta tags (title, description, Open Graph).', 'technical-site-auditor' ),
		'icon'        => 'dashicons-edit-page',
		'conflicts'   => array(
			'wordpress-seo/wp-seo.php'                        => 'Yoast SEO',
			'seo-by-rank-math/rank-math.php'                  => 'Rank Math',
			'all-in-one-seo-pack/all_in_one_seo_pack.php'     => 'All in One SEO',
			'wp-seopress/seopress.php'                        => 'SEOPress',
		),
	),
	'breadcrumbs' => array(
		'name'        => __( 'Breadcrumbs', 'technical-site-auditor' ),
		'description' => __( 'Add breadcrumb navigation with Schema.org markup.', 'technical-site-auditor' ),
		'icon'        => 'dashicons-arrow-right-alt',
		'conflicts'   => array(),
	),
);

// Check for active conflicts.
if ( ! function_exists( 'is_plugin_active' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}

$conflicts = array();
foreach ( $available_modules as $slug => $module ) {
	foreach ( $module['conflicts'] as $plugin => $name ) {
		if ( is_plugin_active( $plugin ) ) {
			$conflicts[ $slug ] = $name;
			break;
		}
	}
}

// Check if being used as a partial (in combined view).
$is_partial = isset( $is_partial ) ? $is_partial : false;
?>

<?php if ( ! $is_partial ) : ?>
<div class="wrap tsa-wrap">
	<h1><?php esc_html_e( 'Modules', 'technical-site-auditor' ); ?></h1>

	<p class="tsa-description">
		<?php esc_html_e( 'Enable or disable optional modules. These modules provide additional functionality beyond the site audit.', 'technical-site-auditor' ); ?>
	</p>
<?php endif; ?>

	<?php if ( ! wtsa_is_premium() ) : ?>
		<div class="tsa-premium-upsell">
			<div class="tsa-upsell-icon">
				<span class="dashicons dashicons-lock"></span>
			</div>
			<div class="tsa-upsell-content">
				<h3><?php esc_html_e( 'Modules Require Premium', 'technical-site-auditor' ); ?></h3>
				<p><?php esc_html_e( 'Upgrade to Premium to unlock powerful modules including Redirect Manager, Meta Manager, and Breadcrumbs. These modules help you manage SEO, create redirects with hit tracking, and add structured breadcrumbs to your site.', 'technical-site-auditor' ); ?></p>
				<a href="https://pihlfelt.se/plugins/wp-technical-site-auditor/" target="_blank" rel="noopener" class="button button-primary">
					<?php esc_html_e( 'Upgrade to Premium', 'technical-site-auditor' ); ?>
				</a>
			</div>
		</div>
	<?php endif; ?>

	<div class="tsa-modules-grid">
		<?php foreach ( $available_modules as $slug => $module ) : ?>
			<?php
			$is_enabled    = ! empty( $enabled_modules[ $slug ] );
			$has_conflict  = isset( $conflicts[ $slug ] );
			$conflict_name = $has_conflict ? $conflicts[ $slug ] : '';
			?>
			<div class="tsa-module-card <?php echo $is_enabled ? 'tsa-module-enabled' : ''; ?> <?php echo $has_conflict ? 'tsa-module-conflict' : ''; ?> <?php echo ! wtsa_is_premium() ? 'tsa-module-locked' : ''; ?>">
				<div class="tsa-module-header">
					<span class="dashicons <?php echo esc_attr( $module['icon'] ); ?>"></span>
					<h3><?php echo esc_html( $module['name'] ); ?></h3>
					<?php if ( ! wtsa_is_premium() ) : ?>
						<span class="tsa-premium-badge"><?php esc_html_e( 'Premium', 'technical-site-auditor' ); ?></span>
					<?php endif; ?>
				</div>

				<div class="tsa-module-body">
					<p><?php echo esc_html( $module['description'] ); ?></p>

					<p class="tsa-module-docs-link">
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=wtsa-help&tab=modules#module-' . $slug ) ); ?>">
							<span class="dashicons dashicons-book"></span>
							<?php esc_html_e( 'View Documentation', 'technical-site-auditor' ); ?>
						</a>
					</p>

					<?php if ( $has_conflict ) : ?>
						<p class="tsa-conflict-notice">
							<span class="dashicons dashicons-warning"></span>
							<?php
							printf(
								/* translators: %s: conflicting plugin name */
								esc_html__( 'Conflicts with %s', 'technical-site-auditor' ),
								'<strong>' . esc_html( $conflict_name ) . '</strong>'
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<div class="tsa-module-footer">
					<?php if ( $has_conflict ) : ?>
						<span class="tsa-module-status tsa-status-conflict">
							<?php esc_html_e( 'Conflict', 'technical-site-auditor' ); ?>
						</span>
					<?php elseif ( $is_enabled ) : ?>
						<span class="tsa-module-status tsa-status-enabled">
							<?php esc_html_e( 'Enabled', 'technical-site-auditor' ); ?>
						</span>
						<button type="button" class="button tsa-toggle-module" data-module="<?php echo esc_attr( $slug ); ?>" data-action="disable"
							<?php echo wtsa_is_premium() ? '' : 'disabled'; ?>>
							<?php esc_html_e( 'Disable', 'technical-site-auditor' ); ?>
						</button>
					<?php else : ?>
						<span class="tsa-module-status tsa-status-disabled">
							<?php esc_html_e( 'Disabled', 'technical-site-auditor' ); ?>
						</span>
						<button type="button" class="button button-primary tsa-toggle-module" data-module="<?php echo esc_attr( $slug ); ?>" data-action="enable"
							<?php echo wtsa_is_premium() ? '' : 'disabled'; ?>>
							<?php esc_html_e( 'Enable', 'technical-site-auditor' ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>
		<?php endforeach; ?>
	</div>
<?php if ( ! $is_partial ) : ?>
</div>
<?php endif; ?>
