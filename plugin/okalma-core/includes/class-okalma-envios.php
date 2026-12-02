<?php
/**
 * Envíos: solo a la península. Portes de 8 € (IVA incluido) en pedidos de menos de 100 €; gratis desde 100 €.
 * Recogida en tienda siempre gratis, también desde Baleares, Canarias, Ceuta y Melilla.
 *
 * Los importes se cambian en OKALMA → Ajustes y conexión. Las zonas de WooCommerce se crean al activar
 * el plugin (si la tienda no tiene ninguna) o con el botón «Crear zonas de envío» de esa misma pantalla.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Envios {

	/** Provincias que no son península: no se envía, solo recogida en tienda. */
	const FUERA = [ 'PM', 'GC', 'TF', 'CE', 'ML' ];

	public static function init() {
		add_filter( 'woocommerce_package_rates', [ __CLASS__, 'rates' ], 20 );
		add_filter( 'woocommerce_no_shipping_available_html', [ __CLASS__, 'no_shipping' ] );
		add_filter( 'woocommerce_cart_no_shipping_available_html', [ __CLASS__, 'no_shipping' ] );
		add_action( 'woocommerce_single_product_summary', [ __CLASS__, 'product_line' ], 25 );
		add_action( 'init', [ __CLASS__, 'zonas_pendientes' ], 30 );
	}

	/** Tras activar el plugin: crea las zonas si la tienda todavía no tiene ninguna. */
	public static function zonas_pendientes() {
		if ( get_option( 'okalma_crear_zonas' ) && get_option( 'woocommerce_db_version' ) ) {
			delete_option( 'okalma_crear_zonas' );
			self::crear_zonas();
		}
	}

	/** Importe con IVA a partir del cual el envío es gratis. */
	public static function gratis_desde() {
		return (float) Okalma_Settings::get( 'okalma_envio_gratis_desde' );
	}

	/** Portes con IVA para pedidos por debajo del mínimo. */
	public static function portes() {
		return (float) Okalma_Settings::get( 'okalma_envio_portes' );
	}

	/** Portes sin IVA (lo que se guarda en WooCommerce, que suma el IVA al calcular). */
	public static function portes_neto() {
		return round( self::portes() / 1.21, 4 );
	}

	/** Portes que corresponden a un pedido de este importe con IVA. */
	public static function portes_para( $total_con_iva ) {
		return $total_con_iva >= self::gratis_desde() ? 0.0 : self::portes();
	}

	public static function texto() {
		return sprintf( 'Envío gratis a la península desde %s · por debajo, %s de portes', self::euros( self::gratis_desde() ), self::euros( self::portes() ) );
	}

	private static function euros( $n ) {
		return number_format_i18n( $n, floor( $n ) == $n ? 0 : 2 ) . ' €';
	}

	/** Si el pedido llega al mínimo, se quita la tarifa de portes y queda solo el envío gratis. */
	public static function rates( $rates ) {
		$gratis = array_filter( $rates, fn( $r ) => $r->get_method_id() === 'free_shipping' );
		if ( $gratis ) {
			$rates = array_filter( $rates, fn( $r ) => $r->get_method_id() !== 'flat_rate' );
		}
		return $rates;
	}

	public static function no_shipping() {
		return 'Solo enviamos a la península. Para Baleares, Canarias, Ceuta y Melilla puedes recoger el pedido en nuestra tienda de Rubí o llamarnos al 93 164 86 03.';
	}

	public static function product_line() {
		global $product;
		if ( $product && $product->is_in_stock() ) {
			echo '<p class="pd-envio">' . esc_html( self::texto() ) . '. Recogida en tienda gratis.</p>';
		}
	}

	/** Crea las zonas recomendadas. Con $reemplazar borra antes las que haya. */
	public static function crear_zonas( $reemplazar = false ) {
		if ( ! class_exists( 'WC_Shipping_Zones' ) ) {
			return false;
		}
		$zonas = WC_Shipping_Zones::get_zones();
		if ( $zonas && ! $reemplazar ) {
			return false;
		}
		foreach ( $zonas as $z ) {
			WC_Shipping_Zones::delete_zone( $z['id'] );
		}

		$paises     = WC()->countries ?: new WC_Countries();
		$provincias = array_diff( array_keys( $paises->get_states( 'ES' ) ), self::FUERA );
		$zona       = new WC_Shipping_Zone();
		$zona->set_zone_name( 'Península' );
		$zona->set_zone_order( 1 );
		foreach ( $provincias as $p ) {
			$zona->add_location( 'ES:' . $p, 'state' );
		}
		$zona->save();
		self::metodo( $zona, 'local_pickup', [ 'title' => 'Recogida en tienda (gratis)', 'tax_status' => 'none', 'cost' => '' ] );
		self::metodo( $zona, 'flat_rate', [ 'title' => 'Envío a domicilio', 'tax_status' => 'taxable', 'cost' => (string) self::portes_neto() ] );
		self::metodo( $zona, 'free_shipping', [ 'title' => 'Envío gratis', 'requires' => 'min_amount', 'min_amount' => (string) self::gratis_desde(), 'ignore_discounts' => 'no' ] );

		$islas = new WC_Shipping_Zone();
		$islas->set_zone_name( 'Baleares, Canarias, Ceuta y Melilla (solo recogida)' );
		$islas->set_zone_order( 2 );
		foreach ( self::FUERA as $p ) {
			$islas->add_location( 'ES:' . $p, 'state' );
		}
		$islas->save();
		self::metodo( $islas, 'local_pickup', [ 'title' => 'Recogida en tienda (gratis)', 'tax_status' => 'none', 'cost' => '' ] );

		// Solo se vende a España.
		update_option( 'woocommerce_allowed_countries', 'specific' );
		update_option( 'woocommerce_specific_allowed_countries', [ 'ES' ] );
		update_option( 'woocommerce_ship_to_countries', 'specific' );
		update_option( 'woocommerce_specific_ship_to_countries', [ 'ES' ] );
		return true;
	}

	private static function metodo( WC_Shipping_Zone $zona, $tipo, array $ajustes ) {
		$id = $zona->add_shipping_method( $tipo );
		update_option( "woocommerce_{$tipo}_{$id}_settings", $ajustes + [ 'enabled' => 'yes' ] );
	}

	/** Al cambiar los importes en Ajustes, se actualizan las tarifas ya creadas. */
	public static function actualizar_tarifas() {
		foreach ( WC_Shipping_Zones::get_zones() as $z ) {
			foreach ( $z['shipping_methods'] as $m ) {
				$key = "woocommerce_{$m->id}_{$m->instance_id}_settings";
				$s   = (array) get_option( $key, [] );
				if ( $m->id === 'flat_rate' ) {
					$s['cost'] = (string) self::portes_neto();
				} elseif ( $m->id === 'free_shipping' ) {
					$s['min_amount'] = (string) self::gratis_desde();
				} else {
					continue;
				}
				update_option( $key, $s );
			}
		}
		WC_Cache_Helper::get_transient_version( 'shipping', true );
	}
}
