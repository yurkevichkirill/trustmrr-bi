"use client";

import { Card, CardContent, Grid, Link as MuiLink, Tab, Tabs, Typography } from "@mui/material";
import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import { Bar, BarChart, CartesianGrid, LabelList, ResponsiveContainer, Tooltip, XAxis, YAxis } from "recharts";
import { RequireRole } from "@/components/auth/RequireRole";
import { axisLabel, axisProps, ChartCard, gridProps, tooltipProps } from "@/components/charts/ChartCard";
import { ExportMenu } from "@/components/common/ExportMenu";
import { KpiTile } from "@/components/common/KpiTile";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { SimpleTable } from "@/components/common/SimpleTable";
import { useMoney } from "@/hooks/useReference";
import { analyticsApi } from "@/lib/api/endpoints";
import type { Market, MarketCategory } from "@/lib/api/types";
import { formatCompact, formatInteger, formatMultiple, formatNumber, formatPercent } from "@/lib/format";
import { CHART } from "@/lib/theme";
import { useCatalogState } from "@/store/catalog";
import { emptyCatalogFilter } from "@/lib/schemas/catalog";

type CategoryMetric = "medianMultiple" | "medianRevenue" | "startups";

const CATEGORY_METRICS: Record<CategoryMetric, { label: string; axis: (unit: string) => string }> = {
  startups: { label: "Число стартапов", axis: () => "Стартапов, шт." },
  medianMultiple: { label: "Медианный мультипликатор", axis: () => "Мультипликатор, раз" },
  medianRevenue: { label: "Медианная выручка", axis: (u) => `Выручка за 30 дней, ${u}` },
};

function Dashboard({ m }: { m: Market }) {
  const money = useMoney();
  const [metric, setMetric] = useState<CategoryMetric>("medianMultiple");
  const setFilters = useCatalogState((s) => s.setFilters);
  const t = m.totals;
  const totalListings = m.multipleHistogram.reduce((a, b) => a + b.listings, 0);
  const top = [...m.categories]
    .filter((c) => c[metric] !== null)
    .sort((a, b) => (b[metric] ?? 0) - (a[metric] ?? 0))
    .slice(0, 12);
  const conv = (v: number | null) => (metric === "medianRevenue" ? (v === null ? null : money.currency === "BYN" && money.rate ? v * money.rate.bynPerUnit : v) : v);


  return (
    <>
      <Grid container spacing={2} sx={{ mb: 2 }}>
        {[
          { label: "Стартапов в снимке", value: formatInteger(t.startups), hint: `С выручкой: ${formatInteger(t.withRevenue)}` },
          { label: "На продаже", value: formatInteger(t.onSale), hint: `${formatPercent((100 * t.onSale) / Math.max(1, t.startups))} от всех` },
          { label: "Без выручки", value: formatPercent(t.zeroRevenuePct), hint: "Доля стартапов с нулевой выручкой за 30 дней" },
          { label: "Суммарная выручка за 30 дней", value: money.format(t.totalRevenue30d, { compact: true }), hint: `1 % крупнейших — ${formatPercent(t.top1PctRevenueShare)} выручки` },
          { label: "Медианная выручка за 30 дней", value: money.format(t.medianRevenue), hint: "Среди стартапов с выручкой" },
          { label: "Медианная цена продажи", value: money.format(t.medianPrice), hint: "Листинги с указанной ценой" },
          { label: "Медианный мультипликатор", value: formatMultiple(t.medianMultiple), hint: "Цена / годовая выручка, выручка ≥ 100 долл." },
          { label: "Концентрация выручки", value: formatPercent(t.top1PctRevenueShare), hint: "Доля 1 % крупнейших стартапов" },
        ].map((k) => (
          <Grid key={k.label} size={{ xs: 12, sm: 6, lg: 3 }}>
            <KpiTile label={k.label} value={k.value} hint={k.hint} />
          </Grid>
        ))}
      </Grid>

      <Grid container spacing={2}>
        <Grid size={{ xs: 12, lg: 5 }}>
          <ChartCard
            title="Распределение мультипликаторов"
            subtitle={`Листинги на продаже с выручкой от 100 долл. за 30 дней (n = ${formatInteger(totalListings)})`}
          >
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={m.multipleHistogram} margin={{ top: 20, right: 8, left: 8, bottom: 20 }}>
                <CartesianGrid vertical={false} {...gridProps} />
                <XAxis dataKey="label" {...axisProps} label={axisLabel("Мультипликатор (цена / годовая выручка), раз", "x")} />
                <YAxis {...axisProps} tickFormatter={(v) => formatInteger(v)} label={axisLabel("Листингов, шт.", "y")} width={64} />
                <Tooltip {...tooltipProps} formatter={(v) => [formatInteger(Number(v)), "Листингов"]} labelFormatter={(l) => `Мультипликатор ${l}`} />
                <Bar isAnimationActive={false} dataKey="listings" fill={CHART.blue} radius={[4, 4, 0, 0]} maxBarSize={56}>
                  <LabelList dataKey="listings" position="top" formatter={(v: unknown) => formatInteger(Number(v))} style={{ fontSize: 12, fill: CHART.axis }} />
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          </ChartCard>
        </Grid>
        <Grid size={{ xs: 12, lg: 7 }}>
          <ChartCard
            title="Категории: 12 лидеров"
            subtitle={CATEGORY_METRICS[metric].label}
            action={
              <Tabs value={metric} onChange={(_, v) => setMetric(v)} variant="scrollable" sx={{ minHeight: 36, "& .MuiTab-root": { minHeight: 36, py: 0.5 } }}>
                <Tab value="medianMultiple" label="Мультипликатор" />
                <Tab value="medianRevenue" label="Выручка" />
                <Tab value="startups" label="Число" />
              </Tabs>
            }
          >
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={top.map((c) => ({ name: c.name, value: conv(c[metric]) }))} layout="vertical" margin={{ top: 0, right: 56, left: 8, bottom: 20 }}>
                <CartesianGrid horizontal={false} {...gridProps} />
                <XAxis
                  type="number"
                  {...axisProps}
                  tickFormatter={(v) => (metric === "medianMultiple" ? formatNumber(v, 1) : formatCompact(v))}
                  label={axisLabel(CATEGORY_METRICS[metric].axis(money.unit), "x")}
                />
                <YAxis type="category" dataKey="name" {...axisProps} width={150} interval={0} />
                <Tooltip
                  {...tooltipProps}
                  formatter={(v) => [
                    metric === "medianMultiple" ? formatMultiple(Number(v)) : metric === "medianRevenue" ? `${formatNumber(Number(v), 0)} ${money.unit}` : formatInteger(Number(v)),
                    CATEGORY_METRICS[metric].label,
                  ]}
                />
                <Bar isAnimationActive={false} dataKey="value" fill={CHART.blue} radius={[0, 4, 4, 0]} maxBarSize={18}>
                  <LabelList
                    dataKey="value"
                    position="right"
                    formatter={(v: unknown) => (metric === "medianMultiple" ? formatNumber(Number(v), 2) : formatCompact(Number(v)))}
                    style={{ fontSize: 11, fill: CHART.axis }}
                  />
                </Bar>
              </BarChart>
            </ResponsiveContainer>
          </ChartCard>
        </Grid>
        <Grid size={12}>
          <Card>
            <CardContent>
              <Typography variant="h6" gutterBottom>
                Показатели по категориям
              </Typography>
              <SimpleTable<MarketCategory>
                rows={m.categories}
                rowKey={(r) => r.code}
                maxHeight={520}
                columns={[
                  {
                    key: "name",
                    header: "Категория",
                    render: (r) => (
                      <MuiLink component={Link} href="/" onClick={() => setFilters({ ...emptyCatalogFilter, category: r.code })}>
                        {r.name}
                      </MuiLink>
                    ),
                  },
                  { key: "startups", header: "Стартапов", align: "right", render: (r) => formatInteger(r.startups) },
                  { key: "onSale", header: "На продаже", align: "right", render: (r) => formatInteger(r.onSale) },
                  { key: "withRevenuePct", header: "С выручкой", align: "right", render: (r) => formatPercent(r.withRevenuePct) },
                  { key: "medianRevenue", header: "Медиана выручки", align: "right", render: (r) => money.format(r.medianRevenue) },
                  { key: "medianMultiple", header: "Медиана мультипликатора", align: "right", render: (r) => formatMultiple(r.medianMultiple) },
                  { key: "totalRevenue30d", header: "Выручка за 30 дней", align: "right", render: (r) => money.format(r.totalRevenue30d) },
                ]}
              />
            </CardContent>
          </Card>
        </Grid>
      </Grid>
    </>
  );
}

function DashboardPage() {
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["analytics", "market"], queryFn: analyticsApi.market });
  return (
    <>
      <PageHeader
        title="Дашборд рынка"
        subtitle={data ? `Итоги по снимку синхронизации № ${data.syncRunId}` : "Итоги рынка по последнему снимку"}
        actions={<ExportMenu type="market" />}
      />
      {isLoading && <Loading />}
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      {data && <Dashboard m={data} />}
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <DashboardPage />
    </RequireRole>
  );
}
