/* Certificate layout chooser (class-layout.php): a picture of the certificate page where the QR code and the learner
 * photo are dragged into place. Positions are in millimetres from the page's top-left corner, like TCPDF's. */
( function () {
	'use strict';
	var cfg = window.cpLdLayout;
	var root = document.querySelector( '.cp-ld-layout' );
	if ( ! cfg || ! root ) {
		return;
	}
	var MARGIN = 10;
	var SIZES = { LETTER: [ 215.9, 279.4 ], A4: [ 210, 297 ] };
	var stage = root.querySelector( '.cp-ld-layout-stage' );
	var qrEl = root.querySelector( '.cp-ld-layout-qr' );
	var photoEl = root.querySelector( '.cp-ld-layout-photo' );
	var status = root.querySelector( '.cp-ld-layout-status' );
	var pageNote = root.querySelector( '.cp-ld-layout-page' );
	var inputs = {};
	root.querySelectorAll( '[data-k]' ).forEach( function ( el ) {
		inputs[ el.getAttribute( 'data-k' ) ] = el;
	} );
	qrEl.querySelector( '.cp-ld-layout-label' ).textContent = cfg.i18n.scan;
	photoEl.textContent = cfg.i18n.photo;
	if ( ! cfg.photoOn ) {
		root.classList.add( 'cp-ld-no-photo' );
	}

	// ---- LearnDash's own page size and direction (its "Certificate Options" box) ----
	function ldSelect( which ) {
		return document.getElementById( 'learndash_certificate_options_pdf_page_' + which );
	}
	function page() {
		var f = ldSelect( 'format' ), o = ldSelect( 'orientation' );
		var fmt = f && SIZES[ f.value ] ? f.value : 'LETTER';
		var portrait = o ? 'P' === o.value : false;
		var s = SIZES[ fmt ];
		return { fmt: fmt, portrait: portrait, w: portrait ? s[ 0 ] : s[ 1 ], h: portrait ? s[ 1 ] : s[ 0 ] };
	}
	function setLd( which, value ) {
		var el = ldSelect( which );
		if ( el && el.value !== value ) {
			el.value = value;
			el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
	}

	// ---- The featured image = the certificate's background ----
	function featuredUrl() {
		var wpData = window.wp && window.wp.data;
		if ( wpData && wpData.select( 'core/editor' ) ) {
			var id = wpData.select( 'core/editor' ).getEditedPostAttribute( 'featured_media' );
			if ( ! id ) {
				return '';
			}
			var m = wpData.select( 'core' ).getMedia( id );
			if ( m ) {
				var sz = m.media_details && m.media_details.sizes;
				return ( sz && sz.large && sz.large.source_url ) || m.source_url || '';
			}
			return null; // still loading
		}
		var img = document.querySelector( '#postimagediv img' );
		return img ? img.getAttribute( 'src' ) : '';
	}
	function setFeatured( id, thumbHtml ) {
		var wpData = window.wp && window.wp.data;
		if ( wpData && wpData.dispatch( 'core/editor' ) && wpData.select( 'core/editor' ) ) {
			wpData.dispatch( 'core/editor' ).editPost( { featured_media: id } );
			return;
		}
		var hidden = document.getElementById( '_thumbnail_id' );
		if ( hidden ) {
			hidden.value = id;
		}
		var box = document.querySelector( '#postimagediv .inside' );
		if ( box && thumbHtml ) {
			box.innerHTML = thumbHtml;
		}
	}

	// ---- Values ----
	function num( k ) {
		var v = parseFloat( inputs[ k ].value );
		return isNaN( v ) ? null : v;
	}
	function mode() {
		var r = root.querySelector( 'input[name="cp_ld_layout[mode]"]:checked' );
		return r ? r.value : 'auto';
	}
	function setMode( m ) {
		var r = root.querySelector( 'input[name="cp_ld_layout[mode]"][value="' + m + '"]' );
		if ( r ) {
			r.checked = true;
		}
		root.setAttribute( 'data-mode', m );
	}
	function below() { // room the label (and the link) take under the QR code, as draw_on_pdf() prints them
		return inputs.show_url.checked ? 14 : 9;
	}
	function auto( p ) { // the same corners draw_on_pdf() uses when nothing is set
		var q = num( 'qr_size' ) || 32, ph = num( 'photo_size' ) || 24;
		return {
			qr_x: p.w - MARGIN - q,
			qr_y: p.h - MARGIN - q - below(),
			photo_x: MARGIN,
			photo_y: p.h - MARGIN - ph,
		};
	}
	function round( v ) {
		return Math.round( v * 10 ) / 10;
	}
	function clamp( k, v, p ) {
		var isQr = 0 === k.indexOf( 'qr' );
		var size = ( isQr ? num( 'qr_size' ) : num( 'photo_size' ) ) || 24;
		var max = /_x$/.test( k ) ? p.w - size : p.h - size - ( isQr ? below() : 0 );
		return round( Math.min( Math.max( v, 0 ), Math.max( max, 0 ) ) );
	}
	function fillEmpty( p ) {
		var a = auto( p );
		Object.keys( a ).forEach( function ( k ) {
			if ( null === num( k ) ) {
				inputs[ k ].value = round( a[ k ] );
			}
		} );
	}

	// ---- Drawing ----
	var lastBg, pending = null; // pending: a starting point's background, shown until the featured image changes to it
	function draw() {
		var p = page();
		var W = stage.parentNode.clientWidth;
		var scale = Math.min( Math.min( W, 640 ) / p.w, 560 / p.h ); // px per mm; a portrait page fits on the screen
		stage.style.width = p.w * scale + 'px';
		stage.style.height = p.h * scale + 'px';
		var bg = featuredUrl();
		if ( pending ) {
			if ( null !== bg && bg && bg !== pending.was ) {
				pending = null;
			} else {
				bg = pending.url;
			}
		}
		if ( null !== bg && bg !== lastBg ) {
			stage.style.backgroundImage = bg ? 'url("' + bg + '")' : '';
			stage.classList.toggle( 'cp-ld-no-bg', ! bg );
			lastBg = bg;
		}
		var a = auto( p );
		var custom = 'custom' === mode();
		function pos( k ) {
			var v = custom ? num( k ) : null;
			return null === v ? a[ k ] : v;
		}
		var qs = num( 'qr_size' ) || 32, ps = num( 'photo_size' ) || 24;
		place( qrEl, pos( 'qr_x' ), pos( 'qr_y' ), qs, scale );
		qrEl.querySelector( '.cp-ld-layout-qr-box' ).style.height = qs * scale + 'px';
		qrEl.querySelector( '.cp-ld-layout-label' ).style.fontSize = Math.max( 8, 3.5 * scale ) + 'px';
		qrEl.querySelector( '.cp-ld-layout-url' ).style.display = inputs.show_url.checked ? '' : 'none';
		qrEl.querySelector( '.cp-ld-layout-url' ).style.fontSize = Math.max( 7, 2.5 * scale ) + 'px';
		place( photoEl, pos( 'photo_x' ), pos( 'photo_y' ), ps, scale );
		photoEl.style.height = ps * scale + 'px';
		pageNote.textContent = ( 'A4' === p.fmt ? 'A4' : 'Letter' ) + ', ' + ( p.portrait ? 'portrait' : 'landscape' ) +
			' (' + round( p.w ) + ' × ' + round( p.h ) + ' mm). ' +
			( bg ? '' : 'No featured image yet: the background shows here once there is one.' );
		stage.dataset.scale = scale;
	}
	function place( el, x, y, size, scale ) {
		el.style.left = x * scale + 'px';
		el.style.top = y * scale + 'px';
		el.style.width = size * scale + 'px';
	}

	// ---- Dragging and arrow keys ----
	function move( item, dx, dy ) {
		var p = page();
		if ( 'custom' !== mode() ) {
			setMode( 'custom' );
		}
		fillEmpty( p );
		var kx = item + '_x', ky = item + '_y';
		inputs[ kx ].value = clamp( kx, num( kx ) + dx, p );
		inputs[ ky ].value = clamp( ky, num( ky ) + dy, p );
		draw();
	}
	[ qrEl, photoEl ].forEach( function ( el ) {
		var item = el.getAttribute( 'data-item' );
		var start = null;
		el.addEventListener( 'pointerdown', function ( e ) {
			e.preventDefault();
			el.setPointerCapture( e.pointerId );
			el.focus();
			start = { x: e.clientX, y: e.clientY };
			el.classList.add( 'is-dragging' );
		} );
		el.addEventListener( 'pointermove', function ( e ) {
			if ( ! start ) {
				return;
			}
			var s = parseFloat( stage.dataset.scale ) || 1;
			var dx = ( e.clientX - start.x ) / s, dy = ( e.clientY - start.y ) / s;
			if ( Math.abs( dx ) < 0.1 && Math.abs( dy ) < 0.1 ) {
				return;
			}
			start = { x: e.clientX, y: e.clientY };
			move( item, dx, dy );
		} );
		function end() {
			start = null;
			el.classList.remove( 'is-dragging' );
		}
		el.addEventListener( 'pointerup', end );
		el.addEventListener( 'pointercancel', end );
		el.addEventListener( 'keydown', function ( e ) {
			var step = e.shiftKey ? 5 : 1;
			var d = { ArrowLeft: [ -step, 0 ], ArrowRight: [ step, 0 ], ArrowUp: [ 0, -step ], ArrowDown: [ 0, step ] }[ e.key ];
			if ( d ) {
				e.preventDefault();
				move( item, d[ 0 ], d[ 1 ] );
			}
		} );
	} );

	// ---- Fields ----
	Object.keys( inputs ).forEach( function ( k ) {
		inputs[ k ].addEventListener( 'input', function () {
			if ( /_(x|y)$/.test( k ) && 'custom' !== mode() ) {
				setMode( 'custom' );
				fillEmpty( page() );
			}
			draw();
		} );
		inputs[ k ].addEventListener( 'change', function () {
			if ( /_(x|y)$/.test( k ) && null !== num( k ) ) {
				inputs[ k ].value = clamp( k, num( k ), page() );
			}
			draw();
		} );
	} );
	root.querySelectorAll( 'input[name="cp_ld_layout[mode]"]' ).forEach( function ( r ) {
		r.addEventListener( 'change', function () {
			root.setAttribute( 'data-mode', mode() );
			if ( 'custom' === mode() ) {
				fillEmpty( page() );
			}
			draw();
		} );
	} );

	// ---- Starting points ----
	root.querySelectorAll( '.cp-ld-layout-preset' ).forEach( function ( b ) {
		b.addEventListener( 'click', function () {
			var key = b.getAttribute( 'data-preset' ), pr = cfg.presets[ key ];
			setLd( 'format', 'LETTER' );
			setLd( 'orientation', pr.orientation );
			[ 'qr_x', 'qr_y', 'qr_size', 'photo_x', 'photo_y', 'photo_size' ].forEach( function ( k ) {
				inputs[ k ].value = pr[ k ];
			} );
			inputs.show_url.checked = false;
			setMode( 'custom' );
			pending = { url: pr.url, was: featuredUrl() }; // shown at once, before the Media Library copy is made
			draw();
			status.textContent = cfg.i18n.working;
			var body = new FormData();
			body.append( 'action', 'cp_ld_layout_background' );
			body.append( 'nonce', cfg.nonce );
			body.append( 'preset', key );
			var post = document.getElementById( 'post_ID' );
			if ( post ) {
				body.append( 'post', post.value );
			}
			fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( j ) {
					if ( ! j || ! j.success ) {
						throw new Error( 'failed' );
					}
					setFeatured( j.data.id, j.data.thumb );
					status.textContent = cfg.i18n.done;
				} )
				.catch( function () {
					pending = null;
					draw();
					status.textContent = cfg.i18n.failed;
				} );
		} );
	} );

	// Redraw when LearnDash's page settings or the featured image change, and when the box is resized.
	[ 'format', 'orientation' ].forEach( function ( w ) {
		var el = ldSelect( w );
		if ( el ) {
			el.addEventListener( 'change', draw );
		}
	} );
	window.addEventListener( 'resize', draw );
	setInterval( function () {
		draw();
	}, 1000 );
	if ( 'custom' === mode() ) {
		fillEmpty( page() );
	}
	draw();
}() );
