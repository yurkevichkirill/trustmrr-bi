import { describe, expect, it, vi } from "vitest";
import { bearerToken, createRefreshQueue, tokenForRetry } from "../api/refreshQueue";

function deferred<T>() {
  let resolve!: (v: T) => void;
  let reject!: (e: unknown) => void;
  const promise = new Promise<T>((res, rej) => {
    resolve = res;
    reject = rej;
  });
  return { promise, resolve, reject };
}

describe("очередь refresh (single-flight)", () => {
  it("одновременные вызовы используют один запрос refresh", async () => {
    const d = deferred<string | null>();
    const doRefresh = vi.fn(() => d.promise);
    const refresh = createRefreshQueue(doRefresh);
    const calls = [refresh(), refresh(), refresh()];
    expect(doRefresh).toHaveBeenCalledTimes(1);
    d.resolve("new-token");
    await expect(Promise.all(calls)).resolves.toEqual(["new-token", "new-token", "new-token"]);
  });

  it("после завершения следующий вызов выполняет новый refresh", async () => {
    let i = 0;
    const doRefresh = vi.fn(async () => `token-${++i}`);
    const refresh = createRefreshQueue(doRefresh);
    await expect(refresh()).resolves.toBe("token-1");
    await expect(refresh()).resolves.toBe("token-2");
    expect(doRefresh).toHaveBeenCalledTimes(2);
  });

  it("ошибка refresh превращается в null для всех ожидающих", async () => {
    const d = deferred<string | null>();
    const refresh = createRefreshQueue(() => d.promise);
    const calls = [refresh(), refresh()];
    d.reject(new Error("401"));
    await expect(Promise.all(calls)).resolves.toEqual([null, null]);
  });
});

describe("решение по ответу 401", () => {
  it("запрос гостя (без токена) не обновляется", async () => {
    const refresh = vi.fn(async () => "t");
    await expect(tokenForRetry(null, () => null, refresh)).resolves.toBeNull();
    expect(refresh).not.toHaveBeenCalled();
  });

  it("если токен уже обновлён другим запросом — повтор с текущим без refresh", async () => {
    const refresh = vi.fn(async () => "t3");
    await expect(tokenForRetry("t1", () => "t2", refresh)).resolves.toBe("t2");
    expect(refresh).not.toHaveBeenCalled();
  });

  it("истёкший текущий токен — общий refresh", async () => {
    const refresh = vi.fn(async () => "t2");
    await expect(tokenForRetry("t1", () => "t1", refresh)).resolves.toBe("t2");
    expect(refresh).toHaveBeenCalledTimes(1);
  });

  it("несколько одновременных 401 — один refresh", async () => {
    const d = deferred<string | null>();
    const doRefresh = vi.fn(() => d.promise);
    const refresh = createRefreshQueue(doRefresh);
    const results = Promise.all([1, 2, 3].map(() => tokenForRetry("old", () => "old", refresh)));
    d.resolve("fresh");
    await expect(results).resolves.toEqual(["fresh", "fresh", "fresh"]);
    expect(doRefresh).toHaveBeenCalledTimes(1);
  });

  it("refresh не удался — повтор невозможен", async () => {
    await expect(tokenForRetry("old", () => "old", async () => null)).resolves.toBeNull();
  });

  it("разбор заголовка Authorization", () => {
    expect(bearerToken("Bearer abc.def")).toBe("abc.def");
    expect(bearerToken(undefined)).toBeNull();
    expect(bearerToken("Basic x")).toBeNull();
  });
});
