"use client";

import { Box, CircularProgress, CssBaseline, Typography } from "@mui/material";
import { ThemeProvider } from "@mui/material/styles";
import { QueryClientProvider } from "@tanstack/react-query";
import { usePathname } from "next/navigation";
import { useEffect, type ReactNode } from "react";
import { AppShell } from "@/components/layout/AppShell";
import { Toaster } from "@/components/common/Toaster";
import { restoreSession } from "@/lib/api/client";
import { queryClient } from "@/lib/queryClient";
import { theme } from "@/lib/theme";
import { useMounted } from "@/lib/useMounted";
import { useSession } from "@/store/session";

function Splash({ label }: { label: string }) {
  return (
    <Box sx={{ minHeight: "100vh", display: "flex", alignItems: "center", justifyContent: "center", gap: 2 }}>
      <CircularProgress size={28} />
      <Typography color="text.secondary">{label}</Typography>
    </Box>
  );
}

const BARE_ROUTES = ["/login", "/register"];

/** Восстановление сессии при старте (тихий refresh по cookie) и выбор макета страницы. */
function SessionGate({ children }: { children: ReactNode }) {
  const status = useSession((s) => s.status);
  const pathname = usePathname();

  useEffect(() => {
    void restoreSession();
  }, []);

  if (status === "unknown") return <Splash label="Восстановление сеанса…" />;
  if (BARE_ROUTES.includes(pathname)) return <>{children}</>;
  return <AppShell>{children}</AppShell>;
}

/** Оболочка для статического HTML: без MUI/Emotion, чтобы разметка совпадала при гидратации. */
function StaticShell() {
  return (
    <div style={{ minHeight: "100vh", display: "flex", alignItems: "center", justifyContent: "center", font: "16px system-ui, sans-serif", color: "#5f6b7a" }}>
      Загрузка приложения…
    </div>
  );
}

/**
 * Провайдеры приложения: тема MUI (русская локализация), кэш TanStack Query, сессия.
 * Приложение рендерится только в браузере: при статическом экспорте HTML каждой страницы —
 * это оболочка с индикатором загрузки, а весь интерфейс строится на клиенте (SPA).
 * Стили Emotion при пререндеринге не создаются — иначе их встроенные <style> ломают гидратацию.
 */
export function AppProviders({ children }: { children: ReactNode }) {
  const mounted = useMounted();
  if (!mounted) return <StaticShell />;
  return (
    <ThemeProvider theme={theme}>
      <CssBaseline />
      <QueryClientProvider client={queryClient}>
        <SessionGate>{children}</SessionGate>
        <Toaster />
      </QueryClientProvider>
    </ThemeProvider>
  );
}
