# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# base: PHP-FPM 8.4 + Nginx and the extensions the API needs.
# ---------------------------------------------------------------------------
FROM php:8.4-fpm-alpine AS base

RUN apk add --no-cache nginx icu-libs libpq libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev postgresql-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip opcache bcmath \
    && apk del .build-deps

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY docker/nginx/default.conf /etc/nginx/http.d/default.conf
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/entrypoint

WORKDIR /var/www/html
EXPOSE 8000
ENTRYPOINT ["entrypoint"]

# ---------------------------------------------------------------------------
# dev: code is bind-mounted; Composer available inside the container.
# ---------------------------------------------------------------------------
FROM base AS dev

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=local

# ---------------------------------------------------------------------------
# vendor: production dependencies only (no dev packages).
# ---------------------------------------------------------------------------
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/root/.composer/cache \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative

# ---------------------------------------------------------------------------
# prod: final image, no Composer, code owned by root, runs as www-data.
# ---------------------------------------------------------------------------
FROM base AS prod

ENV APP_ENV=production APP_DEBUG=false
COPY docker/php/php-prod.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY --from=vendor /var/www/html /var/www/html
RUN rm -rf tests docker .env .env.* \
    && chown -R www-data:www-data storage bootstrap/cache

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8000/up > /dev/null || exit 1
