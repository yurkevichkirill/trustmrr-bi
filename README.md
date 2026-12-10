# BI-система анализа рынка интернет-стартапов (TrustMRR)

Курсовой проект по дисциплине ИИСиК. Система загружает данные TrustMRR (выручка, MRR, цены продажи
стартапов), хранит снимки в PostgreSQL, рассчитывает модель справедливой цены, выявляет аномалии и
сегменты и показывает результаты в веб-интерфейсе.

| Часть | Технологии | Каталог |
|---|---|---|
| Клиентская часть (SPA) | Next.js 16, React 19, MUI, nginx | `frontend/` |
| Серверная часть (REST API) | PHP 8.4, Symfony 7.4, FrankenPHP | `backend/` |
| Аналитический сервис | Python 3.12, statsmodels, scipy | `analytics/` |
| Хранилище и обмен | PostgreSQL 17, Redis 8, Apache Kafka 4.1 (KRaft) | `compose.yaml` |
| Мониторинг | Prometheus 3.5, Grafana 12.1 | `docker/prometheus`, `docker/grafana` |

Контракт REST API находится в `contracts/openapi.json`, SQL-скрипт базы данных – в `db/schema.sql`.

## Требования

- Linux, macOS или Windows с WSL 2;
- Docker Engine 24+ и Docker Compose v2;
- не менее 4 ГБ ОЗУ и 10 ГБ свободного места на диске;
- свободные порты 8081, 8080, 5432, 29092, 3000 и 9091;
- GNU Make – необязательно: у каждой команды `make` ниже приведён эквивалент без него;
- для тестов: Node.js 22 и [uv](https://docs.astral.sh/uv/) (Python 3.12);
- для синхронизации с TrustMRR и курса НБ РБ – доступ в интернет к trustmrr.com и api.nbrb.by.

## Быстрый запуск

```bash
git clone git@github.com:yurkevichkirill/trustmrr-bi.git
cd trustmrr-bi
```

Все команды ниже выполняются из корня репозитория.

### 1. Параметры окружения

```bash
cp .env.example .env
```

Откройте `.env` и задайте значения:

| Переменная | Назначение |
|---|---|
| `POSTGRES_DB`, `POSTGRES_USER`, `POSTGRES_PASSWORD` | имя, пользователь и пароль базы данных |
| `APP_SECRET` | секрет Symfony, 32 случайных символа (`openssl rand -hex 16`) |
| `JWT_PASSPHRASE` | пароль ключа подписи JWT |
| `GRAFANA_ADMIN_PASSWORD` | пароль администратора Grafana |
| `TRUSTMRR_API_KEY` | ключ TrustMRR API вида `tmrr_…`; можно оставить пустым |

Без ключа API работает импорт из файлов (шаг 4), а синхронизация с TrustMRR завершается статусом
FAILED. Файл `.env` содержит секреты, поэтому в репозиторий его не добавляют.

### 2. Сборка и запуск

```bash
docker compose up -d --build      # или make up
docker compose ps
```

Первая сборка занимает 5–10 минут. Через 1–2 минуты после запуска сервисы с проверкой состояния
(postgres, redis, kafka, backend, backend-consumer, backend-messenger, backend-scheduler, analytics,
frontend) должны быть в состоянии `healthy`, prometheus и grafana – `Up`, а `kafka-init` – `Exited (0)`:
он один раз создаёт четыре топика и четыре DLT. При первом
запуске backend применяет миграции: создаются 24 таблицы, представление `v_startup_metrics` и
справочники (роли, модели, правила R01–R18, типы аномалий). При этом же запуске создаётся ключевая
пара JWT в томе `jwtkeys`.

### 3. Администратор

Самостоятельная регистрация в интерфейсе даёт только роль аналитика. Администратора создают
командой:

```bash
make admin EMAIL=admin@example.com PASSWORD='надёжный_пароль'
# без make:
docker compose exec backend php bin/console app:user:create-admin admin@example.com 'надёжный_пароль'
```

### 4. Загрузка данных

Есть два способа: синхронизация с TrustMRR по ключу API или импорт снимка из файлов выгрузки
(JSONL). Файлы выгрузки в репозиторий не входят: условия API TrustMRR разрешают публиковать только
агрегаты. В примере они лежат в каталоге `../data/raw` рядом с репозиторием:

```bash
make import LIST=../data/raw/list/2026-11-23.jsonl \
            DETAILS=../data/raw/details/2026-11-23.jsonl
# без make:
docker compose run --rm -v "$PWD/../data/raw:/data:ro" backend php -d memory_limit=1G \
    bin/console app:sync:import /data/list/2026-11-23.jsonl --details=/data/details/2026-11-23.jsonl
```

Импорт идёт через тот же конвейер, что и синхронизация. Он сохраняет снимки, проставляет флаги
качества данных, загружает курс НБ РБ и публикует событие `trustmrr.sync.completed`. По этому событию
сервис analytics пересчитывает модели, аномалии и сегменты. Импорт около 13,5 тыс. записей занимает
1–2 минуты, пересчёт аналитики – ещё до минуты.

Если ключ API задан, данные можно получить из TrustMRR без файлов: «Администрирование →
Синхронизация» в интерфейсе. Синхронизация также запускается автоматически каждый день в 03:00 UTC.

### 5. Проверка

```bash
curl http://localhost:8081/health
# {"status":"up","checks":{"postgres":"up","redis":"up","kafka":"up"}}
```

| Адрес | Что открывается |
|---|---|
| http://localhost:8081 | веб-интерфейс (вход под администратором из шага 3) |
| http://localhost:8080/health | REST API напрямую, без nginx |
| http://localhost:3000 | Grafana (`admin` / `GRAFANA_ADMIN_PASSWORD`), дашборд «TrustMRR BI – технические метрики» |
| http://localhost:9091/targets | Prometheus: цели backend и analytics в состоянии UP |

## Остановка и обновление

```bash
docker compose down               # остановить; данные остаются в томах
docker compose down -v            # остановить и удалить все данные (БД, Kafka, метрики)
git pull && docker compose up -d --build   # обновление; новые миграции применяются при запуске
```

Откат последней миграции и резервное копирование:

```bash
docker compose exec backend php bin/console doctrine:migrations:migrate prev -n
docker compose exec -T postgres pg_dump -U trustmrr -Fc trustmrr > trustmrr-$(date +%F).dump
docker compose exec -T postgres pg_restore -U trustmrr -d trustmrr --clean < trustmrr-ДАТА.dump
```

## Режим разработки

```bash
make dev        # исходники backend/ монтируются в контейнеры, изменения видны без пересборки
# без make: docker compose -f compose.yaml -f compose.dev.yaml up -d --build
```

Перед первым `make dev` установите зависимости Composer внутри dev-образа:

```bash
docker build --target dev -t trustmrr-backend:dev -f docker/backend/Dockerfile .
docker run --rm -u $(id -u):$(id -g) -v $PWD/backend:/app -w /app trustmrr-backend:dev \
    composer install --no-interaction
```

Клиентскую часть в режиме разработки можно запустить отдельно: `cd frontend && npm ci && npm run dev`
(http://localhost:3000). Остановите перед этим Grafana: она занимает тот же порт.

## Тесты

Тестовые фикстуры с выгрузкой TrustMRR (`backend/tests/fixtures/*.jsonl`,
`analytics/tests/fixtures/lab3_final_data.csv`) в репозиторий не входят: условия API TrustMRR
разрешают публиковать только агрегаты. Интеграционные и эталонные тесты требуют положить эти
файлы на место локально.

Подготовка (один раз):

```bash
# backend: dev-образ и зависимости Composer – см. «Режим разработки»
cd analytics && uv venv .venv && uv pip install --python .venv/bin/python -e . pytest "testcontainers[postgres,kafka]" && cd ..
cd frontend && npm ci && cd ..
```

Запуск:

| Команда | Что проверяет |
|---|---|
| `make test-backend` | PHPUnit: модульные и интеграционные тесты; Testcontainers поднимает PostgreSQL, Redis и Kafka |
| `make test-analytics` | pytest: модульные, эталонные и интеграционные тесты аналитического сервиса |
| `make test-frontend` | Vitest, проверка типов TypeScript и сборка SPA |
| `make test` | все три набора |

Без make:

```bash
docker run --rm --network host -u $(id -u):$(id -g) --group-add $(stat -c %g /var/run/docker.sock) \
    -v /var/run/docker.sock:/var/run/docker.sock -v $PWD/backend:/app -w /app -e APP_ENV=test \
    trustmrr-backend:dev php bin/phpunit                                   # backend
(cd analytics && .venv/bin/python -m pytest -q)                           # analytics
(cd frontend && npm test -- --run && npx tsc --noEmit && npm run build)  # frontend
```

Интеграционным тестам нужен запущенный Docker. Строки `rdkafka … Disconnected` в конце вывода PHPUnit
появляются при остановке тестового контейнера Kafka и ошибкой не являются. Ошибка «Port … is already in use» означает, что
случайный порт контейнера совпал с занятым. В этом случае запустите тесты повторно.

Те же проверки выполняет CI в GitHub Actions (`.github/workflows/ci.yml`) при каждом push и pull request.

## Частые проблемы

| Симптом | Причина и решение |
|---|---|
| `port is already allocated` | порт занят другим приложением; освободите его или измените левую часть `ports` в `compose.yaml` |
| backend не становится `healthy` | недоступна БД или ошибка в `.env`; смотрите `docker compose logs backend` |
| синхронизация FAILED, HTTP 401 | не задан или неверен `TRUSTMRR_API_KEY`; исправьте `.env` и выполните `docker compose up -d` |
| модели не пересчитываются | смотрите `docker compose logs analytics` и топик `trustmrr.sync.completed.DLT` (команда ниже) |
| синхронизация «висит» в REQUESTED/RUNNING | через 15 мин / 12 ч запуск автоматически переводится в FAILED, затем его можно повторить |

```bash
docker compose exec kafka /opt/kafka/bin/kafka-console-consumer.sh \
    --bootstrap-server kafka:9092 --topic trustmrr.sync.completed.DLT \
    --from-beginning --property print.headers=true
```

## Полезные команды

```bash
docker compose logs -f --tail=100                            # журналы всех сервисов (make logs)
docker compose exec backend php bin/console list app         # консольные команды приложения
docker compose exec backend php bin/console doctrine:migrations:status
docker compose exec postgres psql -U trustmrr trustmrr       # консоль БД
```
