"use client";

import { Alert, Box, Card, CardContent, Stack, Tooltip, Typography } from "@mui/material";
import { useQuery } from "@tanstack/react-query";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { MetricList } from "@/components/common/MetricList";
import { FairRatioChip } from "@/features/catalog/FairRatioChip";
import { useMoney } from "@/hooks/useReference";
import { catalogApi } from "@/lib/api/endpoints";
import { formatDate, formatInteger, formatNumber } from "@/lib/format";
import { CHART } from "@/lib/theme";

/** Шкала: 95 %-интервал прогноза, модельная (справедливая) цена и цена продажи. */
function IntervalScale({ low, high, fair, asking, format }: { low: number; high: number; fair: number; asking: number; format: (v: number) => string }) {
  // логарифмическая шкала: интервал прогноза модели в логарифмах симметричен
  const min = Math.min(low, asking) / 1.3;
  const max = Math.max(high, asking) * 1.3;
  const pos = (v: number) => `${((Math.log(v) - Math.log(min)) / (Math.log(max) - Math.log(min))) * 100}%`;
  const marker = (v: number, color: string, label: string, top: boolean) => (
    <Tooltip title={`${label}: ${format(v)}`}>
      <Box sx={{ position: "absolute", left: pos(v), top: 0, bottom: 0, transform: "translateX(-50%)", display: "flex", flexDirection: "column", alignItems: "center" }}>
        <Box sx={{ width: 12, height: 12, borderRadius: "50%", bgcolor: color, border: "2px solid #fff", boxShadow: "0 0 0 1px rgba(0,0,0,0.15)", mt: "26px" }} />
        <Typography variant="caption" sx={{ position: "absolute", whiteSpace: "nowrap", ...(top ? { top: 0 } : { top: 44 }) }}>
          {label}
        </Typography>
      </Box>
    </Tooltip>
  );
  return (
    <Box sx={{ position: "relative", height: 64, mx: 4, my: 1 }} aria-label="Интервал прогноза справедливой цены">
      <Box sx={{ position: "absolute", top: 30, height: 4, left: 0, right: 0, bgcolor: CHART.grid, borderRadius: 2 }} />
      <Box sx={{ position: "absolute", top: 28, height: 8, left: pos(low), width: `calc(${pos(high)} - ${pos(low)})`, bgcolor: "rgba(42,120,214,0.3)", borderRadius: 4 }} />
      {marker(fair, CHART.blue, "Справедливая", true)}
      {marker(asking, CHART.orange, "Цена продажи", false)}
    </Box>
  );
}

/** Блок «Справедливая цена» (UC-05): оценка, 95 %-интервал прогноза, отношение цены к модельной. */
export function FairPriceBlock({ slug }: { slug: string }) {
  const money = useMoney();
  const { data, isLoading, error, refetch } = useQuery({ queryKey: ["fair-price", slug], queryFn: () => catalogApi.fairPrice(slug) });
  return (
    <Card>
      <CardContent>
        <Typography variant="h6" gutterBottom>
          Справедливая цена
        </Typography>
        {isLoading && <Loading minHeight={120} />}
        {error && <ErrorAlert error={error} onRetry={() => refetch()} />}
        {data && !data.available && <Alert severity="info">Оценка недоступна: {data.reason}.</Alert>}
        {data && data.available && (
          <Stack spacing={2}>
            <MetricList
              columns={3}
              items={[
                { label: "Справедливая (модельная) цена", value: money.format(data.fairPrice) },
                { label: "Цена продажи", value: money.format(data.askingPrice) },
                { label: "Цена / справедливая", value: <FairRatioChip ratio={data.ratio} /> },
                { label: "95 %-интервал прогноза", value: `${money.format(data.ciLow)} — ${money.format(data.ciHigh)}` },
                { label: "Стандартизованный остаток", value: formatNumber(data.score, 2), hint: "Остаток модели в долях стандартного отклонения" },
                { label: "Модель", value: `n = ${formatInteger(data.model.nObs)}, R² = ${formatNumber(data.model.r2, 3, 3)}` },
              ]}
            />
            <IntervalScale low={data.ciLow} high={data.ciHigh} fair={data.fairPrice} asking={data.askingPrice} format={(v) => money.format(v)} />
            <Typography variant="caption" color="text.secondary">
              Оценка по активной версии модели (расчёт {formatDate(data.model.calculatedAt)}). Цена вне интервала прогноза — признак переоценки или недооценки.
            </Typography>
          </Stack>
        )}
      </CardContent>
    </Card>
  );
}
