/* Approval numbers box (course, quiz and group edit screens): "Add a row" copies the last row, emptied. */
(function () {
	'use strict';
	var btn = document.getElementById('cp-ld-approvals-add');
	if (!btn) return;
	btn.addEventListener('click', function () {
		var body = document.querySelector('#cp-ld-approvals tbody');
		if (!body || !body.rows.length) return;
		var row = body.rows[body.rows.length - 1].cloneNode(true);
		row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
		body.appendChild(row);
	});
})();
