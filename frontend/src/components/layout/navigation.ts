import type { SvgIconComponent } from "@mui/icons-material";
import StorefrontOutlined from "@mui/icons-material/StorefrontOutlined";
import DashboardOutlined from "@mui/icons-material/DashboardOutlined";
import TrendingUpOutlined from "@mui/icons-material/TrendingUpOutlined";
import CompareArrowsOutlined from "@mui/icons-material/CompareArrowsOutlined";
import BubbleChartOutlined from "@mui/icons-material/BubbleChartOutlined";
import ReportProblemOutlined from "@mui/icons-material/ReportProblemOutlined";
import InsightsOutlined from "@mui/icons-material/InsightsOutlined";
import StarBorderOutlined from "@mui/icons-material/StarBorderOutlined";
import NotificationsNoneOutlined from "@mui/icons-material/NotificationsNoneOutlined";
import SyncOutlined from "@mui/icons-material/SyncOutlined";
import TuneOutlined from "@mui/icons-material/TuneOutlined";
import PeopleOutlined from "@mui/icons-material/PeopleOutlined";
import LoginOutlined from "@mui/icons-material/LoginOutlined";
import PersonAddOutlined from "@mui/icons-material/PersonAddOutlined";
import type { Role } from "@/lib/api/types";

export interface NavItem {
  href: string;
  label: string;
  icon: SvgIconComponent;
}

export interface NavSection {
  title?: string;
  /** null — раздел только для гостя; undefined — для всех. */
  role?: Role | null;
  items: NavItem[];
}

/** Боковое меню по ролям: гость — каталог, вход, регистрация; аналитик — аналитика; администратор — ещё администрирование. */
export const NAV: NavSection[] = [
  { items: [{ href: "/", label: "Каталог стартапов", icon: StorefrontOutlined }] },
  {
    title: "Аналитика",
    role: "ROLE_ANALYST",
    items: [
      { href: "/dashboard", label: "Дашборд рынка", icon: DashboardOutlined },
      { href: "/trends", label: "Тенденции", icon: TrendingUpOutlined },
      { href: "/compare", label: "Сравнение групп", icon: CompareArrowsOutlined },
      { href: "/segments", label: "Сегменты", icon: BubbleChartOutlined },
      { href: "/anomalies", label: "Аномалии", icon: ReportProblemOutlined },
      { href: "/models", label: "Качество моделей", icon: InsightsOutlined },
    ],
  },
  {
    title: "Личное",
    role: "ROLE_ANALYST",
    items: [
      { href: "/watchlist", label: "Избранное", icon: StarBorderOutlined },
      { href: "/notifications", label: "Уведомления", icon: NotificationsNoneOutlined },
    ],
  },
  {
    title: "Администрирование",
    role: "ROLE_ADMIN",
    items: [
      { href: "/admin/sync", label: "Синхронизация", icon: SyncOutlined },
      { href: "/admin/models", label: "Модели и правила", icon: TuneOutlined },
      { href: "/admin/users", label: "Пользователи", icon: PeopleOutlined },
    ],
  },
  {
    role: null,
    items: [
      { href: "/login", label: "Вход", icon: LoginOutlined },
      { href: "/register", label: "Регистрация", icon: PersonAddOutlined },
    ],
  },
];

export function isActive(pathname: string, href: string): boolean {
  if (href === "/") return pathname === "/" || pathname.startsWith("/startups");
  return pathname === href || pathname.startsWith(`${href}/`);
}
