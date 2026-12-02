# Imagem do AgentFin: PHP + Apache, servindo só a pasta public/.
# O banco, os recibos e o .env NÃO entram na imagem: chegam por volume (ver docker-compose.yml).
FROM php:8.4-apache

# pdo_sqlite, mbstring, curl e fileinfo já vêm na imagem oficial.
RUN a2enmod remoteip headers \
 && sed -ri 's!/var/www/html!/var/www/app/public!g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY deploy/apache-agentfin.conf /etc/apache2/conf-enabled/zz-agentfin.conf
COPY deploy/php-agentfin.ini "$PHP_INI_DIR/conf.d/agentfin.ini"

WORKDIR /var/www/app
COPY --chown=root:root . /var/www/app
RUN rm -rf /var/www/app/storage/* /var/www/app/.env \
 && mkdir -p /var/www/app/storage/receipts /var/www/app/storage/backups \
 && chown -R www-data:www-data /var/www/app/storage
