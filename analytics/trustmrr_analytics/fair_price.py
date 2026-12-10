"""Модель справедливой цены листинга (этап 1: окончательная модель лабы 3, n = 693, R² = 0,700).

ln(цена) = b0 + b1·ln(ARR) + b2·рост + b3·возраст + b4·доля MRR + b5·мобильное приложение.

Чистые функции без доступа к БД: подготовка факторов из снимков, оценка МНК, проверки качества по
методичкам (R², F, t, A, тест Голдфелда–Квандта) и дополнительные (Бройша–Пагана, HC3, VIF),
оценка справедливой цены с 95 %-интервалом прогноза и поиск аномалий |e| > k·s.
"""
from __future__ import annotations

from dataclasses import dataclass, field

import numpy as np
import pandas as pd
import statsmodels.api as sm
from scipy import stats
from statsmodels.stats.diagnostic import het_breuschpagan
from statsmodels.stats.outliers_influence import variance_inflation_factor

FACTORS = ["ln_arr", "growth", "age", "mrr_share", "mobile"]
ALPHA = 0.05


@dataclass(frozen=True)
class Params:
    """Параметры модели (таблица analytic_models, настраивает администратор — UC-18)."""
    min_revenue_usd: float = 100.0
    anomaly_k_sigma: float = 2.0
    min_r2: float = 0.6
    growth_clip_low_pct: float = 1.0
    growth_clip_high_pct: float = 99.0


@dataclass
class FitResult:
    n: int
    coef: pd.DataFrame            # factor → value, std_error, std_error_hc3, t_stat, vif
    r2: float
    f_stat: float
    f_crit: float
    approx_error_pct: float
    gq_f: float
    gq_f_crit: float
    bp_p_value: float
    s: float
    estimates: pd.DataFrame       # startup_id → predicted, ci_low, ci_high, residual, score
    growth_clip: tuple[float, float]
    notes: list[str] = field(default_factory=list)

    def is_valid(self, p: Params) -> bool:
        """Контроль деградации: R² не ниже порога и уравнение значимо (F > F_кр)."""
        return self.r2 >= p.min_r2 and self.f_stat > self.f_crit


def build_sample(snap: pd.DataFrame, p: Params) -> pd.DataFrame:
    """Выборка модели цены из снимков синхронизации — те же правила, что в scripts/prepare_price_sample.py.

    Ожидаемые столбцы snap: startup_id, asking_price, revenue_last_30d, mrr, growth_30d, age_years,
    is_mobile_app, on_sale, flags (rule_flags — множество кодов правил), exclude (снимок исключён правилом
    EXCLUDE_FROM_MODEL).
    """
    d = snap[snap.on_sale & (snap.asking_price > 0) & (snap.revenue_last_30d > 0) & ~snap.exclude].copy()
    d = d[d.revenue_last_30d >= p.min_revenue_usd]
    has = lambda code: d.rule_flags.map(lambda f: code in f)  # noqa: E731
    d["ln_price"] = np.log(d.asking_price.astype(float))
    d["ln_arr"] = np.log(d.revenue_last_30d.astype(float) * 12)
    # R05: подписки есть, но MRR < 1 % выручки — бизнес фактически не подписочный, доля MRR = 0
    d["mrr_share"] = (d.mrr.astype(float) / d.revenue_last_30d.astype(float)).clip(upper=1).where(~has("R05"), 0.0)
    # R01: короткая история — рост посчитан от почти нулевой базы, не используется
    d["growth"] = d.growth_30d.astype(float).where(~has("R01"))
    # R09, R10: дата основания — заглушка 1 января или в будущем, возраст не используется
    d["age"] = d.age_years.astype(float).where(~(has("R09") | has("R10")) & (d.age_years >= 0))
    d["mobile"] = d.is_mobile_app.astype(int)
    d = d.dropna(subset=["ln_price", *FACTORS])
    # Рост ограничивается процентилями выборки (1 и 99) — влияние единичных экстремальных значений
    lo, hi = np.percentile(d.growth, [p.growth_clip_low_pct, p.growth_clip_high_pct])
    d["growth"] = d.growth.clip(lo, hi)
    d.attrs["growth_clip"] = (float(lo), float(hi))
    return d


def goldfeld_quandt(y: np.ndarray, X: np.ndarray, sort_by: np.ndarray) -> tuple[float, float]:
    """Тест Голдфелда–Квандта по методичке: сортировка по фактору, исключение ≈ n/3 средних
    наблюдений (группы равны), F = большая сумма квадратов остатков / меньшая."""
    n, k = X.shape  # X с константой
    order = np.argsort(sort_by, kind="stable")
    X, y = X[order], y[order]
    d = round(n / 3)
    if (n - d) % 2:
        d += 1
    n1 = (n - d) // 2
    s1 = sm.OLS(y[:n1], X[:n1]).fit().ssr
    s3 = sm.OLS(y[n - n1:], X[n - n1:]).fit().ssr
    df = n1 - k
    return max(s1, s3) / min(s1, s3), float(stats.f.ppf(1 - ALPHA, df, df))


def fit(sample: pd.DataFrame, p: Params) -> FitResult:
    if len(sample) < 3 * (len(FACTORS) + 1) + 10:
        raise ValueError(f"Недостаточно наблюдений для модели цены: {len(sample)}")
    y = sample.ln_price.to_numpy(float)
    X = sm.add_constant(sample[FACTORS].to_numpy(float))
    m = sm.OLS(y, X).fit()
    hc3 = m.get_robustcov_results(cov_type="HC3")
    n, k = len(y), len(FACTORS)
    f_crit = float(stats.f.ppf(1 - ALPHA, k, n - k - 1))
    gq_f, gq_crit = goldfeld_quandt(y, X, sample.ln_arr.to_numpy(float))
    bp_p = float(het_breuschpagan(m.resid, X)[1])
    vif = [np.nan] + [float(variance_inflation_factor(X, i)) for i in range(1, X.shape[1])]
    coef = pd.DataFrame({
        "factor": ["intercept", *FACTORS], "value": m.params, "std_error": m.bse,
        "std_error_hc3": hc3.bse, "t_stat": m.tvalues, "vif": vif,
    })
    s = float(np.sqrt(m.scale))
    # Интервал прогноза отдельного значения (ln) и переход к долларам: exp(ŷ) — медианная оценка цены
    pr = m.get_prediction(X).summary_frame(alpha=ALPHA)
    resid = y - m.fittedvalues
    est = pd.DataFrame({
        "startup_id": sample.startup_id.to_numpy(),
        "predicted": np.exp(pr["mean"].to_numpy()),
        "ci_low": np.exp(pr["obs_ci_lower"].to_numpy()),
        "ci_high": np.exp(pr["obs_ci_upper"].to_numpy()),
        "residual": resid,
        "score": resid / s,
    })
    notes = []
    if bp_p < ALPHA:
        notes.append("Тест Бройша–Пагана: гетероскедастичность, значимость оценивается по робастным ошибкам HC3")
    return FitResult(
        n=n, coef=coef, r2=float(m.rsquared), f_stat=float(m.fvalue), f_crit=f_crit,
        approx_error_pct=float(np.mean(np.abs(resid / y)) * 100), gq_f=float(gq_f), gq_f_crit=gq_crit,
        bp_p_value=bp_p, s=s, estimates=est, growth_clip=sample.attrs.get("growth_clip", (np.nan, np.nan)), notes=notes,
    )


def anomalies(result: FitResult, p: Params) -> pd.DataFrame:
    """Аномалии цены: |e| > k·s (k = 2 по умолчанию). e > 0 — цена выше справедливой."""
    e = result.estimates
    out = e[np.abs(e.residual) > p.anomaly_k_sigma * result.s].copy()
    out["type"] = np.where(out.residual > 0, "OVERPRICED", "UNDERPRICED")
    return out
