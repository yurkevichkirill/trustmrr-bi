import { create } from "zustand";
import type { GridPaginationModel, GridSortModel } from "@mui/x-data-grid";
import { emptyCatalogFilter, type CatalogFilterValues } from "@/lib/schemas/catalog";

/** Состояние каталога (фильтры, страница, сортировка) сохраняется при переходе в карточку и обратно. */
interface CatalogState {
  filters: CatalogFilterValues;
  pagination: GridPaginationModel;
  sort: GridSortModel;
  setFilters: (f: CatalogFilterValues) => void;
  setPagination: (p: GridPaginationModel) => void;
  setSort: (s: GridSortModel) => void;
}

export const useCatalogState = create<CatalogState>()((set) => ({
  filters: emptyCatalogFilter,
  pagination: { page: 0, pageSize: 25 },
  sort: [{ field: "revenueLast30d", sort: "desc" }],
  setFilters: (filters) => set((s) => ({ filters, pagination: { ...s.pagination, page: 0 } })),
  setPagination: (pagination) => set({ pagination }),
  setSort: (sort) => set((s) => ({ sort, pagination: { ...s.pagination, page: 0 } })),
}));
