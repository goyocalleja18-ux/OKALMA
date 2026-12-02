// La web recién instalada, SIN artículos ni alquiler conectados: todo debe cargar y explicar qué falta.
const { chromium, B, OUT, ok } = require('./comun');
(async () => {
  const browser = await chromium.launch();
  const errors = [];
  for (const [w, h, sufijo] of [[1366, 900, ''], [390, 844, '-movil']]) {
    const page = await browser.newPage({ viewport: { width: w, height: h } });
    page.on('pageerror', e => errors.push(e.message));
    console.log(`Web vacía ${w}px`);
    for (const [ruta, nombre] of [['/', 'portada'], ['/tienda/', 'tienda'], ['/seguimiento/', 'seguimiento'], ['/cesta/', 'cesta'], ['/mi-cuenta/', 'mi cuenta'], ['/familia/fijacion/', 'familia']]) {
      const r = await page.goto(B + ruta);
      ok(r.status() < 400, `${nombre} responde (${r.status()})`);
      const texto = await page.textContent('body');
      ok(!/Fatal error|Warning:|Parse error/.test(texto), `${nombre} sin errores de PHP`);
      const ancho = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      ok(ancho <= 1, `${nombre} sin desbordar el ancho`);
    }
    await page.goto(B + '/');
    ok(/se mostrará aquí en cuanto el conector/.test(await page.textContent('#alquiler')), 'alquiler: explica que falta conectar SQL Pyme y da el teléfono');
    await page.screenshot({ path: OUT + `00-vacia-portada${sufijo}.png`, fullPage: false });
    await page.goto(B + '/tienda/');
    ok(/pendiente de sincronizar/i.test(await page.textContent('main')), 'tienda: "Stock pendiente de sincronizar"');
    await page.screenshot({ path: OUT + `00-vacia-tienda${sufijo}.png` });
    await page.goto(B + '/seguimiento/?pedido=12345&dato=a@b.es');
    ok(/no encontramos|no coincide|revisa/i.test(await page.textContent('main')), 'seguimiento: pedido inexistente explicado');
    await page.close();
  }
  console.log(errors.length ? 'Errores JS: ' + errors.join(' | ') : 'Sin errores de JavaScript');
  await browser.close();
  if (errors.length) process.exit(1);
})().catch(e => { console.error(e.message); process.exit(1); });
