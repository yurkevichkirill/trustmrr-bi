import { describe, expect, it } from "vitest";
import {
  convertUsd,
  formatCompact,
  formatDate,
  formatDuration,
  formatInteger,
  formatMoney,
  formatMultiple,
  formatNumber,
  formatPercent,
  formatPValue,
  formatShare,
  parseApiDate,
  parseUserNumber,
} from "../format";

/** Intl ru-RU разделяет разряды неразрывным пробелом (U+00A0 или узким U+202F) — нормализуем для сравнения. */
const n = (s: string) => s.replace(/[  ]/g, " ");

describe("форматирование чисел (ru-RU)", () => {
  it("десятичная запятая и пробелы между разрядами", () => {
    expect(n(formatNumber(1234567.891, 2))).toBe("1 234 567,89");
    expect(formatNumber(2.7758, 2)).toBe("2,78");
    expect(formatNumber(0.5, 2, 2)).toBe("0,50");
  });
  it("целые числа округляются", () => {
    expect(n(formatInteger(13472))).toBe("13 472");
    expect(formatInteger(2.6)).toBe("3");
  });
  it("пустые и нечисловые значения — прочерк", () => {
    expect(formatNumber(null)).toBe("—");
    expect(formatNumber(undefined)).toBe("—");
    expect(formatNumber(Number.NaN)).toBe("—");
    expect(formatPercent(null)).toBe("—");
    expect(formatMoney(null)).toBe("—");
  });
  it("компактная запись", () => {
    expect(n(formatCompact(53602557))).toBe("53,6 млн");
  });
  it("проценты, доли, мультипликатор", () => {
    expect(n(formatPercent(53.7708))).toBe("53,8 %");
    expect(n(formatPercent(-18.9114, 1, true))).toBe("-18,9 %");
    expect(n(formatPercent(12.3, 1, true))).toBe("+12,3 %");
    expect(n(formatShare(0.4476))).toBe("44,8 %");
    expect(formatMultiple(2.775834)).toBe("2,78×");
  });
  it("p-значение", () => {
    expect(formatPValue(0.016)).toBe("0,016");
    expect(formatPValue(0.0000123)).toBe("< 0,001");
    expect(formatPValue(0.3)).toBe("0,300");
  });
});

describe("суммы в валютах", () => {
  it("доллары по умолчанию", () => {
    expect(n(formatMoney(1234567))).toBe("1 234 567 $");
    expect(n(formatMoney(12.5))).toBe("12,5 $");
  });
  it("пересчёт в BYN по курсу НБ РБ", () => {
    expect(convertUsd(100, "BYN", 2.9954)).toBeCloseTo(299.54);
    expect(n(formatMoney(1000, { currency: "BYN", rate: 2.9954 }))).toBe("2 995 BYN");
  });
  it("без курса сумма в BYN не выводится", () => {
    expect(convertUsd(100, "BYN", null)).toBeNull();
    expect(formatMoney(100, { currency: "BYN" })).toBe("—");
  });
  it("компактные суммы", () => {
    expect(n(formatMoney(53602557, { compact: true }))).toBe("53,6 млн $");
  });
});

describe("даты из API", () => {
  it("формат PostgreSQL «YYYY-MM-DD HH:MM:SS+00» разбирается как UTC", () => {
    const d = parseApiDate("2026-11-25 11:08:02+00");
    expect(d?.toISOString()).toBe("2026-11-25T11:08:02.000Z");
  });
  it("ISO 8601 и дата без времени", () => {
    expect(parseApiDate("2026-11-25T11:15:04+00:00")?.toISOString()).toBe("2026-11-25T11:15:04.000Z");
    expect(formatDate("2026-09-17")).toBe("17.09.2026");
    expect(parseApiDate("мусор")).toBeNull();
    expect(formatDate(null)).toBe("—");
  });
  it("длительность", () => {
    expect(formatDuration("2026-11-25 11:06:18+00", "2026-11-25 11:07:56+00")).toBe("1 мин 38 с");
    expect(formatDuration(null, "2026-11-25 11:07:56+00")).toBe("—");
  });
});

describe("ввод чисел пользователем", () => {
  it("допускает запятую и пробелы", () => {
    expect(parseUserNumber("1 000,5")).toBe(1000.5);
    expect(parseUserNumber("2.5")).toBe(2.5);
    expect(parseUserNumber("")).toBeNull();
    expect(parseUserNumber("abc")).toBeNull();
  });
});
