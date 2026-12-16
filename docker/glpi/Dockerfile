# docker/glpi/Dockerfile — GLPI 12 image with the
# ticketmailer plugin auto-installed. Pinned to a
# specific minor version so updates don't drift.

FROM php:8.6-apache@sha256:17e914da4f48db2a395f3a9e69206cd311b2d8dfdebc802477a31a69a246ecff

ARG GLPI_VERSION=12.0.3
ARG GLPI_SHA256=7be43a9b472db86506975ccef278e8f1f8164c556b399e057184dae9fdedce02
ENV GLPI_VERSION=${GLPI_VERSION} \
    DEBIAN_FRONTEND=noninteractive

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
        mariadb-client \
        unzip \
        git \
        libldap2-dev \
        libxml2-dev \
        libicu-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libcurl4-openssl-dev \
        libonig-dev \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install bcmath mysqli ldap intl gd mbstring \
 && rm -rf /var/lib/apt/lists/*

# Install GLPI upstream release.
RUN set -eux; \
    curl -fsSL "https://github.com/glpi-project/glpi/releases/download/${GLPI_VERSION}/glpi-${GLPI_VERSION}.tgz" \
        -o /tmp/glpi.tgz; \
    echo "${GLPI_SHA256}  /tmp/glpi.tgz" | sha256sum -c -; \
    tar -xzf /tmp/glpi.tgz -C /var/www/html/ --strip-components=1; \
    rm -f /tmp/glpi.tgz; \
    chown -R www-data:www-data /var/www/html

# GLPI 12 requires the public directory as Apache's document root. Legacy
# plugin PHP controllers must reach GLPI's Symfony front controller so
# Html::redirect() is converted into an HTTP response. Static plugin assets
# remain directly exposed because they are outside GLPI's `/public` tree.
RUN set -eux; \
    a2enmod alias rewrite; \
    sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf; \
    sed -i 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/000-default.conf; \
    sed -i '/<\/VirtualHost>/i\    FallbackResource /index.php' /etc/apache2/sites-available/000-default.conf; \
    printf '%s\n' \
        'AliasMatch ^/plugins/([^/]+)/(?!front/|ajax/|report/)(.+\.(?!php$)[^./]+)$ /var/www/html/plugins/$1/$2' \
        'AliasMatch ^/plugins/([^/]+)/(front|ajax|report)/(.+\.(?!php$)[^./]+)$ /var/www/html/plugins/$1/$2/$3' \
        '<Directory /var/www/html/plugins/>' \
        '    Options FollowSymLinks' \
        '    AllowOverride None' \
        '    Require all granted' \
        '</Directory>' \
        > /etc/apache2/conf-available/glpi-plugins.conf; \
    a2enconf glpi-plugins

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
COPY setup-glpi.sh         /usr/local/bin/setup-glpi.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh /usr/local/bin/setup-glpi.sh

ENTRYPOINT ["docker-entrypoint.sh"]
CMD ["apache2-foreground"]
