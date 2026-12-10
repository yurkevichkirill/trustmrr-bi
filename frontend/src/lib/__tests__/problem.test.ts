import { AxiosError, AxiosHeaders } from "axios";
import { describe, expect, it } from "vitest";
import { ApiError, problemFromBody, toApiError } from "../api/problem";
import { cleanParams, filenameFromDisposition } from "../api/endpoints";

describe("Problem Details (RFC 9457)", () => {
  it("ошибка валидации с нарушениями по полям", () => {
    const e = problemFromBody(422, {
      type: "about:blank",
      title: "Ошибка валидации",
      status: 422,
      violations: [{ field: "email", message: "Значение адреса электронной почты недопустимо." }],
    });
    expect(e.status).toBe(422);
    expect(e.fieldErrors()).toEqual({ email: "Значение адреса электронной почты недопустимо." });
  });
  it("формат JWT-файрвола {code, message} получает русский заголовок", () => {
    expect(problemFromBody(401, { code: 401, message: "JWT Token not found" }).title).toBe("Требуется вход в систему");
  });
  it("ответ axios без тела — сетевая ошибка", async () => {
    const e = await toApiError(new AxiosError("Network Error"));
    expect(e).toBeInstanceOf(ApiError);
    expect(e.status).toBe(0);
    expect(e.title).toBe("Нет связи с сервером");
  });
  it("ответ 409 из axios", async () => {
    const err = new AxiosError("conflict", "ERR_BAD_REQUEST", undefined, undefined, {
      status: 409,
      statusText: "Conflict",
      headers: {},
      config: { headers: new AxiosHeaders() },
      data: { title: "Аномалия уже рассмотрена", status: 409 },
    });
    const e = await toApiError(err);
    expect(e.status).toBe(409);
    expect(e.title).toBe("Аномалия уже рассмотрена");
  });
});

describe("вспомогательные функции API", () => {
  it("имя файла из Content-Disposition", () => {
    expect(filenameFromDisposition("attachment; filename=trustmrr-market-2026-11-25.csv", "x")).toBe("trustmrr-market-2026-11-25.csv");
    expect(filenameFromDisposition("attachment; filename*=UTF-8''%D0%BE%D1%82%D1%87%D1%91%D1%82.xlsx", "x")).toBe("отчёт.xlsx");
    expect(filenameFromDisposition(undefined, "fallback.xlsx")).toBe("fallback.xlsx");
  });
  it("пустые параметры запроса удаляются", () => {
    expect(cleanParams({ a: 1, b: "", c: undefined, d: null, e: false })).toEqual({ a: 1, e: false });
  });
});
