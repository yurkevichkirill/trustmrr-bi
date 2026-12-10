import { QueryClient } from "@tanstack/react-query";
import { ApiError } from "./api/problem";

/** Кэш серверного состояния (TanStack Query). Ошибки 4xx не повторяются — повтор их не исправит. */
export const queryClient = new QueryClient({
  defaultOptions: {
    queries: {
      staleTime: 60_000,
      refetchOnWindowFocus: false,
      retry: (count, error) => !(error instanceof ApiError && error.status >= 400 && error.status < 500) && count < 2,
    },
    mutations: { retry: false },
  },
});
