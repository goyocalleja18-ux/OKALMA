<?php
/**
 * «¿Dónde está mi pedido?»: seguimiento del pedido sin llamar a la tienda.
 *
 * - Página /seguimiento/ con el código [okalma_seguimiento]: el cliente escribe su número de pedido y el correo
 *   o teléfono del pedido, y ve en qué paso está y cuándo pasó por cada uno.
 * - Los correos llevan un enlace directo (número + clave del pedido) que abre el seguimiento sin escribir nada.
 * - En Mi cuenta → Pedidos, cada pedido tiene el botón «Ver por dónde va», y la ficha del pedido muestra los pasos.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Seguimiento {

	const SLUG          = 'seguimiento';
	const MAX_INTENTOS  = 10;

	public static function init() {
		add_shortcode( 'okalma_seguimiento', [ __CLASS__, 'shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'styles' ] );
		add_filter( 'woocommerce_my_account_my_orders_actions', [ __CLASS__, 'account_action' ], 10, 2 );
		add_action( 'woocommerce_order_details_before_order_table', [ __CLASS__, 'order_details_timeline' ] );
		add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'account_menu' ] );
		add_filter( 'woocommerce_endpoint_orders_title', fn() => 'Mis pedidos' );
	}

	public static function create_page() {
		if ( get_page_by_path( self::SLUG ) ) {
			return;
		}
		wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => self::SLUG,
			'post_title'   => '¿Dónde está mi pedido?',
			'post_content' => '<!-- wp:shortcode -->[okalma_seguimiento]<!-- /wp:shortcode -->',
		] );
	}

	public static function page_url() {
		$page = get_page_by_path( self::SLUG );
		return $page ? get_permalink( $page ) : home_url( '/' . self::SLUG . '/' );
	}

	/** Enlace directo al seguimiento de un pedido (lleva la clave del pedido: no hace falta escribir nada). */
	public static function url( WC_Order $order ) {
		return add_query_arg( [ 'pedido' => $order->get_order_number(), 'clave' => $order->get_order_key() ], self::page_url() );
	}

	public static function styles() {
		wp_register_style( 'okalma-seguimiento', OKALMA_URL . 'assets/seguimiento.css', [], OKALMA_VERSION );
		if ( is_page( self::SLUG ) || is_account_page() || is_wc_endpoint_url( 'order-received' ) ) {
			wp_enqueue_style( 'okalma-seguimiento' );
		}
	}

	public static function account_action( $actions, $order ) {
		return [ 'okalma-seguimiento' => [ 'url' => self::url( $order ), 'name' => 'Ver por dónde va' ] ] + $actions;
	}

	public static function account_menu( $items ) {
		$items['orders'] = 'Mis pedidos';
		unset( $items['downloads'] ); // una ferretería no vende descargas
		return $items;
	}

	public static function order_details_timeline( $order ) {
		if ( $order instanceof WC_Order ) {
			echo self::render_timeline( $order, true ); // phpcs:ignore WordPress.Security.EscapeOutput -- HTML escapado al construirlo
		}
	}

	/** Busca el pedido por número y comprueba la clave del enlace o el correo / teléfono. */
	public static function find( $numero, $clave = '', $dato = '' ) {
		$order = wc_get_order( absint( $numero ) );
		if ( ! $order || $order->get_type() !== 'shop_order' ) {
			return null;
		}
		if ( $clave !== '' ) {
			return hash_equals( $order->get_order_key(), $clave ) ? $order : null;
		}
		$dato = trim( $dato );
		if ( $dato === '' ) {
			return null;
		}
		if ( str_contains( $dato, '@' ) ) {
			return strcasecmp( $dato, $order->get_billing_email() ) === 0 ? $order : null;
		}
		$a = substr( preg_replace( '/\D/', '', $dato ), -9 );
		$b = substr( preg_replace( '/\D/', '', $order->get_billing_phone() ), -9 );
		return strlen( $a ) >= 6 && $a === $b ? $order : null;
	}

	private static function too_many_attempts() {
		$key = 'okalma_seg_' . md5( $_SERVER['REMOTE_ADDR'] ?? '0' );
		return (int) get_transient( $key ) >= self::MAX_INTENTOS;
	}

	private static function count_failure() {
		$key = 'okalma_seg_' . md5( $_SERVER['REMOTE_ADDR'] ?? '0' );
		set_transient( $key, (int) get_transient( $key ) + 1, 15 * MINUTE_IN_SECONDS );
	}

	public static function shortcode() {
		wp_enqueue_style( 'okalma-seguimiento' );
		$numero = isset( $_GET['pedido'] ) ? sanitize_text_field( wp_unslash( $_GET['pedido'] ) ) : '';
		$clave  = isset( $_GET['clave'] ) ? sanitize_text_field( wp_unslash( $_GET['clave'] ) ) : '';
		$dato   = isset( $_GET['dato'] ) ? sanitize_text_field( wp_unslash( $_GET['dato'] ) ) : '';
		$error  = '';
		$order  = null;

		if ( $numero !== '' ) {
			if ( self::too_many_attempts() ) {
				$error = 'Demasiados intentos seguidos. Espera unos minutos o llámanos al 93 164 86 03.';
			} else {
				$order = self::find( $numero, $clave, $dato );
				if ( ! $order ) {
					self::count_failure();
					$error = 'No encontramos ese pedido con esos datos. Revisa el número (está en el correo de confirmación) y escribe el mismo correo o teléfono que diste al hacer el pedido.';
				}
			}
		}

		ob_start();
		echo '<div class="okalma-trk">';
		if ( $order ) {
			echo self::render_timeline( $order ); // phpcs:ignore WordPress.Security.EscapeOutput
			echo '<p class="trk-again"><a href="' . esc_url( self::page_url() ) . '">Consultar otro pedido</a></p>';
		} else {
			?>
			<form class="trk-form" method="get" action="<?php echo esc_url( self::page_url() ); ?>">
				<p class="trk-intro">Escribe tu <b>número de pedido</b> (viene en el correo de confirmación) y el <b>correo o teléfono</b> que diste al pedir.</p>
				<?php if ( $error ) : ?><p class="trk-error" role="alert"><?php echo esc_html( $error ); ?></p><?php endif; ?>
				<div class="trk-fields">
					<label>Número de pedido<input type="text" name="pedido" inputmode="numeric" required value="<?php echo esc_attr( $numero ); ?>" placeholder="Ej.: 1284"></label>
					<label>Correo o teléfono<input type="text" name="dato" required value="<?php echo esc_attr( $dato ); ?>" placeholder="Ej.: 600 000 000"></label>
					<button type="submit">Ver mi pedido</button>
				</div>
				<p class="trk-help">¿Tienes cuenta? En <a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>">Mi cuenta → Mis pedidos</a> están todos tus pedidos con el botón «Ver por dónde va».</p>
			</form>
			<?php
		}
		echo '</div>';
		return ob_get_clean();
	}

	/** Pasos del pedido según sea recogida en tienda o reparto. */
	public static function pasos( WC_Order $order ) {
		$recogida = Okalma_Estados::es_recogida( $order );
		$pasos    = [
			'processing' => [ 'Recibido', 'Tenemos tu pedido y ya está en cola para el almacén.' ],
			'preparando' => [ 'En preparación', 'Estamos preparando tu material en el almacén.' ],
			'preparado'  => $recogida ? [ 'Listo para recoger', 'Pasa por Avda de Castellbisbal, 60. L–V de 08:00 a 13:00 y de 15:00 a 19:00.' ] : [ 'Preparado', 'Tu pedido está preparado para el próximo reparto.' ],
			'en-reparto' => [ 'En reparto', 'Nuestra furgoneta va de camino.' ],
			'completed'  => $recogida ? [ 'Recogido', '¡Gracias por tu compra!' ] : [ 'Entregado', '¡Gracias por tu compra!' ],
		];
		if ( $recogida ) {
			unset( $pasos['en-reparto'] );
		}
		return $pasos;
	}

	public static function render_timeline( WC_Order $order, $compacto = false ) {
		$status = $order->get_status();
		$pasos  = self::pasos( $order );
		$hitos  = Okalma_Estados::hitos( $order );
		$claves = array_keys( $pasos );
		$actual = array_search( $status, $claves, true );
		$avisos = [
			'pending'   => 'Pendiente de pago: el pedido pasará al almacén en cuanto se confirme el pago.',
			'on-hold'   => 'Esperando la transferencia: en cuanto la recibamos, pasa al almacén.',
			'cancelled' => 'Este pedido está cancelado. Si es un error, llámanos al 93 164 86 03.',
			'refunded'  => 'Este pedido está reembolsado.',
			'failed'    => 'El pago no se completó. Puedes volver a intentarlo desde Mi cuenta o llamarnos.',
		];

		$h  = '<section class="trk-card' . ( $compacto ? ' is-compact' : '' ) . '">';
		$h .= '<header class="trk-head"><div><span class="trk-eyebrow">Pedido nº ' . esc_html( $order->get_order_number() ) . '</span>';
		$h .= '<h2>' . esc_html( $actual !== false ? $pasos[ $claves[ $actual ] ][0] : ( $order->get_status() === 'on-hold' ? 'Esperando el pago' : wc_get_order_status_name( $status ) ) ) . '</h2></div>';
		$h .= '<span class="trk-type">' . ( Okalma_Estados::es_recogida( $order ) ? 'Recogida en tienda' : 'Entrega con nuestra furgoneta' ) . '</span></header>';

		if ( isset( $avisos[ $status ] ) ) {
			$h .= '<p class="trk-note">' . esc_html( $avisos[ $status ] ) . '</p>';
		}

		$h .= '<ol class="trk-steps">';
		foreach ( $claves as $i => $clave ) {
			$estado = $actual === false ? 'todo' : ( $i < $actual ? 'done' : ( $i === $actual ? 'now' : 'todo' ) );
			if ( $clave === 'completed' && $status === 'completed' ) {
				$estado = 'done';
			}
			$fecha = ! empty( $hitos[ $clave ] ) && $estado !== 'todo' ? wp_date( 'd/m/Y · H:i', (int) $hitos[ $clave ] ) : '';
			$h    .= '<li class="is-' . $estado . '"><span class="dot" aria-hidden="true"></span><div><b>' . esc_html( $pasos[ $clave ][0] ) . '</b>';
			$h    .= $fecha ? '<time>' . esc_html( $fecha ) . '</time>' : '';
			$h    .= $estado === 'now' ? '<p>' . esc_html( $pasos[ $clave ][1] ) . '</p>' : '';
			$h    .= '</div></li>';
		}
		$h .= '</ol>';

		if ( ! $compacto ) {
			$h .= '<div class="trk-items"><h3>Contenido</h3><ul>';
			foreach ( $order->get_items() as $item ) {
				$h .= '<li><span>' . esc_html( $item->get_name() ) . '</span><span>× ' . esc_html( wc_stock_amount( $item->get_quantity() ) ) . '</span></li>';
			}
			$h .= '</ul><p class="trk-total">Total: ' . wp_kses_post( $order->get_formatted_order_total() ) . '</p></div>';
			$wa = Okalma_Settings::wa_url( 'Hola OKALMA, tengo una pregunta sobre mi pedido nº ' . $order->get_order_number() . ': ' );
			$h .= '<p class="trk-help">¿Algo no cuadra? Llámanos al <a href="tel:+34931648603">93 164 86 03</a>' . ( $wa ? ' o <a href="' . esc_url( $wa ) . '" target="_blank" rel="noopener">escríbenos por WhatsApp</a>' : '' ) . ' con el número de pedido a mano.</p>';
		}
		$h .= '</section>';
		return $h;
	}
}
