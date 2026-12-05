<?php
/**
 * Dáta cenníka: tabuľky, migrácia, načítanie/uloženie celého stromu, história verzií.
 *
 * Štruktúra (strom):
 *   kategoria → (polozky bez podkategórie) + podkategorie → polozky
 * Položka = nazov (tučná časť) + popis (bežný text) + cena (text, napr. „od 50 €“)
 *           + trvanie v minútach (nepovinné; preberá ho rezervačný systém).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const BS_CENNIK_HISTORIA_MAX = 30;

function bs_cennik_t( $name ) {
	global $wpdb;
	$map = [
		'kat'      => 'bs_kategoriae',
		'podkat'   => 'bs_podkategoriae',
		'polozka'  => 'bs_polozky',
		'historia' => 'bs_cennik_historia',
	];
	return $wpdb->prefix . $map[ $name ];
}

/* ───────────────────────── Inštalácia / upgrade ───────────────────────── */

function bs_cennik_install() {
	bs_cennik_run_dbdelta();
	bs_cennik_migrate_nazvy();
	update_option( 'bs_cennik_db_ver', BS_CENNIK_DB_VER );
	add_option( 'bs_cennik_nadpis', 'Cenník' );
	add_option( 'bs_cennik_platnost', '' );
	add_option( 'bs_cennik_rev', 1 );
}

function bs_cennik_maybe_upgrade() {
	if ( version_compare( get_option( 'bs_cennik_db_ver', '0' ), BS_CENNIK_DB_VER, '<' ) ) {
		bs_cennik_install();
	}
}

function bs_cennik_run_dbdelta() {
	global $wpdb;
	$charset = $wpdb->get_charset_collate();
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';

	dbDelta( 'CREATE TABLE ' . bs_cennik_t( 'kat' ) . " (
id mediumint(9) NOT NULL AUTO_INCREMENT,
nazov varchar(200) NOT NULL,
slug varchar(200) NOT NULL,
poradie int(11) DEFAULT 0,
PRIMARY KEY  (id)
) $charset;" );

	dbDelta( 'CREATE TABLE ' . bs_cennik_t( 'podkat' ) . " (
id mediumint(9) NOT NULL AUTO_INCREMENT,
kategoria_id mediumint(9) NOT NULL,
nazov varchar(200) NOT NULL,
slug varchar(200) NOT NULL DEFAULT '',
poradie int(11) DEFAULT 0,
PRIMARY KEY  (id),
KEY kategoria_id (kategoria_id)
) $charset;" );

	dbDelta( 'CREATE TABLE ' . bs_cennik_t( 'polozka' ) . " (
id mediumint(9) NOT NULL AUTO_INCREMENT,
kategoria_id mediumint(9) NOT NULL,
podkategoria_id mediumint(9) DEFAULT NULL,
nazov text NOT NULL,
popis text NULL,
slug varchar(200) NOT NULL DEFAULT '',
cena varchar(100) NOT NULL,
trvanie smallint(5) unsigned DEFAULT NULL,
poradie int(11) DEFAULT 0,
PRIMARY KEY  (id),
KEY kategoria_id (kategoria_id)
) $charset;" );

	dbDelta( 'CREATE TABLE ' . bs_cennik_t( 'historia' ) . " (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
vytvorene datetime NOT NULL,
user_id bigint(20) unsigned NOT NULL DEFAULT 0,
poznamka varchar(200) NOT NULL DEFAULT '',
pocet int(11) NOT NULL DEFAULT 0,
data longtext NOT NULL,
PRIMARY KEY  (id)
) $charset;" );
}

/**
 * Verzia 1.x mala tučné písmo zapísané ako HTML v názve („<strong>Botulotoxín</strong> 2 lokality“).
 * Rozdelí ho na nazov (tučne) + popis (bežný text). Spustí sa raz.
 */
function bs_cennik_migrate_nazvy() {
	global $wpdb;
	if ( get_option( 'bs_cennik_migrated_nazvy' ) ) return;

	$snap = bs_cennik_get_tree();
	if ( bs_cennik_count_items( $snap ) ) {
		bs_cennik_history_add( $snap, 'Pred prechodom na verziu 2.0' );
	}

	$rows = $wpdb->get_results( 'SELECT id, nazov, popis FROM ' . bs_cennik_t( 'polozka' ) );
	foreach ( $rows as $r ) {
		if ( (string) $r->popis !== '' ) continue;
		[ $nazov, $popis ] = bs_cennik_split_nazov( $r->nazov );
		if ( $nazov !== $r->nazov || $popis !== '' ) {
			$wpdb->update( bs_cennik_t( 'polozka' ), [ 'nazov' => $nazov, 'popis' => $popis ], [ 'id' => $r->id ] );
		}
	}
	update_option( 'bs_cennik_migrated_nazvy', 1 );
}

function bs_cennik_plain( $html ) {
	$t = wp_strip_all_tags( (string) $html );
	$t = html_entity_decode( $t, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$t = str_replace( "\xc2\xa0", ' ', $t );
	return trim( preg_replace( '/\s+/u', ' ', $t ) );
}

function bs_cennik_split_nazov( $html ) {
	$html = trim( (string) $html );
	if ( preg_match( '#^<(strong|b)\b[^>]*>(.*?)</\1>(.*)$#su', $html, $m ) ) {
		return [ bs_cennik_plain( $m[2] ), bs_cennik_plain( $m[3] ) ];
	}
	if ( strpos( $html, '<' ) === false ) {
		// Bez HTML – v starom cenníku sa zobrazovalo normálnym písmom.
		return [ '', bs_cennik_plain( $html ) ];
	}
	return [ '', bs_cennik_plain( $html ) ];
}

/* ───────────────────────── Slugy (kvôli starým shortcodom) ───────────────────────── */

function bs_normalize_slug( $text ) {
	$text = remove_accents( (string) $text );
	$text = strtolower( $text );
	$text = preg_replace( '/[^a-z0-9]+/', '-', $text );
	return trim( $text, '-' );
}

function bs_cennik_unique_slug( $text, $table ) {
	global $wpdb;
	$base = bs_normalize_slug( $text ) ?: 'polozka';
	$slug = $base;
	$i    = 2;
	while ( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . bs_cennik_t( $table ) . ' WHERE slug = %s', $slug ) ) ) {
		$slug = $base . '-' . $i++;
	}
	return $slug;
}

/** Porovnanie slugov tolerantné na diakritiku a veľkosť písmen (staré slugy obsahovali „ó“ a pod.). */
function bs_cennik_slug_eq( $a, $b ) {
	return bs_normalize_slug( $a ) === bs_normalize_slug( $b );
}

/* ───────────────────────── Načítanie stromu ───────────────────────── */

function bs_cennik_get_tree() {
	global $wpdb;
	$kats   = $wpdb->get_results( 'SELECT * FROM ' . bs_cennik_t( 'kat' ) . ' ORDER BY poradie ASC, id ASC' );
	$podk   = $wpdb->get_results( 'SELECT * FROM ' . bs_cennik_t( 'podkat' ) . ' ORDER BY poradie ASC, id ASC' );
	$items  = $wpdb->get_results( 'SELECT * FROM ' . bs_cennik_t( 'polozka' ) . ' ORDER BY poradie ASC, id ASC' );

	$item_out = static function ( $p ) {
		return [
			'id'    => (int) $p->id,
			'nazov' => (string) $p->nazov,
			'popis' => (string) ( $p->popis ?? '' ),
			'cena'  => (string) $p->cena,
			'trvanie' => isset( $p->trvanie ) ? (int) $p->trvanie : null,
			'slug'  => (string) $p->slug,
		];
	};

	$by_pk = [];
	$free  = [];
	foreach ( $items as $p ) {
		if ( $p->podkategoria_id ) {
			$by_pk[ (int) $p->podkategoria_id ][] = $item_out( $p );
		} else {
			$free[ (int) $p->kategoria_id ][] = $item_out( $p );
		}
	}
	$pk_by_kat = [];
	foreach ( $podk as $pk ) {
		$pk_by_kat[ (int) $pk->kategoria_id ][] = [
			'id'      => (int) $pk->id,
			'nazov'   => (string) $pk->nazov,
			'slug'    => (string) $pk->slug,
			'polozky' => $by_pk[ (int) $pk->id ] ?? [],
		];
	}
	$out = [];
	foreach ( $kats as $k ) {
		$out[] = [
			'id'          => (int) $k->id,
			'nazov'       => (string) $k->nazov,
			'slug'        => (string) $k->slug,
			'polozky'     => $free[ (int) $k->id ] ?? [],
			'podkategorie' => $pk_by_kat[ (int) $k->id ] ?? [],
		];
	}
	return [
		'nadpis'    => (string) get_option( 'bs_cennik_nadpis', 'Cenník' ),
		'platnost'  => (string) get_option( 'bs_cennik_platnost', '' ),
		'rev'       => (int) get_option( 'bs_cennik_rev', 1 ),
		'kategorie' => $out,
	];
}

function bs_cennik_count_items( $tree ) {
	$n = 0;
	foreach ( $tree['kategorie'] ?? [] as $k ) {
		$n += count( $k['polozky'] ?? [] );
		foreach ( $k['podkategorie'] ?? [] as $pk ) {
			$n += count( $pk['polozky'] ?? [] );
		}
	}
	return $n;
}

/** Cache pre frontend (jedna požiadavka = jedno načítanie z DB). */
function bs_cennik_tree_cached() {
	static $tree = null;
	if ( $tree === null ) $tree = bs_cennik_get_tree();
	return $tree;
}

/* ───────────────────────── Uloženie stromu ───────────────────────── */

function bs_cennik_clean_text( $s, $max = 500 ) {
	$s = sanitize_text_field( (string) $s );
	return mb_substr( $s, 0, $max );
}

/**
 * Trvanie v minútach: prázdne = neuvedené (NULL). Rozumie aj „1h 30“, „1:30“, „90 min“.
 */
function bs_cennik_clean_trvanie( $v ) {
	if ( $v === null || $v === '' ) return null;
	if ( is_int( $v ) || is_float( $v ) ) {
		$min = (int) $v;
	} else {
		$s = strtolower( trim( (string) $v ) );
		if ( preg_match( '/^(\d+)\s*(?:h|hod\.?|:)\s*(\d+)?/', $s, $m ) ) $min = (int) $m[1] * 60 + (int) ( $m[2] ?? 0 );
		elseif ( preg_match( '/(\d+)/', $s, $m ) ) $min = (int) $m[1];
		else return null;
	}
	return $min > 0 ? min( $min, 1440 ) : null;
}

/** Trvanie na zobrazenie: 90 → „1 h 30 min“. */
function bs_cennik_trvanie_text( $min ) {
	$min = (int) $min;
	if ( $min <= 0 ) return '';
	$h = intdiv( $min, 60 );
	$m = $min % 60;
	return trim( ( $h ? $h . ' h' : '' ) . ( $m ? ' ' . $m . ' min' : '' ) );
}

/**
 * Čiastočná zmena riadkov podľa ID (používa rezervačný systém pri spätnej synchronizácii).
 * $zmeny = [ id => [ 'nazov' => …, 'popis' => …, 'cena' => …, 'trvanie' => … ] ] – stačia len menené polia.
 *
 * @return int počet zmenených riadkov
 */
function bs_cennik_update_items( array $zmeny, $poznamka = 'Zmena z rezervačného systému' ) {
	global $wpdb;
	$ti   = bs_cennik_t( 'polozka' );
	$rows = [];
	foreach ( $zmeny as $id => $z ) {
		$id  = (int) $id;
		$cur = $id > 0 ? $wpdb->get_row( $wpdb->prepare( "SELECT nazov, popis, cena, trvanie FROM $ti WHERE id = %d", $id ), ARRAY_A ) : null;
		if ( ! $cur ) continue;
		$data = [];
		if ( array_key_exists( 'nazov', $z ) ) $data['nazov'] = bs_cennik_clean_text( $z['nazov'] );
		if ( array_key_exists( 'popis', $z ) ) $data['popis'] = bs_cennik_clean_text( $z['popis'] );
		if ( array_key_exists( 'cena', $z ) ) $data['cena'] = bs_cennik_clean_text( $z['cena'], 100 );
		if ( array_key_exists( 'trvanie', $z ) ) $data['trvanie'] = bs_cennik_clean_trvanie( $z['trvanie'] );
		foreach ( $data as $k => $v ) {
			$old = $k === 'trvanie' ? ( $cur[ $k ] === null ? null : (int) $cur[ $k ] ) : (string) $cur[ $k ];
			if ( $old === $v ) unset( $data[ $k ] );
		}
		if ( $data ) $rows[ $id ] = $data;
	}
	if ( ! $rows ) return 0;
	bs_cennik_history_add( bs_cennik_get_tree(), $poznamka );
	foreach ( $rows as $id => $data ) $wpdb->update( $ti, $data, [ 'id' => $id ] );
	bs_cennik_after_change();
	return count( $rows );
}

/**
 * Pridá jeden riadok na koniec kategórie ($typ = 'k') alebo podkategórie ($typ = 'p').
 *
 * @return int ID nového riadku, 0 pri chybe
 */
function bs_cennik_add_item( $typ, $id, array $data, $poznamka = 'Riadok pridaný z rezervačného systému' ) {
	global $wpdb;
	$ti = bs_cennik_t( 'polozka' );
	$id = (int) $id;
	if ( $typ === 'p' ) {
		$kat_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT kategoria_id FROM ' . bs_cennik_t( 'podkat' ) . ' WHERE id = %d', $id ) );
		$pk_id  = $id;
	} else {
		$kat_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . bs_cennik_t( 'kat' ) . ' WHERE id = %d', $id ) );
		$pk_id  = null;
	}
	if ( ! $kat_id ) return 0;
	bs_cennik_history_add( bs_cennik_get_tree(), $poznamka );
	$poradie = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(MAX(poradie), -1) + 1 FROM $ti WHERE kategoria_id = %d AND " . ( $pk_id ? 'podkategoria_id = ' . (int) $pk_id : 'podkategoria_id IS NULL' ), $kat_id ) );
	$wpdb->insert( $ti, [
		'kategoria_id'    => $kat_id,
		'podkategoria_id' => $pk_id,
		'nazov'           => bs_cennik_clean_text( $data['nazov'] ?? '' ),
		'popis'           => bs_cennik_clean_text( $data['popis'] ?? '' ),
		'cena'            => bs_cennik_clean_text( $data['cena'] ?? '', 100 ),
		'trvanie'         => bs_cennik_clean_trvanie( $data['trvanie'] ?? null ),
		'slug'            => '',
		'poradie'         => $poradie,
	] );
	$new = (int) $wpdb->insert_id;
	if ( ! $new ) return 0;
	$wpdb->update( $ti, [ 'slug' => 'sluzba-' . $new ], [ 'id' => $new ] );
	bs_cennik_after_change();
	return $new;
}

/**
 * Uloží celý cenník naraz. Záznamy s id > 0 sa aktualizujú, s id <= 0 sa vytvoria,
 * záznamy, ktoré v strome chýbajú, sa zmažú. Pred uložením sa urobí záloha do histórie.
 *
 * @return array|WP_Error nový strom
 */
function bs_cennik_save_tree( array $tree, $poznamka = 'Uloženie' ) {
	global $wpdb;
	$tk = bs_cennik_t( 'kat' );
	$tp = bs_cennik_t( 'podkat' );
	$ti = bs_cennik_t( 'polozka' );

	if ( ! isset( $tree['kategorie'] ) || ! is_array( $tree['kategorie'] ) ) {
		return new WP_Error( 'bs_cennik_invalid', 'Neplatné dáta cenníka.' );
	}

	$old = bs_cennik_get_tree();
	bs_cennik_history_add( $old, $poznamka );

	$exist_k = array_map( 'intval', $wpdb->get_col( "SELECT id FROM $tk" ) );
	$exist_p = array_map( 'intval', $wpdb->get_col( "SELECT id FROM $tp" ) );
	$exist_i = array_map( 'intval', $wpdb->get_col( "SELECT id FROM $ti" ) );
	$seen_k  = $seen_p = $seen_i = [];

	$wpdb->query( 'START TRANSACTION' );

	$save_items = function ( $items, $kat_id, $pk_id ) use ( $wpdb, $ti, $exist_i, &$seen_i ) {
		foreach ( array_values( (array) $items ) as $pos => $it ) {
			$data = [
				'kategoria_id'    => $kat_id,
				'podkategoria_id' => $pk_id,
				'nazov'           => bs_cennik_clean_text( $it['nazov'] ?? '' ),
				'popis'           => bs_cennik_clean_text( $it['popis'] ?? '' ),
				'cena'            => bs_cennik_clean_text( $it['cena'] ?? '', 100 ),
				'trvanie'         => bs_cennik_clean_trvanie( $it['trvanie'] ?? null ),
				'poradie'         => $pos,
			];
			if ( $data['nazov'] === '' && $data['popis'] === '' && $data['cena'] === '' ) continue; // prázdny riadok
			$id = (int) ( $it['id'] ?? 0 );
			if ( $id > 0 && in_array( $id, $exist_i, true ) && ! in_array( $id, $seen_i, true ) ) {
				$wpdb->update( $ti, $data, [ 'id' => $id ] );
			} else {
				$data['slug'] = '';
				$wpdb->insert( $ti, $data );
				$id = (int) $wpdb->insert_id;
				$wpdb->update( $ti, [ 'slug' => 'sluzba-' . $id ], [ 'id' => $id ] );
			}
			$seen_i[] = $id;
		}
	};

	foreach ( array_values( $tree['kategorie'] ) as $kpos => $k ) {
		$nazov = bs_cennik_clean_text( $k['nazov'] ?? '', 200 );
		if ( $nazov === '' ) $nazov = 'Nová kategória';
		$kid = (int) ( $k['id'] ?? 0 );
		if ( $kid > 0 && in_array( $kid, $exist_k, true ) && ! in_array( $kid, $seen_k, true ) ) {
			$wpdb->update( $tk, [ 'nazov' => $nazov, 'poradie' => $kpos ], [ 'id' => $kid ] );
		} else {
			$wpdb->insert( $tk, [ 'nazov' => $nazov, 'slug' => bs_cennik_unique_slug( $nazov, 'kat' ), 'poradie' => $kpos ] );
			$kid = (int) $wpdb->insert_id;
		}
		$seen_k[] = $kid;

		$save_items( $k['polozky'] ?? [], $kid, null );

		foreach ( array_values( (array) ( $k['podkategorie'] ?? [] ) ) as $ppos => $pk ) {
			$pn = bs_cennik_clean_text( $pk['nazov'] ?? '', 200 );
			if ( $pn === '' ) $pn = 'Nová podkategória';
			$pid = (int) ( $pk['id'] ?? 0 );
			if ( $pid > 0 && in_array( $pid, $exist_p, true ) && ! in_array( $pid, $seen_p, true ) ) {
				$wpdb->update( $tp, [ 'kategoria_id' => $kid, 'nazov' => $pn, 'poradie' => $ppos ], [ 'id' => $pid ] );
			} else {
				$wpdb->insert( $tp, [ 'kategoria_id' => $kid, 'nazov' => $pn, 'slug' => bs_cennik_unique_slug( $pn, 'podkat' ), 'poradie' => $ppos ] );
				$pid = (int) $wpdb->insert_id;
			}
			$seen_p[] = $pid;
			$save_items( $pk['polozky'] ?? [], $kid, $pid );
		}
	}

	foreach ( [ [ $ti, $exist_i, $seen_i ], [ $tp, $exist_p, $seen_p ], [ $tk, $exist_k, $seen_k ] ] as [ $t, $exist, $seen ] ) {
		$del = array_diff( $exist, $seen );
		if ( $del ) {
			$wpdb->query( "DELETE FROM $t WHERE id IN (" . implode( ',', array_map( 'intval', $del ) ) . ')' );
		}
	}

	if ( $wpdb->last_error ) {
		$err = $wpdb->last_error;
		$wpdb->query( 'ROLLBACK' );
		return new WP_Error( 'bs_cennik_db', 'Chyba databázy: ' . $err );
	}
	$wpdb->query( 'COMMIT' );

	if ( isset( $tree['nadpis'] ) ) update_option( 'bs_cennik_nadpis', bs_cennik_clean_text( $tree['nadpis'], 200 ) );
	if ( isset( $tree['platnost'] ) ) update_option( 'bs_cennik_platnost', bs_cennik_clean_text( $tree['platnost'], 100 ) );

	bs_cennik_after_change();
	return bs_cennik_get_tree();
}

/** Po každej zmene: nová revízia + vyčistenie cache, aby sa ceny hneď ukázali na webe. */
function bs_cennik_after_change() {
	update_option( 'bs_cennik_rev', (int) get_option( 'bs_cennik_rev', 1 ) + 1 );
	if ( function_exists( 'wp_cache_clear_cache' ) ) wp_cache_clear_cache();          // WP Super Cache
	if ( function_exists( 'rocket_clean_domain' ) ) rocket_clean_domain();            // WP Rocket
	do_action( 'litespeed_purge_all' );                                               // LiteSpeed
	do_action( 'bs_cennik_saved' );
}

/* ───────────────────────── História verzií ───────────────────────── */

function bs_cennik_history_add( array $tree, $poznamka ) {
	global $wpdb;
	$t = bs_cennik_t( 'historia' );
	unset( $tree['rev'] );
	$wpdb->insert( $t, [
		'vytvorene' => current_time( 'mysql' ),
		'user_id'   => get_current_user_id(),
		'poznamka'  => mb_substr( (string) $poznamka, 0, 200 ),
		'pocet'     => bs_cennik_count_items( $tree ),
		'data'      => wp_json_encode( $tree, JSON_UNESCAPED_UNICODE ),
	] );
	$keep_from = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t ORDER BY id DESC LIMIT 1 OFFSET %d", BS_CENNIK_HISTORIA_MAX - 1 ) );
	if ( $keep_from ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE id < %d", $keep_from ) );
	}
}

function bs_cennik_history_list() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT id, vytvorene, user_id, poznamka, pocet FROM ' . bs_cennik_t( 'historia' ) . ' ORDER BY id DESC' );
	return array_map( static function ( $r ) {
		$u = $r->user_id ? get_userdata( $r->user_id ) : null;
		return [
			'id'        => (int) $r->id,
			'vytvorene' => mysql2date( 'j. n. Y H:i', $r->vytvorene ),
			'kto'       => $u ? $u->display_name : '',
			'poznamka'  => $r->poznamka,
			'pocet'     => (int) $r->pocet,
		];
	}, $rows );
}

/**
 * Obnoví verziu z histórie presne s pôvodnými ID (bloky na stránkach ostanú platné).
 */
function bs_cennik_history_restore( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . bs_cennik_t( 'historia' ) . ' WHERE id = %d', $id ) );
	if ( ! $row ) return new WP_Error( 'bs_cennik_404', 'Verzia neexistuje.' );
	$tree = json_decode( $row->data, true );
	if ( ! is_array( $tree ) ) return new WP_Error( 'bs_cennik_invalid', 'Verzia je poškodená.' );

	bs_cennik_history_add( bs_cennik_get_tree(), 'Pred obnovením verzie z ' . mysql2date( 'j. n. Y H:i', $row->vytvorene ) );
	bs_cennik_replace_all( $tree );
	return bs_cennik_get_tree();
}

/** Zmaže všetko a vloží strom vrátane pôvodných ID a slugov. */
function bs_cennik_replace_all( array $tree ) {
	global $wpdb;
	$tk = bs_cennik_t( 'kat' );
	$tp = bs_cennik_t( 'podkat' );
	$ti = bs_cennik_t( 'polozka' );

	$wpdb->query( 'START TRANSACTION' );
	$wpdb->query( "DELETE FROM $ti" );
	$wpdb->query( "DELETE FROM $tp" );
	$wpdb->query( "DELETE FROM $tk" );

	$ins_items = static function ( $items, $kid, $pid ) use ( $wpdb, $ti ) {
		foreach ( array_values( (array) $items ) as $pos => $it ) {
			$wpdb->insert( $ti, [
				'id' => (int) $it['id'], 'kategoria_id' => $kid, 'podkategoria_id' => $pid,
				'nazov' => (string) $it['nazov'], 'popis' => (string) ( $it['popis'] ?? '' ),
				'cena' => (string) $it['cena'], 'trvanie' => bs_cennik_clean_trvanie( $it['trvanie'] ?? null ),
				'slug' => (string) ( $it['slug'] ?? '' ), 'poradie' => $pos,
			] );
		}
	};
	foreach ( array_values( $tree['kategorie'] ?? [] ) as $kpos => $k ) {
		$wpdb->insert( $tk, [ 'id' => (int) $k['id'], 'nazov' => (string) $k['nazov'], 'slug' => (string) ( $k['slug'] ?? '' ), 'poradie' => $kpos ] );
		$ins_items( $k['polozky'] ?? [], (int) $k['id'], null );
		foreach ( array_values( $k['podkategorie'] ?? [] ) as $ppos => $pk ) {
			$wpdb->insert( $tp, [ 'id' => (int) $pk['id'], 'kategoria_id' => (int) $k['id'], 'nazov' => (string) $pk['nazov'], 'slug' => (string) ( $pk['slug'] ?? '' ), 'poradie' => $ppos ] );
			$ins_items( $pk['polozky'] ?? [], (int) $k['id'], (int) $pk['id'] );
		}
	}
	$wpdb->query( 'COMMIT' );

	if ( isset( $tree['nadpis'] ) ) update_option( 'bs_cennik_nadpis', (string) $tree['nadpis'] );
	if ( isset( $tree['platnost'] ) ) update_option( 'bs_cennik_platnost', (string) $tree['platnost'] );
	bs_cennik_after_change();
}

/* ───────────────────────── Kde sa cenník používa ───────────────────────── */

/**
 * Vráti mapu výber → zoznam stránok, kde je vložený („all“, „k:ID“, „p:ID“).
 */
function bs_cennik_usage() {
	global $wpdb;
	$posts = $wpdb->get_results(
		"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts}
		 WHERE post_status IN ('publish','draft','private','future','pending')
		 AND post_type NOT IN ('revision','nav_menu_item')
		 AND ( post_content LIKE '%wp:bs-cennik/cennik%' OR post_content LIKE '%[cennik%' )"
	);
	$map = [];
	foreach ( $posts as $p ) {
		$sels = [];
		foreach ( bs_cennik_find_blocks( parse_blocks( $p->post_content ) ) as $attrs ) {
			$sels[] = $attrs['vyber'] ?? 'all';
		}
		if ( preg_match_all( '/\[cennik\b([^\]]*)\]/', $p->post_content, $mm ) ) {
			foreach ( $mm[1] as $a ) {
				$sels[] = bs_cennik_shortcode_to_args( shortcode_parse_atts( $a ) ?: [] )['vyber'];
			}
		}
		foreach ( array_unique( $sels ) as $s ) {
			$map[ $s ][] = [
				'id'    => (int) $p->ID,
				'title' => $p->post_title !== '' ? $p->post_title : '(bez názvu)',
				'edit'  => get_edit_post_link( $p->ID, 'raw' ),
				'view'  => get_permalink( $p->ID ),
			];
		}
	}
	return $map;
}

function bs_cennik_find_blocks( array $blocks ) {
	$out = [];
	foreach ( $blocks as $b ) {
		if ( ( $b['blockName'] ?? '' ) === 'bs-cennik/cennik' ) $out[] = (array) $b['attrs'];
		if ( ! empty( $b['innerBlocks'] ) ) $out = array_merge( $out, bs_cennik_find_blocks( $b['innerBlocks'] ) );
	}
	return $out;
}
