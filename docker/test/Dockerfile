ARG PHP_IMAGE=php:8.6-cli@sha256:060926276f19a3b1044404d9494dc55203f73609e9a76e871f0866cb10d399ed
FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer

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
