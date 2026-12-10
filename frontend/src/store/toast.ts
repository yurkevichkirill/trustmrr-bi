import { create } from "zustand";

/** Всплывающие сообщения (Snackbar) об успехе и ошибках операций. */
export interface Toast {
  id: number;
  message: string;
  severity: "success" | "info" | "warning" | "error";
}

interface ToastState {
  queue: Toast[];
  push: (message: string, severity?: Toast["severity"]) => void;
  shift: () => void;
}

let seq = 0;

export const useToast = create<ToastState>()((set) => ({
  queue: [],
  push: (message, severity = "success") => set((s) => ({ queue: [...s.queue, { id: ++seq, message, severity }] })),
  shift: () => set((s) => ({ queue: s.queue.slice(1) })),
}));

export const toast = {
  success: (m: string) => useToast.getState().push(m, "success"),
  info: (m: string) => useToast.getState().push(m, "info"),
  error: (m: string) => useToast.getState().push(m, "error"),
};
