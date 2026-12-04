"use client";

import { useState } from "react";
import { ChevronDown, Download } from "lucide-react";
import { cn } from "cn";
import { BreakdownTable, PerformanceFigures } from "@/components/performance/performance-figures";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { initials, StatCard, StatGrid } from "@/components/shared/kit";
import { Alert } from "@/components/ui/alert";
import { NativeSelect } from "@/components/ui/native-select";
import { Skeleton } from "@/components/ui/skeleton";
import { teamPerformanceCsv, usePersonPerformance, useTeamPerformance } from "@/lib/api/bonuses";
import { ApiError } from "@/lib/api/errors";
import { saveBlob } from "@/lib/api/reporting";
import type { PeriodQuery, TeamPerformance as Team } from "@/lib/api/types";
import { formatKobo } from "@/lib/money";

type Rank = "allocated_kobo" | "services" | "collaborative";

const AVATARS = ["bg-[#f3eef7] text-primary", "bg-[#faf1da] text-[#7a5a12]", "bg-[#e9f1ec] text-success", "bg-info-soft text-info"];

/**
 * Admin › Performance (FR-PERF-009, FR-PERF-010, the bizzmag design): who
 * did the work, alone or together, and what it was worth, ranked, with
 * the change on the period before. The total is checked against service
 * revenue. Open a person for their services and categories; download the
 * whole table as CSV.
 */
export function TeamPerformance() {
  const [period, setPeriod] = useState<PeriodQuery>({ period: "month" });
  const [rank, setRank] = useState<Rank>("allocated_kobo");
  const [open, setOpen] = useState<number | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);
  const team = useTeamPerformance(period);
  const previous = useTeamPerformance(team.data ? before(team.data.period.from, team.data.period.to) : { period: "month" }, Boolean(team.data));
  const data = team.data;
  const people = [...(data?.people ?? [])].sort((a, b) => b[rank] - a[rank] || a.name.localeCompare(b.name));
  const services = data?.people.reduce((sum, person) => sum + person.services, 0) ?? 0;
  const shared = data?.people.reduce((sum, person) => sum + person.collaborative, 0) ?? 0;
  const pending = data?.people.reduce((sum, person) => sum + person.provisional.services, 0) ?? 0;
  const highest = Math.max(1, ...people.map((person) => person.allocated_kobo));
  const lastTime = new Map((previous.data?.people ?? []).map((person) => [person.employee_id, person.allocated_kobo]));

  async function download() {
    setDownloadError(null);

    try {
      const file = await teamPerformanceCsv(period);
      saveBlob(file.blob, file.name);
    } catch (error) {
      setDownloadError(error instanceof ApiError ? error.message : "The file could not be made. Please try again.");
    }
  }

  return (
    <div className="flex flex-col gap-[22px]">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <PeriodPicker value={period} onChange={setPeriod} />
        <button type="button" onClick={download} aria-label="Download CSV" className="inline-flex h-[42px] items-center gap-2 rounded-xl border border-[#e4dcea] bg-card px-3.5 font-semibold text-[#3f1c60] hover:bg-muted">
          <Download className="size-4" aria-hidden />
          CSV
        </button>
      </div>
      {downloadError ? <Alert variant="destructive">{downloadError}</Alert> : null}

      <StatGrid label="Figures">
        <StatCard label="Services done" value={data ? data.totals.services : "-"} note={data ? `By ${data.people.length} ${data.people.length === 1 ? "person" : "people"} doing salon work` : " "} />
        <StatCard label="Shared work" value={data && services > 0 ? `${Math.round((shared / services) * 100)}%` : "-"} note={`${shared} services done with a team`} />
        <StatCard label="Credited value" value={data ? formatKobo(data.totals.allocated_kobo) : "-"} note="Billed work, split by service rule" featured />
        <StatCard label="Not billed yet" value={data ? pending : "-"} note="Work recorded on open visits" />
      </StatGrid>

      {team.isError ? <Alert variant="destructive">{team.error.message}</Alert> : null}

      <div className="flex flex-wrap items-start gap-5">
        <section aria-label="Ranking" className="min-w-0 flex-[999_1_620px] overflow-hidden rounded-[18px] border bg-card">
          <div className="flex flex-wrap items-center justify-between gap-2.5 px-5 py-[18px]">
            <h2 className="font-heading text-[17px] font-bold">By person</h2>
            <label className="flex items-center gap-2 text-[13px] text-muted-foreground">
              Rank by
              <NativeSelect value={rank} onChange={(event) => setRank(event.target.value as Rank)} className="h-[38px] w-auto">
                <option value="allocated_kobo">Credited value</option>
                <option value="services">Services</option>
                <option value="collaborative">Shared work</option>
              </NativeSelect>
            </label>
          </div>

          {team.isPending ? (
            <div className="flex flex-col gap-2 px-5 pb-5">
              {Array.from({ length: 6 }, (_, index) => (
                <Skeleton key={index} className="h-12" />
              ))}
            </div>
          ) : null}
          {data && people.length === 0 ? <p className="px-5 pb-8 text-center text-sm text-muted-foreground">No billed services in this period.</p> : null}

          {people.length > 0 ? (
            <div className="overflow-x-auto">
              <table className={cn("w-full min-w-[720px] text-sm", team.isPlaceholderData && "opacity-60")}>
                <caption className="sr-only">Staff performance</caption>
                <thead>
                  <tr className="bg-[#faf8fc] text-left text-xs font-semibold text-muted-foreground">
                    <th scope="col" className="w-[52px] py-3 pl-5">
                      #
                    </th>
                    <th scope="col" className="p-3">
                      Name
                    </th>
                    <th scope="col" className="w-[90px] p-3 text-right">
                      Services
                    </th>
                    <th scope="col" className="w-[90px] p-3 text-right">
                      Shared
                    </th>
                    <th scope="col" className="w-[200px] p-3">
                      Credited value
                    </th>
                    <th scope="col" className="w-[100px] py-3 pr-5 pl-3">
                      Change
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {people.map((person, index) => (
                    <PersonRow
                      key={person.employee_id}
                      person={person}
                      rank={index}
                      highest={highest}
                      change={change(person.allocated_kobo, lastTime.get(person.employee_id))}
                      open={open === person.employee_id}
                      onOpen={() => setOpen(open === person.employee_id ? null : person.employee_id)}
                      period={period}
                    />
                  ))}
                </tbody>
                <tfoot>
                  <tr className="border-t border-[#ece6f0] bg-[#faf8fc] font-extrabold">
                    <td />
                    <th scope="row" className="p-3 text-left">
                      Total
                    </th>
                    <td className="p-3 text-right tabular-nums">{data?.totals.services}</td>
                    <td />
                    <td className="p-3 tabular-nums">{data ? formatKobo(data.totals.allocated_kobo) : ""}</td>
                    <td />
                  </tr>
                </tfoot>
              </table>
            </div>
          ) : null}
          <p className="border-t px-5 py-3.5 text-xs text-muted-foreground">
            Services shared with colleagues count once for each person, so the services column adds up to more than the total. Participated value is in each person&apos;s detail and is never added up, because it is not revenue.
          </p>
        </section>

        <div className="flex min-w-0 flex-[1_1_300px] flex-col gap-4">
          <section className="flex flex-col gap-3 rounded-[18px] border bg-card p-5">
            <h2 className="font-heading text-[17px] font-bold">Busiest days</h2>
            {data ? <BusiestDays days={data.by_weekday ?? []} /> : <Skeleton className="h-[140px]" />}
            <p className="text-xs text-muted-foreground">Services billed on each day of the week in this period.</p>
          </section>
          {data ? <Reconciliation totals={data.totals} /> : null}
        </div>
      </div>
    </div>
  );
}

function BusiestDays({ days }: { days: { day: string; services: number }[] }) {
  const highest = Math.max(1, ...days.map((day) => day.services));
  const top = days.reduce((best, day) => (day.services > (best?.services ?? -1) ? day : best), days[0]);

  return (
    <div role="img" aria-label={`Services per day of the week. Busiest: ${top?.day ?? "none"}.`} className="flex h-[140px] items-end gap-2.5">
      {days.map((day) => (
        <div key={day.day} className="flex h-full flex-1 flex-col items-center justify-end gap-1.5">
          <span className="text-[11px] font-bold tabular-nums">{day.services}</span>
          <span className={cn("block w-full max-w-8 rounded-[8px_8px_3px_3px]", day === top && day.services > 0 ? "bg-gold" : "bg-[#e3d6ec]")} style={{ height: `${Math.max(4, Math.round((day.services / highest) * 92))}px` }} />
          <span className="text-[11px] text-muted-foreground">{day.day}</span>
        </div>
      ))}
    </div>
  );
}

function Reconciliation({ totals }: { totals: Team["totals"] }) {
  return (
    <section className="flex flex-col gap-2.5 rounded-[18px] bg-sidebar p-5 text-[#ede3f2]" data-testid="reconciliation">
      <p className="text-xs font-bold text-gold">Worth a look</p>
      <p className="font-semibold text-white">
        {formatKobo(totals.allocated_kobo)} credited to staff of {formatKobo(totals.net_service_kobo)} service revenue.
      </p>
      {totals.without_work_kobo > 0 ? <p className="text-[13px] text-[#cdbfd6]">{formatKobo(totals.without_work_kobo)} is on services billed without recorded work, so nobody is credited for it.</p> : null}
      {totals.reconciles ? (
        <p className="text-[13px] text-[#a7f3c0]">Staff figures add up to the revenue report for this period.</p>
      ) : (
        <p className="text-[13px] text-[#fca5a5]">Staff figures do not add up to the revenue report. Please report this.</p>
      )}
    </section>
  );
}

function PersonRow({
  person,
  rank,
  highest,
  change,
  open,
  onOpen,
  period,
}: {
  person: Team["people"][number];
  rank: number;
  highest: number;
  change: number | null;
  open: boolean;
  onOpen: () => void;
  period: PeriodQuery;
}) {
  return (
    <>
      <tr className="border-t border-[#f3eff6] hover:bg-[#fbf8fd]">
        <td className="py-3 pl-5">
          <span className={cn("flex size-7 items-center justify-center rounded-full text-xs font-extrabold", rank === 0 ? "bg-gold text-[#1e0e26]" : rank < 3 ? "bg-[#faf1da] text-[#6e5214]" : "bg-[#f6f3f8] text-muted-foreground")}>{rank + 1}</span>
        </td>
        <th scope="row" className="p-3 text-left font-normal">
          <button type="button" onClick={onOpen} aria-expanded={open} aria-label={`${open ? "Close" : "Open"} ${person.name}`} className="flex items-center gap-2.5 text-left">
            <span className={cn("flex size-9 shrink-0 items-center justify-center rounded-full text-xs font-bold", AVATARS[rank % AVATARS.length])}>{initials(person.name)}</span>
            <span>
              <span className="block font-semibold hover:text-primary">{person.name}</span>
              <span className="block text-xs text-muted-foreground">
                {person.customers} {person.customers === 1 ? "customer" : "customers"}
                {person.provisional.services > 0 ? ` · +${person.provisional.services} not billed yet` : ""}
              </span>
            </span>
            <ChevronDown className={cn("size-4 text-muted-foreground transition-transform", open && "rotate-180")} aria-hidden />
          </button>
        </th>
        <td className="p-3 text-right font-semibold tabular-nums">{person.services}</td>
        <td className="p-3 text-right text-[#3d3342] tabular-nums">{person.collaborative}</td>
        <td className="p-3">
          <span className="block font-bold tabular-nums">{formatKobo(person.allocated_kobo)}</span>
          <span className="mt-1.5 block h-1.5 rounded-full bg-[#f1ecf4]">
            <span className={cn("block h-1.5 rounded-full", rank === 0 ? "bg-gold" : "bg-primary")} style={{ width: `${Math.round((person.allocated_kobo / highest) * 100)}%` }} />
          </span>
        </td>
        <td className="py-3 pr-5 pl-3">
          {change === null ? (
            <span className="text-xs text-muted-foreground">New</span>
          ) : (
            <span className={cn("rounded-full px-2 py-0.5 text-xs font-bold", change > 0 ? "bg-success-soft text-success" : change < 0 ? "bg-danger-soft text-[#a1202a]" : "bg-[#f6f3f8] text-[#5a4e60]")}>
              {change > 0 ? "+" : ""}
              {change}%
            </span>
          )}
        </td>
      </tr>
      {open ? (
        <tr>
          <td colSpan={6} className="bg-[#faf8fc] p-5">
            <PersonDetail id={person.employee_id} period={period} />
          </td>
        </tr>
      ) : null}
    </>
  );
}

function PersonDetail({ id, period }: { id: number; period: PeriodQuery }) {
  const detail = usePersonPerformance(id, period);

  if (detail.isPending) {
    return <Skeleton className="h-40 w-full" />;
  }

  if (detail.isError || !detail.data.person) {
    return <Alert variant="destructive">{detail.error?.message ?? "Not found."}</Alert>;
  }

  return (
    <div className="space-y-4" data-testid="person-detail">
      <PerformanceFigures person={detail.data.person} />
      <div className="grid gap-4 md:grid-cols-2">
        <BreakdownTable caption="By service" rows={detail.data.person.by_service} />
        <BreakdownTable caption="By category" rows={detail.data.person.by_category} />
      </div>
    </div>
  );
}

/** Percentage change of credited value on the period before; null when they had none then. */
function change(now: number, then: number | undefined): number | null {
  if (!then) {
    return null;
  }

  return Math.round(((now - then) / then) * 100);
}

/**
 * The period just before: the same days of the month before when it
 * starts on the 1st (the whole month when it runs to the end), otherwise
 * the same number of days just before it. Matches My performance.
 */
function before(from: string, to: string): PeriodQuery {
  const start = new Date(`${from}T00:00:00Z`);
  const end = new Date(`${to}T00:00:00Z`);
  const iso = (date: Date) => date.toISOString().slice(0, 10);

  if (start.getUTCDate() === 1) {
    const monthStart = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth() - 1, 1));
    const monthEnd = new Date(Date.UTC(start.getUTCFullYear(), start.getUTCMonth(), 0));
    const lastOfMonth = new Date(Date.UTC(end.getUTCFullYear(), end.getUTCMonth() + 1, 0)).getUTCDate() === end.getUTCDate();
    const sameDay = new Date(Date.UTC(monthStart.getUTCFullYear(), monthStart.getUTCMonth(), Math.min(end.getUTCDate(), monthEnd.getUTCDate())));

    return { from: iso(monthStart), to: iso(lastOfMonth ? monthEnd : sameDay) };
  }

  const days = Math.round((end.getTime() - start.getTime()) / 86_400_000) + 1;
  const previousEnd = new Date(start.getTime() - 86_400_000);

  return { from: iso(new Date(previousEnd.getTime() - (days - 1) * 86_400_000)), to: iso(previousEnd) };
}
