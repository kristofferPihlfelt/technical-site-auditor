<?php
/**
 * Redirects Module Admin View.
 *
 * @package WTSA
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// $data is passed from render_page().
$items    = $data['items'];
$total    = $data['total'];
$pages    = $data['pages'];
$page     = $data['page'];
$per_page = $data['per_page'];
?>

<div class="wrap tsa-wrap">
	<h1>
		<?php esc_html_e( 'Redirects', 'technical-site-auditor' ); ?>
		<button type="button" class="page-title-action" id="wtsa-add-redirect">
			<?php esc_html_e( 'Add New', 'technical-site-auditor' ); ?>
		</button>
		<button type="button" class="page-title-action" id="wtsa-import-redirects">
			<?php esc_html_e( 'Import CSV', 'technical-site-auditor' ); ?>
		</button>
		<a href="<?php echo esc_url( admin_url( 'admin-ajax.php?action=wtsa_redirect_export&nonce=' . wp_create_nonce( 'wtsa_admin_nonce' ) ) ); ?>" class="page-title-action">
			<?php esc_html_e( 'Export CSV', 'technical-site-auditor' ); ?>
		</a>
	</h1>

	<!-- Filters -->
	<div class="tsa-filters">
		<form method="get" action="">
			<input type="hidden" name="page" value="wtsa-redirects">

			<select name="status">
				<option value=""><?php esc_html_e( 'All Status', 'technical-site-auditor' ); ?></option>
				<option value="active" <?php selected( isset( $_GET['status'] ) && 'active' === $_GET['status'] ); ?>><?php esc_html_e( 'Active', 'technical-site-auditor' ); ?></option>
				<option value="inactive" <?php selected( isset( $_GET['status'] ) && 'inactive' === $_GET['status'] ); ?>><?php esc_html_e( 'Inactive', 'technical-site-auditor' ); ?></option>
			</select>

			<select name="type">
				<option value=""><?php esc_html_e( 'All Types', 'technical-site-auditor' ); ?></option>
				<option value="301" <?php selected( isset( $_GET['type'] ) && '301' === $_GET['type'] ); ?>>301</option>
				<option value="302" <?php selected( isset( $_GET['type'] ) && '302' === $_GET['type'] ); ?>>302</option>
				<option value="307" <?php selected( isset( $_GET['type'] ) && '307' === $_GET['type'] ); ?>>307</option>
			</select>

			<input type="search" name="s" value="<?php echo esc_attr( isset( $_GET['s'] ) ? $_GET['s'] : '' ); ?>" placeholder="<?php esc_attr_e( 'Search...', 'technical-site-auditor' ); ?>">

			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'technical-site-auditor' ); ?></button>
		</form>
	</div>

	<!-- Test Tool -->
	<div class="tsa-card tsa-test-tool">
		<h3><?php esc_html_e( 'Test Redirect', 'technical-site-auditor' ); ?></h3>
		<div class="tsa-test-form">
			<input type="url" id="wtsa-test-url" placeholder="<?php esc_attr_e( 'Enter URL to test...', 'technical-site-auditor' ); ?>" class="regular-text">
			<button type="button" class="button" id="wtsa-test-redirect"><?php esc_html_e( 'Test', 'technical-site-auditor' ); ?></button>
			<span id="wtsa-test-result"></span>
		</div>
	</div>

	<!-- Redirects Table -->
	<form method="post" id="wtsa-redirects-form">
		<div class="tablenav top">
			<div class="alignleft actions bulkactions">
				<select name="bulk_action" id="bulk-action-selector">
					<option value=""><?php esc_html_e( 'Bulk Actions', 'technical-site-auditor' ); ?></option>
					<option value="activate"><?php esc_html_e( 'Activate', 'technical-site-auditor' ); ?></option>
					<option value="deactivate"><?php esc_html_e( 'Deactivate', 'technical-site-auditor' ); ?></option>
					<option value="delete"><?php esc_html_e( 'Delete', 'technical-site-auditor' ); ?></option>
				</select>
				<button type="button" class="button" id="wtsa-bulk-apply"><?php esc_html_e( 'Apply', 'technical-site-auditor' ); ?></button>
			</div>

			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php
					printf(
						/* translators: %s: number of items */
						esc_html( _n( '%s item', '%s items', $total, 'technical-site-auditor' ) ),
						esc_html( number_format_i18n( $total ) )
					);
					?>
				</span>
				<?php if ( $pages > 1 ) : ?>
					<span class="pagination-links">
						<?php
						echo wp_kses_post( paginate_links(
							array(
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
								'total'     => $pages,
								'current'   => $page,
							)
						) );
						?>
					</span>
				<?php endif; ?>
			</div>
		</div>

		<table class="wp-list-table widefat fixed striped">
			<thead>
				<tr>
					<td class="manage-column column-cb check-column">
						<input type="checkbox" id="cb-select-all">
					</td>
					<th class="column-source"><?php esc_html_e( 'Source URL', 'technical-site-auditor' ); ?></th>
					<th class="column-target"><?php esc_html_e( 'Target URL', 'technical-site-auditor' ); ?></th>
					<th class="column-type"><?php esc_html_e( 'Type', 'technical-site-auditor' ); ?></th>
					<th class="column-hits"><?php esc_html_e( 'Hits', 'technical-site-auditor' ); ?></th>
					<th class="column-status"><?php esc_html_e( 'Status', 'technical-site-auditor' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $items ) ) : ?>
					<tr>
						<td colspan="6" class="tsa-empty-state">
							<?php esc_html_e( 'No redirects found.', 'technical-site-auditor' ); ?>
						</td>
					</tr>
				<?php else : ?>
					<?php foreach ( $items as $item ) : ?>
						<tr data-id="<?php echo esc_attr( $item['id'] ); ?>"
							data-source="<?php echo esc_attr( $item['source_url'] ); ?>"
							data-target="<?php echo esc_attr( $item['target_url'] ); ?>"
							data-type="<?php echo esc_attr( $item['redirect_type'] ); ?>"
							data-match="<?php echo esc_attr( $item['match_type'] ); ?>"
							data-active="<?php echo esc_attr( $item['is_active'] ); ?>"
							data-notes="<?php echo esc_attr( $item['notes'] ); ?>">
							<th class="check-column">
								<input type="checkbox" name="redirect_ids[]" value="<?php echo esc_attr( $item['id'] ); ?>">
							</th>
							<td class="column-source">
								<strong>
									<a href="#" class="tsa-edit-redirect" data-id="<?php echo esc_attr( $item['id'] ); ?>">
										<?php echo esc_html( $item['source_url'] ); ?>
									</a>
								</strong>
								<div class="row-actions">
									<span class="edit">
										<a href="#" class="tsa-edit-redirect" data-id="<?php echo esc_attr( $item['id'] ); ?>"><?php esc_html_e( 'Edit', 'technical-site-auditor' ); ?></a> |
									</span>
									<span class="delete">
										<a href="#" class="tsa-delete-redirect" data-id="<?php echo esc_attr( $item['id'] ); ?>"><?php esc_html_e( 'Delete', 'technical-site-auditor' ); ?></a>
									</span>
								</div>
							</td>
							<td class="column-target">
								<?php echo esc_html( $item['target_url'] ); ?>
							</td>
							<td class="column-type">
								<span class="tsa-badge tsa-badge-<?php echo esc_attr( $item['redirect_type'] ); ?>">
									<?php echo esc_html( $item['redirect_type'] ); ?>
								</span>
								<br>
								<small class="tsa-muted"><?php echo esc_html( $item['match_type'] ); ?></small>
							</td>
							<td class="column-hits">
								<?php echo esc_html( number_format_i18n( $item['hit_count'] ) ); ?>
								<?php if ( $item['last_hit_at'] ) : ?>
									<br>
									<small class="tsa-muted">
										<?php
										printf(
											/* translators: %s: time ago */
											esc_html__( 'Last: %s ago', 'technical-site-auditor' ),
											esc_html( human_time_diff( strtotime( $item['last_hit_at'] ) ) )
										);
										?>
									</small>
								<?php endif; ?>
							</td>
							<td class="column-status">
								<?php if ( $item['is_active'] ) : ?>
									<span class="tsa-status tsa-status-active"><?php esc_html_e( 'Active', 'technical-site-auditor' ); ?></span>
								<?php else : ?>
									<span class="tsa-status tsa-status-inactive"><?php esc_html_e( 'Inactive', 'technical-site-auditor' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</form>
</div>

<!-- Add/Edit Modal -->
<div id="wtsa-redirect-modal" class="tsa-modal" style="display: none;">
	<div class="tsa-modal-content">
		<div class="tsa-modal-header">
			<h2 id="wtsa-modal-title"><?php esc_html_e( 'Add Redirect', 'technical-site-auditor' ); ?></h2>
			<button type="button" class="tsa-modal-close">&times;</button>
		</div>
		<div class="tsa-modal-body">
			<form id="wtsa-redirect-form">
				<input type="hidden" name="id" id="redirect-id" value="">

				<p>
					<label for="redirect-source"><?php esc_html_e( 'Source URL', 'technical-site-auditor' ); ?> <span class="required">*</span></label>
					<input type="text" id="redirect-source" name="source_url" class="large-text" required placeholder="/old-page/">
				</p>

				<p>
					<label for="redirect-target"><?php esc_html_e( 'Target URL', 'technical-site-auditor' ); ?> <span class="required">*</span></label>
					<input type="text" id="redirect-target" name="target_url" class="large-text" required placeholder="<?php echo esc_attr( home_url( '/new-page/' ) ); ?>">
				</p>

				<p>
					<label for="redirect-type"><?php esc_html_e( 'Redirect Type', 'technical-site-auditor' ); ?></label>
					<select id="redirect-type" name="redirect_type">
						<option value="301"><?php esc_html_e( '301 - Permanent', 'technical-site-auditor' ); ?></option>
						<option value="302"><?php esc_html_e( '302 - Temporary', 'technical-site-auditor' ); ?></option>
						<option value="307"><?php esc_html_e( '307 - Temporary (Strict)', 'technical-site-auditor' ); ?></option>
					</select>
				</p>

				<p>
					<label for="redirect-match"><?php esc_html_e( 'Match Type', 'technical-site-auditor' ); ?></label>
					<select id="redirect-match" name="match_type">
						<option value="exact"><?php esc_html_e( 'Exact Match', 'technical-site-auditor' ); ?></option>
						<option value="prefix"><?php esc_html_e( 'Prefix Match', 'technical-site-auditor' ); ?></option>
						<option value="regex"><?php esc_html_e( 'Regular Expression', 'technical-site-auditor' ); ?></option>
					</select>
				</p>

				<p>
					<label>
						<input type="checkbox" name="is_active" id="redirect-active" value="1" checked>
						<?php esc_html_e( 'Active', 'technical-site-auditor' ); ?>
					</label>
				</p>

				<p>
					<label for="redirect-notes"><?php esc_html_e( 'Notes', 'technical-site-auditor' ); ?></label>
					<textarea id="redirect-notes" name="notes" class="large-text" rows="2"></textarea>
				</p>
			</form>
		</div>
		<div class="tsa-modal-footer">
			<button type="button" class="button" id="wtsa-modal-cancel"><?php esc_html_e( 'Cancel', 'technical-site-auditor' ); ?></button>
			<button type="button" class="button button-primary" id="wtsa-modal-save"><?php esc_html_e( 'Save Redirect', 'technical-site-auditor' ); ?></button>
		</div>
	</div>
</div>

<!-- Import Modal -->
<div id="wtsa-import-modal" class="tsa-modal" style="display: none;">
	<div class="tsa-modal-content">
		<div class="tsa-modal-header">
			<h2><?php esc_html_e( 'Import Redirects', 'technical-site-auditor' ); ?></h2>
			<button type="button" class="tsa-modal-close">&times;</button>
		</div>
		<div class="tsa-modal-body">
			<p><?php esc_html_e( 'Upload a CSV file with redirects. Required columns: source_url, target_url. Optional: redirect_type, match_type, notes.', 'technical-site-auditor' ); ?></p>
			<form id="wtsa-import-form" enctype="multipart/form-data">
				<input type="file" name="file" accept=".csv" required>
			</form>
			<div id="wtsa-import-result" style="margin-top: 15px;"></div>
		</div>
		<div class="tsa-modal-footer">
			<button type="button" class="button" id="wtsa-import-cancel"><?php esc_html_e( 'Cancel', 'technical-site-auditor' ); ?></button>
			<button type="button" class="button button-primary" id="wtsa-import-submit"><?php esc_html_e( 'Import', 'technical-site-auditor' ); ?></button>
		</div>
	</div>
</div>
