#!/usr/bin/env python3
"""Conector OKALMA: SQL Pyme -> web (artículos, stock, alquiler) y web -> tienda (pedidos).

Se instala en un ordenador de la tienda con acceso al servidor de SQL Pyme y se ejecuta cada pocos
minutos con el Programador de tareas de Windows. Solo usa la biblioteca estándar de Python; para leer
SQL Pyme directamente (base de datos Firebird) necesita además el paquete fdb y el cliente de Firebird.

Uso:
    python okalma_conector.py                 # sincroniza todo
    python okalma_conector.py clientes documentos   # clientes de empresa, albaranes y facturas
    python okalma_conector.py articulos       # solo artículos y stock
    python okalma_conector.py alquiler        # solo parque y ocupación del alquiler
    python okalma_conector.py pedidos         # solo recoger pedidos de la web
    python okalma_conector.py --prueba        # lee y muestra lo que enviaría, sin tocar la web
    python okalma_conector.py --config otra.ini
    python okalma_conector.py --explorar      # guarda la lista de tablas y columnas de SQL Pyme (sin datos)
"""

import argparse
import configparser
import csv
import json
import logging
import sys
import urllib.error
import urllib.request
from datetime import datetime
from pathlib import Path

LOTE = 500
BASE = Path(__file__).resolve().parent
log = logging.getLogger("okalma")


class Web:
    """Cliente de la API de la web (plugin OKALMA Core)."""

    def __init__(self, url, clave, prueba=False):
        self.url = url.rstrip("/")
        self.clave = clave
        self.prueba = prueba

    def _req(self, metodo, ruta, datos=None):
        cuerpo = json.dumps(datos).encode("utf-8") if datos is not None else None
        req = urllib.request.Request(self.url + ruta, data=cuerpo, method=metodo, headers={
            "X-Okalma-Key": self.clave,
            "Content-Type": "application/json",
            "User-Agent": "okalma-conector/0.3",
        })
        try:
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            detalle = e.read().decode("utf-8", "replace")
            raise RuntimeError(f"{metodo} {ruta}: HTTP {e.code} {detalle[:300]}") from None
        except urllib.error.URLError as e:
            raise RuntimeError(f"{metodo} {ruta}: sin conexión con la web ({e.reason})") from None

    def get(self, ruta):
        return self._req("GET", ruta)

    def subir_pdf(self, tipo, numero, contenido):
        from urllib.parse import urlencode
        req = urllib.request.Request(f"{self.url}/documentos/pdf?{urlencode({'tipo': tipo, 'numero': numero})}", data=contenido, method="POST",
                                     headers={"X-Okalma-Key": self.clave, "Content-Type": "application/pdf", "User-Agent": "okalma-conector/0.3"})
        with urllib.request.urlopen(req, timeout=120) as r:
            return json.loads(r.read().decode("utf-8"))

    def post(self, ruta, datos):
        if self.prueba:
            log.info("[prueba] POST %s (%s)", ruta, resumen(datos))
            return {"prueba": True}
        return self._req("POST", ruta, datos)


def resumen(datos):
    if isinstance(datos, dict):
        return ", ".join(f"{k}: {len(v) if isinstance(v, list) else v}" for k, v in datos.items())
    return str(datos)[:120]


# ---------------------------------------------------------------- origen de datos

class OrigenCSV:
    """Lee listados exportados de SQL Pyme a CSV (Excel: Guardar como CSV, separado por ';')."""

    def __init__(self, cfg):
        self.cfg = cfg
        self.carpeta = (BASE / cfg.get("carpeta", "datos")).resolve()
        self.sep = cfg.get("separador", ";")
        self.codificacion = cfg.get("codificacion", "cp1252")

    def filas(self, clave):
        ruta = self.carpeta / self.cfg.get(clave)
        if not ruta.exists():
            raise RuntimeError(f"No encuentro el fichero {ruta}")
        with open(ruta, newline="", encoding=self.codificacion) as f:
            return [{k.strip().lower(): (v or "").strip() for k, v in fila.items() if k} for fila in csv.DictReader(f, delimiter=self.sep)]

    def leer(self, nombre):
        """Lee el CSV configurado para «nombre» (articulos, maquinas, ocupacion, clientes, documentos)."""
        return self.filas(nombre)

    def articulos(self):
        return self.filas("articulos")

    def maquinas(self):
        return self.filas("maquinas")

    def ocupacion(self):
        return self.filas("ocupacion")


class OrigenSQL:
    """Lee una base de datos SQL Server con consultas de solo lectura (ficheros .sql de la carpeta sql/)."""

    def __init__(self, cfg):
        try:
            import pyodbc  # noqa: F401
        except ImportError:
            raise RuntimeError("Falta pyodbc: instala con  pip install pyodbc") from None
        self.cfg = cfg
        self.cadena = cfg.get("cadena_conexion")
        self.carpeta = (BASE / cfg.get("carpeta_consultas", "sql")).resolve()

    def _consulta(self, nombre):
        import pyodbc
        sql = (self.carpeta / nombre).read_text(encoding="utf-8")
        with pyodbc.connect(self.cadena, readonly=True, timeout=30) as cn:
            cur = cn.cursor()
            cur.execute(sql)
            cols = [c[0].lower() for c in cur.description]
            return [{c: ("" if v is None else str(v).strip()) for c, v in zip(cols, fila)} for fila in cur.fetchall()]

    def leer(self, nombre):
        return self._consulta(self.cfg.get(f"consulta_{nombre}", f"{nombre}.sql"))

    def articulos(self):
        return self._consulta(self.cfg.get("consulta_articulos", "articulos.sql"))

    def maquinas(self):
        return self._consulta(self.cfg.get("consulta_maquinas", "maquinas.sql"))

    def ocupacion(self):
        return self._consulta(self.cfg.get("consulta_ocupacion", "ocupacion.sql"))


def importar_fdb():
    """Carga el paquete fdb. Python 3.13 quitó locale.resetlocale, que fdb todavía usa: se repone antes de importarlo."""
    import locale
    if not hasattr(locale, "resetlocale"):
        locale.resetlocale = lambda category=locale.LC_ALL: locale.setlocale(category, "")
    try:
        import fdb
    except ImportError:
        raise RuntimeError("Falta el paquete fdb: instala con  py -m pip install fdb") from None
    return fdb


class OrigenFirebird:
    """Lee SQL Pyme (Distrito K) directamente de su base de datos Firebird, siempre en modo solo lectura.

    Las consultas están en la carpeta sql/ y devuelven las columnas que espera la web.
    """

    def __init__(self, cfg):
        importar_fdb()
        self.cfg = cfg
        self.carpeta = (BASE / cfg.get("carpeta_consultas", "sql")).resolve()

    def conectar(self):
        fdb = importar_fdb()
        servidor = self.cfg.get("servidor", "")
        ruta = self.cfg.get("base_datos")
        dsn = f"{servidor}:{ruta}" if servidor else ruta
        extra = {"fb_library_name": self.cfg["cliente_firebird"]} if self.cfg.get("cliente_firebird") else {}
        con = fdb.connect(dsn=dsn, user=self.cfg.get("usuario"), password=self.cfg.get("clave"),
                          charset=self.cfg.get("charset", "WIN1252"), **extra)
        # Transacción de solo lectura: aunque una consulta intentara modificar algo, Firebird lo rechazaría.
        tr = con.trans(default_tpb=fdb.ISOLATION_LEVEL_READ_COMMITED_RO)
        return con, tr

    def consulta(self, sql):
        con, tr = self.conectar()
        try:
            cur = tr.cursor()
            cur.execute(sql)
            cols = [c[0].strip().lower() for c in cur.description]
            return [{c: ("" if v is None else str(v).strip()) for c, v in zip(cols, fila)} for fila in cur.fetchall()]
        finally:
            tr.rollback()
            con.close()

    def _fichero(self, clave, defecto):
        return self.consulta((self.carpeta / self.cfg.get(clave, defecto)).read_text(encoding="utf-8"))

    def leer(self, nombre):
        return self._fichero(f"consulta_{nombre}", f"{nombre}.sql")

    def articulos(self):
        return self._fichero("consulta_articulos", "articulos.sql")

    def maquinas(self):
        return self._fichero("consulta_maquinas", "maquinas.sql")

    def ocupacion(self):
        return self._fichero("consulta_ocupacion", "ocupacion.sql")

    def explorar(self, destino, contar):
        """Escribe las tablas y columnas de la base de datos (y, si se pide, cuántas filas tiene cada tabla). No lee datos."""
        filas = self.consulta("""
            SELECT TRIM(r.RDB$RELATION_NAME) AS tabla, TRIM(f.RDB$FIELD_NAME) AS columna,
                   t.RDB$FIELD_TYPE AS tipo, t.RDB$FIELD_LENGTH AS longitud
            FROM RDB$RELATIONS r
            JOIN RDB$RELATION_FIELDS f ON f.RDB$RELATION_NAME = r.RDB$RELATION_NAME
            JOIN RDB$FIELDS t ON t.RDB$FIELD_NAME = f.RDB$FIELD_SOURCE
            WHERE COALESCE(r.RDB$SYSTEM_FLAG, 0) = 0 AND r.RDB$VIEW_BLR IS NULL
            ORDER BY r.RDB$RELATION_NAME, f.RDB$FIELD_POSITION""")
        tipos = {7: "smallint", 8: "integer", 10: "float", 12: "date", 13: "time", 14: "char", 16: "bigint/numeric",
                 27: "double", 35: "timestamp", 37: "varchar", 261: "blob"}
        tablas = {}
        for f in filas:
            tablas.setdefault(f["tabla"], []).append(f"{f['columna']} ({tipos.get(int(f['tipo']), f['tipo'])} {f['longitud']})")
        with open(destino, "w", encoding="utf-8") as out:
            out.write(f"Estructura de la base de datos de SQL Pyme · {datetime.now():%d/%m/%Y %H:%M}\n")
            out.write(f"{len(tablas)} tablas. Solo nombres de tablas y columnas: no contiene datos de clientes ni de artículos.\n\n")
            for tabla, columnas in tablas.items():
                total = ""
                if contar:
                    try:
                        total = f" · {self.consulta(f'SELECT COUNT(*) AS n FROM \"{tabla}\"')[0]['n']} filas"
                    except Exception as e:  # una tabla ilegible no impide el resto
                        total = f" · no se pudo contar ({e})"
                out.write(f"[{tabla}]{total}\n  " + "\n  ".join(columnas) + "\n\n")
        return len(tablas)


# ---------------------------------------------------------------- conversiones

def numero(valor, defecto=None):
    """Acepta 1.234,56 (formato español) y 1234.56."""
    if valor is None or str(valor).strip() == "":
        return defecto
    v = str(valor).strip().replace("€", "").replace(" ", "")
    if "," in v:
        v = v.replace(".", "").replace(",", ".")
    try:
        return float(v)
    except ValueError:
        return defecto


def fecha(valor):
    """Devuelve AAAA-MM-DD a partir de AAAA-MM-DD, DD/MM/AAAA o fecha con hora."""
    v = str(valor).strip()[:10]
    for formato in ("%Y-%m-%d", "%d/%m/%Y", "%d-%m-%Y"):
        try:
            return datetime.strptime(v, formato).strftime("%Y-%m-%d")
        except ValueError:
            pass
    return None


def preparar_articulos(filas, familias):
    salida, descartados = [], []
    for f in filas:
        ref = f.get("ref", "")
        precio, stock = numero(f.get("precio_neto")), numero(f.get("stock"), 0)
        if not ref or precio is None:
            descartados.append(ref or "(sin referencia)")
            continue
        fam = f.get("familia", "")
        a = {
            "ref": ref,
            "nombre": f.get("nombre", ""),
            "precio_neto": round(precio, 4),
            "stock": max(0, int(stock)),
            "familia": familias.get(fam.lower(), fam),
            "marca": f.get("marca", ""),
            "unidad": f.get("unidad", "") or "ud",
            "caja": int(numero(f.get("caja"), 1) or 1),
            "ean": f.get("ean", ""),
        }
        if f.get("activo", "") != "":
            a["activo"] = f["activo"].lower() in ("1", "s", "si", "sí", "true", "x")
        salida.append(a)
    return salida, descartados


# ---------------------------------------------------------------- tareas

def sync_articulos(web, origen, familias):
    articulos, descartados = preparar_articulos(origen.articulos(), familias)
    if descartados:
        log.warning("%d artículos sin referencia o precio, no se envían: %s", len(descartados), ", ".join(descartados[:10]))
    total = {"creados": 0, "actualizados": 0, "sin_cambios": 0, "errores": 0}
    for i in range(0, len(articulos), LOTE):
        r = web.post("/articulos", {"articulos": articulos[i:i + LOTE]})
        for k in total:
            v = r.get(k, 0)
            total[k] += len(v) if isinstance(v, list) else v
        for e in r.get("errores", []):
            log.warning("Artículo %s: %s", e.get("ref"), e.get("error"))
    log.info("Artículos: %d leídos · %s", len(articulos), ", ".join(f"{k} {v}" for k, v in total.items()))


def sync_alquiler(web, origen):
    maquinas = [{
        "ref": m.get("ref", ""),
        "nombre": m.get("nombre", ""),
        "unidades": int(numero(m.get("unidades"), 0)),
        "precio_dia": numero(m.get("precio_dia"), 0),
        "fianza": numero(m.get("fianza"), 0),
    } for m in origen.maquinas() if m.get("ref")]
    ocupacion = []
    for o in origen.ocupacion():
        desde, hasta = fecha(o.get("desde", "")), fecha(o.get("hasta", ""))
        if o.get("ref") and desde and hasta:
            fila = {"ref": o["ref"], "desde": desde, "hasta": hasta}
            # Opcional: con el cliente y su correo la web envía el recordatorio de devolución.
            for extra in ("cliente", "email", "documento", "codigo"):
                if o.get(extra):
                    fila[extra] = o[extra]
            ocupacion.append(fila)
    r = web.post("/alquiler", {"maquinas": maquinas, "ocupacion": ocupacion})
    log.info("Alquiler: %d máquinas, %d ocupaciones · respuesta: %s", len(maquinas), len(ocupacion), resumen(r))


def sync_clientes(web, origen):
    """Clientes de empresa: tarifa, descuentos por familia, riesgo y forma de pago (para su área de empresa)."""
    clientes = []
    for c in origen.leer("clientes"):
        if not c.get("codigo") or not c.get("nombre"):
            continue
        descuentos = {}
        # Columnas dto_1 … dto_17 (familias de la web) y dto_otras (resto), en %.
        for k, v in c.items():
            if k.startswith("dto_") and numero(v) is not None:
                descuentos[k[4:]] = numero(v)
        clientes.append({
            "codigo": c["codigo"], "nif": c.get("nif", ""), "nombre": c["nombre"], "email": c.get("email", ""),
            "telefono": c.get("telefono", ""), "tarifa": c.get("tarifa", ""), "descuentos": descuentos,
            "forma_pago": c.get("forma_pago", ""), "vencimientos": c.get("vencimientos", ""),
            "riesgo_concedido": numero(c.get("riesgo_concedido"), 0), "riesgo_dispuesto": numero(c.get("riesgo_dispuesto"), 0),
            "bloqueado": str(c.get("bloqueado", "")).lower() in ("1", "s", "si", "sí", "true", "x"),
        })
    for i in range(0, len(clientes), LOTE):
        web.post("/clientes", {"clientes": clientes[i:i + LOTE]})
    log.info("Clientes de empresa: %d", len(clientes))


def sync_documentos(web, origen, carpeta_pdf, prueba):
    """Albaranes y facturas de los clientes (cabecera y líneas) y, si hay carpeta de PDF, sus PDF originales."""
    docs = {}
    for fila in origen.leer("documentos"):
        tipo = fila.get("tipo", "").lower().replace("á", "a")
        tipo = "factura" if tipo.startswith("fac") else "albaran" if tipo.startswith("alb") else ""
        fecha_doc = fecha(fila.get("fecha", ""))
        if not tipo or not fila.get("numero") or not fila.get("cliente") or not fecha_doc:
            continue
        d = docs.setdefault((tipo, fila["numero"]), {
            "tipo": tipo, "numero": fila["numero"], "cliente": fila["cliente"], "fecha": fecha_doc,
            "vencimiento": fecha(fila.get("vencimiento", "")) or None, "obra": fila.get("obra", ""),
            "base": numero(fila.get("base"), 0), "total": numero(fila.get("total"), 0), "estado": fila.get("estado", ""),
            # «Su pedido» de SQL Pyme: si la oficina escribe ahí WEB-1234, el albarán queda unido al pedido de la web.
            "pedido": fila.get("pedido", ""), "lineas": [],
        })
        # Una fila por línea del documento (si la consulta trae líneas): ref, articulo, cantidad, precio, importe.
        if fila.get("ref") or fila.get("articulo"):
            d["lineas"].append({"ref": fila.get("ref", ""), "nombre": fila.get("articulo", ""), "cantidad": numero(fila.get("cantidad"), 0),
                                "precio": numero(fila.get("precio"), 0), "importe": numero(fila.get("importe"), 0)})
    lista = list(docs.values())
    for d in lista:
        if not d["lineas"]:
            del d["lineas"]
    for i in range(0, len(lista), 200):
        web.post("/documentos", {"documentos": lista[i:i + 200]})
    log.info("Albaranes y facturas: %d", len(lista))

    if not carpeta_pdf:
        return
    carpeta = (BASE / carpeta_pdf).resolve()
    if not carpeta.is_dir() or prueba:
        return
    subidos = 0
    for p in web.get("/documentos/pdf/pendientes"):
        # El PDF se busca por su número, cambiando «/» por «-»: FV-26/01944 -> FV-26-01944.pdf
        ruta = carpeta / (p["numero"].replace("/", "-").replace("\\", "-") + ".pdf")
        if ruta.exists():
            web.subir_pdf(p["tipo"], p["numero"], ruta.read_bytes())
            subidos += 1
    log.info("PDF subidos: %d", subidos)


def recoger_pedidos(web, carpeta, prueba):
    """Guarda cada pedido nuevo de la web en la carpeta de entrada (JSON + CSV de líneas) y lo marca como recogido."""
    carpeta = (BASE / carpeta).resolve()
    carpeta.mkdir(parents=True, exist_ok=True)
    pedidos = web.get("/pedidos")
    for p in pedidos:
        nombre = f"pedido-web-{p['numero']}"
        if prueba:
            log.info("[prueba] guardaría %s (%d líneas, %.2f €)", nombre, len(p["lineas"]), p["totales"]["total"])
            continue
        (carpeta / f"{nombre}.json").write_text(json.dumps(p, ensure_ascii=False, indent=2), encoding="utf-8")
        with open(carpeta / f"{nombre}.csv", "w", newline="", encoding="cp1252", errors="replace") as f:
            w = csv.writer(f, delimiter=";")
            w.writerow(["pedido", "fecha", "origen", "entrega", "nif", "cliente", "ref", "articulo", "cantidad", "precio_unidad", "total_neto", "iva"])
            for l in p["lineas"]:
                w.writerow([p["numero"], p["fecha"][:10], p.get("origen", "web"), p.get("entrega", ""), p["cliente"]["nif"], p["cliente"]["empresa"] or p["cliente"]["nombre"],
                            l["ref"], l["nombre"], str(l["cantidad"]).replace(".", ","), str(l["precio_unidad"]).replace(".", ","),
                            str(l["total_neto"]).replace(".", ","), str(l["iva"]).replace(".", ",")])
        web.post(f"/pedidos/{p['id']}/exportado", {"erp_ref": f"FICHERO {nombre}"})
        log.info("Pedido %s guardado en %s", p["numero"], carpeta)
    log.info("Pedidos: %d nuevos", len(pedidos))


# ---------------------------------------------------------------- arranque

def _seccion(cfg, nombre):
    return nombre if cfg.has_section(nombre) else "origen"


def _tipo(cfg, nombre):
    return cfg[_seccion(cfg, nombre)].get("tipo", "csv")


def main():
    ap = argparse.ArgumentParser(description="Conector SQL Pyme <-> web OKALMA")
    ap.add_argument("tareas", nargs="*", choices=["articulos", "alquiler", "clientes", "documentos", "pedidos"], help="por defecto, todas")
    ap.add_argument("--config", default=str(BASE / "config.ini"))
    ap.add_argument("--prueba", action="store_true", help="no envía nada a la web")
    ap.add_argument("--explorar", action="store_true", help="guarda la estructura de la base de datos de SQL Pyme (sin datos)")
    ap.add_argument("--contar", action="store_true", help="con --explorar, añade cuántas filas tiene cada tabla")
    args = ap.parse_args()

    cfg = configparser.ConfigParser(interpolation=None)
    if not cfg.read(args.config, encoding="utf-8"):
        sys.exit(f"No encuentro {args.config}. Copia config.ejemplo.ini como config.ini y rellénalo.")

    logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s", handlers=[
        logging.FileHandler(BASE / cfg.get("general", "log", fallback="conector.log"), encoding="utf-8"),
        logging.StreamHandler(sys.stdout),
    ])

    web = Web(cfg.get("web", "url"), cfg.get("web", "clave"), args.prueba)

    def abrir_origen(seccion):
        # SQL Pyme puede tener varias empresas: [origen_articulos] y [origen_alquiler] permiten leer
        # cada cosa de su empresa. Si no existen, se usa [origen] para todo.
        sec = cfg[seccion] if cfg.has_section(seccion) else cfg["origen"]
        tipo = sec.get("tipo", "csv")
        if tipo == "firebird":
            return OrigenFirebird(sec)
        return OrigenSQL(sec) if tipo == "sqlserver" else OrigenCSV(sec)

    if args.explorar:
        hechos = 0
        for seccion in [s for s in cfg.sections() if s.startswith("origen")]:
            if cfg[seccion].get("tipo") != "firebird":
                continue
            destino = BASE / f"estructura_{seccion}.txt"
            try:
                n = OrigenFirebird(cfg[seccion]).explorar(destino, args.contar)
                log.info("%s: %d tablas guardadas en %s", seccion, n, destino.name)
                hechos += 1
            except Exception as e:
                log.error("%s: no se pudo leer la base de datos (%s)", seccion, e)
        if not hechos:
            log.error("No hay ninguna sección [origen...] con tipo = firebird en config.ini")
        sys.exit(0 if hechos else 1)

    familias = {k.lower(): v for k, v in cfg["familias"].items()} if cfg.has_section("familias") else {}
    tareas = args.tareas or ["articulos", "alquiler", "clientes", "documentos", "pedidos"]

    fallos = 0
    for tarea in tareas:
        try:
            if tarea == "articulos":
                sync_articulos(web, abrir_origen("origen_articulos"), familias)
            elif tarea == "alquiler":
                sync_alquiler(web, abrir_origen("origen_alquiler"))
            elif tarea == "clientes":
                if not cfg.has_option(_seccion(cfg, "origen_clientes"), "clientes") and _tipo(cfg, "origen_clientes") == "csv":
                    log.info("clientes: sin fichero configurado, se omite")
                    continue
                sync_clientes(web, abrir_origen("origen_clientes"))
            elif tarea == "documentos":
                if not cfg.has_option(_seccion(cfg, "origen_clientes"), "documentos") and _tipo(cfg, "origen_clientes") == "csv":
                    log.info("documentos: sin fichero configurado, se omite")
                    continue
                sync_documentos(web, abrir_origen("origen_clientes"), cfg.get("documentos", "carpeta_pdf", fallback=""), args.prueba)
            elif tarea == "pedidos":
                recoger_pedidos(web, cfg.get("pedidos", "carpeta", fallback="pedidos_web"), args.prueba)
        except Exception as e:  # una tarea fallida no impide las demás
            fallos += 1
            log.error("%s: %s", tarea, e)
    sys.exit(1 if fallos else 0)


if __name__ == "__main__":
    main()
