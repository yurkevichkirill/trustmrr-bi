import { create } from "zustand";
import { createJSONStorage, persist } from "zustand/middleware";
import type { Currency } from "@/lib/format";

/** Пользовательские настройки интерфейса (не секреты — допускается localStorage). */
interface PreferencesState {
  currency: Currency;
  drawerOpen: boolean;
  setCurrency: (c: Currency) => void;
  toggleDrawer: () => void;
}

export const usePreferences = create<PreferencesState>()(
  persist(
    (set) => ({
      currency: "USD",
      drawerOpen: true,
      setCurrency: (currency) => set({ currency }),
      toggleDrawer: () => set((s) => ({ drawerOpen: !s.drawerOpen })),
    }),
    { name: "trustmrr-preferences", storage: createJSONStorage(() => localStorage) },
  ),
);
