"use client";

import { Alert, Box, Card, CardActionArea, CardContent, Chip, Grid, Link as MuiLink, Stack, Typography } from "@mui/material";
import { DataGrid, type GridColDef, type GridPaginationModel } from "@mui/x-data-grid";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useMemo, useState } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { MetricList } from "@/components/common/MetricList";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { useMoney } from "@/hooks/useReference";
import { analyticsApi } from "@/lib/api/endpoints";
import type { Segment, SegmentStartup } from "@/lib/api/types";
import { formatDate, formatInteger, formatNumber, formatPercent, formatShare } from "@/lib/format";
import { CHART } from "@/lib/theme";

const SEGMENT_COLORS = [CHART.blue, CHART.orange, CHART.teal];

function SegmentMembers({ segment }: { segment: Segment }) {
  const money = useMoney();
  const router = useRouter();
  const [pagination, setPagination] = useState<GridPaginationModel>({ page: 0, pageSize: 25 });
  const { data, isFetching, error, refetch } = useQuery({
    queryKey: ["segment-startups", segment.number, pagination],
    queryFn: () => analyticsApi.segmentStartups(segment.number, pagination.page + 1, pagination.pageSize),
    placeholderData: keepPreviousData,
  });
  const columns = useMemo<GridColDef<SegmentStartup>[]>(
    () => [
      {
        field: "name",
        headerName: "Стартап",
        flex: 1,
        minWidth: 200,
        renderCell: ({ row }) => (
          <MuiLink component={Link} href={`/startups/view?slug=${encodeURIComponent(row.slug)}`} onClick={(e) => e.stopPropagation()}>
            {row.name}
          </MuiLink>
        ),
      },
      { field: "distance", headerName: "Расстояние до центра", type: "number", width: 190, valueFormatter: (v: number) => formatNumber(v, 3) },
      { field: "revenueLast30d", headerName: "Выручка 30 дн.", type: "number", width: 170, valueFormatter: (v: number | null) => money.format(v) },
      { field: "growth30d", headerName: "Рост 30 дн.", type: "number", width: 130, valueFormatter: (v: number | null) => formatPercent(v, 1, true) },
      {
        field: "onSale",
        headerName: "Продажа",
        width: 130,
        renderCell: ({ value }) => (value ? <Chip size="small" color="primary" variant="outlined" label="На продаже" /> : "—"),
      },
    ],
    [money],
  );
  return (
    <Card>
      <CardContent>
        <Typography variant="h6">
          Стартапы сегмента {segment.number} «{segment.label}»
        </Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
          Упорядочены по близости к центру сегмента: первые — наиболее типичные представители.
        </Typography>
        {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      </CardContent>
      <DataGrid
        rows={data?.items ?? []}
        getRowId={(r) => r.slug}
        columns={columns}
        rowCount={data?.total ?? 0}
        loading={isFetching}
        paginationMode="server"
        paginationModel={pagination}
        onPaginationModelChange={setPagination}
        pageSizeOptions={[10, 25, 50, 100]}
        disableColumnSorting
        disableColumnFilter
        disableRowSelectionOnClick
        onRowClick={({ row }) => router.push(`/startups/view?slug=${encodeURIComponent(row.slug)}`)}
        autoHeight
        density="compact"
        sx={{ border: 0, "& .MuiDataGrid-row": { cursor: "pointer" } }}
      />
    </Card>
  );
}

function SegmentsView() {
  const money = useMoney();
  const router = useRouter();
  const params = useSearchParams();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["segments"], queryFn: analyticsApi.segments });
  const requested = Number(params.get("number")) || null;

  if (isLoading) return <Loading />;
  if (error) return <ErrorAlert error={error} onRetry={() => refetch()} />;
  if (!data) return null;
  if (!data.model || data.segments.length === 0) return <Alert severity="info">Нет активной версии модели сегментации.</Alert>;
  const selected = data.segments.find((s) => s.number === requested) ?? data.segments[0];

  return (
    <>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Кластеризация k-средних по выручке, росту, доле подписочной выручки и возрасту: n = {formatInteger(data.model.nObs)}, коэффициент силуэта ={" "}
        {formatNumber(data.model.silhouette, 3)}, версия модели от {formatDate(data.model.finishedAt)}. Выберите сегмент, чтобы увидеть его стартапы.
      </Typography>
      <Grid container spacing={2} sx={{ mb: 2 }}>
        {data.segments.map((s, i) => {
          const active = s.number === selected.number;
          const share = (100 * s.size) / Math.max(1, data.segments.reduce((a, b) => a + b.size, 0));
          return (
            <Grid key={s.number} size={{ xs: 12, md: 6, xl: 4 }}>
              <Card sx={{ borderColor: active ? "primary.main" : undefined, borderWidth: active ? 2 : 1 }}>
                <CardActionArea onClick={() => router.replace(`/segments?number=${s.number}`)}>
                  <CardContent>
                    <Stack direction="row" spacing={1} sx={{ alignItems: "center", mb: 1.5 }}>
                      <Box sx={{ width: 14, height: 14, borderRadius: "4px", bgcolor: SEGMENT_COLORS[i] ?? CHART.muted }} />
                      <Typography variant="h6">
                        {s.number}. {s.label}
                      </Typography>
                    </Stack>
                    <Box sx={{ height: 8, borderRadius: 4, bgcolor: CHART.grid, mb: 0.5, overflow: "hidden" }}>
                      <Box sx={{ width: `${share}%`, height: "100%", bgcolor: SEGMENT_COLORS[i] ?? CHART.muted }} />
                    </Box>
                    <Typography variant="caption" color="text.secondary">
                      {formatInteger(s.size)} стартапов · {formatPercent(share)} выборки
                    </Typography>
                    <Box sx={{ mt: 2 }}>
                      <MetricList
                        columns={2}
                        items={[
                          { label: "Выручка за 30 дней (центр)", value: money.format(s.centroidRevenueUsd) },
                          { label: "Рост за 30 дней (центр)", value: formatPercent(s.centroidGrowthPct, 1, true) },
                          { label: "Доля подписочной выручки", value: formatShare(s.centroidMrrShare) },
                          { label: "Возраст, лет", value: formatNumber(s.centroidAgeYears, 1) },
                        ]}
                      />
                    </Box>
                  </CardContent>
                </CardActionArea>
              </Card>
            </Grid>
          );
        })}
      </Grid>
      <SegmentMembers key={selected.number} segment={selected} />
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <PageHeader title="Сегменты стартапов" subtitle="Профили сегментов и их состав" />
      <Suspense fallback={<Loading />}>
        <SegmentsView />
      </Suspense>
    </RequireRole>
  );
}
