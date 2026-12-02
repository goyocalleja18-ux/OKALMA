<?php
/** Formulario de contacto: llega al mismo panel que el Mostrador Exprés, marcado como «Contacto». */
defined( 'ABSPATH' ) || exit;
?>
<form id="contact-form" novalidate data-tipo="contacto" style="display:grid;gap:14px;margin-top:18px">
	<div class="js-fields" style="display:grid;gap:14px">
		<div class="form-grid">
			<div class="field"><label for="ct-name">Nombre</label><input class="inp" id="ct-name" name="nombre" autocomplete="name" required></div>
			<div class="field"><label for="ct-mail">Teléfono o correo</label><input class="inp" id="ct-mail" name="contacto" required></div>
			<div class="field full"><label for="ct-subject">Asunto</label>
				<select class="inp" id="ct-subject" name="referencia"><option>Consulta general</option><option>Presupuesto</option><option>Alta como empresa</option><option>Alquiler de maquinaria</option><option>Asistencia técnica</option><option>Entrega en obra</option></select></div>
			<div class="field full"><label for="ct-msg">Mensaje</label><textarea class="inp" id="ct-msg" name="busca" required></textarea></div>
		</div>
		<input type="text" name="web" tabindex="-1" autocomplete="off" class="sr" aria-hidden="true">
		<label class="check"><input type="checkbox" name="acepto" required><span>Acepto la <a href="<?php echo esc_url( get_privacy_policy_url() ?: home_url( '/politica-de-privacidad/' ) ); ?>">política de privacidad</a>.</span></label>
		<p class="form-msg" role="alert"></p>
		<button class="btn btn-orange" type="submit">Enviar mensaje</button>
	</div>
	<div class="js-done" hidden></div>
</form>
