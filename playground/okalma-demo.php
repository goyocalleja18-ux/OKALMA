<?php
/**
 * Solo para la web de demostración (WordPress Playground). No se instala en okalma.es.
 * - Muestra en la franja de arriba los usuarios de prueba.
 * - El formulario de acceso de «Mi cuenta» entra directamente: dentro de Playground el de WooCommerce
 *   no funciona por cómo guarda las cookies el navegador (en un servidor normal sí funciona).
 */
add_filter( 'okalma_demo_aviso', fn() => 'Personal: <code>mostrador</code> / <code>okalma</code> · Cliente de empresa: <code>reformas</code> / <code>cliente-prueba</code> · <a href="' . esc_url( wc_get_page_permalink( 'myaccount' ) ) . '">Mi cuenta</a>' );
add_action( 'init', function () {
	if ( is_user_logged_in() || empty( $_POST['login'] ) || empty( $_POST['username'] ) ) {
		return;
	}
	$u = wp_signon( [ 'user_login' => sanitize_user( wp_unslash( $_POST['username'] ) ), 'user_password' => (string) wp_unslash( $_POST['password'] ?? '' ), 'remember' => true ] );
	if ( ! is_wp_error( $u ) ) {
		wp_safe_redirect( user_can( $u, 'edit_shop_orders' ) ? admin_url( 'admin.php?page=okalma-resumen' ) : wc_get_page_permalink( 'myaccount' ) );
		exit;
	}
}, 5 );
