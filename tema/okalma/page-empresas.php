<?php
/**
 * Página «Empresas y profesionales» (/empresas/): qué incluye la cuenta de empresa, acceso, formas de pedir y alta.
 * Una empresa con sesión iniciada va directa a su panel (Okalma_Area_Empresa::redirigir_empresas).
 */
defined( 'ABSPATH' ) || exit;
get_header();
$ventajas = [
	[ 'file', 'Precios de tu tarifa', 'Toda la tienda con tus precios netos, sin IVA, como en tus albaranes.' ],
	[ 'box', 'Pedido rápido', 'Escribe referencias y cantidades, o pega las líneas de tu hoja de pedido.' ],
	[ 'truck', 'Cada pedido, paso a paso', 'Recibido, en preparación, preparado, en reparto y entregado. Sin llamar.' ],
	[ 'file', 'Albaranes y facturas', 'Con su obra, vencimiento y estado. Descárgalos en PDF cuando quieras.' ],
	[ 'maq', 'Máquinas alquiladas', 'Qué tienes en obra y cuándo vuelve. Te avisamos el día antes.' ],
	[ 'check', 'Pago a cuenta', 'Con tu forma de pago habitual y tu riesgo disponible a la vista.' ],
];
?>
<main class="b2b-page">
	<section class="b2b-hero sec">
		<div class="wrap b2b-hero-in">
			<div>
				<p class="eyebrow">Empresas y profesionales</p>
				<h1>Tu cuenta de empresa en OKALMA</h1>
				<p class="sub">Para constructoras, instaladores, talleres, industria y profesionales que compran a menudo. Todo lo que hoy nos preguntáis por teléfono, a la vista en tu área.</p>
				<ul class="b2b-ventajas">
					<?php foreach ( $ventajas as [ $ico, $t, $s ] ) : ?>
						<li><?php echo okalma_icon( $ico ); ?><span><b><?php echo esc_html( $t ); ?></b><?php echo esc_html( $s ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			</div>
			<div class="b2b-login" id="acceso">
				<h2>Entra en tu área</h2>
				<?php if ( okalma_es_empresa() ) : ?>
					<p>Ya estás dentro con la cuenta de <b><?php echo esc_html( Okalma_Empresas::cliente()->nombre ); ?></b>.</p>
					<a class="btn btn-blue btn-block" href="<?php echo esc_url( wc_get_account_endpoint_url( 'panel-empresa' ) ); ?>">Ir a mi panel de empresa</a>
				<?php elseif ( is_user_logged_in() ) : ?>
					<p>Has entrado con una cuenta de particular. Si tu empresa ya es cliente de OKALMA, <a href="#alta">pide que la pasemos a cuenta de empresa</a>.</p>
					<a class="btn btn-ghost btn-block" href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>">Ir a Mi cuenta</a>
				<?php else : ?>
					<?php get_template_part( 'parts/form-acceso', null, [ 'id' => 'p' ] ); ?>
					<p class="b2b-login-alt">¿Aún no tienes cuenta de empresa? <a href="#alta">Solicítala aquí</a>. Si ya eres cliente, enlazamos tus documentos y tu tarifa.</p>
				<?php endif; ?>
			</div>
		</div>
	</section>

	<section class="biz sec" id="pedir">
		<div class="wrap">
			<div class="sec-head"><div><p class="eyebrow">Sin cuenta también</p><h2>Pide sin esperar al teléfono</h2><p class="sub">Elige cómo te va mejor. Con cada pedido te llega por correo su número y el enlace para ver por dónde va.</p></div></div>
			<div class="biz-grid">
				<a class="biz-card" href="<?php echo esc_url( okalma_url_empresas() ); ?>" data-acceso><?php echo okalma_icon( 'box' ); ?><b>Pedido rápido</b><span>Con tu cuenta: referencias y cantidades, o pega tu hoja de pedido.</span><em>Entrar</em></a>
				<a class="biz-card" href="#lista"><?php echo okalma_icon( 'upload' ); ?><b>Envía tu lista en foto</b><span>Haz una foto a la lista de material y la pasamos a pedido.</span><em>Enviar lista</em></a>
				<a class="biz-card" href="tel:+34931648603"><?php echo okalma_icon( 'phone' ); ?><b>Por teléfono</b><span>93 164 86 03: lo apuntamos al momento y te llega el número de pedido.</span><em>Llamar</em></a>
				<a class="biz-card" href="<?php echo esc_url( okalma_tracking_url() ); ?>"><?php echo okalma_icon( 'truck' ); ?><b>¿Dónde está mi pedido?</b><span>Con el número de pedido y tu correo o teléfono, sin cuenta.</span><em>Consultar</em></a>
			</div>
			<div class="biz-lista" id="lista">
				<div><h3>Envía tu lista de material</h3><p>Una foto de la lista, del albarán anterior o del presupuesto. Si es para entregar en obra, dinos la dirección y el día.</p></div>
				<?php get_template_part( 'parts/form-lista' ); ?>
			</div>
		</div>
	</section>

	<section class="b2b-alta sec light" id="alta">
		<div class="wrap b2b-alta-in">
			<div>
				<p class="eyebrow">Alta de empresa</p>
				<h2>Solicita tu cuenta de empresa</h2>
				<p class="sub">Revisamos tus datos y en menos de un día laborable te llega un correo para crear tu contraseña.</p>
				<ul class="b2b-pasos"><li><b>1</b>Nos envías los datos de la empresa.</li><li><b>2</b>Si ya eres cliente, enlazamos tu tarifa, albaranes, facturas y alquileres.</li><li><b>3</b>Te llega el correo para entrar y ya puedes pedir.</li></ul>
			</div>
			<form class="express-form" novalidate data-tipo="alta">
				<div class="js-fields" style="display:grid;gap:14px">
					<div class="form-grid">
						<div class="field"><label for="al-emp">Razón social</label><input class="inp" id="al-emp" name="empresa" required autocomplete="organization"></div>
						<div class="field"><label for="al-nif">NIF / CIF</label><input class="inp" id="al-nif" name="nif" required></div>
						<div class="field"><label for="al-nom">Persona de contacto</label><input class="inp" id="al-nom" name="nombre" required autocomplete="name"></div>
						<div class="field"><label for="al-tel">Teléfono</label><input class="inp" id="al-tel" name="telefono" inputmode="tel" autocomplete="tel"></div>
						<div class="field"><label for="al-mail">Correo para la cuenta</label><input class="inp" id="al-mail" name="email" type="email" required autocomplete="email"></div>
						<div class="field"><label for="al-cod">Nº de cliente OKALMA <span class="note">(si ya lo eres)</span></label><input class="inp" id="al-cod" name="codigo" placeholder="Sale en tus facturas"></div>
						<div class="field full"><label for="al-msg">Comentarios <span class="note">(opcional)</span></label><textarea class="inp" id="al-msg" name="busca" rows="2" placeholder="Ej.: somos instaladores, compramos material eléctrico cada semana"></textarea></div>
					</div>
					<input type="text" name="web" tabindex="-1" autocomplete="off" class="sr" aria-hidden="true">
					<label class="check"><input type="checkbox" name="acepto" required><span>Acepto la <a href="<?php echo esc_url( get_privacy_policy_url() ?: home_url( '/politica-de-privacidad/' ) ); ?>">política de privacidad</a>.</span></label>
					<p class="form-msg" role="alert"></p>
					<button class="btn btn-blue btn-block" type="submit">Solicitar cuenta de empresa</button>
				</div>
				<div class="js-done" hidden></div>
			</form>
		</div>
	</section>
</main>
<?php
get_footer();
