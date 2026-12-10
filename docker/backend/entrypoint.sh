#!/bin/sh
# Подготовка production-контейнера backend перед запуском основного процесса:
# ключи JWT (один раз, в общем томе) и миграции БД (только в контейнере веб-сервера).
set -e
if [ "$APP_ENV" = "prod" ]; then
  php bin/console cache:warmup -n >/dev/null
  case "$1" in
    -*) # основной процесс — веб-сервер (аргументы FrankenPHP); фоновые процессы получают команду php
      php bin/console lexik:jwt:generate-keypair --skip-if-exists -n
      php bin/console doctrine:migrations:migrate -n --allow-no-migration ;;
  esac
fi
exec docker-php-entrypoint "$@"
