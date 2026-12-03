"use client";

import { useState } from "react";
import { Download } from "lucide-react";
import { BreakdownTable, PerformanceFigures } from "@/components/performance/performance-figures";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Skeleton } from "@/components/ui/skeleton";
import { teamPerformanceCsv, usePersonPerformance, useTeamPerformance } from "@/lib/api/bonuses";
import { saveBlob } from "@/lib/api/reporting";
import { ApiError } from "@/lib/api/errors";
import type { PeriodQuery, TeamPerformance as Team } from "@/lib/api/types";
import { formatKobo } from "@/lib/money";

/**
 * Admin › Performance (FR-PERF-009, FR-PERF-010): everyone's figures for a
 * period side by side, a total that is checked against service revenue,
 * one person's services and categories, and a CSV download.
 */
export function TeamPerformance() {
  const [period, setPeriod] = useState<PeriodQuery>({ period: "month" });
  const [open, setOpen] = useState<number | null>(null);
  const [downloadError, setDownloadError] = useState<string | null>(null);
  const team = useTeamPerformance(period);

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
    <div className="space-y-4">
      <div className="flex flex-wrap items-start justify-between gap-3">
        <PeriodPicker value={period} onChange={setPeriod} />
        <Button type="button" variant="outline" size="sm" onClick={download}>
          <Download aria-hidden />
          Download CSV
        </Button>
      </div>
      {downloadError ? <Alert variant="destructive">{downloadError}</Alert> : null}
      {team.isPending ? <Skeleton className="h-64 w-full" /> : null}
      {team.isError ? <Alert variant="destructive">{team.error.message}</Alert> : null}
      {team.data ? (
        <>
          <Reconciliation totals={team.data.totals} />
          {team.data.people.length === 0 ? <p className="rounded-xl border bg-card p-6 text-center text-sm text-muted-foreground">No billed services in this period.</p> : null}
          {team.data.people.length > 0 ? (
            <div className="overflow-x-auto rounded-xl border bg-card">
              <table className="w-full min-w-[40rem] text-sm">
                <caption className="sr-only">Staff performance</caption>
                <thead>
                  <tr className="border-b text-left text-xs text-muted-foreground">
                    <th scope="col" className="p-3 font-medium">
                      Staff member
                    </th>
                    <th scope="col" className="p-3 text-right font-medium">
                      Services
                    </th>
                    <th scope="col" className="p-3 text-right font-medium">
                      With colleagues
                    </th>
                    <th scope="col" className="p-3 text-right font-medium">
                      Customers
                    </th>
                    <th scope="col" className="p-3 text-right font-medium">
                      Allocated
                    </th>
                    <th scope="col" className="p-3 text-right font-medium">
                      Collected
                    </th>
                    <th scope="col" className="p-3">
                      <span className="sr-only">Detail</span>
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {team.data.people.map((person) => (
                    <PersonRow key={person.employee_id} person={person} open={open === person.employee_id} onOpen={() => setOpen(open === person.employee_id ? null : person.employee_id)} period={period} />
                  ))}
                </tbody>
                <tfoot>
                  <tr className="border-t font-semibold">
                    <th scope="row" className="p-3 text-left">
                      Total
                    </th>
                    <td className="p-3 text-right tabular-nums">{team.data.totals.services}</td>
                    <td className="p-3" />
                    <td className="p-3" />
                    <td className="p-3 text-right tabular-nums">{formatKobo(team.data.totals.allocated_kobo)}</td>
                    <td className="p-3 text-right tabular-nums">{formatKobo(team.data.totals.collected_kobo)}</td>
                    <td className="p-3" />
                  </tr>
                </tfoot>
              </table>
            </div>
          ) : null}
          <p className="text-xs text-muted-foreground">
            Services shared with colleagues count once for each person, so the services column adds up to more than the total. Participated value is in each person&apos;s detail and is never added up, because it is not revenue.
          </p>
        </>
      ) : null}
    </div>
  );
}

function Reconciliation({ totals }: { totals: Team["totals"] }) {
  return (
    <div className="rounded-xl border bg-card p-4 text-sm" data-testid="reconciliation">
      <p>
        Allocated to staff <strong className="tabular-nums">{formatKobo(totals.allocated_kobo)}</strong> of net service revenue{" "}
        <strong className="tabular-nums">{formatKobo(totals.net_service_kobo)}</strong>
        {totals.without_work_kobo > 0 ? <> ({formatKobo(totals.without_work_kobo)} is on services billed without recorded work, so nobody is credited for it)</> : null}.
      </p>
      {totals.reconciles ? (
        <p className="mt-1 text-emerald-800 dark:text-emerald-300">Staff figures add up to the revenue report for this period.</p>
      ) : (
        <p className="mt-1 text-destructive">Staff figures do not add up to the revenue report. Please report this.</p>
      )}
    </div>
  );
}

function PersonRow({ person, open, onOpen, period }: { person: Team["people"][number]; open: boolean; onOpen: () => void; period: PeriodQuery }) {
  return (
    <>
      <tr className="border-b last:border-0">
        <th scope="row" className="p-3 text-left font-medium">
          {person.name}
          {person.provisional.services > 0 ? <span className="block text-xs font-normal text-muted-foreground">+{person.provisional.services} not billed yet</span> : null}
        </th>
        <td className="p-3 text-right tabular-nums">{person.services}</td>
        <td className="p-3 text-right tabular-nums">{person.collaborative}</td>
        <td className="p-3 text-right tabular-nums">{person.customers}</td>
        <td className="p-3 text-right tabular-nums">{formatKobo(person.allocated_kobo)}</td>
        <td className="p-3 text-right tabular-nums">{formatKobo(person.collected_kobo)}</td>
        <td className="p-3 text-right">
          <Button type="button" size="sm" variant="outline" aria-expanded={open} aria-label={`${open ? "Close" : "Open"} ${person.name}`} onClick={onOpen}>
            {open ? "Close" : "Open"}
          </Button>
        </td>
      </tr>
      {open ? (
        <tr>
          <td colSpan={7} className="bg-muted/30 p-3">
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
