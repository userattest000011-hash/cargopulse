FROM php:8.2-apache

RUN docker-php-ext-install pdo pdo_mysql

# Allow Apache to serve from /var/www/html and support PORT env (Render/Railway)
RUN a2enmod rewrite headers

COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html/uploads /var/www/html/api/cache \
    && chmod -R 775 /var/www/html/uploads /var/www/html/api/cache

# Configure Apache to listen on PORT if provided
RUN printf 'Listen ${PORT:-80}\n<VirtualHost *:${PORT:-80}>\n  DocumentRoot /var/www/html\n  <Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n  </Directory>\n</VirtualHost>\n' > /etc/apache2/sites-available/000-default.conf \
 && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
 && a2enconf servername

ENV PORT=80
EXPOSE 80

CMD ["bash","-lc","sed -ri \"s/Listen 80/Listen ${PORT:-80}/\" /etc/apache2/ports.conf && sed -ri \"s/:80>/:${PORT:-80}>/g\" /etc/apache2/sites-available/000-default.conf && apache2-foreground"]