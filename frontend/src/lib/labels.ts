/** Русские подписи кодов и перечислений API. */
import type {
  AnomalyStatus,
  AnomalyType,
  CompareMetric,
  GroupBy,
  QualityFlag,
  Role,
  SyncStatus,
  UserStatus,
} from "./api/types";

export const ROLE_LABELS: Record<Role, string> = {
  ROLE_ANALYST: "Аналитик",
  ROLE_ADMIN: "Администратор",
};

export const USER_STATUS_LABELS: Record<UserStatus, string> = {
  ACTIVE: "Активен",
  BLOCKED: "Заблокирован",
};

export const ANOMALY_TYPE_LABELS: Record<AnomalyType, string> = {
  OVERPRICED: "Цена выше справедливой",
  UNDERPRICED: "Цена ниже справедливой",
  DATA_INCONSISTENCY: "Противоречивые данные",
  EXTREME_GROWTH: "Экстремальный рост",
  OUTLIER: "Выброс",
};
/** Краткие названия типов аномалий для таблиц. */
export const ANOMALY_TYPE_SHORT: Record<AnomalyType, string> = {
  OVERPRICED: "Переоценка",
  UNDERPRICED: "Недооценка",
  DATA_INCONSISTENCY: "Противоречие",
  EXTREME_GROWTH: "Экстр. рост",
  OUTLIER: "Выброс",
};
export const ANOMALY_TYPES = Object.keys(ANOMALY_TYPE_LABELS) as AnomalyType[];

export const ANOMALY_STATUS_LABELS: Record<AnomalyStatus, string> = {
  NEW: "Новая",
  CONFIRMED: "Подтверждена",
  REJECTED: "Отклонена",
  CLOSED: "Закрыта",
};
export const ANOMALY_STATUSES = Object.keys(ANOMALY_STATUS_LABELS) as AnomalyStatus[];

export const ANOMALY_STATUS_COLORS: Record<AnomalyStatus, "warning" | "error" | "default" | "success"> = {
  NEW: "warning",
  CONFIRMED: "error",
  REJECTED: "default",
  CLOSED: "success",
};

export const SYNC_STATUS_LABELS: Record<SyncStatus, string> = {
  REQUESTED: "Запрошена",
  RUNNING: "Выполняется",
  COMPLETED: "Завершена",
  PARTIAL: "Частично",
  FAILED: "Ошибка",
};
export const SYNC_STATUS_COLORS: Record<SyncStatus, "info" | "primary" | "success" | "warning" | "error"> = {
  REQUESTED: "info",
  RUNNING: "primary",
  COMPLETED: "success",
  PARTIAL: "warning",
  FAILED: "error",
};

export const SYNC_SCOPE_LABELS = { ON_SALE: "Выставленные на продажу", FULL: "Полная" } as const;
export const SYNC_TRIGGER_LABELS = { SCHEDULED: "По расписанию", MANUAL: "Вручную" } as const;

export const RULE_ACTION_LABELS: Record<QualityFlag["action"], string> = {
  FLAG: "Пометка",
  IGNORE_FACTOR: "Фактор не используется",
  EXCLUDE_FROM_MODEL: "Исключение из модели",
};

export const MODEL_RUN_STATUS_LABELS: Record<string, string> = {
  TRAINING: "Рассчитывается",
  ACTIVE: "Активна",
  DEGRADED: "Деградирована",
  ARCHIVED: "В архиве",
  FAILED: "Ошибка",
};

export const GROUP_BY_LABELS: Record<GroupBy, string> = {
  audience: "Аудитория (B2B / B2C)",
  mobile: "Тип продукта (мобильное / веб)",
  funding: "Источник финансирования",
  team: "Размер команды",
  category: "Категория",
};

export const METRIC_LABELS: Record<CompareMetric, string> = {
  multiple: "Мультипликатор (цена / годовая выручка)",
  price: "Цена продажи",
  revenue: "Выручка за 30 дней",
  growth: "Рост выручки за 30 дней",
};

/** Единица измерения показателя сравнения (для подписей осей). */
export const METRIC_UNITS: Record<CompareMetric, string> = {
  multiple: "раз",
  price: "долл.",
  revenue: "долл.",
  growth: "%",
};

export const NOTIFICATION_KIND_LABELS = {
  ANOMALY: "Аномалия",
  MODEL_DEGRADED: "Деградация модели",
  SYNC_FAILED: "Сбой синхронизации",
} as const;

export const FUNDING_LABELS: Record<string, string> = {
  "vc-funded": "Венчурное финансирование",
  bootstrapped: "Собственные средства",
};

export const TIER_LABELS: Record<string, string> = {
  free: "Бесплатный",
  starter: "Starter",
  pro: "Pro",
  premium: "Premium",
  нет: "Нет",
};
