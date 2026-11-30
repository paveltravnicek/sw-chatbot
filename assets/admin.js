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
