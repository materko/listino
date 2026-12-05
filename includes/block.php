<?php
/**
 * Blok „Cenník“ pre editor (Gutenberg).
 */
if ( ! defined( 'ABSPATH' ) ) exit;

add_action( 'init', static function () {
	bs_cennik_register_style();
	wp_register_script(
		'bs-cennik-block',
		BS_CENNIK_URL . 'assets/block.js',
		[ 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-api-fetch', 'wp-url' ],
		bs_cennik_asset_ver( 'block.js' ),
		true
	);
	wp_add_inline_script( 'bs-cennik-block', 'window.bsCennikBlock = ' . wp_json_encode( [
		'adminUrl' => admin_url( 'admin.php?page=bs-cennik' ),
	] ) . ';', 'before' );

	register_block_type( BS_CENNIK_PATH . 'block', [
		'render_callback' => static function ( $attrs ) {
			$attrs = (array) $attrs;
			if ( empty( $attrs['vyber'] ) ) {
				return ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ? '<p class="bs-cennik__prazdny">Vyberte vpravo, ktorú časť cenníka zobraziť.</p>' : '';
			}
			$extra = trim( ( $attrs['className'] ?? '' ) . ( ! empty( $attrs['align'] ) ? ' align' . $attrs['align'] : '' ) );
			return bs_cennik_render( [
				'vyber'     => $attrs['vyber'],
				'polozky'   => $attrs['polozky'] ?? [],
				'nadpis'    => ! empty( $attrs['nadpis'] ),
				'platnost'  => ! empty( $attrs['platnost'] ),
				'menu'      => ! empty( $attrs['menu'] ),
				'className' => $extra,
			] );
		},
	] );
} );
