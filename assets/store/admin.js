/* AIKellogg Certificate ID & QR Verifier: the Certificate Store page (view, email, delete). */
(function () {
	'use strict';
	var cfg = window.cpLdStore || {};
	var t = cfg.i18n || {};
	var viewer = document.getElementById('cp-ld-store-viewer');
	var mail = document.getElementById('cp-ld-store-mail');
	var current = 0;
	var opener = null;

	function post(data) {
		var fd = new FormData();
		fd.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (k) {
			[].concat(data[k]).forEach(function (v) { fd.append(Array.isArray(data[k]) ? k + '[]' : k, v); });
		});
		return fetch(cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
	}

	function open(dlg, from) {
		opener = from || null;
		dlg.showModal();
	}
	function close(dlg) {
		dlg.close();
	}
	[viewer, mail].forEach(function (dlg) {
		if (!dlg) return;
		dlg.addEventListener('click', function (e) {
			if (e.target === dlg || e.target.closest('[data-close]')) close(dlg);
		});
		dlg.addEventListener('close', function () { if (opener) opener.focus(); });
	});

	document.addEventListener('click', function (e) {
		var pic = e.target.closest('.cp-ld-store-pic[data-view]');
		if (pic && viewer) {
			viewer.querySelector('img').src = pic.dataset.view;
			viewer.querySelector('h2').textContent = pic.dataset.title || '';
			open(viewer, pic);
			return;
		}
		var btn = e.target.closest('.cp-ld-store-email');
		if (btn && mail) {
			startMail(btn);
			return;
		}
		var del = e.target.closest('.cp-ld-store-delete');
		if (del) {
			// eslint-disable-next-line no-alert
			if (!window.confirm(t.confirm)) return;
			del.disabled = true;
			post({ action: 'cp_ld_store_delete', id: del.dataset.id }).then(function (j) {
				if (!j.success) throw new Error();
				var tr = del.closest('tr');
				tr.classList.add('is-removed');
				setTimeout(function () { tr.remove(); }, 300);
			}).catch(function () { del.disabled = false; });
		}
	});

	// A picture the browser just made: the cell becomes a viewer button.
	document.addEventListener('cp-ld-picture', function (e) {
		var el = e.target;
		if (!el.classList.contains('cp-ld-store-pic')) return;
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'cp-ld-store-pic';
		b.dataset.view = e.detail.url;
		var row = el.closest('tr');
		b.dataset.title = row ? row.querySelector('strong').textContent : '';
		b.appendChild(el.querySelector('img'));
		el.replaceWith(b);
	});

	function startMail(btn) {
		current = btn.dataset.id;
		var people = mail.querySelector('.cp-ld-mail-people');
		var status = mail.querySelector('.cp-ld-mail-status');
		mail.querySelector('.cp-ld-mail-what').textContent = btn.dataset.name + ' · ' + btn.dataset.title;
		mail.querySelector('[name=other]').value = '';
		mail.querySelector('[name=message]').value = '';
		status.textContent = '';
		status.className = 'cp-ld-mail-status';
		people.textContent = t.loading;
		mail.querySelector('[type=submit]').disabled = false;
		open(mail, btn);
		post({ action: 'cp_ld_store_recipients', id: current }).then(function (j) {
			people.textContent = '';
			(j.data || []).forEach(function (p) {
				var l = document.createElement('label');
				var c = document.createElement('input');
				c.type = 'checkbox';
				c.name = 'to';
				c.value = p.email;
				c.checked = !!p.on;
				l.appendChild(c);
				var s = document.createElement('span');
				s.textContent = p.label;
				var em = document.createElement('small');
				em.textContent = p.email;
				s.appendChild(em);
				l.appendChild(s);
				people.appendChild(l);
			});
		});
	}

	if (mail) {
		mail.querySelector('form').addEventListener('submit', function (e) {
			e.preventDefault();
			var to = [].map.call(mail.querySelectorAll('[name=to]:checked'), function (c) { return c.value; });
			var other = mail.querySelector('[name=other]').value.trim();
			var status = mail.querySelector('.cp-ld-mail-status');
			if (!to.length && !other) {
				status.textContent = t.pick;
				status.className = 'cp-ld-mail-status is-error';
				return;
			}
			var send = mail.querySelector('[type=submit]');
			send.disabled = true;
			status.textContent = t.sending;
			status.className = 'cp-ld-mail-status';
			post({ action: 'cp_ld_store_send', id: current, to: to, other: other, message: mail.querySelector('[name=message]').value })
				.then(function (j) {
					if (!j.success) throw new Error(j.data);
					status.textContent = t.sent;
					status.className = 'cp-ld-mail-status is-ok';
					setTimeout(function () { close(mail); }, 900);
				})
				.catch(function (err) {
					status.textContent = (err && err.message) || t.notSent;
					status.className = 'cp-ld-mail-status is-error';
					send.disabled = false;
				});
		});
	}
})();
