FROM php:8.4-fpm AS base

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libpq-dev libzip-dev librabbitmq-dev ffmpeg \
    && docker-php-ext-install pdo_pgsql zip pcntl \
    && pecl install amqp-2.2.0 \
    && docker-php-ext-enable amqp \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN pecl install redis-6.3.0 && docker-php-ext-enable redis

WORKDIR /app
RUN mkdir -p /app/var/avatars /app/var/videos && chown -R www-data:www-data /app/var

FROM base AS development
COPY docker/php/php.ini /usr/local/etc/php/conf.d/app.ini

FROM base AS production
COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/app.ini
COPY app/ /app/
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --classmap-authoritative \
    && mkdir -p var/cache var/log var/avatars \
    && chown -R www-data:www-data var

FROM node:24-alpine AS frontend-build
WORKDIR /frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY frontend/index.html frontend/vite.config.js ./
COPY frontend/src ./src
RUN npm run build

FROM nginx:stable-alpine AS web-production
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=production /app/public /app/public
COPY --from=frontend-build /frontend/dist /app/public
