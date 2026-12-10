# Типовые команды разработки и развёртывания BI-системы TrustMRR (см. руководство по развёртыванию в ПЗ)
DC := docker compose
DOCKER_GID := $(shell stat -c %g /var/run/docker.sock 2>/dev/null)
PHP_TEST := docker run --rm --network host -u $(shell id -u):$(shell id -g) --group-add $(DOCKER_GID) \
	-v /var/run/docker.sock:/var/run/docker.sock -v $(CURDIR)/backend:/app -w /app -e APP_ENV=test trustmrr-backend:dev


.PHONY: up dev down build migrate admin import test test-backend test-analytics test-frontend logs

up:            ## запустить все сервисы (production-образы)
	$(DC) up -d --build

dev:           ## режим разработки: исходники backend монтируются в контейнеры
	$(DC) -f compose.yaml -f compose.dev.yaml up -d --build

down:          ## остановить сервисы (данные в томах сохраняются)
	$(DC) down

migrate:       ## применить миграции БД
	$(DC) exec backend php bin/console doctrine:migrations:migrate -n

admin:         ## создать администратора: make admin EMAIL=... PASSWORD=...
	$(DC) exec backend php bin/console app:user:create-admin $(EMAIL) '$(PASSWORD)'

import:        ## импорт снимка из файлов выгрузки: make import LIST=... DETAILS=...
	$(DC) run --rm -v $(dir $(abspath $(LIST))):/data/list:ro -v $(dir $(abspath $(DETAILS))):/data/details:ro backend \
		php -d memory_limit=1G bin/console app:sync:import /data/list/$(notdir $(LIST)) --details=/data/details/$(notdir $(DETAILS))

test: test-backend test-analytics test-frontend

test-backend:  ## PHPUnit: модульные и интеграционные (Testcontainers: PostgreSQL, Redis, Kafka)
	$(PHP_TEST) php bin/phpunit

test-analytics: ## pytest: модульные, эталонные (лаба 3) и интеграционные (Testcontainers)
	cd analytics && .venv/bin/python -m pytest -q

test-frontend: ## Vitest, проверка типов и сборка SPA
	cd frontend && npm test -- --run && npx tsc --noEmit && npm run build

logs:
	$(DC) logs -f --tail=100
