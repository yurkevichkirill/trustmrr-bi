"""Модульные тесты сегментации k-средних (segments.py) на синтетических данных."""
import numpy as np
import pandas as pd
import pytest

from synthetic import make_snapshot
from trustmrr_analytics import segments as sg


def two_groups(n_small: int = 30, n_large: int = 20, seed: int = 4) -> pd.DataFrame:
    """Две хорошо разделённые группы: молодые малые (id 1..n_small) и зрелые крупные."""
    rng = np.random.default_rng(seed)

    def group(n, rev, growth, sub, age, start):
        revenue = np.exp(rng.normal(np.log(rev), 0.3, n))
        return pd.DataFrame({
            "startup_id": np.arange(start, start + n), "revenue_last_30d": revenue,
            "mrr": revenue * np.clip(rng.normal(sub, 0.05, n), 0, 1), "growth_30d": rng.normal(growth, 3, n),
            "age_years": np.clip(rng.normal(age, 0.4, n), 0.1, None), "asking_price": revenue * 30,
            "is_mobile_app": False, "on_sale": True, "rule_flags": [set() for _ in range(n)], "exclude": False,
        })

    return pd.concat([group(n_small, 300, 30, 0.9, 1, 1), group(n_large, 50_000, 2, 0.2, 8, n_small + 1)],
                     ignore_index=True)


# --- build_features ------------------------------------------------------------------------------
def test_build_features_rules():
    s = make_snapshot(40, seed=2)
    s.loc[0, "revenue_last_30d"] = 0.0                       # id 1: нет выручки
    s.loc[1, ["exclude", "rule_flags"]] = [True, {"R15"}]   # id 2: EXCLUDE_FROM_MODEL
    s.at[2, "rule_flags"] = {"R01"}                          # id 3: рост не используется
    s.at[3, "rule_flags"] = {"R09"}                          # id 4: возраст не используется
    s.at[4, "rule_flags"] = {"R10"}                          # id 5
    s.loc[5, "mrr"] = np.nan                                 # id 6: нет MRR — доля 0
    s.loc[6, "on_sale"] = False                              # id 7: сегменты строятся не только по продаже
    s.loc[7, "mrr"] = s.revenue_last_30d[7] * 2              # id 8: доля MRR ограничена 1
    f = sg.build_features(s).set_index("startup_id")
    assert not {1, 2, 3, 4, 5} & set(f.index)
    assert {6, 7, 8} <= set(f.index) and len(f) == 35
    assert f.loc[6, "sub"] == 0.0 and f.loc[8, "sub"] == 1.0
    assert f.loc[10, "ln_rev"] == pytest.approx(np.log(s.revenue_last_30d[9]))
    assert not f[sg.FEATURES].isna().any().any()


def test_build_features_growth_clipping():
    s = make_snapshot(100, seed=3)
    s.loc[0, "growth_30d"] = 10_000.0
    f = sg.build_features(s, 1, 99)
    hi = np.percentile(s.growth_30d, 99)
    assert f.g.max() == pytest.approx(hi) and f.set_index("startup_id").g[1] == pytest.approx(hi)
    assert sg.build_features(s, 0, 100).g.max() == 10_000.0


# --- fit -----------------------------------------------------------------------------------------
@pytest.fixture(scope="module")
def k2():
    return sg.fit(sg.build_features(two_groups()), 2)


def test_fit_number_of_segments(k2):
    assert k2.k == 2 and len(k2.profiles) == 2
    assert list(k2.profiles.number) == [1, 2]
    assert k2.profiles["size"].sum() == len(k2.members) == 50


def test_fit_separates_groups(k2):
    m = k2.members.set_index("startup_id").number
    assert (m.loc[1:30] == 1).all() and (m.loc[31:50] == 2).all()
    assert k2.profiles.set_index("number")["size"].to_dict() == {1: 30, 2: 20}
    assert k2.silhouette > 0.5
    assert (k2.members.distance >= 0).all()


def test_fit_numbering_by_revenue(k2):
    p = k2.profiles.set_index("number")
    assert p.revenue[1] < p.revenue[2]
    assert p.revenue[1] == pytest.approx(300, rel=0.2) and p.revenue[2] == pytest.approx(50_000, rel=0.2)
    assert p.age[1] < p.age[2] and p.mrr_share[1] > p.mrr_share[2]


def test_fit_labels_for_k2(k2):
    assert k2.profiles.set_index("number").label.to_dict() == {1: "Молодые малые", 2: "Устойчивые растущие"}


def test_fit_numbering_independent_of_row_order():
    feats = sg.build_features(two_groups())
    a = sg.fit(feats, 2)
    b = sg.fit(feats.iloc[::-1].reset_index(drop=True), 2)
    ma = a.members.set_index("startup_id").number
    mb = b.members.set_index("startup_id").number.loc[ma.index]
    assert (ma == mb).all()


def test_fit_k3_generic_labels_and_order():
    s = make_snapshot(200, seed=8)
    res = sg.fit(sg.build_features(s), 3)
    p = res.profiles
    assert res.k == 3 and len(p) == 3
    assert list(p.number) == [1, 2, 3]
    assert list(p.label) == ["Сегмент 1", "Сегмент 2", "Сегмент 3"]
    assert p.revenue.is_monotonic_increasing
    assert p["size"].sum() == len(res.members) == 200
    assert set(res.members.number) == {1, 2, 3}
    assert -1 <= res.silhouette <= 1


def test_fit_is_deterministic():
    feats = sg.build_features(make_snapshot(150, seed=12))
    a, b = sg.fit(feats, 2), sg.fit(feats, 2)
    assert a.silhouette == b.silhouette
    pd.testing.assert_frame_equal(a.members, b.members)
