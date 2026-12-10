"""Интеграционный тест воркера: PostgreSQL 17 + Kafka 4.1 в Testcontainers.

Сценарий 8.1 (шаги 8–11): в БД — схема из app/db/schema.sql и синтетический снимок синхронизации
(70 листингов на продаже и 4 не на продаже, флаги R01, R02, R08); в trustmrr.sync.completed
публикуется конверт события, Worker пересчитывает модели и публикует события аналитики.
Проверяются версии моделей, оценки, сегменты, аномалии, события, идемпотентность повторной
доставки и отправка некорректных сообщений в DLT.

Запуск только этих тестов: .venv/bin/python -m pytest -q -m integration
"""
from __future__ import annotations

import json
import socket
import time
import uuid
from datetime import datetime, timedelta, timezone
from pathlib import Path

import numpy as np
import psycopg
import pytest
from confluent_kafka import Consumer, Producer, TopicPartition
from confluent_kafka.admin import AdminClient, NewTopic
from psycopg.rows import dict_row

from synthetic import make_snapshot
from trustmrr_analytics.config import TOPIC_ANOMALY_DETECTED, TOPIC_MODEL_RECALCULATED, TOPIC_SYNC_COMPLETED, Config
from trustmrr_analytics.worker import Worker

pytestmark = pytest.mark.integration

SCHEMA = Path(__file__).resolve().parents[2] / "db" / "schema.sql"
TOPIC_DLT = f"{TOPIC_SYNC_COMPLETED}.DLT"
KAFKA_IMAGE = "apache/kafka:4.1.1"
POSTGRES_IMAGE = "postgres:17-alpine"
FETCHED = datetime(2026, 11, 23, 10, 0, tzinfo=timezone.utc)
N_ON_SALE, N_OFF_SALE = 70, 4
OVERPRICED_ID, UNDERPRICED_ID = 10, 20      # цена искусственно сдвинута на ±2 в логарифмах
R01_ID, R02_ID, R08_ID = 3, 5, 72            # R08 — у листинга не на продаже (рост 1500 %)


def _docker_available() -> bool:
    try:
        import docker
        docker.from_env().ping()
        return True
    except Exception:  # noqa: BLE001
        return False


if not _docker_available():
    pytest.skip("Docker недоступен — интеграционные тесты пропущены", allow_module_level=True)

from testcontainers.core.container import DockerContainer  # noqa: E402
from testcontainers.core.wait_strategies import LogMessageWaitStrategy  # noqa: E402
from testcontainers.community.postgres import PostgresContainer  # noqa: E402


# --- контейнеры ----------------------------------------------------------------------------------
def _free_port() -> int:
    with socket.socket() as s:
        s.bind(("", 0))
        return s.getsockname()[1]


@pytest.fixture(scope="module")
def postgres_url():
    with PostgresContainer(POSTGRES_IMAGE, username="trustmrr", password="trustmrr", dbname="trustmrr", driver=None) as pg:
        url = pg.get_connection_url()
        with psycopg.connect(url, autocommit=True) as c:
            c.execute(SCHEMA.read_text())
        yield url


@pytest.fixture(scope="module")
def kafka_brokers():
    # Брокер apache/kafka в режиме KRaft; внешний порт совпадает с внутренним, чтобы адрес
    # из advertised.listeners был доступен с хоста
    port = _free_port()
    c = (DockerContainer(KAFKA_IMAGE)
         .with_bind_ports(port, port)
         .with_envs(KAFKA_NODE_ID="1", KAFKA_PROCESS_ROLES="broker,controller",
                    KAFKA_LISTENERS=f"PLAINTEXT://:{port},CONTROLLER://:9093",
                    KAFKA_ADVERTISED_LISTENERS=f"PLAINTEXT://localhost:{port}",
                    KAFKA_LISTENER_SECURITY_PROTOCOL_MAP="PLAINTEXT:PLAINTEXT,CONTROLLER:PLAINTEXT",
                    KAFKA_CONTROLLER_QUORUM_VOTERS="1@localhost:9093", KAFKA_CONTROLLER_LISTENER_NAMES="CONTROLLER",
                    KAFKA_INTER_BROKER_LISTENER_NAME="PLAINTEXT", KAFKA_OFFSETS_TOPIC_REPLICATION_FACTOR="1",
                    KAFKA_TRANSACTION_STATE_LOG_REPLICATION_FACTOR="1", KAFKA_TRANSACTION_STATE_LOG_MIN_ISR="1",
                    KAFKA_GROUP_INITIAL_REBALANCE_DELAY_MS="0", KAFKA_AUTO_CREATE_TOPICS_ENABLE="false")
         .waiting_for(LogMessageWaitStrategy("Kafka Server started").with_startup_timeout(120)))
    with c:
        brokers = f"localhost:{port}"
        admin = AdminClient({"bootstrap.servers": brokers})
        topics = [t for base in (TOPIC_SYNC_COMPLETED, TOPIC_MODEL_RECALCULATED, TOPIC_ANOMALY_DETECTED)
                  for t in (base, f"{base}.DLT")]
        for f in admin.create_topics([NewTopic(t, num_partitions=1, replication_factor=1) for t in topics]).values():
            f.result(30)
        yield brokers


@pytest.fixture(scope="module")
def cfg(postgres_url, kafka_brokers) -> Config:
    # Config читает переменные окружения при импорте — передаются явные адреса контейнеров
    return Config(database_url=postgres_url, kafka_brokers=kafka_brokers, group_id="analytics-worker-it",
                  max_retries=1, retry_base_delay=0.01)


# --- данные --------------------------------------------------------------------------------------
@pytest.fixture(scope="module")
def sync_run_id(postgres_url) -> int:
    snap = make_snapshot(N_ON_SALE, seed=2026, noise=0.3)
    snap.loc[snap.startup_id == OVERPRICED_ID, "asking_price"] *= np.exp(2.0)
    snap.loc[snap.startup_id == UNDERPRICED_ID, "asking_price"] *= np.exp(-2.0)
    with psycopg.connect(postgres_url, row_factory=dict_row) as c:
        cat = c.execute("INSERT INTO categories (code, name) VALUES ('saas', 'SaaS') RETURNING id").fetchone()["id"]
        sid = c.execute("INSERT INTO sync_runs (status, requested_at, started_at, finished_at, trigger, scope, records_received) "
                        "VALUES ('COMPLETED', %s, %s, %s, 'MANUAL', 'ON_SALE', %s) RETURNING id",
                        (FETCHED, FETCHED, FETCHED + timedelta(minutes=5), N_ON_SALE + N_OFF_SALE)).fetchone()["id"]
        rows = [dict(r._asdict()) for r in snap.itertuples(index=False)]
        rng = np.random.default_rng(7)
        for i in range(N_ON_SALE + 1, N_ON_SALE + N_OFF_SALE + 1):     # не на продаже, без цены
            rev = float(rng.uniform(500, 5000))
            rows.append({"startup_id": i, "asking_price": None, "revenue_last_30d": rev, "mrr": rev * 0.5,
                         "growth_30d": 1500.0 if i == R08_ID else float(rng.normal(5, 20)),
                         "age_years": float(rng.uniform(1, 6)), "is_mobile_app": False, "on_sale": False})
        flags = {R01_ID: "R01", R02_ID: "R02", R08_ID: "R08"}
        for r in rows:
            i = int(r["startup_id"])
            founded = FETCHED.date() - timedelta(days=round(r["age_years"] * 365.25))
            st = c.execute("INSERT INTO startups (name, slug, founded_date, is_mobile_app, category_id, created_at, updated_at) "
                           "VALUES (%s, %s, %s, %s, %s, now(), now()) RETURNING id",
                           (f"Startup {i}", f"startup-{i}", founded, bool(r["is_mobile_app"]), cat)).fetchone()["id"]
            assert st == i
            price = None if r["asking_price"] is None else round(float(r["asking_price"]), 2)
            snap_id = c.execute(
                "INSERT INTO startup_snapshots (startup_id, sync_run_id, fetched_at, revenue_last_30d, mrr, growth_30d, "
                "asking_price, on_sale) VALUES (%s, %s, %s, %s, %s, %s, %s, %s) RETURNING id",
                (i, sid, FETCHED, round(float(r["revenue_last_30d"]), 2), round(float(r["mrr"]), 2),
                 round(float(r["growth_30d"]), 4), price, bool(r["on_sale"]))).fetchone()["id"]
            if i in flags:
                c.execute("INSERT INTO data_quality_flags (snapshot_id, rule_id, detected_at) "
                          "SELECT %s, id, %s FROM integrity_rules WHERE code = %s", (snap_id, FETCHED, flags[i]))
        # Синхронизация, которая ещё выполняется — пересчёт по ней невозможен
        c.execute("INSERT INTO sync_runs (status, requested_at, trigger, scope) VALUES ('RUNNING', now(), 'MANUAL', 'ON_SALE')")
    return sid


# --- Kafka-помощники -----------------------------------------------------------------------------
def produce(brokers: str, value: bytes, key: str | None = None) -> None:
    p = Producer({"bootstrap.servers": brokers})
    p.produce(TOPIC_SYNC_COMPLETED, value=value, key=key)
    assert p.flush(10) == 0


def sync_completed(sync_id, correlation_id: str) -> bytes:
    return json.dumps({"eventId": str(uuid.uuid4()), "eventType": "SyncCompleted",
                       "occurredAt": datetime.now(timezone.utc).isoformat(), "correlationId": correlation_id,
                       "payload": {"syncRunId": sync_id}}).encode()


def end_offset(brokers: str, topic: str) -> int:
    c = Consumer({"bootstrap.servers": brokers, "group.id": f"it-probe-{uuid.uuid4()}"})
    try:
        return c.get_watermark_offsets(TopicPartition(topic, 0), timeout=10)[1]
    finally:
        c.close()


def read(brokers: str, topic: str, start: int = 0) -> list:
    """Сообщения раздела 0 топика с позиции start до текущего конца."""
    c = Consumer({"bootstrap.servers": brokers, "group.id": f"it-reader-{uuid.uuid4()}", "enable.auto.commit": False})
    try:
        hi = c.get_watermark_offsets(TopicPartition(topic, 0), timeout=10)[1]
        out = []
        if hi > start:
            c.assign([TopicPartition(topic, 0, start)])
            deadline = time.monotonic() + 30
            while len(out) < hi - start and time.monotonic() < deadline:
                m = c.poll(1.0)
                if m is not None and not m.error():
                    out.append(m)
        assert len(out) == hi - start, f"{topic}: прочитано {len(out)} из {hi - start}"
        return out
    finally:
        c.close()


def headers(msg) -> dict[str, str]:
    return {k: v.decode() if isinstance(v, bytes) else v for k, v in (msg.headers() or [])}


def committed(cfg: Config) -> int:
    c = Consumer({"bootstrap.servers": cfg.kafka_brokers, "group.id": cfg.group_id})
    try:
        return c.committed([TopicPartition(TOPIC_SYNC_COMPLETED, 0)], timeout=10)[0].offset
    finally:
        c.close()


def query(url: str, sql: str, *args) -> list[dict]:
    with psycopg.connect(url, row_factory=dict_row) as c:
        return c.execute(sql, args).fetchall()


# --- первый пересчёт -----------------------------------------------------------------------------
@pytest.fixture(scope="module")
def first_run(cfg, sync_run_id):
    corr = f"it-{uuid.uuid4()}"
    value = sync_completed(sync_run_id, corr)
    start = {t: end_offset(cfg.kafka_brokers, t) for t in (TOPIC_MODEL_RECALCULATED, TOPIC_ANOMALY_DETECTED)}
    produce(cfg.kafka_brokers, value, key=str(sync_run_id))
    processed = Worker(cfg).run(max_messages=1, idle_timeout=60)
    return {"processed": processed, "corr": corr, "value": value,
            "recalculated": read(cfg.kafka_brokers, TOPIC_MODEL_RECALCULATED, start[TOPIC_MODEL_RECALCULATED]),
            "detected": read(cfg.kafka_brokers, TOPIC_ANOMALY_DETECTED, start[TOPIC_ANOMALY_DETECTED])}


def runs(url: str, sync_id: int) -> dict[str, dict]:
    rows = query(url, "SELECT r.*, m.code FROM model_runs r JOIN analytic_models m ON m.id = r.model_id "
                      "WHERE r.sync_run_id = %s ORDER BY r.id", sync_id)
    return {r["code"]: r for r in rows}


def test_message_processed_and_committed(first_run, cfg):
    assert first_run["processed"] == 1
    assert committed(cfg) == end_offset(cfg.kafka_brokers, TOPIC_SYNC_COMPLETED)


def test_fair_price_run_active(first_run, postgres_url, sync_run_id):
    r = runs(postgres_url, sync_run_id)["FAIR_PRICE"]
    assert r["status"] == "ACTIVE" and r["activated_at"] is not None and r["finished_at"] is not None
    assert r["n_obs"] == N_ON_SALE - 2                     # R01 (нет роста) и R02 (EXCLUDE_FROM_MODEL)
    assert float(r["r2"]) > 0.6 and float(r["f_stat"]) > float(r["f_crit"])
    assert r["gq_f"] is not None and r["bp_p_value"] is not None and float(r["residual_std"]) > 0
    coef = query(postgres_url, "SELECT f.code FROM model_coefficients c JOIN model_factors f ON f.id = c.factor_id "
                               "WHERE c.model_run_id = %s", r["id"])
    assert {c["code"] for c in coef} == {"intercept", "ln_arr", "growth", "age", "mrr_share", "mobile"}


def test_model_estimates(first_run, postgres_url, sync_run_id):
    r = runs(postgres_url, sync_run_id)["FAIR_PRICE"]
    est = query(postgres_url, "SELECT * FROM model_estimates WHERE model_run_id = %s", r["id"])
    ids = {e["startup_id"] for e in est}
    assert len(est) == r["n_obs"]
    assert not {R01_ID, R02_ID} & ids and ids <= set(range(1, N_ON_SALE + 1))
    assert all(e["ci_low"] <= e["predicted_value"] <= e["ci_high"] for e in est)


def test_segments_run(first_run, postgres_url, sync_run_id):
    r = runs(postgres_url, sync_run_id)["SEGMENTS"]
    assert r["status"] == "ACTIVE" and r["silhouette"] is not None
    assert r["n_obs"] == N_ON_SALE + N_OFF_SALE - 2
    seg = query(postgres_url, "SELECT * FROM segments WHERE model_run_id = %s ORDER BY number", r["id"])
    assert [s["number"] for s in seg] == [1, 2]
    assert [s["label"] for s in seg] == ["Молодые малые", "Устойчивые растущие"]
    assert seg[0]["centroid_revenue_usd"] < seg[1]["centroid_revenue_usd"]
    assert sum(s["size"] for s in seg) == r["n_obs"]
    members = query(postgres_url, "SELECT count(*) AS n FROM segment_members m JOIN segments s ON s.id = m.segment_id "
                                  "WHERE s.model_run_id = %s", r["id"])
    assert members[0]["n"] == r["n_obs"]


def _anomalies(url: str) -> list[dict]:
    return query(url, "SELECT a.*, t.code AS type, r.code AS rule FROM anomalies a JOIN anomaly_types t ON t.id = a.anomaly_type_id "
                      "LEFT JOIN integrity_rules r ON r.id = a.rule_id ORDER BY a.id")


def test_anomalies_in_db(first_run, postgres_url, sync_run_id):
    rows = _anomalies(postgres_url)
    fair = runs(postgres_url, sync_run_id)["FAIR_PRICE"]
    price = {(a["startup_id"], a["type"]) for a in rows if a["rule_id"] is None}
    assert price == {(OVERPRICED_ID, "OVERPRICED"), (UNDERPRICED_ID, "UNDERPRICED")}
    for a in rows:
        assert a["status"] == "NEW" and a["sync_run_id"] == sync_run_id
        if a["rule_id"] is None:
            assert a["model_run_id"] == fair["id"] and abs(float(a["score"])) > 2
    rule = {(a["startup_id"], a["type"], a["rule"]) for a in rows if a["rule_id"] is not None}
    assert rule == {(R02_ID, "DATA_INCONSISTENCY", "R02"), (R08_ID, "EXTREME_GROWTH", "R08")}


def test_events_published(first_run, postgres_url, sync_run_id):
    corr = first_run["corr"]
    r = runs(postgres_url, sync_run_id)
    rec = [(m.key().decode(), json.loads(m.value()), headers(m)) for m in first_run["recalculated"]]
    assert len(rec) == 2
    by_code = {e["payload"]["modelCode"]: (k, e, h) for k, e, h in rec}
    for code in ("FAIR_PRICE", "SEGMENTS"):
        k, e, h = by_code[code]
        assert e["eventType"] == "ModelRecalculated" and e["correlationId"] == corr and h["correlationId"] == corr
        assert e["eventId"] and e["occurredAt"]
        p = e["payload"]
        assert k == str(p["modelRunId"]) and p["modelRunId"] == r[code]["id"]
        assert p["status"] == "ACTIVE" and p["syncRunId"] == sync_run_id and p["nObs"] == r[code]["n_obs"]
    assert by_code["FAIR_PRICE"][1]["payload"]["r2"] == pytest.approx(float(r["FAIR_PRICE"]["r2"]))

    det = [(m.key().decode(), json.loads(m.value())) for m in first_run["detected"]]
    db = {a["id"]: a for a in _anomalies(postgres_url)}
    assert {e["payload"]["anomalyId"] for _, e in det} == set(db)
    for k, e in det:
        p = e["payload"]
        a = db[p["anomalyId"]]
        assert e["eventType"] == "AnomalyDetected" and e["correlationId"] == corr
        assert k == str(p["startupId"]) == str(a["startup_id"]) and p["anomalyType"] == a["type"]
        assert p["slug"] == f"startup-{a['startup_id']}" and p["categoryCode"] == "saas"
        if a["rule_id"] is None:
            assert p["fairPrice"] > 0 and p["askingPrice"] > 0
            assert (p["askingPrice"] > p["fairPrice"]) == (p["anomalyType"] == "OVERPRICED")


# --- повторная доставка --------------------------------------------------------------------------
def test_redelivery_is_idempotent(first_run, cfg, postgres_url, sync_run_id):
    before_runs = runs(postgres_url, sync_run_id)
    before_anomalies = _anomalies(postgres_url)
    start = {t: end_offset(cfg.kafka_brokers, t) for t in (TOPIC_MODEL_RECALCULATED, TOPIC_ANOMALY_DETECTED)}
    produce(cfg.kafka_brokers, first_run["value"], key=str(sync_run_id))   # то же сообщение ещё раз
    assert Worker(cfg).run(max_messages=1, idle_timeout=60) == 1

    after_runs = runs(postgres_url, sync_run_id)
    assert {c: r["id"] for c, r in after_runs.items()} == {c: r["id"] for c, r in before_runs.items()}
    assert query(postgres_url, "SELECT count(*) AS n FROM model_runs")[0]["n"] == 2
    assert after_runs["FAIR_PRICE"]["status"] == "ACTIVE"
    after_anomalies = _anomalies(postgres_url)
    assert [a["id"] for a in after_anomalies] == [a["id"] for a in before_anomalies]
    assert all(a["status"] == "NEW" for a in after_anomalies)
    # Повторно публикуются сводка по тем же версиям моделей и события по тем же аномалиям (доставка «хотя бы
    # один раз»: если первая публикация сорвалась после коммита, события не теряются; новых записей в БД нет,
    # а обработчик уведомлений идемпотентен)
    rec = [json.loads(m.value())["payload"] for m in read(cfg.kafka_brokers, TOPIC_MODEL_RECALCULATED, start[TOPIC_MODEL_RECALCULATED])]
    assert sorted(p["modelRunId"] for p in rec) == sorted(r["id"] for r in before_runs.values())
    again = [json.loads(m.value())["payload"]["anomalyId"] for m in read(cfg.kafka_brokers, TOPIC_ANOMALY_DETECTED, start[TOPIC_ANOMALY_DETECTED])]
    assert sorted(again) == sorted(a["id"] for a in before_anomalies)


# --- DLT -----------------------------------------------------------------------------------------
def test_invalid_messages_go_to_dlt(first_run, cfg, postgres_url, sync_run_id):
    running_id = query(postgres_url, "SELECT id FROM sync_runs WHERE status = 'RUNNING'")[0]["id"]
    bad = [
        (b"{not a json", "InvalidMessage", "0", "JSON"),
        (sync_completed("abc", "it-bad-id"), "InvalidMessage", "0", "syncRunId"),
        (sync_completed(running_id, "it-running"), "ValueError", "1", "RUNNING"),
    ]
    dlt_start = end_offset(cfg.kafka_brokers, TOPIC_DLT)
    src_start = end_offset(cfg.kafka_brokers, TOPIC_SYNC_COMPLETED)
    for value, *_ in bad:
        produce(cfg.kafka_brokers, value, key="bad")
    assert Worker(cfg).run(max_messages=len(bad), idle_timeout=60) == len(bad)

    dlt = read(cfg.kafka_brokers, TOPIC_DLT, dlt_start)
    assert len(dlt) == len(bad)
    for m, (value, exc, attempts, reason) in zip(dlt, bad):
        h = headers(m)
        assert m.value() == value and m.key() == b"bad"
        assert reason in h["dlt.error"] and h["dlt.exception"] == exc and h["dlt.attempts"] == attempts
        assert h["dlt.original.topic"] == TOPIC_SYNC_COMPLETED
    assert [int(headers(m)["dlt.original.offset"]) for m in dlt] == list(range(src_start, src_start + len(bad)))
    # Смещения зафиксированы — сообщения не будут перечитаны; по незавершённой синхронизации модели нет
    assert committed(cfg) == src_start + len(bad)
    assert query(postgres_url, "SELECT count(*) AS n FROM model_runs WHERE sync_run_id = %s", running_id)[0]["n"] == 0
