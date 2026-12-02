/* Pedido por teléfono: buscar cliente y artículos, montar las líneas y crear el pedido. */
(() => {
  'use strict';
  const C = window.OKALMA_STAFF;
  const IVA = Number(C.iva) || 0.21; // wp_localize_script entrega los números como texto
  const api = (path, opts = {}) => wp.apiFetch({ path: '/' + C.ns + path, ...opts });
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fmt = n => (+n).toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
  const S = { cliente: null, lineas: [] };
  let seq = 0;

  const debounce = (fn, ms) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  function results(box, items, render, pick) {
    box.hidden = false;
    box.innerHTML = items.length ? items.map((it, i) => `<button type="button" data-i="${i}"${i === 0 ? ' class="is-active"' : ''}>${render(it)}</button>`).join('') : '<div class="none">Sin resultados.</div>';
    box.onclick = e => { const b = e.target.closest('button[data-i]'); if (b) { pick(items[+b.dataset.i]); box.hidden = true; } };
    box._items = items; box._pick = pick;
  }
  function keyNav(input, box) {
    input.addEventListener('keydown', e => {
      if (box.hidden || !box._items || !box._items.length) return;
      const btns = [...box.querySelectorAll('button[data-i]')];
      let i = btns.findIndex(b => b.classList.contains('is-active'));
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); btns[i]?.classList.remove('is-active'); i = (i + (e.key === 'ArrowDown' ? 1 : -1) + btns.length) % btns.length; btns[i].classList.add('is-active'); btns[i].scrollIntoView({ block: 'nearest' }); }
      if (e.key === 'Enter') { e.preventDefault(); box._pick(box._items[Math.max(0, i)]); box.hidden = true; }
      if (e.key === 'Escape') box.hidden = true;
    });
  }

  /* ---------- Cliente ---------- */
  const cq = $('#tf-cliente-q'), cbox = $('#tf-clientes');
  cq.addEventListener('input', debounce(async () => {
    const q = cq.value.trim(); if (q.length < 2) { cbox.hidden = true; return; }
    const r = await api('/staff/clientes?q=' + encodeURIComponent(q));
    results(cbox, r, c => `<span><b>${esc(c.empresa || c.nombre)}</b>${c.empresa ? ' · ' + esc(c.nombre) : ''}<br><small>${esc([c.telefono, c.email, c.nif].filter(Boolean).join(' · '))}</small></span><small>${c.pedidos.length} pedidos</small>`, selectCliente);
  }, 250));
  keyNav(cq, cbox);
  function selectCliente(c) {
    S.cliente = c; cq.value = '';
    $('#tf-nuevo').open = false;
    $('#tf-cliente-sel').innerHTML = `<div class="ok-cli"><b>${esc(c.empresa || c.nombre)}</b>
      <span class="meta">${esc([c.empresa ? c.nombre : '', c.telefono, c.email, c.nif].filter(Boolean).join(' · '))}</span>
      ${c.tarifa ? `<span class="ok-tag tel">Empresa · ${esc(c.tarifa)}</span><span class="meta">El pedido se crea con sus precios de tarifa (aquí ves los de particular).</span>` : ''}
      <span class="meta">${esc([c.direccion, c.cp, c.poblacion].filter(Boolean).join(', '))}</span>
      ${c.pedidos.length ? `<div class="last"><span class="meta">Últimos pedidos</span>${c.pedidos.map(p => `<div><span>Nº ${esc(p.numero)} · ${esc(p.fecha)} · ${p.lineas} líneas · ${esc(p.total)} · ${esc(p.estado)}</span><button type="button" class="button button-small" data-repetir="${p.id}">Repetir</button></div>`).join('')}</div>` : ''}
      <button type="button" class="button-link" id="tf-quitar-cli">Cambiar de cliente</button></div>`;
    if (c.direccion) $('#tf-dir').placeholder = c.direccion + (c.poblacion ? ', ' + c.poblacion : '');
    $('#tf-art-q').focus();
  }
  $('#tf-cliente-sel').addEventListener('click', async e => {
    if (e.target.id === 'tf-quitar-cli') { S.cliente = null; $('#tf-cliente-sel').innerHTML = ''; cq.focus(); }
    const rep = e.target.closest('[data-repetir]');
    if (rep) {
      rep.disabled = true;
      const lineas = await api(`/staff/pedidos/${rep.dataset.repetir}/lineas`);
      lineas.forEach(l => addLinea(l, l.cantidad));
      rep.disabled = false; rep.textContent = 'Añadido';
    }
  });

  /* ---------- Artículos ---------- */
  const aq = $('#tf-art-q'), abox = $('#tf-arts');
  aq.addEventListener('input', debounce(async () => {
    const q = aq.value.trim(); if (q.length < 2) { abox.hidden = true; return; }
    const r = await api('/staff/productos?q=' + encodeURIComponent(q));
    results(abox, r, p => `<span><b>${esc(p.nombre)}</b><br><small>${esc(p.sku)}${p.stock !== null ? ' · stock ' + p.stock : ''}</small></span><span>${fmt(p.pvp)}</span>`, p => { addLinea(p, 1); aq.value = ''; aq.focus(); });
  }, 200));
  keyNav(aq, abox);
  function addLinea(p, cantidad) {
    const existing = !p.libre && S.lineas.find(l => !l.libre && l.id === p.id);
    if (existing) existing.cantidad += +cantidad || 1;
    else S.lineas.push({ key: ++seq, id: p.id || 0, libre: !!p.libre || !p.id, sku: p.sku || '', nombre: p.nombre, neto: +p.neto || 0, cantidad: +cantidad || 1 });
    renderLineas();
  }
  $('#tf-l-add').addEventListener('click', () => {
    const nombre = $('#tf-l-nombre').value.trim(), cant = +$('#tf-l-cant').value || 1, precio = +String($('#tf-l-precio').value).replace(',', '.') || 0;
    if (!nombre) { $('#tf-l-nombre').focus(); return; }
    addLinea({ libre: true, nombre, neto: precio }, cant);
    $('#tf-l-nombre').value = ''; $('#tf-l-precio').value = ''; $('#tf-l-cant').value = 1; $('#tf-l-nombre').focus();
  });
  function renderLineas() {
    const tb = $('#tf-lineas');
    if (!S.lineas.length) { tb.innerHTML = '<tr class="ok-empty"><td colspan="5">Todavía no hay artículos.</td></tr>'; totales(); return; }
    tb.innerHTML = S.lineas.map(l => `<tr data-key="${l.key}"><td>${esc(l.nombre)}${l.libre ? '<span class="libre">fuera de catálogo</span>' : ''}<span class="ref">${esc(l.sku)}</span></td>
      <td class="r"><input type="number" min="0" step="1" value="${l.cantidad}" data-cant aria-label="Cantidad"></td>
      <td class="r">${fmt(l.neto * (1 + IVA))}</td><td class="r">${fmt(l.neto * (1 + IVA) * l.cantidad)}</td>
      <td class="r"><button type="button" class="button-link" data-quitar aria-label="Quitar">✕</button></td></tr>`).join('');
    totales();
  }
  /* Total con IVA + portes: los mismos que la web (gratis desde el mínimo, solo si se lo llevamos). */
  function totales() {
    const art = S.lineas.reduce((a, x) => a + x.neto * (1 + IVA) * x.cantidad, 0);
    const reparto = document.querySelector('input[name=tf-entrega]:checked').value === 'reparto';
    const portes = reparto && $('#tf-portes').checked && art > 0 && art < (Number(C.gratis) || 0) ? (Number(C.portes) || 0) : 0;
    $('#tf-portes-linea').hidden = !reparto || !art;
    $('#tf-portes-imp').textContent = portes ? fmt(portes) : 'Gratis';
    $('#tf-total').textContent = fmt(art + portes);
  }
  $('#tf-lineas').addEventListener('input', e => {
    if (!e.target.matches('[data-cant]')) return;
    const l = S.lineas.find(x => x.key === +e.target.closest('tr').dataset.key); l.cantidad = Math.max(0, +e.target.value || 0);
    totales();
  });
  $('#tf-lineas').addEventListener('click', e => {
    if (!e.target.matches('[data-quitar]')) return;
    S.lineas = S.lineas.filter(x => x.key !== +e.target.closest('tr').dataset.key); renderLineas();
  });

  /* ---------- Entrega ---------- */
  document.addEventListener('change', e => {
    if (e.target.name === 'tf-entrega') $('#tf-reparto').hidden = e.target.value !== 'reparto';
    if (e.target.name === 'tf-entrega' || e.target.id === 'tf-portes') totales();
  });

  /* ---------- Crear ---------- */
  async function crear() {
    const msg = $('#tf-msg'); msg.textContent = '';
    const nuevo = { nombre: $('#tf-n-nombre').value.trim(), empresa: $('#tf-n-empresa').value.trim(), telefono: $('#tf-n-telefono').value.trim(), email: $('#tf-n-email').value.trim(), nif: $('#tf-n-nif').value.trim(), direccion: $('#tf-n-direccion').value.trim(), cp: $('#tf-n-cp').value.trim(), poblacion: $('#tf-n-poblacion').value.trim() };
    if (!S.cliente && !nuevo.nombre && !nuevo.empresa) { msg.textContent = 'Elige un cliente o escribe al menos su nombre o empresa en «Cliente nuevo».'; $('#tf-nuevo').open = true; return; }
    const lineas = S.lineas.filter(l => l.cantidad > 0);
    if (!lineas.length) { msg.textContent = 'Añade al menos un artículo.'; aq.focus(); return; }
    const entrega = document.querySelector('input[name=tf-entrega]:checked').value;
    const btn = $('#tf-crear'); btn.disabled = true; btn.textContent = 'Creando…';
    try {
      const r = await api('/staff/pedidos', { method: 'POST', data: {
        cliente_id: S.cliente ? S.cliente.id : 0, cliente: S.cliente ? {} : nuevo, crear_cuenta: $('#tf-n-cuenta').checked,
        lineas: lineas.map(l => l.libre ? { libre: true, nombre: l.nombre, cantidad: l.cantidad, neto: l.neto } : { id: l.id, cantidad: l.cantidad }),
        entrega, direccion_entrega: $('#tf-dir').value.trim(), fecha_entrega: $('#tf-fecha').value, pago: $('#tf-pago').value, cobrar_portes: $('#tf-portes').checked,
        notas_llamada: $('#tf-notas').value.trim(), nota_cliente: $('#tf-nota-cliente').value.trim(), avisar: $('#tf-avisar').checked
      } });
      const tel = String(r.telefono || '').replace(/\D/g, '');
      const wa = tel ? `https://wa.me/${tel.length === 9 ? '34' + tel : tel}?text=${encodeURIComponent(`Hola, somos OKALMA. Tu pedido nº ${r.numero} está registrado. Puedes ver por dónde va aquí: ${r.seguimiento}`)}` : '';
      const done = $('#tf-done'); done.hidden = false;
      done.innerHTML = `<h2>Pedido nº ${esc(r.numero)} creado · ${esc(r.total)}</h2>
        <p>${r.avisado ? `Confirmación enviada a <b>${esc(r.email)}</b>.` : 'No se ha enviado correo al cliente.'} Ya está en <b>Recibido</b> en el tablero del almacén.</p>
        <p>Enlace de seguimiento para el cliente:<br><code>${esc(r.seguimiento)}</code></p>
        <div class="row"><button type="button" class="button" id="tf-copiar">Copiar enlace</button>${wa ? `<a class="button" href="${esc(wa)}" target="_blank" rel="noopener">Enviar por WhatsApp</a>` : ''}<a class="button" href="${esc(C.almacen)}">Ver en el almacén</a><a class="button button-primary" href="${esc(C.telefono)}">Nuevo pedido</a></div>`;
      done.querySelector('#tf-copiar').onclick = () => navigator.clipboard.writeText(r.seguimiento).then(() => { done.querySelector('#tf-copiar').textContent = 'Copiado'; });
      btn.hidden = true; done.scrollIntoView({ behavior: 'smooth', block: 'center' });
    } catch (err) {
      msg.textContent = err.message || 'No se pudo crear el pedido.';
      btn.disabled = false; btn.textContent = 'Crear pedido';
    }
  }
  $('#tf-crear').addEventListener('click', crear);
  document.addEventListener('keydown', e => {
    if (e.key === '/' && !e.target.matches('input,textarea,select')) { e.preventDefault(); aq.focus(); }
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !$('#tf-crear').hidden) { e.preventDefault(); crear(); }
  });
  cq.focus();
})();
