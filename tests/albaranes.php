<?php
// Albaranes y facturas de SQL Pyme unidos a los pedidos de la web: «Su pedido» = WEB-1234 (o en la obra).
// La web nunca hace albaranes ni facturas: solo los recibe del conector, los une al pedido y avisa de lo que falta.
$_SERVER['HTTP_HOST'] = preg_replace( '#^https?://#', '', getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080' );
require dirname( __DIR__ ) . '/site/wp-load.php';
$fallos = 0;
$ok = function ( $c, $t ) use ( &$fallos ) { echo $c ? "  ✓ $t\n" : "  FALLO: $t\n"; $fallos += $c ? 0 : 1; };
wp_set_current_user( 0 );

// Lectura de la referencia tal como la pueden escribir en la oficina.
$ok( Okalma_Albaranes::numero_pedido( 'WEB-1234' ) === '1234', 'WEB-1234 → pedido 1234' );
$ok( Okalma_Albaranes::numero_pedido( '', 'Pedido web nº 88 · obra Rubí' ) === '88', '«Pedido web nº 88» en la obra → 88' );
$ok( Okalma_Albaranes::numero_pedido( '77' ) === '77', 'solo el número → 77' );
$ok( Okalma_Albaranes::numero_pedido( '', 'Obra Rubí centro' ) === null, 'sin referencia → sin pedido' );

// Un pedido de WhatsApp entregado y sin albarán.
$p = wc_get_products( [ 'limit' => 1, 'status' => 'publish' ] )[0];
$o = wc_create_order();
$o->add_product( $p, 3 );
$o->set_billing_company( 'Prueba Albaranes SL' );
$o->update_meta_data( '_okalma_origen', 'whatsapp' );
$o->calculate_totals();
$o->set_status( 'completed' );
$o->save();
$ref = Okalma_Albaranes::referencia( $o );
$ok( $ref === 'WEB-' . $o->get_order_number(), "referencia para SQL Pyme: $ref" );

$envia = function ( array $docs ) {
	$r = new WP_REST_Request( 'POST', '/okalma/v1/documentos' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_body( wp_json_encode( [ 'documentos' => $docs ] ) );
	return Okalma_Empresas::post_documentos( $r );
};
$envia( [ [ 'tipo' => 'albaran', 'numero' => 'AL-PRUEBA-0', 'cliente' => '000000', 'fecha' => wp_date( 'Y-m-d' ), 'total' => 1 ] ] ); // primera sincronización
$ids = fn() => array_map( fn( $x ) => $x->get_id(), Okalma_Albaranes::entregados_sin_albaran( 500 ) );
$ok( in_array( $o->get_id(), $ids(), true ), 'entregado sin albarán → sale en el Resumen' );
$ok( Okalma_Albaranes::texto( $o ) === '', 'la ficha dice «Sin albarán todavía»' );

// La oficina hace el albarán en SQL Pyme con «Su pedido» = WEB-n; el conector lo trae.
$n = 'AL-T' . $o->get_id();
$envia( [ [ 'tipo' => 'albaran', 'numero' => $n, 'cliente' => '004217', 'fecha' => wp_date( 'Y-m-d' ), 'total' => 12.5, 'pedido' => $ref ] ] );
$ok( Okalma_Albaranes::texto( $o ) === "Albarán $n", "unido al pedido: Albarán $n" );
$ok( ! in_array( $o->get_id(), $ids(), true ), 'ya no sale en «Entregados sin albarán»' );

// Fin de mes: la factura que agrupa los albaranes, con la referencia escrita en la obra.
$f = 'FV-T' . $o->get_id();
$envia( [ [ 'tipo' => 'factura', 'numero' => $f, 'cliente' => '004217', 'fecha' => wp_date( 'Y-m-d' ), 'vencimiento' => wp_date( 'Y-m-d', time() + 60 * DAY_IN_SECONDS ), 'total' => 12.5, 'obra' => "Obra Rubí · $ref" ] ] );
$ok( Okalma_Albaranes::texto( $o ) === "Albarán $n · Factura $f", "y su factura: $f" );

// La hoja de preparación no es un albarán.
$ok( Okalma_Staff::order_array( $o )['sqlpyme'] === $ref, 'la tablet y la hoja impresa llevan la referencia' );

$o->delete( true );
global $wpdb;
$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Okalma_Empresas::t_documentos() . ' WHERE numero IN (%s, %s, %s)', $n, $f, 'AL-PRUEBA-0' ) );
echo $fallos ? "Albaranes: $fallos fallos\n" : "Albaranes y facturas: todo correcto\n";
exit( $fallos ? 1 : 0 );
