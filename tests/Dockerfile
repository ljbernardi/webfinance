ARG PHP=8.4
FROM php:${PHP}-apache
# A imagem oficial do PHP 8.6 não traz mais a mbstring.
RUN php -m | grep -qx mbstring || { docker-php-ext-configure mbstring --disable-mbregex >/dev/null && docker-php-ext-install mbstring >/dev/null; }
RUN docker-php-ext-install pdo_mysql >/dev/null && a2enmod rewrite headers >/dev/null
RUN sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
