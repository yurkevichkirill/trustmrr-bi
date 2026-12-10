import { create } from "zustand";
import type { Role, User } from "@/lib/api/types";

/**
 * Сессия пользователя. Access-токен хранится только в памяти (не в localStorage/sessionStorage):
 * после перезагрузки страницы сессия восстанавливается тихим запросом /api/auth/refresh
 * по httpOnly-cookie с refresh-токеном.
 */
export type SessionStatus = "unknown" | "authenticated" | "guest";

interface SessionState {
  status: SessionStatus;
  accessToken: string | null;
  user: User | null;
  /** Причина последнего выхода (для сообщения на странице входа). */
  endReason: "expired" | "logout" | null;
  setSession: (accessToken: string, user: User) => void;
  setUser: (user: User) => void;
  clear: (reason?: "expired" | "logout" | null) => void;
}

export const useSession = create<SessionState>()((set) => ({
  status: "unknown",
  accessToken: null,
  user: null,
  endReason: null,
  setSession: (accessToken, user) => set({ status: "authenticated", accessToken, user, endReason: null }),
  setUser: (user) => set({ user }),
  clear: (reason = null) => set({ status: "guest", accessToken: null, user: null, endReason: reason }),
}));

/** Иерархия ролей как на backend: администратор наследует права аналитика. */
export function roleAllows(userRole: Role | undefined | null, required: Role): boolean {
  if (!userRole) return false;
  if (required === "ROLE_ANALYST") return userRole === "ROLE_ANALYST" || userRole === "ROLE_ADMIN";
  return userRole === "ROLE_ADMIN";
}

export function useHasRole(required: Role): boolean {
  return useSession((s) => s.status === "authenticated" && roleAllows(s.user?.role, required));
}
