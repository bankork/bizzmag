import { Skeleton } from "@/components/ui/skeleton";

/**
 * Loading shapes for whole pages, so a page fills in where it will appear
 * instead of jumping: a list or table, a set of cards, or a record.
 */

export function TableSkeleton({ rows = 8, label = "Loading" }: { rows?: number; label?: string }) {
  return (
    <div role="status" aria-label={label} className="flex flex-col gap-5">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex gap-2">
          <Skeleton className="h-9 w-28" />
          <Skeleton className="h-9 w-28" />
          <Skeleton className="h-9 w-24" />
        </div>
        <Skeleton className="h-11 w-full rounded-xl sm:w-72" />
      </div>
      <div className="overflow-hidden rounded-[18px] border bg-card">
        <div className="flex gap-6 border-b bg-[#faf8fc] px-4 py-3.5">
          <Skeleton className="h-3 w-24" />
          <Skeleton className="h-3 w-32" />
          <Skeleton className="ml-auto h-3 w-16" />
          <Skeleton className="h-3 w-16" />
        </div>
        {Array.from({ length: rows }, (_, index) => (
          <div key={index} className="flex items-center gap-6 border-b border-[#f5f1f7] px-4 py-4 last:border-0">
            <div className="flex w-40 flex-col gap-2">
              <Skeleton className="h-3.5 w-32" />
              <Skeleton className="h-3 w-20" />
            </div>
            <div className="flex flex-1 flex-col gap-2">
              <Skeleton className="h-3.5 w-40" />
              <Skeleton className="h-3 w-24" />
            </div>
            <Skeleton className="hidden h-3.5 w-20 sm:block" />
            <Skeleton className="h-6 w-16 rounded-full" />
          </div>
        ))}
        <div className="flex items-center justify-between border-t px-4 py-3">
          <Skeleton className="h-3 w-40" />
          <div className="flex gap-1">
            {Array.from({ length: 5 }, (_, index) => (
              <Skeleton key={index} className="size-9 rounded-[10px]" />
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}

export function CardsSkeleton({ cards = 6, label = "Loading" }: { cards?: number; label?: string }) {
  return (
    <div role="status" aria-label={label} className="flex flex-col gap-5">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        {Array.from({ length: 4 }, (_, index) => (
          <div key={index} className="flex items-center gap-3 rounded-2xl border bg-card px-4 py-3.5">
            <Skeleton className="size-10 rounded-xl" />
            <div className="flex flex-col gap-2">
              <Skeleton className="h-5 w-10" />
              <Skeleton className="h-3 w-20" />
            </div>
          </div>
        ))}
      </div>
      <div className="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
        {Array.from({ length: cards }, (_, index) => (
          <div key={index} className="flex flex-col gap-3.5 rounded-[18px] border bg-card p-[18px]">
            <div className="flex items-center gap-3">
              <Skeleton className="size-[42px] rounded-full" />
              <div className="flex flex-1 flex-col gap-2">
                <Skeleton className="h-3.5 w-32" />
                <Skeleton className="h-3 w-20" />
              </div>
            </div>
            <Skeleton className="h-3.5 w-full" />
            <Skeleton className="h-1.5 w-full rounded-full" />
            <div className="flex justify-between border-t border-[#f3eff6] pt-3">
              <Skeleton className="h-7 w-20 rounded-full" />
              <Skeleton className="h-4 w-16" />
            </div>
          </div>
        ))}
      </div>
    </div>
  );
}

export function RecordSkeleton({ label = "Loading" }: { label?: string }) {
  return (
    <div role="status" aria-label={label} className="flex flex-col gap-4">
      <Skeleton className="h-4 w-20" />
      <div className="flex items-center gap-3.5 rounded-[18px] border bg-card p-5">
        <Skeleton className="size-[52px] rounded-full" />
        <div className="flex flex-1 flex-col gap-2.5">
          <Skeleton className="h-3 w-56" />
          <Skeleton className="h-6 w-48" />
        </div>
        <Skeleton className="hidden h-10 w-28 rounded-xl sm:block" />
      </div>
      {Array.from({ length: 2 }, (_, index) => (
        <div key={index} className="overflow-hidden rounded-2xl border bg-card">
          <div className="border-b px-5 py-4">
            <Skeleton className="h-4 w-40" />
          </div>
          <div className="flex flex-col gap-3 p-5">
            <Skeleton className="h-16 w-full rounded-[14px]" />
            <Skeleton className="h-16 w-full rounded-[14px]" />
          </div>
        </div>
      ))}
    </div>
  );
}
