import { Box, Typography } from "@mui/material";
import type { ReactNode } from "react";

export interface Metric {
  label: string;
  value: ReactNode;
  hint?: string;
}

/** Сетка «показатель — значение» для карточек сущностей. */
export function MetricList({ items, columns = 3 }: { items: Metric[]; columns?: number }) {
  return (
    <Box
      component="dl"
      sx={{
        m: 0,
        display: "grid",
        gap: 2,
        gridTemplateColumns: { xs: "1fr 1fr", sm: `repeat(${Math.min(columns, 3)}, 1fr)`, lg: `repeat(${columns}, 1fr)` },
      }}
    >
      {items.map((m) => (
        <Box key={m.label} sx={{ minWidth: 0 }}>
          <Typography component="dt" variant="caption" color="text.secondary" title={m.hint}>
            {m.label}
          </Typography>
          <Typography component="dd" sx={{ m: 0, fontWeight: 500, fontVariantNumeric: "tabular-nums", overflowWrap: "anywhere" }}>
            {m.value ?? "—"}
          </Typography>
        </Box>
      ))}
    </Box>
  );
}
