# Аналитический сервис BI-системы TrustMRR (Kafka-консьюмер, Python 3.12).
# Сборка: docker build -t trustmrr-analytics:dev .
FROM ghcr.io/astral-sh/uv:0.13.7 AS uv

FROM python:3.12-slim

COPY --from=uv /uv /usr/local/bin/uv

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    UV_COMPILE_BYTECODE=1 \
    UV_NO_CACHE=1 \
    VIRTUAL_ENV=/opt/venv \
    PATH=/opt/venv/bin:$PATH \
    METRICS_PORT=9100

WORKDIR /app

# Зависимости отдельным слоем: пересобираются только при изменении pyproject.toml
COPY pyproject.toml ./
RUN uv venv --python /usr/local/bin/python3.12 /opt/venv \
 && uv pip install --python /opt/venv/bin/python -r pyproject.toml

COPY trustmrr_analytics ./trustmrr_analytics

# Непривилегированный пользователь
RUN groupadd --gid 10001 analytics \
 && useradd --uid 10001 --gid analytics --no-create-home --shell /usr/sbin/nologin analytics
USER analytics:analytics

# Метрики Prometheus (prometheus_client)
EXPOSE 9100

HEALTHCHECK --interval=30s --timeout=10s --start-period=20s --retries=3 \
  CMD ["python", "-m", "trustmrr_analytics.health"]

CMD ["python", "-m", "trustmrr_analytics.worker"]
