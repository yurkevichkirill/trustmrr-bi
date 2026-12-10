"use client";

import { Badge, Box, Button, Divider, IconButton, List, ListItemButton, ListItemText, Popover, Tooltip, Typography } from "@mui/material";
import NotificationsOutlined from "@mui/icons-material/NotificationsOutlined";
import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useState } from "react";
import { notificationApi } from "@/lib/api/endpoints";
import { formatDateTime } from "@/lib/format";
import { NOTIFICATION_KIND_LABELS } from "@/lib/labels";

export const UNREAD_KEY = ["notifications", "unread"] as const;

/** Колокольчик в шапке: число непрочитанных уведомлений (опрос раз в минуту) и последние из них. */
export function NotificationBell() {
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const { data } = useQuery({
    queryKey: UNREAD_KEY,
    queryFn: () => notificationApi.list(1, 5, true),
    refetchInterval: 60_000,
    staleTime: 15_000,
  });
  const unread = data?.unread ?? 0;
  return (
    <>
      <Tooltip title={unread ? `Непрочитанных уведомлений: ${unread}` : "Уведомления"}>
        <IconButton color="inherit" onClick={(e) => setAnchor(e.currentTarget)} aria-label="Уведомления">
          <Badge badgeContent={unread} color="secondary" max={99}>
            <NotificationsOutlined />
          </Badge>
        </IconButton>
      </Tooltip>
      <Popover
        open={!!anchor}
        anchorEl={anchor}
        onClose={() => setAnchor(null)}
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
        transformOrigin={{ vertical: "top", horizontal: "right" }}
        slotProps={{ paper: { sx: { width: 360, maxWidth: "calc(100vw - 32px)" } } }}
      >
        <Box sx={{ px: 2, py: 1.5 }}>
          <Typography variant="subtitle1" sx={{ fontWeight: 600 }}>
            Уведомления
          </Typography>
          <Typography variant="body2" color="text.secondary">
            {unread ? `Непрочитанных: ${unread}` : "Новых уведомлений нет"}
          </Typography>
        </Box>
        <Divider />
        {data && data.items.length > 0 && (
          <List dense disablePadding>
            {data.items.map((n) => (
              <ListItemButton
                key={n.id}
                component={Link}
                href={n.anomalyId ? `/anomalies/view?id=${n.anomalyId}` : "/notifications"}
                onClick={() => setAnchor(null)}
              >
                <ListItemText
                  primary={n.title}
                  secondary={`${NOTIFICATION_KIND_LABELS[n.kind] ?? n.kind} · ${formatDateTime(n.createdAt)}`}
                />
              </ListItemButton>
            ))}
          </List>
        )}
        <Divider />
        <Box sx={{ p: 1, textAlign: "right" }}>
          <Button component={Link} href="/notifications" size="small" onClick={() => setAnchor(null)}>
            Все уведомления и подписки
          </Button>
        </Box>
      </Popover>
    </>
  );
}
