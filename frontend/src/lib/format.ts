/**
 * Форматирование чисел, сумм, процентов и дат для русского интерфейса (Intl, локаль ru-RU:
 * десятичная запятая, неразрывный пробел между разрядами).
 */

export type Currency = "USD" | "BYN";

const LOCALE = "ru-RU";
const DASH = "—";

const cache = new Map<string, Intl.NumberFormat>();
function nf(options: Intl.NumberFormatOptions): Intl.NumberFormat {
  const key = JSON.stringify(options);
  let f = cache.get(key);
  if (!f) {
    f = new Intl.NumberFormat(LOCALE, options);
    cache.set(key, f);
  }
  return f;
}

function isNum(v: unknown): v is number {
  return typeof v === "number" && Number.isFinite(v);
}

/** Число с заданным максимумом знаков после запятой: 1234.5 → «1 234,5». */
export function formatNumber(v: number | null | undefined, maxDigits = 2, minDigits = 0): string {
  if (!isNum(v)) return DASH;
  return nf({ maximumFractionDigits: maxDigits, minimumFractionDigits: minDigits }).format(v);
}

/** Целое число: 13472 → «13 472». */
export function formatInteger(v: number | null | undefined): string {
  return formatNumber(v === null || v === undefined ? v : Math.round(v), 0);
}

/** Компактная запись: 53 602 557 → «53,6 млн». */
export function formatCompact(v: number | null | undefined, maxDigits = 1): string {
  if (!isNum(v)) return DASH;
  return nf({ notation: "compact", maximumFractionDigits: maxDigits }).format(v);
}

/** Пересчёт суммы из долларов в выбранную валюту по курсу НБ РБ (BYN за 1 USD). */
export function convertUsd(usd: number | null | undefined, currency: Currency, bynPerUsd?: number | null): number | null {
  if (!isNum(usd)) return null;
  if (currency === "USD") return usd;
  return isNum(bynPerUsd) ? usd * bynPerUsd : null;
}

export interface MoneyOptions {
  currency?: Currency;
  /** BYN за 1 USD; обязателен для currency = 'BYN'. */
  rate?: number | null;
  compact?: boolean;
  maxDigits?: number;
}

/**
 * Денежная сумма (исходно в долларах США): 1234567 → «1 234 567 $»; в BYN — «3 698 109 BYN».
 * Без курса сумма в BYN не выводится (прочерк), чтобы не показать доллары под видом рублей.
 */
export function formatMoney(usd: number | null | undefined, opts: MoneyOptions = {}): string {
  const currency = opts.currency ?? "USD";
  const value = convertUsd(usd, currency, opts.rate);
  if (value === null) return DASH;
  const digits = opts.maxDigits ?? (opts.compact ? 1 : Math.abs(value) < 100 ? 2 : 0);
  return nf({
    style: "currency",
    currency,
    currencyDisplay: currency === "BYN" ? "code" : "symbol",
    notation: opts.compact ? "compact" : "standard",
    maximumFractionDigits: digits,
    minimumFractionDigits: 0,
  }).format(value);
}

/** Значение, уже выраженное в процентах: 53.77 → «53,8 %». */
export function formatPercent(v: number | null | undefined, maxDigits = 1, signed = false): string {
  if (!isNum(v)) return DASH;
  const s = nf({ maximumFractionDigits: maxDigits, signDisplay: signed ? "exceptZero" : "auto" }).format(v);
  return `${s} %`;
}

/** Доля 0..1 в процентах: 0.4476 → «44,8 %». */
export function formatShare(v: number | null | undefined, maxDigits = 1): string {
  return isNum(v) ? formatPercent(v * 100, maxDigits) : DASH;
}

/** Мультипликатор (цена / годовая выручка): 2.7758 → «2,78×». */
export function formatMultiple(v: number | null | undefined, maxDigits = 2): string {
  return isNum(v) ? `${formatNumber(v, maxDigits, maxDigits)}×` : DASH;
}

/** p-значение: очень малые значения — «< 0,001». */
export function formatPValue(p: number | null | undefined): string {
  if (!isNum(p)) return DASH;
  if (p < 0.001) return "< 0,001";
  return formatNumber(p, 3, 3);
}

/**
 * Разбор даты из API. Backend отдаёт как ISO 8601 («2026-11-25T11:15:04+00:00»), так и формат PostgreSQL
 * («2026-11-25 11:08:02+00»), который не все браузеры разбирают — приводим к ISO.
 */
export function parseApiDate(v: string | null | undefined): Date | null {
  if (!v) return null;
  let s = v.trim();
  if (/^\d{4}-\d{2}-\d{2}$/.test(s)) {
    const [y, m, d] = s.split("-").map(Number);
    return new Date(y, m - 1, d);
  }
  s = s.replace(" ", "T");
  if (/[+-]\d{2}$/.test(s)) s += ":00";
  const d = new Date(s);
  return Number.isNaN(d.getTime()) ? null : d;
}

export function formatDate(v: string | null | undefined): string {
  const d = parseApiDate(v);
  return d ? d.toLocaleDateString(LOCALE, { day: "2-digit", month: "2-digit", year: "numeric" }) : DASH;
}

export function formatDateTime(v: string | null | undefined): string {
  const d = parseApiDate(v);
  return d
    ? d.toLocaleString(LOCALE, { day: "2-digit", month: "2-digit", year: "numeric", hour: "2-digit", minute: "2-digit" })
    : DASH;
}

/** Длительность между двумя отметками времени: «1 мин 38 с». */
export function formatDuration(from: string | null | undefined, to: string | null | undefined): string {
  const a = parseApiDate(from);
  const b = parseApiDate(to);
  if (!a || !b) return DASH;
  const sec = Math.max(0, Math.round((b.getTime() - a.getTime()) / 1000));
  const h = Math.floor(sec / 3600);
  const m = Math.floor((sec % 3600) / 60);
  const s = sec % 60;
  return [h ? `${h} ч` : "", m ? `${m} мин` : "", `${s} с`].filter(Boolean).join(" ");
}

/** Разбор числа, введённого пользователем: допускает десятичную запятую и пробелы между разрядами. */
export function parseUserNumber(v: string | null | undefined): number | null {
  if (v === null || v === undefined) return null;
  const s = v.replace(/[\s ]/g, "").replace(",", ".");
  if (s === "") return null;
  const n = Number(s);
  return Number.isFinite(n) ? n : null;
}
