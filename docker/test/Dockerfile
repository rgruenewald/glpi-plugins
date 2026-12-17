ARG PHP_IMAGE=php:8.6-cli@sha256:9bc69093cdff73d2dcf12bc34f4c308b8496a27dc3e6a4d0c332877289c6bf13
FROM composer:2@sha256:872f2298b722b665f5f3e6d8589d77fdc37f509da946e6835e59d08b86d0f9d6 AS composer

FROM ${PHP_IMAGE}

RUN apt-get update \
 && apt-get install -y --no-install-recommends bash git libicu-dev libonig-dev libzip-dev unzip \
 && docker-php-ext-install intl mbstring zip \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/local/bin/composer

ENV COMPOSER_VENDOR_DIR=/app/vendor
ENV COMPOSER_CACHE_DIR=/phpunit-cache
WORKDIR /app
CMD ["bash", "-lc", "composer install --no-interaction --prefer-dist && vendor/bin/phpunit --cache-directory=/phpunit-cache && ROOT=. bash scripts/verify/score.sh"]
