"use client";

import { Alert, Box, Button, Link as MuiLink, Stack, TextField, Typography } from "@mui/material";
import { zodResolver } from "@hookform/resolvers/zod";
import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useState } from "react";
import { useForm } from "react-hook-form";
import { safeNext } from "@/components/auth/RequireRole";
import { AuthLayout } from "@/features/auth/AuthLayout";
import { applyServerErrors } from "@/features/auth/applyServerErrors";
import { authApi } from "@/lib/api/endpoints";
import { queryClient } from "@/lib/queryClient";
import { loginSchema, type LoginValues } from "@/lib/schemas/auth";
import { useSession } from "@/store/session";

function LoginForm() {
  const router = useRouter();
  const params = useSearchParams();
  const next = safeNext(params.get("next"));
  const status = useSession((s) => s.status);
  const endReason = useSession((s) => s.endReason);
  const [error, setError] = useState<string | null>(null);
  const form = useForm<LoginValues>({ resolver: zodResolver(loginSchema), defaultValues: { email: "", password: "" } });
  const { register, handleSubmit, formState } = form;

  useEffect(() => {
    if (status === "authenticated") router.replace(next);
  }, [status, next, router]);

  const onSubmit = handleSubmit(async (v) => {
    setError(null);
    try {
      const res = await authApi.login(v.email.trim(), v.password);
      queryClient.clear();
      useSession.getState().setSession(res.accessToken, res.user);
    } catch (e) {
      setError(applyServerErrors(e, form.setError, ["email", "password"]));
    }
  });

  return (
    <AuthLayout title="Вход" subtitle="Войдите, чтобы открыть аналитику рынка, аномалии и избранное.">
      {endReason === "expired" && !error && (
        <Alert severity="info" sx={{ mb: 2 }}>
          Сеанс истёк. Войдите снова.
        </Alert>
      )}
      {error && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {error}
        </Alert>
      )}
      <Box component="form" noValidate onSubmit={onSubmit}>
        <Stack spacing={2}>
          <TextField
            label="Email"
            type="email"
            autoComplete="email"
            autoFocus
            fullWidth
            size="medium"
            {...register("email")}
            error={!!formState.errors.email}
            helperText={formState.errors.email?.message}
          />
          <TextField
            label="Пароль"
            type="password"
            autoComplete="current-password"
            fullWidth
            size="medium"
            {...register("password")}
            error={!!formState.errors.password}
            helperText={formState.errors.password?.message}
          />
          <Button type="submit" variant="contained" size="large" disabled={formState.isSubmitting}>
            {formState.isSubmitting ? "Вход…" : "Войти"}
          </Button>
        </Stack>
      </Box>
      <Stack direction="row" sx={{ mt: 3, justifyContent: "space-between", flexWrap: "wrap", gap: 1 }}>
        <Typography variant="body2">
          Нет учётной записи?{" "}
          <MuiLink component={Link} href={`/register${next !== "/" ? `?next=${encodeURIComponent(next)}` : ""}`}>
            Зарегистрироваться
          </MuiLink>
        </Typography>
        <MuiLink component={Link} href="/" variant="body2">
          Каталог без входа
        </MuiLink>
      </Stack>
    </AuthLayout>
  );
}

export default function LoginPage() {
  return (
    <Suspense>
      <LoginForm />
    </Suspense>
  );
}
