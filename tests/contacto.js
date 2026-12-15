// Botones de WhatsApp, teléfono y correo; bloqueo tras intentos fallidos; artículos de SQL Pyme protegidos; correo de prueba.
const { chromium, B, OUT, ok, sinAutoLogin } = require('./comun');
const WA = '34695681627';

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  await sinAutoLogin(ctx);
  const page = await ctx.newPage();

  console.log('WhatsApp');
  for (const ruta of ['/', '/tienda/', '/empresas/', '/seguimiento/']) {
    await page.goto(B + ruta);
    const enlaces = await page.$$eval('a[href*="wa.me"]', as => as.map(a => a.href));
    ok(enlaces.length > 0 && enlaces.every(h => h.startsWith('https://wa.me/' + WA)), `${ruta}: ${enlaces.length} enlaces de WhatsApp al ${WA}`);
    ok(await page.locator('.wa-float').isVisible(), `${ruta}: botón fijo de WhatsApp visible`);
  }
  await page.goto(B + '/');
  ok((await page.$$eval('a[href^="tel:"]', as => as.every(a => a.getAttribute('href') === 'tel:+34931648603'))), 'todos los teléfonos llaman al 93 164 86 03');
  ok(await page.locator('footer a[href="mailto:okalmainfo@gmail.com"]').count() === 1, 'correo de la tienda en el pie');
  await page.screenshot({ path: OUT + 'contacto-portada.png' });

  await page.goto(B + '/tienda/');
  await page.goto(await page.locator('.pname a').first().getAttribute('href'));
  const pd = page.locator('.pd-wa a');
  ok(await pd.isVisible(), 'ficha de producto: botón «Preguntar por WhatsApp»');
  const href = decodeURIComponent(await pd.getAttribute('href'));
  const sku = (await page.locator('.sku').first().textContent().catch(() => '')).trim();
  ok(href.includes('tengo una pregunta sobre este artículo') && (!sku || href.includes(sku)), 'el mensaje lleva el nombre y la referencia del artículo');
  await page.screenshot({ path: OUT + 'contacto-producto.png' });

  const movil = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2 });
  await sinAutoLogin(movil);
  const pm = await movil.newPage();
  await pm.goto(B + '/');
  ok(await pm.locator('.wa-float').isVisible(), 'móvil: botón redondo de WhatsApp');
  const ancho = await pm.evaluate(() => document.documentElement.scrollWidth);
  ok(ancho <= 390, 'móvil: sin desbordar a lo ancho');
  await pm.screenshot({ path: OUT + 'contacto-movil.png' });
  await movil.close();

  console.log('Personal: artículos de SQL Pyme y correos');
  const staff = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  await sinAutoLogin(staff);
  const ps = await staff.newPage();
  await ps.goto(B + '/wp-login.php');
  await ps.fill('#user_login', 'mostrador');
  await ps.fill('#user_pass', process.env.CLAVE_MOSTRADOR || 'Okalma-Mostrador-2026');
  await Promise.all([ps.waitForURL(/okalma-resumen/), ps.click('#wp-submit')]);
  await ps.goto(B + '/wp-admin/edit.php?post_type=product');
  ok(await ps.getByText('Los artículos vienen de SQL Pyme').isVisible(), 'lista de artículos: aviso de que se dan de alta en SQL Pyme');
  ok(await ps.locator('.page-title-action[href*="post-new.php"]').isHidden() && await ps.locator('.page-title-action[href*="product_importer"]').isHidden(), 'sin botones «Añadir nuevo» ni «Importar»');
  await ps.screenshot({ path: OUT + 'productos-aviso.png' });
  await ps.goto(B + '/wp-admin/post-new.php?post_type=product');
  ok(await ps.getByText('se dan de alta en SQL Pyme').isVisible(), 'crear un artículo en la web no está permitido');
  await ps.goto(B + '/wp-admin/edit.php?post_type=product');
  await ps.goto(await ps.locator('#the-list a.row-title').first().getAttribute('href'));
  ok(await ps.locator('#_regular_price').evaluate(e => e.readOnly), 'ficha: el precio no se puede cambiar aquí');
  ok(await ps.locator('#_sku').evaluate(e => e.readOnly), 'ficha: la referencia no se puede cambiar aquí');
  // Contraseña floja para el personal: no se acepta
  await ps.goto(B + '/wp-admin/profile.php');
  await ps.click('.wp-generate-pw');
  await ps.fill('#pass1', 'okalma123');
  if (await ps.locator('.pw-checkbox').isVisible()) await ps.check('.pw-checkbox');
  await Promise.all([ps.waitForLoadState('load'), ps.click('#submit')]);
  ok(await ps.getByText(/al menos 12 caracteres/).waitFor({ timeout: 20000 }).then(() => true, () => false), 'el personal no puede poner una contraseña corta');

  await ps.goto(B + '/wp-admin/admin.php?page=okalma');
  await Promise.all([ps.waitForURL(/correo=/), ps.click('button[name="que"][value="prueba"]')]);
  ok(/Enviado a okalmainfo@gmail\.com/.test(await ps.locator('#correos ~ .notice-success').first().textContent()), 'correo de prueba enviado a la tienda');
  await Promise.all([ps.waitForURL(/correo=/), ps.click('button[name="que"][value="avisos"]')]);
  const aviso = await ps.locator('#correos ~ .notice-success, #correos ~ .notice-warning').first().textContent(); // solo los de Correos, no el de «hay una versión nueva de WordPress»
  ok(/Enviados \d+ correos|ningún pedido/.test(aviso), 'muestra de los avisos al cliente: ' + aviso.trim().split('.')[0]);
  await ps.locator('#correos').scrollIntoViewIfNeeded();
  await ps.screenshot({ path: OUT + 'correos-prueba.png' });
  await staff.close();

  console.log('Seguridad del acceso');
  const intruso = await browser.newContext();
  await sinAutoLogin(intruso);
  const pi = await intruso.newPage();
  for (let i = 0; i < 5; i++) {
    await pi.goto(B + '/wp-login.php');
    await pi.fill('#user_login', i === 1 ? 'no-existe' : 'mostrador');
    await pi.fill('#user_pass', 'probando' + i);
    await Promise.all([pi.waitForLoadState('load'), pi.click('#wp-submit')]);
    if (i < 2) ok(/usuario o la contraseña no son correctos/.test(await pi.locator('#login_error').textContent()), `intento ${i + 1}: el error no dice si el usuario existe`);
  }
  await pi.goto(B + '/wp-login.php');
  await pi.fill('#user_login', 'mostrador');
  await pi.fill('#user_pass', process.env.CLAVE_MOSTRADOR || 'Okalma-Mostrador-2026');
  await Promise.all([pi.waitForLoadState('load'), pi.click('#wp-submit')]);
  ok(/Demasiados intentos/.test(await pi.locator('#login_error').textContent()), 'tras 5 fallos, ni con la contraseña buena se entra durante 15 minutos');
  await pi.screenshot({ path: OUT + 'seguridad-bloqueo.png' });
  await intruso.close();

  await browser.close();
  console.log('Contacto y seguridad: todo correcto');
})().catch(e => { console.error(e); process.exit(1); });
