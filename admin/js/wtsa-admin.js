/**
 * TSA Admin JavaScript
 *
 * @package TSA
 */

(function($) {
	'use strict';

	var TSA = {
		scanId: null,
		pollInterval: null,
		pollTimeout: null,
		isPolling: false,
		errorCount: 0,
		lastProgress: 0, // Track progress to detect if we're stuck
		backupId: null,
		backupPollInterval: null,
		restoreId: null,
		restorePollInterval: null,

		/**
		 * Initialize.
		 */
		init: function() {
			this.bindEvents();
			this.checkRunningScan();
		},

		/**
		 * Bind events.
		 */
		bindEvents: function() {
			var self = this;

			// Scan controls
			$('#wtsa-start-scan').on('click', this.startScan.bind(this));
			$('#wtsa-cancel-scan').on('click', this.cancelScan.bind(this));
			$('#wtsa-new-scan').on('click', this.resetScan.bind(this));

			// Settings
			$('#wtsa-settings-form').on('submit', this.saveSettings.bind(this));

			// Issues - use event delegation for dynamic content
			$(document).on('click', '.tsa-mark-fixed', function(e) {
				self.markFixed(e);
			});
			$(document).on('click', '.tsa-mark-ignored', function(e) {
				self.markIgnored(e);
			});

			// Auto-Fix button
			$(document).on('click', '.tsa-apply-fix', function(e) {
				self.applyFix(e);
			});

			// Grouped issues toggle - use event delegation
			$(document).on('click', '.tsa-url-header', function(e) {
				self.toggleUrlGroup(e);
			});

			// Issue Type view - toggle group
			$(document).on('click', '.tsa-type-header', function(e) {
				// Don't toggle if clicking a button
				if ($(e.target).closest('button').length) {
					return;
				}
				self.toggleTypeGroup(e);
			});

			// Issue Type view - bulk actions
			$(document).on('click', '.tsa-bulk-fix', function(e) {
				self.bulkFix(e);
			});
			$(document).on('click', '.tsa-bulk-mark-fixed', function(e) {
				self.bulkMarkFixed(e);
			});
			$(document).on('click', '.tsa-bulk-ignore', function(e) {
				self.bulkIgnore(e);
			});
			$(document).on('click', '.tsa-bulk-restore', function(e) {
				self.bulkRestore(e);
			});
			$(document).on('click', '.tsa-bulk-reopen', function(e) {
				self.bulkReopen(e);
			});

			// Site-wide issue actions
			$(document).on('click', '.tsa-mark-fixed-sitewide', function(e) {
				self.markFixedSitewide(e);
			});
			$(document).on('click', '.tsa-mark-ignored-sitewide', function(e) {
				self.markIgnoredSitewide(e);
			});
			$(document).on('click', '.tsa-restore-sitewide', function(e) {
				self.restoreSitewide(e);
			});
			$(document).on('click', '.tsa-restore', function(e) {
				self.restoreIssue(e);
			});
			$(document).on('click', '.tsa-reopen-sitewide', function(e) {
				self.reopenSitewide(e);
			});
			$(document).on('click', '.tsa-reopen', function(e) {
				self.reopenIssue(e);
			});

			// Backup warning
			$(document).on('click', '#wtsa-create-quick-backup', function(e) {
				self.createQuickBackup(e);
			});
			$(document).on('click', '.tsa-dismiss-backup-warning', function(e) {
				self.dismissBackupWarning(e);
			});

			// Issue toggle buttons (How to fix / Why this matters)
			$(document).on('click', '.tsa-toggle-fix-btn', function(e) {
				e.preventDefault();
				var $btn = $(this);
				var $cell = $btn.closest('td');
				var $panel = $cell.find('.tsa-fix-guidance');
				$panel.slideToggle(200);
				$btn.toggleClass('tsa-btn-active');
			});

			$(document).on('click', '.tsa-toggle-details-btn', function(e) {
				e.preventDefault();
				var $btn = $(this);
				var $cell = $btn.closest('td');
				var $panel = $cell.find('.tsa-issue-details');
				$panel.slideToggle(200);
				$btn.toggleClass('tsa-btn-active');
			});

			// Legacy support for old button class
			$(document).on('click', '.tsa-show-details-btn', function(e) {
				e.preventDefault();
				var $btn = $(this);
				var $details = $btn.next('.tsa-issue-details');
				$details.slideToggle(200);
				$btn.toggleClass('tsa-details-open');
			});

			// License
			$('#wtsa-license-form').on('submit', this.activateLicense.bind(this));
			$('#wtsa-deactivate-license').on('click', this.deactivateLicense.bind(this));

			// Debug logging
			$('#wtsa-clear-log').on('click', this.clearLog.bind(this));

			// Server recommendations
			$(document).on('click', '.tsa-apply-recommendation', function(e) {
				self.applyRecommendation(e);
			});
			$(document).on('click', '.tsa-apply-all-recommendations', function(e) {
				self.applyAllRecommendations(e);
			});

			// Full backup system
			$('#wtsa-create-backup-form').on('submit', this.createBackup.bind(this));
			$(document).on('click', '.tsa-restore-backup', function(e) {
				self.startRestore(e);
			});
			$(document).on('click', '.tsa-delete-backup', function(e) {
				self.deleteBackup(e);
			});
		},

		/**
		 * Check for running scan on page load.
		 */
		checkRunningScan: function() {
			var $running = $('#wtsa-scan-running');
			if ($running.is(':visible')) {
				this.scanId = $running.data('scan-id');
				if (this.scanId) {
					this.pollProgress();
				}
			}
		},

		/**
		 * Start a new scan.
		 */
		startScan: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $('#wtsa-start-scan');

			$btn.prop('disabled', true).text(wtsaAdmin.strings.scanning);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_start_scan',
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						self.scanId = response.data.scan_id;
						self.showRunning();
						self.pollProgress();
					} else {
						alert(response.data.message || wtsaAdmin.strings.error);
						$btn.prop('disabled', false).text('Start Scan');
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.error);
					$btn.prop('disabled', false).text('Start Scan');
				}
			});
		},

		/**
		 * Poll for scan progress.
		 * Uses sequential polling (waits for response before next request)
		 * to prevent overwhelming the server.
		 */
		pollProgress: function() {
			var self = this;
			this.errorCount = 0;
			this.lastProgress = 0;
			this.isPolling = true;
			this.pollNext();
		},

		/**
		 * Execute next poll request.
		 * Only sends a new request after the previous one completes.
		 */
		pollNext: function() {
			var self = this;

			// Don't poll if stopped
			if (!this.isPolling || !this.scanId) {
				return;
			}

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				timeout: 60000, // 60 second timeout
				data: {
					action: 'wtsa_get_progress',
					nonce: wtsaAdmin.nonce,
					scan_id: self.scanId
				},
				success: function(response) {
					if (response.success) {
						var currentProgress = response.data.scanned_urls || 0;

						// Check if progress was made
						if (currentProgress > self.lastProgress) {
							// Progress! Reset error count
							if (self.errorCount > 0) {
								$('#wtsa-progress-detail').text('Recovered - continuing scan...');
							}
							self.errorCount = 0;
							self.lastProgress = currentProgress;
						}

						self.updateProgress(response.data);

						if (response.data.status === 'completed' || response.data.status === 'failed' || response.data.status === 'cancelled') {
							self.stopPolling();
							if (response.data.status === 'completed') {
								self.showComplete(response.data);
							}
							return;
						}

						// If rate limited, wait longer before next poll
						if (response.data.rate_limited) {
							$('#wtsa-progress-detail').text('Server busy, waiting 10 seconds...');
							if (self.isPolling) {
								self.pollTimeout = setTimeout(function() {
									self.pollNext();
								}, 10000);
							}
							return;
						}
					}

					// Wait before next poll (only if still polling)
					if (self.isPolling) {
						self.pollTimeout = setTimeout(function() {
							self.pollNext();
						}, 2000);
					}
				},
				error: function(xhr) {
					self.errorCount++;

					// Short delay - server will skip failed URLs automatically after 1 failure
					var retryDelay = Math.min(2000 + (self.errorCount * 500), 5000);

					// Simple message
					var message = 'Waiting for server...';
					if (self.errorCount >= 2) {
						message = 'Processing slow page, will skip if needed...';
					}
					$('#wtsa-progress-detail').text(message);

					// Always continue - scan will complete automatically
					if (self.isPolling) {
						self.pollTimeout = setTimeout(function() {
							self.pollNext();
						}, retryDelay);
					}
				}
			});
		},

		/**
		 * Stop polling.
		 */
		stopPolling: function() {
			this.isPolling = false;
			if (this.pollInterval) {
				clearInterval(this.pollInterval);
				this.pollInterval = null;
			}
			if (this.pollTimeout) {
				clearTimeout(this.pollTimeout);
				this.pollTimeout = null;
			}
		},

		/**
		 * Update progress display.
		 */
		updateProgress: function(data) {
			var percent = data.progress || 0;
			$('.tsa-progress-fill').css('width', percent + '%');
			$('#wtsa-progress-percent').text(percent + '%');

			var detail = data.scanned_urls + ' / ' + data.total_urls + ' URLs';
			if (data.failed_count && data.failed_count > 0) {
				detail += ' (' + data.failed_count + ' skipped)';
			}
			$('#wtsa-progress-detail').text(detail);

			// Show current URL being processed (helps identify problem URLs)
			if (data.problem_url && data.status === 'running') {
				var $currentUrl = $('#wtsa-current-url');
				if ($currentUrl.length === 0) {
					$('#wtsa-progress-detail').after(
						'<div id="wtsa-current-url" class="description" style="margin-top: 5px; font-size: 11px; color: #666;">' +
						'<span class="dashicons dashicons-admin-links" style="font-size: 14px; vertical-align: middle;"></span> ' +
						'<span class="url-text"></span></div>'
					);
					$currentUrl = $('#wtsa-current-url');
				}
				// Truncate long URLs for display
				var displayUrl = data.problem_url.length > 60 ? data.problem_url.substring(0, 57) + '...' : data.problem_url;
				$currentUrl.find('.url-text').text(displayUrl);
			}
		},

		/**
		 * Show running state.
		 */
		showRunning: function() {
			$('#wtsa-scan-idle').hide();
			$('#wtsa-scan-complete').hide();
			$('#wtsa-scan-running').show();
		},

		/**
		 * Show complete state.
		 */
		showComplete: function(data) {
			$('#wtsa-scan-running').hide();

			var summary = data.scanned_urls + ' URLs scanned, ' + data.issues_found + ' issues found';
			if (data.failed_count && data.failed_count > 0) {
				summary += ', ' + data.failed_count + ' URL(s) could not be scanned';
			}
			$('#wtsa-results-summary').text(summary);

			// Show failed URLs if any
			if (data.failed_urls && data.failed_urls.length > 0) {
				var $list = $('#wtsa-failed-urls-list');
				$list.empty();

				data.failed_urls.forEach(function(item) {
					var url = typeof item === 'string' ? item : item.url;
					$list.append('<li><code style="word-break: break-all;">' + $('<div>').text(url).html() + '</code></li>');
				});

				$('#wtsa-failed-urls-section').show();
			} else {
				$('#wtsa-failed-urls-section').hide();
			}

			$('#wtsa-scan-complete').show();
		},

		/**
		 * Reset to idle state.
		 */
		resetScan: function() {
			this.scanId = null;
			this.errorCount = 0;
			this.lastProgress = 0;
			$('.tsa-progress-fill').css('width', '0%');
			$('#wtsa-progress-percent').text('0%');
			$('#wtsa-progress-detail').text('Initializing...');
			$('#wtsa-current-url').remove();
			$('#wtsa-failed-urls-section').hide();
			$('#wtsa-failed-urls-list').empty();
			$('#wtsa-scan-complete').hide();
			$('#wtsa-scan-running').hide();
			$('#wtsa-scan-idle').show();
			$('#wtsa-start-scan').prop('disabled', false).text('Start Scan');
		},

		/**
		 * Cancel running scan.
		 */
		cancelScan: function(e) {
			e.preventDefault();

			if (!confirm(wtsaAdmin.strings.confirm)) {
				return;
			}

			var self = this;

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_cancel_scan',
					nonce: wtsaAdmin.nonce,
					scan_id: this.scanId
				},
				success: function(response) {
					self.stopPolling();
					self.resetScan();
				}
			});
		},

		/**
		 * Save settings.
		 */
		saveSettings: function(e) {
			e.preventDefault();

			var $btn = $('#wtsa-save-settings');
			var $status = $('#wtsa-settings-status');
			var $form = $('#wtsa-settings-form');

			$btn.prop('disabled', true).text(wtsaAdmin.strings.saving);
			$status.text('');

			// Collect form data
			var formData = {
				action: 'wtsa_save_settings',
				nonce: wtsaAdmin.nonce,
				settings: {},
				thresholds: {},
				active_checkers: {},
				schedule: {}
			};

			// Settings
			$form.find('[name^="settings"]').each(function() {
				var name = $(this).attr('name').match(/\[([^\]]+)\]/g);
				if (name) {
					var key = name[0].replace(/[\[\]]/g, '');
					if ($(this).is(':checkbox')) {
						if (!formData.settings[key]) {
							formData.settings[key] = [];
						}
						if ($(this).is(':checked')) {
							formData.settings[key].push($(this).val());
						}
					} else {
						formData.settings[key] = $(this).val();
					}
				}
			});

			// Thresholds
			$form.find('[name^="thresholds"]').each(function() {
				var name = $(this).attr('name').match(/\[([^\]]+)\]/);
				if (name) {
					formData.thresholds[name[1]] = $(this).val();
				}
			});

			// Active checkers
			$form.find('[name^="active_checkers"]').each(function() {
				var name = $(this).attr('name').match(/\[([^\]]+)\]/);
				if (name) {
					formData.active_checkers[name[1]] = $(this).is(':checked') ? 1 : 0;
				}
			});

			// Schedule settings (premium)
			$form.find('[name^="schedule"]').each(function() {
				var name = $(this).attr('name').match(/\[([^\]]+)\]/);
				if (name) {
					var key = name[1];
					if ($(this).is(':checkbox')) {
						formData.schedule[key] = $(this).is(':checked') ? 1 : 0;
					} else {
						formData.schedule[key] = $(this).val();
					}
				}
			});

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: formData,
				success: function(response) {
					$btn.prop('disabled', false).text('Save Settings');
					if (response.success) {
						$status.text(wtsaAdmin.strings.saved);
					} else {
						$status.css('color', '#dc3232').text(response.data.message || wtsaAdmin.strings.error);
					}
				},
				error: function() {
					$btn.prop('disabled', false).text('Save Settings');
					$status.css('color', '#dc3232').text(wtsaAdmin.strings.error);
				}
			});
		},

		/**
		 * Toggle URL group (expand/collapse issues).
		 */
		toggleUrlGroup: function(e) {
			// Don't toggle if clicking on a link
			if ($(e.target).is('a') || $(e.target).closest('a').length) {
				return;
			}

			var $header = $(e.currentTarget);
			var $group = $header.closest('.tsa-url-group');
			var $issues = $group.find('.tsa-url-issues');

			$group.toggleClass('expanded');
			$issues.slideToggle(200);
		},

		/**
		 * Mark issue as fixed.
		 */
		markFixed: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var issueId = $btn.data('issue-id');
			var $row = $btn.closest('tr');

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_mark_fixed',
					nonce: wtsaAdmin.nonce,
					issue_id: issueId
				},
				success: function(response) {
					if (response.success) {
						self.removeIssueRow($row);
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || wtsaAdmin.strings.error);
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error);
				}
			});
		},

		/**
		 * Mark issue as ignored.
		 */
		markIgnored: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var issueId = $btn.data('issue-id');
			var $row = $btn.closest('tr');

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_mark_ignored',
					nonce: wtsaAdmin.nonce,
					issue_id: issueId
				},
				success: function(response) {
					if (response.success) {
						self.removeIssueRow($row);
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || wtsaAdmin.strings.error);
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error);
				}
			});
		},

		/**
		 * Apply auto-fix for an issue.
		 */
		applyFix: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var issueId = $btn.data('issue-id');
			var issueType = $btn.data('issue-type');
			var $row = $btn.closest('tr');

			if (!issueType) {
				alert('No fix available for this issue type.');
				return;
			}

			// Confirm before applying
			if (!confirm('Apply auto-fix for this issue? A backup will be created automatically.')) {
				return;
			}

			$btn.prop('disabled', true).text('Fixing...');

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_apply_fix_for_issue',
					nonce: wtsaAdmin.nonce,
					issue_id: issueId,
					issue_type: issueType
				},
				success: function(response) {
					if (response.success) {
						// Mark the row as fixed
						self.removeIssueRow($row);

						// Show success message
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false).text('Auto-Fix');
						var message = response.data;
						if (typeof response.data === 'object' && response.data.message) {
							message = response.data.message;
						}
						alert(message || 'Fix failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false).text('Auto-Fix');
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Show a notice message.
		 */
		showNotice: function(message, type) {
			var $notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
			$('.wrap h1').first().after($notice);

			// Auto-dismiss after 5 seconds
			setTimeout(function() {
				$notice.fadeOut(function() {
					$(this).remove();
				});
			}, 5000);
		},

		/**
		 * Toggle issue type group in "By Issue Type" view.
		 */
		toggleTypeGroup: function(e) {
			e.preventDefault();

			var $header = $(e.currentTarget);
			var $group = $header.closest('.tsa-type-group');
			var $details = $group.find('.tsa-type-details');

			$group.toggleClass('expanded');
			$details.slideToggle(200);
		},

		/**
		 * Bulk auto-fix all issues of a type.
		 */
		bulkFix: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $group = $btn.closest('.tsa-type-group');
			var issueType = $btn.data('issue-type');
			var issueIds = $group.data('issue-ids');

			if (!issueType || !issueIds || !issueIds.length) {
				alert('No issues to fix.');
				return;
			}

			if (!confirm('Apply auto-fix for all ' + issueIds.length + ' occurrences of this issue? A backup will be created automatically.')) {
				return;
			}

			$btn.prop('disabled', true).text('Fixing...');

			// First apply the fix (which is site-wide)
			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_apply_fix_for_issue',
					nonce: wtsaAdmin.nonce,
					issue_id: issueIds[0],
					issue_type: issueType
				},
				success: function(response) {
					if (response.success) {
						// Now mark all issues as fixed
						self.bulkMarkIssues(issueIds, 'wtsa_bulk_fix', $group, response.data.message);
					} else {
						$btn.prop('disabled', false).text('Auto-Fix All');
						var message = typeof response.data === 'object' ? response.data.message : response.data;
						alert(message || 'Fix failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false).text('Auto-Fix All');
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Bulk mark all issues of a type as fixed.
		 */
		bulkMarkFixed: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $group = $btn.closest('.tsa-type-group');
			var issueIds = $group.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				alert('No issues to mark.');
				return;
			}

			if (!confirm('Mark all ' + issueIds.length + ' occurrences as fixed?')) {
				return;
			}

			$btn.prop('disabled', true);
			self.bulkMarkIssues(issueIds, 'wtsa_bulk_fix', $group);
		},

		/**
		 * Bulk ignore all issues of a type.
		 */
		bulkIgnore: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $group = $btn.closest('.tsa-type-group');
			var issueIds = $group.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				alert('No issues to ignore.');
				return;
			}

			if (!confirm('Ignore all ' + issueIds.length + ' occurrences of this issue?')) {
				return;
			}

			$btn.prop('disabled', true);
			self.bulkMarkIssues(issueIds, 'wtsa_bulk_ignore', $group);
		},

		/**
		 * Bulk restore all ignored issues of a type.
		 */
		bulkRestore: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $group = $btn.closest('.tsa-type-group');
			var issueIds = $group.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				alert('No issues to restore.');
				return;
			}

			if (!confirm('Restore all ' + issueIds.length + ' occurrences of this issue?')) {
				return;
			}

			$btn.prop('disabled', true);
			self.bulkMarkIssues(issueIds, 'wtsa_bulk_unignore', $group);
		},

		/**
		 * Bulk reopen all fixed issues of a type.
		 */
		bulkReopen: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $group = $btn.closest('.tsa-type-group');
			var issueIds = $group.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				alert('No issues to reopen.');
				return;
			}

			if (!confirm('Reopen all ' + issueIds.length + ' occurrences of this issue?')) {
				return;
			}

			$btn.prop('disabled', true);
			self.bulkMarkIssues(issueIds, 'wtsa_bulk_unfixed', $group);
		},

		/**
		 * Helper: Mark multiple issues via AJAX.
		 */
		bulkMarkIssues: function(issueIds, action, $group, successMessage) {
			var self = this;

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: action,
					nonce: wtsaAdmin.nonce,
					issue_ids: issueIds
				},
				success: function(response) {
					if (response.success) {
						// Remove the entire group
						$group.fadeOut(200, function() {
							$(this).remove();

							// Check if there are any groups left
							if ($('.tsa-type-group').length === 0) {
								$('.tsa-issues-by-type').html(
									'<div class="tsa-notice tsa-notice-success" style="margin: 20px;"><p>' +
									(wtsaAdmin.strings.noIssues || 'No issues found.') +
									'</p></div>'
								);
							}
						});

						// Show success message
						var message = successMessage || (response.data && response.data.message);
						if (message) {
							self.showNotice(message, 'success');
						}
					} else {
						$group.find('button').prop('disabled', false);
						var message = typeof response.data === 'object' ? response.data.message : response.data;
						alert(message || 'Action failed.');
					}
				},
				error: function() {
					$group.find('button').prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Mark site-wide issue as fixed (all occurrences).
		 */
		markFixedSitewide: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $row = $btn.closest('tr');
			var issueIds = $row.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				// Single issue fallback
				var singleId = $row.data('issue-id');
				if (singleId) {
					issueIds = [singleId];
				} else {
					alert('No issues to mark.');
					return;
				}
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_bulk_fix',
					nonce: wtsaAdmin.nonce,
					issue_ids: issueIds
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();
							self.checkSitewideEmpty();
						});
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Action failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Mark site-wide issue as ignored (all occurrences).
		 */
		markIgnoredSitewide: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $row = $btn.closest('tr');
			var issueIds = $row.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				var singleId = $row.data('issue-id');
				if (singleId) {
					issueIds = [singleId];
				} else {
					alert('No issues to ignore.');
					return;
				}
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_bulk_ignore',
					nonce: wtsaAdmin.nonce,
					issue_ids: issueIds
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();
							self.checkSitewideEmpty();
						});
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Action failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Check if site-wide section is empty.
		 */
		checkSitewideEmpty: function() {
			var $section = $('.tsa-section-sitewide');
			if ($section.length && $section.find('tr').length === 0) {
				$section.fadeOut(200, function() {
					$(this).remove();
				});
			}
		},

		/**
		 * Restore site-wide ignored issue.
		 */
		restoreSitewide: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $row = $btn.closest('tr');
			var issueIds = $row.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				var singleId = $row.data('issue-id');
				if (singleId) {
					issueIds = [singleId];
				} else {
					alert('No issues to restore.');
					return;
				}
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_bulk_unignore',
					nonce: wtsaAdmin.nonce,
					issue_ids: issueIds
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();
							self.checkSitewideEmpty();
						});
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Action failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Restore single ignored issue.
		 */
		restoreIssue: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $row = $btn.closest('tr');
			var issueId = $btn.data('issue-id');

			if (!issueId) {
				alert('Invalid issue.');
				return;
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_mark_unignored',
					nonce: wtsaAdmin.nonce,
					issue_id: issueId
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();
						});
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Action failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Reopen site-wide fixed issue.
		 */
		reopenSitewide: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $row = $btn.closest('tr');
			var issueIds = $row.data('issue-ids');

			if (!issueIds || !issueIds.length) {
				var singleId = $row.data('issue-id');
				if (singleId) {
					issueIds = [singleId];
				} else {
					alert('No issues to reopen.');
					return;
				}
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_bulk_unfixed',
					nonce: wtsaAdmin.nonce,
					issue_ids: issueIds
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();
							self.checkSitewideEmpty();
						});
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Action failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Reopen single fixed issue.
		 */
		reopenIssue: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var $row = $btn.closest('tr');
			var issueId = $btn.data('issue-id');

			if (!issueId) {
				alert('Invalid issue.');
				return;
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_mark_unfixed',
					nonce: wtsaAdmin.nonce,
					issue_id: issueId
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();
						});
						if (response.data && response.data.message) {
							self.showNotice(response.data.message, 'success');
						}
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Action failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Create quick backup.
		 */
		createQuickBackup: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var originalText = $btn.text();

			$btn.prop('disabled', true).text('Creating backup...');

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_create_quick_backup',
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						self.showNotice(response.data.message, 'success');
						// Hide the warning after successful backup
						$('#wtsa-backup-warning').slideUp(200);
					} else {
						$btn.prop('disabled', false).text(originalText);
						alert(response.data.message || 'Backup failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false).text(originalText);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Dismiss backup warning.
		 */
		dismissBackupWarning: function(e) {
			e.preventDefault();

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_dismiss_backup_warning',
					nonce: wtsaAdmin.nonce
				},
				success: function() {
					$('#wtsa-backup-warning').slideUp(200);
				}
			});
		},

		/**
		 * Remove issue row and update URL group.
		 */
		removeIssueRow: function($row) {
			var $group = $row.closest('.tsa-url-group');
			var severity = $row.hasClass('tsa-issue-critical') ? 'critical' :
			               $row.hasClass('tsa-issue-warning') ? 'warning' : 'notice';

			$row.fadeOut(200, function() {
				$(this).remove();

				// Check if this was in a grouped view
				if ($group.length) {
					var $table = $group.find('.tsa-issues-table');
					var remainingRows = $table.find('tr').length;

					if (remainingRows === 0) {
						// Remove the entire URL group
						$group.fadeOut(200, function() {
							$(this).remove();

							// Check if there are any groups left
							if ($('.tsa-url-group').length === 0) {
								$('.tsa-issues-grouped').html(
									'<div class="tsa-notice tsa-notice-success" style="margin: 20px;"><p>' +
									(wtsaAdmin.strings.noIssues || 'No issues found.') +
									'</p></div>'
								);
							}
						});
					} else {
						// Update the count badge
						var $badge = $group.find('.tsa-count-badge-' + severity);
						if ($badge.length) {
							var count = parseInt($badge.text(), 10) - 1;
							if (count <= 0) {
								$badge.remove();
							} else {
								$badge.text(count);
							}
						}
					}
				}
			});
		},

		/**
		 * Activate license.
		 */
		activateLicense: function(e) {
			e.preventDefault();

			var $btn = $('#wtsa-activate-license');
			var $status = $('#wtsa-license-status');
			var licenseKey = $('#wtsa-license-key').val();

			if (!licenseKey) {
				$status.css('color', '#dc3232').text('Please enter a license key.');
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.activating);
			$status.text('');

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_activate_license',
					nonce: wtsaAdmin.nonce,
					license_key: licenseKey
				},
				success: function(response) {
					if (response.success) {
						location.reload();
					} else {
						$btn.prop('disabled', false).text('Activate License');
						$status.css('color', '#dc3232').text(response.data.message || wtsaAdmin.strings.error);
					}
				},
				error: function() {
					$btn.prop('disabled', false).text('Activate License');
					$status.css('color', '#dc3232').text(wtsaAdmin.strings.error);
				}
			});
		},

		/**
		 * Deactivate license.
		 */
		deactivateLicense: function(e) {
			e.preventDefault();

			if (!confirm(wtsaAdmin.strings.confirm)) {
				return;
			}

			var $btn = $('#wtsa-deactivate-license');
			var $status = $('#wtsa-license-status');

			$btn.prop('disabled', true).text(wtsaAdmin.strings.deactivating);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_deactivate_license',
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						location.reload();
					} else {
						$btn.prop('disabled', false).text('Deactivate License');
						$status.css('color', '#dc3232').text(response.data.message || wtsaAdmin.strings.error);
					}
				},
				error: function() {
					$btn.prop('disabled', false).text('Deactivate License');
					$status.css('color', '#dc3232').text(wtsaAdmin.strings.error);
				}
			});
		},

		/**
		 * Clear debug log.
		 */
		clearLog: function(e) {
			e.preventDefault();

			if (!confirm(wtsaAdmin.strings.confirm || 'Are you sure?')) {
				return;
			}

			var $btn = $(e.currentTarget);
			var originalText = $btn.text();

			$btn.prop('disabled', true).text('...');

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_clear_log',
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						// Reload page to show empty log
						location.reload();
					} else {
						$btn.prop('disabled', false).text(originalText);
						alert(response.data.message || wtsaAdmin.strings.error);
					}
				},
				error: function() {
					$btn.prop('disabled', false).text(originalText);
					alert(wtsaAdmin.strings.error);
				}
			});
		},

		/**
		 * Apply a single recommendation to a settings field.
		 */
		applyRecommendation: function(e) {
			e.preventDefault();

			var $btn = $(e.currentTarget);
			var fieldName = $btn.data('field');
			var value = $btn.data('value');

			// Find the input field using filter to avoid selector escaping issues
			var $input = $('input').filter(function() {
				return $(this).attr('name') === fieldName;
			});

			if ($input.length) {
				$input.val(value);
				// Visual feedback
				$btn.replaceWith('<span class="tsa-status-good">✓</span>');
			}
		},

		/**
		 * Apply all recommendations at once.
		 */
		applyAllRecommendations: function(e) {
			e.preventDefault();

			var $btn = $(e.currentTarget);
			var batchSize = $btn.data('batch');
			var timeout = $btn.data('timeout');

			// Apply batch size using filter
			$('input').filter(function() {
				return $(this).attr('name') === 'settings[batch_size]';
			}).val(batchSize);

			// Apply timeout
			$('input').filter(function() {
				return $(this).attr('name') === 'settings[request_timeout]';
			}).val(timeout);

			// Update all individual Apply buttons
			$('.tsa-apply-recommendation').each(function() {
				$(this).replaceWith('<span class="tsa-status-good">✓</span>');
			});

			// Update the "Apply All" button
			$btn.replaceWith('<span class="tsa-status-good">✓ Applied</span>');
		},

		// =========================================================================
		// FULL BACKUP SYSTEM
		// =========================================================================

		/**
		 * Create full backup.
		 */
		createBackup: function(e) {
			e.preventDefault();

			var self = this;
			var backupType = $('input[name="backup_type"]:checked').val();

			if (!backupType) {
				alert('Please select a backup type.');
				return;
			}

			var $btn = $('#wtsa-start-backup');
			var $progress = $('#wtsa-backup-progress');

			$btn.prop('disabled', true);
			$progress.show();
			this.updateBackupProgress(0, wtsaAdmin.strings.backupStarting || 'Starting backup...');

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_create_backup',
					nonce: wtsaAdmin.nonce,
					backup_type: backupType
				},
				success: function(response) {
					if (response.success) {
						self.backupId = response.data.backup_id;
						self.processBackupChunk();
					} else {
						self.backupError(response.data.message || 'Backup failed.');
					}
				},
				error: function() {
					self.backupError(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Process backup chunk.
		 */
		processBackupChunk: function() {
			var self = this;

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_process_backup_chunk',
					nonce: wtsaAdmin.nonce,
					backup_id: this.backupId
				},
				success: function(response) {
					if (response.success) {
						var data = response.data;
						var percent = Math.round((data.chunks_completed / data.chunks_total) * 100);

						self.updateBackupProgress(percent, wtsaAdmin.strings.backupProcessing || 'Processing backup...');

						if (data.completed) {
							self.backupComplete(data.large_files || 0);
						} else {
							// Process next chunk
							setTimeout(function() {
								self.processBackupChunk();
							}, 100);
						}
					} else {
						self.backupError(response.data.message || 'Backup failed.');
					}
				},
				error: function() {
					self.backupError(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Update backup progress UI.
		 */
		updateBackupProgress: function(percent, status) {
			$('#wtsa-backup-progress .tsa-progress-bar-fill').css('width', percent + '%');
			$('#wtsa-backup-progress .tsa-progress-percentage').text(percent + '%');
			$('#wtsa-backup-progress .tsa-progress-status').text(status);
		},

		/**
		 * Handle backup completion.
		 *
		 * @param {number} largeFilesCount Number of large files that were stored without compression.
		 */
		backupComplete: function(largeFilesCount) {
			this.updateBackupProgress(100, wtsaAdmin.strings.backupComplete || 'Backup completed!');

			// Show success message
			this.showNotice(wtsaAdmin.strings.backupComplete || 'Backup completed!', 'success');

			// Reload page to show new backup
			setTimeout(function() {
				location.reload();
			}, 1500);
		},

		/**
		 * Handle backup error.
		 */
		backupError: function(message) {
			$('#wtsa-start-backup').prop('disabled', false);
			$('#wtsa-backup-progress').hide();
			alert(message);
		},

		/**
		 * Start restore.
		 */
		startRestore: function(e) {
			e.preventDefault();

			var self = this;
			var $btn = $(e.currentTarget);
			var backupId = $btn.data('id');

			if (!confirm(wtsaAdmin.strings.confirmRestore || 'Are you sure you want to restore this backup? This will overwrite current data.')) {
				return;
			}

			$btn.prop('disabled', true);
			$('#wtsa-restore-modal').show();
			this.updateRestoreProgress(0, wtsaAdmin.strings.restoreStarting || 'Starting restore...');

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_start_restore',
					nonce: wtsaAdmin.nonce,
					backup_id: backupId
				},
				success: function(response) {
					if (response.success) {
						self.restoreId = backupId;
						self.processRestoreChunk();
					} else {
						self.restoreError(response.data.message || 'Restore failed.');
					}
				},
				error: function() {
					self.restoreError(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Process restore chunk.
		 */
		processRestoreChunk: function() {
			var self = this;

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_process_restore_chunk',
					nonce: wtsaAdmin.nonce,
					backup_id: this.restoreId
				},
				success: function(response) {
					if (response.success) {
						var data = response.data;
						var percent = Math.round((data.chunks_completed / data.chunks_total) * 100);

						self.updateRestoreProgress(percent, wtsaAdmin.strings.restoreProcessing || 'Restoring...');

						if (data.completed) {
							self.restoreComplete();
						} else {
							// Process next chunk
							setTimeout(function() {
								self.processRestoreChunk();
							}, 100);
						}
					} else {
						self.restoreError(response.data.message || 'Restore failed.');
					}
				},
				error: function() {
					self.restoreError(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		},

		/**
		 * Update restore progress UI.
		 */
		updateRestoreProgress: function(percent, status) {
			$('#wtsa-restore-modal .tsa-progress-bar-fill').css('width', percent + '%');
			$('#wtsa-restore-modal .tsa-progress-percentage').text(percent + '%');
			$('#wtsa-restore-modal .tsa-progress-status').text(status);
		},

		/**
		 * Handle restore completion.
		 */
		restoreComplete: function() {
			this.updateRestoreProgress(100, wtsaAdmin.strings.restoreComplete || 'Restore completed!');
			this.showNotice(wtsaAdmin.strings.restoreComplete || 'Restore completed!', 'success');

			// Reload page after restore
			setTimeout(function() {
				location.reload();
			}, 1500);
		},

		/**
		 * Handle restore error.
		 */
		restoreError: function(message) {
			$('#wtsa-restore-modal').hide();
			$('.tsa-restore-backup').prop('disabled', false);
			alert(message);
		},

		/**
		 * Delete backup.
		 */
		deleteBackup: function(e) {
			e.preventDefault();

			var $btn = $(e.currentTarget);
			var backupId = $btn.data('id');
			var $row = $btn.closest('tr');

			if (!confirm(wtsaAdmin.strings.confirmDelete || 'Are you sure you want to delete this backup?')) {
				return;
			}

			$btn.prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_delete_backup',
					nonce: wtsaAdmin.nonce,
					backup_id: backupId
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(200, function() {
							$(this).remove();

							// Check if table is empty
							if ($('#wtsa-backups-table tbody tr').length === 0) {
								location.reload();
							}
						});
					} else {
						$btn.prop('disabled', false);
						alert(response.data.message || 'Delete failed.');
					}
				},
				error: function() {
					$btn.prop('disabled', false);
					alert(wtsaAdmin.strings.error || 'An error occurred.');
				}
			});
		}
	};

	$(document).ready(function() {
		TSA.init();
	});

	/* ========================================================================== */
	/* VIEW-SPECIFIC HANDLERS (moved from inline scripts for WP.org compliance)  */
	/* ========================================================================== */

	/* ========== OPTIMIZE-UNIFIED PAGE ========== */
	$(document).ready(function() {
		// Skip if not on optimize page.
		if (!$('.tsa-optimize-unified').length) {
			return;
		}

		function showNotification(message, type) {
			$('.tsa-notification').remove();
			var $notif = $('<div class="tsa-notification tsa-' + type + '">' + message + '</div>');
			$('body').append($notif);
			setTimeout(function() {
				$notif.fadeOut(function() { $(this).remove(); });
			}, 3000);
		}

		// Activate optimization.
		$('.tsa-activate').on('click', function() {
			var $btn = $(this);
			var $item = $btn.closest('.tsa-item');
			var slug = $btn.data('slug');

			$item.addClass('tsa-loading');

			$.post(wtsaAdmin.ajaxUrl, {
				action: 'wtsa_unified_activate',
				slug: slug,
				nonce: wtsaAdmin.nonce
			})
			.done(function(response) {
				if (response.success) {
					location.reload();
				} else {
					showNotification(response.data.message || wtsaAdmin.strings.error, 'error');
					$item.removeClass('tsa-loading');
				}
			})
			.fail(function() {
				showNotification(wtsaAdmin.strings.requestFailed, 'error');
				$item.removeClass('tsa-loading');
			});
		});

		// Deactivate optimization.
		$('.tsa-deactivate').on('click', function() {
			var $btn = $(this);
			var $item = $btn.closest('.tsa-item');
			var slug = $btn.data('slug');

			$item.addClass('tsa-loading');

			$.post(wtsaAdmin.ajaxUrl, {
				action: 'wtsa_unified_deactivate',
				slug: slug,
				nonce: wtsaAdmin.nonce
			})
			.done(function(response) {
				if (response.success) {
					location.reload();
				} else {
					showNotification(response.data.message || wtsaAdmin.strings.error, 'error');
					$item.removeClass('tsa-loading');
				}
			})
			.fail(function() {
				showNotification(wtsaAdmin.strings.requestFailed, 'error');
				$item.removeClass('tsa-loading');
			});
		});

		// Apply preset.
		$('.tsa-apply-preset').on('click', function() {
			var $btn = $(this);
			var preset = $btn.data('preset');

			if (!confirm(wtsaAdmin.strings.applyPreset)) {
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.applying);

			$.post(wtsaAdmin.ajaxUrl, {
				action: 'wtsa_unified_preset',
				preset: preset,
				nonce: wtsaAdmin.nonce
			})
			.done(function(response) {
				if (response.success) {
					showNotification(response.data.message, 'success');
					setTimeout(function() { location.reload(); }, 1000);
				} else {
					showNotification(response.data.message || wtsaAdmin.strings.error, 'error');
					$btn.prop('disabled', false).text($btn.data('original-text'));
				}
			})
			.fail(function() {
				showNotification(wtsaAdmin.strings.requestFailed, 'error');
				$btn.prop('disabled', false);
			});
		});

		// Reset all optimizations.
		$('.tsa-reset-all').on('click', function() {
			if (!confirm(wtsaAdmin.strings.resetAll)) {
				return;
			}

			var $btn = $(this);
			$btn.prop('disabled', true);

			$.post(wtsaAdmin.ajaxUrl, {
				action: 'wtsa_unified_reset',
				nonce: wtsaAdmin.nonce
			})
			.done(function(response) {
				if (response.success) {
					showNotification(response.data.message, 'success');
					setTimeout(function() { location.reload(); }, 1000);
				} else {
					showNotification(response.data.message || wtsaAdmin.strings.error, 'error');
					$btn.prop('disabled', false);
				}
			})
			.fail(function() {
				showNotification(wtsaAdmin.strings.requestFailed, 'error');
				$btn.prop('disabled', false);
			});
		});

		// Store original button text.
		$('.tsa-apply-preset').each(function() {
			$(this).data('original-text', $(this).text());
		});
	});

	/* ========== FIXES PAGE ========== */
	$(document).ready(function() {
		// Skip if not on fixes page.
		if (!$('.tsa-fixes-page').length && !$('.tsa-deactivate-opt').length) {
			return;
		}

		var isPremium = typeof wtsaAdmin !== 'undefined' && wtsaAdmin.isPremium;

		// Deactivate single optimization.
		$('.tsa-deactivate-opt').on('click', function() {
			var $btn = $(this);
			var slug = $btn.data('slug');
			var description = $btn.data('description');

			if (!confirm(wtsaAdmin.strings.deactivateOpt + '\n\n' + description)) {
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.deactivating);

			var ajaxAction = isPremium ? 'wtsa_unified_deactivate' : 'wtsa_cleanup_optimizations';
			var ajaxData = {
				action: ajaxAction,
				slug: slug,
				mode: 'single',
				nonce: wtsaAdmin.nonce
			};

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: ajaxData,
				success: function(response) {
					if (response.success) {
						location.reload();
					} else {
						alert(wtsaAdmin.strings.error + ' ' + (response.data.message || response.data));
						$btn.prop('disabled', false).text(wtsaAdmin.strings.deactivate);
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.requestFailed);
					$btn.prop('disabled', false).text(wtsaAdmin.strings.deactivate);
				}
			});
		});

		// Deactivate ALL optimizations.
		$('.tsa-revert-all').on('click', function() {
			var $btn = $(this);
			var revertableSlugs = [];
			var revertableDescriptions = [];

			$('.tsa-deactivate-opt').each(function() {
				revertableSlugs.push($(this).data('slug'));
				revertableDescriptions.push($(this).data('description'));
			});

			if (revertableSlugs.length === 0) {
				alert(wtsaAdmin.strings.noOptimizations);
				return;
			}

			var confirmMsg = wtsaAdmin.strings.deactivateAllConfirm + '\n\n';
			confirmMsg += revertableDescriptions.join('\n');
			confirmMsg += '\n\n' + wtsaAdmin.strings.areYouSure;

			if (!confirm(confirmMsg)) {
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.deactivatingAll);
			$('.tsa-deactivate-opt').prop('disabled', true);

			var ajaxAction = isPremium ? 'wtsa_unified_reset' : 'wtsa_cleanup_optimizations';
			var ajaxData = {
				action: ajaxAction,
				mode: 'all',
				nonce: wtsaAdmin.nonce
			};

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: ajaxData,
				success: function(response) {
					if (response.success) {
						alert(response.data.message);
						location.reload();
					} else {
						alert(wtsaAdmin.strings.error + ' ' + (response.data.message || response.data));
						$btn.prop('disabled', false).text(wtsaAdmin.strings.deactivateAll);
						$('.tsa-deactivate-opt').prop('disabled', false);
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.requestFailed);
					$btn.prop('disabled', false).text(wtsaAdmin.strings.deactivateAll);
					$('.tsa-deactivate-opt').prop('disabled', false);
				}
			});
		});

		// Legacy: Revert fix from backup.
		$('.tsa-revert-fix').on('click', function() {
			var $btn = $(this);
			var id = $btn.data('id');
			var description = $btn.data('description');

			if (!confirm(wtsaAdmin.strings.undoFix + '\n\n' + description)) {
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.reverting);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_revert_fix',
					backup_id: id,
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						alert(response.data.message);
						location.reload();
					} else {
						alert(wtsaAdmin.strings.error + ' ' + response.data);
						$btn.prop('disabled', false).text(wtsaAdmin.strings.undo);
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.requestFailed);
					$btn.prop('disabled', false).text(wtsaAdmin.strings.undo);
				}
			});
		});
	});

	/* ========== ISSUES PAGE ========== */
	$(document).ready(function() {
		// Toggle passed checks section.
		$('.tsa-passed-toggle').on('click', function() {
			var $section = $(this).closest('.tsa-section-passed');
			$section.toggleClass('open');
			$section.find('.tsa-passed-checks').slideToggle(200);
		});

		// Toggle fixes list visibility.
		$('.tsa-toggle-fixes-list').on('click', function(e) {
			e.preventDefault();
			var $section = $(this).closest('.tsa-active-fixes-section');
			$section.toggleClass('open');
			$section.find('.tsa-active-fixes-list').slideToggle(200);
		});

		// Undo single fix.
		$('.tsa-undo-fix').on('click', function(e) {
			e.preventDefault();
			var $btn = $(this);
			var $row = $btn.closest('tr');
			var backupId = $btn.data('backup-id');

			if (!confirm(wtsaAdmin.strings.undoFix)) {
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.undoing);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_revert_fix',
					backup_id: backupId,
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						$row.fadeOut(300, function() {
							$(this).remove();
							if ($('.tsa-active-fixes-list tbody tr').length === 0) {
								$('.tsa-active-fixes-section').fadeOut(300);
							}
							var remaining = $('.tsa-active-fixes-list tbody tr').length;
							if (remaining === 1) {
								$('.tsa-undo-all-fixes').hide();
							}
						});
						alert(response.data.message || wtsaAdmin.strings.fixReverted);
					} else {
						alert(response.data || wtsaAdmin.strings.failedRevert);
						$btn.prop('disabled', false).html('<span class="dashicons dashicons-undo"></span> ' + wtsaAdmin.strings.undo);
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.requestFailedRetry);
					$btn.prop('disabled', false).html('<span class="dashicons dashicons-undo"></span> ' + wtsaAdmin.strings.undo);
				}
			});
		});

		// Undo ALL fixes.
		$('.tsa-undo-all-fixes').on('click', function(e) {
			e.preventDefault();
			var $btn = $(this);
			var backupIds = [];

			$('.tsa-undo-fix').each(function() {
				backupIds.push($(this).data('backup-id'));
			});

			if (backupIds.length === 0) {
				return;
			}

			var confirmMsg = wtsaAdmin.strings.undoAllFixes + '\n\n';
			$('.tsa-active-fixes-list tbody tr').each(function() {
				confirmMsg += '• ' + $(this).find('strong').text() + '\n';
			});
			confirmMsg += '\n' + wtsaAdmin.strings.areYouSure;

			if (!confirm(confirmMsg)) {
				return;
			}

			$btn.prop('disabled', true).text(wtsaAdmin.strings.undoingAll);
			$('.tsa-undo-fix').prop('disabled', true);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_revert_all_fixes',
					backup_ids: backupIds,
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						$('.tsa-active-fixes-section').fadeOut(300);
						alert(response.data.message || wtsaAdmin.strings.allFixesReverted);
						location.reload();
					} else {
						alert(response.data || wtsaAdmin.strings.failedRevertFixes);
						$btn.prop('disabled', false).html('<span class="dashicons dashicons-undo"></span> ' + wtsaAdmin.strings.undoAll);
						$('.tsa-undo-fix').prop('disabled', false);
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.requestFailedRetry);
					$btn.prop('disabled', false).html('<span class="dashicons dashicons-undo"></span> ' + wtsaAdmin.strings.undoAll);
					$('.tsa-undo-fix').prop('disabled', false);
				}
			});
		});
	});

	/* ========== MODULES PAGE ========== */
	$(document).ready(function() {
		$('.tsa-toggle-module').on('click', function() {
			var $btn = $(this);
			var module = $btn.data('module');
			var action = $btn.data('action');

			$btn.prop('disabled', true).text(wtsaAdmin.strings.processing);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wtsa_toggle_module',
					module: module,
					enable: action === 'enable' ? 1 : 0,
					nonce: wtsaAdmin.nonce
				},
				success: function(response) {
					if (response.success) {
						location.reload();
					} else {
						alert(response.data || wtsaAdmin.strings.errorOccurred);
						$btn.prop('disabled', false).text(action === 'enable' ? wtsaAdmin.strings.enable : wtsaAdmin.strings.disable);
					}
				},
				error: function() {
					alert(wtsaAdmin.strings.requestFailed);
					$btn.prop('disabled', false).text(action === 'enable' ? wtsaAdmin.strings.enable : wtsaAdmin.strings.disable);
				}
			});
		});
	});

	/* ========== MODULE-REDIRECTS PAGE ========== */
	$(document).ready(function() {
		// Skip if not on redirects page.
		if (!$('#wtsa-add-redirect').length) {
			return;
		}

		// Add redirect button.
		$('#wtsa-add-redirect').on('click', function() {
			$('#wtsa-modal-title').text(wtsaAdmin.strings.addRedirect);
			$('#wtsa-redirect-form')[0].reset();
			$('#redirect-id').val('');
			$('#redirect-active').prop('checked', true);
			$('#wtsa-redirect-modal').show();
		});

		// Edit redirect.
		$(document).on('click', '.tsa-edit-redirect', function(e) {
			e.preventDefault();
			var $row = $(this).closest('tr');

			$('#wtsa-modal-title').text(wtsaAdmin.strings.editRedirect);
			$('#redirect-id').val($row.data('id'));
			$('#redirect-source').val($row.data('source'));
			$('#redirect-target').val($row.data('target'));
			$('#redirect-type').val($row.data('type'));
			$('#redirect-match').val($row.data('match'));
			$('#redirect-active').prop('checked', $row.data('active') == 1);
			$('#redirect-notes').val($row.data('notes') || '');
			$('#wtsa-redirect-modal').show();
		});

		// Save redirect.
		$('#wtsa-modal-save').on('click', function() {
			var $btn = $(this);
			var data = {
				action: 'wtsa_redirect_save',
				nonce: wtsaAdmin.nonce,
				id: $('#redirect-id').val(),
				source_url: $('#redirect-source').val(),
				target_url: $('#redirect-target').val(),
				redirect_type: $('#redirect-type').val(),
				match_type: $('#redirect-match').val(),
				is_active: $('#redirect-active').is(':checked') ? 1 : 0,
				notes: $('#redirect-notes').val()
			};

			$btn.prop('disabled', true).text(wtsaAdmin.strings.saving);

			$.post(wtsaAdmin.ajaxUrl, data, function(response) {
				if (response.success) {
					location.reload();
				} else {
					alert(response.data || wtsaAdmin.strings.errorSavingRedirect);
					$btn.prop('disabled', false).text(wtsaAdmin.strings.saveRedirect);
				}
			});
		});

		// Delete redirect.
		$(document).on('click', '.tsa-delete-redirect', function(e) {
			e.preventDefault();
			if (!confirm(wtsaAdmin.strings.deleteRedirect)) return;

			var id = $(this).data('id');
			$.post(wtsaAdmin.ajaxUrl, { action: 'wtsa_redirect_delete', id: id, nonce: wtsaAdmin.nonce }, function(response) {
				if (response.success) {
					location.reload();
				} else {
					alert(response.data || wtsaAdmin.strings.errorDeletingRedirect);
				}
			});
		});

		// Bulk actions.
		$('#wtsa-bulk-apply').on('click', function() {
			var action = $('#bulk-action-selector').val();
			var ids = [];
			$('input[name="redirect_ids[]"]:checked').each(function() {
				ids.push($(this).val());
			});

			if (!action || ids.length === 0) {
				alert(wtsaAdmin.strings.selectActionItems);
				return;
			}

			if (action === 'delete' && !confirm(wtsaAdmin.strings.deleteSelected)) {
				return;
			}

			$.post(wtsaAdmin.ajaxUrl, { action: 'wtsa_redirect_bulk', bulk_action: action, ids: ids, nonce: wtsaAdmin.nonce }, function(response) {
				if (response.success) {
					location.reload();
				} else {
					alert(response.data || wtsaAdmin.strings.error);
				}
			});
		});

		// Test redirect.
		$('#wtsa-test-redirect').on('click', function() {
			var url = $('#wtsa-test-url').val();
			if (!url) return;

			var $result = $('#wtsa-test-result');
			$result.text(wtsaAdmin.strings.testing);

			$.post(wtsaAdmin.ajaxUrl, { action: 'wtsa_redirect_test', url: url, nonce: wtsaAdmin.nonce }, function(response) {
				if (response.success && response.data.matched) {
					$result.html('<span style="color: green;">→ ' + response.data.type + ' to ' + response.data.redirect_to + '</span>');
				} else {
					$result.html('<span style="color: #666;">' + wtsaAdmin.strings.noRedirectFound + '</span>');
				}
			});
		});

		// Import modal.
		$('#wtsa-import-redirects').on('click', function() {
			$('#wtsa-import-modal').show();
			$('#wtsa-import-result').html('');
		});

		$('#wtsa-import-submit').on('click', function() {
			var $btn = $(this);
			var formData = new FormData($('#wtsa-import-form')[0]);
			formData.append('action', 'wtsa_redirect_import');
			formData.append('nonce', wtsaAdmin.nonce);

			$btn.prop('disabled', true).text(wtsaAdmin.strings.importing);

			$.ajax({
				url: wtsaAdmin.ajaxUrl,
				type: 'POST',
				data: formData,
				processData: false,
				contentType: false,
				success: function(response) {
					if (response.success) {
						var html = '<p style="color: green;">' + wtsaAdmin.strings.imported + ' ' + response.data.imported + '</p>';
						if (response.data.skipped > 0) {
							html += '<p>' + wtsaAdmin.strings.skipped + ' ' + response.data.skipped + '</p>';
						}
						if (response.data.errors.length > 0) {
							html += '<p style="color: red;">' + wtsaAdmin.strings.errors + ' ' + response.data.errors.join(', ') + '</p>';
						}
						$('#wtsa-import-result').html(html);
						if (response.data.imported > 0) {
							setTimeout(function() { location.reload(); }, 2000);
						}
					} else {
						$('#wtsa-import-result').html('<p style="color: red;">' + (response.data || wtsaAdmin.strings.importFailed) + '</p>');
					}
					$btn.prop('disabled', false).text(wtsaAdmin.strings.import);
				}
			});
		});

		// Modal close.
		$('.tsa-modal-close, #wtsa-modal-cancel, #wtsa-import-cancel').on('click', function() {
			$(this).closest('.tsa-modal').hide();
		});

		// Select all checkbox.
		$('#cb-select-all').on('change', function() {
			$('input[name="redirect_ids[]"]').prop('checked', $(this).is(':checked'));
		});
	});

})(jQuery);
