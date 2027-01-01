FROM php:8.3-cli-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends git libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /opt/plugin
COPY runtime/composer.json ./composer.json
RUN composer update --no-dev --prefer-dist --no-interaction --no-progress --classmap-authoritative
COPY runtime/router.php /opt/plugin/runtime/router.php
COPY runtime/register.php /opt/plugin/runtime/register.php
COPY bin/publish-runtime-metadata.php /opt/plugin/bin/publish-runtime-metadata.php
RUN mkdir -p /opt/plugin/storage && chown -R www-data:www-data /opt/plugin
USER www-data
EXPOSE 8081
CMD ["php", "-S", "0.0.0.0:8081", "-t", "/opt/plugin/runtime", "/opt/plugin/runtime/router.php"]
