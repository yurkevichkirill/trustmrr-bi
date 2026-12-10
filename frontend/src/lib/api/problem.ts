import { isAxiosError } from "axios";

/** Нарушение валидации поля (RFC 9457, расширение `violations`). */
export interface Violation {
  field: string;
  message: string;
}

/** Ошибка REST API, приведённая к единому виду (RFC 9457 «Problem Details»). */
export class ApiError extends Error {
  constructor(
    public readonly status: number,
    public readonly title: string,
    public readonly violations: Violation[] = [],
  ) {
    super(title);
    this.name = "ApiError";
  }

  /** Ошибки полей в виде словаря «поле → сообщение» (первое сообщение по полю). */
  fieldErrors(): Record<string, string> {
    const out: Record<string, string> = {};
    for (const v of this.violations) {
      if (!(v.field in out)) out[v.field] = v.message;
    }
    return out;
  }
}

const STATUS_TITLES: Record<number, string> = {
  400: "Некорректный запрос",
  401: "Требуется вход в систему",
  403: "Недостаточно прав",
  404: "Не найдено",
  409: "Конфликт состояния",
  422: "Ошибка валидации",
  429: "Слишком много запросов, повторите позже",
  500: "Внутренняя ошибка сервера",
  502: "Сервер недоступен",
  503: "Сервис временно недоступен",
  504: "Сервер не ответил вовремя",
};

/**
 * Разбор тела ошибки: Problem Details {title, status, violations}, а также формат точки входа
 * JWT-файрвола {code, message} (например, «JWT Token not found»).
 */
export function problemFromBody(status: number, body: unknown): ApiError {
  const fallback = STATUS_TITLES[status] ?? (status ? `Ошибка ${status}` : "Нет связи с сервером");
  if (body && typeof body === "object") {
    const b = body as Record<string, unknown>;
    const title = typeof b.title === "string" && b.title ? b.title : undefined;
    const violations = Array.isArray(b.violations)
      ? (b.violations as unknown[])
          .filter((v): v is Violation => !!v && typeof v === "object" && "field" in v && "message" in v)
          .map((v) => ({ field: String(v.field), message: String(v.message) }))
      : [];
    const st = typeof b.status === "number" ? b.status : status;
    // Сообщения JWT-бандла — на английском; показываем русский заголовок по статусу.
    return new ApiError(st, title ?? STATUS_TITLES[st] ?? fallback, violations);
  }
  return new ApiError(status, fallback);
}

/** Привести любую ошибку (axios, сетевую, прочую) к ApiError. */
export async function toApiError(e: unknown): Promise<ApiError> {
  if (e instanceof ApiError) return e;
  if (isAxiosError(e)) {
    const status = e.response?.status ?? 0;
    let data: unknown = e.response?.data;
    if (typeof Blob !== "undefined" && data instanceof Blob) {
      try {
        data = JSON.parse(await data.text());
      } catch {
        data = null;
      }
    } else if (typeof data === "string") {
      try {
        data = JSON.parse(data);
      } catch {
        data = null;
      }
    }
    return problemFromBody(status, data);
  }
  return new ApiError(0, e instanceof Error ? e.message : "Неизвестная ошибка");
}

/** Текст ошибки для показа пользователю. */
export function errorMessage(e: unknown): string {
  if (e instanceof ApiError) {
    if (e.violations.length && e.title === "Ошибка валидации") {
      return `${e.title}: ${e.violations.map((v) => (v.field ? `${v.field} — ${v.message}` : v.message)).join("; ")}`;
    }
    return e.title;
  }
  if (e instanceof Error) return e.message;
  return "Неизвестная ошибка";
}
