<?php
/**
 * Utilidades de las pantallas del personal (Pedido por teléfono y Almacén): permisos, búsquedas y estilos comunes.
 * Todas las rutas /okalma/v1/staff/... exigen sesión iniciada con permiso de gestionar pedidos.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Staff {

	const CAP = 'edit_shop_orders';

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 5 );
	}

	/** Menú propio «OKALMA» con las pantallas del día a día arriba del todo. */
	public static function menu() {
		add_menu_page( 'OKALMA', 'OKALMA', self::CAP, Okalma_Panel::PARENT, [ 'Okalma_Panel', 'resumen' ], 'dashicons-store', 2 );
		// Primera opción del menú con su propio nombre (si no, WordPress repetiría «OKALMA»).
		add_submenu_page( Okalma_Panel::PARENT, 'Resumen del día', 'Resumen del día', self::CAP, Okalma_Panel::PARENT, [ 'Okalma_Panel', 'resumen' ] );
	}

	public static function permission() {
		return current_user_can( self::CAP );
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/staff/productos', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'search_products' ],
			'permission_callback' => [ __CLASS__, 'permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/staff/clientes', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'search_customers' ],
			'permission_callback' => [ __CLASS__, 'permission' ],
		] );
	}

	public static function enqueue( $script ) {
		wp_enqueue_style( 'okalma-staff', OKALMA_URL . 'assets/staff.css', [], OKALMA_VERSION );
		wp_enqueue_script( 'okalma-' . $script, OKALMA_URL . 'assets/' . $script . '.js', [ 'wp-api-fetch' ], OKALMA_VERSION, true );
		wp_localize_script( 'okalma-' . $script, 'OKALMA_STAFF', [
			'ns'         => Okalma_Sync::NS,
			'admin'      => admin_url(),
			'almacen'    => admin_url( 'admin.php?page=okalma-almacen' ),
			'telefono'   => admin_url( 'admin.php?page=okalma-telefono' ),
			'whatsapp'   => admin_url( 'admin.php?page=okalma-whatsapp' ),
			'preparar'   => admin_url( 'admin.php?page=okalma-almacen&preparar=' ),
			'kiosk'      => ! empty( $_GET['pantalla'] ),
			'tienda_wa'  => Okalma_Settings::wa_numero(),
			'imprimir'   => admin_url( 'admin.php?page=okalma-almacen&imprimir=' ),
			'iva'        => 0.21,
			'portes'     => Okalma_Envios::portes(),
			'gratis'     => Okalma_Envios::gratis_desde(),
			'usuario'    => wp_get_current_user()->display_name,
		] );
	}

	/** Artículos por referencia, código de barras o nombre. */
	public static function search_products( WP_REST_Request $request ) {
		$q = trim( (string) $request->get_param( 'q' ) );
		if ( mb_strlen( $q ) < 2 ) {
			return [];
		}
		$ids = [];
		if ( $id = wc_get_product_id_by_sku( $q ) ) {
			$ids[] = $id;
		}
		if ( preg_match( '/^\d{8,14}$/', $q ) && function_exists( 'wc_get_product_id_by_global_unique_id' ) && ( $id = wc_get_product_id_by_global_unique_id( $q ) ) ) {
			$ids[] = $id;
		}
		$ids = array_merge( $ids, wc_get_products( [ 'limit' => 20, 'status' => 'publish', 'type' => 'simple', 'sku' => $q, 'return' => 'ids' ] ) );
		$ids = array_merge( $ids, wc_get_products( [ 'limit' => 20, 'status' => 'publish', 'type' => 'simple', 's' => $q, 'return' => 'ids' ] ) );
		$out = [];
		foreach ( array_slice( array_unique( $ids ), 0, 20 ) as $id ) {
			$p = wc_get_product( $id );
			if ( $p ) {
				$out[] = self::product_array( $p );
			}
		}
		return $out;
	}

	public static function product_array( WC_Product $p ) {
		return [
			'id'      => $p->get_id(),
			'sku'     => $p->get_sku(),
			'nombre'  => $p->get_name(),
			'neto'    => (float) wc_get_price_excluding_tax( $p ),
			'pvp'     => (float) wc_get_price_including_tax( $p ),
			'stock'   => $p->managing_stock() ? (float) $p->get_stock_quantity() : null,
			'unidad'  => $p->get_meta( '_okalma_unidad' ) ?: 'ud',
			'caja'    => max( 1, (int) $p->get_meta( '_okalma_caja' ) ),
			'foto'    => $p->get_image_id() ? (string) wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '',
			'codigos' => Okalma_Codigos::codigos( $p ),
		];
	}

	/** Clientes registrados por nombre, empresa, correo, teléfono o NIF, con sus últimos pedidos. */
	public static function search_customers( WP_REST_Request $request ) {
		$q = trim( (string) $request->get_param( 'q' ) );
		if ( mb_strlen( $q ) < 2 ) {
			return [];
		}
		$users = get_users( [
			'number'     => 15,
			'role__in'   => [ 'customer', 'subscriber', 'administrator', 'shop_manager' ],
			'search'     => '*' . $q . '*',
			'search_columns' => [ 'user_login', 'user_email', 'display_name' ],
			'fields'     => 'ID',
		] );
		$meta = get_users( [
			'number'     => 15,
			'fields'     => 'ID',
			'meta_query' => [
				'relation' => 'OR',
				[ 'key' => 'billing_company', 'value' => $q, 'compare' => 'LIKE' ],
				[ 'key' => 'billing_phone', 'value' => preg_replace( '/\s+/', '', $q ), 'compare' => 'LIKE' ],
				[ 'key' => 'billing_last_name', 'value' => $q, 'compare' => 'LIKE' ],
				[ 'key' => 'billing_first_name', 'value' => $q, 'compare' => 'LIKE' ],
				[ 'key' => 'billing_nif', 'value' => strtoupper( $q ), 'compare' => 'LIKE' ],
			],
		] );
		$out = [];
		foreach ( array_slice( array_unique( array_merge( $users, $meta ) ), 0, 15 ) as $uid ) {
			$out[] = self::customer_array( (int) $uid );
		}
		return $out;
	}

	public static function customer_array( $uid ) {
		$c      = new WC_Customer( $uid );
		$orders = wc_get_orders( [ 'customer_id' => $uid, 'limit' => 5, 'orderby' => 'date', 'order' => 'DESC' ] );
		return [
			'id'        => $uid,
			'nombre'    => trim( $c->get_billing_first_name() . ' ' . $c->get_billing_last_name() ) ?: $c->get_display_name(),
			'empresa'   => $c->get_billing_company(),
			'email'     => $c->get_billing_email() ?: $c->get_email(),
			'telefono'  => $c->get_billing_phone(),
			'nif'       => (string) get_user_meta( $uid, 'billing_nif', true ),
			'tarifa'    => ( $emp = Okalma_Empresas::cliente( $uid ) ) ? ( ( $emp->datos['tarifa'] ?? '' ) ?: 'Cuenta de empresa' ) . ' · nº ' . $emp->codigo : '',
			'direccion' => $c->get_billing_address_1(),
			'cp'        => $c->get_billing_postcode(),
			'poblacion' => $c->get_billing_city(),
			'pedidos'   => array_map( fn( $o ) => [
				'id'     => $o->get_id(),
				'numero' => $o->get_order_number(),
				'fecha'  => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'd/m/Y' ) : '',
				'total'  => html_entity_decode( wp_strip_all_tags( wc_price( $o->get_total() ) ) ),
				'estado' => wc_get_order_status_name( $o->get_status() ),
				'lineas' => count( $o->get_items() ),
			], $orders ),
		];
	}

	/** Resumen de un pedido para el almacén y la pantalla de teléfono. */
	public static function order_array( WC_Order $o ) {
		$hechas = (array) $o->get_meta( '_okalma_preparado_lineas' );
		$cogido = (array) $o->get_meta( '_okalma_cogido' );
		$lineas = [];
		foreach ( $o->get_items() as $item_id => $item ) {
			$p        = $item->get_product();
			$lineas[] = [
				'item_id'  => $item_id,
				'ref'      => $p ? $p->get_sku() : '',
				'nombre'   => $item->get_name(),
				'cantidad' => wc_stock_amount( $item->get_quantity() ),
				'libre'    => ! $p,
				'hecho'    => ! empty( $hechas[ $item_id ] ),
				'cogido'   => (float) ( $cogido[ $item_id ] ?? ( ! empty( $hechas[ $item_id ] ) ? $item->get_quantity() : 0 ) ),
				'producto_id' => $p ? $p->get_id() : 0,
				'caja'     => $p ? max( 1, (int) $p->get_meta( '_okalma_caja' ) ) : 1,
				'codigos'  => $p ? Okalma_Codigos::codigos( $p ) : [],
				'foto'     => $p && $p->get_image_id() ? (string) wp_get_attachment_image_url( $p->get_image_id(), 'thumbnail' ) : '',
				'stock'    => $p && $p->managing_stock() ? (float) $p->get_stock_quantity() : null,
			];
		}
		$recogida = Okalma_Estados::es_recogida( $o );
		return [
			'id'        => $o->get_id(),
			'numero'    => $o->get_order_number(),
			'estado'    => $o->get_status(),
			'estado_txt'=> wc_get_order_status_name( $o->get_status() ),
			'hora'      => $o->get_date_created() ? $o->get_date_created()->date_i18n( 'd/m H:i' ) : '',
			'cliente'   => $o->get_billing_company() ?: trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
			'telefono'  => $o->get_billing_phone(),
			'email'     => $o->get_billing_email(),
			'recogida'  => $recogida,
			'direccion' => $recogida ? '' : trim( implode( ', ', array_filter( [ $o->get_shipping_address_1() ?: $o->get_billing_address_1(), $o->get_shipping_postcode() ?: $o->get_billing_postcode(), $o->get_shipping_city() ?: $o->get_billing_city() ] ) ) ),
			'entrega_fecha' => (string) $o->get_meta( '_okalma_fecha_entrega' ),
			'origen'    => $o->get_meta( '_okalma_origen' ) ?: 'web',
			'notas'     => trim( (string) $o->get_meta( '_okalma_notas_llamada' ) ),
			'nota_cliente' => $o->get_customer_note(),
			'total'     => html_entity_decode( wp_strip_all_tags( wc_price( $o->get_total() ) ) ),
			'pago'      => $o->get_payment_method_title(),
			'lineas'    => $lineas,
			'seguimiento' => Okalma_Seguimiento::url( $o ),
			'editar'    => $o->get_edit_order_url(),
			'sqlpyme'   => Okalma_Albaranes::referencia( $o ),
			'documentos'=> Okalma_Albaranes::texto( $o ),
		];
	}
}
