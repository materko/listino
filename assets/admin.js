/* Obrazovka „Cenník“ – úprava celého cenníka na jednom mieste. */
( function ( $ ) {
	'use strict';

	const data = window.bsCennik;
	let tree = data.tree;
	let usage = data.usage || {};
	let dirty = false;
	const OPEN_KEY = 'bsCennikOpen';
	const app = document.getElementById( 'bsc-app' );

	/* ───────── pomocné ───────── */

	function h( tag, attrs, ...children ) {
		const n = document.createElement( tag );
		Object.entries( attrs || {} ).forEach( ( [ k, v ] ) => {
			if ( v === null || v === undefined || v === false ) return;
			if ( k === 'class' ) n.className = v;
			else if ( k.startsWith( 'on' ) ) n.addEventListener( k.slice( 2 ), v );
			else if ( k === 'value' ) n.value = v;
			else n.setAttribute( k, v === true ? '' : v );
		} );
		children.flat( Infinity ).forEach( ( c ) => {
			if ( c === null || c === undefined || c === false ) return;
			n.appendChild( c instanceof Node ? c : document.createTextNode( String( c ) ) );
		} );
		return n;
	}
	const icon = ( name ) => h( 'span', { class: 'dashicons dashicons-' + name, 'aria-hidden': 'true' } );

	function openSet() {
		try { return new Set( JSON.parse( localStorage.getItem( OPEN_KEY ) || '[]' ) ); } catch ( e ) { return new Set(); }
	}
	function saveOpen() {
		const ids = [ ...app.querySelectorAll( '.bsc-kat.is-open' ) ].map( ( k ) => k.dataset.id );
		try { localStorage.setItem( OPEN_KEY, JSON.stringify( ids ) ); } catch ( e ) {}
	}

	function setDirty( v ) {
		dirty = v;
		app.classList.toggle( 'is-dirty', v );
		const st = app.querySelector( '.bsc-status' );
		if ( st ) st.textContent = v ? 'Máte neuložené zmeny' : 'Všetko je uložené';
		updateCounts();
	}

	function toast( msg, actionLabel, action, timeout ) {
		const box = document.getElementById( 'bsc-toasts' );
		const t = h( 'div', { class: 'bsc-toast', role: 'status' }, h( 'span', null, msg ) );
		if ( actionLabel ) {
			t.appendChild( h( 'button', { type: 'button', class: 'button-link', onclick: () => { action(); t.remove(); } }, actionLabel ) );
		}
		t.appendChild( h( 'button', { type: 'button', class: 'bsc-toast-x', 'aria-label': 'Zavrieť', onclick: () => t.remove() }, '×' ) );
		box.appendChild( t );
		setTimeout( () => t.remove(), timeout || 8000 );
	}

	function usageBadge( key ) {
		const list = usage[ key ];
		if ( ! list || ! list.length ) return null;
		const names = list.map( ( p ) => p.title );
		return h( 'span', { class: 'bsc-usage', title: 'Zobrazuje sa na: ' + names.join( ', ' ) },
			icon( 'admin-links' ), ' na webe: ',
			list.slice( 0, 3 ).map( ( p, i ) => [ i ? ', ' : '', h( 'a', { href: p.view, target: '_blank' }, p.title ) ] ),
			list.length > 3 ? ' a ďalšie (' + ( list.length - 3 ) + ')' : '' );
	}

	/* ───────── riadok ───────── */

	function itemEl( it ) {
		const li = h( 'li', { class: 'bsc-item', 'data-id': it.id || 0 },
			h( 'span', { class: 'bsc-handle', title: 'Presunúť (chyťte a ťahajte)' }, icon( 'menu' ) ),
			h( 'input', { type: 'text', class: 'bsc-in bsc-nazov', value: it.nazov || '', placeholder: 'Názov (tučne)', 'aria-label': 'Názov (tučne)' } ),
			h( 'input', { type: 'text', class: 'bsc-in bsc-popis', value: it.popis || '', placeholder: 'Doplnok (bežné písmo)', 'aria-label': 'Doplnok' } ),
			h( 'input', { type: 'text', class: 'bsc-in bsc-cena', value: it.cena || '', placeholder: 'napr. 50 €', 'aria-label': 'Cena' } ),
			h( 'input', { type: 'number', class: 'bsc-in bsc-trvanie', value: it.trvanie || '', min: '0', max: '1440', step: '5', placeholder: 'min', title: 'Trvanie v minútach – preberá ho rezervačný systém', 'aria-label': 'Trvanie v minútach' } ),
			h( 'button', { type: 'button', class: 'bsc-del', title: 'Zmazať riadok', 'aria-label': 'Zmazať riadok', onclick: ( e ) => removeWithUndo( e.currentTarget.closest( '.bsc-item' ), 'riadok' ) }, icon( 'trash' ) )
		);
		return li;
	}

	function itemsList( items ) {
		return h( 'ul', { class: 'bsc-items' }, items.map( itemEl ) );
	}

	function addItem( list, after ) {
		const li = itemEl( { id: 0 } );
		if ( after ) after.after( li ); else list.appendChild( li );
		li.querySelector( '.bsc-nazov' ).focus();
		setDirty( true );
		return li;
	}

	/* ───────── podkategória ───────── */

	function pkEl( pk ) {
		const list = itemsList( pk.polozky || [] );
		return h( 'div', { class: 'bsc-pk', 'data-id': pk.id || 0 },
			h( 'div', { class: 'bsc-pk-head' },
				h( 'span', { class: 'bsc-handle bsc-pk-handle', title: 'Presunúť podkategóriu' }, icon( 'menu' ) ),
				h( 'input', { type: 'text', class: 'bsc-in bsc-pk-name', value: pk.nazov || '', placeholder: 'Názov podkategórie, napr. Botulotoxín', 'aria-label': 'Názov podkategórie' } ),
				usageBadge( 'p:' + pk.id ),
				h( 'button', { type: 'button', class: 'bsc-del', title: 'Zmazať podkategóriu', onclick: ( e ) => removeWithUndo( e.currentTarget.closest( '.bsc-pk' ), 'podkategóriu', 'p:' + pk.id ) }, icon( 'trash' ) )
			),
			list,
			h( 'button', { type: 'button', class: 'button bsc-add', onclick: () => addItem( list ) }, icon( 'plus-alt2' ), ' Pridať riadok' )
		);
	}

	/* ───────── kategória ───────── */

	function katEl( k, open ) {
		const free = itemsList( k.polozky || [] );
		const pks = h( 'div', { class: 'bsc-pks' }, ( k.podkategorie || [] ).map( pkEl ) );
		const kat = h( 'div', { class: 'bsc-kat' + ( open ? ' is-open' : '' ), 'data-id': k.id || 0 },
			h( 'div', { class: 'bsc-kat-head' },
				h( 'span', { class: 'bsc-handle bsc-kat-handle', title: 'Presunúť kategóriu' }, icon( 'menu' ) ),
				h( 'button', { type: 'button', class: 'bsc-toggle', 'aria-label': 'Rozbaliť / zbaliť', onclick: ( e ) => { e.currentTarget.closest( '.bsc-kat' ).classList.toggle( 'is-open' ); saveOpen(); } }, icon( 'arrow-right-alt2' ) ),
				h( 'input', { type: 'text', class: 'bsc-in bsc-kat-name', value: k.nazov || '', placeholder: 'Názov kategórie, napr. Ošetrenie pleti', 'aria-label': 'Názov kategórie' } ),
				h( 'span', { class: 'bsc-count' } ),
				usageBadge( 'k:' + k.id ),
				h( 'button', { type: 'button', class: 'bsc-del', title: 'Zmazať celú kategóriu', onclick: ( e ) => removeWithUndo( e.currentTarget.closest( '.bsc-kat' ), 'kategóriu', 'k:' + k.id ) }, icon( 'trash' ) )
			),
			h( 'div', { class: 'bsc-kat-body' },
				h( 'p', { class: 'bsc-free-label' }, 'Riadky bez podkategórie' ),
				free,
				h( 'button', { type: 'button', class: 'button bsc-add', onclick: () => addItem( free ) }, icon( 'plus-alt2' ), ' Pridať riadok' ),
				pks,
				h( 'button', { type: 'button', class: 'button bsc-add-pk', onclick: () => {
					const el = pkEl( { id: 0, polozky: [] } );
					pks.appendChild( el );
					initSortables( el );
					el.querySelector( '.bsc-pk-name' ).focus();
					setDirty( true );
				} }, icon( 'plus-alt2' ), ' Pridať podkategóriu' )
			)
		);
		return kat;
	}

	/* ───────── mazanie so „Späť“ ───────── */

	function removeWithUndo( node, what, usageKey ) {
		const name = ( node.querySelector( '.bsc-in' ) || {} ).value || '';
		const used = usageKey && usage[ usageKey ] && usage[ usageKey ].length ? usage[ usageKey ] : null;
		if ( what !== 'riadok' ) {
			const n = node.querySelectorAll( '.bsc-item' ).length;
			let msg = 'Zmazať ' + what + ' „' + name + '“' + ( n ? ' aj s ' + n + ' riadkami' : '' ) + '?';
			if ( used ) msg += '\n\nPozor: zobrazuje sa na stránkach: ' + used.map( ( p ) => p.title ).join( ', ' ) + '. Po uložení tam cenník zmizne.';
			if ( ! window.confirm( msg ) ) return;
		}
		const parent = node.parentNode;
		const next = node.nextSibling;
		node.remove();
		setDirty( true );
		toast( 'Zmazané: ' + ( name || what ) + '. Definitívne sa zmaže až po uložení.', 'Späť', () => {
			parent.insertBefore( node, next && next.parentNode === parent ? next : null );
			setDirty( true );
		}, 12000 );
	}

	/* ───────── poradie (ťahanie) ───────── */

	function initSortables( root ) {
		const opts = { handle: '.bsc-handle', axis: 'y', tolerance: 'pointer', placeholder: 'bsc-placeholder', forcePlaceholderSize: true, update: () => setDirty( true ) };
		$( root ).find( '.bsc-items' ).addBack( '.bsc-items' ).sortable( Object.assign( {}, opts, { handle: '.bsc-handle', connectWith: '.bsc-items' } ) );
		$( root ).find( '.bsc-pks' ).addBack( '.bsc-pks' ).sortable( Object.assign( {}, opts, { handle: '.bsc-pk-handle', items: '> .bsc-pk' } ) );
	}

	/* ───────── počty a hľadanie ───────── */

	function updateCounts() {
		app.querySelectorAll( '.bsc-kat' ).forEach( ( k ) => {
			const n = k.querySelectorAll( '.bsc-item' ).length;
			const c = k.querySelector( '.bsc-count' );
			if ( c ) c.textContent = n === 1 ? '1 riadok' : ( n >= 2 && n <= 4 ? n + ' riadky' : n + ' riadkov' );
			const free = k.querySelector( ':scope > .bsc-kat-body > .bsc-items' );
			k.classList.toggle( 'has-pks', k.querySelectorAll( '.bsc-pk' ).length > 0 );
			k.classList.toggle( 'has-free', free && free.children.length > 0 );
		} );
	}

	function norm( s ) {
		return ( s || '' ).toLowerCase().normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' );
	}

	function search( q ) {
		q = norm( q.trim() );
		app.classList.toggle( 'is-searching', !! q );
		app.querySelectorAll( '.bsc-kat' ).forEach( ( k ) => {
			let any = false;
			k.querySelectorAll( '.bsc-item' ).forEach( ( li ) => {
				const txt = norm( [ ...li.querySelectorAll( 'input' ) ].map( ( i ) => i.value ).join( ' ' ) );
				const hit = ! q || txt.includes( q );
				li.classList.toggle( 'is-hidden', ! hit );
				any = any || hit;
			} );
			k.querySelectorAll( '.bsc-pk' ).forEach( ( pk ) => {
				const hitName = q && norm( pk.querySelector( '.bsc-pk-name' ).value ).includes( q );
				if ( hitName ) { pk.querySelectorAll( '.bsc-item' ).forEach( ( li ) => li.classList.remove( 'is-hidden' ) ); any = true; }
				pk.classList.toggle( 'is-hidden', !! q && ! pk.querySelector( '.bsc-item:not(.is-hidden)' ) && ! hitName );
			} );
			const katHit = q && norm( k.querySelector( '.bsc-kat-name' ).value ).includes( q );
			k.classList.toggle( 'is-hidden', !! q && ! any && ! katHit );
		} );
	}

	/* ───────── uloženie ───────── */

	function readItems( ul ) {
		return [ ...ul.children ].filter( ( li ) => li.classList.contains( 'bsc-item' ) ).map( ( li ) => ( {
			id: parseInt( li.dataset.id, 10 ) || 0,
			nazov: li.querySelector( '.bsc-nazov' ).value.trim(),
			popis: li.querySelector( '.bsc-popis' ).value.trim(),
			cena: li.querySelector( '.bsc-cena' ).value.trim(),
			trvanie: parseInt( li.querySelector( '.bsc-trvanie' ).value, 10 ) || null,
		} ) );
	}

	function serialize() {
		return {
			rev: tree.rev,
			nadpis: app.querySelector( '#bsc-nadpis' ).value.trim(),
			platnost: app.querySelector( '#bsc-platnost' ).value.trim(),
			kategorie: [ ...app.querySelectorAll( '.bsc-kats > .bsc-kat' ) ].map( ( k ) => ( {
				id: parseInt( k.dataset.id, 10 ) || 0,
				nazov: k.querySelector( '.bsc-kat-name' ).value.trim(),
				polozky: readItems( k.querySelector( ':scope > .bsc-kat-body > .bsc-items' ) ),
				podkategorie: [ ...k.querySelectorAll( '.bsc-pks > .bsc-pk' ) ].map( ( pk ) => ( {
					id: parseInt( pk.dataset.id, 10 ) || 0,
					nazov: pk.querySelector( '.bsc-pk-name' ).value.trim(),
					polozky: readItems( pk.querySelector( '.bsc-items' ) ),
				} ) ),
			} ) ),
		};
	}

	function save() {
		if ( ! dirty ) { toast( 'Nie je čo uložiť – všetko je aktuálne.' ); return; }
		const btn = app.querySelector( '.bsc-save' );
		btn.disabled = true;
		btn.textContent = 'Ukladám…';
		wp.apiFetch( { path: '/bs-cennik/v1/strom', method: 'POST', data: serialize() } )
			.then( ( t ) => {
				usage = t.usage || usage;
				delete t.usage;
				tree = t;
				dirty = false;
				render();
				toast( 'Uložené. Nové ceny sú už na webe.', 'Pozrieť cenník', () => window.open( data.cennikUrl, '_blank' ) );
			} )
			.catch( ( err ) => {
				btn.disabled = false;
				btn.textContent = 'Uložiť zmeny';
				window.alert( 'Neuložilo sa: ' + ( ( err && err.message ) || 'neznáma chyba' ) );
			} );
	}

	/* ───────── história ───────── */

	function openHistory() {
		const dlg = document.getElementById( 'bsc-history' );
		const body = dlg.querySelector( '.bsc-history-body' );
		body.textContent = 'Načítavam…';
		dlg.showModal();
		wp.apiFetch( { path: '/bs-cennik/v1/historia' } ).then( ( rows ) => {
			body.textContent = '';
			if ( ! rows.length ) { body.textContent = 'Zatiaľ nie sú uložené žiadne staršie verzie.'; return; }
			body.appendChild( h( 'table', { class: 'widefat striped' },
				h( 'thead', null, h( 'tr', null, h( 'th', null, 'Stav cenníka pred' ), h( 'th', null, 'Kto' ), h( 'th', null, 'Riadkov' ), h( 'th' ) ) ),
				h( 'tbody', null, rows.map( ( r ) => h( 'tr', null,
					h( 'td', null, h( 'strong', null, r.vytvorene ), h( 'br' ), h( 'small', null, r.poznamka ) ),
					h( 'td', null, r.kto || '–' ),
					h( 'td', null, String( r.pocet ) ),
					h( 'td', null, h( 'button', { type: 'button', class: 'button', onclick: () => restore( r ) }, 'Obnoviť' ) )
				) ) )
			) );
		} ).catch( ( e ) => { body.textContent = 'Chyba: ' + e.message; } );
	}

	function restore( r ) {
		let msg = 'Obnoviť cenník do stavu z ' + r.vytvorene + '?\n\nSúčasný stav sa najprv uloží do histórie, takže sa k nemu viete vrátiť.';
		if ( dirty ) msg += '\n\nNeuložené zmeny na tejto obrazovke sa stratia.';
		if ( ! window.confirm( msg ) ) return;
		wp.apiFetch( { path: '/bs-cennik/v1/historia/' + r.id + '/obnovit', method: 'POST' } ).then( ( t ) => {
			tree = t;
			dirty = false;
			document.getElementById( 'bsc-history' ).close();
			render();
			toast( 'Verzia z ' + r.vytvorene + ' je obnovená a už je na webe.' );
		} ).catch( ( e ) => window.alert( 'Chyba: ' + e.message ) );
	}

	/* ───────── celá obrazovka ───────── */

	function render() {
		const open = openSet();
		app.textContent = '';
		const kats = h( 'div', { class: 'bsc-kats' }, tree.kategorie.map( ( k ) => katEl( k, open.has( String( k.id ) ) ) ) );

		app.append(
			h( 'div', { class: 'bsc-header' },
				h( 'h1', null, 'Cenník' ),
				h( 'p', { class: 'bsc-intro' }, 'Ceny meníte len tu. Po kliknutí na „Uložiť zmeny“ sa zmenia na stránke Cenník aj na všetkých podstránkach procedúr naraz. ' + ( data.rezervacie ? 'Rezervačný systém si názvy, ceny a trvanie preberá odtiaľto automaticky.' : 'Stĺpec „Trvanie“ (v minútach) sa na webe nezobrazuje – slúži pre rezervačný systém.' ) ),
				h( 'div', { class: 'bsc-meta' },
					h( 'label', null, 'Nadpis cenníka', h( 'input', { id: 'bsc-nadpis', type: 'text', class: 'bsc-in', value: tree.nadpis } ) ),
					h( 'label', null, 'Cenník platný od', h( 'input', { id: 'bsc-platnost', type: 'text', class: 'bsc-in', value: tree.platnost, placeholder: 'napr. 1. 1. 2027' } ) )
				),
				h( 'div', { class: 'bsc-tools' },
					h( 'span', { class: 'bsc-search' }, icon( 'search' ), h( 'input', { type: 'search', class: 'bsc-in', placeholder: 'Hľadať službu…', oninput: ( e ) => search( e.target.value ) } ) ),
					h( 'button', { type: 'button', class: 'button', onclick: () => { app.querySelectorAll( '.bsc-kat' ).forEach( ( k ) => k.classList.add( 'is-open' ) ); saveOpen(); } }, 'Rozbaliť všetko' ),
					h( 'button', { type: 'button', class: 'button', onclick: () => { app.querySelectorAll( '.bsc-kat' ).forEach( ( k ) => k.classList.remove( 'is-open' ) ); saveOpen(); } }, 'Zbaliť všetko' ),
					h( 'button', { type: 'button', class: 'button', onclick: openHistory }, icon( 'backup' ), ' História zmien' ),
					h( 'a', { class: 'button', href: data.cennikUrl, target: '_blank' }, icon( 'external' ), ' Pozrieť na webe' ),
				h( 'a', { class: 'button', href: data.pdfUrl, target: '_blank', title: 'Cenník na 2 strany A4 – uložiť ako PDF alebo vytlačiť' }, icon( 'pdf' ), ' Cenník v PDF' )
				),
				h( 'div', { class: 'bsc-legend', 'aria-hidden': 'true' }, h( 'span' ), h( 'span', null, 'Názov (tučne)' ), h( 'span', null, 'Doplnok (bežné písmo)' ), h( 'span', null, 'Cena' ), h( 'span', null, 'Trvanie' ), h( 'span' ) )
			),
			kats,
			h( 'button', { type: 'button', class: 'button button-hero bsc-add-kat', onclick: () => {
				const el = katEl( { id: 0, polozky: [], podkategorie: [] }, true );
				kats.appendChild( el );
				initSortables( el );
				el.querySelector( '.bsc-kat-name' ).focus();
				setDirty( true );
			} }, icon( 'plus-alt2' ), ' Pridať kategóriu' ),
			h( 'div', { class: 'bsc-savebar' },
				h( 'span', { class: 'bsc-status' } ),
				h( 'button', { type: 'button', class: 'button bsc-discard', onclick: () => {
					if ( window.confirm( 'Zahodiť všetky neuložené zmeny?' ) ) { dirty = false; render(); }
				} }, 'Zahodiť zmeny' ),
				h( 'button', { type: 'button', class: 'button button-primary button-large bsc-save', onclick: save }, 'Uložiť zmeny' )
			),
			h( 'div', { id: 'bsc-toasts', 'aria-live': 'polite' } ),
			h( 'dialog', { id: 'bsc-history', class: 'bsc-dialog' },
				h( 'div', { class: 'bsc-dialog-head' }, h( 'h2', null, 'História zmien' ),
					h( 'button', { type: 'button', class: 'button-link', onclick: () => document.getElementById( 'bsc-history' ).close() }, 'Zavrieť ×' ) ),
				h( 'p', null, 'Pri každom uložení sa zapamätá predchádzajúci stav (posledných 30). Kliknutím na „Obnoviť“ sa cenník vráti do daného stavu.' ),
				h( 'div', { class: 'bsc-history-body' } )
			)
		);

		$( kats ).sortable( { handle: '.bsc-kat-handle', axis: 'y', items: '> .bsc-kat', placeholder: 'bsc-placeholder', forcePlaceholderSize: true, update: () => setDirty( true ) } );
		initSortables( kats );
		setDirty( false );
	}

	/* ───────── udalosti ───────── */

	app.addEventListener( 'input', ( e ) => {
		if ( e.target.matches( '.bsc-in' ) && e.target.type !== 'search' ) setDirty( true );
	} );

	app.addEventListener( 'keydown', ( e ) => {
		// Enter v riadku = nový riadok pod ním
		if ( e.key === 'Enter' && e.target.closest( '.bsc-item' ) ) {
			e.preventDefault();
			const li = e.target.closest( '.bsc-item' );
			addItem( li.parentNode, li );
		}
	} );

	document.addEventListener( 'keydown', ( e ) => {
		if ( ( e.ctrlKey || e.metaKey ) && e.key.toLowerCase() === 's' ) {
			e.preventDefault();
			save();
		}
	} );

	window.addEventListener( 'beforeunload', ( e ) => {
		if ( dirty ) { e.preventDefault(); e.returnValue = ''; }
	} );

	render();
}( jQuery ) );
