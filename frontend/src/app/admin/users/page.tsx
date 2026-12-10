"use client";

import { Card, CardContent, Chip, Grid, IconButton, InputAdornment, MenuItem, Select, TextField, Tooltip } from "@mui/material";
import BlockOutlined from "@mui/icons-material/BlockOutlined";
import DeleteOutline from "@mui/icons-material/DeleteOutlineOutlined";
import LockOpenOutlined from "@mui/icons-material/LockOpenOutlined";
import SearchOutlined from "@mui/icons-material/SearchOutlined";
import { DataGrid, type GridColDef, type GridPaginationModel } from "@mui/x-data-grid";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useDeferredValue, useMemo, useState } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { ConfirmDialog } from "@/components/common/ConfirmDialog";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert } from "@/components/common/QueryState";
import { adminApi } from "@/lib/api/endpoints";
import { ApiError, errorMessage } from "@/lib/api/problem";
import type { AdminUser, Role, UserStatus } from "@/lib/api/types";
import { formatDateTime, formatInteger } from "@/lib/format";
import { ROLE_LABELS, USER_STATUS_LABELS } from "@/lib/labels";
import { useSession } from "@/store/session";
import { toast } from "@/store/toast";

function UsersPage() {
  const qc = useQueryClient();
  const me = useSession((s) => s.user);
  const [q, setQ] = useState("");
  const [role, setRole] = useState<Role | "">("");
  const [status, setStatus] = useState<UserStatus | "">("");
  const [pagination, setPagination] = useState<GridPaginationModel>({ page: 0, pageSize: 25 });
  const [deleting, setDeleting] = useState<AdminUser | null>(null);
  const search = useDeferredValue(q.trim());

  const params = { q: search, role, status, page: pagination.page + 1, size: pagination.pageSize };
  const { data, isFetching, error, refetch } = useQuery({
    queryKey: ["admin-users", params],
    queryFn: () => adminApi.users(params),
    placeholderData: keepPreviousData,
  });

  const onError = (e: unknown) => {
    // 409 — нельзя понизить, заблокировать или удалить самого себя
    toast.error(e instanceof ApiError && e.status === 409 ? `Операция отклонена: ${e.title}` : errorMessage(e));
    qc.invalidateQueries({ queryKey: ["admin-users"] });
  };
  const update = useMutation({
    mutationFn: ({ id, body }: { id: number; body: { role?: Role; status?: UserStatus } }) => adminApi.updateUser(id, body),
    onSuccess: (u) => {
      qc.invalidateQueries({ queryKey: ["admin-users"] });
      toast.success(`Пользователь ${u.email}: роль «${ROLE_LABELS[u.role]}», статус «${USER_STATUS_LABELS[u.status]}»`);
    },
    onError,
  });
  const remove = useMutation({
    mutationFn: (id: number) => adminApi.deleteUser(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ["admin-users"] });
      toast.success("Пользователь удалён");
      setDeleting(null);
    },
    onError: (e) => {
      setDeleting(null);
      onError(e);
    },
  });

  const columns = useMemo<GridColDef<AdminUser>[]>(
    () => [
      { field: "id", headerName: "ID", width: 70 },
      { field: "fullName", headerName: "ФИО", flex: 1, minWidth: 180, valueGetter: (_v, r) => (r.id === me?.id ? `${r.fullName} (вы)` : r.fullName) },
      { field: "email", headerName: "Email", flex: 1, minWidth: 200 },
      {
        field: "role",
        headerName: "Роль",
        width: 190,
        renderCell: ({ row }) => (
          <Select
            size="small"
            variant="standard"
            value={row.role}
            onChange={(e) => update.mutate({ id: row.id, body: { role: e.target.value as Role } })}
            onClick={(e) => e.stopPropagation()}
            disableUnderline
            sx={{ fontSize: 14 }}
          >
            {Object.entries(ROLE_LABELS).map(([k, l]) => (
              <MenuItem key={k} value={k}>
                {l}
              </MenuItem>
            ))}
          </Select>
        ),
      },
      {
        field: "status",
        headerName: "Статус",
        width: 140,
        renderCell: ({ row }) => <Chip size="small" color={row.status === "ACTIVE" ? "success" : "default"} variant="outlined" label={USER_STATUS_LABELS[row.status]} />,
      },
      { field: "createdAt", headerName: "Зарегистрирован", width: 160, valueFormatter: (v: string) => formatDateTime(v) },
      {
        field: "actions",
        headerName: "Действия",
        width: 110,
        renderCell: ({ row }) => (
          <>
            {row.status === "ACTIVE" ? (
              <Tooltip title="Заблокировать (завершит все сеансы)">
                <IconButton size="small" onClick={() => update.mutate({ id: row.id, body: { status: "BLOCKED" } })}>
                  <BlockOutlined fontSize="small" />
                </IconButton>
              </Tooltip>
            ) : (
              <Tooltip title="Разблокировать">
                <IconButton size="small" onClick={() => update.mutate({ id: row.id, body: { status: "ACTIVE" } })}>
                  <LockOpenOutlined fontSize="small" />
                </IconButton>
              </Tooltip>
            )}
            <Tooltip title={row.id === me?.id ? "Нельзя удалить самого себя" : "Удалить"}>
              <span>
                <IconButton size="small" disabled={row.id === me?.id} onClick={() => setDeleting(row)}>
                  <DeleteOutline fontSize="small" />
                </IconButton>
              </span>
            </Tooltip>
          </>
        ),
      },
    ],
    [me?.id, update],
  );

  return (
    <>
      <PageHeader title="Пользователи" subtitle={data ? `Всего: ${formatInteger(data.total)}` : "Учётные записи и роли"} />
      <Card sx={{ mb: 2 }}>
        <CardContent>
          <Grid container spacing={2}>
            <Grid size={{ xs: 12, md: 6 }}>
              <TextField
                label="Поиск по email или ФИО"
                fullWidth
                value={q}
                onChange={(e) => {
                  setQ(e.target.value);
                  setPagination((p) => ({ ...p, page: 0 }));
                }}
                slotProps={{ input: { startAdornment: <InputAdornment position="start"><SearchOutlined fontSize="small" /></InputAdornment> }, htmlInput: { maxLength: 100 } }}
              />
            </Grid>
            <Grid size={{ xs: 6, md: 3 }}>
              <TextField select label="Роль" fullWidth value={role} onChange={(e) => { setRole(e.target.value as Role | ""); setPagination((p) => ({ ...p, page: 0 })); }}>
                <MenuItem value="">Все роли</MenuItem>
                {Object.entries(ROLE_LABELS).map(([k, l]) => (
                  <MenuItem key={k} value={k}>
                    {l}
                  </MenuItem>
                ))}
              </TextField>
            </Grid>
            <Grid size={{ xs: 6, md: 3 }}>
              <TextField select label="Статус" fullWidth value={status} onChange={(e) => { setStatus(e.target.value as UserStatus | ""); setPagination((p) => ({ ...p, page: 0 })); }}>
                <MenuItem value="">Все статусы</MenuItem>
                {Object.entries(USER_STATUS_LABELS).map(([k, l]) => (
                  <MenuItem key={k} value={k}>
                    {l}
                  </MenuItem>
                ))}
              </TextField>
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
          paginationModel={pagination}
          onPaginationModelChange={setPagination}
          pageSizeOptions={[10, 25, 50, 100]}
          disableColumnSorting
          disableColumnFilter
          disableRowSelectionOnClick
          autoHeight
          density="compact"
          sx={{ border: 0 }}
        />
      </Card>
      <ConfirmDialog
        open={!!deleting}
        title="Удалить пользователя?"
        text={`Учётная запись ${deleting?.email} будет удалена вместе с избранным и подписками. Действие необратимо.`}
        confirmLabel="Удалить"
        danger
        busy={remove.isPending}
        onConfirm={() => deleting && remove.mutate(deleting.id)}
        onClose={() => setDeleting(null)}
      />
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ADMIN">
      <UsersPage />
    </RequireRole>
  );
}
