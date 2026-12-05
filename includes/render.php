<?php
/**
 * Výpis cenníka na webe (blok „Cenník“ aj starý shortcode [cennik]).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_shortcode( 'cennik', 'bs_cennik_shortcode' );
add_action( 'wp_enqueue_scripts', 'bs_cennik_register_style' );
add_action( 'enqueue_block_assets', 'bs_cennik_register_style' );

function bs_cennik_register_style() {
	wp_register_style( 'bs-cennik', BS_CENNIK_URL . 'assets/cennik.css', [], bs_cennik_asset_ver( 'cennik.css' ) );
}

/**
 * @param array $args {
 *   @type string $vyber    'all' | 'k:<id kategórie>' | 'p:<id podkategórie>'
 *   @type int[]  $polozky  ak nie je prázdne, zobrazia sa len tieto riadky
 *   @type bool   $nadpis   zobraziť nadpis cenníka (text z nastavení)
 *   @type bool   $platnost zobraziť „Cenník platný od …“
 * }
 */
function bs_cennik_render( array $args ) {
	$args = wp_parse_args( $args, [
		'vyber'     => 'all',
		'polozky'   => [],
		'nadpis'    => false,
		'platnost'  => false,
		'menu'      => false,
		'className' => '',
	] );
	wp_enqueue_style( 'bs-cennik' );

	$tree   = bs_cennik_tree_cached();
	$filter = array_map( 'intval', (array) $args['polozky'] );
	$filter = $filter ? array_flip( $filter ) : null;
	$keep   = static fn( $items ) => $filter === null ? $items : array_values( array_filter( $items, static fn( $i ) => isset( $filter[ $i['id'] ] ) ) );

	[ $typ, $id ] = array_pad( explode( ':', (string) $args['vyber'], 2 ), 2, 0 );
	$id = (int) $id;

	$kat_level = $args['nadpis'] ? 'h3' : 'h2';
	$body      = '';
	$offers    = [];
	$menu      = []; // bočné menu: [ kotva => názov kategórie ]

	if ( $typ === 'p' ) {
		foreach ( $tree['kategorie'] as $k ) {
			foreach ( $k['podkategorie'] as $pk ) {
				if ( $pk['id'] === $id ) {
					$items = $keep( $pk['polozky'] );
					$body .= bs_cennik_render_list( [ [ 'nazov' => $pk['nazov'], 'polozky' => $items ] ] );
					$offers = array_merge( $offers, $items );
				}
			}
		}
	} elseif ( $typ === 'all' || $typ === 'k' ) {
		foreach ( $tree['kategorie'] as $k ) {
			if ( $typ === 'k' && $k['id'] !== $id ) continue;
			$groups = [ [ 'nazov' => '', 'polozky' => $keep( $k['polozky'] ) ] ];
			foreach ( $k['podkategorie'] as $pk ) {
				$groups[] = [ 'nazov' => $pk['nazov'], 'polozky' => $keep( $pk['polozky'] ) ];
			}
			$list = bs_cennik_render_list( $groups );
			if ( $list === '' ) continue;
			$kotva = 'cennik-' . ( $k['slug'] !== '' ? $k['slug'] : $k['id'] );
			$menu[ $kotva ] = $k['nazov'];
			$body .= '<section class="bs-cennik__kategoria" id="' . esc_attr( $kotva ) . '">';
			$body .= '<' . $kat_level . ' class="bs-cennik__kat-nazov">' . esc_html( $k['nazov'] ) . '</' . $kat_level . '>';
			$body .= $list . '</section>';
			foreach ( $groups as $g ) $offers = array_merge( $offers, $g['polozky'] );
		}
	}

	if ( $body === '' ) {
		if ( current_user_can( 'edit_posts' ) && ( is_admin() || wp_is_json_request() || is_user_logged_in() ) ) {
			return '<p class="bs-cennik__prazdny">Cenník: vybraná časť neexistuje alebo je prázdna. Skontrolujte nastavenie bloku.</p>';
		}
		return '';
	}

	$s_menu = $args['menu'] && count( $menu ) > 1;
	$html   = '<div class="bs-cennik' . ( $s_menu ? ' bs-cennik--menu' : '' ) . ' ' . esc_attr( $args['className'] ) . '">';
	if ( $s_menu ) {
		wp_enqueue_script( 'bs-cennik-menu', BS_CENNIK_URL . 'assets/cennik-menu.js', [], bs_cennik_asset_ver( 'cennik-menu.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		$html .= '<nav class="bs-cennik__menu" aria-label="Kategórie cenníka"><ul>';
		foreach ( $menu as $kotva => $nazov ) {
			$html .= '<li><a href="#' . esc_attr( $kotva ) . '">' . esc_html( $nazov ) . '</a></li>';
		}
		$html .= '</ul></nav><div class="bs-cennik__obsah">';
	}
	if ( $args['nadpis'] ) {
		$nadpis = $tree['nadpis'] !== '' ? $tree['nadpis'] : 'Cenník';
		$html  .= '<h2 class="bs-cennik__nadpis">' . esc_html( $nadpis ) . '</h2>';
	}
	$html .= $body;
	if ( $args['platnost'] && $tree['platnost'] !== '' ) {
		$html .= '<p class="bs-cennik__platnost">Cenník platný od ' . esc_html( $tree['platnost'] ) . '</p>';
	}
	$html .= $s_menu ? '</div></div>' : '</div>';

	if ( $typ === 'all' && $filter === null ) {
		$html .= bs_cennik_jsonld( $offers );
	}
	return $html;
}

function bs_cennik_render_list( array $groups ) {
	$rows = '';
	foreach ( $groups as $g ) {
		if ( ! $g['polozky'] ) continue;
		if ( $g['nazov'] !== '' ) {
			$rows .= '<li class="bs-cennik__skupina">' . esc_html( $g['nazov'] ) . '</li>';
		}
		foreach ( $g['polozky'] as $p ) {
			$name = '';
			if ( $p['nazov'] !== '' ) $name .= '<strong>' . esc_html( $p['nazov'] ) . '</strong>';
			if ( $p['popis'] !== '' ) $name .= ( $name ? ' ' : '' ) . esc_html( $p['popis'] );
			$rows .= '<li class="bs-cennik__riadok"><span class="bs-cennik__sluzba">' . $name . '</span>'
				. '<span class="bs-cennik__cena">' . esc_html( $p['cena'] ) . '</span></li>';
		}
	}
	return $rows === '' ? '' : '<ul class="bs-cennik__zoznam">' . $rows . '</ul>';
}

/** schema.org – Google vie zobraziť ceny služieb. */
function bs_cennik_jsonld( array $items ) {
	static $done = false;
	if ( $done || ! $items ) return '';
	$done   = true;
	$offers = [];
	foreach ( $items as $p ) {
		$name = trim( $p['nazov'] . ' ' . $p['popis'] );
		$o    = [ '@type' => 'Offer', 'itemOffered' => [ '@type' => 'Service', 'name' => $name ], 'priceCurrency' => 'EUR' ];
		if ( preg_match( '/(\d+(?:[.,]\d+)?)/', str_replace( ' ', '', $p['cena'] ), $m ) ) {
			$o['price'] = str_replace( ',', '.', $m[1] );
		} else {
			continue;
		}
		$offers[] = $o;
	}
	if ( ! $offers ) return '';
	$data = [
		'@context' => 'https://schema.org',
		'@type'    => 'OfferCatalog',
		'name'     => get_option( 'bs_cennik_nadpis', 'Cenník' ),
		'itemListElement' => $offers,
	];
	return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>';
}

/* ───────────────────────── Starý shortcode [cennik …] ───────────────────────── */

function bs_cennik_shortcode( $atts ) {
	return bs_cennik_render( bs_cennik_shortcode_to_args( (array) $atts ) );
}

/**
 * Preloží atribúty starého shortcodu (slugy) na nový výber (ID).
 * Podporuje: kategoria, podkategoria, osetrenie, iba, okrem, iba_podkat, okrem_podkat, nadpis, platnost.
 */
function bs_cennik_shortcode_to_args( array $a ) {
	$a = array_merge( [
		'kategoria' => '', 'podkategoria' => '', 'osetrenie' => '',
		'iba' => '', 'okrem' => '', 'iba_podkat' => '', 'okrem_podkat' => '',
		'nadpis' => '', 'platnost' => '',
	], $a );
	$list  = static fn( $s ) => array_values( array_filter( array_map( 'trim', explode( ',', (string) $s ) ) ) );
	$iba   = $list( $a['iba'] );
	$okrem = $list( $a['okrem'] );
	$ibapk = $list( $a['iba_podkat'] );
	$okrpk = $list( $a['okrem_podkat'] );
	$in    = static function ( $slug, $slugs ) {
		foreach ( $slugs as $s ) if ( bs_cennik_slug_eq( $slug, $s ) ) return true;
		return false;
	};
	$pick  = static function ( $items ) use ( $iba, $okrem, $in ) {
		return array_values( array_filter( $items, static function ( $i ) use ( $iba, $okrem, $in ) {
			if ( $iba ) return $in( $i['slug'], $iba );
			if ( $okrem ) return ! $in( $i['slug'], $okrem );
			return true;
		} ) );
	};

	$tree    = bs_cennik_tree_cached();
	$out     = [ 'vyber' => 'all', 'polozky' => [], 'nadpis' => $a['nadpis'] !== '0', 'platnost' => $a['platnost'] !== '0' ];
	$filters = (bool) ( $iba || $okrem || $ibapk || $okrpk );
	$ids     = static fn( $items ) => array_map( static fn( $i ) => $i['id'], $items );

	foreach ( $tree['kategorie'] as $k ) {
		$all_k = $k['polozky'];
		foreach ( $k['podkategorie'] as $pk ) $all_k = array_merge( $all_k, $pk['polozky'] );

		if ( $a['osetrenie'] !== '' ) {
			foreach ( $all_k as $i ) {
				if ( bs_cennik_slug_eq( $i['slug'], $a['osetrenie'] ) ) {
					$out['vyber']   = 'k:' . $k['id'];
					$out['polozky'] = [ $i['id'] ];
					return $out;
				}
			}
			continue;
		}
		if ( $a['podkategoria'] !== '' ) {
			foreach ( $k['podkategorie'] as $pk ) {
				if ( bs_cennik_slug_eq( $pk['slug'], $a['podkategoria'] ) || bs_cennik_slug_eq( $pk['nazov'], $a['podkategoria'] ) ) {
					$out['vyber'] = 'p:' . $pk['id'];
					if ( $filters ) $out['polozky'] = $ids( $pick( $pk['polozky'] ) );
					return $out;
				}
			}
			continue;
		}
		if ( $a['kategoria'] !== '' && ( bs_cennik_slug_eq( $k['slug'], $a['kategoria'] ) || bs_cennik_slug_eq( $k['nazov'], $a['kategoria'] ) ) ) {
			$out['vyber'] = 'k:' . $k['id'];
			if ( $filters ) {
				$items = $pick( $k['polozky'] );
				foreach ( $k['podkategorie'] as $pk ) {
					if ( $ibapk && ! $in( $pk['slug'], $ibapk ) ) continue;
					if ( $okrpk && $in( $pk['slug'], $okrpk ) ) continue;
					$items = array_merge( $items, $pick( $pk['polozky'] ) );
				}
				$out['polozky'] = $ids( $items ) ?: [ -1 ];
			}
			return $out;
		}
	}
	if ( $a['kategoria'] !== '' || $a['podkategoria'] !== '' || $a['osetrenie'] !== '' ) {
		$out['vyber'] = 'x:0'; // nenájdené
	}
	return $out;
}
