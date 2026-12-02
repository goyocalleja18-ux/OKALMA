<?php
/**
 * Los artículos se dan de alta y se cambian en SQL Pyme, no en la web. El conector los trae cada 10 minutos.
 *
 * En la web solo se añade lo que SQL Pyme no tiene: fotos y una descripción más larga para el cliente.
 * Por eso, para el personal:
 * - Desaparece «Añadir nuevo producto» (un artículo creado aquí no existiría en SQL Pyme).
 * - En la ficha de un artículo de SQL Pyme, referencia, precio y stock se ven pero no se pueden cambiar,
 *   con un aviso que lo explica (el conector los volvería a poner como en SQL Pyme).
 */

defined( 'ABSPATH' ) || exit;

class Okalma_Productos {

	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'menu' ], 9999 );
		add_action( 'load-post-new.php', [ __CLASS__, 'no_crear' ] );
		add_action( 'admin_notices', [ __CLASS__, 'aviso' ] );
		add_action( 'admin_footer-post.php', [ __CLASS__, 'solo_lectura' ] );
		add_action( 'admin_head-edit.php', [ __CLASS__, 'ocultar_boton_nuevo' ] );
	}

	private static function es_personal() {
		return current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_options' );
	}

	private static function pantalla_productos() {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $s && $s->post_type === 'product';
	}

	public static function menu() {
		if ( self::es_personal() ) {
			remove_submenu_page( 'edit.php?post_type=product', 'post-new.php?post_type=product' );
			remove_submenu_page( 'edit.php?post_type=product', 'product_importer' );
		}
	}

	public static function no_crear() {
		if ( self::es_personal() && ( $_GET['post_type'] ?? '' ) === 'product' ) {
			wp_die( 'Los artículos nuevos se dan de alta en SQL Pyme. En unos minutos aparecerán solos en la web; después podrás añadirles fotos aquí.', 'Artículos', [ 'back_link' => true ] );
		}
	}

	public static function ocultar_boton_nuevo() {
		if ( self::es_personal() && self::pantalla_productos() ) {
			echo '<style>.post-type-product .page-title-action[href*="post-new.php"],.post-type-product .page-title-action[href*="product_importer"]{display:none}</style>';
		}
	}

	public static function aviso() {
		if ( ! self::pantalla_productos() ) {
			return;
		}
		$s = get_current_screen();
		if ( $s->base === 'edit' ) {
			echo '<div class="notice notice-info"><p><b>Los artículos vienen de SQL Pyme.</b> Altas, precios, stock y bajas se hacen allí, como siempre: la web se actualiza sola cada 10 minutos. Aquí solo hace falta añadir <b>fotos</b> y, si queréis, una descripción más completa para el cliente.</p></div>';
		} elseif ( $s->base === 'post' ) {
			global $post;
			if ( $post && get_post_meta( $post->ID, '_okalma_sync', true ) ) {
				echo '<div class="notice notice-info"><p><b>Artículo de SQL Pyme.</b> La referencia, el precio y el stock se cambian en SQL Pyme. Aquí puedes poner la foto (recuadro «Imagen del producto») y mejorar la descripción.</p></div>';
			}
		}
	}

	/** Bloquea los campos que manda SQL Pyme en la ficha del artículo. */
	public static function solo_lectura() {
		global $post;
		if ( ! $post || $post->post_type !== 'product' || ! get_post_meta( $post->ID, '_okalma_sync', true ) ) {
			return;
		}
		?>
		<script>
		document.querySelectorAll('#_sku, #_regular_price, #_sale_price, #_stock, #_manage_stock, #_stock_status').forEach(function (el) {
			if (el.tagName === 'SELECT' || el.type === 'checkbox') { el.style.pointerEvents = 'none'; el.tabIndex = -1; el.setAttribute('aria-readonly', 'true'); }
			else { el.readOnly = true; }
			el.style.background = '#f0f0f1';
			el.title = 'Viene de SQL Pyme: cámbialo allí';
		});
		</script>
		<?php
	}
}
