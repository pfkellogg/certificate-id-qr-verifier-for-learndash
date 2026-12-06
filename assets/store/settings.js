/* AIKellogg Certificate ID & QR Verifier: the Certificate store settings tab. The big switch shows the rest; the
 * email switch turns its "send it to" choices on and off. */
(function () {
	'use strict';
	var on = document.getElementById('cp-ld-store-enabled');
	var more = document.querySelector('.cp-ld-store-more');
	var hero = document.querySelector('.cp-ld-store-hero');
	var mail = document.getElementById('cp-ld-store-email');
	var who = document.querySelector('.cp-ld-store-who');
	if (on && more) {
		on.addEventListener('change', function () {
			more.hidden = !on.checked;
			var paused = !!document.querySelector('.cp-ld-store-paused');
			hero.classList.toggle('cp-ld-mode--required', on.checked && !paused);
			hero.classList.toggle('cp-ld-store-hero--off', !on.checked || paused);
		});
	}
	if (mail && who) {
		mail.addEventListener('change', function () { who.disabled = !mail.checked; });
	}
})();
