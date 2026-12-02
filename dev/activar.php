<?php
// Segunda fase (con WordPress ya cargado normalmente): activa plugins y tema y prepara WooCommerce.
$_SERVER['HTTP_HOST'] = parse_url( getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080', PHP_URL_HOST ) . ( parse_url( getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080', PHP_URL_PORT ) ? ':' . parse_url( getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080', PHP_URL_PORT ) : '' );
require dirname( __DIR__ ) . '/site/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
foreach ( [ 'woocommerce/woocommerce.php', 'okalma-core/okalma-core.php' ] as $p ) {
	$r = activate_plugin( $p );
	echo '  ', $p, ': ', is_wp_error( $r ) ? $r->get_error_message() : 'activo', "\n";
}
switch_theme( 'okalma' );
echo '  tema: ', get_stylesheet(), "\n";
WC_Install::install();
Okalma_Instalar::woocommerce();
echo "  WooCommerce preparado (IVA, páginas en español, pagos, envíos)\n";
if ( in_array( '--ejemplo', $argv, true ) ) {
	$r = Okalma_Demo::cargar();
	echo "  Datos de ejemplo: {$r['articulos']} artículos, {$r['maquinas']} máquinas\n";
}
