FROM composer:2 AS composer

FROM php:8.4-cli-alpine

RUN apk add --no-cache \
        bash \
        git \
        unzip \
        icu-dev \
        postgresql-dev \
        libzip-dev \
        oniguruma-dev \
        patch \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl opcache pcntl zip

COPY --from=composer /usr/bin/composer /usr/bin/composer

RUN git config --system --add safe.directory /app

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_MAX_PARALLEL_HTTP=4

WORKDIR /app
