import { Box, Card, CardContent, Typography } from "@mui/material";
import QueryStatsOutlined from "@mui/icons-material/QueryStatsOutlined";
import type { ReactNode } from "react";

/** Макет страниц входа и регистрации (без бокового меню). */
export function AuthLayout({ title, subtitle, children }: { title: string; subtitle: string; children: ReactNode }) {
  return (
    <Box
      sx={{
        minHeight: "100vh",
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        px: 2,
        py: 4,
        background: "linear-gradient(135deg, #eaf2fc 0%, #f5f7fa 55%, #fdf0ea 100%)",
      }}
    >
      <Box sx={{ width: "100%", maxWidth: 440 }}>
        <Box sx={{ display: "flex", alignItems: "center", gap: 1, mb: 2, justifyContent: "center", color: "primary.main" }}>
          <QueryStatsOutlined fontSize="large" />
          <Typography variant="h5" component="p">
            TrustMRR BI
          </Typography>
        </Box>
        <Card>
          <CardContent sx={{ p: { xs: 3, sm: 4 } }}>
            <Typography variant="h5" component="h1">
              {title}
            </Typography>
            <Typography variant="body2" color="text.secondary" sx={{ mb: 3 }}>
              {subtitle}
            </Typography>
            {children}
          </CardContent>
        </Card>
        <Typography variant="caption" color="text.secondary" sx={{ display: "block", textAlign: "center", mt: 2 }}>
          BI-система анализа рынка интернет-стартапов с верифицированной выручкой
        </Typography>
      </Box>
    </Box>
  );
}
