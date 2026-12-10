# syntax=docker/dockerfile:1
# Image unique EPOTracer : interface React + API Laravel + file d'attente + tâches planifiées.
# nginx sert l'interface et relaie /api, /sanctum et /up vers PHP-FPM, sur la même adresse
# (le cookie de session reste first-party). Port : $PORT (Render), 10000 par défaut.

# 1. Interface (build statique)
FROM node:24-alpine AS interface
WORKDIR /spa
COPY spa/package.json spa/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY spa/ ./
RUN npm run build

# 2. Image finale : PHP 8.4 FPM + nginx + supervisord
FROM php:8.4-fpm-alpine

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql gd intl zip opcache bcmath pcntl \
    && apk add --no-cache nginx supervisor \
    && mkdir -p /run/nginx /var/www

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /var/www/api

# Dépendances PHP d'abord (couche mise en cache tant que composer.lock ne change pas).
COPY api/composer.json api/composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --no-autoloader

COPY api/ ./
RUN rm -rf tests storage/logs/*.log bootstrap/cache/*.php database/*.sqlite \
    && composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi \
    && test -f resources/views/vendor/mail/html/themes/epotracer.css \
    && test -f resources/views/vendor/notifications/email.blade.php \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs storage/app/private \
    && chown -R www-data:www-data storage bootstrap/cache

COPY --from=interface /spa/dist /var/www/spa

COPY docker/nginx.conf.modele /etc/nginx/epotracer.conf.modele
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-epotracer.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-epotracer.conf
COPY docker/demarrer.sh /usr/local/bin/demarrer
RUN chmod +x /usr/local/bin/demarrer && rm -f /etc/nginx/http.d/default.conf

ENV APP_ENV=production \
    DB_CONNECTION=pgsql \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    TRUSTED_PROXIES=* \
    SESSION_SECURE_COOKIE=true \
    FICHIERS_DISK=s3 \
    AWS_USE_PATH_STYLE_ENDPOINT=true \
    QUEUE_CONNECTION=database \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    MAIL_MAILER=brevo \
    PGSSLCERT=/var/www/.sans-certificat/postgresql.crt \
    PGSSLKEY=/var/www/.sans-certificat/postgresql.key \
    PORT=10000

EXPOSE 10000
CMD ["demarrer"]
