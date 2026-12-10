"use client";

import { Button, Card, CardContent, Grid, Link as MuiLink, MenuItem, TextField, Tooltip } from "@mui/material";
import FilterAltOffOutlined from "@mui/icons-material/FilterAltOffOutlined";
import { DataGrid, type GridColDef } from "@mui/x-data-grid";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert } from "@/components/common/QueryState";
import { AnomalyStatusChip } from "@/features/anomalies";
import { FairRatioChip } from "@/features/catalog/FairRatioChip";
import { useCategories, useMoney } from "@/hooks/useReference";
import { anomalyApi, type AnomalyFilterParams } from "@/lib/api/endpoints";
import type { AnomalyRow } from "@/lib/api/types";
import { formatDate, formatInteger, formatNumber } from "@/lib/format";
import { ANOMALY_STATUS_LABELS, ANOMALY_TYPE_LABELS, ANOMALY_TYPE_SHORT } from "@/lib/labels";
import { useAnomalyList } from "@/store/anomalies";

const SORTS: Record<string, AnomalyFilterParams["sort"]> = { score: "score", lastDetectedAt: "detected", ratio: "ratio" };

function AnomaliesPage() {
  const router = useRouter();
  const money = useMoney();
  const { data: categories } = useCategories();
  const { filters, pagination, sort, setFilter, reset, setPagination, setSort } = useAnomalyList();

  const params: AnomalyFilterParams = {
    ...filters,
    sort: (sort[0] && SORTS[sort[0].field]) || "score",
    order: sort[0]?.sort ?? "desc",
    page: pagination.page + 1,
    size: pagination.pageSize,
  };
  const { data, isFetching, error, refetch } = useQuery({
    queryKey: ["anomalies", params],
    queryFn: () => anomalyApi.list(params),
    placeholderData: keepPreviousData,
  });

  const columns = useMemo<GridColDef<AnomalyRow>[]>(
    () => [
      { field: "id", headerName: "№", width: 56, sortable: false },
      {
        field: "name",
        headerName: "Стартап",
        flex: 1,
        minWidth: 140,
        sortable: false,
        renderCell: ({ row }) => (
          <MuiLink component={Link} href={`/startups/view?slug=${encodeURIComponent(row.slug)}`} onClick={(e) => e.stopPropagation()}>
            {row.name}
          </MuiLink>
        ),
      },
      { field: "category", headerName: "Категория", width: 130, sortable: false, valueFormatter: (v) => v ?? "—" },
      { field: "type", headerName: "Тип", width: 125, sortable: false, valueGetter: (_v, row) => ANOMALY_TYPE_SHORT[row.type] ?? row.typeName, renderCell: ({ row, value }) => <Tooltip title={row.typeName || ANOMALY_TYPE_LABELS[row.type]}><span>{value as string}</span></Tooltip> },
      { field: "status", headerName: "Статус", width: 120, sortable: false, renderCell: ({ row }) => <AnomalyStatusChip status={row.status} /> },
      {
        field: "score",
        headerName: "Сила",
        type: "number",
        width: 90,
        valueFormatter: (v: number | null) => formatNumber(v, 2),
        description: "Стандартизованный остаток модели (в σ) или значение показателя для правил целостности",
      },
      { field: "askingPrice", headerName: "Цена", type: "number", width: 110, sortable: false, valueFormatter: (v: number | null) => money.format(v) },
      { field: "fairPrice", headerName: "Справедл.", description: "Справедливая цена", type: "number", width: 110, sortable: false, valueFormatter: (v: number | null) => money.format(v) },
      { field: "ratio", headerName: "Цена / справедл.", width: 140, renderCell: ({ row }) => <FairRatioChip ratio={row.ratio} /> },
      { field: "lastDetectedAt", headerName: "Обнаружена", width: 112, valueFormatter: (v: string) => formatDate(v) },
    ],
    [money],
  );

  const select = (key: "type" | "status" | "category", label: string, options: [string, string][]) => (
    <TextField select fullWidth label={label} value={filters[key]} onChange={(e) => setFilter(key, e.target.value)}>
      {options.map(([v, l]) => (
        <MenuItem key={v} value={v}>
          {l}
        </MenuItem>
      ))}
    </TextField>
  );

  return (
    <>
      <PageHeader
        title="Аномалии"
        subtitle={data ? `Найдено: ${formatInteger(data.total)}. Переоценка и недооценка — по модели справедливой цены, прочие — по правилам целостности.` : "Реестр выявленных аномалий"}
      />
      <Card sx={{ mb: 2 }}>
        <CardContent>
          <Grid container spacing={2} sx={{ alignItems: "center" }}>
            <Grid size={{ xs: 12, sm: 6, md: 3 }}>{select("type", "Тип аномалии", [["", "Все типы"], ...Object.entries(ANOMALY_TYPE_LABELS)])}</Grid>
            <Grid size={{ xs: 12, sm: 6, md: 3 }}>{select("status", "Статус", [["", "Все статусы"], ...Object.entries(ANOMALY_STATUS_LABELS)])}</Grid>
            <Grid size={{ xs: 12, sm: 6, md: 3 }}>
              {select("category", "Категория", [["", "Все категории"], ...(categories ?? []).map((c): [string, string] => [c.code, c.name])])}
            </Grid>
            <Grid size={{ xs: 12, sm: 6, md: 3 }}>
              <Button startIcon={<FilterAltOffOutlined />} onClick={reset}>
                Сбросить фильтры
              </Button>
            </Grid>
          </Grid>
        </CardContent>
      </Card>
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      <Card>
        <DataGrid
          rows={data?.items ?? []}
          columns={columns}
          rowCount={data?.total ?? 0}
          loading={isFetching}
          paginationMode="server"
          sortingMode="server"
          disableColumnFilter
          paginationModel={pagination}
          onPaginationModelChange={setPagination}
          sortModel={sort}
          onSortModelChange={(m) => setSort(m.length ? m : [{ field: "score", sort: "desc" }])}
          sortingOrder={["desc", "asc"]}
          pageSizeOptions={[10, 25, 50, 100]}
          disableRowSelectionOnClick
          onRowClick={({ row }) => router.push(`/anomalies/view?id=${row.id}`)}
          autoHeight
          density="compact"
          sx={{ border: 0, "& .MuiDataGrid-row": { cursor: "pointer" } }}
        />
      </Card>
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <AnomaliesPage />
    </RequireRole>
  );
}
