"use client";

import { Alert, Box, Card, CardContent, Chip, Grid, Tab, Tabs, Typography } from "@mui/material";
import CheckCircleOutline from "@mui/icons-material/CheckCircleOutlineOutlined";
import ErrorOutline from "@mui/icons-material/ErrorOutlineOutlined";
import { DataGrid, type GridColDef, type GridPaginationModel } from "@mui/x-data-grid";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { useMemo, useState } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { KpiTile } from "@/components/common/KpiTile";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { SimpleTable } from "@/components/common/SimpleTable";
import { analyticsApi } from "@/lib/api/endpoints";
import type { AnalyticModel, ModelCode, ModelRun } from "@/lib/api/types";
import { formatDateTime, formatInteger, formatNumber, formatPercent, formatPValue } from "@/lib/format";
import { MODEL_RUN_STATUS_LABELS } from "@/lib/labels";

/** Признак выполнения проверки: значок + текст (не только цвет). */
function Verdict({ ok, yes, no }: { ok: boolean | null; yes: string; no: string }) {
  if (ok === null) return <>—</>;
  return (
    <Box component="span" sx={{ display: "inline-flex", alignItems: "center", gap: 0.5, color: ok ? "success.main" : "warning.main" }}>
      {ok ? <CheckCircleOutline sx={{ fontSize: 16 }} /> : <ErrorOutline sx={{ fontSize: 16 }} />}
      {ok ? yes : no}
    </Box>
  );
}

function FairPriceModel({ m, run }: { m: AnalyticModel; run: ModelRun }) {
  const bpHetero = run.bpPValue !== null ? run.bpPValue < 0.05 : null;
  const tiles = [
    { label: "Наблюдений n", value: formatInteger(run.nObs), hint: `Выручка за 30 дней ≥ ${formatInteger(m.minRevenueUsd)} долл.` },
    { label: "Коэффициент детерминации R²", value: formatNumber(run.r2, 4), hint: <Verdict ok={run.r2 !== null ? run.r2 >= m.minR2 : null} yes={`не ниже порога ${formatNumber(m.minR2, 2)}`} no={`ниже порога ${formatNumber(m.minR2, 2)}`} /> },
    { label: "F-критерий Фишера", value: `${formatNumber(run.fStat, 2)} / ${formatNumber(run.fCrit, 4)}`, hint: <Verdict ok={run.significant} yes="F > F_кр: модель значима" no="F ≤ F_кр: модель не значима" />, help: "Фактическое значение / критическое при α = 0,05" },
    { label: "Средняя ошибка аппроксимации A", value: formatPercent(run.approxErrorPct, 2), hint: <Verdict ok={run.approxErrorPct !== null ? run.approxErrorPct <= 10 : null} yes="до 10 % — точность хорошая" no="более 10 %" />, help: "По логарифму цены" },
    { label: "Тест Голдфелда–Квандта", value: `${formatNumber(run.gqF, 4)} / ${formatNumber(run.gqFCrit, 4)}`, hint: <Verdict ok={run.homoscedastic} yes="F < F_кр: гомоскедастичность" no="F ≥ F_кр: гетероскедастичность" />, help: "F фактическое / F критическое" },
    { label: "Тест Бройша–Пагана, p", value: formatPValue(run.bpPValue), hint: <Verdict ok={bpHetero === null ? null : !bpHetero} yes="p ≥ 0,05: гомоскедастичность" no="p < 0,05: гетероскедастичность — используются ошибки HC3" /> },
    { label: "Стандартная ошибка регрессии s", value: formatNumber(run.residualStd, 4), hint: "В единицах ln цены" },
    { label: "Версия активна с", value: formatDateTime(run.activatedAt), hint: `Версия № ${run.id}, синхронизация № ${run.syncRunId ?? "—"}` },
  ];
  return (
    <>
      <Grid container spacing={2} sx={{ mb: 2 }}>
        {tiles.map((t) => (
          <Grid key={t.label} size={{ xs: 12, sm: 6, lg: 3 }}>
            <KpiTile label={t.label} value={t.value} hint={t.hint} help={t.help} />
          </Grid>
        ))}
      </Grid>
      <Card>
        <CardContent>
          <Typography variant="h6">Коэффициенты модели</Typography>
          <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
            ln(цена) = b₀ + b₁·ln ARR + b₂·рост + b₃·возраст + b₄·доля MRR + b₅·мобильное + ε. Стандартные ошибки — обычные и устойчивые к гетероскедастичности (HC3).
          </Typography>
          <SimpleTable
            rows={run.coefficients ?? []}
            rowKey={(r) => r.code}
            columns={[
              { key: "name", header: "Фактор", render: (r) => r.name },
              { key: "unit", header: "Ед. изм.", render: (r) => r.unit ?? "—" },
              { key: "value", header: "Коэффициент", align: "right", render: (r) => formatNumber(r.value, 5) },
              { key: "se", header: "Ст. ошибка", align: "right", render: (r) => formatNumber(r.stdError, 5) },
              { key: "hc3", header: "Ст. ошибка HC3", align: "right", render: (r) => formatNumber(r.stdErrorHc3, 5) },
              { key: "t", header: "t-статистика", align: "right", render: (r) => formatNumber(r.tStat, 3) },
              {
                key: "vif",
                header: "VIF",
                align: "right",
                render: (r) => (r.vif === null ? "—" : <Verdict ok={r.vif < 5} yes={formatNumber(r.vif, 3)} no={`${formatNumber(r.vif, 3)} (мультиколлинеарность)`} />),
              },
            ]}
          />
        </CardContent>
      </Card>
    </>
  );
}

function SegmentsModel({ m, run }: { m: AnalyticModel; run: ModelRun }) {
  return (
    <Grid container spacing={2}>
      <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
        <KpiTile label="Наблюдений n" value={formatInteger(run.nObs)} />
      </Grid>
      <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
        <KpiTile label="Число кластеров k" value={formatInteger(m.clusterCount)} />
      </Grid>
      <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
        <KpiTile
          label="Коэффициент силуэта"
          value={formatNumber(run.silhouette, 4)}
          hint={<Verdict ok={run.silhouette !== null ? run.silhouette >= 0.25 : null} yes="≥ 0,25: структура выражена" no="< 0,25: структура слабая" />}
        />
      </Grid>
      <Grid size={{ xs: 12, sm: 6, lg: 3 }}>
        <KpiTile label="Версия активна с" value={formatDateTime(run.activatedAt)} hint={`Версия № ${run.id}`} />
      </Grid>
    </Grid>
  );
}

function RunHistory({ code }: { code: ModelCode }) {
  const [pagination, setPagination] = useState<GridPaginationModel>({ page: 0, pageSize: 10 });
  const { data, isFetching, error } = useQuery({
    queryKey: ["model-runs", code, pagination],
    queryFn: () => analyticsApi.modelRuns(code, pagination.page + 1, pagination.pageSize),
    placeholderData: keepPreviousData,
  });
  const columns = useMemo<GridColDef<ModelRun>[]>(() => {
    const base: GridColDef<ModelRun>[] = [
      { field: "id", headerName: "Версия", width: 80 },
      {
        field: "status",
        headerName: "Статус",
        width: 130,
        renderCell: ({ value }) => <Chip size="small" color={value === "ACTIVE" ? "success" : value === "FAILED" || value === "REJECTED" ? "warning" : "default"} variant={value === "ACTIVE" ? "filled" : "outlined"} label={MODEL_RUN_STATUS_LABELS[value as string] ?? value} />,
      },
      { field: "syncRunId", headerName: "Синхр.", width: 80 },
      { field: "nObs", headerName: "n", type: "number", width: 80, valueFormatter: (v: number | null) => formatInteger(v) },
    ];
    const fair: GridColDef<ModelRun>[] = [
      { field: "r2", headerName: "R²", type: "number", width: 90, valueFormatter: (v: number | null) => formatNumber(v, 4) },
      { field: "fStat", headerName: "F", type: "number", width: 100, valueFormatter: (v: number | null) => formatNumber(v, 2) },
      { field: "approxErrorPct", headerName: "A, %", type: "number", width: 80, valueFormatter: (v: number | null) => formatNumber(v, 2) },
      { field: "gqF", headerName: "F (Г–К)", type: "number", width: 90, valueFormatter: (v: number | null) => formatNumber(v, 3) },
      { field: "bpPValue", headerName: "p (Б–П)", type: "number", width: 90, valueFormatter: (v: number | null) => formatPValue(v) },
    ];
    const seg: GridColDef<ModelRun>[] = [{ field: "silhouette", headerName: "Силуэт", type: "number", width: 100, valueFormatter: (v: number | null) => formatNumber(v, 4) }];
    return [
      ...base,
      ...(code === "FAIR_PRICE" ? fair : seg),
      { field: "finishedAt", headerName: "Рассчитана", width: 150, valueFormatter: (v: string) => formatDateTime(v) },
      { field: "errorMessage", headerName: "Ошибка / причина", flex: 1, minWidth: 160, valueFormatter: (v) => v ?? "—" },
    ];
  }, [code]);
  return (
    <>
      {error && <ErrorAlert error={error} />}
      <DataGrid
        rows={data?.items ?? []}
        columns={columns}
        rowCount={data?.total ?? 0}
        loading={isFetching}
        paginationMode="server"
        paginationModel={pagination}
        onPaginationModelChange={setPagination}
        pageSizeOptions={[10, 25, 50]}
        disableColumnSorting
        disableColumnFilter
        disableRowSelectionOnClick
        autoHeight
        density="compact"
        sx={{ border: 0 }}
      />
    </>
  );
}

function ModelsPage() {
  const [tab, setTab] = useState<ModelCode>("FAIR_PRICE");
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["models"], queryFn: analyticsApi.models });
  const model = data?.find((m) => m.code === tab);
  return (
    <>
      <PageHeader title="Качество моделей" subtitle="Показатели активной версии и история пересчётов" />
      <Tabs value={tab} onChange={(_, v) => setTab(v)} sx={{ mb: 2 }}>
        <Tab value="FAIR_PRICE" label="Справедливая цена (регрессия)" />
        <Tab value="SEGMENTS" label="Сегментация (k-средних)" />
      </Tabs>
      {isLoading && <Loading />}
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      {model && (
        <>
          <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
            {model.name} · метод {model.method} · параметры изменены {formatDateTime(model.updatedAt)}
          </Typography>
          {!model.active && <Alert severity="warning">Нет активной версии модели.</Alert>}
          {model.active && tab === "FAIR_PRICE" && <FairPriceModel m={model} run={model.active} />}
          {model.active && tab === "SEGMENTS" && <SegmentsModel m={model} run={model.active} />}
          <Card sx={{ mt: 2 }}>
            <CardContent sx={{ pb: 0 }}>
              <Typography variant="h6">История версий</Typography>
            </CardContent>
            <RunHistory key={tab} code={tab} />
          </Card>
        </>
      )}
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <ModelsPage />
    </RequireRole>
  );
}
