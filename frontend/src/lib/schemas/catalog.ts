import { z } from "zod";
import { parseUserNumber } from "@/lib/format";
import type { StartupFilterParams } from "@/lib/api/types";
import { optionalNonNegative, rangeOrdered } from "./common";

/** Фильтры каталога (UC-03). Числовые поля — строки формы; суммы — в долларах США. */
export const catalogFilterSchema = z
  .object({
    q: z.string().trim().max(100, "Не более 100 символов"),
    category: z.string(),
    onSale: z.enum(["", "true", "false"]),
    audience: z.enum(["", "B2B", "B2C"]),
    mobile: z.enum(["", "true", "false"]),
    minRevenue: optionalNonNegative,
    maxRevenue: optionalNonNegative,
    minPrice: optionalNonNegative,
    maxPrice: optionalNonNegative,
    minMultiple: optionalNonNegative,
    maxMultiple: optionalNonNegative,
  })
  .refine((v) => rangeOrdered(v.minRevenue, v.maxRevenue), { message: "«До» меньше, чем «от»", path: ["maxRevenue"] })
  .refine((v) => rangeOrdered(v.minPrice, v.maxPrice), { message: "«До» меньше, чем «от»", path: ["maxPrice"] })
  .refine((v) => rangeOrdered(v.minMultiple, v.maxMultiple), { message: "«До» меньше, чем «от»", path: ["maxMultiple"] });

export type CatalogFilterValues = z.infer<typeof catalogFilterSchema>;

export const emptyCatalogFilter: CatalogFilterValues = {
  q: "",
  category: "",
  onSale: "",
  audience: "",
  mobile: "",
  minRevenue: "",
  maxRevenue: "",
  minPrice: "",
  maxPrice: "",
  minMultiple: "",
  maxMultiple: "",
};

const bool = (v: string): boolean | undefined => (v === "" ? undefined : v === "true");
const num = (v: string): number | undefined => parseUserNumber(v) ?? undefined;

/** Значения формы → параметры запроса GET /api/startups. */
export function toStartupParams(v: CatalogFilterValues): StartupFilterParams {
  return {
    q: v.q.trim() || undefined,
    category: v.category || undefined,
    onSale: bool(v.onSale),
    audience: v.audience || undefined,
    mobile: bool(v.mobile),
    minRevenue: num(v.minRevenue),
    maxRevenue: num(v.maxRevenue),
    minPrice: num(v.minPrice),
    maxPrice: num(v.maxPrice),
    minMultiple: num(v.minMultiple),
    maxMultiple: num(v.maxMultiple),
  };
}
