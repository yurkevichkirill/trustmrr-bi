"""Kafka-консьюмер аналитического сервиса: trustmrr.sync.completed → пересчёт моделей →
analytics.model.recalculated и analytics.anomaly.detected.

Смещение фиксируется после обработки. Ошибка: до 3 повторов с задержкой 1, 2, 4 с, затем
сообщение уходит в trustmrr.sync.completed.DLT с заголовками причины (как в backend).
"""
from __future__ import annotations

import json
import logging
import signal
import time
import uuid
from datetime import datetime, timezone

from confluent_kafka import Consumer, KafkaError, Message, Producer
from prometheus_client import Counter, Histogram, start_http_server
from pythonjsonlogger.json import JsonFormatter

from . import pipeline
from .config import TOPIC_ANOMALY_DETECTED, TOPIC_MODEL_RECALCULATED, TOPIC_SYNC_COMPLETED, Config
from .repository import Repository

log = logging.getLogger("analytics.worker")
MESSAGES = Counter("trustmrr_analytics_kafka_messages_total", "Сообщения Kafka", ["topic", "outcome"])
DURATION = Histogram("trustmrr_analytics_recalc_seconds", "Длительность пересчёта моделей", buckets=[1, 5, 15, 30, 60, 120, 300])


class InvalidMessage(Exception):
    """Сообщение не соответствует контракту — сразу в DLT."""


def envelope(event_type: str, payload: dict, correlation_id: str) -> bytes:
    return json.dumps({"eventId": str(uuid.uuid4()), "eventType": event_type,
                       "occurredAt": datetime.now(timezone.utc).isoformat(timespec="milliseconds"),
                       "correlationId": correlation_id, "payload": payload}, ensure_ascii=False, default=float).encode()


def parse(msg: Message) -> dict:
    try:
        d = json.loads(msg.value())
    except (TypeError, ValueError) as e:
        raise InvalidMessage(f"Сообщение не является JSON: {e}") from e
    if not isinstance(d, dict) or not isinstance(d.get("payload"), dict) or "syncRunId" not in d["payload"]:
        raise InvalidMessage("Нет payload.syncRunId")
    # Нечисловой syncRunId раньше давал ValueError вне обработчика: воркер падал и после перезапуска
    # снова читал то же сообщение (зацикливание на «ядовитом» сообщении) — теперь это сразу DLT
    sid = d["payload"]["syncRunId"]
    if isinstance(sid, bool) or not (isinstance(sid, int) or (isinstance(sid, str) and sid.isdigit())):
        raise InvalidMessage(f"payload.syncRunId не является целым числом: {sid!r}")
    return d


class Worker:
    def __init__(self, cfg: Config, repo_factory=None):
        self.cfg = cfg
        self.repo_factory = repo_factory or (lambda: Repository.connect(cfg.database_url))
        self.producer = Producer({"bootstrap.servers": cfg.kafka_brokers, "acks": "all", "enable.idempotence": True,
                                  "client.id": "trustmrr-analytics"})
        self.consumer = Consumer({"bootstrap.servers": cfg.kafka_brokers, "group.id": cfg.group_id,
                                  "enable.auto.commit": False, "auto.offset.reset": "earliest",
                                  "max.poll.interval.ms": 900_000})
        self.running = True

    def publish(self, topic: str, key: str, value: bytes, headers: dict[str, str]) -> None:
        errors = []
        self.producer.produce(topic, value=value, key=key, headers=list(headers.items()),
                              on_delivery=lambda err, _m: errors.append(err) if err else None)
        if self.producer.flush(10) > 0 or errors:
            raise RuntimeError(f"Kafka не подтвердила доставку в {topic}: {errors}")
        MESSAGES.labels(topic, "published").inc()

    def handle(self, msg: Message) -> None:
        headers = {k: (v.decode() if isinstance(v, bytes) else v) for k, v in (msg.headers() or [])}
        try:
            event = parse(msg)
        except InvalidMessage as e:
            return self.dead_letter(msg, headers, e, 0)
        corr = event.get("correlationId") or event.get("eventId", "")
        sync_run_id = int(event["payload"]["syncRunId"])
        extra = {"correlation_id": corr, "sync_run_id": sync_run_id, "offset": msg.offset()}
        for attempt in range(1, self.cfg.max_retries + 2):
            repo = None
            try:
                repo = self.repo_factory()
                with DURATION.time():
                    res = pipeline.run(repo, sync_run_id)
                for r in res.model_runs:
                    self.publish(TOPIC_MODEL_RECALCULATED, str(r["modelRunId"]),
                                 envelope("ModelRecalculated", {**r, "syncRunId": sync_run_id}, corr), {"correlationId": corr})
                for a in res.new_anomalies:
                    payload = {"anomalyId": a["id"], "startupId": a["startup_id"], "slug": a["slug"], "anomalyType": a["anomaly_type"],
                               "score": a["score"], "askingPrice": a["asking_price"], "fairPrice": a["fair_price"],
                               "categoryCode": a["category_code"]}
                    self.publish(TOPIC_ANOMALY_DETECTED, str(a["startup_id"]), envelope("AnomalyDetected", payload, corr), {"correlationId": corr})
                MESSAGES.labels(msg.topic(), "processed").inc()
                log.info("Пересчёт выполнен", extra=extra | {"attempt": attempt, "model_runs": res.model_runs, "new_anomalies": len(res.new_anomalies)})
                return None
            except ValueError as e:  # неисправимо: синхронизация не завершена или не существует
                return self.dead_letter(msg, headers, e, attempt)
            except Exception as e:
                if repo:
                    repo.rollback()
                if attempt > self.cfg.max_retries:
                    return self.dead_letter(msg, headers, e, attempt)
                delay = self.cfg.retry_base_delay * 2 ** (attempt - 1)
                MESSAGES.labels(msg.topic(), "retried").inc()
                log.warning("Ошибка пересчёта, повтор", extra=extra | {"attempt": attempt, "delay_s": delay, "error": str(e)})
                time.sleep(delay)
            finally:
                if repo:
                    repo.conn.close()
        return None

    def dead_letter(self, msg: Message, headers: dict, err: Exception, attempts: int) -> None:
        dlt = f"{msg.topic()}.DLT"
        self.publish(dlt, msg.key().decode() if msg.key() else None, msg.value(), headers | {
            "dlt.error": str(err)[:500], "dlt.exception": type(err).__name__, "dlt.original.topic": msg.topic(),
            "dlt.original.offset": str(msg.offset()), "dlt.attempts": str(attempts)})
        MESSAGES.labels(msg.topic(), "dead_lettered").inc()
        log.error("Сообщение отправлено в DLT", extra={"topic": msg.topic(), "offset": msg.offset(), "error": str(err)})

    def run(self, max_messages: int = 0, idle_timeout: float = 0) -> int:
        self.consumer.subscribe([TOPIC_SYNC_COMPLETED])
        processed, idle_since = 0, time.monotonic()
        while self.running:
            msg = self.consumer.poll(1.0)
            if msg is None:
                if idle_timeout and time.monotonic() - idle_since > idle_timeout:
                    break
                continue
            if msg.error():
                if msg.error().code() != KafkaError._PARTITION_EOF:
                    log.error("Ошибка чтения Kafka", extra={"error": str(msg.error())})
                continue
            self.handle(msg)
            self.consumer.commit(message=msg, asynchronous=False)
            processed += 1
            idle_since = time.monotonic()
            if max_messages and processed >= max_messages:
                break
        self.consumer.close()
        return processed


def setup_logging(level: str) -> None:
    h = logging.StreamHandler()
    h.setFormatter(JsonFormatter("%(asctime)s %(levelname)s %(name)s %(message)s", rename_fields={"levelname": "level"}, json_ensure_ascii=False))
    logging.basicConfig(level=level, handlers=[h], force=True)


def main() -> None:
    cfg = Config()
    setup_logging(cfg.log_level)
    start_http_server(cfg.metrics_port)
    w = Worker(cfg)
    signal.signal(signal.SIGTERM, lambda *_: setattr(w, "running", False))
    log.info("Аналитический сервис запущен", extra={"topic": TOPIC_SYNC_COMPLETED, "group": cfg.group_id})
    w.run()


if __name__ == "__main__":
    main()
