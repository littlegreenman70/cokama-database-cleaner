(function ($) {
	'use strict';

	var cfg = window.cokama_dcAdmin || {};
	var previewed = {};
	var counted = {};

	function noticeEl() {
		return document.getElementById('cokama-dc-error');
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

	function str(key) {
		return (cfg.strings && cfg.strings[key]) || '';
	}

	function labelFor(id) {
		return (cfg.labels && cfg.labels[id]) || id;
	}

	function selectedCats() {
		return $('.cokama-dc-cat:checked')
			.map(function () {
				return this.value;
			})
			.get();
	}

	function selectedCounts() {
		var counts = {};
		$('.cokama-dc-cat:checked').each(function () {
			var id = this.value;
			counts[id] = counted[id] || 0;
		});
		return counts;
	}

	function selectedTotal() {
		var total = 0;
		var counts = selectedCounts();
		Object.keys(counts).forEach(function (id) {
			total += counts[id];
		});
		return total;
	}

	function updateCleanButton() {
		var cats = selectedCats();
		var ready = cats.length > 0 && $('#cokama-dc-backup').is(':checked');
		cats.forEach(function (id) {
			if (!previewed[id]) {
				ready = false;
			}
		});
		$('#cokama-dc-clean').prop('disabled', !ready);
	}

	function isExpiredSession(jqXHR) {
		if (!jqXHR) {
			return false;
		}
		if (jqXHR.status === 403) {
			return true;
		}
		return typeof jqXHR.responseText === 'string' && jqXHR.responseText.trim() === '-1';
	}

	function failMessage(jqXHR, textStatus) {
		var strings = cfg.strings || {};
		if (isExpiredSession(jqXHR)) {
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
		var bar = document.getElementById('cokama-dc-bar');
		var lab = document.getElementById('cokama-dc-progress-label');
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
		var box = document.getElementById('cokama-dc-results');
		if (!box) {
			return;
		}
		box.hidden = false;
		var html = '<h2>' + esc(str('finished')) + '</h2><ul>';
		var removed = (job && job.removed) || {};
		var labels = (job && job.labels) || {};
		Object.keys(removed).forEach(function (id) {
			html += '<li>' + esc(labels[id] || labelFor(id)) + ': ' + esc(removed[id]) + '</li>';
		});
		html += '</ul>';
		var warnings = (job && job.warnings) || {};
		Object.keys(warnings).forEach(function (id) {
			html += '<p>' + esc(warnings[id]) + '</p>';
		});
		box.innerHTML = html;
	}

	function formatConfirm(total, labels) {
		return str('confirmClean')
			.replace('%1$d', String(total))
			.replace('%2$s', labels)
			.replace('%d', String(total))
			.replace('%s', labels);
	}

	var running = false;

	function tick() {
		if (!running) {
			return;
		}
		post('cokama_dc_clean_tick')
			.done(function (res) {
				if (!res || !res.success) {
					running = false;
					$('#cokama-dc-resume').prop('disabled', false);
					showError((res && res.data && res.data.message) || str('ajaxFailed'));
					return;
				}
				var d = res.data || {};
				if (d.expired) {
					running = false;
					showError(str('expiredJob'));
					return;
				}
				setBar(d.percent || 0, d.done ? str('done') : str('running'));
				if (d.done) {
					running = false;
					showResults(d);
					return;
				}
				window.setTimeout(tick, 400);
			})
			.fail(function (jqXHR, textStatus) {
				running = false;
				$('#cokama-dc-resume').prop('disabled', false);
				showError(failMessage(jqXHR, textStatus));
			});
	}

	function loadCount(row) {
		var id = row.getAttribute('data-category');
		var cell = row.querySelector('.cokama-dc-count');
		post('cokama_dc_count', { category: id })
			.done(function (res) {
				if (!res || !res.success) {
					cell.textContent = str('countFailed');
					showError(str('countNotice'));
					return;
				}
				var n = (res.data && res.data.count) || 0;
				counted[id] = parseInt(n, 10) || 0;
				cell.textContent = String(counted[id]);
			})
			.fail(function (jqXHR, textStatus) {
				cell.textContent = str('countFailed');
				showError(failMessage(jqXHR, textStatus) || str('countNotice'));
			});
	}

	function loadReport(table) {
		var id = table.getAttribute('data-cokama-dc-report');
		post('cokama_dc_preview', { category: id })
			.done(function (res) {
				var body = table.querySelector('tbody');
				body.innerHTML = '';
				if (!res || !res.success) {
					body.innerHTML = '<tr><td>' + esc(str('countFailed')) + '</td></tr>';
					showError(str('countNotice'));
					return;
				}
				var rows = (res.data && res.data.rows) || [];
				if (!rows.length) {
					body.innerHTML = '<tr><td>' + esc(str('none')) + '</td></tr>';
					return;
				}
				rows.forEach(function (row) {
					var tr = document.createElement('tr');
					var label = document.createElement('td');
					var bytes = document.createElement('td');
					label.textContent = row.k || '';
					bytes.textContent = row.bytes != null ? String(row.bytes) : '';
					tr.appendChild(label);
					tr.appendChild(bytes);
					body.appendChild(tr);
				});
			})
			.fail(function (jqXHR, textStatus) {
				var body = table.querySelector('tbody');
				body.innerHTML = '<tr><td>' + esc(str('countFailed')) + '</td></tr>';
				showError(failMessage(jqXHR, textStatus) || str('countNotice'));
			});
	}

	$(function () {
		$(document).on('change', '.cokama-dc-cat, #cokama-dc-backup', updateCleanButton);
		updateCleanButton();

		document.querySelectorAll('#cokama-dc-scan tr[data-category]').forEach(loadCount);
		document.querySelectorAll('[data-cokama-dc-report]').forEach(loadReport);

		$(document).on('click', '[data-cokama-dc-preview]', function () {
			hideError();
			var id = $(this).data('cokama-dc-preview');
			post('cokama_dc_preview', { category: id })
				.done(function (res) {
					if (!res || !res.success) {
						showError(str('ajaxFailed'));
						return;
					}
					previewed[id] = true;
					var row = document.querySelector('#cokama-dc-scan tr[data-category="' + id + '"]');
					if (row) {
						var box = row.querySelector('.cokama-dc-cat');
						if (box) {
							box.disabled = false;
						}
					}
					updateCleanButton();
					var d = res.data || {};
					var rows = d.rows || [];
					var html = '<h3>' + esc(d.label || '') + '</h3><table class="widefat striped"><tbody>';
					if (!rows.length) {
						html += '<tr><td>' + esc(str('none')) + '</td></tr>';
					}
					rows.forEach(function (row) {
						html += '<tr>';
						Object.keys(row).forEach(function (k) {
							html += '<td>' + esc(row[k]) + '</td>';
						});
						html += '</tr>';
					});
					html += '</tbody></table>';
					var previewBox = document.getElementById('cokama-dc-preview');
					previewBox.hidden = false;
					previewBox.innerHTML = html;
				})
				.fail(function (jqXHR, textStatus) {
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$('#cokama-dc-export-form').on('submit', function () {
			var form = $(this);
			form.find('input[name="categories[]"]').remove();
			selectedCats().forEach(function (cat) {
				form.append($('<input type="hidden" name="categories[]" />').val(cat));
			});
		});

		$('#cokama-dc-clean').on('click', function () {
			hideError();
			var cats = selectedCats();
			if (!$('#cokama-dc-backup').is(':checked') || cats.length === 0) {
				showError(str('needBackup'));
				return;
			}
			var missing = cats.filter(function (id) {
				return !previewed[id];
			});
			if (missing.length) {
				showError(str('needPreview'));
				return;
			}
			var labels = cats.map(labelFor).join(', ');
			if (!window.confirm(formatConfirm(selectedTotal(), labels))) {
				return;
			}
			running = true;
			$('#cokama-dc-clean').prop('disabled', true);
			$('#cokama-dc-resume').prop('disabled', true);
			post('cokama_dc_clean_start', {
				backup: 1,
				categories: cats,
				counts: selectedCounts()
			})
				.done(function (res) {
					if (!res || !res.success) {
						running = false;
						updateCleanButton();
						$('#cokama-dc-resume').prop('disabled', false);
						showError((res && res.data && res.data.message) || str('ajaxFailed'));
						return;
					}
					var d = res.data || {};
					setBar(d.percent || 0, str('running'));
					if (d.done) {
						running = false;
						showResults(d);
						return;
					}
					window.setTimeout(tick, 400);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					$('#cokama-dc-resume').prop('disabled', false);
					showError(failMessage(jqXHR, textStatus));
				});
		});

		$('#cokama-dc-resume').on('click', function () {
			hideError();
			running = true;
			$('#cokama-dc-resume').prop('disabled', true);
			post('cokama_dc_clean_resume')
				.done(function (res) {
					if (!res || !res.success) {
						running = false;
						$('#cokama-dc-resume').prop('disabled', false);
						showError((res && res.data && res.data.message) || str('expiredJob'));
						return;
					}
					var d = res.data || {};
					if (d.expired) {
						running = false;
						showError(str('expiredJob'));
						return;
					}
					window.setTimeout(tick, 400);
				})
				.fail(function (jqXHR, textStatus) {
					running = false;
					$('#cokama-dc-resume').prop('disabled', false);
					showError(failMessage(jqXHR, textStatus));
				});
		});
	});
})(window.jQuery);
