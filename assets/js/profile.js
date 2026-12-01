/**
 * User profile screen: the Certificate Photo section (upload form, Gravatar/Custom switch, delete log entries).
 * Text comes from cpLdProfile (wp_localize_script); the photos and the nonce from data attributes in the section.
 */
(function () {
	'use strict';
	var P = window.cpLdProfile || { t: {} };
	var head = document.getElementById('cp-ld-photo');
	if (!head) return;

	var form = document.getElementById('your-profile');
	if (form) form.enctype = 'multipart/form-data';

	/* Gravatar / Custom Photo switch */
	var sel = document.querySelector('select[name="cp_ld_photo_source"]');
	if (sel) {
		var uploadRow = document.getElementById('cp-ld-profile-upload-row');
		var preview   = document.getElementById('cp-ld-profile-preview');
		var gravUrl   = head.getAttribute('data-gravatar');
		var customUrl = head.getAttribute('data-custom');
		var toggle = function () {
			if (sel.value === 'gravatar') {
				if (uploadRow) uploadRow.style.display = 'none';
				if (preview && gravUrl) { preview.src = gravUrl; preview.style.display = ''; }
			} else {
				if (uploadRow) uploadRow.style.display = '';
				if (preview && customUrl) { preview.src = customUrl; preview.style.display = ''; }
			}
		};
		toggle();
		sel.addEventListener('change', toggle);
	}

	/* Delete log entries (admins, own profile) */
	var data = document.getElementById('cp-ld-log-data');
	if (!data) return;
	var nonce = data.getAttribute('data-nonce');
	function post(body, ok, fail) {
		var xhr = new XMLHttpRequest();
		xhr.open('POST', P.ajaxUrl);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		xhr.onload = function () { if (xhr.status === 200) ok(); else fail(); };
		xhr.send(body + '&nonce=' + encodeURIComponent(nonce));
	}
	document.querySelectorAll('.cp-ld-delete-log-entry').forEach(function (btn) {
		btn.addEventListener('click', function () {
			if (!confirm(P.t.confirmOne)) return;
			var row = btn.closest('tr');
			btn.disabled = true; btn.textContent = '…';
			post('action=cp_ld_delete_log_entry&index=' + encodeURIComponent(btn.dataset.index),
				function () { row.remove(); },
				function () { btn.disabled = false; btn.textContent = P.t.delete; });
		});
	});
	var delAll = document.getElementById('cp-ld-delete-all-log');
	if (delAll) {
		delAll.addEventListener('click', function () {
			if (!confirm(P.t.confirmAll)) return;
			delAll.disabled = true; delAll.textContent = '…';
			post('action=cp_ld_delete_all_log_entries',
				function () { delAll.closest('div').remove(); },
				function () { delAll.disabled = false; delAll.textContent = P.t.deleteAll; });
		});
	}
})();
