<?php
/**
 * Correo de la web: desde qué dirección sale, a qué buzón llega cada aviso y cómo se envía.
 *
 * - Remitente: todos los correos (los de WooCommerce y los de OKALMA) salen con el mismo nombre y, si se pone,
 *   la misma dirección (p. ej. pedidos@okalma.es). Opcional: «Responder a» para los correos al cliente.
 * - Buzones de la tienda: los avisos de pedidos (pedido nuevo, cancelado, fallido, listas de pedido, reservas de
 *   alquiler y el resumen diario de alquileres) van al correo de pedidos; las consultas (piezas, contacto, altas de
 *   empresa) al correo de consultas (el «correo del mostrador»). Si no hay correo de pedidos, todo va al de consultas.
 * - Envío por SMTP: si en wp-config.php están las constantes OKALMA_SMTP_*, la web envía por ese servidor
 *   (Google Workspace, el del hosting…). La contraseña vive solo en wp-config.php, nunca en la base de datos.
 *
 *   define( 'OKALMA_SMTP_HOST', 'smtp.gmail.com' );
 *   define( 'OKALMA_SMTP_PUERTO', 587 );            // 587 con tls, 465 con ssl
 *   define( 'OKALMA_SMTP_CIFRADO', 'tls' );         // tls | ssl | (vacío)
 *   define( 'OKALMA_SMTP_USUARIO', 'pedidos@okalma.es' );
 *   define( 'OKALMA_SMTP_CLAVE', '…' );             // contraseña de aplicación
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Correo {

	const FALLO = 'okalma_correo_ultimo_fallo';

	public static function init() {
		add_filter( 'wp_mail_from', [ __CLASS__, 'from' ], 20 );
		add_filter( 'wp_mail_from_name', [ __CLASS__, 'from_name' ], 20 );
		add_filter( 'woocommerce_email_from_address', [ __CLASS__, 'from' ], 20 );
		add_filter( 'woocommerce_email_from_name', [ __CLASS__, 'from_name' ], 20 );
		add_filter( 'woocommerce_email_headers', [ __CLASS__, 'cabeceras_wc' ], 20, 3 );
		add_action( 'phpmailer_init', [ __CLASS__, 'smtp' ], 20 );
		add_action( 'wp_mail_failed', [ __CLASS__, 'apuntar_fallo' ] );
		foreach ( [ 'new_order', 'cancelled_order', 'failed_order' ] as $id ) {
			add_filter( 'woocommerce_email_recipient_' . $id, [ __CLASS__, 'destino_pedidos' ] );
		}
	}

	/* ------------------------------------------------------------ direcciones */

	/** Buzón de los avisos de pedidos y alquileres (si no hay, el de consultas). */
	public static function pedidos() {
		return Okalma_Settings::get( 'okalma_email_pedidos' ) ?: Okalma_Settings::get( 'okalma_email_mostrador' );
	}

	/** Buzón de las consultas de la web (el que se ve en la web). */
	public static function consultas() {
		return Okalma_Settings::get( 'okalma_email_mostrador' );
	}

	public static function remitente() {
		$r = (string) Okalma_Settings::get( 'okalma_email_remitente' );
		if ( $r === '' && self::smtp_activo() && is_email( OKALMA_SMTP_USUARIO ) ) {
			$r = OKALMA_SMTP_USUARIO; // Con SMTP, por defecto sale desde la cuenta que envía.
		}
		return $r;
	}

	public static function from( $actual ) {
		return self::remitente() ?: $actual;
	}

	public static function from_name( $actual ) {
		return Okalma_Settings::get( 'okalma_email_remitente_nombre' ) ?: $actual;
	}

	/** Cabeceras para los correos al cliente que manda OKALMA (avisos de alquiler, estados). */
	public static function cabeceras_cliente() {
		$h        = "Content-Type: text/html\r\n";
		$responde = Okalma_Settings::get( 'okalma_email_responder' );
		return $responde ? $h . 'Reply-To: ' . $responde . "\r\n" : $h;
	}

	/** «Responder a» en los correos de WooCommerce al cliente. Los avisos a la tienda ya responden al cliente. */
	public static function cabeceras_wc( $header, $id, $objeto = null ) {
		$responde = Okalma_Settings::get( 'okalma_email_responder' );
		if ( $responde && str_starts_with( (string) $id, 'customer_' ) && stripos( (string) $header, 'Reply-to:' ) === false ) {
			$header .= 'Reply-To: ' . $responde . "\r\n";
		}
		return $header;
	}

	/** Pedido nuevo, cancelado o fallido: al buzón de pedidos (además del destinatario de WooCommerce). */
	public static function destino_pedidos( $to ) {
		$b = self::pedidos();
		return $b && ! str_contains( (string) $to, $b ) ? trim( $to . ',' . $b, ',' ) : $to;
	}

	/* ------------------------------------------------------------ envío */

	public static function smtp_activo() {
		return defined( 'OKALMA_SMTP_HOST' ) && OKALMA_SMTP_HOST;
	}

	public static function smtp( $m ) {
		if ( ! self::smtp_activo() ) {
			return;
		}
		$m->isSMTP();
		$m->Host       = OKALMA_SMTP_HOST;
		$m->Port       = defined( 'OKALMA_SMTP_PUERTO' ) ? (int) OKALMA_SMTP_PUERTO : 587;
		$m->SMTPSecure = defined( 'OKALMA_SMTP_CIFRADO' ) ? (string) OKALMA_SMTP_CIFRADO : 'tls';
		$m->SMTPAutoTLS = $m->SMTPSecure !== '';
		if ( defined( 'OKALMA_SMTP_USUARIO' ) && OKALMA_SMTP_USUARIO ) {
			$m->SMTPAuth = true;
			$m->Username = OKALMA_SMTP_USUARIO;
			$m->Password = defined( 'OKALMA_SMTP_CLAVE' ) ? OKALMA_SMTP_CLAVE : '';
		}
		$m->Timeout = 20;
	}

	/** Guarda el último error de envío (sin datos del correo) para verlo en Ajustes. */
	public static function apuntar_fallo( $error ) {
		update_option( self::FALLO, [ 'fecha' => current_time( 'mysql' ), 'mensaje' => wp_strip_all_tags( $error->get_error_message() ) ], false );
	}

	/** Cómo envía la web, en palabras, para la pantalla de Ajustes. */
	public static function como_envia() {
		if ( ! self::smtp_activo() ) {
			return 'Con el servidor del hosting (sin SMTP). Funciona, pero es más fácil que los correos acaben en spam: conviene configurar SMTP.';
		}
		$u = defined( 'OKALMA_SMTP_USUARIO' ) ? OKALMA_SMTP_USUARIO : '';
		return 'Por SMTP: ' . OKALMA_SMTP_HOST . ( $u ? ' con la cuenta ' . $u : ' sin usuario' ) . '.';
	}

	/* ------------------------------------------------------------ comprobación del dominio */

	/** Registros SPF y DMARC del dominio del remitente (o de la web). Se guarda una hora. */
	public static function dominio( $forzar = false ) {
		$correo  = self::remitente() ?: self::consultas();
		$dominio = strtolower( (string) substr( strrchr( (string) $correo, '@' ), 1 ) );
		if ( ! $dominio || in_array( $dominio, [ 'gmail.com', 'googlemail.com', 'hotmail.com', 'outlook.com', 'yahoo.es', 'yahoo.com' ], true ) ) {
			return [ 'dominio' => $dominio, 'propio' => false ];
		}
		$clave = 'okalma_dns_' . md5( $dominio );
		$res   = $forzar ? false : get_transient( $clave );
		if ( ! is_array( $res ) ) {
			$txt   = fn( $n ) => array_map( fn( $r ) => $r['txt'] ?? '', (array) @dns_get_record( $n, DNS_TXT ) );
			$spf   = array_values( array_filter( $txt( $dominio ), fn( $t ) => stripos( $t, 'v=spf1' ) === 0 ) );
			$dmarc = array_values( array_filter( $txt( '_dmarc.' . $dominio ), fn( $t ) => stripos( $t, 'v=DMARC1' ) === 0 ) );
			$mx    = array_map( fn( $r ) => $r['target'] ?? '', (array) @dns_get_record( $dominio, DNS_MX ) );
			$res   = [ 'dominio' => $dominio, 'propio' => true, 'spf' => $spf[0] ?? '', 'dmarc' => $dmarc[0] ?? '', 'mx' => array_values( array_filter( $mx ) ) ];
			set_transient( $clave, $res, HOUR_IN_SECONDS );
		}
		return $res;
	}
}
