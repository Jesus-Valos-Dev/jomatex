FROM drupal:11.4-php8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev \
    && docker-php-ext-install -j2 bcmath intl \
    && rm -rf /var/lib/apt/lists/*

COPY php-jomatex.ini /usr/local/etc/php/conf.d/zz-jomatex.ini

WORKDIR /opt/drupal

RUN COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MEMORY_LIMIT=-1 \
    composer require --no-interaction --no-progress --prefer-dist --with-all-dependencies \
    "drupal/core-recommended:11.4.12" \
    "drupal/core-composer-scaffold:11.4.12" \
    "drupal/core-project-message:11.4.12" \
    "drupal/commerce:^3.3" "drush/drush:^13" \
    && composer check-platform-reqs \
    && chown -R www-data:www-data web/sites web/modules web/themes

COPY custom/themes/jomatex /opt/drupal/web/themes/custom/jomatex
COPY tools/seccion3 /opt/jomatex-tools

COPY custom/modules/jomatex_portal /opt/drupal/web/modules/custom/jomatex_portal

COPY tools/seccion6 /opt/jomatex-tools-seccion6

COPY custom/modules/jomatex_catalogo /opt/drupal/web/modules/custom/jomatex_catalogo

COPY tools/seccion6b /opt/jomatex-tools-seccion6b

COPY custom/modules/jomatex_cotizaciones /opt/drupal/web/modules/custom/jomatex_cotizaciones

COPY tools/seccion6c /opt/jomatex-tools-seccion6c

COPY custom/modules/jomatex_comercial /opt/drupal/web/modules/custom/jomatex_comercial
COPY tools/seccion6d /opt/jomatex-tools-seccion6d
