<?php
/** Lista de pedido en foto: llega al panel del mostrador como «Lista de pedido» para pasarla a pedido. */
defined( 'ABSPATH' ) || exit;
?>
<form class="express-form list-form" id="lista-form" novalidate data-tipo="lista">
	<div class="js-fields" style="display:grid;gap:14px">
		<label class="drop" for="ls-file"><?php echo okalma_icon( 'upload' ); ?><b>Foto de la lista</b><small>JPG, PNG o PDF · hasta 4 archivos</small><input type="file" id="ls-file" name="fotos[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple class="sr" data-thumbs="ls-thumbs"></label>
		<div class="thumbs" id="ls-thumbs"></div>
		<div class="form-grid">
			<div class="field"><label for="ls-name">Empresa o nombre</label><input class="inp" id="ls-name" name="nombre" required></div>
			<div class="field"><label for="ls-phone">Teléfono o correo</label><input class="inp" id="ls-phone" name="contacto" required></div>
			<div class="field full"><label for="ls-notes">Entrega y notas <span class="note">(opcional)</span></label><textarea class="inp" id="ls-notes" name="busca" rows="2" placeholder="Ej.: entregar en la obra de C/ Mayor 12 el jueves por la mañana"></textarea></div>
		</div>
		<div class="field"><span class="lbl">Lo quiero</span>
			<div class="seg" role="radiogroup"><label><input type="radio" name="urgencia" value="Recogida en tienda" checked>Recoger en tienda</label><label><input type="radio" name="urgencia" value="Entrega en obra">Que me lo llevéis</label></div>
		</div>
		<input type="text" name="web" tabindex="-1" autocomplete="off" class="sr" aria-hidden="true">
		<label class="check"><input type="checkbox" name="acepto" required><span>Acepto la <a href="<?php echo esc_url( get_privacy_policy_url() ?: home_url( '/politica-de-privacidad/' ) ); ?>">política de privacidad</a>.</span></label>
		<p class="form-msg" role="alert"></p>
		<button class="btn btn-orange btn-block" type="submit">Enviar lista</button>
	</div>
	<div class="js-done" hidden></div>
</form>
