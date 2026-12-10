"use client";

import { ToggleButton, ToggleButtonGroup, Tooltip } from "@mui/material";
import { useExchangeRate } from "@/hooks/useReference";
import { formatDate, formatNumber } from "@/lib/format";
import { usePreferences } from "@/store/preferences";
import { useSession } from "@/store/session";

/** Переключатель валюты сумм: доллары или белорусские рубли по курсу НБ РБ. */
export function CurrencySwitch() {
  const currency = usePreferences((s) => s.currency);
  const setCurrency = usePreferences((s) => s.setCurrency);
  const authed = useSession((s) => s.status === "authenticated");
  const { data: rate, isError } = useExchangeRate();
  const title = !authed
    ? "Пересчёт в BYN доступен после входа"
    : rate
      ? `Курс НБ РБ на ${formatDate(rate.date)}: 1 USD = ${formatNumber(rate.bynPerUnit, 4)} BYN`
      : isError
        ? "Курс НБ РБ недоступен"
        : "Загрузка курса…";
  const value = authed && rate ? currency : "USD";
  return (
    <Tooltip title={title}>
      <ToggleButtonGroup
        size="small"
        exclusive
        value={value}
        onChange={(_, v) => v && setCurrency(v)}
        aria-label="Валюта сумм"
        sx={{ bgcolor: "rgba(255,255,255,0.12)", "& .MuiToggleButton-root": { color: "inherit", px: 1.25, py: 0.25, borderColor: "rgba(255,255,255,0.4)" }, "& .Mui-selected": { bgcolor: "rgba(255,255,255,0.28) !important", color: "inherit !important" } }}
      >
        <ToggleButton value="USD">USD</ToggleButton>
        <ToggleButton value="BYN" disabled={!rate}>
          BYN
        </ToggleButton>
      </ToggleButtonGroup>
    </Tooltip>
  );
}
