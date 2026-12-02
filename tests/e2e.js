// Prueba de punta a punta: pedido por teléfono -> almacén -> seguimiento del cliente.
const { chromium, B, OUT, ok, sinAutoLogin } = require('./comun');
// Espera a que el servidor conteste a un POST del tablero (la web puede ir lenta).
const respuesta = (page, ruta) => page.waitForResponse(r => r.request().method() === 'POST' && decodeURIComponent(r.url()).includes(ruta));
(async () => {
  const browser = await chromium.launch();
  const errors = [];
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage(); page.setDefaultTimeout(60000);
  page.on('pageerror', e => errors.push(e.message));
  page.on('dialog', d => d.accept());

  console.log('Portada y tienda');
  await page.goto(B + '/');
  ok(await page.locator('.track-band').count() === 1, 'franja "¿Dónde está mi pedido?" en portada');
  ok(await page.locator('#machines .mach').count() === 6, '6 máquinas de alquiler');
  await page.waitForFunction(() => [...document.querySelectorAll('[data-avail]')].every(e => !/Consultando/.test(e.textContent)), null, { timeout: 60000 });
  await page.screenshot({ path: OUT + '01-portada.png' });
  await page.goto(B + '/tienda/');
  ok(await page.locator('li.product').count() >= 24, 'tienda con artículos sincronizados');

  console.log('Pedido por teléfono');
  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', process.env.OKALMA_ADMIN_PASS || 'okalma-admin'); await page.click('#wp-submit');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-telefono');
  await page.fill('#tf-cliente-q', 'Vallès');
  await page.waitForSelector('#tf-clientes button[data-i]'); await page.keyboard.press('Enter');
  ok(/Reformas Vallès/.test(await page.textContent('#tf-cliente-sel')), 'cliente encontrado por nombre de empresa');
  for (const q of ['FIJ-1052', 'taladro percutor']) {
    await page.fill('#tf-art-q', q);
    await page.waitForSelector('#tf-arts button[data-i]'); await page.keyboard.press('Enter');
  }
  await page.click('.ok-libre summary');
  await page.fill('#tf-l-nombre', 'Rodamiento 6205-2RS');
  await page.fill('#tf-l-cant', '4');
  await page.fill('#tf-l-precio', '3.50');
  await page.click('#tf-l-add');
  ok(await page.locator('#tf-lineas tr[data-key]').count() === 3, '3 líneas (2 de catálogo + 1 fuera de catálogo)');
  await page.check('input[name="tf-entrega"][value="reparto"]');
  await page.fill('#tf-notas', 'Entregar en la obra de C/ Major. Pregunta por Marc.');
  await page.screenshot({ path: OUT + '02-pedido-telefono.png', fullPage: true });
  await page.click('#tf-crear');
  await page.waitForSelector('#tf-done:not([hidden])');
  const done = await page.textContent('#tf-done');
  const num = (done.match(/(\d+)/) || [])[1];
  ok(num, 'pedido creado nº ' + num);
  await page.screenshot({ path: OUT + '03-pedido-creado.png' });

  console.log('Almacén');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-almacen');
  const card = page.locator(`.ok-card:has-text("${num}")`).first();
  await card.waitFor();
  await card.locator('.ok-head, h3, header').first().click().catch(() => card.click());
  await page.screenshot({ path: OUT + '04-almacen.png' });
  for (const [estado, txt] of [['preparando', 'Empezar'], ['preparado', 'preparado'], ['en-reparto', 'reparto']]) {
    const c = page.locator(`.ok-card[data-id]:has-text("${num}")`).first();
    if (!(await c.locator('[data-estado]').count())) await c.click();
    if (estado === 'preparado') {
      const n = await c.locator('[data-linea]').count();
      for (let i = 0; i < n; i++) await Promise.all([respuesta(page, '/linea'), c.locator('[data-linea]').nth(i).check()]);
    }
    await Promise.all([respuesta(page, '/estado'), c.locator(`[data-estado="${estado}"]`).click()]);
    console.log('  → ' + estado);
  }
  await page.screenshot({ path: OUT + '05-almacen-reparto.png' });
  await page.goto(B + '/wp-admin/admin.php?page=okalma-almacen&imprimir=' + num);
  ok(/Rodamiento/.test(await page.textContent('body')), 'hoja de preparación imprimible');
  await page.screenshot({ path: OUT + '06-hoja.png', fullPage: true });

  console.log('Panel del personal');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-resumen');
  ok(/Resumen del día/.test(await page.textContent('h1')) && (await page.locator('.ok-kpi').count()) === 5, 'Resumen del día con los pedidos por estado');
  ok(await page.locator(`.ok-table a:has-text("${num}")`).count() >= 1, 'el pedido aparece en «Últimos pedidos»');
  await page.screenshot({ path: OUT + '06b-resumen.png', fullPage: true });
  await page.goto(B + '/wp-admin/admin.php?page=okalma-alquileres');
  ok((await page.locator('.ok-cal tbody tr').count()) === 6, 'Alquileres: calendario de las 6 máquinas');
  await page.screenshot({ path: OUT + '06c-alquileres.png', fullPage: true });
  await page.goto(B + '/wp-admin/admin.php?page=wc-orders&action=edit&id=' + num);
  ok(await page.locator('#okalma_pedido .trk-steps, #okalma_pedido li').count() > 0, 'ficha del pedido con la caja OKALMA y su seguimiento');

  console.log('Seguimiento del cliente (sin cuenta)');
  const pub = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  await sinAutoLogin(pub);
  const p2 = await pub.newPage(); p2.setDefaultTimeout(60000); p2.on('pageerror', e => errors.push(e.message));
  await p2.goto(B + '/seguimiento/');
  await p2.fill('input[name="pedido"]', num); await p2.fill('input[name="dato"]', 'obras@ejemplo.test');
  await p2.locator('form.trk-form [type=submit], form.trk-form button').first().click();
  await p2.waitForLoadState();
  const t = await p2.textContent('body');
  ok(/En reparto/i.test(t), 'el cliente ve "En reparto" con número + correo');
  await p2.screenshot({ path: OUT + '07-seguimiento-movil.png', fullPage: true });
  await p2.goto(B + `/seguimiento/?pedido=${num}&dato=000000`);
  ok(!/En reparto/i.test(await p2.textContent('main')), 'con un dato incorrecto no enseña el pedido');

  console.log('Mi cuenta del cliente');
  const ctx3 = await browser.newContext({ viewport: { width: 1366, height: 900 } }); await sinAutoLogin(ctx3);
  const p3 = await ctx3.newPage(); p3.setDefaultTimeout(60000);
  await p3.goto(B + '/mi-cuenta/');
  await p3.fill('#username', 'reformas'); await p3.fill('#password', 'cliente-prueba'); await p3.click('button[name="login"]');
  await p3.goto(B + '/mi-cuenta/orders/').catch(() => {});
  if (!(await p3.locator('.okalma-seguimiento').count())) await p3.click('text=Mis pedidos');
  ok(await p3.locator('a.okalma-seguimiento').count() >= 1, 'botón "Ver por dónde va" en Mis pedidos');
  await p3.screenshot({ path: OUT + '08-mis-pedidos.png' });
  await p3.locator('a.okalma-seguimiento').first().click();
  await p3.waitForLoadState();
  ok(/En reparto/i.test(await p3.textContent('body')), 'el botón abre el seguimiento del pedido');

  console.log('Entregado');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-almacen');
  const c = page.locator(`.ok-card[data-id]:has-text("${num}")`).first();
  if (!(await c.locator('[data-estado]').count())) await c.click();
  await Promise.all([respuesta(page, '/estado'), c.locator('[data-estado="completed"]').click()]);
  await p3.reload();
  ok(/Entregado/i.test(await p3.textContent('body')), 'el cliente ve "Entregado"');

  console.log(errors.length ? 'Errores JS: ' + errors.join(' | ') : 'Sin errores de JavaScript');
  console.log('PEDIDO=' + num);
  await browser.close();
})().catch(e => { console.error(e.message); process.exit(1); });
