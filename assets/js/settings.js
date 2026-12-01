/* Settings page (Settings > Certificate Verifier). Text and the nonce come from cpLdSettings (wp_localize_script). */
(function() {
	var S = window.cpLdSettings;
	if (!S || !document.getElementById('cp_ld_bypass_photo')) return;
	/* ---- Bypass toggle (unchanged) ---- */
	var checkbox   = document.getElementById('cp_ld_bypass_photo');
	var warning    = document.getElementById('cp-ld-bypass-warning');
	var confirmBtn = document.getElementById('cp-ld-confirm-bypass');
	var cancelBtn  = document.getElementById('cp-ld-cancel-bypass');
	var panel      = document.getElementById('cp-ld-mode-panel');
	var modeIcon   = document.getElementById('cp-ld-mode-icon');
	var modeTitle  = document.getElementById('cp-ld-mode-title');
	var modeDesc   = document.getElementById('cp-ld-mode-desc');
	var toast      = document.getElementById('cp-ld-saved-toast');

	var ajaxUrl = S.ajaxUrl;
	var nonce   = S.nonce;

	var modeText = {
		requiredTitle: S.t.requiredTitle,
		requiredDesc:  S.t.requiredDesc,
		bypassedTitle: S.t.bypassedTitle,
		bypassedDesc:  S.t.bypassedDesc
	};
	var toastTimer = null;

	function showToast() {
		toast.classList.add('cp-ld-mode__saved--visible');
		if (toastTimer) clearTimeout(toastTimer);
		toastTimer = setTimeout(function() { toast.classList.remove('cp-ld-mode__saved--visible'); }, 2000);
	}
	function updatePanel(bypassed) {
		panel.className = 'cp-ld-mode ' + (bypassed ? 'cp-ld-mode--bypassed' : 'cp-ld-mode--required');
		modeIcon.innerHTML    = bypassed ? '&#9888;' : '&#9989;';
		modeTitle.textContent = bypassed ? modeText.bypassedTitle : modeText.requiredTitle;
		modeDesc.textContent  = bypassed ? modeText.bypassedDesc  : modeText.requiredDesc;
	}
	function saveBypass(value) {
		var xhr = new XMLHttpRequest();
		xhr.open('POST', ajaxUrl);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		xhr.onload = function() { if (xhr.status === 200) showToast(); };
		xhr.send('action=cp_ld_save_bypass&nonce=' + encodeURIComponent(nonce) + '&bypass=' + (value ? '1' : '0'));
	}
	checkbox.addEventListener('change', function() {
		if (checkbox.checked) { warning.style.display = ''; }
		else { warning.style.display = 'none'; updatePanel(false); saveBypass(false); }
	});
	confirmBtn.addEventListener('click', function() { warning.style.display = 'none'; updatePanel(true); saveBypass(true); });
	cancelBtn.addEventListener('click', function() { checkbox.checked = false; warning.style.display = 'none'; });

	/* ---- Photo logs table ---- */
	var logsToggle  = document.getElementById('cp-ld-logs-toggle');
	var logsArrow   = document.getElementById('cp-ld-logs-arrow');
	var logsBody    = document.getElementById('cp-ld-logs-body');
	var logsCount   = document.getElementById('cp-ld-logs-count');
	var logsSearch  = document.getElementById('cp-ld-logs-search');
	var logsSort    = document.getElementById('cp-ld-logs-sort');
	var logsLoading = document.getElementById('cp-ld-logs-loading');
	var logsWrap    = document.getElementById('cp-ld-logs-table-wrap');
	var logsPag     = document.getElementById('cp-ld-logs-pagination');

	var logsOpen    = false;
	var logsLoaded  = false;
	var currentPage = 1;
	var searchTimer = null;
	var expandedUsers = {};

	var i18n = {
		date:      S.t.date,
		user:      S.t.user,
		changes:   S.t.changes,
		lastChange:S.t.lastChange,
		action:    S.t.action,
		previous:  S.t.previous,
		newPhoto:  S.t.newPhoto,
		by:        S.t.by,
		ip:        S.t.ip,
		profile:   S.t.profile,
		viewProfile: S.t.viewProfile,
		prev:      S.t.prev,
		next:      S.t.next,
		showing:   S.t.showing,
		noResults: S.t.noResults,
		usersWithChanges: S.t.usersWithChanges,
		dash:      '&mdash;',
		deleteBtn:     S.t.deleteBtn,
		deleteTitle:   S.t.deleteTitle,
		deleteMsg:     S.t.deleteMsg,
		deleteConfirm: S.t.deleteConfirm,
		deleteCancel:  S.t.deleteCancel,
		deleting:      S.t.deleting
	};

	logsToggle.addEventListener('click', function() {
		logsOpen = !logsOpen;
		logsBody.classList.toggle('cp-ld-logs__body--open', logsOpen);
		logsArrow.classList.toggle('cp-ld-logs__toggle-arrow--open', logsOpen);
		if (logsOpen && !logsLoaded) { logsLoaded = true; fetchLogs(); }
	});

	logsSort.addEventListener('change', function() { currentPage = 1; fetchLogs(); });
	logsSearch.addEventListener('input', function() {
		clearTimeout(searchTimer);
		searchTimer = setTimeout(function() { currentPage = 1; fetchLogs(); }, 350);
	});

	function fetchLogs() {
		logsLoading.style.display = '';
		var xhr = new XMLHttpRequest();
		xhr.open('POST', ajaxUrl);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		xhr.onload = function() {
			logsLoading.style.display = 'none';
			if (xhr.status !== 200) return;
			var resp;
			try { resp = JSON.parse(xhr.responseText); } catch(e) { return; }
			if (resp.success) renderLogs(resp.data);
		};
		xhr.send(
			'action=cp_ld_get_photo_logs'
			+ '&nonce=' + encodeURIComponent(nonce)
			+ '&page=' + currentPage
			+ '&per_page=10'
			+ '&sort=' + encodeURIComponent(logsSort.value)
			+ '&search=' + encodeURIComponent(logsSearch.value)
		);
	}

	function esc(str) {
		var d = document.createElement('div');
		d.textContent = str;
		return d.innerHTML;
	}

	function renderLogs(data) {
		// Update badge count.
		if (data.total > 0) {
			logsCount.style.display = '';
			logsCount.textContent = i18n.usersWithChanges.replace('%s', data.total);
		} else {
			logsCount.style.display = 'none';
		}

		if (!data.rows.length) {
			logsWrap.innerHTML = '<div class="cp-ld-logs__empty">' + esc(i18n.noResults) + '</div>';
			logsPag.style.display = 'none';
			return;
		}

		var html = '<table><thead><tr>'
			+ '<th style="width:30px;"></th>'
			+ '<th>' + esc(i18n.user) + '</th>'
			+ '<th style="text-align:center;">' + esc(i18n.changes) + '</th>'
			+ '<th>' + esc(i18n.lastChange) + '</th>'
			+ '<th></th>'
			+ '<th></th>'
			+ '</tr></thead><tbody>';

		for (var i = 0; i < data.rows.length; i++) {
			var r = data.rows[i];
			var uid = r.user_id;
			var isOpen = !!expandedUsers[uid];

			// User row
			html += '<tr class="cp-ld-logs__user-row" data-uid="' + uid + '">'
				+ '<td><span class="cp-ld-logs__expand-icon' + (isOpen ? ' cp-ld-logs__expand-icon--open' : '') + '">&#9654;</span></td>'
				+ '<td><div class="cp-ld-logs__user-cell">';
			if (r.photo_url) {
				html += '<img class="cp-ld-logs__avatar" src="' + esc(r.photo_url) + '" alt="" />';
			} else {
				html += '<div class="cp-ld-logs__avatar-placeholder">&#128100;</div>';
			}
			html += '<div><div class="cp-ld-logs__username">' + esc(r.display_name) + '</div>'
				+ '<div class="cp-ld-logs__email">' + esc(r.email) + '</div></div></div></td>'
				+ '<td style="text-align:center;"><span class="cp-ld-logs__badge">' + r.changes + '</span></td>'
				+ '<td>' + esc(r.latest) + '</td>'
				+ '<td><a href="' + esc(r.profile_url) + '" class="cp-ld-logs__profile-link" onclick="event.stopPropagation();">' + esc(i18n.viewProfile) + '</a></td>'
				+ '<td><button type="button" class="cp-ld-logs__delete-btn" data-delete-uid="' + uid + '" data-delete-name="' + esc(r.display_name) + '" onclick="event.stopPropagation();">' + esc(i18n.deleteBtn) + '</button></td>'
				+ '</tr>';

			// Delete confirm row
			html += '<tr class="cp-ld-logs__delete-confirm" data-confirm-uid="' + uid + '">'
				+ '<td colspan="6" class="cp-ld-logs__detail-cell">'
				+ '<div class="cp-ld-logs__delete-flash">'
				+ '<div class="cp-ld-logs__delete-flash-inner">'
				+ '<div class="cp-ld-logs__delete-flash-icon">&#9888;</div>'
				+ '<div class="cp-ld-logs__delete-flash-text">'
				+ '<strong>' + esc(i18n.deleteTitle) + '</strong>'
				+ esc(i18n.deleteMsg)
				+ '<div class="cp-ld-logs__delete-flash-actions">'
				+ '<button type="button" class="cp-ld-logs__delete-flash-yes" data-yes-uid="' + uid + '">' + esc(i18n.deleteConfirm) + '</button>'
				+ '<button type="button" class="cp-ld-logs__delete-flash-no" data-no-uid="' + uid + '">' + esc(i18n.deleteCancel) + '</button>'
				+ '</div></div></div></div></td></tr>';

			// Detail row (sub-table)
			html += '<tr class="cp-ld-logs__detail-row' + (isOpen ? ' cp-ld-logs__detail-row--open' : '') + '" data-detail-uid="' + uid + '">'
				+ '<td colspan="6" class="cp-ld-logs__detail-cell">'
				+ '<table class="cp-ld-logs__subtable"><thead><tr>'
				+ '<th>' + esc(i18n.date) + '</th>'
				+ '<th>' + esc(i18n.action) + '</th>'
				+ '<th>' + esc(i18n.previous) + '</th>'
				+ '<th>' + esc(i18n.newPhoto) + '</th>'
				+ '<th>' + esc(i18n.by) + '</th>'
				+ '<th>' + esc(i18n.ip) + '</th>'
				+ '</tr></thead><tbody>';

			for (var j = 0; j < r.entries.length; j++) {
				var e = r.entries[j];
				html += '<tr>'
					+ '<td>' + esc(e.date) + '</td>'
					+ '<td>' + esc(e.action) + '</td>'
					+ '<td>' + (e.old_snap ? '<img class="cp-ld-logs__snap" src="' + esc(e.old_snap) + '" alt="" />' : '<span class="cp-ld-logs__snap-none">' + i18n.dash + '</span>') + '</td>'
					+ '<td>' + (e.new_snap ? '<img class="cp-ld-logs__snap" src="' + esc(e.new_snap) + '" alt="" />' : '<span class="cp-ld-logs__snap-none">' + i18n.dash + '</span>') + '</td>'
					+ '<td>' + esc(e.changed_by) + '</td>'
					+ '<td><span class="cp-ld-logs__ip">' + esc(e.ip) + '</span></td>'
					+ '</tr>';
			}

			html += '</tbody></table></td></tr>';
		}

		html += '</tbody></table>';
		logsWrap.innerHTML = html;

		// Bind row expand clicks.
		var rows = logsWrap.querySelectorAll('.cp-ld-logs__user-row');
		rows.forEach(function(row) {
			row.addEventListener('click', function() {
				var uid = row.getAttribute('data-uid');
				var detail = logsWrap.querySelector('[data-detail-uid="' + uid + '"]');
				var arrow  = row.querySelector('.cp-ld-logs__expand-icon');
				var open   = detail.classList.toggle('cp-ld-logs__detail-row--open');
				arrow.classList.toggle('cp-ld-logs__expand-icon--open', open);
				expandedUsers[uid] = open;
			});
		});

		// Bind delete buttons.
		logsWrap.querySelectorAll('.cp-ld-logs__delete-btn').forEach(function(btn) {
			btn.addEventListener('click', function() {
				var uid = btn.getAttribute('data-delete-uid');
				// Close any other open confirm rows.
				logsWrap.querySelectorAll('.cp-ld-logs__delete-confirm--open').forEach(function(r) {
					r.classList.remove('cp-ld-logs__delete-confirm--open');
				});
				var confirmRow = logsWrap.querySelector('[data-confirm-uid="' + uid + '"]');
				confirmRow.classList.add('cp-ld-logs__delete-confirm--open');
			});
		});

		// Bind cancel buttons.
		logsWrap.querySelectorAll('.cp-ld-logs__delete-flash-no').forEach(function(btn) {
			btn.addEventListener('click', function() {
				var uid = btn.getAttribute('data-no-uid');
				var confirmRow = logsWrap.querySelector('[data-confirm-uid="' + uid + '"]');
				confirmRow.classList.remove('cp-ld-logs__delete-confirm--open');
			});
		});

		// Bind confirm delete buttons.
		logsWrap.querySelectorAll('.cp-ld-logs__delete-flash-yes').forEach(function(btn) {
			btn.addEventListener('click', function() {
				var uid = btn.getAttribute('data-yes-uid');
				btn.disabled = true;
				btn.textContent = i18n.deleting;
				var xhr = new XMLHttpRequest();
				xhr.open('POST', ajaxUrl);
				xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
				xhr.onload = function() {
					if (xhr.status === 200) {
						delete expandedUsers[uid];
						fetchLogs();
					} else {
						btn.disabled = false;
						btn.textContent = i18n.deleteConfirm;
					}
				};
				xhr.send(
					'action=cp_ld_delete_user_log'
					+ '&nonce=' + encodeURIComponent(nonce)
					+ '&user_id=' + encodeURIComponent(uid)
				);
			});
		});

		// Pagination.
		if (data.total_pages > 1) {
			logsPag.style.display = '';
			var start = (data.page - 1) * 10 + 1;
			var end   = Math.min(data.page * 10, data.total);
			var info  = i18n.showing.replace('%1$s', start + '–' + end).replace('%2$s', data.total);

			var pagHtml = '<span>' + esc(info) + '</span><div class="cp-ld-logs__page-btns">';

			pagHtml += '<button class="cp-ld-logs__page-btn" data-page="' + (data.page - 1) + '"'
				+ (data.page <= 1 ? ' disabled' : '') + '>&laquo; ' + esc(i18n.prev) + '</button>';

			var maxBtns = 7;
			var startPage = Math.max(1, data.page - 3);
			var endPage   = Math.min(data.total_pages, startPage + maxBtns - 1);
			if (endPage - startPage < maxBtns - 1) startPage = Math.max(1, endPage - maxBtns + 1);

			for (var p = startPage; p <= endPage; p++) {
				pagHtml += '<button class="cp-ld-logs__page-btn' + (p === data.page ? ' cp-ld-logs__page-btn--active' : '') + '" data-page="' + p + '">' + p + '</button>';
			}

			pagHtml += '<button class="cp-ld-logs__page-btn" data-page="' + (data.page + 1) + '"'
				+ (data.page >= data.total_pages ? ' disabled' : '') + '>' + esc(i18n.next) + ' &raquo;</button>';

			pagHtml += '</div>';
			logsPag.innerHTML = pagHtml;

			logsPag.querySelectorAll('.cp-ld-logs__page-btn').forEach(function(btn) {
				btn.addEventListener('click', function() {
					if (btn.disabled) return;
					currentPage = parseInt(btn.getAttribute('data-page'), 10);
					fetchLogs();
				});
			});
		} else {
			logsPag.style.display = 'none';
		}
	}
})();

/* Gravatar opt-in (saved at once, like the photo switch). */
(function() {
	var S = window.cpLdSettings, box = document.getElementById('cp_ld_use_gravatar');
	if (!S || !box) return;
	box.addEventListener('change', function() {
		var xhr = new XMLHttpRequest();
		xhr.open('POST', S.ajaxUrl);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		xhr.onload = function() {
			var toast = document.getElementById('cp-ld-saved-toast');
			if (xhr.status === 200 && toast) {
				toast.classList.add('cp-ld-mode__saved--visible');
				setTimeout(function() { toast.classList.remove('cp-ld-mode__saved--visible'); }, 2000);
			}
		};
		xhr.send('action=cp_ld_save_gravatar&nonce=' + encodeURIComponent(S.nonce) + '&gravatar=' + (box.checked ? '1' : '0'));
	});
})();
