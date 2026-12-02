<?php
/**
 * Datos de ejemplo (58 artículos y 6 máquinas de alquiler) para ver la web funcionando antes de conectar SQL Pyme.
 *
 * - Se cargan desde OKALMA → Ajustes y conexión → «Cargar datos de ejemplo».
 * - Mientras están cargados, la tienda avisa «Datos de ejemplo» en lugar de la hora de sincronización.
 * - Se borran solos la primera vez que el conector envía artículos o alquileres reales
 *   (o con el botón «Borrar datos de ejemplo»). Los pedidos de prueba no se borran.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Demo {

	const OPTION = 'okalma_demo';
	const META   = '_okalma_demo';

	/** Evita que la propia carga de ejemplo dispare el borrado. */
	private static $cargando = false;

	public static function activo() {
		return (bool) get_option( self::OPTION );
	}

	/** Llamado antes de cada sincronización real: retira los datos de ejemplo. */
	public static function antes_de_sincronizar() {
		if ( ! self::$cargando && self::activo() ) {
			self::borrar();
		}
	}

	public static function cargar() {
		self::$cargando = true;
		$dir  = OKALMA_DIR . '/demo/';
		$arts = json_decode( (string) file_get_contents( $dir . 'articulos.json' ), true )['articulos'] ?? [];
		$alq  = json_decode( (string) file_get_contents( $dir . 'alquiler.json' ), true ) ?: [];

		$creados = 0;
		wp_defer_term_counting( true );
		foreach ( $arts as $a ) {
			$r = Okalma_Sync::upsert( $a );
			if ( ! is_wp_error( $r ) ) {
				$id = wc_get_product_id_by_sku( $a['ref'] );
				update_post_meta( $id, self::META, 1 );
				$creados++;
			}
		}
		wp_defer_term_counting( false );

		// La ocupación del ejemplo va en días desde hoy, para que siempre haya máquinas fuera y libres.
		$hoy       = current_time( 'Y-m-d' );
		$ocupacion = array_map( fn( $o ) => [
			'ref'   => $o['ref'],
			'desde' => gmdate( 'Y-m-d', strtotime( "$hoy {$o['desde']} days UTC" ) ),
			'hasta' => gmdate( 'Y-m-d', strtotime( "$hoy {$o['hasta']} days UTC" ) ),
		], $alq['ocupacion_dias'] ?? [] );
		$req = new WP_REST_Request( 'POST' );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_body( wp_json_encode( [ 'maquinas' => $alq['maquinas'] ?? [], 'ocupacion' => $ocupacion ] ) );
		Okalma_Alquiler::post_alquiler( $req );

		update_option( self::OPTION, time(), false );
		self::$cargando = false;
		return [ 'articulos' => $creados, 'maquinas' => count( $alq['maquinas'] ?? [] ) ];
	}

	public static function borrar() {
		global $wpdb;
		$ids = get_posts( [ 'post_type' => 'product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'meta_key' => self::META, 'meta_value' => 1 ] );
		foreach ( $ids as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$p->delete( true );
			}
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Okalma_Alquiler::table() . ' WHERE origen = %s', 'erp' ) );
		delete_option( 'okalma_maquinas' );
		delete_option( self::OPTION );
		return count( $ids );
	}
}
