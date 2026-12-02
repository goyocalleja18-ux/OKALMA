# OKALMA · web y tienda online

Web de **OKALMA Ferretería** (Avda de Castellbisbal, 60 · Rubí): tienda online con el stock real de SQL Pyme,
zona de empresas, seguimiento de pedidos, pedidos por teléfono, tablero de almacén, alquiler de maquinaria
con disponibilidad real y envíos a la península.

## Probarla sin instalar nada

**[Abrir la web de demostración en el navegador](https://playground.wordpress.net/?mode=seamless&login=no&blueprint-url=https://raw.githubusercontent.com/goyocalleja18-ux/OKALMA/main/playground/blueprint.json)**

Monta en tu navegador la web completa con datos de ejemplo: 58 artículos, 6 máquinas de alquiler,
pedidos en cada estado y reservas de la web por confirmar. Tarda 1-2 minutos en arrancar. Nada de lo que
se haga ahí es real ni se guarda, y no se envía ningún correo.

| Quién | Usuario | Contraseña | Qué ve |
|---|---|---|---|
| Personal de tienda | `mostrador` | `okalma` | Panel: Resumen del día, Pedido por teléfono, Almacén, Alquileres, Mostrador Exprés |
| Empresa | `reformas` | `cliente-prueba` | Pestaña «Empresas y profesionales» → Área de empresa: panel con tarifa y riesgo, pedido rápido, pedidos, albaranes, facturas y alquileres |
| Particular | — | — | Compra y sigue su pedido sin cuenta |

Arriba de la web hay una franja con estos usuarios y los enlaces a «Mi cuenta» y al «Panel del personal».

## Qué hay en cada carpeta

| Carpeta | Qué es |
|---|---|
| `plugin/okalma-core/` | Plugin con toda la lógica: pedidos, almacén, seguimiento, alquiler, envíos, conexión con SQL Pyme |
| `tema/okalma/` | Diseño de la web |
| `conector/` | Programa para el ordenador de la tienda que lee SQL Pyme y lo manda a la web (solo lectura) |
| `docs/` | `PUBLICAR.md` (dominio, hosting y Google), `GUIA-TECNICO.md` (instalación y uso diario) y `PREGUNTAS-SQLPYME.md` (lo que hay que pedir a Distrito K) |
| `prototipo/` | Primer diseño en un solo HTML (para enseñar a clientes sin servidor) |
| `dev/` | Scripts para montar una web de pruebas desde cero |
| `tests/` | Pruebas automáticas |
| `playground/` | Configuración de la web de prueba en el navegador |

## Pruebas automáticas

Cada cambio que se sube a GitHub monta un WordPress limpio y comprueba la web
(pestaña **Actions** → «Pruebas de la web»):

1. **Web vacía, sin SQL Pyme**: todas las páginas cargan, en ordenador y móvil, sin errores, y explican
   qué falta («El catálogo online se está cargando»).
2. **Conector**: sincroniza los CSV de ejemplo con el conector real.
3. **Pedido por teléfono → almacén → seguimiento**: el cliente ve cada estado con su número y correo,
   y con el botón «Ver por dónde va» de Mis pedidos.
4. **Área de empresa**: acceso desde la pestaña, panel, facturas, albaranes, alquileres, pedido rápido,
   precios de tarifa sin IVA, pago a cuenta y solicitud de alta.
5. **Envíos**: 8 € por debajo de 100 €, gratis desde 100 €, islas solo recogida.
6. **Recordatorios de alquiler**: se envían una vez y no se repiten.

Al terminar deja descargables las **capturas de pantalla** y los **paquetes para el técnico**
(`okalma-core.zip`, `okalma-tema.zip`, `okalma-conector.zip` y la guía).

Para publicar una versión con los paquetes adjuntos: crear una etiqueta `v1.0.0` (Releases → Draft a new release).

## Montar la web en un ordenador (desarrollo)

Necesita PHP 8.1+, MariaDB/MySQL, curl y unzip.

```bash
DB_USER=okalma DB_PASSWORD=okalma-dev ./dev/montar.sh          # web vacía
php dev/activar.php --ejemplo                                   # opcional: datos de ejemplo
php -S localhost:8080 -t site dev/router.php                    # http://localhost:8080  (admin / okalma-admin)
```

Los correos no se envían en desarrollo: se guardan en `site/wp-content/correos/`.

## Antes de publicar en okalma.es

Ver `docs/GUIA-TECNICO.md`. Lo urgente: **renovar el dominio okalma.es antes del 16/12/2026**.
