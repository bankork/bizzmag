"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";
import { LogOut, Menu, PanelLeftClose, PanelLeftOpen, UserRound } from "lucide-react";
import { cn } from "cn";
import { RequireAuth } from "@/components/auth/require-auth";
import { FindAnything } from "@/components/shared/find-anything";
import { NotificationBell } from "@/components/shared/notification-bell";
import { navCount } from "@/components/shared/work-queue";
import { Dialog, DialogContent, DialogDescription, DialogTitle, DialogTrigger } from "@/components/ui/dialog";
import type { AreaKey, WorkQueue } from "@/lib/api/types";
import { useWorkQueue } from "@/lib/api/notifications";
import { AreaProvider } from "@/lib/area-links";
import { useAuth } from "@/lib/auth/auth-provider";
import { AREAS, areasFor, navFor, navGroupsFor, type NavItem } from "@/lib/auth/areas";

type AreaShellProps = {
  area: AreaKey;
  title: string;
  /** Any one of these permissions opens the page. Defaults to the area's permissions. */
  permissions?: readonly string[];
  /** The employee area is used one-handed on phones, so it gets a bottom bar. */
  mobileFirst?: boolean;
  /** The page draws its own heading (the dashboard greeting). */
  hideTitle?: boolean;
  actions?: ReactNode;
  children: ReactNode;
};

const COLLAPSED_KEY = "bizzmag.menu.collapsed";

/**
 * Frame shared by the Staff, Front desk and Admin areas (the bizzmag
 * design): a dark side menu grouped by heading, with counts of what is
 * waiting, a top bar with search and the area switch, and on phones a menu
 * button that opens the same menu. Staff get a bottom bar instead.
 */
export function AreaShell({ area, title, permissions, mobileFirst = false, hideTitle = false, actions, children }: AreaShellProps) {
  return (
    <RequireAuth permissions={permissions ?? AREAS[area].permissions}>
      <AreaProvider area={area}>
        {mobileFirst ? (
          <PhoneFrame area={area} title={title} actions={actions}>
            {children}
          </PhoneFrame>
        ) : (
          <DeskFrame area={area} title={title} actions={actions} hideTitle={hideTitle}>
            {children}
          </DeskFrame>
        )}
      </AreaProvider>
    </RequireAuth>
  );
}

type FrameProps = { area: AreaKey; title: string; actions?: ReactNode; hideTitle?: boolean; children: ReactNode };

function DeskFrame({ area, title, actions, hideTitle = false, children }: FrameProps) {
  const queue = useWorkQueue(true);
  const [collapsed, setCollapsed] = useCollapsed();
  const [menuOpen, setMenuOpen] = useState(false);

  return (
    <div className="flex min-h-dvh flex-1">
      <aside
        aria-label="bizzmag"
        className={cn("sticky top-0 hidden h-dvh shrink-0 flex-col gap-5 bg-sidebar px-3.5 py-5 text-sidebar-foreground md:flex", collapsed ? "w-[84px]" : "w-60 xl:w-64")}
      >
        <SideMenu area={area} queue={queue.data} collapsed={collapsed} onToggle={() => setCollapsed(!collapsed)} />
      </aside>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 border-b bg-card/95 px-4 pt-[max(0.75rem,env(safe-area-inset-top))] pb-3 backdrop-blur sm:px-7">
          <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
            <Dialog open={menuOpen} onOpenChange={setMenuOpen}>
              <DialogTrigger
                aria-label="Open menu"
                className="inline-flex size-11 items-center justify-center rounded-xl border border-input bg-card text-accent-foreground hover:bg-muted md:hidden"
              >
                <Menu className="size-5" aria-hidden />
              </DialogTrigger>
              <DialogContent
                className="top-0 left-0 h-dvh max-h-dvh w-[min(20rem,88vw)] max-w-none translate-x-0 translate-y-0 overflow-hidden rounded-none rounded-r-[20px] border-0 bg-sidebar p-0 text-sidebar-foreground data-[ending-style]:scale-100 data-[starting-style]:scale-100"
                closeClassName="text-sidebar-foreground hover:bg-white/10 hover:text-white"
              >
                <DialogTitle className="sr-only">Menu</DialogTitle>
                <DialogDescription className="sr-only">Pages in {AREAS[area].title}, and the other areas you can open.</DialogDescription>
                <div className="flex h-full flex-col gap-5 px-3.5 pt-5 pb-[max(1.25rem,env(safe-area-inset-bottom))]" onClick={(event) => closeOnLink(event, () => setMenuOpen(false))}>
                  <AreaSwitch area={area} dark />
                  <SideMenu area={area} queue={queue.data} collapsed={false} />
                </div>
              </DialogContent>
            </Dialog>

            <div className="min-w-0 flex-1 basis-40">
              <p className="truncate text-xs text-muted-foreground">{AREAS[area].title}</p>
              <p className="truncate font-heading text-base font-bold">{title}</p>
            </div>
            <FindAnything />
            <AreaSwitch area={area} className="hidden md:flex" />
            <NotificationBell area={area} />
          </div>
        </header>

        <main id="main" className="w-full min-w-0 flex-1 px-4 py-6 sm:px-7 sm:py-7">
          {hideTitle ? null : (
            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
              <h1 className="font-heading text-2xl font-extrabold tracking-tight sm:text-[28px]">{title}</h1>
              {actions ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
            </div>
          )}
          {children}
        </main>
      </div>
    </div>
  );
}

function PhoneFrame({ area, title, actions, children }: FrameProps) {
  const auth = useAuth();
  const pathname = usePathname();
  const nav = navFor(area, auth.permissions);
  const others = areasFor(auth.permissions).filter((other) => other.key !== area);
  const [menuOpen, setMenuOpen] = useState(false);

  return (
    <div className="flex min-h-dvh flex-1 flex-col">
      <header className="rounded-b-[28px] bg-sidebar px-5 pt-[max(1.25rem,env(safe-area-inset-top))] pb-6 text-white">
        <div className="mx-auto flex max-w-md items-center gap-3">
          <Logo />
          <div className="min-w-0 flex-1">
            <p className="truncate text-xs text-sidebar-foreground">{auth.me?.business.name}</p>
            <p className="truncate font-heading text-base font-bold">{auth.me?.user.name}</p>
          </div>
          <NotificationBell area={area} dark />
          <Dialog open={menuOpen} onOpenChange={setMenuOpen}>
            <DialogTrigger aria-label="Open menu" className="inline-flex size-11 items-center justify-center rounded-[14px] bg-white/10 text-white hover:bg-white/15">
              <Menu className="size-5" aria-hidden />
            </DialogTrigger>
            <DialogContent>
              <DialogTitle>Menu</DialogTitle>
              <DialogDescription>{others.length > 0 ? "Switch area, or manage your account." : "Your account."}</DialogDescription>
              <div className="mt-4 space-y-4" onClick={(event) => closeOnLink(event, () => setMenuOpen(false))}>
                {others.length > 0 ? <AreaSwitch area={area} /> : null}
                <AccountLinks />
              </div>
            </DialogContent>
          </Dialog>
        </div>
        <div className="mx-auto mt-5 flex max-w-md flex-wrap items-end justify-between gap-3">
          <h1 className="font-heading text-2xl font-extrabold tracking-tight">{title}</h1>
          {actions ? <div className="flex flex-wrap gap-2">{actions}</div> : null}
        </div>
      </header>

      <main id="main" className="mx-auto w-full max-w-md flex-1 px-4 pt-5 pb-28">
        {children}
      </main>

      {nav.length > 1 ? (
        <nav
          aria-label={AREAS[area].title}
          className="fixed inset-x-3 bottom-[max(0.875rem,env(safe-area-inset-bottom))] z-30 mx-auto flex max-w-md gap-1 rounded-[22px] border bg-card p-1.5 shadow-[0_16px_32px_-16px_rgba(30,14,38,0.35)]"
        >
          {nav.map((item) => {
            const active = isActive(item, area, pathname);
            const Icon = item.icon;

            return (
              <Link
                key={item.href}
                href={item.href}
                aria-current={active ? "page" : undefined}
                className={cn(
                  "flex min-h-12 flex-1 flex-col items-center justify-center gap-0.5 rounded-2xl px-2 text-xs font-semibold",
                  active ? "bg-primary text-primary-foreground" : "text-muted-foreground hover:bg-muted",
                )}
              >
                <Icon className="size-5" aria-hidden />
                {item.label}
              </Link>
            );
          })}
        </nav>
      ) : null}
    </div>
  );
}

function SideMenu({ area, queue, collapsed, onToggle }: { area: AreaKey; queue: WorkQueue | undefined; collapsed: boolean; onToggle?: () => void }) {
  const auth = useAuth();
  const router = useRouter();
  const pathname = usePathname();
  const groups = navGroupsFor(area, auth.permissions);
  const primary = navFor(area, auth.permissions).find((item) => item.primary);
  const initials = (auth.me?.user.name ?? "")
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join("");

  async function signOut() {
    await auth.signOut();
    router.replace("/login/");
  }

  return (
    <>
      <div className={cn("flex shrink-0 items-center gap-3", collapsed ? "flex-col" : "justify-between")}>
        <div className="flex min-w-0 items-center gap-3">
          <Logo />
          {!collapsed ? (
            <div className="min-w-0">
              <p className="font-heading text-[19px] font-extrabold tracking-tight text-white">bizzmag</p>
              <p className="truncate text-xs text-[#b9a8c4]">{auth.me?.business.name}</p>
            </div>
          ) : null}
        </div>
        {onToggle ? (
          <button
            type="button"
            onClick={onToggle}
            aria-label={collapsed ? "Expand menu" : "Collapse menu"}
            aria-expanded={!collapsed}
            className="inline-flex size-9 items-center justify-center rounded-[10px] text-sidebar-foreground hover:bg-white/10 hover:text-white"
          >
            {collapsed ? <PanelLeftOpen className="size-[18px]" aria-hidden /> : <PanelLeftClose className="size-[18px]" aria-hidden />}
          </button>
        ) : null}
      </div>

      {primary ? (
        <Link
          href={primary.href}
          aria-label={collapsed ? primary.label : undefined}
          title={collapsed ? primary.label : undefined}
          className="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-gold font-bold text-gold-foreground hover:bg-[#c9a24a]"
        >
          <primary.icon className="size-[18px]" aria-hidden />
          {!collapsed ? primary.label : null}
        </Link>
      ) : null}

      {/* Only the links scroll; the salon name above and the account below stay put. */}
      <nav aria-label={AREAS[area].title} className="-mx-1.5 flex min-h-0 flex-1 flex-col gap-[18px] overflow-y-auto px-1.5 [scrollbar-color:rgb(255_255_255/0.15)_transparent] [scrollbar-width:thin]">
        {groups.map((group) => (
          <div key={group.title ?? "main"} className="flex flex-col gap-0.5">
            {group.title && !collapsed ? <p className="mb-1.5 px-3 text-[11px] font-semibold tracking-[0.09em] text-[#9c89a8] uppercase">{group.title}</p> : null}
            {group.items.map((item) => (
              <MenuLink key={item.href} item={item} active={isActive(item, area, pathname)} count={navCount(queue, item.href)} collapsed={collapsed} />
            ))}
          </div>
        ))}
      </nav>

      <div className={cn("flex shrink-0 items-center gap-2.5 border-t border-sidebar-border pt-3.5", collapsed && "flex-col")}>
        <Link href="/account/" aria-label="My account" title="My account" className="flex min-w-0 flex-1 items-center gap-2.5 rounded-xl hover:bg-white/5">
          <span className="flex size-[38px] shrink-0 items-center justify-center rounded-full border-2 border-gold bg-[#3a1d4a] text-[13px] font-bold text-[#f5e3b3]">
            {initials || <UserRound className="size-4" aria-hidden />}
          </span>
          {!collapsed ? (
            <span className="min-w-0">
              <span className="block truncate text-[13px] font-semibold text-white">{auth.me?.user.name}</span>
              <span className="block truncate text-xs text-[#b9a8c4]">My account</span>
            </span>
          ) : null}
        </Link>
        <button
          type="button"
          onClick={signOut}
          aria-label="Sign out"
          title="Sign out"
          className="inline-flex size-9 shrink-0 items-center justify-center rounded-[10px] text-sidebar-foreground hover:bg-white/10 hover:text-white"
        >
          <LogOut className="size-[18px]" aria-hidden />
        </button>
      </div>
    </>
  );
}

function MenuLink({ item, active, count, collapsed }: { item: NavItem; active: boolean; count: number; collapsed: boolean }) {
  const Icon = item.icon;

  return (
    <Link
      href={item.href}
      aria-current={active ? "page" : undefined}
      aria-label={count > 0 ? `${item.label}, ${count} waiting` : collapsed ? item.label : undefined}
      title={collapsed ? item.label : undefined}
      className={cn(
        "relative flex min-h-10 items-center gap-3 rounded-[10px] text-sm transition-colors",
        collapsed ? "justify-center" : "px-3",
        active ? "bg-sidebar-accent font-semibold text-sidebar-accent-foreground" : "font-medium text-sidebar-foreground hover:bg-white/[0.07] hover:text-white",
      )}
    >
      <Icon className={cn("size-[18px] shrink-0", active && "text-gold")} aria-hidden />
      {!collapsed ? <span className="flex-1 whitespace-nowrap">{item.label}</span> : null}
      {count > 0 ? (
        collapsed ? (
          <span className="absolute top-1.5 right-2 size-2 rounded-full bg-gold" aria-hidden />
        ) : (
          <span
            className={cn("flex h-5 min-w-[22px] items-center justify-center rounded-full px-1.5 text-[11px] font-bold tabular-nums", active ? "bg-gold text-gold-foreground" : "bg-white/10 text-[#ede3f2]")}
            aria-hidden
          >
            {count}
          </span>
        )
      ) : null}
    </Link>
  );
}

/** Admin, Front desk and Staff, for the areas the person may open. */
function AreaSwitch({ area, dark = false, className }: { area: AreaKey; dark?: boolean; className?: string }) {
  const auth = useAuth();
  const areas = areasFor(auth.permissions);

  if (areas.length < 2) {
    return null;
  }

  const order: AreaKey[] = ["admin", "desk", "staff"];
  const label: Record<AreaKey, string> = { admin: "Admin", desk: "Front desk", staff: "Staff" };

  return (
    <nav aria-label="Switch area" className={cn("flex gap-0.5 rounded-xl p-1", dark ? "bg-white/[0.08]" : "bg-muted", className)}>
      {order
        .filter((key) => areas.some((candidate) => candidate.key === key))
        .map((key) => {
          const current = key === area;

          return (
            <Link
              key={key}
              href={AREAS[key].href}
              aria-current={current ? "page" : undefined}
              className={cn(
                "flex-1 rounded-[9px] px-3 py-1.5 text-center text-[13px] whitespace-nowrap",
                current
                  ? dark
                    ? "bg-gold font-semibold text-gold-foreground"
                    : "bg-card font-semibold text-accent-foreground shadow-[0_1px_2px_rgba(30,14,38,0.12)]"
                  : dark
                    ? "font-medium text-sidebar-foreground hover:text-white"
                    : "font-medium text-muted-foreground hover:text-foreground",
              )}
            >
              {label[key]}
            </Link>
          );
        })}
    </nav>
  );
}

function AccountLinks() {
  const auth = useAuth();
  const router = useRouter();

  return (
    <div className="flex flex-col gap-2">
      <Link href="/account/" className="inline-flex h-11 items-center gap-2 rounded-xl border border-input px-4 font-semibold text-accent-foreground hover:bg-muted">
        <UserRound className="size-4" aria-hidden />
        My account
      </Link>
      <button
        type="button"
        onClick={async () => {
          await auth.signOut();
          router.replace("/login/");
        }}
        className="inline-flex h-11 items-center gap-2 rounded-xl border border-input px-4 font-semibold text-accent-foreground hover:bg-muted"
      >
        <LogOut className="size-4" aria-hidden />
        Sign out
      </button>
    </div>
  );
}

function Logo() {
  return (
    <span aria-hidden className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-gold font-heading text-xl font-extrabold text-gold-foreground">
      b
    </span>
  );
}

/**
 * A link is current on its own page and on the pages under it; a list's
 * single-item page (visit, invoice) lights up the list.
 */
function isActive(item: NavItem, area: AreaKey, pathname: string): boolean {
  if (item.href === pathname) {
    return true;
  }

  const home = AREAS[area].href;
  const single = item.href === home && area === "desk" ? "/desk/visit/" : item.href.replace(/s\/$/, "/");

  if (pathname.startsWith(single) && single !== item.href) {
    return true;
  }

  return item.href !== home && pathname.startsWith(item.href) && !item.primary;
}

function closeOnLink(event: React.MouseEvent, close: () => void) {
  if ((event.target as HTMLElement).closest("a")) {
    close();
  }
}

/** The folded menu is remembered on this device only. */
function useCollapsed(): [boolean, (next: boolean) => void] {
  const [collapsed, setCollapsed] = useState(false);

  useEffect(() => {
    try {
      // Reading localStorage must wait until the browser has the page.
      // eslint-disable-next-line react-hooks/set-state-in-effect
      setCollapsed(window.localStorage.getItem(COLLAPSED_KEY) === "1");
    } catch {
      // Storage blocked: the menu starts open.
    }
  }, []);

  return [
    collapsed,
    (next) => {
      setCollapsed(next);

      try {
        window.localStorage.setItem(COLLAPSED_KEY, next ? "1" : "0");
      } catch {
        // Not remembered; nothing else depends on it.
      }
    },
  ];
}
