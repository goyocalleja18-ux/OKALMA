-- Clientes de empresa para su área en la web (empresa donde se factura la ferretería). SOLO LECTURA.
-- PLANTILLA: cambiar tablas y columnas por las reales (ver --explorar).
-- Columnas: codigo, nif, nombre, email, telefono, tarifa, forma_pago, vencimientos, riesgo_concedido,
-- riesgo_dispuesto, bloqueado y descuentos por familia de la web en %: dto_1 … dto_17 y dto_otras.
-- Solo los clientes que tengan cuenta de empresa en la web (o todos los de tipo empresa: la web ignora el resto).
SELECT
    c.CODIGO            AS codigo,
    c.NIF               AS nif,
    c.NOMBRE            AS nombre,
    c.EMAIL             AS email,
    c.TELEFONO          AS telefono,
    t.DESCRIPCION       AS tarifa,
    fp.DESCRIPCION      AS forma_pago,
    c.DIAS_PAGO         AS vencimientos,
    c.RIESGO_MAXIMO     AS riesgo_concedido,
    c.RIESGO_ACTUAL     AS riesgo_dispuesto,
    c.BLOQUEADO         AS bloqueado,
    t.DTO_TORNILLERIA   AS dto_14,
    t.DTO_FIJACION      AS dto_8,
    t.DTO_GENERAL       AS dto_otras
FROM CLIENTES c
LEFT JOIN TARIFAS t ON t.CODIGO = c.TARIFA
LEFT JOIN FORMAS_PAGO fp ON fp.CODIGO = c.FORMA_PAGO
WHERE c.BAJA <> 'S'
