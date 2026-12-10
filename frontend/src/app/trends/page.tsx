"use client";

import { Card, CardContent, Grid, Tab, Tabs, Typography } from "@mui/material";
import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { Bar, BarChart, CartesianGrid, LabelList, ReferenceLine, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { RequireRole } from "@/components/auth/RequireRole";
import { axisLabel, axisProps, ChartCard, gridProps, tooltipProps } from "@/components/charts/ChartCard";
import { ExportMenu } from "@/components/common/ExportMenu";
import { KpiTile } from "@/components/common/KpiTile";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { SimpleTable } from "@/components/common/SimpleTable";
import { useMoney } from "@/hooks/useReference";
import { analyticsApi } from "@/lib/api/endpoints";
import type { BuyerInterest, Trends } from "@/lib/api/types";
import { formatInteger, formatMultiple, formatNumber, formatPercent } from "@/lib/format";
import { TIER_LABELS } from "@/lib/labels";
import { CHART } from "@/lib/theme";

function GrowthBalance({ t }: { t: Trends }) {
  const data = t.growthByCategory.map((c) => ({ name: c.name, growing: c.growingPct, declining: -c.decliningPct }));
  return (
    <ChartCard
      title="Баланс роста по категориям"
      subtitle="Доли растущих и падающих стартапов среди имеющих ненулевой рост выручки за 30 дней (категории с n ≥ 10; правило R01 исключено)"
      height={Math.max(320, data.length * 26 + 60)}
      legend={[
        { label: "Растущие", color: CHART.teal },
        { label: "Падающие", color: CHART.orange },
      ]}
    >
      <ResponsiveContainer width="100%" height="100%">
        <BarChart data={data} layout="vertical" stackOffset="sign" margin={{ top: 0, right: 24, left: 8, bottom: 20 }} barCategoryGap={4}>
          <CartesianGrid horizontal={false} {...gridProps} />
          <XAxis
            type="number"
            domain={[-100, 100]}
            ticks={[-100, -75, -50, -25, 0, 25, 50, 75, 100]}
            tickFormatter={(v) => formatNumber(Math.abs(v), 0)}
            {...axisProps}
            label={axisLabel("Доля стартапов категории, %", "x")}
          />
          <YAxis type="category" dataKey="name" width={160} interval={0} {...axisProps} />
          <ReferenceLine x={0} stroke={CHART.axis} />
          <Tooltip
            {...tooltipProps}
            formatter={(v, name) => [formatPercent(Math.abs(Number(v))), name === "growing" ? "Растущие" : "Падающие"]}
          />
          <Bar isAnimationActive={false} dataKey="growing" stackId="s" fill={CHART.teal} radius={[0, 4, 4, 0]} />
          <Bar isAnimationActive={false} dataKey="declining" stackId="s" fill={CHART.orange} radius={[0, 4, 4, 0]} />
        </BarChart>
      </ResponsiveContainer>
    </ChartCard>
  );
}

function AgeSection({ t }: { t: Trends }) {
  const money = useMoney();
  return (
    <Grid container spacing={2}>
      <Grid size={{ xs: 12, xl: 5 }}>
        <ChartCard title="Мультипликатор по возрасту" subtitle="Медиана мультипликатора листингов (выручка ≥ 100 долл.) по возрастным группам">
          <ResponsiveContainer width="100%" height="100%">
            <BarChart data={t.byAge} margin={{ top: 20, right: 8, left: 8, bottom: 20 }}>
              <CartesianGrid vertical={false} {...gridProps} />
              <XAxis dataKey="label" {...axisProps} label={axisLabel("Возраст стартапа", "x")} />
              <YAxis {...axisProps} tickFormatter={(v) => formatNumber(v, 1)} label={axisLabel("Медиана мультипликатора, раз", "y")} width={64} />
              <Tooltip {...tooltipProps} formatter={(v) => [formatMultiple(Number(v)), "Медиана мультипликатора"]} />
              <Bar isAnimationActive={false} dataKey="medianMultiple" fill={CHART.blue} radius={[4, 4, 0, 0]} maxBarSize={56}>
                <LabelList dataKey="medianMultiple" position="top" formatter={(v: unknown) => formatNumber(Number(v), 2)} style={{ fontSize: 12, fill: CHART.axis }} />
              </Bar>
            </BarChart>
          </ResponsiveContainer>
        </ChartCard>
      </Grid>
      <Grid size={{ xs: 12, xl: 7 }}>
        <Card sx={{ height: "100%" }}>
          <CardContent>
            <Typography variant="h6" gutterBottom>
              Показатели по возрасту
            </Typography>
            <SimpleTable
              rows={t.byAge}
              rowKey={(r) => r.label}
              columns={[
                { key: "label", header: "Возраст", render: (r) => r.label },
                { key: "n", header: "Стартапов", align: "right", render: (r) => formatInteger(r.n) },
                { key: "rev", header: "Медиана выручки за 30 дней", align: "right", render: (r) => money.format(r.medianRevenue) },
                { key: "price", header: "Медиана цены", align: "right", render: (r) => money.format(r.medianPrice) },
                { key: "mult", header: "Медиана мультипликатора", align: "right", render: (r) => formatMultiple(r.medianMultiple) },
              ]}
            />
            <Typography variant="caption" color="text.secondary" sx={{ display: "block", mt: 1 }}>
              Стартапы с ненадёжной датой основания (правила R09, R10) исключены.
            </Typography>
          </CardContent>
        </Card>
      </Grid>
    </Grid>
  );
}

const DIMENSIONS: Record<BuyerInterest["groups"][number]["dimension"], string> = {
  multiple: "Квартили мультипликатора",
  priceDrop: "Снижение цены",
  tier: "Тариф листинга",
};

function BuyerInterestSection() {
  const [dim, setDim] = useState<keyof typeof DIMENSIONS>("multiple");
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["analytics", "buyer-interest"], queryFn: analyticsApi.buyerInterest });
  const rows = (data?.groups ?? [])
    .filter((g) => g.dimension === dim)
    .map((g) => ({ ...g, label: dim === "tier" ? (TIER_LABELS[g.grp] ?? g.grp) : g.grp.replace("Квартиль мультипликатора ", "Q") }));
  return (
    <Card>
      <CardContent>
        <Typography variant="h6">Интерес покупателей</Typography>
        <Typography variant="body2" color="text.secondary">
          Среднее число офферов и просмотров листинга по группам листингов на продаже (выручка ≥ 100 долл.)
        </Typography>
        <Tabs value={dim} onChange={(_, v) => setDim(v)} sx={{ mt: 1 }}>
          {Object.entries(DIMENSIONS).map(([k, l]) => (
            <Tab key={k} value={k} label={l} />
          ))}
        </Tabs>
        {isLoading && <Loading minHeight={240} />}
        {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
        {data && (
          <Grid container spacing={2} sx={{ mt: 1 }}>
            <Grid size={{ xs: 12, xl: 5 }} sx={{ height: 300 }}>
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={rows} margin={{ top: 20, right: 8, left: 8, bottom: 20 }}>
                  <CartesianGrid vertical={false} {...gridProps} />
                  <XAxis dataKey="label" {...axisProps} label={axisLabel(DIMENSIONS[dim], "x")} />
                  <YAxis {...axisProps} tickFormatter={(v) => formatNumber(v, 0)} label={axisLabel("Офферов на листинг, шт.", "y")} width={64} />
                  <Tooltip {...tooltipProps} formatter={(v) => [formatNumber(Number(v), 1), "Среднее число офферов"]} />
                  <Bar isAnimationActive={false} dataKey="meanOffers" fill={CHART.blue} radius={[4, 4, 0, 0]} maxBarSize={56}>
                    <LabelList dataKey="meanOffers" position="top" formatter={(v: unknown) => formatNumber(Number(v), 1)} style={{ fontSize: 12, fill: CHART.axis }} />
                  </Bar>
                </BarChart>
              </ResponsiveContainer>
            </Grid>
            <Grid size={{ xs: 12, xl: 7 }}>
              <SimpleTable
                rows={rows}
                rowKey={(r) => r.grp}
                columns={[
                  { key: "grp", header: "Группа", render: (r) => r.label },
                  ...(dim === "multiple"
                    ? [{ key: "range", header: "Мультипликатор", render: (r: (typeof rows)[number]) => `${formatNumber(r.fromValue, 2)} — ${formatNumber(r.toValue, 2)}` }]
                    : []),
                  { key: "n", header: "Листингов", align: "right", render: (r) => formatInteger(r.n) },
                  { key: "offers", header: "Офферов (сред.)", align: "right", render: (r) => formatNumber(r.meanOffers, 1) },
                  { key: "views", header: "Просмотров (сред.)", align: "right", render: (r) => formatInteger(r.meanPageviews) },
                ]}
              />
            </Grid>
          </Grid>
        )}
      </CardContent>
    </Card>
  );
}

function TrendsView({ t }: { t: Trends }) {
  const e = t.priceRevenueElasticity;
  return (
    <>
      <Grid container spacing={2} sx={{ mb: 2 }}>
        <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
          <KpiTile label="Листингов на продаже" value={formatInteger(t.priceDrops.listings)} />
        </Grid>
        <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
          <KpiTile
            label="Цена снижалась"
            value={formatPercent(t.priceDrops.withDropPct)}
            hint={`${formatInteger(t.priceDrops.withDrop)} листингов`}
          />
        </Grid>
        <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
          <KpiTile label="Медианное снижение цены" value={formatPercent(t.priceDrops.medianDropPct, 1, true)} hint="Относительно прежней цены" />
        </Grid>
        <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
          <KpiTile
            label="Эластичность цены по выручке"
            value={formatNumber(e, 3)}
            help="Коэффициент при ln ARR в активной модели справедливой цены (лог-линейная регрессия)"
            hint={e !== null ? `Рост годовой выручки на 1 % → рост цены на ${formatNumber(e, 2)} %` : "Нет активной модели"}
          />
        </Grid>
      </Grid>
      <Grid container spacing={2}>
        <Grid size={{ xs: 12, xl: 7 }}>
          <GrowthBalance t={t} />
        </Grid>
        <Grid size={{ xs: 12, xl: 5 }}>
          <Card sx={{ height: "100%" }}>
            <CardContent>
              <Typography variant="h6" gutterBottom>
                Рост по категориям
              </Typography>
              <SimpleTable
                rows={[...t.growthByCategory].reverse()}
                rowKey={(r) => r.code}
                columns={[
                  { key: "name", header: "Категория", render: (r) => r.name },
                  { key: "n", header: "n", align: "right", render: (r) => formatInteger(r.n) },
                  { key: "g", header: "Растущие", align: "right", render: (r) => formatPercent(r.growingPct) },
                  { key: "d", header: "Падающие", align: "right", render: (r) => formatPercent(r.decliningPct) },
                  { key: "m", header: "Медиана роста", align: "right", render: (r) => formatPercent(r.medianGrowth, 1, true) },
                ]}
              />
            </CardContent>
          </Card>
        </Grid>
        <Grid size={12}>
          <AgeSection t={t} />
        </Grid>
        <Grid size={12}>
          <BuyerInterestSection />
        </Grid>
      </Grid>
    </>
  );
}

function TrendsPage() {
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["analytics", "trends"], queryFn: analyticsApi.trends });
  return (
    <>
      <PageHeader
        title="Тенденции рынка"
        subtitle="Рост по категориям, влияние возраста, снижения цен, эластичность цены и интерес покупателей"
        actions={<ExportMenu type="trends" />}
      />
      {isLoading && <Loading />}
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      {data && <TrendsView t={data} />}
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <TrendsPage />
    </RequireRole>
  );
}
