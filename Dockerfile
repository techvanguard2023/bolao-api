FROM dunglas/frankenphp:php8.6-alpine

RUN install-php-extensions pdo_mysql intl pcntl zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction

COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache /data/caddy /config/caddy \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && chmod +x docker/iniciar.sh

ENV SERVER_NAME=:8080 \
    APP_ENV=production \
    APP_DEBUG=false \
    APP_LOCALE=pt_BR \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning

USER www-data
EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=60s CMD wget -qO /dev/null http://127.0.0.1:8080/up || exit 1

CMD ["docker/iniciar.sh"]
