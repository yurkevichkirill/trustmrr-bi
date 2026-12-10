import { describe, expect, it } from "vitest";
import { loginSchema, registerSchema } from "../schemas/auth";
import { catalogFilterSchema, emptyCatalogFilter, toStartupParams } from "../schemas/catalog";
import { anomalyReviewSchema, modelParamsSchema, subscriptionSchema, toModelParams, watchlistNoteSchema } from "../schemas/forms";

const errors = (r: { success: boolean; error?: { issues: { path: PropertyKey[]; message: string }[] } }) =>
  Object.fromEntries((r.error?.issues ?? []).map((i) => [i.path.join("."), i.message]));

describe("вход", () => {
  it("корректные данные", () => {
    expect(loginSchema.safeParse({ email: "analyst@example.com", password: "Passw0rd!" }).success).toBe(true);
  });
  it("некорректный email и пустой пароль", () => {
    const r = loginSchema.safeParse({ email: "bad", password: "" });
    expect(errors(r)).toMatchObject({ email: "Некорректный адрес электронной почты", password: "Введите пароль" });
  });
});

describe("регистрация — правила как на backend", () => {
  const valid = { email: "new@example.com", fullName: "Иван Петров", password: "Secret123", confirm: "Secret123" };
  it("корректные данные", () => {
    expect(registerSchema.safeParse(valid).success).toBe(true);
  });
  it("ФИО 2–120 символов", () => {
    expect(errors(registerSchema.safeParse({ ...valid, fullName: "И" }))).toHaveProperty("fullName");
    expect(errors(registerSchema.safeParse({ ...valid, fullName: "x".repeat(121) }))).toHaveProperty("fullName");
  });
  it("пароль не короче 8 символов, с буквами и цифрами", () => {
    expect(errors(registerSchema.safeParse({ ...valid, password: "Ab1", confirm: "Ab1" })).password).toBe("Не менее 8 символов");
    expect(errors(registerSchema.safeParse({ ...valid, password: "onlyletters", confirm: "onlyletters" })).password).toBe(
      "Пароль должен содержать буквы и цифры",
    );
    expect(errors(registerSchema.safeParse({ ...valid, password: "12345678", confirm: "12345678" })).password).toBe(
      "Пароль должен содержать буквы и цифры",
    );
    expect(registerSchema.safeParse({ ...valid, password: "пароль123", confirm: "пароль123" }).success).toBe(true);
  });
  it("пароли должны совпадать", () => {
    expect(errors(registerSchema.safeParse({ ...valid, confirm: "Other1234" })).confirm).toBe("Пароли не совпадают");
  });
});

describe("фильтры каталога", () => {
  it("пустые фильтры допустимы и не попадают в запрос", () => {
    expect(catalogFilterSchema.safeParse(emptyCatalogFilter).success).toBe(true);
    const p = toStartupParams(emptyCatalogFilter);
    expect(Object.values(p).every((v) => v === undefined)).toBe(true);
  });
  it("числа с запятой и булевы значения преобразуются в параметры API", () => {
    const v = { ...emptyCatalogFilter, minRevenue: "1 000,5", onSale: "true" as const, mobile: "false" as const, audience: "B2B" as const, q: "  ai " };
    expect(catalogFilterSchema.safeParse(v).success).toBe(true);
    expect(toStartupParams(v)).toMatchObject({ minRevenue: 1000.5, onSale: true, mobile: false, audience: "B2B", q: "ai" });
  });
  it("отрицательные и нечисловые значения отклоняются", () => {
    expect(errors(catalogFilterSchema.safeParse({ ...emptyCatalogFilter, minPrice: "-5" })).minPrice).toBe("Значение не может быть отрицательным");
    expect(errors(catalogFilterSchema.safeParse({ ...emptyCatalogFilter, maxMultiple: "abc" })).maxMultiple).toBe("Введите число");
  });
  it("«до» не меньше «от»", () => {
    expect(errors(catalogFilterSchema.safeParse({ ...emptyCatalogFilter, minRevenue: "500", maxRevenue: "100" })).maxRevenue).toBe(
      "«До» меньше, чем «от»",
    );
  });
});

describe("формы аналитика и администратора", () => {
  it("заметка к избранному — до 1000 символов", () => {
    expect(watchlistNoteSchema.safeParse({ note: "x".repeat(1000) }).success).toBe(true);
    expect(watchlistNoteSchema.safeParse({ note: "x".repeat(1001) }).success).toBe(false);
  });
  it("решение по аномалии: отклонение требует комментария", () => {
    expect(anomalyReviewSchema.safeParse({ decision: "CONFIRM", comment: "" }).success).toBe(true);
    expect(errors(anomalyReviewSchema.safeParse({ decision: "REJECT", comment: " " })).comment).toBe("Укажите причину отклонения");
    expect(anomalyReviewSchema.safeParse({ decision: "MAYBE", comment: "" }).success).toBe(false);
  });
  it("подписка — только известные типы аномалий", () => {
    expect(subscriptionSchema.safeParse({ anomalyType: "OVERPRICED", category: "", watchlistOnly: true, isActive: true }).success).toBe(true);
    expect(subscriptionSchema.safeParse({ anomalyType: "UNKNOWN", category: "", watchlistOnly: false, isActive: true }).success).toBe(false);
  });
  it("параметры модели — диапазоны ModelParamsRequest", () => {
    const ok = { minRevenueUsd: "100", anomalyKSigma: "2,5", minR2: "0,6", growthClipLowPct: "1", growthClipHighPct: "99", clusterCount: "", withClusters: false };
    expect(modelParamsSchema.safeParse(ok).success).toBe(true);
    expect(toModelParams(ok)).toEqual({ minRevenueUsd: 100, anomalyKSigma: 2.5, minR2: 0.6, growthClipLowPct: 1, growthClipHighPct: 99, clusterCount: null });
    expect(errors(modelParamsSchema.safeParse({ ...ok, anomalyKSigma: "6" }))).toHaveProperty("anomalyKSigma");
    expect(errors(modelParamsSchema.safeParse({ ...ok, growthClipLowPct: "1,5" })).growthClipLowPct).toBe("Введите целое число");
    expect(errors(modelParamsSchema.safeParse({ ...ok, withClusters: true, clusterCount: "11" })).clusterCount).toBe("Число кластеров — целое от 2 до 10");
  });
});
