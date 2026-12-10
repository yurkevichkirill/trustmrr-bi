"use client";

import { Alert, Box, Button } from "@mui/material";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, type ReactNode } from "react";
import { Loading } from "@/components/common/QueryState";
import type { Role } from "@/lib/api/types";
import { roleAllows, useSession } from "@/store/session";

/** Путь возврата после входа: только внутренние пути приложения. */
export function safeNext(next: string | null | undefined): string {
  return next && next.startsWith("/") && !next.startsWith("//") ? next : "/";
}

/**
 * Guard защищённого маршрута: гостя перенаправляет на страницу входа (с возвратом),
 * пользователю без нужной роли показывает «Недостаточно прав».
 */
export function RequireRole({ role, children }: { role: Role; children: ReactNode }) {
  const status = useSession((s) => s.status);
  const userRole = useSession((s) => s.user?.role);
  const router = useRouter();
  const pathname = usePathname();

  useEffect(() => {
    if (status === "guest") {
      const next = pathname + window.location.search;
      router.replace(`/login?next=${encodeURIComponent(next)}`);
    }
  }, [status, pathname, router]);

  if (status !== "authenticated") return <Loading label="Проверка доступа…" />;
  if (!roleAllows(userRole, role)) {
    return (
      <Box sx={{ maxWidth: 560 }}>
        <Alert
          severity="warning"
          action={
            <Button component={Link} href="/" color="inherit" size="small">
              В каталог
            </Button>
          }
        >
          Недостаточно прав: раздел доступен роли «{role === "ROLE_ADMIN" ? "Администратор" : "Аналитик"}».
        </Alert>
      </Box>
    );
  }
  return <>{children}</>;
}
