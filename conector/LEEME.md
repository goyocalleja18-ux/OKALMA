# Conector OKALMA (SQL Pyme ⇄ web)

Programa pequeño que se instala en **un ordenador de la tienda** que vea el servidor de SQL Pyme
(`WIN-2CIVAO0JFOM`). Cada 10 minutos:

1. **Artículos y stock** → los lee de SQL Pyme y los manda a la web. La web solo vende lo que tiene stock.
2. **Alquiler** → manda el parque de máquinas y qué unidades están fuera. La web no deja reservar
   fechas sin máquina libre, ni días cerrados, y avisa al cliente el día antes de devolver.
3. **Clientes de empresa, albaranes y facturas** → tarifa, descuentos, riesgo y forma de pago de cada
   cliente de empresa, y sus documentos (con el PDF original si SQL Pyme lo guarda en una carpeta).
   Es lo que ve cada empresa en su **Área de empresa** de la web.
4. **Pedidos** → recoge los pedidos nuevos de la web (y los tomados por teléfono) y los deja en la
   carpeta `pedidos_web` (un `.json` y un `.csv` por pedido) para pasarlos a SQL Pyme.

**Nunca escribe en SQL Pyme**: abre la base de datos en modo solo lectura.

## Instalación (una vez)

1. Instalar Python 3 desde python.org (marcar «Add Python to PATH»).
2. Copiar esta carpeta a `C:\OKALMA\conector`.
3. Copiar `config.ejemplo.ini` como `config.ini` y rellenar:
   - `[web] url` y `clave`: salen en la web, menú **OKALMA → Ajustes y conexión**.
   - `[origen]`: para empezar `tipo = csv` (listados exportados desde SQL Pyme a la carpeta `datos`).
     Cuando el proveedor dé un usuario de solo lectura de la base de datos, `tipo = firebird`.
4. Probar sin enviar nada: `py okalma_conector.py --prueba`
5. Programar: Programador de tareas → Crear tarea básica → cada 10 minutos →
   programa `py`, argumentos `okalma_conector.py`, iniciar en `C:\OKALMA\conector`.

## Lectura directa de SQL Pyme (Firebird)

```
py -m pip install fdb
py okalma_conector.py --explorar        (guarda estructura_origen*.txt: solo nombres de tablas, sin datos)
```

Con ese fichero se ajustan las consultas de la carpeta `sql/` (son plantillas). Si artículos y alquileres
están en empresas distintas, usar las secciones `[origen_articulos]` y `[origen_alquiler]`.

La contraseña de la base de datos se escribe **solo** en `config.ini` de este ordenador.

## Formato de los CSV (carpeta `ejemplo/`)

| Fichero | Columnas |
|---|---|
| articulos.csv | ref; nombre; precio_neto (sin IVA); stock; familia (1-17 o código); marca; unidad; caja; ean |
| maquinas.csv | ref; nombre; unidades; precio_dia (sin IVA); fianza |
| ocupacion.csv | ref; desde; hasta; cliente; email; documento; codigo (cliente) — los cuatro últimos, opcionales |
| clientes.csv | codigo; nif; nombre; email; telefono; tarifa; forma_pago; vencimientos; riesgo_concedido; riesgo_dispuesto; bloqueado; dto_1 … dto_17; dto_otras (descuento % por familia de la web) |
| documentos.csv | tipo (Albarán/Factura); numero; cliente; fecha; vencimiento; obra; base; total; estado; y si se quieren líneas: ref; articulo; cantidad; precio; importe (una fila por línea) |

Separador `;`, decimales con coma, fechas `dd/mm/aaaa`, codificación Windows (la que usa Excel).

## Si algo falla

Todo queda en `conector.log`. Además, en la web, **OKALMA → Ajustes y conexión** muestra la hora de la
última sincronización, y la tienda enseña al cliente «Stock actualizado hace …».
