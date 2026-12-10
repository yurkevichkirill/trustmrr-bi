"""Модульные тесты модели справедливой цены (fair_price.py) на синтетических данных."""
from dataclasses import replace
from types import SimpleNamespace

import numpy as np
import pandas as pd
import pytest
import statsmodels.api as sm
from scipy import stats

from synthetic import TRUE_COEF, make_snapshot
from trustmrr_analytics import fair_price as fp


def _set(snap: pd.DataFrame, sid: int, **values) -> None:
    for k, v in values.items():
        idx = snap.index[snap.startup_id == sid][0]
        snap.at[idx, k] = v


# --- build_sample --------------------------------------------------------------------------------
@pytest.fixture
def rules_snap() -> pd.DataFrame:
    """60 «чистых» листингов, у первых 16 — особые случаи для правил отбора."""
    s = make_snapshot(60, seed=7)
    _set(s, 1, on_sale=False)                          # не на продаже
    _set(s, 2, asking_price=0.0)                       # нет цены
    _set(s, 3, asking_price=np.nan)                    # цена не указана
    _set(s, 4, revenue_last_30d=0.0, mrr=0.0)          # нулевая выручка
    _set(s, 5, exclude=True, rule_flags={"R02"})       # правило EXCLUDE_FROM_MODEL
    _set(s, 6, revenue_last_30d=99.99, mrr=50.0)       # ниже порога выручки
    _set(s, 7, revenue_last_30d=100.0, mrr=40.0)       # ровно на пороге — входит
    _set(s, 8, rule_flags={"R01"})                     # короткая история: рост не используется
    _set(s, 9, rule_flags={"R09"})                     # дата основания 1 января
    _set(s, 10, rule_flags={"R10"})                    # дата основания в будущем
    _set(s, 11, age_years=-0.5)                        # отрицательный возраст без флага
    _set(s, 12, rule_flags={"R05"})                    # MRR < 1 % выручки — доля MRR = 0
    _set(s, 13, mrr=s.revenue_last_30d[12] * 1.7)      # MRR больше выручки — доля ограничена 1
    _set(s, 14, rule_flags={"R08"})                    # FLAG-правило не влияет на выборку
    _set(s, 15, growth_30d=5000.0)                     # экстремальный рост — клиппинг сверху
    _set(s, 16, growth_30d=-99.0)                      # экстремальное падение — клиппинг снизу
    _set(s, 17, mrr=np.nan)                            # нет MRR — доля MRR неизвестна
    return s


def test_build_sample_filters(rules_snap):
    d = fp.build_sample(rules_snap, fp.Params())
    ids = set(d.startup_id)
    for sid in (1, 2, 3, 4, 5, 6, 8, 9, 10, 11, 17):
        assert sid not in ids, sid
    for sid in (7, 12, 13, 14, 15, 16):
        assert sid in ids, sid
    assert len(d) == 60 - 11
    assert not d[["ln_price", *fp.FACTORS]].isna().any().any()


def test_build_sample_revenue_threshold_is_parameter(rules_snap):
    d = fp.build_sample(rules_snap, fp.Params(min_revenue_usd=0))
    assert 6 in set(d.startup_id)
    d = fp.build_sample(rules_snap, fp.Params(min_revenue_usd=1000))
    assert (d.revenue_last_30d >= 1000).all() and 7 not in set(d.startup_id)


def test_build_sample_factors(rules_snap):
    d = fp.build_sample(rules_snap, fp.Params()).set_index("startup_id")
    src = rules_snap.set_index("startup_id")
    assert d.loc[12, "mrr_share"] == 0.0                       # R05
    assert d.loc[13, "mrr_share"] == 1.0                       # MRR > выручки
    r = src.loc[20]
    assert d.loc[20, "mrr_share"] == pytest.approx(r.mrr / r.revenue_last_30d)
    assert d.loc[20, "ln_arr"] == pytest.approx(np.log(r.revenue_last_30d * 12))
    assert d.loc[20, "ln_price"] == pytest.approx(np.log(r.asking_price))
    assert d.loc[20, "age"] == pytest.approx(r.age_years)
    assert set(d.mobile.unique()) <= {0, 1} and d.mobile.dtype.kind == "i"


def test_build_sample_growth_clipping(rules_snap):
    d = fp.build_sample(rules_snap, fp.Params())
    raw = rules_snap.set_index("startup_id").loc[d.startup_id, "growth_30d"].to_numpy()
    lo, hi = np.percentile(raw, [1, 99])
    assert d.attrs["growth_clip"] == pytest.approx((lo, hi))
    g = d.set_index("startup_id").growth
    assert g[15] == pytest.approx(hi) and g[15] < 5000
    assert g[16] == pytest.approx(lo) and g[16] > -99
    assert g.between(lo, hi).all()
    # Значения внутри диапазона не меняются
    inner = (raw > lo) & (raw < hi)
    assert np.allclose(d.growth.to_numpy()[inner], raw[inner])


def test_build_sample_growth_clip_percentiles_from_params(rules_snap):
    d = fp.build_sample(rules_snap, fp.Params(growth_clip_low_pct=0, growth_clip_high_pct=100))
    assert d.set_index("startup_id").growth[15] == 5000.0


# --- fit -----------------------------------------------------------------------------------------
@pytest.fixture(scope="module")
def good():
    sample = fp.build_sample(make_snapshot(500, seed=11, noise=0.3), fp.Params())
    return sample, fp.fit(sample, fp.Params())


def test_fit_recovers_known_coefficients(good):
    _, res = good
    c = res.coef.set_index("factor")
    assert list(c.index) == ["intercept", *fp.FACTORS]
    for name, true in TRUE_COEF.items():
        assert abs(c.value[name] - true) < 4 * c.std_error[name], name
    assert res.s == pytest.approx(0.3, rel=0.1)
    assert res.r2 > 0.9


def test_fit_matches_ols(good):
    sample, res = good
    X = np.column_stack([np.ones(len(sample)), sample[fp.FACTORS].to_numpy(float)])
    beta, *_ = np.linalg.lstsq(X, sample.ln_price.to_numpy(float), rcond=None)
    assert np.allclose(res.coef.value.to_numpy(), beta)
    assert res.n == len(sample)
    assert res.f_crit == pytest.approx(stats.f.ppf(0.95, 5, len(sample) - 6))
    assert res.f_stat > res.f_crit


def test_fit_estimates(good):
    sample, res = good
    e = res.estimates
    assert len(e) == len(sample) and list(e.startup_id) == list(sample.startup_id)
    assert (e.ci_low < e.predicted).all() and (e.predicted < e.ci_high).all()
    assert np.allclose(np.log(e.predicted) + e.residual, sample.ln_price)
    assert np.allclose(e.score, e.residual / res.s)
    assert res.approx_error_pct == pytest.approx(np.mean(np.abs(e.residual / sample.ln_price)) * 100)
    assert res.growth_clip == sample.attrs["growth_clip"]


def test_fit_vif_and_hc3(good):
    _, res = good
    c = res.coef.set_index("factor")
    assert np.isnan(c.vif["intercept"])
    assert (c.vif.drop("intercept") < 2).all()      # факторы сгенерированы независимыми
    assert (c.std_error_hc3 > 0).all()


def test_fit_is_valid_when_quality_is_good(good):
    _, res = good
    assert res.is_valid(fp.Params())


def test_fit_too_few_observations():
    sample = fp.build_sample(make_snapshot(25, seed=3), fp.Params())
    with pytest.raises(ValueError, match="Недостаточно наблюдений"):
        fp.fit(sample, fp.Params())


# --- качество: R², F, Голдфелд–Квандт, Бройш–Паган -----------------------------------------------
def test_is_valid_false_for_low_r2():
    sample = fp.build_sample(make_snapshot(300, seed=5, noise=3.0), fp.Params())
    res = fp.fit(sample, fp.Params())
    assert res.r2 < 0.6 and res.f_stat > res.f_crit
    assert not res.is_valid(fp.Params())
    assert res.is_valid(fp.Params(min_r2=0.0))


def test_is_valid_thresholds(good):
    _, res = good
    p = fp.Params(min_r2=0.6)
    assert not replace(res, r2=0.5999).is_valid(p)
    assert replace(res, r2=0.6).is_valid(p)
    assert not replace(res, f_stat=res.f_crit).is_valid(p)


def test_goldfeld_quandt_homoscedastic(good):
    _, res = good
    assert 1 <= res.gq_f < res.gq_f_crit
    assert res.bp_p_value > 0.05 and not res.notes


def test_goldfeld_quandt_heteroscedastic():
    sample = fp.build_sample(make_snapshot(400, seed=9, hetero=True), fp.Params())
    res = fp.fit(sample, fp.Params())
    assert res.gq_f > res.gq_f_crit
    assert res.bp_p_value < 0.05
    assert any("Бройша–Пагана" in n for n in res.notes)


def test_goldfeld_quandt_by_methodology():
    """n = 30: исключаются 10 средних наблюдений, группы по 10, F = большая SSR / меньшая, df = 10 − 2."""
    rng = np.random.default_rng(0)
    x = rng.uniform(0, 10, 30)
    y = 1 + 2 * x + rng.normal(0, 1, 30) * (1 + x)
    X = sm.add_constant(x)
    f, f_crit = fp.goldfeld_quandt(y, X, x)
    order = np.argsort(x)
    xs, ys = X[order], y[order]
    s1 = sm.OLS(ys[:10], xs[:10]).fit().ssr
    s3 = sm.OLS(ys[20:], xs[20:]).fit().ssr
    assert f == pytest.approx(max(s1, s3) / min(s1, s3))
    assert f_crit == pytest.approx(stats.f.ppf(0.95, 8, 8))


def test_goldfeld_quandt_equal_groups_for_odd_n():
    """n = 31: d = 10 → (31 − 10) нечётно → d = 11, группы по 10."""
    rng = np.random.default_rng(1)
    x = rng.uniform(0, 10, 31)
    y = 1 + x + rng.normal(0, 1, 31)
    X = sm.add_constant(x)
    _, f_crit = fp.goldfeld_quandt(y, X, x)
    assert f_crit == pytest.approx(stats.f.ppf(0.95, 8, 8))


# --- аномалии ------------------------------------------------------------------------------------
def _result(residuals, s=1.0):
    e = pd.DataFrame({"startup_id": range(1, len(residuals) + 1), "residual": residuals})
    e["score"] = e.residual / s
    return SimpleNamespace(estimates=e, s=s)


def test_anomalies_sign_to_type():
    a = fp.anomalies(_result([3.0, -3.0, 0.5, 1.99, -2.01, 2.0]), fp.Params()).set_index("startup_id")
    assert a.type.to_dict() == {1: "OVERPRICED", 2: "UNDERPRICED", 5: "UNDERPRICED"}
    assert a.score[1] == 3.0 and a.score[2] == -3.0


def test_anomalies_threshold_uses_k_and_s():
    r = _result([1.5, -1.5, 0.9], s=0.5)
    assert set(fp.anomalies(r, fp.Params()).startup_id) == {1, 2}
    assert fp.anomalies(r, fp.Params(anomaly_k_sigma=3.5)).empty
    assert set(fp.anomalies(r, fp.Params(anomaly_k_sigma=1.5)).startup_id) == {1, 2, 3}


def test_anomalies_on_fitted_model():
    snap = make_snapshot(300, seed=21, noise=0.3)
    snap.loc[snap.startup_id == 10, "asking_price"] *= np.exp(2.0)    # завышенная цена
    snap.loc[snap.startup_id == 20, "asking_price"] *= np.exp(-2.0)   # заниженная цена
    res = fp.fit(fp.build_sample(snap, fp.Params()), fp.Params())
    a = fp.anomalies(res, fp.Params()).set_index("startup_id")
    assert a.type[10] == "OVERPRICED" and a.type[20] == "UNDERPRICED"
    assert (np.abs(a.residual) > 2 * res.s).all()
