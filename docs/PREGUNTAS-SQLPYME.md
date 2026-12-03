# Preguntas para Distrito K (proveedor de SQL Pyme)

Contexto: queremos que la web de OKALMA **lea** (nunca escriba) artículos, stock y alquileres de SQL Pyme.
Servidor `WIN-2CIVAO0JFOM`, datos en `C:\Distrito\Pyme\Database`, Firebird. Licencias actuales: SQL Pyme,
Características, PrcWacom, mPYME-Documentos, PrcFactAlquileres (no tenemos SQL Commerce).

1. **Usuario de solo lectura** en Firebird para un programa nuestro que consulta artículos, stock,
   clientes (solo nombre y correo) y alquileres. La contraseña, en persona o por teléfono; nunca por correo.
2. **Ruta y nombre del fichero de base de datos** de cada empresa:
   - OKALMA ALQUILER DE MAQUINARIA S.L.
   - OKALMA 2013 S.L.
   - la ferretería (si ya está o cuándo pasa a SQL Pyme)
3. **Versión de Firebird** del servidor y si el puerto 3050 es accesible desde otro PC de la red (OFI3).
4. **Tablas del alquiler**: dónde están las máquinas (unidades, precio/día, fianza) y los albaranes de
   salida sin devolver con fecha prevista de devolución (lo que enseña Informes → «Elementos alquilados»).
5. **Tablas de artículos**: precio neto, stock por almacén, familia, marca, código de barras, baja.
6. **Importar pedidos**: ¿SQL Pyme puede importar pedidos de cliente desde un fichero (CSV/XML) o una
   carpeta? Si sí, ¿con qué formato? Así los pedidos de la web entran solos.
7. **SQL Commerce**: precio y qué incluye, por comparar (ahora mismo no lo necesitamos: nuestra conexión
   ya cubre stock, alquiler y pedidos).
8. ¿Hay algún inconveniente en consultar la base de datos cada 10 minutos en horario de tienda?

## Albaranes y facturas

9. **Campo «Su pedido»** (o referencia del cliente) en albaranes y facturas: ¿cómo se llama la columna en la
   base de datos? La oficina escribirá ahí `WEB-1234` al hacer el albarán de un pedido de la web o de WhatsApp,
   y la web lo usa para unir pedido ↔ albarán ↔ factura.
10. **Factura que agrupa albaranes** («facturación de albaranes»): ¿en qué tabla queda qué albaranes entran
    en cada factura? Y cómo se marca a cada cliente para facturarle a fin de mes en vez de en cada entrega.
11. **Mostrador**: ¿el TPV de SQL Pyme hace factura simplificada (ticket) con su propia serie? ¿Qué serie usa
    cada empresa (ferretería / alquiler)?
12. **VERI*FACTU**: confirmar que la versión instalada está al día y que cada empresa tiene sus series dadas de alta.
13. **Forma de pago y vencimientos** por cliente (contado, transferencia, recibo a 30/60 días) y límite de riesgo:
    ¿en qué campos están? La web los enseña al cliente en su área.
