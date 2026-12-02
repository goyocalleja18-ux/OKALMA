/* Tablero de almacén: pedidos por estado, líneas para marcar y botones de avance. Se refresca solo cada 30 s. */
(() => {
  'use strict';
  const C = window.OKALMA_STAFF;
  const api = (path, opts = {}) => wp.apiFetch({ path: '/' + C.ns + path, ...opts });
  const $ = (s, r = document) => r.querySelector(s);
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const S = { pedidos: [], abiertos: new Set(), q: '' };
  const root = $('#okalma-almacen');
  if (root.classList.contains('is-kiosk')) document.body.classList.add('okalma-kiosk');

  const ACCIONES = {
    processing: o => [['preparando', 'Empezar preparación', true]],
    preparando: o => [['preparado', o.recogida ? 'Listo para recoger' : 'Marcar preparado', true], ['processing', 'Volver a recibido']],
    preparado: o => o.recogida ? [['completed', 'Recogido por el cliente', true], ['preparando', 'Volver a preparación']] : [['en-reparto', 'Sale a reparto', true], ['preparando', 'Volver a preparación']],
    'en-reparto': o => [['completed', 'Entregado', true], ['preparado', 'No se pudo entregar']],
    completed: o => [],
  };

  function card(o) {
    const open = S.abiertos.has(o.id);
    const hechas = o.lineas.filter(l => l.hecho).length;
    const tags = [
      `<span class="ok-tag ${o.recogida ? 'recogida' : 'reparto'}">${o.recogida ? 'Recoge' : 'Reparto'}</span>`,
      ({ telefono: '<span class="ok-tag tel">Teléfono</span>', whatsapp: '<span class="ok-tag wa">WhatsApp</span>' })[o.origen] || '<span class="ok-tag">Web</span>',
      o.notas || o.nota_cliente ? '<span class="ok-tag nota">Notas</span>' : '',
      o.entrega_fecha ? `<span class="ok-tag">Entregar ${esc(o.entrega_fecha.split('-').reverse().slice(0, 2).join('/'))}</span>` : '',
    ].join('');
    let h = `<article class="ok-card${open ? ' is-open' : ''}" data-id="${o.id}">
      <div class="top"><span class="num">Nº ${esc(o.numero)}</span><span class="hora">${esc(o.hora)}</span></div>
      <span class="cli">${esc(o.cliente || 'Sin nombre')}</span>
      <div class="ok-tags">${tags}</div>
      ${o.estado !== 'completed' ? `<div class="ok-prog" title="${hechas} de ${o.lineas.length} líneas preparadas"><i style="width:${o.lineas.length ? Math.round(hechas / o.lineas.length * 100) : 0}%"></i></div>` : ''}`;
    if (open) {
      const tel = String(o.telefono || '').replace(/\D/g, '');
      const wa = tel ? `https://wa.me/${tel.length === 9 ? '34' + tel : tel}?text=${encodeURIComponent(`Hola, somos OKALMA. Sobre tu pedido nº ${o.numero}: ${o.seguimiento}`)}` : '';
      h += `<div class="ok-detail">
        ${o.lineas.map(l => `<label class="${l.hecho ? 'is-done' : ''}"><input type="checkbox" data-linea="${l.item_id}"${l.hecho ? ' checked' : ''}${o.estado === 'completed' ? ' disabled' : ''}><span><span class="cant">${esc(l.cantidad)} ×</span>${esc(l.nombre)}${l.ref ? ` <small>(${esc(l.ref)})</small>` : ''}</span></label>`).join('')}
        ${o.notas || o.nota_cliente ? `<div class="notes">${esc([o.notas, o.nota_cliente].filter(Boolean).join('\n'))}</div>` : ''}
        ${!o.recogida && o.direccion ? `<div class="addr"><b>Entregar en:</b> <a href="https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(o.direccion)}" target="_blank" rel="noopener">${esc(o.direccion)} (mapa)</a></div>` : ''}
        <div class="addr">${esc([o.telefono, o.pago, o.total].filter(Boolean).join(' · '))}</div>
        ${['processing', 'preparando'].includes(o.estado) ? `<a class="button button-primary ok-prep-btn" href="${esc(C.preparar + o.id)}">Preparar con la tablet y la pistola</a>` : ''}
        <div class="ok-actions">${ACCIONES[o.estado](o).map(([to, txt, main]) => `<button type="button" class="button${main ? ' button-primary' : ''}" data-estado="${to}">${esc(txt)}</button>`).join('')}</div>
        <div class="ok-actions"><a class="button" href="${esc(C.imprimir + o.id)}" target="_blank">Imprimir hoja</a>${wa ? `<a class="button" href="${esc(wa)}" target="_blank" rel="noopener">WhatsApp</a>` : ''}<a class="button" href="${esc(o.editar)}">Ficha</a></div>
      </div>`;
    }
    return h + '</article>';
  }

  function render() {
    const q = S.q.toLowerCase();
    const lista = S.pedidos.filter(o => !q || String(o.numero).includes(q) || (o.cliente || '').toLowerCase().includes(q));
    document.querySelectorAll('.ok-colb').forEach(col => {
      const items = lista.filter(o => o.estado === col.dataset.col);
      col.querySelector('.n').textContent = items.length;
      col.querySelector('.ok-cards').innerHTML = items.length ? items.map(card).join('') : '<p class="empty">Nada por aquí.</p>';
    });
  }

  async function load() {
    try {
      const r = await api('/staff/almacen');
      S.pedidos = r.pedidos; $('#al-hora').textContent = 'Actualizado a las ' + r.hora; $('#al-msg').textContent = '';
      render();
    } catch (e) { $('#al-msg').textContent = 'No se pudo actualizar: ' + (e.message || 'sin conexión'); }
  }
  function replace(o) { S.pedidos = S.pedidos.map(x => x.id === o.id ? o : x); render(); }

  $('#al-board').addEventListener('click', async e => {
    const c = e.target.closest('.ok-card'); if (!c) return;
    const id = +c.dataset.id, o = S.pedidos.find(x => x.id === id);
    const btn = e.target.closest('[data-estado]');
    if (btn) {
      const faltan = o.lineas.filter(l => !l.hecho).length;
      if (btn.dataset.estado === 'preparado' && faltan && !window.confirm(`Quedan ${faltan} líneas sin marcar. ¿Marcar el pedido como preparado igualmente?`)) return;
      btn.disabled = true;
      try { replace(await api(`/staff/pedidos/${id}/estado`, { method: 'POST', data: { estado: btn.dataset.estado } })); }
      catch (err) { $('#al-msg').textContent = err.message; btn.disabled = false; }
      return;
    }
    if (e.target.closest('input,a,label,.ok-detail')) return;
    S.abiertos.has(id) ? S.abiertos.delete(id) : S.abiertos.add(id);
    render();
  });
  $('#al-board').addEventListener('change', async e => {
    if (!e.target.matches('[data-linea]')) return;
    const id = +e.target.closest('.ok-card').dataset.id;
    try { replace(await api(`/staff/pedidos/${id}/linea`, { method: 'POST', data: { item_id: +e.target.dataset.linea, hecho: e.target.checked } })); }
    catch (err) { $('#al-msg').textContent = err.message; }
  });
  $('#al-q').addEventListener('input', e => { S.q = e.target.value.trim(); render(); });

  load();
  setInterval(() => { if (!document.hidden) load(); }, 30000);
})();
