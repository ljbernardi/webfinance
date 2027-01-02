#!/bin/sh
# Refaz app/vendor a partir do composer.lock, só com o que vai para o servidor. Rode ao mudar uma biblioteca
# ou os arquivos de carga em composer.json, e inclua app/vendor no commit.
set -eu
cd "$(dirname "$0")/.."
rm -rf app/vendor
COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_ROOT_VERSION=1.0.0 composer install -q --no-dev --no-interaction --ignore-platform-req=php --optimize-autoloader
find app/vendor -type d \( -name tests -o -name test -o -name examples -o -name docs -o -name doc -o -name tutorial -o -name makefont -o -name .github -o -name language \) -prune -exec rm -rf {} +
# Página do PHPMailer para criar chaves de acesso. O sistema não usa, e ela não precisa ir para o servidor.
rm -f app/vendor/phpmailer/phpmailer/get_oauth_token.php
# O Composer grava aqui o commit atual, o que mudaria o arquivo a cada vez.
sed -i "1,12s/'reference' => '[0-9a-f]*'/'reference' => null/" app/vendor/composer/installed.php
