"use client";

import { useQuery } from "@tanstack/react-query";
import { useCallback } from "react";
import { catalogApi } from "@/lib/api/endpoints";
import { formatMoney, type MoneyOptions } from "@/lib/format";
import { usePreferences } from "@/store/preferences";
import { useSession } from "@/store/session";

/** Справочник категорий. Backend отдаёт его только аутентифицированным пользователям. */
export function useCategories() {
  const authed = useSession((s) => s.status === "authenticated");
  return useQuery({
    queryKey: ["categories"],
    queryFn: catalogApi.categories,
    enabled: authed,
    staleTime: 60 * 60_000,
  });
}

/** Курс USD НБ РБ (второе внешнее API, получается backend). */
export function useExchangeRate() {
  const authed = useSession((s) => s.status === "authenticated");
  return useQuery({
    queryKey: ["exchange-rate"],
    queryFn: catalogApi.rate,
    enabled: authed,
    staleTime: 30 * 60_000,
  });
}

/**
 * Форматирование сумм в выбранной пользователем валюте. Пока курс недоступен (гость, ошибка),
 * суммы показываются в долларах.
 */
export function useMoney() {
  const currency = usePreferences((s) => s.currency);
  const { data: rate } = useExchangeRate();
  const effective = currency === "BYN" && rate ? "BYN" : "USD";
  const bynPerUsd = rate?.bynPerUnit ?? null;
  const format = useCallback(
    (usd: number | null | undefined, opts: Omit<MoneyOptions, "currency" | "rate"> = {}) =>
      formatMoney(usd, { ...opts, currency: effective, rate: bynPerUsd }),
    [effective, bynPerUsd],
  );
  return { format, currency: effective, rate, unit: effective === "BYN" ? "BYN" : "долл.", symbol: effective === "BYN" ? "BYN" : "$" } as const;
}
