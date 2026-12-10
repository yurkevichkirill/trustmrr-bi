import { useSyncExternalStore } from "react";

const subscribe = () => () => {};

/**
 * true только в браузере. При статическом экспорте страницы пререндерятся в HTML-оболочку,
 * а всё приложение рендерится на клиенте (SPA): данные, сессия и localStorage доступны только там.
 */
export function useMounted(): boolean {
  return useSyncExternalStore(subscribe, () => true, () => false);
}
