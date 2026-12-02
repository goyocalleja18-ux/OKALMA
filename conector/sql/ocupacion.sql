-- Máquinas que están fuera o reservadas (albaranes de salida de alquiler sin devolver). SOLO LECTURA.
-- Es lo mismo que muestra SQL Pyme en Informes -> "Elementos alquilados".
-- PLANTILLA: cambiar tablas y columnas por las reales (ver --explorar).
-- Columnas: ref, desde, hasta (fecha prevista de devolución) y, opcionales para el recordatorio
-- de devolución por correo y el área de empresa: cliente, email, documento (albarán o contrato) y codigo (cliente).
SELECT
    l.ARTICULO            AS ref,
    c.FECHA_SALIDA        AS desde,
    c.FECHA_PREVISTA_DEV  AS hasta,
    cl.NOMBRE             AS cliente,
    cl.EMAIL              AS email,
    c.NUMERO              AS documento,
    c.CLIENTE             AS codigo
FROM ALBARANES_ALQUILER c
JOIN LINEAS_ALBARAN_ALQUILER l ON l.ALBARAN = c.NUMERO
LEFT JOIN CLIENTES cl ON cl.CODIGO = c.CLIENTE
WHERE c.FECHA_DEVOLUCION IS NULL
   OR c.FECHA_PREVISTA_DEV >= CURRENT_DATE
