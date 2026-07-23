/**
 * Google Index Status Tracker — Admin JavaScript
 *
 * @package GoogleIndexStatusTracker
 */

/* global gistData, jQuery */

(function ($) {
	'use strict';

	const AJAX_URL = gistData.ajaxUrl;
	const NONCE    = gistData.nonce;
	const i18n     = gistData.i18n;

	// ─── Utility ─────────────────────────────────────────────────────────────

	/**
	 * Update a status badge in the DOM.
	 *
	 * @param {jQuery} $container   Container element.
	 * @param {Object} data         AJAX success data.
	 */
	function updateStatusBadge($container, data) {
		const $badge  = $container.find('.gist-badge, #gist_status_badge');
		const $icon   = $container.find('#gist_status_icon, .gist-badge-icon');
		const $label  = $container.find('#gist_status_label, .gist-badge-label');

		// Remove all status classes.
		const statusClasses = [
			'gist-badge-indexed', 'gist-badge-not-indexed', 'gist-badge-crawled',
			'gist-badge-discovered', 'gist-badge-error', 'gist-badge-pending', 'gist-badge-unknown'
		];
		$badge.removeClass(statusClasses.join(' ')).addClass(data.status_icon ? data.status_class || '' : '');
		$badge.addClass('gist-badge-' + data.status.replace(/_/g, '-'));

		$icon.text(data.status_icon || '');
		$label.text(data.status_label || '');

		// Update detail fields if in meta box context.
		const $coverage = $container.find('#gist_coverage_state');
		const $canonical = $container.find('#gist_canonical_url');
		const $lastChecked = $container.find('#gist_last_checked');

		if ($coverage.length && data.coverage_state) {
			$coverage.text(data.coverage_state);
		}
		if ($canonical.length && data.canonical_url) {
			$canonical.html('<a href="' + esc(data.canonical_url) + '" target="_blank" rel="noopener">' + esc(data.canonical_url) + '</a>');
		}
		if ($lastChecked.length && data.last_checked) {
			$lastChecked.text(data.last_checked);
		}
	}

	/**
	 * Escape HTML special characters.
	 * @param  {string} str
	 * @return {string}
	 */
	function esc(str) {
		if (!str) return '';
		return String(str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	/**
	 * Show a temporary inline notice below an element.
	 *
	 * @param {jQuery} $el      Target element.
	 * @param {string} msg      Message text.
	 * @param {string} type     'success' | 'error'.
	 * @param {number} duration Auto-hide delay in ms (0 = no auto-hide).
	 */
	function showInlineNotice($el, msg, type, duration = 4000) {
		const $notice = $('<div class="gist-metabox-message ' + (type === 'success' ? 'is-success' : 'is-error') + '">' + esc(msg) + '</div>');
		$el.after($notice).show();
		if (duration) {
			setTimeout(() => $notice.fadeOut(300, function () { $(this).remove(); }), duration);
		}
		return $notice;
	}

	// ─── Meta Box: Check Now Button ───────────────────────────────────────────

	$(document).on('click', '.gist-check-now', function (e) {
		e.preventDefault();

		const $btn       = $(this);
		const postId     = $btn.data('post-id');
		const $metabox   = $btn.closest('.gist-metabox');
		const $loading   = $metabox.find('#gist_metabox_loading');
		const $message   = $metabox.find('#gist_metabox_message');

		$btn.prop('disabled', true).addClass('is-loading');
		$loading.show();
		$message.hide();

		$.post(AJAX_URL, {
			action:  'gist_check_url',
			post_id: postId,
			nonce:   $btn.data('nonce') || NONCE,
		})
		.done(function (res) {
			if (res.success) {
				updateStatusBadge($metabox, res.data);
				showInlineNotice($loading, i18n.success + ': ' + res.data.status_label, 'success');
			} else {
				const msg = res.data && res.data.message ? res.data.message : i18n.error;
				const queued = res.data && res.data.queued;
				showInlineNotice($loading, queued ? i18n.queuedMsg : msg, queued ? 'success' : 'error');
			}
		})
		.fail(function () {
			showInlineNotice($loading, i18n.error, 'error');
		})
		.always(function () {
			$btn.prop('disabled', false).removeClass('is-loading');
			$loading.hide();
		});
	});

	// ─── Posts List: Inline Check Now ────────────────────────────────────────

	$(document).on('click', '.gist-check-now-inline, .gist-check-now-row', function (e) {
		e.preventDefault();

		const $btn      = $(this);
		const postId    = $btn.data('post-id');
		const $col      = $btn.closest('.gist-col-status');
		const $badge    = $col.find('.gist-badge');
		const $spinner  = $btn.find('.spinner');
		const $label    = $btn.find('.gist-check-label');

		$btn.prop('disabled', true);
		$spinner.show();
		$label.text(i18n.checking);

		$.post(AJAX_URL, {
			action:  'gist_check_url',
			post_id: postId,
			nonce:   $btn.data('nonce') || NONCE,
		})
		.done(function (res) {
			if (res.success) {
				// Update badge.
				const statusClasses = [
					'gist-badge-indexed', 'gist-badge-not-indexed', 'gist-badge-crawled',
					'gist-badge-discovered', 'gist-badge-error', 'gist-badge-pending'
				];
				$badge.removeClass(statusClasses.join(' '));
				$badge.addClass('gist-badge-' + res.data.status.replace(/_/g, '-'));
				$badge.text(res.data.status_icon + ' ' + res.data.status_label);
			} else {
				// Show error tooltip or inline.
				const msg = (res.data && res.data.message) ? res.data.message : i18n.error;
				$badge.attr('title', msg);
			}
		})
		.fail(function () {
			$badge.attr('title', i18n.error);
		})
		.always(function () {
			$btn.prop('disabled', false);
			$spinner.hide();
			$label.text(i18n.checkNow);
		});
	});

	// ─── Settings: File Upload Preview ───────────────────────────────────────

	$(document).on('change', '#gist_service_account_json', function () {
		const file     = this.files[0];
		const $display = $('#gist_file_name');

		if (!file) {
			$display.text('No file chosen');
			return;
		}

		$display.text(file.name + ' (' + Math.round(file.size / 1024) + 'KB)');

		// Client-side JSON validation.
		const reader = new FileReader();
		reader.onload = function (e) {
			try {
				const json = JSON.parse(e.target.result);
				if (json.type !== 'service_account') {
					$display.addClass('gist-file-error').text('⚠️ Invalid: "type" must be "service_account"');
					return;
				}
				const required = ['client_email', 'private_key', 'token_uri'];
				const missing  = required.filter(k => !json[k]);
				if (missing.length) {
					$display.addClass('gist-file-error').text('⚠️ Missing fields: ' + missing.join(', '));
					return;
				}
				$display.removeClass('gist-file-error').text('✅ ' + file.name + ' (' + json.client_email + ')');
			} catch (err) {
				$display.addClass('gist-file-error').text('⚠️ Invalid JSON file');
			}
		};
		reader.readAsText(file);
	});

	// ─── Settings: Test Connection ───────────────────────────────────────────

	$(document).on('click', '#gist_test_connection', function () {
		const $btn    = $(this);
		const $result = $('#gist_connection_result');

		$btn.prop('disabled', true);
		$result.removeClass('is-success is-error').addClass('is-testing').text(i18n.testing);

		$.post(AJAX_URL, {
			action: 'gist_test_connection',
			nonce:  NONCE,
		})
		.done(function (res) {
			if (res.success) {
				$result.removeClass('is-testing is-error').addClass('is-success')
					.text(i18n.connected + ' — ' + res.data.property + ' | API: ' + res.data.api_count + '/' + res.data.api_limit);
			} else {
				const msg = res.data && res.data.message ? res.data.message : 'Unknown error';
				$result.removeClass('is-testing is-success').addClass('is-error')
					.text(i18n.connectionFailed + ': ' + msg);
			}
		})
		.fail(function () {
			$result.removeClass('is-testing is-success').addClass('is-error').text(i18n.connectionFailed);
		})
		.always(function () {
			$btn.prop('disabled', false);
		});
	});

	// ─── Settings: Clear Queue ───────────────────────────────────────────────

	$(document).on('click', '.gist-clear-queue', function () {
		const status = $(this).data('status') || '';
		const msg    = status ? ('Clear all "' + status + '" queue items?') : i18n.confirmClear;

		if (!confirm(msg)) return;

		const $btn = $(this);
		$btn.prop('disabled', true).text('Clearing...');

		$.post(AJAX_URL, {
			action:       'gist_clear_queue',
			queue_status: status,
			nonce:        NONCE,
		})
		.done(function (res) {
			if (res.success) {
				alert(res.data.message);
				location.reload();
			} else {
				alert((res.data && res.data.message) || i18n.error);
				$btn.prop('disabled', false).text('Clear');
			}
		})
		.fail(function () {
			alert(i18n.error);
			$btn.prop('disabled', false).text('Clear');
		});
	});

	// ─── Settings: Reset All Statuses ────────────────────────────────────────

	$(document).on('click', '#gist_reset_all_statuses', function () {
		if (!confirm(i18n.confirmReset)) return;

		const $btn = $(this);
		$btn.prop('disabled', true).text('Resetting...');

		$.post(AJAX_URL, {
			action: 'gist_reset_status',
			nonce:  NONCE,
		})
		.done(function (res) {
			if (res.success) {
				alert(res.data.message);
			} else {
				alert((res.data && res.data.message) || i18n.error);
			}
		})
		.fail(function () {
			alert(i18n.error);
		})
		.always(function () {
			$btn.prop('disabled', false).text('🔄 Reset All Index Statuses');
		});
	});

	// ─── Posts List: Bulk Action intercept (native WP handles it) ────────────
	// The bulk action is handled server-side via handle_bulk_actions filter.
	// This JS just provides confirmation UX.

	$(document).on('click', '#doaction, #doaction2', function () {
		const $select  = $(this).is('#doaction') ? $('select[name="action"]') : $('select[name="action2"]');
		if ($select.val() === 'gist_check_selected') {
			const checked = $('input[name="post[]"]:checked').length;
			if (checked === 0) {
				alert('Please select at least one post.');
				return false;
			}
		}
	});

})(jQuery);
