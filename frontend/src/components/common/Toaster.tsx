"use client";

import { Alert, Snackbar } from "@mui/material";
import { useToast } from "@/store/toast";

/** Очередь всплывающих сообщений. */
export function Toaster() {
  const current = useToast((s) => s.queue[0]);
  const shift = useToast((s) => s.shift);
  return (
    <Snackbar
      key={current?.id}
      open={!!current}
      autoHideDuration={current?.severity === "error" ? 8000 : 4000}
      onClose={(_, reason) => reason !== "clickaway" && shift()}
      anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
    >
      {current ? (
        <Alert severity={current.severity} variant="filled" onClose={shift} sx={{ width: "100%" }}>
          {current.message}
        </Alert>
      ) : undefined}
    </Snackbar>
  );
}
