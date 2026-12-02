<?php
/**
 * Páginas y entradas (textos legales, cesta, pago, mi cuenta, seguimiento).
 */
defined( 'ABSPATH' ) || exit;
get_header();
?>
<main class="page-main">
	<div class="wrap">
		<?php while ( have_posts() ) : the_post(); ?>
			<article <?php post_class(); ?>>
				<h1 class="page-title"><?php the_title(); ?></h1>
				<div class="<?php echo ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) ? 'wc-content' : 'entry-content'; ?>"><?php the_content(); ?></div>
			</article>
		<?php endwhile; ?>
	</div>
</main>
<?php
get_footer();
