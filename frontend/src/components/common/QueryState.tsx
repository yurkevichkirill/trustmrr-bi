import { Alert, Box, Button, CircularProgress, Typography } from "@mui/material";
import { ApiError, errorMessage } from "@/lib/api/problem";

export function Loading({ label = "Загрузка…", minHeight = 200 }: { label?: string; minHeight?: number | string }) {
  return (
    <Box sx={{ display: "flex", alignItems: "center", justifyContent: "center", gap: 2, minHeight }} role="status">
      <CircularProgress size={28} />
      <Typography color="text.secondary">{label}</Typography>
    </Box>
  );
}

/** Сообщение об ошибке запроса: заголовок Problem Details и (если есть) ошибки полей. */
export function ErrorAlert({ error, onRetry, title }: { error: unknown; onRetry?: () => void; title?: string }) {
  const violations = error instanceof ApiError ? error.violations : [];
  return (
    <Alert
      severity="error"
      action={
        onRetry ? (
          <Button color="inherit" size="small" onClick={onRetry}>
            Повторить
          </Button>
        ) : undefined
      }
    >
      {title && <strong>{title}: </strong>}
      {error instanceof ApiError ? error.title : errorMessage(error)}
      {violations.length > 0 && (
        <Box component="ul" sx={{ m: 0, pl: 2 }}>
          {violations.map((v, i) => (
            <li key={i}>
              {v.field ? `${v.field}: ` : ""}
              {v.message}
            </li>
          ))}
        </Box>
      )}
    </Alert>
  );
}
