"use client";

import { Alert, Box, Button, Card, CardContent, Chip, Grid, Stack, Switch, TextField, Typography } from "@mui/material";
import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { RequireRole } from "@/components/auth/RequireRole";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { SimpleTable } from "@/components/common/SimpleTable";
import { applyServerErrors } from "@/features/auth/applyServerErrors";
import { adminApi, analyticsApi } from "@/lib/api/endpoints";
import { errorMessage } from "@/lib/api/problem";
import type { AnalyticModel, IntegrityRule } from "@/lib/api/types";
import { formatDateTime } from "@/lib/format";
import { ANOMALY_TYPE_LABELS, RULE_ACTION_LABELS } from "@/lib/labels";
import { modelParamsSchema, toModelParams, type ModelParamsValues } from "@/lib/schemas/forms";
import { toast } from "@/store/toast";

const str = (v: number | null | undefined) => (v === null || v === undefined ? "" : String(v).replace(".", ","));

/** Форма параметров модели (UC-18); новые значения применяются при следующем пересчёте. */
function ModelParamsForm({ m }: { m: AnalyticModel }) {
  const qc = useQueryClient();
  const [error, setError] = useState<string | null>(null);
  const segments = m.code === "SEGMENTS";
  const form = useForm<ModelParamsValues>({
    resolver: zodResolver(modelParamsSchema),
    defaultValues: {
      minRevenueUsd: str(m.minRevenueUsd),
      anomalyKSigma: str(m.anomalyKSigma),
      minR2: str(m.minR2),
      growthClipLowPct: str(m.growthClipLowPct),
      growthClipHighPct: str(m.growthClipHighPct),
      clusterCount: str(m.clusterCount),
      withClusters: segments,
    },
  });
  const { register, handleSubmit, formState } = form;
  const save = useMutation({
    mutationFn: (v: ModelParamsValues) => adminApi.updateModel(m.code, toModelParams(v)),
    onSuccess: () => {
      toast.success(`Параметры модели «${m.name}» сохранены; применятся при следующем пересчёте`);
      qc.invalidateQueries({ queryKey: ["models"] });
      form.reset(form.getValues());
    },
    onError: (e) => setError(applyServerErrors(e, form.setError, ["minRevenueUsd", "anomalyKSigma", "minR2", "growthClipLowPct", "growthClipHighPct", "clusterCount"])),
  });
  const field = (name: Exclude<keyof ModelParamsValues, "withClusters">, label: string, helper: string) => (
    <TextField label={label} fullWidth inputMode="decimal" {...register(name)} error={!!formState.errors[name]} helperText={formState.errors[name]?.message ?? helper} />
  );
  return (
    <Card sx={{ height: "100%" }}>
      <CardContent>
        <Typography variant="h6">{m.name}</Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
          Код {m.code}, метод {m.method}. Изменены {formatDateTime(m.updatedAt)}.
        </Typography>
        {error && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {error}
          </Alert>
        )}
        <Box component="form" noValidate onSubmit={handleSubmit((v) => { setError(null); save.mutate(v); })}>
          <Grid container spacing={2}>
            <Grid size={{ xs: 12, sm: 6 }}>{field("minRevenueUsd", "Мин. выручка за 30 дней, долл.", "0 — 100 000")}</Grid>
            <Grid size={{ xs: 12, sm: 6 }}>{field("anomalyKSigma", "Порог аномалии, k·σ", "1 — 5")}</Grid>
            <Grid size={{ xs: 12, sm: 6 }}>{field("minR2", "Мин. R² для активации", "0 — 1")}</Grid>
            {segments && <Grid size={{ xs: 12, sm: 6 }}>{field("clusterCount", "Число кластеров k", "2 — 10")}</Grid>}
            <Grid size={{ xs: 12, sm: 6 }}>{field("growthClipLowPct", "Нижний процентиль роста, %", "Усечение выбросов: 0 — 50")}</Grid>
            <Grid size={{ xs: 12, sm: 6 }}>{field("growthClipHighPct", "Верхний процентиль роста, %", "50 — 100")}</Grid>
          </Grid>
          <Stack direction="row" spacing={1} sx={{ mt: 2 }}>
            <Button type="submit" variant="contained" disabled={save.isPending || !formState.isDirty}>
              Сохранить
            </Button>
            <Button onClick={() => form.reset()} disabled={!formState.isDirty}>
              Отменить изменения
            </Button>
          </Stack>
        </Box>
      </CardContent>
    </Card>
  );
}

function IntegrityRules() {
  const qc = useQueryClient();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["integrity-rules"], queryFn: adminApi.rules });
  const toggle = useMutation({
    mutationFn: (r: IntegrityRule) => adminApi.toggleRule(r.code, !r.isEnabled),
    onSuccess: (r) => {
      qc.setQueryData<IntegrityRule[]>(["integrity-rules"], (old) => old?.map((x) => (x.code === r.code ? { ...x, isEnabled: r.isEnabled } : x)));
      toast.success(`Правило ${r.code} ${r.isEnabled ? "включено" : "выключено"}`);
    },
    onError: (e) => toast.error(errorMessage(e)),
  });
  return (
    <Card>
      <CardContent>
        <Typography variant="h6">Правила целостности данных</Typography>
        <Typography variant="body2" color="text.secondary" sx={{ mb: 1 }}>
          Проверки каждого снимка при синхронизации. Выключенное правило не помечает записи и не влияет на модели со следующей синхронизации.
        </Typography>
        {isLoading && <Loading minHeight={160} />}
        {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
        {data && (
          <SimpleTable
            rows={data}
            rowKey={(r) => r.code}
            columns={[
              { key: "code", header: "Код", render: (r) => <strong>{r.code}</strong> },
              { key: "desc", header: "Описание", render: (r) => r.description },
              { key: "action", header: "Действие", render: (r) => <Chip size="small" variant="outlined" label={RULE_ACTION_LABELS[r.action] ?? r.action} /> },
              { key: "type", header: "Аномалия", render: (r) => (r.anomalyType ? ANOMALY_TYPE_LABELS[r.anomalyType] : "—") },
              {
                key: "on",
                header: "Включено",
                align: "center",
                render: (r) => (
                  <Switch
                    checked={r.isEnabled}
                    disabled={toggle.isPending && toggle.variables?.code === r.code}
                    onChange={() => toggle.mutate(r)}
                    slotProps={{ input: { "aria-label": `Правило ${r.code}` } }}
                  />
                ),
              },
            ]}
          />
        )}
      </CardContent>
    </Card>
  );
}

function AdminModelsPage() {
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["models"], queryFn: analyticsApi.models });
  return (
    <>
      <PageHeader title="Модели и правила" subtitle="Параметры аналитических моделей и правила целостности данных" />
      {isLoading && <Loading />}
      {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
      <Grid container spacing={2} sx={{ mb: 2 }}>
        {data?.map((m) => (
          <Grid key={m.code} size={{ xs: 12, lg: 6 }}>
            <ModelParamsForm m={m} />
          </Grid>
        ))}
      </Grid>
      <IntegrityRules />
    </>
  );
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ADMIN">
      <AdminModelsPage />
    </RequireRole>
  );
}
