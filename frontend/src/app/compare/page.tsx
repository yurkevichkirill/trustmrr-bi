"use client";

import { Alert, AlertTitle, Card, CardContent, Chip, Grid, MenuItem, Stack, TextField, Typography } from "@mui/material";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { Bar, BarChart, CartesianGrid, ErrorBar, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { RequireRole } from "@/components/auth/RequireRole";
import { axisLabel, axisProps, ChartCard, gridProps, tooltipProps } from "@/components/charts/ChartCard";
import { ExportMenu } from "@/components/common/ExportMenu";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { SimpleTable } from "@/components/common/SimpleTable";
import { useMoney } from "@/hooks/useReference";
import { analyticsApi } from "@/lib/api/endpoints";
import type { Compare, CompareMetric, GroupBy } from "@/lib/api/types";
import { formatCompact, formatInteger, formatMultiple, formatNumber, formatPercent, formatPValue } from "@/lib/format";
import { GROUP_BY_LABELS, METRIC_LABELS } from "@/lib/labels";
import { CHART } from "@/lib/theme";

function useMetricFormat(metric: CompareMetric) {
  const money = useMoney();
  const isMoney = metric === "price" || metric === "revenue";
  const rate = money.currency === "BYN" && money.rate ? money.rate.bynPerUnit : 1;
  return {
    /** Значение для оси графика (суммы — в выбранной валюте). */
    toAxis: (v: number) => (isMoney ? v * rate : v),
    format: (v: number | null) =>
      metric === "multiple" ? formatMultiple(v) : metric === "growth" ? formatPercent(v, 1, true) : money.format(v),
    tick: (v: number) => (isMoney ? formatCompact(v) : formatNumber(v, 1)),
    unit: metric === "multiple" ? "раз" : metric === "growth" ? "%" : money.unit,
  };
}

function CompareView({ c }: { c: Compare }) {
  const f = useMetricFormat(c.metric);
  const horizontal = c.groups.length > 4;
  const data = c.groups.map((g) => ({
    group: g.group,
    median: f.toAxis(g.median),
    err: [f.toAxis(g.median) - f.toAxis(g.q1), f.toAxis(g.q3) - f.toAxis(g.median)],
    n: g.n,
  }));
  const valueAxisLabel = `${METRIC_LABELS[c.metric]}, ${f.unit}`;
  return (
    <Grid container spacing={2}>
      <Grid size={{ xs: 12, lg: 7 }}>
        <ChartCard
          title="Медиана и межквартильный размах"
          subtitle="Столбец — медиана группы, отрезок — от первого до третьего квартиля"
          height={horizontal ? Math.max(320, data.length * 28 + 60) : 340}
        >
          <ResponsiveContainer width="100%" height="100%">
            {horizontal ? (
              <BarChart data={data} layout="vertical" margin={{ top: 0, right: 24, left: 8, bottom: 20 }}>
                <CartesianGrid horizontal={false} {...gridProps} />
                <XAxis type="number" {...axisProps} tickFormatter={f.tick} label={axisLabel(valueAxisLabel, "x")} />
                <YAxis type="category" dataKey="group" width={170} interval={0} {...axisProps} />
                <Tooltip {...tooltipProps} formatter={(v) => [formatNumber(Number(v), 2), `Медиана, ${f.unit}`]} />
                <Bar isAnimationActive={false} dataKey="median" fill={CHART.blue} radius={[0, 4, 4, 0]} maxBarSize={18}>
                  <ErrorBar dataKey="err" direction="x" width={6} stroke={CHART.axis} strokeWidth={1.5} />
                </Bar>
              </BarChart>
            ) : (
              <BarChart data={data} margin={{ top: 10, right: 8, left: 8, bottom: 20 }}>
                <CartesianGrid vertical={false} {...gridProps} />
                <XAxis dataKey="group" {...axisProps} label={axisLabel(GROUP_BY_LABELS[c.groupBy], "x")} />
                <YAxis {...axisProps} tickFormatter={f.tick} label={axisLabel(valueAxisLabel, "y")} width={72} />
                <Tooltip {...tooltipProps} formatter={(v) => [formatNumber(Number(v), 2), `Медиана, ${f.unit}`]} />
                <Bar isAnimationActive={false} dataKey="median" fill={CHART.blue} radius={[4, 4, 0, 0]} maxBarSize={72}>
                  <ErrorBar dataKey="err" direction="y" width={10} stroke={CHART.axis} strokeWidth={1.5} />
                </Bar>
              </BarChart>
            )}
          </ResponsiveContainer>
        </ChartCard>
      </Grid>
      <Grid size={{ xs: 12, lg: 5 }}>
        <Stack spacing={2}>
          <Card>
            <CardContent>
              <Typography variant="h6" gutterBottom>
                Проверка значимости различий
              </Typography>
              {c.test ? (
                <>
                  <Alert severity={c.test.significant ? "success" : "info"} sx={{ mb: 2 }}>
                    <AlertTitle>{c.test.significant ? "Различия значимы" : "Различия не значимы"}</AlertTitle>
                    {c.test.conclusion}
                  </Alert>
                  <SimpleTable
                    rows={[
                      ["Критерий", c.test.name],
                      [c.test.name === "Манна–Уитни" ? "Статистика U" : "Статистика H", formatNumber(c.test.statistic, 3)],
                      ...(c.test.df !== undefined ? [["Степени свободы", formatInteger(c.test.df)]] : []),
                      ["p-значение", formatPValue(c.test.pValue)],
                      ["Уровень значимости α", "0,05"],
                    ]}
                    rowKey={(r) => r[0]}
                    columns={[
                      { key: "k", header: "Параметр", render: (r) => r[0] },
                      { key: "v", header: "Значение", align: "right", render: (r) => r[1] },
                    ]}
                  />
                </>
              ) : (
                <Alert severity="warning">Недостаточно групп с не менее чем {c.minGroupSize} наблюдениями для проверки.</Alert>
              )}
              <Typography variant="caption" color="text.secondary" sx={{ display: "block", mt: 1 }}>
                Непараметрические критерии: Манна–Уитни для двух групп, Краскела–Уоллиса для трёх и более. Группы с n &lt; {c.minGroupSize} не участвуют.
              </Typography>
            </CardContent>
          </Card>
        </Stack>
      </Grid>
      <Grid size={12}>
        <Card>
          <CardContent>
            <Typography variant="h6" gutterBottom>
              Описательные статистики групп
            </Typography>
            <SimpleTable
              rows={c.groups}
              rowKey={(r) => r.group}
              columns={[
                { key: "g", header: "Группа", render: (r) => r.group },
                { key: "n", header: "n", align: "right", render: (r) => formatInteger(r.n) },
                { key: "q1", header: "Q1 (25 %)", align: "right", render: (r) => f.format(r.q1) },
                { key: "med", header: "Медиана", align: "right", render: (r) => <strong>{f.format(r.median)}</strong> },
                { key: "q3", header: "Q3 (75 %)", align: "right", render: (r) => f.format(r.q3) },
                { key: "mean", header: "Среднее", align: "right", render: (r) => f.format(r.mean) },
              ]}
            />
          </CardContent>
        </Card>
      </Grid>
    </Grid>
  );
}

function ComparePage() {
  const [groupBy, setGroupBy] = useState<GroupBy>("audience");
  const [metric, setMetric] = useState<CompareMetric>("multiple");
  const { data, isFetching, isLoading, error, refetch } = useQuery({
    queryKey: ["analytics", "compare", groupBy, metric],
    queryFn: () => analyticsApi.compare(groupBy, metric),
    placeholderData: keepPreviousData,
  });
  return (
    <>
      <PageHeader
        title="Сравнение групп"
        subtitle="Различаются ли показатели стартапов между группами — с проверкой статистической значимости"
        actions={<ExportMenu type="compare" params={{ groupBy, metric }} />}
      />
      <Card sx={{ mb: 2 }}>
        <CardContent>
          <Stack direction={{ xs: "column", sm: "row" }} spacing={2} sx={{ alignItems: { sm: "center" } }}>
            <TextField select label="Группировка" value={groupBy} onChange={(e) => setGroupBy(e.target.value as GroupBy)} sx={{ minWidth: 280 }}>
              {Object.entries(GROUP_BY_LABELS).map(([k, l]) => (
                <MenuItem key={k} value={k}>
                  {l}
                </MenuItem>
              ))}
            </TextField>
            <TextField select label="Показатель" value={metric} onChange={(e) => setMetric(e.target.value as CompareMetric)} sx={{ minWidth: 320 }}>
              {Object.entries(METRIC_LABELS).map(([k, l]) => (
                <MenuItem key={k} value={k}>
                  {l}
                </MenuItem>
              ))}
            </TextField>
            {isFetching && !isLoading && <Chip label="Обновление…" size="small" />}
          </Stack>
        </CardContent>
      </Card>
      {isLoading && <Loading />}
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      {data && <CompareView c={data} />}
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <ComparePage />
    </RequireRole>
  );
}
