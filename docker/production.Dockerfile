# The site with its code inside, for a server. Build it from a clean checkout,
# so nothing that Git ignores can end up in it. See "Production" in the README.
FROM drupal:11.5.1-php8.5-apache

RUN apt-get update \
  && apt-get install -y --no-install-recommends mariadb-client \
  && rm -rf /var/lib/apt/lists/* \
  && find /opt/drupal -mindepth 1 -delete

COPY docker/php.ini /usr/local/etc/php/conf.d/site.ini
COPY docker/apache-production.conf /etc/apache2/conf-enabled/production.conf
ENV PATH="/opt/drupal/vendor/bin:${PATH}"

WORKDIR /opt/drupal
COPY . .
RUN COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --optimize-autoloader \
  && mkdir -p web/sites/default/files \
  && chown www-data:www-data web/sites/default/files
