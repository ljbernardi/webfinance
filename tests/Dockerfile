FROM php:8.4-apache
RUN docker-php-ext-install pdo_mysql >/dev/null && a2enmod rewrite headers >/dev/null
RUN sed -ri 's/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
