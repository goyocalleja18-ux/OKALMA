<?php
/**
 * Avisos automáticos diarios (cada mañana a las 08:30):
 *
 * - Recordatorio de devolución del alquiler: el día laborable anterior a la fecha prevista de devolución.
 * - Aviso de alquiler vencido: si la máquina sigue fuera pasado el día previsto (una vez por alquiler).
 * - Resumen para la tienda: alquileres que vencen hoy y vencidos, al correo del Mostrador Exprés.
 *
 * Los datos salen de la ocupación que envía el conector desde SQL Pyme (cliente, email y documento de cada alquiler).
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Avisos {

	const HOOK = 'okalma_avisos_diarios';

	public static function init() {
		add_action( self::HOOK, [ __CLASS__, 'run' ] );
		add_filter( 'woocommerce_email_footer_text', [ __CLASS__, 'pie_correo' ] );
		foreach ( [ 'customer_processing_order', 'customer_on_hold_order', 'customer_completed_order', 'customer_new_account', 'customer_reset_password', 'customer_invoice', 'customer_note', 'customer_refunded_order' ] as $id ) {
			add_filter( 'woocommerce_email_additional_content_' . $id, [ __CLASS__, 'texto_final' ], 20 );
		}
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule();
		}
	}

	/** Pie de todos los correos: cómo contactar con la tienda. */
	public static function pie_correo( $texto ) {
		$wa = Okalma_Settings::wa_bonito();
		return 'OKALMA · Avda de Castellbisbal, 60 · 08191 Rubí · Tel. 93 164 86 03' . ( $wa ? ' · WhatsApp ' . $wa : '' ) . '<br>L–V de 08:00 a 13:00 y de 15:00 a 19:00 · okalma.es';
	}

	/** Al final de los correos al cliente: cómo hablar con la tienda (en lugar del texto genérico de WooCommerce). */
	public static function texto_final() {
		$wa = Okalma_Settings::wa_bonito();
		return '¿Alguna duda? Llámanos al 93 164 86 03' . ( $wa ? ' o escríbenos por WhatsApp al ' . $wa : '' ) . ' y te atendemos.';
	}

	public static function schedule() {
		$next = strtotime( wp_date( 'Y-m-d' ) . ' 08:30:00 ' . wp_timezone_string() );
		if ( $next <= time() ) {
			$next += DAY_IN_SECONDS;
		}
		wp_schedule_event( $next, 'daily', self::HOOK );
	}

	public static function unschedule() {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/** Siguiente día en que la tienda abre, a partir de mañana. */
	public static function next_working_day( $from ) {
		$d = $from;
		do {
			$d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day UTC' ) );
		} while ( Okalma_Alquiler::is_closed( $d ) );
		return $d;
	}

	/** Ejecuta los avisos de hoy. Devuelve un resumen (útil para probar). */
	public static function run( $hoy = null ) {
		$hoy = $hoy ?: wp_date( 'Y-m-d' );
		if ( Okalma_Alquiler::is_closed( $hoy ) ) {
			return [ 'cerrado' => true ];
		}
		$enviados = (array) get_option( 'okalma_avisos_enviados', [] );
		$resumen  = [ 'recordatorios' => 0, 'vencidos' => 0 ];
		$tienda   = [ 'vencen' => [], 'vencidos' => [] ];

		// Recordatorio: alquileres que se devuelven el próximo día de apertura (el viernes avisa de los del lunes).
		$siguiente = self::next_working_day( $hoy );
		for ( $d = gmdate( 'Y-m-d', strtotime( $hoy . ' +1 day UTC' ) ); $d <= $siguiente; $d = gmdate( 'Y-m-d', strtotime( $d . ' +1 day UTC' ) ) ) {
			foreach ( Okalma_Alquiler::con_email( $d ) as $r ) {
				$key = md5( 'r|' . $r->ref . '|' . $r->desde . '|' . $r->hasta . '|' . $r->documento );
				if ( isset( $enviados[ $key ] ) ) {
					continue;
				}
				self::send( $r, false );
				$enviados[ $key ] = $hoy;
				$resumen['recordatorios']++;
			}
		}

		// Vencidos: siguen en la ocupación de SQL Pyme con la fecha ya pasada.
		foreach ( Okalma_Alquiler::con_email( $hoy, true ) as $r ) {
			$tienda['vencidos'][] = $r;
			$key = md5( 'v|' . $r->ref . '|' . $r->desde . '|' . $r->hasta . '|' . $r->documento );
			if ( isset( $enviados[ $key ] ) ) {
				continue;
			}
			self::send( $r, true );
			$enviados[ $key ] = $hoy;
			$resumen['vencidos']++;
		}
		$tienda['vencen'] = Okalma_Alquiler::con_email( $hoy );

		// Resumen para el mostrador: una sola vez al día aunque la tarea se ejecute más veces.
		if ( ! isset( $enviados[ 'resumen|' . $hoy ] ) && self::send_shop_summary( $tienda, $hoy ) ) {
			$enviados[ 'resumen|' . $hoy ] = $hoy;
		}

		// Se guardan 90 días de registro para no repetir avisos.
		$limite   = gmdate( 'Y-m-d', strtotime( $hoy . ' -90 days UTC' ) );
		$enviados = array_filter( $enviados, fn( $fecha ) => $fecha >= $limite );
		update_option( 'okalma_avisos_enviados', $enviados, false );
		return $resumen;
	}

	private static function maquina( $ref ) {
		$m = Okalma_Alquiler::maquinas()[ $ref ] ?? null;
		return $m ? $m['nombre'] : $ref;
	}

	private static function send( $r, $vencido ) {
		$maquina = self::maquina( $r->ref );
		$fecha   = wp_date( 'l j \d\e F', strtotime( $r->hasta . ' 12:00:00' ) );
		if ( $vencido ) {
			$titulo = 'Tu alquiler ha vencido';
			$texto  = "El alquiler de «{$maquina}» tenía devolución prevista el {$fecha}. Si todavía la necesitas, llámanos para ampliarlo; si no, puedes devolverla de lunes a viernes de 08:00 a 13:00 y de 15:00 a 19:00.";
		} else {
			$titulo = 'Recordatorio de devolución';
			$texto  = "Te recordamos que la devolución de «{$maquina}» está prevista el {$fecha}. Puedes traerla de 08:00 a 13:00 o de 15:00 a 19:00. Recuerda devolverla limpia para recuperar la fianza. ¿La necesitas más días? Llámanos y te la ampliamos.";
		}
		$body = '<p>Hola' . ( $r->cliente ? ' ' . esc_html( $r->cliente ) : '' ) . ',</p><p>' . esc_html( $texto ) . '</p>'
			. ( $r->documento ? '<p><small>Documento: ' . esc_html( $r->documento ) . '</small></p>' : '' )
			. ( Okalma_Settings::wa_url() ? '<p><a href="' . esc_url( Okalma_Settings::wa_url( 'Hola OKALMA, sobre el alquiler de ' . $maquina . ': ' ) ) . '">Escríbenos por WhatsApp</a> o llámanos al 93 164 86 03.</p>' : '' );
		$mailer = WC()->mailer();
		$mailer->send( $r->email, $titulo . ': ' . $maquina . ' · OKALMA', $mailer->wrap_message( $titulo, $body ), "Content-Type: text/html\r\n" );
	}

	private static function send_shop_summary( array $t, $hoy ) {
		$to = Okalma_Settings::get( 'okalma_email_mostrador' );
		if ( ! $to || ( ! $t['vencen'] && ! $t['vencidos'] ) ) {
			return false;
		}
		$fila = fn( $r ) => '<li>' . esc_html( self::maquina( $r->ref ) ) . ' · ' . esc_html( $r->cliente ?: $r->email ) . ' · ' . esc_html( wp_date( 'd/m/Y', strtotime( $r->hasta . ' 12:00:00' ) ) ) . ( $r->documento ? ' · ' . esc_html( $r->documento ) : '' ) . '</li>';
		$body = '';
		if ( $t['vencen'] ) {
			$body .= '<h3>Vuelven hoy (' . count( $t['vencen'] ) . ')</h3><ul>' . implode( '', array_map( $fila, $t['vencen'] ) ) . '</ul>';
		}
		if ( $t['vencidos'] ) {
			$body .= '<h3>Vencidos sin devolver (' . count( $t['vencidos'] ) . ')</h3><ul>' . implode( '', array_map( $fila, $t['vencidos'] ) ) . '</ul>';
		}
		$mailer = WC()->mailer();
		return $mailer->send( $to, 'Alquileres de hoy ' . wp_date( 'd/m/Y', strtotime( $hoy . ' 12:00:00' ) ), $mailer->wrap_message( 'Alquileres de hoy', $body ), "Content-Type: text/html\r\n" );
	}
}
