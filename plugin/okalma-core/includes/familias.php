<?php
/**
 * Las 17 familias de okalma.es como categorías de producto de WooCommerce.
 * Cada categoría guarda su número (1–17) en el metadato `okalma_familia`, que es lo que envía el conector.
 */

defined( 'ABSPATH' ) || exit;

function okalma_familias() {
	return [
		1  => [ 'Herramienta manual', 'manual' ],
		2  => [ 'Herramienta neumática', 'neum' ],
		3  => [ 'Maquinaria', 'maq' ],
		4  => [ 'Abrasivo, corte y taladro', 'abr' ],
		5  => [ 'Pintura, químicos y adhesivos', 'pint' ],
		6  => [ 'Cerrajería', 'cerr' ],
		7  => [ 'Material eléctrico', 'elec' ],
		8  => [ 'Fijación', 'fij' ],
		9  => [ 'Cable, cadena y cordelería', 'cable' ],
		10 => [ 'Material de seguridad', 'seg' ],
		11 => [ 'Señalética', 'sen' ],
		12 => [ 'Automoción y engrase', 'auto' ],
		13 => [ 'Agrícola y jardinería', 'agro' ],
		14 => [ 'Tornillería', 'torn' ],
		15 => [ 'Autoservicio', 'asv' ],
		16 => [ 'Maquinaria electro-portátil', 'epo' ],
		17 => [ 'Oficina', 'ofi' ],
	];
}

function okalma_create_familias() {
	foreach ( okalma_familias() as $num => [ $name, $icon ] ) {
		if ( okalma_familia_term_id( $num ) ) {
			continue;
		}
		$term = term_exists( $name, 'product_cat' );
		if ( ! $term ) {
			$term = wp_insert_term( $name, 'product_cat' );
		}
		if ( is_wp_error( $term ) ) {
			continue;
		}
		$term_id = (int) $term['term_id'];
		update_term_meta( $term_id, 'okalma_familia', $num );
		update_term_meta( $term_id, 'okalma_icono', $icon );
		update_term_meta( $term_id, 'order', $num );
	}
}

/** Devuelve el id de la categoría de una familia (por número 1–17 o por nombre), o 0. */
function okalma_familia_term_id( $familia ) {
	if ( is_numeric( $familia ) ) {
		$terms = get_terms( [
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'meta_key'   => 'okalma_familia',
			'meta_value' => (int) $familia,
			'fields'     => 'ids',
		] );
		return $terms ? (int) $terms[0] : 0;
	}
	$term = get_term_by( 'name', (string) $familia, 'product_cat' );
	return $term ? (int) $term->term_id : 0;
}
