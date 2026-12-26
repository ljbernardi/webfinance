#!/bin/sh
# Gera dist/gerenciador-financeiro-<versão>.zip, pronto para enviar ao cPanel.
set -eu
cd "$(dirname "$0")/.."
V=$(sed -n "s/.*VERSION = '\(.*\)'.*/\1/p" app/src/App.php)
rm -rf dist && mkdir -p dist/financeiro
COMPOSER_ALLOW_SUPERUSER=1 composer install -q --no-dev --no-interaction --ignore-platform-req=php --optimize-autoloader
cp -R index.php sw.js .htaccess assets app dist/financeiro/
cp MANUAL.md MANUAL.en.md MANUAL.es.md LICENSE LICENCAS.txt dist/financeiro/
rm -f dist/financeiro/app/config/config.php
find dist/financeiro/app/storage -mindepth 1 ! -name .htaccess ! -name index.php -delete
# Só o código das bibliotecas vai para o servidor.
find dist/financeiro/app/vendor -type d \( -name tests -o -name test -o -name examples -o -name docs -o -name doc -o -name tutorial -o -name makefont -o -name .github -o -name language \) -prune -exec rm -rf {} +
find dist/financeiro -type d -exec chmod 755 {} + ; find dist/financeiro -type f -exec chmod 644 {} +
(cd dist && zip -qrX "gerenciador-financeiro-$V.zip" financeiro)
echo "dist/gerenciador-financeiro-$V.zip"
