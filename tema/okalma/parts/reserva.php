<?php
/** Ficha resumida de la máquina elegida y calendario de disponibilidad real (API del plugin). */
defined( 'ABSPATH' ) || exit;
?>
<div class="rent-detail">
	<article class="msum" id="msum">
		<div class="msum-media" id="msum-media"></div>
		<div class="msum-body">
			<div class="msum-top"><div><h3 id="msum-name"></h3><p>Recogida y devolución en Avda de Castellbisbal, 60</p></div><div class="msum-price"><b id="msum-price"></b><small>por día · IVA incl.</small></div></div>
			<div class="msum-foot"><span>Fianza <b id="msum-dep"></b> · se devuelve al entregar</span><span id="msum-units"></span></div>
		</div>
	</article>
	<form class="booking" id="booking" novalidate data-tipo="reserva">
		<h3><?php echo okalma_icon( 'calendar' ); ?>Reserva</h3>
		<p class="bk-m" id="bk-machine"></p>
		<div class="cal" id="bk-cal" aria-label="Disponibilidad"></div>
		<div class="bk-grid">
			<div class="field"><label for="bk-start">Fecha de recogida</label><input class="inp num" type="date" id="bk-start"></div>
			<div class="field"><label for="bk-end">Fecha de devolución</label><input class="inp num" type="date" id="bk-end"></div>
			<div class="field"><label for="bk-name">Nombre</label><input class="inp" id="bk-name" autocomplete="name"></div>
			<div class="field"><label for="bk-phone">Teléfono</label><input class="inp" id="bk-phone" autocomplete="tel"></div>
		</div>
		<p class="hours-note"><?php echo okalma_icon( 'clock' ); ?><span>Recogidas y devoluciones de lunes a viernes no festivos, de 08:00 a 13:00 y de 15:00 a 19:00. Solo se facturan días laborables; desde 5 días, −15 %.</span></p>
		<div class="bk-sum" id="bk-sum"></div>
		<p class="form-msg" role="alert"></p>
		<button class="btn btn-orange btn-block" type="submit" id="bk-add" style="margin-top:14px">Solicitar reserva</button>
		<p class="note" style="margin-top:8px">Te llamamos para confirmarla y la apuntamos en el sistema. Pagas al recoger.</p>
	</form>
</div>
