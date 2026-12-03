"use client";

import Link from "next/link";
import { useState, type ReactNode } from "react";
import { ChevronLeft, ChevronRight, type LucideIcon } from "lucide-react";
import { cn } from "cn";
import { EmptyState } from "@/components/shared/kit";
import type { Pagination as PageInfo } from "@/lib/api/types";

export const PAGE_SIZES = [10, 25, 50, 100] as const;

/** Which page of a list is shown and how many rows a page holds. Filters call reset(). */
export function usePaging(initialPerPage = 25) {
  const [page, setPage] = useState(1);
  const [perPage, setPerPage] = useState(initialPerPage);

  return {
    query: { page, perPage },
    onPage: (next: number) => {
      setPage(next);

      if (typeof window !== "undefined") {
        document.getElementById("main")?.scrollIntoView({ block: "start" });
      }
    },
    onPageSize: (size: number) => {
      setPerPage(size);
      setPage(1);
    },
    reset: () => setPage(1),
  };
}

/**
 * The pager under every long list: where this page sits in the whole,
 * page numbers with gaps, Previous and Next, and how many rows a page
 * holds. It hides itself when everything fits on one page and the page
 * size was not changed.
 */
export function Pager({
  pagination,
  onPage,
  onPageSize,
  noun = "record",
  className,
}: {
  pagination: PageInfo | undefined;
  onPage: (page: number) => void;
  onPageSize?: (perPage: number) => void;
  noun?: string;
  className?: string;
}) {
  if (!pagination || pagination.total === 0) {
    return null;
  }

  const { page, per_page: perPage, total, last_page: last } = pagination;

  if (last <= 1 && perPage <= PAGE_SIZES[1]) {
    return (
      <p className={cn("text-[13px] text-muted-foreground", className)}>
        {total.toLocaleString("en-NG")} {plural(noun, total)}
      </p>
    );
  }

  const from = (page - 1) * perPage + 1;
  const to = Math.min(total, page * perPage);

  return (
    <nav aria-label="Pages" className={cn("flex flex-wrap items-center justify-between gap-3", className)}>
      <p className="text-[13px] text-muted-foreground" aria-live="polite">
        Showing <span className="font-semibold text-foreground tabular-nums">{from.toLocaleString("en-NG")}</span> to{" "}
        <span className="font-semibold text-foreground tabular-nums">{to.toLocaleString("en-NG")}</span> of{" "}
        <span className="font-semibold text-foreground tabular-nums">{total.toLocaleString("en-NG")}</span> {plural(noun, total)}
      </p>
      <div className="flex flex-wrap items-center gap-3">
        {onPageSize ? (
          <label className="flex items-center gap-2 text-[13px] text-muted-foreground">
            Rows per page
            <select
              value={perPage}
              onChange={(event) => onPageSize(Number(event.target.value))}
              className="h-9 rounded-[10px] border border-input bg-card px-2 font-semibold text-foreground outline-none focus-visible:border-ring"
            >
              {PAGE_SIZES.map((size) => (
                <option key={size} value={size}>
                  {size}
                </option>
              ))}
            </select>
          </label>
        ) : null}
        <div className="flex items-center gap-1">
          <PageButton label="Previous page" disabled={page <= 1} onClick={() => onPage(page - 1)}>
            <ChevronLeft className="size-4" aria-hidden />
          </PageButton>
          {pageNumbers(page, last).map((number, index) =>
            number === null ? (
              <span key={`gap-${index}`} className="w-6 text-center text-muted-foreground" aria-hidden>
                ...
              </span>
            ) : (
              <PageButton key={number} label={`Page ${number}`} current={number === page} onClick={() => onPage(number)}>
                {number}
              </PageButton>
            ),
          )}
          <PageButton label="Next page" disabled={page >= last} onClick={() => onPage(page + 1)}>
            <ChevronRight className="size-4" aria-hidden />
          </PageButton>
        </div>
      </div>
    </nav>
  );
}

function PageButton({ label, current = false, disabled = false, onClick, children }: { label: string; current?: boolean; disabled?: boolean; onClick: () => void; children: ReactNode }) {
  return (
    <button
      type="button"
      aria-label={label}
      aria-current={current ? "page" : undefined}
      disabled={disabled}
      onClick={onClick}
      className={cn(
        "flex size-9 items-center justify-center rounded-[10px] text-[13px] font-semibold tabular-nums transition-colors disabled:cursor-not-allowed disabled:opacity-40",
        current ? "bg-primary text-primary-foreground" : "border border-input bg-card text-accent-foreground hover:bg-muted",
      )}
    >
      {children}
    </button>
  );
}

/** 1 ... 4 5 6 ... 20: the first, the last and two either side of the current page. */
export function pageNumbers(page: number, last: number): (number | null)[] {
  const wanted = new Set([1, last, page - 1, page, page + 1].filter((number) => number >= 1 && number <= last));
  const sorted = [...wanted].sort((a, b) => a - b);
  const out: (number | null)[] = [];

  for (const number of sorted) {
    const previous = out.at(-1);

    if (typeof previous === "number" && number - previous === 2) {
      out.push(previous + 1);
    } else if (typeof previous === "number" && number - previous > 2) {
      out.push(null);
    }

    out.push(number);
  }

  return out;
}

function plural(noun: string, count: number): string {
  return count === 1 ? noun : noun.endsWith("s") ? `${noun}es` : `${noun}s`;
}

export type Column<T> = {
  key: string;
  header: ReactNode;
  cell: (row: T) => ReactNode;
  align?: "left" | "right";
  /** Hidden below this width, for columns that matter less on a phone. */
  hideBelow?: "sm" | "md" | "lg";
  className?: string;
};

const HIDE = { sm: "hidden sm:table-cell", md: "hidden md:table-cell", lg: "hidden lg:table-cell" };

/**
 * A table of records in a card, as the design kit shows them: a quiet
 * header, rows that light up on hover and open the record when they have a
 * link, skeleton rows while loading, and a kind empty state.
 */
export function DataTable<T>({
  label,
  columns,
  rows,
  rowKey,
  rowHref,
  loading = false,
  empty,
  footer,
  className,
}: {
  label: string;
  columns: Column<T>[];
  rows: T[] | undefined;
  rowKey: (row: T) => string | number;
  rowHref?: (row: T) => string | null;
  loading?: boolean;
  empty: { icon: LucideIcon; title: string; body?: ReactNode };
  footer?: ReactNode;
  className?: string;
}) {
  if (!loading && rows && rows.length === 0) {
    return <EmptyState icon={empty.icon} title={empty.title}>{empty.body}</EmptyState>;
  }

  return (
    <div className={cn("overflow-hidden rounded-[18px] border bg-card", className)}>
      <div className="overflow-x-auto">
        <table className="w-full min-w-[560px] border-collapse text-sm" aria-label={label} aria-busy={loading}>
          <thead>
            <tr className="border-b bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
              {columns.map((column) => (
                <th key={column.key} scope="col" className={cn("px-4 py-3 font-semibold whitespace-nowrap", column.align === "right" && "text-right", column.hideBelow && HIDE[column.hideBelow], column.className)}>
                  {column.header}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {loading && !rows
              ? Array.from({ length: 6 }, (_, index) => (
                  <tr key={index} className="border-b border-[#f5f1f7] last:border-0">
                    {columns.map((column) => (
                      <td key={column.key} className={cn("px-4 py-3.5", column.hideBelow && HIDE[column.hideBelow])}>
                        <span className="block h-3.5 w-3/4 animate-pulse rounded-md bg-[#f1ecf4]" />
                      </td>
                    ))}
                  </tr>
                ))
              : rows?.map((row) => {
                  const href = rowHref?.(row) ?? null;

                  return (
                    <tr key={rowKey(row)} className={cn("group relative border-b border-[#f5f1f7] last:border-0 hover:bg-[#fbf8fd]", loading && "opacity-60")}>
                      {columns.map((column, index) => (
                        <td key={column.key} className={cn("px-4 py-3 align-middle", column.align === "right" && "text-right tabular-nums", column.hideBelow && HIDE[column.hideBelow], column.className)}>
                          {href && index === 0 ? (
                            <Link href={href} className="font-semibold text-foreground after:absolute after:inset-0 group-hover:text-primary">
                              {column.cell(row)}
                            </Link>
                          ) : (
                            column.cell(row)
                          )}
                        </td>
                      ))}
                    </tr>
                  );
                })}
          </tbody>
        </table>
      </div>
      {footer ? <div className="border-t px-4 py-3">{footer}</div> : null}
    </div>
  );
}
