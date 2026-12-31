FROM php:8.2-apache

RUN docker-php-ext-install pdo pdo_mysql \
    && a2enmod rewrite headers

COPY . /var/www/html/

RUN chown -R www-data:www-data /var/www/html/uploads /var/www/html/api/cache \
    && chmod -R 775 /var/www/html/uploads /var/www/html/api/cache

# Runtime port config (Railway/Render provide PORT)
RUN printf '%s\n' '#!/usr/bin/env bash' \
    'set -e' \
    'PORT="${PORT:-80}"' \
    'echo "Listen ${PORT}" > /etc/apache2/ports.conf' \
    'cat > /etc/apache2/sites-available/000-default.conf <<CONF' \
    '<VirtualHost *:${PORT}>' \
    '  DocumentRoot /var/www/html' \
    '  <Directory /var/www/html>' \
    '    AllowOverride All' \
    '    Require all granted' \
    '    Options Indexes FollowSymLinks' \
    '  </Directory>' \
    '  ErrorLog ${APACHE_LOG_DIR}/error.log' \
    '  CustomLog ${APACHE_LOG_DIR}/access.log combined' \
    '</VirtualHost>' \
    'CONF' \
    'echo "ServerName localhost" > /etc/apache2/conf-available/servername.conf' \
    'a2enconf servername >/dev/null 2>&1 || true' \
    'exec apache2-foreground' > /usr/local/bin/start-apache.sh \
    && chmod +x /usr/local/bin/start-apache.sh

ENV PORT=80
EXPOSE 80

CMD ["/usr/local/bin/start-apache.sh"]
