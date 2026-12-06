/* AIKellogg Certificate ID & QR Verifier: the "My Certificates" block in the editor (the page shows the list). */
(function (blocks, el, be, i18n) {
	'use strict';
	var __ = i18n.__;
	var D = 'aikellogg-certificate-id-qr-verifier-for-learndash';
	function edit() {
		return el.createElement(
			'div',
			be.useBlockProps({ className: 'cp-ld-my-placeholder', style: { border: '1px dashed #949494', borderRadius: '8px', padding: '24px', textAlign: 'center' } }),
			el.createElement('strong', null, __('My Certificates', D)),
			el.createElement('p', { style: { margin: '8px 0 0', fontSize: '14px' } }, __('Each learner sees their own certificates here: view, download and share. Group leaders also see their learners\'.', D))
		);
	}
	var base = { apiVersion: 3, edit: edit, save: function () { return null; } };
	blocks.registerBlockType('cp-ld/my-certificates', Object.assign({}, base, { title: __('My Certificates', D), icon: 'awards', category: 'widgets' }));
	if (!blocks.getBlockType('cert-library-ld/library')) {
		blocks.registerBlockType('cert-library-ld/library', Object.assign({}, base, { title: __('My Certificates', D), icon: 'awards', category: 'widgets', supports: { inserter: false } }));
	}
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.i18n);
