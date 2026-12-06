/* AIKellogg Certificate ID & QR Verifier: pictures for certificates the server couldn't make one for (no PHP Imagick).
 * Each element with data-cp-ld-make (in the Certificate Store, and ones added later) gets its PDF's first page drawn
 * with pdf.js in this browser, sent once, and replaced by the picture. One at a time. */
(function () {
	'use strict';
	var cfg = window.cpLdStoreImages || {};
	var queue = [];
	var busy = false;
	var pdfjs = null;

	function lib() {
		if (pdfjs) return Promise.resolve(pdfjs);
		return import(cfg.pdfjs).then(function (m) {
			m.GlobalWorkerOptions.workerSrc = cfg.worker;
			pdfjs = m;
			return m;
		});
	}

	function take(root) {
		var list = (root.querySelectorAll ? root : document).querySelectorAll('[data-cp-ld-make]:not([data-cp-ld-queued])');
		Array.prototype.forEach.call(list, function (el) {
			el.setAttribute('data-cp-ld-queued', '1');
			queue.push(el);
		});
		next();
	}

	function next() {
		if (busy || !queue.length) return;
		busy = true;
		var el = queue.shift();
		make(el).catch(function (e) {
			el.removeAttribute('aria-busy');
			el.classList.remove('is-making');
			el.title = String((e && e.message) || e);
		}).then(function () {
			busy = false;
			next();
		});
	}

	function make(el) {
		el.setAttribute('aria-busy', 'true');
		el.classList.add('is-making');
		el.title = cfg.making;
		var task;
		return lib().then(function (m) {
			task = m.getDocument({ url: el.dataset.pdf, withCredentials: true, standardFontDataUrl: cfg.fonts });
			return task.promise;
		}).then(function (doc) {
			return doc.getPage(1);
		}).then(function (page) {
			var one = page.getViewport({ scale: 1 });
			var vp = page.getViewport({ scale: Math.min(4, 2200 / one.width) });
			var canvas = document.createElement('canvas');
			canvas.width = Math.round(vp.width);
			canvas.height = Math.round(vp.height);
			var ctx = canvas.getContext('2d');
			ctx.fillStyle = '#fff';
			ctx.fillRect(0, 0, canvas.width, canvas.height);
			return page.render({ canvasContext: ctx, viewport: vp }).promise.then(function () {
				task.destroy();
				return new Promise(function (ok) { canvas.toBlob(ok, 'image/jpeg', 0.9); });
			});
		}).then(function (blob) {
			var fd = new FormData();
			fd.append('action', 'cp_ld_store_image');
			fd.append('nonce', cfg.nonce);
			fd.append('id', el.dataset.cpLdMake);
			fd.append('image', blob, 'certificate.jpg');
			return fetch(cfg.ajax, { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json(); });
		}).then(function (j) {
			if (!j || !j.success) throw new Error((j && j.data) || 'Not saved');
			var img = document.createElement('img');
			img.src = j.data.url;
			img.alt = el.getAttribute('data-alt') || '';
			img.className = el.getAttribute('data-img-class') || 'cp-ld-store-thumb';
			img.loading = 'lazy';
			el.removeAttribute('data-cp-ld-make');
			el.removeAttribute('aria-busy');
			el.classList.remove('is-making');
			el.title = '';
			el.innerHTML = '';
			el.appendChild(img);
			if (el.dataset.href !== undefined) el.dataset.href = j.data.url;
			el.dispatchEvent(new CustomEvent('cp-ld-picture', { bubbles: true, detail: { url: j.data.url } }));
		});
	}

	function start() {
		take(document);
		new MutationObserver(function (list) {
			list.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) take(n); }); });
		}).observe(document.body, { childList: true, subtree: true });
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
