import { api, authHttp, get, send } from "./client";
import { toApiError } from "./problem";
import type {
  AdminUser,
  AnalyticModel,
  AnomalyDetail,
  AnomalyRow,
  BuyerInterest,
  Category,
  Compare,
  CompareMetric,
  ExchangeRate,
  FairPrice,
  GroupBy,
  IntegrityRule,
  LoginResponse,
  Market,
  ModelCode,
  ModelParamsInput,
  ModelRun,
  NotificationPage,
  Page,
  ReportFormat,
  ReportType,
  Role,
  SegmentStartup,
  Segments,
  StartupCard,
  StartupFilterParams,
  StartupRow,
  Subscription,
  SubscriptionInput,
  SyncRun,
  SyncScope,
  Trends,
  User,
  UserStatus,
  WatchlistItem,
} from "./types";

/** Удалить пустые параметры запроса (undefined, null, ''). */
export function cleanParams<T extends object>(p: T): Partial<T> {
  return Object.fromEntries(
    Object.entries(p).filter(([, v]) => v !== undefined && v !== null && v !== ""),
  ) as Partial<T>;
}

// --- Аутентификация (UC-01, UC-02) ---

export const authApi = {
  async login(email: string, password: string): Promise<LoginResponse> {
    try {
      return (await authHttp.post<LoginResponse>("/login", { email, password })).data;
    } catch (e) {
      throw await toApiError(e);
    }
  },
  async register(email: string, fullName: string, password: string): Promise<User> {
    try {
      return (await authHttp.post<User>("/register", { email, fullName, password })).data;
    } catch (e) {
      throw await toApiError(e);
    }
  },
  async logout(): Promise<void> {
    try {
      await authHttp.post("/logout");
    } catch {
      // выход выполняется на клиенте в любом случае
    }
  },
  me: () => get<User>("/auth/me"),
};

// --- Каталог (UC-03 — UC-05, UC-13) ---

export const catalogApi = {
  list: (p: StartupFilterParams) => get<Page<StartupRow>>("/startups", { params: cleanParams(p) }),
  card: (slug: string) => get<StartupCard>(`/startups/${encodeURIComponent(slug)}`),
  fairPrice: (slug: string) => get<FairPrice>(`/startups/${encodeURIComponent(slug)}/fair-price`),
  categories: () => get<Category[]>("/categories"),
  rate: () => get<ExchangeRate>("/exchange-rates/latest"),
};

export const watchlistApi = {
  list: () => get<WatchlistItem[]>("/watchlist"),
  save: (slug: string, note: string | null) =>
    send<{ slug: string; note: string | null; addedAt: string }>("put", `/watchlist/${encodeURIComponent(slug)}`, { note }),
  remove: (slug: string) => send<void>("delete", `/watchlist/${encodeURIComponent(slug)}`),
};

// --- Аналитика (UC-06 — UC-09, UC-12, UC-16) ---

export const analyticsApi = {
  market: () => get<Market>("/analytics/market"),
  trends: () => get<Trends>("/analytics/trends"),
  buyerInterest: () => get<BuyerInterest>("/analytics/buyer-interest"),
  compare: (groupBy: GroupBy, metric: CompareMetric) => get<Compare>("/analytics/compare", { params: { groupBy, metric } }),
  segments: () => get<Segments>("/segments"),
  segmentStartups: (number: number, page: number, size: number) =>
    get<Page<SegmentStartup>>(`/segments/${number}/startups`, { params: { page, size } }),
  models: () => get<AnalyticModel[]>("/models"),
  modelRuns: (code: ModelCode, page: number, size: number) =>
    get<Page<ModelRun>>(`/models/${code}/runs`, { params: { page, size } }),
  modelRun: (id: number) => get<ModelRun>(`/model-runs/${id}`),
};

// --- Аномалии (UC-10, UC-11) ---

export interface AnomalyFilterParams {
  type?: string;
  status?: string;
  category?: string;
  sort?: "score" | "detected" | "ratio";
  order?: "asc" | "desc";
  page?: number;
  size?: number;
}

export const anomalyApi = {
  list: (p: AnomalyFilterParams) => get<Page<AnomalyRow>>("/anomalies", { params: cleanParams(p) }),
  get: (id: number) => get<AnomalyDetail>(`/anomalies/${id}`),
  review: (id: number, decision: "CONFIRM" | "REJECT", comment: string | null) =>
    send<AnomalyDetail>("patch", `/anomalies/${id}`, { decision, comment }),
};

// --- Уведомления (UC-14) ---

export const notificationApi = {
  list: (page: number, size: number, unread = false) =>
    get<NotificationPage>("/notifications", { params: { page, size, ...(unread ? { unread: 1 } : {}) } }),
  read: (id: number) => send<void>("post", `/notifications/${id}/read`),
  readAll: () => send<{ updated: number }>("post", "/notifications/read-all"),
  subscriptions: () => get<Subscription[]>("/subscriptions"),
  createSubscription: (s: SubscriptionInput) => send<Subscription>("post", "/subscriptions", s),
  updateSubscription: (id: number, s: SubscriptionInput) => send<Subscription>("put", `/subscriptions/${id}`, s),
  deleteSubscription: (id: number) => send<void>("delete", `/subscriptions/${id}`),
};

// --- Администрирование (UC-17 — UC-19) ---

export interface UserFilterParams {
  q?: string;
  role?: Role | "";
  status?: UserStatus | "";
  page?: number;
  size?: number;
}

export const adminApi = {
  syncRuns: (page: number, size: number) => get<Page<SyncRun>>("/admin/sync-runs", { params: { page, size } }),
  startSync: (scope: SyncScope) => send<{ id: number; status: string; scope: SyncScope }>("post", "/admin/sync-runs", { scope }),
  updateModel: (code: ModelCode, p: ModelParamsInput) =>
    send<{ code: string; updatedAt: string }>("put", `/admin/models/${code}`, p),
  rules: () => get<IntegrityRule[]>("/admin/integrity-rules"),
  toggleRule: (code: string, isEnabled: boolean) =>
    send<{ code: string; isEnabled: boolean }>("patch", `/admin/integrity-rules/${code}`, { isEnabled }),
  users: (p: UserFilterParams) => get<Page<AdminUser>>("/admin/users", { params: cleanParams(p) }),
  updateUser: (id: number, p: { role?: Role; status?: UserStatus }) => send<User>("patch", `/admin/users/${id}`, p),
  deleteUser: (id: number) => send<void>("delete", `/admin/users/${id}`),
};

// --- Отчёты (UC-15) ---

/** Имя файла из заголовка Content-Disposition (filename*=UTF-8''… или filename=…). */
export function filenameFromDisposition(header: string | undefined | null, fallback: string): string {
  if (!header) return fallback;
  const star = /filename\*=(?:UTF-8'')?([^;]+)/i.exec(header);
  if (star) return decodeURIComponent(star[1].trim().replace(/^"|"$/g, ""));
  const plain = /filename=("?)([^";]+)\1/i.exec(header);
  return plain ? plain[2].trim() : fallback;
}

/**
 * Скачать отчёт: запрос идёт через общий клиент (заголовок Authorization и повтор после refresh),
 * ответ — blob, который сохраняется через временную ссылку.
 */
export async function downloadReport(
  type: ReportType,
  format: ReportFormat,
  params: { groupBy?: string; metric?: string } = {},
): Promise<string> {
  const res = await api.get<Blob>(`/reports/${type}/export`, {
    params: { format, ...cleanParams(params) },
    responseType: "blob",
    headers: { Accept: "*/*" },
  });
  const name = filenameFromDisposition(
    res.headers["content-disposition"] as string | undefined,
    `trustmrr-${type}.${format}`,
  );
  const url = URL.createObjectURL(res.data);
  const a = document.createElement("a");
  a.href = url;
  a.download = name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
  return name;
}
