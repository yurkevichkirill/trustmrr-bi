"use client";

import {
  Alert,
  Box,
  Button,
  Card,
  CardContent,
  FormControlLabel,
  FormHelperText,
  Grid,
  Radio,
  RadioGroup,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useState } from "react";
import { Controller, useForm } from "react-hook-form";
import { RequireRole } from "@/components/auth/RequireRole";
import { BackButton } from "@/components/common/BackButton";
import { MetricList } from "@/components/common/MetricList";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { AnomalyStatusChip } from "@/features/anomalies";
import { applyServerErrors } from "@/features/auth/applyServerErrors";
import { FairRatioChip } from "@/features/catalog/FairRatioChip";
import { useMoney } from "@/hooks/useReference";
import { anomalyApi } from "@/lib/api/endpoints";
import { ApiError } from "@/lib/api/problem";
import type { AnomalyDetail } from "@/lib/api/types";
import { formatDateTime, formatNumber } from "@/lib/format";
import { ANOMALY_TYPE_LABELS } from "@/lib/labels";
import { anomalyReviewSchema, type AnomalyReviewValues } from "@/lib/schemas/forms";
import { toast } from "@/store/toast";

/** Форма решения по аномалии (UC-11): подтвердить или отклонить с комментарием. */
function ReviewForm({ a }: { a: AnomalyDetail }) {
  const qc = useQueryClient();
  const [error, setError] = useState<string | null>(null);
  const form = useForm<AnomalyReviewValues>({
    resolver: zodResolver(anomalyReviewSchema),
    defaultValues: { decision: undefined as unknown as AnomalyReviewValues["decision"], comment: "" },
  });
  const review = useMutation({
    mutationFn: (v: AnomalyReviewValues) => anomalyApi.review(a.id, v.decision, v.comment.trim() || null),
    onSuccess: (updated) => {
      qc.setQueryData(["anomaly", a.id], updated);
      qc.invalidateQueries({ queryKey: ["anomalies"] });
      qc.invalidateQueries({ queryKey: ["startup", a.slug] });
      toast.success(updated.status === "CONFIRMED" ? "Аномалия подтверждена" : "Аномалия отклонена");
    },
    onError: (e) => {
      if (e instanceof ApiError && e.status === 409) {
        // уже рассмотрена другим аналитиком — показываем актуальное состояние
        setError(`${e.title}. Данные обновлены.`);
        qc.invalidateQueries({ queryKey: ["anomaly", a.id] });
        return;
      }
      setError(applyServerErrors(e, form.setError, ["decision", "comment"]));
    },
  });
  const { control, register, handleSubmit, formState } = form;

  return (
    <Card>
      <CardContent>
        <Typography variant="h6" gutterBottom>
          Решение аналитика
        </Typography>
        {error && (
          <Alert severity="error" sx={{ mb: 2 }}>
            {error}
          </Alert>
        )}
        <Box component="form" noValidate onSubmit={handleSubmit((v) => { setError(null); review.mutate(v); })}>
          <Controller
            name="decision"
            control={control}
            render={({ field, fieldState }) => (
              <>
                <RadioGroup row {...field} value={field.value ?? ""}>
                  <FormControlLabel value="CONFIRM" control={<Radio />} label="Подтвердить" />
                  <FormControlLabel value="REJECT" control={<Radio />} label="Отклонить (ложное срабатывание)" />
                </RadioGroup>
                {fieldState.error && <FormHelperText error>{fieldState.error.message}</FormHelperText>}
              </>
            )}
          />
          <TextField
            label="Комментарий"
            multiline
            minRows={3}
            fullWidth
            sx={{ mt: 2 }}
            {...register("comment")}
            error={!!formState.errors.comment}
            helperText={formState.errors.comment?.message ?? "Обязателен при отклонении; до 1000 символов"}
          />
          <Button type="submit" variant="contained" sx={{ mt: 2 }} disabled={review.isPending}>
            {review.isPending ? "Сохранение…" : "Сохранить решение"}
          </Button>
        </Box>
      </CardContent>
    </Card>
  );
}

function AnomalyCard({ a }: { a: AnomalyDetail }) {
  const money = useMoney();
  const isModel = a.type === "OVERPRICED" || a.type === "UNDERPRICED";
  return (
    <>
      <BackButton fallback="/anomalies" />
      <Stack direction={{ xs: "column", sm: "row" }} spacing={2} sx={{ mb: 3, justifyContent: "space-between" }}>
        <Box>
          <Typography variant="h4" component="h1">
            Аномалия № {a.id}: {a.typeName || ANOMALY_TYPE_LABELS[a.type]}
          </Typography>
          <Stack direction="row" spacing={1} sx={{ mt: 1, alignItems: "center" }}>
            <AnomalyStatusChip status={a.status} />
            <Typography color="text.secondary">
              Стартап:{" "}
              <Link href={`/startups/view?slug=${encodeURIComponent(a.slug)}`}>{a.name}</Link>
              {a.category ? ` · ${a.category}` : ""}
            </Typography>
          </Stack>
        </Box>
      </Stack>
      <Grid container spacing={2}>
        <Grid size={{ xs: 12, lg: 7 }}>
          <Stack spacing={2}>
            <Card>
              <CardContent>
                <Typography variant="h6" gutterBottom>
                  {isModel ? "Отклонение от справедливой цены" : "Нарушенное правило"}
                </Typography>
                {isModel ? (
                  <MetricList
                    items={[
                      { label: "Цена продажи", value: money.format(a.askingPrice) },
                      { label: "Справедливая цена", value: money.format(a.fairPrice) },
                      { label: "Цена / справедливая", value: <FairRatioChip ratio={a.ratio} /> },
                      { label: "95 %-интервал прогноза", value: a.ciLow !== null ? `${money.format(a.ciLow)} — ${money.format(a.ciHigh)}` : "—" },
                      { label: "Выручка за 30 дней", value: money.format(a.revenueLast30d) },
                      { label: "Стандартизованный остаток", value: `${formatNumber(a.score, 2)} σ` },
                    ]}
                  />
                ) : (
                  <>
                    <Alert severity="warning" icon={false} sx={{ mb: 2 }}>
                      <strong>{a.ruleCode ?? "—"}</strong> — {a.ruleDescription ?? "описание отсутствует"}
                    </Alert>
                    <MetricList
                      items={[
                        { label: "Значение показателя", value: formatNumber(a.score, 2) },
                        { label: "Выручка за 30 дней", value: money.format(a.revenueLast30d) },
                        { label: "Цена продажи", value: money.format(a.askingPrice) },
                      ]}
                    />
                  </>
                )}
              </CardContent>
            </Card>
            <Card>
              <CardContent>
                <Typography variant="h6" gutterBottom>
                  История
                </Typography>
                <MetricList
                  items={[
                    { label: "Впервые обнаружена", value: formatDateTime(a.firstDetectedAt) },
                    { label: "Последнее обнаружение", value: formatDateTime(a.lastDetectedAt) },
                    { label: "Рассмотрена", value: formatDateTime(a.reviewedAt) },
                    { label: "Рассмотрел", value: a.reviewedBy ?? "—" },
                  ]}
                />
                {a.reviewComment && (
                  <Alert severity="info" icon={false} sx={{ mt: 2 }}>
                    Комментарий: {a.reviewComment}
                  </Alert>
                )}
              </CardContent>
            </Card>
          </Stack>
        </Grid>
        <Grid size={{ xs: 12, lg: 5 }}>
          {a.status === "NEW" ? (
            <ReviewForm a={a} />
          ) : (
            <Alert severity="success">Аномалия уже рассмотрена — решение изменить нельзя.</Alert>
          )}
        </Grid>
      </Grid>
    </>
  );
}

function AnomalyView() {
  const id = Number(useSearchParams().get("id"));
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ["anomaly", id],
    queryFn: () => anomalyApi.get(id),
    enabled: Number.isInteger(id) && id > 0,
  });
  if (!(Number.isInteger(id) && id > 0)) return <Alert severity="warning">Не указан номер аномалии (параметр id).</Alert>;
  if (isLoading) return <Loading />;
  if (error) return <ErrorAlert error={error} onRetry={() => refetch()} />;
  return data ? <AnomalyCard a={data} /> : null;
}

export default function Page() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <Suspense fallback={<Loading />}>
        <AnomalyView />
      </Suspense>
    </RequireRole>
  );
}
