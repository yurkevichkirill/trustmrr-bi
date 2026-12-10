"use client";

import { Alert, Button, Card, CardContent, Chip, Grid, Stack, Tooltip, Typography } from "@mui/material";
import CloudSyncOutlined from "@mui/icons-material/CloudSyncOutlined";
import SyncOutlined from "@mui/icons-material/SyncOutlined";
import { DataGrid, type GridColDef, type GridPaginationModel } from "@mui/x-data-grid";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useMemo, useState } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { ConfirmDialog } from "@/components/common/ConfirmDialog";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert } from "@/components/common/QueryState";
import { adminApi } from "@/lib/api/endpoints";
import { errorMessage } from "@/lib/api/problem";
import type { SyncRun, SyncScope } from "@/lib/api/types";
import { formatDateTime, formatDuration, formatInteger } from "@/lib/format";
import { SYNC_SCOPE_LABELS, SYNC_STATUS_COLORS, SYNC_STATUS_LABELS, SYNC_TRIGGER_LABELS } from "@/lib/labels";
import { toast } from "@/store/toast";

const ACTIVE = new Set(["REQUESTED", "RUNNING"]);

function SyncPage() {
  const qc = useQueryClient();
  const [pagination, setPagination] = useState<GridPaginationModel>({ page: 0, pageSize: 10 });
  const [confirm, setConfirm] = useState<SyncScope | null>(null);
  const { data, isFetching, error, refetch, dataUpdatedAt } = useQuery({
    queryKey: ["sync-runs", pagination],
    queryFn: () => adminApi.syncRuns(pagination.page + 1, pagination.pageSize),
    placeholderData: keepPreviousData,
    // автообновление: часто, пока есть выполняющаяся синхронизация
    refetchInterval: (q) => (q.state.data?.items.some((r) => ACTIVE.has(r.status)) ? 3000 : 30000),
  });
  const running = data?.items.find((r) => ACTIVE.has(r.status));
  const start = useMutation({
    mutationFn: (scope: SyncScope) => adminApi.startSync(scope),
    onSuccess: (r) => {
      toast.success(`Синхронизация № ${r.id} запрошена (${SYNC_SCOPE_LABELS[r.scope]})`);
      setConfirm(null);
      qc.invalidateQueries({ queryKey: ["sync-runs"] });
    },
    onError: (e) => {
      toast.error(errorMessage(e));
      setConfirm(null);
    },
  });

  const columns = useMemo<GridColDef<SyncRun>[]>(
    () => [
      { field: "id", headerName: "№", width: 70 },
      { field: "status", headerName: "Статус", width: 140, renderCell: ({ row }) => <Chip size="small" color={SYNC_STATUS_COLORS[row.status]} variant={ACTIVE.has(row.status) ? "filled" : "outlined"} label={SYNC_STATUS_LABELS[row.status] ?? row.status} /> },
      { field: "scope", headerName: "Объём", width: 190, valueFormatter: (v: SyncScope) => SYNC_SCOPE_LABELS[v] ?? v },
      { field: "trigger", headerName: "Запуск", width: 130, valueFormatter: (v: keyof typeof SYNC_TRIGGER_LABELS) => SYNC_TRIGGER_LABELS[v] ?? v },
      { field: "requestedBy", headerName: "Инициатор", width: 180, valueFormatter: (v) => v ?? "Система" },
      { field: "requestedAt", headerName: "Запрошена", width: 150, valueFormatter: (v: string) => formatDateTime(v) },
      { field: "duration", headerName: "Длительность", width: 130, valueGetter: (_v, r) => formatDuration(r.startedAt, r.finishedAt) },
      { field: "recordsReceived", headerName: "Записей", type: "number", width: 100, valueFormatter: (v: number | null) => formatInteger(v) },
      { field: "lastPage", headerName: "Страниц", type: "number", width: 90, valueFormatter: (v: number | null) => formatInteger(v) },
      { field: "requestsMade", headerName: "Запросов к API", type: "number", width: 130, valueFormatter: (v: number | null) => formatInteger(v) },
      {
        field: "errorMessage",
        headerName: "Ошибка",
        flex: 1,
        minWidth: 160,
        renderCell: ({ value }) => (value ? <Tooltip title={value as string}><span>{value as string}</span></Tooltip> : "—"),
      },
    ],
    [],
  );

  return (
    <>
      <PageHeader title="Синхронизация данных" subtitle="Загрузка снимка рынка из API TrustMRR; после завершения пересчитываются модели и аномалии" />
      <Grid container spacing={2} sx={{ mb: 2 }}>
        <Grid size={{ xs: 12, md: 6 }}>
          <Card sx={{ height: "100%" }}>
            <CardContent>
              <Typography variant="h6">Выставленные на продажу</Typography>
              <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                Быстрое обновление листингов на продаже: цены, офферы, просмотры. Остальные стартапы берутся из предыдущего снимка.
              </Typography>
              <Button variant="contained" startIcon={<SyncOutlined />} onClick={() => setConfirm("ON_SALE")} disabled={!!running || start.isPending}>
                Запустить (ON_SALE)
              </Button>
            </CardContent>
          </Card>
        </Grid>
        <Grid size={{ xs: 12, md: 6 }}>
          <Card sx={{ height: "100%" }}>
            <CardContent>
              <Typography variant="h6">Полная синхронизация</Typography>
              <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
                Загрузка всех стартапов каталога. Занимает больше времени и расходует лимит запросов к API.
              </Typography>
              <Button variant="outlined" startIcon={<CloudSyncOutlined />} onClick={() => setConfirm("FULL")} disabled={!!running || start.isPending}>
                Запустить (FULL)
              </Button>
            </CardContent>
          </Card>
        </Grid>
      </Grid>
      {running && (
        <Alert severity="info" sx={{ mb: 2 }}>
          Синхронизация № {running.id} — {SYNC_STATUS_LABELS[running.status].toLowerCase()}. Таблица обновляется автоматически каждые 3 секунды.
        </Alert>
      )}
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      <Card>
        <CardContent sx={{ pb: 0 }}>
          <Stack direction="row" sx={{ justifyContent: "space-between", alignItems: "center" }}>
            <Typography variant="h6">История запусков</Typography>
            <Typography variant="caption" color="text.secondary">
              Обновлено: {dataUpdatedAt ? new Date(dataUpdatedAt).toLocaleTimeString("ru-RU") : "—"}
            </Typography>
          </Stack>
        </CardContent>
        <DataGrid
          rows={data?.items ?? []}
          columns={columns}
          rowCount={data?.total ?? 0}
          loading={isFetching && !data}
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
      </Card>
      <ConfirmDialog
        open={!!confirm}
        title="Запустить синхронизацию?"
        text={confirm === "FULL" ? "Полная синхронизация загрузит все стартапы каталога TrustMRR." : "Будут обновлены листинги, выставленные на продажу."}
        confirmLabel="Запустить"
        busy={start.isPending}
        onConfirm={() => confirm && start.mutate(confirm)}
        onClose={() => setConfirm(null)}
      />
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ADMIN">
      <SyncPage />
    </RequireRole>
  );
}
