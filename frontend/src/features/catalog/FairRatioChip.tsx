import { Chip } from "@mui/material";
import { formatNumber } from "@/lib/format";

/** Отношение цены продажи к справедливой (модельной): > 1,5 — дороже модели, < 0,67 — дешевле. */
export function FairRatioChip({ ratio }: { ratio: number | null | undefined }) {
  if (ratio === null || ratio === undefined) return <>—</>;
  const label = formatNumber(ratio, 2);
  if (ratio > 1.5) return <Chip size="small" label={`${label} · дороже`} sx={{ bgcolor: "rgba(235,104,52,0.14)", color: "#a63e14" }} />;
  if (ratio < 0.67) return <Chip size="small" label={`${label} · дешевле`} sx={{ bgcolor: "rgba(27,175,122,0.14)", color: "#0d6b49" }} />;
  return <Chip size="small" variant="outlined" label={label} />;
}
