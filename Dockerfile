FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

FROM php:8.3-apache

# SQLite et mbstring sont déjà dans l'image officielle ; on ajoute juste OPcache.
RUN docker-php-ext-install opcache \
 && a2enmod rewrite headers

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/bikini.ini
COPY docker/entrypoint.sh /usr/local/bin/bikini-entrypoint

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html
RUN chmod +x /usr/local/bin/bikini-entrypoint \
 && rm -rf tests .env \
 && mkdir -p /data && chown www-data:www-data /data

EXPOSE 80
ENTRYPOINT ["bikini-entrypoint"]
CMD ["apache2-foreground"]
