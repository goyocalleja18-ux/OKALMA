<?php
/** Franja bajo los listados: Cofan o Mostrador Exprés. */
defined( 'ABSPATH' ) || exit;
$cofan = class_exists( 'Okalma_Settings' ) ? Okalma_Settings::get( 'okalma_cofan_url' ) : '';
?>
<div class="notfound">
	<div><b>¿No encuentras lo que buscas?</b><p>Aquí ves lo que tenemos en stock. Para el resto, dos caminos.</p></div>
	<div class="row">
		<a class="btn btn-ghost" href="<?php echo esc_url( $cofan ); ?>" target="_blank" rel="noopener">Catálogo ampliado Cofan</a>
		<a class="btn btn-orange" href="<?php echo esc_url( home_url( '/#mostrador' ) ); ?>" data-express="<?php echo esc_attr( get_search_query() ); ?>">Te lo buscamos</a>
	</div>
</div>
