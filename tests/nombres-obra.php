<?php
// Pantalla de WhatsApp: aprende los nombres de obra («setas») cuando el equipo elige el artículo a mano,
// y apunta lo que se pide y no se identifica.
$_SERVER['HTTP_HOST'] = preg_replace( '#^https?://#', '', getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080' );
require dirname( __DIR__ ) . '/site/wp-load.php';
$fallos = 0;
$ok = function ( $c, $t ) use ( &$fallos ) { echo $c ? "  ✓ $t\n" : "  FALLO: $t\n"; $fallos += $c ? 0 : 1; };
$antes = [ get_option( Okalma_Whatsapp::NOMBRES ), get_option( Okalma_Whatsapp::SIN ) ];
delete_option( Okalma_Whatsapp::NOMBRES );
delete_option( Okalma_Whatsapp::SIN );
wp_set_current_user( (int) get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0] );

$p = wc_get_products( [ 'limit' => 1, 'status' => 'publish', 'orderby' => 'ID', 'order' => 'ASC' ] )[0];
$linea = fn( $t ) => Okalma_Whatsapp::leer( $t )['lineas'][0] ?? null;

$ok( Okalma_Whatsapp::clave( '10 setas' ) === Okalma_Whatsapp::clave( 'setas x 20' ), '«10 setas» y «setas x 20» son el mismo nombre' );
$l = $linea( '10 setas' );
$ok( $l && $l['estado'] === 'sin', 'la primera vez «setas» no se sabe qué es' );

$r = new WP_REST_Request( 'POST', '/okalma/v1/staff/whatsapp/aprender' );
$r->set_header( 'Content-Type', 'application/json' );
$r->set_body( wp_json_encode( [ 'pares' => [ [ 'texto' => '10 setas', 'id' => $p->get_id() ] ], 'sin' => [ 'una cosa de esas azules' ], 'cliente' => 'Reformas Prueba' ] ) );
$ok( Okalma_Whatsapp::aprender_rest( $r )['aprendidos'] === 1, 'el equipo elige el artículo una vez y la web lo recuerda' );

$l = $linea( '25 setas' );
$ok( $l && $l['estado'] === 'ok' && $l['aprendido'] && $l['producto']['id'] === $p->get_id() && (float) $l['cantidad'] === 25.0, '«25 setas» → ' . $p->get_name() . ', 25 unidades' );
$l = $linea( '6 setas para la obra de Rubí' );
$ok( $l && $l['aprendido'] && $l['producto']['id'] === $p->get_id(), 'también dentro de una frase más larga' );
$sin = (array) get_option( Okalma_Whatsapp::SIN );
$ok( count( $sin ) === 1 && $sin[0]['cliente'] === 'Reformas Prueba', 'lo no identificado queda apuntado para compras' );

update_option( Okalma_Whatsapp::NOMBRES, $antes[0] ?: [], false );
update_option( Okalma_Whatsapp::SIN, $antes[1] ?: [], false );
echo $fallos ? "Nombres de obra: $fallos fallos\n" : "Nombres de obra: todo correcto\n";
exit( $fallos ? 1 : 0 );
