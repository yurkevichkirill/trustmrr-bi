"use client";

import { Alert, Box, Card, Link as MuiLink, Tooltip } from "@mui/material";
import PhoneIphoneOutlined from "@mui/icons-material/PhoneIphoneOutlined";
import SellOutlined from "@mui/icons-material/SellOutlined";
import { DataGrid, type GridColDef } from "@mui/x-data-grid";
import { keepPreviousData, useQuery } from "@tanstack/react-query";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo } from "react";
import { PageHeader } from "@/components/common/PageHeader";
import { ErrorAlert } from "@/components/common/QueryState";
import { CatalogFilters } from "@/features/catalog/CatalogFilters";
import { FairRatioChip } from "@/features/catalog/FairRatioChip";
import { useMoney } from "@/hooks/useReference";
import { catalogApi } from "@/lib/api/endpoints";
import type { StartupRow, StartupSort } from "@/lib/api/types";
import { formatDate, formatInteger, formatMultiple, formatNumber, formatPercent } from "@/lib/format";
import { toStartupParams } from "@/lib/schemas/catalog";
import { useCatalogState } from "@/store/catalog";
import { useHasRole } from "@/store/session";

/** Поле колонки таблицы → параметр сортировки API. */
const SORT_FIELDS: Record<string, StartupSort> = {
  name: "name",
  revenueLast30d: "revenue",
  askingPrice: "price",
  multiple: "multiple",
  growth30d: "growth",
  ageYears: "age",
  fairRatio: "fairRatio",
};

export default function CatalogPage() {
  const router = useRouter();
  const analyst = useHasRole("ROLE_ANALYST");
  const money = useMoney();
  const { filters, pagination, sort, setPagination, setSort } = useCatalogState();

  const params = useMemo(() => {
    const s = sort[0];
    return {
      ...toStartupParams(filters),
      sort: (s && SORT_FIELDS[s.field]) || "revenue",
      order: (s?.sort ?? "desc") as "asc" | "desc",
      page: pagination.page + 1,
      size: pagination.pageSize,
    };
  }, [filters, pagination, sort]);

  const { data, isFetching, error, refetch } = useQuery({
    queryKey: ["startups", analyst ? "analyst" : "guest", params],
    queryFn: () => catalogApi.list(params),
    placeholderData: keepPreviousData,
  });

  const columns = useMemo<GridColDef<StartupRow>[]>(() => {
    const cols: GridColDef<StartupRow>[] = [
      {
        field: "name",
        headerName: "Название",
        flex: 1,
        minWidth: 170,
        renderCell: ({ row }) => (
          <Box sx={{ display: "flex", alignItems: "center", gap: 0.75, minWidth: 0 }}>
            <MuiLink
              component={Link}
              href={analyst ? `/startups/view?slug=${encodeURIComponent(row.slug)}` : `/login?next=${encodeURIComponent(`/startups/view?slug=${row.slug}`)}`}
              underline="hover"
              sx={{ fontWeight: 500, overflow: "hidden", textOverflow: "ellipsis" }}
              onClick={(e) => e.stopPropagation()}
            >
              {row.name}
            </MuiLink>
            {row.onSale && (
              <Tooltip title="Выставлен на продажу">
                <SellOutlined sx={{ fontSize: 16, color: "primary.main" }} aria-label="На продаже" />
              </Tooltip>
            )}
            {row.isMobileApp && (
              <Tooltip title="Мобильное приложение">
                <PhoneIphoneOutlined sx={{ fontSize: 16, color: "text.secondary" }} />
              </Tooltip>
            )}
          </Box>
        ),
      },
      { field: "category", headerName: "Категория", width: 128, sortable: false, valueGetter: (_v, row) => row.category?.name ?? "—" },
      { field: "targetAudience", headerName: "Ауд.", description: "Целевая аудитория", width: 66, sortable: false, valueFormatter: (v) => v ?? "—" },
      {
        field: "revenueLast30d",
        headerName: "Выручка",
        description: "Выручка за последние 30 дней",
        type: "number",
        width: 142,
        valueFormatter: (v: number | null) => money.format(v),
      },
      {
        field: "askingPrice",
        headerName: "Цена",
        type: "number",
        width: 112,
        valueFormatter: (v: number | null) => money.format(v),
      },
      { field: "multiple", headerName: "Мульт.", description: "Мультипликатор: цена / годовая выручка", type: "number", width: 84, valueFormatter: (v: number | null) => formatMultiple(v) },
      {
        field: "growth30d",
        headerName: "Рост 30 дн.",
        type: "number",
        width: 104,
        valueFormatter: (v: number | null) => formatPercent(v, 1, true),
      },
      {
        field: "ageYears",
        headerName: "Лет",
        description: "Возраст стартапа, лет",
        type: "number",
        width: 64,
        valueFormatter: (v: number | null) => formatNumber(v, 1),
      },
    ];
    if (analyst) {
      cols.push(
        {
          field: "fairPrice",
          headerName: "Справедл. цена",
          description: "Справедливая (модельная) цена по активной модели",
          type: "number",
          width: 122,
          sortable: false,
          valueFormatter: (v: number | null) => money.format(v),
        },
        {
          field: "fairRatio",
          headerName: "Цена / справедл.",
          description: "Отношение цены продажи к справедливой",
          width: 140,
          renderCell: ({ row }) => <FairRatioChip ratio={row.fairRatio} />,
        },
      );
    }
    return cols;
  }, [analyst, money]);

  return (
    <>
      <PageHeader
        title="Каталог стартапов"
        subtitle={
          data
            ? `Найдено: ${formatInteger(data.total)}. Суммы — ${money.currency === "BYN" && money.rate ? `в BYN по курсу НБ РБ на ${formatDate(money.rate.date)}` : "в долларах США"}.`
            : "Стартапы с верифицированной выручкой из последнего снимка TrustMRR"
        }
      />
      {!analyst && (
        <Alert severity="info" sx={{ mb: 2 }}>
          Гостевой режим: доступен каталог без аналитических показателей. Войдите, чтобы увидеть справедливую цену, карточки стартапов и аналитику рынка.
        </Alert>
      )}
      <CatalogFilters />
      {error && (
        <Box sx={{ mb: 2 }}>
          <ErrorAlert error={error} onRetry={() => refetch()} />
        </Box>
      )}
      <Card>
        <DataGrid
          rows={data?.items ?? []}
          columns={columns}
          rowCount={data?.total ?? 0}
          loading={isFetching}
          paginationMode="server"
          sortingMode="server"
          filterMode="server"
          disableColumnFilter
          paginationModel={pagination}
          onPaginationModelChange={setPagination}
          sortModel={sort}
          onSortModelChange={(m) => setSort(m.length ? m : [{ field: "revenueLast30d", sort: "desc" }])}
          sortingOrder={["desc", "asc"]}
          pageSizeOptions={[10, 25, 50, 100]}
          disableRowSelectionOnClick
          onRowClick={({ row }) =>
            router.push(analyst ? `/startups/view?slug=${encodeURIComponent(row.slug)}` : `/login?next=${encodeURIComponent(`/startups/view?slug=${row.slug}`)}`)
          }
          autoHeight
          density="compact"
          sx={{ border: 0, "& .MuiDataGrid-row": { cursor: "pointer" } }}
        />
      </Card>
    </>
  );
}
