<?php
/**
 * Cenník → Nástroje: export/import CSV, prevod starých shortcodov na bloky.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

const BS_CENNIK_CSV_HEAD = [ 'kategoria', 'podkategoria', 'nazov', 'popis', 'cena', 'trvanie', 'id' ];

add_action( 'admin_menu', static function () {
	add_submenu_page( 'bs-cennik', 'Nástroje cenníka', 'Nástroje', 'manage_options', 'bs-cennik-nastroje', 'bs_cennik_tools_page' );
}, 20 );

add_action( 'admin_post_bs_cennik_export', 'bs_cennik_export_csv' );
add_action( 'admin_post_bs_cennik_import', 'bs_cennik_import_csv' );
add_action( 'admin_post_bs_cennik_convert', 'bs_cennik_convert_shortcodes' );

function bs_cennik_tools_url( $args = [] ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=bs-cennik-nastroje' ) );
}

/* ───────── Export ───────── */

function bs_cennik_export_csv() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Nedostatočné oprávnenia.' );
	check_admin_referer( 'bs_cennik_export' );
	$tree = bs_cennik_get_tree();

	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="cennik-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // BOM – Excel správne zobrazí diakritiku
	fputcsv( $out, BS_CENNIK_CSV_HEAD, ';' );
	foreach ( $tree['kategorie'] as $k ) {
		foreach ( $k['polozky'] as $p ) {
			fputcsv( $out, [ $k['nazov'], '', $p['nazov'], $p['popis'], $p['cena'], $p['trvanie'] ?? '', $p['id'] ], ';' );
		}
		foreach ( $k['podkategorie'] as $pk ) {
			foreach ( $pk['polozky'] as $p ) {
				fputcsv( $out, [ $k['nazov'], $pk['nazov'], $p['nazov'], $p['popis'], $p['cena'], $p['trvanie'] ?? '', $p['id'] ], ';' );
			}
		}
	}
	fclose( $out );
	exit;
}

/* ───────── Import ───────── */

function bs_cennik_import_csv() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Nedostatočné oprávnenia.' );
	check_admin_referer( 'bs_cennik_import' );

	$file = $_FILES['csv']['tmp_name'] ?? '';
	if ( ! $file || ! is_uploaded_file( $file ) ) {
		wp_safe_redirect( bs_cennik_tools_url( [ 'msg' => 'nofile' ] ) );
		exit;
	}
	$raw = file_get_contents( $file );
	$raw = preg_replace( '/^\xEF\xBB\xBF/', '', $raw );
	if ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
		$raw = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1250' );
	}
	$lines = preg_split( '/\r\n|\n|\r/', trim( $raw ) );
	$sep   = substr_count( $lines[0] ?? '', ';' ) >= substr_count( $lines[0] ?? '', ',' ) ? ';' : ',';
	$head  = array_map( static fn( $h ) => bs_normalize_slug( $h ), str_getcsv( array_shift( $lines ), $sep ) );
	$col   = array_flip( $head );
	foreach ( [ 'kategoria', 'nazov', 'cena' ] as $req ) {
		if ( ! isset( $col[ $req ] ) ) {
			wp_safe_redirect( bs_cennik_tools_url( [ 'msg' => 'badhead' ] ) );
			exit;
		}
	}

	$old    = bs_cennik_get_tree();
	// Starší export bez stĺpca „trvanie“: trvanie existujúcich riadkov sa zachová.
	$old_trvanie = [];
	if ( ! isset( $col['trvanie'] ) ) {
		foreach ( $old['kategorie'] as $k ) {
			foreach ( $k['polozky'] as $p ) $old_trvanie[ $p['id'] ] = $p['trvanie'];
			foreach ( $k['podkategorie'] as $pk ) foreach ( $pk['polozky'] as $p ) $old_trvanie[ $p['id'] ] = $p['trvanie'];
		}
	}
	$kat_id = [];
	$pk_id  = [];
	foreach ( $old['kategorie'] as $k ) {
		$kat_id[ bs_normalize_slug( $k['nazov'] ) ] = $k['id'];
		foreach ( $k['podkategorie'] as $pk ) $pk_id[ $k['id'] . '|' . bs_normalize_slug( $pk['nazov'] ) ] = $pk['id'];
	}

	$tree = [ 'kategorie' => [] ];
	$idx  = [];
	foreach ( $lines as $line ) {
		if ( trim( $line ) === '' ) continue;
		$r   = str_getcsv( $line, $sep );
		$get = static fn( $c ) => isset( $col[ $c ], $r[ $col[ $c ] ] ) ? trim( $r[ $col[ $c ] ] ) : '';
		$kn  = $get( 'kategoria' );
		if ( $kn === '' ) continue;
		$kk = bs_normalize_slug( $kn );
		if ( ! isset( $idx[ $kk ] ) ) {
			$idx[ $kk ] = count( $tree['kategorie'] );
			$tree['kategorie'][] = [ 'id' => $kat_id[ $kk ] ?? 0, 'nazov' => $kn, 'polozky' => [], 'podkategorie' => [], '_pk' => [] ];
		}
		$K    = &$tree['kategorie'][ $idx[ $kk ] ];
		$item = [ 'id' => (int) $get( 'id' ), 'nazov' => $get( 'nazov' ), 'popis' => $get( 'popis' ), 'cena' => $get( 'cena' ) ];
		$item['trvanie'] = isset( $col['trvanie'] ) ? $get( 'trvanie' ) : ( $old_trvanie[ $item['id'] ] ?? null );
		$pn   = $get( 'podkategoria' );
		if ( $pn === '' ) {
			$K['polozky'][] = $item;
		} else {
			$pkk = bs_normalize_slug( $pn );
			if ( ! isset( $K['_pk'][ $pkk ] ) ) {
				$K['_pk'][ $pkk ] = count( $K['podkategorie'] );
				$K['podkategorie'][] = [ 'id' => $pk_id[ $K['id'] . '|' . $pkk ] ?? 0, 'nazov' => $pn, 'polozky' => [] ];
			}
			$K['podkategorie'][ $K['_pk'][ $pkk ] ]['polozky'][] = $item;
		}
		unset( $K );
	}
	foreach ( $tree['kategorie'] as &$k ) unset( $k['_pk'] );
	unset( $k );

	if ( ! $tree['kategorie'] ) {
		wp_safe_redirect( bs_cennik_tools_url( [ 'msg' => 'empty' ] ) );
		exit;
	}
	$res = bs_cennik_save_tree( $tree, 'Pred importom CSV' );
	wp_safe_redirect( bs_cennik_tools_url( [ 'msg' => is_wp_error( $res ) ? 'err' : 'imported' ] ) );
	exit;
}

/* ───────── Prevod [cennik …] → blok ───────── */

function bs_cennik_posts_with_shortcode() {
	global $wpdb;
	return $wpdb->get_results(
		"SELECT ID, post_title, post_type, post_content FROM {$wpdb->posts}
		 WHERE post_type NOT IN ('revision','nav_menu_item') AND post_status IN ('publish','draft','private','future','pending')
		 AND post_content LIKE '%[cennik%'"
	);
}

function bs_cennik_shortcode_block( $atts_str ) {
	$args  = bs_cennik_shortcode_to_args( shortcode_parse_atts( $atts_str ) ?: [] );
	$attrs = [ 'vyber' => $args['vyber'] ];
	if ( $args['polozky'] ) $attrs['polozky'] = array_values( $args['polozky'] );
	if ( ! $args['nadpis'] ) $attrs['nadpis'] = false;
	if ( $args['platnost'] ) $attrs['platnost'] = true;
	return '<!-- wp:bs-cennik/cennik ' . wp_json_encode( $attrs, JSON_UNESCAPED_UNICODE ) . ' /-->';
}

function bs_cennik_convert_content( $content ) {
	$cb = static fn( $m ) => bs_cennik_shortcode_block( $m[1] );
	// 1) blok „Shortcode“, 2) odstavec obsahujúci len shortcode, 3) shortcode kdekoľvek inde
	$content = preg_replace_callback( '#<!-- wp:shortcode -->\s*\[cennik\b([^\]]*)\]\s*<!-- /wp:shortcode -->#u', $cb, $content );
	$content = preg_replace_callback( '#<!-- wp:paragraph(?: [^>]*)? -->\s*<p[^>]*>\s*\[cennik\b([^\]]*)\]\s*</p>\s*<!-- /wp:paragraph -->#u', $cb, $content );
	$content = preg_replace_callback( '#(?:<p>\s*)?\[cennik\b([^\]]*)\](?:\s*</p>)?#u', $cb, $content );
	return $content;
}

function bs_cennik_convert_shortcodes() {
	if ( ! current_user_can( 'manage_options' ) ) wp_die( 'Nedostatočné oprávnenia.' );
	check_admin_referer( 'bs_cennik_convert' );
	$n = 0;
	foreach ( bs_cennik_posts_with_shortcode() as $p ) {
		$new = bs_cennik_convert_content( $p->post_content );
		if ( $new !== $p->post_content ) {
			wp_update_post( [ 'ID' => $p->ID, 'post_content' => wp_slash( $new ) ] ); // vytvorí revíziu → dá sa vrátiť
			$n++;
		}
	}
	bs_cennik_after_change();
	wp_safe_redirect( bs_cennik_tools_url( [ 'msg' => 'converted', 'n' => $n ] ) );
	exit;
}

/* ───────── Stránka Nástroje ───────── */

function bs_cennik_tools_page() {
	$msgs = [
		'imported'  => [ 'success', 'Import hotový. Predchádzajúci stav je uložený v Histórii zmien.' ],
		'converted' => [ 'success', sprintf( 'Prevedené stránky: %d. Staré verzie sú v revíziách každej stránky.', (int) ( $_GET['n'] ?? 0 ) ) ],
		'nofile'    => [ 'error', 'Nevybrali ste súbor.' ],
		'badhead'   => [ 'error', 'Súbor nemá správnu hlavičku. Potrebné stĺpce: kategoria; podkategoria; nazov; popis; cena; trvanie; id' ],
		'empty'     => [ 'error', 'V súbore nie sú žiadne riadky.' ],
		'err'       => [ 'error', 'Import zlyhal.' ],
	];
	$msg   = sanitize_key( $_GET['msg'] ?? '' );
	$posts = bs_cennik_posts_with_shortcode();
	?>
	<div class="wrap">
		<h1>Nástroje cenníka</h1>
		<?php if ( isset( $msgs[ $msg ] ) ) : ?>
			<div class="notice notice-<?php echo esc_attr( $msgs[ $msg ][0] ); ?> is-dismissible"><p><?php echo esc_html( $msgs[ $msg ][1] ); ?></p></div>
		<?php endif; ?>

		<div class="card" style="max-width:760px">
			<h2>Ako vložiť cenník na stránku</h2>
			<p>V editore stránky kliknite na <strong>+</strong>, napíšte <strong>Cenník</strong> a vložte blok. Vpravo vyberte kategóriu alebo podkategóriu. Ceny sa potom menia len v <a href="<?php echo esc_url( admin_url( 'admin.php?page=bs-cennik' ) ); ?>">Cenník → Upraviť cenník</a>.</p>
		</div>

		<div class="card" style="max-width:760px">
			<h2>Export do CSV (Excel)</h2>
			<p>Stiahne celý cenník ako tabuľku – napr. na zálohu alebo hromadnú úpravu v Exceli.</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bs_cennik_export">
				<?php wp_nonce_field( 'bs_cennik_export' ); ?>
				<p><button class="button button-primary">Stiahnuť CSV</button></p>
			</form>
		</div>

		<div class="card" style="max-width:760px">
			<h2>Import z CSV</h2>
			<p>Nahradí celý cenník obsahom súboru. Stĺpce: <code>kategoria; podkategoria; nazov; popis; cena; trvanie; id</code> (trvanie v minútach, nepovinné). Najľahšie: stiahnite export, upravte ho v Exceli a nahrajte späť (stĺpec <code>id</code> nemeňte – vďaka nemu ostanú cenníky na stránkach správne prepojené). Pred importom sa súčasný stav uloží do Histórie zmien.</p>
			<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('Nahradiť celý cenník obsahom súboru?')">
				<input type="hidden" name="action" value="bs_cennik_import">
				<?php wp_nonce_field( 'bs_cennik_import' ); ?>
				<p><input type="file" name="csv" accept=".csv,text/csv" required></p>
				<p><button class="button">Importovať</button></p>
			</form>
		</div>

		<div class="card" style="max-width:760px">
			<h2>Staré shortcody [cennik]</h2>
			<?php if ( ! $posts ) : ?>
				<p>✓ Žiadna stránka nepoužíva starý zápis. Všetko sú bloky.</p>
			<?php else : ?>
				<p>Tieto stránky ešte používajú starý ručne písaný zápis <code>[cennik …]</code>. Fungujú, ale odporúčame ich previesť na blok „Cenník“ (dá sa potom nastavovať klikaním).</p>
				<ul style="list-style:disc;padding-left:20px">
					<?php foreach ( $posts as $p ) : ?>
						<li><a href="<?php echo esc_url( get_edit_post_link( $p->ID ) ); ?>"><?php echo esc_html( $p->post_title ?: '(bez názvu)' ); ?></a></li>
					<?php endforeach; ?>
				</ul>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="bs_cennik_convert">
					<?php wp_nonce_field( 'bs_cennik_convert' ); ?>
					<p><button class="button button-primary">Previesť všetky na bloky</button></p>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
}
