"use client";

import {
  AppBar,
  Box,
  Divider,
  Drawer,
  IconButton,
  List,
  ListItemButton,
  ListItemIcon,
  ListItemText,
  ListSubheader,
  Toolbar,
  Typography,
  useMediaQuery,
} from "@mui/material";
import { useTheme } from "@mui/material/styles";
import MenuIcon from "@mui/icons-material/Menu";
import QueryStatsOutlined from "@mui/icons-material/QueryStatsOutlined";
import Link from "next/link";
import { usePathname } from "next/navigation";
import { useState, type ReactNode } from "react";
import { roleAllows, useSession } from "@/store/session";
import { usePreferences } from "@/store/preferences";
import { CurrencySwitch } from "./CurrencySwitch";
import { NotificationBell } from "./NotificationBell";
import { UserMenu } from "./UserMenu";
import { isActive, NAV } from "./navigation";

const DRAWER_WIDTH = 248;

function NavList({ onNavigate }: { onNavigate?: () => void }) {
  const pathname = usePathname();
  const status = useSession((s) => s.status);
  const role = useSession((s) => s.user?.role);
  const sections = NAV.filter((s) =>
    s.role === undefined ? true : s.role === null ? status !== "authenticated" : roleAllows(role, s.role),
  );
  return (
    <Box component="nav" aria-label="Основное меню">
      {sections.map((section, i) => (
        <List
          key={i}
          dense
          subheader={
            section.title ? (
              <ListSubheader component="div" sx={{ lineHeight: "32px", bgcolor: "transparent", fontWeight: 600 }}>
                {section.title}
              </ListSubheader>
            ) : undefined
          }
        >
          {section.items.map((item) => {
            const Icon = item.icon;
            const active = isActive(pathname, item.href);
            return (
              <ListItemButton
                key={item.href}
                component={Link}
                href={item.href}
                selected={active}
                onClick={onNavigate}
                sx={{ mx: 1, borderRadius: 1.5, "&.Mui-selected": { bgcolor: "rgba(42,120,214,0.12)", color: "primary.main" } }}
              >
                <ListItemIcon sx={{ minWidth: 36, color: active ? "primary.main" : undefined }}>
                  <Icon fontSize="small" />
                </ListItemIcon>
                <ListItemText primary={item.label} />
              </ListItemButton>
            );
          })}
        </List>
      ))}
    </Box>
  );
}

/** Общий макет: шапка (валюта, уведомления, пользователь) и боковое меню по ролям. */
export function AppShell({ children }: { children: ReactNode }) {
  const theme = useTheme();
  const desktop = useMediaQuery(theme.breakpoints.up("md"), { noSsr: true });
  const drawerOpen = usePreferences((s) => s.drawerOpen);
  const toggleDrawer = usePreferences((s) => s.toggleDrawer);
  const [mobileOpen, setMobileOpen] = useState(false);
  const authed = useSession((s) => s.status === "authenticated");
  const permanentOpen = desktop && drawerOpen;

  return (
    <Box sx={{ display: "flex", minHeight: "100vh" }}>
      <AppBar position="fixed" sx={{ zIndex: (t) => t.zIndex.drawer + 1 }}>
        <Toolbar sx={{ gap: 1.5 }}>
          <IconButton color="inherit" edge="start" onClick={() => (desktop ? toggleDrawer() : setMobileOpen(true))} aria-label="Меню">
            <MenuIcon />
          </IconButton>
          <QueryStatsOutlined sx={{ display: { xs: "none", sm: "block" } }} />
          <Typography variant="h6" component={Link} href="/" noWrap sx={{ color: "inherit", textDecoration: "none", flexGrow: 1, minWidth: 0 }}>
            TrustMRR BI
            <Typography component="span" sx={{ display: { xs: "none", lg: "inline" }, ml: 1.5, opacity: 0.8, fontSize: 14 }}>
              анализ рынка стартапов с верифицированной выручкой
            </Typography>
          </Typography>
          <CurrencySwitch />
          {authed && <NotificationBell />}
          <UserMenu />
        </Toolbar>
      </AppBar>

      {desktop ? (
        <Drawer
          variant="persistent"
          open={drawerOpen}
          sx={{
            width: drawerOpen ? DRAWER_WIDTH : 0,
            flexShrink: 0,
            transition: "width 200ms",
            "& .MuiDrawer-paper": { width: DRAWER_WIDTH, boxSizing: "border-box" },
          }}
        >
          <Toolbar />
          <NavList />
        </Drawer>
      ) : (
        <Drawer variant="temporary" open={mobileOpen} onClose={() => setMobileOpen(false)} sx={{ "& .MuiDrawer-paper": { width: DRAWER_WIDTH } }}>
          <Toolbar>
            <Typography variant="h6">TrustMRR BI</Typography>
          </Toolbar>
          <Divider />
          <NavList onNavigate={() => setMobileOpen(false)} />
        </Drawer>
      )}

      <Box component="main" sx={{ flexGrow: 1, minWidth: 0, p: { xs: 2, md: 3 }, width: permanentOpen ? `calc(100% - ${DRAWER_WIDTH}px)` : "100%" }}>
        <Toolbar />
        {children}
      </Box>
    </Box>
  );
}
