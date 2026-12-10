import axios, { type AxiosRequestConfig, type InternalAxiosRequestConfig } from "axios";
import { useSession } from "@/store/session";
import { toApiError } from "./problem";
import { bearerToken, createRefreshQueue, tokenForRetry } from "./refreshQueue";
import type { LoginResponse } from "./types";

/**
 * HTTP-клиент REST API. Базовый путь — относительный `/api` (тот же origin: в production
 * запросы проксирует nginx, в dev — rewrites Next.js). Ошибки приводятся к ApiError (RFC 9457).
 */
export const api = axios.create({
  baseURL: "/api",
  withCredentials: true,
  headers: { Accept: "application/json" },
});

/** Отдельный экземпляр без перехватчиков — для запросов аутентификации (refresh не должен зацикливаться). */
export const authHttp = axios.create({ baseURL: "/api/auth", withCredentials: true, headers: { Accept: "application/json" } });

const LOCK_NAME = "trustmrr-auth-refresh";

async function postRefresh(): Promise<LoginResponse> {
  const { data } = await authHttp.post<LoginResponse>("/refresh");
  return data;
}

/**
 * Обновить пару токенов по httpOnly-cookie. Между вкладками браузера запросы сериализуются
 * через Web Locks API: следующая вкладка отправит уже новый cookie, а не использованный.
 */
async function doRefresh(): Promise<string | null> {
  try {
    const locks = typeof navigator !== "undefined" ? navigator.locks : undefined;
    const data = locks ? await locks.request(LOCK_NAME, postRefresh) : await postRefresh();
    useSession.getState().setSession(data.accessToken, data.user);
    return data.accessToken;
  } catch {
    return null;
  }
}

/** Общий (single-flight) refresh: используется и при старте приложения, и при ответах 401. */
export const refreshSession = createRefreshQueue(doRefresh);

/** Тихое восстановление сессии при загрузке приложения. */
export async function restoreSession(): Promise<void> {
  const token = await refreshSession();
  if (!token) useSession.getState().clear(null);
}

api.interceptors.request.use((config) => {
  const token = useSession.getState().accessToken;
  if (token && !config.headers.Authorization) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

type RetriableConfig = InternalAxiosRequestConfig & { _retried?: boolean };

api.interceptors.response.use(
  (r) => r,
  async (error) => {
    const config = error?.config as RetriableConfig | undefined;
    if (error?.response?.status === 401 && config && !config._retried) {
      config._retried = true;
      const sent = bearerToken(config.headers.Authorization);
      const token = await tokenForRetry(sent, () => useSession.getState().accessToken, refreshSession);
      if (token) {
        config.headers.Authorization = `Bearer ${token}`;
        return api.request(config);
      }
      if (sent) {
        // Refresh не удался — сессия истекла; guard перенаправит на страницу входа.
        useSession.getState().clear("expired");
      }
    }
    throw await toApiError(error);
  },
);

/** GET с типизированным ответом. */
export async function get<T>(url: string, config?: AxiosRequestConfig): Promise<T> {
  const { data } = await api.get<T>(url, config);
  return data;
}

export async function send<T>(method: "post" | "put" | "patch" | "delete", url: string, body?: unknown): Promise<T> {
  const { data } = await api.request<T>({ method, url, data: body });
  return data;
}
