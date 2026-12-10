"""Доступ к PostgreSQL. Схема принадлежит backend (миграции Doctrine); сервис читает снимки и
записывает версии моделей, коэффициенты, оценки, сегменты и аномалии."""
from __future__ import annotations

from dataclasses import dataclass
from typing import Any

import pandas as pd
import psycopg
from psycopg.rows import dict_row

SNAPSHOTS_SQL = """
SELECT s.id AS snapshot_id, s.startup_id, s.asking_price, s.revenue_last_30d, s.mrr, s.growth_30d, s.on_sale,
       m.age_years, st.is_mobile_app,
       coalesce(array_agg(r.code) FILTER (WHERE r.code IS NOT NULL), '{}') AS rule_flags,
       coalesce(bool_or(r.action = 'EXCLUDE_FROM_MODEL'), false) AS exclude
FROM startup_snapshots s
JOIN startups st ON st.id = s.startup_id
JOIN v_startup_metrics m ON m.snapshot_id = s.id
LEFT JOIN data_quality_flags f ON f.snapshot_id = s.id
LEFT JOIN integrity_rules r ON r.id = f.rule_id AND r.is_enabled
WHERE s.sync_run_id = %s
GROUP BY s.id, st.id, m.age_years
"""


@dataclass
class ModelSettings:
    id: int
    code: str
    min_revenue_usd: float
    anomaly_k_sigma: float
    min_r2: float
    growth_clip_low_pct: float
    growth_clip_high_pct: float
    cluster_count: int | None


class Repository:
    def __init__(self, conn: psycopg.Connection):
        self.conn = conn

    @classmethod
    def connect(cls, url: str) -> "Repository":
        return cls(psycopg.connect(url, row_factory=dict_row, autocommit=False))

    def snapshots(self, sync_run_id: int) -> pd.DataFrame:
        with self.conn.cursor() as cur:
            cur.execute(SNAPSHOTS_SQL, (sync_run_id,))
            rows = cur.fetchall()
        df = pd.DataFrame(rows)
        if df.empty:
            return df
        for c in ["asking_price", "revenue_last_30d", "mrr", "growth_30d", "age_years"]:
            df[c] = pd.to_numeric(df[c], errors="coerce").astype(float)
        df["rule_flags"] = df.rule_flags.map(set)
        return df

    def model(self, code: str) -> ModelSettings:
        with self.conn.cursor() as cur:
            cur.execute("SELECT id, code, min_revenue_usd, anomaly_k_sigma, min_r2, growth_clip_low_pct, "
                        "growth_clip_high_pct, cluster_count FROM analytic_models WHERE code = %s", (code,))
            r = cur.fetchone()
        return ModelSettings(**{k: (float(v) if k in ("min_revenue_usd", "anomaly_k_sigma", "min_r2") else v) for k, v in r.items()})

    def sync_run_status(self, sync_run_id: int) -> str | None:
        with self.conn.cursor() as cur:
            cur.execute("SELECT status FROM sync_runs WHERE id = %s", (sync_run_id,))
            r = cur.fetchone()
        return r["status"] if r else None

    def existing_run(self, model_id: int, sync_run_id: int) -> dict | None:
        """Идемпотентность: версия модели по этой синхронизации уже рассчитана (повторная доставка)."""
        with self.conn.cursor() as cur:
            cur.execute("SELECT id, status, n_obs, r2 FROM model_runs WHERE model_id = %s AND sync_run_id = %s "
                        "AND status NOT IN ('FAILED') ORDER BY id DESC LIMIT 1", (model_id, sync_run_id))
            return cur.fetchone()

    def create_run(self, model_id: int, sync_run_id: int) -> int:
        with self.conn.cursor() as cur:
            cur.execute("INSERT INTO model_runs (model_id, sync_run_id, status, started_at) VALUES (%s, %s, 'TRAINING', now()) RETURNING id",
                        (model_id, sync_run_id))
            return cur.fetchone()["id"]

    def finish_run(self, run_id: int, status: str, **metrics: Any) -> None:
        cols = ", ".join(f"{k} = %({k})s" for k in metrics)
        with self.conn.cursor() as cur:
            if status == "ACTIVE":
                cur.execute("UPDATE model_runs SET status = 'ARCHIVED' WHERE model_id = (SELECT model_id FROM model_runs WHERE id = %s) "
                            "AND status = 'ACTIVE'", (run_id,))
            cur.execute(f"UPDATE model_runs SET status = %(status)s, finished_at = now(), "
                        f"activated_at = CASE WHEN %(active)s THEN now() END{', ' + cols if cols else ''} WHERE id = %(id)s",
                        {"status": status, "active": status == "ACTIVE", "id": run_id, **metrics})

    def factor_ids(self) -> dict[str, int]:
        with self.conn.cursor() as cur:
            cur.execute("SELECT code, id FROM model_factors")
            return {r["code"]: r["id"] for r in cur.fetchall()}

    def save_coefficients(self, run_id: int, coef: pd.DataFrame) -> None:
        ids = self.factor_ids()
        with self.conn.cursor() as cur:
            cur.executemany(
                "INSERT INTO model_coefficients (model_run_id, factor_id, value, std_error, std_error_hc3, t_stat, vif) "
                "VALUES (%s, %s, %s, %s, %s, %s, %s)",
                [(run_id, ids[r.factor], r.value, r.std_error, r.std_error_hc3, r.t_stat, None if pd.isna(r.vif) else r.vif)
                 for r in coef.itertuples()])

    def save_estimates(self, run_id: int, est: pd.DataFrame) -> None:
        with self.conn.cursor() as cur, cur.copy("COPY model_estimates (model_run_id, startup_id, predicted_value, ci_low, ci_high, residual) FROM STDIN") as cp:
            for r in est.itertuples():
                cp.write_row((run_id, int(r.startup_id), round(r.predicted, 2), round(r.ci_low, 2), round(r.ci_high, 2), round(r.residual, 6)))

    def save_segments(self, run_id: int, profiles: pd.DataFrame, members: pd.DataFrame) -> None:
        with self.conn.cursor() as cur:
            seg_ids = {}
            for p in profiles.itertuples():
                cur.execute("INSERT INTO segments (model_run_id, number, label, size, centroid_revenue_usd, centroid_growth_pct, "
                            "centroid_mrr_share, centroid_age_years) VALUES (%s, %s, %s, %s, %s, %s, %s, %s) RETURNING id",
                            (run_id, int(p.number), p.label, int(p.size), round(p.revenue, 2), round(p.growth, 2), round(p.mrr_share, 4), round(p.age, 2)))
                seg_ids[p.number] = cur.fetchone()["id"]
            with cur.copy("COPY segment_members (segment_id, startup_id, distance) FROM STDIN") as cp:
                for m in members.itertuples():
                    cp.write_row((seg_ids[m.number], int(m.startup_id), round(m.distance, 4)))

    # --- аномалии ---------------------------------------------------------------------------------
    def anomaly_type_ids(self) -> dict[str, int]:
        with self.conn.cursor() as cur:
            cur.execute("SELECT code, id FROM anomaly_types")
            return {r["code"]: r["id"] for r in cur.fetchall()}

    def upsert_anomaly(self, startup_id: int, type_id: int, sync_run_id: int, model_run_id: int | None,
                       rule_id: int | None, score: float | None) -> int | None:
        """Создаёт аномалию или продлевает открытую. Возвращает id новой аномалии (None — продлена или
        не создана: отклонённая аналитиком аномалия не создаётся снова, пока не изменится цена)."""
        with self.conn.cursor() as cur:
            cur.execute("SELECT id FROM anomalies WHERE startup_id = %s AND anomaly_type_id = %s AND rule_id IS NOT DISTINCT FROM %s "
                        "AND status IN ('NEW', 'CONFIRMED')", (startup_id, type_id, rule_id))
            open_ = cur.fetchone()
            if open_:
                cur.execute("UPDATE anomalies SET last_detected_at = now(), sync_run_id = %s, model_run_id = coalesce(%s, model_run_id), "
                            "score = %s WHERE id = %s", (sync_run_id, model_run_id, score, open_["id"]))
                return None
            cur.execute("""SELECT 1 FROM anomalies a
                           JOIN startup_snapshots old ON old.startup_id = a.startup_id AND old.sync_run_id = a.sync_run_id
                           JOIN startup_snapshots cur ON cur.startup_id = a.startup_id AND cur.sync_run_id = %s
                           WHERE a.startup_id = %s AND a.anomaly_type_id = %s AND a.rule_id IS NOT DISTINCT FROM %s
                             AND a.status = 'REJECTED' AND old.asking_price IS NOT DISTINCT FROM cur.asking_price""",
                        (sync_run_id, startup_id, type_id, rule_id))
            if cur.fetchone():
                return None
            cur.execute("INSERT INTO anomalies (startup_id, anomaly_type_id, sync_run_id, model_run_id, rule_id, score, status, "
                        "first_detected_at, last_detected_at) VALUES (%s, %s, %s, %s, %s, %s, 'NEW', now(), now()) RETURNING id",
                        (startup_id, type_id, sync_run_id, model_run_id, rule_id, score))
            return cur.fetchone()["id"]

    def close_stale_anomalies(self, sync_run_id: int, type_ids: list[int], model_based: bool) -> int:
        """Открытые аномалии этих типов, не подтвердившиеся в текущей синхронизации, закрываются."""
        with self.conn.cursor() as cur:
            cur.execute(f"UPDATE anomalies SET status = 'CLOSED' WHERE status IN ('NEW', 'CONFIRMED') AND anomaly_type_id = ANY(%s) "
                        f"AND rule_id IS {'NULL' if model_based else 'NOT NULL'} AND sync_run_id <> %s", (type_ids, sync_run_id))
            return cur.rowcount

    def rule_anomaly_candidates(self, sync_run_id: int) -> list[dict]:
        with self.conn.cursor() as cur:
            cur.execute("""SELECT s.startup_id, r.id AS rule_id, r.anomaly_type_id
                           FROM data_quality_flags f JOIN startup_snapshots s ON s.id = f.snapshot_id
                           JOIN integrity_rules r ON r.id = f.rule_id
                           WHERE s.sync_run_id = %s AND r.is_enabled AND r.anomaly_type_id IS NOT NULL""", (sync_run_id,))
            return cur.fetchall()

    def new_anomaly_ids(self, sync_run_id: int) -> list[int]:
        """Аномалии, впервые обнаруженные в этой синхронизации и ещё не рассмотренные."""
        with self.conn.cursor() as cur:
            cur.execute("""SELECT a.id FROM anomalies a JOIN sync_runs s ON s.id = a.sync_run_id
                           WHERE a.sync_run_id = %s AND a.status = 'NEW' AND a.first_detected_at >= s.finished_at""", (sync_run_id,))
            return [r["id"] for r in cur.fetchall()]

    def anomaly_details(self, ids: list[int]) -> list[dict]:
        if not ids:
            return []
        with self.conn.cursor() as cur:
            cur.execute("""SELECT a.id, a.startup_id, st.slug, t.code AS anomaly_type, a.score, c.code AS category_code,
                                  s.asking_price, e.predicted_value AS fair_price
                           FROM anomalies a JOIN anomaly_types t ON t.id = a.anomaly_type_id
                           JOIN startups st ON st.id = a.startup_id LEFT JOIN categories c ON c.id = st.category_id
                           LEFT JOIN startup_snapshots s ON s.startup_id = a.startup_id AND s.sync_run_id = a.sync_run_id
                           LEFT JOIN model_estimates e ON e.model_run_id = a.model_run_id AND e.startup_id = a.startup_id
                           WHERE a.id = ANY(%s)""", (ids,))
            return cur.fetchall()

    def commit(self) -> None:
        self.conn.commit()

    def rollback(self) -> None:
        self.conn.rollback()
