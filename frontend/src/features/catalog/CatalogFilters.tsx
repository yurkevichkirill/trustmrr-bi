"use client";

import { Box, Button, Card, CardContent, Grid, InputAdornment, MenuItem, Stack, TextField, Typography } from "@mui/material";
import SearchOutlined from "@mui/icons-material/SearchOutlined";
import FilterAltOffOutlined from "@mui/icons-material/FilterAltOffOutlined";
import { zodResolver } from "@hookform/resolvers/zod";
import { Controller, useForm } from "react-hook-form";
import { useEffect } from "react";
import { useCategories } from "@/hooks/useReference";
import { catalogFilterSchema, emptyCatalogFilter, type CatalogFilterValues } from "@/lib/schemas/catalog";
import { useCatalogState } from "@/store/catalog";
import { useSession } from "@/store/session";

type NumField = "minRevenue" | "maxRevenue" | "minPrice" | "maxPrice" | "minMultiple" | "maxMultiple";

/** Форма фильтров каталога (React Hook Form + Zod). Суммы задаются в долларах США. */
export function CatalogFilters() {
  const filters = useCatalogState((s) => s.filters);
  const setFilters = useCatalogState((s) => s.setFilters);
  const authed = useSession((s) => s.status === "authenticated");
  const { data: categories } = useCategories();
  const form = useForm<CatalogFilterValues>({ resolver: zodResolver(catalogFilterSchema), defaultValues: filters });
  const { register, control, handleSubmit, formState, reset } = form;

  useEffect(() => reset(filters), [filters, reset]);

  const num = (name: NumField, label: string) => (
    <TextField
      label={label}
      fullWidth
      inputMode="decimal"
      {...register(name)}
      error={!!formState.errors[name]}
      helperText={formState.errors[name]?.message}
    />
  );

  const select = (name: "category" | "onSale" | "audience" | "mobile", label: string, options: [string, string][], disabled = false, helper?: string) => (
    <Controller
      name={name}
      control={control}
      render={({ field }) => (
        <TextField select label={label} fullWidth {...field} disabled={disabled} helperText={helper}>
          {options.map(([v, l]) => (
            <MenuItem key={v} value={v}>
              {l}
            </MenuItem>
          ))}
        </TextField>
      )}
    />
  );

  return (
    <Card sx={{ mb: 2 }}>
      <CardContent>
        <Box component="form" noValidate onSubmit={handleSubmit((v) => setFilters(v))}>
          <Grid container spacing={2}>
            <Grid size={{ xs: 12, md: 4 }}>
              <TextField
                label="Поиск по названию"
                fullWidth
                {...register("q")}
                error={!!formState.errors.q}
                helperText={formState.errors.q?.message}
                slotProps={{ input: { startAdornment: <InputAdornment position="start"><SearchOutlined fontSize="small" /></InputAdornment> } }}
              />
            </Grid>
            <Grid size={{ xs: 12, sm: 6, md: 2.5 }}>
              {select(
                "category",
                "Категория",
                [["", "Все категории"], ...(categories ?? []).map((c): [string, string] => [c.code, c.name])],
                !authed,
                authed ? undefined : "Доступно после входа",
              )}
            </Grid>
            <Grid size={{ xs: 12, sm: 6, md: 1.5 }}>
              {select("onSale", "Продажа", [["", "Все"], ["true", "На продаже"], ["false", "Не продаётся"]])}
            </Grid>
            <Grid size={{ xs: 6, md: 2 }}>
              {select("audience", "Аудитория", [["", "B2B и B2C"], ["B2B", "B2B"], ["B2C", "B2C"]])}
            </Grid>
            <Grid size={{ xs: 6, md: 2 }}>
              {select("mobile", "Тип продукта", [["", "Все"], ["true", "Мобильное"], ["false", "Веб"]])}
            </Grid>
            <Grid size={{ xs: 6, md: 2 }}>{num("minRevenue", "Выручка от, $")}</Grid>
            <Grid size={{ xs: 6, md: 2 }}>{num("maxRevenue", "Выручка до, $")}</Grid>
            <Grid size={{ xs: 6, md: 2 }}>{num("minPrice", "Цена от, $")}</Grid>
            <Grid size={{ xs: 6, md: 2 }}>{num("maxPrice", "Цена до, $")}</Grid>
            <Grid size={{ xs: 6, md: 2 }}>{num("minMultiple", "Мультипликатор от")}</Grid>
            <Grid size={{ xs: 6, md: 2 }}>{num("maxMultiple", "Мультипликатор до")}</Grid>
          </Grid>
          <Stack direction="row" spacing={1} sx={{ mt: 2, alignItems: "center", flexWrap: "wrap", gap: 1 }}>
            <Button type="submit" variant="contained" startIcon={<SearchOutlined />}>
              Применить
            </Button>
            <Button
              startIcon={<FilterAltOffOutlined />}
              onClick={() => {
                reset(emptyCatalogFilter);
                setFilters(emptyCatalogFilter);
              }}
            >
              Сбросить
            </Button>
            <Typography variant="caption" color="text.secondary" sx={{ ml: "auto" }}>
              Выручка — за 30 дней; суммы в фильтрах — в долларах США; мультипликатор = цена / годовая выручка. Значок ярлыка — стартап на продаже.
            </Typography>
          </Stack>
        </Box>
      </CardContent>
    </Card>
  );
}
