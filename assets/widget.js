/*! Chatbot (Smart Websites) – widget na webu.
 * Žije ve vlastním shadow DOM, takže mu styly webu nic nerozbijí a on nerozbije web.
 * Bez knihoven. Bublina sedí 15 px od spodního a bočního okraje.
 */
( function () {
	'use strict';
	if ( window.__swcWidget || ! window.SWChatbot ) { return; }
	window.__swcWidget = true;

	var CFG = window.SWChatbot;
	var T = CFG.texty || {};
	var KLIC = 'swc:v1';
	var VLEVO = CFG.pozice === 'vlevo';
	var V = CFG.velikost === 64 ? 64 : 48;

	/* ── Stav (sessionStorage – jen pohodlí, bez něj widget funguje taky) ── */
	function noveId() { var a = new Uint8Array( 8 ); try { crypto.getRandomValues( a ); } catch ( e ) { for ( var i = 0; i < 8; i++ ) { a[ i ] = Math.random() * 256; } } return Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' ); }
	var st = { zpravy: [], otevreno: false, nevim: 0, konv: '' };
	try { var ul = JSON.parse( sessionStorage.getItem( KLIC ) || 'null' ); if ( ul && typeof ul === 'object' ) { st = Object.assign( st, ul ); } } catch ( e ) {}
	if ( ! /^[a-f0-9]{16}$/.test( st.konv || '' ) ) { st.konv = noveId(); }
	function uloz() { try { sessionStorage.setItem( KLIC, JSON.stringify( { zpravy: st.zpravy.slice( -60 ), otevreno: st.otevreno, nevim: st.nevim, konv: st.konv } ) ); } catch ( e ) {} }
	function stranka() { return location.href.split( '#' )[ 0 ].slice( 0, 300 ); }

	var token = '', rezim = '', ceka = false;

	/* ── Pomocníci ── */
	function el( tag, attrs, deti ) {
		var n = document.createElement( tag );
		if ( attrs ) {
			for ( var k in attrs ) {
				if ( k === 'text' ) { n.textContent = attrs[ k ]; }
				else if ( k === 'html' ) { n.innerHTML = attrs[ k ]; }
				else if ( k.indexOf( 'on' ) === 0 ) { n.addEventListener( k.slice( 2 ), attrs[ k ] ); }
				else { n.setAttribute( k, attrs[ k ] ); }
			}
		}
		( deti || [] ).forEach( function ( d ) { if ( d ) { n.appendChild( typeof d === 'string' ? document.createTextNode( d ) : d ); } } );
		return n;
	}
	function esc( s ) { return String( s ).replace( /[&<>"']/g, function ( c ) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ c ]; } ); }

	/* Odkaz jen na tento web – cizí adresy se vykreslí jako text. */
	function nasOdkaz( u ) {
		try { var a = new URL( u, location.href ); return a.hostname.replace( /^www\./, '' ) === location.hostname.replace( /^www\./, '' ) && /^https?:$/.test( a.protocol ); } catch ( e ) { return false; }
	}

	/* Odpověď bota: prostý text s odkazy [text](url) a holými URL a s odrážkami „- “. Nic jiného se nevykreslí. */
	function md( text ) {
		var bloky = String( text || '' ).replace( /\r/g, '' ).split( /\n{2,}/ );
		return bloky.map( function ( b ) {
			var radky = b.split( '\n' );
			var seznam = radky.every( function ( r ) { return /^\s*[-•*]\s+/.test( r ) || r.trim() === ''; } );
			function inl( s ) {
				s = esc( s );
				s = s.replace( /\[([^\]]{1,200})\]\((https?:\/\/[^\s)]{1,500})\)/g, function ( _, t, u ) {
					return nasOdkaz( u ) ? '<a href="' + u + '">' + t + '</a>' : t;
				} );
				s = s.replace( /(^|[\s(])(https?:\/\/[^\s<)]{4,500})/g, function ( _, p, u ) {
					var konec = u.match( /[.,;:!?]+$/ ); var k = konec ? konec[ 0 ] : ''; if ( k ) { u = u.slice( 0, -k.length ); }
					return nasOdkaz( u ) ? p + '<a href="' + u + '">' + u.replace( /^https?:\/\/(www\.)?/, '' ) + '</a>' + k : p + k;
				} );
				return s;
			}
			if ( seznam ) { return '<ul>' + radky.filter( function ( r ) { return r.trim() !== ''; } ).map( function ( r ) { return '<li>' + inl( r.replace( /^\s*[-•*]\s+/, '' ) ) + '</li>'; } ).join( '' ) + '</ul>'; }
			return '<p>' + radky.map( inl ).join( '<br>' ) + '</p>';
		} ).join( '' );
	}

	function api( akce, data ) {
		return fetch( CFG.ajax + '?action=swc_' + akce, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify( data || {} )
		} ).then( function ( r ) { return r.json().catch( function () { return { ok: false }; } ); } );
	}

	/* ── Vzhled ── */
	var strana = VLEVO ? 'left' : 'right';
	var CSS = [
		':host{all:initial;font-family:inherit;--c:' + CFG.barva + ';--ct:' + CFG.barvaText + ';--ink:#1d2433;--mut:#5d6675;--line:#e4e8ef;--bg:#f4f6f9;}',
		'*,*::before,*::after{box-sizing:border-box;font-family:inherit}',
		'.launch{position:fixed;' + strana + ':15px;bottom:15px;z-index:9999990;width:' + V + 'px;height:' + V + 'px;border-radius:' + ( CFG.tvar === 'hranaty' ? '12px' : '50%' ) + ';border:0;cursor:pointer;background:var(--c);color:var(--ct);box-shadow:0 6px 18px rgba(16,24,40,.22);display:flex;align-items:center;justify-content:center;transition:transform .15s}',
		'.launch:hover{transform:scale(1.05)}.launch:focus-visible{outline:3px solid #fff;outline-offset:2px;box-shadow:0 0 0 6px var(--c)}',
		'.launch svg{width:' + Math.round( V / 2 ) + 'px;height:' + Math.round( V / 2 ) + 'px}',
		'.panel{position:fixed;' + strana + ':15px;bottom:' + ( V + 27 ) + 'px;z-index:9999991;width:384px;max-width:calc(100vw - 24px);height:600px;max-height:calc(100vh - ' + ( V + 60 ) + 'px);background:#fff;color:var(--ink);border-radius:18px;box-shadow:0 18px 50px rgba(16,24,40,.25);display:flex;flex-direction:column;overflow:hidden;font-size:15px;line-height:1.5}',
		'.panel[hidden]{display:none}',
		'.head{background:var(--c);color:var(--ct);padding:14px 10px 14px 18px;display:flex;align-items:center;gap:6px}',
		'.head__t{flex:1;min-width:0}.head__n{font-weight:700;font-size:16px;line-height:1.3}.head__s{font-size:12.5px;opacity:.9}',
		'.ib{background:transparent;border:0;color:inherit;height:34px;min-width:34px;padding:0 8px;border-radius:10px;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:6px;font-size:13px;font-weight:600}',
		'.ib[hidden]{display:none}.ib:hover{background:rgba(255,255,255,.16)}.ib:focus-visible{outline:2px solid currentColor;outline-offset:1px}.ib svg{width:18px;height:18px}',
		'.body{flex:1;overflow-y:auto;padding:16px;background:var(--bg);display:flex;flex-direction:column;gap:10px}',
		'.m{max-width:86%;padding:10px 13px;border-radius:14px;word-wrap:break-word;overflow-wrap:anywhere}',
		'.m p{margin:0 0 .55em}.m p:last-child{margin-bottom:0}.m ul{margin:.2em 0 .55em;padding-left:1.15em}.m li{margin:.15em 0}',
		'.m a{color:var(--c);text-decoration:underline;text-underline-offset:2px}',
		'.m--a{background:#fff;border:1px solid var(--line);align-self:flex-start;border-bottom-left-radius:5px}',
		'.m--u{background:var(--c);color:var(--ct);align-self:flex-end;border-bottom-right-radius:5px;white-space:pre-wrap}',
		'.m--info{align-self:center;background:transparent;color:var(--mut);font-size:13px;text-align:center;padding:2px 8px}',
		'.nabidka{align-self:flex-start;display:flex;flex-wrap:wrap;gap:8px;align-items:center;font-size:13.5px;color:var(--mut);margin:-2px 0 2px 2px}',
		'.dots{align-self:flex-start;background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;display:flex;gap:5px}',
		'.dots i{width:7px;height:7px;border-radius:50%;background:#98a2b3;animation:b 1.2s infinite ease-in-out}.dots i:nth-child(2){animation-delay:.15s}.dots i:nth-child(3){animation-delay:.3s}',
		'@keyframes b{0%,80%,100%{opacity:.35;transform:translateY(0)}40%{opacity:1;transform:translateY(-3px)}}',
		'.foot{border-top:1px solid var(--line);padding:10px 12px 8px;background:#fff}',
		'.row{display:flex;gap:8px;align-items:flex-end}',
		'textarea,input[type=text],input[type=email]{width:100%;border:1px solid #c9cfd9;border-radius:12px;padding:10px 12px;font-size:16px;color:var(--ink);background:#fff;resize:none;line-height:1.4;outline:none;-webkit-text-size-adjust:100%}',
		'textarea:focus,input:focus{border-color:var(--c);box-shadow:0 0 0 3px color-mix(in srgb,var(--c) 22%,transparent)}',
		'.send{flex:none;width:42px;height:42px;border-radius:12px;border:0;background:var(--c);color:var(--ct);cursor:pointer;display:inline-flex;align-items:center;justify-content:center}',
		'.send:disabled{opacity:.5;cursor:default}.send svg{width:18px;height:18px}.send:focus-visible{outline:3px solid var(--c);outline-offset:2px}',
		'.note{font-size:11.5px;color:var(--mut);margin:6px 2px 0;line-height:1.35}.note a{color:inherit}',
		'.form{display:flex;flex-direction:column;gap:9px;padding:2px 0}',
		'.form label{font-size:13px;font-weight:600;color:var(--ink);display:block;margin-bottom:3px}',
		'.form .souhlas{display:flex;gap:8px;align-items:flex-start;font-weight:400;font-size:12.5px;color:var(--mut);line-height:1.4}',
		'.form .souhlas input{margin-top:2px;flex:none;width:16px;height:16px;accent-color:var(--c)}',
		'.form .hp{position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden}',
		'.btn{border:0;border-radius:12px;background:var(--c);color:var(--ct);font-weight:700;font-size:15px;padding:11px 16px;cursor:pointer}',
		'.btn:disabled{opacity:.6;cursor:default}.btn:focus-visible,.btn2:focus-visible{outline:3px solid var(--c);outline-offset:2px}',
		'.btn2{background:#fff;color:var(--c);border:1px solid var(--line);border-radius:12px;padding:7px 12px;font-weight:600;font-size:13.5px;cursor:pointer}',
		'.btn2:hover{border-color:var(--c)}',
		'.err{color:#b42318;font-size:13px}',
		'.notice{background:color-mix(in srgb,var(--c) 9%,#fff);border:1px solid color-mix(in srgb,var(--c) 25%,#fff);border-radius:12px;padding:10px 12px;font-size:14px;margin-bottom:4px}',
		'.panel.is-form .foot{flex:1 1 auto;overflow-y:auto}',
		'.panel.is-form .body{flex:0 1 auto;max-height:34%}',
		'.panel.is-form.no-hist .body{display:none}',
		'@media (max-width:480px){.panel{left:0;right:0;bottom:0;width:100vw;max-width:100vw;height:100%;max-height:100%;border-radius:0}}',
		'@media (prefers-reduced-motion:reduce){.dots i{animation:none}.launch{transition:none}}'
	].join( '\n' );

	var IKONY = {
		chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.4A8 8 0 1 1 21 12z"/></svg>',
		x: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
		nova: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7"/><path d="M3 4v5h5"/></svg>',
		mail: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>',
		send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>'
	};

	/* ── Sestavení ── */
	var host = el( 'div', { id: 'swc-chat-host' } );
	var root = host.attachShadow ? host.attachShadow( { mode: 'open' } ) : host;
	root.appendChild( el( 'style', { text: CSS } ) );

	var nazev = T.nazev || 'Asistent';
	var launch = el( 'button', { 'class': 'launch', type: 'button', 'aria-label': 'Otevřít chat – ' + nazev, 'aria-expanded': 'false', html: IKONY.chat } );
	var panel = el( 'div', { 'class': 'panel', role: 'dialog', 'aria-label': nazev, hidden: '' } );
	var hlavickaNapsat = CFG.formular !== 'zjistit';
	var btnNapsat = el( 'button', { 'class': 'ib', type: 'button', title: T.napsat, 'aria-label': T.napsat, html: IKONY.mail } );
	var btnNova = el( 'button', { 'class': 'ib', type: 'button', title: 'Nová konverzace', 'aria-label': 'Nová konverzace', html: IKONY.nova } );
	var btnZavrit = el( 'button', { 'class': 'ib', type: 'button', title: 'Zavřít', 'aria-label': 'Zavřít chat', html: IKONY.x } );
	btnNapsat.hidden = true;
	var stavText = el( 'div', { 'class': 'head__s', text: T.podnadpis } );
	panel.appendChild( el( 'div', { 'class': 'head' }, [
		el( 'div', { 'class': 'head__t' }, [ el( 'div', { 'class': 'head__n', text: nazev } ), stavText ] ),
		hlavickaNapsat ? btnNapsat : null, btnNova, btnZavrit
	] ) );
	var body = el( 'div', { 'class': 'body', 'aria-live': 'polite' } );
	panel.appendChild( body );
	var foot = el( 'div', { 'class': 'foot' } );
	panel.appendChild( foot );
	root.appendChild( launch );
	root.appendChild( panel );

	var vstup = el( 'textarea', { rows: '1', placeholder: T.placeholder, 'aria-label': T.placeholder, maxlength: '500' } );
	var btnSend = el( 'button', { 'class': 'send', type: 'button', 'aria-label': 'Odeslat', html: IKONY.send } );
	var poznamka = el( 'p', { 'class': 'note' } );
	poznamka.textContent = T.ai_upozorneni || '';
	if ( CFG.zasady ) { poznamka.appendChild( document.createTextNode( ' ' ) ); poznamka.appendChild( el( 'a', { href: CFG.zasady, target: '_blank', rel: 'noopener', text: 'Zásady ochrany osobních údajů' } ) ); }
	var chatFoot = el( 'div', {}, [ el( 'div', { 'class': 'row' }, [ vstup, btnSend ] ), poznamka ] );

	function dolu() { body.scrollTop = body.scrollHeight; }

	function bublina( z ) {
		if ( z.r === 'u' ) { return el( 'div', { 'class': 'm m--u', text: z.t } ); }
		if ( z.r === 'i' ) { return el( 'div', { 'class': 'm m--info', text: z.t } ); }
		return el( 'div', { 'class': 'm m--a', html: md( z.t ) } );
	}

	function nabidka( text ) {
		var b = el( 'button', { 'class': 'btn2', type: 'button', text: T.napsat } );
		b.addEventListener( 'click', function () { formular( '', koncept() ); } );
		return el( 'div', { 'class': 'nabidka' }, [ text ? el( 'span', { text: text } ) : null, b ] );
	}

	function vykresli() {
		body.innerHTML = '';
		body.appendChild( bublina( { r: 'a', t: T.uvitani } ) );
		st.zpravy.forEach( function ( z, i ) {
			body.appendChild( bublina( z ) );
			if ( z.nab && i === st.zpravy.length - 1 && rezim === 'chat' ) { body.appendChild( nabidka( z.r === 'a' && z.nevim ? T.nevim : '' ) ); }
		} );
		if ( ceka ) { body.appendChild( el( 'div', { 'class': 'dots', role: 'status', 'aria-label': T.pise }, [ el( 'i' ), el( 'i' ), el( 'i' ) ] ) ); }
		dolu();
	}

	/* Obálka v hlavičce: jen v režimu chatu (ve formuláři ani offline nemá smysl). */
	function obalka( zobrazit ) { btnNapsat.hidden = ! ( zobrazit && hlavickaNapsat ); }

	function patickaChat() {
		obalka( true );
		panel.classList.remove( 'is-form', 'no-hist' );
		foot.innerHTML = ''; foot.appendChild( chatFoot ); stavText.textContent = T.podnadpis;
	}

	function historie() {
		return st.zpravy.filter( function ( z ) { return z.r === 'u' || ( z.r === 'a' && ! z.sys ); } ).slice( -30 ).map( function ( z ) { return { role: z.r === 'u' ? 'user' : 'assistant', text: z.t }; } );
	}

	/* Poslední návrh zprávy od bota – předvyplní se do e-mailu (návštěvník ho může přepsat). */
	function koncept() {
		for ( var i = st.zpravy.length - 1; i >= 0; i-- ) { if ( st.zpravy[ i ].r === 'a' && st.zpravy[ i ].k ) { return st.zpravy[ i ].k; } }
		return '';
	}

	function formular( hlaska, predvyplnit ) {
		obalka( false );
		foot.innerHTML = '';
		panel.classList.add( 'is-form' );
		panel.classList.toggle( 'no-hist', ! st.zpravy.length );
		stavText.textContent = T.form_nadpis;
		var chyba = el( 'div', { 'class': 'err', role: 'alert' } );
		var f = el( 'form', { 'class': 'form', novalidate: '' } );
		function pole( label, name, typ, auto ) {
			var id = 'swc-' + name;
			var i = typ === 'area' ? el( 'textarea', { id: id, name: name, rows: '4', maxlength: '4000', required: '' } ) : el( 'input', { id: id, name: name, type: typ, autocomplete: auto || 'off', maxlength: '100', required: '' } );
			return el( 'div', {}, [ el( 'label', { 'for': id, text: label } ), i ] );
		}
		if ( hlaska ) { f.appendChild( el( 'div', { 'class': 'notice', role: 'status', text: hlaska } ) ); }
		f.appendChild( pole( T.form_jmeno, 'jmeno', 'text', 'name' ) );
		f.appendChild( pole( T.form_email, 'email', 'email', 'email' ) );
		f.appendChild( pole( T.form_zprava, 'zprava', 'area' ) );
		if ( predvyplnit ) { f.elements.zprava.value = predvyplnit; }
		f.appendChild( el( 'label', { 'class': 'souhlas' }, [ el( 'input', { type: 'checkbox', name: 'souhlas', value: '1', required: '' } ), el( 'span', { text: T.souhlas } ) ] ) );
		f.appendChild( el( 'div', { 'class': 'hp', 'aria-hidden': 'true' }, [ el( 'input', { type: 'text', name: 'web', tabindex: '-1', autocomplete: 'off' } ) ] ) );
		var odeslat = el( 'button', { 'class': 'btn', type: 'submit', text: T.form_odeslat } );
		f.appendChild( chyba );
		f.appendChild( odeslat );
		if ( rezim === 'chat' ) {
			var zpet = el( 'button', { 'class': 'btn2', type: 'button', text: 'Zpět do chatu' } );
			zpet.addEventListener( 'click', function () { patickaChat(); vstup.focus(); } );
			f.appendChild( zpet );
		}
		f.addEventListener( 'submit', function ( e ) {
			e.preventDefault();
			var d = { token: token, konverzace: st.konv, historie: historie(), stranka: stranka(), souhlas: f.elements.souhlas.checked ? 1 : 0 };
			[ 'jmeno', 'email', 'zprava', 'web' ].forEach( function ( k ) { d[ k ] = ( f.elements[ k ] && f.elements[ k ].value ) || ''; } );
			odeslat.disabled = true; chyba.textContent = '';
			// Vypršelý token (okno otevřené hodiny, odeslání dřív, než doběhl start): vzít nový a poslat ještě jednou.
			function odesli( znovu ) {
				d.token = token;
				return api( 'formular', d ).then( function ( r ) {
					if ( r && r.stav === 'token' && ! znovu ) { return start( true ).then( function () { return token ? odesli( true ) : r; } ); }
					return r;
				} );
			}
			odesli( false ).then( function ( r ) {
				odeslat.disabled = false;
				if ( r && r.ok ) {
					foot.innerHTML = ''; panel.classList.remove( 'is-form', 'no-hist' ); stavText.textContent = T.podnadpis; obalka( rezim === 'chat' );
					st.zpravy.push( { r: 'a', t: r.hlaska, sys: 1 } ); uloz(); vykresli();
					var dal = el( 'button', { 'class': 'btn2', type: 'button', text: rezim === 'chat' ? 'Zpět do chatu' : 'Zavřít' } );
					dal.addEventListener( 'click', function () { if ( rezim === 'chat' ) { patickaChat(); vstup.focus(); } else { zavri(); } } );
					foot.appendChild( dal );
				} else { chyba.textContent = ( r && r.hlaska ) || 'Zprávu se nepodařilo odeslat. Zkuste to prosím znovu.'; }
			} ).catch( function () { odeslat.disabled = false; chyba.textContent = 'Spojení selhalo. Zkuste to prosím znovu.'; } );
		} );
		foot.appendChild( f );
		setTimeout( function () { dolu(); try { f.elements.jmeno.focus(); } catch ( e ) {} }, 50 );
	}

	function posli() {
		var t = vstup.value.trim();
		if ( ! t || ceka ) { return; }
		var hist = historie();
		vstup.value = ''; vyska();
		st.zpravy.push( { r: 'u', t: t } ); ceka = true; uloz(); vykresli();
		btnSend.disabled = true;
		// Vypršelý token (okno otevřené hodiny, odeslání dřív, než doběhl start): vzít nový a zprávu poslat
		// ještě jednou – návštěvník o ni nepřijde a nemusí načítat stránku.
		function odesli( znovu ) {
			return api( 'zprava', { token: token, konverzace: st.konv, stranka: stranka(), text: t, historie: hist } ).then( function ( r ) {
				if ( r && r.stav === 'token' && ! znovu ) { return start( true ).then( function () { return token ? odesli( true ) : r; } ); }
				return r;
			} );
		}
		odesli( false ).then( function ( r ) {
			ceka = false; btnSend.disabled = false;
			if ( r && r.ok && ( r.stav === 'ok' || r.stav === 'nevim' ) ) {
				var nevim = r.stav === 'nevim';
				if ( nevim ) { st.nevim++; }
				// Kdy nabídnout formulář: „Pokusit se vyřešit sám“ a „Aktivně“ hned při „nevím“,
				// „Vyvážená“ až při druhém „nevím“ (tlačítko Napsat nám má stejně v hlavičce).
				var nab = !! r.formular && ( ! nevim || CFG.formular !== 'vyvazena' || st.nevim >= 2 );
				st.zpravy.push( { r: 'a', t: r.text, nab: nab && ! r.koncept, nevim: nevim, k: r.koncept || '' } ); uloz(); vykresli();
				// Bot připravil návrh e-mailu: formulář se otevře rovnou s ním, odpověď zůstane nad ním.
				if ( r.koncept ) { formular( '', r.koncept ); } else { vstup.focus(); }
				return;
			}
			if ( r && r.ok && r.stav === 'mimo' ) {
				st.zpravy.push( { r: 'a', t: r.text, sys: 1 } ); uloz(); vykresli();
				if ( r.zamceno ) { rezim = 'formular'; formular( '' ); } else { vstup.focus(); }
				return;
			}
			// Krátký výpadek (AI neodpověděla, spojení): chat zůstává, s nabídkou e-mailu.
			if ( r && r.stav === 'nedostupne' ) { st.zpravy.push( { r: 'a', t: r.hlaska || T.vypadek, sys: 1, nab: 1 } ); uloz(); vykresli(); vstup.focus(); return; }
			uloz(); vykresli();
			if ( r && r.formular ) { rezim = 'formular'; formular( r.hlaska || T.offline ); }
			else if ( r && r.hlaska ) { st.zpravy.push( { r: 'i', t: r.hlaska } ); uloz(); vykresli(); }
		} ).catch( function () {
			ceka = false; btnSend.disabled = false;
			st.zpravy.push( { r: 'a', t: T.vypadek, sys: 1, nab: 1 } ); uloz(); vykresli(); vstup.focus();
		} );
	}

	function vyska() { vstup.style.height = 'auto'; vstup.style.height = Math.min( vstup.scrollHeight, 120 ) + 'px'; }

	function start( tise ) {
		// Rozběhlá konverzace (třeba po přechodu na jinou stránku) dojede i po vyčerpání limitu.
		var rozbehla = st.zpravy.some( function ( z ) { return z.r === 'u'; } ) && st.zpravy.some( function ( z ) { return z.r === 'a' && ! z.sys; } );
		return api( 'start', { rozbehla: rozbehla ? 1 : 0 } ).then( function ( s ) {
			token = ( s && s.token ) || '';
			rezim = ( s && s.rezim ) || 'formular';
			if ( tise ) { return; }
			vykresli();
			if ( rezim === 'chat' ) { patickaChat(); setTimeout( function () { vstup.focus(); }, 30 ); }
			else { formular( T.offline ); }
		} ).catch( function () { rezim = 'formular'; if ( ! tise ) { vykresli(); formular( T.offline ); } } );
	}

	function otevri() {
		st.otevreno = true; uloz();
		panel.hidden = false; launch.setAttribute( 'aria-expanded', 'true' );
		vykresli();
		start( false );
	}
	function zavri() { st.otevreno = false; uloz(); panel.hidden = true; launch.setAttribute( 'aria-expanded', 'false' ); launch.focus(); }

	launch.addEventListener( 'click', function () { if ( panel.hidden ) { otevri(); } else { zavri(); } } );
	btnZavrit.addEventListener( 'click', zavri );
	btnNapsat.addEventListener( 'click', function () { formular( '', koncept() ); } );
	btnNova.addEventListener( 'click', function () {
		st.zpravy = []; st.nevim = 0; st.konv = noveId(); uloz(); vykresli();
		if ( rezim === 'chat' ) { patickaChat(); vstup.focus(); } else { formular( T.offline ); }
	} );
	btnSend.addEventListener( 'click', posli );
	vstup.addEventListener( 'input', vyska );
	vstup.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Enter' && ! e.shiftKey && ! e.isComposing ) { e.preventDefault(); posli(); } } );
	panel.addEventListener( 'keydown', function ( e ) { if ( e.key === 'Escape' ) { zavri(); } } );

	function pripoj() { document.body.appendChild( host ); if ( st.otevreno ) { otevri(); } }
	if ( document.body ) { pripoj(); } else { document.addEventListener( 'DOMContentLoaded', pripoj ); }
} )();
