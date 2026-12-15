# Cómo poner la web en okalma.es

Lo que ves en la web de demostración es la web de verdad: el mismo plugin y el mismo diseño. Para que funcione
en okalma.es con los datos reales hacen falta **cuatro piezas**:

```
 Google ──► okalma.es (dominio) ──► Hosting (WordPress + WooCommerce + plugin y tema OKALMA)
                                              ▲
                                              │  cada 10 min: artículos, stock, alquileres, clientes,
                                              │  albaranes y facturas  ▲  y recoge los pedidos web
                                   Ordenador de la tienda (conector) ──► SQL Pyme (solo lectura)
```

## 1. Dominio — okalma.es (ya lo tenéis)

- **Renovarlo antes del 16/12/2026** en el agente registrador actual (Acens / Accent Technologies). Coste
  aproximado: 10–20 € al año.
- Conviene que el **titular** sea OKALMA y no Defisoft SL (cambio de titular en el mismo registrador).
- Al publicar solo hay que cambiar a dónde apunta (las «DNS»): lo hace el técnico o el hosting en 5 minutos.
  **El correo @okalma.es, si lo usáis, se mantiene**: hay que copiar sus registros (MX) antes de cambiar nada.
  El plan del correo (direcciones, proveedor, DNS y SMTP) está en la guía del técnico, «Correo de la web».

## 2. Hosting — dónde vive la web

Un «hosting WordPress» en España o la UE. Lo importante, no el nombre:

| Necesita | Por qué |
|---|---|
| PHP 8.2 o superior y MySQL/MariaDB | WordPress y WooCommerce |
| Certificado SSL gratuito (Let's Encrypt) | el candado; sin él Google la marca como «no segura» |
| Copias de seguridad diarias | si algo se rompe, se vuelve atrás |
| Cron real (o tareas programadas) | los avisos de alquiler de las 08:30 y el envío de correos |
| Correo saliente fiable (SMTP) | que los correos de pedido no lleguen a spam |

Ejemplos: Raiola Networks, Webempresa, SiteGround, Hostinger Business. Coste: **10–30 € al mes**.

## 3. Instalar la web (el técnico, unas horas)

Pasos detallados en `GUIA-TECNICO.md`. Resumen:

1. En el hosting, instalar WordPress en español y WooCommerce.
2. Subir `okalma-core.zip` (plugin) y `okalma-tema.zip` (diseño). Se descargan de GitHub: pestaña
   **Actions** → la última ejecución en verde → «paquetes-okalma».
3. OKALMA → Ajustes y conexión → **Preparar WooCommerce para OKALMA** (un botón).
4. Revisar correo, WhatsApp, envíos y festivos; **Generar clave** para el conector.
5. Textos legales de la gestoría y el TPV del banco (Redsys) si se quiere cobrar con tarjeta.
6. Crear los usuarios del personal (rol «Gestor de la tienda»).

Mientras se prepara se puede trabajar en una dirección provisional (p. ej. `nueva.okalma.es`) sin tocar la
web actual. El día del cambio se apunta okalma.es al nuevo hosting.

## 4. Conectar SQL Pyme (el técnico, en la tienda)

1. En un ordenador de la tienda que vea el servidor `WIN-2CIVAO0JFOM`: instalar Python y copiar el conector.
2. Pedir a Distrito K (ver `PREGUNTAS-SQLPYME.md`) un usuario de **solo lectura** y la ruta de la base de datos
   de cada empresa.
3. `py okalma_conector.py --explorar` → con ese fichero se ajustan las consultas a las tablas reales.
4. Programar el conector cada 10 minutos. Los datos de ejemplo de la web se borran solos con la primera
   sincronización real.
5. Mientras tanto se puede empezar exportando listados de SQL Pyme a Excel (CSV): misma web, mismos pasos.

## 5. Que salga en Google

- **Google Search Console**: dar de alta okalma.es y enviar el mapa del sitio (`okalma.es/wp-sitemap.xml`).
- **Perfil de Empresa de Google** (la ficha del mapa): poner la web nueva como sitio web. La ficha ya existe y
  tiene reseñas; el enlace para pedir reseñas ya está en el correo de «pedido entregado».
- Si la web antigua tenía páginas muy visitadas, redirigirlas (301) a las nuevas para no perder posiciones.
- La web ya tiene títulos de página, direcciones en español y funciona bien en móvil. Para cuidar más el
  posicionamiento se puede añadir un plugin de SEO (Yoast o Rank Math) y escribir la descripción de cada página.

## Coste aproximado

| Concepto | Coste |
|---|---|
| Dominio okalma.es | 10–20 € / año |
| Hosting WordPress | 120–360 € / año |
| Plugin, tema y conector OKALMA | ya hechos |
| Instalación y puesta en marcha | horas del técnico |
| TPV del banco (opcional) | lo que cobre el banco por operación |
