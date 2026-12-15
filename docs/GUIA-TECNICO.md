# OKALMA · Guía para el técnico

Web nueva de OKALMA (okalma.es): tienda online con el stock real, zona de empresas, seguimiento de
pedidos, pedidos por teléfono, tablero de almacén y alquiler de maquinaria conectado a SQL Pyme.

| Paquete | Qué es | Dónde va |
|---|---|---|
| `okalma-core.zip` | Plugin con toda la lógica (pedidos, almacén, seguimiento, alquiler, conexión) | WordPress → Plugins → Añadir → Subir |
| `okalma-tema.zip` | Diseño de la web | WordPress → Apariencia → Temas → Añadir → Subir |
| `okalma-conector.zip` | Programa que lee SQL Pyme y lo manda a la web | Ordenador de la tienda, `C:\OKALMA\conector` |

---

## 1. Hosting y dominio

- **Dominio okalma.es**: caduca el **16/12/2026**. Renovarlo antes con el agente registrador actual
  (Acens / Accent Technologies). Titular: Defisoft SL; conviene pasar la titularidad a la empresa.
- **Hosting**: cualquier WordPress gestionado en España/UE con PHP 8.2 o superior, MySQL/MariaDB,
  SSL (Let's Encrypt), copias diarias y **cron real** (o un cron externo que llame a `wp-cron.php`
  cada 5 minutos). Ej.: Raiola, Webempresa, SiteGround, Hostinger Business.
- Correo saliente: configurar SMTP en `wp-config.php` (ver «Correo de la web» más abajo) o los avisos
  de pedido llegarán a spam. No hace falta ningún plugin.

## 2. Instalación en el hosting

1. Instalar WordPress en español y **WooCommerce** (última versión).
2. Subir y activar `okalma-core.zip` y `okalma-tema.zip`.
3. **OKALMA → Ajustes y conexión → «Preparar WooCommerce para OKALMA»** (un botón): España y euro,
   IVA 21 % (precios guardados sin IVA y mostrados con IVA), páginas en español (`/tienda/`, `/cesta/`,
   `/finalizar-compra/`, `/mi-cuenta/`), pago en tienda al recoger y transferencia, zonas de envío y
   enlaces permanentes. Se puede pulsar más de una vez. Falta solo el TPV del banco (Redsys) cuando el
   banco dé los datos.
   - Opcional: **«Cargar datos de ejemplo»** (58 artículos y 6 máquinas) para probar antes de conectar
     SQL Pyme. La tienda lo indica («Datos de ejemplo») y se borran solos con la primera sincronización
     real del conector.
4. Comprobar en Ajustes → Enlaces permanentes que está en «Nombre de la entrada» (lo deja el botón anterior).
5. **OKALMA → Ajustes y conexión** (ya viene rellenado; solo revisar):
   - Correo del mostrador: `okalmainfo@gmail.com` (consultas, reservas, avisos de pedido nuevo y
     resumen diario de alquileres).
   - WhatsApp del mostrador: `34695681627`.
   - Enlace de reseñas de Google (abre directamente «Escribir reseña» de la ficha de OKALMA en Rubí;
     va en el correo de «pedido entregado»).
   - Envíos: 8 € de portes, gratis desde 100 € (IVA incluido).
   - Festivos (un día por línea, AAAA-MM-DD): añadir los locales de Rubí de 2027.
   - Pulsar **Generar clave** y apuntarla para el conector (solo se muestra una vez).
6. Crear las páginas legales (aviso legal, privacidad, cookies, condiciones) con los textos de la gestoría.

El plugin crea solo: las 17 familias, la página `/seguimiento/` («¿Dónde está mi pedido?»), los
estados de pedido y la tarea diaria de avisos (08:30).

## 3. Conector con SQL Pyme (ordenador de la tienda)

Ver `LEEME.md` dentro del conector y `PUBLICAR.md` (dominio, hosting y Google). Resumen:

1. Python 3 en un PC que vea el servidor `WIN-2CIVAO0JFOM` (por ejemplo OFI3).
2. `config.ini` con la URL de la web y la clave del paso 2.5.
3. **Empezar con CSV** (listados exportados de SQL Pyme a Excel) y pasar a **lectura directa Firebird**
   cuando Distrito K facilite un usuario de solo lectura y la ruta de la base de datos de cada empresa.
4. `py okalma_conector.py --explorar` → genera la lista de tablas (sin datos); con ella se ajustan las
   consultas de `sql/` (ahora son plantillas con nombres supuestos).
5. Programador de tareas de Windows: cada 10 minutos.

Las tres empresas de SQL Pyme: los alquileres salen de **OKALMA ALQUILER DE MAQUINARIA S.L.**
(sección `[origen_alquiler]`); los artículos de la tienda, de la empresa donde esté el stock de la
ferretería (`[origen_articulos]`). Mientras la ferretería siga en el sistema antiguo, exportar desde
él a CSV con las mismas columnas.

**El conector nunca escribe en SQL Pyme.** Los pedidos de la web se dejan en `pedidos_web\` (JSON + CSV)
para meterlos en SQL Pyme; cuando Distrito K diga cómo importar pedidos, se automatiza ese paso.

## 4. Cómo funciona el día a día

### Estados de un pedido

```
Recibido → En preparación → Preparado / Listo para recoger → En reparto → Entregado
                                                (no aplica si recoge en tienda)
```

- Cada cambio queda con fecha y hora; el cliente lo ve en la web.
- Correos automáticos al cliente: **Recibido** (con número y botón «Ver por dónde va»),
  **Preparado / Listo para recoger**, **En reparto**, **Entregado** (con enlace a reseña de Google).

### Pedidos que llegan por WhatsApp (OKALMA → Pedido de WhatsApp)

El cliente sigue escribiendo como siempre. En la tablet:

1. Copiar el mensaje en WhatsApp (o varios mensajes seguidos) y **pegarlo**. La web saca artículos y
   cantidades («10 tacos del 8», «silicona x6», «2 cajas de…», «media docena…»), reconoce al cliente por el
   nombre o teléfono que WhatsApp pone al copiar y entiende «para mañana» o «a la obra».
2. Revisar: verde = encontrado, amarillo = revisar, rojo = no sé qué es (se prepara leyendo el texto).
3. **Crear y preparar yo ahora** (una sola persona) o **Crear y dejar para el almacén** (lo prepara otro).

El mensaje original queda guardado en el pedido y se ve al prepararlo.

### Preparar con la tablet y la pistola de códigos de barras

- Almacén → abrir el pedido → **Preparar con la tablet y la pistola** (pantalla completa).
- Cada lectura suma 1 a su línea (o una caja entera si el pedido va en cajas). Pitido y verde si está bien; rojo
  si el artículo no es de ese pedido o ya hay de sobra.
- **Artículo sin código**: al leer un código que la web no conoce, pregunta qué artículo de la lista es y lo
  guarda. La lista de códigos añadidos sale en Ajustes y conexión (descargable) para pasarlos a SQL Pyme.
- **Foto**: el botón 📷 de cada línea abre la cámara de la tablet y la foto pasa a la tienda.
- Al terminar: «Listo para recoger» / «Preparado para el reparto» y un botón que abre WhatsApp con el aviso
  al cliente ya escrito.
- La pistola tiene que estar en **modo teclado** (HID), que es lo normal, y terminar cada lectura con **Intro**
  (también lo normal). Con una tablet: pistola Bluetooth, o USB con adaptador OTG. Probar en la caja «¿Sin pistola?
  Escribe el código»: si al leer aparece el número, funciona.

### Dónde lo ve el cliente

- En cualquier página: «¿Dónde está mi pedido?» (barra superior, botón «Mi pedido» y pie).
- Escribe **número de pedido + correo o teléfono** → ve la línea de tiempo y el contenido.
- Clientes con cuenta (empresas): **Mi cuenta → Mis pedidos → «Ver por dónde va»**.
- El enlace del correo abre su pedido directamente, sin escribir nada.

### Envíos

- **Solo a la península.** Pedidos de menos de 100 € (IVA incluido): **8 € de portes**. Desde 100 €: **gratis**.
- **Recogida en tienda** siempre gratis, también para Baleares, Canarias, Ceuta y Melilla (allí no se envía).
- Solo se vende a España.
- En la cesta y en el pago aparece «Te faltan X € para el envío gratis» con una barra de progreso;
  la ficha de cada artículo y la tienda también lo indican.
- Los importes se cambian en OKALMA → Ajustes y conexión y se actualizan solos en WooCommerce.
- Zonas creadas: «Península» (47 provincias: recogida, envío a domicilio, envío gratis) y
  «Baleares, Canarias, Ceuta y Melilla (solo recogida)».

### Particulares y empresas

La web tiene dos partes, con las pestañas de arriba:

- **Particulares** (la web normal): compran sin cuenta, con precios con IVA, y siguen su pedido con el
  número y su correo o teléfono. La cuenta es opcional.
- **Empresas y profesionales**: la pestaña abre un recuadro para entrar con la cuenta de empresa. Dentro
  tienen su **Área de empresa** (Mi cuenta):
  - **Panel de empresa**: cliente y nº de cliente, tarifa, riesgo disponible, forma de pago, facturas
    pendientes, pedidos en curso con «Ver por dónde va» y máquinas que tienen alquiladas.
  - **Pedido rápido**: referencias y unidades, o pegar varias líneas de su hoja de pedido.
  - **Mis pedidos**, **Albaranes**, **Facturas** (copia imprimible y PDF original si el conector lo sube)
    y **Alquileres**.
  - En toda la tienda ven **sus precios de tarifa sin IVA** y pueden pagar **a cuenta** (no aparece si la
    cuenta está bloqueada o si el pedido pasa del riesgo disponible).
- Página **/empresas/**: qué incluye, formas de pedir (lista en foto, teléfono) y **solicitud de alta**.

**Dar de alta una empresa**: la solicitud llega al Mostrador Exprés como «Alta de empresa». Botón
**Crear cuenta de empresa** → se crea la cuenta, al cliente le llega un correo para poner su contraseña y
se abre su ficha para poner el **código de cliente de SQL Pyme**. También se puede hacer a mano en
Usuarios → ficha del cliente → «Código de cliente en SQL Pyme». Ese código es lo que une la cuenta con su
tarifa, riesgo, albaranes, facturas y alquileres (los envía el conector: tareas `clientes` y `documentos`).

Por teléfono: si el cliente es de empresa, la pantalla lo indica y el pedido se crea con su tarifa.

### Panel del personal — menú OKALMA

Al entrar, el personal de tienda (rol «Gestor de la tienda») va directo a **Resumen del día** y solo ve
lo que usa: OKALMA, pedidos de WooCommerce, productos y clientes.

| Pantalla | Para qué |
|---|---|
| **Resumen del día** | Pedidos por estado (nuevos, en preparación, preparados, en reparto, entregados hoy), últimos pedidos, alquiler de hoy (reservas por confirmar, vencidos, salen y vuelven hoy), consultas nuevas y estado de la conexión con SQL Pyme. Se actualiza solo cada 2 minutos. |
| **Pedido por teléfono** | Tomar un pedido mientras se habla con el cliente. |
| **Almacén** | Tablero para preparar y mover los pedidos de estado. |
| **Alquileres** | Disponibilidad de cada máquina en las próximas dos semanas (en colores), reservas de la web para **Confirmar** (avisa al cliente por correo) o **Anular** (libera la máquina), máquinas fuera con su devolución y las vencidas, y próximas salidas. |
| **Mostrador Exprés** | Consultas, fotos de listas y reservas que llegan desde la web. |
| **Ajustes y conexión** | Solo administración: correo, WhatsApp, envíos, festivos, clave del conector. |

En la ficha de cada pedido (WooCommerce → Pedidos) hay una caja **OKALMA** con la vía (web o teléfono),
las notas de la llamada, la entrega, los pasos con fecha y hora, y los botones «Imprimir hoja» y
«Ver lo que ve el cliente».

Reservas de alquiler de la web: quedan apartadas 48 horas. Al confirmarlas siguen contando hasta su
fecha; cuando ya estén metidas en SQL Pyme se pulsa «Ya está en SQL Pyme» para que no cuenten dos veces.

### Pedido por teléfono — OKALMA → Pedido por teléfono

1. **Cliente**: buscar por nombre, empresa, teléfono, correo o NIF. Salen sus últimos pedidos con
   botón «Repetir». Si es nuevo, «Cliente nuevo» (puede crearle cuenta en el acto).
2. **Artículos**: referencia, código de barras o nombre (tecla `/` para ir al buscador, flechas e
   Intro para elegir). Lo que no está en la web: «Añadir artículo que no está en la web».
3. **Entrega y pago**: recoge / se lo llevamos (dirección y día), forma de pago. Si se lo llevamos,
   suma los portes igual que la web (8 € por debajo de 100 €); se pueden perdonar desmarcando
   «Cobrar portes».
4. **Notas de la llamada** (solo equipo) y nota para el cliente.
5. **Crear pedido** (`Ctrl + Intro`). Sale el número, el enlace de seguimiento para copiar y un botón
   para mandárselo por WhatsApp. El cliente recibe el correo de confirmación.

### Almacén — OKALMA → Almacén

Tablero con cinco columnas. El preparador abre la tarjeta, marca cada línea al cogerla y pulsa el
botón naranja para pasar al siguiente estado. «Imprimir hoja» saca la hoja de preparación con firma.
«Pantalla completa (tablet)» deja el tablero fijo en una tablet o televisor del almacén; se actualiza
solo cada 30 segundos. Los pedidos de recogida no pasan por «En reparto».

También se puede cambiar el estado desde WooCommerce → Pedidos (acciones en lote).

### Alquiler

- La web muestra la disponibilidad por días con lo que manda SQL Pyme. No deja reservar si no hay
  unidad libre ni en sábados, domingos o festivos.
- Una reserva web bloquea la unidad **48 horas** mientras el mostrador la confirma y la mete en SQL Pyme.
- Cada día laborable a las 08:30: recordatorio al cliente que devuelve al día siguiente (el viernes
  avisa de los del lunes), aviso de alquiler vencido y resumen para el mostrador. Para eso la consulta
  `ocupacion.sql` tiene que traer el correo del cliente.

### Mostrador Exprés y consultas — OKALMA → Mostrador Exprés

Peticiones de pieza (con foto), contacto, reservas de alquiler y **listas de pedido de empresas**
(foto de la lista). Llegan por correo al mostrador y quedan guardadas aquí. Una lista se pasa a pedido
con el botón «Pasarla a pedido».

### WhatsApp: nombres de obra

- Si un cliente pide algo con su nombre de obra («setas») y en la tablet se elige el artículo a mano, al guardar
  el pedido la web lo recuerda (opción `okalma_wa_nombres`) y la próxima vez lo reconoce solo.
- Lo que se guarda sin artículo se apunta en «lo que nos piden y no sabemos qué es» (opción
  `okalma_wa_sin_identificar`), con descarga en CSV. Las dos listas están en Ajustes y conexión.
- Prueba: `php tests/nombres-obra.php`.

### Albaranes y facturas: SQL Pyme los hace, la web los enseña

- **La web no hace albaranes ni facturas.** Se hacen solo en SQL Pyme (numeración legal, IVA y VERI*FACTU).
  La hoja que imprime el almacén es una *hoja de preparación*, no un albarán.
- **Unión pedido ↔ albarán ↔ factura:** cada pedido tiene una referencia `WEB-<número>` (sale en la ficha del
  pedido, en la tablet y en la hoja impresa). Al hacer el albarán en SQL Pyme, la oficina la escribe en
  «Su pedido» (o en la referencia / obra). El conector la trae en la columna `pedido` de `documentos`
  (ver `conector/sql/documentos.sql`; si no hay columna, la web busca `WEB-1234` en la obra).
- **Resultado:** el número de albarán y de factura sale en la ficha del pedido y en «Mis pedidos» del cliente
  (con enlace al documento si es cuenta de empresa).
- **Control diario:** en el Resumen, «Entregados sin albarán» lista los pedidos entregados en los últimos
  30 días que aún no tienen albarán en SQL Pyme. Sale vacío hasta la primera sincronización de documentos.
- Prueba automática: `php tests/albaranes.php`.

## Correo de la web

En **OKALMA → Ajustes y conexión**:

| Ajuste | Qué hace | Recomendado |
|---|---|---|
| Correo de consultas | El que se ve en la web. Recibe consultas de piezas, contacto y altas de empresa | `info@okalma.es` |
| Correo de pedidos | Recibe pedidos nuevos, cancelados y fallidos, listas en foto, reservas de alquiler y el resumen diario de alquileres. Vacío = al de consultas | `pedidos@okalma.es` |
| Los correos salen desde | Remitente de todos los correos de la web (WooCommerce y OKALMA) | `pedidos@okalma.es` |
| Nombre del remitente | | `OKALMA Ferretería` |
| Si el cliente responde, va a | `Reply-To` de los correos al cliente. Vacío = al remitente | vacío o `info@okalma.es` |

Los avisos de consultas llevan `Reply-To` con el correo del cliente, si lo dejó: «Responder» le contesta a él.

**Envío por SMTP** — en `wp-config.php` (la contraseña vive solo ahí, nunca en la base de datos ni en el
repositorio):

```php
define( 'OKALMA_SMTP_HOST', 'smtp.gmail.com' );   // Google Workspace; o el SMTP del hosting
define( 'OKALMA_SMTP_PUERTO', 587 );              // 587 con tls · 465 con ssl
define( 'OKALMA_SMTP_CIFRADO', 'tls' );
define( 'OKALMA_SMTP_USUARIO', 'pedidos@okalma.es' );
define( 'OKALMA_SMTP_CLAVE', 'contraseña de aplicación' );
```

Con Google Workspace: la cuenta necesita verificación en dos pasos y una **contraseña de aplicación**. Si
«Los correos salen desde» está vacío, sale desde la cuenta del SMTP. Con Gmail, el remitente tiene que ser
la cuenta o un alias suyo.

**DNS del dominio** (antes de cambiar nada, copiar los registros actuales; hoy el MX es de Acens):

- MX: los del proveedor de correo elegido, cuando los buzones ya estén creados y migrados.
- SPF, un solo registro: `v=spf1 include:_spf.google.com ~all` (añadir el del hosting solo si la web envía
  por el hosting).
- DKIM: activarlo en el panel del correo y publicar el registro que dé.
- DMARC: empezar con `v=DMARC1; p=none; rua=mailto:dmarc@okalma.es` y pasar a `p=quarantine` cuando los
  informes salgan limpios.
- Si SQL Pyme manda albaranes y facturas por correo, que use el SMTP de `facturacion@okalma.es`.

La sección **Correos** de Ajustes muestra el último error de envío, si lo hay.

## 5. Permisos del personal

Crear un usuario para cada persona con el rol **Gestor de la tienda** (Shop manager): ve OKALMA,
pedidos y productos, pero no puede tocar plugins ni ajustes de WordPress. **Nunca un usuario compartido.**

Seguridad que ya trae el plugin:

- Contraseña del personal y administradores: mínimo 12 caracteres, con letras y números (la web no deja
  guardar una más floja).
- 5 intentos fallidos desde la misma conexión → 15 minutos bloqueado, también con la contraseña buena.
- El error de acceso no dice si el usuario existe. XML-RPC desactivado.
- Artículos: el personal no puede crear ni importar artículos en la web, ni cambiar referencia, precio o
  stock (vienen de SQL Pyme). Solo fotos y descripción.

Recomendado además: verificación en dos pasos con el plugin gratuito **Two Factor** (código en el móvil)
para los administradores y el personal, y que el administrador no se llame «admin».

Las contraseñas que salen en la web de demostración (`mostrador`, `reformas`) son solo de la demo y se
ven en su barra superior a propósito; en okalma.es no existen.

## 6. Comprobaciones antes de abrir

- [ ] Dominio renovado y SSL activo.
- [ ] Correos: OKALMA → Ajustes y conexión → **Correos: comprobar que llegan** → «Enviar un correo de
      prueba» y «Enviar una muestra de los avisos al cliente». La misma sección dice cómo envía la web,
      el remitente, a qué buzón llega cada aviso y si el dominio tiene MX, SPF y DMARC.
- [ ] Conector sincronizando: OKALMA → Ajustes y conexión muestra la última sincronización.
- [ ] Pedido por teléfono de prueba → pasar por todo el tablero → ver el seguimiento desde el móvil.
- [ ] Reserva de alquiler de prueba en un día con la máquina fuera (debe impedirlo).
- [ ] Textos legales revisados por la gestoría; banner de cookies funcionando.
- [ ] Redirecciones 301 desde las direcciones de la web antigua más visitadas.

## 7. Datos de la API (por si se integra otra cosa)

Espacio `/wp-json/okalma/v1/`, cabecera `X-Okalma-Key` (la clave se guarda cifrada).

| Método | Ruta | Uso |
|---|---|---|
| GET | `/estado` | Comprobar conexión y última sincronización |
| POST | `/articulos` | Alta/actualización por referencia (máx. 500 por envío) |
| POST | `/alquiler` | Parque de máquinas y ocupación (sustituye la anterior) |
| GET | `/alquiler/disponibilidad?ref=&desde=&dias=` | Pública, la usa la web |
| GET | `/pedidos` | Pedidos pendientes de pasar a SQL Pyme |
| POST | `/pedidos/{id}/exportado` | Marcar como pasado (`{"erp_ref": "..."}`) |
