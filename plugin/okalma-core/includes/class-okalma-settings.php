<?php
/**
 * Ajustes de OKALMA y clave del conector.
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Settings {

	public static function defaults() {
		return [
			'okalma_cofan_url'       => 'https://www.cofan.es/en/',
			'okalma_email_mostrador' => 'okalmainfo@gmail.com', // consultas; es el correo que se ve en la web
			'okalma_email_pedidos'   => '', // avisos de pedidos y alquileres; vacío = al de consultas
			'okalma_email_remitente' => '', // desde dónde salen los correos (p. ej. pedidos@okalma.es)
			'okalma_email_remitente_nombre' => 'OKALMA Ferretería',
			'okalma_email_responder' => '', // «Responder a» de los correos al cliente; vacío = al remitente
			'okalma_whatsapp'        => '34695681627',
			'okalma_envio_gratis_desde' => 100,
			'okalma_envio_portes'    => 8,
			'okalma_festivos'        => '', // los pone la tienda en Ajustes cuando los tenga
			'okalma_resena_url'      => 'https://search.google.com/local/writereview?placeid=ChIJtX-YoX6RpBIR1mevzYaXpHo',
			'okalma_api_key_hash'    => '',
			'okalma_sync_log'        => [],
		];
	}

	/** Número de WhatsApp con prefijo (34…), aunque se haya guardado sin él. */
	public static function wa_numero() {
		$n = preg_replace( '/\D/', '', (string) self::get( 'okalma_whatsapp' ) );
		return strlen( $n ) === 9 ? '34' . $n : $n;
	}

	/** Enlace que abre un chat de WhatsApp con la tienda y el mensaje ya escrito. */
	public static function wa_url( $texto = '' ) {
		$n = self::wa_numero();
		return $n ? 'https://wa.me/' . $n . ( $texto !== '' ? '?text=' . rawurlencode( $texto ) : '' ) : '';
	}

	/** 695 68 16 27 */
	public static function wa_bonito() {
		$n = substr( self::wa_numero(), -9 );
		return $n ? substr( $n, 0, 3 ) . ' ' . substr( $n, 3, 2 ) . ' ' . substr( $n, 5, 2 ) . ' ' . substr( $n, 7, 2 ) : '';
	}

	public static function get( $key ) {
		$defaults = self::defaults();
		return get_option( $key, $defaults[ $key ] ?? '' );
	}

	/** Días cerrados además de sábados y domingos, en formato AAAA-MM-DD. */
	public static function festivos() {
		$lines = preg_split( '/\s+/', (string) self::get( 'okalma_festivos' ) );
		return array_values( array_filter( $lines, fn( $d ) => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) );
	}

	/** Genera una clave nueva para el conector. Solo se guarda su huella: la clave se muestra una vez. */
	public static function rotate_api_key() {
		$key = 'okc_' . wp_generate_password( 40, false, false );
		update_option( 'okalma_api_key_hash', hash( 'sha256', $key ), false );
		return $key;
	}

	public static function check_api_key( $key ) {
		$hash = (string) get_option( 'okalma_api_key_hash', '' );
		return $hash !== '' && is_string( $key ) && hash_equals( $hash, hash( 'sha256', $key ) );
	}

	/** Guarda las 20 últimas sincronizaciones para mostrarlas en el panel. */
	public static function log_sync( $tipo, array $resumen ) {
		$log = (array) get_option( 'okalma_sync_log', [] );
		array_unshift( $log, [ 'tipo' => $tipo, 'fecha' => current_time( 'mysql' ) ] + $resumen );
		update_option( 'okalma_sync_log', array_slice( $log, 0, 20 ), false );
		update_option( 'okalma_last_sync_' . $tipo, time(), false );
	}
}
