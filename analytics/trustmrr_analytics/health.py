"""Проверка готовности для Docker healthcheck: PostgreSQL и Kafka доступны."""
import sys

import psycopg
from confluent_kafka.admin import AdminClient

from .config import Config


def main() -> int:
    cfg = Config()
    try:
        with psycopg.connect(cfg.database_url, connect_timeout=3) as c:
            c.execute("SELECT 1")
        AdminClient({"bootstrap.servers": cfg.kafka_brokers}).list_topics(timeout=3)
    except Exception as e:  # noqa: BLE001
        print(f"down: {e}")
        return 1
    print("up")
    return 0


if __name__ == "__main__":
    sys.exit(main())
