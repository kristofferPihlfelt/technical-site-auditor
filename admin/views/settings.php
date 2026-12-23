<?php
/**
 * Settings tab content (Scanning, Checks & thresholds, Notifications, Advanced).
 *
 * Expects $settings_tab from settings-combined.php.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings_tab = isset( $settings_tab ) ? $settings_tab : 'scanning';
$settings     = get_option( 'wtsa_settings', array() );
$settings     = is_array( $settings ) ? $settings : array();
?>
<form id="wtsa-settings-form" class="tsa-settings-form" data-tab="<?php echo esc_attr( $settings_tab ); ?>">
	<input type="hidden" name="settings[_tab]" value="<?php echo esc_attr( $settings_tab ); ?>">

	<?php if ( 'scanning' === $settings_tab ) : ?>
		<?php
		$post_types     = get_post_types( array( 'public' => true ), 'objects' );
		$taxonomies     = get_taxonomies( array( 'public' => true ), 'objects' );
		$selected_types = isset( $settings['scan_post_types'] ) ? (array) $settings['scan_post_types'] : array( 'post', 'page' );
		$selected_taxes = isset( $settings['scan_taxonomies'] ) ? (array) $settings['scan_taxonomies'] : array( 'category', 'post_tag' );
		$exclude_urls   = isset( $settings['exclude_urls'] ) && is_array( $settings['exclude_urls'] ) ? implode( "\n", $settings['exclude_urls'] ) : '';
		unset( $post_types['attachment'] );

		// Server-based recommendation for batch size and timeout.
		$tsa_exec   = (int) ini_get( 'max_execution_time' );
		$tsa_memory = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$rec_batch  = 5;
		$rec_time   = 10;

		if ( 0 === $tsa_exec || $tsa_exec >= 120 ) {
			$rec_batch = 10;
			$rec_time  = 15;
		} elseif ( $tsa_exec >= 60 ) {
			$rec_batch = 8;
			$rec_time  = 12;
		} elseif ( $tsa_exec < 30 ) {
			$rec_batch = 3;
			$rec_time  = 8;
		}

		if ( $tsa_memory > 0 && $tsa_memory < 128 * MB_IN_BYTES ) {
			$rec_batch = min( $rec_batch, 3 );
		} elseif ( $tsa_memory > 0 && $tsa_memory < 256 * MB_IN_BYTES ) {
			$rec_batch = min( $rec_batch, 5 );
		}

		$cur_batch = isset( $settings['batch_size'] ) ? (int) $settings['batch_size'] : 5;
		$cur_time  = isset( $settings['request_timeout'] ) ? (int) $settings['request_timeout'] : 10;
		?>
		<div class="tsa-card">
			<h2><?php esc_html_e( 'What to scan', 'technical-site-auditor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Post types', 'technical-site-auditor' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Post types', 'technical-site-auditor' ); ?></legend>
							<?php foreach ( $post_types as $tsa_type ) : ?>
								<label><input type="checkbox" name="settings[scan_post_types][]" value="<?php echo esc_attr( $tsa_type->name ); ?>" <?php checked( in_array( $tsa_type->name, $selected_types, true ) ); ?>> <?php echo esc_html( $tsa_type->labels->name ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Taxonomies', 'technical-site-auditor' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Taxonomies', 'technical-site-auditor' ); ?></legend>
							<?php foreach ( $taxonomies as $tsa_tax ) : ?>
								<label><input type="checkbox" name="settings[scan_taxonomies][]" value="<?php echo esc_attr( $tsa_tax->name ); ?>" <?php checked( in_array( $tsa_tax->name, $selected_taxes, true ) ); ?>> <?php echo esc_html( $tsa_tax->labels->name ); ?></label><br>
							<?php endforeach; ?>
						</fieldset>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Author archives', 'technical-site-auditor' ); ?></th>
					<td>
						<label><input type="checkbox" name="settings[scan_authors]" value="1" <?php checked( ! empty( $settings['scan_authors'] ) ); ?>> <?php esc_html_e( 'Scan the archive pages of up to 50 authors with published posts', 'technical-site-auditor' ); ?></label>
						<p class="description"><?php esc_html_e( 'Off: up to 5 author archives are sampled, enough for the site-wide author checks.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-exclude-urls"><?php esc_html_e( 'Exclude URLs', 'technical-site-auditor' ); ?></label></th>
					<td>
						<textarea id="wtsa-exclude-urls" name="settings[exclude_urls]" rows="5" class="large-text code" placeholder="*/private/*&#10;*/members/*"><?php echo esc_textarea( $exclude_urls ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One pattern per line. * matches any characters, so */private/* skips every URL containing /private/.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
			</table>
			<p class="description">
				<?php
				printf(
					/* translators: %s: maximum number of URLs */
					esc_html__( 'A scan discovers at most %s URLs (filter: wtsa_max_discovered_urls). The scan report says when a site has more.', 'technical-site-auditor' ),
					esc_html( number_format_i18n( (int) apply_filters( 'wtsa_max_discovered_urls', 5000 ) ) )
				);
				?>
			</p>
		</div>

		<div class="tsa-card">
			<h2><?php esc_html_e( 'Speed and server limits', 'technical-site-auditor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Server', 'technical-site-auditor' ); ?></th>
					<td>
						<?php
						printf(
							/* translators: 1: max execution time, 2: memory limit, 3: PHP version */
							esc_html__( 'PHP max_execution_time: %1$s · memory_limit: %2$s · PHP %3$s', 'technical-site-auditor' ),
							0 === $tsa_exec ? esc_html__( 'unlimited', 'technical-site-auditor' ) : esc_html( $tsa_exec . ' s' ),
							esc_html( (string) ini_get( 'memory_limit' ) ),
							esc_html( PHP_VERSION )
						);
						?>
						<?php if ( 0 !== $tsa_exec && $tsa_exec < 30 ) : ?>
							<p class="description tsa-text-warning"><?php esc_html_e( 'A low execution time can make batches time out. Ask your host for 60 seconds or more.', 'technical-site-auditor' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-batch-size"><?php esc_html_e( 'Batch size', 'technical-site-auditor' ); ?></label></th>
					<td>
						<input type="number" id="wtsa-batch-size" name="settings[batch_size]" value="<?php echo esc_attr( $cur_batch ); ?>" min="1" max="20" class="small-text" aria-describedby="wtsa-batch-size-desc">
						<?php esc_html_e( 'URLs per request', 'technical-site-auditor' ); ?>
						<?php if ( $cur_batch !== $rec_batch ) : ?>
							<button type="button" class="button button-small tsa-js-recommend" data-target="wtsa-batch-size" data-value="<?php echo esc_attr( $rec_batch ); ?>">
								<?php
								/* translators: %d: recommended value */
								printf( esc_html__( 'Use the recommended %d', 'technical-site-auditor' ), (int) $rec_batch );
								?>
							</button>
						<?php endif; ?>
						<p class="description" id="wtsa-batch-size-desc"><?php esc_html_e( '1-20. Lower it if batches time out.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-request-timeout"><?php esc_html_e( 'Request timeout', 'technical-site-auditor' ); ?></label></th>
					<td>
						<input type="number" id="wtsa-request-timeout" name="settings[request_timeout]" value="<?php echo esc_attr( $cur_time ); ?>" min="5" max="30" class="small-text" aria-describedby="wtsa-request-timeout-desc">
						<?php esc_html_e( 'seconds', 'technical-site-auditor' ); ?>
						<?php if ( $cur_time !== $rec_time ) : ?>
							<button type="button" class="button button-small tsa-js-recommend" data-target="wtsa-request-timeout" data-value="<?php echo esc_attr( $rec_time ); ?>">
								<?php
								/* translators: %d: recommended value */
								printf( esc_html__( 'Use the recommended %d', 'technical-site-auditor' ), (int) $rec_time );
								?>
							</button>
						<?php endif; ?>
						<p class="description" id="wtsa-request-timeout-desc"><?php esc_html_e( '5-30. A page that takes longer is recorded as "could not be fetched".', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="tsa-card">
			<h2><?php esc_html_e( 'Known vulnerabilities', 'technical-site-auditor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Vulnerability lookups', 'technical-site-auditor' ); ?></th>
					<td>
						<input type="hidden" name="settings[vulnerability_lookups_present]" value="1">
						<label><input type="checkbox" name="settings[vulnerability_lookups]" value="1" <?php checked( ! isset( $settings['vulnerability_lookups'] ) || ! empty( $settings['vulnerability_lookups'] ) ); ?>> <?php esc_html_e( 'Check installed plugins and the active theme against a public vulnerability database', 'technical-site-auditor' ); ?></label>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to the vulnerability database */
								esc_html__( 'During a scan, the WordPress.org slug of each plugin and theme that WordPress.org serves for this site is sent to %s to fetch its list of known vulnerabilities. Nothing else is sent: no site address, no versions, no list of what is installed. The comparison with your installed versions happens on this site, and each answer is kept for 12 hours. Premium and custom plugins are never looked up.', 'technical-site-auditor' ),
								'<a href="' . esc_url( WTSA_Vulnerability_Source::SOURCE_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( WTSA_Vulnerability_Source::SOURCE_NAME ) . '</a>'
							);
							?>
						</p>
						<?php if ( ! WTSA_Vulnerability_Source::is_enabled() && ( ! isset( $settings['vulnerability_lookups'] ) || ! empty( $settings['vulnerability_lookups'] ) ) ) : ?>
							<p class="description tsa-text-warning"><?php esc_html_e( 'Lookups are currently switched off by code on this site (filter wtsa_vulnerability_lookup_enabled).', 'technical-site-auditor' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</table>
		</div>
	<?php endif; ?>

	<?php if ( 'checks' === $settings_tab ) : ?>
		<?php
		$active_checkers = get_option( 'wtsa_active_checkers', array() );
		$thresholds      = get_option( 'wtsa_thresholds', array() );
		$thresholds      = is_array( $thresholds ) ? $thresholds : array();
		$defaults        = WTSA_Core::default_thresholds();
		$integrations_ok = array(
			'woocommerce' => 'WooCommerce',
			'elementor'   => 'Elementor',
			'divi'        => 'Divi',
		);

		$threshold_groups = array(
			__( 'Content and meta', 'technical-site-auditor' ) => array(
				'min_content_words'    => array( __( 'Minimum words of content', 'technical-site-auditor' ), __( 'words', 'technical-site-auditor' ) ),
				'min_title_length'     => array( __( 'Minimum title length', 'technical-site-auditor' ), __( 'characters', 'technical-site-auditor' ) ),
				'max_title_length'     => array( __( 'Maximum title length', 'technical-site-auditor' ), __( 'characters', 'technical-site-auditor' ) ),
				'min_meta_desc_length' => array( __( 'Minimum meta description length', 'technical-site-auditor' ), __( 'characters', 'technical-site-auditor' ) ),
				'max_meta_desc_length' => array( __( 'Maximum meta description length', 'technical-site-auditor' ), __( 'characters', 'technical-site-auditor' ) ),
				'max_links'            => array( __( 'Maximum links per page', 'technical-site-auditor' ), __( 'links', 'technical-site-auditor' ) ),
				'min_faq_elements'     => array( __( 'Minimum questions for an FAQ', 'technical-site-auditor' ), __( 'questions', 'technical-site-auditor' ) ),
				'og_image_min_width'   => array( __( 'Minimum Open Graph image width', 'technical-site-auditor' ), __( 'pixels', 'technical-site-auditor' ) ),
				'og_image_min_height'  => array( __( 'Minimum Open Graph image height', 'technical-site-auditor' ), __( 'pixels', 'technical-site-auditor' ) ),
			),
			__( 'Images and assets', 'technical-site-auditor' ) => array(
				'max_alt_length'          => array( __( 'Maximum alt text length', 'technical-site-auditor' ), __( 'characters', 'technical-site-auditor' ) ),
				'max_image_size_kb'       => array( __( 'Maximum image file size', 'technical-site-auditor' ), 'KB' ),
				'max_css_files'           => array( __( 'Maximum stylesheets per page', 'technical-site-auditor' ), __( 'files', 'technical-site-auditor' ) ),
				'max_js_files'            => array( __( 'Maximum scripts per page', 'technical-site-auditor' ), __( 'files', 'technical-site-auditor' ) ),
				'max_render_blocking_css' => array( __( 'Maximum render-blocking stylesheets', 'technical-site-auditor' ), __( 'files', 'technical-site-auditor' ) ),
				'max_inline_css_kb'       => array( __( 'Maximum inline CSS', 'technical-site-auditor' ), 'KB' ),
				'max_font_families'       => array( __( 'Maximum font families', 'technical-site-auditor' ), __( 'families', 'technical-site-auditor' ) ),
				'max_global_styles_kb'    => array( __( 'Maximum global styles (block themes)', 'technical-site-auditor' ), 'KB' ),
				'max_dom_nodes'           => array( __( 'Maximum DOM elements on the home page', 'technical-site-auditor' ), __( 'elements', 'technical-site-auditor' ) ),
			),
			__( 'URLs, links and redirects', 'technical-site-auditor' ) => array(
				'max_redirect_chain'    => array( __( 'Maximum redirects in a chain', 'technical-site-auditor' ), __( 'redirects', 'technical-site-auditor' ) ),
				'max_url_length'        => array( __( 'Maximum URL length', 'technical-site-auditor' ), __( 'characters', 'technical-site-auditor' ) ),
				'max_url_depth'         => array( __( 'Maximum URL depth', 'technical-site-auditor' ), __( 'levels', 'technical-site-auditor' ) ),
				'external_link_timeout' => array( __( 'Timeout per external link (max. 10)', 'technical-site-auditor' ), __( 'seconds', 'technical-site-auditor' ) ),
				'min_author_posts'      => array( __( 'Minimum posts for an author archive', 'technical-site-auditor' ), __( 'posts', 'technical-site-auditor' ) ),
			),
			__( 'Server', 'technical-site-auditor' ) => array(
				'min_memory_mb'      => array( __( 'Minimum PHP memory', 'technical-site-auditor' ), 'MB' ),
				'min_execution_time' => array( __( 'Minimum PHP execution time', 'technical-site-auditor' ), __( 'seconds', 'technical-site-auditor' ) ),
				'max_plugins'        => array( __( 'Maximum active plugins', 'technical-site-auditor' ), __( 'plugins', 'technical-site-auditor' ) ),
			),
			__( 'Database and cleanup', 'technical-site-auditor' ) => array(
				'max_autoload_mb'              => array( __( 'Maximum autoloaded options', 'technical-site-auditor' ), 'MB' ),
				'max_revisions_per_post'       => array( __( 'Maximum revisions per post', 'technical-site-auditor' ), __( 'revisions', 'technical-site-auditor' ) ),
				'max_total_revisions'          => array( __( 'Maximum revisions in total', 'technical-site-auditor' ), __( 'revisions', 'technical-site-auditor' ) ),
				'max_transient_age_days'       => array( __( 'Expired transients older than', 'technical-site-auditor' ), __( 'days', 'technical-site-auditor' ) ),
				'expired_transients_threshold' => array( __( 'Expired transients before reporting', 'technical-site-auditor' ), __( 'rows', 'technical-site-auditor' ) ),
				'orphaned_meta_threshold'      => array( __( 'Orphaned metadata before reporting', 'technical-site-auditor' ), __( 'rows', 'technical-site-auditor' ) ),
				'spam_threshold'               => array( __( 'Spam comments before reporting', 'technical-site-auditor' ), __( 'comments', 'technical-site-auditor' ) ),
				'trash_threshold'              => array( __( 'Trashed items before reporting', 'technical-site-auditor' ), __( 'items', 'technical-site-auditor' ) ),
				'action_scheduler_threshold'   => array( __( 'Action Scheduler rows before reporting', 'technical-site-auditor' ), __( 'rows', 'technical-site-auditor' ) ),
			),
			__( 'WooCommerce', 'technical-site-auditor' ) => array(
				'wc_transients_threshold'            => array( __( 'WooCommerce transients before reporting', 'technical-site-auditor' ), __( 'rows', 'technical-site-auditor' ) ),
				'wc_sessions_expired_threshold'      => array( __( 'Expired sessions before reporting', 'technical-site-auditor' ), __( 'sessions', 'technical-site-auditor' ) ),
				'action_scheduler_failed_threshold'  => array( __( 'Failed scheduled actions (7 days)', 'technical-site-auditor' ), __( 'actions', 'technical-site-auditor' ) ),
				'action_scheduler_overdue_threshold' => array( __( 'Overdue scheduled actions', 'technical-site-auditor' ), __( 'actions', 'technical-site-auditor' ) ),
			),
		);

		// Any key added to the defaults later still gets a field.
		$tsa_listed = array();
		foreach ( $threshold_groups as $tsa_fields ) {
			$tsa_listed = array_merge( $tsa_listed, array_keys( $tsa_fields ) );
		}
		foreach ( array_diff( array_keys( $defaults ), $tsa_listed ) as $tsa_key ) {
			$threshold_groups[ __( 'Other', 'technical-site-auditor' ) ][ $tsa_key ] = array( ucfirst( str_replace( '_', ' ', $tsa_key ) ), '' );
		}
		?>
		<div class="tsa-card">
			<h2><?php esc_html_e( 'Checks', 'technical-site-auditor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Switched-off groups are not run. A group that needs a plugin only runs when that plugin is active.', 'technical-site-auditor' ); ?></p>
			<table class="widefat striped tsa-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Check group', 'technical-site-auditor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Checks', 'technical-site-auditor' ); ?></th>
						<th scope="col"><?php esc_html_e( 'State', 'technical-site-auditor' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( WTSA_Core::instance()->get_checkers() as $tsa_slug => $tsa_checker ) : ?>
						<?php
						try {
							$tsa_defs = (array) $tsa_checker->get_issue_definitions();
						} catch ( Throwable $e ) {
							$tsa_defs = array();
						}
						$tsa_available = ! method_exists( $tsa_checker, 'is_available' ) || $tsa_checker->is_available();
						$tsa_needs     = method_exists( $tsa_checker, 'get_required_integration' ) ? (string) $tsa_checker->get_required_integration() : '';
						if ( '' === $tsa_needs && 'pagebuilders' === $tsa_slug ) {
							$tsa_needs = 'Elementor / Divi';
						}
						$tsa_id = 'wtsa-checker-' . $tsa_slug;
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Check group', 'technical-site-auditor' ); ?>">
								<label for="<?php echo esc_attr( $tsa_id ); ?>">
									<input type="checkbox" id="<?php echo esc_attr( $tsa_id ); ?>" name="active_checkers[<?php echo esc_attr( $tsa_slug ); ?>]" value="1" <?php checked( ! empty( $active_checkers[ $tsa_slug ] ) ); ?>>
									<?php echo esc_html( $tsa_checker->get_name() ); ?>
								</label>
							</td>
							<td data-label="<?php esc_attr_e( 'Checks', 'technical-site-auditor' ); ?>"><?php echo esc_html( count( $tsa_defs ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'State', 'technical-site-auditor' ); ?>">
								<?php if ( ! $tsa_available ) : ?>
									<span class="tsa-muted">
										<?php
										printf(
											/* translators: %s: plugin name */
											esc_html__( 'Inactive - %s not installed', 'technical-site-auditor' ),
											esc_html( isset( $integrations_ok[ $tsa_needs ] ) ? $integrations_ok[ $tsa_needs ] : ( '' !== $tsa_needs ? $tsa_needs : __( 'plugin', 'technical-site-auditor' ) ) )
										);
										?>
									</span>
								<?php elseif ( empty( $active_checkers[ $tsa_slug ] ) ) : ?>
									<span class="tsa-muted"><?php esc_html_e( 'Off', 'technical-site-auditor' ); ?></span>
								<?php else : ?>
									<?php esc_html_e( 'Runs in every scan', 'technical-site-auditor' ); ?>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<div class="tsa-card">
			<h2><?php esc_html_e( 'Thresholds', 'technical-site-auditor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'When a check reports. Empty fields keep the default shown next to them.', 'technical-site-auditor' ); ?></p>
			<?php foreach ( $threshold_groups as $tsa_group => $tsa_fields ) : ?>
				<h3><?php echo esc_html( $tsa_group ); ?></h3>
				<table class="form-table" role="presentation">
					<?php foreach ( $tsa_fields as $tsa_key => $tsa_field ) : ?>
						<?php
						if ( ! array_key_exists( $tsa_key, $defaults ) ) {
							continue;
						}
						$tsa_value = isset( $thresholds[ $tsa_key ] ) ? $thresholds[ $tsa_key ] : $defaults[ $tsa_key ];
						$tsa_id    = 'wtsa-threshold-' . $tsa_key;
						?>
						<tr>
							<th scope="row"><label for="<?php echo esc_attr( $tsa_id ); ?>"><?php echo esc_html( $tsa_field[0] ); ?></label></th>
							<td>
								<input type="number" id="<?php echo esc_attr( $tsa_id ); ?>" name="thresholds[<?php echo esc_attr( $tsa_key ); ?>]" value="<?php echo esc_attr( $tsa_value ); ?>" min="0" step="<?php echo is_float( $defaults[ $tsa_key ] ) ? '0.1' : '1'; ?>" class="small-text">
								<?php echo esc_html( $tsa_field[1] ); ?>
								<span class="tsa-muted">
									<?php
									/* translators: %s: default value */
									printf( esc_html__( '(default %s)', 'technical-site-auditor' ), esc_html( (string) $defaults[ $tsa_key ] ) );
									?>
								</span>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			<?php endforeach; ?>
		</div>

		<div class="tsa-card">
			<h2><?php esc_html_e( 'Affiliate links', 'technical-site-auditor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wtsa-affiliate-hosts"><?php esc_html_e( 'Affiliate hosts', 'technical-site-auditor' ); ?></label></th>
					<td>
						<?php
						$tsa_affiliate_hosts = get_option( 'wtsa_affiliate_hosts', array() );
						$tsa_affiliate_hosts = is_array( $tsa_affiliate_hosts ) ? array_filter( $tsa_affiliate_hosts, 'is_string' ) : array();
						?>
						<textarea id="wtsa-affiliate-hosts" name="affiliate_hosts" rows="5" class="large-text code" placeholder="amzn.to&#10;awin1.com"><?php echo esc_textarea( implode( "\n", $tsa_affiliate_hosts ) ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One host per line, without https:// (subdomains are included). The scan reports links to these hosts that have neither rel="sponsored" nor rel="nofollow". Leave empty to switch the check off.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	<?php endif; ?>

	<?php  ?>

	<?php if ( 'advanced' === $settings_tab ) : ?>
		<div class="tsa-card">
			<h2><?php esc_html_e( 'Fix options', 'technical-site-auditor' ); ?></h2>
			<p class="description"><?php esc_html_e( 'How some one-click fixes behave once they are switched on. Changing an option here does not switch a fix on.', 'technical-site-auditor' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'XML-RPC', 'technical-site-auditor' ); ?></th>
					<td>
						<?php $tsa_xmlrpc = 'auth' === get_option( 'wtsa_xmlrpc_mode', 'block' ) ? 'auth' : 'block'; ?>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'XML-RPC mode', 'technical-site-auditor' ); ?></legend>
							<label><input type="radio" name="fix_options[xmlrpc_mode]" value="block" <?php checked( 'block', $tsa_xmlrpc ); ?>> <?php esc_html_e( 'Block XML-RPC completely', 'technical-site-auditor' ); ?></label><br>
							<label><input type="radio" name="fix_options[xmlrpc_mode]" value="auth" <?php checked( 'auth', $tsa_xmlrpc ); ?>> <?php esc_html_e( 'Only refuse the methods that need a login (pingbacks keep arriving)', 'technical-site-auditor' ); ?></label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Used by "Disable XML-RPC".', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-hsts-max-age"><?php esc_html_e( 'HSTS max-age', 'technical-site-auditor' ); ?></label></th>
					<td>
						<?php
						$tsa_age     = (int) get_option( 'wtsa_hsts_max_age', 86400 );
						$tsa_choices = array(
							86400    => __( '1 day (default, for testing)', 'technical-site-auditor' ),
							604800   => __( '1 week', 'technical-site-auditor' ),
							2592000  => __( '30 days', 'technical-site-auditor' ),
							15552000 => __( '180 days', 'technical-site-auditor' ),
							31536000 => __( '1 year (recommended once HTTPS is stable)', 'technical-site-auditor' ),
						);
						?>
						<select id="wtsa-hsts-max-age" name="fix_options[hsts_max_age]">
							<?php foreach ( $tsa_choices as $tsa_seconds => $tsa_label ) : ?>
								<option value="<?php echo esc_attr( $tsa_seconds ); ?>" <?php selected( $tsa_age, $tsa_seconds ); ?>><?php echo esc_html( $tsa_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<br>
						<label><input type="checkbox" name="fix_options[hsts_include_subdomains]" value="1" <?php checked( (bool) get_option( 'wtsa_hsts_include_subdomains', 0 ) ); ?>> <?php esc_html_e( 'Include subdomains (only if every subdomain serves HTTPS)', 'technical-site-auditor' ); ?></label>
						<p class="description"><?php esc_html_e( 'Used by "Add HSTS header". Start short: browsers remember the header for the whole max-age even after you remove it.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-defer-exclude"><?php esc_html_e( 'Never defer these scripts', 'technical-site-auditor' ); ?></label></th>
					<td>
						<input type="text" id="wtsa-defer-exclude" name="fix_options[defer_scripts_exclude]" class="regular-text code" value="<?php echo esc_attr( get_option( 'wtsa_defer_scripts_exclude', '' ) ); ?>" placeholder="my-critical-script, another-handle">
						<p class="description"><?php esc_html_e( 'Comma-separated script handles for "Defer render-blocking JavaScript". jQuery is always excluded.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-security-txt-contact"><?php esc_html_e( 'security.txt contact', 'technical-site-auditor' ); ?></label></th>
					<td>
						<input type="email" id="wtsa-security-txt-contact" name="fix_options[security_txt_contact]" class="regular-text" value="<?php echo esc_attr( get_option( 'wtsa_security_txt_contact', '' ) ); ?>" placeholder="security@example.com">
						<p class="description"><?php esc_html_e( 'The address "Add security.txt" publishes as the contact for security reports. Anyone can read it. Empty: the fix asks before it publishes the site administrator address. Changing it does not rewrite a file that already exists.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<?php  ?>
			</table>
		</div>

		<div class="tsa-card">
			<h2><?php esc_html_e( 'Data', 'technical-site-auditor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'On uninstall', 'technical-site-auditor' ); ?></th>
					<td>
						<label><input type="checkbox" name="settings[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $settings['delete_data_on_uninstall'] ) ); ?>> <?php esc_html_e( 'Delete all plugin data when the plugin is deleted', 'technical-site-auditor' ); ?></label>
						<p class="description"><?php esc_html_e( 'Removes scan history, issues, undo records, settings and every change the plugin made through .htaccess. Deactivating the plugin never deletes anything.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( '404 log', 'technical-site-auditor' ); ?></th>
					<td>
						<input type="hidden" name="settings[monitor_404_present]" value="1">
						<label><input type="checkbox" name="settings[monitor_404]" value="1" <?php checked( ! isset( $settings['monitor_404'] ) || ! empty( $settings['monitor_404'] ) ); ?>> <?php esc_html_e( 'Log addresses that answer "not found" (404) to visitors', 'technical-site-auditor' ); ?></label>
						<p class="description"><?php esc_html_e( 'Stores the address, how often it was requested, when, and the site the visitor came from. No IP address and no browser details are stored. Requests from bots, logged-in editors and this plugin\'s own scans are left out of the count or not logged at all. Entries not requested for 30 days are removed, and the log keeps at most 5,000 addresses. The scan reports the addresses real visitors keep hitting. Switching the log off keeps the entries already stored; "Empty the 404 Log" under Fixes deletes them.', 'technical-site-auditor' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<div class="tsa-card">
			<h2><?php esc_html_e( 'Debug log', 'technical-site-auditor' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Logging', 'technical-site-auditor' ); ?></th>
					<td><label><input type="checkbox" name="settings[debug_logging]" value="1" <?php checked( ! empty( $settings['debug_logging'] ) ); ?>> <?php esc_html_e( 'Log scans and fixes for troubleshooting', 'technical-site-auditor' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-log-days"><?php esc_html_e( 'Keep entries for', 'technical-site-auditor' ); ?></label></th>
					<td><input type="number" id="wtsa-log-days" name="settings[debug_log_days]" min="1" max="30" class="small-text" value="<?php echo esc_attr( isset( $settings['debug_log_days'] ) ? (int) $settings['debug_log_days'] : 7 ); ?>"> <?php esc_html_e( 'days', 'technical-site-auditor' ); ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="wtsa-log-size"><?php esc_html_e( 'Maximum log size', 'technical-site-auditor' ); ?></label></th>
					<td><input type="number" id="wtsa-log-size" name="settings[debug_log_max_size]" min="1" max="50" class="small-text" value="<?php echo esc_attr( isset( $settings['debug_log_max_size'] ) ? (int) $settings['debug_log_max_size'] : 5 ); ?>"> MB</td>
				</tr>
			</table>

			<?php $logger = WTSA_Core::instance()->get_logger(); ?>
			<?php if ( $logger && $logger->is_enabled() ) : ?>
				<h3><?php esc_html_e( 'Recent entries', 'technical-site-auditor' ); ?></h3>
				<p class="tsa-muted">
					<?php
					/* translators: %s: file size */
					printf( esc_html__( 'Log file size: %s', 'technical-site-auditor' ), esc_html( $logger->get_log_size_formatted() ) );
					?>
				</p>
				<?php $tsa_entries = $logger->get_recent_entries( 50 ); ?>
				<pre class="tsa-log-viewer" tabindex="0"><?php echo empty( $tsa_entries ) ? esc_html__( 'No log entries yet.', 'technical-site-auditor' ) : esc_html( implode( "\n", $tsa_entries ) ); ?></pre>
				<p>
					<button type="button" class="button tsa-js-clear-log"><?php esc_html_e( 'Clear log', 'technical-site-auditor' ); ?></button>
					<a class="button" href="<?php echo esc_url( add_query_arg( array( 'action' => 'wtsa_download_log', 'nonce' => wp_create_nonce( 'wtsa_download_log' ) ), admin_url( 'admin-ajax.php' ) ) ); ?>"><?php esc_html_e( 'Download log', 'technical-site-auditor' ); ?></a>
				</p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<p class="submit">
		<button type="submit" class="button button-primary tsa-js-save-settings"><?php esc_html_e( 'Save settings', 'technical-site-auditor' ); ?></button>
	</p>
</form>

<?php if ( 'advanced' === $settings_tab ) : ?>
	<?php
	// Outside the settings form on purpose: Enter in the address field must
	// send the test, not save the settings.
	$tsa_admin_email = (string) get_option( 'admin_email' );
	$tsa_last_test   = WTSA_Mail_Monitor::get_last_test();
	?>
	<div class="tsa-card" id="wtsa-mail-test">
		<h2><?php esc_html_e( 'Send test e-mail', 'technical-site-auditor' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Sends one plain message through wp_mail() and shows what WordPress did: whether the mail server accepted it, the From address and name it used, and whether it went out through PHP mail() or SMTP. The result also feeds the e-mail checks of the next scan.', 'technical-site-auditor' ); ?></p>
		<form id="wtsa-mail-test-form" class="tsa-mail-test-form" novalidate>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="wtsa-mail-test-to"><?php esc_html_e( 'Send to', 'technical-site-auditor' ); ?></label></th>
					<td>
						<input type="email" id="wtsa-mail-test-to" class="regular-text" value="<?php echo esc_attr( $tsa_admin_email ); ?>" required autocomplete="email">
						<button type="submit" class="button tsa-js-send-test-email"><?php esc_html_e( 'Send test e-mail', 'technical-site-auditor' ); ?></button>
						<p class="description">
							<?php
							/* translators: %d: seconds */
							printf( esc_html__( 'Prefilled with the administration e-mail address. One test every %d seconds.', 'technical-site-auditor' ), (int) WTSA_Mail_Monitor::TEST_INTERVAL );
							?>
							<?php if ( $tsa_last_test ) : ?>
								<?php
								printf(
									/* translators: 1: date and time, 2: sent or failed */
									esc_html__( 'Last test: %1$s (%2$s).', 'technical-site-auditor' ),
									esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $tsa_last_test['time'] ) ),
									! empty( $tsa_last_test['sent'] ) ? esc_html__( 'accepted', 'technical-site-auditor' ) : esc_html__( 'failed', 'technical-site-auditor' )
								);
								?>
							<?php endif; ?>
						</p>
					</td>
				</tr>
			</table>
		</form>
		<div class="tsa-mail-test-result" aria-live="polite" hidden></div>
	</div>
<?php endif; ?>
