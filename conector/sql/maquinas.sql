-- Parque de alquiler (empresa OKALMA ALQUILER DE MAQUINARIA S.L.). SOLO LECTURA.
-- PLANTILLA: cambiar tablas y columnas por las reales (ver --explorar).
-- Columnas que espera la web: ref, nombre, unidades, precio_dia (sin IVA), fianza
SELECT
    a.CODIGO        AS ref,
    a.DESCRIPCION   AS nombre,
    a.UNIDADES      AS unidades,
    a.PRECIO_DIA    AS precio_dia,
    a.FIANZA        AS fianza
FROM ARTICULOS_ALQUILER a
WHERE a.BAJA <> 'S'
