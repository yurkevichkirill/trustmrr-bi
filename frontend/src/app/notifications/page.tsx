"use client";

import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  FormControlLabel,
  IconButton,
  List,
  ListItem,
  ListItemButton,
  ListItemIcon,
  ListItemText,
  Pagination,
  Stack,
  Switch,
  Tooltip,
  Typography,
} from "@mui/material";
import AddOutlined from "@mui/icons-material/AddOutlined";
import DeleteOutline from "@mui/icons-material/DeleteOutlineOutlined";
import DoneAllOutlined from "@mui/icons-material/DoneAllOutlined";
import EditOutlined from "@mui/icons-material/EditOutlined";
import FiberManualRecord from "@mui/icons-material/FiberManualRecord";
import MarkEmailReadOutlined from "@mui/icons-material/MarkEmailReadOutlined";
import { keepPreviousData, useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { ConfirmDialog } from "@/components/common/ConfirmDialog";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { SimpleTable } from "@/components/common/SimpleTable";
import { SUBSCRIPTIONS_KEY, SubscriptionDialog } from "@/features/SubscriptionDialog";
import { useCategories } from "@/hooks/useReference";
import { notificationApi } from "@/lib/api/endpoints";
import { errorMessage } from "@/lib/api/problem";
import type { Notification, Subscription } from "@/lib/api/types";
import { formatDateTime, formatInteger } from "@/lib/format";
import { ANOMALY_TYPE_LABELS, NOTIFICATION_KIND_LABELS } from "@/lib/labels";
import { toast } from "@/store/toast";

const PAGE_SIZE = 20;

function NotificationList() {
  const qc = useQueryClient();
  const router = useRouter();
  const [page, setPage] = useState(1);
  const [unreadOnly, setUnreadOnly] = useState(false);
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ["notifications", "list", page, unreadOnly],
    queryFn: () => notificationApi.list(page, PAGE_SIZE, unreadOnly),
    placeholderData: keepPreviousData,
  });
  const invalidate = () => qc.invalidateQueries({ queryKey: ["notifications"] });
  const read = useMutation({ mutationFn: notificationApi.read, onSuccess: invalidate, onError: (e) => toast.error(errorMessage(e)) });
  const readAll = useMutation({
    mutationFn: notificationApi.readAll,
    onSuccess: (r) => {
      invalidate();
      toast.success(r.updated ? `Отмечено прочитанными: ${formatInteger(r.updated)}` : "Непрочитанных уведомлений нет");
    },
    onError: (e) => toast.error(errorMessage(e)),
  });

  const open = (n: Notification) => {
    if (!n.readAt) read.mutate(n.id);
    if (n.anomalyId) router.push(`/anomalies/view?id=${n.anomalyId}`);
  };

  return (
    <Card>
      <CardContent>
        <Stack direction={{ xs: "column", sm: "row" }} sx={{ justifyContent: "space-between", alignItems: { sm: "center" }, gap: 1 }}>
          <Box>
            <Typography variant="h6">Уведомления</Typography>
            <Typography variant="body2" color="text.secondary">
              {data ? `Всего: ${formatInteger(data.total)}, непрочитанных: ${formatInteger(data.unread)}` : " "}
            </Typography>
          </Box>
          <Stack direction="row" spacing={1} sx={{ alignItems: "center" }}>
            <FormControlLabel control={<Switch checked={unreadOnly} onChange={(e) => { setUnreadOnly(e.target.checked); setPage(1); }} />} label="Только непрочитанные" />
            <Button startIcon={<DoneAllOutlined />} onClick={() => readAll.mutate()} disabled={readAll.isPending || !data?.unread}>
              Прочитать все
            </Button>
          </Stack>
        </Stack>
        {isLoading && <Loading minHeight={160} />}
        {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
        {data && data.items.length === 0 && (
          <Alert severity="info" sx={{ mt: 2 }}>
            Уведомлений нет. Они появляются, когда после синхронизации выявляются аномалии, подходящие под ваши подписки.
          </Alert>
        )}
        {data && data.items.length > 0 && (
          <List sx={{ mt: 1 }}>
            {data.items.map((n) => (
              <ListItem
                key={n.id}
                disablePadding
                secondaryAction={
                  !n.readAt && (
                    <Tooltip title="Отметить прочитанным">
                      <IconButton edge="end" onClick={() => read.mutate(n.id)}>
                        <MarkEmailReadOutlined fontSize="small" />
                      </IconButton>
                    </Tooltip>
                  )
                }
              >
                <ListItemButton onClick={() => open(n)} sx={{ borderRadius: 1 }}>
                  <ListItemIcon sx={{ minWidth: 28 }}>
                    {!n.readAt && <FiberManualRecord color="secondary" sx={{ fontSize: 12 }} titleAccess="Не прочитано" />}
                  </ListItemIcon>
                  <ListItemText
                    primary={n.title}
                    slotProps={{ primary: { sx: { fontWeight: n.readAt ? 400 : 600 } } }}
                    secondary={`${NOTIFICATION_KIND_LABELS[n.kind] ?? n.kind} · ${formatDateTime(n.createdAt)}${n.readAt ? ` · прочитано ${formatDateTime(n.readAt)}` : ""}`}
                  />
                </ListItemButton>
              </ListItem>
            ))}
          </List>
        )}
        {data && data.pages > 1 && <Pagination count={data.pages} page={page} onChange={(_, p) => setPage(p)} sx={{ mt: 1 }} />}
      </CardContent>
    </Card>
  );
}

function Subscriptions() {
  const qc = useQueryClient();
  const { data: categories } = useCategories();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: SUBSCRIPTIONS_KEY, queryFn: notificationApi.subscriptions });
  const [editing, setEditing] = useState<Subscription | "new" | null>(null);
  const [deleting, setDeleting] = useState<Subscription | null>(null);
  const del = useMutation({
    mutationFn: (id: number) => notificationApi.deleteSubscription(id),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: SUBSCRIPTIONS_KEY });
      toast.success("Подписка удалена");
      setDeleting(null);
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  const toggle = useMutation({
    mutationFn: (s: Subscription) =>
      notificationApi.updateSubscription(s.id, { anomalyType: s.anomalyType, category: s.category, watchlistOnly: s.watchlistOnly, isActive: !s.isActive }),
    onSuccess: () => qc.invalidateQueries({ queryKey: SUBSCRIPTIONS_KEY }),
    onError: (e) => toast.error(errorMessage(e)),
  });
  const catName = (code: string | null) => (code ? (categories?.find((c) => c.code === code)?.name ?? code) : "Любая");

  return (
    <Card>
      <CardContent>
        <Stack direction="row" sx={{ justifyContent: "space-between", alignItems: "center", mb: 1 }}>
          <Box>
            <Typography variant="h6">Подписки</Typography>
            <Typography variant="body2" color="text.secondary">
              О каких аномалиях сообщать
            </Typography>
          </Box>
          <Button variant="contained" startIcon={<AddOutlined />} onClick={() => setEditing("new")}>
            Добавить
          </Button>
        </Stack>
        {isLoading && <Loading minHeight={120} />}
        {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
        {data && data.length === 0 && <Alert severity="info">Подписок нет — уведомления не формируются.</Alert>}
        {data && data.length > 0 && (
          <SimpleTable
            rows={data}
            rowKey={(r) => r.id}
            columns={[
              { key: "type", header: "Тип аномалии", render: (r) => r.anomalyTypeName ?? ANOMALY_TYPE_LABELS[r.anomalyType] },
              { key: "cat", header: "Категория", render: (r) => r.categoryName ?? catName(r.category) },
              { key: "wl", header: "Избранное", render: (r) => (r.watchlistOnly ? "Только избранное" : "Все") },
              {
                key: "active",
                header: "Активна",
                render: (r) => <Switch size="small" checked={r.isActive} onChange={() => toggle.mutate(r)} slotProps={{ input: { "aria-label": "Активна" } }} />,
              },
              {
                key: "actions",
                header: "",
                align: "right",
                render: (r) => (
                  <>
                    <IconButton size="small" onClick={() => setEditing(r)} aria-label="Изменить">
                      <EditOutlined fontSize="small" />
                    </IconButton>
                    <IconButton size="small" onClick={() => setDeleting(r)} aria-label="Удалить">
                      <DeleteOutline fontSize="small" />
                    </IconButton>
                  </>
                ),
              },
            ]}
          />
        )}
        <Stack direction="row" spacing={1} sx={{ mt: 2 }}>
          <Chip size="small" variant="outlined" label="Канал: в приложении" />
        </Stack>
      </CardContent>
      {editing && <SubscriptionDialog subscription={editing === "new" ? null : editing} onClose={() => setEditing(null)} />}
      <ConfirmDialog
        open={!!deleting}
        title="Удалить подписку?"
        text="Уведомления по этой подписке больше не будут формироваться."
        confirmLabel="Удалить"
        danger
        busy={del.isPending}
        onConfirm={() => deleting && del.mutate(deleting.id)}
        onClose={() => setDeleting(null)}
      />
    </Card>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <PageHeader title="Уведомления" subtitle="Сообщения об аномалиях, деградации моделей и сбоях синхронизации; настройка подписок" />
      <Stack spacing={2}>
        <NotificationList />
        <Subscriptions />
      </Stack>
    </RequireRole>
  );
}
