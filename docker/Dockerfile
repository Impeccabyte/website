FROM drupal:11.5.1-php8.5-apache

# Drush uses the database client.
RUN apt-get update \
  && apt-get install -y --no-install-recommends mariadb-client \
  && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/site.ini
ENV PATH="/opt/drupal/vendor/bin:${PATH}"
