/**
 * Скриншоты ключевых экранов для руководства пользователя (ПЗ).
 * Запуск: BASE_URL=http://localhost:8081 npm run screenshots
 * Браузер — установленный Google Chrome (CHROME_PATH), библиотека — playwright-core.
 */
import { mkdir } from "node:fs/promises";
import { chromium, request } from "playwright-core";

const BASE = process.env.BASE_URL ?? "http://localhost:8081";
const OUT = new URL("../screenshots/", import.meta.url).pathname;
const CHROME = process.env.CHROME_PATH ?? "/usr/bin/google-chrome";
const ADMIN = { email: process.env.ADMIN_EMAIL ?? "admin@example.com", password: process.env.ADMIN_PASSWORD ?? "Admin123!" };
const ONLY = process.env.ONLY ? process.env.ONLY.split(",") : null;

await mkdir(OUT, { recursive: true });

// Подбор сущностей для карточек через API
const api = await request.newContext({ baseURL: BASE });
const login = await (await api.post("/api/auth/login", { data: ADMIN })).json();
const auth = { headers: { Authorization: `Bearer ${login.accessToken}` } };
const startups = await (await api.get("/api/startups?onSale=true&sort=revenue&order=desc&size=100", auth)).json();
const startup = startups.items.find((s) => s.fairPrice !== null && s.multiple !== null) ?? startups.items[0];
const anomalies = await (await api.get("/api/anomalies?type=OVERPRICED&status=NEW&size=1", auth)).json();
const anomalyId = anomalies.items[0]?.id ?? (await (await api.get("/api/anomalies?size=1", auth)).json()).items[0]?.id;
await api.dispose();

const browser = await chromium.launch({ executablePath: CHROME, headless: true });
const VIEWPORT = { width: 1440, height: 900 };
const context = await browser.newContext({ viewport: VIEWPORT, locale: "ru-RU", deviceScaleFactor: 1 });
const page = await context.newPage();
const errors = [];
page.on("pageerror", (e) => errors.push(`${page.url()}: ${e.message}`));
page.on("console", (m) => m.type() === "error" && errors.push(`${page.url()}: ${m.text()}`));

async function settle() {
  await page.waitForLoadState("networkidle");
  await page.waitForFunction(() => !document.querySelector('[role="progressbar"]'), null, { timeout: 15000 }).catch(() => {});
  await page.waitForTimeout(1600); // анимации графиков Recharts
}

async function shot(name, path, { fullPage = true, before } = {}) {
  if (ONLY && !ONLY.includes(name)) return;
  if (path) await page.goto(BASE + path);
  await settle();
  if (before) await before();
  if (fullPage) {
    // вместо fullPage — высокий viewport: фиксированные шапка и меню отрисовываются корректно
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    await page.setViewportSize({ width: VIEWPORT.width, height: Math.max(VIEWPORT.height, height) });
    await page.waitForTimeout(800);
  }
  await page.screenshot({ path: `${OUT}${name}.png` });
  await page.setViewportSize(VIEWPORT);
  console.log(`✓ ${name}.png  ${page.url()}`);
}

// 1. Вход (гость)
await shot("01-login", "/login", { fullPage: false });
await shot("02-register", "/register", { fullPage: false });
await shot("03-catalog-guest", "/", { fullPage: false });

// Вход через форму
await page.goto(`${BASE}/login`);
await page.getByLabel("Email").fill(ADMIN.email);
await page.getByLabel("Пароль").fill(ADMIN.password);
await page.getByRole("button", { name: "Войти" }).click();
await page.waitForURL(`${BASE}/`);

await shot("04-catalog", "/", { fullPage: false });
await shot("05-startup-card", `/startups/view?slug=${encodeURIComponent(startup.slug)}`);
await shot("06-dashboard", "/dashboard");
await shot("07-trends", "/trends");
await shot("08-compare", "/compare?", {
  before: async () => {
    await page.getByLabel("Группировка").click();
    await page.getByRole("option", { name: /Категория/ }).click();
    await settle();
  },
});
await shot("09-segments", "/segments");
await shot("10-anomalies", "/anomalies", { fullPage: false });
if (anomalyId) await shot("11-anomaly-card", `/anomalies/view?id=${anomalyId}`);
await shot("12-models", "/models");
await shot("13-watchlist", "/watchlist", { fullPage: false });
await shot("14-notifications", "/notifications");
await shot("15-admin-sync", "/admin/sync");
await shot("16-admin-models", "/admin/models");
await shot("17-admin-users", "/admin/users", { fullPage: false });
await browser.close();
if (errors.length) {
  console.log("\nОшибки в консоли браузера:");
  for (const e of [...new Set(errors)]) console.log(" -", e);
}
