<?php
/**
 * Plugin Name: OKALMA Core
 * Description: Conexión de la tienda con SQL Pyme (artículos, stock, alquileres y pedidos), estados y seguimiento de pedidos, pedido por teléfono, tablero de almacén, Mostrador Exprés y avisos automáticos.
 * Version: 0.3.0
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * Author: OKALMA
 * Text Domain: okalma
 */

defined( 'ABSPATH' ) || exit;

define( 'OKALMA_VERSION', '0.3.0' );
define( 'OKALMA_DIR', __DIR__ );
define( 'OKALMA_URL', plugin_dir_url( __FILE__ ) );

require_once OKALMA_DIR . '/includes/familias.php';
require_once OKALMA_DIR . '/includes/class-okalma-settings.php';
require_once OKALMA_DIR . '/includes/class-okalma-sync.php';
require_once OKALMA_DIR . '/includes/class-okalma-alquiler.php';
require_once OKALMA_DIR . '/includes/class-okalma-estados.php';
require_once OKALMA_DIR . '/includes/class-okalma-pedidos.php';
require_once OKALMA_DIR . '/includes/class-okalma-seguimiento.php';
require_once OKALMA_DIR . '/includes/class-okalma-staff.php';
require_once OKALMA_DIR . '/includes/class-okalma-telefono.php';
require_once OKALMA_DIR . '/includes/class-okalma-almacen.php';
require_once OKALMA_DIR . '/includes/class-okalma-avisos.php';
require_once OKALMA_DIR . '/includes/class-okalma-consultas.php';
require_once OKALMA_DIR . '/includes/class-okalma-envios.php';
require_once OKALMA_DIR . '/includes/class-okalma-demo.php';
require_once OKALMA_DIR . '/includes/class-okalma-panel.php';
require_once OKALMA_DIR . '/includes/class-okalma-empresas.php';
require_once OKALMA_DIR . '/includes/class-okalma-area-empresa.php';
require_once OKALMA_DIR . '/includes/class-okalma-instalar.php';
require_once OKALMA_DIR . '/includes/class-okalma-admin.php';
require_once OKALMA_DIR . '/includes/class-okalma-seguridad.php';
require_once OKALMA_DIR . '/includes/class-okalma-whatsapp.php';
require_once OKALMA_DIR . '/includes/class-okalma-codigos.php';
require_once OKALMA_DIR . '/includes/class-okalma-productos.php';
require_once OKALMA_DIR . '/includes/class-okalma-albaranes.php';

register_activation_hook( __FILE__, 'okalma_activate' );
register_deactivation_hook( __FILE__, [ 'Okalma_Avisos', 'unschedule' ] );

/** Crea las 17 familias, la tabla de ocupación del alquiler, la página de seguimiento y los ajustes por defecto. */
function okalma_activate() {
	okalma_create_familias();
	Okalma_Alquiler::create_table();
	Okalma_Empresas::create_tables();
	update_option( 'okalma_db_version', Okalma_Empresas::DB_VERSION );
	foreach ( Okalma_Settings::defaults() as $key => $value ) {
		add_option( $key, $value );
	}
	// La tienda online vende lo que hay en stock; lo agotado se ofrece por el Mostrador Exprés.
	update_option( 'woocommerce_hide_out_of_stock_items', 'yes' );
	Okalma_Seguimiento::create_page();
	Okalma_Area_Empresa::create_page();
	// Las zonas de envío se crean en la siguiente carga, con WooCommerce ya arrancado del todo.
	update_option( 'okalma_crear_zonas', 1, false );
	Okalma_Consultas::register_post_type();
	Okalma_Avisos::schedule();
	flush_rewrite_rules();
}

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WooCommerce' ) ) {
		return;
	}
	Okalma_Seguridad::init();
	Okalma_Productos::init();
	Okalma_Whatsapp::init();
	Okalma_Codigos::init();
	Okalma_Albaranes::init();
	Okalma_Sync::init();
	Okalma_Alquiler::init();
	Okalma_Estados::init();
	Okalma_Pedidos::init();
	Okalma_Seguimiento::init();
	Okalma_Staff::init();
	Okalma_Telefono::init();
	Okalma_Almacen::init();
	Okalma_Avisos::init();
	Okalma_Consultas::init();
	Okalma_Envios::init();
	Okalma_Panel::init();
	Okalma_Empresas::init();
	Okalma_Area_Empresa::init();
	// Los avisos de WooCommerce para la tienda (pedido nuevo, cancelado, fallido) llegan también al correo del mostrador.
	foreach ( [ 'new_order', 'cancelled_order', 'failed_order' ] as $email_id ) {
		add_filter( 'woocommerce_email_recipient_' . $email_id, function ( $to ) {
			$mostrador = Okalma_Settings::get( 'okalma_email_mostrador' );
			return $mostrador && ! str_contains( (string) $to, $mostrador ) ? trim( $to . ',' . $mostrador, ',' ) : $to;
		} );
	}
	Okalma_Admin::init();
} );
