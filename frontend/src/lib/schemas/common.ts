import { z } from "zod";
import { parseUserNumber } from "@/lib/format";

/**
 * Необязательное неотрицательное число, вводимое в текстовом поле
 * (допускаются десятичная запятая и пробелы между разрядами).
 */
export const optionalNonNegative = z
  .string()
  .trim()
  .refine((v) => v === "" || parseUserNumber(v) !== null, "Введите число")
  .refine((v) => v === "" || (parseUserNumber(v) ?? 0) >= 0, "Значение не может быть отрицательным");

/** Обязательное число в диапазоне [min, max]; integer — только целые. */
export function numberInRange(min: number, max: number, integer = false) {
  return z
    .string()
    .trim()
    .min(1, "Обязательное поле")
    .refine((v) => parseUserNumber(v) !== null, "Введите число")
    .refine((v) => !integer || Number.isInteger(parseUserNumber(v)), "Введите целое число")
    .refine((v) => {
      const n = parseUserNumber(v);
      return n !== null && n >= min && n <= max;
    }, `Допустимый диапазон: ${String(min).replace(".", ",")} — ${String(max).replace(".", ",")}`);
}

/** Проверка «от ≤ до» для пары строковых полей. */
export function rangeOrdered(from: string, to: string): boolean {
  const a = parseUserNumber(from);
  const b = parseUserNumber(to);
  return a === null || b === null || a <= b;
}
