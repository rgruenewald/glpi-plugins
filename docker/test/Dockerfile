ARG PHP_IMAGE=php:8.6-cli@sha256:c9512a9e30db401fdd23ee8d00c13be19f76997bf995138cc97028748d9e5c21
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
