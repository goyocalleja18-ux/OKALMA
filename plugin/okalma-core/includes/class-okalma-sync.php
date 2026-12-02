<?php
/**
 * Sincronización de artículos y stock desde SQL Pyme.
 *
 * El conector instalado en la tienda llama a:
 *   POST /wp-json/okalma/v1/articulos   cabecera X-Okalma-Key: <clave>
 * con un lote de hasta 500 artículos. Crea los que no existen (por referencia = SKU) y actualiza
 * precio y stock de los que ya existen. Nombre, descripción y fotos solo se rellenan al crear,
 * para no pisar lo que la tienda edite en la web.
 * Al stock recibido se le restan las ventas de la web que el conector aún no ha recogido.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Sync {

	const NS        = 'okalma/v1';
	const MAX_BATCH = 500;

	/** Ventas web pendientes de pasar a SQL Pyme, que se descuentan del stock recibido. */
	private static $pendientes = [];

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
	}

	public static function routes() {
		register_rest_route( self::NS, '/articulos', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'post_articulos' ],
			'permission_callback' => [ __CLASS__, 'connector_permission' ],
		] );
		register_rest_route( self::NS, '/estado', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'get_estado' ],
			'permission_callback' => [ __CLASS__, 'connector_permission' ],
		] );
	}

	/** Solo el conector, con su clave. */
	public static function connector_permission( WP_REST_Request $request ) {
		if ( Okalma_Settings::check_api_key( $request->get_header( 'x_okalma_key' ) ) ) {
			return true;
		}
		return new WP_Error( 'okalma_clave', 'Clave del conector no válida.', [ 'status' => 401 ] );
	}

	public static function get_estado() {
		return [
			'version'            => OKALMA_VERSION,
			'woocommerce'        => WC()->version,
			'ultima_sync'        => [
				'articulos' => (int) get_option( 'okalma_last_sync_articulos', 0 ),
				'alquiler'  => (int) get_option( 'okalma_last_sync_alquiler', 0 ),
			],
			'pedidos_pendientes' => count( Okalma_Pedidos::pending_ids() ),
		];
	}

	public static function post_articulos( WP_REST_Request $request ) {
		$items = $request->get_json_params()['articulos'] ?? null;
		if ( ! is_array( $items ) ) {
			return new WP_Error( 'okalma_formato', 'Falta la lista "articulos".', [ 'status' => 400 ] );
		}
		if ( count( $items ) > self::MAX_BATCH ) {
			return new WP_Error( 'okalma_lote', 'Máximo ' . self::MAX_BATCH . ' artículos por envío.', [ 'status' => 413 ] );
		}

		Okalma_Demo::antes_de_sincronizar(); // los datos de ejemplo se retiran con la primera sincronización real
		wp_defer_term_counting( true );
		self::$pendientes = Okalma_Pedidos::pending_quantities();
		$resumen          = [ 'recibidos' => count( $items ), 'creados' => 0, 'actualizados' => 0, 'sin_cambios' => 0, 'errores' => [] ];
		foreach ( $items as $i => $item ) {
			$result = self::upsert( (array) $item );
			if ( is_wp_error( $result ) ) {
				$resumen['errores'][] = [ 'posicion' => $i, 'ref' => $item['ref'] ?? null, 'error' => $result->get_error_message() ];
			} else {
				$resumen[ $result ]++;
			}
		}
		wp_defer_term_counting( false );

		Okalma_Settings::log_sync( 'articulos', [
			'recibidos'    => $resumen['recibidos'],
			'creados'      => $resumen['creados'],
			'actualizados' => $resumen['actualizados'],
			'errores'      => count( $resumen['errores'] ),
		] );
		return $resumen;
	}

	/**
	 * Crea o actualiza un artículo. Devuelve 'creados', 'actualizados', 'sin_cambios' o WP_Error.
	 * Campos: ref*, nombre*, precio_neto*, stock*, familia, marca, unidad, caja, descripcion, ean, activo.
	 */
	public static function upsert( array $a ) {
		$ref = isset( $a['ref'] ) ? trim( (string) $a['ref'] ) : '';
		if ( $ref === '' ) {
			return new WP_Error( 'ref', 'Falta la referencia.' );
		}
		if ( ! isset( $a['precio_neto'] ) || ! is_numeric( $a['precio_neto'] ) || $a['precio_neto'] < 0 ) {
			return new WP_Error( 'precio', "Precio no válido en $ref." );
		}
		if ( ! isset( $a['stock'] ) || ! is_numeric( $a['stock'] ) ) {
			return new WP_Error( 'stock', "Stock no válido en $ref." );
		}

		$id      = wc_get_product_id_by_sku( $ref );
		$product = $id ? wc_get_product( $id ) : null;
		$is_new  = ! $product;

		if ( $is_new ) {
			if ( empty( $a['nombre'] ) ) {
				return new WP_Error( 'nombre', "Falta el nombre de $ref." );
			}
			$product = new WC_Product_Simple();
			$product->set_sku( $ref );
			$product->set_name( sanitize_text_field( $a['nombre'] ) );
			$product->set_description( wp_kses_post( $a['descripcion'] ?? '' ) );
			$product->set_status( 'publish' );
			$product->set_manage_stock( true );
			$product->set_tax_status( 'taxable' );
		} elseif ( ! $product->is_type( 'simple' ) ) {
			return new WP_Error( 'tipo', "$ref existe en la web pero no es un artículo simple." );
		}

		$before = [ $product->get_regular_price(), $product->get_stock_quantity(), $product->get_status() ];

		$product->set_regular_price( wc_format_decimal( $a['precio_neto'], 4 ) );
		$product->set_stock_quantity( max( 0, (int) floor( (float) $a['stock'] - ( self::$pendientes[ $ref ] ?? 0 ) ) ) );
		if ( isset( $a['activo'] ) ) {
			$product->set_status( $a['activo'] ? 'publish' : 'draft' );
		}
		if ( ! empty( $a['familia'] ) ) {
			$cat = okalma_familia_term_id( $a['familia'] );
			if ( $cat && ! in_array( $cat, $product->get_category_ids(), true ) ) {
				$product->set_category_ids( [ $cat ] );
			}
		}
		if ( ! empty( $a['ean'] ) ) {
			$product->set_global_unique_id( preg_replace( '/\D/', '', (string) $a['ean'] ) );
		}
		$product->update_meta_data( '_okalma_unidad', sanitize_text_field( $a['unidad'] ?? 'ud' ) );
		$product->update_meta_data( '_okalma_caja', max( 1, (int) ( $a['caja'] ?? 1 ) ) );
		$product->update_meta_data( '_okalma_sync', time() );

		try {
			$id = $product->save();
		} catch ( Exception $e ) {
			return new WP_Error( 'guardar', "$ref: " . $e->getMessage() );
		}

		if ( ! empty( $a['marca'] ) && taxonomy_exists( 'product_brand' ) ) {
			wp_set_object_terms( $id, sanitize_text_field( $a['marca'] ), 'product_brand' );
		}

		if ( $is_new ) {
			return 'creados';
		}
		$after = [ $product->get_regular_price(), $product->get_stock_quantity(), $product->get_status() ];
		return $before == $after ? 'sin_cambios' : 'actualizados';
	}
}
