"""Генератор синтетических снимков для модульных и интеграционных тестов.

Цена строится по известному уравнению вида окончательной модели лабы 3:
ln(цена) = b0 + b1·ln(ARR) + b2·рост + b3·возраст + b4·доля MRR + b5·мобильное + ε.
"""
from __future__ import annotations

import numpy as np
import pandas as pd

TRUE_COEF = {"intercept": 2.5, "ln_arr": 0.8, "growth": -0.003, "age": 0.1, "mrr_share": 0.25, "mobile": -0.2}


def make_snapshot(n: int, seed: int = 1, noise: float = 0.3, hetero: bool = False) -> pd.DataFrame:
    """Снимок в формате Repository.snapshots(): все листинги на продаже, без флагов правил.

    hetero=True — дисперсия ошибки растёт с ln(ARR) (для теста Голдфелда–Квандта).
    """
    rng = np.random.default_rng(seed)
    revenue = np.exp(rng.uniform(np.log(150), np.log(200_000), n))
    ln_arr = np.log(revenue * 12)
    growth = rng.normal(5, 30, n)
    age = rng.uniform(0.3, 10, n)
    mrr_share = rng.uniform(0, 1, n)
    mobile = rng.random(n) < 0.25
    sd = 0.05 + 0.15 * (ln_arr - ln_arr.min()) if hetero else noise
    eps = rng.normal(0, 1, n) * sd
    b = TRUE_COEF
    ln_price = (b["intercept"] + b["ln_arr"] * ln_arr + b["growth"] * growth + b["age"] * age
                + b["mrr_share"] * mrr_share + b["mobile"] * mobile + eps)
    return pd.DataFrame({
        "startup_id": np.arange(1, n + 1),
        "asking_price": np.exp(ln_price),
        "revenue_last_30d": revenue,
        "mrr": revenue * mrr_share,
        "growth_30d": growth,
        "age_years": age,
        "is_mobile_app": mobile,
        "on_sale": True,
        "rule_flags": [set() for _ in range(n)],
        "exclude": False,
    })
