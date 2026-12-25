# The site as it runs online: Apache and PHP, nothing else.
FROM php:8.2-apache

RUN docker-php-ext-install -j2 pdo_mysql opcache \
 && a2enmod headers rewrite \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY deploy/php.ini $PHP_INI_DIR/conf.d/sql-detective.ini
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/start.sh /usr/local/bin/start-site
COPY frontend /var/www/html/frontend
COPY backend /var/www/html/backend

# TiDB Cloud only accepts encrypted connections; these are the public certificates.
ENV PORT=10000 SQLDG_DB_CA=/etc/ssl/certs/ca-certificates.crt
CMD ["sh", "/usr/local/bin/start-site"]
