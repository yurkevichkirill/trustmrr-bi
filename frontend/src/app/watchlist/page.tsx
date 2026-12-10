"use client";

import { Alert, Button, Card, Chip, IconButton, Link as MuiLink, Tooltip } from "@mui/material";
import EditOutlined from "@mui/icons-material/EditOutlined";
import DeleteOutline from "@mui/icons-material/DeleteOutlineOutlined";
import { DataGrid, type GridColDef } from "@mui/x-data-grid";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useMemo, useState } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { ConfirmDialog } from "@/components/common/ConfirmDialog";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert } from "@/components/common/QueryState";
import { FairRatioChip } from "@/features/catalog/FairRatioChip";
import { WATCHLIST_KEY, WatchlistNoteDialog } from "@/features/startup/WatchlistButton";
import { useMoney } from "@/hooks/useReference";
import { watchlistApi } from "@/lib/api/endpoints";
import { errorMessage } from "@/lib/api/problem";
import type { WatchlistItem } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";
import { toast } from "@/store/toast";

function WatchlistPage() {
  const money = useMoney();
  const qc = useQueryClient();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: WATCHLIST_KEY, queryFn: watchlistApi.list });
  const [editing, setEditing] = useState<WatchlistItem | null>(null);
  const [removing, setRemoving] = useState<WatchlistItem | null>(null);
  const remove = useMutation({
    mutationFn: (slug: string) => watchlistApi.remove(slug),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: WATCHLIST_KEY });
      toast.success("Удалено из избранного");
      setRemoving(null);
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const columns = useMemo<GridColDef<WatchlistItem>[]>(
    () => [
      {
        field: "name",
        headerName: "Стартап",
        flex: 1,
        minWidth: 180,
        renderCell: ({ row }) => (
          <MuiLink component={Link} href={`/startups/view?slug=${encodeURIComponent(row.slug)}`}>
            {row.name}
          </MuiLink>
        ),
      },
      { field: "note", headerName: "Заметка", flex: 1.5, minWidth: 220, valueFormatter: (v) => v ?? "—" },
      { field: "revenueLast30d", headerName: "Выручка 30 дн.", type: "number", width: 160, valueFormatter: (v: number | null) => money.format(v) },
      { field: "askingPrice", headerName: "Цена", type: "number", width: 130, valueFormatter: (v: number | null) => money.format(v) },
      { field: "fairPrice", headerName: "Справедливая", type: "number", width: 160, valueFormatter: (v: number | null) => money.format(v) },
      {
        field: "ratio",
        headerName: "Цена / справедл.",
        width: 150,
        valueGetter: (_v, r) => (r.askingPrice && r.fairPrice ? r.askingPrice / r.fairPrice : null),
        renderCell: ({ value }) => <FairRatioChip ratio={value as number | null} />,
      },
      { field: "onSale", headerName: "Продажа", width: 120, renderCell: ({ value }) => (value ? <Chip size="small" color="primary" variant="outlined" label="На продаже" /> : "—") },
      { field: "addedAt", headerName: "Добавлен", width: 150, valueFormatter: (v: string) => formatDateTime(v) },
      {
        field: "actions",
        headerName: "",
        width: 100,
        sortable: false,
        renderCell: ({ row }) => (
          <>
            <Tooltip title="Изменить заметку">
              <IconButton size="small" onClick={() => setEditing(row)}>
                <EditOutlined fontSize="small" />
              </IconButton>
            </Tooltip>
            <Tooltip title="Удалить из избранного">
              <IconButton size="small" onClick={() => setRemoving(row)}>
                <DeleteOutline fontSize="small" />
              </IconButton>
            </Tooltip>
          </>
        ),
      },
    ],
    [money],
  );

  return (
    <>
      <PageHeader title="Избранное" subtitle="Отслеживаемые стартапы с заметками; по ним можно получать уведомления об аномалиях" />
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      {data && data.length === 0 && (
        <Alert severity="info" sx={{ mb: 2 }} action={<Button component={Link} href="/" color="inherit" size="small">Открыть каталог</Button>}>
          Список пуст. Добавляйте стартапы кнопкой «В избранное» в их карточках.
        </Alert>
      )}
      <Card>
        <DataGrid
          rows={data ?? []}
          getRowId={(r) => r.slug}
          columns={columns}
          loading={isLoading}
          pageSizeOptions={[25, 50, 100]}
          initialState={{ pagination: { paginationModel: { pageSize: 25 } } }}
          disableRowSelectionOnClick
          autoHeight
          density="compact"
          sx={{ border: 0 }}
        />
      </Card>
      {editing && (
        <WatchlistNoteDialog open slug={editing.slug} name={editing.name} initialNote={editing.note} exists onClose={() => setEditing(null)} />
      )}
      <ConfirmDialog
        open={!!removing}
        title="Удалить из избранного?"
        text={`Стартап «${removing?.name}» и заметка к нему будут удалены из избранного.`}
        confirmLabel="Удалить"
        danger
        busy={remove.isPending}
        onConfirm={() => removing && remove.mutate(removing.slug)}
        onClose={() => setRemoving(null)}
      />
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <WatchlistPage />
    </RequireRole>
  );
}
