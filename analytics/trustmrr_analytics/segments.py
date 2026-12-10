"""Сегменты стартапов: k-средних на стандартизованных признаках (этап 1, раздел 10 research_stage1.py).

Признаки: ln выручки за 30 дней, рост (ограничен процентилями 1 и 99), доля MRR, возраст.
На снимке 23.11.2026 выбрано k = 2 (средний силуэт 0,404).
"""
from __future__ import annotations

from dataclasses import dataclass

import numpy as np
import pandas as pd
from scipy.cluster.vq import kmeans2
from scipy.spatial.distance import cdist

FEATURES = ["ln_rev", "g", "sub", "age"]
SEED = 42


@dataclass
class SegmentsResult:
    k: int
    silhouette: float
    members: pd.DataFrame     # startup_id, number, distance
    profiles: pd.DataFrame    # number, label, size, revenue, growth, mrr_share, age


def build_features(snap: pd.DataFrame, clip_low: float = 1, clip_high: float = 99) -> pd.DataFrame:
    c = snap[(snap.revenue_last_30d > 0) & ~snap.exclude].copy()
    has = lambda code: c.rule_flags.map(lambda f: code in f)  # noqa: E731
    c["ln_rev"] = np.log(c.revenue_last_30d.astype(float))
    g = c.growth_30d.astype(float).where(~has("R01"))
    c["g"] = g.clip(*np.nanpercentile(g, [clip_low, clip_high]))
    c["sub"] = (c.mrr.astype(float) / c.revenue_last_30d.astype(float)).clip(upper=1).fillna(0)
    c["age"] = c.age_years.astype(float).where(~(has("R09") | has("R10")) & (c.age_years >= 0))
    return c.dropna(subset=FEATURES)


def silhouette(Z: np.ndarray, labels: np.ndarray, sample: int = 2000) -> float:
    rng = np.random.default_rng(SEED)
    idx = rng.choice(len(Z), size=min(sample, len(Z)), replace=False)
    Zs, lab = Z[idx], labels[idx]
    D = cdist(Zs, Zs)
    vals = []
    for i in range(len(Zs)):
        same = lab == lab[i]
        a = D[i, same].sum() / max(same.sum() - 1, 1)
        b = min(D[i, lab == j].mean() for j in set(lab) if j != lab[i])
        vals.append((b - a) / max(a, b))
    return float(np.mean(vals))


def fit(features: pd.DataFrame, k: int) -> SegmentsResult:
    X = features[FEATURES].to_numpy(float)
    Z = (X - X.mean(axis=0)) / X.std(axis=0, ddof=1)
    centroids, labels = kmeans2(Z, k, seed=SEED, minit="++")
    dist = np.linalg.norm(Z - centroids[labels], axis=1)
    f = features.assign(cluster=labels)
    prof = f.groupby("cluster").agg(size=("startup_id", "size"), ln_rev=("ln_rev", "mean"), growth=("g", "mean"),
                                    mrr_share=("sub", "mean"), age=("age", "mean")).reset_index()
    # Номера сегментов — по возрастанию средней выручки, чтобы они не зависели от случайной инициализации
    prof = prof.sort_values("ln_rev").reset_index(drop=True)
    prof["number"] = np.arange(1, len(prof) + 1)
    names = {2: ["Молодые малые", "Устойчивые растущие"]}.get(k)
    prof["label"] = names if names else [f"Сегмент {i}" for i in prof.number]
    prof["revenue"] = np.exp(prof.ln_rev)
    num = dict(zip(prof.cluster, prof.number))
    members = pd.DataFrame({"startup_id": f.startup_id.to_numpy(), "number": [num[c] for c in labels], "distance": dist})
    return SegmentsResult(k=k, silhouette=silhouette(Z, labels), members=members,
                          profiles=prof[["number", "label", "size", "revenue", "growth", "mrr_share", "age"]])
