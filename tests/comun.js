// Utilidades de las pruebas: Playwright local (npm install) o el instalado en el sistema.
let pw;
try { pw = require('playwright'); } catch (e) { pw = require(require('child_process').execSync('npm root -g').toString().trim() + '/playwright'); }
const fs = require('fs');
const OUT = __dirname + '/capturas/';
fs.mkdirSync(OUT, { recursive: true });
module.exports = {
  chromium: pw.chromium,
  B: process.env.OKALMA_URL || 'http://localhost:8080',
  OUT,
  // WordPress Playground entra solo como administrador; para probar como cliente se desactiva con su cookie.
  sinAutoLogin: ctx => ctx.addCookies([{ name: 'playground_auto_login_already_happened', value: '1', url: process.env.OKALMA_URL || 'http://localhost:8080' }]),
  ok: (c, m) => { if (!c) throw new Error('FALLO: ' + m); console.log('  ✓ ' + m); },
};
