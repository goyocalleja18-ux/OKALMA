<?php
/** Formulario del Mostrador Exprés: se envía a la API del plugin (consulta + fotos + aviso por correo). */
defined( 'ABSPATH' ) || exit;
?>
<form class="express-form" id="express-form" novalidate data-tipo="pieza">
	<div class="js-fields" style="display:grid;gap:16px">
		<h3>Envía tu consulta al mostrador</h3>
		<div class="field"><label for="mx-desc">¿Qué pieza o suministro buscas?</label><textarea class="inp" id="mx-desc" name="busca" required placeholder="Ej.: rodamiento para hormigonera antigua, eje de 25 mm. Adjunto foto de la pieza rota."></textarea></div>
		<div class="form-grid">
			<div class="field"><label for="mx-ref">Referencia o medidas <span class="note">(si las tienes)</span></label><input class="inp" id="mx-ref" name="referencia" placeholder="Ej.: 6205-2RS · 25×52×15"></div>
			<div class="field"><span class="lbl">¿Para cuándo?</span>
				<div class="seg" role="radiogroup" aria-label="Urgencia"><label><input type="radio" name="urgencia" value="Hoy" checked>Hoy</label><label><input type="radio" name="urgencia" value="Esta semana">Esta semana</label><label><input type="radio" name="urgencia" value="Sin prisa">Sin prisa</label></div>
			</div>
		</div>
		<label class="drop" for="mx-file"><?php echo okalma_icon( 'upload' ); ?><b>Adjunta una foto o la referencia</b><small>Pulsa para elegir · JPG, PNG o PDF · hasta 4 archivos de 8 MB</small><input type="file" id="mx-file" name="fotos[]" accept="image/jpeg,image/png,image/webp,application/pdf" multiple class="sr" data-thumbs="mx-thumbs"></label>
		<div class="thumbs" id="mx-thumbs"></div>
		<div class="form-grid">
			<div class="field"><label for="mx-name">Nombre</label><input class="inp" id="mx-name" name="nombre" autocomplete="name"></div>
			<div class="field"><label for="mx-phone">Teléfono o correo</label><input class="inp" id="mx-phone" name="contacto" autocomplete="tel" required></div>
		</div>
		<div class="field"><span class="lbl">¿Cómo te contestamos?</span>
			<div class="seg" role="radiogroup" aria-label="Forma de contacto"><label><input type="radio" name="via" value="Llamada" checked>Llamada</label><label><input type="radio" name="via" value="WhatsApp">WhatsApp</label><label><input type="radio" name="via" value="Correo">Correo</label></div>
		</div>
		<input type="text" name="web" tabindex="-1" autocomplete="off" class="sr" aria-hidden="true">
		<label class="check"><input type="checkbox" name="acepto" required><span>He leído la <a href="<?php echo esc_url( get_privacy_policy_url() ?: home_url( '/politica-de-privacidad/' ) ); ?>">política de privacidad</a> y acepto que OKALMA me contacte para esta consulta.</span></label>
		<p class="form-msg" role="alert"></p>
		<button class="btn btn-orange btn-block" type="submit">Enviar al mostrador de Rubí</button>
	</div>
	<div class="js-done" hidden></div>
</form>
