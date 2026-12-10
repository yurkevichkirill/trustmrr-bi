"use client";

import { Alert, Button, Dialog, DialogActions, DialogContent, DialogTitle, FormControlLabel, MenuItem, Stack, Switch, TextField } from "@mui/material";
import { zodResolver } from "@hookform/resolvers/zod";
import { useMutation, useQueryClient } from "@tanstack/react-query";
import { useState } from "react";
import { Controller, useForm } from "react-hook-form";
import { applyServerErrors } from "@/features/auth/applyServerErrors";
import { useCategories } from "@/hooks/useReference";
import { notificationApi } from "@/lib/api/endpoints";
import type { AnomalyType, Subscription } from "@/lib/api/types";
import { ANOMALY_TYPE_LABELS } from "@/lib/labels";
import { subscriptionSchema, type SubscriptionValues } from "@/lib/schemas/forms";
import { toast } from "@/store/toast";

export const SUBSCRIPTIONS_KEY = ["subscriptions"] as const;

/** Создание и изменение подписки на уведомления об аномалиях (UC-14). */
export function SubscriptionDialog({ subscription, onClose }: { subscription: Subscription | null; onClose: () => void }) {
  const qc = useQueryClient();
  const { data: categories } = useCategories();
  const [error, setError] = useState<string | null>(null);
  const form = useForm<SubscriptionValues>({
    resolver: zodResolver(subscriptionSchema),
    defaultValues: {
      anomalyType: subscription?.anomalyType ?? "OVERPRICED",
      category: subscription?.category ?? "",
      watchlistOnly: subscription?.watchlistOnly ?? false,
      isActive: subscription?.isActive ?? true,
    },
  });
  const save = useMutation({
    mutationFn: (v: SubscriptionValues) => {
      const body = { anomalyType: v.anomalyType as AnomalyType, category: v.category || null, watchlistOnly: v.watchlistOnly, isActive: v.isActive };
      return subscription ? notificationApi.updateSubscription(subscription.id, body) : notificationApi.createSubscription(body);
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: SUBSCRIPTIONS_KEY });
      toast.success(subscription ? "Подписка изменена" : "Подписка создана");
      onClose();
    },
    onError: (e) => setError(applyServerErrors(e, form.setError, ["anomalyType", "category"])),
  });
  const { control, handleSubmit } = form;

  return (
    <Dialog open onClose={onClose} fullWidth maxWidth="sm">
      <form noValidate onSubmit={handleSubmit((v) => { setError(null); save.mutate(v); })}>
        <DialogTitle>{subscription ? "Изменить подписку" : "Новая подписка"}</DialogTitle>
        <DialogContent>
          {error && (
            <Alert severity="error" sx={{ mb: 2 }}>
              {error}
            </Alert>
          )}
          <Stack spacing={2} sx={{ mt: 1 }}>
            <Controller
              name="anomalyType"
              control={control}
              render={({ field, fieldState }) => (
                <TextField select label="Тип аномалии" {...field} error={!!fieldState.error} helperText={fieldState.error?.message}>
                  {Object.entries(ANOMALY_TYPE_LABELS).map(([k, l]) => (
                    <MenuItem key={k} value={k}>
                      {l}
                    </MenuItem>
                  ))}
                </TextField>
              )}
            />
            <Controller
              name="category"
              control={control}
              render={({ field, fieldState }) => (
                <TextField select label="Категория" {...field} error={!!fieldState.error} helperText={fieldState.error?.message ?? "Пусто — любая категория"}>
                  <MenuItem value="">Любая категория</MenuItem>
                  {(categories ?? []).map((c) => (
                    <MenuItem key={c.code} value={c.code}>
                      {c.name}
                    </MenuItem>
                  ))}
                </TextField>
              )}
            />
            <Controller
              name="watchlistOnly"
              control={control}
              render={({ field }) => (
                <FormControlLabel control={<Switch checked={field.value} onChange={(e) => field.onChange(e.target.checked)} />} label="Только стартапы из избранного" />
              )}
            />
            <Controller
              name="isActive"
              control={control}
              render={({ field }) => <FormControlLabel control={<Switch checked={field.value} onChange={(e) => field.onChange(e.target.checked)} />} label="Подписка активна" />}
            />
          </Stack>
        </DialogContent>
        <DialogActions>
          <Button onClick={onClose}>Отмена</Button>
          <Button type="submit" variant="contained" disabled={save.isPending}>
            Сохранить
          </Button>
        </DialogActions>
      </form>
    </Dialog>
  );
}
