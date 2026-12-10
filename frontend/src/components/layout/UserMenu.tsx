"use client";

import { Avatar, Box, Button, Divider, IconButton, ListItemIcon, Menu, MenuItem, Tooltip, Typography } from "@mui/material";
import LogoutOutlined from "@mui/icons-material/LogoutOutlined";
import LoginOutlined from "@mui/icons-material/LoginOutlined";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { authApi } from "@/lib/api/endpoints";
import { ROLE_LABELS } from "@/lib/labels";
import { queryClient } from "@/lib/queryClient";
import { useSession } from "@/store/session";

function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0]?.toUpperCase())
    .join("");
}

/** Выход: отзыв refresh-токена на backend, очистка сессии и кэша запросов. */
export async function logout() {
  await authApi.logout();
  useSession.getState().clear("logout");
  queryClient.clear();
}

export function UserMenu() {
  const user = useSession((s) => s.user);
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const router = useRouter();

  if (!user) {
    return (
      <Button component={Link} href="/login" color="inherit" variant="outlined" startIcon={<LoginOutlined />} sx={{ borderColor: "rgba(255,255,255,0.5)" }}>
        Войти
      </Button>
    );
  }
  return (
    <>
      <Tooltip title={`${user.fullName} (${ROLE_LABELS[user.role]})`}>
        <IconButton onClick={(e) => setAnchor(e.currentTarget)} aria-label="Меню пользователя" sx={{ p: 0.5 }}>
          <Avatar sx={{ width: 34, height: 34, bgcolor: "secondary.main", fontSize: 15 }}>{initials(user.fullName)}</Avatar>
        </IconButton>
      </Tooltip>
      <Menu anchorEl={anchor} open={!!anchor} onClose={() => setAnchor(null)} anchorOrigin={{ vertical: "bottom", horizontal: "right" }} transformOrigin={{ vertical: "top", horizontal: "right" }}>
        <Box sx={{ px: 2, py: 1, minWidth: 240 }}>
          <Typography sx={{ fontWeight: 600 }}>{user.fullName}</Typography>
          <Typography variant="body2" color="text.secondary">
            {user.email}
          </Typography>
          <Typography variant="caption" color="text.secondary">
            Роль: {ROLE_LABELS[user.role]}
          </Typography>
        </Box>
        <Divider />
        <MenuItem
          onClick={async () => {
            setAnchor(null);
            await logout();
            router.replace("/login");
          }}
        >
          <ListItemIcon>
            <LogoutOutlined fontSize="small" />
          </ListItemIcon>
          Выйти
        </MenuItem>
      </Menu>
    </>
  );
}
