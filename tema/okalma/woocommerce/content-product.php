<?php
/**
 * Tarjeta de producto en los listados: imagen, familia, nombre, precio y una sola acción.
 * Sustituye a woocommerce/templates/content-product.php.
 */
defined( 'ABSPATH' ) || exit;

global $product;
if ( empty( $product ) || ! $product->is_visible() ) {
	return;
}
$cats   = get_the_terms( $product->get_id(), 'product_cat' );
$cat    = $cats && ! is_wp_error( $cats ) ? $cats[0] : null;
$icon   = $cat ? ( get_term_meta( $cat->term_id, 'okalma_icono', true ) ?: 'box' ) : 'box';
$unidad = $product->get_meta( '_okalma_unidad' ) ?: 'ud';
$link   = $product->get_permalink();
?>
<li <?php wc_product_class( 'pcard', $product ); ?>>
	<a class="pimg" href="<?php echo esc_url( $link ); ?>" aria-label="<?php echo esc_attr( $product->get_name() ); ?>">
		<?php echo $product->get_image_id() ? $product->get_image( 'woocommerce_thumbnail', [ 'loading' => 'lazy' ] ) : okalma_icon( $icon ); ?>
	</a>
	<div class="pbody">
		<?php if ( $cat ) : ?><span class="pcat"><?php echo esc_html( $cat->name ); ?></span><?php endif; ?>
		<h2 class="pname"><a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h2>
		<div class="price"><b><?php echo wc_price( wc_get_price_to_display( $product ) ); ?></b><small>/<?php echo esc_html( $unidad ); ?> · <?php echo okalma_es_empresa() ? 'sin IVA, tu tarifa' : 'IVA incl.'; ?></small></div>
		<?php if ( $product->is_in_stock() ) : ?>
			<?php woocommerce_template_loop_add_to_cart( [ 'class' => 'btn btn-orange btn-block js-add button product_type_simple add_to_cart_button ajax_add_to_cart' ] ); ?>
		<?php else : ?>
			<a class="btn btn-ghost btn-block" href="<?php echo esc_url( home_url( '/#mostrador' ) ); ?>" data-express="<?php echo esc_attr( $product->get_name() . ' · ' . $product->get_sku() ); ?>">Sin stock · te lo buscamos</a>
		<?php endif; ?>
	</div>
</li>
