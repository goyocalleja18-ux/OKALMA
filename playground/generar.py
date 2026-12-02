#!/usr/bin/env python3
"""Genera playground/blueprint.json a partir de configurar.php y okalma-demo.php.

Ejecutar después de cambiar cualquiera de los dos:   python3 playground/generar.py
(Las pruebas de GitHub comprueban que el blueprint está al día.)
"""
import json
import sys
from pathlib import Path

AQUI = Path(__file__).resolve().parent
REPO = "https://github.com/goyocalleja18-ux/OKALMA"


def blueprint():
    return {
        "$schema": "https://playground.wordpress.net/blueprint-schema.json",
        "meta": {"title": "OKALMA · web de demostración",
                 "description": "Tienda OKALMA con datos de ejemplo: particulares y empresas, panel del personal, pedido por teléfono, almacén, seguimiento, alquiler y envíos.",
                 "author": "OKALMA", "categories": ["WooCommerce"]},
        "landingPage": "/",
        "preferredVersions": {"php": "8.3", "wp": "latest"},
        "features": {"networking": True},
        "login": False,
        "steps": [
            {"step": "installPlugin", "pluginData": {"resource": "wordpress.org/plugins", "slug": "woocommerce"}, "options": {"activate": True}},
            {"step": "installPlugin", "pluginData": {"resource": "git:directory", "url": REPO, "ref": "main", "path": "plugin/okalma-core"}, "options": {"activate": True, "targetFolderName": "okalma-core"}},
            {"step": "installTheme", "themeData": {"resource": "git:directory", "url": REPO, "ref": "main", "path": "tema/okalma"}, "options": {"activate": True, "targetFolderName": "okalma"}},
            {"step": "setSiteLanguage", "language": "es_ES"},
            {"step": "writeFile", "path": "/wordpress/wp-content/mu-plugins/okalma-demo.php", "data": (AQUI / "okalma-demo.php").read_text(encoding="utf-8")},
            {"step": "runPHP", "code": (AQUI / "configurar.php").read_text(encoding="utf-8")},
            {"step": "setSiteOptions", "options": {"permalink_structure": "/%postname%/"}},
        ],
    }


if __name__ == "__main__":
    texto = json.dumps(blueprint(), ensure_ascii=False, indent=2) + "\n"
    destino = AQUI / "blueprint.json"
    if "--comprobar" in sys.argv:
        if destino.read_text(encoding="utf-8") != texto:
            sys.exit("playground/blueprint.json no está al día: ejecuta  python3 playground/generar.py")
        print("blueprint al día")
    else:
        destino.write_text(texto, encoding="utf-8")
        print("blueprint.json generado")
