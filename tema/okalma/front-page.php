<?php
/**
 * Portada: Asistente Técnico, zona de empresas (seguimiento, mis pedidos, lista en foto), Mostrador Exprés,
 * familias, artículos en stock, formas de comprar, alquiler con disponibilidad real, servicios, marcas y contacto.
 */
defined( 'ABSPATH' ) || exit;
get_header();
$familias = get_terms( [ 'taxonomy' => 'product_cat', 'hide_empty' => false, 'meta_key' => 'okalma_familia', 'orderby' => 'meta_value_num', 'order' => 'ASC' ] );
$maquinas = class_exists( 'Okalma_Alquiler' ) ? array_values( Okalma_Alquiler::maquinas() ) : [];
$cofan    = class_exists( 'Okalma_Settings' ) ? Okalma_Settings::get( 'okalma_cofan_url' ) : '';
$wa       = class_exists( 'Okalma_Settings' ) ? Okalma_Settings::get( 'okalma_whatsapp' ) : '34931648603';
$brands   = [ 'Makita', 'Fischer', 'Heller', 'Sika', 'JBM', 'Metrica', 'Pegaso', 'Cofan', 'Matel', 'EDM', 'Vatton', 'Ambro-sol' ];
?>
<main>
<section class="hero" id="inicio">
	<div class="wrap hero-in">
		<div>
			<p class="eyebrow">Ferretería · Venta y alquiler de maquinaria · Rubí (Barcelona)</p>
			<h1>Lo que necesites, <span>te lo conseguimos al momento.</span></h1>
			<p class="lede">El mismo mostrador de la <b>Avda de Castellbisbal</b>, ahora también online. Cuéntanos qué tienes entre manos y te decimos qué usar, cuánto y cómo.</p>
			<form class="assist" id="assist-form" role="search" autocomplete="off">
				<div class="assist-head"><span class="assist-badge">Asistente Técnico de OKALMA</span><span class="assist-sub">Escribe el trabajo, no la referencia.</span></div>
				<label for="assist-q" class="sr">Describe qué necesitas hacer</label>
				<div class="assist-bar"><?php echo okalma_icon( 'search' ); ?><input id="assist-q" name="q" type="text" placeholder="Ej.: colgar un soporte pesado en pared de pladur"><button class="btn btn-orange" type="submit">Consultar</button></div>
				<div class="assist-chips" id="assist-chips"><span>Prueba con:</span></div>
			</form>
		</div>
		<aside class="hero-photo" aria-label="Contacto directo">
			<img src="<?php echo esc_url( okalma_asset( 'img/tienda-mostrador.jpg' ) ); ?>" alt="Mostrador de la ferretería OKALMA en Rubí" width="900" height="1350" fetchpriority="high">
			<div class="hp-card">
				<small>Mostrador · Rubí</small>
				<div class="side-phone"><a href="tel:+34931648603">93 164 86 03</a><button class="icon-btn" type="button" data-copy="93 164 86 03" aria-label="Copiar teléfono"><?php echo okalma_icon( 'copy' ); ?></button></div>
				<p class="side-status open-state" data-open-state>Horario L–V</p>
				<div class="side-actions">
					<a class="btn btn-orange btn-sm" href="tel:+34931648603"><?php echo okalma_icon( 'phone' ); ?>Llamar</a>
					<a class="btn btn-ghost-d btn-sm" href="https://wa.me/<?php echo esc_attr( $wa ); ?>?text=<?php echo rawurlencode( 'Hola OKALMA, busco una pieza: ' ); ?>" target="_blank" rel="noopener"><?php echo okalma_icon( 'wa' ); ?>WhatsApp</a>
				</div>
			</div>
		</aside>
	</div>
	<div class="ruler" aria-hidden="true"></div>
</section>

<section class="track-band" aria-label="Seguimiento de pedido">
	<div class="wrap track-in">
		<div class="track-txt"><?php echo okalma_icon( 'truck' ); ?><div><b>¿Dónde está mi pedido?</b><span>Con tu número de pedido y tu correo o teléfono.</span></div></div>
		<form class="track-form" method="get" action="<?php echo esc_url( okalma_tracking_url() ); ?>">
			<label class="sr" for="trk-n">Número de pedido</label><input id="trk-n" name="pedido" inputmode="numeric" placeholder="Nº de pedido" required>
			<label class="sr" for="trk-d">Correo o teléfono</label><input id="trk-d" name="dato" placeholder="Correo o teléfono" required>
			<button class="btn btn-orange" type="submit">Ver mi pedido</button>
		</form>
	</div>
</section>

<section class="assist-section" id="asistente" aria-live="polite">
	<div class="wrap" id="assist-out"></div>
</section>

<section class="biz sec" id="empresas">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Empresas y profesionales</p><h2>Pide sin esperar al teléfono</h2><p class="sub">Todo lo que más nos preguntáis, a un clic: por dónde va vuestro pedido, repetir lo de siempre o mandarnos la lista en una foto.</p></div></div>
		<div class="biz-grid">
			<a class="biz-card" href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>"><?php echo okalma_icon( 'file' ); ?><b>Mis pedidos</b><span>Todos vuestros pedidos, con el botón «Ver por dónde va» y la opción de volver a pedir lo mismo.</span><em>Entrar en mi cuenta →</em></a>
			<a class="biz-card" href="<?php echo esc_url( okalma_tracking_url() ); ?>"><?php echo okalma_icon( 'truck' ); ?><b>¿Dónde está mi pedido?</b><span>Recibido, en preparación, preparado, en reparto o entregado. Sin cuenta: solo el número y vuestro correo o teléfono.</span><em>Consultar un pedido →</em></a>
			<a class="biz-card" href="#lista"><?php echo okalma_icon( 'upload' ); ?><b>Envía tu lista en foto</b><span>Haz una foto a la lista de material y nos la mandas. La pasamos a pedido y os confirmamos precio y entrega.</span><em>Enviar lista →</em></a>
			<a class="biz-card" href="tel:+34931648603"><?php echo okalma_icon( 'phone' ); ?><b>Pedido por teléfono</b><span>Llámanos al 93 164 86 03: lo apuntamos al momento y os llega por correo el número de pedido para seguirlo.</span><em>93 164 86 03 →</em></a>
		</div>
		<div class="biz-lista" id="lista">
			<div><h3>Envía tu lista de material</h3><p>Una foto de la lista, del albarán anterior o del presupuesto. Si es para entregar en obra, dinos la dirección y el día.</p></div>
			<?php get_template_part( 'parts/form-lista' ); ?>
		</div>
	</div>
</section>

<section class="express sec" id="mostrador">
	<div class="wrap express-in">
		<div>
			<p class="eyebrow">Mostrador Exprés OKALMA</p>
			<h2>¿No encuentras una pieza? <span>Te la conseguimos al momento.</span></h2>
			<p class="sub">Un recambio descatalogado o una medida que no sale en ningún catálogo. Descríbelo, adjunta una foto y lo recibe directamente el equipo de la tienda.</p>
			<figure class="express-photo" style="margin-inline:0;margin-bottom:0"><img src="<?php echo esc_url( okalma_asset( 'img/mostrador-detalle.jpg' ) ); ?>" alt="Mostrador de OKALMA con producto en exposición" width="900" height="1350" loading="lazy"><figcaption>Nuestro mostrador en Rubí</figcaption></figure>
			<div class="direct">
				<a href="tel:+34931648603"><?php echo okalma_icon( 'phone' ); ?><span><small>Llamar al mostrador</small><b>93 164 86 03</b></span></a>
				<a href="https://wa.me/<?php echo esc_attr( $wa ); ?>?text=<?php echo rawurlencode( 'Hola OKALMA, busco una pieza: ' ); ?>" target="_blank" rel="noopener"><?php echo okalma_icon( 'wa' ); ?><span><small>WhatsApp de mostrador</small><b>Enviar foto</b></span></a>
			</div>
		</div>
		<?php get_template_part( 'parts/form-mostrador' ); ?>
	</div>
</section>

<section class="cats-sec sec light" id="categorias">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Catálogo OKALMA</p><h2>17 familias, un solo mostrador</h2><p class="sub">Entra por familia o pregunta al Asistente Técnico si no sabes cómo se llama lo que buscas.</p></div>
			<a class="btn btn-ghost" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Ver todo en stock<?php echo okalma_icon( 'arrow' ); ?></a></div>
		<div class="cats">
			<?php foreach ( is_array( $familias ) ? $familias : [] as $f ) : $wide = (int) get_term_meta( $f->term_id, 'okalma_familia', true ) === 10; ?>
				<a class="cat<?php echo $wide ? ' wide' : ''; ?>" href="<?php echo esc_url( get_term_link( $f ) ); ?>"><?php echo okalma_icon( get_term_meta( $f->term_id, 'okalma_icono', true ) ?: 'box' ); ?><b><?php echo esc_html( $f->name ); ?><?php echo $wide ? '<small>Incluye vestuario laboral y EPI</small>' : ''; ?></b></a>
			<?php endforeach; ?>
		</div>
	</div>
</section>

<section class="catalog sec light" id="catalogo">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Tienda online</p><h2>En stock ahora</h2><p class="sub">Precios con IVA incluido. Recógelo hoy en Rubí o te lo llevamos.</p></div>
			<a class="btn btn-ghost" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Ver todos los artículos<?php echo okalma_icon( 'arrow' ); ?></a></div>
		<?php echo do_shortcode( '[products limit="8" columns="4" orderby="popularity" visibility="visible"]' ); ?>
		<?php get_template_part( 'parts/no-lo-encuentras' ); ?>
	</div>
</section>

<section class="buy-sec sec light" id="comprar">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Comprar online</p><h2>Tres formas de comprar</h2><p class="sub">Lo que tenemos en stock lo vendemos y servimos desde Rubí. Para el catálogo ampliado, compra directamente en Cofan.</p></div></div>
		<div class="buyways">
			<div class="way"><?php echo okalma_icon( 'box' ); ?><h3>Stock OKALMA</h3><p>Artículos disponibles en nuestro almacén, con precio y stock al día.</p>
				<ul><li><?php echo okalma_icon( 'check' ); ?><span>Recogida en tienda gratis · envío gratis a la península desde 100 €</span></li><li><?php echo okalma_icon( 'check' ); ?><span>Sigue tu pedido paso a paso</span></li></ul>
				<a class="btn btn-orange" href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Ver artículos en stock</a><span class="who">Vende y sirve: OKALMA</span></div>
			<div class="way cofan"><span class="cofan-mark">COFAN</span><h3>Compra online Cofan</h3><p>Catálogo ampliado en la tienda online de Cofan. Al finalizar la compra entra con tu cuenta, con tus ofertas, o créate una.</p>
				<ul><li><?php echo okalma_icon( 'check' ); ?><span>Miles de referencias más</span></li><li><?php echo okalma_icon( 'check' ); ?><span>Cuenta propia con ofertas</span></li></ul>
				<a class="btn btn-orange" href="<?php echo esc_url( $cofan ); ?>" target="_blank" rel="noopener">Ir a la tienda Cofan<?php echo okalma_icon( 'arrow' ); ?></a><span class="who">Se abre la web de Cofan · pedido gestionado por Cofan</span></div>
			<div class="way"><?php echo okalma_icon( 'search' ); ?><h3>Te lo buscamos</h3><p>¿No aparece en ninguna de las dos? Mándanos foto o referencia y lo buscamos por ti.</p>
				<ul><li><?php echo okalma_icon( 'check' ); ?><span>Te contesta una persona del mostrador</span></li><li><?php echo okalma_icon( 'check' ); ?><span>Precio y plazo antes de pedir</span></li></ul>
				<a class="btn btn-ghost" href="#mostrador">Ir al Mostrador Exprés</a><span class="who">Gestiona: mostrador OKALMA</span></div>
		</div>
	</div>
</section>

<section class="rent sec light" id="alquiler">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Venta y alquiler de maquinaria</p><h2>Alquila la máquina, llévate la ficha</h2><p class="sub">Disponibilidad al día desde nuestro sistema. Elige fechas y te confirmamos la reserva. Te avisamos el día antes de la devolución.</p></div></div>
		<?php if ( $maquinas ) : ?>
			<div class="machines" id="machines" role="tablist" aria-label="Máquinas en alquiler">
				<?php foreach ( $maquinas as $i => $m ) : ?>
					<button class="mach<?php echo $i === 0 ? ' is-on' : ''; ?>" role="tab" aria-selected="<?php echo $i === 0 ? 'true' : 'false'; ?>" data-machine="<?php echo esc_attr( $m['ref'] ); ?>" data-name="<?php echo esc_attr( $m['nombre'] ); ?>" data-price="<?php echo esc_attr( $m['precio_dia'] ); ?>" data-deposit="<?php echo esc_attr( $m['fianza'] ); ?>" data-units="<?php echo (int) $m['unidades']; ?>">
						<span class="mach-media"><?php echo okalma_machine_media( $m ); ?></span>
						<span class="mach-txt"><b><?php echo esc_html( $m['nombre'] ); ?></b><span class="avail" data-avail>Consultando…</span><span class="from"><strong><?php echo esc_html( wp_strip_all_tags( wc_price( $m['precio_dia'] * 1.21 ) ) ); ?></strong>/día</span></span>
					</button>
				<?php endforeach; ?>
			</div>
			<?php get_template_part( 'parts/reserva' ); ?>
		<?php else : ?>
			<p class="empty">El parque de alquiler se mostrará aquí en cuanto el conector lo sincronice desde SQL Pyme. Mientras tanto, llámanos al 93 164 86 03.</p>
		<?php endif; ?>
	</div>
</section>

<section class="services-sec sec light" id="servicios">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Servicios OKALMA</p><h2>Cuatro pilares de servicio</h2><p class="sub">Las últimas novedades del mercado, con trato personalizado.</p></div></div>
		<div class="services-wrap">
			<figure class="svc-photo" style="margin:0"><img src="<?php echo esc_url( okalma_asset( 'img/furgoneta-reparto.jpg' ) ); ?>" alt="Furgoneta de reparto de OKALMA cargando pedido" width="900" height="1350" loading="lazy"><figcaption>Reparto desde nuestra nave de Rubí</figcaption></figure>
			<div class="services">
				<div class="svc"><?php echo okalma_icon( 'maq' ); ?><h3>Alquiler</h3><p>Maquinaria de obra y taller por días, con reserva de fechas y ficha técnica.</p><a href="#alquiler">Reservar máquina<?php echo okalma_icon( 'arrow' ); ?></a></div>
				<div class="svc"><?php echo okalma_icon( 'manual' ); ?><h3>Asistencia técnica</h3><p>Revisión y puesta a punto de herramienta. Gestionamos garantías y recambios.</p><a href="#contacto">Pedir revisión<?php echo okalma_icon( 'arrow' ); ?></a></div>
				<div class="svc"><?php echo okalma_icon( 'truck' ); ?><h3>Entrega</h3><p>Recogida en tienda o entrega en obra y empresa con nuestras furgonetas; envío gratis a la península desde 100 €. Sigue tu pedido en la web.</p><a href="<?php echo esc_url( okalma_tracking_url() ); ?>">¿Dónde está mi pedido?<?php echo okalma_icon( 'arrow' ); ?></a></div>
				<div class="svc"><?php echo okalma_icon( 'chat' ); ?><h3>Asesoramiento</h3><p>Profesionales de mostrador que te dicen qué material usar y cuánto.</p><a href="#inicio" data-focus-assist>Preguntar ahora<?php echo okalma_icon( 'arrow' ); ?></a></div>
			</div>
		</div>
	</div>
</section>

<section class="brands-sec light" id="marcas">
	<div class="wrap">
		<div class="sec-head"><div><p class="eyebrow">Marcas oficiales</p><h2>Trabajamos con fabricantes de referencia</h2></div><p class="sub" style="color:var(--muted);max-width:46ch">Fabricantes presentes en nuestra tienda.</p></div>
		<div class="brands"><?php foreach ( $brands as $b ) : ?><div class="brand"><span><?php echo esc_html( $b ); ?></span></div><?php endforeach; ?></div>
	</div>
</section>

<section class="visit sec" id="donde">
	<div class="wrap visit-in">
		<div class="where">
			<div><p class="eyebrow">Dónde estamos</p><h2>Ven al mostrador</h2></div>
			<figure class="map" style="margin:0"><img src="<?php echo esc_url( okalma_asset( 'img/fachada-panoramica.jpg' ) ); ?>" alt="Fachada de la nave de OKALMA en Avda de Castellbisbal, 60, Rubí" width="1333" height="1060" loading="lazy"><figcaption class="map-cap">Entrada por Avda de Castellbisbal, 60</figcaption></figure>
			<div class="where-grid">
				<div class="addr"><b>Avda de Castellbisbal, 60</b><p>08191 Rubí (Barcelona), España</p><p style="margin-top:10px"><a href="tel:+34931648603" style="color:#fff;font-weight:600;text-decoration:none">93 164 86 03</a></p>
					<div class="row"><a class="btn btn-sm btn-orange" href="https://www.google.com/maps/search/?api=1&amp;query=Avda%20de%20Castellbisbal%2060%2C%2008191%20Rub%C3%AD" target="_blank" rel="noopener"><?php echo okalma_icon( 'pin' ); ?>Cómo llegar</a></div></div>
				<div><p class="open-state" data-open-state style="margin-bottom:8px">Horario</p><table class="hours" id="hours"></table></div>
			</div>
		</div>
		<div class="contact-card" id="contacto">
			<p class="eyebrow">Contacto</p><h2>Escríbenos</h2>
			<p class="note" style="margin-top:6px">Presupuestos, cuentas de empresa, asistencia técnica o cualquier duda. Te responde el equipo de la tienda.</p>
			<?php get_template_part( 'parts/form-contacto' ); ?>
		</div>
	</div>
</section>
</main>
<?php
get_footer();
