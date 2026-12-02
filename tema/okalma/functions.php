<?php
/**
 * Plantilla OKALMA: carga de estilos y scripts, ajustes de WooCommerce y utilidades de las vistas.
 */

defined( 'ABSPATH' ) || exit;

define( 'OKALMA_THEME_VERSION', '0.3.0' );

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'html5', [ 'search-form', 'gallery', 'caption', 'style', 'script' ] );
	add_theme_support( 'woocommerce', [ 'thumbnail_image_width' => 600, 'single_image_width' => 900 ] );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	register_nav_menus( [ 'principal' => 'Menú principal', 'legal' => 'Pie: información' ] );
} );

/** Imagen o archivo de la plantilla. */
function okalma_asset( $path ) {
	return get_theme_file_uri( 'assets/' . $path );
}

/** Página «¿Dónde está mi pedido?» (la crea el plugin OKALMA Core). */
function okalma_tracking_url() {
	return class_exists( 'Okalma_Seguimiento' ) ? Okalma_Seguimiento::page_url() : home_url( '/seguimiento/' );
}

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'okalma-fonts', 'https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@500;600;700;800&family=Barlow:wght@400;500;600;700&family=IBM+Plex+Mono:wght@400;500&display=swap', [], null );
	wp_enqueue_style( 'okalma', okalma_asset( 'okalma.css' ), [], OKALMA_THEME_VERSION );
	wp_enqueue_style( 'okalma-woocommerce', okalma_asset( 'woocommerce.css' ), [ 'okalma' ], OKALMA_THEME_VERSION );
	$deps = ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) ? [ 'wp-data' ] : []; // la cesta de bloques expone su estado en wp.data
	wp_enqueue_script( 'okalma', okalma_asset( 'okalma.js' ), $deps, OKALMA_THEME_VERSION, [ 'in_footer' => true, 'strategy' => 'defer' ] );
	wp_localize_script( 'okalma', 'OKALMA', okalma_js_config() );
} );

/** La rejilla y los botones los pone la plantilla: fuera las columnas flotantes de WooCommerce. */
add_filter( 'woocommerce_enqueue_styles', function ( $styles ) {
	unset( $styles['woocommerce-layout'], $styles['woocommerce-smallscreen'] );
	return $styles;
} );

/** Datos que necesita el JavaScript de la web. */
function okalma_js_config() {
	$get = fn( $k, $d = '' ) => class_exists( 'Okalma_Settings' ) ? Okalma_Settings::get( $k ) : $d;
	return [
		'rest'       => esc_url_raw( rest_url() ),
		'storeNonce' => wp_create_nonce( 'wc_store_api' ),
		'cartUrl'    => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
		'shopUrl'    => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '',
		'cofanUrl'   => $get( 'okalma_cofan_url' ),
		'whatsapp'   => okalma_wa_numero(),
		'festivos'   => class_exists( 'Okalma_Settings' ) ? Okalma_Settings::festivos() : [],
		'iva'        => 0.21,
		'envioGratis' => class_exists( 'Okalma_Envios' ) ? Okalma_Envios::gratis_desde() : 100,
		'portes'     => class_exists( 'Okalma_Envios' ) ? Okalma_Envios::portes() : 8,
		'assets'     => okalma_asset( '' ),
		'home'       => home_url( '/' ),
	];
}

/** Número de WhatsApp de la tienda (con prefijo 34, sin espacios). */
function okalma_wa_numero() {
	$n = class_exists( 'Okalma_Settings' ) ? preg_replace( '/\D/', '', (string) Okalma_Settings::get( 'okalma_whatsapp' ) ) : '';
	$n = $n ?: '34695681627';
	return strlen( $n ) === 9 ? '34' . $n : $n;
}

/** Enlace que abre WhatsApp (app en el móvil, WhatsApp Web en el ordenador) con el mensaje ya escrito. */
function okalma_wa_url( $texto = '' ) {
	return 'https://wa.me/' . okalma_wa_numero() . ( $texto !== '' ? '?text=' . rawurlencode( $texto ) : '' );
}

/** El número para leerlo: 695 68 16 27. */
function okalma_wa_bonito() {
	$n = substr( okalma_wa_numero(), -9 );
	return substr( $n, 0, 3 ) . ' ' . substr( $n, 3, 2 ) . ' ' . substr( $n, 5, 2 ) . ' ' . substr( $n, 7, 2 );
}

/** Correo de la tienda para los clientes. */
function okalma_email_tienda() {
	return class_exists( 'Okalma_Settings' ) ? Okalma_Settings::get( 'okalma_email_mostrador' ) : 'okalmainfo@gmail.com';
}

/** ¿Cuenta de empresa con sesión iniciada? (precios de tarifa sin IVA, área de empresa). */
function okalma_es_empresa() {
	return class_exists( 'Okalma_Empresas' ) && Okalma_Empresas::es_empresa();
}

/** ¿Estamos en la parte de empresas? (página /empresas/, área de empresa o cuenta de empresa). */
function okalma_modo_empresa() {
	return okalma_es_empresa() || is_page( 'empresas' );
}

/** Dirección de la parte de empresas: el panel si ya ha entrado, si no la página /empresas/. */
function okalma_url_empresas() {
	return okalma_es_empresa() ? wc_get_account_endpoint_url( 'panel-empresa' ) : home_url( '/empresas/' );
}

add_filter( 'body_class', function ( $c ) {
	if ( okalma_modo_empresa() ) {
		$c[] = 'b2b';
	}
	return $c;
} );

/** Iconos de trazo técnico (24×24) usados en categorías, botones y servicios. */
function okalma_icon( $name, $class = '' ) {
	static $icons = null;
	if ( $icons === null ) {
		$icons = require __DIR__ . '/inc/icons.php';
	}
	return '<svg class="ico ' . esc_attr( $class ) . '" viewBox="0 0 24 24" aria-hidden="true">' . ( $icons[ $name ] ?? '' ) . '</svg>';
}

/** Foto o dibujo de una máquina de alquiler según su nombre. */
function okalma_machine_media( array $m ) {
	$n = strtolower( remove_accents( $m['nombre'] ) );
	if ( str_contains( $n, 'demoledor' ) ) {
		return '<img src="' . esc_url( okalma_asset( 'img/alquiler-demoledor.jpg' ) ) . '" alt="" loading="lazy">';
	}
	$glyphs = [
		'generador'       => '<path d="M7 22h50v26H7zM7 22l6-9h38l6 9M14 29h20v13H14zM40 30h10M40 36h10M40 42h6"/><circle cx="14" cy="53" r="4"/><circle cx="50" cy="53" r="4"/>',
		'hidrolimpiadora' => '<path d="M10 16h30v28H10zM16 16V9h18v7M16 24h18M16 30h12"/><circle cx="16" cy="51" r="5"/><circle cx="34" cy="51" r="5"/><path d="M40 26h6l12-14M58 12l3 2"/>',
		'cortadora'       => '<path d="M8 26h32v12H8zM40 30l14-16M54 14l5 3M14 26v-6h18v6"/><circle cx="22" cy="46" r="12"/><circle cx="22" cy="46" r="2"/>',
		'hormigonera'     => '<path d="M18 12l26 6-4 24-24-4z"/><path d="M44 18l6-2M21 26l20 4M24 40l-8 18M38 42l6 16M12 58h40"/><circle cx="16" cy="58" r="3"/>',
		'rozadora'        => '<path d="M8 22h30v14H8zM38 26h18v6H38zM14 22v-6h18v6"/><circle cx="23" cy="44" r="10"/><circle cx="23" cy="44" r="2"/><path d="M8 50h6"/>',
	];
	$glyph = '<path d="M25 5h14v9H25zM22 14h20v24H22zM28 38h8v7h-8zM32 45v15"/>';
	foreach ( $glyphs as $k => $g ) {
		if ( str_contains( $n, $k ) ) {
			$glyph = $g;
		}
	}
	return '<svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $glyph . '</svg>';
}

/** Número de artículos en la cesta, que WooCommerce refresca solo al añadir. */
add_filter( 'woocommerce_add_to_cart_fragments', function ( $fragments ) {
	$fragments['b.cart-count'] = '<b class="cart-count" id="cart-count">' . (int) WC()->cart->get_cart_contents_count() . '</b>';
	return $fragments;
} );

/* ---------- WooCommerce ---------- */

add_filter( 'loop_shop_per_page', fn() => 24 );
add_filter( 'woocommerce_product_add_to_cart_text', fn( $text, $product ) => $product->is_purchasable() && $product->is_in_stock() ? 'Añadir a la cesta' : $text, 10, 2 );
add_filter( 'woocommerce_product_single_add_to_cart_text', fn() => 'Añadir a la cesta' );
add_filter( 'loop_shop_columns', fn() => 4 );
add_filter( 'woocommerce_show_page_title', '__return_false' );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
add_action( 'woocommerce_before_main_content', fn() => print( '<main class="shop-main"><div class="wrap">' ), 10 );
add_action( 'woocommerce_after_main_content', fn() => print( '</div></main>' ), 10 );

/** Cabecera de la tienda y de cada familia, con el aviso de stock sincronizado. */
add_action( 'woocommerce_before_shop_loop', 'okalma_shop_head', 5 );
add_action( 'woocommerce_no_products_found', 'okalma_shop_head', 5 ); // también con la tienda vacía o sin resultados

/** Tienda sin artículos (antes de conectar SQL Pyme) o búsqueda sin resultados: qué hacer en lugar de un mensaje genérico. */
remove_action( 'woocommerce_no_products_found', 'wc_no_products_found' );
add_action( 'woocommerce_no_products_found', function () {
	$hay = (int) ( wp_count_posts( 'product' )->publish ?? 0 );
	$tel = '<a href="tel:+34931648603">93 164 86 03</a>';
	if ( ! $hay ) {
		echo '<div class="shop-empty"><h2>El catálogo online se está cargando</h2><p>Muy pronto verás aquí todo lo que tenemos en stock, con precio y disponibilidad al día. Mientras tanto, pídenos lo que necesites por teléfono al ' . $tel . ', en el Mostrador Exprés o en la tienda de Avda de Castellbisbal, 60.</p></div>';
	} else {
		echo '<div class="shop-empty"><h2>No lo tenemos en stock ahora mismo</h2><p>Puede que esté en el catálogo de Cofan o que te lo consigamos nosotros: pregúntanos en el Mostrador Exprés o llámanos al ' . $tel . '.</p></div>';
	}
}, 10 );
function okalma_shop_head() {
	$term  = is_product_category() ? get_queried_object() : null;
	$title = $term ? $term->name : ( is_search() ? 'Resultados para «' . get_search_query() . '»' : 'Artículos en stock' );
	$last  = (int) get_option( 'okalma_last_sync_articulos' );
	echo '<div class="sec-head shop-head"><div><p class="eyebrow">' . ( $term ? 'Familia' : 'Tienda online' ) . '</p><h1 class="shop-title">' . esc_html( $title ) . '</h1>';
	$envio = class_exists( 'Okalma_Envios' ) ? ' ' . Okalma_Envios::texto() . '.' : '';
	echo '<p class="sub">Precios con IVA incluido. Lo que ves está en nuestro almacén de Rubí.' . esc_html( $envio ) . '</p></div>';
	if ( class_exists( 'Okalma_Demo' ) && Okalma_Demo::activo() ) {
		echo '<span class="sync demo">Datos de ejemplo · aún sin conectar con SQL Pyme</span></div>';
		return;
	}
	echo '<span class="sync' . ( $last ? ' on' : '' ) . '">' . ( $last ? 'Stock actualizado hace ' . esc_html( human_time_diff( $last ) ) : 'Stock pendiente de sincronizar' ) . '</span></div>';
}

/** Bajo el listado: si no lo encuentras, Cofan o te lo buscamos. */
add_action( 'woocommerce_after_shop_loop', 'okalma_not_found_strip', 20 );
add_action( 'woocommerce_no_products_found', 'okalma_not_found_strip', 20 );
function okalma_not_found_strip() {
	get_template_part( 'parts/no-lo-encuentras' );
}

/** Ficha de producto: unidad de venta y embalaje de SQL Pyme bajo el precio. */
add_action( 'woocommerce_single_product_summary', function () {
	global $product;
	$unidad = $product->get_meta( '_okalma_unidad' ) ?: 'ud';
	$caja   = (int) $product->get_meta( '_okalma_caja' );
	echo '<p class="pd-unit">Precio por ' . esc_html( $unidad ) . ( okalma_es_empresa() ? ', sin IVA (tu tarifa)' : ', IVA incluido' ) . ( $caja > 1 ? ' · caja de ' . $caja : '' ) . '.</p>';
}, 11 );

/** Ficha de producto: preguntar por este artículo por WhatsApp, con su nombre y referencia ya escritos. */
add_action( 'woocommerce_single_product_summary', function () {
	global $product;
	$txt = 'Hola OKALMA, tengo una pregunta sobre este artículo: ' . $product->get_name() . ( $product->get_sku() ? ' (ref. ' . $product->get_sku() . ')' : '' ) . ' ' . get_permalink( $product->get_id() );
	echo '<p class="pd-wa"><a class="btn btn-wa" href="' . esc_url( okalma_wa_url( $txt ) ) . '" target="_blank" rel="noopener">' . okalma_icon( 'wa' ) . 'Preguntar por WhatsApp</a><span>Te contestamos en horario de tienda.</span></p>';
}, 36 );

/** Sin stock: en lugar de «Añadir», ofrecer la búsqueda por el Mostrador Exprés. */
add_action( 'woocommerce_single_product_summary', function () {
	global $product;
	if ( ! $product->is_in_stock() ) {
		echo '<div class="pd-out"><p>Ahora mismo no lo tenemos en stock.</p><a class="btn btn-orange" href="' . esc_url( home_url( '/#mostrador' ) ) . '" data-express="' . esc_attr( $product->get_name() . ' · ' . $product->get_sku() ) . '">Te lo buscamos</a></div>';
	}
}, 31 );

/** Tras comprar: el número de pedido bien visible y el enlace de seguimiento. */
add_action( 'woocommerce_before_thankyou', function ( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( $order && class_exists( 'Okalma_Seguimiento' ) ) {
		echo '<div class="thanks-box"><p class="eyebrow">Pedido recibido</p><h2>Tu número de pedido es el ' . esc_html( $order->get_order_number() ) . '</h2><p>Te lo hemos enviado también por correo. Con él puedes ver en cualquier momento por dónde va.</p><a class="btn btn-orange" href="' . esc_url( Okalma_Seguimiento::url( $order ) ) . '">Ver por dónde va mi pedido</a></div>';
	}
} );
