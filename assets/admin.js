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
	// Stejný výpočet jako SWC_Vzhled::barva_textu(): bílá, nebo tmavá ikona podle kontrastu.
	function barvaTextu( hex ) {
		var m = /^#?([0-9a-f]{6})$/i.exec( hex || '' );
		if ( ! m ) { return '#ffffff'; }
		var c = [ 0, 2, 4 ].map( function ( i ) {
			var x = parseInt( m[ 1 ].substr( i, 2 ), 16 ) / 255;
			return x <= 0.03928 ? x / 12.92 : Math.pow( ( x + 0.055 ) / 1.055, 2.4 );
		} );
		var l = 0.2126 * c[ 0 ] + 0.7152 * c[ 1 ] + 0.0722 * c[ 2 ];
		return ( 1.05 / ( l + 0.05 ) ) >= ( ( l + 0.05 ) / 0.067 ) ? '#ffffff' : '#1d2433';
	}
	document.querySelectorAll( '[data-swc-nahled]' ).forEach( function ( el ) {
		el.addEventListener( 'input', function () {
			var co = el.getAttribute( 'data-swc-nahled' );
			if ( 'barva' === co ) { n.style.setProperty( '--swc-n', el.value ); n.style.setProperty( '--swc-nt', barvaTextu( el.value ) ); }
			if ( 'velikost' === co && el.checked ) { n.style.setProperty( '--swc-nv', el.value + 'px' ); }
			if ( 'tvar' === co && el.checked ) { n.classList.toggle( 'swc-nahled--hranaty', 'hranaty' === el.value ); }
		} );
	} );
} )();
