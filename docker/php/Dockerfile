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
