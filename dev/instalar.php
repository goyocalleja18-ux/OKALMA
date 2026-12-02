<?php
// SOLO DESARROLLO / PRUEBAS: instala WordPress, activa WooCommerce, el plugin y el tema, y prepara la tienda.
//   php dev/instalar.php            -> web vacía (como recién instalada en el hosting)
//   php dev/instalar.php --ejemplo  -> además, carga los datos de ejemplo
$_SERVER['HTTP_HOST'] = parse_url( getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080', PHP_URL_HOST ) . ( parse_url( getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080', PHP_URL_PORT ) ? ':' . parse_url( getenv( 'OKALMA_URL' ) ?: 'http://localhost:8080', PHP_URL_PORT ) : '' );
define( 'WP_INSTALLING', true );
require dirname( __DIR__ ) . '/site/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
if ( ! is_blog_installed() ) {
	wp_install( 'OKALMA Ferretería', 'admin', 'admin@okalma.test', true, '', 'okalma-admin' );
	echo "  WordPress instalado (admin / okalma-admin)\n";
}
update_option( 'WPLANG', 'es_ES' );
