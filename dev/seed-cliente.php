<?php
// Cliente de empresa de prueba (solo desarrollo): usuario "reformas" / clave "cliente-prueba".
$_SERVER['HTTP_HOST'] = preg_replace( '#^https?://#', '', getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080' );
require dirname( __DIR__ ) . '/site/wp-load.php';
$id = username_exists( 'reformas' ) ?: wc_create_new_customer( 'obras@ejemplo.test', 'reformas', 'cliente-prueba' );
$c = new WC_Customer( $id );
$c->set_first_name( 'Jordi' ); $c->set_last_name( 'Puig' );
$c->set_billing_first_name( 'Jordi' ); $c->set_billing_last_name( 'Puig' );
$c->set_billing_company( 'Reformas Vallès SL' ); $c->set_billing_phone( '612345678' );
$c->set_billing_email( 'obras@ejemplo.test' ); $c->set_billing_address_1( 'C/ Industria, 14' );
$c->set_billing_postcode( '08191' ); $c->set_billing_city( 'Rubí' ); $c->set_billing_state( 'B' ); $c->set_billing_country( 'ES' );
$c->save();
update_user_meta( $id, 'billing_nif', 'B12345678' );
update_user_meta( $id, 'okalma_codigo', '004217' ); // cliente de empresa en SQL Pyme (datos de ejemplo del conector)
echo "cliente $id\n";

// Usuario del personal de prueba (rol «Gestor de la tienda»): "mostrador" / "Okalma-Mostrador-2026".
if ( ! username_exists( 'mostrador' ) ) {
	wp_insert_user( [ 'user_login' => 'mostrador', 'user_pass' => 'Okalma-Mostrador-2026', 'user_email' => 'mostrador@okalma.test', 'role' => 'shop_manager', 'first_name' => 'Mostrador' ] );
}
echo "personal mostrador\n";
