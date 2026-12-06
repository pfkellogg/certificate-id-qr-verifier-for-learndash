/* AIKellogg Certificate ID & QR Verifier: "My Certificates" (view, share, copy link, the group leader's tab and search). */
(function () {
	'use strict';
	var cfg = window.cpLdLearner || {};
	var t = cfg.i18n || {};

	function each(sel, root, fn) { Array.prototype.forEach.call((root || document).querySelectorAll(sel), fn); }

	each('.cp-ld-my', document, function (box) {
		var dlg = box.querySelector('.cp-ld-my__viewer');
		var opener = null;

		// The picture, large.
		box.addEventListener('click', function (e) {
			var pic = e.target.closest('.cp-ld-my__pic[data-view]');
			if (pic && dlg && dlg.showModal) {
				opener = pic;
				dlg.querySelector('img').src = pic.dataset.view;
				dlg.showModal();
			}
		});
		if (dlg) {
			dlg.addEventListener('click', function (e) {
				if (e.target === dlg || e.target.closest('.cp-ld-my__close')) dlg.close();
			});
			dlg.addEventListener('close', function () { if (opener) opener.focus(); });
		}

		// Tabs (Mine / My learners), with arrow keys.
		var tabs = box.querySelectorAll('[role=tab]');
		function pick(tab) {
			each('[role=tab]', box, function (b) {
				var on = b === tab;
				b.setAttribute('aria-selected', on ? 'true' : 'false');
				b.tabIndex = on ? 0 : -1;
				document.getElementById(b.getAttribute('aria-controls')).hidden = !on;
			});
			tab.focus();
		}
		each('[role=tab]', box, function (b, i) {
			b.addEventListener('click', function () { pick(b); });
			b.addEventListener('keydown', function (e) {
				if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
					e.preventDefault();
					pick(tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length]);
				}
			});
		});

		// Search (the group leader's tab).
		each('.cp-ld-my__search input', box, function (q) {
			var panel = q.closest('.cp-ld-my__panel');
			var shown = panel.querySelector('.cp-ld-my__shown');
			q.addEventListener('input', function () {
				var words = q.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
				var n = 0;
				each('.cp-ld-my__card', panel, function (c) {
					var hit = words.every(function (w) { return c.dataset.search.indexOf(w) !== -1; });
					c.hidden = !hit;
					if (hit) n++;
				});
				shown.textContent = words.length ? (t.showing || '%s').replace('%s', n) : '';
			});
		});

		// Share, and copy the verification page's link.
		each('.cp-ld-my__share', box, function (s) {
			var sw = s.querySelector('input');
			var copy = s.querySelector('.cp-ld-my__copy');
			var note = s.querySelector('.cp-ld-my__share-note');
			sw.addEventListener('change', function () {
				var want = sw.checked;
				sw.disabled = true;
				var fd = new FormData();
				fd.append('action', 'cp_ld_store_share');
				fd.append('nonce', cfg.nonce);
				fd.append('id', s.dataset.id);
				fd.append('public', want ? '1' : '');
				fetch(cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (j) {
						if (!j.success) throw new Error();
						copy.hidden = !want;
						note.textContent = want ? t.shared : t['private'];
					})
					.catch(function () {
						sw.checked = !want;
						note.textContent = t.failed;
					})
					.then(function () { sw.disabled = false; });
			});
			copy.addEventListener('click', function () {
				var link = copy.dataset.link;
				var done = function () {
					note.textContent = t.copied;
				};
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(link).then(done, function () { window.prompt('', link); });
				} else {
					window.prompt('', link); // eslint-disable-line no-alert
				}
			});
		});
	});
})();
