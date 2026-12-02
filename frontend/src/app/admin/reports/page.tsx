import type { Metadata } from "next";
import { Suspense } from "react";
import { ReportsView } from "@/components/reporting/reports-view";
import { AreaShell } from "@/components/shared/area-shell";
import { Skeleton } from "@/components/ui/skeleton";

export const metadata: Metadata = { title: "Reports" };

export default function ReportsPage() {
  return (
    <AreaShell area="admin" title="Reports" permissions={["report.financial"]}>
      <Suspense fallback={<Skeleton className="h-72 w-full" />}>
        <ReportsView />
      </Suspense>
    </AreaShell>
  );
}
