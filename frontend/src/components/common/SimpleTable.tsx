import { Table, TableBody, TableCell, TableContainer, TableHead, TableRow } from "@mui/material";
import type { ReactNode } from "react";

export interface Column<T> {
  key: string;
  header: string;
  align?: "left" | "right" | "center";
  render: (row: T) => ReactNode;
  width?: number | string;
}

/** Компактная таблица без пагинации (для агрегатов аналитики). */
export function SimpleTable<T>({ rows, columns, rowKey, dense = true, maxHeight }: { rows: T[]; columns: Column<T>[]; rowKey: (r: T, i: number) => string | number; dense?: boolean; maxHeight?: number }) {
  return (
    <TableContainer sx={{ maxHeight }}>
      <Table size={dense ? "small" : "medium"} stickyHeader={!!maxHeight}>
        <TableHead>
          <TableRow>
            {columns.map((c) => (
              <TableCell key={c.key} align={c.align} sx={{ fontWeight: 600, whiteSpace: "nowrap", width: c.width }}>
                {c.header}
              </TableCell>
            ))}
          </TableRow>
        </TableHead>
        <TableBody>
          {rows.map((r, i) => (
            <TableRow key={rowKey(r, i)} hover>
              {columns.map((c) => (
                <TableCell key={c.key} align={c.align} sx={{ fontVariantNumeric: "tabular-nums" }}>
                  {c.render(r)}
                </TableCell>
              ))}
            </TableRow>
          ))}
        </TableBody>
      </Table>
    </TableContainer>
  );
}
