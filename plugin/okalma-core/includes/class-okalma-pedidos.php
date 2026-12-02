<?php
/**
 * Salida de pedidos hacia SQL Pyme.
 *
 *   GET  /wp-json/okalma/v1/pedidos                    (con clave) pedidos de la web y del teléfono aún no pasados al ERP
 *   POST /wp-json/okalma/v1/pedidos/<id>/exportado     (con clave) { "erp_ref": "PV-26/01234" } los marca como pasados
 *
 * También añade al pago el campo NIF/CIF, necesario para facturar a empresas.
 */

defined( 'ABSPATH' ) || exit;

use Automattic\WooCommerce\Blocks\Package;
use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;

class Okalma_Pedidos {

	const FIELD_NIF = 'okalma/nif';
	const STATUSES  = [ 'processing', 'preparando', 'preparado', 'en-reparto', 'on-hold', 'completed' ];

	public static function init() {
		add_action( 'rest_api_init', [ __CLASS__, 'routes' ] );
		add_action( 'woocommerce_init', [ __CLASS__, 'register_nif_field' ] );
		add_filter( 'woocommerce_billing_fields', [ __CLASS__, 'classic_nif_field' ] );
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'flag_pending' ], 10, 4 );
	}

	/** Marca el pedido para el conector cuando pasa a un estado en que ya es firme. */
	public static function flag_pending( $id, $from, $to, $order ) {
		if ( in_array( $to, self::STATUSES, true ) && ! $order->get_meta( '_okalma_erp_ref' ) && ! $order->get_meta( '_okalma_erp_pendiente' ) ) {
			$order->update_meta_data( '_okalma_erp_pendiente', '1' );
			$order->save_meta_data();
		}
	}

	public static function routes() {
		register_rest_route( Okalma_Sync::NS, '/pedidos', [
			'methods'             => 'GET',
			'callback'            => [ __CLASS__, 'get_pedidos' ],
			'permission_callback' => [ 'Okalma_Sync', 'connector_permission' ],
		] );
		register_rest_route( Okalma_Sync::NS, '/pedidos/(?P<id>\d+)/exportado', [
			'methods'             => 'POST',
			'callback'            => [ __CLASS__, 'post_exportado' ],
			'permission_callback' => [ 'Okalma_Sync', 'connector_permission' ],
		] );
	}

	/** Campo NIF/CIF en el pago por bloques (el de WooCommerce por defecto). */
	public static function register_nif_field() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field( [
			'id'                => self::FIELD_NIF,
			'label'             => 'NIF / CIF (para la factura)',
			'optionalLabel'     => 'NIF / CIF (opcional, para la factura)',
			'location'          => 'contact',
			'type'              => 'text',
			'required'          => false,
			'sanitize_callback' => fn( $v ) => strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $v ) ),
			'validate_callback' => function ( $v ) {
				if ( $v !== '' && ! preg_match( '/^[A-Z0-9]{8,10}$/', $v ) ) {
					return new WP_Error( 'okalma_nif', 'Revisa el NIF/CIF: 9 caracteres, por ejemplo B12345678.' );
				}
			},
		] );
	}

	/** Mismo campo en el pago clásico, por si la plantilla usa el formulario antiguo. */
	public static function classic_nif_field( $fields ) {
		$fields['billing_nif'] = [ 'label' => 'NIF / CIF (para la factura)', 'required' => false, 'priority' => 35, 'class' => [ 'form-row-wide' ] ];
		return $fields;
	}

	public static function nif( WC_Order $order ) {
		if ( class_exists( CheckoutFields::class ) ) {
			$value = Package::container()->get( CheckoutFields::class )->get_field_from_object( self::FIELD_NIF, $order, 'other' );
			if ( $value ) {
				return $value;
			}
		}
		return (string) $order->get_meta( '_billing_nif' );
	}

	public static function pending_ids() {
		return wc_get_orders( [
			'status'     => self::STATUSES,
			'limit'      => 100,
			'orderby'    => 'date',
			'order'      => 'ASC',
			'return'     => 'ids',
			'meta_key'   => '_okalma_erp_pendiente',
			'meta_value' => '1',
		] );
	}

	/** Unidades vendidas en la web que SQL Pyme todavía no conoce: [ ref => cantidad ]. */
	public static function pending_quantities() {
		$out = [];
		foreach ( self::pending_ids() as $id ) {
			foreach ( wc_get_order( $id )->get_items() as $item ) {
				$product = $item->get_product();
				if ( $product && $product->get_sku() ) {
					$out[ $product->get_sku() ] = ( $out[ $product->get_sku() ] ?? 0 ) + (float) $item->get_quantity();
				}
			}
		}
		return $out;
	}

	public static function get_pedidos() {
		return array_map( fn( $id ) => self::to_array( wc_get_order( $id ) ), self::pending_ids() );
	}

	public static function to_array( WC_Order $o ) {
		$lineas = [];
		foreach ( $o->get_items() as $item ) {
			$product  = $item->get_product();
			$qty      = (float) $item->get_quantity();
			$lineas[] = [
				'ref'           => $product ? $product->get_sku() : '',
				'nombre'        => $item->get_name(),
				'libre'         => ! $product,
				'cantidad'      => $qty,
				'precio_unidad' => $qty ? round( (float) $item->get_subtotal() / $qty, 4 ) : 0,
				'descuento'     => round( (float) $item->get_subtotal() - (float) $item->get_total(), 2 ),
				'total_neto'    => round( (float) $item->get_total(), 2 ),
				'iva'           => round( (float) $item->get_total_tax(), 2 ),
			];
		}
		return [
			'id'       => $o->get_id(),
			'numero'   => $o->get_order_number(),
			'fecha'    => $o->get_date_created() ? $o->get_date_created()->format( 'c' ) : null,
			'estado'   => $o->get_status(),
			'origen'   => $o->get_meta( '_okalma_origen' ) ?: 'web',
			'pagado'   => $o->is_paid(),
			'pago'     => $o->get_payment_method_title(),
			'entrega'  => Okalma_Estados::es_recogida( $o ) ? 'recogida' : 'reparto',
			'cliente'  => [
				'id_web'      => $o->get_customer_id(),
				'nombre'      => trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() ),
				'empresa'     => $o->get_billing_company(),
				'nif'         => self::nif( $o ),
				'email'       => $o->get_billing_email(),
				'telefono'    => $o->get_billing_phone(),
				'direccion'   => trim( $o->get_billing_address_1() . ' ' . $o->get_billing_address_2() ),
				'cp'          => $o->get_billing_postcode(),
				'poblacion'   => $o->get_billing_city(),
				'erp_cliente' => get_user_meta( $o->get_customer_id(), 'okalma_erp_cliente', true ) ?: null,
			],
			'direccion_entrega' => trim( $o->get_shipping_address_1() . ' ' . $o->get_shipping_address_2() . ' ' . $o->get_shipping_postcode() . ' ' . $o->get_shipping_city() ),
			'envio'    => [ 'neto' => round( (float) $o->get_shipping_total(), 2 ), 'iva' => round( (float) $o->get_shipping_tax(), 2 ) ],
			'lineas'   => $lineas,
			'totales'  => [ 'neto' => round( (float) $o->get_total() - (float) $o->get_total_tax(), 2 ), 'iva' => round( (float) $o->get_total_tax(), 2 ), 'total' => round( (float) $o->get_total(), 2 ) ],
			'notas'    => $o->get_customer_note(),
			'notas_llamada' => (string) $o->get_meta( '_okalma_notas_llamada' ),
		];
	}

	public static function post_exportado( WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );
		if ( ! $order ) {
			return new WP_Error( 'okalma_pedido', 'Pedido no encontrado.', [ 'status' => 404 ] );
		}
		$erp = sanitize_text_field( $request->get_json_params()['erp_ref'] ?? '' );
		if ( $erp === '' ) {
			return new WP_Error( 'okalma_formato', 'Falta "erp_ref".', [ 'status' => 400 ] );
		}
		$order->update_meta_data( '_okalma_erp_ref', $erp );
		$order->delete_meta_data( '_okalma_erp_pendiente' );
		$order->add_order_note( "Pasado a SQL Pyme como $erp." );
		$order->save();
		return [ 'id' => $order->get_id(), 'erp_ref' => $erp ];
	}
}
