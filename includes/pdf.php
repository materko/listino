<?php
/**
 * Cenník v PDF – tlačová verzia celého cenníka na 2 strany A4 (adresa /?bs-cennik-pdf=1).
 *
 * Kategórie sa rozložia do 4 stĺpcov (2 strany × 2 stĺpce) tak, aby sa žiadna nedelila:
 *   1. v pôvodnom poradí, 2. s presunutím kategórií, 3. s mierne menším písmom,
 *   4. až keď nič z toho nestačí, kategória sa rozdelí a stránka na to upozorní.
 * Otvára sa z administrácie (Cenník → Cenník v PDF), len pre správcov. Farebný alebo čiernobiely variant;
 * uloží sa ako PDF alebo vytlačí cez dialóg tlače v prehliadači.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const BS_CENNIK_PDF_QV = 'bs-cennik-pdf';

/** @param bool $tlac po otvorení hneď ponúknuť okno tlače / uloženia PDF */
function bs_cennik_pdf_url( $tlac = false ) {
	return add_query_arg( BS_CENNIK_PDF_QV, $tlac ? 'tlac' : '1', home_url( '/' ) );
}

add_action( 'template_redirect', static function () {
	if ( ! isset( $_GET[ BS_CENNIK_PDF_QV ] ) ) return;
	if ( ! is_user_logged_in() ) auth_redirect();
	if ( ! current_user_can( bs_cennik_cap() ) ) wp_die( 'Na tlač cenníka nemáte oprávnenie.', 403 );
	if ( ! defined( 'DONOTCACHEPAGE' ) ) define( 'DONOTCACHEPAGE', true );
	nocache_headers();
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo bs_cennik_pdf_html( sanitize_key( wp_unslash( $_GET[ BS_CENNIK_PDF_QV ] ) ) === 'tlac' ); // phpcs:ignore WordPress.Security.EscapeOutput
	exit;
}, 0 );

/**
 * Kontakty do hlavičky PDF – z prvku HTML v hlavičke témy (Prispôsobiť → Hlavička → HTML).
 * Vracia odseky ako zoznamy častí; viacriadkový odsek (adresa) ide v PDF na nový riadok.
 */
function bs_cennik_pdf_kontakty() {
	$html  = (string) get_theme_mod( 'header_html_content', '' );
	$out   = [];
	if ( preg_match_all( '#<p[^>]*>(.*?)</p>#is', $html, $m ) ) {
		foreach ( $m[1] as $p ) {
			$casti = [];
			foreach ( preg_split( '#<br\s*/?>#i', $p ) as $c ) {
				$t = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $c ), ENT_QUOTES, 'UTF-8' ) ) );
				if ( $t !== '' ) $casti[] = $t;
			}
			if ( $casti ) $out[] = $casti;
		}
	}
	return apply_filters( 'bs_cennik_pdf_kontakty', $out );
}

/** Kontakty ako HTML: časti sa nelámu (meno ani adresa sa nerozdelia), adresa na vlastnom riadku. */
function bs_cennik_pdf_kontakty_html() {
	$html = '';
	foreach ( bs_cennik_pdf_kontakty() as $i => $casti ) {
		$casti = array_map( static fn( $c ) => '<span>' . esc_html( $c ) . '</span>', (array) $casti );
		if ( $i ) $html .= count( $casti ) > 1 ? '<br>' : ' · ';
		$html .= implode( ', ', $casti );
	}
	return $html;
}

/** Farby z palety Kadence (ak téma nie je Kadence, ostanú predvolené). */
function bs_cennik_pdf_farby() {
	$f   = [ 'palette1' => '#F56B07', 'palette2' => '#1DC0CA', 'palette3' => '#333333', 'palette4' => '#666666', 'palette7' => '#EBEBEB', 'palette8' => '#F3F3F3' ];
	$opt = json_decode( (string) get_option( 'kadence_global_palette', '' ), true );
	if ( is_array( $opt ) ) {
		$active = $opt['active'] ?? 'palette';
		foreach ( (array) ( $opt[ $active ] ?? [] ) as $c ) {
			if ( isset( $c['slug'], $c['color'], $f[ $c['slug'] ] ) && preg_match( '/^#[0-9a-f]{3,8}$/i', $c['color'] ) ) {
				$f[ $c['slug'] ] = $c['color'];
			}
		}
	}
	return $f;
}

function bs_cennik_pdf_html( $tlac ) {
	$tree  = bs_cennik_get_tree();
	$nazov = get_bloginfo( 'name' );
	$logo  = wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' );
	$farby = bs_cennik_pdf_farby();
	$web   = preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( home_url() ) );
	$plati = $tree['platnost'] !== '' ? 'Cenník platný od ' . $tree['platnost'] : '';

	$kategorie = '';
	foreach ( $tree['kategorie'] as $k ) {
		$groups = [ [ 'nazov' => '', 'polozky' => $k['polozky'] ] ];
		foreach ( $k['podkategorie'] as $pk ) $groups[] = [ 'nazov' => $pk['nazov'], 'polozky' => $pk['polozky'] ];
		$list = bs_cennik_render_list( $groups );
		if ( $list === '' ) continue;
		$kategorie .= '<section class="kat"><h2 class="kat-nazov">' . esc_html( $k['nazov'] ) . '</h2>' . $list . '</section>';
	}

	$hlava = '<header class="hlava hlava-1">'
		. ( $logo ? '<img class="logo" src="' . esc_url( $logo ) . '" alt="' . esc_attr( $nazov ) . '">' : '<strong class="logo-text">' . esc_html( $nazov ) . '</strong>' )
		. '<div class="hlava-text"><h1>' . esc_html( $tree['nadpis'] !== '' ? $tree['nadpis'] : 'Cenník' ) . '</h1>'
		. '<p class="kontakty">' . bs_cennik_pdf_kontakty_html() . '</p></div></header>';
	$hlava_n = '<header class="hlava hlava-n">'
		. ( $logo ? '<img class="logo" src="' . esc_url( $logo ) . '" alt="">' : '<strong class="logo-text">' . esc_html( $nazov ) . '</strong>' )
		. '<span>' . esc_html( $tree['nadpis'] !== '' ? $tree['nadpis'] : 'Cenník' ) . '</span></header>';
	$pata = '<footer class="pata"><span>' . esc_html( $plati ) . '</span><span>' . esc_html( $web ) . '</span><span class="cislo"></span></footer>';

	ob_start();
	?><!doctype html>
<html lang="sk">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( 'Cenník – ' . $nazov ); ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&family=Rambla:wght@400;700&display=swap">
<style>
:root {
	--c1: <?php echo esc_html( $farby['palette1'] ); ?>; --c2: <?php echo esc_html( $farby['palette2'] ); ?>;
	--text: <?php echo esc_html( $farby['palette3'] ); ?>; --sivá: <?php echo esc_html( $farby['palette4'] ); ?>;
	--linka: <?php echo esc_html( $farby['palette7'] ); ?>; --zebra: <?php echo esc_html( $farby['palette8'] ); ?>;
	--s: 1; --medzera: calc(4mm * var(--s));
}
* { box-sizing: border-box; }
html, body { margin: 0; }
body { background: #e9e9e9; color: var(--text); font-family: Rambla, Arial, sans-serif; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
@page { size: A4; margin: 0; }

.lista { position: sticky; top: 0; z-index: 5; background: #fff; border-bottom: 1px solid #ddd; padding: 10px 16px; display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; font-size: 15px; }
.lista button, .lista a { font: inherit; font-weight: 700; padding: 9px 18px; border-radius: 30px; border: 0; cursor: pointer; text-decoration: none; }
.lista .hlavne { background: var(--c1); color: #fff; }
.lista a { background: #f1f1f1; color: #333; }
.prepinac { display: inline-flex; background: #f1f1f1; border-radius: 30px; padding: 3px; }
.lista .prepinac button { background: transparent; color: #555; padding: 6px 16px; }
.lista .prepinac button[aria-pressed="true"] { background: #fff; color: #111; box-shadow: 0 1px 4px rgba(0,0,0,.15); }
.lista .napoveda { color: #666; font-size: 14px; flex: 1 1 260px; }
#spravy:empty { display: none; }
#spravy { flex: 1 1 100%; margin: 0; padding: 8px 12px; border-radius: 6px; font-size: 14px; }
#spravy.info { background: #eef9fa; border-left: 4px solid var(--c2); }
#spravy.pozor { background: #fff3e6; border-left: 4px solid var(--c1); }

#obal { overflow: hidden; padding: 16px 0; }
#strany { width: 210mm; margin: 0 auto; transform-origin: top left; }
.strana { width: 210mm; height: 296.5mm; background: #fff; margin: 0 auto 16px; padding: 10mm 11mm 8mm; display: flex; flex-direction: column; overflow: hidden; box-shadow: 0 2px 14px rgba(0,0,0,.12); }

.hlava-1 { display: flex; align-items: center; gap: 8mm; padding-bottom: 3mm; margin-bottom: 4mm; border-bottom: 0.4mm solid var(--c2); }
.hlava-1 .logo { height: 17mm; width: auto; }
.hlava-1 h1 { font-family: 'Playfair Display', Georgia, serif; font-weight: 400; color: var(--c1); font-size: 24pt; margin: 0 0 1mm; line-height: 1.1; }
.kontakty { margin: 0; font-size: 8.5pt; color: var(--sivá); line-height: 1.5; }
.kontakty span { white-space: nowrap; }
.hlava-n { display: flex; align-items: center; justify-content: space-between; padding-bottom: 2.5mm; margin-bottom: 4mm; border-bottom: 0.4mm solid var(--c2); font-family: 'Playfair Display', Georgia, serif; color: var(--c1); font-size: 13pt; }
.hlava-n .logo { height: 9mm; width: auto; }

.stlpce { flex: 1 1 auto; min-height: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 6mm; }
.stlpec { min-height: 0; height: 100%; overflow: hidden; }
.pata { flex: 0 0 auto; display: flex; justify-content: space-between; gap: 6mm; border-top: 0.3mm solid var(--linka); padding-top: 2mm; margin-top: 3mm; font-size: 8pt; color: var(--sivá); }

.kat { font-size: calc(9pt * var(--s)); line-height: 1.22; }
.kat + .kat { margin-top: var(--medzera); }
.kat-nazov { font-family: 'Playfair Display', Georgia, serif; font-weight: 700; color: var(--c2); font-size: 1.32em; margin: 0 0 .35em; line-height: 1.2; }
.bs-cennik__zoznam { list-style: none; margin: 0; padding: 0; border: 0.25mm solid var(--linka); border-radius: 1.2mm; overflow: hidden; }
.bs-cennik__zoznam > li { margin: 0; }
.bs-cennik__skupina { background: var(--c2); color: #fff; font-weight: 700; letter-spacing: .2px; padding: .22em .7em; }
.bs-cennik__riadok { display: flex; align-items: baseline; gap: .9em; padding: .2em .7em; border-top: 0.25mm solid var(--linka); }
.bs-cennik__skupina + .bs-cennik__riadok, .bs-cennik__zoznam > .bs-cennik__riadok:first-child { border-top: 0; }
.bs-cennik__riadok.z { background: var(--zebra); }
.bs-cennik__sluzba { flex: 1 1 auto; min-width: 0; }
.bs-cennik__cena { flex: 0 0 auto; white-space: nowrap; font-weight: 700; }
.pokracovanie { font-weight: 400; font-size: .7em; color: var(--sivá); font-family: Rambla, Arial, sans-serif; }

/* ── Čiernobiely variant – navrhnutý pre čiernobielu (laserovú) tlač, nie len farby prevedené na sivú:
      bez plných farebných plôch, hierarchia cez písmo a linky, sivé tóny len tam, kde pomáhajú čítať.
      #111 nadpisy, názvy a ceny · #555 doplnkový text · #e6e6e6 pás podkategórie · #f4f4f4 zebra · #d4d4d4 linky ── */
body.cb { --text: #1a1a1a; --sivá: #5c5c5c; --linka: #d4d4d4; --zebra: #f4f4f4; }
.cb .hlava-1, .cb .hlava-n { border-bottom: 0.5mm solid #111; }
.cb .logo { filter: grayscale(1) contrast(1.2) brightness(.8); }
.cb .hlava-1 h1, .cb .hlava-n { color: #111; }
.cb .hlava-1 h1 { letter-spacing: .6px; }
.cb .kat-nazov { color: #111; letter-spacing: .5px; padding-bottom: .18em; border-bottom: 0.35mm solid #111; margin-bottom: .5em; }
.cb .bs-cennik__zoznam { border: 0; border-radius: 0; }
.cb .bs-cennik__skupina { background: #e6e6e6; color: #111; font-size: .84em; letter-spacing: 1px; padding: .34em .75em; border-left: 1.2mm solid #333; }
.cb .bs-cennik__riadok { border-top: 0.2mm solid var(--linka); }
.cb .bs-cennik__sluzba { color: #555; }
.cb .bs-cennik__sluzba strong { color: #111; }
.cb .bs-cennik__cena { color: #000; }
.cb .pata { border-top: 0.3mm solid #bdbdbd; color: #666; }

#zdroj { position: absolute; left: -9999px; top: 0; visibility: hidden; }

@media print {
	body { background: #fff; }
	.lista { display: none; }
	#obal { padding: 0; height: auto !important; overflow: visible; }
	#strany { transform: none !important; width: auto; }
	.strana { margin: 0; box-shadow: none; break-after: page; }
	.strana:last-child { break-after: auto; }
}
</style>
</head>
<body>
<div class="lista">
	<div class="prepinac" role="group" aria-label="Farebnosť">
		<button type="button" data-farba="farba" aria-pressed="true">Farebný</button>
		<button type="button" data-farba="cb" aria-pressed="false">Čiernobiely</button>
	</div>
	<button type="button" class="hlavne" onclick="window.print()">Uložiť ako PDF / Vytlačiť</button>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=bs-cennik' ) ); ?>">Späť do cenníka</a>
	<span class="napoveda">V okne tlače zvoľte pri „Cieľ“ možnosť <strong>Uložiť ako PDF</strong>, alebo rovno vytlačte.</span>
	<p id="spravy" role="status"></p>
</div>
<div id="obal"><div id="strany"></div></div>
<div id="zdroj"><div class="strana"><div class="stlpce"><div class="stlpec" id="meranie"><?php echo $kategorie; // phpcs:ignore WordPress.Security.EscapeOutput -- escapované vyššie ?></div></div></div></div>
<template id="t-strana-1"><div class="strana"><?php echo $hlava; // phpcs:ignore ?><div class="stlpce"><div class="stlpec"></div><div class="stlpec"></div></div><?php echo $pata; // phpcs:ignore ?></div></template>
<template id="t-strana-n"><div class="strana"><?php echo $hlava_n; // phpcs:ignore ?><div class="stlpce"><div class="stlpec"></div><div class="stlpec"></div></div><?php echo $pata; // phpcs:ignore ?></div></template>
<script>
( function () {
	'use strict';
	const AUTO_TLAC = <?php echo $tlac ? 'true' : 'false'; ?>;
	const SPRAVCA = <?php echo current_user_can( 'edit_posts' ) ? 'true' : 'false'; ?>; // upozornenia o rozložení vidí len správca
	const STRAN = 2;                          // cieľ: 2 strany A4
	const MIERKY = [ 1, 0.96, 0.92, 0.88 ];  // písmo sa zmenšuje len keď treba, najviac o 12 %
	const strany = document.getElementById( 'strany' );
	const meranie = document.getElementById( 'meranie' );
	const zdroj = Array.from( meranie.querySelectorAll( ':scope > .kat' ) );
	const nazvy = zdroj.map( ( s ) => s.querySelector( '.kat-nazov' ).textContent.trim() );

	// zebra podľa poradia v rámci kategórie (aby po rozdelení ostala rovnaká)
	zdroj.forEach( ( s ) => s.querySelectorAll( '.bs-cennik__riadok' ).forEach( ( li, i ) => li.classList.toggle( 'z', i % 2 === 1 ) ) );

	function novaStrana( prva ) {
		const t = document.getElementById( prva ? 't-strana-1' : 't-strana-n' );
		const el = t.content.firstElementChild.cloneNode( true );
		strany.appendChild( el );
		return el;
	}
	function vytvorStrany( n ) {
		strany.innerHTML = '';
		for ( let i = 0; i < n; i++ ) novaStrana( i === 0 );
		return Array.from( strany.querySelectorAll( '.stlpec' ) );
	}
	function nastavMierku( m ) { document.documentElement.style.setProperty( '--s', m ); }
	function medzera() {
		const a = document.createElement( 'div' ), b = document.createElement( 'div' );
		a.className = b.className = 'kat';
		meranie.append( a, b );
		const g = b.getBoundingClientRect().top - a.getBoundingClientRect().bottom;
		a.remove(); b.remove();
		return g;
	}
	function vysky() {
		zdroj.forEach( ( s ) => meranie.appendChild( s ) );
		return zdroj.map( ( s ) => s.getBoundingClientRect().height );
	}

	/** 1) pôvodné poradie: rozdelenie na súvislé úseky, čo najvyrovnanejšie stĺpce */
	function vPoradi( h, cap, g ) {
		const n = h.length, k = cap.length, memo = new Map();
		function best( i, s ) {
			if ( i === n ) return { skore: 0, rezy: [] };
			if ( s === k ) return null;
			const key = i + ':' + s;
			if ( memo.has( key ) ) return memo.get( key );
			let vys = null, sum = 0;
			for ( let j = i; j < n; j++ ) {
				sum += h[ j ] + ( j > i ? g : 0 );
				if ( sum > cap[ s ] ) break;
				const dalej = best( j + 1, s + 1 );
				if ( ! dalej ) continue;
				const skore = Math.max( sum / cap[ s ], dalej.skore );
				if ( ! vys || skore < vys.skore ) vys = { skore, rezy: [ j + 1 ].concat( dalej.rezy ) };
			}
			memo.set( key, vys );
			return vys;
		}
		const r = best( 0, 0 );
		if ( ! r ) return null;
		const plan = cap.map( () => [] );
		let od = 0;
		r.rezy.forEach( ( do_, s ) => { for ( let j = od; j < do_; j++ ) plan[ s ].push( j ); od = do_; } );
		return plan;
	}

	/** 2) s presunom kategórií: čo najmenej zmien poradia, potom čo najvyrovnanejšie stĺpce */
	function sPresunom( h, cap, g ) {
		const n = h.length, k = cap.length;
		const slot = new Array( n ), pouz = new Array( k ).fill( 0 ), poc = new Array( k ).fill( 0 );
		let best = null, krokov = 0;
		( function dfs( i, inverzie ) {
			if ( ++krokov > 2e6 ) return;
			if ( best && inverzie > best.inverzie ) return;
			if ( i === n ) {
				const skore = Math.max( ...pouz.map( ( u, s ) => u / cap[ s ] ) );
				if ( ! best || inverzie < best.inverzie || skore < best.skore ) best = { inverzie, skore, slot: slot.slice() };
				return;
			}
			for ( let s = 0; s < k; s++ ) {
				const pridat = h[ i ] + ( poc[ s ] ? g : 0 );
				if ( pouz[ s ] + pridat > cap[ s ] ) continue;
				let inv = 0;
				for ( let j = 0; j < i; j++ ) if ( slot[ j ] > s ) inv++;
				slot[ i ] = s; pouz[ s ] += pridat; poc[ s ]++;
				dfs( i + 1, inverzie + inv );
				pouz[ s ] -= pridat; poc[ s ]--;
			}
		} )( 0, 0 );
		if ( ! best ) return null;
		const plan = cap.map( () => [] );
		best.slot.forEach( ( s, i ) => plan[ s ].push( i ) );
		return plan;
	}

	function rozloz( plan, stlpce ) {
		plan.forEach( ( idx, s ) => idx.forEach( ( i ) => stlpce[ s ].appendChild( zdroj[ i ] ) ) );
	}

	/** 4) núdzovo: plnenie po riadkoch, kategória sa rozdelí až keď sa inak nezmestí */
	function sDelenim( cap, g, h, tesne ) {
		let stlpce = vytvorStrany( STRAN );
		const rozdelene = [];
		let s = 0;
		const obsah = ( st ) => st.lastElementChild ? st.lastElementChild.getBoundingClientRect().bottom - st.getBoundingClientRect().top : 0;
		const volne = () => cap[ s ] - obsah( stlpce[ s ] );
		const dalsiStlpec = () => {
			s++;
			if ( s >= stlpce.length ) { novaStrana( false ); stlpce = Array.from( strany.querySelectorAll( '.stlpec' ) ); cap.push( cap[ cap.length - 1 ] ); }
		};
		zdroj.forEach( ( sec, i ) => {
			const prazdny = ! stlpce[ s ].children.length;
			if ( h[ i ] + ( prazdny ? 0 : g ) <= volne() ) { stlpce[ s ].appendChild( sec ); return; }
			if ( ! tesne && ! prazdny && h[ i ] <= cap[ Math.min( s + 1, cap.length - 1 ) ] && s + 1 < STRAN * 2 ) { dalsiStlpec(); stlpce[ s ].appendChild( sec ); return; }
			// rozdeliť po riadkoch
			const riadky = Array.from( sec.cloneNode( true ).querySelectorAll( '.bs-cennik__zoznam > li' ) ); // kópia – originál ostane pre ďalší pokus
			const nazov = sec.querySelector( '.kat-nazov' ).textContent;
			let cast = null, ul = null, casti = 0;
			const novaCast = () => {
				cast = document.createElement( 'section' ); cast.className = 'kat';
				cast.innerHTML = '<h2 class="kat-nazov"></h2><ul class="bs-cennik__zoznam"></ul>';
				cast.firstChild.textContent = nazov;
				if ( casti++ ) cast.firstChild.insertAdjacentHTML( 'beforeend', ' <span class="pokracovanie">(pokračovanie)</span>' );
				ul = cast.lastChild;
				stlpce[ s ].appendChild( cast );
			};
			novaCast();
			if ( obsah( stlpce[ s ] ) > cap[ s ] ) { cast.remove(); dalsiStlpec(); casti = 0; novaCast(); }
			riadky.forEach( ( li ) => {
				ul.appendChild( li );
				if ( obsah( stlpce[ s ] ) <= cap[ s ] ) return;
				li.remove();
				const presun = [ li ];
				const posl = ul.lastElementChild;
				if ( posl && posl.classList.contains( 'bs-cennik__skupina' ) ) { presun.unshift( posl ); posl.remove(); }
				if ( ! ul.children.length ) { cast.remove(); casti--; }
				dalsiStlpec(); novaCast();
				presun.forEach( ( x ) => ul.appendChild( x ) );
			} );
			if ( casti > 1 ) rozdelene.push( nazov );
		} );
		return { rozdelene, stran: strany.children.length };
	}

	function cislujStrany() {
		const st = Array.from( strany.children );
		st.forEach( ( el, i ) => { el.querySelector( '.cislo' ).textContent = 'strana ' + ( i + 1 ) + ' / ' + st.length; } );
	}
	function sprava( text, typ ) {
		if ( ! SPRAVCA ) return;
		const p = document.getElementById( 'spravy' );
		p.textContent = text; p.className = typ;
	}
	function prisposobObrazovke() {
		const obal = document.getElementById( 'obal' );
		const sirka = strany.offsetWidth;
		const f = Math.min( 1, ( window.innerWidth - 16 ) / sirka );
		strany.style.transform = f < 1 ? 'scale(' + f + ')' : '';
		strany.style.marginLeft = f < 1 ? '8px' : '';
		obal.style.height = f < 1 ? ( strany.offsetHeight * f + 32 ) + 'px' : '';
	}

	function zostav() {
		const g0 = medzera();
		for ( const m of MIERKY ) {
			nastavMierku( m );
			const stlpce = vytvorStrany( STRAN );
			const cap = stlpce.map( ( c ) => c.clientHeight - 1 );
			const h = vysky(), g = medzera() || g0;
			let plan = vPoradi( h, cap, g ), presun = false;
			if ( ! plan ) { plan = sPresunom( h, cap, g ); presun = !! plan; }
			if ( plan ) {
				rozloz( plan, stlpce );
				const zmensene = m < 1 ? ' Písmo je o ' + Math.round( ( 1 - m ) * 100 ) + ' % menšie, aby sa všetko zmestilo.' : '';
				if ( presun ) {
					const poradie = plan.flat();
					const presunute = poradie.filter( ( i, pos ) => poradie.slice( 0, pos ).some( ( j ) => j > i ) ).map( ( i ) => nazvy[ i ] );
					sprava( 'Cenník sa zmestí na ' + STRAN + ' strany A4. Kategórie sú v PDF mierne preusporiadané, aby sa žiadna nedelila (presunuté: ' + presunute.join( ', ' ) + ').' + zmensene, 'info' );
				} else if ( zmensene ) {
					sprava( 'Cenník sa zmestí na ' + STRAN + ' strany A4.' + zmensene, 'info' );
				}
				return;
			}
		}
		// nič nepomohlo → deliť
		const m = MIERKY[ MIERKY.length - 1 ];
		nastavMierku( m );
		const stlpce = vytvorStrany( STRAN );
		const cap = stlpce.map( ( c ) => c.clientHeight - 1 );
		const h = vysky();
		let r = sDelenim( cap.slice(), medzera() || g0, h, false );
		if ( r.stran > STRAN ) {
			vytvorStrany( STRAN ); vysky();
			const r2 = sDelenim( cap.slice(), medzera() || g0, h, true ); // tesne, bez voľných miest
			if ( r2.stran < r.stran ) r = r2; else { vytvorStrany( STRAN ); vysky(); r = sDelenim( cap.slice(), medzera() || g0, h, false ); }
		}
		let t = 'Pozor: cenník je príliš dlhý na to, aby sa každá kategória zmestila celá do jedného stĺpca.';
		if ( r.rozdelene.length ) t += ' Rozdelené kategórie: ' + r.rozdelene.join( ', ' ) + '.';
		if ( r.stran > STRAN ) t += ' Cenník má ' + r.stran + ' strany – na ' + STRAN + ' strany A4 sa nezmestí, skráťte ho v administrácii.';
		sprava( t, 'pozor' );
	}

	const nazovDokumentu = document.title;
	function nastavFarbu( f, prekreslit ) {
		document.body.classList.toggle( 'cb', f === 'cb' );
		document.querySelectorAll( '[data-farba]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', b.dataset.farba === f ? 'true' : 'false' ) );
		document.title = nazovDokumentu + ( f === 'cb' ? ' (čiernobiely)' : '' );
		const u = new URL( location.href );
		if ( f === 'cb' ) u.searchParams.set( 'farba', 'cb' ); else u.searchParams.delete( 'farba' );
		history.replaceState( null, '', u );
		if ( prekreslit ) {
			sprava( '', '' );
			zostav(); cislujStrany(); prisposobObrazovke();
		}
	}
	document.querySelectorAll( '[data-farba]' ).forEach( ( b ) => b.addEventListener( 'click', () => nastavFarbu( b.dataset.farba, true ) ) );

	function start() {
		nastavFarbu( new URLSearchParams( location.search ).get( 'farba' ) === 'cb' ? 'cb' : 'farba', false );
		zostav();
		cislujStrany();
		prisposobObrazovke();
		window.addEventListener( 'resize', prisposobObrazovke );
		if ( AUTO_TLAC ) setTimeout( () => window.print(), 400 );
	}
	const fonty = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
	Promise.race( [ fonty, new Promise( ( r ) => setTimeout( r, 3000 ) ) ] ).then( () => {
		const img = document.querySelector( '#t-strana-1' ).content.querySelector( 'img' );
		if ( ! img ) return start();
		const i = new Image(); i.onload = i.onerror = start; i.src = img.src;
	} );
	window.addEventListener( 'beforeprint', () => { strany.style.transform = ''; } );
	window.addEventListener( 'afterprint', prisposobObrazovke );
} )();
</script>
</body>
</html>
	<?php
	return ob_get_clean();
}
