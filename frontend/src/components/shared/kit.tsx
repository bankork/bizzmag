"use client";

import type { ComponentProps, ReactNode } from "react";
import type { LucideIcon } from "lucide-react";
import { cn } from "cn";

/**
 * Pieces from the bizzmag component kit, shared by the inner pages so they
 * look the same everywhere: segmented control, filter pills, underline
 * tabs, icon chips, section cards and empty states.
 */

/** Segmented control, for periods and views. */
export function Segmented({ label, className, children }: { label: string; className?: string; children: ReactNode }) {
  return (
    <div role="group" aria-label={label} className={cn("inline-flex flex-wrap gap-0.5 rounded-xl bg-[#efe8f4] p-1", className)}>
      {children}
    </div>
  );
}

export function SegmentedButton({ active, className, ...props }: ComponentProps<"button"> & { active: boolean }) {
  return (
    <button
      type="button"
      aria-pressed={active}
      className={cn(
        "h-9 rounded-[9px] px-3.5 text-[13px] whitespace-nowrap transition-colors",
        active ? "bg-card font-semibold text-accent-foreground shadow-[0_1px_2px_rgba(30,14,38,0.14)]" : "font-medium text-muted-foreground hover:text-foreground",
        className,
      )}
      {...props}
    />
  );
}

/** Filter pills, with counts. */
export function Pill({ active, count, children, className, ...props }: ComponentProps<"button"> & { active: boolean; count?: number }) {
  return (
    <button
      type="button"
      aria-pressed={active}
      className={cn(
        "inline-flex h-[34px] items-center gap-1.5 rounded-full border px-3.5 text-[13px] whitespace-nowrap transition-colors",
        active ? "border-primary bg-primary font-semibold text-primary-foreground" : "border-input bg-card font-medium text-accent-foreground hover:bg-muted",
        className,
      )}
      {...props}
    >
      {children}
      {count !== undefined ? (
        <span className={cn("rounded-full px-1.5 text-[11px] font-bold tabular-nums", active ? "bg-white/20" : "bg-muted text-primary")}>{count}</span>
      ) : null}
    </button>
  );
}

/** Underline tabs: a row of buttons over a bottom rule. */
export function UnderlineTabs({ label, children }: { label: string; children: ReactNode }) {
  return (
    <div role="group" aria-label={label} className="flex gap-1 overflow-x-auto border-b border-[#e8e1ed]">
      {children}
    </div>
  );
}

export function UnderlineTab({ active, count, children, className, ...props }: ComponentProps<"button"> & { active: boolean; count?: number }) {
  return (
    <button
      type="button"
      aria-pressed={active}
      className={cn(
        "-mb-px inline-flex h-12 shrink-0 items-center gap-2 border-b-2 px-3 text-sm whitespace-nowrap",
        active ? "border-primary font-semibold text-accent-foreground" : "border-transparent font-medium text-muted-foreground hover:text-foreground",
        className,
      )}
      {...props}
    >
      {children}
      {count !== undefined ? (
        <span className={cn("rounded-full px-2 text-[11px] font-bold tabular-nums", active ? "bg-primary text-primary-foreground" : "bg-muted text-primary")}>{count}</span>
      ) : null}
    </button>
  );
}

export type Tone = "plum" | "gold" | "green" | "amber" | "red" | "blue" | "dark";

const TONES: Record<Tone, string> = {
  plum: "bg-muted text-primary",
  gold: "bg-gold-soft text-gold-text",
  green: "bg-success-soft text-success",
  amber: "bg-warning-soft text-warning",
  red: "bg-danger-soft text-[#a1202a]",
  blue: "bg-info-soft text-info",
  dark: "bg-gold/15 text-gold",
};

/** A rounded square holding an icon, coloured by what it means. */
export function IconChip({ icon: Icon, tone = "plum", size = "md", className }: { icon: LucideIcon; tone?: Tone; size?: "sm" | "md" | "lg"; className?: string }) {
  return (
    <span
      aria-hidden
      className={cn(
        "flex shrink-0 items-center justify-center",
        size === "sm" ? "size-8 rounded-[9px]" : size === "lg" ? "size-[52px] rounded-2xl" : "size-10 rounded-xl",
        TONES[tone],
        className,
      )}
    >
      <Icon className={size === "lg" ? "size-6" : size === "sm" ? "size-4" : "size-[18px]"} />
    </span>
  );
}

/** A white card with a heading and an optional line under it. */
export function Panel({
  title,
  description,
  action,
  className,
  bodyClassName,
  children,
  ...props
}: Omit<ComponentProps<"section">, "title"> & { title: ReactNode; description?: ReactNode; action?: ReactNode; bodyClassName?: string }) {
  return (
    <section className={cn("flex flex-col gap-3.5 rounded-[18px] border bg-card p-5", className)} {...props}>
      <div className="flex flex-wrap items-start justify-between gap-3">
        <div className="min-w-0">
          <h2 className="flex items-center gap-2.5 font-heading text-base font-bold">{title}</h2>
          {description ? <p className="mt-0.5 text-[13px] text-muted-foreground">{description}</p> : null}
        </div>
        {action}
      </div>
      <div className={cn("min-w-0", bodyClassName)}>{children}</div>
    </section>
  );
}

/** Nothing to show, said kindly, with what to do next. */
export function EmptyState({ icon, title, children }: { icon: LucideIcon; title: string; children?: ReactNode }) {
  return (
    <div className="flex flex-col items-center gap-2.5 rounded-[18px] border border-dashed border-[#d9cde2] bg-card px-6 py-12 text-center">
      <IconChip icon={icon} size="lg" />
      <p className="font-heading text-[17px] font-bold">{title}</p>
      {children ? <div className="max-w-md text-sm text-muted-foreground">{children}</div> : null}
    </div>
  );
}

/** Initials in a circle, for a person. */
export function Avatar({ name, className }: { name: string; className?: string }) {
  return (
    <span aria-hidden className={cn("flex size-[34px] shrink-0 items-center justify-center rounded-full bg-muted text-xs font-bold text-primary", className)}>
      {initials(name)}
    </span>
  );
}

export function initials(name: string): string {
  return name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join("");
}

/** Four figures across, wrapping on narrow screens (the design's StatGrid). */
export function StatGrid({ label, children, className }: { label: string; children: ReactNode; className?: string }) {
  return (
    <ul aria-label={label} className={cn("grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4", className)}>
      {children}
    </ul>
  );
}

/** One figure: a label, the value, and a line of context. At most one featured (dark) card per row. */
export function StatCard({ label, value, note, featured = false, tone, testId }: { label: string; value: ReactNode; note?: ReactNode; featured?: boolean; tone?: "warning"; testId?: string }) {
  return (
    <li className={cn("flex flex-col gap-0.5 rounded-[18px] p-[18px]", featured ? "bg-[#2a1433] text-white" : "border bg-card")}>
      <span className={cn("text-[13px] font-semibold", featured ? "text-[#e8d9a8]" : "text-muted-foreground")}>{label}</span>
      <span className={cn("mt-1.5 font-heading text-[28px] leading-tight font-extrabold tracking-tight tabular-nums", tone === "warning" && !featured && "text-warning")} data-testid={testId}>
        {value}
      </span>
      {note ? <span className={cn("text-xs", featured ? "text-[#cdbfd6]" : "text-muted-foreground")}>{note}</span> : null}
    </li>
  );
}

/**
 * A figure card with its icon, as on the Staff and Customers pages: a
 * label, the value, an optional trend chip and a line of context. `dark` is
 * the one featured card in a row.
 */
export function FigureCard({ icon: Icon, label, value, trend, note, dark = false, warn = false }: { icon: LucideIcon; label: string; value: ReactNode; trend?: ReactNode; note?: ReactNode; dark?: boolean; warn?: boolean }) {
  return (
    <li className={cn("flex flex-col gap-0.5 rounded-[18px] p-[18px]", dark ? "bg-[#2a1433] text-white" : "border bg-card")}>
      <div className="flex items-center justify-between gap-2">
        <span className={cn("text-[13px] font-semibold", dark ? "text-[#e8d9a8]" : "text-muted-foreground")}>{label}</span>
        <span className={cn("flex size-[34px] items-center justify-center rounded-[10px]", dark ? "bg-gold/15 text-gold" : warn ? "bg-warning-soft text-warning" : "bg-[#f3eef7] text-primary")}>
          <Icon className="size-[17px]" aria-hidden />
        </span>
      </div>
      <p className="mt-2 mb-0.5 font-heading text-[30px] font-extrabold tracking-[-0.02em] tabular-nums">{value}</p>
      {trend !== undefined || note ? (
        <p className={cn("text-xs", dark ? "text-[#cdbfd6]" : "text-muted-foreground")}>
          {trend !== undefined ? <span className={cn("mr-1 rounded-full px-[7px] py-px font-bold", dark ? "bg-gold/20 text-[#f5e3b3]" : "bg-success-soft text-success")}>{trend}</span> : null}
          {note}
        </p>
      ) : null}
    </li>
  );
}
