/* Web OKALMA: menú, horario, cookies, Asistente Técnico, formularios y calendario de alquiler.
   Los datos llegan de WooCommerce (Store API) y del plugin OKALMA Core (okalma/v1). */
(() => {
  'use strict';
  const C = window.OKALMA || {};
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const RM = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const IVA = Number(C.iva ?? 0.21);
  const fmt = n => n.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const norm = s => String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const store = {
    get(k, d) { try { const v = localStorage.getItem(k); return v ? JSON.parse(v) : d; } catch (e) { return d; } },
    set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) {} }
  };
  const icon = p => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${p}</svg>`;
  const ICO = {
    cart: '<path d="M2.5 3.5h3l2.4 11.2a1.5 1.5 0 0 0 1.5 1.3h8.4a1.5 1.5 0 0 0 1.5-1.2L21 7.5H6.4"/><circle cx="9.5" cy="20" r="1.3"/><circle cx="17.5" cy="20" r="1.3"/>',
    box: '<path d="M3 7l9-4 9 4v10l-9 4-9-4z"/><path d="M3 7l9 4 9-4M12 11v10"/>',
    check: '<path d="M4.5 12.5l5 5L19.5 7"/>',
    arrow: '<path d="M5 12h14M13 6l6 6-6 6"/>'
  };
  const scrollToEl = el => el && el.scrollIntoView({ behavior: RM ? 'auto' : 'smooth', block: 'start' });

  let toastT;
  function toast(msg) {
    const t = $('#toast'); if (!t) return;
    t.textContent = msg; t.hidden = false;
    clearTimeout(toastT); toastT = setTimeout(() => { t.hidden = true; }, 3600);
  }

  /* ---------- Horario (hora de Madrid) ---------- */
  function madridNow() {
    const parts = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Madrid', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false, weekday: 'short' }).formatToParts(new Date());
    const g = t => (parts.find(x => x.type === t) || {}).value;
    return { date: `${g('year')}-${g('month')}-${g('day')}`, min: (+g('hour') % 24) * 60 + +g('minute'), wd: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(g('weekday')) };
  }
  function renderOpen() {
    const n = madridNow(), fest = (C.festivos || []).includes(n.date), wk = n.wd >= 1 && n.wd <= 5 && !fest, m = n.min;
    let open = false, txt;
    if (wk && m >= 480 && m < 780) { open = true; txt = 'Abierto ahora · hasta las 13:00'; }
    else if (wk && m >= 900 && m < 1140) { open = true; txt = 'Abierto ahora · hasta las 19:00'; }
    else if (wk && m < 480) txt = 'Cerrado · abre hoy a las 08:00';
    else if (wk && m >= 780 && m < 900) txt = 'Cerrado a mediodía · abre a las 15:00';
    else txt = n.wd === 5 || n.wd === 6 || n.wd === 0 ? 'Cerrado · abre el lunes a las 08:00' : 'Cerrado · abre mañana a las 08:00';
    $$('[data-open-state]').forEach(el => { el.textContent = txt; el.classList.toggle('is-open', open); el.classList.toggle('is-closed', !open); });
    const h = $('#hours');
    if (h) {
      const today = (n.wd + 6) % 7;
      h.innerHTML = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'].map((d, i) => `<tr class="${i === today ? 'today' : ''}"><td>${d}</td><td>${i < 5 ? '08:00 – 13:00 · 15:00 – 19:00' : 'Cerrado'}</td></tr>`).join('');
    }
  }

  /* ---------- Cesta (Store API de WooCommerce) ---------- */
  async function addToCart(id, quantity) {
    const r = await fetch(C.rest + 'wc/store/v1/cart/add-item', {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Nonce: C.storeNonce },
      body: JSON.stringify({ id, quantity })
    });
    const data = await r.json();
    if (!r.ok) throw new Error(data.message ? data.message.replace(/<[^>]+>/g, '') : 'No se pudo añadir.');
    const count = $('#cart-count'); if (count) { count.textContent = data.items_count; count.classList.remove('bump'); void count.offsetWidth; count.classList.add('bump'); }
    return data;
  }

  /* ---------- Asistente Técnico ---------- */
  let RECETAS = null;
  async function recetas() {
    if (!RECETAS) RECETAS = await fetch(C.assets + 'asistente.json').then(r => r.json());
    return RECETAS;
  }
  function matchRecipe(list, q) {
    const n = ' ' + norm(q) + ' ';
    let best = null, score = 0;
    list.forEach(r => {
      let s = 0;
      r.s.forEach(k => { if (n.includes(k)) s += 3; });
      r.w.forEach(k => { if (n.includes(k)) s += 1; });
      if (s > score) { score = s; best = r; }
    });
    return score >= 2 ? best : null;
  }
  async function productsBySku(skus) {
    if (!skus.length) return [];
    const r = await fetch(C.rest + 'wc/store/v1/products?per_page=50&sku=' + encodeURIComponent(skus.join(',')), { credentials: 'same-origin' });
    return r.ok ? r.json() : [];
  }
  const storePrice = p => +p.prices.price / 10 ** p.prices.currency_minor_unit;
  function card(p, qty, alt) {
    const img = p.images && p.images[0] ? `<img src="${esc(p.images[0].thumbnail || p.images[0].src)}" alt="" loading="lazy">` : icon(ICO.box);
    const cat = p.categories && p.categories[0] ? p.categories[0].name : '';
    const action = p.is_in_stock
      ? `<button type="button" class="btn btn-orange btn-block" data-add="${p.id}" data-qty="${qty}">${qty > 1 ? `Añadir ×${qty}` : 'Añadir a la cesta'}</button>`
      : `<a class="btn btn-ghost btn-block" href="#mostrador" data-express="${esc(p.name + ' · ' + p.sku)}">Sin stock · te lo buscamos</a>`;
    return `<article class="pcard${alt ? ' is-alt' : ''}"><a class="pimg" href="${esc(p.permalink)}">${img}${alt ? '<span class="palt">Alternativa</span>' : ''}</a>
      <div class="pbody"><span class="pcat">${esc(cat)}</span><h4 class="pname"><a href="${esc(p.permalink)}" style="color:inherit;text-decoration:none">${p.name}</a></h4>
      <div class="price"><b>${fmt(storePrice(p))}</b><small>IVA incl.</small></div>${action}</div></article>`;
  }
  async function ask(q, example) {
    const out = $('#assist-out'); if (!out || !q.trim()) return;
    const data = await recetas();
    const rec = matchRecipe(data.recetas, q);
    const head = `<div class="assist-query"><span class="eyebrow" style="color:var(--orange-text)">Tu consulta</span><p class="q">«${esc(q)}»</p>${example ? '<span class="tag-ex">Ejemplo</span>' : ''}</div>`;
    if (!rec) {
      out.innerHTML = head + `<div class="fallback"><h3>Esto prefiero verlo contigo</h3><p>No tengo una recomendación cerrada para «${esc(q)}». Mándanos los detalles o una foto por el Mostrador Exprés y te contesta una persona del equipo, o llámanos al <b>93 164 86 03</b>.</p><div class="row"><a class="btn btn-orange" href="#mostrador" data-express="${esc(q)}">Enviar al Mostrador Exprés</a></div></div>`;
      return;
    }
    if (!example) { out.innerHTML = '<div class="thinking">Revisando material y stock del almacén de Rubí…</div>'; scrollToEl($('#asistente')); }
    const items = rec.items.filter(([sku]) => sku), alt = (rec.alt || []).filter(([sku]) => sku);
    const prods = await productsBySku([...items, ...alt].map(([sku]) => sku));
    const bySku = Object.fromEntries(prods.map(p => [p.sku, p]));
    const shown = items.filter(([sku]) => bySku[sku]);
    const total = shown.reduce((a, [sku, q2]) => a + storePrice(bySku[sku]) * q2, 0);
    out.innerHTML = head + `<div class="assist-out">
      <article class="advice">
        <div class="advice-who"><span class="advice-mark"><img src="${esc(C.assets)}img/logo-emblema.png" alt="" width="46" height="46"></span><div><b>Mostrador técnico OKALMA</b><small>Criterio de ferretero · material de nuestro almacén</small></div></div>
        <h3>${esc(rec.title)}</h3><p>${esc(rec.intro)}</p>
        <ol class="steps">${rec.steps.map(s => `<li><span>${esc(s)}</span></li>`).join('')}</ol>
        <p class="tip"><b>Consejo de mostrador:</b> ${esc(rec.tip)}</p>
        <div class="advice-foot"><span>¿Tu caso es distinto?</span><a class="link" href="#mostrador" data-express="${esc(q)}">Consúltalo con el mostrador</a></div>
      </article>
      <div class="assist-products">
        <div class="ap-head"><h3>Material recomendado</h3><span class="ap-total">${shown.length} artículos · ${fmt(total)} IVA incl.</span>${shown.length ? `<button class="btn btn-orange" type="button" data-add-all>${icon(ICO.cart)}Añadir todo a la cesta</button>` : ''}</div>
        ${rec.rent ? `<div class="rent-sug"><div><b>Para esto, alquila la máquina</b><span>Consulta fechas libres y reserva desde la web.</span></div><a class="btn btn-orange btn-sm" href="#alquiler">Ver alquiler</a></div>` : ''}
        <div class="pgrid">${shown.map(([sku, q2]) => card(bySku[sku], q2)).join('')}${alt.filter(([sku]) => bySku[sku]).map(([sku, q2]) => card(bySku[sku], q2, true)).join('')}</div>
        ${shown.length < items.length ? '<p class="note" style="margin-top:14px">Algunos artículos de esta recomendación no están ahora en la tienda online. Pregúntanos en el mostrador.</p>' : ''}
      </div></div>`;
  }

  /* ---------- Formularios que llegan al mostrador (plugin OKALMA Core) ---------- */
  async function sendConsulta(form, extra) {
    const msg = $('.form-msg', form), btn = $('button[type=submit]', form);
    msg.textContent = '';
    if (form.querySelector('[name=acepto]') && !form.querySelector('[name=acepto]').checked) { msg.textContent = 'Acepta la política de privacidad para enviar.'; return; }
    const fd = new FormData(form);
    fd.delete('acepto');
    fd.set('tipo', form.dataset.tipo || 'pieza');
    Object.entries(extra || {}).forEach(([k, v]) => fd.set(k, v));
    btn.disabled = true;
    try {
      const r = await fetch(C.rest + 'okalma/v1/consultas', { method: 'POST', body: fd });
      const data = await r.json();
      if (!r.ok) throw new Error(data.message || 'No se pudo enviar. Llámanos al 93 164 86 03.');
      const done = $('.js-done', form);
      if (done) {
        $('.js-fields', form).hidden = true; done.hidden = false;
        const txt = form.dataset.tipo === 'alta'
          ? 'Hemos recibido tu solicitud. La revisamos y te llegará un correo para crear tu contraseña y entrar en tu área de empresa.'
          : form.dataset.tipo === 'lista'
          ? 'Tenemos tu lista. La pasamos a pedido y te confirmamos precio y entrega. Cuando esté, te llegará el número de pedido para seguirlo.'
          : 'Lo tiene ya el equipo del mostrador de Rubí. Te contestamos lo antes posible en horario de tienda. Si es urgente, llama al 93 164 86 03.';
        done.innerHTML = `<div class="done">${icon(ICO.check)}<h3>Recibido · ${esc(data.numero)}</h3><p>${txt}</p></div>`;
      } else {
        toast(`Solicitud ${data.numero} enviada. Te llamamos para confirmarla.`);
      }
      form.reset(); $$('.thumbs', form).forEach(t => { t.innerHTML = ''; });
      return data;
    } catch (e) {
      msg.textContent = e.message;
    } finally { btn.disabled = false; }
  }
  function prefillExpress(text) {
    const ta = $('#mx-desc');
    if (!ta) { location.href = (C.home || '/') + '?busca=' + encodeURIComponent(text || '') + '#mostrador'; return; }
    const f = $('#express-form'); $('.js-fields', f).hidden = false; $('.js-done', f).hidden = true;
    if (text) ta.value = 'Busco: ' + text;
    scrollToEl($('#mostrador'));
    setTimeout(() => ta.focus({ preventScroll: true }), RM ? 0 : 500);
  }

  /* ---------- Alquiler: disponibilidad real ---------- */
  const R = { ref: null, from: null, step: 'start', libres: {} };
  const addDays = (s, n) => { const d = new Date(s + 'T12:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
  const dow = s => new Date(s + 'T12:00:00Z').getUTCDay();
  const isClosed = s => dow(s) % 6 === 0 || (C.festivos || []).includes(s);
  const fmtD = s => new Date(s + 'T12:00:00Z').toLocaleDateString('es-ES', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'UTC' });
  const mondayOf = s => addDays(s, -((dow(s) + 6) % 7));
  async function libres(ref, desde, dias) {
    const r = await fetch(`${C.rest}okalma/v1/alquiler/disponibilidad?ref=${encodeURIComponent(ref)}&desde=${desde}&dias=${dias}`);
    if (!r.ok) throw new Error('Sin datos de disponibilidad');
    return r.json();
  }
  function machineData(btn) { return { ref: btn.dataset.machine, name: btn.dataset.name, price: +btn.dataset.price, dep: +btn.dataset.deposit, units: +btn.dataset.units, media: $('.mach-media', btn).innerHTML }; }
  async function selectMachine(btn) {
    $$('.mach').forEach(b => { const on = b === btn; b.classList.toggle('is-on', on); b.setAttribute('aria-selected', on); });
    const m = machineData(btn);
    R.ref = m.ref; R.m = m; R.step = 'start';
    $('#msum-media').innerHTML = m.media; $('#msum-name').textContent = m.name;
    $('#msum-price').textContent = fmt(m.price * (1 + IVA)); $('#msum-dep').textContent = fmt(m.dep);
    $('#msum-units').textContent = `${m.units} unidad${m.units === 1 ? '' : 'es'} en alquiler`;
    $('#bk-machine').textContent = `${m.name} · ${fmt(m.price * (1 + IVA))}/día IVA incl.`;
    await loadCal();
  }
  async function loadCal() {
    const today = madridNow().date;
    if (!R.from) R.from = mondayOf(today);
    try { const d = await libres(R.ref, R.from, 35); R.libres = d.dias; } catch (e) { R.libres = {}; }
    renderCal(); renderSum();
  }
  function renderCal() {
    const today = madridNow().date, base = mondayOf(today), start = $('#bk-start').value, end = $('#bk-end').value, m = R.m;
    let cells = '';
    for (let i = 0; i < 35; i++) {
      const d = addDays(R.from, i), free = R.libres[d] ?? 0;
      let cls = 'ok', title = `${free} de ${m.units} libres`;
      if (d < today) { cls = 'past'; title = 'Fecha pasada'; }
      else if (isClosed(d)) { cls = 'closed'; title = 'Cerrado'; }
      else if (free <= 0) { cls = 'full'; title = 'Sin unidades libres'; }
      else if (free < m.units) cls = 'low';
      if (start && end && d >= start && d <= end) cls += (d === start || d === end) ? ' edge' : ' in';
      cells += `<button type="button" class="cal-day ${cls}" data-day="${d}" title="${fmtD(d)} · ${title}"${/past|closed|full/.test(cls) ? ' disabled' : ''}>${+d.slice(8)}</button>`;
    }
    const f = d => new Date(d + 'T12:00:00Z').toLocaleDateString('es-ES', { day: 'numeric', month: 'short', timeZone: 'UTC' });
    $('#bk-cal').innerHTML = `<div class="cal-head"><b>${f(R.from)} – ${f(addDays(R.from, 34))}</b><div class="cal-nav"><button type="button" data-cal="-1" aria-label="Semanas anteriores"${R.from <= base ? ' disabled' : ''}>‹</button><button type="button" data-cal="1" aria-label="Semanas siguientes"${R.from >= addDays(base, 56) ? ' disabled' : ''}>›</button></div></div>
      <div class="cal-grid">${['L', 'M', 'X', 'J', 'V', 'S', 'D'].map(x => `<span class="cal-dow">${x}</span>`).join('')}${cells}</div>
      <div class="cal-legend"><span><i style="background:#E6F2E9"></i>Libre</span><span><i style="background:#FCEBCF"></i>Últimas unidades</span><span><i style="background:#FBE1DD"></i>Sin unidades</span><span>${R.step === 'end' ? 'Ahora elige el día de devolución' : 'Pulsa el día de recogida'}</span></div>`;
  }
  function billDays(s, e) { let n = 0; for (let d = s; d < e; d = addDays(d, 1)) if (!isClosed(d)) n++; return Math.max(1, n); }
  function renderSum() {
    const s = $('#bk-start').value, e = $('#bk-end').value, sum = $('#bk-sum'), m = R.m;
    if (!s || !e || e < s) { sum.innerHTML = '<p class="note">Elige en el calendario el día de recogida y el de devolución.</p>'; $('#bk-add').disabled = true; return; }
    for (let d = s; d <= e; d = addDays(d, 1)) {
      if (!isClosed(d) && (R.libres[d] ?? 1) <= 0) {
        sum.innerHTML = `<div class="bk-err"><span>No queda ninguna unidad libre el ${fmtD(d)}. Elige otras fechas.</span></div>`;
        $('#bk-add').disabled = true; return;
      }
    }
    const days = billDays(s, e), gross = days * m.price, disc = days >= 5 ? gross * 0.15 : 0, k = 1 + IVA;
    sum.innerHTML = `<div class="bk-row"><span>Recogida</span><span>${fmtD(s)}</span></div><div class="bk-row"><span>Devolución</span><span>${fmtD(e)}</span></div>
      <div class="bk-row"><span>Días facturables (L–V)</span><span>${days}</span></div>${disc ? `<div class="bk-row disc"><span>Descuento desde 5 días (−15 %)</span><span>−${fmt(disc * k)}</span></div>` : ''}
      <div class="bk-row"><span>Fianza (se devuelve)</span><span>${fmt(m.dep)}</span></div><div class="bk-total"><span>Total IVA incl.</span><b>${fmt((gross - disc) * k)}</b></div>`;
    $('#bk-add').disabled = false;
  }
  function pickDay(d) {
    const s = $('#bk-start').value;
    if (R.step === 'start' || !s || d < s) { $('#bk-start').value = d; $('#bk-end').value = d; R.step = 'end'; }
    else { $('#bk-end').value = d; R.step = 'start'; }
    renderCal(); renderSum();
  }
  async function machineAvailability() {
    const today = madridNow().date;
    for (const btn of $$('.mach')) {
      try {
        const d = await libres(btn.dataset.machine, today, 60);
        const next = Object.keys(d.dias).find(k => !isClosed(k) && d.dias[k] > 0);
        const chip = $('[data-avail]', btn);
        if (!next) { chip.className = 'avail no'; chip.textContent = 'Sin disponibilidad'; }
        else if (next <= addDays(today, 3)) { chip.className = 'avail ok'; chip.textContent = 'Disponible'; }
        else { chip.className = 'avail low'; chip.textContent = 'Libre desde ' + fmtD(next); }
      } catch (e) { $('[data-avail]', btn).textContent = ''; }
    }
  }

  /* ---------- Eventos ---------- */
  document.addEventListener('click', async e => {
    const c = s => e.target.closest(s);
    let el;
    if ((el = c('[data-express]'))) { e.preventDefault(); prefillExpress(el.dataset.express); return; }
    if ((el = c('.chip[data-q]'))) { $('#assist-q').value = el.dataset.q; ask(el.dataset.q); return; }
    if ((el = c('[data-add]'))) {
      el.disabled = true;
      try { await addToCart(+el.dataset.add, +el.dataset.qty || 1); toast('Añadido a la cesta.'); } catch (err) { toast(err.message); }
      el.disabled = false; return;
    }
    if ((el = c('[data-add-all]'))) {
      el.disabled = true; let n = 0;
      for (const b of $$('.assist-products .pcard:not(.is-alt) [data-add]')) { try { await addToCart(+b.dataset.add, +b.dataset.qty || 1); n++; } catch (err) { toast(err.message); } }
      if (n) toast(`Añadidos ${n} artículos a la cesta.`);
      el.disabled = false; return;
    }
    if ((el = c('.mach'))) { selectMachine(el); return; }
    if ((el = c('[data-day]'))) { pickDay(el.dataset.day); return; }
    if ((el = c('[data-cal]'))) { R.from = addDays(R.from, 28 * +el.dataset.cal); loadCal(); return; }
    if ((el = c('[data-copy]'))) { try { await navigator.clipboard.writeText(el.dataset.copy); toast('Copiado: ' + el.dataset.copy); } catch (err) { toast(el.dataset.copy); } return; }
    if ((el = c('#btn-mega'))) { const open = $('#mega').hidden; $('#mega').hidden = !open; el.setAttribute('aria-expanded', open); return; }
    if ((el = c('#btn-burger'))) { const open = !$('#mainnav').classList.contains('is-open'); $('#mainnav').classList.toggle('is-open', open); el.setAttribute('aria-expanded', open); return; }
    if ((el = c('[data-cookie]'))) { store.set('okalma-cookies', { an: el.dataset.cookie === 'accept', mk: el.dataset.cookie === 'accept', t: Date.now() }); $('#cookies').hidden = true; measure(); return; }
    if ((el = c('[data-cookie-config]'))) { $('#cookies').hidden = false; measure(); return; }
    if ((el = c('[data-focus-assist]'))) { setTimeout(() => $('#assist-q') && $('#assist-q').focus({ preventScroll: true }), RM ? 0 : 450); }
    if (!c('#mega') && !c('#btn-mega') && $('#mega') && !$('#mega').hidden) { $('#mega').hidden = true; $('#btn-mega').setAttribute('aria-expanded', 'false'); }
  });
  /* Recuadro de acceso de empresa: se abre desde la pestaña «Empresas y profesionales» y los botones con data-acceso. */
  const dlg = $('#acceso-empresa');
  document.addEventListener('click', e => {
    const a = e.target.closest('[data-acceso]');
    if (a && dlg && typeof dlg.showModal === 'function') { e.preventDefault(); dlg.showModal(); const u = $('input[name=usuario]', dlg); if (u) u.focus(); return; }
    if (dlg && dlg.open && e.target.closest('[data-cerrar]')) { dlg.close(); return; }
    if (dlg && dlg.open && e.target === dlg) { const r = dlg.getBoundingClientRect(); if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) dlg.close(); }
  });

  document.addEventListener('submit', async e => {
    const f = e.target;
    if (f.id === 'assist-form') { e.preventDefault(); ask($('#assist-q').value); return; }
    if (f.id === 'booking') {
      e.preventDefault();
      const phone = $('#bk-phone').value.trim(), name = $('#bk-name').value.trim();
      if (phone.length < 6) { $('.form-msg', f).textContent = 'Déjanos un teléfono para confirmar la reserva.'; return; }
      const ok = await sendConsulta(f, { maquina: R.ref, desde: $('#bk-start').value, hasta: $('#bk-end').value, contacto: phone, nombre: name, via: 'Llamada', busca: '' });
      if (ok) { $('#bk-start').value = ''; $('#bk-end').value = ''; loadCal(); machineAvailability(); }
      return;
    }
    if (f.matches('form[data-tipo]')) { e.preventDefault(); sendConsulta(f); }
  });
  document.addEventListener('change', e => {
    const t = e.target;
    if (t.matches('input[type=file][data-thumbs]')) {
      const files = [...t.files].slice(0, 4);
      $('#' + t.dataset.thumbs).innerHTML = files.map(f => `<div class="thumb">${/^image\//.test(f.type) ? `<img src="${URL.createObjectURL(f)}" alt="">` : esc(f.name)}</div>`).join('');
    }
    if (t.id === 'bk-start' || t.id === 'bk-end') { R.step = 'start'; renderCal(); renderSum(); }
  });
  document.addEventListener('keydown', e => { if (e.key === 'Escape' && $('#mega') && !$('#mega').hidden) { $('#mega').hidden = true; } });
  // Añadir a la cesta desde los listados de WooCommerce (su propio script): aviso al terminar
  if (window.jQuery) window.jQuery(document.body).on('added_to_cart', () => toast('Añadido a la cesta.'));

  function measure() {
    const r = document.documentElement, h = $('#site-header'), ck = $('#cookies');
    if (h) r.style.setProperty('--hdr-h', h.offsetHeight + 'px');
    r.style.setProperty('--cookie-h', ck && !ck.hidden ? ck.offsetHeight + 'px' : '0px');
  }
  const totop = $('#totop');
  if (totop) {
    addEventListener('scroll', () => totop.classList.toggle('is-on', scrollY > 700), { passive: true });
    totop.addEventListener('click', () => scrollTo({ top: 0, behavior: RM ? 'auto' : 'smooth' }));
  }
  addEventListener('resize', measure);

  /* ---------- Arranque ---------- */
  renderOpen(); setInterval(renderOpen, 60000);
  if (!store.get('okalma-cookies', null) && $('#cookies')) $('#cookies').hidden = false;
  measure();
  (async () => {
    const chips = $('#assist-chips');
    if (chips) {
      const data = await recetas();
      chips.insertAdjacentHTML('beforeend', data.chips.map(q => `<button type="button" class="chip" data-q="${esc(q)}">${esc(q)}</button>`).join(''));
      $('#assist-q').value = data.chips[0];
      ask(data.chips[0], true);
    }
  })();
  const busca = new URLSearchParams(location.search).get('busca');
  if (busca !== null && $('#mx-desc')) prefillExpress(busca);
  const first = $('.mach.is-on'); if (first) { selectMachine(first); machineAvailability(); }

  /* ---------- Cesta y pago: cuánto falta para el envío gratis ---------- */
  (function envioGratis() {
    const caja = $('.wp-block-woocommerce-cart, .wp-block-woocommerce-checkout');
    const data = window.wp && window.wp.data;
    const minimo = Number(C.envioGratis) || 0;
    if (!caja || !data || !minimo) return;
    const aviso = document.createElement('div');
    aviso.className = 'free-ship'; aviso.setAttribute('role', 'status');
    caja.parentNode.insertBefore(aviso, caja);
    let ultimo = null;
    const pintar = () => {
      const store = data.select('wc/store/cart');
      if (!store) return;
      const t = store.getCartTotals();
      if (!t || t.total_items === undefined) return;
      const dec = Math.pow(10, t.currency_minor_unit || 2);
      const importe = (Number(t.total_items) + Number(t.total_items_tax)) / dec;
      if (importe === ultimo) return; ultimo = importe;
      const falta = minimo - importe;
      const eur = n => n.toLocaleString('es-ES', { style: 'currency', currency: 'EUR' });
      aviso.hidden = importe <= 0;
      aviso.classList.toggle('is-ok', falta <= 0);
      aviso.innerHTML = falta > 0
        ? `<b>Te faltan ${eur(falta)} para el envío gratis</b><span>Envíos solo a la península: ${eur(Number(C.portes) || 0)} de portes por debajo de ${eur(minimo)}. La recogida en tienda siempre es gratis.</span><i style="--p:${Math.min(100, importe / minimo * 100).toFixed(0)}%"></i>`
        : `<b>Tu pedido tiene envío gratis a la península</b><span>También puedes recogerlo gratis en la tienda de Rubí.</span><i style="--p:100%"></i>`;
    };
    data.subscribe(pintar); pintar();
  })();
})();
