"""Настройки из переменных окружения."""
import os
from dataclasses import dataclass


@dataclass(frozen=True)
class Config:
    database_url: str = os.environ.get("DATABASE_URL", "postgresql://trustmrr:trustmrr@localhost:5432/trustmrr")
    kafka_brokers: str = os.environ.get("KAFKA_BROKERS", "localhost:29092")
    group_id: str = os.environ.get("KAFKA_GROUP_ID", "analytics-worker")
    metrics_port: int = int(os.environ.get("METRICS_PORT", "9100"))
    max_retries: int = int(os.environ.get("KAFKA_MAX_RETRIES", "3"))
    retry_base_delay: float = float(os.environ.get("KAFKA_RETRY_BASE_SEC", "1"))
    log_level: str = os.environ.get("LOG_LEVEL", "INFO")


TOPIC_SYNC_COMPLETED = "trustmrr.sync.completed"
TOPIC_MODEL_RECALCULATED = "analytics.model.recalculated"
TOPIC_ANOMALY_DETECTED = "analytics.anomaly.detected"
