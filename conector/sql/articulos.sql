-- Artículos de la tienda para la web (SQL Pyme · Firebird). SOLO LECTURA.
-- PLANTILLA: los nombres de tabla y columna (ARTICULOS, CODIGO, ...) hay que cambiarlos por los reales.
-- Para verlos: python okalma_conector.py --explorar  -> estructura_origen_articulos.txt
-- La consulta debe devolver exactamente estas columnas (los alias de la derecha):
--   ref, nombre, precio_neto (sin IVA, por unidad de venta), stock, familia, marca, unidad, caja, ean, activo
SELECT
    a.CODIGO          AS ref,
    a.DESCRIPCION     AS nombre,
    a.PVP             AS precio_neto,
    COALESCE(s.STOCK, 0) AS stock,
    a.FAMILIA         AS familia,
    a.MARCA           AS marca,
    a.UNIDAD          AS unidad,
    a.UNIDADES_CAJA   AS caja,
    a.CODIGO_BARRAS   AS ean,
    CASE WHEN a.BAJA = 'S' OR a.WEB = 'N' THEN 0 ELSE 1 END AS activo
FROM ARTICULOS a
LEFT JOIN STOCKS s ON s.ARTICULO = a.CODIGO AND s.ALMACEN = '01'
