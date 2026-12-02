#!/usr/bin/env bash
# Sincroniza los CSV de ejemplo con el conector real, igual que lo hará el ordenador de la tienda.
set -euo pipefail
cd "$(dirname "$0")/.."
URL=${OKALMA_URL:-http://localhost:8080}
DIR=$(mktemp -d)
cp conector/okalma_conector.py "$DIR/" && mkdir -p "$DIR/datos" && cp conector/ejemplo/*.csv "$DIR/datos/"
CLAVE=$(php dev/newkey.php)
printf '[web]\nurl = %s/wp-json/okalma/v1\nclave = %s\n[origen]\ntipo = csv\ncarpeta = datos\narticulos = articulos.csv\nmaquinas = maquinas.csv\nocupacion = ocupacion.csv\nclientes = clientes.csv\ndocumentos = documentos.csv\n[pedidos]\ncarpeta = pedidos_web\n' "$URL" "$CLAVE" > "$DIR/config.ini"
python3 "$DIR/okalma_conector.py" --config "$DIR/config.ini"
