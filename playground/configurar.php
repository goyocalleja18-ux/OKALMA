<?php
// WordPress Playground: tienda lista con datos de ejemplo, un usuario del personal, un cliente de empresa,
// pedidos en cada estado y reservas de alquiler de la web, para ver el panel con movimiento.
require '/wordpress/wp-load.php';
WC_Install::install();
Okalma_Instalar::woocommerce();
Okalma_Demo::cargar();
update_option( 'blogname', 'OKALMA Ferretería' );
update_option( 'blogdescription', 'Venta y alquiler de maquinaria · Rubí' );
update_option( 'okalma_email_mostrador', 'mostrador@ejemplo.test' ); // en la demo no se manda nada a la tienda real

// Personal de tienda (rol «Gestor de la tienda»): ve el menú OKALMA, pedidos y productos.
if ( ! username_exists( 'mostrador' ) ) {
	wp_insert_user( [ 'user_login' => 'mostrador', 'user_pass' => 'okalma', 'user_email' => 'mostrador@ejemplo.test', 'display_name' => 'Mostrador', 'first_name' => 'Mostrador', 'role' => 'shop_manager' ] );
}
// Cliente de empresa.
$cliente = username_exists( 'reformas' );
if ( ! $cliente ) {
	$cliente = wc_create_new_customer( 'obras@ejemplo.test', 'reformas', 'cliente-prueba' );
	$c = new WC_Customer( $cliente );
	$c->set_first_name( 'Jordi' ); $c->set_last_name( 'Puig' );
	$c->set_billing_first_name( 'Jordi' ); $c->set_billing_last_name( 'Puig' ); $c->set_billing_company( 'Reformas Vallès SL' );
	$c->set_billing_phone( '612345678' ); $c->set_billing_email( 'obras@ejemplo.test' ); $c->set_billing_address_1( 'C/ Industria, 14' );
	$c->set_billing_postcode( '08191' ); $c->set_billing_city( 'Rubí' ); $c->set_billing_state( 'B' ); $c->set_billing_country( 'ES' );
	$c->save();
}
update_user_meta( $cliente, 'billing_nif', 'B12345678' );
update_user_meta( $cliente, 'okalma_codigo', '004217' ); // cuenta de empresa: tarifa, albaranes, facturas y alquileres de ejemplo

// Pedidos de ejemplo en cada estado (sin enviar correos).
add_filter( 'okalma_avisar_cliente', '__return_false' );
add_filter( 'woocommerce_email_enabled_customer_processing_order', '__return_false' );
add_filter( 'woocommerce_email_enabled_new_order', '__return_false' );
$pedido = function ( $cliente_id, $nombre, $empresa, $email, $tel, $lineas, $recoge, $estados, $origen, $notas = '' ) {
	$o = wc_create_order( [ 'customer_id' => $cliente_id ] );
	foreach ( $lineas as $sku => $q ) {
		$id = wc_get_product_id_by_sku( $sku );
		if ( $id ) { $o->add_product( wc_get_product( $id ), $q ); }
	}
	$o->set_address( [ 'first_name' => $nombre, 'company' => $empresa, 'email' => $email, 'phone' => $tel, 'address_1' => 'Pol. Ind. Can Rosés, nave 7', 'postcode' => '08191', 'city' => 'Rubí', 'state' => 'B', 'country' => 'ES' ], 'billing' );
	$s = new WC_Order_Item_Shipping();
	$s->set_method_id( $recoge ? 'local_pickup' : 'free_shipping' );
	$s->set_method_title( $recoge ? 'Recogida en tienda (gratis)' : 'Envío gratis' );
	$o->add_item( $s );
	$o->set_payment_method_title( $origen === 'telefono' ? 'A cuenta del cliente' : 'Pago en tienda al recoger' );
	$o->update_meta_data( '_okalma_origen', $origen );
	if ( $notas ) { $o->update_meta_data( '_okalma_notas_llamada', $notas ); $o->update_meta_data( '_okalma_tomado_por', 'Mostrador' ); }
	$o->calculate_totals();
	$o->save();
	foreach ( $estados as $e ) { $o->update_status( $e ); }
};
$pedido( $cliente, 'Jordi', 'Reformas Vallès SL', 'obras@ejemplo.test', '612345678', [ 'TOR-2241' => 400, 'ACT-3215' => 2, 'EPO-7722' => 1 ], false, [ 'processing', 'preparando', 'preparado', 'en-reparto' ], 'telefono', 'Entregar en la obra de C/ Major, 12. Preguntar por Marc. Antes de las 12.' );
$pedido( $cliente, 'Jordi', 'Reformas Vallès SL', 'obras@ejemplo.test', '612345678', [ 'FIJ-1110' => 6, 'ACT-3120' => 4 ], true, [ 'processing', 'preparando', 'preparado', 'completed' ], 'web' );
$pedido( 0, 'Laura', 'Pinturas Terrassa SL', 'laura@ejemplo.test', '633444555', [ 'PQA-4210' => 3, 'PQA-4230' => 4, 'PQA-4251' => 10 ], false, [ 'processing' ], 'web' );
$pedido( 0, 'Pere', 'Electricitat Vallès', 'pere@ejemplo.test', '644555666', [ 'ELE-7130' => 2, 'ELE-7101' => 20 ], true, [ 'processing', 'preparando' ], 'telefono', 'Viene a recoger su hijo por la tarde.' );
$pedido( 0, 'Anna', '', 'anna@ejemplo.test', '655666777', [ 'SEG-9001' => 1, 'SEG-9105' => 6 ], true, [ 'processing', 'preparando', 'preparado' ], 'web' );

// Reservas de alquiler hechas en la web y una consulta del Mostrador Exprés.
$laborable = function ( $desde, $n ) {
	$d = $desde;
	while ( $n > 0 ) { $d = gmdate( 'Y-m-d', strtotime( "$d +1 day UTC" ) ); if ( ! Okalma_Alquiler::is_closed( $d ) ) { $n--; } }
	return $d;
};
$hoy = current_time( 'Y-m-d' );
foreach ( [
	[ 'tipo' => 'reserva', 'maquina' => 'ALQ-GEN55', 'desde' => $laborable( $hoy, 2 ), 'hasta' => $laborable( $hoy, 3 ), 'nombre' => 'Marc Soler', 'contacto' => 'marc@ejemplo.test' ],
	[ 'tipo' => 'reserva', 'maquina' => 'ALQ-ROZA', 'desde' => $laborable( $hoy, 3 ), 'hasta' => $laborable( $hoy, 5 ), 'nombre' => 'Instalaciones Rubí', 'contacto' => '612000111' ],
	[ 'tipo' => 'pieza', 'busca' => 'Rodamiento 6204-2RS para hormigonera, 2 unidades', 'nombre' => 'Construcciones Prat', 'contacto' => '611222333', 'urgencia' => 'Hoy' ],
] as $params ) {
	$req = new WP_REST_Request( 'POST', '/okalma/v1/consultas' );
	foreach ( $params as $k => $v ) { $req->set_param( $k, $v ); }
	Okalma_Consultas::post_consulta( $req );
}
delete_transient( 'okalma_consultas_' . md5( $_SERVER['REMOTE_ADDR'] ?? '0' ) );
flush_rewrite_rules( false );
