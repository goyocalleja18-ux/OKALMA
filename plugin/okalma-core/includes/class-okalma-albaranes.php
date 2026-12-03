<?php
/**
 * Albaranes y facturas de los pedidos.
 *
 * Los albaranes y las facturas se hacen SOLO en SQL Pyme (numeración legal, IVA, VERI*FACTU). La web no hace ninguno:
 * solo los enseña y avisa de lo que falta. El enlace entre los dos es la referencia del pedido, «WEB-1234», que la
 * oficina escribe en SQL Pyme en el campo «Su pedido» (o en la referencia / obra) al hacer el albarán.
 *
 * - Cada albarán o factura que llega del conector con esa referencia queda unido a su pedido de la web.
 * - En la ficha del pedido, en la hoja impresa y en «Mis pedidos» del cliente sale el número de albarán / factura.
 * - En el Resumen: pedidos ya entregados que todavía no tienen albarán en SQL Pyme (material que ha salido sin papel).
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Albaranes {

	/** Días hacia atrás que se revisan en «entregados sin albarán». */
	const DIAS = 30;

	public static function init() {
		add_action( 'woocommerce_order_details_after_order_table', [ __CLASS__, 'en_mis_pedidos' ] );
	}

	/** Referencia que se escribe en SQL Pyme para unir el albarán con el pedido: WEB-1234. */
	public static function referencia( WC_Order $o ) {
		return 'WEB-' . $o->get_order_number();
	}

	/**
	 * Saca el número de pedido de la web de lo que venga de SQL Pyme: «WEB-1234», «web 1234», «Pedido web 1234»…
	 * Si viene un número solo en la columna «pedido», también vale.
	 */
	public static function numero_pedido( $pedido, $obra = '' ) {
		$pedido = trim( (string) $pedido );
		if ( preg_match( '/^\d{1,10}$/', $pedido ) ) {
			return $pedido;
		}
		foreach ( [ $pedido, (string) $obra ] as $t ) {
			if ( preg_match( '/\bWEB[\s\-\/#nº.:]*(\d{1,10})\b/i', $t, $m ) ) {
				return $m[1];
			}
		}
		return null;
	}

	/** Albaranes y facturas de SQL Pyme unidos a este pedido (los más nuevos primero). */
	public static function documentos( WC_Order $o ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT id, tipo, numero, fecha, total, estado, pdf, cliente FROM ' . Okalma_Empresas::t_documentos() . ' WHERE pedido = %s ORDER BY tipo, fecha DESC', (string) $o->get_order_number() ) );
	}

	/** Resumen corto: «Albarán AL-26/04871 · Factura FV-26/01944», o '' si todavía no hay ninguno. */
	public static function texto( WC_Order $o ) {
		return implode( ' · ', array_map( fn( $d ) => ( $d->tipo === 'factura' ? 'Factura ' : 'Albarán ' ) . $d->numero, self::documentos( $o ) ) );
	}

	/** ¿Ha llegado alguna vez algún albarán de SQL Pyme? Si no, el aviso de «sin albarán» no tiene sentido todavía. */
	public static function conectado() {
		return (bool) get_option( 'okalma_last_sync_documentos' );
	}

	/** Pedidos entregados en los últimos días que no tienen albarán en SQL Pyme. */
	public static function entregados_sin_albaran( $limite = 50 ) {
		global $wpdb;
		$ids = wc_get_orders( [
			'status'         => [ 'completed' ],
			'date_completed' => '>=' . ( time() - self::DIAS * DAY_IN_SECONDS ),
			'limit'          => 300,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'return'         => 'ids',
		] );
		if ( ! $ids ) {
			return [];
		}
		$con = array_flip( (array) $wpdb->get_col( 'SELECT DISTINCT pedido FROM ' . Okalma_Empresas::t_documentos() . " WHERE tipo = 'albaran' AND pedido IS NOT NULL" ) );
		$out = [];
		foreach ( $ids as $id ) {
			$o = wc_get_order( $id );
			if ( $o && ! isset( $con[ (string) $o->get_order_number() ] ) ) {
				$out[] = $o;
				if ( count( $out ) >= $limite ) {
					break;
				}
			}
		}
		return $out;
	}

	/** En «Mis pedidos» del cliente: el albarán y la factura de ese pedido, con enlace si los puede ver. */
	public static function en_mis_pedidos( $order ) {
		$docs = self::documentos( $order );
		if ( ! $docs ) {
			return;
		}
		echo '<section class="ok-docs-pedido"><h2>Albarán y factura</h2><ul>';
		foreach ( $docs as $d ) {
			$es_fac = $d->tipo === 'factura';
			$nombre = ( $es_fac ? 'Factura ' : 'Albarán ' ) . $d->numero;
			$ver    = Okalma_Empresas::documento( (int) $d->id ) ? wc_get_account_endpoint_url( 'documento' ) . (int) $d->id . '/' : '';
			echo '<li>' . ( $ver ? '<a href="' . esc_url( $ver ) . '">' . esc_html( $nombre ) . '</a>' : esc_html( $nombre ) ) . ' · ' . esc_html( wp_date( 'd/m/Y', strtotime( $d->fecha . ' 12:00' ) ) ) . '</li>';
		}
		echo '</ul></section>';
	}

	/** Bloque para la ficha del pedido (personal de la tienda). */
	public static function caja( WC_Order $o ) {
		$docs = self::documentos( $o );
		$ref  = self::referencia( $o );
		echo '<div class="ok-sqlpyme"><p><b>SQL Pyme:</b> ';
		if ( $docs ) {
			echo esc_html( self::texto( $o ) );
		} else {
			echo '<span class="ok-tag tel">Sin albarán todavía</span>';
		}
		echo '</p><p class="description">Al hacer el albarán en SQL Pyme, escribe <code>' . esc_html( $ref ) . '</code> en «Su pedido» (o en la referencia). Así el albarán y la factura salen aquí y en la cuenta del cliente.</p></div>';
	}
}
