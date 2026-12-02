<?php
/**
 * Pistola de códigos de barras y preparación de pedidos en la tablet.
 *
 * - Busca el artículo por su código: el EAN que viene de SQL Pyme, la referencia o un código añadido en la tablet.
 * - Artículos sin código: al pasar la pistola por uno que la web no conoce, se dice una vez qué artículo es y la web
 *   lo recuerda. Esos códigos salen en una lista (Ajustes y conexión) para pasarlos también a SQL Pyme.
 * - Cantidad cogida por línea (cada lectura suma 1) y foto del artículo con la cámara de la tablet.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Codigos {

	const META = '_okalma_codigo_barras';

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'admin_post_okalma_codigos_csv', [ __CLASS__, 'csv' ] );
	}

	public static function routes() {
		$p = [ 'Okalma_Staff', 'permission' ];
		register_rest_route( Okalma_Sync::NS, '/staff/codigo', [ 'methods' => 'GET', 'callback' => [ __CLASS__, 'buscar_rest' ], 'permission_callback' => $p ] );
		register_rest_route( Okalma_Sync::NS, '/staff/productos/(?P<id>\d+)/codigo', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'asignar' ], 'permission_callback' => $p ] );
		register_rest_route( Okalma_Sync::NS, '/staff/productos/(?P<id>\d+)/foto', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'foto' ], 'permission_callback' => fn() => current_user_can( Okalma_Staff::CAP ) && current_user_can( 'upload_files' ) ] );
		register_rest_route( Okalma_Sync::NS, '/staff/pedidos/(?P<id>\d+)/cogido', [ 'methods' => 'POST', 'callback' => [ __CLASS__, 'cogido' ], 'permission_callback' => $p ] );
	}

	public static function limpiar( $codigo ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9\-.\/]/', '', (string) $codigo ) );
	}

	/** Artículo con este código de barras o referencia, o null. */
	public static function producto( $codigo ) {
		$c = self::limpiar( $codigo );
		if ( strlen( $c ) < 3 ) {
			return null;
		}
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s LIMIT 1", self::META, $c ) );
		if ( ! $id && function_exists( 'wc_get_product_id_by_global_unique_id' ) && preg_match( '/^[\d\-]+$/', $c ) ) {
			$id = wc_get_product_id_by_global_unique_id( $c );
		}
		if ( ! $id ) {
			$id = wc_get_product_id_by_sku( $c ) ?: wc_get_product_id_by_sku( strtolower( $c ) );
		}
		$p = $id ? wc_get_product( $id ) : null;
		return $p && $p->get_status() !== 'trash' ? $p : null;
	}

	/** Todos los códigos que sirven para un artículo (para comparar en la tablet sin preguntar al servidor). */
	public static function codigos( WC_Product $p ) {
		$c = array_merge( [ $p->get_sku(), method_exists( $p, 'get_global_unique_id' ) ? $p->get_global_unique_id() : '' ], (array) get_post_meta( $p->get_id(), self::META ) );
		return array_values( array_unique( array_filter( array_map( [ __CLASS__, 'limpiar' ], $c ) ) ) );
	}

	public static function buscar_rest( WP_REST_Request $r ) {
		$p = self::producto( $r->get_param( 'c' ) );
		return $p ? Okalma_Staff::product_array( $p ) : new WP_Error( 'okalma_codigo', 'Código desconocido.', [ 'status' => 404 ] );
	}

	public static function asignar( WP_REST_Request $r ) {
		$p = wc_get_product( (int) $r['id'] );
		$c = self::limpiar( $r->get_json_params()['codigo'] ?? '' );
		if ( ! $p || strlen( $c ) < 4 ) {
			return new WP_Error( 'okalma_codigo', 'Falta el artículo o el código.', [ 'status' => 400 ] );
		}
		$otro = self::producto( $c );
		if ( $otro && $otro->get_id() !== $p->get_id() ) {
			return new WP_Error( 'okalma_codigo', 'Ese código ya es de «' . $otro->get_name() . '».', [ 'status' => 409 ] );
		}
		if ( ! $otro ) {
			add_post_meta( $p->get_id(), self::META, $c );
			$lista = (array) get_option( 'okalma_codigos_nuevos', [] );
			$lista[] = [ 'ref' => $p->get_sku(), 'nombre' => $p->get_name(), 'codigo' => $c, 'fecha' => wp_date( 'Y-m-d H:i' ), 'por' => wp_get_current_user()->display_name ];
			update_option( 'okalma_codigos_nuevos', array_slice( $lista, -2000 ), false );
			Okalma_Whatsapp::borrar_indice();
		}
		return Okalma_Staff::product_array( $p );
	}

	/** Foto desde la cámara de la tablet: pasa a ser la imagen del artículo en la tienda. */
	public static function foto( WP_REST_Request $r ) {
		$p     = wc_get_product( (int) $r['id'] );
		$files = $r->get_file_params();
		if ( ! $p || empty( $files['foto'] ) ) {
			return new WP_Error( 'okalma_foto', 'Falta la foto.', [ 'status' => 400 ] );
		}
		if ( ! @getimagesize( $files['foto']['tmp_name'] ) ) {
			return new WP_Error( 'okalma_foto', 'El archivo no es una foto.', [ 'status' => 400 ] );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$files['foto']['name'] = sanitize_title( $p->get_sku() ?: $p->get_name() ) . '.' . ( pathinfo( $files['foto']['name'], PATHINFO_EXTENSION ) ?: 'jpg' );
		$_FILES['foto'] = $files['foto'];
		$id = media_handle_upload( 'foto', $p->get_id(), [ 'post_title' => $p->get_name() ], [ 'test_form' => false ] );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		update_post_meta( $id, '_wp_attachment_image_alt', $p->get_name() );
		$p->set_image_id( $id );
		$p->save();
		return Okalma_Staff::product_array( wc_get_product( $p->get_id() ) );
	}

	/** Cantidad cogida de una línea; la línea queda hecha cuando se ha cogido todo. */
	public static function cogido( WP_REST_Request $r ) {
		$o = wc_get_order( (int) $r['id'] );
		$d = $r->get_json_params();
		$item_id = absint( $d['item_id'] ?? 0 );
		$item    = $o ? $o->get_item( $item_id ) : null;
		if ( ! $item ) {
			return new WP_Error( 'okalma_linea', 'Línea no encontrada.', [ 'status' => 404 ] );
		}
		$cog = (array) $o->get_meta( '_okalma_cogido' );
		$n   = max( 0, (float) ( $d['cantidad'] ?? 0 ) );
		$cog[ $item_id ] = $n;
		$hechas = (array) $o->get_meta( '_okalma_preparado_lineas' );
		$hechas[ $item_id ] = $n >= (float) $item->get_quantity() ? 1 : 0;
		$o->update_meta_data( '_okalma_cogido', array_filter( $cog ) );
		$o->update_meta_data( '_okalma_preparado_lineas', array_filter( $hechas ) );
		if ( $o->get_status() === 'processing' ) {
			$o->update_status( 'preparando', 'Preparación empezada en la tablet por ' . wp_get_current_user()->display_name . '.' );
		}
		$o->save();
		return Okalma_Staff::order_array( wc_get_order( $o->get_id() ) );
	}

	/** Códigos añadidos en la tablet, en CSV para pasarlos a SQL Pyme. */
	public static function csv() {
		check_admin_referer( 'okalma_codigos_csv' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=codigos-de-barras-nuevos-' . wp_date( 'Y-m-d' ) . '.csv' );
		$f = fopen( 'php://output', 'w' );
		fwrite( $f, "\xEF\xBB\xBF" );
		fputcsv( $f, [ 'referencia', 'articulo', 'codigo_barras', 'fecha', 'por' ], ';' );
		foreach ( (array) get_option( 'okalma_codigos_nuevos', [] ) as $l ) {
			fputcsv( $f, [ $l['ref'], $l['nombre'], $l['codigo'], $l['fecha'], $l['por'] ], ';' );
		}
		fclose( $f );
		exit;
	}
}
