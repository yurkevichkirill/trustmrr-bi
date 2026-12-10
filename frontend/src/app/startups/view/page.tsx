"use client";

import { Alert, Box, Button, Card, CardContent, Chip, Grid, Link as MuiLink, List, ListItem, ListItemText, Stack, Typography } from "@mui/material";
import OpenInNewOutlined from "@mui/icons-material/OpenInNewOutlined";
import { useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense } from "react";
import { RequireRole } from "@/components/auth/RequireRole";
import { BackButton } from "@/components/common/BackButton";
import { MetricList } from "@/components/common/MetricList";
import { ErrorAlert, Loading } from "@/components/common/QueryState";
import { FairPriceBlock } from "@/features/startup/FairPriceBlock";
import { WatchlistButton } from "@/features/startup/WatchlistButton";
import { useMoney } from "@/hooks/useReference";
import { catalogApi } from "@/lib/api/endpoints";
import type { StartupCard } from "@/lib/api/types";
import {
  formatDate,
  formatDateTime,
  formatInteger,
  formatMultiple,
  formatNumber,
  formatPercent,
  formatShare,
} from "@/lib/format";
import { ANOMALY_STATUS_COLORS, ANOMALY_STATUS_LABELS, ANOMALY_TYPE_LABELS, FUNDING_LABELS, RULE_ACTION_LABELS, TIER_LABELS } from "@/lib/labels";

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <Card>
      <CardContent>
        <Typography variant="h6" gutterBottom>
          {title}
        </Typography>
        {children}
      </CardContent>
    </Card>
  );
}

function CardView({ s }: { s: StartupCard }) {
  const money = useMoney();
  const yesNo = (v: boolean | null) => (v === null ? "—" : v ? "Да" : "Нет");

  return (
    <>
      <BackButton fallback="/" />
      <Stack direction={{ xs: "column", md: "row" }} spacing={2} sx={{ mb: 3, justifyContent: "space-between", alignItems: { md: "flex-start" } }}>
        <Box sx={{ minWidth: 0 }}>
          <Typography variant="h4" component="h1">
            {s.name}
          </Typography>
          <Stack direction="row" spacing={1} sx={{ mt: 1, flexWrap: "wrap", gap: 1 }}>
            {s.category && <Chip label={s.category.name} size="small" />}
            {s.targetAudience && <Chip label={s.targetAudience} size="small" variant="outlined" />}
            <Chip label={s.isMobileApp ? "Мобильное приложение" : "Веб"} size="small" variant="outlined" />
            {s.onSale ? <Chip label="На продаже" size="small" color="primary" /> : <Chip label="Не продаётся" size="small" variant="outlined" />}
            {s.segment && (
              <Chip
                label={`Сегмент ${s.segment.number}: ${s.segment.label}`}
                size="small"
                variant="outlined"
                color="primary"
                component={Link}
                href={`/segments?number=${s.segment.number}`}
                clickable
              />
            )}
          </Stack>
          {s.description && (
            <Typography color="text.secondary" sx={{ mt: 1.5, maxWidth: 880 }}>
              {s.description}
            </Typography>
          )}
        </Box>
        <Stack direction="row" spacing={1} sx={{ flexShrink: 0, flexWrap: "wrap", gap: 1 }}>
          <WatchlistButton slug={s.slug} name={s.name} />
          {s.trustmrrUrl && (
            <Button variant="outlined" endIcon={<OpenInNewOutlined />} href={s.trustmrrUrl} target="_blank" rel="noopener noreferrer">
              Листинг TrustMRR
            </Button>
          )}
        </Stack>
      </Stack>

      <Grid container spacing={2}>
        <Grid size={{ xs: 12, lg: 7 }}>
          <Stack spacing={2}>
            <Section title="Выручка и продажа">
              <MetricList
                items={[
                  { label: `Выручка за 30 дней`, value: money.format(s.revenueLast30d) },
                  { label: "MRR", value: money.format(s.mrr) },
                  { label: "Годовая выручка (ARR)", value: money.format(s.arr) },
                  { label: "Общая выручка", value: money.format(s.revenueTotal) },
                  { label: "Рост выручки за 30 дней", value: formatPercent(s.growth30d, 1, true) },
                  { label: "Рост MRR за 30 дней", value: formatPercent(s.growthMrr30d, 1, true) },
                  { label: "Доля подписочной выручки", value: formatShare(s.mrrShare) },
                  { label: "Маржа прибыли", value: formatPercent(s.profitMargin30d) },
                  { label: "Активные подписки", value: formatInteger(s.activeSubscriptions) },
                  { label: "Цена продажи", value: money.format(s.askingPrice) },
                  { label: "Прежняя цена", value: money.format(s.previousAskingPrice) },
                  { label: "Снижение цены", value: formatPercent(s.priceDropPct, 1, true) },
                  { label: "Мультипликатор", value: formatMultiple(s.multiple), hint: "Цена продажи / годовая выручка" },
                  { label: "Выставлен на продажу", value: formatDate(s.firstListedForSaleAt) },
                  { label: "Тариф листинга", value: s.listingTier ? (TIER_LABELS[s.listingTier] ?? s.listingTier) : "—" },
                  { label: "Офферы покупателей", value: formatInteger(s.offerCount) },
                  { label: "Просмотры листинга", value: formatInteger(s.pageviewCount) },
                ]}
              />
            </Section>
            <Section title="Профиль и трафик">
              <MetricList
                items={[
                  { label: "Дата основания", value: formatDate(s.foundedDate) },
                  { label: "Возраст, лет", value: formatNumber(s.ageYears, 1) },
                  { label: "Страна", value: s.countryCode ?? "—" },
                  { label: "Размер команды", value: s.teamSize ?? "—" },
                  { label: "Финансирование", value: s.fundingStatus ? (FUNDING_LABELS[s.fundingStatus] ?? s.fundingStatus) : "—" },
                  { label: "Модель оплаты", value: s.pricingModel ?? "—" },
                  { label: "Тип бизнеса", value: s.businessType ?? "—" },
                  { label: "Платёжный провайдер", value: s.paymentProvider ?? "—" },
                  { label: "Merchant of Record", value: yesNo(s.isMerchantOfRecord) },
                  { label: "Посетители за 30 дней", value: formatInteger(s.visitors30d) },
                  { label: "Выручка на посетителя", value: money.format(s.revenuePerVisitor, { maxDigits: 2 }) },
                  { label: "Показы в Google за 30 дней", value: formatInteger(s.googleImpressions30d) },
                  { label: "Domain Rating", value: formatInteger(s.domainRating) },
                  { label: "Подписчики в X", value: s.xHandle ? `${formatInteger(s.xFollowerCount)} (@${s.xHandle})` : formatInteger(s.xFollowerCount) },
                  { label: "Данные получены", value: formatDateTime(s.fetchedAt) },
                ]}
              />
            </Section>
            <Section title="Технологический стек">
              {s.technologies.length ? (
                <Stack direction="row" sx={{ flexWrap: "wrap", gap: 1 }}>
                  {s.technologies.map((t) => (
                    <Chip key={t} label={t} size="small" variant="outlined" />
                  ))}
                </Stack>
              ) : (
                <Typography color="text.secondary">Сведений о технологиях нет.</Typography>
              )}
            </Section>
          </Stack>
        </Grid>
        <Grid size={{ xs: 12, lg: 5 }}>
          <Stack spacing={2}>
            <FairPriceBlock slug={s.slug} />
            <Section title="Открытые аномалии">
              {s.openAnomalies.length ? (
                <List dense disablePadding>
                  {s.openAnomalies.map((a) => (
                    <ListItem key={a.id} disableGutters secondaryAction={<Chip size="small" color={ANOMALY_STATUS_COLORS[a.status]} label={ANOMALY_STATUS_LABELS[a.status]} />}>
                      <ListItemText
                        primary={
                          <MuiLink component={Link} href={`/anomalies/view?id=${a.id}`}>
                            {ANOMALY_TYPE_LABELS[a.type] ?? a.type}
                          </MuiLink>
                        }
                        secondary={`Сила отклонения: ${formatNumber(Number(a.score), 2)}`}
                      />
                    </ListItem>
                  ))}
                </List>
              ) : (
                <Typography color="text.secondary">Открытых аномалий нет.</Typography>
              )}
            </Section>
            <Section title="Качество данных">
              {s.qualityFlags.length ? (
                <Stack spacing={1}>
                  {s.qualityFlags.map((f) => (
                    <Alert key={f.code} severity={f.action === "FLAG" ? "info" : "warning"} icon={false}>
                      <strong>{f.code}</strong> — {f.description}
                      <Typography variant="caption" component="div" color="text.secondary">
                        Действие: {RULE_ACTION_LABELS[f.action] ?? f.action}
                      </Typography>
                    </Alert>
                  ))}
                </Stack>
              ) : (
                <Typography color="text.secondary">Правила целостности нарушений не выявили.</Typography>
              )}
            </Section>
          </Stack>
        </Grid>
      </Grid>
    </>
  );
}

function StartupView() {
  const slug = useSearchParams().get("slug") ?? "";
  const { data, isLoading, error, refetch } = useQuery({
    queryKey: ["startup", slug],
    queryFn: () => catalogApi.card(slug),
    enabled: !!slug,
  });
  if (!slug) return <Alert severity="warning">Не указан стартап (параметр slug).</Alert>;
  if (isLoading) return <Loading />;
  if (error) return <ErrorAlert error={error} onRetry={() => refetch()} />;
  return data ? <CardView s={data} /> : null;
}

export default function StartupPage() {
  return (
    <RequireRole role="ROLE_ANALYST">
      <Suspense fallback={<Loading />}>
        <StartupView />
      </Suspense>
    </RequireRole>
  );
}
