"""Эталонный тест: модель приложения воспроизводит окончательную модель этапа 1 (лаба 3).

Эталон — analysis/price_model/lab3_price.summary.md (Excel-книга сверена с Python):
ln ŷ = 2,5806 + 0,8111·ln_arr − 0,0026·growth + 0,0938·age + 0,2551·mrr_share − 0,1916·mobile,
n = 693, R² = 0,7003, F = 321,13 (F_кр = 2,227), s = 0,8935, A = 6,58 %,
тест Голдфелда–Квандта F = 1,158 < 1,246; Бройша–Пагана p = 0,003.
"""
from pathlib import Path

import pandas as pd
import pytest

from trustmrr_analytics import fair_price as fp

DATA = Path(__file__).parent / "fixtures" / "lab3_final_data.csv"


@pytest.fixture(scope="module")
def result():
    d = pd.read_csv(DATA).rename(columns={"slug": "startup_id"})
    return fp.fit(d, fp.Params())


def test_coefficients(result):
    b = result.coef.set_index("factor").value
    expected = {"intercept": 2.5806, "ln_arr": 0.8111, "growth": -0.0026, "age": 0.0938, "mrr_share": 0.2551, "mobile": -0.1916}
    for k, v in expected.items():
        assert b[k] == pytest.approx(v, abs=5e-5), k


def test_quality(result):
    assert result.n == 693
    assert result.r2 == pytest.approx(0.7003, abs=5e-5)
    assert result.f_stat == pytest.approx(321.13, abs=5e-3)
    assert result.f_crit == pytest.approx(2.227, abs=5e-4)
    assert result.s == pytest.approx(0.8935, abs=5e-5)
    assert result.approx_error_pct == pytest.approx(6.58, abs=5e-3)
    assert result.gq_f == pytest.approx(1.158, abs=5e-4) and result.gq_f < result.gq_f_crit
    assert result.gq_f_crit == pytest.approx(1.246, abs=5e-4)
    assert result.bp_p_value == pytest.approx(0.003, abs=5e-4)
    assert result.is_valid(fp.Params())


def test_anomalies_match_stage1(result):
    a = fp.anomalies(result, fp.Params())
    assert len(a) == 38
    assert (a.type == "OVERPRICED").sum() == 21 and (a.type == "UNDERPRICED").sum() == 17


def test_all_factors_significant_with_hc3(result):
    c = result.coef[result.coef.factor != "intercept"]
    assert ((c.value / c.std_error_hc3).abs() > 1.96).all()
