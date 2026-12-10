import { Chip } from "@mui/material";
import type { AnomalyStatus } from "@/lib/api/types";
import { ANOMALY_STATUS_COLORS, ANOMALY_STATUS_LABELS } from "@/lib/labels";

export function AnomalyStatusChip({ status }: { status: AnomalyStatus }) {
  return <Chip size="small" color={ANOMALY_STATUS_COLORS[status]} variant={status === "NEW" ? "filled" : "outlined"} label={ANOMALY_STATUS_LABELS[status] ?? status} />;
}
