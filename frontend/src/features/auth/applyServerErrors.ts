import type { FieldValues, Path, UseFormSetError } from "react-hook-form";
import { ApiError } from "@/lib/api/problem";

/**
 * Перенести ошибки полей из ответа 422 (violations) в форму React Hook Form.
 * Возвращает текст общей ошибки (заголовок Problem Details) для Alert над формой.
 */
export function applyServerErrors<T extends FieldValues>(e: unknown, setError: UseFormSetError<T>, fields: readonly Path<T>[]): string {
  if (e instanceof ApiError) {
    let mapped = 0;
    for (const v of e.violations) {
      if ((fields as readonly string[]).includes(v.field)) {
        setError(v.field as Path<T>, { type: "server", message: v.message });
        mapped++;
      }
    }
    const rest = e.violations.filter((v) => !(fields as readonly string[]).includes(v.field));
    if (mapped > 0 && rest.length === 0) return e.title;
    return rest.length ? `${e.title}: ${rest.map((v) => v.message).join("; ")}` : e.title;
  }
  return e instanceof Error ? e.message : "Неизвестная ошибка";
}
