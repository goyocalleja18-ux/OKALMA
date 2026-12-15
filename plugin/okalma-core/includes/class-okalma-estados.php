<?php
/**
 * Estados del pedido de OKALMA y avisos al cliente.
 *
 *   Recibido (processing) → En preparación → Preparado / Listo para recoger → En reparto → Entregado (completed)
 *
 * Los pedidos de recogida en tienda se saltan «En reparto». Cada vez que un pedido llega a un estado se guarda
 * la fecha en _okalma_hitos, que es lo que muestra la página de seguimiento. Al llegar a «Preparado» y a
 * «En reparto» se envía un correo al cliente; «Recibido» y «Entregado» usan los correos de WooCommerce,
 * con el enlace de seguimiento añadido.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Estados {

	const NUEVOS = [
		'preparando' => 'En preparación',
		'preparado'  => 'Preparado',
		'en-reparto' => 'En reparto',
	];

	/** Estados en los que el pedido está vivo en el almacén, en orden. */
	const FLUJO = [ 'processing', 'preparando', 'preparado', 'en-reparto', 'completed' ];

	public static function init() {
		add_action( 'init', [ __CLASS__, 'register' ] );
		add_filter( 'wc_order_statuses', [ __CLASS__, 'labels' ] );
		add_filter( 'woocommerce_order_is_paid_statuses', [ __CLASS__, 'paid_statuses' ] );
		add_filter( 'woocommerce_reports_order_statuses', [ __CLASS__, 'paid_statuses' ] );
		foreach ( [ 'bulk_actions-edit-shop_order', 'bulk_actions-woocommerce_page_wc-orders' ] as $hook ) {
			add_filter( $hook, [ __CLASS__, 'bulk_actions' ], 20 );
		}
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'on_change' ], 10, 4 );
		add_action( 'woocommerce_email_before_order_table', [ __CLASS__, 'email_tracking_block' ], 5, 4 );
		add_filter( 'woocommerce_email_subject_customer_processing_order', fn( $s, $o ) => $o ? 'Hemos recibido tu pedido nº ' . $o->get_order_number() . ' · OKALMA' : $s, 10, 2 );
		add_filter( 'woocommerce_email_heading_customer_processing_order', fn() => 'Pedido recibido' );
		add_filter( 'woocommerce_email_subject_customer_completed_order', fn( $s, $o ) => $o ? 'Tu pedido nº ' . $o->get_order_number() . ( self::es_recogida( $o ) ? ' está recogido' : ' está entregado' ) . ' · OKALMA' : $s, 10, 2 );
		add_filter( 'woocommerce_email_heading_customer_completed_order', fn( $h, $o ) => $o && self::es_recogida( $o ) ? 'Pedido recogido' : 'Pedido entregado', 10, 2 );
	}

	public static function register() {
		foreach ( self::NUEVOS as $slug => $label ) {
			register_post_status( 'wc-' . $slug, [
				'label'                     => $label,
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: número de pedidos */
				'label_count'               => _n_noop( $label . ' <span class="count">(%s)</span>', $label . ' <span class="count">(%s)</span>', 'okalma' ),
			] );
		}
	}

	/** Nombres en el panel: «Procesando» pasa a «Recibido» y «Completado» a «Entregado». */
	public static function labels( $statuses ) {
		$out = [];
		foreach ( $statuses as $key => $label ) {
			if ( $key === 'wc-completed' ) {
				$label = 'Entregado';
			}
			if ( $key === 'wc-processing' ) {
				$out[ $key ] = 'Recibido';
				foreach ( self::NUEVOS as $slug => $nuevo ) {
					$out[ 'wc-' . $slug ] = $nuevo;
				}
				continue;
			}
			$out[ $key ] = $label;
		}
		return $out;
	}

	public static function paid_statuses( $statuses ) {
		return array_values( array_unique( array_merge( (array) $statuses, array_keys( self::NUEVOS ) ) ) );
	}

	public static function bulk_actions( $actions ) {
		foreach ( self::NUEVOS as $slug => $label ) {
			$actions[ 'mark_' . $slug ] = 'Cambiar a «' . $label . '»';
		}
		return $actions;
	}

	/** ¿Se recoge en la tienda? Sin forma de envío (pedido de mostrador) se trata como recogida. */
	public static function es_recogida( WC_Order $order ) {
		$methods = $order->get_shipping_methods();
		if ( ! $methods ) {
			return true;
		}
		foreach ( $methods as $m ) {
			if ( in_array( $m->get_method_id(), [ 'local_pickup', 'pickup_location' ], true ) ) {
				return true;
			}
		}
		return false;
	}

	/** Fecha (timestamp) en que el pedido llegó a cada estado. */
	public static function hitos( WC_Order $order ) {
		$h = (array) $order->get_meta( '_okalma_hitos' );
		if ( empty( $h['processing'] ) && $order->get_date_created() && in_array( $order->get_status(), self::FLUJO, true ) ) {
			$h['processing'] = $order->get_date_paid() ? $order->get_date_paid()->getTimestamp() : $order->get_date_created()->getTimestamp();
		}
		return $h;
	}

	public static function on_change( $id, $from, $to, $order ) {
		$h = (array) $order->get_meta( '_okalma_hitos' );
		if ( empty( $h[ $to ] ) ) {
			$h[ $to ] = time();
		}
		// Al saltar pasos (de Recibido a Preparado, por ejemplo) se marcan también los anteriores.
		$pos = array_search( $to, self::FLUJO, true );
		if ( $pos !== false ) {
			foreach ( array_slice( self::FLUJO, 0, $pos ) as $prev ) {
				if ( empty( $h[ $prev ] ) && ! ( $prev === 'en-reparto' && self::es_recogida( $order ) ) ) {
					$h[ $prev ] = $h[ $to ];
				}
			}
		}
		$order->update_meta_data( '_okalma_hitos', $h );
		$order->save_meta_data();

		if ( in_array( $to, [ 'preparado', 'en-reparto' ], true ) && apply_filters( 'okalma_avisar_cliente', true, $order, $to ) ) {
			self::send_status_email( $order, $to );
		}
	}

	/** Texto del aviso para cada estado. */
	public static function mensaje( WC_Order $order, $estado ) {
		$recogida = self::es_recogida( $order );
		switch ( $estado ) {
			case 'preparado':
				return $recogida
					? [ 'Tu pedido está listo para recoger', 'Ya puedes pasar a recogerlo por Avda de Castellbisbal, 60 (Rubí), de lunes a viernes de 08:00 a 13:00 y de 15:00 a 19:00. Di tu número de pedido en el mostrador.' ]
					: [ 'Tu pedido está preparado', 'Hemos preparado tu pedido y saldrá en el próximo reparto. Te avisaremos cuando vaya de camino.' ];
			case 'en-reparto':
				return [ 'Tu pedido va de camino', 'Nuestra furgoneta ya ha salido con tu pedido. Si necesitas avisar al repartidor, llámanos al 93 164 86 03.' ];
		}
		return [ '', '' ];
	}

	public static function send_status_email( WC_Order $order, $estado, $prueba_a = '' ) {
		$to = $prueba_a ?: $order->get_billing_email();
		if ( ! $to ) {
			return;
		}
		[ $titulo, $texto ] = self::mensaje( $order, $estado );
		$url    = Okalma_Seguimiento::url( $order );
		$lineas = '';
		foreach ( $order->get_items() as $item ) {
			$lineas .= '<tr><td style="padding:4px 0">' . esc_html( $item->get_name() ) . '</td><td style="padding:4px 0;text-align:right">× ' . esc_html( wc_stock_amount( $item->get_quantity() ) ) . '</td></tr>';
		}
		$body = '<p>' . esc_html( $texto ) . '</p>'
			. '<p><strong>Pedido nº ' . esc_html( $order->get_order_number() ) . '</strong></p>'
			. '<table style="width:100%;border-collapse:collapse;margin:0 0 16px">' . $lineas . '</table>'
			. self::boton( $url, 'Ver por dónde va mi pedido' );
		$mailer = WC()->mailer();
		$ok = $mailer->send( $to, ( $prueba_a ? '[PRUEBA] ' : '' ) . $titulo . ' · pedido nº ' . $order->get_order_number(), $mailer->wrap_message( $titulo, $body ), Okalma_Correo::cabeceras_cliente() );
		if ( ! $prueba_a ) {
			$order->add_order_note( 'Aviso enviado al cliente: «' . $titulo . '».' );
		}
		return $ok;
	}

	public static function boton( $url, $texto ) {
		return '<p style="margin:20px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#FF5A00;color:#141619;padding:12px 20px;text-decoration:none;font-weight:bold;border-radius:3px">' . esc_html( $texto ) . '</a></p>';
	}

	/** En los correos de WooCommerce al cliente: número de pedido y enlace de seguimiento; al entregar, la reseña. */
	public static function email_tracking_block( $order, $sent_to_admin, $plain_text, $email = null ) {
		if ( $sent_to_admin || ! $order instanceof WC_Order ) {
			return;
		}
		$url = Okalma_Seguimiento::url( $order );
		if ( $plain_text ) {
			echo "Sigue tu pedido nº " . esc_html( $order->get_order_number() ) . ": " . esc_url( $url ) . "\n\n";
			return;
		}
		echo '<div style="border:1px solid #DCDFE4;border-left:4px solid #FF5A00;padding:12px 16px;margin:0 0 20px">'
			. '<p style="margin:0 0 4px"><strong>Tu número de pedido: ' . esc_html( $order->get_order_number() ) . '</strong></p>'
			. '<p style="margin:0">Puedes ver en cada momento por dónde va en <a href="' . esc_url( $url ) . '">okalma.es → Mi pedido</a>.</p></div>';
		$resena = Okalma_Settings::get( 'okalma_resena_url' );
		if ( $resena && $order->has_status( 'completed' ) ) {
			echo '<p>¿Todo bien con tu pedido? Nos ayuda mucho que lo cuentes: <a href="' . esc_url( $resena ) . '">deja tu opinión en Google</a>.</p>';
		}
	}
}
