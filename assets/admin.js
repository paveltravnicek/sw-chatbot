/* Chatbot – administrace (bez knihoven). */
( function () {
	'use strict';
	// Počítadlo znaků u textových polí s omezenou délkou.
	document.querySelectorAll( '[data-swc-pocitadlo]' ).forEach( function ( el ) {
		var out = document.getElementById( el.getAttribute( 'data-swc-pocitadlo' ) );
		if ( ! out ) { return; }
		el.addEventListener( 'input', function () { out.textContent = el.value.length; } );
	} );
} )();

/* Znalosti: filtr seznamu stránek podle názvu a typu. */
( function () {
	'use strict';
	var hledat = document.querySelector( '[data-swc-filtr]' );
	var typ = document.querySelector( '[data-swc-filtr-typ]' );
	var seznam = hledat ? document.getElementById( hledat.getAttribute( 'data-swc-filtr' ) ) : null;
	if ( ! seznam ) { return; }
	var bezDiakritiky = function ( s ) {
		return s.toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	};
	var filtruj = function () {
		var q = bezDiakritiky( hledat.value.trim() );
		var t = typ ? typ.value : '';
		seznam.querySelectorAll( 'li[data-nazev]' ).forEach( function ( li ) {
			var ok = ( '' === q || li.getAttribute( 'data-nazev' ).indexOf( q ) !== -1 );
			if ( ok && 'vybrane' === t ) {
				ok = li.querySelector( 'input' ).checked;
			} else if ( ok && '' !== t ) {
				ok = li.getAttribute( 'data-typ' ) === t;
			}
			li.hidden = ! ok;
		} );
	};
	hledat.addEventListener( 'input', filtruj );
	if ( typ ) { typ.addEventListener( 'change', filtruj ); }
} )();

/* Vzhled: živý náhled ikony. */
( function () {
	'use strict';
	var n = document.getElementById( 'swc-nahled' );
	if ( ! n ) { return; }
	document.querySelectorAll( '[data-swc-nahled]' ).forEach( function ( el ) {
		el.addEventListener( 'input', function () {
			var co = el.getAttribute( 'data-swc-nahled' );
			if ( 'barva' === co ) { n.style.setProperty( '--swc-n', el.value ); }
			if ( 'velikost' === co && el.checked ) { n.style.setProperty( '--swc-nv', el.value + 'px' ); }
			if ( 'tvar' === co && el.checked ) { n.classList.toggle( 'swc-nahled--hranaty', 'hranaty' === el.value ); }
		} );
	} );
} )();
