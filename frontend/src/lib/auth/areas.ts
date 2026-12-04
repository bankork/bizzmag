import {
  ArrowLeftRight,
  ClipboardCheck,
  House,
  BadgeCheck,
  BookOpen,
  ChartColumn,
  FileSearch,
  Gift,
  LayoutGrid,
  MoonStar,
  Plus,
  Receipt,
  Scissors,
  ShieldCheck,
  SlidersHorizontal,
  TrendingUp,
  TriangleAlert,
  Upload,
  UserRound,
  UsersRound,
  type LucideIcon,
} from "lucide-react";
import type { AreaKey } from "@/lib/api/types";

/**
 * The three work areas and the permissions that open them. Navigation and
 * page guards use the same definitions, so a link is never shown to a page
 * that would refuse the person.
 */
export type NavItem = {
  href: string;
  label: string;
  permissions: readonly string[];
  icon: LucideIcon;
  /** Menu heading the link sits under (Admin only). */
  group?: string;
  /** Shown as the area's main button rather than a plain link. */
  primary?: boolean;
};

export type AreaDefinition = {
  key: AreaKey;
  href: string;
  title: string;
  description: string;
  permissions: readonly string[];
  nav: readonly NavItem[];
};

export const AREAS: Record<AreaKey, AreaDefinition> = {
  staff: {
    key: "staff",
    href: "/staff/",
    title: "Staff",
    description: "Record the services you perform and see your performance.",
    permissions: ["order.view_open", "execution.submit", "report.own"],
    nav: [
      { href: "/staff/", label: "Today", permissions: ["order.view_open"], icon: House },
      { href: "/staff/work/", label: "My work", permissions: ["execution.submit", "execution.join"], icon: ClipboardCheck },
      { href: "/staff/performance/", label: "Performance", permissions: ["report.own"], icon: ChartColumn },
    ],
  },
  desk: {
    key: "desk",
    href: "/desk/",
    title: "Front desk",
    description: "Open visits, take payments and issue receipts.",
    permissions: ["order.create", "payment.record", "closing.submit"],
    nav: [
      { href: "/desk/visits/new/", label: "New visit", permissions: ["order.create"], icon: Plus, primary: true },
      { href: "/desk/", label: "Visits", permissions: ["order.create"], icon: Scissors },
      { href: "/desk/invoices/", label: "Invoices", permissions: ["invoice.view"], icon: Receipt },
      { href: "/desk/customers/", label: "Customers", permissions: ["customer.view"], icon: UsersRound },
      { href: "/desk/closing/", label: "End of day", permissions: ["closing.submit"], icon: MoonStar },
    ],
  },
  admin: {
    key: "admin",
    href: "/admin/",
    title: "Owner and admin",
    description: "Dashboard, approvals, staff, settings and reports.",
    permissions: ["user.manage", "role.manage", "settings.manage", "dashboard.view", "catalogue.manage", "additional.decide", "discount.approve", "closing.approve", "report.team", "bonus.configure", "bonus.calculate", "bonus.approve", "bonus.pay"],
    nav: [
      { href: "/admin/", label: "Dashboard", permissions: ["user.manage", "role.manage", "settings.manage", "dashboard.view", "catalogue.manage"], icon: LayoutGrid, group: "Overview" },
      { href: "/admin/approvals/", label: "Approvals", permissions: ["additional.decide", "discount.approve"], icon: BadgeCheck, group: "Overview" },
      { href: "/admin/review-queue/", label: "Review queue", permissions: ["dashboard.view"], icon: TriangleAlert, group: "Overview" },
      { href: "/admin/visits/", label: "Visits", permissions: ["order.view_all"], icon: Scissors, group: "Money" },
      { href: "/admin/invoices/", label: "Invoices", permissions: ["invoice.view"], icon: Receipt, group: "Money" },
      { href: "/admin/closings/", label: "Closings", permissions: ["closing.approve"], icon: MoonStar, group: "Money" },
      { href: "/admin/transfers/", label: "Transfers", permissions: ["transfer.verify"], icon: ArrowLeftRight, group: "Money" },
      { href: "/admin/reports/", label: "Reports", permissions: ["report.financial"], icon: ChartColumn, group: "Money" },
      { href: "/admin/performance/", label: "Performance", permissions: ["report.team"], icon: TrendingUp, group: "Team" },
      { href: "/admin/bonuses/", label: "Bonuses", permissions: ["bonus.calculate", "bonus.approve", "bonus.pay"], icon: Gift, group: "Team" },
      { href: "/admin/users/", label: "Staff", permissions: ["user.manage"], icon: UserRound, group: "Team" },
      { href: "/admin/roles/", label: "Roles", permissions: ["role.manage"], icon: ShieldCheck, group: "Team" },
      { href: "/admin/catalogue/", label: "Catalogue", permissions: ["catalogue.manage"], icon: BookOpen, group: "Salon" },
      { href: "/admin/customers/", label: "Customers", permissions: ["customer.view"], icon: UsersRound, group: "Salon" },
      { href: "/admin/settings/", label: "Settings", permissions: ["settings.manage"], icon: SlidersHorizontal, group: "Salon" },
      { href: "/admin/imports/", label: "Imports", permissions: ["import.run"], icon: Upload, group: "Salon" },
      { href: "/admin/audit/", label: "Audit", permissions: ["audit.view"], icon: FileSearch, group: "Salon" },
    ],
  },
};

export function areasFor(permissions: readonly string[]): AreaDefinition[] {
  return Object.values(AREAS).filter((area) => area.permissions.some((permission) => permissions.includes(permission)));
}

export function navFor(area: AreaKey, permissions: readonly string[]): NavItem[] {
  return AREAS[area].nav.filter((item) => item.permissions.some((permission) => permissions.includes(permission)));
}

export type NavGroup = { title: string | null; items: NavItem[] };

/** The Admin menu under its four headings; other areas have one untitled group. */
export function navGroupsFor(area: AreaKey, permissions: readonly string[]): NavGroup[] {
  const groups: NavGroup[] = [];

  for (const item of navFor(area, permissions)) {
    if (item.primary) {
      continue;
    }

    const title = item.group ?? null;
    const last = groups.at(-1);

    if (last && last.title === title) {
      last.items.push(item);
    } else {
      groups.push({ title, items: [item] });
    }
  }

  return groups;
}
