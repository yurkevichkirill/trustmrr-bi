"""Пересчёт моделей по завершённой синхронизации (шаги 8–11 сценария 8.1)."""
from __future__ import annotations

import logging
from dataclasses import dataclass, field

import numpy as np

from . import fair_price as fp
from . import segments as sg
from .repository import Repository

log = logging.getLogger("analytics.pipeline")
PRICE_TYPES = ["OVERPRICED", "UNDERPRICED"]


@dataclass
class PipelineResult:
    model_runs: list[dict] = field(default_factory=list)   # {modelRunId, modelCode, status, nObs, r2}
    new_anomalies: list[dict] = field(default_factory=list)


def run(repo: Repository, sync_run_id: int) -> PipelineResult:
    status = repo.sync_run_status(sync_run_id)
    if status not in ("COMPLETED", "PARTIAL"):
        raise ValueError(f"Синхронизация {sync_run_id} в статусе {status}: пересчёт не выполняется")
    snap = repo.snapshots(sync_run_id)
    result = PipelineResult()
    if snap.empty:
        log.warning("Нет снимков синхронизации", extra={"sync_run_id": sync_run_id})
        return result
    new_ids: list[int] = []
    # Повторная доставка после сбоя публикации: события об аномалиях этой синхронизации публикуются снова
    # (обработчик уведомлений идемпотентен — UNIQUE(user_id, anomaly_id))
    redelivery = repo.existing_run(repo.model("FAIR_PRICE").id, sync_run_id) is not None
    result.model_runs.append(_fair_price(repo, snap, sync_run_id, new_ids))
    result.model_runs.append(_segments(repo, snap, sync_run_id))
    new_ids += _rule_anomalies(repo, sync_run_id)
    repo.commit()
    if redelivery:
        new_ids = repo.new_anomaly_ids(sync_run_id)
    result.new_anomalies = repo.anomaly_details(new_ids)
    return result


def _fair_price(repo: Repository, snap, sync_run_id: int, new_ids: list[int]) -> dict:
    s = repo.model("FAIR_PRICE")
    done = repo.existing_run(s.id, sync_run_id)
    if done:
        log.info("Версия модели уже рассчитана (повторная доставка)", extra={"model_run_id": done["id"]})
        return {"modelRunId": done["id"], "modelCode": "FAIR_PRICE", "status": done["status"], "nObs": done["n_obs"],
                "r2": float(done["r2"]) if done["r2"] is not None else None}
    p = fp.Params(s.min_revenue_usd, s.anomaly_k_sigma, s.min_r2, s.growth_clip_low_pct, s.growth_clip_high_pct)
    run_id = repo.create_run(s.id, sync_run_id)
    try:
        sample = fp.build_sample(snap, p)
        res = fp.fit(sample, p)
    except Exception as e:  # недостаточно наблюдений, вырожденная матрица
        repo.finish_run(run_id, "FAILED", error_message=str(e)[:2000])
        log.error("Модель цены не рассчитана", extra={"model_run_id": run_id, "error": str(e)})
        return {"modelRunId": run_id, "modelCode": "FAIR_PRICE", "status": "FAILED", "nObs": 0, "r2": None}

    valid = res.is_valid(p)
    repo.save_coefficients(run_id, res.coef)
    repo.save_estimates(run_id, res.estimates)
    status = "ACTIVE" if valid else "DEGRADED"
    repo.finish_run(run_id, status, n_obs=res.n, r2=round(res.r2, 4), f_stat=round(res.f_stat, 3), f_crit=round(res.f_crit, 4),
                    approx_error_pct=round(res.approx_error_pct, 2), gq_f=round(res.gq_f, 4), gq_f_crit=round(res.gq_f_crit, 4),
                    bp_p_value=round(res.bp_p_value, 6), residual_std=round(res.s, 6))
    log.info("Модель цены рассчитана", extra={"model_run_id": run_id, "status": status, "n": res.n, "r2": round(res.r2, 4),
                                               "gq_f": round(res.gq_f, 3), "bp_p": round(res.bp_p_value, 4)})
    if valid:
        # Аномалии ищутся только по активной (прошедшей проверку качества) версии
        types = repo.anomaly_type_ids()
        for a in fp.anomalies(res, p).itertuples():
            aid = repo.upsert_anomaly(int(a.startup_id), types[a.type], sync_run_id, run_id, None, float(a.score))
            if aid:
                new_ids.append(aid)
        closed = repo.close_stale_anomalies(sync_run_id, [types[t] for t in PRICE_TYPES], model_based=True)
        log.info("Аномалии цены обновлены", extra={"new": len(new_ids), "closed": closed})
    return {"modelRunId": run_id, "modelCode": "FAIR_PRICE", "status": status, "nObs": res.n, "r2": round(res.r2, 4)}


def _segments(repo: Repository, snap, sync_run_id: int) -> dict:
    s = repo.model("SEGMENTS")
    done = repo.existing_run(s.id, sync_run_id)
    if done:
        return {"modelRunId": done["id"], "modelCode": "SEGMENTS", "status": done["status"], "nObs": done["n_obs"], "r2": None}
    run_id = repo.create_run(s.id, sync_run_id)
    try:
        feats = sg.build_features(snap, s.growth_clip_low_pct, s.growth_clip_high_pct)
        res = sg.fit(feats, int(s.cluster_count or 2))
    except Exception as e:
        repo.finish_run(run_id, "FAILED", error_message=str(e)[:2000])
        return {"modelRunId": run_id, "modelCode": "SEGMENTS", "status": "FAILED", "nObs": 0, "r2": None}
    repo.save_segments(run_id, res.profiles, res.members)
    repo.finish_run(run_id, "ACTIVE", n_obs=len(res.members), silhouette=round(res.silhouette, 4))
    log.info("Сегменты рассчитаны", extra={"model_run_id": run_id, "k": res.k, "silhouette": round(res.silhouette, 3),
                                            "sizes": res.profiles["size"].tolist()})
    return {"modelRunId": run_id, "modelCode": "SEGMENTS", "status": "ACTIVE", "nObs": len(res.members), "r2": None}


def _rule_anomalies(repo: Repository, sync_run_id: int) -> list[int]:
    """Аномалии по правилам целостности, у которых задан тип аномалии (R02, R08, R10, R11, R14, R15)."""
    new_ids = []
    type_ids = set()
    for c in repo.rule_anomaly_candidates(sync_run_id):
        type_ids.add(c["anomaly_type_id"])
        aid = repo.upsert_anomaly(c["startup_id"], c["anomaly_type_id"], sync_run_id, None, c["rule_id"], None)
        if aid:
            new_ids.append(aid)
    types = repo.anomaly_type_ids()
    repo.close_stale_anomalies(sync_run_id, list({types["DATA_INCONSISTENCY"], types["EXTREME_GROWTH"]} | type_ids), model_based=False)
    return new_ids


__all__ = ["run", "PipelineResult", "np"]
