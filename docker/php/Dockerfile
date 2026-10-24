# syntax=docker/dockerfile:1.7
FROM php:8.4-fpm-bookworm AS base

ARG UID=1000
ARG GID=1000

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip default-mysql-client \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_mysql redis intl bcmath gd zip pcntl opcache exif \
    && groupmod -o -g "${GID}" www-data \
    && usermod -o -u "${UID}" -g www-data www-data

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-cargoflow.ini

WORKDIR /var/www/html

USER www-data

CMD ["php-fpm"]

# ---------------------------------------------------------------------------------------------------------
# Production: the code, its production dependencies and the built assets baked into one image. Nothing is
# mounted; storage is the only writable path and belongs on a volume.
# ---------------------------------------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY vite.config.js ./
COPY resources resources
RUN npm run build

FROM base AS vendor
USER root
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --no-autoloader --prefer-dist

FROM base AS production
USER root
ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor vendor
COPY --chown=www-data:www-data --from=assets /app/public/build public/build
RUN rm -rf node_modules tests .github phpunit*.xml \
    && composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
USER www-data
CMD ["php-fpm"]

# The web server for production: nginx with the public directory of the very same build, so a deploy never
# serves assets from an older release.
FROM nginx:1.27-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=production /var/www/html/public /var/www/html/public
