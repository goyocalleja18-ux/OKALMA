// Prueba de envíos: portes por debajo de 100 €, gratis desde 100 €, islas solo recogida; aviso en la cesta.
const { chromium, B, OUT, ok } = require('./comun');
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage(); const errors = []; page.on('pageerror', e => errors.push(e.message));
  await page.goto(B + '/tienda/');
  const nonce = await page.evaluate(() => window.OKALMA.storeNonce);
  const api = async (path, data) => (await ctx.request.post(B + '/wp-json/wc/store/v1/' + path, { data, headers: { Nonce: nonce } })).json();
  const id = async sku => (await (await ctx.request.get(B + '/wp-json/wc/store/v1/products?sku=' + sku)).json())[0].id;
  const rates = c => c.shipping_rates[0].shipping_rates.map(r => `${r.name}=${(r.price / 100 + r.taxes / 100).toFixed(2)}`);
  const dir = (state, postcode) => api('cart/update-customer', { shipping_address: { first_name: 'A', last_name: 'B', address_1: 'C/ 1', city: 'X', state, postcode, country: 'ES' }, billing_address: { first_name: 'A', last_name: 'B', address_1: 'C/ 1', city: 'X', state, postcode, country: 'ES', email: 'a@ejemplo.test' } });

  await api('cart/add-item', { id: await id('HMA-0560'), quantity: 2 }); // 2 × 16,82 €
  let c = await dir('B', '08191');
  console.log('  cesta ' + (c.totals.total_items / 100 + c.totals.total_items_tax / 100).toFixed(2) + ' € → ' + rates(c).join(', '));
  ok(rates(c).includes('Envío a domicilio=8.00') && !rates(c).some(r => r.startsWith('Envío gratis')), 'menos de 100 €: 8,00 € de portes');
  ok(rates(c).includes('Recogida en tienda (gratis)=0.00'), 'recogida en tienda gratis');
  await page.goto(B + '/cesta/'); await page.waitForSelector('.free-ship b');
  ok(/Te faltan/.test(await page.textContent('.free-ship')), 'aviso en la cesta: "Te faltan … para el envío gratis"');
  await page.screenshot({ path: OUT + '09-cesta-envio.png' });

  await api('cart/add-item', { id: await id('EPO-7722'), quantity: 1 }); // + 131,89 €
  c = await dir('B', '08191');
  console.log('  cesta ' + (c.totals.total_items / 100 + c.totals.total_items_tax / 100).toFixed(2) + ' € → ' + rates(c).join(', '));
  ok(rates(c).includes('Envío gratis=0.00') && !rates(c).some(r => r.startsWith('Envío a domicilio')), 'desde 100 €: envío gratis (y desaparecen los portes)');
  await page.goto(B + '/cesta/'); await page.waitForSelector('.free-ship.is-ok');
  ok(true, 'aviso en la cesta: envío gratis');

  c = await dir('PM', '07001');
  console.log('  Baleares → ' + rates(c).join(', '));
  ok(rates(c).length === 1 && rates(c)[0].startsWith('Recogida'), 'Baleares: solo recogida en tienda');

  console.log('Pedido por teléfono');
  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', process.env.OKALMA_ADMIN_PASS || 'okalma-admin'); await page.click('#wp-submit');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-telefono');
  await page.fill('#tf-cliente-q', 'Vallès'); await page.waitForSelector('#tf-clientes button[data-i]'); await page.keyboard.press('Enter');
  await page.fill('#tf-art-q', 'HMA-0560'); await page.waitForSelector('#tf-arts button[data-i]'); await page.keyboard.press('Enter');
  await page.check('input[name="tf-entrega"][value="reparto"]');
  const tot = await page.textContent('#tf-total'), por = await page.textContent('#tf-portes-imp');
  console.log('  pantalla: portes ' + por + ' · total ' + tot);
  ok(/8,00/.test(por) && /24,82/.test(tot), 'la pantalla suma 8,00 € de portes (16,82 + 8,00 = 24,82 €)');
  await page.screenshot({ path: OUT + '10-telefono-portes.png', fullPage: true });
  await page.uncheck('input[name="tf-avisar"], #tf-avisar').catch(() => {});
  await page.click('#tf-crear'); await page.waitForSelector('#tf-done:not([hidden])');
  const done = await page.textContent('#tf-done'); console.log('  ' + done.trim().split('\n')[0]);
  ok(/24,82/.test(done), 'pedido creado con portes: 24,82 €');
  console.log(errors.length ? 'Errores JS: ' + errors.join(' | ') : 'Sin errores de JavaScript');
  await browser.close();
})().catch(e => { console.error(e.message); process.exit(1); });
