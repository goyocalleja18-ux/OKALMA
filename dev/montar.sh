#!/usr/bin/env bash
# Monta una web de prueba de OKALMA desde cero: WordPress + WooCommerce (en español) + plugin y tema de este repositorio.
# Necesita: php (8.1+ con mysqli, zip, gd, intl), un servidor MariaDB/MySQL, curl y unzip.
#
#   DB_HOST=127.0.0.1 DB_USER=root DB_PASSWORD=root ./dev/montar.sh
#   php -S localhost:8080 -t site dev/router.php        -> http://localhost:8080  (admin / okalma-admin)
#
# Todo queda en la carpeta site/ (no se sube a GitHub). Para empezar de cero: borrar site/ y la base de datos.
set -euo pipefail
cd "$(dirname "$0")/.."
RAIZ=$(pwd)
DB_NAME=${DB_NAME:-okalma}; DB_USER=${DB_USER:-okalma}; DB_PASSWORD=${DB_PASSWORD:-okalma-dev}; DB_HOST=${DB_HOST:-localhost}
URL=${OKALMA_URL:-http://localhost:8080}
descarga() { curl -fsSL --retry 3 -o "$2" "$1"; }

if [ ! -f site/wp-load.php ]; then
  echo "· Descargando WordPress"
  descarga https://wordpress.org/latest.tar.gz /tmp/wp.tar.gz
  mkdir -p site && tar -xzf /tmp/wp.tar.gz -C site --strip-components=1
fi
if [ ! -d site/wp-content/plugins/woocommerce ]; then
  echo "· Descargando WooCommerce"
  descarga https://downloads.wordpress.org/plugin/woocommerce.latest-stable.zip /tmp/wc.zip
  unzip -q -o /tmp/wc.zip -d site/wp-content/plugins
fi

echo "· Traducciones al español"
WPV=$(php -r 'include "site/wp-includes/version.php"; echo $wp_version;')
WCV=$(sed -n 's/^ \* Version: *//p' site/wp-content/plugins/woocommerce/woocommerce.php | head -1)
mkdir -p site/wp-content/languages/plugins
paquete() { php -r '$j=json_decode(file_get_contents($argv[1]),true); foreach($j["translations"]??[] as $t) if($t["language"]==="es_ES"){echo $t["package"];break;}' "$1"; }
P=$(paquete "https://api.wordpress.org/translations/core/1.0/?version=$WPV" || true)
[ -n "$P" ] && descarga "$P" /tmp/core-es.zip && unzip -q -o /tmp/core-es.zip -d site/wp-content/languages
P=$(paquete "https://api.wordpress.org/translations/plugins/1.0/?slug=woocommerce&version=$WCV" || true)
[ -n "$P" ] && descarga "$P" /tmp/wc-es.zip && unzip -q -o /tmp/wc-es.zip -d site/wp-content/languages/plugins

echo "· Plugin y tema de OKALMA (enlazados: lo que se cambie en plugin/ y tema/ se ve al momento)"
ln -sfn "$RAIZ/plugin/okalma-core" site/wp-content/plugins/okalma-core
mkdir -p site/wp-content/themes site/wp-content/mu-plugins
ln -sfn "$RAIZ/tema/okalma" site/wp-content/themes/okalma
cp dev/dev-correo.php site/wp-content/mu-plugins/

if [ ! -f site/wp-config.php ]; then
  cat > site/wp-config.php <<PHP
<?php
// SOLO DESARROLLO / PRUEBAS. En el hosting se usa el wp-config.php que genera el instalador.
define( 'DB_NAME', '$DB_NAME' ); define( 'DB_USER', '$DB_USER' ); define( 'DB_PASSWORD', '$DB_PASSWORD' ); define( 'DB_HOST', '$DB_HOST' );
define( 'DB_CHARSET', 'utf8mb4' ); define( 'DB_COLLATE', '' );
\$table_prefix = 'okw_';
foreach ( [ 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ] as \$k ) define( \$k, 'dev-' . \$k );
define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_HOME', '$URL' ); define( 'WP_SITEURL', '$URL' );
if ( ! defined( 'ABSPATH' ) ) define( 'ABSPATH', __DIR__ . '/' );
require_once ABSPATH . 'wp-settings.php';
PHP
fi

echo "· Instalando y configurando"
php dev/instalar.php
php dev/activar.php "$@"
echo "Listo. Arranca con:  php -S ${URL#http://} -t site dev/router.php"
