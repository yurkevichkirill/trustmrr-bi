"use client";

import { createTheme } from "@mui/material/styles";
import { ruRU as coreRuRU } from "@mui/material/locale";
import { ruRU as gridRuRU } from "@mui/x-data-grid/locales";
import type {} from "@mui/x-data-grid/themeAugmentation";

/** Палитра графиков проекта: синий, оранжевый, бирюзовый (проверена на различимость при дальтонизме). */
export const CHART = {
  blue: "#2a78d6",
  orange: "#eb6834",
  teal: "#1baf7a",
  grid: "#e3e6ea",
  axis: "#5f6b7a",
  muted: "#9aa4b1",
} as const;

export const theme = createTheme(
  {
    palette: {
      primary: { main: CHART.blue },
      secondary: { main: CHART.orange },
      success: { main: "#13875e" },
      background: { default: "#f5f7fa", paper: "#ffffff" },
    },
    shape: { borderRadius: 8 },
    typography: {
      fontFamily: '"Inter", "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
      h4: { fontWeight: 600, fontSize: "1.6rem" },
      h5: { fontWeight: 600, fontSize: "1.3rem" },
      h6: { fontWeight: 600, fontSize: "1.05rem" },
    },
    components: {
      MuiButton: { defaultProps: { disableElevation: true }, styleOverrides: { root: { textTransform: "none" } } },
      MuiPaper: { defaultProps: { elevation: 0 }, styleOverrides: { root: { backgroundImage: "none" } } },
      MuiCard: { defaultProps: { variant: "outlined" } },
      MuiTextField: { defaultProps: { size: "small" } },
      MuiFormControl: { defaultProps: { size: "small" } },
      MuiTab: { styleOverrides: { root: { textTransform: "none" } } },
    },
  },
  coreRuRU,
  gridRuRU,
  {
    components: {
      MuiDataGrid: {
        defaultProps: {
          localeText: {
            ...gridRuRU.components.MuiDataGrid.defaultProps.localeText,
            // в локали ruRU строка «1–25 of 3,136» не переведена
            paginationDisplayedRows: ({ from, to, count, estimated }: { from: number; to: number; count: number; estimated: number | undefined }) => {
              const f = (n: number) => n.toLocaleString("ru-RU");
              if (count === -1) return `${f(from)}–${f(to)} из ${estimated && estimated > to ? `≈${f(estimated)}` : `более ${f(to)}`}`;
              return `${f(from)}–${f(to)} из ${f(count)}`;
            },
          },
        },
      },
    },
  },
);
