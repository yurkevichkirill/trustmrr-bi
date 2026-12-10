/**
 * Логика обновления access-токена при ответе 401 (без зависимостей от axios — покрыта модульными тестами).
 *
 * - Одновременные 401 используют один общий запрос refresh (single-flight): refresh-токен одноразовый
 *   (ротация с обнаружением повторного использования на backend), поэтому параллельные refresh недопустимы —
 *   второй запрос со старым cookie отозвал бы все сессии пользователя.
 * - Если токен уже обновлён другим запросом, пока этот ждал ответа, повторяем с текущим токеном без refresh.
 * - Запросы гостя (без токена) не обновляются: 401 для них — штатный ответ «нужен вход».
 */

export type RefreshFn = () => Promise<string | null>;

/** Обёртка, гарантирующая не более одного одновременного вызова refresh; ошибки превращаются в null. */
export function createRefreshQueue(doRefresh: RefreshFn): RefreshFn {
  let inflight: Promise<string | null> | null = null;
  return () => {
    if (!inflight) {
      inflight = doRefresh()
        .catch(() => null)
        .finally(() => {
          inflight = null;
        });
    }
    return inflight;
  };
}

/**
 * Решение по ответу 401: вернуть токен для повтора запроса или null (повтор невозможен — сессия завершена).
 * @param sentToken токен, с которым ушёл запрос (null — запрос гостя)
 * @param currentToken текущий токен сессии
 * @param refresh общий (single-flight) refresh
 */
export async function tokenForRetry(
  sentToken: string | null,
  currentToken: () => string | null,
  refresh: RefreshFn,
): Promise<string | null> {
  if (!sentToken) return null;
  const current = currentToken();
  if (current && current !== sentToken) return current;
  return refresh();
}

/** Извлечь токен из заголовка «Bearer …». */
export function bearerToken(header: unknown): string | null {
  if (typeof header !== "string") return null;
  const m = /^Bearer\s+(.+)$/i.exec(header);
  return m ? m[1] : null;
}
