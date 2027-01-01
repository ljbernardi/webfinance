ARG PHP=8.4
FROM php:${PHP}-apache
# A imagem oficial do PHP 8.6 não traz a mbstring. Fica assim de propósito, para testar a substituta.
RUN docker-php-ext-install pdo_mysql >/dev/null && a2enmod rewrite headers >/dev/null
RUN sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
# Como nas hospedagens, os avisos do PHP vão só para o registro.
RUN printf 'display_errors=0\ndisplay_startup_errors=0\n' > /usr/local/etc/php/conf.d/hospedagem.ini
