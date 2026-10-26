# syntax=docker/dockerfile:1
FROM php:8.4-cli-bookworm
RUN --mount=type=secret,id=proxy_ca,target=/run/secrets/proxy_ca \
    if [ -f /run/secrets/proxy_ca ]; then export CURL_CA_BUNDLE=/run/secrets/proxy_ca SSL_CERT_FILE=/run/secrets/proxy_ca; fi; \
    apt-get update && apt-get install -y --no-install-recommends libpq-dev libsqlite3-dev libonig-dev libxml2-dev libicu-dev libzip-dev unzip git \
    && docker-php-ext-install pdo_pgsql pdo_sqlite mbstring dom xml xmlwriter intl zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN --mount=type=secret,id=proxy_ca,target=/run/secrets/proxy_ca \
    if [ -f /run/secrets/proxy_ca ]; then export COMPOSER_CAFILE=/run/secrets/proxy_ca; fi; \
    composer install --no-interaction --prefer-dist --optimize-autoloader
RUN chmod +x docker-entrypoint.sh && touch .env && php artisan filament:assets
EXPOSE 8000
ENTRYPOINT ["./docker-entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
