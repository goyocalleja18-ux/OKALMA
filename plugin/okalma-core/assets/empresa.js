/* Pedido rápido del Área de empresa: referencias + unidades → cesta (API de WooCommerce). */
(function () {
  const C = window.OKALMA_EMPRESA, $ = s => document.querySelector(s);
  const S = { lineas: [] };
  const eur = n => n.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
  const esc = s => String(s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const msg = t => { $('#qo-msg').textContent = t || ''; };
  const api = (ruta, opts = {}) => fetch(C.store + ruta, { credentials: 'same-origin', ...opts, headers: { 'Content-Type': 'application/json', Nonce: C.nonce, ...(opts.headers || {}) } })
    .then(async r => { const j = await r.json().catch(() => ({})); if (!r.ok) throw new Error(j.message || 'Error ' + r.status); return j; });

  async function buscar(refs) {
    const out = {};
    for (let i = 0; i < refs.length; i += 50) {
      const lote = refs.slice(i, i + 50);
      const r = await api('products?per_page=100&sku=' + encodeURIComponent(lote.join(',')));
      r.forEach(p => { out[String(p.sku).toUpperCase()] = p; });
    }
    return out;
  }

  async function anadir(pares) {
    msg('Buscando…');
    const refs = [...new Set(pares.map(p => p[0].toUpperCase()))];
    let encontrados;
    try { encontrados = await buscar(refs); } catch (e) { msg(e.message); return; }
    const faltan = [];
    pares.forEach(([ref, qty]) => {
      const p = encontrados[ref.toUpperCase()];
      if (!p) { faltan.push(ref); return; }
      const ya = S.lineas.find(l => l.id === p.id);
      const precio = Number(p.prices.price) / Math.pow(10, p.prices.currency_minor_unit);
      if (ya) ya.qty += qty; else S.lineas.push({ id: p.id, sku: p.sku, nombre: p.name.replace(/<[^>]+>/g, ''), precio, qty, stock: p.is_in_stock, url: p.permalink });
    });
    msg(faltan.length ? 'No están en la tienda online: ' + faltan.join(', ') + '. Pídelos por el Mostrador Exprés o por teléfono.' : '');
    pintar();
  }

  function pintar() {
    const tb = $('#qo-body');
    if (!S.lineas.length) { tb.innerHTML = '<tr class="empty"><td colspan="6">Todavía no hay líneas.</td></tr>'; $('#qo-sum').textContent = ''; $('#qo-send').disabled = true; return; }
    tb.innerHTML = S.lineas.map((l, i) => `<tr><td class="mono">${esc(l.sku)}</td><td><a href="${esc(l.url)}">${esc(l.nombre)}</a>${l.stock ? '' : '<small class="b2b-st bad">sin stock</small>'}</td>
      <td class="r"><input type="number" min="1" value="${l.qty}" data-i="${i}" class="qo-q"></td><td class="r">${eur(l.precio)}</td><td class="r">${eur(l.precio * l.qty)}</td>
      <td class="r"><button type="button" class="link" data-del="${i}" aria-label="Quitar">✕</button></td></tr>`).join('');
    const total = S.lineas.reduce((a, l) => a + l.precio * l.qty, 0);
    $('#qo-sum').textContent = `${S.lineas.length} líneas · ${eur(total)} sin IVA`;
    $('#qo-send').disabled = false;
  }

  $('#qo-form').addEventListener('submit', e => {
    e.preventDefault();
    const ref = $('#qo-ref').value.trim(), qty = Math.max(1, parseInt($('#qo-qty').value, 10) || 1);
    if (!ref) return;
    anadir([[ref, qty]]); $('#qo-ref').value = ''; $('#qo-qty').value = 1; $('#qo-ref').focus();
  });
  $('#qo-parse').addEventListener('click', () => {
    const pares = $('#qo-paste').value.split(/\n+/).map(l => l.trim()).filter(Boolean)
      .map(l => l.split(/[;\t,]+|\s{2,}/)).filter(p => p[0] && !/^referencia$/i.test(p[0])).map(p => [p[0].trim(), Math.max(1, parseInt(p[1], 10) || 1)]);
    if (pares.length) { anadir(pares); $('#qo-paste').value = ''; }
  });
  $('#qo-body').addEventListener('input', e => { if (e.target.matches('.qo-q')) { S.lineas[+e.target.dataset.i].qty = Math.max(1, parseInt(e.target.value, 10) || 1); pintar(); } });
  $('#qo-body').addEventListener('click', e => { const b = e.target.closest('[data-del]'); if (b) { S.lineas.splice(+b.dataset.del, 1); pintar(); } });
  $('#qo-send').addEventListener('click', async () => {
    const btn = $('#qo-send'); btn.disabled = true; btn.textContent = 'Pasando a la cesta…';
    try {
      for (const l of S.lineas) await api('cart/add-item', { method: 'POST', body: JSON.stringify({ id: l.id, quantity: l.qty }) });
      location.href = C.cesta;
    } catch (e) { msg(e.message); btn.disabled = false; btn.textContent = 'Pasar a la cesta'; }
  });
})();
