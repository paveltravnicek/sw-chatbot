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

/* Licence a využití: testovací okno (1 zpráva za 10 minut, nejvýš 3 denně). */
( function () {
	'use strict';
	var f = document.getElementById( 'swc-test' );
	if ( ! f ) { return; }
	var out = document.getElementById( 'swc-test-vysledek' );
	var info = document.getElementById( 'swc-test-info' );
	var pole = f.querySelector( 'textarea' );
	var btn = f.querySelector( 'button' );
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }
	// Stejné vykreslení jako ve widgetu: odstavce, odrážky a odkazy, nic jiného.
	function md( text ) {
		return String( text || '' ).replace( /\r/g, '' ).split( /\n{2,}/ ).map( function ( b ) {
			var radky = b.split( '\n' );
			var seznam = radky.every( function ( r ) { return /^\s*[-•*]\s+/.test( r ) || r.trim() === ''; } );
			function inl( s ) {
				s = esc( s );
				s = s.replace( /\[([^\]]{1,200})\]\((https?:\/\/[^\s)]{1,500})\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>' );
				return s.replace( /(^|[\s(])(https?:\/\/[^\s<)]{4,500})/g, '$1<a href="$2" target="_blank" rel="noopener">$2</a>' );
			}
			if ( seznam ) { return '<ul>' + radky.filter( function ( r ) { return r.trim() !== ''; } ).map( function ( r ) { return '<li>' + inl( r.replace( /^\s*[-•*]\s+/, '' ) ) + '</li>'; } ).join( '' ) + '</ul>'; }
			return '<p>' + radky.map( inl ).join( '<br>' ) + '</p>';
		} ).join( '' );
	}
	f.addEventListener( 'submit', function ( e ) {
		e.preventDefault();
		var dotaz = pole.value.trim();
		if ( ! dotaz ) { pole.focus(); return; }
		var d = new FormData();
		d.append( 'action', 'swc_test' );
		d.append( 'nonce', f.getAttribute( 'data-nonce' ) );
		d.append( 'dotaz', dotaz );
		btn.disabled = true; pole.disabled = true;
		info.textContent = 'Chatbot píše odpověď…';
		fetch( f.getAttribute( 'data-ajax' ), { method: 'POST', credentials: 'same-origin', body: d } )
			.then( function ( r ) { return r.json(); } )
			.then( function ( r ) {
				var html = '<div class="swc-test-m swc-test-m--u">' + esc( dotaz ) + '</div>';
				if ( r && r.ok ) {
					html += '<div class="swc-test-m swc-test-m--a">' + md( r.text ) + '</div>';
					if ( r.popisek ) { html += '<p class="swc-test-pozn">' + esc( r.popisek ) + '</p>'; }
					pole.value = '';
				} else {
					html += '<p class="swc-test-pozn swc-test-pozn--chyba">' + esc( ( r && r.hlaska ) || 'Nepodařilo se odeslat.' ) + '</p>';
				}
				out.innerHTML = html; out.hidden = false;
				var dalsi = ( r && r.dalsi ) || '';
				info.textContent = [ r && r.vyuziti, dalsi ].filter( Boolean ).join( ' ' );
				var lze = ! dalsi;
				btn.disabled = ! lze; pole.disabled = ! lze;
			} )
			.catch( function () {
				info.textContent = 'Spojení selhalo. Zkuste to prosím znovu.';
				btn.disabled = false; pole.disabled = false;
			} );
	} );
} )();

/* Změna / objednávka balíčku: dlaždice po obdobích, přepínač měsíčně / ročně a náhled od Agenta. */
( function () {
	var karta = document.getElementById( 'swc-zmena' );
	if ( ! karta ) { return; }
	var text = document.getElementById( 'swc-zmena-text' ), btn = document.getElementById( 'swc-zmena-btn' );
	var radia = karta.querySelectorAll( '.swc-tile-radio' );
	function vybrane() { for ( var i = 0; i < radia.length; i++ ) { if ( radia[ i ].checked && ! radia[ i ].disabled ) { return radia[ i ]; } } return null; }
	function ukaz() {
		var r = vybrane();
		text.textContent = r ? ( r.getAttribute( 'data-text' ) || '' ) : '';
		text.hidden = ! text.textContent;
		if ( btn ) { btn.disabled = ! r; }
		for ( var i = 0; i < radia.length; i++ ) { radia[ i ].closest( '.swc-tile' ).classList.toggle( 'is-selected', radia[ i ].checked && ! radia[ i ].disabled ); }
	}
	for ( var i = 0; i < radia.length; i++ ) { radia[ i ].addEventListener( 'change', ukaz ); }
	var tl = karta.querySelectorAll( '.swc-obd-btn' );
	for ( var k = 0; k < tl.length; k++ ) {
		tl[ k ].addEventListener( 'click', function () {
			var obd = this.getAttribute( 'data-obd' ), r = vybrane(), bal = r ? r.getAttribute( 'data-balicek' ) : '';
			for ( var j = 0; j < tl.length; j++ ) { tl[ j ].setAttribute( 'aria-pressed', tl[ j ] === this ? 'true' : 'false' ); }
			var mrizky = karta.querySelectorAll( '.swc-tiles' );
			for ( var m = 0; m < mrizky.length; m++ ) { mrizky[ m ].hidden = mrizky[ m ].getAttribute( 'data-obd' ) !== obd; }
			// Stejný balíček v druhém období zůstane vybraný (když to jde), jinak nic.
			if ( r ) { r.checked = false; }
			var cil = bal ? karta.querySelector( '.swc-tiles[data-obd="' + obd + '"] .swc-tile-radio[data-balicek="' + bal + '"]' ) : null;
			if ( cil && ! cil.disabled ) { cil.checked = true; }
			ukaz();
		} );
	}
	ukaz();
} )();

/* IČ v objednávce: jen číslice (i při vložení „IČO: 270 82 440“). */
( function () {
	var ic = document.getElementById( 'swc-obj-ico' );
	if ( ! ic ) { return; }
	ic.addEventListener( 'input', function () { var v = ic.value.replace( /\D/g, '' ).slice( 0, 8 ); if ( v !== ic.value ) { ic.value = v; } } );
} )();
