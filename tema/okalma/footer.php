<?php
/**
 * Pie: datos de la tienda, redes, enlaces legales, aviso de cookies y botón de ir arriba.
 */
defined( 'ABSPATH' ) || exit;
$legal = [
	'envio'                  => 'Envío',
	'terminos'               => 'Términos y condiciones de uso',
	'sobre-nosotros'         => 'Sobre nosotros',
	'pago-seguro'            => 'Pago seguro',
	'politica-de-privacidad' => 'Política de privacidad',
	'cookies'                => 'Cookies',
];
?>
<?php if ( ! is_user_logged_in() ) : ?>
<dialog class="acceso-dlg" id="acceso-empresa" aria-labelledby="acceso-tit">
	<button class="dlg-x" type="button" data-cerrar aria-label="Cerrar">×</button>
	<p class="eyebrow">Empresas y profesionales</p>
	<h2 id="acceso-tit">Entra en tu área de empresa</h2>
	<p class="dlg-sub">Tus precios de tarifa, pedidos, albaranes, facturas y máquinas alquiladas.</p>
	<?php get_template_part( 'parts/form-acceso' ); ?>
	<div class="dlg-alt">
		<span>¿Aún no tienes cuenta de empresa?</span>
		<a class="btn btn-ghost btn-sm" href="<?php echo esc_url( home_url( '/empresas/#alta' ) ); ?>">Solicitar alta</a>
		<a class="link-sec" href="<?php echo esc_url( home_url( '/empresas/?ver=1' ) ); ?>">Ver qué incluye</a>
	</div>
</dialog>
<?php endif; ?>
<footer class="foot">
	<div class="wrap foot-grid">
		<div>
			<div class="foot-logo"><img class="emb" src="<?php echo esc_url( okalma_asset( 'img/logo-emblema.png' ) ); ?>" alt="" width="64" height="64"><img class="wm" src="<?php echo esc_url( okalma_asset( 'img/logo-texto-blanco.png' ) ); ?>" alt="OKALMA" width="146" height="30"></div>
			<p class="foot-desc">Ferretería - Venta y alquiler de maquinaria. Nos renovamos constantemente, para poder llevar a nuestro cliente, las últimas novedades en el mercado, ofreciendo un trato personalizado.</p>
			<div class="social">
				<a href="https://facebook.com/okalma.es" target="_blank" rel="noopener" aria-label="Facebook de OKALMA"><svg class="fill-ico" viewBox="0 0 24 24"><path d="M14 8h3V4h-3c-2.8 0-4.5 1.8-4.5 4.6V11H7v4h2.5v9h4v-9h3l.7-4h-3.7V8.9c0-.6.3-.9.9-.9z"/></svg></a>
				<a href="https://twitter.com/Okalma7" target="_blank" rel="noopener" aria-label="Twitter de OKALMA"><svg class="fill-ico" viewBox="0 0 24 24"><path d="M3.5 3.5h5l4.1 5.7 4.9-5.7h2.6l-6.3 7.3 7.2 9.7h-5l-4.4-6-5.2 6H3.8l6.6-7.6z"/></svg></a>
				<a href="https://pinterest.com/okalmainfo" target="_blank" rel="noopener" aria-label="Pinterest de OKALMA"><svg class="fill-ico" viewBox="0 0 24 24"><path d="M12 2a10 10 0 0 0-3.6 19.3c-.1-.8-.2-2 0-2.9l1.3-5.4s-.3-.7-.3-1.6c0-1.5.9-2.6 2-2.6.9 0 1.4.7 1.4 1.5 0 .9-.6 2.3-.9 3.6-.3 1.1.5 2 1.6 2 1.9 0 3.4-2 3.4-4.9 0-2.6-1.8-4.4-4.5-4.4-3 0-4.8 2.3-4.8 4.6 0 .9.4 1.9.8 2.4l.1.4-.3 1.2c0 .2-.2.3-.4.2-1.4-.6-2.2-2.6-2.2-4.2 0-3.4 2.5-6.6 7.2-6.6 3.8 0 6.7 2.7 6.7 6.3 0 3.8-2.4 6.8-5.7 6.8-1.1 0-2.2-.6-2.5-1.3l-.7 2.6c-.2 1-.9 2.2-1.4 2.9A10 10 0 1 0 12 2z"/></svg></a>
				<a href="https://instagram.com/okalma/" target="_blank" rel="noopener" aria-label="Instagram de OKALMA"><svg class="ico" viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/></svg></a>
			</div>
		</div>
		<div>
			<h4>Tienda</h4>
			<ul>
				<li><a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Artículos en stock</a></li>
				<li><a href="<?php echo esc_url( okalma_tracking_url() ); ?>">¿Dónde está mi pedido?</a></li>
				<li><a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>">Mis pedidos</a></li>
				<li><a href="<?php echo esc_url( okalma_url_empresas() ); ?>">Empresas y profesionales</a></li>
				<li><a href="<?php echo esc_url( home_url( '/#alquiler' ) ); ?>">Alquiler de maquinaria</a></li>
				<li><a href="<?php echo esc_url( home_url( '/#mostrador' ) ); ?>">Mostrador Exprés</a></li>
				<li><a href="<?php echo esc_url( home_url( '/#comprar' ) ); ?>">Compra online Cofan</a></li>
			</ul>
		</div>
		<div>
			<h4>Información</h4>
			<ul>
				<?php foreach ( $legal as $slug => $label ) : $page = get_page_by_path( $slug ); ?>
					<li><a href="<?php echo esc_url( $page ? get_permalink( $page ) : home_url( '/' . $slug . '/' ) ); ?>"><?php echo esc_html( $label ); ?></a></li>
				<?php endforeach; ?>
			</ul>
		</div>
		<div>
			<h4>Contacto</h4>
			<ul>
				<li>Avda de Castellbisbal, 60<br>08191 Rubí, España</li>
				<li><a href="tel:+34931648603" style="color:#fff;font-weight:600">Tel. 93 164 86 03</a></li>
				<li><a href="<?php echo esc_url( okalma_wa_url( 'Hola OKALMA, ' ) ); ?>" target="_blank" rel="noopener" style="color:#fff;font-weight:600">WhatsApp <?php echo esc_html( okalma_wa_bonito() ); ?></a></li>
				<li><a href="mailto:<?php echo esc_attr( okalma_email_tienda() ); ?>"><?php echo esc_html( okalma_email_tienda() ); ?></a></li>
				<li>Lunes a Viernes<br>08:00 - 13:00 y 15:00 - 19:00</li>
				<li class="open-state" data-open-state></li>
			</ul>
		</div>
	</div>
	<div class="wrap foot-bottom">
		<span>© <?php echo esc_html( wp_date( 'Y' ) ); ?> OKALMA · okalma.es</span>
		<nav aria-label="Legal"><button class="fl" type="button" data-cookie-config>Configurar cookies</button></nav>
	</div>
</footer>

<div class="cookies" id="cookies" hidden role="region" aria-label="Aviso de cookies">
	<div class="wrap">
		<p><b>Usamos cookies.</b> Las necesarias hacen funcionar la cesta y tu sesión. Con tu permiso usaremos también cookies de análisis y de marketing.</p>
		<div class="row">
			<button class="btn btn-sm btn-ghost-d" data-cookie="reject">Solo necesarias</button>
			<button class="btn btn-sm btn-orange" data-cookie="accept">Aceptar todas</button>
		</div>
	</div>
</div>
<a class="wa-float" href="<?php echo esc_url( okalma_wa_url( 'Hola OKALMA, ' ) ); ?>" target="_blank" rel="noopener" aria-label="Escríbenos por WhatsApp"><?php echo okalma_icon( 'wa' ); ?><span>WhatsApp</span></a>
<button class="totop" id="totop" type="button" aria-label="Ir arriba"><?php echo okalma_icon( 'up' ); ?></button>
<div class="toast" id="toast" role="status" hidden></div>
<?php wp_footer(); ?>
</body>
</html>
