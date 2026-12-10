import { create } from "zustand";
import type { GridPaginationModel, GridSortModel } from "@mui/x-data-grid";

export interface AnomalyFilters {
  type: string;
  status: string;
  category: string;
}

/** Фильтры и страница реестра аномалий сохраняются при переходе к карточке аномалии. */
interface AnomalyListState {
  filters: AnomalyFilters;
  pagination: GridPaginationModel;
  sort: GridSortModel;
  setFilter: (k: keyof AnomalyFilters, v: string) => void;
  reset: () => void;
  setPagination: (p: GridPaginationModel) => void;
  setSort: (s: GridSortModel) => void;
}

const empty: AnomalyFilters = { type: "", status: "NEW", category: "" };

export const useAnomalyList = create<AnomalyListState>()((set) => ({
  filters: empty,
  pagination: { page: 0, pageSize: 25 },
  sort: [{ field: "score", sort: "desc" }],
  setFilter: (k, v) => set((s) => ({ filters: { ...s.filters, [k]: v }, pagination: { ...s.pagination, page: 0 } })),
  reset: () => set((s) => ({ filters: { type: "", status: "", category: "" }, pagination: { ...s.pagination, page: 0 } })),
  setPagination: (pagination) => set({ pagination }),
  setSort: (sort) => set((s) => ({ sort, pagination: { ...s.pagination, page: 0 } })),
}));
