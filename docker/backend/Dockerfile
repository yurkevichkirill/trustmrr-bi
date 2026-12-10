# Backend: PHP 8.4 + Symfony 7.4 на FrankenPHP (встроенный веб-сервер Caddy).
# Цель dev — окружение разработки (исходники монтируются, compose.dev.yaml),
# цель prod — самодостаточный образ: зависимости и код внутри, миграции и ключи JWT при запуске.
FROM dunglas/frankenphp:1-php8.4-alpine AS base
RUN install-php-extensions pdo_pgsql rdkafka redis intl opcache zip apcu gd pcntl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 SERVER_NAME=":8000"
WORKDIR /app

FROM base AS dev
RUN install-php-extensions pcov

FROM base AS prod
ENV APP_ENV=prod APP_DEBUG=0
COPY backend/composer.json backend/composer.lock backend/symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-progress
COPY backend/ ./
RUN composer dump-autoload --classmap-authoritative --no-dev \
 && mkdir -p var config/jwt && chown -R www-data:www-data var config/jwt
COPY docker/backend/entrypoint.sh /usr/local/bin/app-entrypoint
ENTRYPOINT ["app-entrypoint"]
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
