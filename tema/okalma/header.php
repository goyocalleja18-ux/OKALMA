<?php
/**
 * Cabecera: barra de contacto, logotipo, menú, mega menú de familias, mi pedido, cuenta y cesta.
 */
defined( 'ABSPATH' ) || exit;
$home     = home_url( '/' );
$cart     = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
$cuenta   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : $home;
$familias = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'meta_key' => 'okalma_familia', 'orderby' => 'meta_value_num', 'order' => 'ASC' ] );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php if ( class_exists( 'Okalma_Demo' ) && Okalma_Demo::activo() ) : ?>
	<div class="demo-bar" role="note"><div class="wrap">
		<b>Web de demostración</b> · artículos y alquileres de ejemplo.
		<?php echo wp_kses_post( apply_filters( 'okalma_demo_aviso', '' ) ); ?>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=okalma-resumen' ) ); ?>">Panel del personal →</a>
	</div></div>
<?php endif; ?>
<div class="topbar">
	<div class="wrap topbar-in">
		<div class="mode-tabs">
			<?php $b2b = okalma_modo_empresa(); ?>
			<a class="mode-tab<?php echo $b2b ? '' : ' is-on'; ?>" data-mode="b2c" href="<?php echo esc_url( $home ); ?>"<?php echo $b2b ? '' : ' aria-current="page"'; ?>><span class="mt-k">Particulares</span><span class="mt-s">Compra sin cuenta · precios con IVA</span></a>
			<a class="mode-tab<?php echo $b2b ? ' is-on' : ''; ?>" data-mode="b2b" href="<?php echo esc_url( okalma_url_empresas() ); ?>"<?php echo okalma_es_empresa() ? '' : ' data-acceso'; ?><?php echo $b2b ? ' aria-current="page"' : ''; ?>><span class="mt-k">Empresas y Profesionales</span><span class="mt-s"><?php echo okalma_es_empresa() ? 'Tu área · precios de tarifa' : 'Accede con tu cuenta de empresa'; ?></span></a>
		</div>
		<div class="topbar-info">
			<a class="tb-item tb-track" href="<?php echo esc_url( okalma_tracking_url() ); ?>"><?php echo okalma_icon( 'truck' ); ?>¿Dónde está mi pedido?</a>
			<a class="tb-item tb-phone" href="tel:+34931648603"><?php echo okalma_icon( 'phone' ); ?>93 164 86 03</a>
			<a class="tb-item tb-phone tb-wa" href="<?php echo esc_url( okalma_wa_url( 'Hola OKALMA, ' ) ); ?>" target="_blank" rel="noopener" aria-label="WhatsApp <?php echo esc_attr( okalma_wa_bonito() ); ?>"><?php echo okalma_icon( 'wa' ); ?><?php echo esc_html( okalma_wa_bonito() ); ?></a>
			<span class="tb-item open-state" data-open-state>L–V 08:00–13:00 · 15:00–19:00</span>
		</div>
	</div>
</div>

<header class="site-header" id="site-header">
	<div class="wrap hdr">
		<a class="logo" href="<?php echo esc_url( $home ); ?>" aria-label="OKALMA, ir al inicio">
			<img class="emb" src="<?php echo esc_url( okalma_asset( 'img/logo-emblema.png' ) ); ?>" alt="" width="50" height="50">
			<img class="wm" src="<?php echo esc_url( okalma_asset( 'img/logo-texto-blanco.png' ) ); ?>" alt="OKALMA" width="122" height="25">
		</a>
		<nav class="mainnav" id="mainnav" aria-label="Menú principal">
			<button class="nav-cats" id="btn-mega" aria-expanded="false" aria-controls="mega"><?php echo okalma_icon( 'menu' ); ?>Categorías</button>
			<a href="<?php echo esc_url( $home ); ?>">Inicio</a>
			<a href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : $home ); ?>">Tienda</a>
			<a href="<?php echo esc_url( okalma_url_empresas() ); ?>"<?php echo okalma_es_empresa() ? '' : ' data-acceso'; ?>>Empresas</a>
			<a href="<?php echo esc_url( $home . '#alquiler' ); ?>">Alquiler</a>
			<a href="<?php echo esc_url( $home . '#comprar' ); ?>">Cofan</a>
			<a href="<?php echo esc_url( $home . '#servicios' ); ?>">Servicios</a>
			<a href="<?php echo esc_url( $home . '#donde' ); ?>">Contacto</a>
		</nav>
		<div class="hdr-actions">
			<a class="hdr-btn hdr-track" href="<?php echo esc_url( okalma_tracking_url() ); ?>"><?php echo okalma_icon( 'truck' ); ?><span class="lbl">Mi pedido</span></a>
			<a class="hdr-btn" id="btn-account" href="<?php echo esc_url( okalma_es_empresa() ? okalma_url_empresas() : $cuenta ); ?>"><?php echo okalma_icon( 'user' ); ?><span class="lbl"><?php echo okalma_es_empresa() ? 'Mi empresa' : 'Mi cuenta'; ?></span></a>
			<a class="hdr-btn" id="btn-cart" href="<?php echo esc_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : $home ); ?>"><?php echo okalma_icon( 'cart' ); ?><span class="lbl">Cesta</span><b class="cart-count" id="cart-count"><?php echo (int) $cart; ?></b></a>
			<button class="hdr-btn hdr-burger" id="btn-burger" aria-expanded="false" aria-controls="mainnav"><?php echo okalma_icon( 'menu' ); ?><span class="sr">Abrir menú</span></button>
		</div>
	</div>
	<div class="mega" id="mega" hidden>
		<div class="wrap">
			<div class="mega-in">
				<?php foreach ( is_array( $familias ) ? $familias : [] as $f ) : $num = (int) get_term_meta( $f->term_id, 'okalma_familia', true ); ?>
					<a class="mega-link" href="<?php echo esc_url( get_term_link( $f ) ); ?>"><?php echo okalma_icon( get_term_meta( $f->term_id, 'okalma_icono', true ) ?: 'box' ); ?><span><span class="fam"><?php echo esc_html( str_pad( $num, 2, '0', STR_PAD_LEFT ) ); ?></span><b><?php echo esc_html( $f->name ); ?></b><small><?php echo (int) $f->count; ?> artículos</small></span></a>
				<?php endforeach; ?>
			</div>
			<div class="mega-foot">
				<span>17 familias · lo que no tengamos en stock, te lo buscamos</span>
				<span><a class="btn btn-sm btn-ghost-d" href="<?php echo esc_url( class_exists( 'Okalma_Settings' ) ? Okalma_Settings::get( 'okalma_cofan_url' ) : '#' ); ?>" target="_blank" rel="noopener">Catálogo Cofan</a> <a class="btn btn-sm btn-orange" href="<?php echo esc_url( $home . '#mostrador' ); ?>">¿No lo encuentras?</a></span>
			</div>
		</div>
	</div>
	<?php if ( okalma_es_empresa() ) : $cli = Okalma_Empresas::cliente(); ?>
		<div class="b2b-ribbon"><div class="wrap">
			<b>Área Empresas</b><span><?php echo esc_html( $cli->nombre ); ?></span><span class="sep">·</span><span><?php echo esc_html( ( $cli->datos['tarifa'] ?? 'Tu tarifa' ) . ' · precios sin IVA' ); ?></span>
			<span class="rb-actions">
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'panel-empresa' ) ); ?>">Panel de empresa</a>
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'pedido-rapido' ) ); ?>">Pedido rápido</a>
				<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'facturas' ) ); ?>">Facturas</a>
				<a href="<?php echo esc_url( wc_logout_url( home_url( '/' ) ) ); ?>">Salir</a>
			</span>
		</div></div>
	<?php endif; ?>
</header>
