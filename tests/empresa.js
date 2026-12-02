// Área de empresa: acceso desde la pestaña, panel, documentos, pedido rápido, precios de tarifa y pago a cuenta.
const { chromium, B, OUT, ok, sinAutoLogin } = require('./comun');
(async () => {
  const browser = await chromium.launch(); const errors = [];
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 }, locale: 'es-ES' }); await sinAutoLogin(ctx);
  const p = await ctx.newPage(); p.setDefaultTimeout(60000); p.on('pageerror', e => errors.push(e.message)); p.on('dialog', d => d.accept());

  console.log('Particulares');
  await p.goto(B + '/');
  ok(/Particulares/i.test(await p.locator('.mode-tab.is-on').innerText()), 'la portada abre en «Particulares»');
  const pParticular = await p.locator('li.product .price, .pcard .price').first().innerText().catch(() => '');

  console.log('Acceso de empresa');
  await p.click('.mode-tab[data-mode="b2b"]');
  await p.waitForSelector('#acceso-empresa[open]');
  ok(true, 'la pestaña «Empresas y profesionales» abre el recuadro de acceso');
  await p.fill('#acceso-empresa input[name=usuario]', 'reformas'); await p.fill('#acceso-empresa input[name=clave]', 'cliente-prueba');
  await p.click('#acceso-empresa button[type=submit]'); await p.waitForURL(/panel-empresa/);
  ok(true, 'entra directo al Panel de empresa');
  const panel = await p.textContent('.b2b-panel');
  ok(/Reformas Vallès/.test(panel) && /Tarifa B/.test(panel) && /Riesgo disponible/i.test(panel), 'panel con cliente, tarifa y riesgo');
  ok(await p.locator('.b2b-ribbon').count() === 1, 'cinta azul del área de empresa en la cabecera');
  await p.screenshot({ path: OUT + '20-panel-empresa.png', fullPage: true });

  console.log('Documentos y alquileres');
  await p.goto(B + '/mi-cuenta/facturas/');
  ok(await p.locator('.b2b-tbl tbody tr').count() >= 3, 'lista de facturas');
  await p.locator('.b2b-tbl a:has-text("Ver")').first().click(); await p.waitForSelector('.b2b-doc');
  ok(/Factura/i.test(await p.textContent('.b2b-doc-head')), 'copia imprimible de la factura');
  await p.goto(B + '/mi-cuenta/albaranes/'); await p.locator('.b2b-tbl a:has-text("Ver")').first().click(); await p.waitForSelector('.b2b-doc');
  ok(await p.locator('.b2b-doc tbody tr').count() >= 2, 'albarán con sus líneas');
  await p.goto(B + '/mi-cuenta/alquileres/');
  ok(/Martillo demoledor/i.test(await p.textContent('.b2b-panel')), 've la máquina que tiene alquilada');

  console.log('Pedido rápido y precios');
  await p.goto(B + '/mi-cuenta/pedido-rapido/');
  await p.click('.b2b-paste summary'); await p.fill('#qo-paste', 'TOR-2105;200\nFIJ-1110;12\nNOEXISTE;1'); await p.click('#qo-parse');
  await p.waitForFunction(() => document.querySelectorAll('#qo-body tr:not(.empty)').length === 2);
  ok(/NOEXISTE/.test(await p.textContent('#qo-msg')), 'avisa de la referencia que no está en la tienda');
  await p.click('#qo-send'); await p.waitForURL(/cesta/);
  ok(true, 'las líneas pasan a la cesta');
  await p.goto(B + '/tienda/');
  ok(/sin IVA/.test(await p.locator('li.product .price').first().innerText()), 'en la tienda ve precios sin IVA de su tarifa');
  await p.goto(B + '/finalizar-compra/');
  await p.waitForSelector('text=A cuenta', { timeout: 60000 });
  ok(true, 'en el pago puede elegir «A cuenta»');
  await p.screenshot({ path: OUT + '21-pago-a-cuenta.png', fullPage: true });

  console.log('Alta de empresa');
  await ctx.clearCookies(); await sinAutoLogin(ctx);
  await p.goto(B + '/empresas/');
  await p.fill('#al-emp', 'Montajes Prueba SL'); await p.fill('#al-nif', 'B11112222'); await p.fill('#al-nom', 'Laia'); await p.fill('#al-mail', 'alta@ejemplo.test');
  await p.check('#alta input[name=acepto]'); await p.click('#alta button[type=submit]');
  await p.waitForSelector('#alta .js-done:not([hidden])');
  ok(true, 'la solicitud de alta llega al Mostrador Exprés');

  console.log(errors.length ? 'Errores JS: ' + errors.join(' | ') : 'Sin errores de JavaScript');
  await browser.close();
  if (errors.length) process.exit(1);
})().catch(e => { console.error(e.message); process.exit(1); });
