<?php
/**
 * Admin: jedna obrazovka „Cenník“.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'admin_menu', static function () {
	add_menu_page( 'Cenník', 'Cenník', bs_cennik_cap(), 'bs-cennik', 'bs_cennik_admin_page', 'dashicons-tag', 21 );
	add_submenu_page( 'bs-cennik', 'Upraviť cenník', 'Upraviť cenník', bs_cennik_cap(), 'bs-cennik', 'bs_cennik_admin_page' );
} );

add_action( 'admin_enqueue_scripts', static function ( $hook ) {
	if ( $hook !== 'toplevel_page_bs-cennik' ) return;
	wp_enqueue_style( 'bs-cennik-admin', BS_CENNIK_URL . 'assets/admin.css', [ 'dashicons' ], bs_cennik_asset_ver( 'admin.css' ) );
	wp_enqueue_script( 'bs-cennik-admin', BS_CENNIK_URL . 'assets/admin.js', [ 'jquery', 'jquery-ui-sortable', 'wp-api-fetch' ], bs_cennik_asset_ver( 'admin.js' ), true );
	wp_add_inline_script( 'bs-cennik-admin', 'window.bsCennik = ' . wp_json_encode( [
		'tree'     => bs_cennik_get_tree(),
		'usage'    => (object) bs_cennik_usage(),
		'cennikUrl' => bs_cennik_main_page_url(),
		'pdfUrl'    => bs_cennik_pdf_url(),
		'rezervacie' => defined( 'REZERVACIE_VERSION' ),
	], JSON_UNESCAPED_UNICODE ) . ';', 'before' );
} );

/** URL stránky, kde je celý cenník (na odkaz „Pozrieť na webe“). */
function bs_cennik_main_page_url() {
	$usage = bs_cennik_usage();
	if ( ! empty( $usage['all'][0]['view'] ) ) return $usage['all'][0]['view'];
	return home_url( '/' );
}

function bs_cennik_admin_page() {
	echo '<div class="wrap bsc-wrap"><div id="bsc-app"><p>Načítavam cenník…</p></div>';
	echo '<noscript>Na úpravu cenníka je potrebný zapnutý JavaScript.</noscript></div>';
}
