import { Box, Card, CardContent, Stack, Typography } from "@mui/material";
import type { ReactNode } from "react";
import { CHART } from "@/lib/theme";

/** Карточка графика: заголовок, пояснение, область построения фиксированной высоты, легенда. */
export function ChartCard({
  title,
  subtitle,
  height = 320,
  legend,
  action,
  children,
}: {
  title: string;
  subtitle?: ReactNode;
  height?: number;
  legend?: { label: string; color: string }[];
  action?: ReactNode;
  children: ReactNode;
}) {
  return (
    <Card sx={{ height: "100%" }}>
      <CardContent>
        <Stack direction="row" sx={{ justifyContent: "space-between", alignItems: "flex-start", gap: 1 }}>
          <Box>
            <Typography variant="h6">{title}</Typography>
            {subtitle && (
              <Typography variant="body2" color="text.secondary">
                {subtitle}
              </Typography>
            )}
          </Box>
          {action}
        </Stack>
        {legend && legend.length > 1 && (
          <Stack direction="row" spacing={2} sx={{ mt: 1, flexWrap: "wrap" }} aria-label="Легенда">
            {legend.map((l) => (
              <Stack key={l.label} direction="row" spacing={0.75} sx={{ alignItems: "center" }}>
                <Box sx={{ width: 12, height: 12, borderRadius: "3px", bgcolor: l.color }} />
                <Typography variant="body2" color="text.secondary">
                  {l.label}
                </Typography>
              </Stack>
            ))}
          </Stack>
        )}
        <Box sx={{ height, mt: 2 }}>{children}</Box>
      </CardContent>
    </Card>
  );
}

/** Общие настройки осей и сетки Recharts (сдержанные цвета, подписи 12 px). */
export const axisProps = {
  tick: { fontSize: 12, fill: CHART.axis },
  axisLine: { stroke: CHART.grid },
  tickLine: false,
} as const;

export const gridProps = { stroke: CHART.grid, strokeDasharray: "0" } as const;

export const tooltipProps = {
  contentStyle: { borderRadius: 8, border: `1px solid ${CHART.grid}`, fontSize: 13, boxShadow: "0 4px 16px rgba(0,0,0,0.08)" },
  labelStyle: { fontWeight: 600, marginBottom: 4, color: "#1f2933" },
  cursor: { fill: "rgba(42,120,214,0.06)" },
} as const;

/** Подпись оси с единицей измерения. */
export function axisLabel(value: string, axis: "x" | "y") {
  return axis === "x"
    ? { value, position: "insideBottom" as const, offset: -4, style: { fontSize: 12, fill: CHART.axis } }
    : { value, angle: -90, position: "insideLeft" as const, style: { fontSize: 12, fill: CHART.axis, textAnchor: "middle" as const } };
}
