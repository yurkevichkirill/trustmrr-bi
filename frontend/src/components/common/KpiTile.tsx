import { Card, CardContent, Tooltip, Typography } from "@mui/material";
import InfoOutlined from "@mui/icons-material/InfoOutlined";
import type { ReactNode } from "react";

/** Плитка ключевого показателя: подпись, значение, пояснение. */
export function KpiTile({ label, value, hint, help }: { label: string; value: ReactNode; hint?: ReactNode; help?: string }) {
  return (
    <Card sx={{ height: "100%" }}>
      <CardContent sx={{ "&:last-child": { pb: 2 } }}>
        <Typography variant="body2" color="text.secondary" sx={{ display: "flex", alignItems: "center", gap: 0.5 }}>
          {label}
          {help && (
            <Tooltip title={help}>
              <InfoOutlined sx={{ fontSize: 16, color: "text.disabled" }} />
            </Tooltip>
          )}
        </Typography>
        <Typography variant="h5" component="p" sx={{ mt: 0.5, fontVariantNumeric: "tabular-nums" }}>
          {value}
        </Typography>
        {hint && (
          <Typography variant="caption" color="text.secondary">
            {hint}
          </Typography>
        )}
      </CardContent>
    </Card>
  );
}
