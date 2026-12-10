import { z } from "zod";
import { parseUserNumber } from "@/lib/format";
import { ANOMALY_TYPES } from "@/lib/labels";
import type { ModelParamsInput } from "@/lib/api/types";
import { numberInRange } from "./common";

/** Заметка к избранному (UC-13): до 1000 символов. */
export const watchlistNoteSchema = z.object({
  note: z.string().max(1000, "Не более 1000 символов"),
});
export type WatchlistNoteValues = z.infer<typeof watchlistNoteSchema>;

/** Решение по аномалии (UC-11). Для отклонения комментарий обязателен — причина нужна в журнале. */
export const anomalyReviewSchema = z
  .object({
    decision: z.enum(["CONFIRM", "REJECT"], "Выберите решение"),
    comment: z.string().trim().max(1000, "Не более 1000 символов"),
  })
  .refine((v) => v.decision !== "REJECT" || v.comment.length > 0, {
    message: "Укажите причину отклонения",
    path: ["comment"],
  });
export type AnomalyReviewValues = z.infer<typeof anomalyReviewSchema>;

/** Подписка на уведомления (UC-14). */
export const subscriptionSchema = z.object({
  anomalyType: z.enum(ANOMALY_TYPES as [string, ...string[]], "Выберите тип аномалии"),
  category: z.string(),
  watchlistOnly: z.boolean(),
  isActive: z.boolean(),
});
export type SubscriptionValues = z.infer<typeof subscriptionSchema>;

/** Параметры модели (UC-18): диапазоны как в ModelParamsRequest на backend. */
export const modelParamsSchema = z
  .object({
    minRevenueUsd: numberInRange(0, 100000),
    anomalyKSigma: numberInRange(1, 5),
    minR2: numberInRange(0, 1),
    growthClipLowPct: numberInRange(0, 50, true),
    growthClipHighPct: numberInRange(50, 100, true),
    clusterCount: z.string().trim(),
    withClusters: z.boolean(),
  })
  .refine((v) => (parseUserNumber(v.growthClipLowPct) ?? 0) < (parseUserNumber(v.growthClipHighPct) ?? 100), {
    message: "Нижний процентиль должен быть меньше верхнего",
    path: ["growthClipHighPct"],
  })
  .refine(
    (v) => {
      if (!v.withClusters) return true;
      const n = parseUserNumber(v.clusterCount);
      return n !== null && Number.isInteger(n) && n >= 2 && n <= 10;
    },
    { message: "Число кластеров — целое от 2 до 10", path: ["clusterCount"] },
  );
export type ModelParamsValues = z.infer<typeof modelParamsSchema>;

export function toModelParams(v: ModelParamsValues): ModelParamsInput {
  const n = (s: string) => parseUserNumber(s) ?? 0;
  return {
    minRevenueUsd: n(v.minRevenueUsd),
    anomalyKSigma: n(v.anomalyKSigma),
    minR2: n(v.minR2),
    growthClipLowPct: n(v.growthClipLowPct),
    growthClipHighPct: n(v.growthClipHighPct),
    clusterCount: v.withClusters ? n(v.clusterCount) : null,
  };
}
