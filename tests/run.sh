#!/bin/sh
# Sobe os três ambientes, instala o ZIP em cada um e roda os testes ao mesmo tempo. Precisa de Docker e Python 3.
cd "$(dirname "$0")/.."; ZIP=$(ls dist/*.zip)
python3 tests/cores.py || exit 1
docker build -q -t gf-php84 tests >/dev/null || exit 1
docker build -q -t gf-php86 --build-arg PHP=8.6 tests >/dev/null || exit 1
docker run --rm -v "$PWD:/p:ro" gf-php84 php /p/tests/idiomas.php || exit 1
docker build -q -t gf-php85 -f - tests >/dev/null <<D || exit 1
FROM php:8.5-cli
RUN docker-php-ext-install pdo_mysql >/dev/null
RUN printf 'display_errors=0\ndisplay_startup_errors=0\n' > /usr/local/etc/php/conf.d/hospedagem.ini
D
# Sem uma extensão necessária, o sistema diz qual falta em vez de abrir em branco. A mbstring não entra na lista, porque tem substituta.
! docker run --rm gf-php86 php -m | grep -qx mbstring || { echo 'FALHA o ambiente do PHP 8.6 deveria estar sem a mbstring'; exit 1; }
docker run --rm -v "$PWD:/p:ro" php:8.6-cli php /p/index.php | grep -q 'Faltam extensões do PHP: pdo_mysql\.' || { echo 'FALHA aviso de extensão que falta'; exit 1; }
docker network create gfnet >/dev/null 2>&1
env_up() { # nome imagem-php imagem-db porta
  docker rm -f $1-php $1-db >/dev/null 2>&1
  docker run -d --name $1-db --network gfnet -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=gf -e MARIADB_USER=gf -e MARIADB_PASSWORD=senha-teste --tmpfs /var/lib/mysql $3 >/dev/null
  if [ $2 != gf-php85 ]; then docker run -d --name $1-php --network gfnet -p 127.0.0.1:$4:80 $2 >/dev/null
  else docker run -d --name $1-php --network gfnet -p 127.0.0.1:$4:80 -e PHP_CLI_SERVER_WORKERS=8 -w /var/www/html $2 sh -c 'mkdir -p /var/www/html; php -S 0.0.0.0:80 -t /var/www/html' >/dev/null; fi
  rm -rf /tmp/gf-$1; mkdir /tmp/gf-$1; unzip -q $ZIP -d /tmp/gf-$1; docker cp -q /tmp/gf-$1/financeiro $1-php:/var/www/html/; docker exec $1-php chown -R www-data /var/www/html
  for i in $(seq 60); do docker exec $1-db mariadb -ugf -psenha-teste gf -e 'select 1' >/dev/null 2>&1 && break; sleep 1; done; sleep 1
}
env_up novo gf-php84 mariadb:12.3.2 8184 & env_up antigo gf-php85 mariadb:10.11 8185 & env_up recente gf-php86 mariadb:12.3.2 8186 & wait
python3 -u tests/run.py 8184 novo-php novo-db apache > /tmp/gf-novo.txt 2>&1 & A=$!
python3 -u tests/run.py 8185 antigo-php antigo-db embutido > /tmp/gf-antigo.txt 2>&1 & B=$!
python3 -u tests/run.py 8186 recente-php recente-db apache > /tmp/gf-recente.txt 2>&1 & C=$!
wait $A; a=$?; wait $B; b=$?; wait $C; c=$?
echo "PHP 8.4 + MariaDB 12.3.2:"; grep -vE '^ok ' /tmp/gf-novo.txt; echo "PHP 8.5 + MariaDB 10.11:"; grep -vE '^ok ' /tmp/gf-antigo.txt; echo "PHP 8.6 sem mbstring + MariaDB 12.3.2:"; grep -vE '^ok ' /tmp/gf-recente.txt
exit $((a+b+c))
