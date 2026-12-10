/** Типы ответов REST API backend (по исходникам контроллеров и запросов, см. app/backend/src). */

export type Role = "ROLE_ANALYST" | "ROLE_ADMIN";
export type UserStatus = "ACTIVE" | "BLOCKED";

export interface User {
  id: number;
  email: string;
  fullName: string;
  role: Role;
  status: UserStatus;
  createdAt: string;
}

export interface LoginResponse {
  accessToken: string;
  expiresIn: number;
  user: User;
}

export interface Page<T> {
  items: T[];
  page: number;
  size: number;
  total: number;
  pages: number;
}

export interface Category {
  code: string;
  name: string;
}

export type Audience = "B2B" | "B2C";

export interface StartupRow {
  id: number;
  slug: string;
  name: string;
  category: Category | null;
  targetAudience: Audience | null;
  isMobileApp: boolean;
  revenueLast30d: number | null;
  arr: number | null;
  askingPrice: number | null;
  onSale: boolean;
  multiple: number | null;
  growth30d: number | null;
  ageYears: number | null;
  /** Только для аналитика. */
  fairPrice?: number | null;
  fairRatio?: number | null;
}

export type StartupSort = "revenue" | "price" | "multiple" | "growth" | "name" | "age" | "fairRatio";

export interface StartupFilterParams {
  q?: string;
  category?: string;
  onSale?: boolean;
  minRevenue?: number;
  maxRevenue?: number;
  minPrice?: number;
  maxPrice?: number;
  minMultiple?: number;
  maxMultiple?: number;
  audience?: Audience;
  mobile?: boolean;
  sort?: StartupSort;
  order?: "asc" | "desc";
  page?: number;
  size?: number;
}

export interface QualityFlag {
  code: string;
  description: string;
  action: "FLAG" | "IGNORE_FACTOR" | "EXCLUDE_FROM_MODEL";
}

export interface StartupCard extends StartupRow {
  description: string | null;
  countryCode: string | null;
  foundedDate: string | null;
  paymentProvider: string | null;
  trustmrrUrl: string | null;
  xHandle: string | null;
  teamSize: string | null;
  fundingStatus: string | null;
  pricingModel: string | null;
  businessType: string | null;
  isMerchantOfRecord: boolean | null;
  firstListedForSaleAt: string | null;
  detailsFetchedAt: string | null;
  mrr: number | null;
  revenueTotal: number | null;
  activeSubscriptions: number | null;
  previousAskingPrice: number | null;
  profitMargin30d: number | null;
  growthMrr30d: number | null;
  visitors30d: number | null;
  googleImpressions30d: number | null;
  domainRating: number | null;
  xFollowerCount: number | null;
  listingTier: string | null;
  offerCount: number | null;
  pageviewCount: number | null;
  fetchedAt: string | null;
  mrrShare: number | null;
  revenuePerVisitor: number | null;
  priceDropPct: number | null;
  technologies: string[];
  qualityFlags: QualityFlag[];
  segment: { number: number; label: string } | null;
  openAnomalies: { id: number; type: AnomalyType; status: AnomalyStatus; score: string | number }[];
}

export type FairPrice =
  | { available: false; reason: string }
  | {
      available: true;
      askingPrice: number;
      fairPrice: number;
      ciLow: number;
      ciHigh: number;
      ratio: number;
      residual: number;
      score: number;
      model: { modelRunId: number; nObs: number; r2: number; calculatedAt: string };
    };

export interface WatchlistItem {
  slug: string;
  name: string;
  note: string | null;
  addedAt: string;
  revenueLast30d: number | null;
  askingPrice: number | null;
  onSale: boolean;
  fairPrice: number | null;
}

export interface ExchangeRate {
  currency: string;
  date: string;
  rateByn: number;
  scale: number;
  bynPerUnit: number;
}

// --- Аналитика ---

export interface MarketTotals {
  startups: number;
  onSale: number;
  withRevenue: number;
  zeroRevenuePct: number | null;
  totalRevenue30d: number | null;
  medianRevenue: number | null;
  medianMultiple: number | null;
  medianPrice: number | null;
  top1PctRevenueShare: number | null;
}

export interface MarketCategory {
  code: string;
  name: string;
  startups: number;
  onSale: number;
  withRevenuePct: number | null;
  medianRevenue: number | null;
  medianMultiple: number | null;
  totalRevenue30d: number | null;
}

export interface Market {
  syncRunId: number;
  totals: MarketTotals;
  categories: MarketCategory[];
  multipleHistogram: { label: string; listings: number }[];
}

export interface Trends {
  syncRunId: number;
  growthByCategory: {
    code: string;
    name: string;
    n: number;
    growingPct: number;
    decliningPct: number;
    medianGrowth: number | null;
  }[];
  byAge: { label: string; n: number; medianRevenue: number | null; medianMultiple: number | null; medianPrice: number | null }[];
  priceDrops: { listings: number; withDrop: number; withDropPct: number | null; medianDropPct: number | null };
  priceRevenueElasticity: number | null;
}

export interface BuyerInterest {
  syncRunId: number;
  groups: {
    dimension: "multiple" | "priceDrop" | "tier";
    grp: string;
    n: number;
    meanOffers: number | null;
    meanPageviews: number | null;
    fromValue: number | null;
    toValue: number | null;
  }[];
}

export type GroupBy = "audience" | "mobile" | "funding" | "team" | "category";
export type CompareMetric = "multiple" | "price" | "revenue" | "growth";

export interface Compare {
  groupBy: GroupBy;
  metric: CompareMetric;
  groups: { group: string; n: number; median: number; q1: number; q3: number; mean: number }[];
  test: {
    name: string;
    statistic: number;
    df?: number;
    pValue: number;
    significant: boolean;
    conclusion: string;
  } | null;
  minGroupSize: number;
}

export interface ModelRun {
  id: number;
  syncRunId: number | null;
  status: "TRAINING" | "ACTIVE" | "DEGRADED" | "ARCHIVED" | "FAILED" | string;
  nObs: number | null;
  r2: number | null;
  fStat: number | null;
  fCrit: number | null;
  approxErrorPct: number | null;
  gqF: number | null;
  gqFCrit: number | null;
  bpPValue: number | null;
  residualStd: number | null;
  silhouette: number | null;
  errorMessage: string | null;
  startedAt: string | null;
  finishedAt: string | null;
  activatedAt: string | null;
  homoscedastic: boolean | null;
  significant: boolean | null;
  coefficients?: ModelCoefficient[];
}

export interface ModelCoefficient {
  code: string;
  name: string;
  unit: string | null;
  value: number;
  stdError: number | null;
  stdErrorHc3: number | null;
  tStat: number | null;
  vif: number | null;
}

export type ModelCode = "FAIR_PRICE" | "SEGMENTS";

export interface AnalyticModel {
  code: ModelCode;
  name: string;
  method: string;
  minRevenueUsd: number;
  anomalyKSigma: number;
  minR2: number;
  growthClipLowPct: number;
  growthClipHighPct: number;
  clusterCount: number | null;
  updatedAt: string;
  active: ModelRun | null;
}

export interface Segment {
  number: number;
  label: string;
  size: number;
  centroidRevenueUsd: number;
  centroidGrowthPct: number;
  centroidMrrShare: number;
  centroidAgeYears: number;
}

export interface Segments {
  model: ModelRun | null;
  segments: Segment[];
}

export interface SegmentStartup {
  slug: string;
  name: string;
  distance: number;
  revenueLast30d: number | null;
  growth30d: number | null;
  onSale: boolean;
}

// --- Аномалии ---

export type AnomalyType = "OVERPRICED" | "UNDERPRICED" | "DATA_INCONSISTENCY" | "EXTREME_GROWTH" | "OUTLIER";
export type AnomalyStatus = "NEW" | "CONFIRMED" | "REJECTED" | "CLOSED";

export interface AnomalyRow {
  id: number;
  type: AnomalyType;
  typeName: string;
  status: AnomalyStatus;
  score: number | null;
  firstDetectedAt: string;
  lastDetectedAt: string;
  reviewedAt: string | null;
  reviewComment: string | null;
  slug: string;
  name: string;
  category: string | null;
  ruleCode: string | null;
  ruleDescription: string | null;
  askingPrice: number | null;
  fairPrice: number | null;
  ratio: number | null;
}

export interface AnomalyDetail extends AnomalyRow {
  reviewedBy: string | null;
  revenueLast30d: number | null;
  ciLow: number | null;
  ciHigh: number | null;
  modelRunId: number | null;
}

// --- Уведомления ---

export interface Notification {
  id: number;
  kind: "ANOMALY" | "MODEL_DEGRADED" | "SYNC_FAILED";
  title: string;
  status: "CREATED" | "SENT" | "READ" | "FAILED";
  createdAt: string;
  readAt: string | null;
  anomalyId: number | null;
  slug: string | null;
}

export interface NotificationPage extends Page<Notification> {
  unread: number;
}

export interface Subscription {
  id: number;
  anomalyType: AnomalyType;
  anomalyTypeName?: string;
  category: string | null;
  categoryName?: string | null;
  watchlistOnly: boolean;
  channel: "IN_APP" | "EMAIL";
  isActive: boolean;
}

export interface SubscriptionInput {
  anomalyType: AnomalyType;
  category: string | null;
  watchlistOnly: boolean;
  isActive: boolean;
}

// --- Администрирование ---

export type SyncStatus = "REQUESTED" | "RUNNING" | "COMPLETED" | "PARTIAL" | "FAILED";
export type SyncScope = "ON_SALE" | "FULL";

export interface SyncRun {
  id: number;
  trigger: "SCHEDULED" | "MANUAL";
  scope: SyncScope;
  status: SyncStatus;
  requestedAt: string | null;
  startedAt: string | null;
  finishedAt: string | null;
  lastPage: number | null;
  requestsMade: number | null;
  recordsReceived: number | null;
  errorMessage: string | null;
  requestedBy: string | null;
}

export interface IntegrityRule {
  code: string;
  description: string;
  action: QualityFlag["action"];
  isEnabled: boolean;
  anomalyType: AnomalyType | null;
}

export interface ModelParamsInput {
  minRevenueUsd: number;
  anomalyKSigma: number;
  minR2: number;
  growthClipLowPct: number;
  growthClipHighPct: number;
  clusterCount?: number | null;
}

export type AdminUser = Omit<User, "createdAt"> & { createdAt: string };

export type ReportType = "market" | "trends" | "compare";
export type ReportFormat = "xlsx" | "csv";
