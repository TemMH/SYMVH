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

FROM production AS render
ENV APP_ENV=prod APP_DEBUG=0 DEMO_MODE=1 VIDEO_ACCEL_ENABLED=1
RUN apt-get update \
    && apt-get install -y --no-install-recommends nginx \
    && rm -rf /var/lib/apt/lists/* \
    && rm /etc/nginx/sites-enabled/default \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log
COPY --from=frontend-build /frontend/dist /app/public
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
RUN sed -i -e 's/listen 80;/listen 10000;/' \
    -e '/resolver 127\.0\.0\.11/d' \
    -e '/set \$php_upstream /d' \
    -e 's/fastcgi_pass \$php_upstream;/fastcgi_pass 127.0.0.1:9000;/' \
    -e 's/client_max_body_size 510m;/client_max_body_size 1m;/' \
    /etc/nginx/conf.d/default.conf \
    && sed -i 's/^worker_processes auto;/worker_processes 1;/' /etc/nginx/nginx.conf \
    && printf '[www]\nlisten = 127.0.0.1:9000\npm.max_children = 3\n' > /usr/local/etc/php-fpm.d/zzz-render.conf
COPY docker/render/cache.yaml /app/config/packages/prod/render_cache.yaml
COPY docker/render/edge.conf /etc/nginx/render-edge.conf
COPY --chmod=755 docker/render/start.sh /usr/local/bin/kpac-render
USER www-data
RUN php bin/console app:demo:seed --media-only --no-interaction
USER root
EXPOSE 10000
CMD ["kpac-render"]
