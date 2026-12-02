/*
 * Preparar un pedido con la tablet y la pistola de códigos de barras.
 * La pistola funciona como un teclado: escribe el código y pulsa Intro. Cada lectura suma 1 a su línea.
 * Código que la web no conoce → se elige una vez qué artículo es y queda guardado.
 */
(() => {
  'use strict';
  const C = window.OKALMA_STAFF;
  const api = (path, opts = {}) => wp.apiFetch({ path: '/' + C.ns + path, ...opts });
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = n => String(+(+n).toFixed(2)).replace('.', ',');
  const limpiar = c => String(c || '').toUpperCase().replace(/[^A-Z0-9\-./]/g, '');
  const root = $('#okalma-preparar');
  document.body.classList.add('okalma-kiosk');
  let o = JSON.parse(root.dataset.pedido);
  let fotoDe = null, ultima = null;

  /* ---------- sonido y aviso ---------- */
  let ac;
  function pitido(ok) {
    try {
      ac = ac || new (window.AudioContext || window.webkitAudioContext)();
      const tonos = ok ? [[880, 0.09]] : [[220, 0.14], [180, 0.18]];
      let t = ac.currentTime;
      for (const [f, d] of tonos) { const g = ac.createGain(), s = ac.createOscillator(); s.frequency.value = f; s.connect(g); g.connect(ac.destination); g.gain.setValueAtTime(0.25, t); s.start(t); s.stop(t + d); t += d + 0.05; }
    } catch (e) { /* sin sonido */ }
    if (navigator.vibrate) navigator.vibrate(ok ? 40 : [80, 60, 80]);
  }
  function aviso(txt, tipo) {
    const a = $('#pp-aviso'); a.className = 'prep-aviso is-' + tipo; a.textContent = txt;
    clearTimeout(aviso.t); aviso.t = setTimeout(() => { a.className = 'prep-aviso'; a.textContent = ''; }, tipo === 'ok' ? 2500 : 6000);
  }

  /* ---------- pintar ---------- */
  const pendientes = () => o.lineas.filter(l => l.cogido < l.cantidad);
  /** Pedido en cajas enteras (100 tacos en cajas de 50): cada lectura o cada + cuenta una caja. */
  const paso = l => (l.caja > 1 && l.cantidad % l.caja === 0 && l.cantidad >= l.caja) ? l.caja : 1;
  function pintar() {
    $('#pp-titulo').textContent = 'Pedido nº ' + o.numero;
    $('#pp-cliente').textContent = [o.cliente, o.recogida ? 'Recoge en tienda' : 'Reparto' + (o.direccion ? ': ' + o.direccion : ''), o.entrega_fecha ? 'para el ' + o.entrega_fecha.split('-').reverse().join('/') : ''].filter(Boolean).join(' · ');
    const notas = [o.notas, o.nota_cliente].filter(Boolean).join('\n');
    $('#pp-notas').hidden = !notas; $('#pp-notas').textContent = notas;
    const hechas = o.lineas.filter(l => l.cogido >= l.cantidad).length;
    $('#pp-barra').style.width = (o.lineas.length ? Math.round(hechas / o.lineas.length * 100) : 0) + '%';
    $('#pp-cuenta').textContent = `${hechas} de ${o.lineas.length} líneas`;
    // Primero lo que falta; lo completo al final.
    const orden = o.lineas.map((l, i) => [l, i]).sort((a, b) => (a[0].cogido >= a[0].cantidad) - (b[0].cogido >= b[0].cantidad) || a[1] - b[1]);
    $('#pp-lineas').innerHTML = orden.map(([l]) => {
      const done = l.cogido >= l.cantidad, part = l.cogido > 0 && !done;
      const img = l.foto ? `<img src="${esc(l.foto)}" alt="" width="64" height="64">` : (l.producto_id ? `<button type="button" class="pl-foto" data-foto="${l.item_id}" aria-label="Hacer foto">📷<small>Foto</small></button>` : '<span class="pl-foto vacio">?</span>');
      return `<div class="pl${done ? ' is-done' : ''}${part ? ' is-part' : ''}${l.libre ? ' is-libre' : ''}${ultima === l.item_id ? ' is-last' : ''}" data-item="${l.item_id}">
        ${img}
        <div class="pl-txt"><b>${esc(l.nombre)}</b><small>${l.libre ? 'Texto del cliente: búscalo y márcalo a mano' : esc([l.ref, l.stock !== null ? 'stock ' + num(l.stock) : '', l.codigos.length > (l.ref ? 1 : 0) ? 'con código' : 'sin código de barras'].filter(Boolean).join(' · '))}</small></div>
        <div class="pl-cnt"><button type="button" data-menos aria-label="Quitar ${paso(l) > 1 ? 'una caja' : 'uno'}">−</button><span><b>${num(l.cogido)}</b> / ${num(l.cantidad)}${paso(l) > 1 ? `<small>en cajas de ${l.caja}</small>` : ''}</span><button type="button" data-mas aria-label="Añadir ${paso(l) > 1 ? 'una caja' : 'uno'}">+</button></div>
        <button type="button" class="pl-ok" data-todo>${done ? '✓' : 'Todo'}</button>
      </div>`;
    }).join('');
    pintarFin();
  }

  function pintarFin() {
    const f = $('#pp-fin'), faltan = pendientes().length;
    if (['preparado', 'en-reparto', 'completed'].includes(o.estado)) {
      const tel = String(o.telefono || '').replace(/\D/g, '');
      const n = (o.cliente || '').split(' ')[0];
      const txt = o.recogida
        ? `Hola${n ? ' ' + n : ''}, somos OKALMA. Tu pedido nº ${o.numero} ya está preparado. Puedes pasar a recogerlo por Avda de Castellbisbal, 60 (Rubí), de lunes a viernes de 8:00 a 13:00 y de 15:00 a 19:00. Lo puedes ver aquí: ${o.seguimiento}`
        : `Hola${n ? ' ' + n : ''}, somos OKALMA. Tu pedido nº ${o.numero} ya está preparado y sale en el próximo reparto. Te avisamos cuando vaya de camino. Lo puedes ver aquí: ${o.seguimiento}`;
      const wa = tel ? `https://wa.me/${tel.length === 9 ? '34' + tel : tel}?text=${encodeURIComponent(txt)}` : '';
      f.innerHTML = `<div class="fin-ok"><b>✓ Pedido nº ${esc(o.numero)} ${o.recogida ? 'listo para recoger' : 'preparado para el reparto'}</b>
        <div class="row">${wa ? `<a class="button button-primary fin-wa" href="${esc(wa)}" target="_blank" rel="noopener">Avisar al cliente por WhatsApp</a>` : '<span class="ok-hint">Sin teléfono: avísale como siempre.</span>'}
        <a class="button" href="${esc(C.imprimir + o.id)}" target="_blank">Imprimir hoja</a>
        <a class="button" href="${esc(C.almacen + '&pantalla=1')}">Volver al almacén</a></div></div>`;
      return;
    }
    f.innerHTML = `<button type="button" class="button button-primary fin-go${faltan ? ' is-faltan' : ''}" data-fin>${faltan ? `Terminar (faltan ${faltan} línea${faltan > 1 ? 's' : ''})` : (o.recogida ? 'Listo para recoger' : 'Preparado para el reparto')}</button>`;
  }

  /* ---------- cambios ---------- */
  async function poner(l, n) {
    const antes = l.cogido;
    l.cogido = Math.max(0, n); ultima = l.item_id; pintar();
    try { o = await api(`/staff/pedidos/${o.id}/cogido`, { method: 'POST', data: { item_id: l.item_id, cantidad: l.cogido } }); pintar(); }
    catch (e) { l.cogido = antes; pintar(); aviso('No se ha guardado: ' + e.message, 'mal'); pitido(false); }
  }

  async function leido(codigo) {
    const c = limpiar(codigo);
    if (c.length < 3) return;
    let l = o.lineas.find(x => x.codigos.includes(c) && x.cogido < x.cantidad) || o.lineas.find(x => x.codigos.includes(c));
    if (!l) {
      try {
        const p = await api('/staff/codigo?c=' + encodeURIComponent(c));
        l = o.lineas.find(x => x.producto_id === p.id);
        if (!l) { pitido(false); aviso(`Esto es «${p.nombre}» y NO está en este pedido.`, 'mal'); return; }
        l.codigos.push(c);
      } catch (e) { return preguntar(c); }
    }
    if (l.cogido >= l.cantidad) { pitido(false); aviso(`Ya tienes todos: ${num(l.cantidad)} de «${l.nombre}». Este sobra.`, 'mal'); return; }
    pitido(true);
    const n = Math.min(l.cantidad, l.cogido + paso(l));
    aviso(`✓ ${l.nombre} · ${num(n)} de ${num(l.cantidad)}${paso(l) > 1 ? ` (caja de ${l.caja})` : ''}`, 'ok');
    poner(l, n);
  }

  /** Código que la web no conoce: ¿qué artículo de la lista es? */
  function preguntar(c) {
    pitido(false);
    const cand = o.lineas.filter(l => l.producto_id && !l.libre);
    const d = $('#pp-dlg');
    d.innerHTML = `<h2>Código nuevo: ${esc(c)}</h2><p>Este código no lo tiene ningún artículo. ¿Cuál de la lista es? Se guarda y la próxima vez lo reconoce solo.</p>
      <div class="dlg-opc">${cand.map(l => `<button type="button" class="button" data-asignar="${l.item_id}"><b>${esc(l.nombre)}</b><small>${esc(l.ref)} · ${l.codigos.length > (l.ref ? 1 : 0) ? 'ya tiene otro código' : 'sin código'}</small></button>`).join('')}</div>
      <button type="button" class="button-link" data-cerrar>Ninguno, no guardar</button>`;
    d.showModal();
    d.onclick = async e => {
      if (e.target.closest('[data-cerrar]')) { d.close(); return; }
      const b = e.target.closest('[data-asignar]'); if (!b) return;
      const l = o.lineas.find(x => x.item_id === +b.dataset.asignar);
      b.disabled = true;
      try {
        await api(`/staff/productos/${l.producto_id}/codigo`, { method: 'POST', data: { codigo: c } });
        l.codigos.push(c); d.close();
        aviso(`Código guardado para «${l.nombre}».`, 'ok');
        if (l.cogido < l.cantidad) { pitido(true); poner(l, Math.min(l.cantidad, l.cogido + paso(l))); }
      } catch (err) { b.disabled = false; aviso(err.message, 'mal'); }
    };
  }

  /* ---------- pistola: llega como teclas muy seguidas terminadas en Intro ---------- */
  let buf = '', last = 0;
  document.addEventListener('keydown', e => {
    if (e.target.closest('input,textarea,select') || $('#pp-dlg').open) return;
    const now = Date.now();
    if (now - last > 300) buf = '';
    last = now;
    if (e.key === 'Enter' || e.key === 'Tab') { if (buf.length >= 3) { e.preventDefault(); leido(buf); } buf = ''; return; }
    if (e.key.length === 1) buf += e.key;
  });
  $('#pp-manual').addEventListener('submit', e => { e.preventDefault(); const i = $('#pp-codigo'); leido(i.value); i.value = ''; i.blur(); });

  $('#pp-lineas').addEventListener('click', e => {
    const row = e.target.closest('.pl'); if (!row) return;
    const l = o.lineas.find(x => x.item_id === +row.dataset.item);
    if (e.target.closest('[data-mas]')) poner(l, Math.min(l.cantidad, l.cogido + paso(l)));
    else if (e.target.closest('[data-menos]')) poner(l, l.cogido - paso(l));
    else if (e.target.closest('[data-todo]')) poner(l, l.cogido >= l.cantidad ? 0 : l.cantidad);
    else if (e.target.closest('[data-foto]')) { fotoDe = l; $('#pp-foto').click(); }
  });

  $('#pp-foto').addEventListener('change', async e => {
    const f = e.target.files[0]; e.target.value = '';
    if (!f || !fotoDe) return;
    const fd = new FormData(); fd.append('foto', f);
    aviso('Subiendo foto…', 'ok');
    try {
      const p = await api(`/staff/productos/${fotoDe.producto_id}/foto`, { method: 'POST', body: fd });
      o.lineas.filter(x => x.producto_id === p.id).forEach(x => { x.foto = p.foto; });
      aviso(`Foto guardada: ya sale en la tienda.`, 'ok'); pintar();
    } catch (err) { aviso('No se ha podido subir la foto: ' + err.message, 'mal'); }
  });

  $('#pp-fin').addEventListener('click', async e => {
    if (!e.target.closest('[data-fin]')) return;
    const faltan = pendientes();
    if (faltan.length && !window.confirm(`Faltan:\n${faltan.map(l => `· ${num(l.cantidad - l.cogido)} × ${l.nombre}`).join('\n')}\n\n¿Terminar igualmente?`)) return;
    try {
      if (o.estado === 'processing') o = await api(`/staff/pedidos/${o.id}/estado`, { method: 'POST', data: { estado: 'preparando' } });
      o = await api(`/staff/pedidos/${o.id}/estado`, { method: 'POST', data: { estado: 'preparado' } });
      pitido(true); pintar(); window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
    } catch (err) { aviso(err.message, 'mal'); }
  });

  // Al abrir, el pedido pasa a «En preparación».
  if (o.estado === 'processing') api(`/staff/pedidos/${o.id}/estado`, { method: 'POST', data: { estado: 'preparando' } }).then(r => { o = r; pintar(); }).catch(() => {});
  pintar();
})();
