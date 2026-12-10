/* Pedido de WhatsApp: pegar el mensaje del cliente → artículos y cantidades → pedido para el almacén. */
(() => {
  'use strict';
  const C = window.OKALMA_STAFF;
  const api = (path, opts = {}) => wp.apiFetch({ path: '/' + C.ns + path, ...opts });
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = n => String(+(+n).toFixed(2)).replace('.', ',');
  const root = $('#okalma-whatsapp');
  if (root.classList.contains('is-kiosk')) document.body.classList.add('okalma-kiosk');

  const S = { lineas: [], cliente: null, editando: null, texto: '' };
  const ESTADO = { ok: 'Encontrado', dudoso: 'Revisa', sin: 'Sin identificar' };

  function linea(l, i) {
    const p = l.producto;
    // Sugerencias solo si hay dudas; si está claro, basta con «Es otro».
    const alt = p && l.estado === 'ok' ? [] : (l.alternativas || []).filter(a => !p || a.id !== p.id);
    return `<div class="wa-l is-${p ? l.estado : 'sin'}" data-i="${i}">
      <div class="wa-orig"><span class="wa-est">${p && l.aprendido ? 'Nombre de obra conocido' : ESTADO[p ? l.estado : 'sin']}</span>${l.texto ? `«${esc(l.texto)}»` : 'Añadido a mano'}</div>
      <div class="wa-main">
        ${p ? `${p.foto ? `<img src="${esc(p.foto)}" alt="" width="44" height="44">` : ''}<div><b>${esc(p.nombre)}</b><small>${esc(p.sku)}${p.stock !== null ? ` · stock ${num(p.stock)}` : ''}${l.cajas ? ` · ${num(l.cajas.cajas)} caja${l.cajas.cajas > 1 ? 's' : ''} de ${l.cajas.por_caja}` : ''}</small></div>`
          : `<div><b>No sé qué artículo es</b><small>Se prepara leyendo el texto del cliente. Si sabes cuál es, búscalo.</small></div>`}
        <label class="wa-cant">Cant.<input type="number" min="0" step="1" value="${esc(l.cantidad)}" data-cant></label>
        <button type="button" class="button-link wa-x" data-quitar aria-label="Quitar">✕</button>
      </div>
      <div class="wa-alt">
        ${alt.map(a => `<button type="button" class="button button-small" data-alt="${a.id}">¿Es «${esc(a.nombre)}»?</button>`).join('')}
        <button type="button" class="button button-small" data-buscar>${p ? 'Es otro: buscar' : 'Buscar el artículo'}</button>
      </div>
    </div>`;
  }

  function render() {
    $('#wa-lineas').innerHTML = S.lineas.length ? S.lineas.map(linea).join('') : '<p class="ok-hint">No he encontrado artículos. Añádelos con el buscador.</p>';
    const ok = S.lineas.filter(l => l.producto && l.estado === 'ok').length;
    const rev = S.lineas.filter(l => l.producto && l.estado === 'dudoso').length;
    const sin = S.lineas.filter(l => !l.producto).length;
    $('#wa-resumen').innerHTML = `<b>${S.lineas.length} líneas</b> · ${ok} encontradas${rev ? ` · <span class="wa-t-dudoso">${rev} para revisar</span>` : ''}${sin ? ` · <span class="wa-t-sin">${sin} sin identificar</span>` : ''}`;
  }

  function renderCliente() {
    const c = S.cliente;
    $('#wa-cliente').innerHTML = c ? `<div class="ok-cli"><b>${esc(c.empresa || c.nombre)}</b><span class="meta">${esc([c.empresa ? c.nombre : '', c.telefono, c.tarifa].filter(Boolean).join(' · '))}</span>${c.direccion ? `<span class="meta">${esc([c.direccion, c.poblacion].filter(Boolean).join(', '))}</span>` : ''}<button type="button" class="button-link" id="wa-cli-quitar">Cambiar de cliente</button></div>` : '';
    $('#wa-cli-q').closest('.ok-search').hidden = !!c;
  }

  function elegirCliente(c) {
    S.cliente = c;
    if (c) { $('#wa-nombre').value = c.empresa || c.nombre; $('#wa-tel').value = c.telefono || $('#wa-tel').value; }
    renderCliente();
  }

  async function leer() {
    const texto = $('#wa-texto').value.trim();
    if (!texto) { $('#wa-texto').focus(); return; }
    const b = $('#wa-leer'); b.disabled = true; b.textContent = 'Leyendo…';
    try {
      const r = await api('/staff/whatsapp/leer', { method: 'POST', data: { texto } });
      S.texto = r.texto; S.lineas = r.lineas;
      $('#wa-nombre').value = r.cliente.nombre || ''; $('#wa-tel').value = r.cliente.telefono || '';
      elegirCliente(r.cliente.candidatos[0] || null);
      if (r.entrega) document.querySelector(`[name="wa-entrega"][value="${r.entrega}"]`).checked = true;
      if (r.fecha) $('#wa-fecha').value = r.fecha;
      toggleReparto();
      const ign = $('#wa-ign'); ign.hidden = !r.ignorado.length; ign.querySelector('ul').innerHTML = r.ignorado.map(t => `<li>${esc(t)}</li>`).join('');
      render();
      $('#wa-paso2').hidden = false; $('#wa-paso1').classList.add('is-hecho');
      $('#wa-paso2').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) { $('#wa-msg').textContent = e.message; }
    b.disabled = false; b.textContent = 'Leer el pedido';
  }

  function toggleReparto() { $('#wa-reparto').hidden = document.querySelector('[name="wa-entrega"]:checked').value !== 'reparto'; }

  // Buscadores (artículos y clientes) con resultados desplegables.
  function buscador(input, lista, ruta, pinta, elegir) {
    let t, res = [];
    input.addEventListener('input', () => {
      clearTimeout(t);
      const q = input.value.trim();
      if (q.length < 2) { lista.hidden = true; return; }
      t = setTimeout(async () => {
        try { res = await api(ruta + '?q=' + encodeURIComponent(q)); } catch (e) { res = []; }
        lista.innerHTML = res.length ? res.map((r, i) => `<button type="button" data-r="${i}">${pinta(r)}</button>`).join('') : '<div class="none">Nada encontrado.</div>';
        lista.hidden = false;
      }, 220);
    });
    lista.addEventListener('click', e => { const b = e.target.closest('[data-r]'); if (!b) return; elegir(res[+b.dataset.r]); lista.hidden = true; input.value = ''; });
    input.addEventListener('keydown', e => { if (e.key === 'Enter' && res.length && !lista.hidden) { e.preventDefault(); elegir(res[0]); lista.hidden = true; input.value = ''; } });
  }
  buscador($('#wa-art-q'), $('#wa-arts'), '/staff/productos', r => `<span>${esc(r.nombre)}<br><small>${esc(r.sku)}</small></span><small>${r.stock !== null ? 'stock ' + num(r.stock) : ''}</small>`, p => {
    if (S.editando !== null && S.lineas[S.editando]) { Object.assign(S.lineas[S.editando], { producto: p, estado: 'ok', elegido: true, aprendido: false }); S.editando = null; }
    else S.lineas.push({ texto: '', cantidad: 1, estado: 'ok', producto: p, alternativas: [] });
    $('#wa-art-q').placeholder = 'Añadir otro artículo: referencia, código o nombre';
    render();
  });
  buscador($('#wa-cli-q'), $('#wa-clis'), '/staff/clientes', r => `<span>${esc(r.empresa || r.nombre)}<br><small>${esc([r.telefono, r.tarifa].filter(Boolean).join(' · '))}</small></span>`, elegirCliente);

  $('#wa-lineas').addEventListener('click', e => {
    const box = e.target.closest('.wa-l'); if (!box) return;
    const i = +box.dataset.i, l = S.lineas[i];
    if (e.target.closest('[data-quitar]')) { S.lineas.splice(i, 1); render(); return; }
    const alt = e.target.closest('[data-alt]');
    if (alt) { const a = l.alternativas.find(x => x.id === +alt.dataset.alt); l.alternativas = l.producto ? [l.producto, ...l.alternativas.filter(x => x.id !== a.id)] : l.alternativas.filter(x => x.id !== a.id); l.producto = a; l.estado = 'ok'; l.elegido = true; l.aprendido = false; render(); return; }
    if (e.target.closest('[data-buscar]')) {
      S.editando = i;
      const q = $('#wa-art-q'); q.placeholder = `Buscar para «${l.texto || l.producto?.nombre || ''}»`; q.value = (l.texto || '').replace(/^\d+\s*/, ''); q.focus(); q.dispatchEvent(new Event('input'));
    }
  });
  $('#wa-lineas').addEventListener('input', e => { if (e.target.matches('[data-cant]')) S.lineas[+e.target.closest('.wa-l').dataset.i].cantidad = +e.target.value; });
  $('#wa-cliente').addEventListener('click', e => { if (e.target.id === 'wa-cli-quitar') { elegirCliente(null); $('#wa-cli-q').focus(); } });
  document.querySelectorAll('[name="wa-entrega"]').forEach(r => r.addEventListener('change', toggleReparto));
  $('#wa-leer').addEventListener('click', leer);
  $('#wa-texto').addEventListener('keydown', e => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) leer(); });
  $('#wa-texto').addEventListener('paste', () => setTimeout(leer, 50));
  $('#wa-pegar').addEventListener('click', async () => {
    try { $('#wa-texto').value = await navigator.clipboard.readText(); leer(); }
    catch (e) { $('#wa-texto').focus(); $('#wa-msg').textContent = 'Mantén pulsado el recuadro y elige «Pegar».'; }
  });
  $('#wa-otro').addEventListener('click', () => location.reload());

  async function crear(preparar) {
    const msg = $('#wa-msg'); msg.textContent = '';
    const lineas = S.lineas.filter(l => l.cantidad > 0).map(l => l.producto ? { id: l.producto.id, cantidad: l.cantidad } : { libre: true, nombre: l.texto, cantidad: l.cantidad, neto: 0 });
    if (!lineas.length) { msg.textContent = 'No hay ninguna línea con cantidad.'; return; }
    const reparto = document.querySelector('[name="wa-entrega"]:checked').value === 'reparto';
    const c = S.cliente;
    const data = {
      origen: 'whatsapp', lineas, entrega: reparto ? 'reparto' : 'recogida', cobrar_portes: true,
      direccion_entrega: $('#wa-dir').value.trim(), fecha_entrega: $('#wa-fecha').value,
      pago: c && c.tarifa ? 'cuenta' : (reparto ? 'reparto' : 'tienda'),
      notas_llamada: [S.texto, $('#wa-notas').value.trim()].filter(Boolean).join('\n\n— Notas: '),
      avisar: true,
    };
    if (c) data.cliente_id = c.id;
    else {
      const tel = $('#wa-tel').value.trim();
      data.cliente = { nombre: $('#wa-nombre').value.trim() || (tel ? 'WhatsApp ' + tel : 'Cliente de WhatsApp'), telefono: tel };
    }
    const btns = ['#wa-preparar', '#wa-cola'].map(s => $(s)); btns.forEach(b => b.disabled = true);
    try {
      const r = await api('/staff/pedidos', { method: 'POST', data });
      // Lo elegido a mano se recuerda («setas» → su artículo) y lo que no se sabe qué es se apunta.
      await api('/staff/whatsapp/aprender', { method: 'POST', data: {
        pares: S.lineas.filter(l => l.elegido && l.texto && l.producto).map(l => ({ texto: l.texto, id: l.producto.id })),
        sin: S.lineas.filter(l => !l.producto && l.texto).map(l => l.texto),
        cliente: c ? (c.empresa || c.nombre) : $('#wa-nombre').value.trim(),
      } }).catch(() => {});
      if (preparar) {
        location.href = C.preparar + r.id;
        return;
      }
      $('#wa-paso2').innerHTML = `<section class="ok-box ok-done"><h2>Pedido nº ${esc(r.numero)} en el almacén</h2><p>Ya sale en la tablet del almacén, en «Recibido», para quien lo prepare.</p><div class="row"><a class="button button-primary" href="${esc(C.whatsapp + (C.kiosk ? '&pantalla=1' : ''))}">Pasar otro mensaje</a><a class="button" href="${esc(C.almacen + (C.kiosk ? '&pantalla=1' : ''))}">Ver el almacén</a></div></section>`;
    } catch (e) { msg.textContent = e.message; btns.forEach(b => b.disabled = false); }
  }
  $('#wa-preparar').addEventListener('click', () => crear(true));
  $('#wa-cola').addEventListener('click', () => crear(false));
})();
