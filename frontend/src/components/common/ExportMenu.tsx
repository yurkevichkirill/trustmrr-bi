"use client";

import { Button, ListItemIcon, ListItemText, Menu, MenuItem } from "@mui/material";
import DownloadOutlined from "@mui/icons-material/DownloadOutlined";
import TableChartOutlined from "@mui/icons-material/TableChartOutlined";
import DescriptionOutlined from "@mui/icons-material/DescriptionOutlined";
import { useState } from "react";
import { downloadReport } from "@/lib/api/endpoints";
import { errorMessage } from "@/lib/api/problem";
import type { ReportFormat, ReportType } from "@/lib/api/types";
import { toast } from "@/store/toast";

/** Кнопка экспорта отчёта (UC-15) в XLSX или CSV. */
export function ExportMenu({ type, params }: { type: ReportType; params?: { groupBy?: string; metric?: string } }) {
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const [busy, setBusy] = useState(false);

  const run = async (format: ReportFormat) => {
    setAnchor(null);
    setBusy(true);
    try {
      const name = await downloadReport(type, format, params);
      toast.success(`Отчёт сохранён: ${name}`);
    } catch (e) {
      toast.error(`Не удалось выгрузить отчёт: ${errorMessage(e)}`);
    } finally {
      setBusy(false);
    }
  };

  return (
    <>
      <Button variant="outlined" startIcon={<DownloadOutlined />} onClick={(e) => setAnchor(e.currentTarget)} disabled={busy}>
        {busy ? "Формирование…" : "Экспорт"}
      </Button>
      <Menu anchorEl={anchor} open={!!anchor} onClose={() => setAnchor(null)}>
        <MenuItem onClick={() => run("xlsx")}>
          <ListItemIcon>
            <TableChartOutlined fontSize="small" />
          </ListItemIcon>
          <ListItemText primary="Excel (XLSX)" />
        </MenuItem>
        <MenuItem onClick={() => run("csv")}>
          <ListItemIcon>
            <DescriptionOutlined fontSize="small" />
          </ListItemIcon>
          <ListItemText primary="CSV" />
        </MenuItem>
      </Menu>
    </>
  );
}
