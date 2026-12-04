"use client";

import { useState } from "react";
import { Gift } from "lucide-react";
import { cn } from "cn";
import { BonusLineSummary } from "@/components/bonus/bonus-figures";
import { Pager, usePaging } from "@/components/shared/data-table";
import { PhoneHeader } from "@/components/shared/phone-header";
import { BreakdownTable, PerformanceFigures } from "@/components/performance/performance-figures";
import { Alert } from "@/components/ui/alert";
import { Skeleton } from "@/components/ui/skeleton";
import { useMyBonuses, useMyPerformance } from "@/lib/api/bonuses";
import type { BonusLine, PeriodQuery } from "@/lib/api/types";
import { formatKobo } from "@/lib/money";

/**
 * Staff › My performance (SRS §4.17, the bizzmag design): services
 * credited this month or last, against the month before; the last five
 * weeks as bars; how much was done alone or with a team; what was done
 * most; and the month's bonus. The full figures, with money credited,
 * and every approved bonus are under "All my figures".
 */
export function MyPerformance() {
  const months = monthChoices();
  const [monthKey, setMonthKey] = useState(months[0].key);
  const month = months.find((choice) => choice.key === monthKey) ?? months[0];
  const performance = useMyPerformance(month.query);
  const person = performance.data?.person;
  const [weekIndex, setWeekIndex] = useState<number | null>(null);
  const weeks = person?.weeks ?? [];
  const picked = weeks[weekIndex ?? weeks.length - 1];
  const highest = Math.max(1, ...weeks.map((week) => week.services));
  const delta = person?.previous ? person.services - person.previous.services : null;
  const top = (person?.by_service ?? []).slice(0, 4);

  return (
    <div className="flex flex-col gap-3.5">
      <PhoneHeader>
        <div className="flex flex-col gap-3.5">
          <div role="group" aria-label="Month" className="flex rounded-[14px] bg-white/[0.08] p-1">
            {months.map((choice) => (
              <button
                key={choice.key}
                type="button"
                aria-pressed={choice.key === monthKey}
                onClick={() => {
                  setMonthKey(choice.key);
                  setWeekIndex(null);
                }}
                className={cn("h-[38px] flex-1 rounded-[11px] text-[13px]", choice.key === monthKey ? "bg-gold font-bold text-[#1e0e26]" : "font-medium text-[#cdbfd6]")}
              >
                {choice.label}
              </button>
            ))}
          </div>
          <div className="flex items-end justify-between gap-3">
            <div>
              <p className="text-[13px] text-[#e8d9a8]">Services credited</p>
              <p className="font-heading text-[44px] leading-[1.05] font-extrabold tabular-nums" data-testid="services-credited">
                {person ? person.services : "-"}
              </p>
            </div>
            {delta !== null ? (
              <span className={cn("rounded-full px-2.5 py-1 text-xs font-bold", delta > 0 ? "bg-[rgba(74,222,128,0.16)] text-[#a7f3c0]" : "bg-white/10 text-[#e8d9a8]")}>
                {delta > 0 ? "+" : ""}
                {delta} on {month.previousLabel}
              </span>
            ) : null}
          </div>
        </div>
      </PhoneHeader>

      {performance.isPending ? (
        <div className="flex flex-col gap-3.5">
          <Skeleton className="h-[200px] rounded-[20px]" />
          <Skeleton className="h-[120px] rounded-[20px]" />
        </div>
      ) : null}
      {performance.isError ? <Alert variant="destructive">{performance.error.message}</Alert> : null}
      {performance.data && person === null ? <Alert>Figures are kept for staff who do services. Your account has no staff profile.</Alert> : null}

      {person ? (
        <>
          <Panel title="By week" aside={picked ? `Week of ${shortDay(picked.start)}: ${picked.services}` : undefined}>
            <div role="group" aria-label="Services per week" className="flex h-[130px] items-end gap-2.5">
              {weeks.map((week, index) => {
                const on = index === (weekIndex ?? weeks.length - 1);

                return (
                  <button
                    key={week.start}
                    type="button"
                    onClick={() => setWeekIndex(index)}
                    aria-pressed={on}
                    aria-label={`Week of ${shortDay(week.start)}, ${week.services} ${week.services === 1 ? "service" : "services"}`}
                    className="flex h-full flex-1 flex-col items-center justify-end gap-1.5"
                  >
                    <span className="text-[11px] font-bold text-[#3d3342] tabular-nums">{week.services}</span>
                    <span
                      className={cn("block w-full max-w-11 rounded-[10px_10px_4px_4px] transition-colors", on ? "bg-gold" : "bg-[#e3d6ec]")}
                      style={{ height: `${Math.max(4, Math.round((week.services / highest) * 82))}px` }}
                    />
                    <span className="text-[11px] text-muted-foreground">{shortDay(week.start)}</span>
                  </button>
                );
              })}
            </div>
          </Panel>

          <Panel title="On my own or with a team">
            <div aria-hidden className="flex h-3.5 gap-[3px] overflow-hidden rounded-[7px] bg-[#f1ecf4]">
              {person.solo > 0 ? <span className="block bg-gold" style={{ flex: `${person.solo} 1 0` }} /> : null}
              {person.collaborative > 0 ? <span className="block bg-primary" style={{ flex: `${person.collaborative} 1 0` }} /> : null}
            </div>
            <div className="flex justify-between text-[13px]">
              <span>
                <span aria-hidden className="mr-1.5 inline-block size-2.5 rounded-[3px] bg-gold" />
                On my own <strong>{person.solo}</strong>
              </span>
              <span>
                <span aria-hidden className="mr-1.5 inline-block size-2.5 rounded-[3px] bg-primary" />
                Shared <strong>{person.collaborative}</strong>
              </span>
            </div>
            <p className="text-xs text-muted-foreground">Shared work counts by each service&apos;s split, for example 40% of a three-person braid.</p>
          </Panel>

          {top.length > 0 ? (
            <Panel title="What I did most">
              {top.map((service) => (
                <div key={service.id} className="flex flex-col gap-1.5">
                  <div className="flex justify-between text-[13px]">
                    <span className="font-semibold">{service.name}</span>
                    <span className="text-muted-foreground">
                      {service.services} {service.services === 1 ? "service" : "services"}
                    </span>
                  </div>
                  <span className="block h-2 rounded bg-[#f1ecf4]">
                    <span className="block h-2 rounded bg-primary" style={{ width: `${Math.round((service.services / top[0].services) * 100)}%` }} />
                  </span>
                </div>
              ))}
            </Panel>
          ) : null}

          <BonusCard month={month} />

          <details className="rounded-[20px] border bg-card">
            <summary className="flex min-h-[52px] cursor-pointer items-center px-4 text-sm font-semibold">All my figures and bonuses</summary>
            <div className="flex flex-col gap-4 border-t p-4">
              <PerformanceFigures person={person} own />
              <BreakdownTable caption="By service" rows={person.by_service} />
              <BreakdownTable caption="By category" rows={person.by_category} />
              <p className="text-xs text-muted-foreground">Figures count on the day the bill was finalised. A later correction to a bill changes the amounts on that day.</p>
              <MyBonuses />
            </div>
          </details>
        </>
      ) : null}
    </div>
  );
}

function Panel({ title, aside, children }: { title: string; aside?: string; children: React.ReactNode }) {
  return (
    <section className="flex flex-col gap-3 rounded-[20px] border bg-card p-4">
      <div className="flex items-baseline justify-between gap-3">
        <h2 className="font-heading text-base font-bold">{title}</h2>
        {aside ? <span className="text-[13px] text-muted-foreground">{aside}</span> : null}
      </div>
      {children}
    </section>
  );
}

/** The month's bonus: counting while the month runs, then its status once worked out. */
function BonusCard({ month }: { month: MonthChoice }) {
  const bonuses = useMyBonuses({ page: 1, perPage: 10 });
  const line: BonusLine | undefined = bonuses.data?.items.find((item) => item.period.start.slice(0, 7) === month.key);
  const title = line ? `${month.name} bonus: ${line.status_label.toLowerCase()}` : `${month.name} bonus: counting`;
  const note = line
    ? `${formatKobo(line.payable_kobo)} payable${line.approved_by ? `, approved by ${line.approved_by}` : ""}.`
    : month.current
      ? "Worked out after the month closes. You will see it here."
      : "No bonus was approved for this month yet.";

  return (
    <section className="flex items-center gap-3 rounded-[20px] border border-[#efe0bc] bg-[#faf6ec] p-4">
      <span className="flex size-11 shrink-0 items-center justify-center rounded-[14px] bg-gold text-[#1e0e26]">
        <Gift className="size-5" aria-hidden />
      </span>
      <div>
        <p className="font-bold text-[#6e5214]">{title}</p>
        <p className="mt-0.5 text-[13px] text-[#3d3342]">{note}</p>
      </div>
    </section>
  );
}

function MyBonuses() {
  const paging = usePaging(10);
  const bonuses = useMyBonuses(paging.query);

  return (
    <section className="flex flex-col gap-3">
      <h3 className="font-heading text-base font-bold">My bonuses</h3>
      <p className="text-[13px] text-muted-foreground">Bonuses appear here once the owner approves them. This is not payroll.</p>
      {bonuses.isPending ? <Skeleton className="h-16 w-full" /> : null}
      {bonuses.isError ? <Alert variant="destructive">{bonuses.error.message}</Alert> : null}
      {bonuses.data?.items.length === 0 ? <p className="text-sm text-muted-foreground">No approved bonuses yet.</p> : null}
      {bonuses.data?.items.map((line) => <BonusLineSummary key={line.id} line={line} own />)}
      <Pager pagination={bonuses.data?.pagination} onPage={paging.onPage} noun="bonus" />
    </section>
  );
}

type MonthChoice = { key: string; name: string; label: string; previousLabel: string; current: boolean; query: PeriodQuery };

/** This month so far and last month, in the salon's calendar. */
function monthChoices(): MonthChoice[] {
  const today = new Intl.DateTimeFormat("en-CA", { timeZone: "Africa/Lagos" }).format(new Date());
  const [year, month] = today.split("-").map(Number);
  const name = (y: number, m: number) => new Intl.DateTimeFormat("en-NG", { month: "long", timeZone: "UTC" }).format(new Date(Date.UTC(y, m - 1, 1)));
  const last = month === 1 ? { y: year - 1, m: 12 } : { y: year, m: month - 1 };
  const before = last.m === 1 ? { y: last.y - 1, m: 12 } : { y: last.y, m: last.m - 1 };
  const pad = (value: number) => String(value).padStart(2, "0");
  const lastDay = new Date(Date.UTC(last.y, last.m, 0)).getUTCDate();

  return [
    { key: `${year}-${pad(month)}`, name: name(year, month), label: `${name(year, month)} so far`, previousLabel: `${name(last.y, last.m)} so far`, current: true, query: { period: "month" } },
    {
      key: `${last.y}-${pad(last.m)}`,
      name: name(last.y, last.m),
      label: name(last.y, last.m),
      previousLabel: name(before.y, before.m),
      current: false,
      query: { from: `${last.y}-${pad(last.m)}-01`, to: `${last.y}-${pad(last.m)}-${pad(lastDay)}` },
    },
  ];
}

/** "2026-11-30" -> "30 Nov". */
function shortDay(day: string): string {
  const [year, month, date] = day.split("-").map(Number);

  return new Intl.DateTimeFormat("en-NG", { day: "numeric", month: "short", timeZone: "UTC" }).format(new Date(Date.UTC(year, month - 1, date)));
}
