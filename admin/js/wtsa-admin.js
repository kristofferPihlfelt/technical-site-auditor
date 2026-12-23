/**
 * Technical Site Auditor - admin JavaScript.
 *
 * No alert(), confirm() or location.reload(): feedback is an inline notice,
 * questions are asked in an accessible dialog (TSA.confirm), and lists are
 * updated in place. Every visible string comes from wtsaAdmin.strings.
 *
 * Features register themselves with TSA.feature(); Pro-only features sit in
 * PREMIUM blocks together with their own bindings, so the free build never
 * references a method it does not have.
 *
 * @package WTSA
 */

(function ($) {
	'use strict';

	var cfg = window.wtsaAdmin || { ajaxUrl: '', nonce: '', strings: {}, urls: {} };
	var S = cfg.strings || {};

	// =====================================================================
	// Helpers
	// =====================================================================

	/**
	 * Escape a value for insertion into HTML.
	 *
	 * @param {*} value Value.
	 * @return {string}
	 */
	function esc(value) {
		return $('<div>').text(value === undefined || value === null ? '' : String(value)).html();
	}

	/**
	 * Minimal sprintf: %s, %d and numbered %1$s / %2$d.
	 *
	 * @param {string} format Format.
	 * @return {string}
	 */
	function sprintf(format) {
		var args = Array.prototype.slice.call(arguments, 1);
		var index = 0;

		return String(format || '').replace(/%(?:(\d+)\$)?([sd%])/g, function (match, position, type) {
			if (type === '%') {
				return '%';
			}

			var value = position ? args[parseInt(position, 10) - 1] : args[index++];

			if (type === 'd') {
				value = parseInt(value, 10) || 0;
			}

			return value === undefined ? '' : String(value);
		});
	}

	/**
	 * The message of an AJAX response, whatever its shape.
	 *
	 * @param {*}      response Response.
	 * @param {string} fallback Fallback text.
	 * @return {string}
	 */
	function messageOf(response, fallback) {
		if (response && response.data) {
			if (typeof response.data === 'string') {
				return response.data;
			}

			if (response.data.message) {
				return response.data.message;
			}
		}

		return fallback || S.error;
	}

	/**
	 * POST to admin-ajax with the nonce.
	 *
	 * @param {string} action AJAX action.
	 * @param {Object|string} data Extra data (object, or a serialized form).
	 * @param {Object} opts   Extra $.ajax options.
	 * @return {jqXHR}
	 */
	function post(action, data, opts) {
		var payload = typeof data === 'string'
			? $.param({ action: action, nonce: cfg.nonce }) + (data ? '&' + data : '')
			: $.extend({ action: action, nonce: cfg.nonce }, data || {});

		return $.ajax($.extend({
			url: cfg.ajaxUrl,
			type: 'POST',
			dataType: 'json',
			data: payload
		}, opts || {}));
	}

	/**
	 * Announce a message to screen readers.
	 *
	 * @param {string} message Message.
	 * @param {string} politeness polite|assertive.
	 */
	function speak(message, politeness) {
		if (window.wp && window.wp.a11y && typeof window.wp.a11y.speak === 'function') {
			window.wp.a11y.speak(message, politeness || 'polite');
		}
	}

	/**
	 * Set a progress bar.
	 *
	 * @param {jQuery} $bar    .tsa-progress element.
	 * @param {number} percent 0-100.
	 */
	function setProgress($bar, percent) {
		percent = Math.max(0, Math.min(100, parseInt(percent, 10) || 0));
		$bar.attr('aria-valuenow', percent);
		$bar.find('.tsa-progress__fill').css('width', percent + '%').attr('data-progress', percent);
	}

	/**
	 * A link that reloads the current list.
	 *
	 * @return {Object}
	 */
	function reloadLink() {
		return { text: S.reloadList, href: window.location.href };
	}

	// =====================================================================
	// Notices
	// =====================================================================

	/**
	 * Show a WordPress-style notice at the top of the page.
	 *
	 * @param {string} message Message.
	 * @param {string} type    success|error|warning|info.
	 * @param {Object} extra   { warning, reason, link: {text, href} }.
	 * @return {jQuery}
	 */
	function notice(message, type, extra) {
		extra = extra || {};
		type = type || 'info';

		var $region = $('#wtsa-notices');

		if (!$region.length) {
			$region = $('<div id="wtsa-notices" class="tsa-notices" aria-live="polite"></div>');
			$('.wrap h1').first().after($region);
		}

		var html = '<p>' + esc(message) + '</p>';

		if (extra.reason && extra.reason !== message) {
			html += '<p>' + esc(extra.reason) + '</p>';
		}

		if (extra.warning) {
			html += '<p class="tsa-notice-warning"><strong>' + esc(extra.warning) + '</strong></p>';
		}

		if (extra.link && extra.link.href) {
			html += '<p><a href="' + esc(extra.link.href) + '">' + esc(extra.link.text) + '</a></p>';
		}

		var $notice = $('<div class="notice notice-' + esc(type) + ' inline is-dismissible tsa-notice">' + html +
			'<button type="button" class="notice-dismiss"><span class="screen-reader-text">' + esc(S.dismiss) + '</span></button></div>');

		$region.prepend($notice);
		speak([message, extra.warning || ''].join(' '), type === 'error' ? 'assertive' : 'polite');

		return $notice;
	}

	$(document).on('click', '.tsa-notice .notice-dismiss', function () {
		$(this).closest('.tsa-notice').remove();
	});

	/**
	 * Show a short status inside a row or card.
	 *
	 * @param {jQuery} $scope  Row, card or group.
	 * @param {string} message Message.
	 * @param {string} type    success|error|info.
	 */
	function rowStatus($scope, message, type) {
		var $status = $scope.find('.tsa-row-status').first();

		if (!$status.length) {
			$status = $('<div class="tsa-row-status" role="status"></div>').appendTo($scope);
		}

		$status.attr('data-type', type || 'info').text(message);
	}

	/**
	 * Notice for a fixer result: message plus warning/reason.
	 *
	 * @param {Object}  response AJAX response.
	 * @param {boolean} ok       Success.
	 * @return {jQuery}
	 */
	function fixNotice(response, ok) {
		var data = (response && typeof response.data === 'object') ? response.data : {};

		return notice(messageOf(response, ok ? S.applied : S.error), ok ? (data.warning ? 'warning' : 'success') : 'error', {
			warning: data.warning,
			reason: data.reason
		});
	}

	// =====================================================================
	// Dialogs (focus trap, Esc, role=dialog)
	// =====================================================================

	var Dialog = {
		stack: [],

		/**
		 * Open a dialog element.
		 *
		 * @param {jQuery} $dialog .tsa-modal element.
		 */
		open: function ($dialog) {
			$dialog.data('wtsaReturn', document.activeElement);
			$dialog.prop('hidden', false).addClass('is-open');
			$('body').addClass('tsa-modal-open');
			this.stack.push($dialog);

			var $focus = $dialog.find('[autofocus], input:not([type=hidden]), select, textarea, button').filter(':visible').first();
			($focus.length ? $focus : $dialog.find('.tsa-modal__box')).trigger('focus');
		},

		/**
		 * Close a dialog element.
		 *
		 * @param {jQuery} $dialog Dialog.
		 */
		close: function ($dialog) {
			$dialog.prop('hidden', true).removeClass('is-open');
			this.stack = $.grep(this.stack, function ($d) { return $d[0] !== $dialog[0]; });

			if (!this.stack.length) {
				$('body').removeClass('tsa-modal-open');
			}

			var back = $dialog.data('wtsaReturn');

			if (back && typeof back.focus === 'function') {
				back.focus();
			}
		},

		/**
		 * The top dialog.
		 *
		 * @return {jQuery|null}
		 */
		top: function () {
			return this.stack.length ? this.stack[this.stack.length - 1] : null;
		}
	};

	$(document).on('keydown', function (e) {
		var $dialog = Dialog.top();

		if (!$dialog) {
			return;
		}

		if (e.key === 'Escape' && !$dialog.data('locked')) {
			e.preventDefault();
			$dialog.find('.tsa-js-modal-cancel, .tsa-js-modal-close').first().trigger('click');
			return;
		}

		if (e.key !== 'Tab') {
			return;
		}

		var $focusable = $dialog.find('a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])').filter(':visible');

		if (!$focusable.length) {
			e.preventDefault();
			return;
		}

		var first = $focusable[0];
		var last = $focusable[$focusable.length - 1];

		if (e.shiftKey && document.activeElement === first) {
			e.preventDefault();
			last.focus();
		} else if (!e.shiftKey && document.activeElement === last) {
			e.preventDefault();
			first.focus();
		}
	});

	$(document).on('click', '.tsa-js-modal-close', function (e) {
		e.preventDefault();
		var $dialog = $(this).closest('.tsa-modal');

		if (!$dialog.data('locked')) {
			Dialog.close($dialog);
		}
	});

	/**
	 * Ask the user to confirm something.
	 *
	 * @param {Object} opts { message, items[], confirmLabel, danger }.
	 * @return {jQuery.Promise} Resolved on confirm, rejected on cancel.
	 */
	function confirmDialog(opts) {
		var deferred = $.Deferred();
		var id = 'wtsa-confirm-' + Date.now();
		var list = '';

		if (opts.items && opts.items.length) {
			list = '<ul class="tsa-modal__list">' + $.map(opts.items, function (item) {
				return '<li>' + esc(item) + '</li>';
			}).join('') + '</ul>';
		}

		var $dialog = $(
			'<div class="tsa-modal" role="dialog" aria-modal="true" aria-labelledby="' + id + '-title" aria-describedby="' + id + '-text" hidden>' +
				'<div class="tsa-modal__box" tabindex="-1">' +
					'<h2 id="' + id + '-title" class="tsa-modal__title">' + esc(opts.title || S.areYouSure) + '</h2>' +
					'<p id="' + id + '-text">' + esc(opts.message || '') + '</p>' + list +
					'<p class="tsa-modal__actions">' +
						'<button type="button" class="button tsa-js-modal-cancel">' + esc(S.cancel) + '</button> ' +
						'<button type="button" class="button ' + (opts.danger ? 'button-primary tsa-button-danger' : 'button-primary') + ' tsa-js-modal-ok">' + esc(opts.confirmLabel || S.confirm) + '</button>' +
					'</p>' +
				'</div>' +
			'</div>'
		).appendTo('body');

		$dialog.on('click', '.tsa-js-modal-ok', function () {
			Dialog.close($dialog);
			$dialog.remove();
			deferred.resolve();
		});

		$dialog.on('click', '.tsa-js-modal-cancel', function () {
			Dialog.close($dialog);
			$dialog.remove();
			deferred.reject();
		});

		$dialog.on('click', function (e) {
			if (e.target === $dialog[0]) {
				$dialog.find('.tsa-js-modal-cancel').trigger('click');
			}
		});

		Dialog.open($dialog);
		$dialog.find('.tsa-js-modal-ok').trigger('focus');

		return deferred.promise();
	}

	// =====================================================================
	// Core
	// =====================================================================

	var TSA = {
		features: [],

		/**
		 * Register a feature initialiser.
		 *
		 * @param {Function} init Initialiser.
		 */
		feature: function (init) {
			this.features.push(init);
		},

		/**
		 * Run every feature; one failing feature never stops the others.
		 */
		init: function () {
			$.each(this.features, function (i, init) {
				try {
					init();
				} catch (err) {
					if (window.console && window.console.error) {
						window.console.error('Technical Site Auditor:', err);
					}
				}
			});
		}
	};

	// Disclosure buttons (aria-expanded + aria-controls).
	TSA.feature(function () {
		$(document).on('click', '.tsa-disclosure', function (e) {
			if ($(e.target).closest('a').length) {
				return;
			}

			var $btn = $(this);
			var $target = $('#' + $btn.attr('aria-controls'));
			var open = $btn.attr('aria-expanded') !== 'true';

			$btn.attr('aria-expanded', open ? 'true' : 'false');
			$target.prop('hidden', !open);
			$btn.closest('.tsa-group, .tsa-section, .tsa-ref-group').toggleClass('is-open', open);
		});

		$('.tsa-progress__fill[data-progress]').each(function () {
			$(this).css('width', (parseInt($(this).attr('data-progress'), 10) || 0) + '%');
		});
	});

	// =====================================================================
	// Scan: start, sequential polling, cancel, done / failed states
	// =====================================================================

	var Scan = {
		scanId: 0,
		polling: false,
		errors: 0,
		lastScanned: 0,
		timer: null,
		slowTimer: null,
		inFlight: false,
		rateLimited: false,

		$panel: function () {
			return $('#wtsa-scan-panel');
		},

		/**
		 * Show one of the panel states.
		 *
		 * @param {string} state running|done|stopped|idle.
		 */
		show: function (state) {
			var $panel = this.$panel();

			$panel.attr('data-state', state);
			$panel.find('.tsa-scan-state').prop('hidden', true);

			if (state !== 'idle') {
				$panel.find('.tsa-scan-state--' + state).prop('hidden', false);
			}

			$('.tsa-js-start-scan').prop('disabled', state === 'running');
		},

		start: function () {
			var self = this;

			$('.tsa-js-start-scan').prop('disabled', true);
			this.show('running');
			this.$panel().find('.tsa-js-progress-detail').text(S.scanning);
			setProgress(this.$panel().find('.tsa-progress'), 0);
			speak(S.scanning);

			post('wtsa_start_scan').done(function (response) {
				if (!response || !response.success) {
					self.stopped('failed', messageOf(response, S.scanFailed));
					return;
				}

				self.scanId = parseInt(response.data.scan_id, 10) || 0;

				var queued = parseInt(response.data.total_urls, 10);

				if (queued > 0) {
					self.$panel().find('.tsa-js-progress-detail').text(sprintf(S.queued, queued));
				}

				self.poll();
			}).fail(function () {
				self.stopped('failed', S.requestFailed);
			});
		},

		poll: function () {
			this.errors = 0;
			this.lastScanned = 0;
			this.polling = true;
			this.next();
		},

		/**
		 * Queue the next progress request.
		 *
		 * The server does the work inside each request, so the browser only
		 * has to ask again as soon as one answer is in. In a hidden tab
		 * Chrome throttles chained timers to about one per minute, which
		 * turned a 90-second scan into 12 minutes: there the next request is
		 * sent straight from the response, without a timer.
		 *
		 * @param {number}  delay   Milliseconds to wait.
		 * @param {boolean} backoff Whether this is a deliberate wait (server busy, errors):
		 *                          then the timer is kept even in a hidden tab.
		 */
		schedule: function (delay, backoff) {
			var self = this;

			window.clearTimeout(this.timer);
			this.timer = null;

			if (!this.polling) {
				return;
			}

			if (!backoff && document.hidden) {
				this.next();
				return;
			}

			this.timer = window.setTimeout(function () {
				self.timer = null;
				self.next();
			}, delay);
		},

		/**
		 * Back in view: send a queued request now instead of waiting for a
		 * timer the browser may have throttled while the tab was hidden.
		 */
		resume: function () {
			if (!this.polling || this.inFlight || !this.timer || document.hidden || this.rateLimited) {
				return;
			}

			window.clearTimeout(this.timer);
			this.timer = null;
			this.next();
		},

		next: function () {
			var self = this;

			if (!this.polling || !this.scanId || this.inFlight) {
				return;
			}

			this.inFlight = true;
			this.rateLimited = false;

			// The first batch runs every site-wide check before it counts
			// a page: explain the wait instead of a frozen 0%.
			if (this.lastScanned === 0) {
				this.slowTimer = window.setTimeout(function () {
					if (self.polling && self.lastScanned === 0) {
						self.$panel().find('.tsa-js-progress-detail').text(S.siteWideChecks);
					}
				}, 4000);
			}

			post('wtsa_get_progress', { scan_id: this.scanId }, { timeout: 180000 }).done(function (response) {
				self.inFlight = false;
				window.clearTimeout(self.slowTimer);

				if (!response || !response.success) {
					self.stopped('failed', messageOf(response, S.scanFailed));
					return;
				}

				var data = response.data || {};
				var scanned = parseInt(data.scanned_urls, 10) || 0;

				if (scanned > self.lastScanned) {
					if (self.errors > 0) {
						self.$panel().find('.tsa-js-progress-detail').text(S.recovered);
					}

					self.errors = 0;
					self.lastScanned = scanned;
				}

				self.update(data);

				if (data.status === 'completed') {
					self.done(data);
					return;
				}

				if (data.status === 'failed' || data.status === 'cancelled') {
					self.stopped(data.status, data.message || '');
					return;
				}

				if (data.rate_limited) {
					self.$panel().find('.tsa-js-progress-detail').text(S.serverBusy);
				}

				self.rateLimited = !!data.rate_limited;

				if (data.rate_limited) {
					self.schedule(10000, true);
				} else {
					self.schedule(500, false);
				}
			}).fail(function (xhr) {
				self.inFlight = false;
				window.clearTimeout(self.slowTimer);
				self.errors++;

				if (self.errors >= 5) {
					self.polling = false;
					var message = (xhr && xhr.status === 403) ? S.sessionExpired : S.scanPollFailed;
					self.$panel().find('.tsa-js-progress-detail').text(message);
					notice(message, 'error');
					return;
				}

				self.$panel().find('.tsa-js-progress-detail').text(self.errors >= 2 ? S.processingSlowPage : S.waitingForServer);

				self.schedule(Math.min(2000 + self.errors * 500, 5000), true);
			});
		},

		update: function (data) {
			var $panel = this.$panel();
			var percent = parseInt(data.progress, 10) || 0;
			var detail = sprintf(S.progressDetail, data.scanned_urls || 0, data.total_urls || 0);

			if (data.phase === 'site_wide') {
				detail = S.siteWideChecks;
			} else if (parseInt(data.failed_count, 10) > 0) {
				detail += ' - ' + sprintf(S.progressFailed, data.failed_count);
			}

			setProgress($panel.find('.tsa-progress'), percent);
			$panel.find('.tsa-js-progress-percent').text(percent + '%');
			$panel.find('.tsa-js-progress-detail').text(detail);

			var $url = $panel.find('.tsa-js-progress-url');

			if (data.problem_url && data.status === 'running') {
				$url.prop('hidden', false).text(S.lastStarted + ' ' + data.problem_url);
			} else {
				$url.prop('hidden', true).text('');
			}
		},

		done: function (data) {
			this.polling = false;

			var summary = sprintf(S.scanSummary, data.pages_scanned || data.scanned_urls || 0, data.issues_found || 0);

			if (parseInt(data.failed_count, 10) > 0) {
				summary += ' ' + sprintf(S.scanSummaryFailed, data.failed_count);
			}

			this.$panel().find('.tsa-js-scan-summary').text(S.scanComplete + ' ' + summary);
			this.show('done');
			speak(S.scanComplete + ' ' + summary);
			this.$panel().find('.tsa-scan-state--done a').first().trigger('focus');
		},

		stopped: function (status, message) {
			this.polling = false;
			window.clearTimeout(this.timer);
			window.clearTimeout(this.slowTimer);

			var $panel = this.$panel();

			$panel.find('.tsa-js-stopped-title').text(status === 'cancelled' ? S.scanCancelled : S.scanFailed);
			$panel.find('.tsa-js-stopped-message').text(message || '');
			this.show('stopped');
			speak((status === 'cancelled' ? S.scanCancelled : S.scanFailed) + ' ' + (message || ''), 'assertive');
		},

		cancel: function () {
			var self = this;

			confirmDialog({ message: S.cancelScanConfirm, confirmLabel: S.cancelScan, danger: true }).done(function () {
				post('wtsa_cancel_scan', { scan_id: self.scanId }).done(function (response) {
					if (response && response.success) {
						self.stopped('cancelled', messageOf(response, ''));
					} else {
						notice(messageOf(response, S.cancelFailed), 'error');
					}
				}).fail(function () {
					notice(S.cancelFailed, 'error');
				});
			});
		}
	};

	TSA.feature(function () {
		$(document).on('click', '.tsa-js-start-scan', function (e) {
			e.preventDefault();

			if (!$('#wtsa-scan-panel').length) {
				window.location.href = cfg.urls.issues;
				return;
			}

			Scan.start();
		});

		$(document).on('click', '.tsa-js-cancel-scan', function (e) {
			e.preventDefault();
			Scan.cancel();
		});

		document.addEventListener('visibilitychange', function () {
			if (!document.hidden) {
				Scan.resume();
			}
		});

		// A scan that was running when the page loaded is picked up again.
		var $panel = $('#wtsa-scan-panel');

		if ($panel.length && $panel.attr('data-state') === 'running') {
			Scan.scanId = parseInt($panel.attr('data-scan-id'), 10) || 0;
			Scan.show('running');

			if (Scan.scanId) {
				Scan.poll();
			}
		}
	});

	// =====================================================================
	// Issues: state changes, ignore everywhere, re-check, fix
	// =====================================================================

	var Issues = {
		/**
		 * The row / group an action button belongs to.
		 *
		 * @param {jQuery} $btn Button.
		 * @return {jQuery}
		 */
		scope: function ($btn) {
			return $btn.closest('.tsa-issue, .tsa-type-group, li[data-issue-type]');
		},

		ids: function ($scope) {
			var ids = $scope.attr('data-issue-ids');

			try {
				ids = JSON.parse(ids || '[]');
			} catch (err) {
				ids = [];
			}

			return $.isArray(ids) ? ids : [];
		},

		/**
		 * Adjust a status tab count.
		 *
		 * @param {string} status Tab.
		 * @param {number} delta  Change.
		 */
		bumpTab: function (status, delta) {
			var $count = $('.tsa-status-tab[data-status="' + status + '"] .tsa-tab-count');

			if ($count.length) {
				$count.text(Math.max(0, (parseInt($count.text().replace(/\D/g, ''), 10) || 0) + delta));
			}
		},

		bumpSeverity: function (severity, delta) {
			var $count = $('.tsa-js-count-' + severity);

			if ($count.length) {
				$count.text(Math.max(0, (parseInt($count.text().replace(/\D/g, ''), 10) || 0) + delta));
			}
		},

		/**
		 * Take a row/group out of the current list.
		 *
		 * @param {jQuery} $scope  Row or group.
		 * @param {string} target  Tab the issues move to ('' = none).
		 * @param {string} message Status text left for screen readers.
		 */
		remove: function ($scope, target, message) {
			var count = this.ids($scope).length || 1;
			var current = $('.tsa-page-issues').attr('data-status') || 'open';
			var severity = $scope.attr('data-severity');

			this.bumpTab(current, -count);

			if (target) {
				this.bumpTab(target, count);
			}

			if (severity) {
				this.bumpSeverity(severity, -count);
			}

			if (message) {
				speak(message);
			}

			var $group = $scope.closest('.tsa-group:not(.tsa-type-group)');
			var $section = $scope.closest('.tsa-section');

			$scope.addClass('is-leaving');

			window.setTimeout(function () {
				$scope.remove();

				if ($group.length && !$group.find('.tsa-issue').length) {
					$group.remove();
				}

				if ($section.length && !$section.find('.tsa-issue, .tsa-type-group').length) {
					$section.remove();
				}

				if (!$('.tsa-issue, .tsa-type-group').length && !$('.tsa-js-list-empty').length) {
					$('<div class="tsa-card tsa-empty tsa-js-list-empty"><p>' + esc(S.noIssuesLeft) + '</p></div>').insertAfter('.tsa-filters');
				}
			}, 250);
		},

		state: function ($btn) {
			var self = this;
			var $scope = this.scope($btn);
			var ids = this.ids($scope);
			var change = $btn.attr('data-change');
			var map = {
				resolve: { action: 'wtsa_bulk_fix', target: 'resolved', confirm: S.markResolvedConfirm },
				ignore: { action: 'wtsa_bulk_ignore', target: 'ignored', confirm: S.ignoreConfirm },
				restore: { action: 'wtsa_bulk_unignore', target: 'open', confirm: S.restoreConfirm },
				reopen: { action: 'wtsa_bulk_unfixed', target: 'open', confirm: S.reopenConfirm }
			};

			if (!ids.length || !map[change]) {
				return;
			}

			var run = function () {
				$btn.prop('disabled', true);

				post(map[change].action, { issue_ids: ids }).done(function (response) {
					if (response && response.success) {
						self.remove($scope, map[change].target, messageOf(response, ''));
						notice(messageOf(response, ''), 'success');
					} else {
						$btn.prop('disabled', false);
						rowStatus($scope, messageOf(response, S.error), 'error');
					}
				}).fail(function () {
					$btn.prop('disabled', false);
					rowStatus($scope, S.requestFailed, 'error');
				});
			};

			// A single issue is a one-click action; several get a question.
			if (ids.length > 1) {
				confirmDialog({ message: sprintf(map[change].confirm, ids.length), confirmLabel: $btn.text() }).done(run);
			} else {
				run();
			}
		},

		ignoreCheck: function ($btn) {
			var self = this;
			var $scope = this.scope($btn);
			var type = $scope.attr('data-issue-type');

			confirmDialog({ message: sprintf(S.ignoreCheckConfirm, $scope.attr('data-title') || type), confirmLabel: $btn.text() }).done(function () {
				post('wtsa_ignore_check', { issue_type: type }).done(function (response) {
					if (!response || !response.success) {
						rowStatus($scope, messageOf(response, S.error), 'error');
						return;
					}

					// Every visible row of this check leaves the list.
					$('.tsa-issue, .tsa-type-group').filter(function () {
						return $(this).attr('data-issue-type') === type;
					}).each(function () {
						self.remove($(this), 'ignored', '');
					});

					notice(messageOf(response, ''), 'success');
				}).fail(function () {
					rowStatus($scope, S.requestFailed, 'error');
				});
			});
		},

		unignoreCheck: function ($btn) {
			var self = this;
			var $scope = this.scope($btn);
			var type = $scope.attr('data-issue-type');

			$btn.prop('disabled', true);

			post('wtsa_unignore_check', { issue_type: type }).done(function (response) {
				if (!response || !response.success) {
					$btn.prop('disabled', false);
					notice(messageOf(response, S.error), 'error');
					return;
				}

				if ($scope.is('li')) {
					$scope.remove();
				}

				$('.tsa-issue, .tsa-type-group').filter(function () {
					return $(this).attr('data-issue-type') === type;
				}).each(function () {
					self.remove($(this), 'open', '');
				});

				notice(messageOf(response, ''), 'success', { link: reloadLink() });
			}).fail(function () {
				$btn.prop('disabled', false);
				notice(S.requestFailed, 'error');
			});
		},

		recheck: function ($btn) {
			var self = this;
			var $scope = this.scope($btn);
			var mode = $scope.attr('data-recheck');
			var label = $btn.text();

			$btn.prop('disabled', true).text(S.rechecking);
			rowStatus($scope, S.rechecking, 'info');

			post('wtsa_recheck_url', {
				scan_id: $('#wtsa-scan-id').val(),
				url: $scope.attr('data-url'),
				mode: mode,
				issue_type: $scope.attr('data-issue-type'),
				issue_ids: this.ids($scope)
			}, { timeout: 180000 }).done(function (response) {
				$btn.prop('disabled', false).text(label);

				if (!response || !response.success) {
					rowStatus($scope, messageOf(response, S.error), 'error');
					return;
				}

				var resolved = response.data.resolved || [];
				var current = $('.tsa-page-issues').attr('data-status') || 'open';

				// Every row on screen whose issues are all resolved now.
				$('.tsa-issue').each(function () {
					var $row = $(this);
					var ids = self.ids($row);
					var all = ids.length > 0;

					$.each(ids, function (i, id) {
						if ($.inArray(parseInt(id, 10), resolved) === -1) {
							all = false;
						}
					});

					if (!all) {
						return;
					}

					rowStatus($row, S.recheckResolved, 'success');

					if (current === 'open' || current === 'fix_active') {
						window.setTimeout(function () {
							self.remove($row, 'resolved', '');
						}, 1500);
					}
				});

				if ($.inArray(parseInt(self.ids($scope)[0], 10), resolved) === -1) {
					rowStatus($scope, S.recheckStill, 'info');
				}

				notice(messageOf(response, ''), 'success', response.data.added > 0 ? { link: reloadLink(), reason: sprintf(S.recheckAdded, response.data.added) } : {});
			}).fail(function () {
				$btn.prop('disabled', false).text(label);
				rowStatus($scope, S.requestFailed, 'error');
			});
		},

		fix: function ($btn) {
			var $scope = this.scope($btn);
			var type = $btn.attr('data-issue-type');

			// A fix that is a judgement call (staging site, business decision,
			// every URL changing) asks its own question; the server refuses
			// it without confirmed=1.
			var ask = $btn.attr('data-confirm') || '';
			var question = ask ?
				{ title: $btn.attr('data-fix-label') || S.fix, message: ask, confirmLabel: S.fix } :
				{ message: sprintf(S.applyFixConfirm, $scope.attr('data-title') || type), confirmLabel: S.fix };

			confirmDialog(question).done(function () {
				var label = $btn.text();
				var data = { issue_type: type };

				if (ask) {
					data.confirmed = 1;
				}

				$btn.prop('disabled', true).text(S.fixing);

				post('wtsa_apply_fix_for_issue', data).done(function (response) {
					if (!response || !response.success) {
						$btn.prop('disabled', false).text(label);
						rowStatus($scope, messageOf(response, S.error), 'error');
						fixNotice(response, false);
						return;
					}

					// The fix is applied; the issue stays until a re-check or the
					// next scan shows it is gone.
					$('.tsa-js-fix-issue').filter(function () {
						return $(this).attr('data-issue-type') === type;
					}).each(function () {
						var $row = $(this).closest('.tsa-issue, .tsa-type-group');
						$(this).replaceWith('<span class="tsa-status tsa-status--active">' + esc(S.fixApplied) + '</span>');
						rowStatus($row, S.fixAppliedRecheck, 'success');
					});

					fixNotice(response, true);
				}).fail(function () {
					$btn.prop('disabled', false).text(label);
					rowStatus($scope, S.requestFailed, 'error');
				});
			});
		}
	};

	TSA.feature(function () {
		if (!$('.tsa-page-issues').length) {
			return;
		}

		$(document).on('click', '.tsa-js-state', function (e) {
			e.preventDefault();
			Issues.state($(this));
		});

		$(document).on('click', '.tsa-js-ignore-check', function (e) {
			e.preventDefault();
			Issues.ignoreCheck($(this));
		});

		$(document).on('click', '.tsa-js-unignore-check', function (e) {
			e.preventDefault();
			Issues.unignoreCheck($(this));
		});

		$(document).on('click', '.tsa-js-recheck', function (e) {
			e.preventDefault();
			Issues.recheck($(this));
		});

		$(document).on('click', '.tsa-js-fix-issue', function (e) {
			e.preventDefault();
			Issues.fix($(this));
		});

		// Switching the view applies it straight away, keeping the filters
		// that are applied now (the check chip has no form field).
		$('.tsa-view-toggle input[name="view"]').on('change', function () {
			var href = $(this).attr('data-href');

			if (href) {
				window.location.assign(href);
				return;
			}

			$(this).closest('form').trigger('submit');
		});
	});

	// =====================================================================
	// Fixes: apply, undo (Applied & history only), search
	// =====================================================================

	var Fixes = {
		apply: function ($btn) {
			var endpoint = $btn.attr('data-endpoint') || 'wtsa_apply_fix';
			var slug = $btn.attr('data-slug');
			var name = $btn.attr('data-name') || slug;
			var oneTime = $btn.attr('data-one-time') === '1';
			var $card = $btn.closest('.tsa-fix-card');

			var ask = $btn.attr('data-confirm') || '';
			// A one-time run only "deletes data" when it is a clean_* cleanup;
			// rewrites and conversions change data, and a run that cannot be
			// undone must not promise a restore.
			var runText = $btn.attr('data-run-undo') === '0' ? S.applyNoUndoRunConfirm :
				($btn.attr('data-deletes') === '0' ? S.applyChangeRunConfirm : S.applyRunConfirm);
			var question = ask ?
				{ title: name, message: ask, confirmLabel: $btn.text() } :
				{ message: sprintf(oneTime ? runText : S.applyFixConfirm, name), confirmLabel: $btn.text() };

			confirmDialog(question).done(function () {
				var label = $btn.text();
				var data = endpoint === 'wtsa_apply_fix' ? { fix_action: slug } : { slug: slug };

				if (ask) {
					data.confirmed = 1;
				}

				$btn.prop('disabled', true).text(S.fixing);

				post(endpoint, data).done(function (response) {
					if (!response || !response.success) {
						$btn.prop('disabled', false).text(label);
						rowStatus($card, messageOf(response, S.error), 'error');
						fixNotice(response, false);
						return;
					}

					if (oneTime) {
						$btn.prop('disabled', false).text(label);
						rowStatus($card, messageOf(response, S.applied), 'success');
					} else {
						$card.addClass('is-active');
						$btn.replaceWith(
							'<span class="tsa-status tsa-status--active">' + esc(S.applied) + '</span> ' +
							'<a class="button-link" href="' + esc(cfg.urls.applied) + '">' + esc(S.activeManage) + '</a>'
						);
					}

					fixNotice(response, true);
				}).fail(function () {
					$btn.prop('disabled', false).text(label);
					rowStatus($card, S.requestFailed, 'error');
				});
			});
		},

		/**
		 * Undo one row (no question asked - the caller confirmed).
		 *
		 * @param {jQuery} $btn Undo button.
		 * @return {jQuery.Promise} Resolves true on success, false otherwise.
		 */
		undoRow: function ($btn) {
			var deferred = $.Deferred();
			var $row = $btn.closest('tr');
			var backupId = $btn.attr('data-backup-id');
			var request = backupId
				? post('wtsa_revert_fix', { backup_id: backupId })
				: post($btn.attr('data-endpoint'), { slug: $btn.attr('data-slug'), mode: 'single' });

			$btn.prop('disabled', true).text(S.undoing);

			request.done(function (response) {
				if (!response || !response.success) {
					$btn.prop('disabled', false).text(S.undo);
					rowStatus($row, messageOf(response, S.error), 'error');
					deferred.resolve(false, response);
					return;
				}

				var data = response.data || {};

				$btn.remove();
				$row.addClass('is-undone');
				$row.find('.tsa-js-history-status').text(S.undone);
				rowStatus($row, messageOf(response, S.undone) + (data.warning ? ' ' + data.warning : ''), data.warning ? 'info' : 'success');
				deferred.resolve(true, response);
			}).fail(function () {
				$btn.prop('disabled', false).text(S.undo);
				rowStatus($row, S.requestFailed, 'error');
				deferred.resolve(false, null);
			});

			return deferred.promise();
		},

		undo: function ($btn) {
			var name = $btn.closest('tr').attr('data-name') || '';

			confirmDialog({ message: sprintf(S.undoConfirm, name), confirmLabel: S.undo }).done(function () {
				Fixes.undoRow($btn).done(function (ok, response) {
					if (response) {
						fixNotice(response, ok);
					}
				});
			});
		},

		undoAll: function ($all) {
			var $buttons = $('.tsa-js-active-table .tsa-js-undo');
			var names = $buttons.map(function () {
				return $(this).closest('tr').attr('data-name');
			}).get();

			if (!$buttons.length) {
				return;
			}

			confirmDialog({ message: S.undoAllConfirm, items: names, confirmLabel: $all.text(), danger: true }).done(function () {
				var done = 0;
				var failed = 0;
				var chain = $.Deferred().resolve().promise();

				$all.prop('disabled', true);

				$buttons.each(function () {
					var $btn = $(this);

					chain = chain.then(function () {
						return Fixes.undoRow($btn).then(function (ok) {
							if (ok) {
								done++;
							} else {
								failed++;
							}
						});
					});
				});

				chain.then(function () {
					$all.prop('disabled', false);
					notice(sprintf(S.undoAllDone, done, failed), failed ? 'warning' : 'success');
				});
			});
		},

		filter: function () {
			var term = $.trim(String($('.tsa-js-fix-search').val() || '')).toLowerCase();
			var category = String($('.tsa-js-fix-category').val() || '');
			var shown = 0;
			var total = 0;

			$('#wtsa-fix-list .tsa-fix-card').each(function () {
				var $card = $(this);
				var match = (!term || String($card.attr('data-search')).indexOf(term) !== -1) &&
					(!category || $card.attr('data-category') === category);

				$card.prop('hidden', !match);
				total++;

				if (match) {
					shown++;
				}
			});

			$('#wtsa-fix-list .tsa-fix-category').each(function () {
				$(this).prop('hidden', !$(this).find('.tsa-fix-card:not([hidden])').length);
			});

			$('.tsa-js-fix-none').prop('hidden', shown > 0);
			$('.tsa-js-fix-count').text(term || category ? sprintf(S.showing, shown, total) : '');
		}
	};

	TSA.feature(function () {
		$(document).on('click', '.tsa-js-apply-fix', function (e) {
			e.preventDefault();
			Fixes.apply($(this));
		});

		$(document).on('click', '.tsa-js-undo', function (e) {
			e.preventDefault();
			Fixes.undo($(this));
		});

		$(document).on('click', '.tsa-js-undo-all', function (e) {
			e.preventDefault();
			Fixes.undoAll($(this));
		});

		$('.tsa-js-fix-search').on('input', Fixes.filter);
		$('.tsa-js-fix-category').on('change', Fixes.filter);
	});

	// =====================================================================
	// Reference search (Help) and copy to clipboard
	// =====================================================================

	TSA.feature(function () {
		$('.tsa-js-ref-search').on('input', function () {
			var $input = $(this);
			var $root = $($input.attr('data-target'));
			var term = $.trim(String($input.val() || '')).toLowerCase();
			var shown = 0;

			$root.find('.tsa-js-ref-item').each(function () {
				var match = !term || String($(this).attr('data-search')).indexOf(term) !== -1;
				$(this).prop('hidden', !match);

				if (match) {
					shown++;
				}
			});

			$root.find('.tsa-js-ref-group').each(function () {
				var $group = $(this);
				var has = $group.find('.tsa-js-ref-item:not([hidden])').length > 0;
				var $btn = $group.find('.tsa-disclosure').first();

				$group.prop('hidden', !has);

				if (term && has) {
					$btn.attr('aria-expanded', 'true');
					$('#' + $btn.attr('aria-controls')).prop('hidden', false);
				}
			});

			$root.find('.tsa-js-ref-none').prop('hidden', shown > 0);
			$input.siblings('.tsa-js-ref-count').text(term ? sprintf(S.showing, shown, $root.find('.tsa-js-ref-item').length) : '');
		});

		$(document).on('click', '.tsa-js-copy', function () {
			var $btn = $(this);
			var $source = $('#' + $btn.attr('data-target'));
			var text = $source.val();

			var copied = function () {
				$btn.text(S.copied);
				speak(S.copied);
				window.setTimeout(function () {
					$btn.text(S.copyToClipboard);
				}, 2000);
			};

			var legacy = function () {
				$source.trigger('select');

				try {
					document.execCommand('copy');
					copied();
				} catch (err) {
					// Text stays selected for a manual copy.
				}
			};

			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(text).then(copied, legacy);
			} else {
				legacy();
			}
		});
	});

	// =====================================================================
	// Settings: save per tab, recommendations, debug log
	// =====================================================================

	TSA.feature(function () {
		var $form = $('#wtsa-settings-form');

		if (!$form.length) {
			return;
		}

		$form.on('submit', function (e) {
			e.preventDefault();

			var $btn = $form.find('.tsa-js-save-settings');
			var data = $form.serialize();

			$btn.prop('disabled', true).text(S.saving);

			post('wtsa_save_settings', data).done(function (response) {
				notice(messageOf(response, response && response.success ? S.saved : S.error), response && response.success ? 'success' : 'error');
			}).fail(function () {
				notice(S.requestFailed, 'error');
			}).always(function () {
				$btn.prop('disabled', false).text(S.saveSettings);
			});
		});

		$form.on('click', '.tsa-js-recommend', function () {
			var $btn = $(this);
			$('#' + $btn.attr('data-target')).val($btn.attr('data-value')).trigger('focus');
			$btn.replaceWith('<span class="tsa-muted">' + esc(S.applied) + '</span>');
		});

		$form.on('click', '.tsa-js-clear-log', function () {
			var $btn = $(this);

			confirmDialog({ message: S.clearLogConfirm, confirmLabel: $btn.text(), danger: true }).done(function () {
				$btn.prop('disabled', true);

				post('wtsa_clear_log').done(function (response) {
					if (response && response.success) {
						$form.find('.tsa-log-viewer').text(S.logCleared);
						notice(messageOf(response, S.logCleared), 'success');
					} else {
						notice(messageOf(response, S.error), 'error');
					}
				}).fail(function () {
					notice(S.requestFailed, 'error');
				}).always(function () {
					$btn.prop('disabled', false);
				});
			});
		});
	});

	// =====================================================================
	// Settings - Advanced: send test e-mail
	// =====================================================================

	TSA.feature(function () {
		var $form = $('#wtsa-mail-test-form');

		if (!$form.length) {
			return;
		}

		var $card = $('#wtsa-mail-test');
		var $result = $card.find('.tsa-mail-test-result');

		function row(label, value) {
			return '<li><strong>' + esc(label) + ':</strong> ' + esc(value) + '</li>';
		}

		function show(type, message, items) {
			$result.html('<div class="notice notice-' + esc(type) + ' inline"><p>' + esc(message) + '</p>' +
				(items ? '<ul>' + items + '</ul>' : '') + '</div>').prop('hidden', false);
			speak(message, type === 'error' ? 'assertive' : 'polite');
		}

		$form.on('submit', function (e) {
			e.preventDefault();

			var $btn = $form.find('.tsa-js-send-test-email');
			var to = $.trim($form.find('#wtsa-mail-test-to').val());

			if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(to)) {
				show('error', S.mailTestInvalid);
				$form.find('#wtsa-mail-test-to').trigger('focus');
				return;
			}

			$btn.prop('disabled', true).text(S.mailTestSending);

			post('wtsa_send_test_email', { to: to }).done(function (response) {
				if (!response || !response.success || !response.data) {
					show('error', messageOf(response, S.error));
					return;
				}

				var d = response.data;
				var from = d.from ? (d.from_name ? d.from_name + ' <' + d.from + '>' : d.from) : S.mailTestUnknown;
				var mailer = d.mailer_label || S.mailTestUnknown;
				var items = row(S.mailTestWpMail, d.wp_mail ? S.mailTestTrue : S.mailTestFalse) +
					row(S.mailTestTo, d.to) +
					row(S.mailTestFrom, from) +
					row(S.mailTestMailer, d.smtp_host ? mailer + ' (' + d.smtp_host + (d.smtp_port ? ':' + d.smtp_port : '') + ')' : mailer);

				$.each(d.errors || [], function (i, error) {
					items += row(S.mailTestError, error);
				});

				if (d.sent) {
					items += '<li>' + esc(S.mailTestCheckInbox) + '</li>';
				}

				show(d.sent ? 'success' : 'error', d.message || (d.sent ? S.mailTestCheckInbox : S.error), items);
			}).fail(function () {
				show('error', S.requestFailed);
			}).always(function () {
				$btn.prop('disabled', false).text(S.mailTestSend);
			});
		});
	});

	

	$(function () {
		TSA.init();
	});

	// Exposed for debugging and for later panels.
	window.wtsaUI = {
		notice: notice,
		confirm: confirmDialog,
		dialog: Dialog,
		sprintf: sprintf
	};
})(jQuery);
