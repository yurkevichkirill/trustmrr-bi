# Скрипт базы данных

`schema.sql` — SQL всех миграций Doctrine по порядку (24 таблицы, ключи, индексы, CHECK-ограничения,
представление `v_startup_metrics`, справочники). Генерируется из миграций на пустой БД:

    docker compose run --rm -v $PWD/db:/db -e DATABASE_URL=<пустая БД> backend \
        php bin/console doctrine:migrations:migrate -n --write-sql=/db/schema.sql

Источник истины — `backend/migrations/`; при развёртывании схема создаётся командой
`php bin/console doctrine:migrations:migrate`.
