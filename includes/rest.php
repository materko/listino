<?php
/**
 * REST API pre obrazovku Cenník a blok v editore.
 */
if ( ! defined( 'ABSPATH' ) ) exit;

/** Kto smie upravovať cenník (predvolene každý, kto smie upravovať stránky – aj rola Editor). */
function bs_cennik_cap() {
	return apply_filters( 'bs_cennik_cap', 'edit_pages' );
}

add_action( 'rest_api_init', static function () {
	$ns   = 'bs-cennik/v1';
	$edit = static fn() => current_user_can( bs_cennik_cap() );

	register_rest_route( $ns, '/strom', [
		[
			'methods'             => 'GET',
			'permission_callback' => static fn() => current_user_can( 'edit_posts' ),
			'callback'            => static fn() => rest_ensure_response( bs_cennik_get_tree() ),
		],
		[
			'methods'             => 'POST',
			'permission_callback' => $edit,
			'callback'            => static function ( WP_REST_Request $req ) {
				$tree = $req->get_json_params();
				if ( (int) ( $tree['rev'] ?? 0 ) !== (int) get_option( 'bs_cennik_rev', 1 ) ) {
					return new WP_Error( 'bs_cennik_conflict', 'Cenník medzitým zmenil niekto iný (alebo iné okno). Načítajte stránku znova – vaše zmeny sa neuložili.', [ 'status' => 409 ] );
				}
				$res = bs_cennik_save_tree( $tree, 'Uloženie' );
				if ( is_wp_error( $res ) ) return $res;
				$res['usage'] = (object) bs_cennik_usage();
				return rest_ensure_response( $res );
			},
		],
	] );

	register_rest_route( $ns, '/historia', [
		'methods'             => 'GET',
		'permission_callback' => $edit,
		'callback'            => static fn() => rest_ensure_response( bs_cennik_history_list() ),
	] );

	register_rest_route( $ns, '/historia/(?P<id>\d+)/obnovit', [
		'methods'             => 'POST',
		'permission_callback' => $edit,
		'callback'            => static function ( WP_REST_Request $req ) {
			$res = bs_cennik_history_restore( (int) $req['id'] );
			return is_wp_error( $res ) ? $res : rest_ensure_response( $res );
		},
	] );

	register_rest_route( $ns, '/pouzitie', [
		'methods'             => 'GET',
		'permission_callback' => $edit,
		'callback'            => static fn() => rest_ensure_response( (object) bs_cennik_usage() ),
	] );
} );
