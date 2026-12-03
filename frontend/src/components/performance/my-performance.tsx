"use client";

import { useState } from "react";
import { BonusLineSummary } from "@/components/bonus/bonus-figures";
import { Pager, usePaging } from "@/components/shared/data-table";
import { BreakdownTable, PerformanceFigures } from "@/components/performance/performance-figures";
import { PeriodPicker } from "@/components/reporting/period-picker";
import { Alert } from "@/components/ui/alert";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useMyBonuses, useMyPerformance } from "@/lib/api/bonuses";
import type { PeriodQuery } from "@/lib/api/types";

/**
 * Staff › My performance (SRS §4.17): the person's own figures for a
 * period with what each one means, their services and categories, work
 * not billed yet, and their approved or paid bonuses (P7 Q2).
 */
export function MyPerformance() {
  const [period, setPeriod] = useState<PeriodQuery>({ period: "month" });
  const performance = useMyPerformance(period);
  const person = performance.data?.person;

  return (
    <div className="space-y-5">
      <PeriodPicker value={period} onChange={setPeriod} />

      {performance.isPending ? <Skeleton className="h-64 w-full" /> : null}
      {performance.isError ? <Alert variant="destructive">{performance.error.message}</Alert> : null}
      {performance.data && person === null ? <Alert>Figures are kept for staff who do services. Your account has no staff profile.</Alert> : null}

      {person ? (
        <>
          <PerformanceFigures person={person} own />
          {person.services === 0 && person.provisional.services === 0 ? <p className="text-sm text-muted-foreground">No billed services in this period yet.</p> : null}
          <BreakdownTable caption="By service" rows={person.by_service} />
          <BreakdownTable caption="By category" rows={person.by_category} />
          <p className="text-xs text-muted-foreground">Figures count on the day the bill was finalised. A later correction to a bill changes the amounts on that day.</p>
        </>
      ) : null}

      {person ? <MyBonuses /> : null}
    </div>
  );
}

function MyBonuses() {
  const paging = usePaging(10);
  const bonuses = useMyBonuses(paging.query);

  return (
    <Card>
      <CardHeader>
        <CardTitle>My bonuses</CardTitle>
        <CardDescription>Bonuses appear here once the owner approves them. This is not payroll.</CardDescription>
      </CardHeader>
      <CardContent className="space-y-3">
        {bonuses.isPending ? <Skeleton className="h-16 w-full" /> : null}
        {bonuses.isError ? <Alert variant="destructive">{bonuses.error.message}</Alert> : null}
        {bonuses.data?.items.length === 0 ? <p className="text-sm text-muted-foreground">No approved bonuses yet.</p> : null}
        {bonuses.data?.items.map((line) => <BonusLineSummary key={line.id} line={line} own />)}
        <Pager pagination={bonuses.data?.pagination} onPage={paging.onPage} noun="bonus" />
      </CardContent>
    </Card>
  );
}
