-- Albaranes y facturas de los últimos 12 meses de los clientes de empresa. SOLO LECTURA.
-- PLANTILLA: cambiar tablas y columnas por las reales (ver --explorar).
-- Una fila por línea del documento (si no se quieren líneas, dejar ref/articulo/cantidad/precio/importe vacíos).
-- Columnas: tipo (Albarán/Factura), numero, cliente (código), fecha, vencimiento, obra, base, total, estado,
--           ref, articulo, cantidad, precio, importe, pedido
-- «pedido» = el campo «Su pedido» (o la referencia) donde la oficina escribe WEB-1234 al hacer el albarán de un
-- pedido de la web o de WhatsApp. Si la tabla no tiene ese campo, dejar '' AS pedido: la web busca «WEB-1234» en la obra.
SELECT 'Factura' AS tipo, f.NUMERO AS numero, f.CLIENTE AS cliente, f.FECHA AS fecha, f.VENCIMIENTO AS vencimiento,
       f.REFERENCIA AS obra, f.BASE AS base, f.TOTAL AS total,
       CASE WHEN f.COBRADA = 'S' THEN 'Pagada' ELSE 'Pendiente' END AS estado,
       '' AS ref, '' AS articulo, '' AS cantidad, '' AS precio, '' AS importe, f.SU_PEDIDO AS pedido
FROM FACTURAS f
WHERE f.FECHA >= DATEADD(-12 MONTH TO CURRENT_DATE)
UNION ALL
SELECT 'Albarán', a.NUMERO, a.CLIENTE, a.FECHA, NULL, a.REFERENCIA, a.BASE, a.TOTAL,
       CASE WHEN a.FACTURADO = 'S' THEN 'Facturado' ELSE 'Entregado' END,
       l.ARTICULO, l.DESCRIPCION, l.CANTIDAD, l.PRECIO, l.IMPORTE, a.SU_PEDIDO
FROM ALBARANES a
JOIN LINEAS_ALBARAN l ON l.ALBARAN = a.NUMERO
WHERE a.FECHA >= DATEADD(-12 MONTH TO CURRENT_DATE)
