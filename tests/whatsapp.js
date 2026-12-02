// Pedido de WhatsApp de principio a fin, como en la tablet: pegar el mensaje → revisar → preparar con la pistola
// (lecturas de códigos, código nuevo, artículo que no es del pedido) → listo → aviso por WhatsApp.
// Guarda capturas de cada paso en tests/capturas/wa-*.png.
const { chromium, B, OUT, ok, sinAutoLogin } = require('./comun');

const NUEVO = '29' + String(Date.now()).slice(-11); // código que nadie tiene todavía
const MENSAJE = `[10:32, 3/12/2026] Reformas Vallès: Hola buenos días
necesito para mañana a la obra:
- 2 cajas de taco basculante pladur
- 3 brocas multimaterial del 8
- silicona transparente x6
- un nivel de 60
y una cosa que no sé cómo se llama, un tubo de esos de grasa
[10:33, 3/12/2026] Reformas Vallès: ah y 4 guantes de nitrilo
gracias!`;

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1180, height: 820 } });
  await sinAutoLogin(ctx);
  const page = await ctx.newPage();
  const errores = [];
  page.on('pageerror', e => errores.push(e.message));
  const foto = n => page.screenshot({ path: OUT + 'wa-' + n + '.png' });

  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'mostrador');
  await page.fill('#user_pass', process.env.CLAVE_MOSTRADOR || 'Okalma-Mostrador-2026');
  await Promise.all([page.waitForURL(/okalma-resumen/), page.click('#wp-submit')]);

  console.log('1 · Pegar el mensaje');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-whatsapp&pantalla=1');
  await page.fill('#wa-texto', MENSAJE);
  await foto('1-pegar');
  await page.click('#wa-leer');
  await page.locator('.wa-l').first().waitFor();

  console.log('2 · Revisar');
  const nombres = await page.$$eval('.wa-l .wa-main b', bs => bs.map(b => b.textContent));
  ok(nombres.length === 6, `6 artículos leídos del mensaje (${nombres.length})`);
  ok(nombres.some(n => n.includes('Taco basculante')) && nombres.some(n => n.includes('Grasa de litio')), 'reconoce «taco basculante pladur» y «un tubo de esos de grasa»');
  const cant = await page.$$eval('.wa-l [data-cant]', is => is.map(i => +i.value));
  ok(cant[0] === 100 && cant[1] === 3 && cant[2] === 6, '2 cajas de 50 = 100 · 3 brocas · silicona x6');
  ok(/Reformas Vallès SL/.test(await page.locator('#wa-cliente').textContent()), 'reconoce al cliente por el nombre de WhatsApp');
  ok(await page.locator('[name="wa-entrega"][value="reparto"]').isChecked(), '«a la obra» → se lo llevamos');
  ok(await page.locator('#wa-fecha').inputValue() !== '', '«para mañana» → día de entrega puesto');
  await page.locator('#wa-paso2').scrollIntoViewIfNeeded();
  await foto('2-revisar');

  console.log('3 · Crear y preparar');
  await Promise.all([page.waitForURL(/preparar=\d+/), page.click('#wa-preparar')]);
  await page.locator('.pl').first().waitFor();
  const id = +new URL(page.url()).searchParams.get('preparar');
  ok(id > 0, 'pedido creado y abierto para preparar: ' + id);
  await page.waitForTimeout(800);
  await foto('3-preparar');

  console.log('4 · Pistola');
  const pistola = async codigo => { await page.keyboard.type(codigo, { delay: 5 }); await page.keyboard.press('Enter'); await page.waitForTimeout(500); };
  for (let i = 0; i < 3; i++) await pistola('8401000023757'); // broca multimaterial Ø 8
  await page.waitForResponse(r => r.url().includes('/cogido') && r.ok()).catch(() => {});
  await page.waitForTimeout(400);
  const broca = page.locator('.pl', { hasText: 'Broca multimaterial' });
  ok(/3\s*\/\s*3/.test(await broca.locator('.pl-cnt span').textContent()), '3 lecturas de la broca → 3 de 3');
  ok(await broca.evaluate(e => e.classList.contains('is-done')), 'la línea de la broca queda hecha');
  await pistola('8401000023757');
  ok(/Ya tienes todos/.test(await page.locator('#pp-aviso').textContent()), 'una cuarta broca: avisa de que sobra');
  await pistola('8401000039595'); // nivel
  await foto('4-pistola');

  await pistola('8401000229651'); // compresor: no es de este pedido
  ok(await page.locator('#pp-aviso', { hasText: 'NO está en este pedido' }).waitFor({ timeout: 10000 }).then(() => true, () => false), 'artículo que no es del pedido: aviso en rojo');
  await foto('5-no-es-del-pedido');

  console.log('5 · Código nuevo (artículo sin código de barras)');
  await pistola(NUEVO);
  const dlg = page.locator('#pp-dlg');
  ok(await dlg.waitFor({ timeout: 10000 }).then(() => true, () => false), 'código desconocido → pregunta qué artículo es');
  await foto('6-codigo-nuevo');
  await Promise.all([page.waitForResponse(r => r.url().includes('/cogido')), dlg.locator('[data-asignar]', { hasText: 'Silicona neutra' }).click()]);
  await page.waitForTimeout(300);
  const sil = page.locator('.pl', { hasText: 'Silicona neutra' });
  ok(/^1\s*\//.test((await sil.locator('.pl-cnt span').textContent()).trim()), 'se guarda el código y cuenta la primera silicona');
  for (let i = 0; i < 5; i++) await pistola(NUEVO);
  await page.waitForTimeout(800);
  ok(/6\s*\/\s*6/.test(await sil.locator('.pl-cnt span').textContent()), 'las siguientes siliconas ya las reconoce solo');

  console.log('6 · Terminar');
  // Tacos: 2 cajas de 50 → con el + cada pulsación es una caja.
  const taco = page.locator('.pl', { hasText: 'Taco basculante' });
  await taco.locator('[data-mas]').click(); await page.waitForTimeout(600);
  ok(/^50\s*\//.test((await taco.locator('.pl-cnt span').textContent()).trim()), 'pedido en cajas: cada + suma una caja de 50');
  await taco.locator('[data-mas]').click(); await page.waitForTimeout(600);
  for (const t of ['Grasa de litio', 'Guante de nitrilo']) {
    await page.locator('.pl', { hasText: t }).locator('[data-todo]').click();
    await page.waitForTimeout(500);
  }
  await page.waitForTimeout(600);
  ok(/6 de 6/.test(await page.locator('#pp-cuenta').textContent()), 'todo preparado: 6 de 6 líneas');
  await page.click('[data-fin]');
  await page.locator('.fin-ok').waitFor();
  const wa = await page.locator('.fin-wa').getAttribute('href').catch(() => '');
  ok(/preparado/.test(await page.locator('.fin-ok b').textContent()), 'pedido preparado para el reparto');
  await foto('7-listo');
  if (wa) ok(wa.startsWith('https://wa.me/34') && decodeURIComponent(wa).includes('ya está preparado'), 'botón de WhatsApp al cliente con el aviso escrito');

  console.log('7 · Tablero del almacén');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-almacen&pantalla=1');
  await page.locator('.ok-card').first().waitFor();
  const card = page.locator(`.ok-colb[data-col="preparado"] .ok-card[data-id="${id}"]`);
  ok(await card.isVisible(), 'en el almacén aparece en «Preparado»');
  ok(await card.locator('.ok-tag.wa').isVisible(), 'con la etiqueta WhatsApp');
  await foto('8-almacen');

  console.log('8 · Dejarlo para el almacén (otra persona lo prepara)');
  await page.goto(B + '/wp-admin/admin.php?page=okalma-whatsapp');
  await page.fill('#wa-texto', '612 34 56 78: 2 discos de láminas grano 80 y una regleta');
  await page.click('#wa-leer');
  await page.locator('.wa-l').first().waitFor();
  await page.fill('#wa-nombre', 'Pere (WhatsApp)');
  await page.click('#wa-cola');
  await page.locator('.ok-done').waitFor();
  ok(/en el almacén/.test(await page.locator('.ok-done h2').textContent()), 'pedido en la cola del almacén, en «Recibido»');

  ok(!errores.length, 'sin errores de JavaScript' + (errores.length ? ': ' + errores.join(' | ') : ''));
  await browser.close();
  console.log('Pedido de WhatsApp: todo correcto');
})().catch(e => { console.error(e); process.exit(1); });
