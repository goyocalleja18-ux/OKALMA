<?php
// WordPress Playground: deja la tienda lista con los datos de ejemplo y un cliente de empresa de prueba.
require '/wordpress/wp-load.php';
WC_Install::install();
Okalma_Instalar::woocommerce();
Okalma_Demo::cargar();
if ( ! username_exists( 'reformas' ) ) {
	$id = wc_create_new_customer( 'obras@ejemplo.test', 'reformas', 'cliente-prueba' );
	if ( ! is_wp_error( $id ) ) {
		$c = new WC_Customer( $id );
		$c->set_billing_first_name( 'Jordi' ); $c->set_billing_last_name( 'Puig' ); $c->set_billing_company( 'Reformas Vallès SL' );
		$c->set_billing_phone( '612345678' ); $c->set_billing_email( 'obras@ejemplo.test' ); $c->set_billing_address_1( 'C/ Industria, 14' );
		$c->set_billing_postcode( '08191' ); $c->set_billing_city( 'Rubí' ); $c->set_billing_state( 'B' ); $c->set_billing_country( 'ES' );
		$c->save();
	}
}
update_option( 'blogname', 'OKALMA Ferretería' );
update_option( 'blogdescription', 'Venta y alquiler de maquinaria · Rubí' );
flush_rewrite_rules( false );
