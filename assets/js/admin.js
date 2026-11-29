(function ($) {
	'use strict';

	var cfg = window.iwiedcAdmin || {};

	function noticeEl() {
		return document.getElementById('iwiedc-error');
	}

	function showError(message) {
		var el = noticeEl();
		if (!el) {
			return;
		}
		el.hidden = false;
		el.className = 'notice notice-error';
		el.innerHTML = '';
		var p = document.createElement('p');
		p.textContent = message;
		el.appendChild(p);
	}

	function hideError() {
		var el = noticeEl();
		if (!el) {
			return;
		}
		el.hidden = true;
		el.innerHTML = '';
	}

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	function selectedCats() {
		return $('.iwiedc-cat:checked')
			.map(function () {
				return this.value;
			})
			.get();
	}

	function updateCleanButton() {
		var ready = selectedCats().length > 0 && $('#iwiedc-backup').is(':checked');
		$('#iwiedc-clean').prop('disabled', !ready);
	}

	function failMessage(jqXHR, textStatus) {
		var strings = cfg.strings || {};
		if (jqXHR && (jqXHR.status === 403 || (jqXHR.responseText && jqXHR.responseText.indexOf('-1') !== -1))) {
			return strings.nonceFailed || strings.ajaxFailed;
		}
		if (jqXHR && jqXHR.status === 500) {
			return strings.server || strings.ajaxFailed;
		}
		if (textStatus === 'timeout') {
			return strings.timeout || strings.ajaxFailed;
		}
		if (jqXHR && jqXHR.responseJSON && jqXHR.responseJSON.data && jqXHR.responseJSON.data.message) {
			return jqXHR.responseJSON.data.message;
		}
		return strings.ajaxFailed;
	}

	function post(action, extra) {
		return $.ajax({
			url: cfg.ajaxUrl,
			method: 'POST',
			timeout: 30000,
			data: $.extend({ action: action, nonce: cfg.nonce }, extra || {})
		});
	}

	function setBar(percent, label) {
		var bar = document.getElementById('iwiedc-bar');
		var lab = document.getElementById('iwiedc-progress-label');
		if (lab) {
			lab.textContent = label;
		}
		if (bar) {
			bar.setAttribute('aria-valuenow', String(percent));
			var span = bar.querySelector('span');
			if (span) {
				span.style.width = percent + '%';
			}
		}
	}

	function showResults(job) {
		var box = document.getElementById('iwiedc-results');
		if (!box) {
			return;
		}
		box.hidden = false;
		var html = '<h2>Clean finished</h2><ul>';
		var removed = (job && job.removed) || {};
		Object.keys(removed).forEach(function (id) {
			html += '<li>' + esc(id) + ': ' + esc(removed[id]) + '</li>';
		});
		html += '</ul>';
		box.innerHTML = html;
	}

	var running = false;

	function tick() {
		if (!running) {
			return;
		}
		post('iwiedc_clean_tick')
			.done(function (res) {
				if (!res || !res.success) {
					running = false;
					$('#iwiedc-resume').prop('disabled', false);
					showError((cfg.strings && cfg.strings.ajaxFailed) || '');
					return;
				}
				var d = res.data || {};
				setBar(d.percent || 0, d.done ? (cfg.strings && cfg.strings.done) : (cfg.strings && cfg.strings.running));
				if (d.done) {
					running = false;
					showResults(d);
					return;
				}
				window.setTimeout(tick, 400);
			})
			.fail(function (jqXHR, textStatus) {
				running = false;
				$('#iwiedc-resume').prop('disabled', false);
				showError(failMessage(jqXHR, textStatus));
			});
	}

	$(function () {
		$(document).on('change', '.iwiedc-cat, #iwiedc-backup', updateCleanButton);
		updateCleanButton();

		$(document).on('click', '[data-iwiedc-preview]', function () {
			hideError();
			post('iwiedc_preview', { category: $(this).data('iwiedc-preview') })
				.done(function (res) {
					if (!res || !res.success) {
						showError((cfg.strings && cfg.strings.ajaxFailed) || '');
						return;
					}
					var d = res.data || {};
					var rows = d.rows || [];
					var html = '<h3>' + esc(d.label || '') + '</h3><table class="widefat striped"><tbody>';
					if (!rows.length) {
						html += '<tr><td>None.</td></tr>';
					}
					rows.forEach(function (row) {
						html += '<tr>';
						Object.keys(row).forEach(function (k) {
							html += '<td>' + esc(row[k]) + '</td>';
						});
						html += '</tr>';
					});
					html += '</tbody></table>';
					var box = document.getElementById('iwiedc-preview');
					box.hidden = false;
					box.innerHTML = html;
				})
				.fail(function (jqXHR, textStatus) {
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$('#iwiedc-export-form').on('submit', function () {
			var form = $(this);
			form.find('input[name="categories[]"]').remove();
			selectedCats().forEach(function (cat) {
				form.append($('<input type="hidden" name="categories[]" />').val(cat));
			});
		});

		$('#iwiedc-clean').on('click', function () {
			hideError();
			if (!$('#iwiedc-backup').is(':checked') || selectedCats().length === 0) {
				showError((cfg.strings && cfg.strings.needBackup) || '');
				return;
			}
			running = true;
			$('#iwiedc-clean').prop('disabled', true);
			$('#iwiedc-resume').prop('disabled', true);
			post('iwiedc_clean_start', { backup: 1, categories: selectedCats() })
				.done(function (res) {
					if (!res || !res.success) {
						running = false;
						updateCleanButton();
						$('#iwiedc-resume').prop('disabled', false);
						showError((res && res.data && res.data.message) || (cfg.strings && cfg.strings.ajaxFailed) || '');
						return;
					}
					var d = res.data || {};
					setBar(d.percent || 0, cfg.strings && cfg.strings.running);
					if (d.done) {
						running = false;
						showResults(d);
						return;
					}
					window.setTimeout(tick, 400);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					$('#iwiedc-resume').prop('disabled', false);
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$('#iwiedc-resume').on('click', function () {
			hideError();
			running = true;
			$('#iwiedc-resume').prop('disabled', true);
			post('iwiedc_clean_resume')
				.done(function (res) {
					if (!res || !res.success) {
						running = false;
						$('#iwiedc-resume').prop('disabled', false);
						showError((cfg.strings && cfg.strings.ajaxFailed) || '');
						return;
					}
					window.setTimeout(tick, 400);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					$('#iwiedc-resume').prop('disabled', false);
					showError(failMessage(jqXHR, textStatus));
				});
		});
	});
})(window.jQuery);
