import type { Metadata } from "next";
import { Suspense } from "react";
import { ReportsView } from "@/components/reporting/reports-view";
import { AreaShell } from "@/components/shared/area-shell";
import { TableSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Reports" };

export default function ReportsPage() {
  return (
    <AreaShell area="admin" title="Reports" subtitle="Pick a report and a period. Billed is dated at the bill, collected at the payment." permissions={["report.financial"]}>
      <Suspense fallback={<TableSkeleton />}>
        <ReportsView />
      </Suspense>
    </AreaShell>
  );
}
