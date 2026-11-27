# syntax=docker/dockerfile:1

FROM composer:2 AS composer
RUN set -eux; \
    apk add --no-cache icu libzip; \
    apk add --no-cache --virtual .composer-build-deps $PHPIZE_DEPS icu-dev libzip-dev; \
    docker-php-ext-install -j"$(nproc)" intl zip; \
    apk del .composer-build-deps
WORKDIR /app

# Nur die Metadaten zuerst kopieren, damit Composer gut gecacht werden kann.
COPY composer.json composer.lock ./
COPY local/api-docs ./local/api-docs
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

FROM php:8.4-fpm-alpine

ARG UID=1000
ARG GID=1000

RUN set -eux; \
    apk add --no-cache \
        bash \
        freetype \
        icu \
        libavif \
        libjpeg-turbo \
        libpng \
        libwebp \
        libzip \
        nginx \
        oniguruma \
        sqlite \
        supervisor; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        freetype-dev \
        icu-dev \
        libavif-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        libwebp-dev \
        libzip-dev \
        linux-headers \
        oniguruma-dev \
        sqlite-dev; \
    docker-php-ext-configure gd \
        --with-avif \
        --with-freetype \
        --with-jpeg \
        --with-webp; \
    docker-php-ext-install -j"$(nproc)" \
        exif \
        gd \
        intl \
        opcache \
        pdo_mysql \
        pdo_sqlite \
        zip; \
    apk del .build-deps; \
    addgroup -g "$GID" -S flarum; \
    adduser -u "$UID" -S -D -H -G flarum flarum; \
    rm -rf /var/www/html /var/cache/apk/* /tmp/*; \
    mkdir -p /run/nginx /var/log/supervisor; \
    chown -R flarum:flarum /var/lib/nginx /var/log/nginx /run/nginx

WORKDIR /var/www/flarum

COPY --from=composer --chown=flarum:flarum /app/vendor ./vendor
COPY --chown=flarum:flarum composer.json composer.lock ./
COPY --chown=flarum:flarum extend.php flarum router.php site.php ./
COPY --chown=flarum:flarum local ./local
COPY --chown=flarum:flarum public ./public
COPY --chown=flarum:flarum storage ./storage
COPY --chown=flarum:flarum docker/etc/php-fpm.conf /usr/local/etc/php-fpm.d/zz-flarum.conf
COPY --chown=flarum:flarum docker/etc/php.ini /usr/local/etc/php/conf.d/zz-flarum.ini
COPY --chown=flarum:flarum docker/etc/nginx.conf /etc/nginx/nginx.conf
COPY --chown=flarum:flarum docker/etc/supervisord.conf /etc/supervisord.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/flarum-entrypoint
COPY --chmod=0755 docker/install.sh /usr/local/bin/flarum-install
COPY --chmod=0755 docker/initialize.php /usr/local/bin/flarum-initialize

RUN mkdir -p storage public/assets/avatars; \
    chown -R flarum:flarum storage public/assets

USER flarum
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/healthz || exit 1

ENTRYPOINT ["flarum-entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisord.conf"]
