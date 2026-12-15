<?php
// Correo de la web: remitente, «responder a», buzón de pedidos y de consultas, y envío por SMTP.
$_SERVER['HTTP_HOST'] = preg_replace( '#^https?://#', '', getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080' );
require dirname( __DIR__ ) . '/site/wp-load.php';
$fallos = 0;
$ok = function ( $c, $t ) use ( &$fallos ) { echo $c ? "  ✓ $t\n" : "  FALLO: $t\n"; $fallos += $c ? 0 : 1; };

$claves = [ 'okalma_email_mostrador', 'okalma_email_pedidos', 'okalma_email_remitente', 'okalma_email_remitente_nombre', 'okalma_email_responder' ];
$antes  = [];
foreach ( $claves as $k ) {
	$antes[ $k ] = get_option( $k, null );
}
$enviados = [];
add_filter( 'pre_wp_mail', function ( $n, $a ) use ( &$enviados ) {
	$enviados[] = $a;
	return true;
}, 5, 2 );
$priv = function ( $clase, $metodo, ...$args ) {
	$m = new ReflectionMethod( $clase, $metodo );
	$m->setAccessible( true );
	return $m->invoke( null, ...$args );
};
$cabeceras = fn( $a ) => is_array( $a['headers'] ) ? implode( "\n", $a['headers'] ) : (string) $a['headers'];

// 1. Sin correo de pedidos: todo al de consultas, como antes.
update_option( 'okalma_email_mostrador', 'info@okalma.es' );
update_option( 'okalma_email_pedidos', '' );
update_option( 'okalma_email_remitente', '' );
update_option( 'okalma_email_responder', '' );
$ok( Okalma_Correo::pedidos() === 'info@okalma.es', 'sin correo de pedidos, los avisos de pedidos van al de consultas' );

// 2. Con correo de pedidos.
update_option( 'okalma_email_pedidos', 'pedidos@okalma.es' );
$to = apply_filters( 'woocommerce_email_recipient_new_order', 'admin@okalma.es', null, null );
$ok( str_contains( $to, 'pedidos@okalma.es' ) && ! str_contains( $to, 'info@okalma.es' ), 'pedido nuevo → pedidos@ (' . $to . ')' );

$m = [ 'numero' => 'C-1', 'busca' => 'Foto de la lista', 'referencia' => '', 'urgencia' => '', 'nombre' => 'Ana Obras', 'via' => 'correo', 'contacto' => 'ana@obras.test' ];
$enviados = [];
$priv( 'Okalma_Consultas', 'notify', 1, [ 'tipo' => 'lista' ] + $m, [] );
$priv( 'Okalma_Consultas', 'notify', 1, [ 'tipo' => 'pieza' ] + $m, [] );
$ok( ( $enviados[0]['to'] ?? '' ) === 'pedidos@okalma.es', 'lista de pedido en foto → pedidos@' );
$ok( ( $enviados[1]['to'] ?? '' ) === 'info@okalma.es', 'consulta de pieza → info@' );
$ok( str_contains( $cabeceras( $enviados[1] ), 'Reply-To: Ana Obras <ana@obras.test>' ), '«Responder» contesta directamente al cliente' );

$enviados = [];
$fila = (object) [ 'ref' => 'X', 'cliente' => 'Cliente', 'email' => 'c@c.test', 'hasta' => '2026-12-15', 'documento' => '' ];
$priv( 'Okalma_Avisos', 'send_shop_summary', [ 'vencen' => [ $fila ], 'vencidos' => [] ], '2026-12-15' );
$ok( ( $enviados[0]['to'] ?? '' ) === 'pedidos@okalma.es', 'resumen diario de alquileres → pedidos@' );

// 3. Remitente y «responder a».
$ok( apply_filters( 'wp_mail_from', 'wordpress@localhost' ) === 'wordpress@localhost', 'sin remitente, se deja el del servidor' );
update_option( 'okalma_email_remitente', 'pedidos@okalma.es' );
update_option( 'okalma_email_remitente_nombre', 'Ferretería OKALMA' );
update_option( 'okalma_email_responder', 'info@okalma.es' );
$ok( apply_filters( 'wp_mail_from', 'wordpress@localhost' ) === 'pedidos@okalma.es' && apply_filters( 'wp_mail_from_name', 'WordPress' ) === 'Ferretería OKALMA', 'los correos de OKALMA salen de «Ferretería OKALMA <pedidos@okalma.es>»' );
$ok( apply_filters( 'woocommerce_email_from_address', 'x@y.z', null ) === 'pedidos@okalma.es' && apply_filters( 'woocommerce_email_from_name', 'x', null ) === 'Ferretería OKALMA', 'los de WooCommerce también' );
$h = apply_filters( 'woocommerce_email_headers', "Content-Type: text/html\r\n", 'customer_processing_order', null, null );
$ok( str_contains( $h, 'Reply-To: info@okalma.es' ), 'si el cliente responde a «Pedido recibido», va a info@' );
$h = apply_filters( 'woocommerce_email_headers', "Content-Type: text/html\r\nReply-to: Cliente <c@c.test>\r\n", 'new_order', null, null );
$ok( ! str_contains( $h, 'info@okalma.es' ), 'el aviso de pedido nuevo a la tienda sigue respondiendo al cliente' );
$ok( str_contains( Okalma_Correo::cabeceras_cliente(), 'Reply-To: info@okalma.es' ), 'también en los avisos de alquiler y de estado del pedido' );

// 4. Comprobación del dominio: una dirección de Gmail no es dominio propio.
update_option( 'okalma_email_remitente', '' );
update_option( 'okalma_email_mostrador', 'okalmainfo@gmail.com' );
$ok( Okalma_Correo::dominio()['propio'] === false, 'avisa si los correos salen de un Gmail en vez de @okalma.es' );

// 5. SMTP desde wp-config (al final: las constantes no se pueden quitar).
$ok( stripos( Okalma_Correo::como_envia(), 'sin SMTP' ) !== false, 'sin constantes, envía el hosting y lo dice' );
define( 'OKALMA_SMTP_HOST', 'smtp.ejemplo.test' );
define( 'OKALMA_SMTP_PUERTO', 465 );
define( 'OKALMA_SMTP_CIFRADO', 'ssl' );
define( 'OKALMA_SMTP_USUARIO', 'pedidos@okalma.es' );
define( 'OKALMA_SMTP_CLAVE', 'clave-de-prueba' );
require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
$pm = new PHPMailer\PHPMailer\PHPMailer();
do_action_ref_array( 'phpmailer_init', [ &$pm ] );
$ok( $pm->Mailer === 'smtp' && $pm->Host === 'smtp.ejemplo.test' && $pm->Port === 465 && $pm->SMTPSecure === 'ssl' && $pm->SMTPAuth && $pm->Username === 'pedidos@okalma.es', 'con las constantes, envía por SMTP con su cuenta' );
$ok( apply_filters( 'wp_mail_from', 'wordpress@localhost' ) === 'pedidos@okalma.es', 'sin remitente puesto, sale desde la cuenta de SMTP' );
$ok( ! str_contains( Okalma_Correo::como_envia(), 'clave-de-prueba' ), 'la contraseña no se muestra en ningún sitio' );

foreach ( $antes as $k => $v ) {
	null === $v ? delete_option( $k ) : update_option( $k, $v );
}
echo $fallos ? "Correo: $fallos fallos\n" : "Correo: todo correcto\n";
exit( $fallos ? 1 : 0 );
