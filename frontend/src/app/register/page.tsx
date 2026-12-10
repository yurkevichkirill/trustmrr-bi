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
import { registerSchema, type RegisterValues } from "@/lib/schemas/auth";
import { useSession } from "@/store/session";
import { toast } from "@/store/toast";

function RegisterForm() {
  const router = useRouter();
  const next = safeNext(useSearchParams().get("next"));
  const status = useSession((s) => s.status);
  const [error, setError] = useState<string | null>(null);
  const form = useForm<RegisterValues>({
    resolver: zodResolver(registerSchema),
    defaultValues: { email: "", fullName: "", password: "", confirm: "" },
    mode: "onTouched",
  });
  const { register, handleSubmit, formState } = form;

  useEffect(() => {
    if (status === "authenticated") router.replace(next);
  }, [status, next, router]);

  const onSubmit = handleSubmit(async (v) => {
    setError(null);
    try {
      await authApi.register(v.email.trim(), v.fullName.trim(), v.password);
    } catch (e) {
      setError(applyServerErrors(e, form.setError, ["email", "fullName", "password"]));
      return;
    }
    // Регистрация выдаёт роль аналитика; сразу выполняем вход с теми же данными.
    try {
      const res = await authApi.login(v.email.trim(), v.password);
      queryClient.clear();
      useSession.getState().setSession(res.accessToken, res.user);
      toast.success("Учётная запись создана. Добро пожаловать!");
    } catch {
      toast.success("Учётная запись создана. Войдите в систему.");
      router.replace("/login");
    }
  });

  const field = (name: keyof RegisterValues) => ({
    ...register(name),
    error: !!formState.errors[name],
    helperText: formState.errors[name]?.message,
    fullWidth: true,
    size: "medium" as const,
  });

  return (
    <AuthLayout title="Регистрация" subtitle="Новая учётная запись получает роль «Аналитик».">
      {error && (
        <Alert severity="error" sx={{ mb: 2 }}>
          {error}
        </Alert>
      )}
      <Box component="form" noValidate onSubmit={onSubmit}>
        <Stack spacing={2}>
          <TextField label="Email" type="email" autoComplete="email" autoFocus {...field("email")} />
          <TextField label="ФИО" autoComplete="name" {...field("fullName")} />
          <TextField
            label="Пароль"
            type="password"
            autoComplete="new-password"
            {...field("password")}
            helperText={formState.errors.password?.message ?? "Не менее 8 символов, буквы и цифры"}
          />
          <TextField label="Повторите пароль" type="password" autoComplete="new-password" {...field("confirm")} />
          <Button type="submit" variant="contained" size="large" disabled={formState.isSubmitting}>
            {formState.isSubmitting ? "Регистрация…" : "Зарегистрироваться"}
          </Button>
        </Stack>
      </Box>
      <Typography variant="body2" sx={{ mt: 3 }}>
        Уже есть учётная запись?{" "}
        <MuiLink component={Link} href="/login">
          Войти
        </MuiLink>
      </Typography>
    </AuthLayout>
  );
}

export default function RegisterPage() {
  return (
    <Suspense>
      <RegisterForm />
    </Suspense>
  );
}
