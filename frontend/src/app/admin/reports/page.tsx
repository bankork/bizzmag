import type { Metadata } from "next";
import { Suspense } from "react";
import { ReportsView } from "@/components/reporting/reports-view";
import { AreaShell } from "@/components/shared/area-shell";
import { TableSkeleton } from "@/components/shared/page-skeletons";

export const metadata: Metadata = { title: "Reports" };

export default function ReportsPage() {
  return (
    <AreaShell area="admin" title="Reports" permissions={["report.financial"]}>
      <Suspense fallback={<TableSkeleton />}>
        <ReportsView />
      </Suspense>
    </AreaShell>
  );
}
